<?php

namespace App\Domain\Exams\Actions;

use App\Domain\Exams\Jobs\MarkAttempt;
use App\Domain\Exams\Models\ExamAssignment;
use App\Domain\Exams\Models\ExamAttempt;
use App\Domain\Exams\Models\Examination;
use App\Domain\Exams\Models\StudentAnswer;
use App\Domain\Exams\Support\ActivityLogger;
use App\Domain\Exams\Support\ExamClock;
use App\Domain\Exams\Support\ExamRuleViolation;
use App\Domain\QuestionBank\Support\HtmlBasic;
use App\Domain\School\Models\Student;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/**
 * Everything a candidate does during an exam. The server clock and the server's copy of the
 * questions decide everything: the browser only shows and counts down. Nothing in here reads the
 * answer key; marking does that later.
 */
final class AttemptRunner
{
    public function __construct(private QuestionDrawer $drawer, private SnapshotBuilder $snapshots, private ActivityLogger $activity) {}

    /** Starts an attempt, or returns the existing one so that a double tap or a retry never makes a second. */
    public function start(Examination $exam, Student $student, ?string $accessCode, string $token): ExamAttempt
    {
        $assignment = ExamAssignment::query()->where('exam_id', $exam->id)->where('student_id', $student->id)->where('status', 'assigned')->first();

        if ($assignment === null) {
            throw new ExamRuleViolation('This examination is not assigned to you.', 'not_assigned');
        }

        $existing = ExamAttempt::query()->where('exam_id', $exam->id)->where('student_id', $student->id)->where('attempt_no', 1)->first();

        if ($existing !== null) {
            if ($existing->isInProgress()) {
                return $this->expireIfDue($existing);
            }

            throw new ExamRuleViolation('You have already taken this examination.', 'already_taken');
        }

        if (! $exam->isOpenForStarting()) {
            throw new ExamRuleViolation($exam->status !== Examination::PUBLISHED ? 'This examination is not open.' : 'This examination is not open at the moment. Check the opening and closing times.', 'closed');
        }

        if ($exam->access_code_hash !== null && ! Hash::check((string) $accessCode, $exam->access_code_hash)) {
            throw new ExamRuleViolation('The access code is not correct. Ask your teacher for it.', 'access_code');
        }

        try {
            return DB::transaction(function () use ($exam, $student, $assignment, $token): ExamAttempt {
                $drawn = $this->drawer->draw($exam);
                $startedAt = now();

                $attempt = ExamAttempt::query()->create([
                    'exam_id' => $exam->id,
                    'student_id' => $student->id,
                    'assignment_id' => $assignment->id,
                    'attempt_no' => 1,
                    'status' => ExamAttempt::IN_PROGRESS,
                    'started_at' => $startedAt,
                    'deadline_at' => ExamClock::deadline($exam, $startedAt, (int) $assignment->time_extension_minutes),
                    'marking_status' => 'pending',
                    'rules_snapshot' => [
                        'duration_minutes' => $exam->duration_minutes, 'hard_close' => $exam->hard_close, 'randomize_questions' => $exam->randomize_questions,
                        'randomize_options' => $exam->randomize_options, 'auto_submit_on_expiry' => $exam->auto_submit_on_expiry,
                        'feedback_policy' => $exam->feedback_policy, 'warning_minutes' => $exam->rules_json['warning_minutes'] ?? [5, 1],
                    ],
                    'question_count' => count($drawn),
                    'total_marks' => 0,
                    'session_token_hash' => $this->hash($token),
                    'last_seen_at' => $startedAt,
                ]);

                $total = $this->snapshots->build($attempt, $drawn, $exam->randomize_options);
                $attempt->forceFill(['total_marks' => $total])->save();
                $this->activity->log($attempt, 'started', ['question_count' => count($drawn)]);

                return $attempt;
            });
        } catch (UniqueConstraintViolationException) {
            return ExamAttempt::query()->where('exam_id', $exam->id)->where('student_id', $student->id)->where('attempt_no', 1)->firstOrFail();
        }
    }

    /** Opening the exam page claims the attempt for this browser session. A session that was open before is replaced. */
    public function claim(ExamAttempt $attempt, string $token): ExamAttempt
    {
        $attempt = $this->expireIfDue($attempt);

        if ($attempt->isInProgress() && $attempt->session_token_hash !== $this->hash($token)) {
            $attempt->forceFill(['session_token_hash' => $this->hash($token)])->save();
            $this->activity->log($attempt, 'session_rotated');
        }

        if ($attempt->isInProgress()) {
            $this->activity->log($attempt, 'resumed');
        }

        return $attempt;
    }

    /**
     * What the browser needs to show the exam. Contains no answer key.
     *
     * @return array<string, mixed>
     */
    public function state(ExamAttempt $attempt): array
    {
        $attempt = $this->expireIfDue($attempt);
        $attempt->forceFill(['last_seen_at' => now()])->saveQuietly();

        $answers = StudentAnswer::query()->where('attempt_id', $attempt->id)->get()->keyBy('attempt_question_id');

        return [
            'attempt' => [
                'uuid' => $attempt->uuid,
                'status' => $attempt->status,
                'finished' => $attempt->isFinished(),
                'remaining_seconds' => $attempt->remainingSeconds(),
                'question_count' => $attempt->question_count,
                'warning_minutes' => $attempt->rules_snapshot['warning_minutes'] ?? [5, 1],
            ],
            'server_time' => now()->toIso8601String(),
            'questions' => $attempt->questions()->get()->map(function ($q) use ($answers, $attempt): array {
                $answer = $answers[$q->id] ?? null;

                return [
                    'uuid' => $q->uuid,
                    'position' => $q->position,
                    'type' => $q->question_type,
                    'stem' => HtmlBasic::sanitize($q->stem),
                    'max_marks' => (float) $q->max_marks,
                    'options' => collect($q->options_json ?? [])->map(fn ($o) => ['uuid' => $o['uuid'], 'label' => chr(64 + (int) $o['position']), 'content' => HtmlBasic::sanitize($o['content'])])->all(),
                    'media' => collect($q->media_json ?? [])->map(fn ($m) => ['uuid' => $m['uuid'], 'role' => $m['role'], 'option_uuid' => $m['option_uuid'], 'alt' => $m['alt_text'], 'url' => route('student.attempts.media', [$attempt, $m['uuid']])])->all(),
                    'answer' => [
                        'selected_option_uuid' => $answer?->selected_option_uuid,
                        'answer_text' => $answer?->answer_text,
                        'is_flagged' => (bool) $answer?->is_flagged,
                        'client_seq' => (int) ($answer?->client_seq ?? 0),
                    ],
                ];
            })->all(),
        ];
    }

    /**
     * Saves one answer. Safe to repeat and safe when requests arrive out of order: only a higher client_seq is stored.
     *
     * @param  array<string, mixed>  $payload  client_seq, selected_option_uuid, answer_text, is_flagged (send only what changed)
     * @return array{accepted: bool, client_seq: int, remaining_seconds: int, saved_at: string}
     */
    public function saveAnswer(ExamAttempt $attempt, string $questionUuid, array $payload, string $token): array
    {
        // Time that ran out is handled first and committed on its own, so a refused save cannot undo the hand-in.
        $attempt = $this->expireIfDue($attempt);

        if ($attempt->status === ExamAttempt::AUTO_SUBMITTED) {
            throw new ExamRuleViolation('Time is up. Your answers have been submitted.', 'expired');
        }

        return DB::transaction(function () use ($attempt, $questionUuid, $payload, $token): array {
            $locked = ExamAttempt::query()->whereKey($attempt->id)->lockForUpdate()->firstOrFail();
            $this->assertCanWrite($locked, $token);

            $question = $locked->questions()->where('uuid', $questionUuid)->first();

            if ($question === null) {
                throw new ExamRuleViolation('That question is not part of your examination.', 'unknown_question');
            }

            $seq = (int) ($payload['client_seq'] ?? 0);

            if ($seq < 1) {
                throw new ExamRuleViolation('Missing sequence number.', 'bad_request');
            }

            $answer = StudentAnswer::query()->where('attempt_question_id', $question->id)->lockForUpdate()->first()
                ?? StudentAnswer::query()->create(['attempt_id' => $locked->id, 'attempt_question_id' => $question->id, 'client_seq' => 0]);

            if ($seq <= $answer->client_seq) {
                return ['accepted' => false, 'client_seq' => $answer->client_seq, 'remaining_seconds' => $locked->remainingSeconds(), 'saved_at' => optional($answer->saved_at)->toIso8601String() ?? now()->toIso8601String()];
            }

            if (array_key_exists('selected_option_uuid', $payload)) {
                $selected = $payload['selected_option_uuid'];

                if ($selected !== null && ! in_array($selected, array_column($question->options_json ?? [], 'uuid'), true)) {
                    throw new ExamRuleViolation('That option is not part of this question.', 'bad_request');
                }

                $answer->selected_option_uuid = $selected;
            }

            if (array_key_exists('answer_text', $payload)) {
                if ($question->question_type !== 'theory') {
                    throw new ExamRuleViolation('This question is answered by choosing an option.', 'bad_request');
                }

                $text = (string) $payload['answer_text'];

                if (mb_strlen($text) > 20000) {
                    throw new ExamRuleViolation('The answer is too long.', 'bad_request');
                }

                $answer->answer_text = $text === '' ? null : $text;
            }

            if (array_key_exists('is_flagged', $payload)) {
                $answer->is_flagged = (bool) $payload['is_flagged'];
            }

            $answer->client_seq = $seq;
            $answer->saved_at = now();
            $answer->save();

            $locked->forceFill(['last_saved_at' => now(), 'last_seen_at' => now(), 'row_version' => $locked->row_version + 1])->saveQuietly();

            return ['accepted' => true, 'client_seq' => $seq, 'remaining_seconds' => $locked->remainingSeconds(), 'saved_at' => $answer->saved_at->toIso8601String()];
        });
    }

    /** @param array<string, mixed>|null $payload */
    public function logEvent(ExamAttempt $attempt, string $type, ?string $clientEventId, ?string $clientTime, ?array $payload, string $token): void
    {
        if (! in_array($type, \App\Domain\Exams\Models\ExamActivityLog::CLIENT_EVENTS, true)) {
            throw new ExamRuleViolation('Unknown event.', 'bad_request');
        }

        if (! $attempt->isInProgress() || $attempt->session_token_hash !== $this->hash($token)) {
            return; // Events from a finished or replaced session are ignored.
        }

        $this->activity->log($attempt, $type, $payload, $clientEventId, $clientTime);
    }

    /** Hands the attempt in. Calling it again does nothing. @param 'candidate'|'timeout'|'officer'|'system' $reason */
    public function submit(ExamAttempt $attempt, string $reason): ExamAttempt
    {
        $status = match ($reason) {
            'candidate' => ExamAttempt::SUBMITTED,
            'officer' => ExamAttempt::ENDED_BY_OFFICER,
            default => ExamAttempt::AUTO_SUBMITTED,
        };

        $submitted = DB::transaction(function () use ($attempt, $reason, $status): bool {
            $locked = ExamAttempt::query()->whereKey($attempt->id)->lockForUpdate()->firstOrFail();

            if (! $locked->isInProgress()) {
                return false;
            }

            $locked->forceFill(['status' => $status, 'submit_reason' => $reason, 'submitted_at' => now(), 'row_version' => $locked->row_version + 1])->save();
            $this->activity->log($locked, $status === ExamAttempt::SUBMITTED ? 'submitted' : ($reason === 'officer' ? 'officer_ended' : 'auto_submitted'), ['reason' => $reason]);

            return true;
        });

        if ($submitted) {
            MarkAttempt::dispatch($attempt->id);
        }

        return $attempt->refresh();
    }

    /** A candidate's own submit. Checks it is their live session; a finished attempt just returns. */
    public function submitByCandidate(ExamAttempt $attempt, string $token): ExamAttempt
    {
        if ($attempt->isInProgress() && $attempt->session_token_hash !== $this->hash($token)) {
            throw new ExamRuleViolation('This examination is open in another window. Close this one and use the other.', 'session_replaced');
        }

        return $this->submit($attempt, 'candidate');
    }

    /** Auto-submits an attempt whose deadline (plus the short save grace) has passed. */
    public function expireIfDue(ExamAttempt $attempt): ExamAttempt
    {
        if ($attempt->isInProgress() && $attempt->exam->auto_submit_on_expiry && now()->gt($attempt->deadline_at->copy()->addSeconds(ExamClock::graceSeconds()))) {
            return $this->submit($attempt, 'timeout');
        }

        return $attempt;
    }

    /** Called every minute. Submits every attempt that ran out of time, even when the browser is gone. @return int how many */
    public function sweepExpired(): int
    {
        $count = 0;

        ExamAttempt::query()->with('exam')->where('status', ExamAttempt::IN_PROGRESS)
            ->where('deadline_at', '<', now()->subSeconds(ExamClock::graceSeconds()))
            ->orderBy('id')->chunkById(100, function ($attempts) use (&$count): void {
                foreach ($attempts as $attempt) {
                    if ($this->expireIfDue($attempt)->isFinished()) {
                        $count++;
                    }
                }
            });

        return $count;
    }

    private function assertCanWrite(ExamAttempt $attempt, string $token): void
    {
        if (! $attempt->isInProgress()) {
            throw new ExamRuleViolation('This examination has been submitted. Your answers are saved.', 'finished');
        }

        if ($attempt->session_token_hash !== $this->hash($token)) {
            throw new ExamRuleViolation('This examination is open in another window. Close this one and use the other.', 'session_replaced');
        }

        if (now()->gt($attempt->deadline_at->copy()->addSeconds(ExamClock::graceSeconds()))) {
            throw new ExamRuleViolation('Time is up. Please submit your answers.', 'expired');
        }
    }

    private function hash(string $token): string
    {
        return hash('sha256', $token);
    }

    public function newSessionToken(): string
    {
        return Str::random(40);
    }
}
