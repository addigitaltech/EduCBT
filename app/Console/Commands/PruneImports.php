<?php

namespace App\Console\Commands;

use App\Domain\School\Imports\ImportService;
use App\Support\Profile\Profile;
use Illuminate\Console\Command;

class PruneImports extends Command
{
    protected $signature = 'imports:prune';

    protected $description = 'Remove uploaded import files and personal row data after the retention period';

    public function handle(ImportService $service): int
    {
        if (! Profile::current()->isSchool()) {
            $this->info('Imports exist only in the school profile. Nothing to do.');

            return self::SUCCESS;
        }

        $count = $service->prune();
        $this->info("Cleaned {$count} import(s).");

        return self::SUCCESS;
    }
}
