<?php

namespace App\Domain\Exams\Models;

use App\Domain\QuestionBank\Models\QuestionVersion;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A question version chosen for an exam (manual) or frozen into its draw pool (blueprint exams). */
class ExamQuestion extends Model
{
    public $timestamps = false;

    protected $table = 'exam_questions';

    protected $fillable = ['exam_id', 'question_version_id', 'is_fixed', 'position', 'marks_override'];

    protected function casts(): array
    {
        return ['is_fixed' => 'boolean', 'marks_override' => 'decimal:2'];
    }

    /** @return BelongsTo<QuestionVersion, $this> */
    public function version(): BelongsTo
    {
        return $this->belongsTo(QuestionVersion::class, 'question_version_id');
    }

    /** @return BelongsTo<Examination, $this> */
    public function exam(): BelongsTo
    {
        return $this->belongsTo(Examination::class, 'exam_id');
    }
}
