<?php

declare(strict_types=1);

namespace App\Services\Queue;

use Illuminate\Contracts\Foundation\Application;
use Illuminate\Http\Request;
use Illuminate\Queue\ManuallyFailedException;
use Illuminate\Queue\Worker;
use Illuminate\Queue\WorkerOptions;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Sends waiting emails after a page has been delivered to its visitor, for hosting
 * without cron or a permanent queue worker. Only one visit does this at a time, and
 * nothing here may ever break the page. Next to a real worker it finds nothing to do.
 */
class WorkQueueAfterVisit
{
    /** Without a way to finish the response first, the visitor would wait for us. */
    private const SECONDS_WHILE_VISITOR_WAITS = 3;

    private const MAX_MEMORY_BYTES = 160 * 1024 * 1024;

    public function __construct(private readonly Application $app, private readonly string $defaultLocale) {}

    /** @return int number of jobs run */
    public function handle(): int
    {
        $connection = (string) config('queue.default');
        $settings = (array) config("queue.connections.{$connection}");

        if (! config('queue.on_visit') || ($settings['driver'] ?? null) !== 'database' || $this->app->isDownForMaintenance()) {
            return 0;
        }

        $lock = null;
        try {
            $queue = new VisitQueue(
                DB::connection($settings['connection'] ?? null), $settings['table'], $settings['queue'], (int) $settings['retry_after'],
            );
            $queue->setContainer($this->app);
            $queue->setConnectionName($connection);

            if (! $queue->hasAvailableJob()) {
                return 0;
            }

            // Released by the system even if this process is killed.
            $lock = fopen(storage_path('framework/queue-on-visit.lock'), 'c');
            if ($lock === false || ! flock($lock, LOCK_EX | LOCK_NB)) {
                return 0;
            }

            return $this->work($queue, $connection);
        } catch (Throwable $e) {
            report($e);

            return 0;
        } finally {
            if (is_resource($lock)) {
                fclose($lock);
            }
        }
    }

    private function work(VisitQueue $queue, string $connection): int
    {
        $responseSent = function_exists('fastcgi_finish_request') || function_exists('litespeed_finish_request');
        $deadline = microtime(true) + ($responseSent ? (int) config('queue.on_visit_seconds') : self::SECONDS_WHILE_VISITOR_WAITS);
        @set_time_limit((int) config('queue.on_visit_seconds') + 60);
        ignore_user_abort(true);

        $this->forgetVisitor();

        /** @var Worker $worker */
        $worker = $this->app->make('queue.worker');
        $options = new WorkerOptions(backoff: 60, maxTries: 3);
        $done = 0;

        while (microtime(true) < $deadline && memory_get_usage(true) < self::MAX_MEMORY_BYTES && ($job = $queue->pop()) !== null) {
            $error = null;
            try {
                $worker->process($connection, $job, $options);
            } catch (Throwable $error) {
                report($error);   // the worker has already put the job back or marked it failed
            }
            if ($job->hasFailed()) {
                // The queue:work command does this itself; without it the failure would leave no trace.
                $this->app->make('queue.failer')->log(
                    $connection, $job->getQueue(), $job->getRawBody(), $error ?? new ManuallyFailedException,
                );
            }
            $done++;
        }

        return $done;
    }

    /** Jobs run as the system, as in a real worker: not as this visitor nor in their language. */
    private function forgetVisitor(): void
    {
        $this->app->setLocale($this->defaultLocale);
        $this->app->instance('request', Request::create((string) config('app.url')));

        // The session was saved with the response, so this empties only our copy of it.
        if ($this->app->resolved('session.store')) {
            $this->app->make('session.store')->flush();
        }
        if ($this->app->resolved('auth')) {
            $this->app->make('auth')->forgetGuards();
        }
    }
}
