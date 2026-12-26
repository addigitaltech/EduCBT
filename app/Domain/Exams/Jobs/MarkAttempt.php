<?php

namespace App\Domain\Exams\Jobs;

use App\Domain\Exams\Actions\ObjectiveMarker;
use App\Domain\Exams\Models\ExamAttempt;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/** Marks a submitted attempt in the background. Safe to retry: marking an attempt twice changes nothing. */
class MarkAttempt implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public function __construct(public int $attemptId) {}

    public function handle(ObjectiveMarker $marker): void
    {
        $attempt = ExamAttempt::query()->find($this->attemptId);

        if ($attempt !== null) {
            $marker->mark($attempt);
        }
    }

    public function failed(\Throwable $e): void
    {
        ExamAttempt::query()->whereKey($this->attemptId)->update(['marking_status' => 'failed']);
    }
}
