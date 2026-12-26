<?php

namespace App\Domain\Exams\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class StudentAnswer extends Model
{
    public $timestamps = false;

    protected $table = 'student_answers';

    protected $fillable = [
        'attempt_id', 'attempt_question_id', 'selected_option_uuid', 'answer_text', 'is_flagged', 'client_seq', 'saved_at', 'is_correct', 'awarded_marks',
    ];

    protected function casts(): array
    {
        return ['is_flagged' => 'boolean', 'is_correct' => 'boolean', 'saved_at' => 'datetime', 'awarded_marks' => 'decimal:2', 'client_seq' => 'integer'];
    }

    /** @return BelongsTo<ExamAttemptQuestion, $this> */
    public function question(): BelongsTo
    {
        return $this->belongsTo(ExamAttemptQuestion::class, 'attempt_question_id');
    }
}
