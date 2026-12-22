<?php

namespace App\Domain\QuestionBank\Models;

use App\Support\Concerns\HasUuid;
use App\Support\Concerns\ProfileTable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class QuestionMedia extends Model
{
    use GuardsFrozenVersion;
    use HasUuid;
    use ProfileTable;

    protected string $baseTable = 'question_media';

    protected $fillable = ['uuid', 'version_id', 'option_id', 'role', 'kind', 'path', 'mime_type', 'size_bytes', 'sha256', 'alt_text', 'position'];

    /** @return BelongsTo<QuestionVersion, $this> */
    public function version(): BelongsTo
    {
        return $this->belongsTo(QuestionVersion::class, 'version_id');
    }
}
