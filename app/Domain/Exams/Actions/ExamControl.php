<?php

namespace App\Domain\Exams\Actions;

use App\Domain\Audit\AuditLogger;
use App\Domain\Exams\Models\ExamAssignment;
use App\Domain\Exams\Models\ExamAttempt;
use App\Domain\Exams\Models\ExamResult;
use App\Domain\Exams\Models\Examination;
use App\Domain\Exams\Support\ActivityLogger;
use App\Domain\Exams\Support\ExamClock;
use App\Domain\Exams\Support\ExamRuleViolation;
use App\Domain\Identity\Models\User;
use App\Domain\School\Models\Student;
use App\Domain\School\Models\StudentEnrollment;
use Illuminate\Support\Facades\DB;

/** What the examination officer can do once an exam is published. Every action is audited. */
final class ExamControl
{
    public function __construct(private AttemptRunner $runner, private ActivityLogger $activity, private AuditLogger $audit) {}

    public function extendTime(ExamAssignment $assignment, int $minutes, User $actor): ExamAssignment
    {
        $exam = $assignment->exam;

        if ($exam->status !== Examination::PUBLISHED) {
            throw new ExamRuleViolation('Extra time can only be given while the examination is published.');
        }

        if ($minutes < 1 || $minutes > 240) {
            throw new ExamRuleViolation('Extra time must be between 1 and 240 minutes.');
        }

        DB::transaction(function () use ($assignment, $minutes, $actor, $exam): void {
            $assignment->forceFill(['time_extension_minutes' => $assignment->time_extension_minutes + $minutes])->save();

            $attempt = ExamAttempt::query()->where('assignment_id', $assignment->id)->lockForUpdate()->first();

            if ($attempt !== null && $attempt->isInProgress()) {
                $attempt->forceFill(['deadline_at' => ExamClock::deadline($exam, $attempt->started_at, $assignment->time_extension_minutes)])->save();
                $this->activity->log($attempt, 'time_extended', ['minutes' => $minutes, 'by' => $actor->id]);
            }

            $this->audit->record('exam.time_extended', 'examination', $exam->uuid, null, ['student_id' => $assignment->student_id, 'minutes' => $minutes], $actor);
        });

        return $assignment->refresh();
    }

    /** Ends the exam for everyone: attempts in progress are handed in as they stand. */
    public function endExam(Examination $exam, User $actor): Examination
    {
        if ($exam->status !== Examination::PUBLISHED) {
            throw new ExamRuleViolation('Only a published examination can be ended.');
        }

        $exam->forceFill(['status' => Examination::ENDED, 'ended_at' => now(), 'ended_by' => $actor->id])->save();

        foreach ($exam->attempts()->where('status', ExamAttempt::IN_PROGRESS)->get() as $attempt) {
            $this->runner->submit($attempt, 'officer');
        }

        $this->audit->record('exam.ended', 'examination', $exam->uuid, ['status' => Examination::PUBLISHED], ['status' => Examination::ENDED], $actor);

        return $exam->refresh();
    }

    public function endAttempt(ExamAttempt $attempt, User $actor): ExamAttempt
    {
        if (! $attempt->isInProgress()) {
            throw new ExamRuleViolation('This attempt is not in progress.');
        }

        $this->audit->record('exam.attempt_ended', 'examination', $attempt->exam->uuid, null, ['student_id' => $attempt->student_id], $actor);

        return $this->runner->submit($attempt, 'officer');
    }

    /** Voids an attempt. It stays on record, but its result no longer counts. */
    public function voidAttempt(ExamAttempt $attempt, string $reason, User $actor): ExamAttempt
    {
        if (trim($reason) === '') {
            throw new ExamRuleViolation('Say why the attempt is voided.');
        }

        if ($attempt->status === ExamAttempt::VOID) {
            return $attempt;
        }

        DB::transaction(function () use ($attempt, $reason, $actor): void {
            $attempt->forceFill(['status' => ExamAttempt::VOID])->save();
            ExamResult::query()->where('attempt_id', $attempt->id)->where('current_flag', 1)->update(['status' => 'void']);
            $this->activity->log($attempt, 'voided', ['reason' => mb_substr(trim($reason), 0, 500), 'by' => $actor->id]);
            $this->audit->record('exam.attempt_voided', 'examination', $attempt->exam->uuid, null, ['student_id' => $attempt->student_id, 'reason' => mb_substr(trim($reason), 0, 500)], $actor);
        });

        return $attempt->refresh();
    }

    /** Adds a student after the exam was published. */
    public function addLateCandidate(Examination $exam, Student $student, User $actor): ExamAssignment
    {
        if (! in_array($exam->status, [Examination::PUBLISHED], true)) {
            throw new ExamRuleViolation('Students can only be added to a published examination.');
        }

        $enrolment = StudentEnrollment::query()->where('student_id', $student->id)->where('status', StudentEnrollment::CURRENT)->first();

        if ($enrolment === null || $student->status !== Student::ACTIVE) {
            throw new ExamRuleViolation('This student is not currently enrolled.');
        }

        $existing = ExamAssignment::query()->where('exam_id', $exam->id)->where('student_id', $student->id)->first();

        if ($existing !== null) {
            throw new ExamRuleViolation('This student is already assigned.');
        }

        $assignment = ExamAssignment::query()->create(['exam_id' => $exam->id, 'student_id' => $student->id, 'enrolment_id' => $enrolment->id, 'source' => 'added_later', 'status' => 'assigned']);
        $this->audit->record('exam.candidate_added', 'examination', $exam->uuid, null, ['student_id' => $student->id], $actor);

        return $assignment;
    }

    public function archive(Examination $exam, User $actor): Examination
    {
        if ($exam->status !== Examination::ENDED) {
            throw new ExamRuleViolation('Only an ended examination can be archived.');
        }

        $exam->forceFill(['status' => Examination::ARCHIVED, 'archived_at' => now()])->save();
        $this->audit->record('exam.archived', 'examination', $exam->uuid, null, null, $actor);

        return $exam->refresh();
    }

    /** Only a draft can be deleted. */
    public function discardDraft(Examination $exam, User $actor): void
    {
        if (! $exam->isDraft()) {
            throw new ExamRuleViolation('Only a draft examination can be deleted.');
        }

        DB::transaction(function () use ($exam, $actor): void {
            $exam->questions()->delete();
            $exam->blueprint?->delete();
            $exam->delete();
            $this->audit->record('exam.deleted', 'examination', $exam->uuid, null, null, $actor);
        });
    }
}
