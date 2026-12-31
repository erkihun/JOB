<?php

use App\Enums\ApplicationStatus;
use App\Models\Applicant;
use App\Models\Application;
use App\Models\RecruitmentAnnouncement;
use App\Models\Vacancy;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class)
    ->beforeEach(function () {
        $this->withoutVite();
    })
    ->in('Feature');

/**
 * Gives a test its own storage folder. The visit queue's lock file lives there, and
 * test files running at the same time would otherwise block each other's sending.
 */
function useOwnStorageFolder(): void
{
    $folder = sys_get_temp_dir().'/jobs-test-'.bin2hex(random_bytes(8));
    File::ensureDirectoryExists($folder.'/framework');
    File::ensureDirectoryExists($folder.'/logs');
    app()->useStoragePath($folder);
    test()->beforeApplicationDestroyed(fn () => File::deleteDirectory($folder));
}

/**
 * Applicant registration is only possible while at least one recruitment
 * announcement is accepting applications (RecruitmentTimelineService).
 */
function openRecruitmentWindow(array $attributes = []): RecruitmentAnnouncement
{
    return RecruitmentAnnouncement::factory()->create($attributes);
}

/**
 * A position under an announcement with the given period (date strings or
 * Carbon). Defaults to a published announcement.
 */
function lifecycleVacancy(string $opening, string $closing, array $announcement = [], array $vacancy = []): Vacancy
{
    $parent = RecruitmentAnnouncement::factory()->create($announcement + [
        'opening_date' => $opening,
        'closing_date' => $closing,
        'published_at' => now()->subDays(30),
    ]);

    return Vacancy::factory()->for($parent, 'announcement')->create($vacancy);
}

/** Application in a given stage for a vacancy (bypasses the submission window). */
function lifecycleApplication(Vacancy $vacancy, ApplicationStatus $status, ?Applicant $applicant = null): Application
{
    return Application::factory()->create([
        'vacancy_id' => $vacancy->id,
        'applicant_id' => ($applicant ?? Applicant::factory()->create())->id,
        'status' => $status,
    ]);
}
