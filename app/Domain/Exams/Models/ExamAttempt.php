<?php

namespace App\Domain\Exams\Models;

use App\Domain\School\Models\Student;
use App\Support\Concerns\HasUuid;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class ExamAttempt extends Model
{
    use HasUuid;

    public const IN_PROGRESS = 'in_progress';

    public const SUBMITTED = 'submitted';

    public const AUTO_SUBMITTED = 'auto_submitted';

    public const ENDED_BY_OFFICER = 'ended_by_officer';

    public const VOID = 'void';

    protected $table = 'exam_attempts';

    protected $fillable = [
        'uuid', 'exam_id', 'student_id', 'assignment_id', 'attempt_no', 'status', 'started_at', 'deadline_at', 'submitted_at',
        'submit_reason', 'marking_status', 'rules_snapshot', 'question_count', 'total_marks', 'session_token_hash',
        'last_seen_at', 'last_saved_at', 'row_version',
    ];

    protected function casts(): array
    {
        return [
            'started_at' => 'datetime', 'deadline_at' => 'datetime', 'submitted_at' => 'datetime',
            'last_seen_at' => 'datetime', 'last_saved_at' => 'datetime', 'rules_snapshot' => 'array',
            'total_marks' => 'decimal:2', 'row_version' => 'integer',
        ];
    }

    public function isInProgress(): bool
    {
        return $this->status === self::IN_PROGRESS;
    }

    public function isFinished(): bool
    {
        return in_array($this->status, [self::SUBMITTED, self::AUTO_SUBMITTED, self::ENDED_BY_OFFICER], true);
    }

    public function remainingSeconds(): int
    {
        return $this->isInProgress() ? max(0, (int) now()->diffInSeconds($this->deadline_at, false)) : 0;
    }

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

    /** @return BelongsTo<ExamAssignment, $this> */
    public function assignment(): BelongsTo
    {
        return $this->belongsTo(ExamAssignment::class, 'assignment_id');
    }

    /** @return HasMany<ExamAttemptQuestion, $this> */
    public function questions(): HasMany
    {
        return $this->hasMany(ExamAttemptQuestion::class, 'attempt_id')->orderBy('position');
    }

    /** @return HasMany<StudentAnswer, $this> */
    public function answers(): HasMany
    {
        return $this->hasMany(StudentAnswer::class, 'attempt_id');
    }

    /** @return HasMany<ExamActivityLog, $this> */
    public function activity(): HasMany
    {
        return $this->hasMany(ExamActivityLog::class, 'attempt_id')->orderBy('occurred_at')->orderBy('id');
    }

    /** @return HasOne<ExamResult, $this> */
    public function result(): HasOne
    {
        return $this->hasOne(ExamResult::class, 'attempt_id')->where('current_flag', 1);
    }
}
