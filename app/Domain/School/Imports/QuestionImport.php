<?php

namespace App\Domain\School\Imports;

use App\Domain\Academics\Models\Subject;
use App\Domain\Identity\Models\User;
use App\Domain\QuestionBank\Actions\SaveQuestion;
use App\Domain\QuestionBank\Models\Question;
use App\Domain\QuestionBank\Models\Topic;
use App\Domain\QuestionBank\Models\QuestionVersion;
use App\Domain\QuestionBank\Support\HtmlBasic;
use App\Domain\QuestionBank\Support\MathText;
use App\Domain\QuestionBank\Support\QuestionRuleViolation;

/**
 * Imports single-answer (objective) questions from CSV into a school's own bank. Imported questions
 * arrive as drafts (rights: own work) and go through review like any other.
 * All content rules come from SaveQuestion::clean(), so an import cannot be looser than the form.
 */
final class QuestionImport implements ImportDefinition
{
    private const OPTION_LETTERS = ['a', 'b', 'c', 'd', 'e', 'f'];

    public function __construct(private SaveQuestion $save) {}

    public function kind(): string
    {
        return 'questions';
    }

    public function label(): string
    {
        return 'Questions';
    }

    public function permission(): string
    {
        return 'questions.import';
    }

    public function columns(): array
    {
        $columns = [
            'subject' => ['label' => 'Subject', 'required' => true, 'aliases' => ['subject', 'subject name'], 'example' => 'Mathematics'],
            'topic' => ['label' => 'Topic', 'required' => false, 'aliases' => ['topic', 'category', 'topic name'], 'example' => 'Algebra > Quadratic equations'],
            'difficulty' => ['label' => 'Difficulty', 'required' => false, 'aliases' => ['difficulty', 'level of difficulty'], 'example' => 'medium'],
            'question' => ['label' => 'Question', 'required' => true, 'aliases' => ['question', 'question text', 'stem', 'text'], 'example' => 'Solve $x^2 - 5x + 6 = 0$.'],
        ];

        $examples = ['x = 1 or x = 6', 'x = 2 or x = 3', 'x = -2 or x = -3', 'x = 0 or x = 5', '', ''];

        foreach (self::OPTION_LETTERS as $i => $letter) {
            $columns['option_'.$letter] = [
                'label' => 'Option '.strtoupper($letter),
                'required' => $i < 2,
                'aliases' => ['option '.$letter, 'option_'.$letter, 'choice '.$letter, $letter],
                'example' => $examples[$i],
            ];
        }

        return $columns + [
            'correct' => ['label' => 'Correct option (letter)', 'required' => true, 'aliases' => ['correct', 'answer', 'correct answer', 'key', 'correct option'], 'example' => 'B'],
            'explanation' => ['label' => 'Explanation', 'required' => false, 'aliases' => ['explanation', 'solution', 'working'], 'example' => 'Factorise: (x - 2)(x - 3) = 0.'],
            'source_type' => ['label' => 'Source type', 'required' => false, 'aliases' => ['source type', 'source_type', 'source'], 'example' => 'original'],
            'source_citation' => ['label' => 'Source details', 'required' => false, 'aliases' => ['source details', 'source citation', 'source_citation', 'source reference', 'source_reference', 'reference'], 'example' => 'JSS 2 syllabus, week 4'],
            'source_year' => ['label' => 'Source year', 'required' => false, 'aliases' => ['source year', 'source_year', 'year'], 'example' => '2025'],
            'contributor_name' => ['label' => 'Author', 'required' => false, 'aliases' => ['author', 'author name', 'author_name', 'contributor', 'written by'], 'example' => 'Mr Okafor'],
            'marks' => ['label' => 'Marks', 'required' => false, 'aliases' => ['marks', 'max marks', 'score'], 'example' => '1'],
        ];
    }

    public function validate(array $row, array $seen): array
    {
        $errors = [];
        $normalised = $row;

        $subject = $this->subject(trim($row['subject'] ?? ''));

        if (trim($row['subject'] ?? '') === '') {
            $errors[] = 'Subject is required.';
        } elseif ($subject === null) {
            $errors[] = 'Subject "'.trim($row['subject']).'" was not found. Add it under Academics, Subjects first.';
        }

        $topicId = null;

        if ($subject !== null && trim($row['topic'] ?? '') !== '') {
            [$topicId, $problem] = $this->topic($subject, trim($row['topic']));

            if ($problem !== null) {
                $errors[] = $problem;
            }
        }

        $difficulty = mb_strtolower(trim($row['difficulty'] ?? ''));
        $difficulty = $difficulty === '' ? 'medium' : $difficulty;

        if (! array_key_exists($difficulty, Question::DIFFICULTIES)) {
            $errors[] = 'Difficulty must be easy, medium or hard.';
        }

        $sourceType = $this->sourceType(trim($row['source_type'] ?? ''));

        if (trim($row['source_type'] ?? '') !== '' && $sourceType === null) {
            $errors[] = 'Source type must be one of: '.implode(', ', array_keys(Question::SOURCE_TYPES)).'.';
        }

        $options = [];
        foreach (self::OPTION_LETTERS as $letter) {
            $options[] = trim($row['option_'.$letter] ?? '');
        }

        $data = [
            'subject_id' => $subject?->id,
            'topic_id' => $topicId,
            'difficulty' => array_key_exists($difficulty, Question::DIFFICULTIES) ? $difficulty : 'medium',
            'question_type' => 'objective',
            'rights_status' => 'own_work',
            'source_type' => $sourceType,
            'source_citation' => $row['source_citation'] ?? null,
            'source_year' => trim($row['source_year'] ?? '') === '' ? null : trim($row['source_year']),
            'contributor_name' => $row['contributor_name'] ?? null,
            'max_marks' => trim($row['marks'] ?? ''),
            'stem' => $row['question'] ?? '',
            'explanation' => $row['explanation'] ?? null,
            'options' => $options,
            'correct' => $row['correct'] ?? '',
        ];

        if ($subject !== null) {
            try {
                $this->save->clean($data);
            } catch (QuestionRuleViolation $e) {
                $errors[] = $e->getMessage();
            }
        } elseif (trim($row['question'] ?? '') === '') {
            $errors[] = 'The question text is required.';
        }

        $key = null;
        $duplicate = false;

        if ($subject !== null && trim($row['question'] ?? '') !== '') {
            $hash = MathText::fingerprint($row['question']);
            $key = $subject->id.'|'.$hash;

            if (isset($seen[$key])) {
                $errors[] = 'This question appears more than once in the file.';
            } elseif (QuestionVersion::query()->where('stem', HtmlBasic::fromText($row['question']))->whereHas('question', fn ($q) => $q->where('subject_id', $subject->id))->exists()) {
                $duplicate = true;
            }
        }

        $normalised['subject_id'] = $subject === null ? '' : (string) $subject->id;
        $normalised['topic_id'] = $topicId === null ? '' : (string) $topicId;
        $normalised['difficulty'] = $difficulty;
        $normalised['source_type'] = $sourceType ?? '';
        $normalised['correct'] = strtoupper(trim($row['correct'] ?? ''));

        return ['errors' => $errors, 'duplicate' => $duplicate && $errors === [], 'row' => $normalised, 'key' => $key];
    }

    public function commit(array $row, User $actor): string
    {
        $options = [];
        foreach (self::OPTION_LETTERS as $letter) {
            $options[] = $row['option_'.$letter] ?? '';
        }

        $question = $this->save->create([
            'subject_id' => (int) $row['subject_id'],
            'topic_id' => ($row['topic_id'] ?? '') === '' ? null : (int) $row['topic_id'],
            'difficulty' => $row['difficulty'] ?? 'medium',
            'question_type' => 'objective',
            'rights_status' => 'own_work',
            'source_type' => ($row['source_type'] ?? '') === '' ? null : $row['source_type'],
            'source_citation' => $row['source_citation'] ?? null,
            'source_year' => ($row['source_year'] ?? '') === '' ? null : $row['source_year'],
            'contributor_name' => $row['contributor_name'] ?? null,
            'max_marks' => $row['marks'] ?? '',
            'stem' => $row['question'] ?? '',
            'explanation' => $row['explanation'] ?? null,
            'options' => $options,
            'correct' => $row['correct'] ?? '',
        ], $actor);

        return $question->uuid;
    }

    private function subject(string $name): ?Subject
    {
        if ($name === '') {
            return null;
        }

        $lower = mb_strtolower($name);

        return Subject::query()
            ->where('status', 'active')
            ->where(fn ($q) => $q->whereRaw('lower(name) = ?', [$lower])->orWhereRaw('lower(code) = ?', [$lower]))
            ->first();
    }

    /** @return array{0: int|null, 1: string|null} the topic id, or a problem message */
    private function topic(Subject $subject, string $text): array
    {
        $parts = array_values(array_filter(array_map('trim', explode('>', $text)), fn ($p) => $p !== ''));
        $base = Topic::query()->where('subject_id', $subject->id)->where('status', 'active');
        $notFound = 'Topic "'.$text.'" was not found for this subject. Add it under Question bank, Topics first.';

        if (count($parts) === 2) {
            $top = (clone $base)->whereNull('parent_id')->whereRaw('lower(name) = ?', [mb_strtolower($parts[0])])->first();
            $sub = $top === null ? null : (clone $base)->where('parent_id', $top->id)->whereRaw('lower(name) = ?', [mb_strtolower($parts[1])])->first();

            return $sub === null ? [null, $notFound] : [$sub->id, null];
        }

        $matches = (clone $base)->whereRaw('lower(name) = ?', [mb_strtolower($parts[0] ?? $text)])->get();

        return match (true) {
            $matches->count() === 1 => [$matches->first()->id, null],
            $matches->count() > 1 => [null, 'Topic "'.$text.'" matches more than one topic. Write it as "Topic > Subtopic".'],
            default => [null, $notFound],
        };
    }

    private function sourceType(string $text): ?string
    {
        if ($text === '') {
            return null;
        }

        $lower = mb_strtolower($text);

        foreach (Question::SOURCE_TYPES as $key => $label) {
            if ($lower === $key || $lower === mb_strtolower($label)) {
                return $key;
            }
        }

        return null;
    }
}
