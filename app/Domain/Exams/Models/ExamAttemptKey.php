<?php

namespace App\Domain\Exams\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Server-only answer key for one attempt question. Candidate-facing code (the screens used while
 * an exam is taken) must never reference this class; an architecture test enforces it. It is read
 * only by marking, and by the completion page when the exam's feedback policy allows it.
 */
class ExamAttemptKey extends Model
{
    public $timestamps = false;

    protected $table = 'exam_attempt_keys';

    protected $fillable = ['attempt_question_id', 'correct_option_uuid', 'expected_answer', 'rubric_json', 'alternatives_json', 'marks', 'explanation_snapshot'];

    protected function casts(): array
    {
        return ['rubric_json' => 'array', 'alternatives_json' => 'array', 'marks' => 'decimal:2'];
    }

    /** @return BelongsTo<ExamAttemptQuestion, $this> */
    public function question(): BelongsTo
    {
        return $this->belongsTo(ExamAttemptQuestion::class, 'attempt_question_id');
    }
}
