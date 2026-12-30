<?php

declare(strict_types=1);

use App\Actions\Notifications\SendApplicantNotificationAction;
use App\Enums\ExamInterviewType;
use App\Enums\NotificationType;
use App\Exports\AuditLogReportExport;
use App\Models\Applicant;
use App\Models\ApplicantNotification;
use App\Models\AuditLog;
use App\Models\ExamInterviewSchedule;
use App\Models\User;
use App\Models\Vacancy;
use App\Notifications\TemplatedApplicantNotification;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Support\Facades\Validator;

beforeEach(function (): void {
    $this->seed(RolesAndPermissionsSeeder::class);
    $this->admin = User::factory()->admin()->create(['preferred_locale' => 'am']);
    $this->travelTo('2026-12-31 09:00:00');
});

test('the Amharic calendar pages through Ethiopian months', function (): void {
    foreach (['2026-12-10' => 'የመጀመሪያ ቀን', '2027-01-08' => 'የመጨረሻ ቀን', '2027-01-09' => 'የጥር ፈተና'] as $date => $title) {
        ExamInterviewSchedule::create([
            'vacancy_id' => Vacancy::factory()->create()->id, 'title' => $title, 'type' => ExamInterviewType::Exam,
            'date' => $date, 'start_time' => '09:00', 'venue' => 'Hall', 'created_by' => $this->admin->id,
        ]);
    }
    $total = trans_choice('messages.sessions_this_month', 2, ['count' => 2], 'am');

    $this->actingAs($this->admin)->get(route('admin.schedules.index'))->assertOk()
        ->assertSee('ታህሳስ 2019')->assertSee('የመጀመሪያ ቀን')->assertSee('የመጨረሻ ቀን')->assertSee($total)
        ->assertSee('month=2026-12-09')->assertSee('month=2027-01-09');
    $this->get(route('admin.schedules.index', ['month' => '2027-01-09']))->assertOk()
        ->assertSee('ጥር 2019')->assertSee('የጥር ፈተና');

    // The same link opens the Gregorian month for an English user.
    $this->admin->update(['preferred_locale' => 'en']);
    $this->flushSession();
    $this->actingAs($this->admin->fresh())->get(route('admin.schedules.index', ['month' => '2027-01-09']))->assertOk()->assertSee('January 2027');
});

test('Amharic forms offer the Ethiopian clock and still submit 24-hour times', function (): void {
    $this->actingAs($this->admin)->get(route('admin.schedules.create'))->assertOk()
        ->assertSee('ከጠዋቱ 3 ሰዓት')->assertDontSee('type="time"', false)->assertDontSee('type="date"', false);
    $this->get(route('admin.audit-logs.index'))->assertOk()->assertDontSee('type="date"', false);
});

test('messages carry Ethiopian dates, and older ones are shown and sent that way too', function (): void {
    $applicant = Applicant::factory()->create(['preferred_locale' => 'am']);
    $sent = app(SendApplicantNotificationAction::class)->handle($applicant, NotificationType::ExamInvitation, [
        'date' => '2027-01-02', 'time' => '09:00:00', 'venue' => 'Hall',
    ]);
    expect($sent->message)->toContain('24 ታህሳስ 2019')->toContain('ከጠዋቱ 3:00 ሰዓት')->not->toContain('2027-01-02');

    $old = ApplicantNotification::create([
        'applicant_id' => $applicant->id, 'type' => NotificationType::ExamInvitation, 'channel' => 'email',
        'subject' => 'ጥሪ', 'message' => 'ቀን፦ 2027-01-02 | ሰዓት፦ 09:00:00', 'status' => 'pending',
    ]);
    expect($old->textFor('am'))->toBe('ቀን፦ 24 ታህሳስ 2019 | ሰዓት፦ ከጠዋቱ 3:00 ሰዓት')
        ->and((new TemplatedApplicantNotification($old))->toMail($applicant->user)->introLines[0])->toContain('24 ታህሳስ 2019')
        ->and($old->fresh()->message)->toContain('2027-01-02');   // the stored record is untouched
});

test('reports and validation limits follow the language', function (): void {
    AuditLog::query()->delete();
    $this->travelTo('2026-12-31 13:30:00');
    AuditLog::create(['action' => 'test', 'module' => 'test', 'created_at' => now()]);
    $limit = fn () => Validator::make(['d' => '2020-01-01'], ['d' => 'date|after_or_equal:2027-01-02'])->errors()->first('d');

    app()->setLocale('am');
    expect((new AuditLogReportExport)->collection()->first()[0])->toBe('22 ታህሳስ 2019 ከቀኑ 7:30 ሰዓት')
        ->and($limit())->toContain('24 ታህሳስ 2019');
    app()->setLocale('en');
    expect((new AuditLogReportExport)->collection()->first()[0])->toBe('2026-12-31 13:30:00')
        ->and($limit())->toContain('2027-01-02');
});
