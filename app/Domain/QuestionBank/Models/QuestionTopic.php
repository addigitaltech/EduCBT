<?php

namespace App\Domain\QuestionBank\Models;

use App\Domain\Academics\Models\Subject;
use App\Support\Concerns\HasUuid;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** A category (no parent) or a topic inside a category, for one subject. */
class QuestionTopic extends Model
{
    use HasUuid;

    public const ORIGIN_LOCAL = 'local';

    public const ORIGIN_CENTRAL = 'central';

    protected $table = 'question_topics';

    protected $fillable = ['uuid', 'subject_id', 'parent_id', 'name', 'sort_order', 'status', 'origin', 'central_uuid'];

    public function isCategory(): bool
    {
        return $this->parent_id === null;
    }

    public function isActive(): bool
    {
        return $this->status === 'active';
    }

    /** @return BelongsTo<Subject, $this> */
    public function subject(): BelongsTo
    {
        return $this->belongsTo(Subject::class, 'subject_id');
    }

    /** @return BelongsTo<QuestionTopic, $this> */
    public function parent(): BelongsTo
    {
        return $this->belongsTo(self::class, 'parent_id');
    }

    /** @return HasMany<QuestionTopic, $this> */
    public function children(): HasMany
    {
        return $this->hasMany(self::class, 'parent_id')->orderBy('sort_order')->orderBy('name');
    }

    /** @return HasMany<Question, $this> */
    public function questions(): HasMany
    {
        return $this->hasMany(Question::class, 'topic_id');
    }

    /** "Algebra > Quadratic equations" or just the category name. */
    public function path(): string
    {
        return $this->parent_id !== null && $this->parent !== null ? $this->parent->name.' > '.$this->name : $this->name;
    }
}
