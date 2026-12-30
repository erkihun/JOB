<?php

declare(strict_types=1);

namespace App\Actions\Exams;

use App\Models\ExamInterviewSchedule;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;

/** Emails the call again, with the current date, time and venue, to everyone already called to a session. */
class EmailCalledApplicantsAction
{
    /** A session is not emailed again within this time, so a repeated click sends nothing twice. */
    public const PAUSE_MINUTES = 10;

    public function __construct(private readonly SendScheduleInvitationAction $invitation) {}

    /**
     * @param  Collection<int, ExamInterviewSchedule>  $schedules  one schedule of each session is enough
     * @return array{sent: int, paused: list<string>} number of messages, and titles of sessions emailed just before
     */
    public function handle(Collection $schedules): array
    {
        $sent = 0;
        $paused = [];

        foreach ($schedules->unique(fn (ExamInterviewSchedule $s) => $s->sessionKey()) as $session) {
            if (! $session->starts_at?->isFuture()) {
                continue;
            }

            $positions = ExamInterviewSchedule::query()->sameSessionAs($session)->get()
                ->map(fn (ExamInterviewSchedule $schedule): array => [
                    $schedule,
                    $schedule->expectedApplicants()->with(['application.applicant.user', 'application.vacancy'])->get()
                        ->filter(fn ($record): bool => $record->application?->applicant !== null),
                ])
                ->filter(fn (array $position): bool => $position[1]->isNotEmpty());

            if ($positions->isEmpty()) {
                continue;
            }

            if (! Cache::add('schedule-emailed:'.sha1($session->sessionKey()), true, now()->addMinutes(self::PAUSE_MINUTES))) {
                $paused[] = $session->title;

                continue;
            }

            foreach ($positions as [$schedule, $records]) {
                foreach ($records as $record) {
                    $this->invitation->handle($schedule, $record->application);
                    $sent++;
                }
            }
        }

        return ['sent' => $sent, 'paused' => $paused];
    }
}
