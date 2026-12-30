<?php

namespace App\Providers;

use App\Actions\Settings\ApplyMailSettings;
use App\Enums\UserStatus;
use App\Models\ApplicantProfileDocument;
use App\Models\Application;
use App\Models\ApplicationDocument;
use App\Models\AuditLog;
use App\Models\Institution;
use App\Models\Setting;
use App\Models\User;
use App\Models\Vacancy;
use App\Policies\ApplicantProfileDocumentPolicy;
use App\Policies\ApplicationDocumentPolicy;
use App\Policies\ApplicationPolicy;
use App\Policies\AuditLogPolicy;
use App\Policies\InstitutionPolicy;
use App\Policies\SettingPolicy;
use App\Policies\UserPolicy;
use App\Policies\VacancyPolicy;
use App\Services\Queue\WorkQueueAfterVisit;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Mail\MailManager;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\ServiceProvider;
use Throwable;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(ApplyMailSettings::class);

        // Kept from before a visitor's language replaces it.
        $defaultLocale = (string) config('app.locale');
        $this->app->bind(WorkQueueAfterVisit::class, fn ($app) => new WorkQueueAfterVisit($app, $defaultLocale));
        $this->app->afterResolving('mail.manager', function (MailManager $manager): void {
            app(ApplyMailSettings::class)->handle($manager);
        });
    }

    public function boot(): void
    {
        // Safety net: a production server must never show debug pages or stack
        // traces, even if APP_DEBUG=true slips into its .env.
        if ($this->app->isProduction() && config('app.debug')) {
            config(['app.debug' => false]);
            Log::warning('APP_DEBUG=true ignored because APP_ENV=production. Set APP_DEBUG=false in .env.');
        }

        $this->applySystemSettings();
        $this->configureRateLimiting();

        // Runs once the page has been sent to the visitor.
        if (! $this->app->runningInConsole()) {
            $this->app->terminating(fn () => $this->app->make(WorkQueueAfterVisit::class)->handle());
        }

        // Limits quoted in validation messages follow the page's calendar too.
        foreach (['after', 'after_or_equal', 'before', 'before_or_equal', 'date_equals'] as $rule) {
            Validator::replacer($rule, function (string $message, string $attribute, string $rule, array $parameters, $validator): string {
                $limit = (string) $parameters[0];

                return str_replace(':date', match (true) {
                    ! strtotime($limit) => $validator->getDisplayableAttribute($limit),
                    app()->getLocale() === 'am' => et_date($limit),
                    default => $validator->getDisplayableValue($attribute, $limit),
                }, $message);
            });
        }

        Queue::before(function (): void {
            if ($this->app->resolved('mail.manager')) {
                app(ApplyMailSettings::class)->handle(app('mail.manager'));
            }
        });

        User::deleting(function (User $user): bool {
            if (! $user->isSuperAdmin()) {
                return true;
            }

            return User::role('super_admin')
                ->where('status', UserStatus::Active->value)
                ->whereKeyNot($user->id)
                ->exists();
        });

        User::updating(function (User $user): bool {
            if (! $user->isSuperAdmin() || ! $user->isDirty('status')) {
                return true;
            }

            if ($user->getOriginal('status') !== UserStatus::Active->value && $user->getOriginal('status') !== UserStatus::Active) {
                return true;
            }

            if ($user->status === UserStatus::Active || $user->status === UserStatus::Active->value) {
                return true;
            }

            return User::role('super_admin')
                ->where('status', UserStatus::Active->value)
                ->whereKeyNot($user->id)
                ->exists();
        });

        // Super admin bypasses all gates (permission-level access)
        Gate::before(function (User $user, string $_ability) {
            if ($user->isSuperAdmin()) {
                return true;
            }
        });

        // Applicants are completely blocked from admin-level gates
        Gate::after(function (User $user, string $ability, ?bool $result) {
            if ($result === null && $user->hasRole('applicant')) {
                // Allow only applicant-prefixed permissions for applicants
                if (! str_starts_with($ability, 'applicant.')) {
                    return false;
                }
            }
        });

        // Mirror the role lists on the schedules / final-results routes so views
        // only show links the user can actually open.
        $examInterviewStaff = ['admin', 'hr_manager', 'exam_officer', 'interview_officer'];
        Gate::define('schedules.access', fn (User $user) => $user->hasAnyRole([...$examInterviewStaff, 'hr_officer']));
        Gate::define('schedules.manage', fn (User $user) => $user->hasAnyRole($examInterviewStaff));
        Gate::define('final-results.access', fn (User $user) => $user->hasAnyRole([...$examInterviewStaff, 'hr_officer']));

        Gate::policy(User::class, UserPolicy::class);
        Gate::policy(Institution::class, InstitutionPolicy::class);
        Gate::policy(Vacancy::class, VacancyPolicy::class);
        Gate::policy(Application::class, ApplicationPolicy::class);
        Gate::policy(ApplicationDocument::class, ApplicationDocumentPolicy::class);
        Gate::policy(ApplicantProfileDocument::class, ApplicantProfileDocumentPolicy::class);
        Gate::policy(AuditLog::class, AuditLogPolicy::class);
        Gate::policy(Setting::class, SettingPolicy::class);
    }

    private function applySystemSettings(): void
    {
        try {
            config([
                'app.fallback_locale' => Setting::get('app.fallback_locale', config('app.fallback_locale', 'en')),
                'app.available_locales' => Setting::get('app.available_locales', config('app.available_locales', ['en', 'am'])),
            ]);
        } catch (Throwable) {
            // Settings table may not exist during install, migrations, or early bootstrap.
        }
    }

    private function configureRateLimiting(): void
    {
        RateLimiter::for('login', function (Request $request): Limit {
            try {
                $attempts = (int) Setting::get('security.login_attempts', 5);
            } catch (Throwable) {
                $attempts = 5;
            }

            $attempts = min(max($attempts, 3), 20);
            $email = strtolower((string) $request->input('email'));

            return Limit::perMinute($attempts)->by($email.'|'.$request->ip());
        });
    }
}
