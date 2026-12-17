<?php

namespace App\Domain\QuestionBank\Actions;

use App\Domain\Audit\AuditLogger;
use App\Domain\Identity\Models\User;
use App\Domain\QuestionBank\Models\Question;
use App\Domain\QuestionBank\Models\QuestionReview;
use App\Domain\QuestionBank\Support\QuestionRuleViolation;
use App\Support\Profile\Profile;
use Illuminate\Support\Facades\DB;

/**
 * Moves a question through draft -> waiting for review -> approved (or changes requested).
 * Who may do each step is checked by the caller with permissions; the rules about the state
 * a question must be in, and about approving your own work, are enforced here.
 */
final class QuestionWorkflow
{
    public function __construct(private AuditLogger $audit) {}

    public function submit(Question $question, User $actor, ?string $note = null): Question
    {
        $this->assertWritable($question);

        if (! in_array($question->status, [Question::DRAFT, Question::CHANGES_REQUESTED], true)) {
            throw new QuestionRuleViolation('Only a draft, or a question that needs changes, can be sent for review.');
        }

        $this->assertComplete($question);

        return $this->move($question, Question::IN_REVIEW, QuestionReview::SUBMITTED, $note, $actor, 'question.submitted');
    }

    /** The author (or a reviewer) takes the question back out of review to keep editing. */
    public function withdraw(Question $question, User $actor): Question
    {
        $this->assertWritable($question);

        if ($question->status !== Question::IN_REVIEW) {
            throw new QuestionRuleViolation('This question is not waiting for review.');
        }

        $question->forceFill(['status' => Question::DRAFT])->save();
        $this->audit->record('question.withdrawn', 'question', $question->uuid, ['status' => Question::IN_REVIEW], ['status' => Question::DRAFT], $actor);

        return $question->refresh();
    }

    public function approve(Question $question, User $actor, ?string $note = null): Question
    {
        $this->assertWritable($question);

        if ($question->status !== Question::IN_REVIEW) {
            throw new QuestionRuleViolation('Only a question that is waiting for review can be approved.');
        }

        if ($question->created_by === $actor->id && ! $actor->can('questions.approve_own')) {
            throw new QuestionRuleViolation('You wrote this question, so someone else must approve it.');
        }

        $this->assertComplete($question);

        return DB::transaction(function () use ($question, $note, $actor): Question {
            $question->forceFill([
                'status' => Question::APPROVED,
                'approved_version_id' => $question->current_version_id,
                'approved_by' => $actor->id,
                'approved_at' => now(),
            ])->save();

            $this->review($question, QuestionReview::APPROVED, $note, $actor);
            $this->audit->record('question.approved', 'question', $question->uuid, null, [
                'version_id' => $question->approved_version_id,
                'rights_status' => $question->rights_status,
                'releasable' => $question->isRightsCleared(),
            ], $actor);

            return $question->refresh();
        });
    }

    public function requestChanges(Question $question, User $actor, string $note): Question
    {
        $this->assertWritable($question);

        if ($question->status !== Question::IN_REVIEW) {
            throw new QuestionRuleViolation('Only a question that is waiting for review can be sent back.');
        }

        if (trim($note) === '') {
            throw new QuestionRuleViolation('Say what needs to change, so the author knows what to fix.');
        }

        return $this->move($question, Question::CHANGES_REQUESTED, QuestionReview::CHANGES_REQUESTED, $note, $actor, 'question.changes_requested');
    }

    public function archive(Question $question, User $actor): Question
    {
        $this->assertWritable($question);

        if ($question->status === Question::ARCHIVED) {
            throw new QuestionRuleViolation('This question is already archived.');
        }

        $question->forceFill(['status' => Question::ARCHIVED])->save();
        $this->audit->record('question.archived', 'question', $question->uuid, null, ['status' => Question::ARCHIVED], $actor);

        return $question->refresh();
    }

    public function restore(Question $question, User $actor): Question
    {
        $this->assertWritable($question);

        if ($question->status !== Question::ARCHIVED) {
            throw new QuestionRuleViolation('Only an archived question can be restored.');
        }

        // A question goes back to approved only if its newest version is the approved one.
        $status = $question->currentVersionIsApproved() ? Question::APPROVED : Question::DRAFT;
        $question->forceFill(['status' => $status])->save();
        $this->audit->record('question.restored', 'question', $question->uuid, null, ['status' => $status], $actor);

        return $question->refresh();
    }

    private function move(Question $question, string $status, string $decision, ?string $note, User $actor, string $event): Question
    {
        return DB::transaction(function () use ($question, $status, $decision, $note, $actor, $event): Question {
            $before = $question->status;
            $question->forceFill(['status' => $status])->save();
            $this->review($question, $decision, $note, $actor);
            $this->audit->record($event, 'question', $question->uuid, ['status' => $before], ['status' => $status], $actor);

            return $question->refresh();
        });
    }

    private function review(Question $question, string $decision, ?string $note, User $actor): void
    {
        QuestionReview::query()->create([
            'question_id' => $question->id,
            'version_id' => $question->current_version_id,
            'actor_id' => $actor->id,
            'decision' => $decision,
            'note' => $note !== null && trim($note) !== '' ? mb_substr(trim($note), 0, 2000) : null,
            'decided_at' => now(),
        ]);
    }

    /** Questions that came from the central bank are changed centrally only. */
    private function assertWritable(Question $question): void
    {
        if ($question->isCentralOrigin() && Profile::current()->isSchool()) {
            throw new QuestionRuleViolation('Questions from the central bank cannot be changed here. Make your own copy instead.');
        }
    }

    private function assertComplete(Question $question): void
    {
        $version = $question->currentVersion()->with(['options', 'answerKey'])->first();

        if ($version === null || $version->options->count() < Question::MIN_OPTIONS || $version->correctLabel() === null) {
            throw new QuestionRuleViolation('The question needs its text, at least two options and a correct answer.');
        }
    }
}
