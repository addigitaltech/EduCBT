<?php

namespace App\Domain\QuestionBank\Actions;

use App\Domain\Audit\AuditLogger;
use App\Domain\Identity\Models\User;
use App\Domain\QuestionBank\Models\Question;
use App\Domain\QuestionBank\Support\HtmlBasic;
use App\Domain\QuestionBank\Support\QuestionQuery;
use App\Support\CsvCell;

/** Writes the questions a person may see (and has filtered to) as CSV, answers included. */
final class ExportQuestions
{
    public const HEADERS = [
        'Subject', 'Topic', 'Subtopic', 'Type', 'Difficulty', 'Status', 'Rights', 'Marks', 'Question',
        'Option A', 'Option B', 'Option C', 'Option D', 'Option E', 'Option F', 'Correct', 'Expected answer', 'Explanation',
        'Source type', 'Source citation', 'Source year', 'Examinations', 'Version', 'Origin', 'ID',
    ];

    public function __construct(private QuestionQuery $queries, private AuditLogger $audit) {}

    /** @param array<string, mixed> $filters @param resource $out */
    public function write(User $user, array $filters, $out): int
    {
        fwrite($out, "\xEF\xBB\xBF");
        fputcsv($out, self::HEADERS, ',', '"', '\\');

        $count = 0;

        $this->queries->build($user, $filters)
            ->with(['subject', 'topic.parent', 'currentVersion.options', 'currentVersion.answer', 'currentVersion.explanation', 'mappings.category'])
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
        $options = $version?->options->mapWithKeys(fn ($o) => [$o->letter() => HtmlBasic::toText($o->content)])->all() ?? [];
        $topic = $question->topic;
        $top = $topic?->parent?->name ?? ($topic?->isTopLevel() ? $topic->name : '');
        $sub = $topic !== null && ! $topic->isTopLevel() ? $topic->name : '';
        $exams = $question->mappings->map(fn ($m) => trim($m->category->name.' '.$m->exam_year))->implode('; ');

        $cells = [
            $question->subject->name, $top, $sub, $question->question_type, $question->difficulty,
            $question->statusLabel(), Question::RIGHTS[$question->rights_status] ?? $question->rights_status,
            (string) $version?->max_marks, HtmlBasic::toText((string) $version?->stem),
            $options['A'] ?? '', $options['B'] ?? '', $options['C'] ?? '', $options['D'] ?? '', $options['E'] ?? '', $options['F'] ?? '',
            (string) $version?->correctLetter(), (string) $version?->answer?->expected_answer,
            HtmlBasic::toText((string) $version?->explanation?->explanation),
            $question->source_type, (string) $question->source_citation, (string) $question->source_year, $exams,
            (string) $version?->version_no, $question->origin, $question->uuid,
        ];

        return array_map(fn ($cell) => CsvCell::safe((string) $cell), $cells);
    }
}
