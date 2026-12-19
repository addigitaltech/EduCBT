<?php

use App\Domain\Academics\Models\AcademicSession;
use App\Domain\Academics\Models\Term;
use App\Domain\Audit\Models\AuditLog;
use Illuminate\Database\QueryException;

beforeEach(fn () => skipUnlessSchool());

function sessionPayload(array $override = []): array
{
    return $override + ['name' => '2026/2027', 'starts_on' => '2026-09-01', 'ends_on' => '2027-07-31'];
}

it('adds a draft session and rejects a bad date range or a duplicate name', function (): void {
    $this->actingAs(adminUser())->post('/academics/sessions', sessionPayload())->assertRedirect();

    $session = AcademicSession::query()->firstOrFail();
    expect($session->status)->toBe('draft')->and($session->active_flag)->toBeNull();

    $this->post('/academics/sessions', sessionPayload())->assertSessionHasErrors('name');
    $this->post('/academics/sessions', sessionPayload(['name' => 'X', 'ends_on' => '2026-08-01']))->assertSessionHasErrors('ends_on');
});

it('makes a session current and closes the previous current session and its term', function (): void {
    $admin = adminUser();
    $old = activeSession('2025/2026');
    $new = AcademicSession::query()->create(['name' => '2026/2027', 'starts_on' => '2026-09-01', 'ends_on' => '2027-07-31', 'status' => 'draft']);

    $this->actingAs($admin)->post(route('academics.sessions.activate', $new))->assertRedirect();

    expect($old->fresh()->status)->toBe('closed')->and($old->fresh()->active_flag)->toBeNull()
        ->and($new->fresh()->status)->toBe('active')->and($new->fresh()->active_flag)->toBe(1)
        ->and(Term::query()->where('session_id', $old->id)->first()->status)->toBe('closed')
        ->and(Term::query()->where('active_flag', 1)->exists())->toBeFalse();

    expect(AuditLog::query()->whereIn('action', ['session.activated', 'session.closed'])->count())->toBe(2);
});

it('never lets two sessions, two terms or two current enrolments be current at once', function (): void {
    $session = activeSession();

    // Each deliberate violation runs in its own savepoint, so PostgreSQL (which aborts the whole
    // transaction after an error) can carry on with the next check.
    $violation = fn (callable $insert) => fn () => \Illuminate\Support\Facades\DB::transaction($insert);

    expect($violation(fn () => AcademicSession::query()->create(['name' => 'Other', 'starts_on' => '2027-09-01', 'ends_on' => '2028-07-31', 'status' => 'active', 'active_flag' => 1])))
        ->toThrow(QueryException::class);

    expect($violation(fn () => Term::query()->create(['session_id' => $session->id, 'name' => 'Second', 'sequence' => 2, 'starts_on' => '2027-01-05', 'ends_on' => '2027-04-01', 'status' => 'active', 'active_flag' => 1])))
        ->toThrow(QueryException::class);

    $student = makeStudent();
    $arm = makeClass()->arms->first();
    enrolStudent($student, $arm);

    expect($violation(fn () => \App\Domain\School\Models\StudentEnrollment::query()->create([
        'student_id' => $student->id, 'session_id' => $session->id, 'class_id' => $arm->class_id, 'arm_id' => $arm->id,
        'enrolled_on' => '2026-10-01', 'status' => 'current', 'current_flag' => 1,
    ])))->toThrow(QueryException::class);
});

it('does not reopen a closed session or activate a current one again', function (): void {
    $admin = adminUser();
    $closed = AcademicSession::query()->create(['name' => 'Old', 'starts_on' => '2024-09-01', 'ends_on' => '2025-07-31', 'status' => 'closed']);
    $current = activeSession();

    $this->actingAs($admin)->post(route('academics.sessions.activate', $closed))->assertSessionHasErrors('session');
    $this->post(route('academics.sessions.activate', $current))->assertSessionHasErrors('session');
    $this->put(route('academics.sessions.update', $closed), sessionPayload(['name' => 'Renamed']))->assertSessionHasErrors('name');
    expect($closed->fresh()->name)->toBe('Old');
});

it('adds terms inside the session dates and numbers them in order', function (): void {
    $admin = adminUser();
    $session = AcademicSession::query()->create(['name' => '2026/2027', 'starts_on' => '2026-09-01', 'ends_on' => '2027-07-31', 'status' => 'draft']);

    $this->actingAs($admin)->post(route('academics.terms.store', $session), ['name' => 'First term', 'starts_on' => '2026-09-01', 'ends_on' => '2026-12-15'])->assertRedirect();
    $this->post(route('academics.terms.store', $session), ['name' => 'Second term', 'starts_on' => '2027-01-05', 'ends_on' => '2027-04-01'])->assertRedirect();

    expect($session->terms()->pluck('sequence')->all())->toBe([1, 2]);

    $this->post(route('academics.terms.store', $session), ['name' => 'Early', 'starts_on' => '2026-01-01', 'ends_on' => '2026-02-01'])->assertSessionHasErrors('starts_on');
    $this->post(route('academics.terms.store', $session), ['name' => 'Bad', 'starts_on' => '2026-10-01', 'ends_on' => '2026-09-01'])->assertSessionHasErrors('ends_on');
});

it('makes only a term of the current session current, one at a time', function (): void {
    $admin = adminUser();
    $session = activeSession();
    $second = Term::query()->create(['session_id' => $session->id, 'name' => 'Second term', 'sequence' => 2, 'starts_on' => '2027-01-05', 'ends_on' => '2027-04-01', 'status' => 'upcoming']);
    $draft = AcademicSession::query()->create(['name' => 'Next', 'starts_on' => '2027-09-01', 'ends_on' => '2028-07-31', 'status' => 'draft']);
    $draftTerm = Term::query()->create(['session_id' => $draft->id, 'name' => 'First', 'sequence' => 1, 'starts_on' => '2027-09-01', 'ends_on' => '2027-12-15', 'status' => 'upcoming']);

    $this->actingAs($admin)->post(route('academics.terms.activate', $second))->assertRedirect();
    expect(Term::query()->where('active_flag', 1)->count())->toBe(1)->and($second->fresh()->status)->toBe('active');

    $this->post(route('academics.terms.activate', $draftTerm))->assertSessionHasErrors('term');
});

it('deletes only draft sessions that are not in use, and only upcoming terms', function (): void {
    $admin = adminUser();
    $draft = AcademicSession::query()->create(['name' => 'Draft', 'starts_on' => '2027-09-01', 'ends_on' => '2028-07-31', 'status' => 'draft']);
    Term::query()->create(['session_id' => $draft->id, 'name' => 'First', 'sequence' => 1, 'starts_on' => '2027-09-01', 'ends_on' => '2027-12-15', 'status' => 'upcoming']);
    $current = activeSession();

    $this->actingAs($admin)->delete(route('academics.sessions.destroy', $current))->assertSessionHasErrors('session');
    $this->delete(route('academics.sessions.destroy', $draft))->assertRedirect();

    expect(AcademicSession::query()->whereKey($draft->id)->exists())->toBeFalse()
        ->and(Term::query()->where('session_id', $draft->id)->exists())->toBeFalse();

    $activeTerm = Term::query()->where('active_flag', 1)->firstOrFail();
    $this->delete(route('academics.terms.destroy', $activeTerm))->assertSessionHasErrors('term');
});

it('lets viewers see academics but not change them', function (): void {
    activeSession();
    $viewer = userWith(['academics.view']);

    $this->actingAs($viewer)->get('/academics/sessions')->assertOk()->assertSee('2026/2027')->assertDontSee('Add a session');
    $this->post('/academics/sessions', sessionPayload(['name' => 'Nope']))->assertForbidden();
});
