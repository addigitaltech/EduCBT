<?php

namespace App\Http\Requests\School;

use Illuminate\Validation\Rule;

class SetupAcademicRequest extends PermissionedRequest
{
    protected function permission(): string
    {
        return 'school.profile.manage';
    }

    public function messages(): array
    {
        return [
            'session_name.unique' => 'A session with this name already exists.',
            'session_ends_on.after' => 'The session must end after it starts.',
        ];
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'session_name' => ['required', 'string', 'max:40', Rule::unique('academic_sessions', 'name')],
            'session_starts_on' => ['required', 'date'],
            'session_ends_on' => ['required', 'date', 'after:session_starts_on'],
            'terms' => ['required', 'array', 'min:1', 'max:6'],
            'terms.*.name' => ['nullable', 'string', 'max:40'],
            'terms.*.starts_on' => ['nullable', 'date'],
            'terms.*.ends_on' => ['nullable', 'date'],
            'current_term' => ['required', 'integer', 'min:1', 'max:6'],
        ];
    }
}
