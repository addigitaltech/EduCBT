<?php

namespace App\Domain\School\Models;

use App\Domain\Identity\Models\User;
use App\Support\Concerns\HasUuid;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class StaffProfile extends Model
{
    use HasUuid;

    protected $table = 'staff_profiles';

    protected $fillable = ['uuid', 'user_id', 'staff_no', 'phone', 'gender', 'employment_status'];

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return HasMany<TeachingAssignment, $this> */
    public function assignments(): HasMany
    {
        return $this->hasMany(TeachingAssignment::class, 'staff_id');
    }

    /** The profile for a staff user, created empty the first time it is needed. */
    public static function forUser(User $user): self
    {
        return static::query()->firstOrCreate(['user_id' => $user->getKey()], ['employment_status' => 'active']);
    }
}
