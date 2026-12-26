<?php

namespace App\Domain\Exams\Actions;

use App\Domain\Exams\Models\ExamAttempt;
use App\Domain\Exams\Models\ExamAttemptKey;
use App\Domain\Exams\Models\ExamResult;
use App\Domain\Exams\Models\StudentAnswer;
use Illuminate\Support\Facades\DB;

/**
 * Marks the objective questions of a submitted attempt against the snapshotted key and records the
 * attempt result. Idempotent: an attempt that already has a result is left alone. Theory marks are
 * added later by the results slice, so an attempt with theory questions stays "awaiting theory".
 */
final class ObjectiveMarker
{
    public function mark(ExamAttempt $attempt): ?ExamResult
    {
        return DB::transaction(function () use ($attempt): ?ExamResult {
            $locked = ExamAttempt::query()->whereKey($attempt->id)->lockForUpdate()->firstOrFail();

            if ($locked->isInProgress() || $locked->status === ExamAttempt::VOID) {
                return null;
            }

            $existing = ExamResult::query()->where('attempt_id', $locked->id)->where('current_flag', 1)->first();

            if ($existing !== null) {
                return $existing;
            }

            $keys = ExamAttemptKey::query()->whereIn('attempt_question_id', $locked->questions()->pluck('id'))->get()->keyBy('attempt_question_id');
            $answers = StudentAnswer::query()->where('attempt_id', $locked->id)->get()->keyBy('attempt_question_id');

            $score = 0.0;
            $hasTheory = false;

            foreach ($locked->questions()->get() as $question) {
                $key = $keys[$question->id];

                if ($question->question_type === 'theory') {
                    $hasTheory = true;

                    continue;
                }

                $answer = $answers[$question->id] ?? StudentAnswer::query()->create(['attempt_id' => $locked->id, 'attempt_question_id' => $question->id, 'client_seq' => 0]);
                $correct = $answer->selected_option_uuid !== null && $answer->selected_option_uuid === $key->correct_option_uuid;
                $awarded = $correct ? (float) $key->marks : 0.0;

                $answer->forceFill(['is_correct' => $correct, 'awarded_marks' => $awarded])->save();
                $score += $awarded;
            }

            $exam = $locked->exam;
            $total = (float) $locked->total_marks;
            $complete = ! $hasTheory;
            $percentage = $complete && $total > 0 ? round($score / $total * 100, 2) : null;

            $result = ExamResult::query()->create([
                'attempt_id' => $locked->id,
                'version_no' => 1,
                'current_flag' => 1,
                'objective_score' => $score,
                'theory_score' => null,
                'total_score' => $complete ? $score : null,
                'total_marks' => $total,
                'percentage' => $percentage,
                'passed' => $complete && $exam->pass_mark !== null && $percentage !== null ? $percentage >= (float) $exam->pass_mark : null,
                'status' => $complete ? 'complete' : 'awaiting_theory',
                'finalised_at' => $complete ? now() : null,
            ]);

            $locked->forceFill(['marking_status' => $complete ? 'complete' : 'awaiting_theory'])->save();

            return $result;
        });
    }
}
