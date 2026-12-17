<?php

namespace App\Domain\School\Actions;

use App\Domain\Access\Models\Role;
use App\Domain\Audit\AuditLogger;
use App\Domain\Identity\Enums\UserStatus;
use App\Domain\Identity\Enums\UserType;
use App\Domain\Identity\Models\User;
use App\Domain\School\Models\Student;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

final class ManageStudents
{
    public function __construct(
        private AuditLogger $audit,
        private CredentialIssuer $credentials,
    ) {}

    /**
     * Creates the student and their account. The account waits (pending) until
     * sign-in details are issued.
     *
     * @param  array<string, mixed>  $data
     */
    public function create(array $data, User $actor): Student
    {
        return DB::transaction(function () use ($data, $actor): Student {
            $admission = trim((string) $data['admission_no']);

            $user = User::query()->create([
                'user_type' => UserType::Student,
                'login_id' => $admission,
                'name' => trim($data['first_name'].' '.$data['last_name']),
                'password' => Str::random(40),
                'status' => UserStatus::Pending,
                'must_change_password' => false,
            ]);

            $studentRole = Role::query()->where('scope', 'school')->where('slug', 'student')->first();
            if ($studentRole !== null) {
                $user->roles()->attach($studentRole->id, ['assigned_by' => $actor->getKey(), 'created_at' => now()]);
            }

            $student = Student::query()->create([
                'user_id' => $user->id,
                'admission_no' => $admission,
                'first_name' => $data['first_name'],
                'last_name' => $data['last_name'],
                'other_names' => $this->nullable($data['other_names'] ?? null),
                'date_of_birth' => $this->nullable($data['date_of_birth'] ?? null),
                'gender' => $this->nullable($data['gender'] ?? null),
                'admitted_on' => $this->nullable($data['admitted_on'] ?? null),
                'status' => Student::ACTIVE,
            ]);

            $this->audit->record('student.created', 'student', $student->uuid, null, [
                'admission_no' => $student->admission_no,
                'name' => $student->fullName(),
            ], $actor);

            return $student;
        });
    }

    /** @param array<string, mixed> $data */
    public function update(Student $student, array $data, User $actor): Student
    {
        return DB::transaction(function () use ($student, $data, $actor): Student {
            $fields = ['first_name', 'last_name', 'other_names', 'date_of_birth', 'gender', 'admitted_on'];
            $before = array_map(fn ($v) => $v === null ? null : (string) $v, $student->only($fields));

            $student->fill(array_map(fn ($v) => $this->nullable($v), array_intersect_key($data, array_flip($fields))))->save();
            $student->user->forceFill(['name' => trim($student->first_name.' '.$student->last_name)])->save();

            $after = array_map(fn ($v) => $v === null ? null : (string) $v, $student->only($fields));

            if ($before !== $after) {
                $this->audit->record('student.updated', 'student', $student->uuid, $before, $after, $actor);
            }

            return $student;
        });
    }

    public function setStatus(Student $student, string $status, User $actor): void
    {
        if (! array_key_exists($status, Student::STATUSES)) {
            throw ValidationException::withMessages(['status' => 'Choose a valid status.']);
        }

        DB::transaction(function () use ($student, $status, $actor): void {
            $before = $student->status;
            $student->forceFill(['status' => $status])->save();

            // A student who is not active cannot sign in. Records and history are kept.
            $user = $student->user;
            if ($status === Student::ACTIVE) {
                if ($user->status === UserStatus::Inactive) {
                    $user->forceFill(['status' => UserStatus::Active])->save();
                }
            } else {
                $user->forceFill(['status' => UserStatus::Inactive])->save();
            }

            $this->audit->record('student.status_changed', 'student', $student->uuid, ['status' => $before], ['status' => $status], $actor);
        });
    }

    /** Empty text from a file or form is stored as "no value", never as an empty string or an invalid date. */
    private function nullable(mixed $value): mixed
    {
        return is_string($value) && trim($value) === '' ? null : $value;
    }

    /** @return array{name: string, login_id: string, password: string} */
    public function issueCredentials(Student $student, User $actor, bool $reset): array
    {
        if ($student->status !== Student::ACTIVE) {
            throw ValidationException::withMessages(['credentials' => 'Reactivate this student before issuing sign-in details.']);
        }

        return $this->credentials->issueForStudent($student, $actor, $reset ? 'reset' : 'issued');
    }
}
