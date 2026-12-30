<?php

declare(strict_types=1);

namespace App\Support;

use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Route;
use Illuminate\Routing\Router;
use Throwable;

/**
 * After sign-in, send the user back to the page they were trying to open,
 * but only when their role can actually open it. Otherwise they go to their
 * own home page instead of a 403 (e.g. a super admin who last tried
 * /applicant/dashboard while signed out).
 */
final class SafeIntendedRedirect
{
    public function __construct(private readonly Router $router) {}

    public function to(Request $request, User $user, string $fallback): RedirectResponse
    {
        $intended = $request->session()->pull('url.intended');

        if (is_string($intended) && $this->userCanOpen($user, $intended, $request)) {
            return redirect()->to($intended);
        }

        return redirect()->to($fallback);
    }

    public function userCanOpen(User $user, string $url, Request $current): bool
    {
        // Never follow an intended URL off this site.
        $host = parse_url($url, PHP_URL_HOST);
        if ($host !== null && $host !== $current->getHost()) {
            return false;
        }

        try {
            $route = $this->router->getRoutes()->match(Request::create($url, 'GET'));
        } catch (Throwable) {
            return false;
        }

        foreach ($route->gatherMiddleware() as $middleware) {
            if (is_string($middleware) && ! $this->passes($user, $middleware, $route)) {
                return false;
            }
        }

        return true;
    }

    private function passes(User $user, string $middleware, Route $route): bool
    {
        [$name, $args] = array_pad(explode(':', $middleware, 2), 2, '');
        $options = array_filter(explode('|', $args));

        return match ($name) {
            'admin' => $user->canAccessAdminArea(),
            'applicant' => $user->hasRole('applicant'),
            'guest' => false,
            'permission' => $this->canAny($user, $options),
            'role' => $user->hasAnyRole($options),
            'role_or_permission' => $user->hasAnyRole($options) || $this->canAny($user, $options),
            // Model-bound abilities need route parameters; leave those to the page itself.
            'can' => str_contains($args, ',') || $user->can($args),
            default => true,
        };
    }

    /** @param  list<string>  $abilities */
    private function canAny(User $user, array $abilities): bool
    {
        foreach ($abilities as $ability) {
            try {
                if ($user->can($ability)) {
                    return true;
                }
            } catch (Throwable) {
                // Unknown permission names simply do not grant access.
            }
        }

        return false;
    }
}
