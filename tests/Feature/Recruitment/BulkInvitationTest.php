<?php

declare(strict_types=1);

use App\Actions\Exams\AssignApplicantsToScheduleAction;
use App\Enums\ApplicationStatus;
use App\Enums\ExamInterviewType;
use App\Enums\NotificationType;
use App\Models\Applicant;
use App\Models\ApplicantNotification;
use App\Models\ExamInterviewApplicant;
use App\Models\ExamInterviewSchedule;
use App\Models\User;
use App\Models\Vacancy;
use App\Services\Recruitment\RecruitmentTimelineService;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Queue;

beforeEach(function (): void {
    $this->seed(RolesAndPermissionsSeeder::class);
    Queue::fake();
    $this->travelTo('2026-10-01 12:00:00');
    $this->admin = User::factory()->admin()->create();
});

/** A joint session: one schedule per vacancy with the same title, date, time and venue. */
function jointSession(iterable $vacancies, array $overrides = []): Collection
{
    return collect($vacancies)->map(fn (Vacancy $vacancy) => ExamInterviewSchedule::create($overrides + [
        'vacancy_id' => $vacancy->id, 'title' => 'Joint exam', 'type' => ExamInterviewType::Exam,
        'date' => '2026-10-06', 'start_time' => '09:00', 'end_time' => '11:00', 'venue' => 'Hall A',
        'created_by' => test()->admin->id,
    ]))->values();
}

test('everyone who passed screening is invited across all selected positions at once', function (): void {
    $vacancies = collect(range(1, 3))->map(fn () => lifecycleVacancy('2026-09-01', '2026-09-28'));
    $passed = $vacancies->flatMap(fn ($v) => [
        lifecycleApplication($v, ApplicationStatus::PassedScreening),
        lifecycleApplication($v, ApplicationStatus::PassedScreening),
    ]);
    $failed = lifecycleApplication($vacancies[0], ApplicationStatus::FailedScreening);
    $schedules = jointSession($vacancies);

    $this->actingAs($this->admin)
        ->post(route('admin.schedules.bulk-invite.store'), ['schedule_ids' => $schedules->pluck('id')->all()])
        ->assertSessionHasNoErrors()
        ->assertRedirect(route('admin.schedules.bulk-invite'))
        ->assertSessionHas('success');

    expect(ExamInterviewApplicant::count())->toBe(6)
        ->and(ApplicantNotification::where('type', 'exam_invitation')->count())->toBe(6)
        ->and($failed->refresh()->status)->toBe(ApplicationStatus::FailedScreening);

    foreach ($passed as $application) {
        $record = ExamInterviewApplicant::where('application_id', $application->id)->sole();
        expect($record->schedule->vacancy_id)->toBe($application->vacancy_id)
            ->and($application->refresh()->status)->toBe(ApplicationStatus::ShortlistedExam);
    }
});

test('only the selected positions are invited', function (): void {
    $a = lifecycleVacancy('2026-09-01', '2026-09-28');
    $b = lifecycleVacancy('2026-09-01', '2026-09-28');
    lifecycleApplication($a, ApplicationStatus::PassedScreening);
    $left = lifecycleApplication($b, ApplicationStatus::PassedScreening);
    [$first] = jointSession([$a, $b]);

    $this->actingAs($this->admin)->post(route('admin.schedules.bulk-invite.store'), ['schedule_ids' => [$first->id]]);

    expect(ExamInterviewApplicant::count())->toBe(1)
        ->and($left->refresh()->status)->toBe(ApplicationStatus::PassedScreening);
});

test('inviting again adds only newcomers and never re-invites someone who already sat the exam', function (): void {
    $vacancy = lifecycleVacancy('2026-09-01', '2026-09-28');
    $absent = lifecycleApplication($vacancy, ApplicationStatus::PassedScreening);
    [$old] = jointSession([$vacancy], ['title' => 'First sitting', 'date' => '2026-10-05']);
    app(AssignApplicantsToScheduleAction::class)->handle($old, [$absent])->first()->update(['status' => 'absent']);
    $new = lifecycleApplication($vacancy, ApplicationStatus::PassedScreening);
    [$schedule] = jointSession([$vacancy]);

    foreach (range(1, 2) as $_) {
        $this->actingAs($this->admin)->post(route('admin.schedules.bulk-invite.store'), ['schedule_ids' => [$schedule->id]])
            ->assertSessionHasNoErrors();
    }

    expect($schedule->assignedApplicants()->pluck('application_id')->all())->toBe([$new->id]);
});

test('a conflicting applicant is reported and does not stop the others', function (): void {
    $a = lifecycleVacancy('2026-09-01', '2026-09-28');
    $b = lifecycleVacancy('2026-09-01', '2026-09-28');
    $both = Applicant::factory()->create();
    lifecycleApplication($a, ApplicationStatus::PassedScreening, $both);
    $second = lifecycleApplication($b, ApplicationStatus::PassedScreening, $both);
    lifecycleApplication($b, ApplicationStatus::PassedScreening);
    // Two different exams of separate announcements at the same time.
    $schedules = jointSession([$a])->merge(jointSession([$b], ['title' => 'Another exam', 'venue' => 'Hall B']));

    $this->actingAs($this->admin)->followingRedirects()
        ->post(route('admin.schedules.bulk-invite.store'), ['schedule_ids' => $schedules->pluck('id')->all()])
        ->assertOk()
        ->assertSee($second->reference_number)
        ->assertSee(__('recruitment.errors.schedule_conflict'));

    expect(ExamInterviewApplicant::count())->toBe(2)
        ->and($second->refresh()->status)->toBe(ApplicationStatus::PassedScreening);
});

/** Another position of the same announcement and institution. */
function siblingVacancy(Vacancy $vacancy): Vacancy
{
    return Vacancy::factory()->for($vacancy->announcement, 'announcement')->create(['institution_id' => $vacancy->institution_id]);
}

test('someone who passed for several positions is called only for the one they applied to first', function (): void {
    $a = lifecycleVacancy('2026-09-01', '2026-09-28');
    $b = siblingVacancy($a);
    $both = Applicant::factory()->create();
    $later = lifecycleApplication($a, ApplicationStatus::PassedScreening, $both);
    $first = lifecycleApplication($b, ApplicationStatus::PassedScreening, $both);
    $later->update(['submitted_at' => '2026-09-10']);
    $first->update(['submitted_at' => '2026-09-05']);
    lifecycleApplication($a, ApplicationStatus::PassedScreening);
    // Different days, so only the one-call rule can keep them apart.
    $ids = [jointSession([$a])[0]->id, jointSession([$b], ['date' => '2026-10-08'])[0]->id];

    $this->actingAs($this->admin)->get(route('admin.schedules.bulk-invite'))->assertOk()->assertSee(__('messages.bulk_invite_multi'));
    $this->actingAs($this->admin)->post(route('admin.schedules.bulk-invite.store'), ['schedule_ids' => $ids])
        ->assertSessionHas('success', trans_choice('messages.bulk_invite_done', 2, ['count' => 2]))
        ->assertSessionHas('bulk_single', 1)
        ->assertSessionHas('bulk_skipped_total', 0);

    expect($first->refresh()->status)->toBe(ApplicationStatus::ShortlistedExam)
        ->and($later->refresh()->status)->toBe(ApplicationStatus::PassedScreening)
        ->and($later->examInterviewApplicants()->count())->toBe(0);

    // The other position no longer offers them, in bulk or one by one.
    $this->actingAs($this->admin)->get(route('admin.schedules.bulk-invite'))->assertDontSee($later->reference_number);
    $this->actingAs($this->admin)->get(route('admin.schedules.results', $ids[0]))->assertOk()->assertDontSee($later->reference_number);
    $this->actingAs($this->admin)->post(route('admin.schedules.applicants.assign', $ids[0]), ['application_ids' => [$later->id]])
        ->assertSessionHas('error', __('recruitment.errors.called_for_other_position'));

    // Withdrawing the called application frees the person for the other position.
    $first->update(['status' => ApplicationStatus::Withdrawn]);
    $this->actingAs($this->admin)->get(route('admin.schedules.bulk-invite'))->assertSee($later->reference_number);
});

test('a joint exam across announcements also calls a person once, without a conflict error', function (): void {
    $a = lifecycleVacancy('2026-09-01', '2026-09-28');
    $b = lifecycleVacancy('2026-09-01', '2026-09-28');
    $both = Applicant::factory()->create();
    lifecycleApplication($a, ApplicationStatus::PassedScreening, $both);
    lifecycleApplication($b, ApplicationStatus::PassedScreening, $both);

    $this->actingAs($this->admin)
        ->post(route('admin.schedules.bulk-invite.store'), ['schedule_ids' => jointSession([$a, $b])->pluck('id')->all()])
        ->assertSessionHas('bulk_single', 1)->assertSessionHas('bulk_skipped_total', 0);
    expect(ExamInterviewApplicant::count())->toBe(1);
});

test('people called for two positions before the rule existed can continue in both', function (): void {
    $a = lifecycleVacancy('2026-09-01', '2026-09-28');
    $b = siblingVacancy($a);
    $both = Applicant::factory()->create();
    foreach ([[$a, '2026-09-29'], [$b, '2026-09-30']] as [$vacancy, $date]) {
        [$exam] = jointSession([$vacancy], ['date' => $date]);
        ExamInterviewApplicant::create(['schedule_id' => $exam->id, 'status' => 'passed',
            'application_id' => lifecycleApplication($vacancy, ApplicationStatus::ShortlistedInterview, $both)->id]);
    }
    $interviews = [
        jointSession([$a], ['title' => 'Interview', 'type' => ExamInterviewType::Interview])[0]->id,
        jointSession([$b], ['title' => 'Interview', 'type' => ExamInterviewType::Interview, 'date' => '2026-10-07'])[0]->id,
    ];

    $this->actingAs($this->admin)->post(route('admin.schedules.bulk-invite.store'), ['schedule_ids' => $interviews]);
    expect(ExamInterviewApplicant::whereIn('schedule_id', $interviews)->count())->toBe(2);
});

test('the position a person was not called for does not block finalizing', function (): void {
    $a = lifecycleVacancy('2026-09-01', '2026-09-28', ['status' => 'exam']);
    $b = siblingVacancy($a);
    $both = Applicant::factory()->create();
    $called = lifecycleApplication($a, ApplicationStatus::PassedScreening, $both);
    lifecycleApplication($b, ApplicationStatus::PassedScreening, $both);
    app(AssignApplicantsToScheduleAction::class)->handle(jointSession([$a])[0], [$called]);
    $timeline = app(RecruitmentTimelineService::class);

    expect($timeline->canFinalizeRecruitment($a->announcement->refresh()))->toBeFalse();
    $called->refresh()->update(['status' => ApplicationStatus::Selected]);
    expect($timeline->canFinalizeRecruitment($a->announcement->refresh()))->toBeTrue();
});

test('the applicants page separates people who applied repeatedly to one institution in one announcement', function (): void {
    $a = lifecycleVacancy('2026-09-01', '2026-09-28');
    $repeat = Applicant::factory()->create(['full_name' => 'Repeat Person']);
    $applications = [lifecycleApplication($a, ApplicationStatus::PassedScreening, $repeat), lifecycleApplication(siblingVacancy($a), ApplicationStatus::FailedScreening, $repeat)];

    // Not repeats: another institution, or another announcement of the same institution.
    $otherInstitution = Applicant::factory()->create(['full_name' => 'Two Institutions']);
    lifecycleApplication($a, ApplicationStatus::PassedScreening, $otherInstitution);
    lifecycleApplication(Vacancy::factory()->for($a->announcement, 'announcement')->create(), ApplicationStatus::PassedScreening, $otherInstitution);
    $otherAnnouncement = Applicant::factory()->create(['full_name' => 'Two Announcements']);
    lifecycleApplication($a, ApplicationStatus::PassedScreening, $otherAnnouncement);
    lifecycleApplication(lifecycleVacancy('2026-08-01', '2026-08-20', [], ['institution_id' => $a->institution_id]), ApplicationStatus::PassedScreening, $otherAnnouncement);

    $this->actingAs($this->admin)->get(route('admin.applicants.index', ['repeated' => 1]))->assertOk()
        ->assertSee('Repeat Person')->assertSee($applications[0]->reference_number)->assertSee($applications[1]->reference_number)
        ->assertDontSee('Two Institutions')->assertDontSee('Two Announcements');
    $this->actingAs($this->admin)->get(route('admin.applicants.index'))->assertOk()
        ->assertSee('Repeat Person')->assertSee('Two Institutions')->assertSee(__('messages.applicants_repeated_badge'));
});

test('two sessions of the same stage for one position cannot be invited together', function (): void {
    $vacancy = lifecycleVacancy('2026-09-01', '2026-09-28');
    lifecycleApplication($vacancy, ApplicationStatus::PassedScreening);
    $ids = [jointSession([$vacancy])[0]->id, jointSession([$vacancy], ['date' => '2026-10-07'])[0]->id];

    $this->actingAs($this->admin)->post(route('admin.schedules.bulk-invite.store'), ['schedule_ids' => $ids])
        ->assertSessionHasErrors('schedule_ids');
    expect(ExamInterviewApplicant::count())->toBe(0);
});

test('an officer can only bulk invite to the session types they handle', function (): void {
    $vacancy = lifecycleVacancy('2026-09-01', '2026-09-28');
    lifecycleApplication($vacancy, ApplicationStatus::PassedScreening);
    [$exam] = jointSession([$vacancy]);
    $officer = User::factory()->create();
    $officer->assignRole('interview_officer');

    $this->actingAs($officer)->get(route('admin.schedules.bulk-invite'))->assertOk()->assertDontSee('Joint exam');
    $this->actingAs($officer)->post(route('admin.schedules.bulk-invite.store'), ['schedule_ids' => [$exam->id]])->assertForbidden();

    $screener = User::factory()->screeningOfficer()->create();
    $this->actingAs($screener)->get(route('admin.schedules.bulk-invite'))->assertForbidden();
    expect(ExamInterviewApplicant::count())->toBe(0);
});

test('only applicants who passed the first screening appear in the choice', function (): void {
    $vacancy = lifecycleVacancy('2026-09-01', '2026-09-28');
    $nobody = lifecycleVacancy('2026-09-01', '2026-09-28');
    $passed = lifecycleApplication($vacancy, ApplicationStatus::PassedScreening);
    $others = collect([
        ApplicationStatus::Submitted, ApplicationStatus::UnderReview, ApplicationStatus::CorrectionRequired,
        ApplicationStatus::FailedScreening, ApplicationStatus::Withdrawn, ApplicationStatus::NotSelected,
    ])->map(fn ($status) => lifecycleApplication($vacancy, $status));
    lifecycleApplication($nobody, ApplicationStatus::FailedScreening);
    [$shown, $hidden] = jointSession([$vacancy, $nobody]);

    $page = $this->actingAs($this->admin)->get(route('admin.schedules.bulk-invite', ['session' => $shown->id]))->assertOk()
        ->assertSee($passed->reference_number)
        ->assertSee('value="'.$shown->id.'"', false)
        ->assertDontSee('value="'.$hidden->id.'"', false)
        ->assertSee(trans_choice('messages.bulk_invite_hidden', 1, ['count' => 1]));
    $others->each(fn ($application) => $page->assertDontSee($application->reference_number));

    $this->actingAs($this->admin)->post(route('admin.schedules.bulk-invite.store'), ['schedule_ids' => [$shown->id, $hidden->id]]);
    expect(ExamInterviewApplicant::pluck('application_id')->all())->toBe([$passed->id]);
});

test('the page lists upcoming sessions and can narrow to one joint session', function (): void {
    $vacancies = [lifecycleVacancy('2026-09-01', '2026-09-28'), lifecycleVacancy('2026-09-01', '2026-09-28')];
    lifecycleApplication($vacancies[0], ApplicationStatus::PassedScreening);
    lifecycleApplication($vacancies[1], ApplicationStatus::PassedScreening);
    $joint = jointSession($vacancies);
    jointSession([$vacancies[0]], ['title' => 'Practical test', 'type' => ExamInterviewType::Practical, 'date' => '2026-10-08']);
    jointSession([$vacancies[1]], ['title' => 'Finished exam', 'date' => '2026-09-30']);

    $this->actingAs($this->admin)->get(route('admin.schedules.bulk-invite'))->assertOk()
        ->assertSee('Joint exam')->assertSee('Practical test')->assertDontSee('Finished exam');

    $this->actingAs($this->admin)->get(route('admin.schedules.bulk-invite', ['session' => $joint[0]->id]))->assertOk()
        ->assertSee('value="'.$joint[0]->id.'"', false)->assertSee('value="'.$joint[1]->id.'"', false)
        ->assertDontSee('Practical test');
});

test('the calendar shows a joint session once and links to its combined page', function (): void {
    $joint = jointSession([lifecycleVacancy('2026-09-01', '2026-09-28'), lifecycleVacancy('2026-09-01', '2026-09-28')]);

    $html = $this->actingAs($this->admin)->get(route('admin.schedules.index', ['month' => '2026-10']))->assertOk()
        ->assertSee(trans_choice('messages.positions_count', 2, ['count' => 2]))->getContent();

    // Once in the month grid, once in the phone agenda.
    expect(substr_count($html, 'bulk-invite?session='))->toBe(2)
        ->and($html)->not->toContain(route('admin.schedules.results', $joint[0]))
        ->and($html)->not->toContain(route('admin.schedules.results', $joint[1]));
});

test('creating one session for several positions continues to the combined invitation page', function (): void {
    $vacancies = [lifecycleVacancy('2026-09-01', '2026-09-28'), lifecycleVacancy('2026-09-01', '2026-09-28')];

    $response = $this->actingAs($this->admin)->post(route('admin.schedules.store'), [
        'vacancy_ids' => collect($vacancies)->pluck('id')->all(), 'title' => 'Written exam', 'type' => 'exam',
        'date' => '2026-10-06', 'start_time' => '09:00', 'end_time' => '11:00', 'venue' => 'Hall A',
    ])->assertSessionHasNoErrors();

    expect($response->headers->get('Location'))->toContain('bulk-invite?session=');
});

test('the passed list shows each person their exam schedule on the Ethiopian clock', function (): void {
    $a = lifecycleVacancy('2026-09-01', '2026-09-28');
    $b = siblingVacancy($a);
    $unscheduled = siblingVacancy($a);
    $both = Applicant::factory()->create();
    $called = lifecycleApplication($a, ApplicationStatus::PassedScreening, $both);
    lifecycleApplication($b, ApplicationStatus::PassedScreening, $both);
    [$exam] = jointSession([$a]);
    $page = fn (Vacancy $vacancy) => $this->actingAs($this->admin)
        ->get(route('admin.screening.passed', ['vacancy_id' => $vacancy->id]))->assertOk();

    // Scheduled but not called yet: the position's session is shown as such.
    $page($a)->assertSee('Hall A')->assertSee(et_time('09:00', '11:00'))->assertSee(__('messages.exam_not_called'));

    app(AssignApplicantsToScheduleAction::class)->handle($exam, [$called]);
    $page($a)->assertSee('Hall A')->assertDontSee(__('messages.exam_not_called'));
    $page($b)->assertSee(__('messages.exam_called_elsewhere'))->assertDontSee('Hall A');

    lifecycleApplication($unscheduled, ApplicationStatus::PassedScreening);
    $page($unscheduled)->assertSee(__('messages.exam_not_scheduled'));

    // The invitation the applicant receives uses the same clock.
    expect(ApplicantNotification::where('type', NotificationType::ExamInvitation->value)->sole()->message)->toContain('3:00');
    $this->actingAs($this->admin)->get(route('admin.screening.failed'))->assertOk()->assertDontSee(__('messages.exam_schedule'));
});
