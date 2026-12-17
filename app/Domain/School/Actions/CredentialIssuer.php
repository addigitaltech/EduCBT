<?php

namespace App\Domain\School\Actions;

use App\Domain\Audit\AuditLogger;
use App\Domain\Identity\Enums\UserStatus;
use App\Domain\Identity\Models\User;
use App\Domain\School\Models\Student;
use App\Domain\School\Models\StudentCredential;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Issues sign-in details. The new password is returned once to be shown or
 * printed. Only its hash is stored; nothing here can show it again.
 */
final class CredentialIssuer
{
    /** Letters and digits without look-alikes (no 0/O, 1/l/I). */
    private const ALPHABET = 'ABCDEFGHJKMNPQRSTUVWXYZabcdefghjkmnpqrstuvwxyz23456789';

    public function __construct(private AuditLogger $audit) {}

    public static function generate(int $length = 8): string
    {
        $password = '';
        $max = strlen(self::ALPHABET) - 1;

        do {
            $password = '';
            for ($i = 0; $i < $length; $i++) {
                $password .= self::ALPHABET[random_int(0, $max)];
            }
        } while (! preg_match('/[A-Za-z]/', $password) || ! preg_match('/[0-9]/', $password));

        return $password;
    }

    /**
     * @return array{name: string, login_id: string, password: string}
     */
    public function issueForStudent(Student $student, User $actor, string $action = 'issued'): array
    {
        $password = self::generate(8);
        $user = $student->user;

        DB::transaction(function () use ($student, $user, $password, $action, $actor): void {
            $user->forceFill([
                'password' => $password,
                'status' => UserStatus::Active,
                'must_change_password' => false,
                'failed_attempts' => 0,
                'locked_until' => null,
            ])->save();

            StudentCredential::query()->create([
                'student_id' => $student->id,
                'action' => $action,
                'performed_by' => $actor->getKey(),
                'must_change' => false,
            ]);

            $this->audit->record('student.credentials_'.$action, 'student', $student->uuid, null, null, $actor);
        });

        return ['name' => $student->fullName(), 'login_id' => $user->login_id, 'password' => $password];
    }

    /**
     * @return array{name: string, login_id: string, password: string}
     */
    public function issueForStaff(User $user, User $actor): array
    {
        $password = Str::password(14, symbols: false);

        $user->forceFill([
            'password' => $password,
            'status' => UserStatus::Active,
            'must_change_password' => true,
            'failed_attempts' => 0,
            'locked_until' => null,
        ])->save();

        $this->audit->record('user.credentials_issued', 'user', $user->uuid, null, null, $actor);

        return ['name' => $user->name, 'login_id' => $user->login_id, 'password' => $password];
    }
}
