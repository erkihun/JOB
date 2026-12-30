<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\ApplicationStatus;
use App\Enums\ScreeningDecision;
use App\Models\Concerns\HasOrderedUuid;
use App\Services\CodeGeneratorService;
use App\Services\Recruitment\RecruitmentTimelineService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;

class Application extends Model
{
    use HasFactory, HasOrderedUuid, SoftDeletes;

    protected $fillable = [
        'applicant_id',
        'vacancy_id',
        'reference_number',
        'field_of_study',
        'graduation_date',
        'cgpa',
        'profile_snapshot',
        'snapshot_taken_at',
        'status',
        'submitted_at',
        'last_updated_at',
        'locked_at',
        'locked_by',
        'lock_reason',
        'reopened_until',
        'reopened_by',
        'reopen_reason',
        'screening_status',
        'screening_remark',
        'screened_by',
        'screened_at',
        'assigned_reviewer_id',
    ];

    protected function casts(): array
    {
        return [
            'status' => ApplicationStatus::class,
            'screening_status' => ScreeningDecision::class,
            'graduation_date' => 'date',
            'submitted_at' => 'datetime',
            'last_updated_at' => 'datetime',
            'locked_at' => 'datetime',
            'reopened_until' => 'datetime',
            'snapshot_taken_at' => 'datetime',
            'profile_snapshot' => 'array',
            'screened_at' => 'datetime',
            'cgpa' => 'decimal:2',
        ];
    }

    public function applicant(): BelongsTo
    {
        return $this->belongsTo(Applicant::class);
    }

    public function vacancy(): BelongsTo
    {
        return $this->belongsTo(Vacancy::class);
    }

    public function documents(): HasMany
    {
        return $this->hasMany(ApplicationDocument::class);
    }

    public function screeningReviews(): HasMany
    {
        return $this->hasMany(ScreeningReview::class);
    }

    public function screener(): BelongsTo
    {
        return $this->belongsTo(User::class, 'screened_by');
    }

    public function assignedReviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assigned_reviewer_id');
    }

    /**
     * One person, one call: applications of someone who was already called to an
     * exam, practical test or interview for another position of the same
     * announcement (or, when a schedule is given, of the same joint session).
     *
     * An application that has been called itself is never matched, and a
     * withdrawn one frees the person for another position.
     */
    public function scopeCalledForAnotherPosition(Builder $query, ?ExamInterviewSchedule $schedule = null): void
    {
        $query->whereDoesntHave('examInterviewApplicants')
            ->whereExists(fn ($other) => $other->selectRaw('1')
                ->from('applications as other_application')
                ->join('exam_interview_applicants as other_call', 'other_call.application_id', '=', 'other_application.id')
                ->join('vacancies as other_vacancy', 'other_vacancy.id', '=', 'other_application.vacancy_id')
                ->whereColumn('other_application.applicant_id', 'applications.applicant_id')
                ->whereColumn('other_application.id', '!=', 'applications.id')
                ->whereNull('other_application.deleted_at')
                ->where('other_application.status', '!=', ApplicationStatus::Withdrawn->value)
                ->where(fn ($same) => $same
                    ->where('other_vacancy.announcement_id', fn ($own) => $own->select('own_vacancy.announcement_id')
                        ->from('vacancies as own_vacancy')
                        ->whereColumn('own_vacancy.id', 'applications.vacancy_id'))
                    ->when($schedule, fn ($q) => $q->orWhereIn(
                        'other_call.schedule_id', ExamInterviewSchedule::query()->sameSessionAs($schedule)->select('id'),
                    ))));
    }

    public function examInterviewApplicants(): HasMany
    {
        return $this->hasMany(ExamInterviewApplicant::class);
    }

    public function finalResult(): HasOne
    {
        return $this->hasOne(FinalResult::class);
    }

    /**
     * Whether the applicant may still change this application (data, documents,
     * snapshot). Single source of truth: RecruitmentTimelineService::canEditApplication().
     */
    public function isEditable(): bool
    {
        return app(RecruitmentTimelineService::class)->canEditApplication($this);
    }

    /** Read-only for the applicant (deadline passed or administratively locked). */
    public function isLocked(): bool
    {
        return ! $this->isEditable();
    }

    /** Time-boxed reopening granted by ReopenApplicationAction is still running. */
    public function isReopened(): bool
    {
        return $this->reopened_until !== null && $this->reopened_until->isFuture();
    }

    /**
     * A value from the profile snapshot captured for this application, falling
     * back to the live applicant profile for legacy rows without a snapshot.
     */
    public function snapshotValue(string $key): mixed
    {
        $snapshot = $this->profile_snapshot ?? [];

        if (array_key_exists($key, $snapshot)) {
            return $snapshot[$key];
        }

        return $this->applicant?->getAttribute($key);
    }

    /** Still waiting for a first screening decision (pass / fail). */
    public function awaitsScreeningDecision(): bool
    {
        return in_array($this->status, [
            ApplicationStatus::Submitted,
            ApplicationStatus::UnderReview,
            ApplicationStatus::CorrectionRequired,
        ], true);
    }

    /**
     * Screened, but not yet moved on to exams/interviews — the only point at which an
     * authorised user may change the decision. Later stages depend on it, so it's final.
     */
    public function screeningDecisionChangeable(): bool
    {
        return in_array($this->status, [ApplicationStatus::PassedScreening, ApplicationStatus::FailedScreening], true);
    }

    protected static function booted(): void
    {
        static::creating(function (Application $application) {
            if (empty($application->reference_number)) {
                $application->reference_number = app(CodeGeneratorService::class)->forApplication();
            }
            $application->submitted_at ??= now();
        });
    }
}
