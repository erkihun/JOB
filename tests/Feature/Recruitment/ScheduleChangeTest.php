<?php

declare(strict_types=1);

use App\Actions\Exams\AssignApplicantsToScheduleAction;
use App\Enums\ApplicationStatus;
use App\Enums\ExamInterviewType;
use App\Enums\NotificationType;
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

    // One exam for three positions, one person called to each.
    $this->vacancies = collect(range(1, 3))->map(fn () => lifecycleVacancy('2026-09-01', '2026-09-28'));
    $this->schedules = $this->vacancies->map(fn ($vacancy) => ExamInterviewSchedule::create([
        'vacancy_id' => $vacancy->id, 'title' => 'Joint exam', 'type' => ExamInterviewType::Exam,
        'date' => '2026-10-06', 'start_time' => '09:00', 'end_time' => '11:00', 'venue' => 'Hall A', 'created_by' => $this->admin->id,
    ]));
    foreach ($this->schedules as $i => $schedule) {
        $application = lifecycleApplication($this->vacancies[$i], ApplicationStatus::PassedScreening);
        $application->applicant->update(['preferred_locale' => 'am']);
        app(AssignApplicantsToScheduleAction::class)->handle($schedule, [$application]);
    }
    $this->save = fn (array $changes = [], bool $whole = true) => $this->actingAs($this->admin)
        ->put(route('admin.schedules.update', $this->schedules[0]), $changes + [
            'vacancy_id' => $this->vacancies[0]->id, 'title' => 'Joint exam', 'type' => 'exam', 'date' => '2026-10-06',
            'start_time' => '09:00', 'end_time' => '11:00', 'venue' => 'Hall A', 'whole_session' => $whole ? '1' : '0',
        ]);
    $this->changes = fn () => ApplicantNotification::where('type', NotificationType::ScheduleChanged->value);
});

test('one edit moves every position of the session and tells everyone called', function (): void {
    ($this->save)(['date' => '2026-10-08', 'start_time' => '14:00', 'end_time' => '16:00', 'venue' => 'Hall B'])
        ->assertSessionHasNoErrors()->assertSessionHas('success', fn ($m) => str_contains($m, '3'));

    foreach ($this->schedules as $i => $schedule) {
        $schedule->refresh();
        expect($schedule->starts_at->toDateTimeString())->toBe('2026-10-08 14:00:00')
            ->and($schedule->venue)->toBe('Hall B')
            ->and($schedule->vacancy_id)->toBe($this->vacancies[$i]->id);   // positions stay as they were
    }
    expect(($this->changes)()->count())->toBe(3)
        ->and(($this->changes)()->first()->message)
        ->toContain('28 መስከረም 2019')->toContain('ከቀኑ 8:00 – 10:00 ሰዓት')->toContain('Hall B')   // new
        ->toContain('26 መስከረም 2019')->toContain('ከጠዋቱ 3:00 – 5:00 ሰዓት')->toContain('Hall A');  // previous
});

test('when only the instructions change the message does not speak of an old, cancelled time', function (): void {
    ($this->save)(['instruction' => 'ካልኩሌተር ይዘው ይምጡ'])->assertSessionHasNoErrors();

    $change = ($this->changes)()->first();
    expect(($this->changes)()->count())->toBe(3)
        ->and($change->subject)->toStartWith('የመመሪያ ማሻሻያ')
        ->and($change->message)->toContain('አልተቀየሩም')->toContain('ካልኩሌተር ይዘው ይምጡ')->not->toContain('የቀድሞ')->not->toContain('አዲስ፦')
        ->and(substr_count($change->message, 'Hall A'))->toBe(1);

    // A real change still shows both, so nobody goes to the old place.
    ($this->save)(['instruction' => 'ካልኩሌተር ይዘው ይምጡ', 'venue' => 'Hall B'])->assertSessionHasNoErrors();
    $moved = ($this->changes)()->where('message', 'like', '%Hall B%')->first();
    expect($moved->subject)->toStartWith('የመርሐ ግብር ለውጥ')->and($moved->message)->toContain('የቀድሞው')->toContain('Hall A');
});

test('a single position can still be changed alone', function (): void {
    ($this->save)(['date' => '2026-10-08'], whole: false)->assertSessionHasNoErrors();

    expect(ExamInterviewSchedule::whereDate('date', '2026-10-08')->count())->toBe(1)
        ->and(($this->changes)()->count())->toBe(1);
});

test('nobody is written to when nothing they need changed, or once they have a result', function (): void {
    ($this->save)(['title' => 'New title'])->assertSessionHasNoErrors();
    expect(($this->changes)()->count())->toBe(0)
        ->and(ExamInterviewSchedule::where('title', 'New title')->count())->toBe(3);

    ExamInterviewApplicant::where('schedule_id', $this->schedules[0]->id)->update(['status' => 'absent']);
    ($this->save)(['title' => 'New title', 'venue' => 'Hall C'])->assertSessionHasNoErrors();
    expect(($this->changes)()->count())->toBe(2);
});

test('if one position cannot move, none does and the message names it', function (): void {
    $this->vacancies[1]->announcement->update(['closing_date' => '2026-10-20']);

    ($this->save)(['date' => '2026-10-08'])->assertSessionHasErrors('date');

    expect(session('errors')->first('date'))->toStartWith($this->vacancies[1]->fresh()->title.': ')
        ->and(ExamInterviewSchedule::whereDate('date', '2026-10-06')->count())->toBe(3)
        ->and(($this->changes)()->count())->toBe(0);
});

test('the edit option is on the calendar, the list and the call page', function (): void {
    $edit = route('admin.schedules.edit', $this->schedules[0]);
    $this->actingAs($this->admin);

    $this->get(route('admin.schedules.index', ['month' => '2026-10-06']))->assertOk()->assertSee('/edit"', false)->assertSee('አርትዕ');
    $this->get(route('admin.schedules.index', ['view' => 'list']))->assertOk()->assertSee($edit);
    $this->get(route('admin.schedules.bulk-invite', ['session' => $this->schedules[0]->id]))->assertOk()->assertSee('/edit"', false);
    $this->get($edit)->assertOk()->assertSee('name="whole_session"', false)
        ->assertSee(__('messages.schedule_whole_session', ['count' => 3], 'am'));

    // HR officers can see schedules but not change them.
    $officer = User::factory()->create(['preferred_locale' => 'am']);
    $officer->assignRole('hr_officer');
    $this->flushSession();
    $this->actingAs($officer)->get(route('admin.schedules.index', ['month' => '2026-10-06']))->assertOk()->assertDontSee('/edit"', false);
});
