<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\Response;

/** Records when a person was last active (at most once a minute), for "Online now" and "Last seen". */
class TrackLastSeen
{
    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);
        $user = $request->user();
        if ($user && (! $user->last_seen_at || $user->last_seen_at->lt(now()->subMinute()))) {
            try {
                DB::table('users')->where('id', $user->id)->update(['last_seen_at' => now()]);
            } catch (\Throwable $e) {
                report($e);
            }
        }

        return $response;
    }
}
