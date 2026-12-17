<?php

namespace App\Http\Requests\School;

use Illuminate\Validation\Rule;

class ImportMappingRequest extends PermissionedRequest
{
    protected function permission(): string
    {
        return 'students.import';
    }

    public function authorize(): bool
    {
        $batch = $this->route('batch');

        return $batch !== null && ($this->user()?->can(\App\Domain\School\Imports\ImportRegistry::make($batch->kind)->permission()) ?? false);
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'mapping' => ['required', 'array'],
            'mapping.*' => ['nullable', 'integer', 'min:0'],
        ];
    }
}
