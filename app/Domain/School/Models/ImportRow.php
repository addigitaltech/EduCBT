<?php

namespace App\Domain\School\Models;

use Illuminate\Database\Eloquent\Model;

class ImportRow extends Model
{
    public const VALID = 'valid';

    public const ERROR = 'error';

    public const DUPLICATE = 'duplicate';

    public const COMMITTED = 'committed';

    public const SKIPPED = 'skipped';

    protected $table = 'import_rows';

    protected $fillable = ['batch_id', 'row_number', 'raw_json', 'status', 'errors_json', 'entity_uuid'];

    protected function casts(): array
    {
        return ['raw_json' => 'array', 'errors_json' => 'array'];
    }
}
