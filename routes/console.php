<?php

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Schedule;

// Heartbeat so the system health page can tell whether the scheduler (cron) runs.
Schedule::call(function (): void {
    Cache::put('scheduler.heartbeat', now()->getTimestamp(), 3600);
})->name('scheduler-heartbeat')->everyMinute();

// Shared hosting has no long-running workers: drain the database queue every minute.
if (config('profile.queue_via_scheduler')) {
    Schedule::command('queue:work --stop-when-empty --max-time=50 --tries=3')
        ->name('queue-drain')
        ->everyMinute()
        ->withoutOverlapping(5);
}

// Remove old import files and personal row data (school profile only; a no-op elsewhere).
Schedule::command('imports:prune')->name('imports-prune')->dailyAt('02:30');

// Hand in any exam attempt whose time ran out, even if the candidate's browser is gone (school profile only; a no-op elsewhere).
Schedule::command('exams:sweep')->name('exams-sweep')->everyMinute()->withoutOverlapping(5);
