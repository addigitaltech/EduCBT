<?php

namespace App\Domain\Results;

use App\Domain\Results\Actions\ResultWorkflow;
use App\Domain\Identity\Models\User;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

final class ResultQueries
{
    public function __construct(private readonly ResultWorkflow $workflow) {}

    public function names(string $table): Collection
    {
        return DB::table($table)->pluck('name', 'id');
    }

    /** @param array<string, mixed> $data */
    public function addComponent(array $data): void
    {
        DB::table('assessment_components')->insert($data + ['created_at' => now(), 'updated_at' => now()]);
    }

    /** @param array<string, mixed> $data */
    public function openSheet(array $data): void
    {
        DB::table('score_sheets')->insertOrIgnore($data + ['created_at' => now(), 'updated_at' => now()]);
    }

    public function entries(int $sheetId): Collection
    {
        return DB::table('score_entries')->where('sheet_id', $sheetId)->get()->keyBy('enrolment_id');
    }

    /** @param array<int|string, array<string, mixed>> $rows */
    public function saveScores(int $sheetId, array $rows, ?int $submitBy): void
    {
        DB::transaction(function () use ($sheetId, $rows, $submitBy): void {
            $status = DB::table('score_sheets')->lockForUpdate()->find($sheetId)?->status;
            if (! in_array($status, ['draft', 'returned'], true)) {
                throw new \DomainException('This score sheet is locked.');
            }
            $this->workflow->audit('results.scores_saved', 'score_sheet', ['id' => $sheetId, 'scores' => $rows]);
            foreach ($rows as $enrolment => $row) {
                if ($row['status'] === 'entered' && ($row['score'] ?? null) === null) {
                    DB::table('score_entries')->where(['sheet_id' => $sheetId, 'enrolment_id' => $enrolment])->delete();

                    continue;
                }
                $this->workflow->saveScore($sheetId, (int) $enrolment, isset($row['score']) ? (float) $row['score'] : null, $row['status']);
            }
            if ($submitBy !== null) {
                $this->workflow->submit($sheetId, $submitBy);
            }
        });
    }

    /** Examinations for the same term, class and subject as the sheet. */
    /** True when the person teaches this subject only in particular arms of the class. */
    public function armLimited(object $sheet, User $user): bool
    {
        $arms = $this->arms($sheet, $user);

        return ! $user->can('results.review') && ! $arms->contains(null);
    }

    private function arms(object $sheet, User $user): Collection
    {
        return DB::table('teaching_assignments as t')->join('staff_profiles as p', 'p.id', '=', 't.staff_id')
            ->where(['p.user_id' => $user->id, 't.kind' => 'subject_teacher', 't.session_id' => $sheet->session_id, 't.class_id' => $sheet->class_id, 't.subject_id' => $sheet->subject_id])
            ->pluck('t.arm_id');
    }

    /** The students this person may score. */
    public function studentsFor(object $sheet, User $user): Collection
    {
        $students = $this->students($sheet);
        if (! $this->armLimited($sheet, $user)) {
            return $students;
        }
        $allowed = DB::table('student_enrollments')->whereIn('arm_id', $this->arms($sheet, $user)->all())->pluck('id')->flip();

        return $students->filter(fn (object $s): bool => $allowed->has($s->id))->values();
    }

    public function examsFor(object $sheet): Collection
    {
        return DB::table('examinations')
            ->where(['term_id' => $sheet->term_id, 'class_id' => $sheet->class_id, 'subject_id' => $sheet->subject_id])
            ->whereIn('status', ['published', 'ended'])->orderByDesc('id')->pluck('title', 'id');
    }

    /**
     * Copies each student's latest attempt, scaled to the component's maximum.
     * Students without a fully marked result are left untouched, never scored zero.
     *
     * @return array{imported: int, skipped: int}
     */
    public function importExam(object $sheet, int $examId, User $user): array
    {
        return DB::transaction(function () use ($sheet, $examId, $user): array {
            $latest = DB::table('exam_attempts')->where('exam_id', $examId)->where('status', '!=', 'void')
                ->orderBy('attempt_no')->get(['id', 'student_id'])->keyBy('student_id');
            $results = DB::table('exam_results')->whereIn('attempt_id', $latest->pluck('id'))
                ->where(['current_flag' => 1, 'status' => 'complete'])->get()->keyBy('attempt_id');
            $students = DB::table('student_enrollments')
                ->where(['class_id' => $sheet->class_id, 'session_id' => $sheet->session_id, 'status' => 'active'])
                ->whereIn('id', $this->studentsFor($sheet, $user)->pluck('id')->all())
                ->pluck('student_id', 'id');

            $imported = 0;
            foreach ($students as $enrolment => $student) {
                $result = $results->get($latest->get($student)?->id);
                if ($result === null || $result->total_score === null || (float) $result->total_marks <= 0) {
                    continue;
                }
                $score = round((float) $result->total_score / (float) $result->total_marks * (float) $sheet->max_mark, 2);
                $this->workflow->saveScore($sheet->id, (int) $enrolment, max(0.0, $score));
                $imported++;
            }

            $this->workflow->audit('results.scores_imported', 'score_sheet', ['id' => $sheet->id, 'exam_id' => $examId, 'imported' => $imported]);

            return ['imported' => $imported, 'skipped' => $students->count() - $imported];
        });
    }

    public const TRAITS = ['punctuality' => 'Punctuality', 'neatness' => 'Neatness', 'conduct' => 'Conduct', 'participation' => 'Participation'];

    public function remarks(int $termId): Collection
    {
        return DB::table('term_remarks')->where('term_id', $termId)->get()->keyBy('enrolment_id');
    }

    /** @param array<int|string, array<string, mixed>> $rows */
    public function saveRemarks(int $termId, array $rows): void
    {
        DB::transaction(function () use ($termId, $rows): void {
            $this->workflow->audit('results.remarks_saved', 'term_remarks', ['term_id' => $termId, 'rows' => $rows]);
            foreach ($rows as $enrolment => $row) {
                DB::table('term_remarks')->updateOrInsert(['term_id' => $termId, 'enrolment_id' => (int) $enrolment], [
                    'teacher_remark' => $row['teacher_remark'] ?? null,
                    'principal_remark' => $row['principal_remark'] ?? null,
                    'ratings' => json_encode(array_filter($row['ratings'] ?? [])),
                    'updated_at' => now(),
                ]);
            }
        });
    }

    public function hasApproved(object $version): bool
    {
        return DB::table('result_versions')->where(['term_id' => $version->term_id, 'class_id' => $version->class_id, 'status' => 'approved'])->exists();
    }

    /**
     * Means over this and earlier terms of the session, from the latest approved version of each.
     *
     * @return array<int|string, array{average: ?float, subjects: array<int|string, float>}>
     */
    public function cumulative(object $version): array
    {
        $current = DB::table('terms')->find($version->term_id);
        $terms = DB::table('terms')->where('session_id', $current?->session_id)->where('sequence', '<=', $current?->sequence)->pluck('id');
        $versions = DB::table('result_versions')->where(['class_id' => $version->class_id, 'status' => 'approved'])
            ->whereIn('term_id', $terms)->orderBy('version_no')->get()->keyBy('term_id');

        $marks = [];
        foreach ($versions as $record) {
            foreach (json_decode($record->rows, true) as $enrolment => $row) {
                if ($row['average'] !== null) {
                    $marks[$enrolment]['average'][] = $row['average'];
                }
                foreach ($row['subjects'] as $subject => $result) {
                    if ($result['percent'] !== null) {
                        $marks[$enrolment]['subjects'][$subject][] = $result['percent'];
                    }
                }
            }
        }
        $mean = fn (array $values): float => round(array_sum($values) / count($values), 2);

        return array_map(fn (array $m): array => [
            'average' => isset($m['average']) ? $mean($m['average']) : null,
            'subjects' => array_map($mean, $m['subjects'] ?? []),
        ], $marks);
    }

    public function versions(): \Illuminate\Contracts\Pagination\LengthAwarePaginator
    {
        return DB::table('result_versions')->orderByDesc('id')->paginate(30);
    }

    public function version(int $id): ?object
    {
        return DB::table('result_versions')->find($id);
    }

    public function isLatest(object $version): bool
    {
        return (int) DB::table('result_versions')->where(['term_id' => $version->term_id, 'class_id' => $version->class_id])->max('version_no') === (int) $version->version_no;
    }

    public function components(): Collection
    {
        return DB::table('assessment_components')->orderBy('id')->pluck('name', 'code');
    }

    /** @param list<int|string> $enrolments */
    public function cardStudents(array $enrolments): Collection
    {
        return DB::table('student_enrollments as e')->join('students as s', 's.id', '=', 'e.student_id')
            ->whereIn('e.id', $enrolments)->orderBy('s.last_name')
            ->get(['e.id', 's.admission_no', 's.first_name', 's.last_name']);
    }

    /** Reviewers see every sheet; teachers see only their assigned class and subject. */
    public function sheets(User $user): Builder
    {
        $query = DB::table('score_sheets')
            ->join('terms', 'terms.id', '=', 'score_sheets.term_id')
            ->join('classes', 'classes.id', '=', 'score_sheets.class_id')
            ->join('subjects', 'subjects.id', '=', 'score_sheets.subject_id')
            ->join('assessment_components', 'assessment_components.id', '=', 'score_sheets.component_id')
            ->select('score_sheets.*', 'terms.name as term', 'terms.session_id', 'classes.name as class', 'subjects.name as subject', 'assessment_components.name as component', 'assessment_components.max_mark');

        if (! $user->can('results.review')) {
            $query->whereExists(fn (Builder $q) => $q->from('teaching_assignments')
                ->join('staff_profiles', 'staff_profiles.id', '=', 'teaching_assignments.staff_id')
                ->where('staff_profiles.user_id', $user->id)
                ->where('kind', 'subject_teacher')
                ->whereColumn('teaching_assignments.session_id', 'terms.session_id')
                ->whereColumn('teaching_assignments.class_id', 'score_sheets.class_id')
                ->whereColumn('teaching_assignments.subject_id', 'score_sheets.subject_id'));
        }

        return $query;
    }

    public function students(object $sheet): Collection
    {
        return DB::table('student_enrollments as e')
            ->join('students as s', 's.id', '=', 'e.student_id')
            ->where(['e.class_id' => $sheet->class_id, 'e.session_id' => $sheet->session_id, 'e.status' => 'active'])
            ->orderBy('s.last_name')->orderBy('s.first_name')
            ->get(['e.id', 's.admission_no', 's.first_name', 's.last_name']);
    }
}
