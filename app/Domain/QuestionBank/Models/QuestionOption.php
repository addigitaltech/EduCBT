<?php

namespace App\Domain\QuestionBank\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class QuestionOption extends Model
{
    public $timestamps = false;

    protected $table = 'question_options';

    protected $fillable = ['version_id', 'label', 'body', 'sort_order'];

    /** @return BelongsTo<QuestionVersion, $this> */
    public function version(): BelongsTo
    {
        return $this->belongsTo(QuestionVersion::class, 'version_id');
    }
}
