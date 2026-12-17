<?php

namespace App\Http\Requests\School;

use App\Domain\School\Models\StudentEnrollment;
use Illuminate\Validation\Rule;

class EndEnrolmentRequest extends PermissionedRequest
{
    protected function permission(): string
    {
        return 'students.manage';
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'reason' => ['required', Rule::in(array_keys(StudentEnrollment::REASONS))],
        ];
    }
}
