<?php

namespace App\Domain\QuestionBank\Models;

use App\Domain\Academics\Models\Subject;
use App\Support\Concerns\HasUuid;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** A topic (no parent) or a subtopic (points at its topic), for one subject. */
class Topic extends Model
{
    use HasUuid;

    protected $table = 'topics';

    protected $fillable = ['uuid', 'subject_id', 'parent_id', 'parent_key', 'name', 'sort_order', 'status'];

    public function isTopLevel(): bool
    {
        return $this->parent_id === null;
    }

    /** @return BelongsTo<Subject, $this> */
    public function subject(): BelongsTo
    {
        return $this->belongsTo(Subject::class, 'subject_id');
    }

    /** @return BelongsTo<Topic, $this> */
    public function parent(): BelongsTo
    {
        return $this->belongsTo(self::class, 'parent_id');
    }

    /** @return HasMany<Topic, $this> */
    public function children(): HasMany
    {
        return $this->hasMany(self::class, 'parent_id')->orderBy('sort_order')->orderBy('name');
    }

    /** @return HasMany<Question, $this> */
    public function questions(): HasMany
    {
        return $this->hasMany(Question::class, 'topic_id');
    }

    /** "Algebra > Quadratic equations" or just the topic name. */
    public function path(): string
    {
        return $this->parent_id !== null && $this->parent !== null ? $this->parent->name.' > '.$this->name : $this->name;
    }
}
