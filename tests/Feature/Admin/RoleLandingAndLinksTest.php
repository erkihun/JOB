<?php

declare(strict_types=1);

use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;

/*
 * Every staff role must land on a page it can open, and the admin UI must not
 * show links that lead to a 403 for that role.
 */

beforeEach(function (): void {
    $this->seed(RolesAndPermissionsSeeder::class);
});

function staffWithRole(string $role): User
{
    return tap(User::factory()->create(['password' => bcrypt('Secret@12345')]))->assignRole($role);
}

test('content manager signs in to the hero sliders, not a 403 dashboard', function (): void {
    $user = staffWithRole('content_manager');

    $this->post(route('login'), ['email' => $user->email, 'password' => 'Secret@12345'])
        ->assertRedirect(route('admin.hero-sliders.index'));

    $html = $this->get(route('admin.hero-sliders.index'))->assertOk()->getContent();

    expect($html)->not->toContain('href="'.route('admin.dashboard').'"');
    $this->get(route('admin.hero-sliders.create'))->assertOk();
});

test('notification templates link is only shown to roles that can manage templates', function (string $role, bool $visible): void {
    $html = $this->actingAs(staffWithRole($role))
        ->get(route('admin.dashboard'))->assertOk()->getContent();

    expect(str_contains($html, 'href="'.route('admin.notification-templates.index').'"'))->toBe($visible);
})->with([
    ['hr_manager', true],
    ['hr_officer', false],
    ['exam_officer', false],
    ['interview_officer', false],
]);

test('view-only roles do not see create or edit vacancy buttons', function (): void {
    $html = $this->actingAs(staffWithRole('document_verifier'))
        ->get(route('admin.vacancies.index'))->assertOk()->getContent();

    expect($html)->not->toContain('href="'.route('admin.vacancies.create').'"');

    $html = $this->get(route('admin.announcements.index'))->assertOk()->getContent();
    expect($html)->not->toContain('href="'.route('admin.announcements.create').'"');
});

test('report viewer dashboard does not link to recruitment pages it cannot open', function (): void {
    $html = $this->actingAs(staffWithRole('report_viewer'))
        ->get(route('admin.dashboard'))->assertOk()->getContent();

    foreach (['admin.vacancies.index', 'admin.applicants.index', 'admin.applications.index',
        'admin.screening.index', 'admin.final-results.index'] as $route) {
        expect($html)->not->toContain('href="'.route($route).'"');
    }
});

test('hr officer sees schedules but no add-schedule button', function (): void {
    $html = $this->actingAs(staffWithRole('hr_officer'))
        ->get(route('admin.schedules.index'))->assertOk()->getContent();

    expect($html)->not->toContain('href="'.route('admin.schedules.create').'"');
});
