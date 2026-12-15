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
use Illuminate\View\View;

/** QA: Advisers add Moderators. The Moderator sets their own password through an emailed link. */
class AdviserModeratorAccountController extends Controller
{
    /** QA: Moderators have their own page, apart from Manage Helpers. */
    public function index(Request $request): View
    {
        abort_unless($request->user()?->role === 'adviser' && $request->user()->is_active, 403);
        $moderators = Moderator::with('user:id,is_active')->orderBy('first_name')->orderBy('last_name')->paginate(15)->withQueryString();

        return view('adviser.moderators', ['moderators' => $moderators, 'adviser' => app(AdviserScope::class)->actor()]);
    }

    /** The form is a dialog on Manage Moderators; old links open it there. */
    public function create(Request $request): RedirectResponse
    {
        abort_unless($request->user()?->role === 'adviser' && $request->user()->is_active, 403);

        return redirect()->route('adviser.moderators', ['add' => 'moderator']);
    }

    public function store(Request $request, StaffAccountProvisioner $accounts): RedirectResponse
    {
        abort_unless($request->user()?->role === 'adviser' && $request->user()->is_active, 403);
        $data = $request->validate([
            'first_name' => 'required|string|max:100',
            'last_name' => 'required|string|max:100',
            'email' => 'required|email:rfc|max:255',
        ] + Moderator::shiftRules(), Moderator::shiftMessages());
        $adviser = app(AdviserScope::class)->actor();

        $shift = Moderator::shiftLabel($data['shift_start'], $data['shift_end']);
        // Not Available until the Moderator sets their password through the emailed link.
        $moderator = $accounts->create('moderator', Moderator::class, \Illuminate\Support\Arr::only($data, ['first_name', 'last_name', 'email']),
            ['assigned_shift' => $shift, 'shift_start' => $data['shift_start'], 'shift_end' => $data['shift_end'], 'status' => Moderator::AWAITING_ACTIVATION],
            'COMPASS - Your Moderator account',
            'Your Adviser '.$adviser->full_name.' created your COMPASS Moderator account.',
            function (User $user, Moderator $moderator) use ($adviser, $request) {
                SupportAudit::record('moderator_account_created_by_adviser', $moderator, ['adviser_id' => $adviser->id, 'creator_id' => $request->user()->id, 'assigned_shift' => $moderator->assigned_shift]);
                Notification::create(['user_account_id' => $user->id, 'notification_type' => 'system', 'title' => 'Welcome to COMPASS',
                    'message' => 'Your Moderator account was created by '.$adviser->full_name.'.'.($moderator->assigned_shift ? ' Assigned shift: '.$moderator->assigned_shift.'.' : ''), 'link' => '/moderator/dashboard']);
            });

        return redirect()->route('adviser.moderators')
            ->with('success', 'Moderator account created. '.$moderator->first_name.' was emailed a link to set their password and shows as Awaiting activation until then.');
    }
}
