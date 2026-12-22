<?php

namespace App\Domain\QuestionBank\Models;

use App\Support\Concerns\ProfileTable;
use Illuminate\Database\Eloquent\Model;

/** Server-only. Shown to students only through practice and permitted post-exam feedback. */
class QuestionExplanation extends Model
{
    use GuardsFrozenVersion;
    use ProfileTable;

    public $timestamps = false;

    protected string $baseTable = 'question_explanations';

    protected $fillable = ['version_id', 'explanation', 'marking_guide', 'content_format'];
}
