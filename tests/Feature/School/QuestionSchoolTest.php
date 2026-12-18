<?php

use App\Domain\QuestionBank\Actions\ForkQuestion;
use App\Domain\QuestionBank\Actions\ManageTopics;
use App\Domain\QuestionBank\Actions\QuestionWorkflow;
use App\Domain\QuestionBank\Actions\SaveQuestion;
use App\Domain\QuestionBank\Models\Question;
use App\Domain\QuestionBank\Support\QuestionRuleViolation;
use App\Domain\School\Models\ImportBatch;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

beforeEach(function (): void {
    skipUnlessSchool();
    Storage::fake('local');
});

it('keeps central questions read-only in a school and offers an own copy instead', function (): void {
    $central = centralQuestion();
    $teacher = userWith(['questions.view', 'questions.view_all', 'questions.manage', 'questions.manage_all']);

    $this->actingAs($teacher)->get(route('questions.show', $central))->assertOk()->assertSee('Make my own copy')->assertDontSee('>Edit<', false);
    $this->get(route('questions.edit', $central))->assertForbidden();
    $this->put(route('questions.update', $central), ['stem' => 'x'])->assertForbidden();
    $this->post(route('questions.archive', $central))->assertForbidden();

    expect(fn () => app(SaveQuestion::class)->update($central, questionData(), $teacher))->toThrow(QuestionRuleViolation::class, 'central bank');
    expect(fn () => app(QuestionWorkflow::class)->archive($central, $teacher))->toThrow(QuestionRuleViolation::class);
});

it('forks a central question into an editable school draft and leaves the original untouched', function (): void {
    $central = centralQuestion();
    $stem = $central->currentVersion->stem;
    $teacher = userWith(['questions.view', 'questions.view_all', 'questions.manage', 'questions.manage_all']);

    $response = $this->actingAs($teacher)->post(route('questions.fork', $central));

    $copy = Question::query()->where('forked_from_uuid', $central->uuid)->firstOrFail();
    $response->assertRedirect(route('questions.edit', $copy));

    expect($copy->origin)->toBe('local')->and($copy->status)->toBe('draft')->and($copy->created_by)->toBe($teacher->id)
        ->and($copy->currentVersion->stem)->toBe($stem)->and($copy->currentVersion->correctLabel())->toBe('B')
        ->and($copy->uuid)->not->toBe($central->uuid);

    $this->put(route('questions.update', $copy), ['stem' => 'My version', 'subject_id' => $copy->subject_id, 'difficulty' => 'medium', 'rights_status' => 'owned', 'options' => ['a', 'b'], 'correct' => 'A'])->assertRedirect();
    expect($copy->refresh()->currentVersion->stem)->toBe('My version')->and($central->refresh()->currentVersion->stem)->toBe($stem);
});

it('gives the same copy back when asked twice', function (): void {
    $central = centralQuestion();
    $teacher = userWith(['questions.view', 'questions.view_all', 'questions.manage']);

    $first = app(ForkQuestion::class)->fork($central, $teacher);
    $second = app(ForkQuestion::class)->fork($central, $teacher);

    expect($second->id)->toBe($first->id)->and(Question::query()->where('forked_from_uuid', $central->uuid)->count())->toBe(1);
});

it('refuses to copy a local question or a central question with no approved version', function (): void {
    $local = makeQuestion();
    $unapproved = makeQuestion();
    $unapproved->forceFill(['origin' => 'central'])->save();

    expect(fn () => app(ForkQuestion::class)->fork($local, adminUser()))->toThrow(QuestionRuleViolation::class)
        ->and(fn () => app(ForkQuestion::class)->fork($unapproved, adminUser()))->toThrow(QuestionRuleViolation::class, 'approved version');
});

it('keeps central categories and topics read-only in a school', function (): void {
    $topics = app(ManageTopics::class);
    $category = $topics->save(null, ['subject_id' => questionSubject()->id, 'name' => 'Central category'], adminUser());
    $category->forceFill(['origin' => 'central'])->save();

    expect(fn () => $topics->save($category, ['name' => 'Renamed'], adminUser()))->toThrow(QuestionRuleViolation::class, 'central bank')
        ->and(fn () => $topics->setStatus($category, 'archived', adminUser()))->toThrow(QuestionRuleViolation::class);
});

/* ---- Question import (school profile) ---- */

const Q_HEADER = "Subject,Topic,Difficulty,Question,Option A,Option B,Option C,Option D,Correct,Explanation\n";

function qCsv(string $content): UploadedFile
{
    return UploadedFile::fake()->createWithContent('questions.csv', $content);
}

function qImport(string $csv): ImportBatch
{
    test()->post('/imports/questions', ['file' => qCsv($csv)])->assertRedirect();
    $batch = ImportBatch::query()->latest('id')->firstOrFail();
    $mapping = array_map(fn ($v) => $v === null ? '' : $v, $batch->mapping_json['mapping']);
    test()->post(route('imports.mapping', $batch), ['mapping' => $mapping])->assertRedirect();

    return $batch->fresh();
}

it('matches the columns of a question file and checks each row in plain language', function (): void {
    $maths = questionSubject('Mathematics');
    $category = app(ManageTopics::class)->save(null, ['subject_id' => $maths->id, 'name' => 'Algebra'], adminUser());
    app(ManageTopics::class)->save(null, ['subject_id' => $maths->id, 'parent_id' => $category->id, 'name' => 'Quadratics'], adminUser());
    makeQuestion(['stem' => 'Already in the bank', 'subject_id' => $maths->id]);
    $this->actingAs(adminUser());

    $csv = Q_HEADER
        ."Mathematics,Algebra > Quadratics,easy,Solve \$x^2=4\$,x=2,x=3,x=4,x=5,A,Because 2 squared is 4\n"
        ."Mathematics,,medium,Wrong key,One,Two,,,D,\n"
        ."Astrology,,medium,Unknown subject,One,Two,,,A,\n"
        ."Mathematics,Nonsense,medium,Unknown topic,One,Two,,,A,\n"
        ."Mathematics,,medium,Already in the bank,One,Two,,,A,\n"
        ."Mathematics,,medium,Unclosed \$x formula,One,Two,,,A,\n";

    $batch = qImport($csv);

    expect($batch->total_rows)->toBe(6)->and($batch->valid_rows)->toBe(1)->and($batch->error_rows)->toBe(4)->and($batch->duplicate_rows)->toBe(1);

    $messages = $batch->rows()->where('status', 'error')->get()->map(fn ($row) => json_encode($row->errors_json))->implode(' | ');
    expect($messages)->toContain('Choose which option is correct')->toContain('was not found')->toContain('not closed');
});

it('imports valid questions as drafts owned by the school and skips duplicates', function (): void {
    $maths = questionSubject('Mathematics');
    makeQuestion(['stem' => 'Existing question', 'subject_id' => $maths->id]);
    $admin = adminUser();
    $this->actingAs($admin);

    $batch = qImport(Q_HEADER
        ."Mathematics,,easy,Imported one,A1,B1,C1,D1,C,Why\n"
        ."Mathematics,,hard,Existing question,x,y,,,A,\n"
        ."Mathematics,,hard,Bad one,x,y,,,Z,\n");

    $this->post(route('imports.commit', $batch), ['commit_mode' => 'valid_only'])->assertRedirect();

    $batch->refresh();
    $question = Question::query()->whereHas('currentVersion', fn ($v) => $v->where('stem', 'Imported one'))->firstOrFail();

    expect($batch->status)->toBe('committed')->and($batch->committed_rows)->toBe(1)->and($batch->duplicate_rows)->toBe(1)->and($batch->error_rows)->toBe(1)
        ->and($question->status)->toBe('draft')->and($question->rights_status)->toBe('owned')->and($question->difficulty)->toBe('easy')
        ->and($question->created_by)->toBe($admin->id)->and($question->currentVersion->correctLabel())->toBe('C')
        ->and(Question::query()->count())->toBe(2);
});

it('imports nothing when one row is wrong in all-or-nothing mode', function (): void {
    questionSubject('Mathematics');
    $this->actingAs(adminUser());

    $batch = qImport(Q_HEADER."Mathematics,,easy,Good row,A,B,,,A,\nMathematics,,easy,Bad row,A,B,,,Z,\n");
    $this->post(route('imports.commit', $batch), ['commit_mode' => 'all_or_nothing'])->assertRedirect();

    expect($batch->fresh()->status)->toBe('failed')->and(Question::query()->count())->toBe(0);
});

it('flags the same question twice in one file', function (): void {
    questionSubject('Mathematics');
    $this->actingAs(adminUser());

    $batch = qImport(Q_HEADER."Mathematics,,easy,Same question,A,B,,,A,\nMathematics,,easy,  same   QUESTION ,A,B,,,A,\n");

    expect($batch->valid_rows)->toBe(1)->and($batch->error_rows)->toBe(1);
});

it('needs the import permission, and offers a template', function (): void {
    $this->actingAs(userWith(['questions.view', 'questions.manage']))->get('/imports/questions/create')->assertForbidden();
    $this->post('/imports/questions', ['file' => qCsv(Q_HEADER)])->assertForbidden();

    $importer = userWith(['questions.import']);
    $this->actingAs($importer)->get('/imports/questions/create')->assertOk()->assertSee('Import questions');
    $this->get('/imports/questions/template')->assertOk()->assertHeader('Content-Type', 'text/csv; charset=UTF-8');
});
