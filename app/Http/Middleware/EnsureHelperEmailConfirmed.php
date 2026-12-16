<?php

namespace App\Http\Middleware;

use App\Services\HelperEmailConfirmation;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * COMPASS paper, Duplicate Registration Validation: a Helper account stays unusable until the email
 * is confirmed. Signed-in Helpers with an unconfirmed email can only open the confirmation page,
 * the password pages and sign out; background (JSON) requests get 403.
 */
class EnsureHelperEmailConfirmed
{
    private const ALLOWED_ROUTES = ['helper.email-confirm', 'helper.email-confirm.store', 'helper.email-confirm.send',
        'logout', 'password.request', 'password.email', 'password.reset', 'password.reset.signout', 'password.store',
        // Laravel's own email verification pages also confirm the address.
        'verification.notice', 'verification.verify', 'verification.send'];

    public function handle(Request $request, Closure $next): Response
    {
        if (! app(HelperEmailConfirmation::class)->needsConfirmation($request->user())
            || in_array($request->route()?->getName(), self::ALLOWED_ROUTES, true)) {
            return $next($request);
        }
        if ($request->expectsJson()) {
            return response()->json(['message' => 'Confirm your email to continue.'], 403);
        }

        return redirect()->route('helper.email-confirm');
    }
}
