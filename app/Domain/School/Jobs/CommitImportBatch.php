<?php

namespace App\Domain\School\Jobs;

use App\Domain\Identity\Models\User;
use App\Domain\School\Imports\ImportService;
use App\Domain\School\Models\ImportBatch;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/** Saves a validated import in the background. Safe to retry: a finished batch is left alone. */
class CommitImportBatch implements ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public int $timeout = 600;

    public function __construct(public int $batchId, public int $actorId) {}

    public function handle(ImportService $service): void
    {
        $batch = ImportBatch::query()->find($this->batchId);
        $actor = User::query()->find($this->actorId);

        if ($batch === null || $actor === null) {
            return;
        }

        $service->commit($batch, $actor);
    }
}
