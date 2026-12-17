<?php

namespace App\Domain\Academics\Models;

use App\Support\Concerns\HasUuid;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Term extends Model
{
    use HasUuid;

    public const UPCOMING = 'upcoming';

    public const ACTIVE = 'active';

    public const CLOSED = 'closed';

    protected $table = 'terms';

    protected $fillable = ['uuid', 'session_id', 'name', 'sequence', 'starts_on', 'ends_on', 'status', 'active_flag'];

    protected function casts(): array
    {
        return ['starts_on' => 'date', 'ends_on' => 'date'];
    }

    /** @return BelongsTo<AcademicSession, $this> */
    public function session(): BelongsTo
    {
        return $this->belongsTo(AcademicSession::class, 'session_id');
    }

    public static function active(): ?self
    {
        return static::query()->where('active_flag', 1)->first();
    }

    public function isActive(): bool
    {
        return $this->status === self::ACTIVE;
    }
}
