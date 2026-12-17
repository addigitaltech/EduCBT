<?php

namespace App\Http\Requests\School;

use Illuminate\Validation\Rule;

class SchoolProfileRequest extends PermissionedRequest
{
    protected function permission(): string
    {
        return 'school.profile.manage';
    }

    public function messages(): array
    {
        return [
            'name.required' => 'Enter the name of the school.',
            'logo.mimes' => 'The logo must be a PNG, JPG or WebP picture.',
            'logo.max' => 'The logo must be smaller than 1 MB.',
        ];
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:180'],
            'short_name' => ['nullable', 'string', 'max:60'],
            'address' => ['nullable', 'string', 'max:255'],
            'phone' => ['nullable', 'string', 'max:40'],
            'email' => ['nullable', 'email:rfc', 'max:190'],
            'time_zone' => ['required', 'timezone:all'],
            'logo' => ['nullable', 'file', 'mimes:png,jpg,jpeg,webp', 'max:1024'],
            'remove_logo' => ['nullable', 'boolean'],
        ];
    }
}
