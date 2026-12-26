<?php

namespace App\Domain\Exams\Models;

use Illuminate\Database\Eloquent\Model;

class ExamBlueprintDifficulty extends Model
{
    public $timestamps = false;

    protected $table = 'exam_blueprint_difficulties';

    protected $fillable = ['blueprint_id', 'difficulty', 'question_count'];
}
