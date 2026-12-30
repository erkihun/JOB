<?php

declare(strict_types=1);

namespace App\Services\Notifications;

use App\Jobs\SendApplicantNotificationJob;
use App\Models\ApplicantNotification;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/** How many emails of the latest mass sending to applicants have gone out. */
class ApplicantEmailProgress
{
    private const SINCE = 'applicant-emails-since';

    /** Call before preparing many emails. A sending that is still going on is continued. */
    public function start(): void
    {
        if ($this->queued() === 0 || ! Cache::has(self::SINCE)) {
            Cache::put(self::SINCE, now()->toDateTimeString(), now()->addDay());
        }
    }

    /** @return array{total: int, sent: int, waiting: int, failed: int} */
    public function read(): array
    {
        $queued = $this->queued();
        $emails = ApplicantNotification::query()->where('channel', 'email');
        // The cache may have been cleared meanwhile: then count from the oldest email still waiting.
        $since = Cache::get(self::SINCE) ?? ($queued > 0 ? (clone $emails)->where('status', 'pending')->min('created_at') : null);

        if ($since === null) {
            return ['total' => 0, 'sent' => 0, 'waiting' => 0, 'failed' => 0];
        }

        $emails->where('created_at', '>=', $since);
        $total = (clone $emails)->count();
        $sent = $emails->where('status', 'sent')->count();
        // An email that failed once is still waiting while it has tries left.
        $waiting = min($queued, $total - $sent);

        return ['total' => $total, 'sent' => $sent, 'waiting' => $waiting, 'failed' => $total - $sent - $waiting];
    }

    private function queued(): int
    {
        $settings = (array) config('queue.connections.'.config('queue.default'));

        return ($settings['driver'] ?? null) !== 'database' ? 0 : DB::connection($settings['connection'] ?? null)
            ->table($settings['table'])
            ->where('payload', 'like', '%'.class_basename(SendApplicantNotificationJob::class).'%')
            ->count();
    }
}
