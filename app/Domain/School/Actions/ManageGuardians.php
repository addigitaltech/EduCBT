<?php

namespace App\Domain\School\Actions;

use App\Domain\Audit\AuditLogger;
use App\Domain\Identity\Models\User;
use App\Domain\School\Models\Guardian;
use App\Domain\School\Models\Student;
use Illuminate\Support\Facades\DB;

final class ManageGuardians
{
    public function __construct(private AuditLogger $audit) {}

    /**
     * Adds a guardian to a student, reusing an existing guardian with the same
     * phone number so one parent with several children is a single record.
     *
     * @param  array{full_name: string, phone?: string|null, email?: string|null, relationship?: string|null, is_primary?: bool}  $data
     */
    public function add(Student $student, array $data, User $actor): Guardian
    {
        return DB::transaction(function () use ($student, $data, $actor): Guardian {
            $phone = isset($data['phone']) && $data['phone'] !== '' ? $data['phone'] : null;

            $guardian = $phone !== null ? Guardian::query()->where('phone', $phone)->first() : null;
            $guardian ??= Guardian::query()->create([
                'full_name' => $data['full_name'],
                'phone' => $phone,
                'email' => $data['email'] ?? null,
            ]);

            $student->guardians()->syncWithoutDetaching([
                $guardian->id => [
                    'relationship' => $data['relationship'] ?? null,
                    'is_primary' => (bool) ($data['is_primary'] ?? false),
                    'can_view_results' => true,
                ],
            ]);

            $this->audit->record('student.guardian_linked', 'student', $student->uuid, null, [
                'guardian' => $guardian->full_name,
                'relationship' => $data['relationship'] ?? null,
            ], $actor);

            return $guardian;
        });
    }

    public function remove(Student $student, Guardian $guardian, User $actor): void
    {
        $student->guardians()->detach($guardian->id);
        $this->audit->record('student.guardian_unlinked', 'student', $student->uuid, ['guardian' => $guardian->full_name], null, $actor);
    }
}
