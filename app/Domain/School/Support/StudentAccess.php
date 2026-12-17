<?php

namespace App\Domain\School\Support;

use App\Domain\Academics\Models\AcademicSession;
use App\Domain\Identity\Models\User;
use App\Domain\School\Models\StaffProfile;
use App\Domain\School\Models\Student;
use App\Domain\School\Models\StudentEnrollment;
use App\Domain\School\Models\TeachingAssignment;
use Illuminate\Database\Eloquent\Builder;

/**
 * Decides which students a person may see. People with "students.view_all" see
 * everyone. People with only "students.view" (teachers) see students currently
 * enrolled in the classes and arms they are assigned to this session. This is
 * enforced in the query, on the server, for every list, search and export.
 */
final class StudentAccess
{
    /** @param Builder<Student> $query @return Builder<Student> */
    public function scope(Builder $query, User $user): Builder
    {
        if ($user->can('students.view_all')) {
            return $query;
        }

        if (! $user->can('students.view')) {
            return $query->whereRaw('1 = 0');
        }

        $assignments = $this->assignmentsFor($user);

        if ($assignments->isEmpty()) {
            return $query->whereRaw('1 = 0');
        }

        return $query->whereHas('enrollments', function (Builder $enrolment) use ($assignments): void {
            $enrolment->where('status', StudentEnrollment::CURRENT)->where(function (Builder $any) use ($assignments): void {
                foreach ($assignments as $assignment) {
                    $any->orWhere(function (Builder $one) use ($assignment): void {
                        $one->where('class_id', $assignment->class_id);

                        if ($assignment->arm_id !== null) {
                            $one->where('arm_id', $assignment->arm_id);
                        }
                    });
                }
            });
        });
    }

    public function canView(User $user, Student $student): bool
    {
        return $this->scope(Student::query()->whereKey($student->getKey()), $user)->exists();
    }

    /** @return \Illuminate\Support\Collection<int, TeachingAssignment> */
    private function assignmentsFor(User $user)
    {
        $session = AcademicSession::active();
        $profile = StaffProfile::query()->where('user_id', $user->getKey())->first();

        if ($session === null || $profile === null) {
            return collect();
        }

        return TeachingAssignment::query()
            ->where('staff_id', $profile->id)
            ->where('session_id', $session->id)
            ->get(['class_id', 'arm_id']);
    }
}
