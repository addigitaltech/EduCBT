<?php

namespace App\Domain\Academics\Actions;

use App\Domain\Academics\AcademicPresets;
use App\Domain\Academics\Models\EducationLevel;
use App\Domain\Academics\Models\SchoolClass;
use App\Domain\Identity\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** Creates the classes of a chosen structure that do not exist yet. Safe to apply twice. */
final class ApplyClassPreset
{
    public function __construct(private ManageClasses $classes) {}

    /** @return int number of classes added */
    public function handle(string $preset, User $actor): int
    {
        $structure = AcademicPresets::classStructures()[$preset] ?? null;

        if ($structure === null) {
            throw ValidationException::withMessages(['preset' => 'Choose one of the listed class structures.']);
        }

        return DB::transaction(function () use ($structure, $actor): int {
            $added = 0;

            foreach ($structure['levels'] as $levelName => $classNames) {
                $level = EducationLevel::query()->whereRaw('lower(name) = ?', [mb_strtolower($levelName)])->first()
                    ?? $this->classes->createLevel($levelName, $actor);

                foreach ($classNames as $className) {
                    if (SchoolClass::query()->whereRaw('lower(name) = ?', [mb_strtolower($className)])->exists()) {
                        continue;
                    }

                    $this->classes->saveClass(null, ['name' => $className, 'education_level_id' => $level->id], $actor);
                    $added++;
                }
            }

            return $added;
        });
    }
}
