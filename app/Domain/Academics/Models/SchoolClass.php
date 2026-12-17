<?php

namespace App\Domain\Academics\Models;

use App\Support\Concerns\HasUuid;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** A class of students, for example "JSS 1". Table: classes. */
class SchoolClass extends Model
{
    use HasUuid;

    protected $table = 'classes';

    protected $fillable = ['uuid', 'name', 'education_level_id', 'sort_order', 'status'];

    /** @return BelongsTo<EducationLevel, $this> */
    public function level(): BelongsTo
    {
        return $this->belongsTo(EducationLevel::class, 'education_level_id');
    }

    /** @return HasMany<ClassArm, $this> */
    public function arms(): HasMany
    {
        return $this->hasMany(ClassArm::class, 'class_id')->orderBy('name');
    }

    /** @return BelongsToMany<Subject, $this> */
    public function subjects(): BelongsToMany
    {
        return $this->belongsToMany(Subject::class, 'class_subjects', 'class_id', 'subject_id')->withPivot('is_compulsory');
    }

    public function isActive(): bool
    {
        return $this->status === 'active';
    }
}
