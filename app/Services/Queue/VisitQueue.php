<?php

declare(strict_types=1);

namespace App\Services\Queue;

use App\Jobs\RestoreBackupJob;
use App\Jobs\RunBackupJob;
use App\Notifications\PasswordResetOtpNotification;
use Illuminate\Database\Query\Builder;
use Illuminate\Queue\DatabaseQueue;
use Illuminate\Queue\Jobs\DatabaseJobRecord;

/**
 * The database queue as seen by a page visit: backups are left for a real worker (they
 * may run for an hour), and verification codes, which expire, go before other emails.
 */
class VisitQueue extends DatabaseQueue
{
    public function hasAvailableJob(): bool
    {
        return $this->availableJobs($this->getQueue(null))->exists();
    }

    protected function getNextAvailableJob($queue): ?DatabaseJobRecord
    {
        $job = $this->availableJobs($this->getQueue($queue))
            ->lock($this->getLockForPopping())
            ->orderByRaw('case when payload like ? then 0 else 1 end', ['%'.class_basename(PasswordResetOtpNotification::class).'%'])
            ->orderBy('id')
            ->first();

        return $job ? new DatabaseJobRecord((object) $job) : null;
    }

    private function availableJobs(string $queue): Builder
    {
        return $this->database->table($this->table)
            ->where('queue', $queue)
            ->where(function (Builder $query): void {
                $this->isAvailable($query);
                $this->isReservedButExpired($query);
            })
            ->where('payload', 'not like', '%'.class_basename(RunBackupJob::class).'%')
            ->where('payload', 'not like', '%'.class_basename(RestoreBackupJob::class).'%');
    }
}
