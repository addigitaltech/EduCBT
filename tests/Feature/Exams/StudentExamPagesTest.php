<?php

use App\Domain\Exams\Actions\AttemptRunner;
use App\Domain\Exams\Models\ExamAttempt;
use App\Domain\Exams\Models\StudentAnswer;
use App\Domain\School\Models\Student;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

beforeEach(function (): void {
    skipUnlessSchool();
    Storage::fake('local');
});

/** Signs a student in on a browser that keeps one session (so the session-bound exam token is stable). */
function browser(object $test, Student $student, ?string $sid = null): string
{
    $sid ??= Str::random(40);
    $test->actingAs(studentUser($student))->withCredentials()->withCookie(config('session.cookie'), $sid);

    return $sid;
}

function startViaScreen(object $test, \App\Domain\Exams\Models\Examination $exam): ExamAttempt
{
    $test->post(route('student.exams.start', $exam))->assertRedirect();

    return ExamAttempt::query()->latest('id')->firstOrFail();
}

it('lists only the examinations assigned to the student', function (): void {
    ['exam' => $exam, 'students' => $students] = publishedExam(['title' => 'Maths Test'], 2, 2);
    $outsider = makeStudent();

    browser($this, $students[0]);
    $this->get(route('student.exams'))->assertOk()->assertSee('Maths Test')->assertSee('Read the instructions and start');
    $this->get(route('student.exams.show', $exam))->assertOk()->assertSee('Start the exam now');

    browser($this, $outsider);
    $this->get(route('student.exams'))->assertOk()->assertDontSee('Maths Test');
    $this->get(route('student.exams.show', $exam))->assertNotFound();
});

it('sends students to their exams after signing in, and keeps staff out of the student screens', function (): void {
    ['students' => $students] = publishedExam();

    browser($this, $students[0]);
    $this->get('/')->assertRedirect(route('student.exams'));

    $this->actingAs(adminUser())->get(route('student.exams'))->assertForbidden();
    auth()->logout();
    $this->get(route('student.exams'))->assertRedirect('/login');
});

it('runs a whole exam through the screens: start, answer, flag, hand in, see the page', function (): void {
    ['exam' => $exam, 'students' => $students] = publishedExam(['feedback_policy' => 'none']);
    browser($this, $students[0]);

    $attempt = startViaScreen($this, $exam);
    $this->get(route('student.attempts.take', $attempt))->assertOk()->assertSee('exam-root', false)->assertSee($exam->title);

    $state = $this->getJson(route('student.attempts.state', $attempt))->assertOk()->json();
    expect($state['questions'])->toHaveCount(4)->and($state['attempt']['remaining_seconds'])->toBeGreaterThan(1700);

    $q = $state['questions'][0];
    $right = collect($q['options'])->first(fn ($o) => str_contains($o['content'], 'right'))['uuid'];

    $this->putJson(route('student.attempts.answer', [$attempt, $q['uuid']]), ['client_seq' => 1, 'selected_option_uuid' => $right])->assertOk()->assertJson(['accepted' => true]);
    $this->putJson(route('student.attempts.answer', [$attempt, $q['uuid']]), ['client_seq' => 2, 'is_flagged' => true])->assertOk();
    $this->postJson(route('student.attempts.event', $attempt), ['type' => 'focus_lost', 'client_event_id' => (string) Str::uuid()])->assertOk();

    $after = $this->getJson(route('student.attempts.state', $attempt))->json('questions.0.answer');
    expect($after['selected_option_uuid'])->toBe($right)->and($after['is_flagged'])->toBeTrue()->and($after['client_seq'])->toBe(2);

    $this->postJson(route('student.attempts.submit', $attempt))->assertOk()->assertJson(['ok' => true, 'redirect' => route('student.attempts.complete', $attempt)]);
    $this->postJson(route('student.attempts.submit', $attempt))->assertOk(); // handing in twice is harmless

    $this->get(route('student.attempts.take', $attempt))->assertRedirect(route('student.attempts.complete', $attempt));
    $this->get(route('student.attempts.complete', $attempt))->assertOk()->assertSee('Your answers have been handed in')->assertDontSee('Your score');
    $this->putJson(route('student.attempts.answer', [$attempt, $q['uuid']]), ['client_seq' => 3, 'is_flagged' => false])->assertStatus(409)->assertJson(['reason' => 'finished']);
});

it('tells the browser in plain words when an answer cannot be saved', function (): void {
    ['exam' => $exam, 'students' => $students] = publishedExam();
    browser($this, $students[0]);
    $attempt = startViaScreen($this, $exam);
    $q = $this->getJson(route('student.attempts.state', $attempt))->json('questions.0');

    $this->putJson(route('student.attempts.answer', [$attempt, $q['uuid']]), ['client_seq' => 1, 'selected_option_uuid' => (string) Str::uuid()])->assertStatus(422)->assertJsonPath('reason', 'bad_request');
    $this->putJson(route('student.attempts.answer', [$attempt, (string) Str::uuid()]), ['client_seq' => 1])->assertStatus(404);
    $this->putJson(route('student.attempts.answer', [$attempt, $q['uuid']]), ['client_seq' => 'abc'])->assertStatus(422);
    $this->postJson(route('student.attempts.event', $attempt), ['type' => 'cheated'])->assertStatus(422);
});

it('lets only the newest browser window keep answering', function (): void {
    ['exam' => $exam, 'students' => $students] = publishedExam();
    $one = browser($this, $students[0]);
    $attempt = startViaScreen($this, $exam);
    $this->get(route('student.attempts.take', $attempt))->assertOk();
    $q = $this->getJson(route('student.attempts.state', $attempt))->json('questions.0');
    $opt = $q['options'][0]['uuid'];

    $this->putJson(route('student.attempts.answer', [$attempt, $q['uuid']]), ['client_seq' => 1, 'selected_option_uuid' => $opt])->assertOk();

    $two = browser($this, $students[0]);                                  // signed in again on another device
    $this->get(route('student.attempts.take', $attempt))->assertOk();
    $this->putJson(route('student.attempts.answer', [$attempt, $q['uuid']]), ['client_seq' => 2, 'selected_option_uuid' => $opt])->assertOk();

    $this->withCookie(config('session.cookie'), $one);                    // the first window tries to carry on
    $this->putJson(route('student.attempts.answer', [$attempt, $q['uuid']]), ['client_seq' => 3, 'selected_option_uuid' => $q['options'][1]['uuid']])->assertStatus(409)->assertJson(['reason' => 'session_replaced']);
    expect(StudentAnswer::query()->where('attempt_id', $attempt->id)->first()->selected_option_uuid)->toBe($opt);
});

it('never shows one student another student\'s attempt', function (): void {
    ['exam' => $exam, 'students' => $students] = publishedExam();
    browser($this, $students[0]);
    $mine = startViaScreen($this, $exam);

    browser($this, $students[1]);
    foreach ([route('student.attempts.take', $mine), route('student.attempts.state', $mine), route('student.attempts.complete', $mine)] as $url) {
        $this->get($url)->assertNotFound();
    }
    $this->postJson(route('student.attempts.submit', $mine))->assertNotFound();
});

it('shows the right message for a wrong access code and for a closed exam', function (): void {
    ['exam' => $exam, 'students' => $students] = publishedExam(['access_code' => 'LETMEIN']);
    browser($this, $students[0]);

    $this->post(route('student.exams.start', $exam), ['access_code' => 'nope'])->assertRedirect(route('student.exams.show', $exam))->assertSessionHasErrors('exam');
    expect(ExamAttempt::query()->count())->toBe(0);
    $this->post(route('student.exams.start', $exam), ['access_code' => 'LETMEIN'])->assertRedirect();
    expect(ExamAttempt::query()->count())->toBe(1);

    $exam->forceFill(['status' => 'ended'])->save();
    browser($this, $students[1]);
    $this->post(route('student.exams.start', $exam), ['access_code' => 'LETMEIN'])->assertSessionHasErrors('exam');
});

it('stops accepting answers when time is up and takes the student to the finished page', function (): void {
    ['exam' => $exam, 'students' => $students] = publishedExam(['duration_minutes' => 5]);
    browser($this, $students[0]);
    $attempt = startViaScreen($this, $exam);
    $q = $this->getJson(route('student.attempts.state', $attempt))->json('questions.0');

    $this->travel(6)->minutes();
    $this->putJson(route('student.attempts.answer', [$attempt, $q['uuid']]), ['client_seq' => 1, 'selected_option_uuid' => $q['options'][0]['uuid']])->assertStatus(409)->assertJson(['reason' => 'expired']);
    expect($attempt->refresh()->status)->toBe('auto_submitted');
    $this->getJson(route('student.attempts.state', $attempt))->assertOk()->assertJsonPath('attempt.finished', true);
    $this->get(route('student.attempts.complete', $attempt))->assertOk()->assertSee('Time ran out');
});

it('shows only what the feedback policy allows, and only after hand-in', function (string $policy, array $sees, array $doesNotSee): void {
    ['exam' => $exam, 'students' => $students] = publishedExam(['feedback_policy' => $policy, 'pass_mark' => 50], 2, 1);
    browser($this, $students[0]);
    $attempt = startViaScreen($this, $exam);
    $state = $this->getJson(route('student.attempts.state', $attempt))->json();

    // Before hand-in the completion page is not available.
    $this->get(route('student.attempts.complete', $attempt))->assertRedirect(route('student.attempts.take', $attempt));

    foreach ($state['questions'] as $i => $q) {
        $pick = collect($q['options'])->first(fn ($o) => str_contains($o['content'], $i === 0 ? 'right' : 'wrong'))['uuid'];
        $this->putJson(route('student.attempts.answer', [$attempt, $q['uuid']]), ['client_seq' => 1, 'selected_option_uuid' => $pick])->assertOk();
    }

    $this->postJson(route('student.attempts.submit', $attempt))->assertOk();
    $page = $this->get(route('student.attempts.complete', $attempt))->assertOk();

    foreach ($sees as $text) {
        $page->assertSee($text, false);
    }
    foreach ($doesNotSee as $text) {
        $page->assertDontSee($text, false);
    }
})->with([
    'nothing' => ['none', ['Your school will tell you about your result'], ['Your score', 'Correct answer']],
    'score only' => ['score_only', ['Your score', '1 out of 2', '50'], ['Correct answer', 'Explanation']],
    'score and answers' => ['score_and_answers', ['Your score', 'Correct answer', 'Not correct'], []],
]);

it('shows an explanation after hand-in when the policy allows answers', function (): void {
    $subject = questionSubject();
    $q = approvedQuestion(['subject_id' => $subject->id, 'stem' => 'With explanation '.uniqid(), 'options' => ['wrong', 'right'], 'correct' => 'B', 'explanation' => 'Because right is right.']);
    $exam = makeExam(['feedback_policy' => 'score_and_answers']);
    app(\App\Domain\Exams\Actions\ManageExamSelection::class)->addQuestions($exam, [$q->id], adminUser());
    $student = enrolStudent(makeStudent(), $exam->schoolClass->arms()->first())->student;
    app(\App\Domain\Exams\Actions\ManageExamCandidates::class)->saveSelection($exam, ['mode' => 'class_arm', 'arm_ids' => []], adminUser());
    app(\App\Domain\Exams\Actions\PublishExamination::class)->handle($exam, adminUser());

    browser($this, $student);
    $attempt = startViaScreen($this, $exam->refresh());
    $this->getJson(route('student.attempts.state', $attempt))->assertDontSee('Because right is right.');
    $this->postJson(route('student.attempts.submit', $attempt))->assertOk();

    $this->get(route('student.attempts.complete', $attempt))->assertSee('Because right is right.');
});

it('serves a picture only from the student\'s own snapshot', function (): void {
    $subject = questionSubject();
    $author = adminUser();
    $q = makeQuestion(['subject_id' => $subject->id, 'stem' => 'Look at the picture '.uniqid(), 'options' => ['a', 'b'], 'correct' => 'A'], $author);
    app(\App\Domain\QuestionBank\Actions\SaveQuestion::class)->update($q, questionData(['subject_id' => $subject->id, 'stem' => 'Look at the picture '.uniqid(), 'options' => ['a', 'b'], 'correct' => 'A']), $author, [['role' => 'stem', 'position' => null, 'file' => UploadedFile::fake()->image('p.png'), 'alt' => 'A diagram']]);
    $wf = app(\App\Domain\QuestionBank\Actions\QuestionWorkflow::class);
    $wf->submit($q->refresh(), $author);
    $wf->startReview($q->refresh(), $author);
    $wf->approve($q->refresh(), $author);

    $exam = makeExam();
    app(\App\Domain\Exams\Actions\ManageExamSelection::class)->addQuestions($exam, [$q->id], $author);
    $students = collect(range(1, 2))->map(fn () => enrolStudent(makeStudent(), $exam->schoolClass->arms()->first())->student);
    app(\App\Domain\Exams\Actions\ManageExamCandidates::class)->saveSelection($exam, ['mode' => 'class_arm', 'arm_ids' => []], $author);
    app(\App\Domain\Exams\Actions\PublishExamination::class)->handle($exam, $author);

    browser($this, $students[0]);
    $attempt = startViaScreen($this, $exam->refresh());
    $media = $this->getJson(route('student.attempts.state', $attempt))->json('questions.0.media.0');

    expect($media['alt'])->toBe('A diagram');
    $this->get($media['url'])->assertOk()->assertHeader('X-Content-Type-Options', 'nosniff');
    $this->get(route('student.attempts.media', [$attempt, (string) Str::uuid()]))->assertNotFound();

    browser($this, $students[1]);
    $this->get($media['url'])->assertNotFound();
});
