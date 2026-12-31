<?php

declare(strict_types=1);

namespace App\Exports;

use App\Enums\ApplicationStatus;
use App\Models\Application;
use Illuminate\Support\Collection;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

/** Everyone who got through screening, with the exam or interview they were called to. */
class PassedScreeningReportExport extends ScreeningReportExport
{
    public function __construct(array $filters = [])
    {
        parent::__construct(['status' => null, 'statuses' => ApplicationStatus::PASSED_SCREENING_OR_LATER] + $filters);
    }

    public function headings(): array
    {
        return [...parent::headings(), __('messages.exam_schedule')];
    }

    public function columnWidths(): array
    {
        return parent::columnWidths() + ['K' => 44];
    }

    public function styles(Worksheet $sheet): array
    {
        $sheet->getStyle('K')->getAlignment()->setWrapText(true);

        return parent::styles($sheet);
    }

    /**
     * What to write in the exam schedule column, by application id.
     *
     * @param  Collection<int, Application>  $applications
     * @return array<string, string>
     */
    public static function schedules(Collection $applications): array
    {
        $applications->loadMissing('examInterviewApplicants.schedule');
        $waiting = $applications->filter(fn (Application $app): bool => $app->status === ApplicationStatus::PassedScreening);
        $elsewhere = $waiting->pluck('id')->chunk(500)
            ->flatMap(fn (Collection $ids) => Application::query()->whereKey($ids)->calledForAnotherPosition()->pluck('id'))->flip();

        return $applications->mapWithKeys(function (Application $app) use ($elsewhere): array {
            $sessions = $app->examInterviewApplicants->pluck('schedule')->filter()->sortBy('starts_at');

            return [$app->id => match (true) {
                $sessions->isNotEmpty() => $sessions->map(fn ($session): string => implode(' · ', array_filter([
                    $session->type->getLabel(), et_date($session->date), et_time($session->start_time, $session->end_time), $session->venue,
                ])))->implode("\n"),
                $app->status !== ApplicationStatus::PassedScreening => '',
                $elsewhere->has($app->id) => __('messages.exam_called_elsewhere'),
                default => __('messages.exam_not_called'),
            }];
        })->all();
    }

    protected function extraColumns(Collection $applications): array
    {
        return array_map(fn (string $schedule): array => [$schedule], self::schedules($applications));
    }
}
