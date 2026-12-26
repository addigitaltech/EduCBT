<?php

namespace App\Http\Controllers\Student;

use App\Domain\Exams\Models\ExamAttempt;
use App\Domain\Identity\Enums\UserType;
use App\Domain\School\Models\Student;
use Illuminate\Http\Request;

/** Finds the student behind the signed-in account, and makes sure an attempt is theirs. */
trait ResolvesStudent
{
    protected function student(Request $request): Student
    {
        abort_unless($request->user()?->user_type === UserType::Student, 403);

        return Student::query()->where('user_id', $request->user()->id)->firstOrFail();
    }

    protected function ownAttempt(Request $request, ExamAttempt $attempt): Student
    {
        $student = $this->student($request);
        abort_unless($attempt->student_id === $student->id, 404);

        return $student;
    }
}
