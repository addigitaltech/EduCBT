<?php

use App\Domain\QuestionBank\Actions\QuestionWorkflow;
use App\Domain\QuestionBank\Actions\SaveQuestion;
use App\Domain\QuestionBank\Models\QuestionReview;
use App\Domain\QuestionBank\Support\QuestionRuleViolation;

it('moves a question from draft to review to approved and records each step', function (): void {
    $author = userWith(['questions.view', 'questions.manage']);
    $reviewer = userWith(['questions.view', 'questions.view_all', 'questions.review']);
    $workflow = app(QuestionWorkflow::class);
    $question = makeQuestion([], $author);

    $workflow->submit($question, $author, 'Ready');
    expect($question->refresh()->status)->toBe('in_review');

    $workflow->approve($question, $reviewer, 'Good');
    $question->refresh();

    expect($question->status)->toBe('approved')
        ->and($question->approved_version_id)->toBe($question->current_version_id)
        ->and($question->approved_by)->toBe($reviewer->id)
        ->and(QuestionReview::query()->where('question_id', $question->id)->pluck('decision')->sort()->values()->all())->toBe(['approved', 'submitted']);
});

it('does not let people approve their own question unless they hold the extra permission', function (): void {
    $workflow = app(QuestionWorkflow::class);
    $both = userWith(['questions.view', 'questions.manage', 'questions.review']);
    $question = makeQuestion([], $both);
    $workflow->submit($question, $both);

    expect(fn () => $workflow->approve($question->refresh(), $both))->toThrow(QuestionRuleViolation::class, 'someone else must approve');

    $trusted = userWith(['questions.view', 'questions.manage', 'questions.review', 'questions.approve_own']);
    $mine = makeQuestion(['stem' => 'Trusted author question'], $trusted);
    $workflow->submit($mine, $trusted);

    expect($workflow->approve($mine->refresh(), $trusted)->status)->toBe('approved');
});

it('needs a note when sending a question back, and the author can then fix and resend it', function (): void {
    $author = adminUser();
    $workflow = app(QuestionWorkflow::class);
    $question = makeQuestion([], $author);
    $workflow->submit($question, $author);

    expect(fn () => $workflow->requestChanges($question->refresh(), adminUser(), '  '))->toThrow(QuestionRuleViolation::class, 'what needs to change');

    $workflow->requestChanges($question->refresh(), adminUser(), 'Option C is ambiguous');
    expect($question->refresh()->status)->toBe('changes_requested');

    $workflow->submit($question, $author);
    expect($question->refresh()->status)->toBe('in_review');
});

it('only allows each step from the right state', function (): void {
    $author = adminUser();
    $workflow = app(QuestionWorkflow::class);
    $draft = makeQuestion([], $author);

    expect(fn () => $workflow->approve($draft, adminUser()))->toThrow(QuestionRuleViolation::class)
        ->and(fn () => $workflow->requestChanges($draft, adminUser(), 'x'))->toThrow(QuestionRuleViolation::class)
        ->and(fn () => $workflow->withdraw($draft, $author))->toThrow(QuestionRuleViolation::class)
        ->and(fn () => $workflow->restore($draft, $author))->toThrow(QuestionRuleViolation::class);

    $workflow->submit($draft, $author);
    expect(fn () => $workflow->submit($draft->refresh(), $author))->toThrow(QuestionRuleViolation::class);
});

it('lets the author take a question back out of review', function (): void {
    $author = adminUser();
    $workflow = app(QuestionWorkflow::class);
    $question = makeQuestion([], $author);
    $workflow->submit($question, $author);

    expect($workflow->withdraw($question->refresh(), $author)->status)->toBe('draft');
});

it('archives and restores, returning an approved question to approved', function (): void {
    $workflow = app(QuestionWorkflow::class);
    $question = approvedQuestion();

    $workflow->archive($question, adminUser());
    expect($question->refresh()->status)->toBe('archived');

    $workflow->restore($question, adminUser());
    expect($question->refresh()->status)->toBe('approved');
});

it('re-approving a new version replaces the approved version', function (): void {
    $author = adminUser();
    $workflow = app(QuestionWorkflow::class);
    $question = approvedQuestion([], $author);
    $first = $question->approved_version_id;

    app(SaveQuestion::class)->update($question, questionData(['stem' => 'Second version text']), $author);
    $workflow->submit($question->refresh(), $author);
    $workflow->approve($question->refresh(), $author);

    $question->refresh();
    expect($question->approved_version_id)->not->toBe($first)->and($question->approved_version_id)->toBe($question->current_version_id);
});
