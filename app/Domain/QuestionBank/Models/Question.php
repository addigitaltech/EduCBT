<?php

namespace App\Domain\QuestionBank\Models;

use App\Domain\Academics\Models\EducationLevel;
use App\Domain\Academics\Models\Subject;
use App\Domain\Identity\Models\User;
use App\Support\Concerns\HasUuid;
use App\Support\Concerns\ProfileTable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class Question extends Model
{
    use HasUuid;
    use ProfileTable;

    public const ORIGIN_CENTRAL_AUTHORED = 'central_authored';

    public const ORIGIN_CENTRAL_RELEASE = 'central_release';

    public const ORIGIN_LOCAL = 'local';

    public const TYPE_OBJECTIVE = 'objective';

    public const TYPE_THEORY = 'theory';

    public const DRAFT = 'draft';

    public const SUBMITTED = 'submitted';

    public const IN_REVIEW = 'in_review';

    public const CORRECTION_REQUESTED = 'correction_requested';

    public const APPROVED = 'approved';

    public const REJECTED = 'rejected';

    public const RETIRED = 'retired';

    /** @var array<string, string> */
    public const STATUSES = [
        self::DRAFT => 'Draft',
        self::SUBMITTED => 'Submitted',
        self::IN_REVIEW => 'In review',
        self::CORRECTION_REQUESTED => 'Changes requested',
        self::APPROVED => 'Approved',
        self::REJECTED => 'Rejected',
        self::RETIRED => 'Retired',
    ];

    /** @var array<string, string> */
    public const TYPES = [self::TYPE_OBJECTIVE => 'Objective (choose one answer)', self::TYPE_THEORY => 'Theory (written answer)'];

    /** @var array<string, string> */
    public const DIFFICULTIES = ['easy' => 'Easy', 'medium' => 'Medium', 'hard' => 'Hard'];

    /** @var array<string, string> */
    public const RIGHTS = [
        'unverified' => 'Not yet checked',
        'own_work' => 'Own work (written by us)',
        'permitted' => 'Permission to use and share',
        'restricted' => 'Restricted',
        'not_permitted' => 'Not permitted',
    ];

    /** Rights values that allow a question to enter a release. */
    public const RIGHTS_CLEARED = ['permitted', 'own_work'];

    /** @var array<string, string> */
    public const SOURCE_TYPES = [
        'teacher_authored' => 'Written by a teacher',
        'past_exam' => 'Past examination',
        'textbook' => 'Textbook or syllabus',
        'contributed' => 'Contributed',
        'ai_assisted' => 'AI-assisted',
        'other' => 'Other',
    ];

    public const MIN_OPTIONS = 2;

    public const MAX_OPTIONS = 6;

    protected string $baseTable = 'questions';

    protected $fillable = [
        'uuid', 'origin', 'subject_id', 'education_level_id', 'topic_id', 'question_type', 'difficulty', 'status',
        'current_version_no', 'published_version_no', 'source_type', 'source_citation', 'source_year',
        'contributor_name', 'contributor_user_uuid', 'rights_status', 'rights_notes', 'is_locked',
        'source_release_uuid', 'forked_from_uuid', 'forked_from_version_no', 'created_by',
    ];

    protected function casts(): array
    {
        return ['is_locked' => 'boolean', 'source_year' => 'integer', 'current_version_no' => 'integer', 'published_version_no' => 'integer'];
    }

    public function statusLabel(): string
    {
        return self::STATUSES[$this->status] ?? ucfirst($this->status);
    }

    public function isObjective(): bool
    {
        return $this->question_type === self::TYPE_OBJECTIVE;
    }

    public function isCentralRelease(): bool
    {
        return $this->origin === self::ORIGIN_CENTRAL_RELEASE || $this->is_locked;
    }

    public function isRightsCleared(): bool
    {
        return in_array($this->rights_status, self::RIGHTS_CLEARED, true);
    }

    /** A version that has been submitted can never change, so any content change needs a new version. */
    public function hasPublishedVersion(): bool
    {
        return $this->published_version_no !== null;
    }

    /**
     * Only questions with an approved version, not retired, with cleared rights can enter a release.
     *
     * @param  Builder<Question>  $query
     * @return Builder<Question>
     */
    public function scopeReleasable(Builder $query): Builder
    {
        return $query->whereNotNull('published_version_no')
            ->where('status', '!=', self::RETIRED)
            ->whereIn('rights_status', self::RIGHTS_CLEARED);
    }

    /** @return BelongsTo<Subject, $this> */
    public function subject(): BelongsTo
    {
        return $this->belongsTo(Subject::class, 'subject_id');
    }

    /** @return BelongsTo<Topic, $this> */
    public function topic(): BelongsTo
    {
        return $this->belongsTo(Topic::class, 'topic_id');
    }

    /** @return BelongsTo<EducationLevel, $this> */
    public function level(): BelongsTo
    {
        return $this->belongsTo(EducationLevel::class, 'education_level_id');
    }

    /** @return HasMany<QuestionVersion, $this> */
    public function versions(): HasMany
    {
        return $this->hasMany(QuestionVersion::class, 'question_id')->orderByDesc('version_no');
    }

    /** The newest version (current_version_no always equals the highest version number). @return HasOne<QuestionVersion, $this> */
    public function currentVersion(): HasOne
    {
        return $this->hasOne(QuestionVersion::class, 'question_id')->ofMany('version_no', 'max');
    }

    /** The newest approved version, the one releases and exams use. @return HasOne<QuestionVersion, $this> */
    public function publishedVersion(): HasOne
    {
        return $this->hasOne(QuestionVersion::class, 'question_id')->ofMany(['version_no' => 'max'], fn (Builder $q) => $q->where('status', 'approved'));
    }

    /** @return HasMany<QuestionExaminationMapping, $this> */
    public function mappings(): HasMany
    {
        return $this->hasMany(QuestionExaminationMapping::class, 'question_id')->orderBy('category_id')->orderBy('exam_year');
    }

    /** @return BelongsTo<User, $this> */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
