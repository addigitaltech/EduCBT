<?php

namespace App\Domain\Academics\Actions;

use App\Domain\Academics\Models\AcademicSession;
use App\Domain\Academics\Models\Term;
use App\Domain\Audit\AuditLogger;
use App\Domain\Identity\Models\User;
use App\Domain\School\Models\StudentEnrollment;
use App\Domain\School\Models\TeachingAssignment;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** Create, change, activate, close and delete academic sessions. */
final class ManageSessions
{
    public function __construct(private AuditLogger $audit) {}

    /** @param array{name: string, starts_on: string, ends_on: string} $data */
    public function save(?AcademicSession $session, array $data, User $actor): AcademicSession
    {
        if ($session !== null && $session->isClosed()) {
            throw ValidationException::withMessages(['name' => 'A closed session cannot be changed.']);
        }

        return DB::transaction(function () use ($session, $data, $actor): AcademicSession {
            $before = $session?->only(['name', 'starts_on', 'ends_on']);

            $session ??= new AcademicSession(['status' => AcademicSession::DRAFT]);
            $session->fill([
                'name' => $data['name'],
                'starts_on' => $data['starts_on'],
                'ends_on' => $data['ends_on'],
            ])->save();

            $this->audit->record(
                $before === null ? 'session.created' : 'session.updated',
                'academic_session',
                $session->uuid,
                $before === null ? null : array_map(fn ($v) => (string) $v, $before),
                ['name' => $session->name, 'starts_on' => $session->starts_on->toDateString(), 'ends_on' => $session->ends_on->toDateString()],
                $actor,
            );

            return $session;
        });
    }

    public function activate(AcademicSession $session, User $actor): void
    {
        if ($session->status !== AcademicSession::DRAFT) {
            throw ValidationException::withMessages(['session' => 'Only a draft session can be made current. Closed sessions are kept as history and cannot be reopened.']);
        }

        DB::transaction(function () use ($session, $actor): void {
            $previous = AcademicSession::active();

            if ($previous !== null) {
                $this->closeInternal($previous, $actor);
            }

            $session->forceFill(['status' => AcademicSession::ACTIVE, 'active_flag' => 1])->save();
            $this->audit->record('session.activated', 'academic_session', $session->uuid, null, ['name' => $session->name], $actor);
        });
    }

    public function close(AcademicSession $session, User $actor): void
    {
        if (! $session->isActive()) {
            throw ValidationException::withMessages(['session' => 'Only the current session can be closed.']);
        }

        DB::transaction(fn () => $this->closeInternal($session, $actor));
    }

    public function delete(AcademicSession $session, User $actor): void
    {
        if ($session->status !== AcademicSession::DRAFT) {
            throw ValidationException::withMessages(['session' => 'Only a draft session can be deleted. Current and closed sessions are kept as history.']);
        }

        $used = StudentEnrollment::query()->where('session_id', $session->id)->exists()
            || TeachingAssignment::query()->where('session_id', $session->id)->exists();

        if ($used) {
            throw ValidationException::withMessages(['session' => 'This session is already in use and cannot be deleted.']);
        }

        DB::transaction(function () use ($session, $actor): void {
            Term::query()->where('session_id', $session->id)->delete();
            $this->audit->record('session.deleted', 'academic_session', $session->uuid, ['name' => $session->name], null, $actor);
            $session->delete();
        });
    }

    private function closeInternal(AcademicSession $session, User $actor): void
    {
        Term::query()->where('session_id', $session->id)->where('status', Term::ACTIVE)
            ->update(['status' => Term::CLOSED, 'active_flag' => null]);

        $session->forceFill(['status' => AcademicSession::CLOSED, 'active_flag' => null])->save();
        $this->audit->record('session.closed', 'academic_session', $session->uuid, null, ['name' => $session->name], $actor);
    }
}
