<?php

use App\Support\Profile\Profile;
use Illuminate\Support\Facades\Route;

beforeEach(fn () => skipUnlessSchool());

dataset('school pages', [
    'setup' => ['/setup/profile', 'school.profile.manage'],
    'school profile' => ['/settings/school', 'school.profile.manage'],
    'sessions' => ['/academics/sessions', 'academics.view'],
    'classes' => ['/academics/classes', 'academics.view'],
    'subjects' => ['/academics/subjects', 'academics.view'],
    'students' => ['/students', 'students.view'],
    'add student' => ['/students/create', 'students.manage'],
    'student sign-in details' => ['/students/credentials', 'students.credentials'],
    'staff' => ['/staff', 'staff.view'],
    'add staff' => ['/staff/create', 'staff.manage'],
    'import students' => ['/imports/students/create', 'students.import'],
    'import staff' => ['/imports/staff/create', 'staff.import'],
]);

it('sends guests to sign in', function (string $uri, string $permission): void {
    $this->get($uri)->assertRedirect('/login');
})->with('school pages');

it('forbids people without the permission', function (string $uri, string $permission): void {
    $others = array_values(array_diff(allPermissionKeys(), [$permission]));

    $this->actingAs(userWith($others))->get($uri)->assertForbidden();
})->with('school pages');

it('allows people with the permission', function (string $uri, string $permission): void {
    $this->actingAs(userWith([$permission]))->get($uri)->assertOk();
})->with('school pages');

dataset('school writes', [
    'add session' => ['post', '/academics/sessions', 'academics.manage', 'academics.view'],
    'add class' => ['post', '/academics/classes', 'academics.manage', 'academics.view'],
    'add subject' => ['post', '/academics/subjects', 'academics.manage', 'academics.view'],
    'add level' => ['post', '/academics/levels', 'academics.manage', 'academics.view'],
    'add student' => ['post', '/students', 'students.manage', 'students.view'],
    'add staff' => ['post', '/staff', 'staff.manage', 'staff.view'],
    'bulk student details' => ['post', '/students/credentials', 'students.credentials', 'students.view'],
    'bulk staff details' => ['post', '/staff/credentials', 'staff.manage', 'staff.view'],
    'school profile' => ['put', '/settings/school', 'school.profile.manage', 'settings.view'],
    'finish setup' => ['post', '/setup/finish', 'school.profile.manage', 'settings.view'],
]);

it('forbids changes without the manage permission, even with a view permission', function (string $method, string $uri, string $needs, string $has): void {
    $this->actingAs(userWith([$has]))->{$method}($uri, [])->assertForbidden();
})->with('school writes');

it('forbids a student record action on a student without the right permission', function (): void {
    $student = makeStudent();
    $viewer = userWith(['students.view', 'students.view_all']);

    $this->actingAs($viewer);
    $this->get(route('students.edit', $student))->assertForbidden();
    $this->put(route('students.update', $student), ['first_name' => 'X', 'last_name' => 'Y'])->assertForbidden();
    $this->post(route('students.status', $student), ['status' => 'withdrawn'])->assertForbidden();
    $this->post(route('students.enrol', $student), ['arm_id' => 1])->assertForbidden();
    $this->post(route('students.credentials', $student))->assertForbidden();
    $this->post(route('students.guardians.add', $student), ['full_name' => 'X'])->assertForbidden();
});

it('guards every school controller route with a permission, except the imports that check it by kind', function (): void {
    $unguarded = collect(Route::getRoutes()->getRoutes())
        ->filter(fn ($route) => str_contains($route->getActionName(), 'App\\Http\\Controllers\\School\\'))
        ->reject(fn ($route) => str_starts_with((string) $route->getName(), 'imports.'))
        ->filter(fn ($route) => ! collect($route->gatherMiddleware())->contains(fn ($m) => is_string($m) && str_starts_with($m, 'can:')))
        ->map(fn ($route) => $route->methods()[0].' '.$route->uri());

    expect($unguarded->values()->all())->toBe([]);

    $importsWithoutAuth = collect(Route::getRoutes()->getRoutes())
        ->filter(fn ($route) => str_starts_with((string) $route->getName(), 'imports.'))
        ->filter(fn ($route) => ! in_array('auth', $route->gatherMiddleware(), true));

    expect($importsWithoutAuth)->toHaveCount(0);
});

it('lists only the school navigation a person may use', function (): void {
    $this->actingAs(userWith(['students.view']))->get('/')->assertSee('Students')->assertDontSee('Staff')->assertDontSee('Academics');
    $this->actingAs(userWith(['staff.view', 'academics.view']))->get('/')->assertSee('Staff')->assertSee('Academics')->assertDontSee('Students');
    expect(Profile::current()->isSchool())->toBeTrue();
});

it('records the important school actions in the audit log', function (): void {
    $admin = adminUser();
    $this->actingAs($admin);
    activeSession();
    $class = makeClass();
    $student = makeStudent();
    enrolStudent($student, $class->arms[0]);
    $this->post(route('students.credentials', $student));

    $actions = \App\Domain\Audit\Models\AuditLog::query()->pluck('action')->all();
    expect($actions)->toContain('student.created')->toContain('student.enrolled')->toContain('student.credentials_issued');
});
