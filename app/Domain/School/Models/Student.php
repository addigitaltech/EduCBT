<?php

namespace App\Domain\School\Models;

use App\Domain\Identity\Models\User;
use App\Support\Concerns\HasUuid;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class Student extends Model
{
    use HasUuid;

    public const ACTIVE = 'active';

    public const GRADUATED = 'graduated';

    public const WITHDRAWN = 'withdrawn';

    public const TRANSFERRED = 'transferred';

    public const DEACTIVATED = 'deactivated';

    public const STATUSES = [
        self::ACTIVE => 'Active',
        self::GRADUATED => 'Graduated',
        self::WITHDRAWN => 'Withdrawn',
        self::TRANSFERRED => 'Transferred',
        self::DEACTIVATED => 'Deactivated',
    ];

    protected $table = 'students';

    protected $fillable = [
        'uuid', 'user_id', 'admission_no', 'first_name', 'last_name', 'other_names',
        'date_of_birth', 'gender', 'photo_path', 'admitted_on', 'status',
    ];

    protected function casts(): array
    {
        return ['date_of_birth' => 'date', 'admitted_on' => 'date'];
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return HasMany<StudentEnrollment, $this> */
    public function enrollments(): HasMany
    {
        return $this->hasMany(StudentEnrollment::class)->orderByDesc('enrolled_on')->orderByDesc('id');
    }

    /** @return HasOne<StudentEnrollment, $this> */
    public function currentEnrollment(): HasOne
    {
        return $this->hasOne(StudentEnrollment::class)->where('status', StudentEnrollment::CURRENT)->latestOfMany('id');
    }

    /** @return BelongsToMany<Guardian, $this> */
    public function guardians(): BelongsToMany
    {
        return $this->belongsToMany(Guardian::class, 'student_guardian')->withPivot(['relationship', 'is_primary', 'can_view_results']);
    }

    /** @return HasMany<StudentCredential, $this> */
    public function credentialEvents(): HasMany
    {
        return $this->hasMany(StudentCredential::class)->orderByDesc('id');
    }

    public function fullName(): string
    {
        return trim($this->last_name.' '.$this->first_name.' '.$this->other_names);
    }

    public function statusLabel(): string
    {
        return self::STATUSES[$this->status] ?? ucfirst($this->status);
    }
}
