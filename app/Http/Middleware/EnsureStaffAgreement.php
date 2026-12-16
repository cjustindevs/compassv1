<?php

namespace App\Http\Middleware;

use App\Services\StaffAgreement;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Staff accept the confidentiality agreement before opening pages. Only page
 * loads are redirected: form posts and background requests continue, so a
 * live chat or a half-filled form is never cut off when the text first appears.
 */
class EnsureStaffAgreement
{
    private const ALLOWED_ROUTES = ['staff-agreement.show', 'staff-agreement.accept', 'staff-agreement.decline', 'logout',
        'password.request', 'password.email', 'password.reset', 'password.reset.signout', 'password.store',
        'verification.notice', 'verification.verify', 'verification.send',
        'helper.email-confirm', 'helper.email-confirm.store', 'helper.email-confirm.send'];

    public function handle(Request $request, Closure $next): Response
    {
        if (! $request->isMethod('GET') || $request->expectsJson() || $request->ajax()
            || in_array($request->route()?->getName(), self::ALLOWED_ROUTES, true)
            || ! app(StaffAgreement::class)->needsAcceptance($request->user())) {
            return $next($request);
        }

        return redirect()->guest(route('staff-agreement.show'));
    }
}
