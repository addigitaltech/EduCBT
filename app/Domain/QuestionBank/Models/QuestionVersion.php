<?php

namespace App\Domain\QuestionBank\Models;

use App\Support\Concerns\HasUuid;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class QuestionVersion extends Model
{
    use HasUuid;

    protected $table = 'question_versions';

    protected $fillable = ['uuid', 'question_id', 'version_number', 'stem', 'stem_hash', 'explanation', 'created_by'];

    /** @return BelongsTo<Question, $this> */
    public function question(): BelongsTo
    {
        return $this->belongsTo(Question::class, 'question_id');
    }

    /** @return HasMany<QuestionOption, $this> */
    public function options(): HasMany
    {
        return $this->hasMany(QuestionOption::class, 'version_id')->orderBy('sort_order');
    }

    /** @return HasOne<QuestionAnswerKey, $this> */
    public function answerKey(): HasOne
    {
        return $this->hasOne(QuestionAnswerKey::class, 'version_id');
    }

    /** @return HasMany<QuestionMedia, $this> */
    public function media(): HasMany
    {
        return $this->hasMany(QuestionMedia::class, 'version_id')->orderBy('id');
    }

    /** The label (A, B, ...) of the correct option, or null if the key is missing. */
    public function correctLabel(): ?string
    {
        $key = $this->answerKey;

        if ($key === null) {
            return null;
        }

        return $this->options->firstWhere('id', $key->option_id)?->label;
    }
}
