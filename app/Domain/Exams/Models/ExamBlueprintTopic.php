<?php

namespace App\Domain\Exams\Models;

use App\Domain\QuestionBank\Models\Topic;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ExamBlueprintTopic extends Model
{
    public $timestamps = false;

    protected $table = 'exam_blueprint_topics';

    protected $fillable = ['blueprint_id', 'topic_id', 'question_count'];

    /** @return BelongsTo<Topic, $this> */
    public function topic(): BelongsTo
    {
        return $this->belongsTo(Topic::class, 'topic_id');
    }
}
