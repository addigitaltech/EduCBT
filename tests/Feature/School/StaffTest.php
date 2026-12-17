<?php

use App\Domain\Audit\Models\AuditLog;
use App\Domain\Identity\Models\User;
use App\Domain\School\Models\StaffProfile;
use App\Domain\School\Models\TeachingAssignment;

beforeEach(fn () => skipUnlessSchool());

it('adds a staff member with an account, a profile and a one-time temporary password', function (): void {
    $this->actingAs(adminUser())->post('/staff', [
        'name' => 'Ade Okafor', 'login_id' => 'A.Okafor', 'email' => 'ade@example.test',
        'staff_no' => 'T-001', 'phone' => '08011111111', 'gender' => 'male',
    ])->assertRedirect();

    $user = User::query()->where('login_id', 'a.okafor')->firstOrFail();
    $profile = StaffProfile::query()->where('user_id', $user->id)->firstOrFail();

    expect($user->must_change_password)->toBeTrue()
        ->and($profile->staff_no)->toBe('T-001')
        ->and(session('temporary_password'))->toBeString();

    expect(AuditLog::query()->get()->toJson())->not->toContain(session('temporary_password'));
});

it('rejects a repeated sign-in ID or staff number', function (): void {
    $admin = adminUser();
    $this->actingAs($admin)->post('/staff', ['name' => 'One', 'login_id' => 'one.t', 'staff_no' => 'T-9'])->assertRedirect();

    $this->post('/staff', ['name' => 'Two', 'login_id' => 'ONE.T'])->assertSessionHasErrors('login_id');
    $this->post('/staff', ['name' => 'Two', 'login_id' => 'two.t', 'staff_no' => 'T-9'])->assertSessionHasErrors('staff_no');
});

it('updates a staff profile and creates it lazily for accounts made elsewhere', function (): void {
    $user = User::factory()->create(['name' => 'Made In Users']);
    expect(StaffProfile::query()->where('user_id', $user->id)->exists())->toBeFalse();

    $this->actingAs(adminUser())->get(route('staff.show', $user))->assertOk();
    expect(StaffProfile::query()->where('user_id', $user->id)->exists())->toBeTrue();

    $this->put(route('staff.update', $user), ['name' => 'Renamed', 'phone' => '0801', 'staff_no' => 'T-5', 'employment_status' => 'on_leave'])->assertRedirect();

    expect($user->fresh()->name)->toBe('Renamed')
        ->and(StaffProfile::forUser($user)->employment_status)->toBe('on_leave');
});

it('only shows staff of the school profile and 404s anything else', function (): void {
    $student = makeStudent();

    $this->actingAs(adminUser())->get(route('staff.show', $student->user))->assertNotFound();
});

it('assigns a teacher to a class, arm and subject for the current session', function (): void {
    $admin = adminUser();
    $session = activeSession();
    $class = makeClass('JSS 1', ['A', 'B']);
    $subject = makeSubject();
    $teacher = User::factory()->create();

    $this->actingAs($admin)->post(route('staff.assign', $teacher), [
        'kind' => 'subject_teacher', 'class_id' => $class->id, 'arm_id' => $class->arms[0]->id, 'subject_id' => $subject->id,
    ])->assertRedirect();

    $assignment = TeachingAssignment::query()->firstOrFail();
    expect($assignment->session_id)->toBe($session->id)->and($assignment->arm_id)->toBe($class->arms[0]->id);

    // The same assignment cannot be added twice, even when the arm is empty.
    $payload = ['kind' => 'class_teacher', 'class_id' => $class->id];
    $this->post(route('staff.assign', $teacher), $payload)->assertRedirect();
    $this->post(route('staff.assign', $teacher), $payload)->assertSessionHasErrors('class_id');
    expect(TeachingAssignment::query()->count())->toBe(2);
});

it('checks assignment details', function (): void {
    $admin = adminUser();
    $teacher = User::factory()->create();
    $class = makeClass('JSS 1', ['A']);
    $other = makeClass('JSS 2', ['A']);

    $this->actingAs($admin)->post(route('staff.assign', $teacher), ['kind' => 'subject_teacher', 'class_id' => $class->id])->assertSessionHasErrors('class_id'); // no session yet

    activeSession();
    $this->post(route('staff.assign', $teacher), ['kind' => 'subject_teacher', 'class_id' => $class->id])->assertSessionHasErrors('subject_id');
    $this->post(route('staff.assign', $teacher), ['kind' => 'class_teacher', 'class_id' => $class->id, 'arm_id' => $other->arms[0]->id])->assertSessionHasErrors('arm_id');
    $this->post(route('staff.assign', $teacher), ['kind' => 'bad', 'class_id' => $class->id])->assertSessionHasErrors('kind');
    expect(TeachingAssignment::query()->count())->toBe(0);
});

it('removes an assignment, and only through the right staff member', function (): void {
    $admin = adminUser();
    activeSession();
    $class = makeClass();
    $one = User::factory()->create();
    $two = User::factory()->create();

    $this->actingAs($admin)->post(route('staff.assign', $one), ['kind' => 'class_teacher', 'class_id' => $class->id]);
    $assignment = TeachingAssignment::query()->firstOrFail();

    $this->delete(route('staff.unassign', [$two, $assignment]))->assertNotFound();
    $this->delete(route('staff.unassign', [$one, $assignment]))->assertRedirect();
    expect(TeachingAssignment::query()->count())->toBe(0);
});

it('separates seeing staff, managing staff and assigning teaching', function (): void {
    $teacher = User::factory()->create();

    $viewer = userWith(['staff.view']);
    $this->actingAs($viewer)->get('/staff')->assertOk()->assertDontSee('Add staff');
    $this->post('/staff', ['name' => 'X', 'login_id' => 'x.x'])->assertForbidden();

    $manager = userWith(['staff.view', 'staff.manage']);
    $this->actingAs($manager)->post(route('staff.assign', $teacher), ['kind' => 'class_teacher', 'class_id' => 1])->assertForbidden();
});
