<?php

namespace App\Models;

use App\Enums\NotificationType;
use App\Models\Concerns\HasOrderedUuid;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Support\Facades\DB;

class ApplicantNotification extends Model
{
    use HasFactory, HasOrderedUuid;

    protected $table = 'applicant_notifications';

    protected $fillable = [
        'applicant_id',
        'application_id',
        'type',
        'channel',
        'subject',
        'message',
        'status',
        'sent_at',
        'read_at',
    ];

    protected function casts(): array
    {
        return [
            'type' => NotificationType::class,
            'sent_at' => 'datetime',
            'read_at' => 'datetime',
        ];
    }

    public function applicant(): BelongsTo
    {
        return $this->belongsTo(Applicant::class);
    }

    public function application(): BelongsTo
    {
        return $this->belongsTo(Application::class);
    }

    /**
     * What an applicant is shown: of the messages giving an application's exam or interview
     * date, only the latest. Someone called to several sessions (say a written and a practical
     * test) keeps the message of each; then only repeats with the same text are left out.
     *
     * @param  Builder<self>  $query
     */
    public function scopeWithoutOutdatedCalls(Builder $query): void
    {
        $calls = [NotificationType::ExamInvitation->value, NotificationType::InterviewInvitation->value, NotificationType::ScheduleChanged->value];
        $sessions = DB::table('exam_interview_applicants as called')->selectRaw('count(*)')
            ->whereColumn('called.application_id', 'applicant_notifications.application_id');

        $query->where(fn (Builder $q) => $q
            ->whereNotIn('applicant_notifications.type', $calls)
            ->orWhereNull('applicant_notifications.application_id')
            ->orWhereNotExists(fn (QueryBuilder $newer) => $newer->selectRaw('1')->from('applicant_notifications as newer')
                ->whereColumn('newer.applicant_id', 'applicant_notifications.applicant_id')
                ->whereColumn('newer.application_id', 'applicant_notifications.application_id')
                ->whereIn('newer.type', $calls)
                ->where(fn (QueryBuilder $q) => $q
                    ->whereColumn('newer.created_at', '>', 'applicant_notifications.created_at')
                    ->orWhere(fn (QueryBuilder $q) => $q
                        ->whereColumn('newer.created_at', 'applicant_notifications.created_at')
                        ->whereColumn('newer.id', '>', 'applicant_notifications.id')))
                ->where(fn (QueryBuilder $q) => $q
                    ->whereColumn('newer.message', 'applicant_notifications.message')
                    ->orWhere($sessions, '<=', 1))));
    }

    /** The message for a reader, by default in the current language. See et_text(). */
    public function textFor(?string $locale = null): string
    {
        return et_text($this->message, $locale);
    }

    /** The message as it goes out: also covers those stored before dates were localised. */
    public function outgoingText(): string
    {
        return $this->textFor($this->applicant?->preferred_locale ?? $this->applicant?->user?->preferred_locale);
    }

    public function markAsRead(): void
    {
        if ($this->read_at === null) {
            $this->update(['read_at' => now()]);
        }
    }
}
