<?php

namespace App\Domain\School\Models;

use App\Support\Concerns\HasUuid;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ImportBatch extends Model
{
    use HasUuid;

    public const UPLOADED = 'uploaded';

    public const VALIDATED = 'validated';

    public const COMMITTED = 'committed';

    public const FAILED = 'failed';

    public const CANCELLED = 'cancelled';

    public const ALL_OR_NOTHING = 'all_or_nothing';

    public const VALID_ONLY = 'valid_only';

    protected $table = 'import_batches';

    protected $fillable = [
        'uuid', 'kind', 'file_name', 'stored_path', 'status', 'commit_mode', 'mapping_json',
        'total_rows', 'valid_rows', 'error_rows', 'duplicate_rows', 'committed_rows',
        'failure_reason', 'created_by', 'committed_at',
    ];

    protected function casts(): array
    {
        return ['mapping_json' => 'array', 'committed_at' => 'datetime'];
    }

    /** @return HasMany<ImportRow, $this> */
    public function rows(): HasMany
    {
        return $this->hasMany(ImportRow::class, 'batch_id')->orderBy('row_number');
    }
}
