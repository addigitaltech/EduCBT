<?php

namespace App\Domain\Exams\Models;

use App\Support\Concerns\HasUuid;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;

/** The candidate-facing snapshot of one question. Never joined to the answer key in candidate-facing code. */
class ExamAttemptQuestion extends Model
{
    use HasUuid;

    protected $table = 'exam_attempt_questions';

    protected $fillable = [
        'uuid', 'attempt_id', 'position', 'question_uuid', 'question_version_uuid', 'version_no', 'source_content_hash',
        'question_type', 'stem', 'content_format', 'max_marks', 'options_json', 'media_json',
    ];

    protected function casts(): array
    {
        return ['options_json' => 'array', 'media_json' => 'array', 'max_marks' => 'decimal:2'];
    }

    /** @return BelongsTo<ExamAttempt, $this> */
    public function attempt(): BelongsTo
    {
        return $this->belongsTo(ExamAttempt::class, 'attempt_id');
    }

    /** @return HasOne<StudentAnswer, $this> */
    public function answer(): HasOne
    {
        return $this->hasOne(StudentAnswer::class, 'attempt_question_id');
    }
}
