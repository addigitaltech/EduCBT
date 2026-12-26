<?php

use App\Domain\Exams\Actions\AttemptRunner;
use App\Domain\Exams\Models\ExamAttempt;
use App\Domain\Exams\Models\Examination;
use App\Domain\QuestionBank\Models\ExaminationCategory;

beforeEach(fn () => skipUnlessSchool());

dataset('exam officer routes', [
    'list' => ['get', '/exams', 'exams.view'],
    'new form' => ['get', '/exams/create', 'exams.manage'],
    'save new' => ['post', '/exams', 'exams.manage'],
]);

it('sends guests to sign in', function (string $method, string $uri, string $permission): void {
    $this->{$method}($uri)->assertRedirect('/login');
})->with('exam officer routes');

it('forbids people who lack the permission', function (string $method, string $uri, string $permission): void {
    $others = array_values(array_diff(allPermissionKeys(), [$permission]));

    $this->actingAs(userWith($others))->{$method}($uri, [])->assertForbidden();
})->with('exam officer routes');

it('lets people with the permission reach the pages', function (): void {
    $this->actingAs(userWith(['exams.view']))->get('/exams')->assertOk();
    $this->actingAs(userWith(['exams.manage']))->get('/exams/create')->assertOk();
    $this->actingAs(userWith(['exams.manage']))->post('/exams', [])->assertSessionHasErrors();
});

it('guards monitoring, results and the setup steps with their own permissions', function (): void {
    ['exam' => $exam, 'students' => $students] = publishedExam();
    $attempt = app(AttemptRunner::class)->start($exam, $students[0], null, 't');
    $assignment = $attempt->assignment;
    $viewer = userWith(['exams.view']);

    $this->actingAs($viewer)->get(route('exams.show', $exam))->assertOk();
    $this->get(route('exams.results', $exam))->assertForbidden();
    $this->get(route('exams.results.export', $exam))->assertForbidden();
    $this->post(route('exams.end', $exam))->assertForbidden();
    $this->post(route('exams.extend', [$exam, $assignment]), ['minutes' => 5])->assertForbidden();
    $this->post(route('exams.attempts.end', [$exam, $attempt]))->assertForbidden();
    $this->post(route('exams.attempts.void', [$exam, $attempt]), ['reason' => 'x'])->assertForbidden();
    $this->post(route('exams.publish', $exam))->assertForbidden();
    $this->get(route('exams.setup', [$exam, 'review']))->assertForbidden();
});

it('builds an examination from the screens: details, questions, students, publish', function (): void {
    $admin = adminUser();
    activeSession();
    $class = makeClass('SS 1', ['A']);
    $subject = questionSubject();
    $category = ExaminationCategory::query()->create(['name' => 'Internal']);
    $questions = collect(range(1, 3))->map(fn ($i) => approvedQuestion(['subject_id' => $subject->id, 'stem' => "Screen question {$i} ".uniqid()]));
    enrolStudent(makeStudent(), $class->arms[0]);
    $this->actingAs($admin);

    $this->post('/exams', [
        'title' => 'Screen built exam', 'category_id' => $category->id, 'session_id' => \App\Domain\Academics\Models\AcademicSession::active()->id, 'term_id' => \App\Domain\Academics\Models\Term::active()->id,
        'class_id' => $class->id, 'subject_id' => $subject->id, 'selection_method' => 'manual', 'duration_minutes' => 40, 'feedback_policy' => 'score_only',
    ])->assertRedirect();
    $exam = Examination::query()->firstOrFail();
    $this->get(route('exams.setup', [$exam, 'questions']))->assertOk()->assertSee('Screen question 1');

    $this->post(route('exams.questions.add', $exam), ['question_ids' => $questions->pluck('id')->all()])->assertRedirect();
    $this->post(route('exams.questions.add', $exam), [])->assertSessionHasErrors('question_ids');
    expect($exam->questions()->count())->toBe(3);

    $row = $exam->questions()->first();
    $this->put(route('exams.questions.marks', [$exam, $row]), ['marks_override' => 2])->assertRedirect();
    $this->delete(route('exams.questions.remove', [$exam, $row]))->assertRedirect();
    expect($exam->questions()->count())->toBe(2);

    $this->get(route('exams.setup', [$exam, 'review']))->assertOk()->assertSee('Not ready yet')->assertSee('No students are chosen');
    $this->post(route('exams.publish', $exam))->assertRedirect(route('exams.setup', [$exam, 'review']))->assertSessionHasErrors('exam');

    $this->get(route('exams.setup', [$exam, 'candidates']))->assertOk();
    $this->post(route('exams.candidates', $exam), ['mode' => 'class_arm'])->assertRedirect(route('exams.setup', [$exam, 'review']));
    $this->get(route('exams.setup', [$exam, 'review']))->assertOk()->assertSee('Everything is ready')->assertSee('Publish examination');

    $this->post(route('exams.publish', $exam))->assertRedirect(route('exams.show', $exam));
    expect($exam->refresh()->status)->toBe('published')->and($exam->assignments()->count())->toBe(1);

    $this->get(route('exams.setup', [$exam, 'questions']))->assertRedirect(route('exams.show', $exam));
    $this->put(route('exams.update', $exam), ['title' => 'Sneaky change', 'category_id' => $category->id, 'session_id' => $exam->session_id, 'term_id' => $exam->term_id, 'class_id' => $class->id, 'subject_id' => $subject->id, 'selection_method' => 'manual', 'duration_minutes' => 40, 'feedback_policy' => 'none'])->assertSessionHasErrors('exam');
    expect($exam->refresh()->title)->toBe('Screen built exam');
});

it('saves a topic-quota blueprint from the screen and reports a quota that does not add up', function (): void {
    $subject = questionSubject();
    $topic = app(\App\Domain\QuestionBank\Actions\ManageTopics::class)->save(null, ['subject_id' => $subject->id, 'name' => 'Fractions'], adminUser());
    $exam = makeExam(['selection_method' => 'topic_quota']);
    $this->actingAs(adminUser());

    $this->get(route('exams.setup', [$exam, 'questions']))->assertOk()->assertSee('Fractions');
    $this->post(route('exams.blueprint', $exam), ['total_questions' => 10, 'topics' => [$topic->id => 4]])->assertRedirect(route('exams.setup', [$exam, 'questions']))->assertSessionHasErrors('exam');
    $this->post(route('exams.blueprint', $exam), ['total_questions' => 10, 'topics' => [$topic->id => 10]])->assertRedirect(route('exams.setup', [$exam, 'candidates']));
    expect($exam->blueprint()->first()->total_questions)->toBe(10);
});

it('lists examinations by what is happening with them', function (): void {
    makeExam(['title' => 'A draft exam']);
    ['exam' => $live] = publishedExam(['title' => 'A live exam']);
    ['exam' => $later] = publishedExam(['title' => 'A later exam', 'opens_at' => now()->addDays(3)->format('Y-m-d\TH:i')], 2, 1);
    ['exam' => $done] = publishedExam(['title' => 'A finished exam'], 2, 1);
    app(\App\Domain\Exams\Actions\ExamControl::class)->endExam($done, adminUser());
    $this->actingAs(userWith(['exams.view']));

    $this->get('/exams')->assertSee('A live exam')->assertDontSee('A draft exam')->assertDontSee('A later exam')->assertDontSee('A finished exam');
    $this->get('/exams?view=upcoming')->assertSee('A later exam')->assertDontSee('A live exam');
    $this->get('/exams?view=completed')->assertSee('A finished exam')->assertDontSee('A live exam');
    $this->get('/exams?view=draft')->assertSee('A draft exam')->assertSee('Continue setup');
    $this->get('/exams?view=all')->assertSee('A draft exam')->assertSee('A live exam');
});

it('shows the officer who has started, who is writing and who is done, and lets them act', function (): void {
    ['exam' => $exam, 'students' => $students] = publishedExam(['title' => 'Monitored'], 3, 3);
    $runner = app(AttemptRunner::class);
    $writing = $runner->start($exam, $students[0], null, 't');
    $handedIn = $runner->start($exam, $students[1], null, 't');
    $runner->submit($handedIn, 'candidate');
    $this->actingAs(adminUser());

    $page = $this->get(route('exams.show', $exam))->assertOk();
    $page->assertSee('Monitored')->assertSee('In progress')->assertSee('Handed in')->assertSee('Not started')->assertSee($students[2]->last_name);

    $this->post(route('exams.extend', [$exam, $writing->assignment]), ['minutes' => 10])->assertRedirect(route('exams.show', $exam));
    expect($writing->assignment->refresh()->time_extension_minutes)->toBe(10);
    $this->post(route('exams.extend', [$exam, $writing->assignment]), ['minutes' => 999])->assertSessionHasErrors('minutes');

    $this->post(route('exams.attempts.void', [$exam, $handedIn]), ['reason' => ''])->assertSessionHasErrors('reason');
    $this->post(route('exams.attempts.void', [$exam, $handedIn]), ['reason' => 'Sat the wrong paper'])->assertRedirect();
    expect($handedIn->refresh()->status)->toBe('void');

    $this->post(route('exams.attempts.end', [$exam, $writing]))->assertRedirect();
    expect($writing->refresh()->status)->toBe('ended_by_officer');
    $this->post(route('exams.attempts.end', [$exam, $writing]))->assertSessionHasErrors('exam');

    // An attempt that belongs to a different examination is not found through this one.
    ['exam' => $other, 'students' => $os] = publishedExam(['title' => 'Other'], 2, 1);
    $foreign = $runner->start($other, $os[0], null, 't');
    $this->post(route('exams.attempts.end', [$exam, $foreign]))->assertNotFound();

    $this->post(route('exams.end', $exam))->assertRedirect();
    expect($exam->refresh()->status)->toBe('ended');
    $this->post(route('exams.archive', $exam))->assertRedirect();
    expect($exam->refresh()->status)->toBe('archived');
});

it('adds a student to a running examination', function (): void {
    ['exam' => $exam] = publishedExam();
    $late = enrolStudent(makeStudent(), $exam->schoolClass->arms()->first())->student;
    // A student who joined after publishing is not assigned yet.
    expect($exam->assignments()->where('student_id', $late->id)->exists())->toBeFalse();
    $this->actingAs(adminUser());

    $this->post(route('exams.candidates.add', $exam), ['student_id' => $late->id])->assertRedirect(route('exams.show', $exam));
    expect($exam->assignments()->where('student_id', $late->id)->first()->source)->toBe('added_later');
    $this->post(route('exams.candidates.add', $exam), ['student_id' => $late->id])->assertSessionHasErrors('exam');
});

it('shows results and downloads them as a spreadsheet-safe file', function (): void {
    ['exam' => $exam, 'students' => $students] = publishedExam(['pass_mark' => 50], 2, 2);
    $runner = app(AttemptRunner::class);

    $good = $runner->start($exam, $students[0], null, 't');
    foreach ($good->questions()->get() as $q) {
        $runner->saveAnswer($good, $q->uuid, ['client_seq' => 1, 'selected_option_uuid' => optionAt($q, 'right')], 't');
    }
    $runner->submit($good, 'candidate');
    $runner->submit($runner->start($exam, $students[1], null, 't'), 'candidate');

    $students[1]->forceFill(['last_name' => '=cmd|calc'])->save();
    $this->actingAs(userWith(['exams.view', 'exams.results']));

    $this->get(route('exams.results', $exam))->assertOk()->assertSee('100.00%')->assertSee('0.00%')->assertSee('Pass')->assertSee('Below pass mark');
    $csv = $this->get(route('exams.results.export', $exam))->assertOk()->streamedContent();

    expect($csv)->toContain('Admission number')->toContain('100.00')->toContain("'=cmd|calc")->and($csv)->not->toContain(',=cmd');
});

it('shows a student with no attempt nothing in the results, and a voided one as voided', function (): void {
    ['exam' => $exam, 'students' => $students] = publishedExam();
    $attempt = app(AttemptRunner::class)->start($exam, $students[0], null, 't');
    app(AttemptRunner::class)->submit($attempt, 'candidate');
    app(\App\Domain\Exams\Actions\ExamControl::class)->voidAttempt($attempt, 'Duplicate sitting', adminUser());
    $this->actingAs(adminUser());

    $page = $this->get(route('exams.results', $exam))->assertOk();
    $page->assertSee('Voided')->assertDontSee($students[1]->last_name);
    expect(ExamAttempt::query()->count())->toBe(1);
});
