<?php

namespace App\Domain\School\Models;

use App\Domain\Academics\Models\AcademicSession;
use App\Domain\Academics\Models\ClassArm;
use App\Domain\Academics\Models\SchoolClass;
use App\Domain\Academics\Models\Subject;
use App\Support\Concerns\HasUuid;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class TeachingAssignment extends Model
{
    use HasUuid;

    public const SUBJECT_TEACHER = 'subject_teacher';

    public const CLASS_TEACHER = 'class_teacher';

    protected $table = 'teaching_assignments';

    protected $fillable = ['uuid', 'staff_id', 'session_id', 'class_id', 'arm_id', 'subject_id', 'kind', 'assignment_key'];

    /** @return BelongsTo<StaffProfile, $this> */
    public function staff(): BelongsTo
    {
        return $this->belongsTo(StaffProfile::class, 'staff_id');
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

    /** @return BelongsTo<Subject, $this> */
    public function subject(): BelongsTo
    {
        return $this->belongsTo(Subject::class, 'subject_id');
    }

    public static function keyFor(int $staffId, int $sessionId, int $classId, ?int $armId, ?int $subjectId, string $kind): string
    {
        return hash('sha256', implode('|', [$staffId, $sessionId, $classId, $armId ?? 0, $subjectId ?? 0, $kind]));
    }
}
