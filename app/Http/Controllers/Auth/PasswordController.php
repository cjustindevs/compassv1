<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rules\Password;

class PasswordController extends Controller
{
    /**
     * Update the user's password.
     */
    public function update(Request $request): RedirectResponse
    {
        $validated = $request->validateWithBag('updatePassword', [
            'current_password' => ['required', 'current_password'],
            'password' => ['required', Password::defaults(), 'confirmed'],
        ]);

        $request->user()->update([
            'password' => Hash::make($validated['password']),
        ]);
        // A changed password ends every other signed-in device, so an old or stolen session stops working.
        app(\App\Services\LoginSessionService::class)->revokeOthers($request->user(), $request->session()->getId());

        if ($request->user()->role === 'admin') app(\App\Services\AuditLogger::class)->record($request->user(),\App\Services\AuditLogger::PASSWORD_CHANGED,'authentication','Administrator password changed.',$request);
        return back()->with('status', 'password-updated');
    }
}
