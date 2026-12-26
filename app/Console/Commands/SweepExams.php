<?php

namespace App\Console\Commands;

use App\Domain\Exams\Actions\AttemptRunner;
use App\Support\Profile\Profile;
use Illuminate\Console\Command;

class SweepExams extends Command
{
    protected $signature = 'exams:sweep';

    protected $description = 'Submit every examination attempt that ran out of time (school profile only; a no-op elsewhere).';

    public function handle(AttemptRunner $runner): int
    {
        if (! Profile::current()->isSchool()) {
            return self::SUCCESS;
        }

        $count = $runner->sweepExpired();

        if ($count > 0) {
            $this->info("Submitted {$count} attempt(s) that ran out of time.");
        }

        return self::SUCCESS;
    }
}
