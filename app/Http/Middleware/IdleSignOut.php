<?php

namespace App\Http\Middleware;

use App\Models\Session;
use App\Services\AuditLogger;
use App\Services\LoginSessionService;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * Session timeout (COMPASS paper 6.3) for every role except Administrators, who have their own
 * stricter rule in AdminAccountSecurity. After IDLE_MINUTES (default 60) without activity the person
 * is signed out. Opening a page or doing something (sending a message, saving) counts as activity;
 * background checks do not. Nobody is signed out while they are in a live chat or voice session.
 */
class IdleSignOut
{
    private const KEY = 'last_activity_at';

    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        $minutes = (int) config('compass.idle_minutes', 60);
        // 0 turns the timeout off (the automated tests run with it off).
        if (! $user || $user->role === 'admin' || ! $request->hasSession() || $minutes <= 0) {
            return $next($request);
        }

        $idle = max(10, $minutes) * 60;
        $last = (int) $request->session()->get(self::KEY, 0);
        if ($last && now()->timestamp - $last > $idle && ! $this->inLiveSession($user)) {
            app(AuditLogger::class)->record($user, 'idle_sign_out', 'authentication', 'Signed out after '.intdiv($idle, 60).' minutes without activity.', $request);
            app(LoginSessionService::class)->revoke($user, $request->session()->getId());
            Auth::guard('web')->logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();
            if ($request->expectsJson()) {
                return response()->json(['message' => 'Signed out after inactivity.'], 401);
            }

            return redirect()->route('login')->withErrors(['email' => 'You were signed out after '.intdiv($idle, 60).' minutes without activity. Sign in again.']);
        }
        // A page view or any action counts; background GET checks (polling) do not.
        if (! $request->expectsJson() || ! $request->isMethod('GET') || ! $last) {
            $request->session()->put(self::KEY, now()->timestamp);
        }

        return $next($request);
    }

    private function inLiveSession($user): bool
    {
        $live = [Session::STATUS_ACTIVE, Session::STATUS_HELPER_ASSIGNED];

        return match ($user->role) {
            'seeker' => $user->helpSeeker && Session::where('seeker_id', $user->helpSeeker->id)->whereIn('session_status', $live)->exists(),
            'helper' => $user->helper && Session::where('helper_id', $user->helper->id)->whereIn('session_status', $live)->exists(),
            default => false,
        };
    }
}
