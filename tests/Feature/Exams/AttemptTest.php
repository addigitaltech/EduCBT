<?php

use App\Domain\Exams\Actions\AttemptRunner;
use App\Domain\Exams\Actions\ExamControl;
use App\Domain\Exams\Actions\ObjectiveMarker;
use App\Domain\Exams\Models\ExamActivityLog;
use App\Domain\Exams\Models\ExamAttempt;
use App\Domain\Exams\Models\ExamAttemptKey;
use App\Domain\Exams\Models\ExamAttemptQuestion;
use App\Domain\Exams\Models\ExamResult;
use App\Domain\Exams\Models\StudentAnswer;
use App\Domain\Exams\Support\ExamRuleViolation;
use App\Domain\QuestionBank\Actions\QuestionWorkflow;
use App\Domain\QuestionBank\Actions\SaveQuestion;

beforeEach(fn () => skipUnlessSchool());

function begin(array $examOverrides = [], int $questions = 4, string $token = 'tok-1'): array
{
    $set = publishedExam($examOverrides, $questions, 2);
    $attempt = app(AttemptRunner::class)->start($set['exam'], $set['students'][0], null, $token);

    return $set + ['attempt' => $attempt, 'token' => $token];
}

function answerRight(ExamAttempt $attempt, string $token, int $seq = 1, ?int $only = null): void
{
    foreach ($attempt->questions()->get() as $i => $q) {
        if ($only !== null && $i >= $only) {
            break;
        }
        app(AttemptRunner::class)->saveAnswer($attempt, $q->uuid, ['client_seq' => $seq, 'selected_option_uuid' => optionAt($q, 'right')], $token);
    }
}

it('starts an attempt with a private copy of the questions and the key stored apart', function (): void {
    ['attempt' => $attempt, 'exam' => $exam] = begin();

    expect($attempt->status)->toBe('in_progress')->and($attempt->question_count)->toBe(4)->and((float) $attempt->total_marks)->toBe(4.0)
        ->and($attempt->deadline_at->equalTo($attempt->started_at->copy()->addMinutes(30)))->toBeTrue()
        ->and($attempt->rules_snapshot['duration_minutes'])->toBe(30)->and($attempt->session_token_hash)->toBe(hash('sha256', 'tok-1'));

    $q = $attempt->questions()->first();
    $key = ExamAttemptKey::query()->where('attempt_question_id', $q->id)->first();

    expect($attempt->questions()->count())->toBe(4)->and(ExamAttemptKey::query()->count())->toBe(4)
        ->and($q->source_content_hash)->toHaveLength(64)->and($q->options_json)->toHaveCount(3)
        ->and($key->correct_option_uuid)->toBe(optionAt($q, 'right'))
        ->and(Schema::hasColumn('exam_attempt_questions', 'correct_option_uuid'))->toBeFalse();
});

it('gives a second tap or a retry the same attempt, never a second one', function (): void {
    $set = publishedExam();
    $runner = app(AttemptRunner::class);

    $first = $runner->start($set['exam'], $set['students'][0], null, 'a');
    $second = $runner->start($set['exam'], $set['students'][0], null, 'b');

    expect($second->id)->toBe($first->id)->and(ExamAttempt::query()->count())->toBe(1)->and(ExamAttemptQuestion::query()->count())->toBe(4);
});

it('refuses to start when the student is not assigned, the exam is closed, the code is wrong, or it was already taken', function (): void {
    $set = publishedExam(['access_code' => 'SECRET1'], 2, 1);
    $runner = app(AttemptRunner::class);
    $outsider = makeStudent();

    expect(fn () => $runner->start($set['exam'], $outsider, 'SECRET1', 't'))->toThrow(ExamRuleViolation::class, 'not assigned')
        ->and(fn () => $runner->start($set['exam'], $set['students'][0], 'wrong', 't'))->toThrow(ExamRuleViolation::class, 'access code')
        ->and(fn () => $runner->start($set['exam'], $set['students'][0], null, 't'))->toThrow(ExamRuleViolation::class, 'access code');

    $attempt = $runner->start($set['exam'], $set['students'][0], 'SECRET1', 't');
    $runner->submit($attempt, 'candidate');
    expect(fn () => $runner->start($set['exam'], $set['students'][0], 'SECRET1', 't'))->toThrow(ExamRuleViolation::class, 'already taken');

    $other = publishedExam(['title' => 'Later exam', 'opens_at' => now()->addDay()->format('Y-m-d\TH:i')], 2, 1);
    expect(fn () => $runner->start($other['exam'], $other['students'][0], null, 't'))->toThrow(ExamRuleViolation::class, 'not open');
});

it('keeps what the student saw even when the question is edited, retired or replaced afterwards', function (): void {
    ['attempt' => $attempt, 'questions' => $questions] = begin();
    $before = $attempt->questions()->orderBy('position')->get()->map(fn ($q) => [$q->stem, $q->options_json, $q->source_content_hash])->all();

    $author = adminUser();
    $question = $questions[0];
    app(SaveQuestion::class)->update($question, questionData(['subject_id' => questionSubject()->id, 'stem' => 'Completely different now', 'options' => ['x', 'y'], 'correct' => 'A']), $author);
    app(QuestionWorkflow::class)->retire($questions[1], $author);

    $after = $attempt->refresh()->questions()->orderBy('position')->get()->map(fn ($q) => [$q->stem, $q->options_json, $q->source_content_hash])->all();
    expect($after)->toBe($before);
});

it('never sends the answer key to the browser', function (): void {
    ['attempt' => $attempt] = begin();
    $key = ExamAttemptKey::query()->first();
    $state = app(AttemptRunner::class)->state($attempt);
    $json = json_encode($state);

    expect($state['questions'])->toHaveCount(4)->and($json)->not->toContain('correct')->not->toContain('expected_answer')->not->toContain('explanation')->not->toContain('rubric');
    expect($state['questions'][0]['options'])->toHaveCount(3)->and(array_keys($state['questions'][0]['options'][0]))->toBe(['uuid', 'label', 'content']);
});

it('saves answers once, ignores repeats and out-of-order sends, and rejects options that are not on the question', function (): void {
    ['attempt' => $attempt, 'token' => $token] = begin();
    $runner = app(AttemptRunner::class);
    $q = $attempt->questions()->first();
    $right = optionAt($q, 'right');
    $wrong = optionAt($q, 'wrong');

    expect($runner->saveAnswer($attempt, $q->uuid, ['client_seq' => 1, 'selected_option_uuid' => $wrong], $token)['accepted'])->toBeTrue();
    expect($runner->saveAnswer($attempt, $q->uuid, ['client_seq' => 3, 'selected_option_uuid' => $right], $token)['accepted'])->toBeTrue();

    // A late copy of the first save arrives after the newer one: it must not overwrite it.
    expect($runner->saveAnswer($attempt, $q->uuid, ['client_seq' => 1, 'selected_option_uuid' => $wrong], $token)['accepted'])->toBeFalse()
        ->and($runner->saveAnswer($attempt, $q->uuid, ['client_seq' => 3, 'selected_option_uuid' => $wrong], $token)['accepted'])->toBeFalse();

    $answer = StudentAnswer::query()->where('attempt_question_id', $q->id)->first();
    expect($answer->selected_option_uuid)->toBe($right)->and($answer->client_seq)->toBe(3)->and(StudentAnswer::query()->count())->toBe(1);

    expect(fn () => $runner->saveAnswer($attempt, $q->uuid, ['client_seq' => 4, 'selected_option_uuid' => (string) Str::uuid()], $token))->toThrow(ExamRuleViolation::class, 'not part of this question')
        ->and(fn () => $runner->saveAnswer($attempt, (string) Str::uuid(), ['client_seq' => 1], $token))->toThrow(ExamRuleViolation::class, 'not part of your')
        ->and(fn () => $runner->saveAnswer($attempt, $q->uuid, ['client_seq' => 0], $token))->toThrow(ExamRuleViolation::class)
        ->and(fn () => $runner->saveAnswer($attempt, $q->uuid, ['client_seq' => 5, 'answer_text' => 'text'], $token))->toThrow(ExamRuleViolation::class, 'choosing an option');
});

it('flags a question and clears an answer without touching the others', function (): void {
    ['attempt' => $attempt, 'token' => $token] = begin();
    $runner = app(AttemptRunner::class);
    [$a, $b] = [$attempt->questions()->get()[0], $attempt->questions()->get()[1]];

    $runner->saveAnswer($attempt, $a->uuid, ['client_seq' => 1, 'selected_option_uuid' => optionAt($a, 'right')], $token);
    $runner->saveAnswer($attempt, $b->uuid, ['client_seq' => 1, 'is_flagged' => true], $token);
    $runner->saveAnswer($attempt, $a->uuid, ['client_seq' => 2, 'selected_option_uuid' => null], $token);

    expect(StudentAnswer::query()->where('attempt_question_id', $a->id)->first()->selected_option_uuid)->toBeNull()
        ->and(StudentAnswer::query()->where('attempt_question_id', $b->id)->first()->is_flagged)->toBeTrue();
});

it('refuses answers from a window that has been replaced by a newer sign-in', function (): void {
    ['attempt' => $attempt, 'token' => $old] = begin();
    $runner = app(AttemptRunner::class);
    $q = $attempt->questions()->first();

    $runner->claim($attempt, 'tok-2');

    expect(fn () => $runner->saveAnswer($attempt->refresh(), $q->uuid, ['client_seq' => 1, 'selected_option_uuid' => optionAt($q, 'right')], $old))->toThrow(ExamRuleViolation::class, 'another window');
    expect($runner->saveAnswer($attempt, $q->uuid, ['client_seq' => 1, 'selected_option_uuid' => optionAt($q, 'right')], 'tok-2')['accepted'])->toBeTrue();
    expect(ExamActivityLog::query()->where('event_type', 'session_rotated')->count())->toBe(1);
});

it('submits for the student when time runs out, and refuses later saves', function (): void {
    ['attempt' => $attempt, 'token' => $token] = begin();
    $runner = app(AttemptRunner::class);
    $q = $attempt->questions()->first();

    $this->travel(30)->minutes();
    $this->travel(5)->seconds();
    expect($runner->saveAnswer($attempt, $q->uuid, ['client_seq' => 1, 'selected_option_uuid' => optionAt($q, 'right')], $token)['accepted'])->toBeTrue(); // inside the grace period

    $this->travel(10)->seconds();
    expect(fn () => $runner->saveAnswer($attempt->refresh(), $q->uuid, ['client_seq' => 2, 'selected_option_uuid' => optionAt($q, 'wrong')], $token))->toThrow(ExamRuleViolation::class, 'Time is up');

    $attempt->refresh();
    expect($attempt->status)->toBe('auto_submitted')->and($attempt->submit_reason)->toBe('timeout')->and($attempt->marking_status)->toBe('complete');
    expect(StudentAnswer::query()->where('attempt_question_id', $q->id)->first()->selected_option_uuid)->toBe(optionAt($q, 'right'));
});

it('hands in every attempt that ran out of time, even when the browser has gone', function (): void {
    ['attempt' => $attempt, 'exam' => $exam, 'students' => $students] = begin();
    $second = app(AttemptRunner::class)->start($exam, $students[1], null, 'tok-2');

    $this->travel(31)->minutes();
    $this->artisan('exams:sweep')->assertSuccessful();

    expect($attempt->refresh()->status)->toBe('auto_submitted')->and($second->refresh()->status)->toBe('auto_submitted')
        ->and(ExamResult::query()->count())->toBe(2);
    $this->artisan('exams:sweep')->assertSuccessful();
    expect(ExamResult::query()->count())->toBe(2);
});

it('caps the deadline at the closing time of a hard-close examination, and not otherwise', function (): void {
    $closes = now()->addMinutes(10);
    $hard = publishedExam(['title' => 'Hard', 'closes_at' => $closes->copy()->timezone(config('profile.display_timezone', 'UTC'))->format('Y-m-d\TH:i:s'), 'hard_close' => true], 2, 1);
    $soft = publishedExam(['title' => 'Soft', 'closes_at' => $closes->copy()->timezone(config('profile.display_timezone', 'UTC'))->format('Y-m-d\TH:i:s')], 2, 1);

    $a = app(AttemptRunner::class)->start($hard['exam'], $hard['students'][0], null, 't');
    $b = app(AttemptRunner::class)->start($soft['exam'], $soft['students'][0], null, 't');

    expect(abs($a->deadline_at->diffInSeconds($hard['exam']->closes_at)))->toBeLessThan(2)->and($a->deadline_at->lt($a->started_at->copy()->addMinutes(30)))->toBeTrue()
        ->and($b->deadline_at->equalTo($b->started_at->copy()->addMinutes(30)))->toBeTrue();
});

it('marks objective answers against the snapshotted key, including when options were shuffled', function (): void {
    ['attempt' => $attempt, 'token' => $token] = begin(['randomize_options' => true, 'randomize_questions' => true, 'pass_mark' => 50]);
    $runner = app(AttemptRunner::class);

    answerRight($attempt, $token, 1, 3);                    // three right, one unanswered
    $first = $attempt->questions()->get()[0];
    $runner->saveAnswer($attempt, $first->uuid, ['client_seq' => 2, 'selected_option_uuid' => optionAt($first, 'wrong')], $token); // and change one to wrong

    $runner->submitByCandidate($attempt, $token);
    $result = ExamResult::query()->where('attempt_id', $attempt->id)->first();

    expect($result->version_no)->toBe(1)->and($result->current_flag)->toBe(1)->and((float) $result->objective_score)->toBe(2.0)->and((float) $result->total_marks)->toBe(4.0)
        ->and((float) $result->percentage)->toBe(50.0)->and($result->passed)->toBeTrue()->and($result->status)->toBe('complete')->and($attempt->refresh()->marking_status)->toBe('complete');
    expect(StudentAnswer::query()->where('attempt_id', $attempt->id)->count())->toBe(4)->and(StudentAnswer::query()->where('is_correct', true)->count())->toBe(2);
});

it('marks once: a repeat or a retry changes nothing', function (): void {
    ['attempt' => $attempt, 'token' => $token] = begin();
    answerRight($attempt, $token);
    app(AttemptRunner::class)->submit($attempt, 'candidate');

    app(ObjectiveMarker::class)->mark($attempt->refresh());
    app(ObjectiveMarker::class)->mark($attempt);
    app(AttemptRunner::class)->submit($attempt, 'candidate');

    expect(ExamResult::query()->where('attempt_id', $attempt->id)->count())->toBe(1)->and((float) ExamResult::query()->first()->total_score)->toBe(4.0);
});

it('does not mark an attempt that is still in progress, and leaves theory marks for later', function (): void {
    ['attempt' => $attempt] = begin();
    expect(app(ObjectiveMarker::class)->mark($attempt))->toBeNull()->and(ExamResult::query()->count())->toBe(0);

    $subject = questionSubject();
    $theory = approvedQuestion(['subject_id' => $subject->id, 'question_type' => 'theory', 'options' => [], 'correct' => '', 'expected_answer' => 'Water moves.', 'max_marks' => 5, 'stem' => 'Explain osmosis '.uniqid()]);
    $exam = makeExam(['title' => 'Mixed']);
    app(\App\Domain\Exams\Actions\ManageExamSelection::class)->addQuestions($exam, [$theory->id, approvedQuestion(['subject_id' => $subject->id, 'stem' => 'Obj '.uniqid()])->id], adminUser());
    $student = enrolStudent(makeStudent(), $exam->schoolClass->arms()->first())->student;
    app(\App\Domain\Exams\Actions\ManageExamCandidates::class)->saveSelection($exam, ['mode' => 'class_arm', 'arm_ids' => []], adminUser());
    app(\App\Domain\Exams\Actions\PublishExamination::class)->handle($exam, adminUser());

    $mixed = app(AttemptRunner::class)->start($exam->refresh(), $student, null, 'm');
    $q = $mixed->questions()->where('question_type', 'theory')->first();
    app(AttemptRunner::class)->saveAnswer($mixed, $q->uuid, ['client_seq' => 1, 'answer_text' => 'Water goes through a membrane.'], 'm');
    app(AttemptRunner::class)->submit($mixed, 'candidate');

    $result = ExamResult::query()->where('attempt_id', $mixed->id)->first();
    expect($result->status)->toBe('awaiting_theory')->and($result->total_score)->toBeNull()->and($result->percentage)->toBeNull()->and($mixed->refresh()->marking_status)->toBe('awaiting_theory')
        ->and(StudentAnswer::query()->where('attempt_question_id', $q->id)->first()->answer_text)->toBe('Water goes through a membrane.');
});

it('records the activity trail, accepts only known events and ignores replays and replaced sessions', function (): void {
    ['attempt' => $attempt, 'token' => $token] = begin();
    $runner = app(AttemptRunner::class);
    $id = (string) Str::uuid();

    $runner->logEvent($attempt, 'focus_lost', $id, now()->toIso8601String(), ['n' => 1], $token);
    $runner->logEvent($attempt, 'focus_lost', $id, now()->toIso8601String(), ['n' => 1], $token);
    $runner->logEvent($attempt, 'focus_regained', (string) Str::uuid(), null, null, $token);
    $runner->logEvent($attempt, 'connection_lost', (string) Str::uuid(), null, null, 'someone-elses-window');

    expect(fn () => $runner->logEvent($attempt, 'cheated', null, null, null, $token))->toThrow(ExamRuleViolation::class);
    expect(ExamActivityLog::query()->where('attempt_id', $attempt->id)->orderBy('id')->pluck('event_type')->all())->toBe(['started', 'focus_lost', 'focus_regained']);
});

it('lets the officer give extra time, which moves a running attempt\'s deadline', function (): void {
    ['attempt' => $attempt, 'exam' => $exam] = begin();
    $assignment = $attempt->assignment;

    app(ExamControl::class)->extendTime($assignment, 15, adminUser());

    expect($attempt->refresh()->deadline_at->equalTo($attempt->started_at->copy()->addMinutes(45)))->toBeTrue()->and($assignment->refresh()->time_extension_minutes)->toBe(15);
    expect(fn () => app(ExamControl::class)->extendTime($assignment, 0, adminUser()))->toThrow(ExamRuleViolation::class, 'between 1 and 240');

    // Extra time given before the student starts applies to the new attempt.
    $other = $exam->assignments()->where('student_id', '!=', $attempt->student_id)->first();
    app(ExamControl::class)->extendTime($other, 20, adminUser());
    $started = app(AttemptRunner::class)->start($exam, $other->student, null, 'x');
    expect($started->deadline_at->equalTo($started->started_at->copy()->addMinutes(50)))->toBeTrue();
});

it('ends the exam for everyone, voids an attempt, and adds a late student', function (): void {
    ['attempt' => $attempt, 'exam' => $exam, 'token' => $token] = begin();
    answerRight($attempt, $token);
    $control = app(ExamControl::class);

    $control->endExam($exam, adminUser());
    expect($exam->refresh()->status)->toBe('ended')->and($attempt->refresh()->status)->toBe('ended_by_officer')->and($attempt->submit_reason)->toBe('officer')
        ->and((float) ExamResult::query()->first()->total_score)->toBe(4.0);
    expect(fn () => $control->endExam($exam, adminUser()))->toThrow(ExamRuleViolation::class, 'published');

    expect(fn () => $control->voidAttempt($attempt, '  ', adminUser()))->toThrow(ExamRuleViolation::class, 'why');
    $control->voidAttempt($attempt, 'Caught copying', adminUser());
    expect($attempt->refresh()->status)->toBe('void')->and(ExamResult::query()->first()->status)->toBe('void');

    ['exam' => $live] = publishedExam(['title' => 'Live'], 2, 1);
    $late = enrolStudent(makeStudent(), $live->schoolClass->arms()->first())->student;
    expect($control->addLateCandidate($live, $late, adminUser())->source)->toBe('added_later');
    expect(fn () => $control->addLateCandidate($live, $late, adminUser()))->toThrow(ExamRuleViolation::class, 'already assigned');
});

it('draws a different set of questions per student from a topic quota and keeps the counts', function (): void {
    $subject = questionSubject();
    $algebra = app(\App\Domain\QuestionBank\Actions\ManageTopics::class)->save(null, ['subject_id' => $subject->id, 'name' => 'Algebra'], adminUser());
    $geo = app(\App\Domain\QuestionBank\Actions\ManageTopics::class)->save(null, ['subject_id' => $subject->id, 'name' => 'Geometry'], adminUser());

    foreach (range(1, 8) as $i) {
        approvedQuestion(['subject_id' => $subject->id, 'topic_id' => $algebra->id, 'stem' => "Algebra {$i} ".uniqid()]);
        approvedQuestion(['subject_id' => $subject->id, 'topic_id' => $geo->id, 'stem' => "Geometry {$i} ".uniqid()]);
    }

    $exam = makeExam(['selection_method' => 'topic_quota']);
    $students = collect(range(1, 3))->map(fn () => enrolStudent(makeStudent(), $exam->schoolClass->arms()->first())->student);
    app(\App\Domain\Exams\Actions\ManageExamSelection::class)->saveBlueprint($exam, ['total_questions' => 5, 'topics' => [$algebra->id => 3, $geo->id => 2]], adminUser());
    app(\App\Domain\Exams\Actions\ManageExamCandidates::class)->saveSelection($exam, ['mode' => 'class_arm', 'arm_ids' => []], adminUser());
    app(\App\Domain\Exams\Actions\PublishExamination::class)->handle($exam, adminUser());

    $sets = [];
    foreach ($students as $s) {
        $attempt = app(AttemptRunner::class)->start($exam->refresh(), $s, null, 't');
        $stems = $attempt->questions()->pluck('stem');
        expect($stems)->toHaveCount(5)->and($stems->filter(fn ($t) => str_contains($t, 'Algebra'))->count())->toBe(3)->and($stems->filter(fn ($t) => str_contains($t, 'Geometry'))->count())->toBe(2);
        $sets[] = $stems->sort()->implode('|');
    }

    expect(count(array_unique($sets)))->toBeGreaterThan(1);
});
