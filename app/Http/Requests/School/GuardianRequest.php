<?php

namespace App\Http\Requests\School;

use Illuminate\Validation\Rule;

class GuardianRequest extends PermissionedRequest
{
    protected function permission(): string
    {
        return 'students.manage';
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'full_name' => ['required', 'string', 'max:160'],
            'phone' => ['nullable', 'string', 'max:40'],
            'email' => ['nullable', 'email:rfc', 'max:190'],
            'relationship' => ['nullable', 'string', 'max:40'],
            'is_primary' => ['nullable', 'boolean'],
        ];
    }
}
