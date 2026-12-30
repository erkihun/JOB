<?php

declare(strict_types=1);

use App\Enums\ApplicationStatus;
use App\Enums\ExamInterviewType;
use App\Enums\NotificationType;
use App\Models\ApplicantNotification;
use App\Models\ExamInterviewApplicant;
use App\Models\ExamInterviewSchedule;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;

beforeEach(function (): void {
    $this->seed(RolesAndPermissionsSeeder::class);
    $this->travelTo('2026-10-01 12:00:00');
    $this->vacancy = lifecycleVacancy('2026-09-01', '2026-09-28');
    $this->application = lifecycleApplication($this->vacancy, ApplicationStatus::ShortlistedExam);
    $this->message = fn (NotificationType $type, string $text, $application = null) => ApplicantNotification::create([
        'applicant_id' => $this->application->applicant_id, 'application_id' => ($application ?? $this->application)->id,
        'type' => $type, 'channel' => 'email', 'subject' => $text, 'message' => $text, 'status' => 'sent',
    ]);
    $this->call = fn (ExamInterviewType $type) => ExamInterviewApplicant::create([
        'application_id' => $this->application->id, 'status' => 'invited',
        'schedule_id' => ExamInterviewSchedule::create([
            'vacancy_id' => $this->vacancy->id, 'title' => $type->value, 'type' => $type, 'date' => '2026-10-06', 'start_time' => '09:00',
            'end_time' => '11:00', 'venue' => 'Hall A', 'created_by' => User::factory()->admin()->create()->id,
        ])->id,
    ]);
    $this->shown = fn (): array => ApplicantNotification::withoutOutdatedCalls()->orderBy('created_at')->orderBy('id')->pluck('message')->all();
});

test('an applicant sees only the latest message about the exam date', function (): void {
    ($this->call)(ExamInterviewType::Exam);
    ($this->message)(NotificationType::ScreeningPassed, 'You passed screening');
    ($this->message)(NotificationType::ExamInvitation, 'First exam date');
    ($this->message)(NotificationType::ExamInvitation, 'Second exam date');   // within the same second
    $this->travel(1)->hours();
    ($this->message)(NotificationType::ScheduleChanged, 'Changed exam date');
    expect(($this->shown)())->toBe(['You passed screening', 'Changed exam date']);

    $this->travel(1)->hours();
    ($this->message)(NotificationType::ExamInvitation, 'Final exam date');

    $user = $this->application->applicant->user;
    $user->assignRole('applicant');
    foreach ([route('applicant.dashboard'), route('applicant.applications.show', $this->application), route('applicant.notifications.index')] as $page) {
        $this->actingAs($user)->get($page)->assertOk()->assertSee('Final exam date')->assertSee('You passed screening')
            ->assertDontSee('First exam date')->assertDontSee('Second exam date')->assertDontSee('Changed exam date');
    }

    // Nothing is deleted, and hidden messages do not stay unread.
    expect(ApplicantNotification::count())->toBe(5)->and(ApplicantNotification::whereNull('read_at')->count())->toBe(0);
});

test('each application keeps its own latest message', function (): void {
    $other = lifecycleApplication(lifecycleVacancy('2026-09-01', '2026-09-28'), ApplicationStatus::ShortlistedExam, $this->application->applicant);
    ($this->message)(NotificationType::ExamInvitation, 'Position A');
    $this->travel(1)->hours();
    ($this->message)(NotificationType::ExamInvitation, 'Position B', $other);

    expect(($this->shown)())->toBe(['Position A', 'Position B']);
});

test('someone called to two sessions keeps the message of each, without repeats', function (): void {
    ($this->call)(ExamInterviewType::Exam);
    ($this->call)(ExamInterviewType::Practical);
    foreach (['Written exam', 'Practical test', 'Written exam'] as $text) {
        ($this->message)(NotificationType::ExamInvitation, $text);
        $this->travel(1)->hours();
    }

    expect(($this->shown)())->toBe(['Practical test', 'Written exam']);
});
