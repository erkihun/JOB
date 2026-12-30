<?php

declare(strict_types=1);

namespace App\Actions\Exams;

use App\Actions\Notifications\SendApplicantNotificationAction;
use App\Enums\NotificationType;
use App\Models\ApplicantNotification;
use App\Models\Application;
use App\Models\ExamInterviewSchedule;

/** Sends one applicant the call to a session, with its date, time and venue. */
class SendScheduleInvitationAction
{
    public function __construct(private readonly SendApplicantNotificationAction $notifications) {}

    public function handle(ExamInterviewSchedule $schedule, Application $application): ApplicantNotification
    {
        return $this->notifications->handle(
            applicant: $application->applicant,
            type: $schedule->type->isExamLike()
                ? NotificationType::ExamInvitation
                : NotificationType::InterviewInvitation,
            placeholders: [
                'date' => $schedule->date?->format('Y-m-d') ?? '',
                'time' => (string) $schedule->start_time, // shown on the Ethiopian clock in the message
                'venue' => $schedule->venue,
                'instructions' => $schedule->instruction ?? '',
            ],
            application: $application,
            channel: $application->applicant?->email ? 'email' : 'in_system',
        );
    }
}
