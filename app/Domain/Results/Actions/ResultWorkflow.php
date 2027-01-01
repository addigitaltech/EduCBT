<?php

namespace App\Domain\Results\Actions;

use App\Domain\Audit\AuditLogger;
use App\Domain\Results\Grading;
use DomainException;
use Illuminate\Support\Facades\DB;

/** Callers must check permissions; no routes expose this yet. */
final class ResultWorkflow
{
    /** @param array<string, mixed> $details */
    public function audit(string $action, string $entity, array $details): void
    {
        app(AuditLogger::class)->record($action, $entity, null, null, $details);
    }

    /** A null score with status "absent" or "excused" is never counted as zero. */
    public function saveScore(int $sheetId, int $enrolmentId, ?float $score, string $status = 'entered'): void
    {
        DB::transaction(function () use ($sheetId, $enrolmentId, $score, $status): void {
            $sheet = DB::table('score_sheets')->lockForUpdate()->find($sheetId);
            if (! $sheet || ! in_array($sheet->status, ['draft', 'returned'], true)) {
                throw new DomainException('This score sheet is locked.');
            }
            $max = (float) DB::table('assessment_components')->where('id', $sheet->component_id)->value('max_mark');
            if (! in_array($status, ['entered', 'absent', 'excused'], true)
                || ($status === 'entered' && ($score === null || $score < 0 || $score > $max))) {
                throw new DomainException("Score must be between 0 and {$max}.");
            }
            if (! DB::table('student_enrollments')->where(['id' => $enrolmentId, 'class_id' => $sheet->class_id])->exists()) {
                throw new DomainException('Student is not in this class.');
            }
            DB::table('score_entries')->updateOrInsert(
                ['sheet_id' => $sheetId, 'enrolment_id' => $enrolmentId],
                ['entry_status' => $status, 'score' => $status === 'entered' ? $score : null, 'updated_at' => now()],
            );
        });
    }

    public function submit(int $sheetId, int $userId): void
    {
        $this->move('score_sheets', $sheetId, ['draft', 'returned'], ['status' => 'submitted', 'submitted_by' => $userId]);
        $this->audit('results.sheet_submitted', 'score_sheet', ['id' => $sheetId]);
    }

    public function review(int $sheetId, int $userId, ?string $returnReason = null): void
    {
        $this->move('score_sheets', $sheetId, ['submitted'], [
            'status' => $returnReason === null ? 'approved' : 'returned',
            'reviewed_by' => $userId,
            'return_reason' => $returnReason,
        ]);
        $this->audit($returnReason === null ? 'results.sheet_approved' : 'results.sheet_returned', 'score_sheet', ['id' => $sheetId, 'reason' => $returnReason]);
    }

    /** Builds a new version from approved sheets only. */
    public function compute(int $termId, int $classId): int
    {
        return DB::transaction(function () use ($termId, $classId): int {
            DB::table('classes')->where('id', $classId)->lockForUpdate()->first();
            $sheets = DB::table('score_sheets')->where(['term_id' => $termId, 'class_id' => $classId])->get();
            if ($sheets->isEmpty() || $sheets->contains(fn ($s) => $s->status !== 'approved')) {
                throw new DomainException('All score sheets must be approved first.');
            }
            $entries = DB::table('score_entries')
                ->join('score_sheets', 'score_sheets.id', '=', 'score_entries.sheet_id')
                ->join('assessment_components', 'assessment_components.id', '=', 'score_sheets.component_id')
                ->whereIn('sheet_id', $sheets->pluck('id'))
                ->where('entry_status', 'entered')
                ->get(['enrolment_id', 'subject_id', 'code', 'score', 'max_mark']);

            $rows = [];
            foreach ($entries->groupBy('enrolment_id') as $enrolment => $mine) {
                $subjects = [];
                foreach ($mine->groupBy('subject_id') as $subject => $parts) {
                    // A missing, absent or excused component leaves the subject ungraded.
                    $complete = $parts->count() === $sheets->where('subject_id', $subject)->count();
                    $percent = $complete ? round($parts->sum(fn ($p) => (float) $p->score) / $parts->sum(fn ($p) => (float) $p->max_mark) * 100, 2) : null;
                    $subjects[$subject] = [
                        'scores' => $parts->pluck('score', 'code')->all(),
                        'percent' => $percent,
                        'grade' => $percent === null ? null : Grading::grade($percent),
                    ];
                }
                // Only students with every subject complete get an average and a position.
                $complete = count($subjects) === $sheets->pluck('subject_id')->unique()->count()
                    && ! in_array(null, array_column($subjects, 'percent'), true);
                $rows[$enrolment] = [
                    'subjects' => $subjects,
                    'average' => $complete ? round(array_sum(array_column($subjects, 'percent')) / count($subjects), 2) : null,
                    'position' => null,
                ];
            }
            $ranked = array_filter(array_map(fn (array $r): ?float => $r['average'], $rows), fn (?float $v): bool => $v !== null);
            foreach (Grading::positions($ranked) as $id => $position) {
                $rows[$id]['position'] = $position;
            }

            $version = 1 + (int) DB::table('result_versions')->where(['term_id' => $termId, 'class_id' => $classId])->max('version_no');

            $this->audit('results.computed', 'class_result', ['term_id' => $termId, 'class_id' => $classId, 'version_no' => $version]);

            return (int) DB::table('result_versions')->insertGetId([
                'term_id' => $termId, 'class_id' => $classId, 'version_no' => $version,
                'rows' => json_encode($rows), 'created_at' => now(), 'updated_at' => now(),
            ]);
        });
    }

    public function approve(int $versionId, int $userId): void
    {
        $this->move('result_versions', $versionId, ['computed'], ['status' => 'approved', 'approved_by' => $userId]);
        $this->audit('results.approved', 'result_version', ['id' => $versionId]);
    }

    /**
     * @param  list<string>  $from
     * @param  array<string, mixed>  $values
     */
    private function move(string $table, int $id, array $from, array $values): void
    {
        if (DB::table($table)->where('id', $id)->whereIn('status', $from)->update($values + ['updated_at' => now()]) !== 1) {
            throw new DomainException('That step is not allowed in the current status.');
        }
    }
}
