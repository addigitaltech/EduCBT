<?php

namespace App\Http\Requests\School;

use App\Domain\Identity\Models\User;
use App\Domain\School\Models\StaffProfile;
use Illuminate\Validation\Rule;

class StaffRequest extends PermissionedRequest
{
    protected function permission(): string
    {
        return 'staff.manage';
    }

    public function messages(): array
    {
        return [
            'staff_no.unique' => 'This staff number is already used.',
            'email.unique' => 'This email address is already used.',
            'login_id.regex' => 'Use only letters, numbers and these symbols: . _ @ / -',
        ];
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        $user = $this->route('user');
        $profile = $user !== null ? StaffProfile::query()->where('user_id', $user->id)->first() : null;

        $rules = [
            'name' => ['required', 'string', 'max:160'],
            'email' => ['nullable', 'email:rfc', 'max:190', Rule::unique('users', 'email')->ignore($user)],
            'staff_no' => ['nullable', 'string', 'max:40', Rule::unique('staff_profiles', 'staff_no')->ignore($profile)],
            'phone' => ['nullable', 'string', 'max:40'],
            'gender' => ['nullable', Rule::in(['male', 'female', 'other'])],
            'employment_status' => ['nullable', Rule::in(['active', 'on_leave', 'left'])],
            'roles' => ['nullable', 'array'],
            'roles.*' => ['integer'],
        ];

        if ($user === null) {
            $rules['login_id'] = ['required', 'string', 'min:3', 'max:120', 'regex:/^[A-Za-z0-9._@\/-]+$/', function (string $attribute, mixed $value, \Closure $fail): void {
                if (User::query()->where('login_id', mb_strtolower(trim((string) $value)))->exists()) {
                    $fail('This sign-in ID is already used.');
                }
            }];
        }

        return $rules;
    }
}
