<?php

namespace App\Http\Requests\Central;

use App\Http\Requests\School\SubjectRequest as BaseSubjectRequest;

/** Same rules as a school's subject form; central staff need "taxonomy.manage". */
class SubjectRequest extends BaseSubjectRequest
{
    protected function permission(): string
    {
        return 'taxonomy.manage';
    }
}
