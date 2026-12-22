<?php

namespace App\Domain\QuestionBank\Support;

use App\Domain\QuestionBank\Models\QuestionVersion;

/**
 * SHA-256 of a version's canonical content (stem, options, answers, marks). Set when a version is
 * submitted; re-checked when a release is packaged and installed to prove nothing was altered.
 */
final class ContentHash
{
    public static function for(QuestionVersion $version): string
    {
        $version->loadMissing(['options', 'answer']);

        $canonical = [
            'stem' => $version->stem,
            'content_format' => $version->content_format,
            'max_marks' => number_format((float) $version->max_marks, 2, '.', ''),
            'options' => $version->options->sortBy('position')->map(fn ($o) => [
                'uuid' => $o->uuid, 'position' => (int) $o->position, 'content' => $o->content, 'content_format' => $o->content_format,
            ])->values()->all(),
            'answer' => [
                'option_uuid' => $version->options->firstWhere('id', $version->answer?->option_id)?->uuid,
                'expected_answer' => $version->answer?->expected_answer,
                'rubric' => $version->answer?->rubric_json,
                'alternatives' => $version->answer?->alternatives_json,
            ],
        ];

        return hash('sha256', (string) json_encode($canonical, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
    }
}
