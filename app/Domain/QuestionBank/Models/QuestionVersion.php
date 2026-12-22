<?php

namespace App\Domain\QuestionBank\Models;

use App\Domain\QuestionBank\Support\QuestionRuleViolation;
use App\Support\Concerns\HasUuid;
use App\Support\Concerns\ProfileTable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

/** One immutable-once-submitted version of a question's content. */
class QuestionVersion extends Model
{
    use HasUuid;
    use ProfileTable;

    public const DRAFT = 'draft';

    public const SUBMITTED = 'submitted';

    public const APPROVED = 'approved';

    public const REJECTED = 'rejected';

    public const SUPERSEDED = 'superseded';

    public const RETIRED = 'retired';

    /** Columns that carry content and can never change after a version leaves draft. */
    private const FROZEN_COLUMNS = ['stem', 'content_format', 'max_marks', 'question_id', 'version_no'];

    protected string $baseTable = 'question_versions';

    protected $fillable = [
        'uuid', 'question_id', 'version_no', 'stem', 'content_format', 'max_marks', 'status', 'change_note',
        'provenance_snapshot', 'content_hash', 'submitted_at', 'approved_at', 'created_by',
    ];

    protected function casts(): array
    {
        return ['provenance_snapshot' => 'array', 'submitted_at' => 'datetime', 'approved_at' => 'datetime', 'max_marks' => 'decimal:2'];
    }

    protected static function booted(): void
    {
        static::updating(function (QuestionVersion $version): void {
            if ($version->getOriginal('status') !== self::DRAFT && $version->isDirty(self::FROZEN_COLUMNS)) {
                throw new QuestionRuleViolation('A version that has been submitted cannot be changed. Create a new version instead.');
            }
        });
    }

    public function isDraft(): bool
    {
        return $this->status === self::DRAFT;
    }

    /** @return BelongsTo<Question, $this> */
    public function question(): BelongsTo
    {
        return $this->belongsTo(Question::class, 'question_id');
    }

    /** @return HasMany<QuestionOption, $this> */
    public function options(): HasMany
    {
        return $this->hasMany(QuestionOption::class, 'version_id')->orderBy('position');
    }

    /** @return HasOne<QuestionAnswer, $this> */
    public function answer(): HasOne
    {
        return $this->hasOne(QuestionAnswer::class, 'version_id');
    }

    /** @return HasOne<QuestionExplanation, $this> */
    public function explanation(): HasOne
    {
        return $this->hasOne(QuestionExplanation::class, 'version_id');
    }

    /** @return HasMany<QuestionMedia, $this> */
    public function media(): HasMany
    {
        return $this->hasMany(QuestionMedia::class, 'version_id')->orderBy('position')->orderBy('id');
    }

    /** The display letter (A, B, ...) of the correct option, or null for theory questions. */
    public function correctLetter(): ?string
    {
        $optionId = $this->answer?->option_id;

        if ($optionId === null) {
            return null;
        }

        return $this->options->firstWhere('id', $optionId)?->letter();
    }
}
