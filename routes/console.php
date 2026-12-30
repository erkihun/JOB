<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Records announcements that opened / closed according to their dates (see
// RECRUITMENT_LIFECYCLE_RULES.md). Effective state never depends on this run.
Schedule::command('recruitment:sync-statuses')->everyFifteenMinutes()->withoutOverlapping()->onOneServer();
Schedule::command('backups:dispatch-due')->everyMinute()->withoutOverlapping()->onOneServer();

// Applicant emails (screening, invitations, results) are queued. Working the queue
// from the scheduler delivers them even where no permanent worker is running; next
// to a Supervisor worker it simply finds nothing to do. The lock outlives the
// longest job (a 60 minute backup) but not a crashed run.
Schedule::command('queue:work', [
    '--queue='.implode(',', array_unique(['default', (string) config('backup.queue', 'default')])),
    '--stop-when-empty', '--max-time=55', '--tries=3', '--backoff=60',
])->name('queue-work')->everyMinute()->withoutOverlapping(70)->runInBackground();
