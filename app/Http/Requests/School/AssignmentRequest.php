<?php

namespace App\Http\Requests\School;

use App\Domain\School\Models\TeachingAssignment;
use Illuminate\Validation\Rule;

class AssignmentRequest extends PermissionedRequest
{
    protected function permission(): string
    {
        return 'teaching.manage';
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'class_id' => ['required', 'integer', Rule::exists('classes', 'id')],
            'arm_id' => ['nullable', 'integer', Rule::exists('class_arms', 'id')],
            'subject_id' => ['nullable', 'integer', Rule::exists('subjects', 'id')],
            'kind' => ['required', Rule::in([TeachingAssignment::SUBJECT_TEACHER, TeachingAssignment::CLASS_TEACHER])],
        ];
    }
}
