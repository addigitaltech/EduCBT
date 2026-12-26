<?php

namespace App\Domain\Exams\Models;

use App\Support\Concerns\HasUuid;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ExamBlueprint extends Model
{
    use HasUuid;

    protected $table = 'exam_blueprints';

    protected $fillable = ['uuid', 'exam_id', 'total_questions', 'notes'];

    /** @return HasMany<ExamBlueprintTopic, $this> */
    public function topics(): HasMany
    {
        return $this->hasMany(ExamBlueprintTopic::class, 'blueprint_id');
    }

    /** @return HasMany<ExamBlueprintDifficulty, $this> */
    public function difficulties(): HasMany
    {
        return $this->hasMany(ExamBlueprintDifficulty::class, 'blueprint_id');
    }
}
