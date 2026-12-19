<?php

use App\Domain\Academics\Models\AcademicSession;
use App\Domain\Academics\Models\SchoolClass;
use App\Domain\Academics\Models\Subject;
use App\Domain\Academics\Models\Term;
use App\Domain\School\Models\SchoolProfile;
use App\Domain\School\Support\SetupWizard;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

beforeEach(fn () => skipUnlessSchool());

it('starts at the school profile and moves to the next step that is not done', function (): void {
    $this->actingAs(adminUser());

    $this->get('/setup')->assertRedirect('/setup/profile');

    $this->post('/setup/profile', ['name' => 'Greenfield College', 'time_zone' => 'Africa/Lagos'])->assertRedirect('/setup');
    $this->get('/setup')->assertRedirect('/setup/academic');
});

it('saves and resumes the school profile, including a logo', function (): void {
    Storage::fake('public');
    $this->actingAs(adminUser());

    $this->post('/setup/profile', [
        'name' => 'Greenfield College', 'short_name' => 'GFC', 'time_zone' => 'Africa/Lagos',
        'logo' => UploadedFile::fake()->image('logo.png', 200, 200),
    ])->assertRedirect();

    $profile = SchoolProfile::current();
    expect($profile->name)->toBe('Greenfield College')->and($profile->logo_path)->toStartWith('branding/logo-');
    Storage::disk('public')->assertExists($profile->logo_path);

    $this->get('/setup/profile')->assertOk()->assertSee('Greenfield College');
    $this->post('/setup/profile', ['name' => 'Greenfield College', 'time_zone' => 'Africa/Lagos', 'remove_logo' => 1])->assertRedirect();
    expect(SchoolProfile::current()->logo_path)->toBeNull();
});

it('rejects a logo that is not a small picture, and a missing school name', function (): void {
    Storage::fake('public');
    $this->actingAs(adminUser());

    $this->post('/setup/profile', ['name' => '', 'time_zone' => 'Africa/Lagos'])->assertSessionHasErrors('name');
    $this->post('/setup/profile', ['name' => 'X', 'time_zone' => 'Africa/Lagos', 'logo' => UploadedFile::fake()->create('logo.pdf', 10)])->assertSessionHasErrors('logo');
    $this->post('/setup/profile', ['name' => 'X', 'time_zone' => 'Africa/Lagos', 'logo' => UploadedFile::fake()->image('big.png')->size(3000)])->assertSessionHasErrors('logo');
    $this->post('/setup/profile', ['name' => 'X', 'time_zone' => 'Mars/Base'])->assertSessionHasErrors('time_zone');
});

it('creates the session and terms and makes the chosen ones current', function (): void {
    $this->actingAs(adminUser());

    $this->post('/setup/academic', [
        'session_name' => '2026/2027', 'session_starts_on' => '2026-09-01', 'session_ends_on' => '2027-07-31',
        'terms' => [
            ['name' => 'First term', 'starts_on' => '2026-09-01', 'ends_on' => '2026-12-15'],
            ['name' => 'Second term', 'starts_on' => '2027-01-05', 'ends_on' => '2027-04-01'],
            ['name' => 'Third term', 'starts_on' => '2027-04-20', 'ends_on' => '2027-07-20'],
            ['name' => '', 'starts_on' => '', 'ends_on' => ''],
        ],
        'current_term' => 2,
    ])->assertRedirect('/setup');

    expect(AcademicSession::active()->name)->toBe('2026/2027')
        ->and(Term::query()->count())->toBe(3)
        ->and(Term::active()->name)->toBe('Second term');
});

it('rejects incomplete or impossible academic structures without saving anything', function (): void {
    $this->actingAs(adminUser());
    $base = ['session_name' => '2026/2027', 'session_starts_on' => '2026-09-01', 'session_ends_on' => '2027-07-31', 'current_term' => 1];

    $this->post('/setup/academic', $base + ['terms' => [['name' => '', 'starts_on' => '', 'ends_on' => '']]])->assertSessionHasErrors('terms');
    $this->post('/setup/academic', $base + ['terms' => [['name' => 'First', 'starts_on' => '2026-12-15', 'ends_on' => '2026-09-01']]])->assertSessionHasErrors('terms');
    $this->post('/setup/academic', $base + ['terms' => [['name' => 'Early', 'starts_on' => '2026-01-01', 'ends_on' => '2026-02-01']]])->assertSessionHasErrors('starts_on');
    $this->post('/setup/academic', array_replace($base, ['current_term' => 3, 'terms' => [['name' => 'First', 'starts_on' => '2026-09-01', 'ends_on' => '2026-12-15']]]))->assertSessionHasErrors('current_term');

    expect(AcademicSession::query()->count())->toBe(0)->and(Term::query()->count())->toBe(0);
});

it('adds classes from a preset and with the arm names the school chose', function (): void {
    $this->actingAs(adminUser());

    $this->post('/setup/classes', ['preset' => 'secondary', 'arm_names' => 'Gold, Silver'])->assertRedirect('/setup');

    expect(SchoolClass::query()->count())->toBe(6);
    $jss1 = SchoolClass::query()->where('name', 'JSS 1')->firstOrFail();
    expect($jss1->arms()->pluck('name')->sort()->values()->all())->toBe(['Gold', 'Silver'])
        ->and($jss1->level->name)->toBe('Junior Secondary');

    // Applying it again adds nothing.
    $this->post('/setup/classes', ['preset' => 'secondary'])->assertRedirect('/setup');
    expect(SchoolClass::query()->count())->toBe(6);
});

it('adds classes typed by hand with the default arm, and asks for something when there is nothing', function (): void {
    $this->actingAs(adminUser());

    $this->post('/setup/classes', ['class_names' => "Reception\nNursery 1\n\n"])->assertRedirect();
    expect(SchoolClass::query()->pluck('name')->sort()->values()->all())->toBe(['Nursery 1', 'Reception'])
        ->and(SchoolClass::query()->first()->arms()->pluck('name')->all())->toBe(['A']);

    SchoolClass::query()->each(fn ($c) => $c->arms()->delete());
    SchoolClass::query()->delete();
    $this->post('/setup/classes', [])->assertSessionHasErrors('class_names');
});

it('adds subjects from lists and typed names without duplicates', function (): void {
    $this->actingAs(adminUser());

    $this->post('/setup/subjects', ['sets' => ['secondary_core'], 'subject_names' => "Yoruba\nmathematics"])->assertRedirect('/setup');
    expect(Subject::query()->where('name', 'Yoruba')->exists())->toBeTrue()
        ->and(Subject::query()->whereRaw('lower(name) = ?', ['mathematics'])->count())->toBe(1);

    $count = Subject::query()->count();
    $this->post('/setup/subjects', ['sets' => ['secondary_core']])->assertRedirect();
    expect(Subject::query()->count())->toBe($count);

    $this->post('/setup/subjects', ['sets' => ['no_such_list']])->assertRedirect();
});

it('lets the optional steps be skipped but not the required ones', function (): void {
    $this->actingAs(adminUser());

    $this->post('/setup/staff/skip')->assertRedirect('/setup');
    $this->post('/setup/students/skip')->assertRedirect('/setup');
    $this->post('/setup/profile/skip')->assertNotFound();

    $wizard = app(SetupWizard::class);
    expect($wizard->statuses()['staff'])->toBe('skipped')->and($wizard->statuses()['students'])->toBe('skipped')->and($wizard->statuses()['profile'])->toBe('todo');
});

it('only finishes setup once the required steps are done', function (): void {
    $admin = adminUser();
    $this->actingAs($admin);

    $this->post('/setup/finish')->assertRedirect('/setup/profile')->assertSessionHasErrors('setup');
    expect(SchoolProfile::current()?->isSetupComplete() ?? false)->toBeFalse();

    $this->post('/setup/profile', ['name' => 'Greenfield College', 'time_zone' => 'Africa/Lagos']);
    activeSession();
    makeClass();
    makeSubject();

    expect(app(SetupWizard::class)->requiredComplete())->toBeTrue();
    $this->post('/setup/finish')->assertRedirect('/');
    expect(SchoolProfile::current()->isSetupComplete())->toBeTrue();
    $this->get('/')->assertDontSee('Finish setting up your school');
});

it('reminds the administrator on the dashboard until setup is finished', function (): void {
    $this->actingAs(adminUser())->get('/')->assertOk()->assertSee('Finish setting up your school')->assertSee('/setup/profile');
    $this->actingAs(userWith(['students.view']))->get('/')->assertOk()->assertDontSee('Finish setting up your school');
});

it('shows the school profile tab only to people who may change it', function (): void {
    $this->actingAs(adminUser())->get('/settings/school')->assertOk()->assertSee('School profile');
    $this->actingAs(userWith(['settings.view']))->get('/settings/school')->assertForbidden();
});
