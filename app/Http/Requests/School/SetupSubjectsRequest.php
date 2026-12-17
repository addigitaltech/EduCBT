<?php

namespace App\Http\Requests\School;

use Illuminate\Validation\Rule;

class SetupSubjectsRequest extends PermissionedRequest
{
    protected function permission(): string
    {
        return 'school.profile.manage';
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'sets' => ['nullable', 'array'],
            'sets.*' => ['string', 'max:40'],
            'subject_names' => ['nullable', 'string', 'max:4000'],
        ];
    }
}
