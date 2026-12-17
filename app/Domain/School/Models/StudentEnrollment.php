<?php

namespace App\Domain\School\Models;

use App\Domain\Academics\Models\AcademicSession;
use App\Domain\Academics\Models\ClassArm;
use App\Domain\Academics\Models\SchoolClass;
use App\Support\Concerns\HasUuid;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Which class and arm a student sat in during a session. Rows are never deleted;
 * only ended_on, end_reason, status and current_flag change after creation.
 */
class StudentEnrollment extends Model
{
    use HasUuid;

    public const CURRENT = 'current';

    public const ENDED = 'ended';

    public const REASONS = [
        'promoted' => 'Promoted',
        'repeated' => 'Repeated',
        'class_change' => 'Changed class or arm',
        'transferred' => 'Transferred',
        'withdrawn' => 'Withdrawn',
        'graduated' => 'Graduated',
    ];

    protected $table = 'student_enrollments';

    protected $fillable = [
        'uuid', 'student_id', 'session_id', 'class_id', 'arm_id', 'enrolled_on',
        'ended_on', 'end_reason', 'status', 'current_flag',
    ];

    protected function casts(): array
    {
        return ['enrolled_on' => 'date', 'ended_on' => 'date'];
    }

    /** @return BelongsTo<Student, $this> */
    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class);
    }

    /** @return BelongsTo<AcademicSession, $this> */
    public function session(): BelongsTo
    {
        return $this->belongsTo(AcademicSession::class, 'session_id');
    }

    /** @return BelongsTo<SchoolClass, $this> */
    public function schoolClass(): BelongsTo
    {
        return $this->belongsTo(SchoolClass::class, 'class_id');
    }

    /** @return BelongsTo<ClassArm, $this> */
    public function arm(): BelongsTo
    {
        return $this->belongsTo(ClassArm::class, 'arm_id');
    }

    public function isCurrent(): bool
    {
        return $this->status === self::CURRENT;
    }
}
