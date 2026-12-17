<?php

namespace App\Domain\School\Actions;

use App\Domain\Academics\Models\AcademicSession;
use App\Domain\Academics\Models\ClassArm;
use App\Domain\Audit\AuditLogger;
use App\Domain\Identity\Models\User;
use App\Domain\School\Models\Student;
use App\Domain\School\Models\StudentEnrollment;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Enrolment history is never rewritten. A change closes the current row and
 * opens a new one, so every session keeps the class the student actually sat in.
 */
final class ManageEnrollments
{
    public function __construct(private AuditLogger $audit) {}

    public function enrol(Student $student, ClassArm $arm, User $actor, ?AcademicSession $session = null, string $reason = 'class_change'): StudentEnrollment
    {
        $session ??= AcademicSession::active();

        if ($session === null) {
            throw ValidationException::withMessages(['arm_id' => 'There is no current session. Make a session current first.']);
        }

        if ($session->isClosed()) {
            throw ValidationException::withMessages(['arm_id' => 'This session is closed and cannot be changed.']);
        }

        if ($student->status !== Student::ACTIVE) {
            throw ValidationException::withMessages(['arm_id' => 'Only active students can be enrolled.']);
        }

        if (! $arm->isActive() || ! $arm->schoolClass->isActive()) {
            throw ValidationException::withMessages(['arm_id' => 'This class or arm is archived. Choose an active one.']);
        }

        return DB::transaction(function () use ($student, $arm, $session, $actor, $reason): StudentEnrollment {
            $current = StudentEnrollment::query()
                ->where('student_id', $student->id)
                ->where('session_id', $session->id)
                ->where('status', StudentEnrollment::CURRENT)
                ->lockForUpdate()
                ->first();

            if ($current !== null && (int) $current->arm_id === (int) $arm->id) {
                throw ValidationException::withMessages(['arm_id' => 'The student is already in this class and arm.']);
            }

            if ($current !== null) {
                $this->close($current, $reason);
            }

            $enrolment = StudentEnrollment::query()->create([
                'student_id' => $student->id,
                'session_id' => $session->id,
                'class_id' => $arm->class_id,
                'arm_id' => $arm->id,
                'enrolled_on' => now()->toDateString(),
                'status' => StudentEnrollment::CURRENT,
                'current_flag' => 1,
            ]);

            $this->audit->record('student.enrolled', 'student', $student->uuid, $current === null ? null : [
                'class' => $current->schoolClass->name,
                'arm' => $current->arm->name,
            ], [
                'session' => $session->name,
                'class' => $arm->schoolClass->name,
                'arm' => $arm->name,
            ], $actor);

            return $enrolment;
        });
    }

    public function end(Student $student, string $reason, User $actor): void
    {
        $current = StudentEnrollment::query()
            ->where('student_id', $student->id)
            ->where('status', StudentEnrollment::CURRENT)
            ->whereHas('session', fn ($q) => $q->where('status', AcademicSession::ACTIVE))
            ->first();

        if ($current === null) {
            throw ValidationException::withMessages(['reason' => 'This student has no current enrolment in the current session.']);
        }

        if (! array_key_exists($reason, StudentEnrollment::REASONS)) {
            throw ValidationException::withMessages(['reason' => 'Choose a valid reason.']);
        }

        DB::transaction(function () use ($current, $student, $reason, $actor): void {
            $this->close($current, $reason);
            $this->audit->record('student.enrolment_ended', 'student', $student->uuid, null, ['reason' => $reason], $actor);
        });
    }

    private function close(StudentEnrollment $enrolment, string $reason): void
    {
        $enrolment->forceFill([
            'status' => StudentEnrollment::ENDED,
            'current_flag' => null,
            'ended_on' => now()->toDateString(),
            'end_reason' => $reason,
        ])->save();
    }
}
