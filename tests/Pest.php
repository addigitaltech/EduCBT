<?php

use App\Domain\Access\Models\Role;
use App\Domain\Access\PermissionRegistry;
use App\Domain\Identity\Models\User;
use App\Domain\System\Models\SystemIdentity;
use App\Support\Profile\Profile;
use Database\Seeders\AccessSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/*
|--------------------------------------------------------------------------
| Test setup
|--------------------------------------------------------------------------
| Feature tests run against an installed application (identity row plus
| built-in roles). The same suite runs for each profile: set APP_PROFILE=central
| or APP_PROFILE=school in the environment (CI runs both).
*/

uses(TestCase::class, RefreshDatabase::class)
    ->beforeEach(function (): void {
        $this->withoutVite();
        SystemIdentity::install(Profile::current());
        (new AccessSeeder)->run();
    })
    ->in('Feature');

uses(TestCase::class)->in('Unit', 'Architecture');

/** The profile's administrator account (full access). */
function adminUser(): User
{
    $user = User::factory()->create();
    $slug = \App\Domain\Access\RoleCatalog::administratorSlug(Profile::current());
    $role = Role::query()->where('scope', Profile::current()->value)->where('slug', $slug)->firstOrFail();
    $user->roles()->attach($role->id, ['assigned_by' => null, 'created_at' => now()]);

    return $user;
}

/**
 * A user whose only permissions are the ones listed (through a throw-away custom role).
 *
 * @param  list<string>  $keys
 */
function userWith(array $keys): User
{
    $user = User::factory()->create();
    $role = Role::query()->create([
        'scope' => Profile::current()->value,
        'slug' => 'test_'.uniqid(),
        'name' => 'Test role',
        'is_system' => false,
    ]);
    $role->permissions()->sync(\App\Domain\Access\Models\Permission::query()->whereIn('key', $keys)->pluck('id')->all());
    $user->roles()->attach($role->id, ['assigned_by' => null, 'created_at' => now()]);

    return $user;
}

/** @return list<string> */
function allPermissionKeys(): array
{
    return array_keys(PermissionRegistry::forProfile(Profile::current()));
}


/*
|--------------------------------------------------------------------------
| School-profile helpers (used by tests/Feature/School)
|--------------------------------------------------------------------------
*/

function activeSession(string $name = '2026/2027'): \App\Domain\Academics\Models\AcademicSession
{
    $session = \App\Domain\Academics\Models\AcademicSession::query()->create([
        'name' => $name,
        'starts_on' => '2026-09-01',
        'ends_on' => '2027-07-31',
        'status' => 'active',
        'active_flag' => 1,
    ]);

    \App\Domain\Academics\Models\Term::query()->create([
        'session_id' => $session->id,
        'name' => 'First term',
        'sequence' => 1,
        'starts_on' => '2026-09-01',
        'ends_on' => '2026-12-15',
        'status' => 'active',
        'active_flag' => 1,
    ]);

    return $session;
}

/** @param list<string> $arms */
function makeClass(string $name = 'JSS 1', array $arms = ['A', 'B']): \App\Domain\Academics\Models\SchoolClass
{
    $class = \App\Domain\Academics\Models\SchoolClass::query()->create(['name' => $name, 'sort_order' => 1, 'status' => 'active']);

    foreach ($arms as $arm) {
        \App\Domain\Academics\Models\ClassArm::query()->create(['class_id' => $class->id, 'name' => $arm]);
    }

    return $class->load('arms');
}

function makeSubject(string $name = 'Mathematics'): \App\Domain\Academics\Models\Subject
{
    return \App\Domain\Academics\Models\Subject::query()->create(['name' => $name, 'status' => 'active']);
}

/** @param array<string, mixed> $attributes */
function makeStudent(array $attributes = []): \App\Domain\School\Models\Student
{
    static $n = 0;
    $n++;

    return app(\App\Domain\School\Actions\ManageStudents::class)->create($attributes + [
        'admission_no' => 'ADM/'.str_pad((string) $n, 3, '0', STR_PAD_LEFT),
        'first_name' => 'First'.$n,
        'last_name' => 'Last'.$n,
    ], adminUser());
}

function enrolStudent(\App\Domain\School\Models\Student $student, \App\Domain\Academics\Models\ClassArm $arm): \App\Domain\School\Models\StudentEnrollment
{
    return app(\App\Domain\School\Actions\ManageEnrollments::class)->enrol($student, $arm->load('schoolClass'), adminUser());
}

function skipUnlessSchool(): void
{
    if (! Profile::current()->isSchool()) {
        test()->markTestSkipped('School profile only.');
    }
}


/*
|--------------------------------------------------------------------------
| Question-bank helpers (Phase 3b, both profiles)
|--------------------------------------------------------------------------
*/

function skipUnlessCentral(): void
{
    if (! Profile::current()->isCentral()) {
        test()->markTestSkipped('Central profile only.');
    }
}

function questionSubject(string $name = 'Mathematics'): \App\Domain\Academics\Models\Subject
{
    return \App\Domain\Academics\Models\Subject::query()->firstOrCreate(['name' => $name], ['status' => 'active']);
}

/** @param array<string, mixed> $overrides @return array<string, mixed> */
function questionData(array $overrides = []): array
{
    return $overrides + [
        'subject_id' => questionSubject()->id,
        'question_type' => 'objective',
        'difficulty' => 'medium',
        'rights_status' => 'own_work',
        'max_marks' => 1,
        'stem' => 'What is $2 + 2$?',
        'options' => ['3', '4', '5', '6'],
        'correct' => 'B',
    ];
}

/** @param array<string, mixed> $overrides */
function makeQuestion(array $overrides = [], ?User $by = null): \App\Domain\QuestionBank\Models\Question
{
    return app(\App\Domain\QuestionBank\Actions\SaveQuestion::class)->create(questionData($overrides), $by ?? adminUser());
}

function currentVersion(\App\Domain\QuestionBank\Models\Question $question): \App\Domain\QuestionBank\Models\QuestionVersion
{
    return \App\Domain\QuestionBank\Models\QuestionVersion::query()->with(['options', 'answer', 'explanation', 'media'])
        ->where('question_id', $question->id)->where('version_no', $question->refresh()->current_version_no)->firstOrFail();
}

/** Submitted and in review, ready for a decision. @param array<string, mixed> $overrides */
function inReviewQuestion(array $overrides = [], ?User $author = null): \App\Domain\QuestionBank\Models\Question
{
    $author ??= adminUser();
    $workflow = app(\App\Domain\QuestionBank\Actions\QuestionWorkflow::class);
    $question = makeQuestion($overrides, $author);
    $workflow->submit($question, $author);
    $workflow->startReview($question->refresh(), $author);

    return $question->refresh();
}

/** A question that went through the whole workflow and is approved. @param array<string, mixed> $overrides */
function approvedQuestion(array $overrides = [], ?User $author = null): \App\Domain\QuestionBank\Models\Question
{
    $author ??= adminUser();
    $question = inReviewQuestion($overrides, $author);

    return app(\App\Domain\QuestionBank\Actions\QuestionWorkflow::class)->approve($question, $author);
}

/** A question as it would arrive from a central release: approved and locked (read-only in a school). */
function centralQuestion(): \App\Domain\QuestionBank\Models\Question
{
    $question = approvedQuestion(['stem' => 'Central question '.uniqid()]);
    $question->forceFill(['origin' => 'central_release', 'is_locked' => true])->save();

    return $question->refresh();
}
