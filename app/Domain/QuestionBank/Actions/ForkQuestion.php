<?php

namespace App\Domain\QuestionBank\Actions;

use App\Domain\Audit\AuditLogger;
use App\Domain\Identity\Models\User;
use App\Domain\QuestionBank\Models\Question;
use App\Domain\QuestionBank\Models\QuestionAnswer;
use App\Domain\QuestionBank\Models\QuestionExaminationMapping;
use App\Domain\QuestionBank\Models\QuestionExplanation;
use App\Domain\QuestionBank\Models\QuestionOption;
use App\Domain\QuestionBank\Models\QuestionVersion;
use App\Domain\QuestionBank\Support\QuestionRuleViolation;
use App\Support\Profile\Profile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * "Edit" on a locked central question in a school: the central question is left exactly as it is
 * and the school gets its own editable copy (new UUIDs), as a new draft that remembers its source.
 */
final class ForkQuestion
{
    public function __construct(private AuditLogger $audit, private QuestionMediaStore $media) {}

    public function fork(Question $source, User $actor): Question
    {
        if (! Profile::current()->isSchool() || ! $source->is_locked) {
            throw new QuestionRuleViolation('Only locked questions that came from the central bank can be copied this way.');
        }

        if ($source->published_version_no === null) {
            throw new QuestionRuleViolation('This question has no approved version to copy.');
        }

        // Asking twice gives the same copy back instead of piling up duplicates.
        $existing = Question::query()
            ->where('forked_from_uuid', $source->uuid)
            ->where('created_by', $actor->id)
            ->where('status', '!=', Question::RETIRED)
            ->first();

        if ($existing !== null) {
            return $existing;
        }

        return DB::transaction(function () use ($source, $actor): Question {
            $from = QuestionVersion::query()->with(['options', 'answer', 'explanation', 'media'])
                ->where('question_id', $source->id)->where('version_no', $source->published_version_no)->firstOrFail();

            $copy = Question::query()->create([
                'origin' => Question::ORIGIN_LOCAL,
                'forked_from_uuid' => $source->uuid,
                'forked_from_version_no' => $source->published_version_no,
                'subject_id' => $source->subject_id,
                'topic_id' => $source->topic_id,
                'education_level_id' => $source->education_level_id,
                'question_type' => $source->question_type,
                'difficulty' => $source->difficulty,
                'status' => Question::DRAFT,
                'current_version_no' => 1,
                'source_type' => $source->source_type,
                'source_citation' => $source->source_citation,
                'source_year' => $source->source_year,
                'contributor_name' => $source->contributor_name,
                'rights_status' => $source->rights_status,
                'rights_notes' => $source->rights_notes,
                'is_locked' => false,
                'created_by' => $actor->id,
            ]);

            $version = QuestionVersion::query()->create([
                'question_id' => $copy->id,
                'version_no' => 1,
                'stem' => $from->stem,
                'content_format' => $from->content_format,
                'max_marks' => $from->max_marks,
                'status' => QuestionVersion::DRAFT,
                'change_note' => 'Copied from the central bank',
                'created_by' => $actor->id,
            ]);

            $map = [];
            $newCorrect = null;

            foreach ($from->options as $option) {
                $new = QuestionOption::query()->create([
                    'uuid' => (string) Str::uuid(), 'version_id' => $version->id, 'position' => $option->position,
                    'content' => $option->content, 'content_format' => $option->content_format,
                ]);
                $map[$option->id] = $new->id;

                if ($from->answer?->option_id === $option->id) {
                    $newCorrect = $new->id;
                }
            }

            QuestionAnswer::query()->create([
                'version_id' => $version->id,
                'option_id' => $newCorrect,
                'expected_answer' => $from->answer?->expected_answer,
                'rubric_json' => $from->answer?->rubric_json,
                'alternatives_json' => $from->answer?->alternatives_json,
            ]);

            if ($from->explanation !== null) {
                QuestionExplanation::query()->create([
                    'version_id' => $version->id,
                    'explanation' => $from->explanation->explanation,
                    'marking_guide' => $from->explanation->marking_guide,
                    'content_format' => $from->explanation->content_format,
                ]);
            }

            foreach ($from->media as $media) {
                $this->media->copy($media, $version, $media->option_id === null ? null : ($map[$media->option_id] ?? null));
            }

            foreach (QuestionExaminationMapping::query()->where('question_id', $source->id)->get() as $mapping) {
                QuestionExaminationMapping::query()->create([
                    'question_id' => $copy->id, 'category_id' => $mapping->category_id,
                    'exam_year' => $mapping->exam_year, 'paper_reference' => $mapping->paper_reference,
                ]);
            }

            $this->audit->record('question.forked', 'question', $copy->uuid, null, [
                'forked_from' => $source->uuid, 'forked_from_version_no' => $source->published_version_no,
            ], $actor);

            return $copy->refresh();
        });
    }
}
