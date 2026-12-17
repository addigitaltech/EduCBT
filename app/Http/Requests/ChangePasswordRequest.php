<?php

namespace App\Http\Requests;

use App\Domain\Identity\Enums\UserType;
use App\Domain\Settings\SettingsService;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rules\Password;

class ChangePasswordRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        $settings = app(SettingsService::class);
        $isStudent = $this->user()?->user_type === UserType::Student;

        // Students get a shorter minimum and no letters-and-numbers rule, because their
        // passwords are issued by the school and typed by children.
        $passwordRule = $isStudent
            ? Password::min((int) $settings->get('security', 'student_password_min_length'))
            : Password::min((int) $settings->get('security', 'password_min_length'))->letters()->numbers();

        return [
            'current_password' => ['required', 'current_password'],
            'password' => ['required', 'confirmed', 'different:current_password', $passwordRule],
        ];
    }

    public function messages(): array
    {
        return [
            'current_password.current_password' => 'The current password is not correct.',
            'password.confirmed' => 'The new password and its confirmation do not match.',
            'password.different' => 'Choose a password that is different from your current one.',
        ];
    }
}
