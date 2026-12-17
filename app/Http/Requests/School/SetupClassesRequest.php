<?php

namespace App\Http\Requests\School;

use Illuminate\Validation\Rule;

class SetupClassesRequest extends PermissionedRequest
{
    protected function permission(): string
    {
        return 'school.profile.manage';
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'preset' => ['nullable', 'string', 'max:40'],
            'class_names' => ['nullable', 'string', 'max:2000'],
            'arm_names' => ['nullable', 'string', 'max:200'],
        ];
    }
}
