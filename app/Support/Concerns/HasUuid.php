<?php

namespace App\Support\Concerns;

use Illuminate\Support\Str;

/**
 * Gives a model a public uuid (set once, when created) and uses it in web
 * addresses instead of the numeric id.
 */
trait HasUuid
{
    protected static function bootHasUuid(): void
    {
        static::creating(function ($model): void {
            $model->uuid ??= (string) Str::uuid();
        });
    }

    public function getRouteKeyName(): string
    {
        return 'uuid';
    }
}
