<?php

namespace App\Domain\Exams\Support;

use App\Domain\Exams\Models\Examination;
use Illuminate\Support\Carbon;

/** All deadline arithmetic in one place. The server clock decides; browsers only count down. */
final class ExamClock
{
    /** started + duration + extension, capped at the closing time only when the exam has a hard close. */
    public static function deadline(Examination $exam, Carbon $startedAt, int $extensionMinutes = 0): Carbon
    {
        $deadline = $startedAt->copy()->addMinutes($exam->duration_minutes + $extensionMinutes);

        if ($exam->hard_close && $exam->closes_at !== null && $deadline->gt($exam->closes_at)) {
            return $exam->closes_at->copy();
        }

        return $deadline;
    }

    /** How long after the deadline an in-flight save is still accepted. */
    public static function graceSeconds(): int
    {
        return (int) config('exams.grace_seconds', 10);
    }
}
