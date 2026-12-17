<?php

namespace App\Domain\QuestionBank\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Which option is correct for one version. Held apart from the options on purpose. */
class QuestionAnswerKey extends Model
{
    public $timestamps = false;

    protected $table = 'question_answer_keys';

    protected $fillable = ['version_id', 'option_id'];

    /** @return BelongsTo<QuestionOption, $this> */
    public function option(): BelongsTo
    {
        return $this->belongsTo(QuestionOption::class, 'option_id');
    }
}
