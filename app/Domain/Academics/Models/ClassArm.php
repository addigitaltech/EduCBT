<?php

namespace App\Domain\Academics\Models;

use App\Support\Concerns\HasUuid;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ClassArm extends Model
{
    use HasUuid;

    protected $table = 'class_arms';

    protected $fillable = ['uuid', 'class_id', 'name', 'status'];

    /** @return BelongsTo<SchoolClass, $this> */
    public function schoolClass(): BelongsTo
    {
        return $this->belongsTo(SchoolClass::class, 'class_id');
    }

    public function isActive(): bool
    {
        return $this->status === 'active';
    }
}
