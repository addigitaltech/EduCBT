<?php

namespace App\Domain\Exams\Models;

use App\Domain\Academics\Models\AcademicSession;
use App\Domain\Academics\Models\SchoolClass;
use App\Domain\Academics\Models\Subject;
use App\Domain\Academics\Models\Term;
use App\Domain\Identity\Models\User;
use App\Domain\QuestionBank\Models\ExaminationCategory;
use App\Support\Concerns\HasUuid;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Carbon;

class Examination extends Model
{
    use HasUuid;

    public const DRAFT = 'draft';

    public const PUBLISHED = 'published';

    public const ENDED = 'ended';

    public const ARCHIVED = 'archived';

    public const MANUAL = 'manual';

    public const TOPIC_QUOTA = 'topic_quota';

    public const AUTOMATIC = 'automatic';

    /** @var array<string, string> */
    public const METHODS = [
        self::MANUAL => 'I choose the questions',
        self::TOPIC_QUOTA => 'Draw a set number from each topic',
        self::AUTOMATIC => 'Draw questions automatically',
    ];

    /** @var array<string, string> */
    public const FEEDBACK = [
        'none' => 'Show nothing after the exam',
        'score_only' => 'Show the score',
        'score_and_answers' => 'Show the score, the answers and explanations',
    ];

    protected $table = 'examinations';

    protected $fillable = [
        'uuid', 'title', 'category_id', 'session_id', 'term_id', 'class_id', 'subject_id', 'instructions', 'selection_method',
        'duration_minutes', 'opens_at', 'closes_at', 'hard_close', 'pass_mark', 'randomize_questions', 'randomize_options',
        'access_code_hash', 'auto_submit_on_expiry', 'feedback_policy', 'rules_json', 'assignment_selection', 'status',
        'published_at', 'ended_at', 'archived_at', 'ended_by', 'created_by',
    ];

    protected function casts(): array
    {
        return [
            'opens_at' => 'datetime', 'closes_at' => 'datetime', 'published_at' => 'datetime', 'ended_at' => 'datetime', 'archived_at' => 'datetime',
            'hard_close' => 'boolean', 'randomize_questions' => 'boolean', 'randomize_options' => 'boolean', 'auto_submit_on_expiry' => 'boolean',
            'rules_json' => 'array', 'assignment_selection' => 'array', 'pass_mark' => 'decimal:2', 'duration_minutes' => 'integer',
        ];
    }

    public function isDraft(): bool
    {
        return $this->status === self::DRAFT;
    }

    /** Upcoming, ongoing or completed, worked out from the clock rather than stored. */
    public function phase(?Carbon $now = null): string
    {
        $now ??= now();

        if ($this->status === self::DRAFT) {
            return 'draft';
        }

        if (in_array($this->status, [self::ENDED, self::ARCHIVED], true) || ($this->closes_at !== null && $now->gt($this->closes_at) && ! $this->hasAttemptsInProgress())) {
            return 'completed';
        }

        return $this->opens_at !== null && $now->lt($this->opens_at) ? 'upcoming' : 'ongoing';
    }

    public function hasAttemptsInProgress(): bool
    {
        return $this->attempts()->where('status', ExamAttempt::IN_PROGRESS)->exists();
    }

    /** A candidate may start only while published and inside the window. */
    public function isOpenForStarting(?Carbon $now = null): bool
    {
        $now ??= now();

        return $this->status === self::PUBLISHED
            && ($this->opens_at === null || $now->gte($this->opens_at))
            && ($this->closes_at === null || $now->lte($this->closes_at));
    }

    /** @return BelongsTo<ExaminationCategory, $this> */
    public function category(): BelongsTo
    {
        return $this->belongsTo(ExaminationCategory::class, 'category_id');
    }

    /** @return BelongsTo<AcademicSession, $this> */
    public function session(): BelongsTo
    {
        return $this->belongsTo(AcademicSession::class, 'session_id');
    }

    /** @return BelongsTo<Term, $this> */
    public function term(): BelongsTo
    {
        return $this->belongsTo(Term::class, 'term_id');
    }

    /** @return BelongsTo<SchoolClass, $this> */
    public function schoolClass(): BelongsTo
    {
        return $this->belongsTo(SchoolClass::class, 'class_id');
    }

    /** @return BelongsTo<Subject, $this> */
    public function subject(): BelongsTo
    {
        return $this->belongsTo(Subject::class, 'subject_id');
    }

    /** @return BelongsTo<User, $this> */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /** @return HasOne<ExamBlueprint, $this> */
    public function blueprint(): HasOne
    {
        return $this->hasOne(ExamBlueprint::class, 'exam_id');
    }

    /** @return HasMany<ExamQuestion, $this> */
    public function questions(): HasMany
    {
        return $this->hasMany(ExamQuestion::class, 'exam_id')->orderBy('position')->orderBy('id');
    }

    /** @return HasMany<ExamAssignment, $this> */
    public function assignments(): HasMany
    {
        return $this->hasMany(ExamAssignment::class, 'exam_id');
    }

    /** @return HasMany<ExamAttempt, $this> */
    public function attempts(): HasMany
    {
        return $this->hasMany(ExamAttempt::class, 'exam_id');
    }
}
