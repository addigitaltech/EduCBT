<?php

namespace App\Domain\QuestionBank\Actions;

use App\Domain\Academics\Models\EducationLevel;
use App\Domain\Academics\Models\Subject;
use App\Domain\Audit\AuditLogger;
use App\Domain\Identity\Models\User;
use App\Domain\QuestionBank\Models\ExaminationCategory;
use App\Domain\QuestionBank\Models\Question;
use App\Domain\QuestionBank\Models\QuestionAnswer;
use App\Domain\QuestionBank\Models\QuestionExaminationMapping;
use App\Domain\QuestionBank\Models\QuestionExplanation;
use App\Domain\QuestionBank\Models\QuestionMedia;
use App\Domain\QuestionBank\Models\QuestionOption;
use App\Domain\QuestionBank\Models\QuestionVersion;
use App\Domain\QuestionBank\Models\Topic;
use App\Domain\QuestionBank\Support\HtmlBasic;
use App\Domain\QuestionBank\Support\MathText;
use App\Domain\QuestionBank\Support\QuestionRuleViolation;
use App\Support\Profile\Profile;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Creates and changes questions. Content (stem, options, answer, explanation, pictures) lives in
 * versions. A version that has been submitted never changes: changing the content of a question
 * whose newest version is frozen creates the next version.
 *
 * Input data (plain text, as typed): subject_id, topic_id, education_level_id, question_type,
 * difficulty, rights_status, rights_notes, source_type, source_citation, source_year,
 * contributor_name, max_marks, stem, options (list, first is A), correct (a letter),
 * expected_answer (theory), explanation, marking_guide, change_note,
 * mappings (list of category_id, exam_year, paper_reference).
 *
 * Pictures: a list of ['role' => 'stem'|'option', 'position' => ?int, 'file' => UploadedFile, 'alt' => ?string].
 */
final class SaveQuestion
{
    public const STEM_MAX = 5000;

    public const OPTION_MAX = 1000;

    public const LONG_MAX = 3000;

    public function __construct(private AuditLogger $audit, private QuestionMediaStore $media) {}

    /**
     * @param  array<string, mixed>  $data
     * @param  list<array{role: string, position?: int|null, file: UploadedFile, alt?: string|null}>  $uploads
     */
    public function create(array $data, User $actor, array $uploads = []): Question
    {
        $clean = $this->clean($data);

        return DB::transaction(function () use ($clean, $actor, $uploads): Question {
            $question = Question::query()->create($this->meta($clean) + [
                'origin' => Profile::current()->isSchool() ? Question::ORIGIN_LOCAL : Question::ORIGIN_CENTRAL_AUTHORED,
                'status' => Question::DRAFT,
                'current_version_no' => 1,
                'is_locked' => false,
                'created_by' => $actor->id,
            ]);

            $version = $this->makeVersion($question, 1, $clean, $actor, null);
            $this->syncMappings($question, $clean['mappings']);
            $this->attach($version, $uploads);

            $this->audit->record('question.created', 'question', $question->uuid, null, $this->summary($question, $version), $actor);

            return $question->refresh();
        });
    }

    /**
     * @param  array<string, mixed>  $data
     * @param  list<array{role: string, position?: int|null, file: UploadedFile, alt?: string|null}>  $uploads
     * @param  list<int>  $removeMedia  ids of pictures on the current version to remove
     */
    public function update(Question $question, array $data, User $actor, array $uploads = [], array $removeMedia = []): Question
    {
        if ($question->is_locked) {
            throw new QuestionRuleViolation('Questions from the central bank cannot be changed here. Make your own copy instead.');
        }

        if (in_array($question->status, [Question::SUBMITTED, Question::IN_REVIEW], true)) {
            throw new QuestionRuleViolation('This question has been submitted for review and cannot be changed until the reviewer sends it back.');
        }

        if (in_array($question->status, [Question::REJECTED, Question::RETIRED], true)) {
            throw new QuestionRuleViolation('A '.strtolower($question->statusLabel()).' question cannot be changed.');
        }

        $clean = $this->clean($data);

        return DB::transaction(function () use ($question, $clean, $actor, $uploads, $removeMedia): Question {
            $current = QuestionVersion::query()->with(['options', 'answer', 'explanation', 'media'])
                ->where('question_id', $question->id)->where('version_no', $question->current_version_no)->firstOrFail();
            $before = $this->summary($question, $current);

            $removeMedia = array_values(array_intersect($removeMedia, $current->media->pluck('id')->all()));
            $changed = $this->contentDiffers($current, $clean) || $uploads !== [] || $removeMedia !== [];

            // A frozen version never changes. After a reviewer sent it back, any save starts a new version.
            $newVersion = $question->status === Question::CORRECTION_REQUESTED || (! $current->isDraft() && $changed);
            $version = $current;

            if ($newVersion) {
                $version = $this->makeVersion($question, $question->current_version_no + 1, $clean, $actor, $current, $removeMedia);
                $question->current_version_no = $version->version_no;
                $question->status = Question::DRAFT;

                if ($current->status === QuestionVersion::SUBMITTED) {
                    $current->forceFill(['status' => QuestionVersion::SUPERSEDED])->save();
                }
            } elseif ($changed) {
                $this->rewrite($current, $clean, $removeMedia);
            }

            $this->attach($version, $uploads);
            $this->syncMappings($question, $clean['mappings']);

            $question->fill($this->meta($clean));
            $question->save();

            $this->audit->record($newVersion ? 'question.version_created' : 'question.updated', 'question', $question->uuid, $before, $this->summary($question, $version), $actor);

            return $question->refresh();
        });
    }

    /**
     * Checks the input and turns it into tidy plain-text values.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    public function clean(array $data): array
    {
        $type = (string) ($data['question_type'] ?? Question::TYPE_OBJECTIVE);

        if (! array_key_exists($type, Question::TYPES)) {
            throw new QuestionRuleViolation('Choose objective or theory.');
        }

        $stem = $this->text($data['stem'] ?? '', 'The question text', self::STEM_MAX, true);
        $explanation = $this->text($data['explanation'] ?? '', 'The explanation', self::LONG_MAX);
        $guide = $this->text($data['marking_guide'] ?? '', 'The marking guide', self::LONG_MAX);
        $expected = $this->text($data['expected_answer'] ?? '', 'The expected answer', self::STEM_MAX);

        $options = [];
        $correct = null;

        if ($type === Question::TYPE_OBJECTIVE) {
            $gap = false;

            foreach (array_values((array) ($data['options'] ?? [])) as $index => $text) {
                if ($index >= Question::MAX_OPTIONS) {
                    break;
                }

                $text = trim((string) $text);

                if ($text === '') {
                    $gap = true;

                    continue;
                }

                if ($gap) {
                    throw new QuestionRuleViolation('Fill the options from the top: do not leave an empty option between filled ones.');
                }

                $options[$index + 1] = $this->text($text, 'Option '.chr(65 + $index), self::OPTION_MAX, true);
            }

            if (count($options) < Question::MIN_OPTIONS) {
                throw new QuestionRuleViolation('A question needs at least '.Question::MIN_OPTIONS.' options.');
            }

            if (count(array_unique(array_map('mb_strtolower', $options))) !== count($options)) {
                throw new QuestionRuleViolation('Two options have the same text. Each option must be different.');
            }

            $letter = strtoupper(trim((string) ($data['correct'] ?? '')));
            $correct = $letter === '' ? null : ord($letter) - 64;

            if ($correct === null || ! array_key_exists($correct, $options)) {
                throw new QuestionRuleViolation('Choose which option is correct.');
            }
        }

        $subject = Subject::query()->find($data['subject_id'] ?? null);

        if ($subject === null || $subject->status !== 'active') {
            throw new QuestionRuleViolation('Choose an active subject.');
        }

        $topicId = ($data['topic_id'] ?? '') === '' ? null : (int) $data['topic_id'];

        if ($topicId !== null && Topic::query()->whereKey($topicId)->where('subject_id', $subject->id)->doesntExist()) {
            throw new QuestionRuleViolation('The topic does not belong to the chosen subject.');
        }

        $levelId = ($data['education_level_id'] ?? '') === '' ? null : (int) $data['education_level_id'];

        if ($levelId !== null && ! EducationLevel::query()->whereKey($levelId)->exists()) {
            throw new QuestionRuleViolation('Choose a valid education level.');
        }

        $difficulty = (string) ($data['difficulty'] ?? 'medium');
        $rights = (string) ($data['rights_status'] ?? 'unverified');
        $sourceType = ($data['source_type'] ?? '') === '' ? 'other' : (string) $data['source_type'];

        if (! array_key_exists($difficulty, Question::DIFFICULTIES)) {
            throw new QuestionRuleViolation('Choose a difficulty: easy, medium or hard.');
        }

        if (! array_key_exists($rights, Question::RIGHTS)) {
            throw new QuestionRuleViolation('Choose a rights status.');
        }

        if (! array_key_exists($sourceType, Question::SOURCE_TYPES)) {
            throw new QuestionRuleViolation('Choose where the question came from.');
        }

        $rawMarks = $data['max_marks'] ?? '';

        if ($rawMarks === '' || $rawMarks === null) {
            $marks = 1.0;
        } elseif (! is_numeric($rawMarks) || (float) $rawMarks <= 0 || (float) $rawMarks > 1000) {
            throw new QuestionRuleViolation('Marks must be a number above 0 and up to 1000.');
        } else {
            $marks = (float) $rawMarks;
        }

        return [
            'subject_id' => $subject->id,
            'topic_id' => $topicId,
            'education_level_id' => $levelId,
            'question_type' => $type,
            'difficulty' => $difficulty,
            'rights_status' => $rights,
            'rights_notes' => $this->nullable($data['rights_notes'] ?? null, 2000),
            'source_type' => $sourceType,
            'source_citation' => $this->nullable($data['source_citation'] ?? null, 255),
            'source_year' => $this->year($data['source_year'] ?? null),
            'contributor_name' => $this->nullable($data['contributor_name'] ?? null, 160),
            'max_marks' => round($marks, 2),
            'stem' => $stem,
            'explanation' => $explanation === '' ? null : $explanation,
            'marking_guide' => $guide === '' ? null : $guide,
            'expected_answer' => $expected === '' ? null : $expected,
            'options' => $options,
            'correct' => $correct,
            'change_note' => $this->nullable($data['change_note'] ?? null, 255),
            'mappings' => $this->mappingRows((array) ($data['mappings'] ?? [])),
        ];
    }

    /** @param array<string, mixed> $clean @return array<string, mixed> */
    private function meta(array $clean): array
    {
        return array_intersect_key($clean, array_flip([
            'subject_id', 'topic_id', 'education_level_id', 'question_type', 'difficulty', 'rights_status', 'rights_notes',
            'source_type', 'source_citation', 'source_year', 'contributor_name',
        ]));
    }

    /**
     * @param  array<string, mixed>  $clean
     * @param  list<int>  $removeMedia  pictures of $from to leave behind
     */
    private function makeVersion(Question $question, int $number, array $clean, User $actor, ?QuestionVersion $from, array $removeMedia = []): QuestionVersion
    {
        $version = QuestionVersion::query()->create([
            'question_id' => $question->id,
            'version_no' => $number,
            'stem' => HtmlBasic::fromText($clean['stem']),
            'content_format' => HtmlBasic::formatFor($clean['stem']),
            'max_marks' => $clean['max_marks'],
            'status' => QuestionVersion::DRAFT,
            'change_note' => $clean['change_note'],
            'created_by' => $actor->id,
        ]);

        // An option that did not change keeps its identity (uuid) in the new version.
        $reuse = $from === null ? [] : $from->options->mapToGroups(fn ($o) => [$o->content => $o->uuid])->map(fn ($g) => $g->all())->all();
        $byPosition = [];

        foreach ($clean['options'] as $position => $text) {
            $html = HtmlBasic::fromText($text);
            $uuid = isset($reuse[$html]) && $reuse[$html] !== [] ? array_shift($reuse[$html]) : (string) Str::uuid();

            $byPosition[$position] = QuestionOption::query()->create([
                'uuid' => $uuid, 'version_id' => $version->id, 'position' => $position,
                'content' => $html, 'content_format' => HtmlBasic::formatFor($text),
            ]);
        }

        $this->writeAnswer($version, $clean, $byPosition);
        $this->writeExplanation($version, $clean);

        if ($from !== null) {
            $oldPositions = $from->options->pluck('position', 'id')->all();

            foreach ($from->media as $media) {
                if (in_array($media->id, $removeMedia, true)) {
                    continue;
                }

                if ($media->role === 'stem') {
                    $this->media->copy($media, $version, null);
                } elseif ($media->role === 'option' && isset($byPosition[$oldPositions[$media->option_id] ?? 0])) {
                    $this->media->copy($media, $version, $byPosition[$oldPositions[$media->option_id]]->id);
                }
            }
        }

        return $version;
    }

    /** @param array<string, mixed> $clean @param array<int, QuestionOption> $byPosition */
    private function writeAnswer(QuestionVersion $version, array $clean, array $byPosition): void
    {
        QuestionAnswer::query()->updateOrCreate(['version_id' => $version->id], [
            'option_id' => $clean['correct'] === null ? null : $byPosition[$clean['correct']]->id,
            'expected_answer' => $clean['expected_answer'],
        ]);
    }

    /** @param array<string, mixed> $clean */
    private function writeExplanation(QuestionVersion $version, array $clean): void
    {
        $existing = QuestionExplanation::query()->where('version_id', $version->id)->first();

        if ($clean['explanation'] === null && $clean['marking_guide'] === null) {
            $existing?->delete();

            return;
        }

        QuestionExplanation::query()->updateOrCreate(['version_id' => $version->id], [
            'explanation' => $clean['explanation'] === null ? null : HtmlBasic::fromText($clean['explanation']),
            'marking_guide' => $clean['marking_guide'],
            'content_format' => HtmlBasic::formatFor((string) $clean['explanation']),
        ]);
    }

    /** Changes a version that is still a draft. @param array<string, mixed> $clean @param list<int> $removeMedia */
    private function rewrite(QuestionVersion $version, array $clean, array $removeMedia): void
    {
        $version->forceFill([
            'stem' => HtmlBasic::fromText($clean['stem']),
            'content_format' => HtmlBasic::formatFor($clean['stem']),
            'max_marks' => $clean['max_marks'],
            'change_note' => $clean['change_note'],
        ])->save();

        $existing = QuestionOption::query()->where('version_id', $version->id)->get()->keyBy('position');
        $byPosition = [];

        foreach ($clean['options'] as $position => $text) {
            $html = HtmlBasic::fromText($text);
            $option = $existing->get($position);

            if ($option === null) {
                $option = QuestionOption::query()->create([
                    'uuid' => (string) Str::uuid(), 'version_id' => $version->id, 'position' => $position,
                    'content' => $html, 'content_format' => HtmlBasic::formatFor($text),
                ]);
            } elseif ($option->content !== $html) {
                $option->forceFill(['content' => $html, 'content_format' => HtmlBasic::formatFor($text)])->save();
            }

            $byPosition[$position] = $option;
        }

        $this->writeAnswer($version, $clean, $byPosition);

        foreach ($existing as $position => $option) {
            if (! isset($byPosition[$position])) {
                QuestionMedia::query()->where('option_id', $option->id)->get()->each(fn (QuestionMedia $m) => $this->media->remove($m));
                $option->delete();
            }
        }

        QuestionMedia::query()->where('version_id', $version->id)->whereIn('id', $removeMedia)->get()->each(fn (QuestionMedia $m) => $this->media->remove($m));
        $this->writeExplanation($version, $clean);
    }

    /** @param array<string, mixed> $clean */
    private function contentDiffers(QuestionVersion $version, array $clean): bool
    {
        $options = $version->options->mapWithKeys(fn ($o) => [$o->position => HtmlBasic::toText($o->content)])->all();
        $explanation = $version->explanation;

        return HtmlBasic::toText($version->stem) !== $clean['stem']
            || (float) $version->max_marks !== (float) $clean['max_marks']
            || $options !== $clean['options']
            || (($version->options->firstWhere('id', $version->answer?->option_id))?->position) !== $clean['correct']
            || (string) $version->answer?->expected_answer !== (string) $clean['expected_answer']
            || ($explanation === null ? '' : HtmlBasic::toText((string) $explanation->explanation)) !== (string) $clean['explanation']
            || (string) $explanation?->marking_guide !== (string) $clean['marking_guide'];
    }

    /** @param list<array{role: string, position?: int|null, file: UploadedFile, alt?: string|null}> $uploads */
    private function attach(QuestionVersion $version, array $uploads): void
    {
        $options = QuestionOption::query()->where('version_id', $version->id)->get()->keyBy('position');

        foreach ($uploads as $upload) {
            $option = null;

            if ($upload['role'] === 'option') {
                $option = $options->get((int) ($upload['position'] ?? 0));

                if ($option === null) {
                    throw new QuestionRuleViolation('A picture was attached to an option that does not exist.');
                }

                // One picture per option: a new upload replaces the old one.
                QuestionMedia::query()->where('option_id', $option->id)->get()->each(fn (QuestionMedia $m) => $this->media->remove($m));
            }

            $this->media->store($version, $upload['role'], $option, $upload['file'], $upload['alt'] ?? null);
        }
    }

    /** @param list<array{category_id: int, exam_year: ?int, paper_reference: ?string}> $rows */
    private function syncMappings(Question $question, array $rows): void
    {
        QuestionExaminationMapping::query()->where('question_id', $question->id)->delete();

        foreach ($rows as $row) {
            QuestionExaminationMapping::query()->create($row + ['question_id' => $question->id]);
        }
    }

    /**
     * @param  array<int, mixed>  $rows
     * @return list<array{category_id: int, exam_year: ?int, paper_reference: ?string}>
     */
    private function mappingRows(array $rows): array
    {
        $out = [];
        $seen = [];

        foreach ($rows as $row) {
            $row = (array) $row;

            if (($row['category_id'] ?? '') === '') {
                continue;
            }

            $category = ExaminationCategory::query()->find($row['category_id']);

            if ($category === null) {
                throw new QuestionRuleViolation('Choose a valid examination category.');
            }

            $year = $this->year($row['exam_year'] ?? null);
            $key = $category->id.'|'.$year;

            if (isset($seen[$key])) {
                throw new QuestionRuleViolation('The same examination category and year is listed twice.');
            }

            $seen[$key] = true;
            $out[] = ['category_id' => $category->id, 'exam_year' => $year, 'paper_reference' => $this->nullable($row['paper_reference'] ?? null, 80)];
        }

        return $out;
    }

    private function text(mixed $value, string $name, int $max, bool $required = false): string
    {
        $text = trim(str_replace(["\r\n", "\r"], "\n", (string) $value));

        if ($text === '') {
            if ($required) {
                throw new QuestionRuleViolation($name.' is required.');
            }

            return '';
        }

        if (mb_strlen($text) > $max) {
            throw new QuestionRuleViolation($name.' is too long (limit '.$max.' characters).');
        }

        if (! MathText::isBalanced($text)) {
            throw new QuestionRuleViolation($name.' has a formula that is not closed. Every $ that opens a formula needs a closing $.');
        }

        return $text;
    }

    private function year(mixed $value): ?int
    {
        if ($value === null || $value === '') {
            return null;
        }

        $year = (int) $value;

        if ($year < 1900 || $year > ((int) date('Y')) + 1) {
            throw new QuestionRuleViolation('The year is not valid.');
        }

        return $year;
    }

    private function nullable(mixed $value, int $max): ?string
    {
        $value = trim((string) $value);

        return $value === '' ? null : mb_substr($value, 0, $max);
    }

    /** What goes in the audit log: identifiers and settings, never answer keys or full texts. @return array<string, mixed> */
    private function summary(Question $question, QuestionVersion $version): array
    {
        return [
            'subject_id' => $question->subject_id,
            'topic_id' => $question->topic_id,
            'question_type' => $question->question_type,
            'difficulty' => $question->difficulty,
            'status' => $question->status,
            'rights_status' => $question->rights_status,
            'version_no' => $version->version_no,
        ];
    }
}
