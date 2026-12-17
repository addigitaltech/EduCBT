<?php

namespace App\Http\Requests\School;

use Illuminate\Validation\Rule;

class SessionRequest extends PermissionedRequest
{
    protected function permission(): string
    {
        return 'academics.manage';
    }

    public function messages(): array
    {
        return [
            'name.unique' => 'A session with this name already exists.',
            'ends_on.after' => 'The end date must be after the start date.',
        ];
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        $session = $this->route('academicSession');

        return [
            'name' => ['required', 'string', 'max:40', Rule::unique('academic_sessions', 'name')->ignore($session)],
            'starts_on' => ['required', 'date'],
            'ends_on' => ['required', 'date', 'after:starts_on'],
        ];
    }
}
