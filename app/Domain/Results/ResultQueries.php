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
