<?php

namespace App\Domain\QuestionBank\Models;

use App\Support\Concerns\ProfileTable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A candidate-facing option. There is deliberately no is_correct column. Letters are computed at display time. */
class QuestionOption extends Model
{
    use GuardsFrozenVersion;
    use ProfileTable;

    public $timestamps = false;

    protected string $baseTable = 'question_options';

    protected $fillable = ['uuid', 'version_id', 'position', 'content', 'content_format'];

    public function letter(): string
    {
        return chr(64 + (int) $this->position);
    }

    /** @return BelongsTo<QuestionVersion, $this> */
    public function version(): BelongsTo
    {
        return $this->belongsTo(QuestionVersion::class, 'version_id');
    }
}
