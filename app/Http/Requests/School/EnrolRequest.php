<?php

namespace App\Http\Requests\School;

use Illuminate\Validation\Rule;

class EnrolRequest extends PermissionedRequest
{
    protected function permission(): string
    {
        return 'students.manage';
    }

    public function messages(): array
    {
        return ['arm_id.required' => 'Choose a class and arm.'];
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'arm_id' => ['required', 'integer', Rule::exists('class_arms', 'id')],
        ];
    }
}
