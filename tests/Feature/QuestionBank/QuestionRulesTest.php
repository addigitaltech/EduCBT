<?php

use App\Domain\QuestionBank\Actions\ManageTopics;
use App\Domain\QuestionBank\Actions\QuestionMediaStore;
use App\Domain\QuestionBank\Actions\QuestionWorkflow;
use App\Domain\QuestionBank\Actions\SaveQuestion;
use App\Domain\QuestionBank\Models\ExaminationCategory;
use App\Domain\QuestionBank\Models\Question;
use App\Domain\QuestionBank\Models\QuestionMedia;
use App\Domain\QuestionBank\Models\QuestionOption;
use App\Domain\QuestionBank\Models\QuestionVersion;
use App\Domain\QuestionBank\Support\ContentHash;
use App\Domain\QuestionBank\Support\QuestionRuleViolation;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use App\Support\Profile\Profile;

beforeEach(fn () => Storage::fake('local'));

it('uses the table names of the profile it runs in', function (): void {
    $prefix = Profile::current()->isSchool() ? 'local_' : '';

    expect((new Question)->getTable())->toBe($prefix.'questions')
        ->and((new QuestionVersion)->getTable())->toBe($prefix.'question_versions')
        ->and((new QuestionOption)->getTable())->toBe($prefix.'question_options')
        ->and(Schema::hasTable($prefix.'question_answers'))->toBeTrue()
        ->and(Schema::hasTable($prefix.'question_explanations'))->toBeTrue()
        ->and(Schema::hasTable($prefix.'question_examination_mappings'))->toBeTrue()
        ->and(Schema::hasTable($prefix === '' ? 'local_questions' : 'questions'))->toBeFalse();
});

it('saves an objective question with options that have their own identity and a separate answer', function (): void {
    $question = makeQuestion();
    $version = currentVersion($question);

    expect($question->status)->toBe('draft')->and($question->origin)->toBe(Profile::current()->isSchool() ? 'local' : 'central_authored')
        ->and($question->is_locked)->toBeFalse()->and($question->current_version_no)->toBe(1)->and($question->published_version_no)->toBeNull()
        ->and($version->version_no)->toBe(1)->and($version->status)->toBe('draft')->and($version->content_hash)->toBeNull()
        ->and($version->stem)->toBe('<p>What is $2 + 2$?</p>')->and($version->content_format)->toBe('html_math')
        ->and($version->options->pluck('position')->all())->toBe([1, 2, 3, 4])
        ->and($version->options->pluck('uuid')->unique())->toHaveCount(4)
        ->and($version->correctLetter())->toBe('B')
        ->and($version->answer->option_id)->toBe($version->options[1]->id);

    // The correct answer is deliberately not a column on the question or its options.
    expect(Schema::hasColumn((new QuestionOption)->getTable(), 'is_correct'))->toBeFalse()
        ->and(Schema::hasColumn((new Question)->getTable(), 'correct'))->toBeFalse();
});

it('saves a theory question with an expected answer and no options', function (): void {
    $question = makeQuestion(['question_type' => 'theory', 'options' => ['ignored'], 'correct' => '', 'expected_answer' => 'Photosynthesis uses light.', 'max_marks' => 5, 'stem' => 'Explain photosynthesis.']);
    $version = currentVersion($question);

    expect($question->question_type)->toBe('theory')->and($version->options)->toHaveCount(0)
        ->and($version->answer->option_id)->toBeNull()->and($version->answer->expected_answer)->toBe('Photosynthesis uses light.')
        ->and((float) $version->max_marks)->toBe(5.0);
});

it('stores a guide and an explanation separately from the question content', function (): void {
    $version = currentVersion(makeQuestion(['explanation' => 'Because 2 and 2 make 4.', 'marking_guide' => 'Award one mark.']));

    expect($version->explanation->explanation)->toBe('<p>Because 2 and 2 make 4.</p>')->and($version->explanation->marking_guide)->toBe('Award one mark.');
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
    'bad type' => [['question_type' => 'essay'], 'objective or theory'],
    'bad difficulty' => [['difficulty' => 'impossible'], 'difficulty'],
    'bad rights value' => [['rights_status' => 'whatever'], 'rights'],
    'bad source' => [['source_type' => 'rumour'], 'came from'],
    'future year' => [['source_year' => 2999], 'year'],
    'zero marks' => [['max_marks' => 0], 'Marks'],
    'marks not a number' => [['max_marks' => 'lots'], 'Marks'],
    'stem too long' => [['stem' => str_repeat('a', 5001)], 'too long'],
]);

it('refuses a topic from another subject and an archived subject', function (): void {
    $other = questionSubject('English');
    $topic = app(ManageTopics::class)->save(null, ['subject_id' => $other->id, 'name' => 'Grammar'], adminUser());
    expect(fn () => makeQuestion(['topic_id' => $topic->id]))->toThrow(QuestionRuleViolation::class, 'does not belong');

    $old = questionSubject('Old subject');
    $old->forceFill(['status' => 'archived'])->save();
    expect(fn () => makeQuestion(['subject_id' => $old->id]))->toThrow(QuestionRuleViolation::class, 'active subject');
});

it('stores question text escaped, so nothing typed can become markup', function (): void {
    $version = currentVersion(makeQuestion(['stem' => 'Is $a < b$? <script>alert(1)</script>', 'options' => ['<b>yes</b>', 'no']]));

    expect($version->stem)->toBe('<p>Is $a &lt; b$? &lt;script&gt;alert(1)&lt;/script&gt;</p>')
        ->and($version->options[0]->content)->toBe('<p>&lt;b&gt;yes&lt;/b&gt;</p>');
});

it('edits a draft in place without making a new version', function (): void {
    $author = adminUser();
    $question = makeQuestion([], $author);

    app(SaveQuestion::class)->update($question, questionData(['stem' => 'Changed text', 'options' => ['1', '2'], 'correct' => 'A']), $author);

    $version = currentVersion($question);
    expect(QuestionVersion::query()->where('question_id', $question->id)->count())->toBe(1)
        ->and($version->stem)->toBe('<p>Changed text</p>')->and($version->options)->toHaveCount(2)->and($version->correctLetter())->toBe('A');
});

it('freezes a version on submit, fixes its content hash and refuses every later change', function (): void {
    $author = adminUser();
    $question = makeQuestion([], $author);
    app(QuestionWorkflow::class)->submit($question, $author);

    $version = currentVersion($question);
    expect($version->status)->toBe('submitted')->and($version->submitted_at)->not->toBeNull()
        ->and($version->content_hash)->toHaveLength(64)->and($version->content_hash)->toBe(ContentHash::for($version))
        ->and($version->provenance_snapshot['rights_status'])->toBe('own_work');

    expect(fn () => $version->forceFill(['stem' => '<p>tampered</p>'])->save())->toThrow(QuestionRuleViolation::class, 'cannot be changed');
    expect(fn () => $version->options[0]->forceFill(['content' => '<p>tampered</p>'])->save())->toThrow(QuestionRuleViolation::class, 'draft version');
    expect(fn () => QuestionOption::query()->create(['uuid' => (string) Str::uuid(), 'version_id' => $version->id, 'position' => 5, 'content' => 'x', 'content_format' => 'html_basic']))->toThrow(QuestionRuleViolation::class);
    expect(fn () => $version->answer->forceFill(['option_id' => $version->options[0]->id])->save())->toThrow(QuestionRuleViolation::class);
    expect(fn () => app(SaveQuestion::class)->update($question->refresh(), questionData(), $author))->toThrow(QuestionRuleViolation::class, 'submitted for review');
});

it('changes the content hash when any part of the content changes', function (): void {
    $question = makeQuestion(['stem' => 'Hash test']);
    $before = ContentHash::for(currentVersion($question));

    expect(ContentHash::for(currentVersion($question)))->toBe($before);

    $edits = [
        'an option' => fn ($v) => $v->options[0]->forceFill(['content' => '<p>changed</p>'])->save(),
        'the answer' => fn ($v) => $v->answer->forceFill(['option_id' => $v->options[2]->id])->save(),
        'the marks' => fn ($v) => $v->forceFill(['max_marks' => 3])->save(),
        'the stem' => fn ($v) => $v->forceFill(['stem' => '<p>different</p>'])->save(),
    ];

    foreach ($edits as $name => $edit) {
        $edit(currentVersion($question));
        $after = ContentHash::for(currentVersion($question));
        expect($after)->not->toBe($before, "changing {$name} must change the hash");
        $before = $after;
    }
});

it('after changes are requested, saving starts version 2 and unchanged options keep their identity', function (): void {
    $author = adminUser();
    $workflow = app(QuestionWorkflow::class);
    $question = inReviewQuestion([], $author);
    $v1 = currentVersion($question);
    $uuids = $v1->options->pluck('uuid', 'position')->all();

    $workflow->requestChanges($question, adminUser(), 'Option C is ambiguous');
    app(SaveQuestion::class)->update($question->refresh(), questionData(['options' => ['3', '4', 'Five', '6']]), $author);

    $question->refresh();
    $v2 = currentVersion($question);

    expect($question->status)->toBe('draft')->and($question->current_version_no)->toBe(2)->and($v2->status)->toBe('draft')
        ->and(QuestionVersion::query()->where('question_id', $question->id)->where('version_no', 1)->value('status'))->toBe('superseded')
        ->and($v2->options->firstWhere('position', 1)->uuid)->toBe($uuids[1])
        ->and($v2->options->firstWhere('position', 2)->uuid)->toBe($uuids[2])
        ->and($v2->options->firstWhere('position', 3)->uuid)->not->toBe($uuids[3])
        ->and($v2->options->firstWhere('position', 4)->uuid)->toBe($uuids[4]);
});

it('never edits an approved version: a content change makes version 2 and version 1 stays in force', function (): void {
    $question = approvedQuestion();
    $first = currentVersion($question);

    app(SaveQuestion::class)->update($question, questionData(['stem' => 'A better wording of $2 + 2$?']), adminUser());

    $question->refresh();
    expect($question->current_version_no)->toBe(2)->and($question->published_version_no)->toBe(1)->and($question->status)->toBe('draft')
        ->and($first->fresh()->stem)->toBe('<p>What is $2 + 2$?</p>')->and($first->fresh()->status)->toBe('approved')
        ->and(currentVersion($question)->stem)->toBe('<p>A better wording of $2 + 2$?</p>');
});

it('does not make a new version when only the settings of an approved question change', function (): void {
    $question = approvedQuestion();

    app(SaveQuestion::class)->update($question, questionData(['difficulty' => 'hard']), adminUser());

    $question->refresh();
    expect(QuestionVersion::query()->where('question_id', $question->id)->count())->toBe(1)
        ->and($question->difficulty)->toBe('hard')->and($question->status)->toBe('approved');
});

it('only lets a question into a release when it is approved, not retired and its rights are cleared', function (): void {
    $cleared = approvedQuestion(['stem' => 'Cleared '.uniqid()]);
    approvedQuestion(['stem' => 'Unverified '.uniqid(), 'rights_status' => 'unverified']);
    approvedQuestion(['stem' => 'Restricted '.uniqid(), 'rights_status' => 'restricted']);
    approvedQuestion(['stem' => 'Not permitted '.uniqid(), 'rights_status' => 'not_permitted']);
    $permitted = approvedQuestion(['stem' => 'Permitted '.uniqid(), 'rights_status' => 'permitted']);
    makeQuestion(['stem' => 'Draft '.uniqid()]);
    $retired = approvedQuestion(['stem' => 'Retired '.uniqid()]);
    app(QuestionWorkflow::class)->retire($retired, adminUser());

    expect(Question::query()->releasable()->pluck('id')->sort()->values()->all())->toBe(collect([$cleared->id, $permitted->id])->sort()->values()->all());
});

it('keeps a question releasable at its approved version while a newer draft version exists', function (): void {
    $question = approvedQuestion();
    app(SaveQuestion::class)->update($question, questionData(['stem' => 'New draft wording']), adminUser());

    expect(Question::query()->releasable()->whereKey($question->id)->exists())->toBeTrue();
});

it('links a question to examination categories and years, without duplicates', function (): void {
    $waec = ExaminationCategory::query()->create(['name' => 'WAEC', 'code' => 'WAEC']);
    $jamb = ExaminationCategory::query()->create(['name' => 'JAMB', 'code' => 'JAMB']);

    $question = makeQuestion(['mappings' => [
        ['category_id' => $waec->id, 'exam_year' => 2019, 'paper_reference' => 'Paper 1, Q14'],
        ['category_id' => $waec->id, 'exam_year' => 2020],
        ['category_id' => $jamb->id, 'exam_year' => 2018],
        ['category_id' => '', 'exam_year' => ''],
    ]]);

    expect($question->mappings)->toHaveCount(3)->and($question->mappings->first()->paper_reference)->toBe('Paper 1, Q14');

    expect(fn () => makeQuestion(['mappings' => [['category_id' => $waec->id, 'exam_year' => 2019], ['category_id' => $waec->id, 'exam_year' => 2019]]]))->toThrow(QuestionRuleViolation::class, 'twice');
    expect(fn () => makeQuestion(['mappings' => [['category_id' => 99999]]]))->toThrow(QuestionRuleViolation::class, 'valid examination category');

    app(SaveQuestion::class)->update($question, questionData(['mappings' => [['category_id' => $jamb->id, 'exam_year' => 2021]]]), adminUser());
    expect($question->refresh()->mappings)->toHaveCount(1);
});

it('attaches pictures to a version, copies them to the next version and keeps option pictures with their option', function (): void {
    $author = adminUser();
    $question = makeQuestion([], $author);
    app(SaveQuestion::class)->update($question, questionData(), $author, [
        ['role' => 'stem', 'position' => null, 'file' => UploadedFile::fake()->image('diagram.png', 120, 80), 'alt' => 'A triangle'],
        ['role' => 'option', 'position' => 2, 'file' => UploadedFile::fake()->image('b.png'), 'alt' => 'Graph B'],
    ]);

    $stem = QuestionMedia::query()->where('role', 'stem')->firstOrFail();
    Storage::disk('local')->assertExists($stem->path);
    expect($stem->alt_text)->toBe('A triangle')->and($stem->sha256)->toHaveLength(64)->and($stem->kind)->toBe('image');

    $workflow = app(QuestionWorkflow::class);
    $workflow->submit($question->refresh(), $author);
    $workflow->startReview($question->refresh(), $author);
    $workflow->approve($question->refresh(), $author);

    app(SaveQuestion::class)->update($question->refresh(), questionData(['stem' => 'Reworded']), $author);

    $v2 = currentVersion($question);
    $optionB = $v2->options->firstWhere('position', 2);

    expect(QuestionMedia::query()->count())->toBe(4)->and(QuestionMedia::query()->pluck('path')->unique())->toHaveCount(2)
        ->and($v2->media->where('role', 'option')->first()->option_id)->toBe($optionB->id);
});

it('deletes a picture file only when no version still uses it', function (): void {
    $author = adminUser();
    $question = makeQuestion([], $author);
    app(SaveQuestion::class)->update($question, questionData(), $author, [['role' => 'stem', 'position' => null, 'file' => UploadedFile::fake()->image('a.png')]]);
    $media = QuestionMedia::query()->firstOrFail();
    $path = $media->path;

    $store = app(QuestionMediaStore::class);
    $copy = $store->copy($media, currentVersion($question), null);
    $store->remove($media);
    Storage::disk('local')->assertExists($path);

    $store->remove($copy);
    Storage::disk('local')->assertMissing($path);
});

it('refuses pictures that are not PNG, JPEG or WebP, and too many', function (): void {
    $version = currentVersion(makeQuestion());
    $store = app(QuestionMediaStore::class);

    expect(fn () => $store->store($version, 'stem', null, UploadedFile::fake()->createWithContent('x.svg', '<svg xmlns="http://www.w3.org/2000/svg"><script>alert(1)</script></svg>')))->toThrow(QuestionRuleViolation::class, 'PNG, JPEG or WebP');
    expect(fn () => $store->store($version, 'stem', null, UploadedFile::fake()->createWithContent('x.png', 'not an image')))->toThrow(QuestionRuleViolation::class, 'PNG, JPEG or WebP');
    expect(fn () => $store->store($version, 'bogus', null, UploadedFile::fake()->image('a.png')))->toThrow(QuestionRuleViolation::class);

    foreach (range(1, 3) as $i) {
        $store->store($version, 'stem', null, UploadedFile::fake()->image("p{$i}.png"));
    }
    expect(fn () => $store->store($version, 'stem', null, UploadedFile::fake()->image('p4.png')))->toThrow(QuestionRuleViolation::class, 'up to 3');

    $option = $version->options[0];
    $store->store($version, 'option', $option, UploadedFile::fake()->image('o1.png'));
    expect(fn () => $store->store($version, 'option', $option, UploadedFile::fake()->image('o2.png')))->toThrow(QuestionRuleViolation::class, 'one picture');
});

it('writes audit entries without the answer or the question text', function (): void {
    makeQuestion(['stem' => 'SECRET STEM TEXT']);

    $entry = \App\Domain\Audit\Models\AuditLog::query()->where('action', 'question.created')->firstOrFail();
    expect(json_encode($entry->after_json))->not->toContain('SECRET STEM TEXT')->and($entry->after_json)->toHaveKey('version_no');
});
