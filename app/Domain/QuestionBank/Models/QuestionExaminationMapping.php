<?php

namespace App\Domain\QuestionBank\Models;

use App\Support\Concerns\ProfileTable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** One question can be mapped to several examination categories and years. */
class QuestionExaminationMapping extends Model
{
    use ProfileTable;

    public $timestamps = false;

    protected string $baseTable = 'question_examination_mappings';

    protected $fillable = ['question_id', 'category_id', 'exam_year', 'paper_reference'];

    /** @return BelongsTo<ExaminationCategory, $this> */
    public function category(): BelongsTo
    {
        return $this->belongsTo(ExaminationCategory::class, 'category_id');
    }
}
