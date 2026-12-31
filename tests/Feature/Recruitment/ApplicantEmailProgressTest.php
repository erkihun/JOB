<?php

declare(strict_types=1);

use App\Actions\Exams\AssignApplicantsToScheduleAction;
use App\Enums\ApplicationStatus;
use App\Enums\ExamInterviewType;
use App\Models\ApplicantNotification;
use App\Models\ExamInterviewSchedule;
use App\Models\User;
use App\Services\Queue\WorkQueueAfterVisit;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

beforeEach(function (): void {
    useOwnStorageFolder();
    $this->seed(RolesAndPermissionsSeeder::class);
    $this->travelTo('2026-10-01 12:00:00');
    $this->admin = User::factory()->admin()->create(['preferred_locale' => 'am']);
    $vacancy = lifecycleVacancy('2026-09-01', '2026-09-28');
    $this->schedule = ExamInterviewSchedule::create([
        'vacancy_id' => $vacancy->id, 'title' => 'Exam', 'type' => ExamInterviewType::Exam,
        'date' => '2026-10-06', 'start_time' => '09:00', 'end_time' => '11:00', 'venue' => 'Hall A', 'created_by' => $this->admin->id,
    ]);
    foreach (range(1, 3) as $i) {
        app(AssignApplicantsToScheduleAction::class)->handle($this->schedule, [lifecycleApplication($vacancy, ApplicationStatus::PassedScreening)]);
    }

    // Older emails, sent or failed, are not part of what the button sends.
    ApplicantNotification::query()->update(['channel' => 'email', 'status' => 'failed']);
    $this->travel(1)->hours();
    config(['queue.default' => 'database', 'queue.on_visit' => true, 'mail.default' => 'array']);

    $this->press = fn () => $this->actingAs($this->admin)->from(route('admin.schedules.index'))
        ->post(route('admin.schedules.email-called'), ['session_ids' => [$this->schedule->id]]);
    $this->progress = fn (): array => $this->actingAs($this->admin)->getJson(route('admin.schedules.email-progress'))->assertOk()->json();
});

test('the page counts the emails of this sending as they go out', function (): void {
    $this->actingAs($this->admin)->get(route('admin.schedules.index'))->assertOk()->assertDontSee('email-progress-title');

    ($this->press)()->assertSessionHas('success');
    expect(($this->progress)())->toBe(['total' => 3, 'sent' => 0, 'waiting' => 3, 'failed' => 0]);
    foreach (['admin.schedules.index', 'admin.schedules.bulk-invite'] as $page) {
        $this->get(route($page))->assertOk()->assertSee('email-progress-title')->assertSee('ከ3 ውስጥ 0 ተልኳል');
    }

    app(WorkQueueAfterVisit::class)->handle();
    expect(($this->progress)())->toBe(['total' => 3, 'sent' => 3, 'waiting' => 0, 'failed' => 0]);
    $this->get(route('admin.schedules.index'))->assertOk()->assertDontSee('email-progress-title');
});

test('an email that failed for good is counted as failed, and one with tries left as waiting', function (): void {
    ($this->press)();
    ApplicantNotification::where('status', 'pending')->limit(1)->update(['status' => 'failed']);
    expect(($this->progress)())->toBe(['total' => 3, 'sent' => 0, 'waiting' => 3, 'failed' => 0]);

    DB::table('jobs')->orderBy('id')->limit(1)->delete();
    expect(($this->progress)())->toBe(['total' => 3, 'sent' => 0, 'waiting' => 2, 'failed' => 1]);
});

test('the count survives a cleared cache', function (): void {
    ($this->press)();
    Cache::flush();

    expect(($this->progress)())->toBe(['total' => 3, 'sent' => 0, 'waiting' => 3, 'failed' => 0]);
});

test('only people who may call applicants see the progress', function (): void {
    $viewer = User::factory()->create();
    $viewer->assignRole('report_viewer');

    $this->actingAs($viewer)->getJson(route('admin.schedules.email-progress'))->assertForbidden();
});
