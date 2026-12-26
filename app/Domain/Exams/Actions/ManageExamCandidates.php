<?php

namespace App\Domain\Exams\Actions;

use App\Domain\Audit\AuditLogger;
use App\Domain\Exams\Models\ExamAssignment;
use App\Domain\Exams\Models\Examination;
use App\Domain\Exams\Support\ExamRuleViolation;
use App\Domain\Identity\Models\User;
use App\Domain\School\Models\Student;
use App\Domain\School\Models\StudentEnrollment;
use Illuminate\Support\Collection;

/** Step 3 of the exam setup: who sits the exam. Assignments are created when the exam is published. */
final class ManageExamCandidates
{
    public function __construct(private AuditLogger $audit) {}

    /**
     * Saves who is chosen. Either whole class (optionally only some arms) or named students.
     *
     * @param  array{mode: string, arm_ids?: list<int|string>, student_ids?: list<int|string>}  $data
     */
    public function saveSelection(Examination $exam, array $data, User $actor): void
    {
        if (! $exam->isDraft()) {
            throw new ExamRuleViolation('Only a draft examination can be changed.');
        }

        $mode = (string) ($data['mode'] ?? '');

        if ($mode === 'class_arm') {
            $selection = ['mode' => 'class_arm', 'arm_ids' => array_values(array_map('intval', (array) ($data['arm_ids'] ?? [])))];
        } elseif ($mode === 'individual') {
            $ids = array_values(array_unique(array_map('intval', (array) ($data['student_ids'] ?? []))));

            if ($ids === []) {
                throw new ExamRuleViolation('Choose at least one student.');
            }

            $selection = ['mode' => 'individual', 'student_ids' => $ids];
        } else {
            throw new ExamRuleViolation('Choose the whole class or named students.');
        }

        $exam->forceFill(['assignment_selection' => $selection])->save();
        $this->audit->record('exam.candidates_selected', 'examination', $exam->uuid, null, ['mode' => $mode, 'count' => $this->resolve($exam)->count()], $actor);
    }

    /** The students the saved selection resolves to today, each with their current enrolment. @return Collection<int, StudentEnrollment> keyed by student id */
    public function resolve(Examination $exam): Collection
    {
        $selection = $exam->assignment_selection ?? [];

        $query = StudentEnrollment::query()->with('student')
            ->where('status', StudentEnrollment::CURRENT)
            ->whereHas('student', fn ($q) => $q->where('status', Student::ACTIVE));

        if (($selection['mode'] ?? null) === 'class_arm') {
            $query->where('class_id', $exam->class_id)->where('session_id', $exam->session_id)
                ->when(($selection['arm_ids'] ?? []) !== [], fn ($q) => $q->whereIn('arm_id', $selection['arm_ids']));
        } elseif (($selection['mode'] ?? null) === 'individual') {
            $query->whereIn('student_id', $selection['student_ids'] ?? []);
        } else {
            return collect();
        }

        return $query->get()->keyBy('student_id');
    }

    /** Creates the assignments when the exam is published. @return int how many */
    public function materialise(Examination $exam): int
    {
        $count = 0;

        foreach ($this->resolve($exam) as $studentId => $enrolment) {
            ExamAssignment::query()->firstOrCreate(
                ['exam_id' => $exam->id, 'student_id' => $studentId],
                ['enrolment_id' => $enrolment->id, 'source' => ($exam->assignment_selection['mode'] ?? '') === 'individual' ? 'individual' : 'class_arm', 'status' => 'assigned'],
            );
            $count++;
        }

        return $count;
    }
}
