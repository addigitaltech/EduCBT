<?php

namespace App\Domain\QuestionBank\Models;

use App\Support\Concerns\HasUuid;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class QuestionMedia extends Model
{
    use HasUuid;

    protected $table = 'question_media';

    protected $fillable = ['uuid', 'version_id', 'slot', 'disk', 'path', 'original_name', 'mime', 'size', 'sha256', 'alt_text'];

    /** @return BelongsTo<QuestionVersion, $this> */
    public function version(): BelongsTo
    {
        return $this->belongsTo(QuestionVersion::class, 'version_id');
    }
}
