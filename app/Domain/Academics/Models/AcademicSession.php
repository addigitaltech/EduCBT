<?php

namespace App\Domain\Academics\Models;

use App\Support\Concerns\HasUuid;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class AcademicSession extends Model
{
    use HasUuid;

    public const DRAFT = 'draft';

    public const ACTIVE = 'active';

    public const CLOSED = 'closed';

    protected $table = 'academic_sessions';

    protected $fillable = ['uuid', 'name', 'starts_on', 'ends_on', 'status', 'active_flag'];

    protected function casts(): array
    {
        return ['starts_on' => 'date', 'ends_on' => 'date'];
    }

    /** @return HasMany<Term, $this> */
    public function terms(): HasMany
    {
        return $this->hasMany(Term::class, 'session_id')->orderBy('sequence');
    }

    public static function active(): ?self
    {
        return static::query()->where('active_flag', 1)->first();
    }

    /** @param Builder<AcademicSession> $query */
    public function scopeNewestFirst(Builder $query): void
    {
        $query->orderByDesc('starts_on');
    }

    public function isActive(): bool
    {
        return $this->status === self::ACTIVE;
    }

    public function isClosed(): bool
    {
        return $this->status === self::CLOSED;
    }
}
