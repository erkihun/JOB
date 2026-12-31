<?php

declare(strict_types=1);

use App\Actions\Exams\AssignApplicantsToScheduleAction;
use App\Enums\ApplicationStatus;
use App\Enums\ExamInterviewType;
use App\Http\Controllers\Admin\ScreeningController;
use App\Models\Applicant;
use App\Models\ExamInterviewSchedule;
use App\Models\User;
use Barryvdh\DomPDF\Facade\Pdf;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Http\Response;
use Illuminate\Support\Collection;
use PhpOffice\PhpSpreadsheet\IOFactory;

beforeEach(function (): void {
    $this->seed(RolesAndPermissionsSeeder::class);
    $this->travelTo('2026-10-01 12:00:00');
    $this->admin = User::factory()->admin()->create(['preferred_locale' => 'en']);
    $this->vacancy = lifecycleVacancy('2026-09-01', '2026-09-28');
    $person = fn (string $name, ApplicationStatus $status) => lifecycleApplication(
        $this->vacancy, $status, Applicant::factory()->create(['full_name' => $name]),
    );
    $this->called = $person('Called Person', ApplicationStatus::PassedScreening);
    $person('Waiting Person', ApplicationStatus::PassedScreening);
    $person('Selected Person', ApplicationStatus::Selected);
    $person('Failed Person', ApplicationStatus::FailedScreening);
    $person('Unscreened Person', ApplicationStatus::Submitted);

    $schedule = ExamInterviewSchedule::create([
        'vacancy_id' => $this->vacancy->id, 'title' => 'Exam', 'type' => ExamInterviewType::Exam,
        'date' => '2026-10-06', 'start_time' => '09:00', 'end_time' => '11:00', 'venue' => 'Hall A', 'created_by' => $this->admin->id,
    ]);
    app(AssignApplicantsToScheduleAction::class)->handle($schedule, [$this->called]);

    $this->excel = function (string $route, array $query = []): Collection {
        $file = $this->actingAs($this->admin)->get(route($route, $query + ['format' => 'excel']))->assertOk()->baseResponse->getFile();

        return collect(IOFactory::load($file->getPathname())->getActiveSheet()->toArray())->skip(1)->keyBy(1);
    };
    // The page the PDF is made from.
    $this->pdf = function (array $query = []): string {
        $html = '';
        $file = Mockery::mock(Barryvdh\DomPDF\PDF::class);
        $file->shouldReceive('setPaper')->andReturnSelf();
        $file->shouldReceive('download')->andReturn(new Response('pdf'));
        Pdf::shouldReceive('loadView')->once()->andReturnUsing(function (string $view, array $data) use (&$html, $file) {
            $html = view($view, $data)->render();

            return $file;
        });
        $this->actingAs($this->admin)->get(route('admin.screening.passed.export', $query + ['format' => 'pdf']))->assertOk();

        return $html;
    };
});

test('the excel of passed applicants still has the people who were called to an exam', function (): void {
    expect($this->called->refresh()->status)->toBe(ApplicationStatus::ShortlistedExam);

    $rows = ($this->excel)('admin.screening.passed.export');

    expect($rows->keys()->sort()->values()->all())->toBe(['Called Person', 'Selected Person', 'Waiting Person'])
        ->and(implode(' ', $rows['Called Person']))->toContain('Hall A')
        ->and(implode(' ', $rows['Waiting Person']))->not->toContain('Hall A');
});

test('the reports page exports the same passed applicants', function (): void {
    expect(($this->excel)('admin.reports.export', ['report' => 'passed-screening'])->keys()->sort()->values()->all())
        ->toBe(['Called Person', 'Selected Person', 'Waiting Person']);
});

test('the failed list still has only those who failed', function (): void {
    expect(($this->excel)('admin.screening.failed.export')->keys()->all())->toBe(['Failed Person']);
});

test('the export follows the search and position filters of the page', function (): void {
    $other = lifecycleVacancy('2026-09-01', '2026-09-28');
    lifecycleApplication($other, ApplicationStatus::PassedScreening, Applicant::factory()->create(['full_name' => 'Called Elsewhere']));

    expect(($this->excel)('admin.screening.passed.export', ['search' => 'Called'])->keys()->sort()->values()->all())->toBe(['Called Elsewhere', 'Called Person'])
        ->and(($this->excel)('admin.screening.passed.export', ['vacancy_id' => $other->id])->keys()->all())->toBe(['Called Elsewhere']);

    $this->get(route('admin.screening.passed', ['search' => 'Called']))->assertOk()->assertSee('search=Called&amp;format=excel', false);
});

test('the pdf lists called people and does not mark them as failed', function (): void {
    $html = ($this->pdf)();

    expect($html)->toContain('Called Person')->toContain('Hall A')->toContain('Waiting Person')->toContain('Selected Person')
        ->not->toContain('Failed Person')
        ->not->toContain('badge badge-fail');
});

test('a list too long for one pdf is offered in parts that leave nobody out', function (): void {
    foreach (range(1, ScreeningController::PDF_ROWS - 1) as $_) {
        lifecycleApplication($this->vacancy, ApplicationStatus::PassedScreening)->id;
    }

    $this->actingAs($this->admin)->get(route('admin.screening.passed'))->assertOk()
        ->assertSee('PDF 1–300')->assertSee('PDF 301–302')->assertSee('format=pdf&amp;part=2', false);

    [$first, $second] = [($this->pdf)(['part' => 1]), ($this->pdf)(['part' => 2])];
    expect(substr_count($first, '<td class="mono">'))->toBe(300)
        ->and(substr_count($second, '<td class="mono">'))->toBe(2)
        ->and($first)->toContain('(1–300)')
        ->and($second)->toContain('(301–302)')->toContain('<td class="muted">302</td>');
});

test('the dashboard still counts called people as passed', function (): void {
    $this->actingAs($this->admin)->get(route('admin.dashboard'))->assertOk()
        ->assertSee(trans_choice('messages.dash_passed_screening', 3, ['count' => 3]));
});
