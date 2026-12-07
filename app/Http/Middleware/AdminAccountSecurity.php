<?php

namespace App\Http\Middleware;

use App\Services\AuditLogger;
use App\Services\LoginSessionService;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * Administrator accounts only: signed out after ADMIN_IDLE_MINUTES without activity
 * (background checks do not count as activity).
 */
class AdminAccountSecurity
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        if (! $user || $user->role !== 'admin' || ! $request->hasSession()) {
            return $next($request);
        }

        $idle = max(5, (int) config('compass.admin_idle_minutes', 30)) * 60;
        $last = (int) $request->session()->get('admin_last_activity', 0);
        if ($last && now()->timestamp - $last > $idle) {
            app(AuditLogger::class)->record($user, 'admin_idle_sign_out', 'authentication', 'Signed out after '.intdiv($idle, 60).' minutes without activity.', $request);
            app(LoginSessionService::class)->revoke($user, $request->session()->getId());
            Auth::guard('web')->logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();
            if ($request->expectsJson()) {
                return response()->json(['message' => 'Signed out after inactivity.'], 401);
            }

            return redirect()->route('login')->withErrors(['email' => 'You were signed out after '.intdiv($idle, 60).' minutes without activity. Sign in again.']);
        }
        if (! $request->expectsJson()) {
            $request->session()->put('admin_last_activity', now()->timestamp);
        }

        return $next($request);
    }
}
