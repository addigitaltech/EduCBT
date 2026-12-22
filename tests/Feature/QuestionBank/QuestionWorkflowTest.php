<?php

use App\Domain\Audit\Models\AuditLog;
use App\Domain\QuestionBank\Actions\QuestionWorkflow;
use App\Domain\QuestionBank\Actions\SaveQuestion;
use App\Domain\QuestionBank\Models\Question;
use App\Domain\QuestionBank\Models\QuestionVersion;
use App\Domain\QuestionBank\Support\QuestionRuleViolation;

it('moves a question through the whole workflow and audits each step', function (): void {
    $author = userWith(['questions.view', 'questions.manage']);
    $reviewer = userWith(['questions.view', 'questions.view_all', 'questions.review']);
    $workflow = app(QuestionWorkflow::class);
    $question = makeQuestion([], $author);

    $workflow->submit($question, $author, 'Ready');
    expect($question->refresh()->status)->toBe('submitted');

    $workflow->startReview($question, $reviewer);
    expect($question->refresh()->status)->toBe('in_review');

    $workflow->approve($question, $reviewer, 'Good');
    $question->refresh();

    expect($question->status)->toBe('approved')->and($question->published_version_no)->toBe(1)
        ->and(currentVersion($question)->status)->toBe('approved')->and(currentVersion($question)->approved_at)->not->toBeNull();

    $actions = AuditLog::query()->where('entity_uuid', $question->uuid)->pluck('action')->all();
    expect($actions)->toContain('question.created', 'question.submitted', 'question.review_started', 'question.approved');
    expect(AuditLog::query()->where('action', 'question.approved')->value('after_json')['note'])->toBe('Good');
});

it('only allows each step from the right state', function (): void {
    $author = adminUser();
    $workflow = app(QuestionWorkflow::class);
    $draft = makeQuestion([], $author);

    expect(fn () => $workflow->startReview($draft, adminUser()))->toThrow(QuestionRuleViolation::class)
        ->and(fn () => $workflow->approve($draft, adminUser()))->toThrow(QuestionRuleViolation::class)
        ->and(fn () => $workflow->requestChanges($draft, adminUser(), 'x'))->toThrow(QuestionRuleViolation::class)
        ->and(fn () => $workflow->reject($draft, adminUser(), 'x'))->toThrow(QuestionRuleViolation::class)
        ->and(fn () => $workflow->retire($draft, $author))->toThrow(QuestionRuleViolation::class, 'approved question');

    $workflow->submit($draft, $author);
    expect(fn () => $workflow->submit($draft->refresh(), $author))->toThrow(QuestionRuleViolation::class)
        ->and(fn () => $workflow->approve($draft->refresh(), adminUser()))->toThrow(QuestionRuleViolation::class, 'in review');
});

it('does not let people approve their own question unless they hold the extra permission', function (): void {
    $workflow = app(QuestionWorkflow::class);
    $both = userWith(['questions.view', 'questions.manage', 'questions.review']);
    $question = makeQuestion([], $both);
    $workflow->submit($question, $both);
    $workflow->startReview($question->refresh(), $both);

    expect(fn () => $workflow->approve($question->refresh(), $both))->toThrow(QuestionRuleViolation::class, 'someone else must approve');

    $trusted = userWith(['questions.view', 'questions.manage', 'questions.review', 'questions.approve_own']);
    $mine = makeQuestion(['stem' => 'Trusted author question'], $trusted);
    $workflow->submit($mine, $trusted);
    $workflow->startReview($mine->refresh(), $trusted);

    expect($workflow->approve($mine->refresh(), $trusted)->status)->toBe('approved');
});

it('needs a note to send a question back or to reject it', function (): void {
    $workflow = app(QuestionWorkflow::class);
    $question = inReviewQuestion();

    expect(fn () => $workflow->requestChanges($question, adminUser(), '  '))->toThrow(QuestionRuleViolation::class, 'what needs to change')
        ->and(fn () => $workflow->reject($question, adminUser(), ''))->toThrow(QuestionRuleViolation::class, 'why');

    $workflow->requestChanges($question, adminUser(), 'Option C is ambiguous');
    expect($question->refresh()->status)->toBe('correction_requested');

    expect(fn () => $workflow->submit($question, adminUser()))->toThrow(QuestionRuleViolation::class, 'new version');
});

it('lets the author fix a question that was sent back and submit the new version', function (): void {
    $author = adminUser();
    $workflow = app(QuestionWorkflow::class);
    $question = inReviewQuestion([], $author);
    $workflow->requestChanges($question, adminUser(), 'Fix option C');

    app(SaveQuestion::class)->update($question->refresh(), questionData(['options' => ['3', '4', 'Five', '6']]), $author);
    $workflow->submit($question->refresh(), $author);

    expect($question->refresh()->status)->toBe('submitted')->and($question->current_version_no)->toBe(2)->and(currentVersion($question)->status)->toBe('submitted');
});

it('rejects a question and freezes the decision', function (): void {
    $workflow = app(QuestionWorkflow::class);
    $question = inReviewQuestion();

    $workflow->reject($question, adminUser(), 'Not suitable for this level');

    expect($question->refresh()->status)->toBe('rejected')->and(currentVersion($question)->status)->toBe('rejected');
    expect(fn () => app(SaveQuestion::class)->update($question, questionData(), adminUser()))->toThrow(QuestionRuleViolation::class, 'rejected');
});

it('re-approving a new version replaces the published version', function (): void {
    $author = adminUser();
    $workflow = app(QuestionWorkflow::class);
    $question = approvedQuestion([], $author);

    app(SaveQuestion::class)->update($question, questionData(['stem' => 'Second version text']), $author);
    $workflow->submit($question->refresh(), $author);
    $workflow->startReview($question->refresh(), $author);
    $workflow->approve($question->refresh(), $author);

    $question->refresh();
    expect($question->published_version_no)->toBe(2)->and($question->status)->toBe('approved')
        ->and(QuestionVersion::query()->where('question_id', $question->id)->where('version_no', 1)->value('status'))->toBe('superseded');
});

it('retires an approved question and never deletes it', function (): void {
    $workflow = app(QuestionWorkflow::class);
    $question = approvedQuestion();

    $workflow->retire($question, adminUser());

    expect($question->refresh()->status)->toBe('retired')->and(currentVersion($question)->status)->toBe('retired');
    expect(fn () => $workflow->discard($question, adminUser()))->toThrow(QuestionRuleViolation::class, 'never submitted');
    expect(fn () => app(SaveQuestion::class)->update($question, questionData(), adminUser()))->toThrow(QuestionRuleViolation::class, 'retired');
});

it('deletes a draft that was never submitted, and refuses to delete anything else', function (): void {
    $workflow = app(QuestionWorkflow::class);
    $draft = makeQuestion(['stem' => 'Throwaway '.uniqid()]);
    $kept = approvedQuestion(['stem' => 'Kept '.uniqid()]);

    $workflow->discard($draft, adminUser());

    expect(Question::query()->whereKey($draft->id)->exists())->toBeFalse()
        ->and(QuestionVersion::query()->where('question_id', $draft->id)->exists())->toBeFalse();
    expect(fn () => $workflow->discard($kept, adminUser()))->toThrow(QuestionRuleViolation::class);
});

it('refuses every workflow step on a locked question', function (): void {
    skipUnlessSchool();
    $central = centralQuestion();
    $workflow = app(QuestionWorkflow::class);

    expect(fn () => $workflow->retire($central, adminUser()))->toThrow(QuestionRuleViolation::class, 'central bank')
        ->and(fn () => $workflow->submit($central, adminUser()))->toThrow(QuestionRuleViolation::class, 'central bank');
});
