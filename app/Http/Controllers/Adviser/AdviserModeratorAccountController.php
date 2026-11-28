<?php

namespace App\Http\Controllers\Adviser;

use App\Http\Controllers\Controller;
use App\Models\Moderator;
use App\Models\Notification;
use App\Models\User;
use App\Services\AdviserScope;
use App\Services\StaffAccountProvisioner;
use App\Services\SupportAudit;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/** QA: Advisers add Moderators. The Moderator sets their own password through an emailed link. */
class AdviserModeratorAccountController extends Controller
{
    /** The form is a dialog on Manage Helpers; old links open it there. */
    public function create(Request $request): RedirectResponse
    {
        abort_unless($request->user()?->role === 'adviser' && $request->user()->is_active, 403);

        return redirect()->route('adviser.helpers', ['add' => 'moderator']);
    }

    public function store(Request $request, StaffAccountProvisioner $accounts): RedirectResponse
    {
        abort_unless($request->user()?->role === 'adviser' && $request->user()->is_active, 403);
        $data = $request->validate([
            'first_name' => 'required|string|max:100',
            'last_name' => 'required|string|max:100',
            'email' => 'required|email:rfc|max:255',
            'assigned_shift' => 'nullable|string|max:100',
        ]);
        $adviser = app(AdviserScope::class)->actor();

        $shift = trim((string) ($data['assigned_shift'] ?? '')) ?: null;
        $moderator = $accounts->create('moderator', Moderator::class, $data, ['assigned_shift' => $shift],
            'COMPASS - Your Moderator account',
            'Your Adviser '.$adviser->full_name.' created your COMPASS Moderator account.',
            function (User $user, Moderator $moderator) use ($adviser, $request) {
                SupportAudit::record('moderator_account_created_by_adviser', $moderator, ['adviser_id' => $adviser->id, 'creator_id' => $request->user()->id, 'assigned_shift' => $moderator->assigned_shift]);
                Notification::create(['user_account_id' => $user->id, 'notification_type' => 'system', 'title' => 'Welcome to COMPASS',
                    'message' => 'Your Moderator account was created by '.$adviser->full_name.'.'.($moderator->assigned_shift ? ' Assigned shift: '.$moderator->assigned_shift.'.' : ''), 'link' => '/moderator/dashboard']);
            });

        return redirect()->route('adviser.helpers')
            ->with('success', 'Moderator account created. '.$moderator->first_name.' was emailed a link to set their password.');
    }
}
