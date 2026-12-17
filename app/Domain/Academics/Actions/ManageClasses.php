<?php

namespace App\Domain\Academics\Actions;

use App\Domain\Academics\Models\ClassArm;
use App\Domain\Academics\Models\EducationLevel;
use App\Domain\Academics\Models\SchoolClass;
use App\Domain\Academics\Models\Subject;
use App\Domain\Audit\AuditLogger;
use App\Domain\Identity\Models\User;
use App\Domain\School\Models\StudentEnrollment;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** Classes, arms, education levels and which subjects each class takes. */
final class ManageClasses
{
    public const DEFAULT_ARM = 'A';

    public function __construct(private AuditLogger $audit) {}

    public function createLevel(string $name, User $actor): EducationLevel
    {
        $level = EducationLevel::query()->create([
            'name' => $name,
            'sort_order' => ((int) EducationLevel::query()->max('sort_order')) + 1,
        ]);

        $this->audit->record('level.created', 'education_level', $level->uuid, null, ['name' => $name], $actor);

        return $level;
    }

    /** @param array{name: string, education_level_id?: int|string|null} $data */
    public function saveClass(?SchoolClass $class, array $data, User $actor): SchoolClass
    {
        return DB::transaction(function () use ($class, $data, $actor): SchoolClass {
            $before = $class?->only(['name', 'education_level_id']);
            $creating = $class === null;

            $class ??= new SchoolClass([
                'sort_order' => ((int) SchoolClass::query()->max('sort_order')) + 1,
                'status' => 'active',
            ]);
            $class->fill([
                'name' => $data['name'],
                'education_level_id' => $data['education_level_id'] ?? null,
            ])->save();

            if ($creating) {
                // Every class has at least one arm; a school with a single group keeps just this one.
                ClassArm::query()->create(['class_id' => $class->id, 'name' => self::DEFAULT_ARM]);
            }

            $this->audit->record(
                $creating ? 'class.created' : 'class.updated',
                'class',
                $class->uuid,
                $before,
                ['name' => $class->name, 'education_level_id' => $class->education_level_id],
                $actor,
            );

            return $class;
        });
    }

    public function setClassStatus(SchoolClass $class, string $status, User $actor): void
    {
        if ($status === 'archived' && StudentEnrollment::query()->where('class_id', $class->id)->where('status', StudentEnrollment::CURRENT)->exists()) {
            throw ValidationException::withMessages(['class' => 'This class still has students enrolled. Move them first.']);
        }

        $class->forceFill(['status' => $status])->save();
        $this->audit->record('class.status_changed', 'class', $class->uuid, null, ['status' => $status], $actor);
    }

    public function addArm(SchoolClass $class, string $name, User $actor): ClassArm
    {
        if ($class->arms()->where('name', $name)->exists()) {
            throw ValidationException::withMessages(['name' => 'This class already has an arm with that name.']);
        }

        $arm = ClassArm::query()->create(['class_id' => $class->id, 'name' => $name]);
        $this->audit->record('arm.created', 'class_arm', $arm->uuid, null, ['class' => $class->name, 'name' => $name], $actor);

        return $arm;
    }

    public function renameArm(ClassArm $arm, string $name, User $actor): void
    {
        if (ClassArm::query()->where('class_id', $arm->class_id)->where('name', $name)->where('id', '!=', $arm->id)->exists()) {
            throw ValidationException::withMessages(['name' => 'This class already has an arm with that name.']);
        }

        $before = $arm->name;
        $arm->forceFill(['name' => $name])->save();
        $this->audit->record('arm.updated', 'class_arm', $arm->uuid, ['name' => $before], ['name' => $name], $actor);
    }

    public function removeArm(ClassArm $arm, User $actor): void
    {
        if (StudentEnrollment::query()->where('arm_id', $arm->id)->exists()) {
            throw ValidationException::withMessages(['arm' => 'Students have been enrolled in this arm, so it cannot be deleted. Its history is kept.']);
        }

        if (ClassArm::query()->where('class_id', $arm->class_id)->count() <= 1) {
            throw ValidationException::withMessages(['arm' => 'A class needs at least one arm.']);
        }

        $this->audit->record('arm.deleted', 'class_arm', $arm->uuid, ['name' => $arm->name], null, $actor);
        $arm->delete();
    }

    /**
     * @param  list<int|string>  $subjectIds  subjects this class takes
     * @param  list<int|string>  $compulsoryIds  those of them that are compulsory
     */
    public function syncSubjects(SchoolClass $class, array $subjectIds, array $compulsoryIds, User $actor): void
    {
        $subjectIds = array_values(array_unique(array_map('intval', $subjectIds)));
        $compulsory = array_map('intval', $compulsoryIds);

        $valid = Subject::query()->whereIn('id', $subjectIds)->pluck('id')->all();

        if (count($valid) !== count($subjectIds)) {
            throw ValidationException::withMessages(['subjects' => 'One or more subjects are not valid.']);
        }

        $sync = [];
        foreach ($subjectIds as $id) {
            $sync[$id] = ['is_compulsory' => in_array($id, $compulsory, true)];
        }

        $before = $class->subjects()->pluck('subjects.name')->sort()->values()->all();
        $class->subjects()->sync($sync);
        $after = $class->subjects()->pluck('subjects.name')->sort()->values()->all();

        if ($before !== $after) {
            $this->audit->record('class.subjects_changed', 'class', $class->uuid, ['subjects' => $before], ['subjects' => $after], $actor);
        }
    }
}
