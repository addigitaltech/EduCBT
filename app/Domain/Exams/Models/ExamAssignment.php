<?php

namespace App\Domain\Exams\Models;

use App\Domain\School\Models\Student;
use App\Domain\School\Models\StudentEnrollment;
use App\Support\Concerns\HasUuid;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;

class ExamAssignment extends Model
{
    use HasUuid;

    protected $table = 'exam_assignments';

    protected $fillable = ['uuid', 'exam_id', 'student_id', 'enrolment_id', 'source', 'status', 'time_extension_minutes'];

    /** @return BelongsTo<Examination, $this> */
    public function exam(): BelongsTo
    {
        return $this->belongsTo(Examination::class, 'exam_id');
    }

    /** @return BelongsTo<Student, $this> */
    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class, 'student_id');
    }

    /** @return BelongsTo<StudentEnrollment, $this> */
    public function enrolment(): BelongsTo
    {
        return $this->belongsTo(StudentEnrollment::class, 'enrolment_id');
    }

    /** @return HasOne<ExamAttempt, $this> */
    public function attempt(): HasOne
    {
        return $this->hasOne(ExamAttempt::class, 'assignment_id');
    }
}
