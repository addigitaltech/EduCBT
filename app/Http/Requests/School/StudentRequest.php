<?php

namespace App\Http\Requests\School;

use App\Domain\Identity\Models\User;
use Illuminate\Validation\Rule;

class StudentRequest extends PermissionedRequest
{
    protected function permission(): string
    {
        return 'students.manage';
    }

    public function messages(): array
    {
        return [
            'admission_no.regex' => 'Use only letters, numbers and these symbols: . _ @ / -',
            'date_of_birth.before' => 'The date of birth must be in the past.',
        ];
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        $student = $this->route('student');

        $rules = [
            'first_name' => ['required', 'string', 'max:80'],
            'last_name' => ['required', 'string', 'max:80'],
            'other_names' => ['nullable', 'string', 'max:120'],
            'gender' => ['nullable', Rule::in(['male', 'female', 'other'])],
            'date_of_birth' => ['nullable', 'date', 'before:tomorrow'],
            'admitted_on' => ['nullable', 'date'],
        ];

        if ($student === null) {
            $rules['admission_no'] = ['required', 'string', 'max:40', 'regex:/^[A-Za-z0-9._@\/-]+$/', function (string $attribute, mixed $value, \Closure $fail): void {
                if (User::query()->where('login_id', mb_strtolower(trim((string) $value)))->exists()) {
                    $fail('This admission number is already used.');
                }
            }];
        }

        return $rules;
    }
}
