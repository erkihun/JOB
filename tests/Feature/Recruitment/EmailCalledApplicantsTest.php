<?php

declare(strict_types=1);

use App\Actions\Exams\AssignApplicantsToScheduleAction;
use App\Enums\ApplicationStatus;
use App\Enums\ExamInterviewType;
use App\Jobs\SendApplicantNotificationJob;
use App\Models\ApplicantNotification;
use App\Models\ExamInterviewApplicant;
use App\Models\ExamInterviewSchedule;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Support\Facades\Queue;

beforeEach(function (): void {
    $this->seed(RolesAndPermissionsSeeder::class);
    Queue::fake();
    $this->travelTo('2026-10-01 12:00:00');
    $this->admin = User::factory()->admin()->create(['preferred_locale' => 'am']);

    // One exam for two positions: two people called to the first, one to the second, one not called yet.
    $this->vacancies = collect(range(1, 2))->map(fn () => lifecycleVacancy('2026-09-01', '2026-09-28'));
    $this->schedules = $this->vacancies->map(fn ($vacancy) => ExamInterviewSchedule::create([
        'vacancy_id' => $vacancy->id, 'title' => 'Joint exam', 'type' => ExamInterviewType::Exam,
        'date' => '2026-10-06', 'start_time' => '09:00', 'end_time' => '11:00', 'venue' => 'Hall A', 'created_by' => $this->admin->id,
    ]));
    $this->called = collect([0, 0, 1])->map(function (int $i) {
        $application = lifecycleApplication($this->vacancies[$i], ApplicationStatus::PassedScreening);
        $application->applicant->update(['preferred_locale' => 'am']);
        app(AssignApplicantsToScheduleAction::class)->handle($this->schedules[$i], [$application]);

        return $application;
    });
    $this->waiting = lifecycleApplication($this->vacancies[0], ApplicationStatus::PassedScreening);
    ApplicantNotification::query()->delete();   // only count what the button sends

    $this->send = fn () => $this->actingAs($this->admin)->from(route('admin.schedules.index'))
        ->post(route('admin.schedules.email-called'), ['session_ids' => [$this->schedules[0]->id]]);
});

test('everyone called to the session, in every position, is emailed once', function (): void {
    ($this->send)()->assertRedirect(route('admin.schedules.index'))->assertSessionHas('success', fn ($m) => str_contains($m, '3'));

    $sent = ApplicantNotification::all();
    expect($sent->pluck('application_id')->sort()->values()->all())->toBe($this->called->pluck('id')->sort()->values()->all())
        ->and($sent->pluck('channel')->unique()->all())->toBe(['email'])
        ->and($sent[0]->message)->toContain('26 መስከረም 2019')->toContain('ከጠዋቱ 3:00')->toContain('Hall A');
    Queue::assertPushed(SendApplicantNotificationJob::class, 6);   // the 3 calls and these 3 emails
});

test('people with a result, or who withdrew, are not emailed', function (): void {
    ExamInterviewApplicant::where('application_id', $this->called[0]->id)->update(['status' => 'absent']);
    $this->called[1]->update(['status' => ApplicationStatus::Withdrawn]);

    ($this->send)();

    expect(ApplicantNotification::sole()->application_id)->toBe($this->called[2]->id);
});

test('someone whose screening decision was reversed after the call is not emailed', function (): void {
    $this->called[0]->update(['status' => ApplicationStatus::UnderReview]);
    $this->called[1]->update(['status' => ApplicationStatus::FailedScreening]);
    $this->actingAs($this->admin)->get(route('admin.schedules.index'))->assertOk()->assertSee('1 የተጠራ አመልካች');

    ($this->send)();

    expect(ApplicantNotification::sole()->application_id)->toBe($this->called[2]->id);
});

test('a second click does not send the emails twice', function (): void {
    ($this->send)();
    ($this->send)()->assertSessionHas('warning', fn ($m) => str_contains($m, 'Joint exam'));
    expect(ApplicantNotification::count())->toBe(3);

    $this->travel(11)->minutes();
    ($this->send)()->assertSessionHas('success');
    expect(ApplicantNotification::count())->toBe(6);
});

test('a past session sends nothing', function (): void {
    $this->travelTo('2026-10-07 12:00:00');
    ($this->send)()->assertSessionHas('warning');

    expect(ApplicantNotification::count())->toBe(0);
});

test('the button is on the schedules page for people who may call applicants only', function (): void {
    foreach ([[], ['view' => 'list']] as $query) {
        $this->actingAs($this->admin)->get(route('admin.schedules.index', $query))->assertOk()
            ->assertSee('ለሁሉም በኢሜል አሳውቅ')->assertSee('3 የተጠሩ አመልካቾች');
    }

    $officer = User::factory()->create();
    $officer->assignRole('interview_officer');   // may call to interviews, not to exams
    $this->flushSession();
    $this->actingAs($officer)->get(route('admin.schedules.index'))->assertOk()->assertDontSee($this->schedules[0]->id.'" x-model="chosen"', false);
    $this->actingAs($officer)->post(route('admin.schedules.email-called'), ['session_ids' => [$this->schedules[0]->id]])->assertForbidden();
    expect(ApplicantNotification::count())->toBe(0);
});
