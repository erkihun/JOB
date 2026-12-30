<?php

declare(strict_types=1);

namespace App\Actions\Notifications;

use App\Actions\Audit\LogAuditAction;
use App\Actions\Settings\ApplyMailSettings;
use App\Enums\ExamInterviewType;
use App\Enums\NotificationType;
use App\Jobs\SendApplicantNotificationJob;
use App\Models\Applicant;
use App\Models\ApplicantNotification;
use App\Models\Application;

class SendApplicantNotificationAction
{
    public function __construct(
        private readonly RenderNotificationTemplateAction $renderer,
        private readonly LogAuditAction $auditLogger,
    ) {}

    public function handle(
        Applicant $applicant,
        NotificationType $type,
        array $placeholders = [],
        ?Application $application = null,
        string $channel = 'in_system',
    ): ApplicantNotification {
        $application?->loadMissing(['vacancy', 'applicant']);

        $placeholders = array_merge([
            'applicant_name' => $applicant->full_name,
            'vacancy_title' => $application?->vacancy?->title ?? $application?->vacancy?->code ?? '',
            'reference_number' => $application?->reference_number ?? '',
            'contact_information' => app(ApplyMailSettings::class)->configuredSenderAddress(),
            'instructions' => '',
            'message' => '',
        ], $placeholders);

        $locale = $applicant->preferred_locale
            ?? $applicant->user?->preferred_locale
            ?? app()->getLocale()
            ?? (string) config('app.locale', 'en');

        foreach (['date', 'old_date', 'new_date'] as $key) {
            if (preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) ($placeholders[$key] ?? ''))) {
                $placeholders[$key] = et_date($placeholders[$key], 'Y-m-d', $locale);
            }
        }
        foreach (['time' => 'end_time', 'old_time' => 'old_end_time'] as $start => $end) {
            if (filled($placeholders[$start] ?? null)) {
                $placeholders[$start] = et_time((string) $placeholders[$start], $placeholders[$end] ?? null, $locale);
            }
        }
        if (($placeholders['session_type'] ?? null) instanceof ExamInterviewType) {
            $placeholders['session_type'] = $placeholders['session_type']->getLabel($locale);
        }

        $rendered = $this->renderer->handle($type, $placeholders, $locale);

        $notification = ApplicantNotification::create([
            'applicant_id' => $applicant->id,
            'application_id' => $application?->id,
            'type' => $type,
            'channel' => $channel,
            'subject' => $rendered['subject'],
            'message' => $rendered['body'],
            'status' => 'pending',
        ]);

        SendApplicantNotificationJob::dispatch($notification)->afterCommit();

        $this->auditLogger->handle(
            action: 'notification_sent',
            module: 'notifications',
            recordId: $notification->id,
            newValues: [
                'type' => $type->value,
                'applicant_id' => $applicant->id,
                'channel' => $channel,
            ],
        );

        return $notification;
    }

    public function resend(ApplicantNotification $notification): ApplicantNotification
    {
        if ($notification->status !== 'failed') {
            return $notification;
        }

        $notification->update(['status' => 'pending']);

        SendApplicantNotificationJob::dispatch($notification)->afterCommit();

        $this->auditLogger->handle(
            action: 'notification_resent',
            module: 'notifications',
            recordId: $notification->id,
            newValues: ['type' => $notification->type->value],
        );

        return $notification->refresh();
    }
}
