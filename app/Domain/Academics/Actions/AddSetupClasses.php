<?php

namespace App\Domain\Academics\Actions;

use App\Domain\Academics\Models\SchoolClass;
use App\Domain\Identity\Models\User;
use Illuminate\Support\Facades\DB;

/** Setup wizard: adds classes from a preset and/or typed names, using the arm names the school chose. */
final class AddSetupClasses
{
    public function __construct(private ApplyClassPreset $preset, private ManageClasses $classes) {}

    /**
     * @param  array<string, mixed>  $data  preset, class_names
     * @param  list<string>  $armNames
     * @return int how many classes were added
     */
    public function handle(array $data, array $armNames, User $actor): int
    {
        $added = 0;

        DB::transaction(function () use ($data, $armNames, $actor, &$added): void {
            $before = SchoolClass::query()->pluck('id')->all();

            if (($data['preset'] ?? '') !== '') {
                $added += $this->preset->handle($data['preset'], $actor);
            }

            $names = collect(preg_split('/\n+/', (string) ($data['class_names'] ?? '')) ?: [])->map(fn ($n) => trim($n))->filter();
            foreach ($names as $name) {
                if (! SchoolClass::query()->whereRaw('lower(name) = ?', [mb_strtolower($name)])->exists()) {
                    $this->classes->saveClass(null, ['name' => $name], $actor);
                    $added++;
                }
            }

            // Use the arm names the school chose for the classes created just now.
            if ($armNames !== []) {
                foreach (SchoolClass::query()->whereNotIn('id', $before)->get() as $class) {
                    foreach ($armNames as $armName) {
                        if (! $class->arms()->where('name', $armName)->exists()) {
                            $this->classes->addArm($class, $armName, $actor);
                        }
                    }

                    $default = $class->arms()->where('name', ManageClasses::DEFAULT_ARM)->first();
                    if ($default !== null && ! in_array(ManageClasses::DEFAULT_ARM, $armNames, true)) {
                        $this->classes->removeArm($default, $actor);
                    }
                }
            }
        });

        return $added;
    }
}
