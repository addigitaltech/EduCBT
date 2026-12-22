<?php

namespace App\Support\Concerns;

use App\Support\Profile\Profile;

/**
 * The question bank is defined once and stored under two table names: the central platform
 * uses "questions", a school uses "local_questions" (and so on). Set $baseTable on the model.
 */
trait ProfileTable
{
    public function getTable(): string
    {
        return (Profile::current()->isSchool() ? 'local_' : '').$this->baseTable;
    }
}
