<?php

namespace App\Http\Controllers\Helper;

use App\Http\Controllers\Controller;
use App\Services\HelperAttendanceService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/** Helper time in and time out (Dec 23). */
class HelperAttendanceController extends Controller
{
    private function reply(Request $request, string $message): JsonResponse|RedirectResponse
    {
        return $request->expectsJson() ? response()->json(['ok' => true, 'message' => $message]) : back()->with('success', $message);
    }

    public function timeIn(Request $request): JsonResponse|RedirectResponse
    {
        abort_unless($request->user()?->role === 'helper' && $request->user()->is_active && $request->user()->helper, 403);
        $record = app(HelperAttendanceService::class)->timeIn($request->user()->helper);

        return $this->reply($request, 'Timed in at '.$record->time_in->copy()->timezone('Asia/Manila')->format('g:i A').' PHT'.($record->isLate() ? ' (Late, '.$record->minutes_late.' min).' : '.'));
    }

    public function timeOut(Request $request): JsonResponse|RedirectResponse
    {
        abort_unless($request->user()?->role === 'helper' && $request->user()->is_active && $request->user()->helper, 403);
        $record = app(HelperAttendanceService::class)->timeOut($request->user()->helper);

        return $this->reply($request, 'Timed out at '.$record->time_out->copy()->timezone('Asia/Manila')->format('g:i A').' PHT'.($record->left_early ? ' (before your duty ended).' : '.'));
    }
}
