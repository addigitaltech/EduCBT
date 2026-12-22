<?php

namespace App\Domain\QuestionBank\Models;

use App\Support\Concerns\HasUuid;
use Illuminate\Database\Eloquent\Model;

/** WAEC, NECO, JAMB, BECE, Internal ... data an administrator can add or archive. */
class ExaminationCategory extends Model
{
    use HasUuid;

    protected $table = 'examination_categories';

    protected $fillable = ['uuid', 'name', 'code', 'description', 'sort_order', 'status'];

    public function isActive(): bool
    {
        return $this->status === 'active';
    }
}
