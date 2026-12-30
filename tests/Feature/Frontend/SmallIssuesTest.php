<?php

declare(strict_types=1);

use App\Enums\RecruitmentStatus;
use App\Models\Applicant;
use App\Models\Application;
use App\Models\RecruitmentAnnouncement;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;

beforeEach(fn () => $this->seed(RolesAndPermissionsSeeder::class));

// ── Language survives sign-out ────────────────────────────────────────────

test('the chosen language is kept after an admin signs out', function (): void {
    $admin = User::factory()->admin()->create(['preferred_locale' => 'am']);

    $this->actingAs($admin)->post(route('logout'))->assertRedirect();

    expect(session('locale'))->toBe('am');
    $this->get(route('home'))->assertOk();
    expect(app()->getLocale())->toBe('am');
});

test('the chosen language is kept after an applicant signs out', function (): void {
    $this->get(route('lang.switch', 'am'));
    $applicant = Applicant::factory()->create();
    $applicant->user->update(['preferred_locale' => 'am']);

    $this->actingAs($applicant->user)->post(route('applicant.logout'))->assertRedirect();

    expect(session('locale'))->toBe('am');
});

// ── Track Application gives one answer for both kinds of failure ──────────

test('track application does not reveal whether a reference number exists', function (): void {
    $application = Application::factory()->create();
    $application->applicant->update(['email' => 'owner@example.test', 'phone' => '+251911223344']);

    $unknown = $this->from(route('track.show'))->post(route('track.search'), [
        'reference_number' => 'APP-0000-000000', 'identifier' => 'owner@example.test',
    ]);
    $wrongContact = $this->from(route('track.show'))->post(route('track.search'), [
        'reference_number' => $application->reference_number, 'identifier' => 'someone@example.test',
    ]);

    $unknown->assertSessionHasErrors(['reference_number' => __('applications.track_no_match')]);
    $wrongContact->assertSessionHasErrors(['reference_number' => __('applications.track_no_match')]);
    $wrongContact->assertSessionDoesntHaveErrors('identifier');
});

test('track application accepts the phone number in local format', function (): void {
    $application = Application::factory()->create();
    $application->applicant->update(['phone' => '+251911223344']);

    $this->post(route('track.search'), [
        'reference_number' => $application->reference_number, 'identifier' => '0911223344',
    ])->assertOk()->assertSee($application->reference_number);
});

// ── Announcements without dates ───────────────────────────────────────────

test('a published announcement without dates says so instead of "Opens —"', function (): void {
    $admin = User::factory()->admin()->create();
    RecruitmentAnnouncement::factory()->create([
        'status' => RecruitmentStatus::Published,
        'opening_date' => null,
        'closing_date' => null,
        'published_at' => now()->subDay(),
    ]);

    $this->actingAs($admin)->get(route('admin.announcements.index'))
        ->assertOk()
        ->assertSee(__('recruitment.dates_not_set'));
});

test('track application accepts a lower-case reference and explains the status in plain words', function (): void {
    $application = Application::factory()->create(['status' => \App\Enums\ApplicationStatus::FailedScreening]);
    $application->applicant->update(['email' => 'owner@example.test']);

    $this->post(route('track.search'), [
        'reference_number' => '  '.strtolower($application->reference_number).' ',
        'identifier' => 'owner@example.test',
    ])->assertOk()
        ->assertSee(__('applications.track_meaning.failed_screening'))
        ->assertSee(__('applications.track_step_not_reached'))
        ->assertSee(__('applications.track_check_another'));
});
