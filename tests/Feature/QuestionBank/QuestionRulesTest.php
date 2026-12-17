<?php

use App\Domain\QuestionBank\Actions\ManageTopics;
use App\Domain\QuestionBank\Actions\QuestionMediaStore;
use App\Domain\QuestionBank\Actions\QuestionWorkflow;
use App\Domain\QuestionBank\Actions\SaveQuestion;
use App\Domain\QuestionBank\Models\Question;
use App\Domain\QuestionBank\Models\QuestionMedia;
use App\Domain\QuestionBank\Models\QuestionVersion;
use App\Domain\QuestionBank\Support\QuestionRuleViolation;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;

beforeEach(fn () => Storage::fake('local'));

it('saves a question with its options and keeps the answer key in its own table', function (): void {
    $question = makeQuestion();
    $version = $question->currentVersion()->with(['options', 'answerKey'])->first();

    expect($question->status)->toBe('draft')->and($question->origin)->toBe('local')
        ->and($version->version_number)->toBe(1)
        ->and($version->options->pluck('label')->all())->toBe(['A', 'B', 'C', 'D'])
        ->and($version->correctLabel())->toBe('B')
        ->and($version->answerKey->option_id)->toBe($version->options[1]->id);

    // The correct answer is deliberately not a column on the question or its options.
    expect(Schema::hasColumn('question_options', 'is_correct'))->toBeFalse()
        ->and(Schema::hasColumn('questions', 'correct'))->toBeFalse()
        ->and(Schema::hasTable('question_answer_keys'))->toBeTrue();
});

it('refuses questions that break the rules, in plain language', function (array $override, string $message): void {
    expect(fn () => makeQuestion($override))->toThrow(QuestionRuleViolation::class, $message);
})->with([
    'no text' => [['stem' => '   '], 'question text is required'],
    'one option' => [['options' => ['Only one', '', '', '']], 'at least 2 options'],
    'gap between options' => [['options' => ['A text', '', 'C text', '']], 'do not leave an empty option'],
    'same option twice' => [['options' => ['Same', 'same', 'Other']], 'same text'],
    'no correct answer chosen' => [['correct' => ''], 'Choose which option is correct'],
    'correct answer is an empty option' => [['options' => ['x', 'y'], 'correct' => 'D'], 'Choose which option is correct'],
    'formula not closed' => [['stem' => 'Solve $x^2 = 4'], 'not closed'],
    'formula not closed in an option' => [['options' => ['$a', 'b']], 'Option A has a formula'],
    'bad difficulty' => [['difficulty' => 'impossible'], 'difficulty'],
    'bad rights value' => [['rights_status' => 'whatever'], 'rights'],
    'future year' => [['source_year' => 2999], 'year'],
]);

it('refuses a topic that belongs to a different subject', function (): void {
    $other = questionSubject('English');
    $category = app(ManageTopics::class)->save(null, ['subject_id' => $other->id, 'name' => 'Grammar'], adminUser());

    expect(fn () => makeQuestion(['topic_id' => $category->id]))->toThrow(QuestionRuleViolation::class, 'does not belong');
});

it('refuses an archived subject', function (): void {
    $subject = questionSubject('Old subject');
    $subject->forceFill(['status' => 'archived'])->save();

    expect(fn () => makeQuestion(['subject_id' => $subject->id]))->toThrow(QuestionRuleViolation::class, 'active subject');
});

it('stores question text as typed, with no HTML cleaning that could change a formula', function (): void {
    $question = makeQuestion(['stem' => 'Is $a < b$ and $b > c$? <b>bold</b>']);

    expect($question->currentVersion->stem)->toBe('Is $a < b$ and $b > c$? <b>bold</b>');
});

it('edits a draft in place without making a new version', function (): void {
    $author = adminUser();
    $question = makeQuestion([], $author);

    app(SaveQuestion::class)->update($question, questionData(['stem' => 'Changed text', 'options' => ['1', '2'], 'correct' => 'A']), $author);

    $question->refresh();
    expect(QuestionVersion::query()->where('question_id', $question->id)->count())->toBe(1)
        ->and($question->currentVersion->stem)->toBe('Changed text')
        ->and($question->currentVersion->options()->count())->toBe(2)
        ->and($question->currentVersion->correctLabel())->toBe('A');
});

it('never edits an approved version: a change makes the next version and the approved one stays in force', function (): void {
    $question = approvedQuestion();
    $first = $question->approved_version_id;

    app(SaveQuestion::class)->update($question, questionData(['stem' => 'A better wording of $2 + 2$?']), adminUser());

    $question->refresh();
    expect(QuestionVersion::query()->where('question_id', $question->id)->count())->toBe(2)
        ->and($question->current_version_id)->not->toBe($first)
        ->and($question->approved_version_id)->toBe($first)
        ->and($question->status)->toBe('draft')
        ->and(QuestionVersion::query()->find($first)->stem)->toBe('What is $2 + 2$?')
        ->and($question->currentVersion->version_number)->toBe(2);
});

it('does not make a new version when only the settings of an approved question change', function (): void {
    $question = approvedQuestion();

    app(SaveQuestion::class)->update($question, questionData(['difficulty' => 'hard']), adminUser());

    $question->refresh();
    expect(QuestionVersion::query()->where('question_id', $question->id)->count())->toBe(1)
        ->and($question->difficulty)->toBe('hard')->and($question->status)->toBe('approved');
});

it('refuses to edit a question that is waiting for review', function (): void {
    $author = adminUser();
    $question = makeQuestion([], $author);
    app(QuestionWorkflow::class)->submit($question, $author);

    expect(fn () => app(SaveQuestion::class)->update($question->refresh(), questionData(), $author))->toThrow(QuestionRuleViolation::class, 'waiting for review');
});

it('only lets a question into a release when it is approved, not archived and its rights are cleared', function (): void {
    $cleared = approvedQuestion(['stem' => 'Cleared '.uniqid()]);
    approvedQuestion(['stem' => 'Unknown rights '.uniqid(), 'rights_status' => 'unknown']);
    approvedQuestion(['stem' => 'Restricted '.uniqid(), 'rights_status' => 'restricted']);
    makeQuestion(['stem' => 'Draft '.uniqid()]);
    $archived = approvedQuestion(['stem' => 'Archived '.uniqid()]);
    app(QuestionWorkflow::class)->archive($archived, adminUser());

    expect(Question::query()->releasable()->pluck('id')->all())->toBe([$cleared->id]);
});

it('keeps a question releasable at its approved version while a newer draft version exists', function (): void {
    $question = approvedQuestion();
    app(SaveQuestion::class)->update($question, questionData(['stem' => 'New draft wording']), adminUser());

    expect(Question::query()->releasable()->whereKey($question->id)->exists())->toBeTrue();
});

it('attaches pictures to a version and copies them to the next version', function (): void {
    $author = adminUser();
    $question = makeQuestion([], $author);
    app(SaveQuestion::class)->update($question, questionData(), $author, [['slot' => 'stem', 'file' => UploadedFile::fake()->image('diagram.png', 120, 80), 'alt' => 'A triangle']]);

    $media = QuestionMedia::query()->firstOrFail();
    Storage::disk('local')->assertExists($media->path);
    expect($media->slot)->toBe('stem')->and($media->alt_text)->toBe('A triangle')->and($media->sha256)->toHaveLength(64);

    $workflow = app(QuestionWorkflow::class);
    $workflow->submit($question->refresh(), $author);
    $workflow->approve($question->refresh(), $author);

    app(SaveQuestion::class)->update($question->refresh(), questionData(['stem' => 'Reworded']), $author);

    expect(QuestionMedia::query()->count())->toBe(2)->and(QuestionMedia::query()->pluck('path')->unique())->toHaveCount(1);
});

it('deletes a picture file only when no version still uses it', function (): void {
    $author = adminUser();
    $question = makeQuestion([], $author);
    app(SaveQuestion::class)->update($question, questionData(), $author, [['slot' => 'stem', 'file' => UploadedFile::fake()->image('a.png')]]);
    $media = QuestionMedia::query()->firstOrFail();
    $path = $media->path;

    $store = app(QuestionMediaStore::class);
    $copy = $store->copy($media, QuestionVersion::query()->findOrFail($question->current_version_id));
    $store->remove($media);
    Storage::disk('local')->assertExists($path);

    $store->remove($copy);
    Storage::disk('local')->assertMissing($path);
});

it('refuses pictures that are not PNG, JPEG or WebP', function (): void {
    $version = makeQuestion()->currentVersion;
    $store = app(QuestionMediaStore::class);

    expect(fn () => $store->store($version, 'stem', UploadedFile::fake()->createWithContent('x.svg', '<svg xmlns="http://www.w3.org/2000/svg"><script>alert(1)</script></svg>')))
        ->toThrow(QuestionRuleViolation::class, 'PNG, JPEG or WebP');
    expect(fn () => $store->store($version, 'stem', UploadedFile::fake()->createWithContent('x.png', 'this is not an image')))
        ->toThrow(QuestionRuleViolation::class, 'PNG, JPEG or WebP');
    expect(fn () => $store->store($version, 'bogus', UploadedFile::fake()->image('a.png')))
        ->toThrow(QuestionRuleViolation::class);
});

it('limits a question to three stem pictures and an option to one', function (): void {
    $version = makeQuestion()->currentVersion;
    $store = app(QuestionMediaStore::class);

    foreach (range(1, 3) as $i) {
        $store->store($version, 'stem', UploadedFile::fake()->image("p{$i}.png"));
    }
    expect(fn () => $store->store($version, 'stem', UploadedFile::fake()->image('p4.png')))->toThrow(QuestionRuleViolation::class, 'up to 3');

    $store->store($version, 'option:A', UploadedFile::fake()->image('o1.png'));
    expect(fn () => $store->store($version, 'option:A', UploadedFile::fake()->image('o2.png')))->toThrow(QuestionRuleViolation::class, 'one picture');
});

it('writes audit entries without the answer key or the question text', function (): void {
    makeQuestion(['stem' => 'SECRET STEM TEXT']);

    $entry = \App\Domain\Audit\Models\AuditLog::query()->where('action', 'question.created')->firstOrFail();
    expect(json_encode($entry->after_json))->not->toContain('SECRET STEM TEXT')->and($entry->after_json)->toHaveKey('stem_hash');
});
