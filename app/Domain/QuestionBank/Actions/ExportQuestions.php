<?php

namespace App\Domain\QuestionBank\Actions;

use App\Domain\Audit\AuditLogger;
use App\Domain\Identity\Models\User;
use App\Domain\QuestionBank\Models\Question;
use App\Domain\QuestionBank\Support\QuestionQuery;
use App\Support\CsvCell;

/** Writes the questions a person may see (and has filtered to) as CSV, answers included. */
final class ExportQuestions
{
    public const HEADERS = [
        'Subject', 'Category', 'Topic', 'Difficulty', 'Status', 'Rights', 'Question',
        'Option A', 'Option B', 'Option C', 'Option D', 'Option E', 'Option F', 'Correct', 'Explanation',
        'Source type', 'Source reference', 'Source year', 'Author', 'Version', 'Origin', 'ID',
    ];

    public function __construct(private QuestionQuery $queries, private AuditLogger $audit) {}

    /** @param array<string, mixed> $filters @param resource $out */
    public function write(User $user, array $filters, $out): int
    {
        fwrite($out, "\xEF\xBB\xBF");
        fputcsv($out, self::HEADERS, ',', '"', '\\');

        $count = 0;

        $this->queries->build($user, $filters)
            ->with(['subject', 'topic.parent', 'currentVersion.options', 'currentVersion.answerKey'])
            ->orderBy('subject_id')->orderBy('id')
            ->chunk(200, function ($questions) use ($out, &$count): void {
                foreach ($questions as $question) {
                    fputcsv($out, $this->row($question), ',', '"', '\\');
                    $count++;
                }
            });

        $this->audit->record('question.exported', 'question', null, null, ['rows' => $count, 'filters' => $filters], $user);

        return $count;
    }

    /** @return list<string> */
    private function row(Question $question): array
    {
        $version = $question->currentVersion;
        $options = $version?->options->pluck('body', 'label')->all() ?? [];
        $topic = $question->topic;
        $category = $topic?->parent?->name ?? ($topic?->isCategory() ? $topic->name : '');
        $topicName = $topic !== null && ! $topic->isCategory() ? $topic->name : '';

        $cells = [
            $question->subject->name, $category, $topicName,
            $question->difficulty, $question->statusLabel(), Question::RIGHTS[$question->rights_status] ?? $question->rights_status,
            (string) $version?->stem,
            $options['A'] ?? '', $options['B'] ?? '', $options['C'] ?? '', $options['D'] ?? '', $options['E'] ?? '', $options['F'] ?? '',
            (string) $version?->correctLabel(), (string) $version?->explanation,
            (string) $question->source_type, (string) $question->source_reference, (string) $question->source_year, (string) $question->author_name,
            (string) $version?->version_number, $question->origin, $question->uuid,
        ];

        return array_map(fn ($cell) => CsvCell::safe((string) $cell), $cells);
    }
}
