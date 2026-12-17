<?php

namespace App\Domain\School\Models;

use Illuminate\Database\Eloquent\Model;

/** History of sign-in details being issued or reset. Never holds the secret itself. */
class StudentCredential extends Model
{
    public const UPDATED_AT = null;

    protected $table = 'student_credentials';

    protected $fillable = ['student_id', 'action', 'performed_by', 'must_change'];

    protected function casts(): array
    {
        return ['must_change' => 'boolean'];
    }
}
