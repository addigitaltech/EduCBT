<?php

namespace App\Domain\Academics\Models;

use App\Support\Concerns\HasUuid;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class EducationLevel extends Model
{
    use HasUuid;

    protected $table = 'education_levels';

    protected $fillable = ['uuid', 'name', 'sort_order', 'status'];

    /** @return HasMany<SchoolClass, $this> */
    public function classes(): HasMany
    {
        return $this->hasMany(SchoolClass::class, 'education_level_id');
    }
}
