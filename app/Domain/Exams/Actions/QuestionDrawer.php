<?php

namespace App\Domain\Exams\Actions;

use App\Domain\Exams\Models\Examination;
use App\Domain\Exams\Support\ExamRuleViolation;
use App\Domain\Exams\Support\PoolBuilder;
use App\Domain\Exams\Support\QuotaPlanner;
use App\Domain\QuestionBank\Models\QuestionVersion;

/** Decides which question versions one candidate gets. Run once per attempt; the result is snapshotted. */
final class QuestionDrawer
{
    public function __construct(private PoolBuilder $pools) {}

    /** @return list<array{version_id: int, marks: float}> in the order the candidate will see them */
    public function draw(Examination $exam): array
    {
        $rows = $exam->questions()->get();

        if ($exam->selection_method === Examination::MANUAL) {
            $chosen = $rows->all();
        } else {
            $blueprint = $exam->blueprint()->with(['topics', 'difficulties'])->firstOrFail();
            $topicQuota = $blueprint->topics->pluck('question_count', 'topic_id')->map(fn ($c) => (int) $c)->all();
            $difficultyQuota = $blueprint->difficulties->pluck('question_count', 'difficulty')->map(fn ($c) => (int) $c)->all();
            $pool = $this->pools->describe($rows->pluck('question_version_id')->all(), array_keys($topicQuota));
            $plan = QuotaPlanner::plan($pool, $topicQuota, $difficultyQuota, (int) $blueprint->total_questions);

            if (! $plan['feasible']) {
                throw new ExamRuleViolation('The question pool cannot supply this examination right now. Please tell the examination officer.', 'pool');
            }

            $chosen = $rows->whereIn('question_version_id', $plan['picks'])->all();
        }

        $marks = QuestionVersion::query()->whereIn('id', array_map(fn ($r) => $r->question_version_id, $chosen))->pluck('max_marks', 'id');

        $drawn = array_map(fn ($r) => [
            'version_id' => $r->question_version_id,
            'marks' => (float) ($r->marks_override ?? $marks[$r->question_version_id] ?? 0),
        ], array_values($chosen));

        if ($exam->randomize_questions) {
            shuffle($drawn);
        }

        return $drawn;
    }
}
