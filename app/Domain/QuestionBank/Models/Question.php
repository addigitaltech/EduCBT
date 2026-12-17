<?php

namespace App\Domain\QuestionBank\Models;

use App\Domain\Academics\Models\EducationLevel;
use App\Domain\Academics\Models\Subject;
use App\Domain\Identity\Models\User;
use App\Support\Concerns\HasUuid;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Question extends Model
{
    use HasUuid;

    public const ORIGIN_LOCAL = 'local';

    public const ORIGIN_CENTRAL = 'central';

    public const TYPE_SINGLE_CHOICE = 'single_choice';

    public const DRAFT = 'draft';

    public const IN_REVIEW = 'in_review';

    public const CHANGES_REQUESTED = 'changes_requested';

    public const APPROVED = 'approved';

    public const ARCHIVED = 'archived';

    /** @var array<string, string> */
    public const STATUSES = [
        self::DRAFT => 'Draft',
        self::IN_REVIEW => 'Waiting for review',
        self::CHANGES_REQUESTED => 'Changes requested',
        self::APPROVED => 'Approved',
        self::ARCHIVED => 'Archived',
    ];

    /** @var array<string, string> */
    public const DIFFICULTIES = ['easy' => 'Easy', 'medium' => 'Medium', 'hard' => 'Hard'];

    /** @var array<string, string> */
    public const RIGHTS = [
        'unknown' => 'Not yet checked',
        'owned' => 'Owned (written by us)',
        'licensed' => 'Licensed for our use',
        'public_domain' => 'Public domain',
        'permission_granted' => 'Permission granted',
        'restricted' => 'Restricted (do not release)',
    ];

    /** Rights values that allow a question to enter a release. */
    public const RIGHTS_CLEARED = ['owned', 'licensed', 'public_domain', 'permission_granted'];

    /** @var array<string, string> */
    public const SOURCE_TYPES = [
        'original' => 'Written for this bank',
        'past_exam' => 'Past examination',
        'textbook' => 'Textbook or syllabus',
        'online' => 'Online resource',
        'other' => 'Other',
    ];

    public const MIN_OPTIONS = 2;

    public const MAX_OPTIONS = 6;

    protected $table = 'questions';

    protected $fillable = [
        'uuid', 'origin', 'forked_from_uuid', 'subject_id', 'topic_id', 'education_level_id', 'question_type',
        'difficulty', 'status', 'rights_status', 'source_type', 'source_reference', 'source_year', 'author_name',
        'current_version_id', 'approved_version_id', 'created_by', 'approved_by', 'approved_at',
    ];

    protected function casts(): array
    {
        return ['approved_at' => 'datetime', 'source_year' => 'integer'];
    }

    public function statusLabel(): string
    {
        return self::STATUSES[$this->status] ?? ucfirst($this->status);
    }

    public function isCentralOrigin(): bool
    {
        return $this->origin === self::ORIGIN_CENTRAL;
    }

    public function isRightsCleared(): bool
    {
        return in_array($this->rights_status, self::RIGHTS_CLEARED, true);
    }

    /** The newest version is already approved, so changing it must create a new version. */
    public function currentVersionIsApproved(): bool
    {
        return $this->current_version_id !== null && $this->current_version_id === $this->approved_version_id;
    }

    /**
     * Only questions that have an approved version and cleared rights can enter a release.
     *
     * @param  Builder<Question>  $query
     * @return Builder<Question>
     */
    public function scopeReleasable(Builder $query): Builder
    {
        return $query->whereNotNull('approved_version_id')
            ->where('status', '!=', self::ARCHIVED)
            ->whereIn('rights_status', self::RIGHTS_CLEARED);
    }

    /** @return BelongsTo<Subject, $this> */
    public function subject(): BelongsTo
    {
        return $this->belongsTo(Subject::class, 'subject_id');
    }

    /** @return BelongsTo<QuestionTopic, $this> */
    public function topic(): BelongsTo
    {
        return $this->belongsTo(QuestionTopic::class, 'topic_id');
    }

    /** @return BelongsTo<EducationLevel, $this> */
    public function level(): BelongsTo
    {
        return $this->belongsTo(EducationLevel::class, 'education_level_id');
    }

    /** @return BelongsTo<QuestionVersion, $this> */
    public function currentVersion(): BelongsTo
    {
        return $this->belongsTo(QuestionVersion::class, 'current_version_id');
    }

    /** @return BelongsTo<QuestionVersion, $this> */
    public function approvedVersion(): BelongsTo
    {
        return $this->belongsTo(QuestionVersion::class, 'approved_version_id');
    }

    /** @return HasMany<QuestionVersion, $this> */
    public function versions(): HasMany
    {
        return $this->hasMany(QuestionVersion::class, 'question_id')->orderByDesc('version_number');
    }

    /** @return HasMany<QuestionReview, $this> */
    public function reviews(): HasMany
    {
        return $this->hasMany(QuestionReview::class, 'question_id')->orderByDesc('decided_at')->orderByDesc('id');
    }

    /** @return BelongsTo<User, $this> */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /** @return BelongsTo<User, $this> */
    public function approver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by');
    }
}
