<?php

declare(strict_types=1);

use App\Actions\Notifications\SendApplicantNotificationAction;
use App\Enums\NotificationType;
use App\Jobs\RunBackupJob;
use App\Models\Applicant;
use App\Models\ApplicantNotification;
use App\Models\User;
use App\Notifications\PasswordResetOtpNotification;
use App\Services\Queue\WorkQueueAfterVisit;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Queue\Events\JobProcessing;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;

beforeEach(function (): void {
    useOwnStorageFolder();
    $this->seed(RolesAndPermissionsSeeder::class);
    config(['queue.default' => 'database', 'queue.on_visit' => true, 'mail.default' => 'array']);
    $this->visit = fn (): int => app(WorkQueueAfterVisit::class)->handle();
    $this->email = fn () => app(SendApplicantNotificationAction::class)
        ->handle(Applicant::factory()->create(), NotificationType::General, ['message' => 'Hello'], channel: 'email');
});

test('waiting emails are sent after a visit', function (): void {
    ($this->email)();
    ($this->email)();
    expect(DB::table('jobs')->count())->toBe(2);

    expect(($this->visit)())->toBe(2)
        ->and(DB::table('jobs')->count())->toBe(0)
        ->and(DB::table('failed_jobs')->count())->toBe(0)
        ->and(ApplicantNotification::pluck('status')->unique()->all())->toBe(['sent'])
        ->and(($this->visit)())->toBe(0);
});

test('verification codes go first and backups are left for a real worker', function (): void {
    RunBackupJob::dispatch('00000000-0000-0000-0000-000000000000');
    ($this->email)();
    User::factory()->create()->notify(new PasswordResetOtpNotification('123456', PasswordResetOtpNotification::PURPOSE_VERIFY));

    $order = [];
    Event::listen(JobProcessing::class, function (JobProcessing $event) use (&$order): void {
        $order[] = class_basename($event->job->resolveName());
    });

    expect(($this->visit)())->toBe(2)
        ->and($order)->toBe(['PasswordResetOtpNotification', 'SendApplicantNotificationJob'])
        ->and(DB::table('jobs')->sole()->payload)->toContain('RunBackupJob');
});

test('jobs do not run as the visitor nor in the visitor\'s language', function (): void {
    $default = app()->getLocale();
    dispatch(fn () => Cache::put('seen', [auth()->id(), app()->getLocale(), request()->ip()]));

    $this->actingAs(User::factory()->create());
    app(WorkQueueAfterVisit::class);
    app()->setLocale($default === 'am' ? 'en' : 'am');
    (new WorkQueueAfterVisit(app(), $default))->handle();

    expect(Cache::get('seen')[0])->toBeNull()
        ->and(Cache::get('seen')[1])->toBe($default);
});

test('a job that fails is kept for a later try and does not stop the others', function (): void {
    dispatch(function (): void {
        throw new RuntimeException('mail server is away');
    });
    ($this->email)();

    expect(($this->visit)())->toBe(2)
        ->and(ApplicantNotification::sole()->status)->toBe('sent')
        ->and((int) DB::table('jobs')->sole()->attempts)->toBe(1)
        ->and(($this->visit)())->toBe(0);   // not before its waiting time

    foreach ([1, 2] as $again) {
        $this->travel(61)->seconds();
        expect(($this->visit)())->toBe(1);
    }
    expect(DB::table('jobs')->count())->toBe(0)->and(DB::table('failed_jobs')->count())->toBe(1);
});

test('only one visit works the queue at a time, and it can be switched off', function (): void {
    ($this->email)();

    $other = fopen(storage_path('framework/queue-on-visit.lock'), 'c');
    flock($other, LOCK_EX);
    expect(($this->visit)())->toBe(0);
    fclose($other);

    config(['queue.on_visit' => false]);
    expect(($this->visit)())->toBe(0);

    config(['queue.on_visit' => true]);
    expect(($this->visit)())->toBe(1);
});
