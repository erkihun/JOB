<?php

declare(strict_types=1);

use App\Actions\Exams\AssignApplicantsToScheduleAction;
use App\Enums\ApplicationStatus;
use App\Enums\ExamInterviewType;
use App\Models\Applicant;
use App\Models\ApplicantNotification;
use App\Models\ExamInterviewApplicant;
use App\Models\ExamInterviewSchedule;
use App\Models\User;
use App\Models\Vacancy;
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
    $schedules = jointSession([$a, $b]);

    $this->actingAs($this->admin)->followingRedirects()
        ->post(route('admin.schedules.bulk-invite.store'), ['schedule_ids' => $schedules->pluck('id')->all()])
        ->assertOk()
        ->assertSee($second->reference_number)
        ->assertSee(__('recruitment.errors.schedule_conflict'));

    expect(ExamInterviewApplicant::count())->toBe(2)
        ->and($second->refresh()->status)->toBe(ApplicationStatus::PassedScreening);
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
