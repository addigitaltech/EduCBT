<?php

use App\Domain\Audit\Models\AuditLog;
use App\Domain\Identity\Enums\UserStatus;
use App\Domain\School\Models\Guardian;
use App\Domain\School\Models\Student;
use App\Domain\School\Models\StudentEnrollment;
use Illuminate\Support\Facades\Hash;

beforeEach(fn () => skipUnlessSchool());

function studentPayload(array $override = []): array
{
    return $override + ['admission_no' => 'GFC/2026/001', 'first_name' => 'Amina', 'last_name' => 'Bello', 'gender' => 'female', 'date_of_birth' => '2012-05-14'];
}

it('adds a student with a pending account and the student role', function (): void {
    $this->actingAs(adminUser())->post('/students', studentPayload())->assertRedirect();

    $student = Student::query()->firstOrFail();
    $user = $student->user;

    expect($student->admission_no)->toBe('GFC/2026/001')
        ->and($user->login_id)->toBe('gfc/2026/001')
        ->and($user->status)->toBe(UserStatus::Pending)
        ->and($user->user_type->value)->toBe('student')
        ->and($user->roles()->pluck('slug')->all())->toBe(['student'])
        ->and($user->canSignIn())->toBeFalse();
});

it('rejects a repeated admission number in any letter case, and bad input', function (): void {
    $admin = adminUser();
    $this->actingAs($admin)->post('/students', studentPayload())->assertRedirect();

    $this->post('/students', studentPayload(['admission_no' => 'gfc/2026/001']))->assertSessionHasErrors('admission_no');
    $this->post('/students', studentPayload(['admission_no' => 'has space']))->assertSessionHasErrors('admission_no');
    $this->post('/students', studentPayload(['admission_no' => 'X1', 'first_name' => '']))->assertSessionHasErrors('first_name');
    $this->post('/students', studentPayload(['admission_no' => 'X2', 'date_of_birth' => '2999-01-01']))->assertSessionHasErrors('date_of_birth');
});

it('issues a one-time password that is shown once, works to sign in, and is never stored or logged', function (): void {
    $admin = adminUser();
    $student = makeStudent(['admission_no' => 'ADM/900']);

    $response = $this->actingAs($admin)->post(route('students.credentials', $student));
    $response->assertOk()->assertSee('shown only once')->assertHeader('Cache-Control');

    preg_match('/<td class="pw">([^<]+)<\/td>/', $response->getContent(), $match);
    $password = $match[1] ?? null;
    expect($password)->toBeString()->and(strlen($password))->toBe(8);

    // Only the hash exists, and the audit log and history rows hold no secret.
    $user = $student->user->fresh();
    expect($user->status)->toBe(UserStatus::Active)
        ->and(Hash::check($password, $user->password))->toBeTrue()
        ->and($user->password)->not->toContain($password)
        ->and(AuditLog::query()->get()->toJson())->not->toContain($password)
        ->and(\Illuminate\Support\Facades\DB::table('student_credentials')->get()->toJson())->not->toContain($password);

    // It cannot be shown again: opening the page again shows no password.
    $this->get(route('students.show', [$student, 'tab' => 'account']))->assertOk()->assertDontSee($password);

    auth()->logout();
    $this->post('/login', ['login_id' => 'adm/900', 'password' => $password])->assertRedirect('/');
    $this->assertAuthenticatedAs($user);
});

it('replaces the password when it is reset, so the old one stops working', function (): void {
    $admin = adminUser();
    $student = makeStudent(['admission_no' => 'ADM/901']);

    $first = $this->actingAs($admin)->post(route('students.credentials', $student));
    preg_match('/<td class="pw">([^<]+)<\/td>/', $first->getContent(), $a);

    $second = $this->post(route('students.credentials', $student));
    preg_match('/<td class="pw">([^<]+)<\/td>/', $second->getContent(), $b);

    expect($a[1])->not->toBe($b[1])
        ->and(Hash::check($a[1], $student->user->fresh()->password))->toBeFalse()
        ->and(Hash::check($b[1], $student->user->fresh()->password))->toBeTrue()
        ->and($student->credentialEvents()->pluck('action')->all())->toBe(['reset', 'issued']);
});

it('needs the credentials permission and an active student to issue details', function (): void {
    $student = makeStudent();

    $this->actingAs(userWith(['students.view', 'students.manage']))->post(route('students.credentials', $student))->assertForbidden();

    $admin = adminUser();
    $this->actingAs($admin)->post(route('students.status', $student), ['status' => 'withdrawn'])->assertRedirect();
    $this->post(route('students.credentials', $student))->assertSessionHasErrors('credentials');
});

it('stops a deactivated student from signing in and lets them back in when reactivated', function (): void {
    $admin = adminUser();
    $student = makeStudent(['admission_no' => 'ADM/902']);
    $response = $this->actingAs($admin)->post(route('students.credentials', $student));
    preg_match('/<td class="pw">([^<]+)<\/td>/', $response->getContent(), $m);

    $this->post(route('students.status', $student), ['status' => 'deactivated'])->assertRedirect();
    expect($student->user->fresh()->canSignIn())->toBeFalse();

    $this->post(route('students.status', $student), ['status' => 'active'])->assertRedirect();
    expect($student->user->fresh()->canSignIn())->toBeTrue()
        ->and(Hash::check($m[1], $student->user->fresh()->password))->toBeTrue();
});

it('updates names but never the admission number', function (): void {
    $student = makeStudent(['admission_no' => 'ADM/903']);

    $this->actingAs(adminUser())->put(route('students.update', $student), [
        'first_name' => 'Zara', 'last_name' => 'Okoro', 'admission_no' => 'HACKED',
    ])->assertRedirect();

    $student->refresh();
    expect($student->first_name)->toBe('Zara')->and($student->admission_no)->toBe('ADM/903')
        ->and($student->user->fresh()->name)->toBe('Zara Okoro')
        ->and($student->user->fresh()->login_id)->toBe('adm/903');
});

it('enrols a student and keeps the old class in the history when it changes', function (): void {
    $admin = adminUser();
    $session = activeSession();
    $class = makeClass('JSS 1', ['A', 'B']);
    $student = makeStudent();

    $this->actingAs($admin)->post(route('students.enrol', $student), ['arm_id' => $class->arms[0]->id])->assertRedirect();
    $this->post(route('students.enrol', $student), ['arm_id' => $class->arms[1]->id])->assertRedirect();

    $rows = StudentEnrollment::query()->where('student_id', $student->id)->orderBy('id')->get();
    expect($rows)->toHaveCount(2)
        ->and($rows[0]->status)->toBe('ended')->and($rows[0]->end_reason)->toBe('class_change')->and($rows[0]->current_flag)->toBeNull()
        ->and($rows[1]->status)->toBe('current')->and($rows[1]->current_flag)->toBe(1)
        ->and($rows[0]->arm_id)->toBe($class->arms[0]->id)
        ->and($rows[0]->session_id)->toBe($session->id);

    $this->post(route('students.enrol', $student), ['arm_id' => $class->arms[1]->id])->assertSessionHasErrors('arm_id');
});

it('does not enrol without a current session, into an archived class, or an inactive student', function (): void {
    $admin = adminUser();
    $class = makeClass();
    $student = makeStudent();

    $this->actingAs($admin)->post(route('students.enrol', $student), ['arm_id' => $class->arms[0]->id])->assertSessionHasErrors('arm_id');

    activeSession();
    $class->update(['status' => 'archived']);
    $this->post(route('students.enrol', $student), ['arm_id' => $class->arms[0]->id])->assertSessionHasErrors('arm_id');

    $class->update(['status' => 'active']);
    $student->update(['status' => 'withdrawn']);
    $this->post(route('students.enrol', $student), ['arm_id' => $class->arms[0]->id])->assertSessionHasErrors('arm_id');
});

it('ends an enrolment with a reason and keeps the row', function (): void {
    $admin = adminUser();
    activeSession();
    $student = makeStudent();
    enrolStudent($student, makeClass()->arms[0]);

    $this->actingAs($admin)->post(route('students.enrolment.end', $student), ['reason' => 'transferred'])->assertRedirect();

    $row = StudentEnrollment::query()->where('student_id', $student->id)->firstOrFail();
    expect($row->status)->toBe('ended')->and($row->end_reason)->toBe('transferred')->and($row->ended_on)->not->toBeNull();

    $this->post(route('students.enrolment.end', $student), ['reason' => 'transferred'])->assertSessionHasErrors('reason');
});

it('links a guardian once per phone number across several children', function (): void {
    $admin = adminUser();
    $one = makeStudent();
    $two = makeStudent();

    $payload = ['full_name' => 'Mrs Bello', 'phone' => '08012345678', 'relationship' => 'Mother', 'is_primary' => 1];
    $this->actingAs($admin)->post(route('students.guardians.add', $one), $payload)->assertRedirect();
    $this->post(route('students.guardians.add', $two), $payload)->assertRedirect();

    expect(Guardian::query()->count())->toBe(1)
        ->and($one->guardians()->count())->toBe(1)
        ->and($two->guardians()->count())->toBe(1);

    $guardian = Guardian::query()->firstOrFail();
    $this->delete(route('students.guardians.remove', [$one, $guardian]))->assertRedirect();
    expect($one->guardians()->count())->toBe(0)->and($two->guardians()->count())->toBe(1);
});

it('issues sign-in details for a whole class, only for students who have none', function (): void {
    $admin = adminUser();
    activeSession();
    $class = makeClass('JSS 2', ['A']);
    $arm = $class->arms[0];

    $a = makeStudent(['admission_no' => 'B/1', 'last_name' => 'Aaa']);
    $b = makeStudent(['admission_no' => 'B/2', 'last_name' => 'Bbb']);
    enrolStudent($a, $arm);
    enrolStudent($b, $arm);

    $this->actingAs($admin)->post(route('students.credentials', $a)); // $a already has details

    $response = $this->post('/students/credentials', ['class_id' => $class->id, 'scope' => 'pending_only']);
    $response->assertOk()->assertSee('B/2')->assertDontSee('B/1');

    // Nothing is left to issue.
    $this->post('/students/credentials', ['class_id' => $class->id, 'scope' => 'pending_only'])->assertSessionHasErrors('class_id');

    // Replacing everyone needs an explicit confirmation.
    $this->post('/students/credentials', ['class_id' => $class->id, 'scope' => 'all'])->assertSessionHasErrors('confirm_reset');
    $this->post('/students/credentials', ['class_id' => $class->id, 'scope' => 'all', 'confirm_reset' => 1])->assertOk()->assertSee('B/1')->assertSee('B/2');
});

it('lets a student change their own password with the shorter student rule', function (): void {
    $admin = adminUser();
    $student = makeStudent(['admission_no' => 'ADM/950']);
    $response = $this->actingAs($admin)->post(route('students.credentials', $student));
    preg_match('/<td class="pw">([^<]+)<\/td>/', $response->getContent(), $m);

    auth()->logout();
    $this->actingAs($student->user->fresh());

    $this->put('/account/password', ['current_password' => $m[1], 'password' => 'abc', 'password_confirmation' => 'abc'])->assertSessionHasErrors('password');
    $this->put('/account/password', ['current_password' => $m[1], 'password' => 'maths1', 'password_confirmation' => 'maths1'])->assertRedirect('/');
});
