<?php

namespace App\Domain\QuestionBank\Actions;

use App\Domain\Audit\AuditLogger;
use App\Domain\Identity\Models\User;
use App\Domain\QuestionBank\Models\Question;
use App\Domain\QuestionBank\Models\QuestionAnswerKey;
use App\Domain\QuestionBank\Models\QuestionOption;
use App\Domain\QuestionBank\Models\QuestionVersion;
use App\Domain\QuestionBank\Support\QuestionRuleViolation;
use App\Support\Profile\Profile;
use Illuminate\Support\Facades\DB;

/**
 * "Edit" on a central question in a school: the central question is left exactly as it is
 * and the school gets its own editable copy, as a new draft that remembers where it came from.
 */
final class ForkQuestion
{
    public function __construct(private AuditLogger $audit, private QuestionMediaStore $media) {}

    public function fork(Question $source, User $actor): Question
    {
        if (! Profile::current()->isSchool() || ! $source->isCentralOrigin()) {
            throw new QuestionRuleViolation('Only questions that came from the central bank can be copied this way.');
        }

        if ($source->approved_version_id === null) {
            throw new QuestionRuleViolation('This question has no approved version to copy.');
        }

        // Asking twice gives the same copy back instead of piling up duplicates.
        $existing = Question::query()
            ->where('forked_from_uuid', $source->uuid)
            ->where('created_by', $actor->id)
            ->where('status', '!=', Question::ARCHIVED)
            ->first();

        if ($existing !== null) {
            return $existing;
        }

        return DB::transaction(function () use ($source, $actor): Question {
            $from = QuestionVersion::query()->with(['options', 'answerKey', 'media'])->findOrFail($source->approved_version_id);

            $copy = Question::query()->create([
                'origin' => Question::ORIGIN_LOCAL,
                'forked_from_uuid' => $source->uuid,
                'subject_id' => $source->subject_id,
                'topic_id' => $source->topic_id,
                'education_level_id' => $source->education_level_id,
                'question_type' => $source->question_type,
                'difficulty' => $source->difficulty,
                'status' => Question::DRAFT,
                'rights_status' => $source->rights_status,
                'source_type' => $source->source_type,
                'source_reference' => $source->source_reference,
                'source_year' => $source->source_year,
                'author_name' => $source->author_name,
                'created_by' => $actor->id,
            ]);

            $version = QuestionVersion::query()->create([
                'question_id' => $copy->id,
                'version_number' => 1,
                'stem' => $from->stem,
                'stem_hash' => $from->stem_hash,
                'explanation' => $from->explanation,
                'created_by' => $actor->id,
            ]);

            $newCorrect = null;

            foreach ($from->options as $option) {
                $new = QuestionOption::query()->create([
                    'version_id' => $version->id,
                    'label' => $option->label,
                    'body' => $option->body,
                    'sort_order' => $option->sort_order,
                ]);

                if ($from->answerKey?->option_id === $option->id) {
                    $newCorrect = $new->id;
                }
            }

            QuestionAnswerKey::query()->create(['version_id' => $version->id, 'option_id' => $newCorrect]);

            foreach ($from->media as $media) {
                $this->media->copy($media, $version);
            }

            $copy->forceFill(['current_version_id' => $version->id])->save();

            $this->audit->record('question.forked', 'question', $copy->uuid, null, ['forked_from' => $source->uuid], $actor);

            return $copy->refresh();
        });
    }
}
