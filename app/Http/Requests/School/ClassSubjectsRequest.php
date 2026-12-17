<?php

namespace App\Http\Requests\School;

use Illuminate\Validation\Rule;

class ClassSubjectsRequest extends PermissionedRequest
{
    protected function permission(): string
    {
        return 'academics.manage';
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'subjects' => ['nullable', 'array'],
            'subjects.*' => ['integer'],
            'compulsory' => ['nullable', 'array'],
            'compulsory.*' => ['integer'],
        ];
    }
}
