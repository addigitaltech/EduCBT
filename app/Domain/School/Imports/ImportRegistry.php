<?php

namespace App\Domain\School\Imports;

final class ImportRegistry
{
    /** @return array<string, class-string<ImportDefinition>> */
    public static function all(): array
    {
        return [
            'students' => StudentImport::class,
            'staff' => StaffImport::class,
            'questions' => QuestionImport::class,
        ];
    }

    public static function make(string $kind): ImportDefinition
    {
        $class = self::all()[$kind] ?? null;

        abort_if($class === null, 404);

        return app($class);
    }
}
