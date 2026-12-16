<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureUserRole
{
    private const ROLE_NAMES = [
        'admin' => 'Administrator', 'adviser' => 'Adviser', 'helper' => 'Helper',
        'moderator' => 'Moderator', 'professional' => 'Professional', 'seeker' => 'Seeker',
    ];

    public function handle(Request $request, Closure $next, string ...$roles): Response
    {
        $user = $request->user();

        if (! $user || !$user->is_active || ! in_array($user->role, $roles, true)) {
            // A signed-in person who opens another role's page (for example an Administrator tab left open
            // after someone else signed in on the same browser) is taken to their own dashboard with a notice.
            // Form posts, background checks and inactive accounts still receive the 403.
            if ($user && $user->is_active && $request->isMethod('GET') && ! $request->expectsJson() && ! $request->ajax()
                && ! $request->routeIs('dashboard', $user->role.'.dashboard')) {
                $page = collect($roles)->map(fn ($role) => self::ROLE_NAMES[$role] ?? ucfirst($role))->join(', ', ' or ');

                // Straight to the role's own dashboard: going through /dashboard would add a second redirect and lose the notice.
                $home = \Illuminate\Support\Facades\Route::has($user->role.'.dashboard') ? $user->role.'.dashboard' : 'dashboard';

                return redirect()->route($home)->with('info', 'That page is for '.$page.' accounts. You are signed in as '
                    .(self::ROLE_NAMES[$user->role] ?? ucfirst((string) $user->role)).', so we opened your dashboard instead.');
            }
            abort(403, 'You do not have permission to access this page.');
        }

        if ($user->role === 'adviser') {
            app(\App\Services\AdviserScope::class)->actor($user);
        }

        $response = $next($request);
        if ($user->role === 'adviser') {
            $response->headers->set('Cache-Control', 'private, no-store');
        }
        return $response;
    }
}
