<?php

namespace App\Domain\QuestionBank\Actions;

use App\Domain\Audit\AuditLogger;
use App\Domain\Identity\Models\User;
use App\Domain\QuestionBank\Models\Question;
use App\Domain\QuestionBank\Models\QuestionAnswer;
use App\Domain\QuestionBank\Models\QuestionExaminationMapping;
use App\Domain\QuestionBank\Models\QuestionExplanation;
use App\Domain\QuestionBank\Models\QuestionMedia;
use App\Domain\QuestionBank\Models\QuestionOption;
use App\Domain\QuestionBank\Models\QuestionVersion;
use App\Domain\QuestionBank\Support\ContentHash;
use App\Domain\QuestionBank\Support\QuestionRuleViolation;
use Illuminate\Support\Facades\DB;

/**
 * draft -> submitted -> in_review -> approved | rejected | correction_requested.
 * correction_requested -> draft happens by saving (a new version). approved -> retired.
 * Submitting freezes the current version and fixes its content hash. Every transition is audited.
 * Who may do each step is checked by the caller with permissions; the state rules, the
 * "someone else must approve" rule and the locked-question rule are enforced here.
 */
final class QuestionWorkflow
{
    public function __construct(private AuditLogger $audit, private QuestionMediaStore $media) {}

    public function submit(Question $question, User $actor, ?string $note = null): Question
    {
        $this->assertNotLocked($question);

        if (! in_array($question->status, [Question::DRAFT, Question::CORRECTION_REQUESTED], true)) {
            throw new QuestionRuleViolation('Only a draft can be submitted for review.');
        }

        $version = $this->current($question);

        if (! $version->isDraft()) {
            throw new QuestionRuleViolation('Save your changes first: this question needs a new version before it can be submitted again.');
        }

        $this->assertComplete($question, $version);

        return DB::transaction(function () use ($question, $version, $actor, $note): Question {
            $version->forceFill([
                'status' => QuestionVersion::SUBMITTED,
                'submitted_at' => now(),
                'provenance_snapshot' => [
                    'origin' => $question->origin,
                    'source_type' => $question->source_type,
                    'source_citation' => $question->source_citation,
                    'source_year' => $question->source_year,
                    'contributor_name' => $question->contributor_name,
                    'rights_status' => $question->rights_status,
                    'rights_notes' => $question->rights_notes,
                ],
                'content_hash' => ContentHash::for($version),
            ])->save();

            return $this->move($question, Question::SUBMITTED, 'question.submitted', $actor, $note);
        });
    }

    public function startReview(Question $question, User $actor): Question
    {
        $this->assertNotLocked($question);
        $this->assertStatus($question, Question::SUBMITTED, 'Only a submitted question can go into review.');

        return $this->move($question, Question::IN_REVIEW, 'question.review_started', $actor, null);
    }

    public function approve(Question $question, User $actor, ?string $note = null): Question
    {
        $this->assertNotLocked($question);
        $this->assertStatus($question, Question::IN_REVIEW, 'Only a question that is in review can be approved.');

        if ($question->created_by === $actor->id && ! $actor->can('questions.approve_own')) {
            throw new QuestionRuleViolation('You wrote this question, so someone else must approve it.');
        }

        return DB::transaction(function () use ($question, $actor, $note): Question {
            $version = $this->current($question);

            QuestionVersion::query()->where('question_id', $question->id)->where('status', QuestionVersion::APPROVED)
                ->where('id', '!=', $version->id)->update(['status' => QuestionVersion::SUPERSEDED]);

            $version->forceFill(['status' => QuestionVersion::APPROVED, 'approved_at' => now()])->save();
            $question->forceFill(['published_version_no' => $version->version_no])->save();

            return $this->move($question, Question::APPROVED, 'question.approved', $actor, $note, [
                'version_no' => $version->version_no,
                'rights_status' => $question->rights_status,
                'releasable' => $question->isRightsCleared(),
            ]);
        });
    }

    public function requestChanges(Question $question, User $actor, string $note): Question
    {
        $this->assertNotLocked($question);
        $this->assertStatus($question, Question::IN_REVIEW, 'Only a question that is in review can be sent back.');
        $this->requireNote($note, 'Say what needs to change, so the author knows what to fix.');

        return $this->move($question, Question::CORRECTION_REQUESTED, 'question.correction_requested', $actor, $note);
    }

    public function reject(Question $question, User $actor, string $note): Question
    {
        $this->assertNotLocked($question);
        $this->assertStatus($question, Question::IN_REVIEW, 'Only a question that is in review can be rejected.');
        $this->requireNote($note, 'Say why the question is rejected.');

        return DB::transaction(function () use ($question, $actor, $note): Question {
            $this->current($question)->forceFill(['status' => QuestionVersion::REJECTED])->save();

            return $this->move($question, Question::REJECTED, 'question.rejected', $actor, $note);
        });
    }

    /** An approved question is retired, never deleted. It can no longer enter a release. */
    public function retire(Question $question, User $actor): Question
    {
        $this->assertNotLocked($question);
        $this->assertStatus($question, Question::APPROVED, 'Only an approved question can be retired.');

        return DB::transaction(function () use ($question, $actor): Question {
            QuestionVersion::query()->where('question_id', $question->id)->where('status', QuestionVersion::APPROVED)->update(['status' => QuestionVersion::RETIRED]);

            return $this->move($question, Question::RETIRED, 'question.retired', $actor, null);
        });
    }

    /** Only a question that was never submitted can be deleted. */
    public function discard(Question $question, User $actor): void
    {
        $this->assertNotLocked($question);

        $frozen = QuestionVersion::query()->where('question_id', $question->id)->where('status', '!=', QuestionVersion::DRAFT)->exists();

        if ($question->status !== Question::DRAFT || $frozen) {
            throw new QuestionRuleViolation('Only a draft that was never submitted can be deleted. Retire an approved question instead.');
        }

        DB::transaction(function () use ($question, $actor): void {
            $versionIds = QuestionVersion::query()->where('question_id', $question->id)->pluck('id');

            QuestionMedia::query()->whereIn('version_id', $versionIds)->get()->each(fn (QuestionMedia $m) => $this->media->remove($m));
            QuestionAnswer::query()->whereIn('version_id', $versionIds)->delete();
            QuestionExplanation::query()->whereIn('version_id', $versionIds)->delete();
            QuestionOption::query()->whereIn('version_id', $versionIds)->delete();
            QuestionExaminationMapping::query()->where('question_id', $question->id)->delete();
            QuestionVersion::query()->where('question_id', $question->id)->delete();
            $question->delete();

            $this->audit->record('question.deleted', 'question', $question->uuid, null, null, $actor);
        });
    }

    /** @param array<string, mixed>|null $extra */
    private function move(Question $question, string $status, string $event, User $actor, ?string $note, ?array $extra = null): Question
    {
        $before = $question->status;
        $question->forceFill(['status' => $status])->save();

        $after = ['status' => $status] + ($extra ?? []);

        if ($note !== null && trim($note) !== '') {
            $after['note'] = mb_substr(trim($note), 0, 2000);
        }

        $this->audit->record($event, 'question', $question->uuid, ['status' => $before], $after, $actor);

        return $question->refresh();
    }

    private function current(Question $question): QuestionVersion
    {
        return QuestionVersion::query()->with(['options', 'answer'])
            ->where('question_id', $question->id)->where('version_no', $question->current_version_no)->firstOrFail();
    }

    /** Locked (central release) questions are changed centrally only. */
    private function assertNotLocked(Question $question): void
    {
        if ($question->is_locked) {
            throw new QuestionRuleViolation('Questions from the central bank cannot be changed here. Make your own copy instead.');
        }
    }

    private function assertStatus(Question $question, string $status, string $message): void
    {
        if ($question->status !== $status) {
            throw new QuestionRuleViolation($message);
        }
    }

    private function requireNote(string $note, string $message): void
    {
        if (trim($note) === '') {
            throw new QuestionRuleViolation($message);
        }
    }

    private function assertComplete(Question $question, QuestionVersion $version): void
    {
        if (trim((string) $version->stem) === '') {
            throw new QuestionRuleViolation('The question needs its text.');
        }

        if ($question->isObjective() && ($version->options->count() < Question::MIN_OPTIONS || $version->answer?->option_id === null)) {
            throw new QuestionRuleViolation('The question needs at least two options and a correct answer.');
        }
    }
}
