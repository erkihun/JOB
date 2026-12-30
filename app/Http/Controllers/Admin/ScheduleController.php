<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Actions\Exams\CreateExamInterviewScheduleAction;
use App\Enums\ExamInterviewType;
use App\Http\Controllers\Controller;
use App\Models\ExamInterviewSchedule;
use App\Models\Vacancy;
use App\Services\EthiopianCalendar;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class ScheduleController extends Controller
{
    public function index(Request $request): View
    {
        $filtered = function () use ($request) {
            $query = ExamInterviewSchedule::with('vacancy');
            if ($vacancyId = $request->get('vacancy_id')) {
                $query->where('vacancy_id', $vacancyId);
            }
            if ($type = $request->get('type')) {
                $query->where('type', $type);
            }

            return $query;
        };

        $view = $request->get('view') === 'list' ? 'list' : 'calendar';

        // Calendar: one month, weeks starting on Monday. "month" is a Gregorian month (Y-m) or
        // a day in the month (Y-m-d); in Amharic the page shows the Ethiopian month around it.
        $requested = (string) $request->get('month');
        try {
            $anchor = match (true) {
                preg_match('/^\d{4}-\d{2}-\d{2}$/', $requested) === 1 => Carbon::createFromFormat('!Y-m-d', $requested),
                preg_match('/^\d{4}-\d{2}$/', $requested) === 1 => Carbon::createFromFormat('!Y-m-d', $requested.'-15'),
                default => today(),
            };
        } catch (\Throwable) {
            $anchor = today();
        }
        [$month, $monthEnd] = app()->getLocale() === 'am'
            ? EthiopianCalendar::monthBounds($anchor)
            : [$anchor->copy()->startOfMonth(), $anchor->copy()->endOfMonth()->startOfDay()];
        $gridStart = $month->copy()->startOfWeek(Carbon::MONDAY);
        $gridEnd = $monthEnd->copy()->endOfWeek(Carbon::SUNDAY);
        $calendarSchedules = $filtered()
            ->whereBetween('date', [$gridStart->toDateString(), $gridEnd->toDateString()])
            ->orderBy('date')->orderBy('start_time')
            ->get()
            ->groupBy(fn (ExamInterviewSchedule $s) => $s->date->toDateString());

        $schedules = $filtered()->latest('date')->paginate(20)->withQueryString();
        $vacancies = Vacancy::orderBy('title->en')->get(['id', 'title', 'code']);
        $types = ExamInterviewType::cases();

        // Upcoming sessions with people already called, for "notify everyone by email".
        $calledSessions = ExamInterviewSchedule::query()
            ->whereIn('type', ExamInterviewType::invitableBy($request->user()))
            ->where('starts_at', '>', now())
            ->whereHas('expectedApplicants')
            ->withCount('expectedApplicants as called_count')
            ->orderBy('starts_at')
            ->get()
            ->groupBy(fn (ExamInterviewSchedule $s) => $s->sessionKey());

        return view('admin.schedules.index', compact(
            'calledSessions',
            'schedules', 'vacancies', 'types', 'view', 'month', 'monthEnd', 'gridStart', 'gridEnd', 'calendarSchedules',
        ));
    }

    public function create(): View
    {
        $vacancies = Vacancy::orderBy('title->en')->get(['id', 'title', 'code']);
        $types = ExamInterviewType::cases();
        $schedule = new ExamInterviewSchedule;

        return view('admin.schedules.create', compact('schedule', 'vacancies', 'types'));
    }

    public function store(Request $request, CreateExamInterviewScheduleAction $action): RedirectResponse
    {
        $data = $request->validate($this->rules(creating: true));

        // One schedule per chosen vacancy (same date, time and venue), all or nothing.
        // Every one is checked against its recruitment timeline by the action.
        $vacancyIds = array_values(array_unique($data['vacancy_ids'] ?? [$data['vacancy_id']]));
        $attributes = Arr::except($data, ['vacancy_ids', 'vacancy_id']);

        $schedule = DB::transaction(function () use ($vacancyIds, $attributes, $action, $request): ?ExamInterviewSchedule {
            $schedule = null;
            foreach (Vacancy::whereIn('id', $vacancyIds)->get() as $vacancy) {
                $schedule = $action->handle(
                    vacancy: $vacancy,
                    title: $attributes['title'],
                    type: ExamInterviewType::from($attributes['type']),
                    date: $attributes['date'],
                    startTime: $attributes['start_time'],
                    endTime: $attributes['end_time'] ?? null,
                    venue: $attributes['venue'],
                    instruction: $attributes['instruction'] ?? null,
                    createdBy: $request->user(),
                );
            }

            return $schedule;
        });

        // A joint session continues to the page that invites all its positions at once.
        $continue = count($vacancyIds) > 1 && $schedule !== null && $request->user()->can($schedule->type->invitePermission());

        return ($continue
            ? redirect()->route('admin.schedules.bulk-invite', ['session' => $schedule->id])
            : redirect()->route('admin.schedules.index'))
            ->with('success', count($vacancyIds) > 1
                ? __('messages.schedules_created', ['count' => count($vacancyIds)])
                : __('messages.schedule_created'));
    }

    public function edit(ExamInterviewSchedule $schedule): View
    {
        $vacancies = Vacancy::orderBy('title->en')->get(['id', 'title', 'code']);
        $types = ExamInterviewType::cases();

        // The positions of the same joint session, and how many people each has called.
        $sessionRows = ExamInterviewSchedule::query()->sameSessionAs($schedule)->with('vacancy')
            ->withCount('expectedApplicants as invited_count')
            ->get();

        return view('admin.schedules.edit', compact('schedule', 'vacancies', 'types', 'sessionRows'));
    }

    public function update(Request $request, ExamInterviewSchedule $schedule, CreateExamInterviewScheduleAction $action): RedirectResponse
    {
        $data = $request->validate($this->rules() + ['whole_session' => ['sometimes', 'boolean']]);
        $result = $action->update($schedule, Arr::except($data, 'whole_session'), $request->user(), $request->boolean('whole_session'));
        $positions = $result['schedules']->count();

        return redirect()->route('admin.schedules.index')
            ->with('success', implode(' ', array_filter([
                __('messages.schedule_updated'),
                $positions > 1 ? __('messages.schedule_updated_positions', ['count' => $positions]) : null,
                $result['notified'] > 0 ? trans_choice('messages.schedule_updated_notified', $result['notified'], ['count' => $result['notified']]) : null,
            ])));
    }

    public function destroy(Request $request, ExamInterviewSchedule $schedule, CreateExamInterviewScheduleAction $action): RedirectResponse
    {
        $action->cancel($schedule, $request->user());

        return redirect()->route('admin.schedules.index')
            ->with('success', __('messages.schedule_deleted'));
    }

    private function rules(bool $creating = false): array
    {
        $time = 'regex:/^([01]\d|2[0-3]):[0-5]\d(:[0-5]\d)?$/';

        return [
            // Create: several vacancies (vacancy_ids[]); edit keeps a single vacancy_id.
            'vacancy_id' => $creating ? ['required_without:vacancy_ids', 'nullable', 'exists:vacancies,id'] : ['required', 'exists:vacancies,id'],
            'vacancy_ids' => $creating ? ['required_without:vacancy_id', 'array', 'min:1'] : ['prohibited'],
            'vacancy_ids.*' => ['distinct', 'exists:vacancies,id'],
            'title' => ['required', 'string', 'max:255'],
            'type' => ['required', Rule::enum(ExamInterviewType::class)],
            // New schedules can't be placed in the past; existing ones may be edited as-is.
            'date' => $creating ? ['required', 'date', 'after_or_equal:today'] : ['required', 'date'],
            'start_time' => ['required', 'string', $time],
            'end_time' => ['nullable', 'string', $time, 'after:start_time'],
            'venue' => ['required', 'string', 'max:255'],
            'instruction' => ['nullable', 'string', 'max:5000'],
        ];
    }
}
