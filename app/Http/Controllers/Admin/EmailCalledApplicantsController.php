<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Actions\Exams\EmailCalledApplicantsAction;
use App\Enums\ExamInterviewType;
use App\Http\Controllers\Controller;
use App\Models\ExamInterviewSchedule;
use App\Services\Notifications\ApplicantEmailProgress;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/** "Notify everyone by email" on the schedules page. */
class EmailCalledApplicantsController extends Controller
{
    public function __invoke(Request $request, EmailCalledApplicantsAction $action, ApplicantEmailProgress $progress): RedirectResponse
    {
        $data = $request->validate([
            'session_ids' => ['required', 'array', 'min:1'],
            'session_ids.*' => ['required', 'uuid', 'distinct', 'exists:exam_interview_schedules,id'],
        ], ['session_ids.required' => __('messages.email_called_select_one')]);

        $schedules = ExamInterviewSchedule::whereIn('id', $data['session_ids'])->orderBy('starts_at')->get();
        $allowed = ExamInterviewType::invitableBy($request->user());
        abort_unless($schedules->every(fn (ExamInterviewSchedule $s) => in_array($s->type->value, $allowed, true)), 403);

        // Hundreds of messages may be prepared here (sending itself is queued).
        set_time_limit(0);
        $progress->start();
        $result = $action->handle($schedules->toBase());

        return back()->with(array_filter([
            'emails_started' => $result['sent'] > 0,
            'success' => $result['sent'] > 0
                ? trans_choice('messages.email_called_done', $result['sent'], ['count' => $result['sent']]) : null,
            'warning' => match (true) {
                $result['paused'] !== [] => __('messages.email_called_paused', [
                    'sessions' => implode(', ', $result['paused']), 'minutes' => EmailCalledApplicantsAction::PAUSE_MINUTES,
                ]),
                $result['sent'] === 0 => __('messages.email_called_none'),
                default => null,
            },
        ]));
    }
}
