<?php

declare(strict_types=1);

use App\Models\Applicant;
use App\Models\ApplicantProfileDocument;
use App\Models\Application;
use App\Models\Setting;
use App\Models\User;
use App\Support\OptimizedImage;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Storage;

beforeEach(fn () => $this->seed(RolesAndPermissionsSeeder::class));

test('application details display saved or current profile labels', function (bool $snapshot): void {
    $applicant = Applicant::factory()->create(['gender' => 'female', 'education_level' => 'degree']);
    $application = Application::factory()->create([
        'applicant_id' => $applicant->id,
        'profile_snapshot' => $snapshot ? ['gender' => 'male', 'education_level' => 'masters'] : null,
        'snapshot_taken_at' => $snapshot ? now() : null,
    ]);

    $this->actingAs(User::factory()->admin()->create())->get(route('admin.applications.show', $application))
        ->assertOk()
        ->assertSeeText(__('statuses.gender.'.($snapshot ? 'male' : 'female')))
        ->assertSeeText(__('statuses.education_level.'.($snapshot ? 'masters' : 'degree')));
})->with([false, true]);

test('admin dashboard loads without figma references', function (): void {
    $admin = User::factory()->admin()->create();

    $this->actingAs($admin)
        ->get('/admin')
        ->assertOk()
        ->assertSeeText(__('dashboard.title'))
        ->assertSee('data-admin-page-frame', false)
        ->assertSee('X-Admin-Navigation', false)
        ->assertDontSee('figma', false);
});

test('fast application navigation returns the updated page, menu and breadcrumb', function (): void {
    $application = Application::factory()->create();
    $this->actingAs(User::factory()->admin()->create());
    $url = route('admin.applications.show', $application);
    $full = $this->get($url)->assertOk()->assertSee('id="admin-sidebar"', false);
    $partial = $this->get($url, ['X-Admin-Navigation' => 'partial'])->assertOk()
        ->assertSeeText($application->reference_number)
        ->assertSee('data-admin-page-frame', false)
        ->assertSee('class="sidebar-nav', false)
        ->assertSee('data-admin-breadcrumb', false)
        ->assertDontSee('id="admin-sidebar"', false)
        ->assertDontSee('function adminShell()', false);
    expect($partial->baseResponse->getVary())->toContain('X-Admin-Navigation')
        ->and(strlen($partial->getContent()))->toBeLessThan(strlen($full->getContent()));
});

test('applicant cannot access admin panel', function (): void {
    $applicant = User::factory()->asApplicant()->create();

    $response = $this->actingAs($applicant)->get('/admin');

    expect($response->status())->not->toBe(200);
});

test('menu permissions are respected in admin navigation', function (): void {
    $screeningOfficer = User::factory()->screeningOfficer()->create();

    $this->actingAs($screeningOfficer)
        ->get('/admin')
        ->assertOk()
        ->assertSeeText(__('menus.screening'))
        ->assertDontSeeText(__('menus.users'));
});

test('language switcher works for admin users', function (): void {
    $admin = User::factory()->admin()->create();

    $response = $this->actingAs($admin)->get(route('lang.switch', 'am'));

    $response->assertRedirect();
    $response->assertSessionHas('locale', 'am');
    expect($admin->fresh()->preferred_locale)->toBe('am');
});

test('amharic admin layout renders localized dashboard labels', function (): void {
    $admin = User::factory()->admin()->create(['preferred_locale' => 'am']);

    $this->actingAs($admin)
        ->get('/admin')
        ->assertOk()
        ->assertSee('locale-am', false)
        ->assertSeeText(__('dashboard.title'))
        ->assertSeeText(__('dashboard.kpi.open_vacancies'));
});

test('sensitive applicant data is hidden from non hr roles', function (): void {
    $applicant = Applicant::factory()->create([
        'full_name' => 'Sensitive Applicant',
        'email' => 'sensitive@example.com',
        'phone' => '0911000000',
    ]);

    Application::factory()->create([
        'applicant_id' => $applicant->id,
    ]);

    $screeningOfficer = User::factory()->screeningOfficer()->create();

    $this->actingAs($screeningOfficer)
        ->get('/admin')
        ->assertOk()
        ->assertSeeText(__('dashboard.restricted'))
        ->assertDontSeeText('Sensitive Applicant')
        ->assertDontSeeText('sensitive@example.com')
        ->assertDontSeeText('0911000000');
});

test('users page requires users view permission', function (): void {
    $screeningOfficer = User::factory()->screeningOfficer()->create();

    $this->actingAs($screeningOfficer)
        ->get('/admin/users')
        ->assertForbidden();
});

test('admin users list does not display applicant accounts', function (): void {
    $admin = User::factory()->admin()->create(['name' => 'Admin User']);
    $applicant = User::factory()->asApplicant()->create(['name' => 'Applicant User']);

    $this->actingAs($admin)
        ->get('/admin/users')
        ->assertOk()
        ->assertSeeText('Admin User')
        ->assertDontSeeText('Applicant User')
        ->assertDontSeeText('applicant');

    $this->actingAs($admin)
        ->get('/admin/users?role=applicant')
        ->assertOk()
        ->assertDontSeeText($applicant->name);
});

test('roles page requires roles view permission', function (): void {
    $screeningOfficer = User::factory()->screeningOfficer()->create();

    $this->actingAs($screeningOfficer)
        ->get('/admin/roles')
        ->assertForbidden();
});

test('vacancies page requires vacancies view permission', function (): void {
    $reportViewer = User::factory()->reportViewer()->create();

    $this->actingAs($reportViewer)
        ->get('/admin/vacancies')
        ->assertForbidden();
});

test('applications page requires applications view permission', function (): void {
    $reportViewer = User::factory()->reportViewer()->create();

    $this->actingAs($reportViewer)
        ->get('/admin/applications')
        ->assertForbidden();
});

test('screening page requires screening view permission', function (): void {
    $reportViewer = User::factory()->reportViewer()->create();

    $this->actingAs($reportViewer)
        ->get('/admin/screening')
        ->assertForbidden();
});

test('passed screening page requires screening view permission', function (): void {
    $reportViewer = User::factory()->reportViewer()->create();

    $this->actingAs($reportViewer)
        ->get('/admin/screening/passed')
        ->assertForbidden();
});

test('failed screening page requires screening view permission', function (): void {
    $reportViewer = User::factory()->reportViewer()->create();

    $this->actingAs($reportViewer)
        ->get('/admin/screening/failed')
        ->assertForbidden();
});

test('reports page requires reports view permission', function (): void {
    $screeningOfficer = User::factory()->screeningOfficer()->create();

    $this->actingAs($screeningOfficer)
        ->get('/admin/reports')
        ->assertForbidden();
});

test('settings page requires settings view permission', function (): void {
    $screeningOfficer = User::factory()->screeningOfficer()->create();

    $this->actingAs($screeningOfficer)
        ->get('/admin/settings')
        ->assertForbidden();
});

test('authorized admin can access integrated settings page', function (): void {
    $admin = User::factory()->admin()->create();

    $this->actingAs($admin)
        ->get('/admin/settings')
        ->assertOk()
        ->assertSee(__('settings.allowed_file_types'))
        ->assertSee(__('settings.available_languages'))
        ->assertSee(__('settings.fallback_language'))
        ->assertSee(__('settings.email_sender_name'));
});

test('audit logs page requires audit view permission', function (): void {
    $screeningOfficer = User::factory()->screeningOfficer()->create();

    $this->actingAs($screeningOfficer)
        ->get('/admin/audit-logs')
        ->assertForbidden();
});

test('admin route list contains expected admin routes', function (): void {
    Artisan::call('route:list', ['--path' => 'admin']);
    $output = Artisan::output();

    expect($output)->toContain('admin.dashboard')
        ->toContain('admin.users.index')
        ->toContain('admin.vacancies.index')
        ->toContain('admin.screening.index')
        ->toContain('admin.settings.index');
});

test('app css self-hosts abyssinica sil for amharic', function (): void {
    $css = file_get_contents(resource_path('css/app.css'));

    // Self-hosted, limited to Ethiopic code points, and first in every font stack
    // so all Amharic text renders in Abyssinica SIL across admin, applicant and public.
    expect($css)->toContain("url('/fonts/abyssinica/AbyssinicaSIL-Regular.woff2')")
        ->toContain('unicode-range: U+1200-137F')
        ->toContain("--font-sans: 'Abyssinica SIL'")
        ->toContain("--font-public: 'Abyssinica SIL'");
});

test('authorized admin can preview applicant profile document inline', function (): void {
    Storage::fake('local');

    $admin = User::factory()->admin()->create();
    $applicant = Applicant::factory()->create();

    $path = 'applicant-documents/'.$applicant->id.'/sample.pdf';
    Storage::disk('local')->put($path, 'fake pdf content');

    $document = ApplicantProfileDocument::create([
        'applicant_id' => $applicant->id,
        'document_type' => 'documents',
        'file_name' => 'sample.pdf',
        'original_name' => 'sample.pdf',
        'file_path' => $path,
        'file_type' => 'application/pdf',
        'file_size' => strlen('fake pdf content'),
    ]);

    $this->actingAs($admin)
        ->get(route('admin.profile-documents.preview', $document))
        ->assertOk()
        ->assertHeader('Content-Disposition', 'inline; filename="sample.pdf"');
});

test('admin applicant detail page renders profile document download link', function (): void {
    $admin = User::factory()->admin()->create();
    $applicant = Applicant::factory()->create();

    $document = ApplicantProfileDocument::create([
        'applicant_id' => $applicant->id,
        'document_type' => 'documents',
        'file_name' => 'profile.pdf',
        'original_name' => 'profile.pdf',
        'file_path' => 'applicant-documents/'.$applicant->id.'/profile.pdf',
        'file_type' => 'application/pdf',
        'file_size' => 1024,
    ]);

    $this->actingAs($admin)
        ->get(route('admin.applicants.show', $applicant))
        ->assertOk()
        ->assertSee(route('admin.profile-documents.download', $document), false)
        ->assertDontSee('admin.applicant-profile-documents.download', false);
});

test('authorized admin can download applicant profile document', function (): void {
    Storage::fake('local');

    $admin = User::factory()->admin()->create();
    $applicant = Applicant::factory()->create();

    $path = 'applicant-documents/'.$applicant->id.'/download.pdf';
    Storage::disk('local')->put($path, 'fake pdf content');

    $document = ApplicantProfileDocument::create([
        'applicant_id' => $applicant->id,
        'document_type' => 'documents',
        'file_name' => 'download.pdf',
        'original_name' => 'download.pdf',
        'file_path' => $path,
        'file_type' => 'application/pdf',
        'file_size' => strlen('fake pdf content'),
    ]);

    $this->actingAs($admin)
        ->get(route('admin.profile-documents.download', $document))
        ->assertOk()
        ->assertDownload('download.pdf');
});

test('system favicon can be uploaded from settings and renders in admin layout', function (): void {
    Storage::fake('public');

    $admin = User::factory()->admin()->create();
    $file = UploadedFile::fake()->image('favicon.png', 32, 32)->size(10);

    $this->actingAs($admin)
        ->put(route('admin.settings.update'), [
            'org' => [
                'favicon' => $file,
            ],
        ])
        ->assertRedirect();

    $favicon = Setting::get('org.favicon');

    expect($favicon)->toBeString()->not->toBe('');
    Storage::disk('public')->assertExists($favicon);

    $this->actingAs($admin)
        ->get('/admin')
        ->assertOk()
        ->assertSee('rel="icon"', false)
        // Pages link a small WebP copy of the upload (the original stays untouched).
        ->assertSee(Storage::url(OptimizedImage::favicon($favicon)), false);
});

test('admin logo size setting is saved and rendered in admin layout', function (): void {
    $admin = User::factory()->admin()->create();

    $this->actingAs($admin)
        ->put(route('admin.settings.update'), [
            'appearance' => [
                'logo_size' => 56,
            ],
        ])
        ->assertRedirect();

    expect((int) Setting::get('appearance.logo_size'))->toBe(56);

    $this->actingAs($admin)
        ->get('/admin')
        ->assertOk()
        ->assertSee('width: 56px; height: 56px;', false);
});

test('settings save typed system values and runtime mail configuration', function (): void {
    $admin = User::factory()->admin()->create();

    $this->actingAs($admin)
        ->put(route('admin.settings.update'), [
            'app' => [
                'available_locales' => ['en', 'am'],
                'fallback_locale' => 'am',
                'date_format' => 'Y-m-d',
            ],
            'recruitment' => [
                'max_file_size_mb' => 3,
                'allowed_file_types' => ['pdf', 'png'],
                'allow_registration' => '0',
                'show_archived_vacancies' => '1',
            ],
            'localization' => [
                'default_locale' => 'am',
                'show_language_switcher' => '0',
            ],
            'mail' => [
                'from_name' => 'Recruitment Office',
                'from_address' => 'jobs@example.com',
            ],
            'security' => [
                'session_timeout' => 45,
                'login_attempts' => 4,
            ],
        ])
        ->assertRedirect();

    expect(Setting::get('app.available_locales'))->toBe(['en', 'am'])
        ->and(Setting::get('app.fallback_locale'))->toBe('am')
        ->and(Setting::get('recruitment.allowed_file_types'))->toBe(['pdf', 'png'])
        ->and(Setting::get('recruitment.max_file_size_mb'))->toBe(3)
        ->and(Setting::get('recruitment.allow_registration'))->toBeFalse()
        ->and(Setting::get('recruitment.show_archived_vacancies'))->toBeTrue()
        ->and(Setting::get('localization.show_language_switcher'))->toBeFalse()
        ->and(Setting::get('mail.from_name'))->toBe('Recruitment Office')
        ->and(Setting::get('mail.from_address'))->toBe('jobs@example.com')
        ->and(config('mail.from.name'))->toBe('Recruitment Office')
        ->and(config('mail.from.address'))->toBe('jobs@example.com');
});
