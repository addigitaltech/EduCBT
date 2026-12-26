<?php

namespace App\Domain\Exams\Support;

use App\Domain\Exams\Models\ExamActivityLog;
use App\Domain\Exams\Models\ExamAttempt;
use Illuminate\Database\UniqueConstraintViolationException;

/** Writes the activity trail of an attempt. A deterrent and an audit signal, not proof of anything. */
final class ActivityLogger
{
    /** @param array<string, mixed>|null $payload */
    public function log(ExamAttempt $attempt, string $type, ?array $payload = null, ?string $clientEventId = null, ?string $clientTime = null): void
    {
        // Look first, so a browser retry never causes a database error (which would abort a surrounding transaction).
        if ($clientEventId !== null && ExamActivityLog::query()->where('attempt_id', $attempt->id)->where('client_event_id', $clientEventId)->exists()) {
            return;
        }

        try {
            ExamActivityLog::query()->create([
                'attempt_id' => $attempt->id,
                'client_event_id' => $clientEventId,
                'occurred_at' => now(),
                'client_time' => $clientTime !== null ? rescue(fn () => \Illuminate\Support\Carbon::parse($clientTime), null, false) : null,
                'event_type' => $type,
                'payload_json' => $payload,
            ]);
        } catch (UniqueConstraintViolationException) {
            // The browser retried an event the server already has.
        }
    }
}
