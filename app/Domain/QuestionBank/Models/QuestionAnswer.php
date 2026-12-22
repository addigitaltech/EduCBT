<?php

namespace App\Domain\QuestionBank\Models;

use App\Support\Concerns\ProfileTable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Server-only answer key. No candidate-facing query, serializer or API resource may reference this model. */
class QuestionAnswer extends Model
{
    use GuardsFrozenVersion;
    use ProfileTable;

    public $timestamps = false;

    protected string $baseTable = 'question_answers';

    protected $fillable = ['version_id', 'option_id', 'expected_answer', 'rubric_json', 'alternatives_json'];

    protected function casts(): array
    {
        return ['rubric_json' => 'array', 'alternatives_json' => 'array'];
    }

    /** @return BelongsTo<QuestionOption, $this> */
    public function option(): BelongsTo
    {
        return $this->belongsTo(QuestionOption::class, 'option_id');
    }
}
