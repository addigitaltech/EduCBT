<?php

namespace App\Domain\School\Actions;

use App\Domain\Academics\Models\AcademicSession;
use App\Domain\Academics\Models\ClassArm;
use App\Domain\Academics\Models\SchoolClass;
use App\Domain\Audit\AuditLogger;
use App\Domain\Identity\Actions\CreateStaffUser;
use App\Domain\Identity\Models\User;
use App\Domain\School\Models\StaffProfile;
use App\Domain\School\Models\TeachingAssignment;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class ManageStaff
{
    public function __construct(
        private AuditLogger $audit,
        private CreateStaffUser $createUser,
    ) {}

    /**
     * @param  array<string, mixed>  $data
     * @return array{0: User, 1: string} the new user and the one-time temporary password
     */
    public function create(array $data, User $actor): array
    {
        return DB::transaction(function () use ($data, $actor): array {
            [$user, $temporary] = $this->createUser->handle([
                'name' => $data['name'],
                'login_id' => $data['login_id'],
                'email' => $data['email'] ?? null,
                'roles' => $data['roles'] ?? [],
            ], $actor);

            StaffProfile::query()->create([
                'user_id' => $user->id,
                'staff_no' => ($data['staff_no'] ?? '') !== '' ? $data['staff_no'] : null,
                'phone' => $data['phone'] ?? null,
                'gender' => $data['gender'] ?? null,
                'employment_status' => $data['employment_status'] ?? 'active',
            ]);

            return [$user, $temporary];
        });
    }

    /** @param array<string, mixed> $data */
    public function updateProfile(User $user, array $data, User $actor): StaffProfile
    {
        $profile = StaffProfile::forUser($user);
        $fields = ['staff_no', 'phone', 'gender', 'employment_status'];
        $before = $profile->only($fields);

        $values = [];
        foreach ($fields as $field) {
            $value = $data[$field] ?? null;
            $values[$field] = $value === '' ? null : $value;
        }
        $values['employment_status'] ??= 'active';

        $user->forceFill(['name' => $data['name'], 'email' => ($data['email'] ?? '') !== '' ? $data['email'] : null])->save();
        $profile->fill($values)->save();

        $this->audit->record('staff.updated', 'user', $user->uuid, $before, $profile->only($fields), $actor);

        return $profile;
    }

    /** @param array{class_id: int|string, arm_id?: int|string|null, subject_id?: int|string|null, kind: string} $data */
    public function assign(User $user, array $data, User $actor): TeachingAssignment
    {
        $session = AcademicSession::active();

        if ($session === null) {
            throw ValidationException::withMessages(['class_id' => 'There is no current session. Make a session current first.']);
        }

        $class = SchoolClass::query()->findOrFail($data['class_id']);
        $armId = ($data['arm_id'] ?? null) !== null && $data['arm_id'] !== '' ? (int) $data['arm_id'] : null;
        $subjectId = ($data['subject_id'] ?? null) !== null && $data['subject_id'] !== '' ? (int) $data['subject_id'] : null;
        $kind = $data['kind'];

        if ($armId !== null && ! ClassArm::query()->where('id', $armId)->where('class_id', $class->id)->exists()) {
            throw ValidationException::withMessages(['arm_id' => 'That arm does not belong to the chosen class.']);
        }

        if ($kind === TeachingAssignment::SUBJECT_TEACHER && $subjectId === null) {
            throw ValidationException::withMessages(['subject_id' => 'Choose the subject this teacher teaches.']);
        }

        if ($kind === TeachingAssignment::CLASS_TEACHER) {
            $subjectId = null;
        }

        $profile = StaffProfile::forUser($user);
        $key = TeachingAssignment::keyFor($profile->id, $session->id, $class->id, $armId, $subjectId, $kind);

        if (TeachingAssignment::query()->where('assignment_key', $key)->exists()) {
            throw ValidationException::withMessages(['class_id' => 'This assignment already exists.']);
        }

        $assignment = TeachingAssignment::query()->create([
            'staff_id' => $profile->id,
            'session_id' => $session->id,
            'class_id' => $class->id,
            'arm_id' => $armId,
            'subject_id' => $subjectId,
            'kind' => $kind,
            'assignment_key' => $key,
        ]);

        $this->audit->record('teaching.assigned', 'user', $user->uuid, null, [
            'session' => $session->name,
            'class' => $class->name,
            'arm' => $armId,
            'subject' => $subjectId,
            'kind' => $kind,
        ], $actor);

        return $assignment;
    }

    public function unassign(User $user, TeachingAssignment $assignment, User $actor): void
    {
        $profile = StaffProfile::forUser($user);

        if ($assignment->staff_id !== $profile->id) {
            abort(404);
        }

        $this->audit->record('teaching.unassigned', 'user', $user->uuid, [
            'class_id' => $assignment->class_id,
            'arm_id' => $assignment->arm_id,
            'subject_id' => $assignment->subject_id,
            'kind' => $assignment->kind,
        ], null, $actor);

        $assignment->delete();
    }
}
