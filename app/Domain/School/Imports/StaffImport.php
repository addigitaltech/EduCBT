<?php

namespace App\Domain\School\Imports;

use App\Domain\Identity\Enums\UserStatus;
use App\Domain\Identity\Enums\UserType;
use App\Domain\Identity\Models\User;
use App\Domain\School\Models\StaffProfile;
use App\Support\Profile\Profile;
use Illuminate\Support\Str;

final class StaffImport implements ImportDefinition
{
    public function kind(): string
    {
        return 'staff';
    }

    public function label(): string
    {
        return 'Staff';
    }

    public function permission(): string
    {
        return 'staff.import';
    }

    public function columns(): array
    {
        return [
            'name' => ['label' => 'Full name', 'required' => true, 'aliases' => ['name', 'full name', 'full_name', 'staff name'], 'example' => 'Mr Ade Okafor'],
            'login_id' => ['label' => 'Sign-in ID', 'required' => true, 'aliases' => ['sign-in id', 'login id', 'login_id', 'username', 'user name'], 'example' => 'a.okafor'],
            'email' => ['label' => 'Email', 'required' => false, 'aliases' => ['email', 'email address'], 'example' => 'a.okafor@example.test'],
            'staff_no' => ['label' => 'Staff number', 'required' => false, 'aliases' => ['staff number', 'staff no', 'staff_no', 'staff id'], 'example' => 'T-014'],
            'phone' => ['label' => 'Phone', 'required' => false, 'aliases' => ['phone', 'phone number', 'mobile'], 'example' => '08098765432'],
            'gender' => ['label' => 'Gender', 'required' => false, 'aliases' => ['gender', 'sex'], 'example' => 'Male'],
        ];
    }

    public function validate(array $row, array $seen): array
    {
        $errors = [];
        $duplicate = false;
        $key = null;

        $login = Str::lower(trim($row['login_id'] ?? ''));

        if ($login === '') {
            $errors[] = 'Sign-in ID is required.';
        } elseif (mb_strlen($login) < 3 || mb_strlen($login) > 120 || ! preg_match('/^[a-z0-9._@\/-]+$/', $login)) {
            $errors[] = 'Sign-in ID must be 3 to 120 characters using letters, numbers and . _ @ / -';
        } else {
            $key = $login;

            if (isset($seen[$key])) {
                $errors[] = 'This sign-in ID appears more than once in the file.';
            } elseif (User::query()->where('login_id', $login)->exists()) {
                $duplicate = true;
            }
        }

        if (trim($row['name'] ?? '') === '') {
            $errors[] = 'Full name is required.';
        }

        if (($row['email'] ?? '') !== '') {
            if (! filter_var($row['email'], FILTER_VALIDATE_EMAIL)) {
                $errors[] = 'Email is not a valid email address.';
            } elseif (User::query()->where('email', $row['email'])->exists()) {
                $errors[] = 'This email address is already used by another account.';
            }
        }

        if (($row['staff_no'] ?? '') !== '' && StaffProfile::query()->where('staff_no', $row['staff_no'])->exists()) {
            $errors[] = 'This staff number is already used.';
        }

        $normalised = $row;
        if (($row['gender'] ?? '') !== '') {
            $gender = match (mb_strtolower(trim($row['gender']))) {
                'm', 'male' => 'male',
                'f', 'female' => 'female',
                'o', 'other' => 'other',
                default => null,
            };

            if ($gender === null) {
                $errors[] = 'Gender must be male, female or other.';
            } else {
                $normalised['gender'] = $gender;
            }
        }

        return ['errors' => $errors, 'duplicate' => $duplicate && $errors === [], 'row' => $normalised, 'key' => $key];
    }

    public function commit(array $row, User $actor): string
    {
        // The account waits (pending, no roles) until sign-in details are issued.
        $user = User::query()->create([
            'user_type' => UserType::staffFor(Profile::current()),
            'login_id' => $row['login_id'],
            'name' => $row['name'],
            'email' => ($row['email'] ?? '') !== '' ? $row['email'] : null,
            'password' => Str::random(40),
            'status' => UserStatus::Pending,
            'must_change_password' => true,
        ]);

        StaffProfile::query()->create([
            'user_id' => $user->id,
            'staff_no' => ($row['staff_no'] ?? '') !== '' ? $row['staff_no'] : null,
            'phone' => ($row['phone'] ?? '') !== '' ? $row['phone'] : null,
            'gender' => ($row['gender'] ?? '') !== '' ? $row['gender'] : null,
            'employment_status' => 'active',
        ]);

        return $user->uuid;
    }
}
