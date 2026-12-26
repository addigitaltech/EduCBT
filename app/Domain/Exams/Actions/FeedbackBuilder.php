<?php

namespace App\Domain\Exams\Actions;

use App\Domain\Exams\Models\ExamAttempt;
use App\Domain\Exams\Models\ExamAttemptKey;
use App\Domain\Exams\Models\ExamResult;
use App\Domain\Exams\Models\StudentAnswer;

/**
 * What a candidate may see after submitting, decided by the exam's feedback policy. This is the one
 * place that reads the snapshotted key for a candidate, and only after the attempt is finished.
 */
final class FeedbackBuilder
{
    /** @return array{policy: string, marking: string, score: array<string, mixed>|null, answers: list<array<string, mixed>>} */
    public function for(ExamAttempt $attempt): array
    {
        $policy = $attempt->rules_snapshot['feedback_policy'] ?? 'none';
        $result = ExamResult::query()->where('attempt_id', $attempt->id)->where('current_flag', 1)->first();
        $complete = $result !== null && $result->status === 'complete';

        $score = null;
        if ($policy !== 'none' && $complete) {
            $score = ['score' => (float) $result->total_score, 'total' => (float) $result->total_marks, 'percentage' => (float) $result->percentage, 'passed' => $result->passed];
        }

        $answers = [];
        if ($policy === 'score_and_answers' && $attempt->isFinished() && $result !== null) {
            $given = StudentAnswer::query()->where('attempt_id', $attempt->id)->get()->keyBy('attempt_question_id');
            $questions = $attempt->questions()->get();
            $keys = ExamAttemptKey::query()->whereIn('attempt_question_id', $questions->pluck('id'))->get()->keyBy('attempt_question_id');

            foreach ($questions as $question) {
                $key = $keys[$question->id];
                $options = collect($question->options_json ?? []);
                $picked = $given[$question->id]?->selected_option_uuid;

                $answers[] = [
                    'position' => $question->position,
                    'stem' => $question->stem,
                    'type' => $question->question_type,
                    'your_answer' => $question->question_type === 'theory' ? $given[$question->id]?->answer_text : $options->firstWhere('uuid', $picked)['content'] ?? null,
                    'correct_answer' => $question->question_type === 'theory' ? null : $options->firstWhere('uuid', $key->correct_option_uuid)['content'] ?? null,
                    'is_correct' => $given[$question->id]?->is_correct,
                    'explanation' => $key->explanation_snapshot,
                ];
            }
        }

        return ['policy' => $policy, 'marking' => $attempt->marking_status, 'score' => $score, 'answers' => $answers];
    }
}
