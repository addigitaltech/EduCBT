<?php

namespace App\Domain\Academics\Models;

use App\Support\Concerns\HasUuid;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

class Subject extends Model
{
    use HasUuid;

    protected $table = 'subjects';

    protected $fillable = ['uuid', 'name', 'code', 'status', 'central_uuid'];

    public function isActive(): bool
    {
        return $this->status === 'active';
    }

    /** @return BelongsToMany<SchoolClass, $this> */
    public function classes(): BelongsToMany
    {
        return $this->belongsToMany(SchoolClass::class, 'class_subjects', 'subject_id', 'class_id')->withPivot('is_compulsory');
    }
}
