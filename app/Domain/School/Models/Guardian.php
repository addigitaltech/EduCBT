<?php

namespace App\Domain\School\Models;

use App\Support\Concerns\HasUuid;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

class Guardian extends Model
{
    use HasUuid;

    protected $table = 'guardians';

    protected $fillable = ['uuid', 'user_id', 'full_name', 'phone', 'email'];

    /** @return BelongsToMany<Student, $this> */
    public function students(): BelongsToMany
    {
        return $this->belongsToMany(Student::class, 'student_guardian')->withPivot(['relationship', 'is_primary', 'can_view_results']);
    }
}
