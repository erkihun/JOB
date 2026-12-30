<?php

declare(strict_types=1);

namespace App\Actions\Exams;

use App\Exceptions\RecruitmentRuleException;
use App\Models\Application;
use App\Models\ExamInterviewSchedule;
use App\Services\Recruitment\RecruitmentTimelineService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * Invites every eligible applicant of several sessions (positions) in one go.
 *
 * Each application goes through AssignApplicantsToScheduleAction on its own, so
 * all the usual rules apply and one applicant who can't be invited (e.g. a time
 * conflict) is reported instead of blocking everybody else. Running it again
 * only invites people who were not invited yet.
 */
class BulkInviteApplicantsAction
{
    public function __construct(
        private readonly AssignApplicantsToScheduleAction $assign,
        private readonly RecruitmentTimelineService $timeline,
    ) {}

    /**
     * Applications waiting for an invitation to this stage. Anyone already
     * invited to a session of the same type (even if absent) is left out: a
     * second sitting is a deliberate, per-person decision on the results page.
     *
     * @return Builder<Application>
     */
    public function pendingApplications(ExamInterviewSchedule $schedule): Builder
    {
        return Application::query()
            ->where('vacancy_id', $schedule->vacancy_id)
            ->whereIn('status', $this->timeline->eligibleStatusesFor($schedule->type, $schedule->vacancy?->announcement))
            ->whereDoesntHave('examInterviewApplicants', fn ($q) => $q
                ->whereHas('schedule', fn ($q) => $q->where('type', $schedule->type->value)));
    }

    /**
     * @param  Collection<int, ExamInterviewSchedule>  $schedules
     * @return array{invited: int, skipped: list<array{name: string, reference: string, position: string, reason: string}>}
     */
    public function handle(Collection $schedules): array
    {
        $invited = 0;
        $skipped = [];

        foreach ($schedules as $schedule) {
            $applications = $this->pendingApplications($schedule)->with('applicant')->oldest('submitted_at')->get();

            foreach ($applications as $application) {
                try {
                    $invited += $this->assign->handle($schedule, [$application])->count();
                } catch (RecruitmentRuleException $e) {
                    $skipped[] = [
                        'name' => (string) $application->applicant?->full_name,
                        'reference' => (string) $application->reference_number,
                        'position' => (string) $schedule->vacancy?->title,
                        'reason' => (string) collect($e->errors())->flatten()->first(),
                    ];
                }
            }
        }

        return ['invited' => $invited, 'skipped' => $skipped];
    }
}
