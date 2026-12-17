<?php

namespace App\Domain\School\Models;

use Illuminate\Database\Eloquent\Model;

/** The single row describing this school (id = 1). */
class SchoolProfile extends Model
{
    public const ROW_ID = 1;

    public $incrementing = false;

    protected $table = 'school_profile';

    protected $primaryKey = 'id';

    protected $keyType = 'int';

    protected $fillable = ['id', 'name', 'short_name', 'address', 'phone', 'email', 'logo_path', 'time_zone', 'setup_state', 'setup_completed_at'];

    protected function casts(): array
    {
        return ['setup_state' => 'array', 'setup_completed_at' => 'datetime'];
    }

    public static function current(): ?self
    {
        return static::query()->find(self::ROW_ID);
    }

    public static function currentOrNew(): self
    {
        return static::current() ?? new self(['id' => self::ROW_ID, 'name' => '', 'time_zone' => 'Africa/Lagos']);
    }

    public function isSetupComplete(): bool
    {
        return $this->setup_completed_at !== null;
    }
}
