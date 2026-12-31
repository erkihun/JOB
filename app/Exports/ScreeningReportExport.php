<?php

declare(strict_types=1);

namespace App\Exports;

use App\Enums\ApplicationStatus;
use App\Models\Application;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Maatwebsite\Excel\Concerns\FromCollection;
use Maatwebsite\Excel\Concerns\WithColumnWidths;
use Maatwebsite\Excel\Concerns\WithDefaultStyles;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithStyles;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Style\Style;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

class ScreeningReportExport implements FromCollection, WithColumnWidths, WithDefaultStyles, WithHeadings, WithStyles
{
    public function __construct(protected readonly array $filters = []) {}

    public function collection(): Collection
    {
        return $this->rows();
    }

    public function headings(): array
    {
        return [
            __('messages.applicant_code'),
            __('fields.full_name'),
            __('fields.gender'),
            __('menus.vacancies'),
            __('messages.vacancy_qualification'),
            __('fields.education_level'),
            __('fields.field_of_study'),
            __('vacancies.status'),
            __('messages.screened_by'),
            __('messages.screened_date'),
        ];
    }

    public function columnWidths(): array
    {
        return [
            'A' => 18,  // Applicant Code
            'B' => 26,  // Full Name
            'C' => 14,  // Gender
            'D' => 34,  // Vacancy (title + code)
            'E' => 28,  // Vacancy Qualification
            'F' => 26,  // Education Level
            'G' => 22,  // Field of Study
            'H' => 26,  // Status
            'I' => 20,  // Screened By
            'J' => 14,  // Screened Date
        ];
    }

    public function defaultStyles(Style $defaultStyle): array
    {
        return [
            'font' => ['name' => 'Ebrima', 'size' => 10],
        ];
    }

    public function styles(Worksheet $sheet): array
    {
        $sheet->freezePane('A2');

        // Enable text wrap on the vacancy column (D) so title + code stack
        $sheet->getStyle('D')->getAlignment()->setWrapText(true);

        return [
            1 => [
                'font' => [
                    'name' => 'Ebrima',
                    'bold' => true,
                    'color' => ['rgb' => 'FFFFFF'],
                    'size' => 10,
                ],
                'fill' => [
                    'fillType' => Fill::FILL_SOLID,
                    'startColor' => ['rgb' => '1D4ED8'],
                ],
                'alignment' => [
                    'vertical' => Alignment::VERTICAL_CENTER,
                    'horizontal' => Alignment::HORIZONTAL_LEFT,
                ],
            ],
        ];
    }

    /**
     * The applications in a screening list. The page, its Excel and its PDF all use this,
     * so an export has exactly the people the page shows, in the same order.
     *
     * @param  array{vacancy_id?: string, status?: ?string, statuses?: list<ApplicationStatus>, search?: string, date_from?: string, date_until?: string}  $filters
     * @return Builder<Application>
     */
    public static function applications(array $filters): Builder
    {
        return Application::query()
            ->when($filters['vacancy_id'] ?? null, fn ($q, $id) => $q->where('vacancy_id', $id))
            ->when($filters['status'] ?? null, fn ($q, $status) => $q->where('status', $status))
            ->when($filters['statuses'] ?? null, fn ($q, $statuses) => $q->whereIn('status', $statuses))
            ->when($filters['search'] ?? null, fn ($q, $search) => $q->whereHas('applicant', fn ($applicant) => $applicant
                ->where('first_name', 'like', "%{$search}%")
                ->orWhere('last_name', 'like', "%{$search}%")
                ->orWhere('full_name', 'like', "%{$search}%")))
            ->when($filters['date_from'] ?? null, fn ($q, $date) => $q->whereDate('created_at', '>=', $date))
            ->when($filters['date_until'] ?? null, fn ($q, $date) => $q->whereDate('created_at', '<=', $date))
            ->latest()->orderByDesc('id');
    }

    protected function rows(): Collection
    {
        $query = self::applications($this->filters)->with(['applicant', 'vacancy', 'screener']);

        $rows = [];
        $applications = $query->get();
        $extra = $this->extraColumns($applications);
        foreach ($applications as $app) {
            $vacTitle = trim(($app->vacancy?->title ?? '')."\n".($app->vacancy?->code ?? ''));

            $vacQual = collect([
                $app->vacancy?->field_of_study,
                $app->vacancy?->minimum_experience !== null
                    ? $app->vacancy->minimum_experience.' yrs exp'
                    : null,
            ])->filter()->implode(' · ');

            $rows[] = [
                $app->applicant?->applicant_code ?? '',
                $app->applicant?->full_name ?? '',
                $app->applicant?->gender?->getLabel() ?? '',
                $vacTitle,
                $vacQual,
                $app->applicant?->education_level?->getLabel() ?? '',
                $app->applicant?->field_of_study ?? '',
                $app->status?->getLabel() ?? '',
                $app->screener?->name ?? '',
                $app->screened_at ? et_date($app->screened_at, 'Y-m-d') : '',
                ...($extra[$app->id] ?? []),
            ];
        }

        return collect($rows);
    }

    /**
     * Cells a more specific list adds at the end of each row, by application id.
     *
     * @param  Collection<int, Application>  $applications
     * @return array<string, list<string>>
     */
    protected function extraColumns(Collection $applications): array
    {
        return [];
    }
}
