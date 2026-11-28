<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * A success or error message is "flashed" for exactly one following request. Pages keep polling in
 * the background (notifications, emergency notice, unread counts), and with only a couple of PHP
 * workers one of those polls can be answered between a form's redirect and the page it redirects
 * to, using up the message so the person never sees it. Background JSON reads never show flash
 * messages, so they pass them on to the next request instead of consuming them.
 */
class KeepFlashDuringBackgroundChecks
{
    public function handle(Request $request, Closure $next): Response
    {
        if ($request->isMethod('GET') && $request->expectsJson() && $request->hasSession()) {
            $request->session()->reflash();
        }

        return $next($request);
    }
}
