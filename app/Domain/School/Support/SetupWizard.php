<?php

namespace App\Domain\School\Support;

use App\Domain\Academics\Models\AcademicSession;
use App\Domain\Academics\Models\SchoolClass;
use App\Domain\Academics\Models\Subject;
use App\Domain\Academics\Models\Term;
use App\Domain\School\Models\SchoolProfile;
use App\Domain\School\Models\StaffProfile;
use App\Domain\School\Models\Student;

/**
 * The guided school setup. Progress is worked out from the data itself (so it can
 * never drift), plus a list of optional steps the administrator chose to skip.
 */
final class SetupWizard
{
    public const STEPS = [
        'profile' => 'School profile',
        'academic' => 'Academic structure',
        'classes' => 'Classes and arms',
        'subjects' => 'Subjects',
        'staff' => 'Staff',
        'students' => 'Students',
        'review' => 'Review and finish',
    ];

    public const REQUIRED = ['profile', 'academic', 'classes', 'subjects'];

    public const OPTIONAL = ['staff', 'students'];

    public static function isStep(string $step): bool
    {
        return array_key_exists($step, self::STEPS);
    }

    public function isDone(string $step): bool
    {
        return match ($step) {
            'profile' => trim((string) SchoolProfile::current()?->name) !== '',
            'academic' => AcademicSession::active() !== null && Term::active() !== null,
            'classes' => SchoolClass::query()->where('status', 'active')->exists(),
            'subjects' => Subject::query()->exists(),
            'staff' => StaffProfile::query()->exists(),
            'students' => Student::query()->exists(),
            'review' => SchoolProfile::current()?->isSetupComplete() ?? false,
            default => false,
        };
    }

    /** @return array<string, 'done'|'skipped'|'todo'> */
    public function statuses(): array
    {
        $skipped = SchoolProfile::current()?->setup_state['skipped'] ?? [];
        $statuses = [];

        foreach (array_keys(self::STEPS) as $step) {
            $statuses[$step] = $this->isDone($step) ? 'done' : (in_array($step, $skipped, true) ? 'skipped' : 'todo');
        }

        return $statuses;
    }

    public function requiredComplete(): bool
    {
        foreach (self::REQUIRED as $step) {
            if (! $this->isDone($step)) {
                return false;
            }
        }

        return true;
    }

    public function isComplete(): bool
    {
        return SchoolProfile::current()?->isSetupComplete() ?? false;
    }

    /** The first step that still needs attention. */
    public function nextStep(): string
    {
        foreach ($this->statuses() as $step => $status) {
            if ($step !== 'review' && $status === 'todo') {
                return $step;
            }
        }

        return 'review';
    }

    public function skip(string $step): void
    {
        abort_unless(in_array($step, self::OPTIONAL, true), 404);

        $profile = SchoolProfile::currentOrNew();
        $state = $profile->setup_state ?? [];
        $state['skipped'] = array_values(array_unique(array_merge($state['skipped'] ?? [], [$step])));
        $profile->setup_state = $state;
        $profile->save();
    }

    public function finish(): void
    {
        $profile = SchoolProfile::currentOrNew();
        $profile->setup_completed_at = now();
        $profile->save();
    }
}
