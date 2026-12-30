<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Actions\Exams\BulkInviteApplicantsAction;
use App\Enums\ExamInterviewType;
use App\Http\Controllers\Controller;
use App\Models\ExamInterviewSchedule;
use App\Models\User;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/** Invite the eligible applicants of several positions to their sessions at once. */
class BulkInvitationController extends Controller
{
    /** Skipped applicants listed after a run; the total is always shown. */
    private const MAX_LISTED_SKIPS = 100;

    public function create(Request $request, BulkInviteApplicantsAction $action): View
    {
        $session = $request->filled('session')
            ? ExamInterviewSchedule::findOrFail($request->string('session')->toString())
            : null;

        $schedules = ExamInterviewSchedule::query()
            ->with('vacancy.announcement')
            ->withCount('assignedApplicants')
            ->whereHas('vacancy')
            ->whereIn('type', $this->invitableTypes($request->user()))
            // One joint session (past ones stay viewable), or everything still ahead.
            ->when($session, fn ($q) => $q->sameSessionAs($session), fn ($q) => $q->where('starts_at', '>', now()))
            ->orderBy('starts_at')
            ->get()
            ->each(function (ExamInterviewSchedule $schedule) use ($action): void {
                $schedule->setRelation('pendingApplications', $schedule->starts_at?->isFuture()
                    ? $action->pendingApplications($schedule)->with('applicant')->oldest('submitted_at')->get()
                    : new Collection);
                $schedule->setAttribute('pending_count', $schedule->pendingApplications->count());
            });

        // Only positions with people who passed the first screening belong in the choice.
        [$schedules, $withoutPassed] = $schedules->partition(
            fn (ExamInterviewSchedule $s) => $s->pending_count > 0 || $s->assigned_applicants_count > 0,
        );

        return view('admin.schedules.bulk-invite', [
            'sessions' => $schedules->groupBy(fn (ExamInterviewSchedule $s) => $s->sessionKey()),
            'schedules' => $schedules,
            'session' => $session,
            'hiddenCount' => $withoutPassed->count(),
            'multiPosition' => $this->peopleInSeveralPositions($schedules),
        ]);
    }

    public function store(Request $request, BulkInviteApplicantsAction $action): RedirectResponse
    {
        $data = $request->validate([
            'schedule_ids' => ['required', 'array', 'min:1'],
            'schedule_ids.*' => ['required', 'uuid', 'distinct', 'exists:exam_interview_schedules,id'],
            'session' => ['nullable', 'uuid'],
        ], ['schedule_ids.required' => __('messages.bulk_invite_select_one')]);

        $schedules = ExamInterviewSchedule::with('vacancy.announcement')
            ->whereIn('id', $data['schedule_ids'])->orderBy('starts_at')->get();

        $allowed = $this->invitableTypes($request->user());
        abort_unless($schedules->every(fn (ExamInterviewSchedule $s) => in_array($s->type->value, $allowed, true)), 403);

        // Two sittings of the same stage: we can't guess who belongs in which one.
        $repeated = $schedules->toBase()->duplicates(fn (ExamInterviewSchedule $s) => $s->vacancy_id.'|'.$s->type->value);
        if ($repeated->isNotEmpty()) {
            throw ValidationException::withMessages(['schedule_ids' => __('messages.bulk_invite_one_per_position', [
                'position' => (string) $schedules->get($repeated->keys()->first())?->vacancy?->title,
            ])]);
        }

        // Hundreds of invitations may be prepared here (sending itself is queued).
        set_time_limit(0);
        $result = $action->handle($schedules);
        $skipped = count($result['skipped']);

        return redirect()
            ->route('admin.schedules.bulk-invite', array_filter(['session' => $data['session'] ?? null]))
            ->with($result['invited'] > 0 ? 'success' : 'warning', $result['invited'] > 0
                ? trans_choice('messages.bulk_invite_done', $result['invited'], ['count' => $result['invited']])
                : __('messages.bulk_invite_none'))
            ->with('bulk_single', $result['single'])
            ->with('bulk_skipped', array_slice($result['skipped'], 0, self::MAX_LISTED_SKIPS))
            ->with('bulk_skipped_total', $skipped);
    }

    /**
     * People waiting for a call in more than one position of an announcement;
     * they will be called for one only.
     *
     * @param  Collection<int, ExamInterviewSchedule>  $schedules
     * @return array<string, true> keyed by applicant and announcement
     */
    private function peopleInSeveralPositions(Collection $schedules): array
    {
        return $schedules->toBase()
            ->flatMap(fn (ExamInterviewSchedule $s) => $s->pendingApplications->toBase()
                ->map(fn ($application) => ['person' => $application->applicant_id.'|'.$s->vacancy->announcement_id, 'vacancy' => $s->vacancy_id]))
            ->unique()
            ->countBy('person')
            ->filter(fn (int $positions) => $positions > 1)
            ->map(fn () => true)
            ->all();
    }

    /** @return list<string> */
    private function invitableTypes(User $user): array
    {
        return array_values(array_map(
            fn (ExamInterviewType $type) => $type->value,
            array_filter(ExamInterviewType::cases(), fn (ExamInterviewType $type) => $user->can($type->invitePermission())),
        ));
    }
}
