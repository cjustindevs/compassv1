<?php

namespace App\Http\Controllers;

use App\Services\SensitiveGuard;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class SensitiveGuardController extends Controller
{
    public function __invoke(Request $request, SensitiveGuard $guard): JsonResponse
    {
        $data = $request->validate([
            'action' => ['required', Rule::in(array_keys(SensitiveGuard::ACTIONS))],
            'context' => ['required', 'string', 'max:2000'],
        ]);

        $context = SensitiveGuard::open($data['context'], $request->user());
        abort_if($context === null, 403);

        return response()->json(['recorded' => $guard->record($request->user(), $data['action'], $context, $request)]);
    }
}
