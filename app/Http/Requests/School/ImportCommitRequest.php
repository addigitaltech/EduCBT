<?php

namespace App\Http\Requests\School;

use App\Domain\School\Models\ImportBatch;
use Illuminate\Validation\Rule;

class ImportCommitRequest extends PermissionedRequest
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
            'commit_mode' => ['required', Rule::in([ImportBatch::ALL_OR_NOTHING, ImportBatch::VALID_ONLY])],
        ];
    }
}
