<?php

namespace App\Http\Requests\Central;

use App\Http\Requests\School\LevelRequest as BaseLevelRequest;

class LevelRequest extends BaseLevelRequest
{
    protected function permission(): string
    {
        return 'taxonomy.manage';
    }
}
