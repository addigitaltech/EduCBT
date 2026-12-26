<?php

use App\Domain\Exams\Actions\ExamReadiness;
use App\Domain\Exams\Actions\ManageExamCandidates;
use App\Domain\Exams\Actions\ManageExamSelection;
use App\Domain\Exams\Actions\PublishExamination;
use App\Domain\Exams\Actions\SaveExamination;
use App\Domain\Exams\Models\ExamAssignment;
use App\Domain\Exams\Models\Examination;
use App\Domain\Exams\Support\ExamRuleViolation;
use App\Domain\QuestionBank\Actions\ManageTopics;
use App\Domain\QuestionBank\Actions\SaveQuestion;

beforeEach(fn () => skipUnlessSchool());

it('saves an examination as a draft with its settings', function (): void {
    $exam = makeExam(['instructions' => 'Read carefully.', 'pass_mark' => 40, 'randomize_questions' => true, 'access_code' => 'OPEN123', 'opens_at' => '2027-02-01T09:00', 'closes_at' => '2027-02-01T12:00', 'hard_close' => true]);

    expect($exam->status)->toBe('draft')->and($exam->title)->toBe('Mathematics Test')->and($exam->randomize_questions)->toBeTrue()
        ->and((float) $exam->pass_mark)->toBe(40.0)->and($exam->access_code_hash)->not->toBe('OPEN123')->and(Hash::check('OPEN123', $exam->access_code_hash))->toBeTrue()
        ->and($exam->opens_at->toIso8601String())->not->toBeNull()->and($exam->hard_close)->toBeTrue();
});

it('refuses settings that do not make sense', function (array $override, string $message): void {
    expect(fn () => makeExam($override))->toThrow(ExamRuleViolation::class, $message);
})->with([
    'no title' => [['title' => ' '], 'title'],
    'duration zero' => [['duration_minutes' => 0], 'duration'],
    'closing before opening' => [['opens_at' => '2027-02-01T12:00', 'closes_at' => '2027-02-01T09:00'], 'after the opening'],
    'hard close without a closing time' => [['hard_close' => true], 'closing time'],
    'pass mark over 100' => [['pass_mark' => 120], 'percentage'],
    'unknown way of choosing' => [['selection_method' => 'magic'], 'selected'],
    'unknown feedback' => [['feedback_policy' => 'everything'], 'after the exam'],
    'bad date' => [['opens_at' => 'not-a-date'], 'opening'],
]);

it('refuses a term that belongs to a different session', function (): void {
    makeExam();
    $other = \App\Domain\Academics\Models\AcademicSession::query()->create(['name' => '2025/2026', 'starts_on' => '2025-09-01', 'ends_on' => '2026-07-31', 'status' => 'closed']);
    $term = \App\Domain\Academics\Models\Term::query()->create(['session_id' => $other->id, 'name' => 'First term', 'sequence' => 1, 'starts_on' => '2025-09-01', 'ends_on' => '2025-12-15', 'status' => 'closed']);

    expect(fn () => makeExam(['term_id' => $term->id]))->toThrow(ExamRuleViolation::class, 'term that belongs');
});

it('lets a draft be changed, and clears the selection when the way of choosing changes', function (): void {
    $question = approvedQuestion(['subject_id' => questionSubject()->id]);
    $exam = makeExam();
    app(ManageExamSelection::class)->addQuestions($exam, [$question->id], adminUser());
    expect($exam->questions()->count())->toBe(1);

    app(SaveExamination::class)->handle($exam, ['title' => 'Renamed', 'category_id' => $exam->category_id, 'session_id' => $exam->session_id, 'term_id' => $exam->term_id, 'class_id' => $exam->class_id, 'subject_id' => $exam->subject_id, 'selection_method' => 'automatic', 'duration_minutes' => 45, 'feedback_policy' => 'none'], adminUser());

    expect($exam->refresh()->title)->toBe('Renamed')->and($exam->selection_method)->toBe('automatic')->and($exam->questions()->count())->toBe(0);
});

it('adds only approved questions of the exam subject, once', function (): void {
    $exam = makeExam();
    $selection = app(ManageExamSelection::class);
    $good = approvedQuestion(['subject_id' => questionSubject()->id]);
    $draft = makeQuestion(['subject_id' => questionSubject()->id, 'stem' => 'Unapproved '.uniqid()]);
    $other = approvedQuestion(['subject_id' => questionSubject('English')->id, 'stem' => 'English '.uniqid()]);

    expect($selection->addQuestions($exam, [$good->id], adminUser()))->toBe(1)
        ->and($selection->addQuestions($exam, [$good->id], adminUser()))->toBe(0);
    expect(fn () => $selection->addQuestions($exam, [$draft->id], adminUser()))->toThrow(ExamRuleViolation::class, 'approved')
        ->and(fn () => $selection->addQuestions($exam, [$other->id], adminUser()))->toThrow(ExamRuleViolation::class, 'subject');

    $row = $exam->questions()->firstOrFail();
    $selection->setMarks($exam, $row, 3, adminUser());
    expect((float) $row->refresh()->marks_override)->toBe(3.0);
    expect(fn () => $selection->setMarks($exam, $row, 0, adminUser()))->toThrow(ExamRuleViolation::class, 'Marks');
    $selection->removeQuestion($exam, $row, adminUser());
    expect($exam->questions()->count())->toBe(0);
});

it('checks a blueprint: totals, topic counts, difficulty counts and overlapping topics', function (): void {
    $subject = questionSubject();
    $algebra = app(ManageTopics::class)->save(null, ['subject_id' => $subject->id, 'name' => 'Algebra'], adminUser());
    $quad = app(ManageTopics::class)->save(null, ['subject_id' => $subject->id, 'parent_id' => $algebra->id, 'name' => 'Quadratics'], adminUser());
    $geo = app(ManageTopics::class)->save(null, ['subject_id' => $subject->id, 'name' => 'Geometry'], adminUser());
    $exam = makeExam(['selection_method' => 'topic_quota']);
    $selection = app(ManageExamSelection::class);

    expect(fn () => $selection->saveBlueprint($exam, ['total_questions' => 10, 'topics' => [$algebra->id => 4, $geo->id => 4]], adminUser()))->toThrow(ExamRuleViolation::class, 'add up to 8')
        ->and(fn () => $selection->saveBlueprint($exam, ['total_questions' => 10], adminUser()))->toThrow(ExamRuleViolation::class, 'each topic')
        ->and(fn () => $selection->saveBlueprint($exam, ['total_questions' => 10, 'topics' => [$algebra->id => 5, $quad->id => 5]], adminUser()))->toThrow(ExamRuleViolation::class, 'not both')
        ->and(fn () => $selection->saveBlueprint($exam, ['total_questions' => 8, 'topics' => [$algebra->id => 4, $geo->id => 4], 'difficulties' => ['easy' => 3, 'hard' => 3]], adminUser()))->toThrow(ExamRuleViolation::class, 'difficulty counts');

    $blueprint = $selection->saveBlueprint($exam, ['total_questions' => 8, 'topics' => [$algebra->id => 4, $geo->id => 4], 'difficulties' => ['easy' => 4, 'hard' => 4]], adminUser());
    expect($blueprint->topics)->toHaveCount(2)->and($blueprint->difficulties)->toHaveCount(2);
});

it('reports what is missing before publishing', function (): void {
    $exam = makeExam();

    expect(app(ExamReadiness::class)->problems($exam))->toContain('No questions are chosen yet.', 'No students are chosen to sit this examination. Choose a class or named students.');
    expect(fn () => app(PublishExamination::class)->handle($exam, adminUser()))->toThrow(ExamRuleViolation::class, 'not ready');
});

it('blocks publishing when the pool is too small or the counts cannot be met together', function (): void {
    $subject = questionSubject();
    foreach (range(1, 3) as $i) {
        approvedQuestion(['subject_id' => $subject->id, 'stem' => "Easy {$i} ".uniqid(), 'difficulty' => 'easy']);
    }

    $exam = makeExam(['selection_method' => 'automatic']);
    app(ManageExamCandidates::class)->saveSelection($exam, ['mode' => 'class_arm', 'arm_ids' => []], adminUser());
    enrolStudent(makeStudent(), $exam->schoolClass->arms()->first());

    app(ManageExamSelection::class)->saveBlueprint($exam, ['total_questions' => 5], adminUser());
    expect(app(ExamReadiness::class)->problems($exam)[0])->toContain('only 3 approved questions');

    app(ManageExamSelection::class)->saveBlueprint($exam, ['total_questions' => 3, 'difficulties' => ['hard' => 3]], adminUser());
    expect(app(ExamReadiness::class)->problems($exam)[0])->toContain('cannot meet these counts');

    app(ManageExamSelection::class)->saveBlueprint($exam, ['total_questions' => 3, 'difficulties' => ['easy' => 3]], adminUser());
    expect(app(ExamReadiness::class)->problems($exam))->toBe([]);
});

it('publishes: pins versions, creates assignments and freezes the definition', function (): void {
    ['exam' => $exam, 'students' => $students, 'questions' => $questions] = publishedExam([], 3, 3);

    expect($exam->status)->toBe('published')->and($exam->published_at)->not->toBeNull()
        ->and($exam->assignments()->count())->toBe(3)->and($exam->questions()->count())->toBe(3)
        ->and($exam->assignments()->pluck('student_id')->sort()->values()->all())->toBe(collect($students)->pluck('id')->sort()->values()->all());

    expect(fn () => app(SaveExamination::class)->handle($exam, ['title' => 'Changed'] + $exam->toArray(), adminUser()))->toThrow(ExamRuleViolation::class, 'draft')
        ->and(fn () => app(ManageExamSelection::class)->addQuestions($exam, [$questions[0]->id], adminUser()))->toThrow(ExamRuleViolation::class, 'draft')
        ->and(fn () => app(PublishExamination::class)->handle($exam, adminUser()))->toThrow(ExamRuleViolation::class, 'already published');
});

it('pins a question to the version approved at the moment of publishing', function (): void {
    $author = adminUser();
    $question = approvedQuestion(['subject_id' => questionSubject()->id], $author);
    $exam = makeExam();
    app(ManageExamSelection::class)->addQuestions($exam, [$question->id], $author);
    $before = $exam->questions()->first()->question_version_id;

    // A better version is approved after the question was chosen.
    app(SaveQuestion::class)->update($question, questionData(['subject_id' => questionSubject()->id, 'stem' => 'Reworded for the exam']), $author);
    $workflow = app(\App\Domain\QuestionBank\Actions\QuestionWorkflow::class);
    $workflow->submit($question->refresh(), $author);
    $workflow->startReview($question->refresh(), $author);
    $workflow->approve($question->refresh(), $author);

    enrolStudent(makeStudent(), $exam->schoolClass->arms()->first());
    app(ManageExamCandidates::class)->saveSelection($exam, ['mode' => 'class_arm', 'arm_ids' => []], $author);
    app(PublishExamination::class)->handle($exam, $author);

    $after = $exam->questions()->first();
    expect($after->question_version_id)->not->toBe($before)->and($after->version->stem)->toBe('<p>Reworded for the exam</p>');
});

it('freezes the pool of a drawn examination at publish time', function (): void {
    $subject = questionSubject();
    foreach (range(1, 6) as $i) {
        approvedQuestion(['subject_id' => $subject->id, 'stem' => "Pool {$i} ".uniqid()]);
    }

    $exam = makeExam(['selection_method' => 'automatic']);
    enrolStudent(makeStudent(), $exam->schoolClass->arms()->first());
    app(ManageExamCandidates::class)->saveSelection($exam, ['mode' => 'class_arm', 'arm_ids' => []], adminUser());
    app(ManageExamSelection::class)->saveBlueprint($exam, ['total_questions' => 4], adminUser());
    app(PublishExamination::class)->handle($exam, adminUser());

    expect($exam->questions()->count())->toBe(6)->and($exam->questions()->where('is_fixed', true)->count())->toBe(0);

    // A question approved later does not join the pool.
    approvedQuestion(['subject_id' => $subject->id, 'stem' => 'Late '.uniqid()]);
    expect($exam->questions()->count())->toBe(6);
});

it('assigns only the chosen arms, or only named students, and only people who are currently enrolled', function (): void {
    activeSession();
    $class = makeClass('JSS 2', ['A', 'B']);
    [$armA, $armB] = [$class->arms[0], $class->arms[1]];
    $inA = enrolStudent(makeStudent(), $armA)->student;
    $inB = enrolStudent(makeStudent(), $armB)->student;
    $notEnrolled = makeStudent();

    $exam = makeExam(['class' => $class]);
    $candidates = app(ManageExamCandidates::class);

    $candidates->saveSelection($exam, ['mode' => 'class_arm', 'arm_ids' => [$armA->id]], adminUser());
    expect($candidates->resolve($exam)->keys()->all())->toBe([$inA->id]);

    $candidates->saveSelection($exam, ['mode' => 'class_arm', 'arm_ids' => []], adminUser());
    expect($candidates->resolve($exam)->keys()->sort()->values()->all())->toBe(collect([$inA->id, $inB->id])->sort()->values()->all());

    $candidates->saveSelection($exam, ['mode' => 'individual', 'student_ids' => [$inB->id, $notEnrolled->id]], adminUser());
    expect($candidates->resolve($exam)->keys()->all())->toBe([$inB->id]);

    expect(fn () => $candidates->saveSelection($exam, ['mode' => 'individual', 'student_ids' => []], adminUser()))->toThrow(ExamRuleViolation::class, 'at least one')
        ->and(fn () => $candidates->saveSelection($exam, ['mode' => 'everyone'], adminUser()))->toThrow(ExamRuleViolation::class);
});

it('works out upcoming, ongoing and completed from the clock', function (): void {
    $exam = makeExam(['opens_at' => now()->addDay()->format('Y-m-d\TH:i'), 'closes_at' => now()->addDays(2)->format('Y-m-d\TH:i')]);
    expect($exam->phase())->toBe('draft');

    $exam->forceFill(['status' => 'published'])->save();
    expect($exam->phase())->toBe('upcoming')->and($exam->isOpenForStarting())->toBeFalse();

    $this->travel(30)->hours();
    expect($exam->refresh()->phase())->toBe('ongoing')->and($exam->isOpenForStarting())->toBeTrue();

    $this->travel(48)->hours();
    expect($exam->refresh()->phase())->toBe('completed')->and($exam->isOpenForStarting())->toBeFalse();

    $exam->forceFill(['status' => 'ended'])->save();
    expect($exam->phase())->toBe('completed');
});

it('deletes only a draft', function (): void {
    $draft = makeExam(['title' => 'Throwaway']);
    app(\App\Domain\Exams\Actions\ExamControl::class)->discardDraft($draft, adminUser());
    expect(Examination::query()->whereKey($draft->id)->exists())->toBeFalse();

    ['exam' => $published] = publishedExam();
    expect(fn () => app(\App\Domain\Exams\Actions\ExamControl::class)->discardDraft($published, adminUser()))->toThrow(ExamRuleViolation::class, 'draft');
    expect(ExamAssignment::query()->where('exam_id', $published->id)->exists())->toBeTrue();
});
