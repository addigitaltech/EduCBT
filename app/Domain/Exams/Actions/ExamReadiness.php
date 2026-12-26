<?php

namespace App\Domain\Exams\Actions;

use App\Domain\Exams\Models\Examination;
use App\Domain\Exams\Support\PoolBuilder;
use App\Domain\Exams\Support\QuotaPlanner;
use App\Domain\QuestionBank\Models\Question;

/** The checks that must pass before an examination can be published. Returns plain-language problems; empty means ready. */
final class ExamReadiness
{
    public function __construct(private PoolBuilder $pools, private ManageExamSelection $selection, private ManageExamCandidates $candidates) {}

    /** @return list<string> */
    public function problems(Examination $exam): array
    {
        $problems = [];

        if ($exam->closes_at !== null && $exam->opens_at !== null && ! $exam->closes_at->gt($exam->opens_at)) {
            $problems[] = 'The closing time must be after the opening time.';
        }

        if ($exam->hard_close && $exam->closes_at === null) {
            $problems[] = 'A hard close needs a closing time.';
        }

        array_push($problems, ...$this->selectionProblems($exam));

        if ($this->candidates->resolve($exam)->isEmpty()) {
            $problems[] = 'No students are chosen to sit this examination. Choose a class or named students.';
        }

        return $problems;
    }

    /** @return list<string> */
    private function selectionProblems(Examination $exam): array
    {
        if ($exam->selection_method === Examination::MANUAL) {
            $rows = $exam->questions()->with('version.question')->get();

            if ($rows->isEmpty()) {
                return ['No questions are chosen yet.'];
            }

            $problems = [];
            foreach ($rows as $row) {
                if ($row->version === null || $this->selection->approvedVersion($row->version->question) === null) {
                    $problems[] = 'A chosen question is no longer approved. Remove it and choose another.';
                    break;
                }
            }

            $total = $rows->sum(fn ($r) => (float) ($r->marks_override ?? $r->version?->max_marks ?? 0));

            return $total > 0 ? $problems : [...$problems, 'The examination has no marks. Check the marks of the chosen questions.'];
        }

        $blueprint = $exam->blueprint()->with(['topics', 'difficulties'])->first();

        if ($blueprint === null) {
            return ['Say how many questions to draw.'];
        }

        $topicQuota = $blueprint->topics->pluck('question_count', 'topic_id')->map(fn ($c) => (int) $c)->all();
        $difficultyQuota = $blueprint->difficulties->pluck('question_count', 'difficulty')->map(fn ($c) => (int) $c)->all();
        $pool = $this->pools->eligible($exam, array_keys($topicQuota));

        if (count($pool) < $blueprint->total_questions) {
            return ['The question pool has only '.count($pool).' approved questions that fit, but the examination needs '.$blueprint->total_questions.'.'];
        }

        $plan = QuotaPlanner::plan($pool, $topicQuota, $difficultyQuota, (int) $blueprint->total_questions, false);

        if (! $plan['feasible']) {
            return ['The approved questions cannot meet these counts together (short by '.$plan['short'].'). Lower a count or add approved questions.'];
        }

        return [];
    }
}
