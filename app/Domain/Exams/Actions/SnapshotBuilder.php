<?php

namespace App\Domain\Exams\Actions;

use App\Domain\Exams\Models\ExamAttempt;
use App\Domain\Exams\Models\ExamAttemptKey;
use App\Domain\Exams\Models\ExamAttemptQuestion;
use App\Domain\QuestionBank\Models\QuestionVersion;
use App\Domain\QuestionBank\Support\ContentHash;
use Illuminate\Support\Str;

/**
 * Copies the drawn question versions into the attempt. From here on the attempt does not depend on
 * the question bank, so later edits, retirements or releases cannot change what a candidate saw.
 * Candidate-facing content goes in exam_attempt_questions; the answer key goes in its own server-only table.
 */
final class SnapshotBuilder
{
    /** @param list<array{version_id: int, marks: float}> $drawn @return float total marks */
    public function build(ExamAttempt $attempt, array $drawn, bool $randomizeOptions): float
    {
        $versions = QuestionVersion::query()->with(['question', 'options', 'answer', 'explanation', 'media'])
            ->whereIn('id', array_column($drawn, 'version_id'))->get()->keyBy('id');

        $total = 0.0;

        foreach (array_values($drawn) as $index => $pick) {
            $version = $versions[$pick['version_id']];
            $options = $version->options->values();

            if ($randomizeOptions) {
                $options = $options->shuffle()->values();
            }

            $optionUuidById = $version->options->pluck('uuid', 'id');

            $snapshot = ExamAttemptQuestion::query()->create([
                'attempt_id' => $attempt->id,
                'position' => $index + 1,
                'question_uuid' => $version->question->uuid,
                'question_version_uuid' => $version->uuid,
                'version_no' => $version->version_no,
                'source_content_hash' => $version->content_hash ?? ContentHash::for($version),
                'question_type' => $version->question->question_type,
                'stem' => $version->stem,
                'content_format' => $version->content_format,
                'max_marks' => $pick['marks'],
                'options_json' => $options->map(fn ($o, $i) => ['uuid' => $o->uuid, 'position' => $i + 1, 'content' => $o->content, 'content_format' => $o->content_format])->all(),
                'media_json' => $version->media->filter(fn ($m) => in_array($m->role, ['stem', 'option'], true))->map(fn ($m) => [
                    'uuid' => (string) ($m->uuid ?? Str::uuid()), 'role' => $m->role, 'option_uuid' => $m->option_id === null ? null : ($optionUuidById[$m->option_id] ?? null),
                    'path' => $m->path, 'mime_type' => $m->mime_type, 'sha256' => $m->sha256, 'alt_text' => $m->alt_text,
                ])->values()->all(),
            ]);

            ExamAttemptKey::query()->create([
                'attempt_question_id' => $snapshot->id,
                'correct_option_uuid' => $version->answer?->option_id === null ? null : ($optionUuidById[$version->answer->option_id] ?? null),
                'expected_answer' => $version->answer?->expected_answer,
                'rubric_json' => $version->answer?->rubric_json,
                'alternatives_json' => $version->answer?->alternatives_json,
                'marks' => $pick['marks'],
                'explanation_snapshot' => $version->explanation?->explanation,
            ]);

            $total += $pick['marks'];
        }

        return $total;
    }
}
