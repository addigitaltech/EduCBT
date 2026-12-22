<?php

use App\Domain\Academics\Models\Subject;
use App\Domain\QuestionBank\Actions\ManageTopics;
use App\Domain\QuestionBank\Actions\QuestionWorkflow;
use App\Domain\QuestionBank\Models\Question;
use App\Domain\QuestionBank\Models\QuestionMedia;
use App\Domain\QuestionBank\Models\ExaminationCategory;
use App\Domain\QuestionBank\Models\Topic;
use App\Domain\School\Actions\ManageStaff;
use App\Support\Profile\Profile;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Storage;

beforeEach(fn () => Storage::fake('local'));

function subjectTeacher(Subject $subject, array $permissions = ['questions.view', 'questions.manage']): \App\Domain\Identity\Models\User
{
    $teacher = userWith($permissions);

    if (Profile::current()->isSchool()) {
        app(ManageStaff::class)->assign($teacher, [
            'class_id' => makeClass('Class '.uniqid(), ['A'])->id,
            'arm_id' => null,
            'subject_id' => $subject->id,
            'kind' => 'subject_teacher',
        ], adminUser());
    }

    return $teacher;
}

function formPayload(array $override = []): array
{
    return $override + [
        'subject_id' => questionSubject()->id,
        'question_type' => 'objective',
        'difficulty' => 'medium',
        'max_marks' => 1,
        'rights_status' => 'own_work',
        'stem' => 'What is $2 + 2$?',
        'options' => ['3', '4', '5', ''],
        'correct' => 'B',
    ];
}

dataset('question routes', [
    'list' => ['get', '/questions', 'questions.view'],
    'topics page' => ['get', '/questions/topics', 'questions.view'],
    'write form' => ['get', '/questions/create', 'questions.manage'],
    'save new' => ['post', '/questions', 'questions.manage'],
    'export' => ['get', '/questions/export', 'questions.export'],
    'add topic' => ['post', '/questions/topics', 'topics.manage'],
]);

it('sends guests to sign in', function (string $method, string $uri, string $permission): void {
    $this->{$method}($uri)->assertRedirect('/login');
})->with('question routes');

it('forbids people who lack the permission', function (string $method, string $uri, string $permission): void {
    $others = array_values(array_diff(allPermissionKeys(), [$permission]));

    $this->actingAs(userWith($others))->{$method}($uri, [])->assertForbidden();
})->with('question routes');

it('lets people who hold the permission reach the pages', function (): void {
    $this->actingAs(userWith(['questions.view']))->get('/questions')->assertOk();
    $this->actingAs(userWith(['questions.view']))->get('/questions/topics')->assertOk();
    $this->actingAs(userWith(['questions.manage']))->get('/questions/create')->assertOk();
    $this->actingAs(userWith(['questions.manage']))->post('/questions', [])->assertSessionHasErrors();
    $this->actingAs(userWith(['questions.export']))->get('/questions/export')->assertOk();
    $this->actingAs(userWith(['topics.manage']))->post('/questions/topics', [])->assertSessionHasErrors();
});

it('guards the review and retire steps with their own permissions', function (): void {
    $question = approvedQuestion();
    $writer = userWith(['questions.view', 'questions.view_all', 'questions.manage']);

    $this->actingAs($writer)->post(route('questions.start_review', $question))->assertForbidden();
    $this->post(route('questions.approve', $question))->assertForbidden();
    $this->post(route('questions.reject', $question), ['note' => 'x'])->assertForbidden();
    $this->post(route('questions.changes', $question), ['note' => 'x'])->assertForbidden();
    $this->actingAs(userWith(['questions.view', 'questions.view_all']))->post(route('questions.retire', $question))->assertForbidden();
});

it('saves a question from the form and shows it with its text escaped', function (): void {
    $this->actingAs(adminUser());

    $this->post('/questions', formPayload(['stem' => 'Hello <script>alert(1)</script> $x^2$']))->assertRedirect();

    $question = Question::query()->firstOrFail();
    $page = $this->get(route('questions.show', $question))->assertOk();
    $page->assertDontSee('<script>alert(1)</script>', false)->assertSee('&lt;script&gt;alert(1)&lt;/script&gt;', false);
    expect(currentVersion($question)->options)->toHaveCount(3);
});

it('shows the rule that was broken and keeps what was typed', function (): void {
    $this->actingAs(adminUser());

    $this->from('/questions/create')->post('/questions', formPayload(['correct' => 'D']))
        ->assertRedirect('/questions/create')->assertSessionHasErrors('question')->assertSessionHasInput('stem');
    expect(Question::query()->count())->toBe(0);
});

it('rejects a wrongly shaped form before it reaches the rules', function (): void {
    $this->actingAs(adminUser());

    $this->post('/questions', formPayload(['difficulty' => 'x']))->assertSessionHasErrors('difficulty');
    $this->post('/questions', formPayload(['stem' => str_repeat('a', 5001)]))->assertSessionHasErrors('stem');
    $this->post('/questions', formPayload(['stem_images' => [UploadedFile::fake()->create('a.svg', 5, 'image/svg+xml')]]))->assertSessionHasErrors('stem_images.0');
});

it('saves pictures from the form and serves them only to people who may see the question', function (): void {
    $this->actingAs(adminUser());
    $this->post('/questions', formPayload(['stem_images' => [UploadedFile::fake()->image('d.png', 50, 50)], 'stem_alt' => ['A diagram']]))->assertRedirect();

    $media = QuestionMedia::query()->firstOrFail();
    $this->get(route('questions.media', $media))->assertOk()->assertHeader('X-Content-Type-Options', 'nosniff');

    auth()->logout();
    $this->get(route('questions.media', $media))->assertRedirect('/login');
    $this->actingAs(userWith(['questions.view']))->get(route('questions.media', $media))->assertForbidden();
    $this->actingAs(userWith([]))->get(route('questions.media', $media))->assertForbidden();
});

it('edits a question from the form and refuses it while it is waiting for review', function (): void {
    $admin = adminUser();
    $question = makeQuestion([], $admin);
    $this->actingAs($admin);

    $this->put(route('questions.update', $question), formPayload(['stem' => 'Edited stem']))->assertRedirect(route('questions.show', $question));
    expect(currentVersion($question)->stem)->toBe('<p>Edited stem</p>');

    $this->post(route('questions.submit', $question))->assertRedirect();
    expect($question->refresh()->status)->toBe('submitted');
    $this->put(route('questions.update', $question), formPayload(['stem' => 'Too late']))->assertForbidden();
    $this->get(route('questions.edit', $question))->assertRedirect(route('questions.show', $question));
});

it('lets a person change only their own questions unless they may change all', function (): void {
    $mine = userWith(['questions.view', 'questions.manage']);
    $theirs = makeQuestion(['stem' => 'Someone else wrote this'], adminUser());
    $own = makeQuestion(['stem' => 'I wrote this'], $mine);

    $this->actingAs($mine)->put(route('questions.update', $theirs), formPayload())->assertForbidden();
    $this->put(route('questions.update', $own), formPayload(['stem' => 'Mine, edited']))->assertRedirect();

    $all = userWith(['questions.view', 'questions.view_all', 'questions.manage', 'questions.manage_all']);
    $this->actingAs($all)->put(route('questions.update', $theirs), formPayload(['stem' => 'Edited by manager']))->assertRedirect();
    expect(currentVersion($theirs)->stem)->toBe('<p>Edited by manager</p>');
});

it('runs the review steps from the screen', function (): void {
    $author = adminUser();
    $question = makeQuestion([], $author);
    $reviewer = userWith(['questions.view', 'questions.view_all', 'questions.review']);

    $this->actingAs($author)->post(route('questions.submit', $question))->assertRedirect();
    $this->actingAs($reviewer)->post(route('questions.start_review', $question))->assertRedirect();
    $this->post(route('questions.changes', $question), ['note' => ''])->assertSessionHasErrors('note');
    $this->post(route('questions.changes', $question), ['note' => 'Please fix option B'])->assertRedirect();
    expect($question->refresh()->status)->toBe('correction_requested');

    $this->actingAs($author)->put(route('questions.update', $question), formPayload(['stem' => 'Fixed wording']))->assertRedirect();
    $this->post(route('questions.submit', $question))->assertRedirect();
    $this->actingAs($reviewer)->post(route('questions.start_review', $question))->assertRedirect();
    $this->post(route('questions.approve', $question))->assertRedirect();
    expect($question->refresh()->status)->toBe('approved')->and($question->published_version_no)->toBe(2);

    $this->actingAs($author)->post(route('questions.retire', $question))->assertRedirect();
    expect($question->refresh()->status)->toBe('retired');
});

it('rejects a question from the screen, with a reason', function (): void {
    $question = inReviewQuestion();
    $reviewer = userWith(['questions.view', 'questions.view_all', 'questions.review']);

    $this->actingAs($reviewer)->post(route('questions.reject', $question), ['note' => ''])->assertSessionHasErrors('note');
    $this->post(route('questions.reject', $question), ['note' => 'Wrong level'])->assertRedirect();

    expect($question->refresh()->status)->toBe('rejected');
});

it('deletes a never-submitted draft from the screen', function (): void {
    $admin = adminUser();
    $draft = makeQuestion(['stem' => 'To be deleted'], $admin);

    $this->actingAs($admin)->delete(route('questions.discard', $draft))->assertRedirect(route('questions.index'));

    expect(Question::query()->whereKey($draft->id)->exists())->toBeFalse();
});

it('shows the approval controls only to reviewers, and tells authors why they cannot approve their own', function (): void {
    $author = userWith(['questions.view', 'questions.view_all', 'questions.manage', 'questions.review']);
    $question = inReviewQuestion([], $author);

    $this->actingAs($author)->get(route('questions.show', $question))->assertOk()->assertSee('someone else must approve it')->assertDontSee('Approve this version');
    $this->actingAs(adminUser())->get(route('questions.show', $question))->assertSee('Approve this version');
    $this->actingAs(userWith(['questions.view', 'questions.view_all']))->get(route('questions.show', $question))->assertDontSee('Approve this version');
});

it('shows the frozen fingerprint and the history on the question page', function (): void {
    $question = inReviewQuestion();

    $hash = currentVersion($question)->content_hash;
    $this->actingAs(adminUser())->get(route('questions.show', $question))->assertOk()
        ->assertSee(substr($hash, 0, 12))->assertSee('Submitted for review')->assertSee('Review started')->assertSee('frozen');
});

it('shows a teacher their own questions and approved questions in their subjects only', function (): void {
    skipUnlessSchool();
    activeSession();
    $maths = questionSubject('Mathematics');
    $english = questionSubject('English');
    $teacher = subjectTeacher($maths);

    $approvedMaths = approvedQuestion(['stem' => 'Approved maths question', 'subject_id' => $maths->id]);
    $approvedEnglish = approvedQuestion(['stem' => 'Approved english question', 'subject_id' => $english->id]);
    $othersDraft = makeQuestion(['stem' => 'Someone elses maths draft', 'subject_id' => $maths->id]);
    makeQuestion(['stem' => 'My own maths draft', 'subject_id' => $maths->id], $teacher);

    $this->actingAs($teacher)->get('/questions')->assertOk()
        ->assertSee('Approved maths question')->assertSee('My own maths draft')
        ->assertDontSee('Approved english question')->assertDontSee('Someone elses maths draft');

    $this->get(route('questions.show', $approvedMaths))->assertOk();
    $this->get(route('questions.show', $approvedEnglish))->assertForbidden();
    $this->get(route('questions.show', $othersDraft))->assertForbidden();
});

it('lets a teacher write questions only for subjects they teach', function (): void {
    skipUnlessSchool();
    activeSession();
    $maths = questionSubject('Mathematics');
    $english = questionSubject('English');
    $teacher = subjectTeacher($maths);

    $this->actingAs($teacher)->post('/questions', formPayload(['subject_id' => $english->id]))->assertSessionHasErrors('subject_id');
    $this->post('/questions', formPayload(['subject_id' => $maths->id]))->assertRedirect();
    expect(Question::query()->count())->toBe(1);

    $this->get('/questions/create')->assertOk()->assertSee('Mathematics')->assertDontSee('<option value="'.$english->id.'">', false);
});

it('shows everything to people who may view all, and only their own to others', function (): void {
    makeQuestion(['stem' => 'First draft question']);
    makeQuestion(['stem' => 'Second draft question']);

    $this->actingAs(userWith(['questions.view', 'questions.view_all']))->get('/questions')->assertSee('First draft question')->assertSee('Second draft question');
    $this->actingAs(userWith(['questions.view']))->get('/questions')->assertOk()->assertDontSee('First draft question');
});

it('filters and searches the list, treating search symbols as plain text', function (): void {
    makeQuestion(['stem' => 'Photosynthesis happens in the leaf', 'difficulty' => 'hard']);
    makeQuestion(['stem' => 'Capital of Nigeria is 100% Abuja', 'difficulty' => 'easy']);
    $this->actingAs(adminUser());

    $this->get('/questions?q=Photosynthesis')->assertSee('Photosynthesis')->assertDontSee('Capital of Nigeria');
    $this->get('/questions?difficulty=easy')->assertSee('Capital of Nigeria')->assertDontSee('Photosynthesis');
    $this->get('/questions?q='.urlencode('100%'))->assertSee('Capital of Nigeria')->assertDontSee('Photosynthesis');
    $this->get('/questions?q='.urlencode('%'))->assertSee('Capital of Nigeria')->assertDontSee('Photosynthesis');
    $this->get('/questions?q='.urlencode('_'))->assertOk()->assertDontSee('Capital of Nigeria');
});

it('exports questions with answers as a spreadsheet-safe file, for people allowed to export', function (): void {
    makeQuestion(['stem' => '=HYPERLINK("http://bad.test","x")', 'options' => ['+cmd', '-cmd', '@sum']]);
    $this->actingAs(userWith(['questions.view', 'questions.view_all']))->get('/questions/export')->assertForbidden();

    $csv = $this->actingAs(userWith(['questions.view', 'questions.view_all', 'questions.export']))->get('/questions/export')->assertOk()->streamedContent();

    expect($csv)->toContain('Question,"Option A"')->toContain("'=HYPERLINK")->toContain("'+cmd")->toContain("'-cmd")->toContain("'@sum")
        ->and($csv)->not->toContain(',=HYPERLINK');
});

it('limits an export to what the person may see', function (): void {
    skipUnlessSchool();
    activeSession();
    $maths = questionSubject('Mathematics');
    approvedQuestion(['stem' => 'Visible maths item', 'subject_id' => $maths->id]);
    approvedQuestion(['stem' => 'Hidden english item', 'subject_id' => questionSubject('English')->id]);
    $teacher = subjectTeacher($maths, ['questions.view', 'questions.manage', 'questions.export']);

    $csv = $this->actingAs($teacher)->get('/questions/export')->streamedContent();

    expect($csv)->toContain('Visible maths item')->not->toContain('Hidden english item');
});

it('manages topics and subtopics, two levels deep, without duplicates', function (): void {
    $subject = questionSubject();
    $this->actingAs(adminUser());

    $this->post('/questions/topics', ['subject_id' => $subject->id, 'name' => 'Algebra'])->assertRedirect();
    $category = Topic::query()->firstOrFail();

    $this->post('/questions/topics', ['subject_id' => $subject->id, 'parent_id' => $category->id, 'name' => 'Quadratic equations'])->assertRedirect();
    $topic = Topic::query()->where('parent_id', $category->id)->firstOrFail();

    $this->post('/questions/topics', ['subject_id' => $subject->id, 'name' => 'algebra'])->assertSessionHasErrors('topic');
    $this->post('/questions/topics', ['subject_id' => $subject->id, 'parent_id' => $topic->id, 'name' => 'Too deep'])->assertSessionHasErrors('topic');

    $this->put(route('topics.update', $topic), ['name' => 'Quadratics'])->assertRedirect();
    expect($topic->refresh()->name)->toBe('Quadratics');

    $this->post(route('topics.status', $category), ['status' => 'archived'])->assertRedirect();
    expect($topic->refresh()->status)->toBe('archived');

    $this->get('/questions/topics')->assertOk()->assertSee('Algebra');
});

it('filters the list by a topic and the subtopics inside it', function (): void {
    $subject = questionSubject();
    $manage = app(ManageTopics::class);
    $category = $manage->save(null, ['subject_id' => $subject->id, 'name' => 'Algebra'], adminUser());
    $topic = $manage->save(null, ['subject_id' => $subject->id, 'parent_id' => $category->id, 'name' => 'Quadratics'], adminUser());
    makeQuestion(['stem' => 'In a topic', 'topic_id' => $topic->id]);
    makeQuestion(['stem' => 'No topic at all']);

    $this->actingAs(adminUser())->get('/questions?topic_id='.$category->id)->assertSee('In a topic')->assertDontSee('No topic at all');
});

it('manages examination categories as data, without duplicates', function (): void {
    $this->actingAs(adminUser());

    $this->post('/questions/categories', ['name' => 'WAEC', 'code' => 'waec'])->assertRedirect();
    $category = ExaminationCategory::query()->firstOrFail();
    expect($category->code)->toBe('WAEC')->and($category->status)->toBe('active');

    $this->post('/questions/categories', ['name' => 'waec'])->assertSessionHasErrors('topic');
    $this->post('/questions/categories', ['name' => 'Other', 'code' => 'WAEC'])->assertSessionHasErrors('topic');

    $this->put(route('categories.update', $category), ['name' => 'WAEC (SSCE)', 'code' => 'WAEC'])->assertRedirect();
    $this->post(route('categories.status', $category), ['status' => 'archived'])->assertRedirect();
    expect($category->refresh()->name)->toBe('WAEC (SSCE)')->and($category->status)->toBe('archived');

    $this->actingAs(userWith(['questions.view']))->post('/questions/categories', ['name' => 'NECO'])->assertForbidden();
    $this->get('/questions/topics')->assertOk()->assertSee('WAEC (SSCE)');
});

it('saves examination mappings and a theory question from the form', function (): void {
    $waec = ExaminationCategory::query()->create(['name' => 'WAEC']);
    $this->actingAs(adminUser());

    $this->post('/questions', formPayload(['mappings' => [['category_id' => $waec->id, 'exam_year' => 2019, 'paper_reference' => 'Q14']]]))->assertRedirect();
    $this->post('/questions', formPayload(['stem' => 'Explain osmosis.', 'question_type' => 'theory', 'options' => ['', '', '', ''], 'correct' => '', 'expected_answer' => 'Movement of water.', 'max_marks' => 5]))->assertRedirect();

    expect(Question::query()->count())->toBe(2)->and(Question::query()->where('question_type', 'theory')->exists())->toBeTrue()
        ->and(Question::query()->first()->mappings)->toHaveCount(1);
    $this->get('/questions?type=theory')->assertSee('Explain osmosis')->assertDontSee('What is');
    $this->get('/questions?category_id='.$waec->id)->assertSee('What is')->assertDontSee('Explain osmosis');
});

it('offers a subject and level screen in the central profile only', function (): void {
    expect(Route::has('taxonomy.index'))->toBe(Profile::current()->isCentral());

    if (Profile::current()->isSchool()) {
        $this->actingAs(adminUser())->get('/taxonomy')->assertNotFound();

        return;
    }

    $this->actingAs(adminUser());
    $this->post(route('taxonomy.subjects.store'), ['name' => 'Physics', 'code' => 'phy'])->assertRedirect();
    $this->post(route('taxonomy.levels.store'), ['level_name' => 'Senior secondary'])->assertRedirect();
    $this->get(route('taxonomy.index'))->assertOk()->assertSee('Physics')->assertSee('Senior secondary');
    $this->actingAs(userWith(['questions.view']))->get(route('taxonomy.index'))->assertForbidden();
});

it('adds the question bank to the navigation only for people who can use it', function (): void {
    $this->actingAs(userWith(['questions.view']))->get('/questions')->assertSee('Question bank');
    $this->actingAs(userWith(['users.view']))->get('/settings/users')->assertDontSee('Question bank');
});
