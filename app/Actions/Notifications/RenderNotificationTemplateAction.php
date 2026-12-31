<?php

declare(strict_types=1);

namespace App\Actions\Notifications;

use App\Enums\NotificationType;
use App\Models\NotificationTemplate;

class RenderNotificationTemplateAction
{
    /**
     * @param  array<string, mixed>  $placeholders
     */
    public function handle(
        NotificationType $type,
        array $placeholders = [],
        string $locale = 'en',
    ): array {
        $template = NotificationTemplate::findForType($type, $locale);

        if ($template === null) {
            return [
                'subject' => $this->defaultSubject($type, $placeholders, $locale),
                'body' => $this->defaultBody($type, $placeholders, $locale),
            ];
        }

        return [
            'subject' => $this->replacePlaceholders($template->subject, $placeholders),
            'body' => $this->replacePlaceholders($template->body, $placeholders),
        ];
    }

    /**
     * The built-in default text for a type, with {{ placeholder }} tokens instead of
     * values — the starting point when an admin customises a template.
     *
     * @return array{subject: string, body: string}
     */
    public function defaultTemplate(NotificationType $type, string $locale): array
    {
        $tokens = collect($type->placeholders())
            ->mapWithKeys(fn (string $key) => [$key => '{{ '.$key.' }}'])
            ->all();

        return [
            'subject' => $this->defaultSubject($type, $tokens, $locale),
            'body' => $this->defaultBody($type, $tokens, $locale),
        ];
    }

    private function replacePlaceholders(string $text, array $placeholders): string
    {
        foreach ($placeholders as $key => $value) {
            $text = str_replace('{{ '.$key.' }}', (string) $value, $text);
            $text = str_replace('{{'.$key.'}}', (string) $value, $text);
        }

        return $text;
    }

    private function defaultSubject(NotificationType $type, array $placeholders, string $locale): string
    {
        $vacancy = $placeholders['vacancy_title'] ?? '';
        $key = $type->value;

        $transKey = $type === NotificationType::ScheduleChanged && $this->sameTimeAndPlace($placeholders)
            ? "notifications.{$key}.subject_same_time" : "notifications.{$key}.subject";

        if (trans()->has($transKey, $locale)) {
            return trans($transKey, ['vacancy' => $vacancy, 'announcement' => $placeholders['announcement'] ?? $vacancy, 'type' => $placeholders['session_type'] ?? ''], $locale);
        }

        return $type->label();
    }

    /** Only the instructions changed: an "old" line equal to the new one reads as a cancelled exam. */
    private function sameTimeAndPlace(array $placeholders): bool
    {
        foreach (['date', 'time', 'venue'] as $key) {
            if (trim((string) ($placeholders[$key] ?? '')) !== trim((string) ($placeholders["old_{$key}"] ?? ''))) {
                return false;
            }
        }

        return true;
    }

    private function defaultBody(NotificationType $type, array $placeholders, string $locale): string
    {
        $name = $placeholders['applicant_name'] ?? '';
        $vacancy = $placeholders['vacancy_title'] ?? '';
        $reference = $placeholders['reference_number'] ?? '';
        $date = $placeholders['date'] ?? '';
        $time = $placeholders['time'] ?? '';
        $venue = $placeholders['venue'] ?? '';
        $instr = $placeholders['instructions'] ?? '';
        $message = $placeholders['message'] ?? '';
        $remark = $placeholders['remark'] ?? '';

        $same = $this->sameTimeAndPlace($placeholders);   // for a changed schedule

        $t = fn (string $key, array $params = []) => trans("notifications.{$key}", $params, $locale);

        $parts = match ($type) {
            NotificationType::ApplicationSubmitted => [
                $t("{$type->value}.greeting", ['name' => $name]),
                $t("{$type->value}.body", ['vacancy' => $vacancy, 'reference' => $reference]),
                $t("{$type->value}.closing"),
            ],
            NotificationType::CorrectionRequired => array_filter([
                $t("{$type->value}.greeting", ['name' => $name]),
                $t("{$type->value}.body", ['vacancy' => $vacancy]),
                $remark ? $t("{$type->value}.remark", ['remark' => $remark]) : null,
                $t("{$type->value}.closing"),
            ]),
            NotificationType::ScreeningPassed,
            NotificationType::ScreeningFailed => [
                $t("{$type->value}.greeting", ['name' => $name]),
                $t("{$type->value}.body", ['vacancy' => $vacancy]),
                $t("{$type->value}.closing"),
            ],
            NotificationType::ExamInvitation,
            NotificationType::InterviewInvitation => array_filter([
                $t("{$type->value}.greeting", ['name' => $name]),
                $t("{$type->value}.body", ['vacancy' => $vacancy]),
                $t("{$type->value}.details", ['date' => $date, 'time' => $time, 'venue' => $venue]),
                $instr ? $t("{$type->value}.instructions", ['instructions' => $instr]) : null,
                $t("{$type->value}.closing"),
            ]),
            NotificationType::ScheduleChanged => array_filter([
                $t("{$type->value}.greeting", ['name' => $name]),
                $t($type->value.($same ? '.body_same_time' : '.body'), ['vacancy' => $vacancy, 'type' => $placeholders['session_type'] ?? '']),
                $t($type->value.($same ? '.details_same_time' : '.details'), ['date' => $date, 'time' => $time, 'venue' => $venue]),
                $same ? null : $t("{$type->value}.previous", [
                    'old_date' => $placeholders['old_date'] ?? '',
                    'old_time' => $placeholders['old_time'] ?? '',
                    'old_venue' => $placeholders['old_venue'] ?? '',
                ]),
                $instr ? $t("{$type->value}.instructions", ['instructions' => $instr]) : null,
                $t("{$type->value}.closing"),
            ]),
            NotificationType::Selected,
            NotificationType::Waitlisted,
            NotificationType::NotSelected => array_filter([
                $t("{$type->value}.greeting", ['name' => $name]),
                $t("{$type->value}.body", ['vacancy' => $vacancy]),
                $message ? $message : null,
                $t("{$type->value}.closing"),
            ]),
            NotificationType::DeadlineExtended => array_filter([
                $t("{$type->value}.greeting", ['name' => $name]),
                $t("{$type->value}.body", ['announcement' => $placeholders['announcement'] ?? $vacancy]),
                $t("{$type->value}.details", [
                    'old_date' => $placeholders['old_date'] ?? '',
                    'new_date' => $placeholders['new_date'] ?? '',
                ]),
                filled($placeholders['reason'] ?? null) ? $t("{$type->value}.reason", ['reason' => $placeholders['reason']]) : null,
                $t("{$type->value}.closing"),
            ]),
            NotificationType::General => [$message],
        };

        return implode("\n\n", array_values($parts));
    }
}
