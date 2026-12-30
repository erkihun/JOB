<?php

declare(strict_types=1);

namespace App\Notifications;

use App\Models\Setting;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeEncrypted;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * One-time code email, used both for password resets and for verifying a new
 * applicant's email address. Queued so a slow or unreachable mail server never
 * keeps the user waiting on the page (needs a queue worker:
 * `php artisan queue:work`). Sent after the surrounding transaction commits.
 * Encrypted in the queue so the code is never stored in plain text.
 */
class PasswordResetOtpNotification extends Notification implements ShouldBeEncrypted, ShouldQueue
{
    use Queueable;

    public const PURPOSE_RESET = 'reset';

    public const PURPOSE_VERIFY = 'verify';

    /** Retry a failed send a few times before it lands in failed_jobs. */
    public int $tries = 3;

    /** @var list<int> */
    public array $backoff = [10, 60];

    public function __construct(
        private readonly string $otp,
        private readonly string $purpose = self::PURPOSE_RESET,
    ) {
        $this->afterCommit();
    }

    /** @return array<string> */
    public function via(): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $name = (string) ($notifiable->name ?? '');
        $orgName = Setting::get('org.name', config('app.name'));
        $prefix = $this->purpose === self::PURPOSE_VERIFY ? 'auth.verify_otp_' : 'auth.otp_';

        return (new MailMessage)
            ->subject(__($prefix.'subject', ['org' => $orgName]))
            ->view('emails.password-reset-otp', [
                'otp' => $this->otp,
                'orgName' => $orgName,
                'heading' => __($prefix.'heading'),
                'preview' => __($prefix.'preview', ['otp' => $this->otp]),
                'greeting' => __('auth.otp_greeting', ['name' => $name]),
                'line1' => __($prefix.'line1'),
                'expires' => __('auth.otp_expires'),
                'year' => et_date(now(), 'Y'),
            ]);
    }
}
