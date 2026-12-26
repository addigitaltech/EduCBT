<?php

namespace App\Domain\Exams\Models;

use App\Support\Concerns\HasUuid;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Attempt-level outcome. A complete row is immutable: a re-mark creates version_no + 1. */
class ExamResult extends Model
{
    use HasUuid;

    protected $table = 'exam_results';

    protected $fillable = [
        'uuid', 'attempt_id', 'version_no', 'current_flag', 'objective_score', 'theory_score', 'total_score', 'total_marks',
        'percentage', 'passed', 'status', 'finalised_at',
    ];

    protected function casts(): array
    {
        return [
            'passed' => 'boolean', 'finalised_at' => 'datetime', 'objective_score' => 'decimal:2', 'theory_score' => 'decimal:2',
            'total_score' => 'decimal:2', 'total_marks' => 'decimal:2', 'percentage' => 'decimal:2',
        ];
    }

    /** @return BelongsTo<ExamAttempt, $this> */
    public function attempt(): BelongsTo
    {
        return $this->belongsTo(ExamAttempt::class, 'attempt_id');
    }
}
