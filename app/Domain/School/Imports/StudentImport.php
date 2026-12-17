<?php

namespace App\Domain\School\Imports;

use App\Domain\Academics\Models\AcademicSession;
use App\Domain\Academics\Models\ClassArm;
use App\Domain\Academics\Models\SchoolClass;
use App\Domain\Identity\Models\User;
use App\Domain\School\Actions\ManageEnrollments;
use App\Domain\School\Actions\ManageGuardians;
use App\Domain\School\Actions\ManageStudents;
use Carbon\Carbon;
use Illuminate\Support\Str;

final class StudentImport implements ImportDefinition
{
    public function __construct(
        private ManageStudents $students,
        private ManageEnrollments $enrollments,
        private ManageGuardians $guardians,
    ) {}

    public function kind(): string
    {
        return 'students';
    }

    public function label(): string
    {
        return 'Students';
    }

    public function permission(): string
    {
        return 'students.import';
    }

    public function columns(): array
    {
        return [
            'admission_no' => ['label' => 'Admission number', 'required' => true, 'aliases' => ['admission number', 'admission no', 'admission_no', 'admission', 'reg no', 'registration number', 'student id'], 'example' => 'GFC/2026/001'],
            'first_name' => ['label' => 'First name', 'required' => true, 'aliases' => ['first name', 'first_name', 'firstname', 'given name'], 'example' => 'Amina'],
            'last_name' => ['label' => 'Last name', 'required' => true, 'aliases' => ['last name', 'last_name', 'lastname', 'surname', 'family name'], 'example' => 'Bello'],
            'other_names' => ['label' => 'Other names', 'required' => false, 'aliases' => ['other names', 'other_names', 'middle name', 'middle names'], 'example' => 'Zainab'],
            'gender' => ['label' => 'Gender', 'required' => false, 'aliases' => ['gender', 'sex'], 'example' => 'Female'],
            'date_of_birth' => ['label' => 'Date of birth', 'required' => false, 'aliases' => ['date of birth', 'date_of_birth', 'dob', 'birth date', 'birthday'], 'example' => '2012-05-14'],
            'class' => ['label' => 'Class', 'required' => false, 'aliases' => ['class', 'class name', 'grade'], 'example' => 'JSS 1'],
            'arm' => ['label' => 'Arm', 'required' => false, 'aliases' => ['arm', 'class arm', 'division'], 'example' => 'A'],
            'guardian_name' => ['label' => 'Guardian name', 'required' => false, 'aliases' => ['guardian name', 'guardian_name', 'parent name', 'parent', 'guardian'], 'example' => 'Mrs Bello'],
            'guardian_phone' => ['label' => 'Guardian phone', 'required' => false, 'aliases' => ['guardian phone', 'guardian_phone', 'parent phone', 'phone'], 'example' => '08012345678'],
            'guardian_email' => ['label' => 'Guardian email', 'required' => false, 'aliases' => ['guardian email', 'guardian_email', 'parent email', 'email'], 'example' => 'parent@example.test'],
            'guardian_relationship' => ['label' => 'Relationship', 'required' => false, 'aliases' => ['relationship', 'guardian relationship'], 'example' => 'Mother'],
        ];
    }

    public function validate(array $row, array $seen): array
    {
        $errors = [];
        $duplicate = false;

        $admission = trim($row['admission_no'] ?? '');
        $key = null;

        if ($admission === '') {
            $errors[] = 'Admission number is required.';
        } elseif (mb_strlen($admission) > 40 || ! preg_match('/^[A-Za-z0-9._@\/-]+$/', $admission)) {
            $errors[] = 'Admission number may only use letters, numbers and . _ @ / - (up to 40 characters).';
        } else {
            $key = Str::lower($admission);

            if (isset($seen[$key])) {
                $errors[] = 'This admission number appears more than once in the file.';
            } elseif (User::query()->where('login_id', $key)->exists()) {
                $duplicate = true;
            }
        }

        foreach (['first_name' => 'First name', 'last_name' => 'Last name'] as $field => $label) {
            if (trim($row[$field] ?? '') === '') {
                $errors[] = "{$label} is required.";
            } elseif (mb_strlen($row[$field]) > 80) {
                $errors[] = "{$label} is too long.";
            }
        }

        $normalised = $row;

        if (($row['gender'] ?? '') !== '') {
            $gender = $this->gender($row['gender']);
            if ($gender === null) {
                $errors[] = 'Gender must be male, female or other.';
            } else {
                $normalised['gender'] = $gender;
            }
        }

        if (($row['date_of_birth'] ?? '') !== '') {
            $date = $this->date($row['date_of_birth']);
            if ($date === null || $date->isFuture()) {
                $errors[] = 'Date of birth is not a valid past date (use year-month-day, for example 2012-05-14).';
            } else {
                $normalised['date_of_birth'] = $date->toDateString();
            }
        }

        if (($row['class'] ?? '') !== '') {
            [$class, $arm, $problem] = $this->resolveClass($row['class'], $row['arm'] ?? '');
            if ($problem !== null) {
                $errors[] = $problem;
            } elseif (AcademicSession::active() === null) {
                $errors[] = 'There is no current session, so the student cannot be placed in a class yet.';
            } else {
                $normalised['class'] = $class->name;
                $normalised['arm'] = $arm->name;
            }
        } elseif (($row['arm'] ?? '') !== '') {
            $errors[] = 'An arm was given without a class.';
        }

        if (($row['guardian_email'] ?? '') !== '' && ! filter_var($row['guardian_email'], FILTER_VALIDATE_EMAIL)) {
            $errors[] = 'Guardian email is not a valid email address.';
        }

        if (($row['guardian_name'] ?? '') === '' && (($row['guardian_phone'] ?? '') !== '' || ($row['guardian_email'] ?? '') !== '')) {
            $errors[] = 'Guardian name is needed when a guardian phone or email is given.';
        }

        return ['errors' => $errors, 'duplicate' => $duplicate && $errors === [], 'row' => $normalised, 'key' => $key];
    }

    public function commit(array $row, User $actor): string
    {
        $student = $this->students->create($row, $actor);

        if (($row['guardian_name'] ?? '') !== '') {
            $this->guardians->add($student, [
                'full_name' => $row['guardian_name'],
                'phone' => $row['guardian_phone'] ?? null,
                'email' => ($row['guardian_email'] ?? '') !== '' ? $row['guardian_email'] : null,
                'relationship' => ($row['guardian_relationship'] ?? '') !== '' ? $row['guardian_relationship'] : null,
                'is_primary' => true,
            ], $actor);
        }

        if (($row['class'] ?? '') !== '') {
            [, $arm] = $this->resolveClass($row['class'], $row['arm'] ?? '');
            $this->enrollments->enrol($student, $arm, $actor);
        }

        return $student->uuid;
    }

    /** @return array{0: SchoolClass|null, 1: ClassArm|null, 2: string|null} */
    private function resolveClass(string $className, string $armName): array
    {
        $class = SchoolClass::query()->where('status', 'active')->whereRaw('lower(name) = ?', [mb_strtolower(trim($className))])->first();

        if ($class === null) {
            return [null, null, "Class \"{$className}\" does not exist. Create it in Academics first."];
        }

        $arms = $class->arms()->where('status', 'active')->get();

        if (trim($armName) === '') {
            if ($arms->count() === 1) {
                return [$class, $arms->first(), null];
            }

            return [$class, null, "Class \"{$class->name}\" has several arms, so the arm is required."];
        }

        $arm = $arms->first(fn (ClassArm $a) => mb_strtolower($a->name) === mb_strtolower(trim($armName)));

        return $arm === null
            ? [$class, null, "Arm \"{$armName}\" does not exist in {$class->name}."]
            : [$class, $arm, null];
    }

    private function gender(string $value): ?string
    {
        return match (mb_strtolower(trim($value))) {
            'm', 'male', 'boy' => 'male',
            'f', 'female', 'girl' => 'female',
            'o', 'other' => 'other',
            default => null,
        };
    }

    private function date(string $value): ?Carbon
    {
        foreach (['Y-m-d', 'd/m/Y', 'd-m-Y', 'd.m.Y'] as $format) {
            $date = Carbon::createFromFormat('!'.$format, trim($value));

            if ($date !== false && $date->format($format) === trim($value)) {
                return $date;
            }
        }

        return null;
    }
}
