<?php

namespace App\Http\Requests\School;

use App\Domain\School\Models\Student;
use Illuminate\Validation\Rule;

class StudentStatusRequest extends PermissionedRequest
{
    protected function permission(): string
    {
        return 'students.manage';
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'status' => ['required', Rule::in(array_keys(Student::STATUSES))],
        ];
    }
}
