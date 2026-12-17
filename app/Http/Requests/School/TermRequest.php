<?php

namespace App\Http\Requests\School;

use Illuminate\Validation\Rule;

class TermRequest extends PermissionedRequest
{
    protected function permission(): string
    {
        return 'academics.manage';
    }

    public function messages(): array
    {
        return ['ends_on.after' => 'The end date must be after the start date.'];
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:40'],
            'starts_on' => ['required', 'date'],
            'ends_on' => ['required', 'date', 'after:starts_on'],
        ];
    }
}
