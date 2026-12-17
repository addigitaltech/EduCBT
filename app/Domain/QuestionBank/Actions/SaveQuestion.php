<?php

namespace App\Domain\QuestionBank\Actions;

use App\Domain\Academics\Models\EducationLevel;
use App\Domain\Academics\Models\Subject;
use App\Domain\Audit\AuditLogger;
use App\Domain\Identity\Models\User;
use App\Domain\QuestionBank\Models\Question;
use App\Domain\QuestionBank\Models\QuestionAnswerKey;
use App\Domain\QuestionBank\Models\QuestionMedia;
use App\Domain\QuestionBank\Models\QuestionOption;
use App\Domain\QuestionBank\Models\QuestionTopic;
use App\Domain\QuestionBank\Models\QuestionVersion;
use App\Domain\QuestionBank\Support\MathText;
use App\Domain\QuestionBank\Support\QuestionRuleViolation;
use App\Support\Profile\Profile;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;

/**
 * Creates and changes questions. Content (stem, options, answer key, pictures) lives in
 * versions. A version that has been approved is never edited: changing its content creates
 * the next version, and the approved one stays in force until the new one is approved.
 *
 * Input data keys: subject_id, topic_id, education_level_id, difficulty, rights_status,
 * source_type, source_reference, source_year, author_name, stem, explanation,
 * options (list of texts, first is A), correct (a letter).
 *
 * Pictures: a list of ['slot' => 'stem'|'option:A', 'file' => UploadedFile, 'alt' => ?string].
 */
final class SaveQuestion
{
    public const STEM_MAX = 5000;

    public const OPTION_MAX = 1000;

    public const EXPLANATION_MAX = 3000;

    public function __construct(private AuditLogger $audit, private QuestionMediaStore $media) {}

    /**
     * @param  array<string, mixed>  $data
     * @param  list<array{slot: string, file: UploadedFile, alt?: string|null}>  $uploads
     */
    public function create(array $data, User $actor, array $uploads = []): Question
    {
        $clean = $this->clean($data);

        return DB::transaction(function () use ($clean, $actor, $uploads): Question {
            $question = Question::query()->create($this->meta($clean) + [
                'origin' => Question::ORIGIN_LOCAL,
                'question_type' => Question::TYPE_SINGLE_CHOICE,
                'status' => Question::DRAFT,
                'created_by' => $actor->id,
            ]);

            $version = $this->makeVersion($question, 1, $clean, $actor);
            $question->forceFill(['current_version_id' => $version->id])->save();

            $this->attach($version, $uploads);

            $this->audit->record('question.created', 'question', $question->uuid, null, $this->summary($question, $version), $actor);

            return $question->refresh();
        });
    }

    /**
     * @param  array<string, mixed>  $data
     * @param  list<array{slot: string, file: UploadedFile, alt?: string|null}>  $uploads
     * @param  list<int>  $removeMedia  ids of pictures on the current version to remove
     */
    public function update(Question $question, array $data, User $actor, array $uploads = [], array $removeMedia = []): Question
    {
        if ($question->isCentralOrigin() && Profile::current()->isSchool()) {
            throw new QuestionRuleViolation('Questions from the central bank cannot be changed here. Make your own copy instead.');
        }

        if ($question->status === Question::ARCHIVED) {
            throw new QuestionRuleViolation('Archived questions cannot be changed. Restore the question first.');
        }

        if ($question->status === Question::IN_REVIEW) {
            throw new QuestionRuleViolation('This question is waiting for review. Withdraw it from review before changing it.');
        }

        $clean = $this->clean($data);

        return DB::transaction(function () use ($question, $clean, $actor, $uploads, $removeMedia): Question {
            $version = QuestionVersion::query()->with(['options', 'answerKey', 'media'])->findOrFail($question->current_version_id);
            $before = $this->summary($question, $version);

            $removeMedia = array_values(array_intersect($removeMedia, $version->media->pluck('id')->all()));
            $changed = $this->contentDiffers($version, $clean) || $uploads !== [] || $removeMedia !== [];
            $newVersion = false;

            if ($changed && $question->currentVersionIsApproved()) {
                $version = $this->nextVersion($question, $version, $clean, $actor, $removeMedia);
                $newVersion = true;
                $question->status = Question::DRAFT;
            } elseif ($changed) {
                $this->rewrite($version, $clean, $removeMedia);
            }

            $this->attach($version, $uploads);

            $question->fill($this->meta($clean));
            $question->current_version_id = $version->id;
            $question->save();

            $this->audit->record(
                $newVersion ? 'question.version_created' : 'question.updated',
                'question',
                $question->uuid,
                $before,
                $this->summary($question, $version),
                $actor,
            );

            return $question->refresh();
        });
    }

    /**
     * Checks and tidies the input. Options are written A, B, C ... with no gaps.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    public function clean(array $data): array
    {
        $stem = trim((string) ($data['stem'] ?? ''));

        if ($stem === '') {
            throw new QuestionRuleViolation('The question text is required.');
        }

        if (mb_strlen($stem) > self::STEM_MAX) {
            throw new QuestionRuleViolation('The question text is too long (limit '.self::STEM_MAX.' characters).');
        }

        $explanation = trim((string) ($data['explanation'] ?? ''));

        if (mb_strlen($explanation) > self::EXPLANATION_MAX) {
            throw new QuestionRuleViolation('The explanation is too long (limit '.self::EXPLANATION_MAX.' characters).');
        }

        $options = [];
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

            if (mb_strlen($text) > self::OPTION_MAX) {
                throw new QuestionRuleViolation('Option '.chr(65 + $index).' is too long (limit '.self::OPTION_MAX.' characters).');
            }

            $options[chr(65 + $index)] = $text;
        }

        if (count($options) < Question::MIN_OPTIONS) {
            throw new QuestionRuleViolation('A question needs at least '.Question::MIN_OPTIONS.' options.');
        }

        if (count(array_unique(array_map('mb_strtolower', $options))) !== count($options)) {
            throw new QuestionRuleViolation('Two options have the same text. Each option must be different.');
        }

        $correct = strtoupper(trim((string) ($data['correct'] ?? '')));

        if (! array_key_exists($correct, $options)) {
            throw new QuestionRuleViolation('Choose which option is correct.');
        }

        $texts = ['The question text' => $stem, 'The explanation' => $explanation];
        foreach ($options as $label => $text) {
            $texts['Option '.$label] = $text;
        }

        foreach ($texts as $name => $text) {
            if (! MathText::isBalanced($text)) {
                throw new QuestionRuleViolation($name.' has a formula that is not closed. Every $ that opens a formula needs a closing $.');
            }
        }

        $subject = Subject::query()->find($data['subject_id'] ?? null);

        if ($subject === null || $subject->status !== 'active') {
            throw new QuestionRuleViolation('Choose an active subject.');
        }

        $topicId = ($data['topic_id'] ?? '') === '' ? null : (int) $data['topic_id'];

        if ($topicId !== null) {
            $topic = QuestionTopic::query()->find($topicId);

            if ($topic === null || $topic->subject_id !== $subject->id) {
                throw new QuestionRuleViolation('The topic does not belong to the chosen subject.');
            }
        }

        $levelId = ($data['education_level_id'] ?? '') === '' ? null : (int) $data['education_level_id'];

        if ($levelId !== null && ! EducationLevel::query()->whereKey($levelId)->exists()) {
            throw new QuestionRuleViolation('Choose a valid education level.');
        }

        $difficulty = (string) ($data['difficulty'] ?? 'medium');
        $rights = (string) ($data['rights_status'] ?? 'unknown');
        $sourceType = ($data['source_type'] ?? '') === '' ? null : (string) $data['source_type'];

        if (! array_key_exists($difficulty, Question::DIFFICULTIES)) {
            throw new QuestionRuleViolation('Choose a difficulty: easy, medium or hard.');
        }

        if (! array_key_exists($rights, Question::RIGHTS)) {
            throw new QuestionRuleViolation('Choose a rights status.');
        }

        if ($sourceType !== null && ! array_key_exists($sourceType, Question::SOURCE_TYPES)) {
            throw new QuestionRuleViolation('Choose where the question came from.');
        }

        $year = ($data['source_year'] ?? '') === '' ? null : (int) $data['source_year'];

        if ($year !== null && ($year < 1900 || $year > ((int) date('Y')) + 1)) {
            throw new QuestionRuleViolation('The year is not valid.');
        }

        return [
            'subject_id' => $subject->id,
            'topic_id' => $topicId,
            'education_level_id' => $levelId,
            'difficulty' => $difficulty,
            'rights_status' => $rights,
            'source_type' => $sourceType,
            'source_reference' => $this->nullable($data['source_reference'] ?? null, 255),
            'source_year' => $year,
            'author_name' => $this->nullable($data['author_name'] ?? null, 120),
            'stem' => $stem,
            'explanation' => $explanation === '' ? null : $explanation,
            'options' => $options,
            'correct' => $correct,
        ];
    }

    /** @param array<string, mixed> $clean @return array<string, mixed> */
    private function meta(array $clean): array
    {
        return array_intersect_key($clean, array_flip([
            'subject_id', 'topic_id', 'education_level_id', 'difficulty', 'rights_status',
            'source_type', 'source_reference', 'source_year', 'author_name',
        ]));
    }

    /** @param array<string, mixed> $clean */
    private function makeVersion(Question $question, int $number, array $clean, User $actor): QuestionVersion
    {
        $version = QuestionVersion::query()->create([
            'question_id' => $question->id,
            'version_number' => $number,
            'stem' => $clean['stem'],
            'stem_hash' => MathText::fingerprint($clean['stem']),
            'explanation' => $clean['explanation'],
            'created_by' => $actor->id,
        ]);

        $this->writeOptions($version, $clean);

        return $version;
    }

    /** @param array<string, mixed> $clean */
    private function writeOptions(QuestionVersion $version, array $clean): void
    {
        $correctId = null;

        foreach (array_keys($clean['options']) as $position => $label) {
            $option = QuestionOption::query()->updateOrCreate(
                ['version_id' => $version->id, 'label' => $label],
                ['body' => $clean['options'][$label], 'sort_order' => $position],
            );

            if ($label === $clean['correct']) {
                $correctId = $option->id;
            }
        }

        QuestionAnswerKey::query()->updateOrCreate(['version_id' => $version->id], ['option_id' => $correctId]);
    }

    /** @param array<string, mixed> $clean @param list<int> $removeMedia */
    private function nextVersion(Question $question, QuestionVersion $from, array $clean, User $actor, array $removeMedia): QuestionVersion
    {
        $number = ((int) QuestionVersion::query()->where('question_id', $question->id)->max('version_number')) + 1;
        $version = $this->makeVersion($question, $number, $clean, $actor);

        foreach ($from->media as $media) {
            $stillThere = $media->slot === 'stem' || array_key_exists(substr($media->slot, 7), $clean['options']);

            if ($stillThere && ! in_array($media->id, $removeMedia, true)) {
                $this->media->copy($media, $version);
            }
        }

        return $version;
    }

    /** Changes a version that was never approved. @param array<string, mixed> $clean @param list<int> $removeMedia */
    private function rewrite(QuestionVersion $version, array $clean, array $removeMedia): void
    {
        $version->forceFill([
            'stem' => $clean['stem'],
            'stem_hash' => MathText::fingerprint($clean['stem']),
            'explanation' => $clean['explanation'],
        ])->save();

        // Options that no longer exist go away together with their pictures.
        $gone = QuestionOption::query()->where('version_id', $version->id)->whereNotIn('label', array_keys($clean['options']))->pluck('label')->all();

        foreach ($gone as $label) {
            QuestionMedia::query()->where('version_id', $version->id)->where('slot', 'option:'.$label)->get()->each(fn (QuestionMedia $media) => $this->media->remove($media));
        }

        // Deleting an option also removes the answer key if it pointed at it; the key is rewritten below.
        QuestionOption::query()->where('version_id', $version->id)->whereNotIn('label', array_keys($clean['options']))->delete();
        $this->writeOptions($version, $clean);

        QuestionMedia::query()->where('version_id', $version->id)->whereIn('id', $removeMedia)->get()->each(fn (QuestionMedia $media) => $this->media->remove($media));
    }

    /** @param array<string, mixed> $clean */
    private function contentDiffers(QuestionVersion $version, array $clean): bool
    {
        $options = $version->options->pluck('body', 'label')->all();

        return $version->stem !== $clean['stem']
            || (string) $version->explanation !== (string) ($clean['explanation'] ?? '')
            || $options !== $clean['options']
            || $version->correctLabel() !== $clean['correct'];
    }

    /** @param list<array{slot: string, file: UploadedFile, alt?: string|null}> $uploads */
    private function attach(QuestionVersion $version, array $uploads): void
    {
        $labels = QuestionOption::query()->where('version_id', $version->id)->pluck('label')->all();

        foreach ($uploads as $upload) {
            $slot = $upload['slot'];

            if ($slot !== 'stem' && ! in_array(substr($slot, 7), $labels, true)) {
                throw new QuestionRuleViolation('A picture was attached to an option that does not exist.');
            }

            // One option picture: a new upload replaces the old one.
            if ($slot !== 'stem') {
                QuestionMedia::query()->where('version_id', $version->id)->where('slot', $slot)->get()->each(fn (QuestionMedia $media) => $this->media->remove($media));
            }

            $this->media->store($version, $slot, $upload['file'], $upload['alt'] ?? null);
        }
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
            'difficulty' => $question->difficulty,
            'status' => $question->status,
            'rights_status' => $question->rights_status,
            'version_number' => $version->version_number,
            'stem_hash' => $version->stem_hash,
        ];
    }
}
