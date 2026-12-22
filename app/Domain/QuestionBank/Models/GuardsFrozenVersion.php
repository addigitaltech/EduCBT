<?php

namespace App\Domain\QuestionBank\Models;

use App\Domain\QuestionBank\Support\QuestionRuleViolation;

/**
 * Options, answers, explanations and media belong to one version. Once that version has been
 * submitted they can no longer be added, changed or removed.
 */
trait GuardsFrozenVersion
{
    protected static function bootGuardsFrozenVersion(): void
    {
        foreach (['creating', 'updating', 'deleting'] as $event) {
            static::$event(function ($model): void {
                $version = QuestionVersion::query()->find($model->version_id);

                if ($version !== null && $version->status !== QuestionVersion::DRAFT) {
                    throw new QuestionRuleViolation('Only a draft version can be changed. Create a new version instead.');
                }
            });
        }
    }
}
