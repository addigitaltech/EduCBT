<?php

namespace App\Http\Requests\School;

use Illuminate\Validation\Rule;

class ImportUploadRequest extends PermissionedRequest
{
    protected function permission(): string
    {
        return 'students.import';
    }

    /** The permission depends on what is being imported. */
    public function authorize(): bool
    {
        $kind = (string) $this->route('kind');
        $permission = \App\Domain\School\Imports\ImportRegistry::make($kind)->permission();

        return $this->user()?->can($permission) ?? false;
    }

    public function messages(): array
    {
        return [
            'file.required' => 'Choose a CSV file to upload.',
            'file.mimes' => 'The file must be a CSV file (save your spreadsheet as CSV first).',
            'file.max' => 'The file must be smaller than 2 MB.',
        ];
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'file' => ['required', 'file', 'mimes:csv,txt', 'max:2048'],
        ];
    }
}
