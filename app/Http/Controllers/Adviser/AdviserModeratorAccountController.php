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

        // Dec 23: Advisers see each Moderator's paired Helpers and next duty, read-only.
        $ids = $moderators->getCollection()->pluck('id');
        $pairings = \App\Models\ModeratorPairing::current()->with('helper')->whereIn('moderator_id', $ids)->get()->groupBy('moderator_id');
        $nextDuty = \App\Models\ModeratorDuty::whereIn('moderator_id', $ids)->where('status', \App\Models\ModeratorDuty::SCHEDULED)
            ->whereDate('date', '>=', now('Asia/Manila')->toDateString())->orderBy('date')->orderBy('shift_start')->get()->unique('moderator_id')->keyBy('moderator_id');

        return view('adviser.moderators', ['moderators' => $moderators, 'adviser' => app(AdviserScope::class)->actor(), 'pairings' => $pairings, 'nextDuty' => $nextDuty]);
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
        ]);
        $adviser = app(AdviserScope::class)->actor();

        // Not Available until the Moderator sets their password through the emailed link.
        $moderator = $accounts->create('moderator', Moderator::class, \Illuminate\Support\Arr::only($data, ['first_name', 'last_name', 'email']),
            ['status' => Moderator::AWAITING_ACTIVATION],
            'COMPASS - Your Moderator account',
            'Your Adviser '.$adviser->full_name.' created your COMPASS Moderator account.',
            function (User $user, Moderator $moderator) use ($adviser, $request) {
                SupportAudit::record('moderator_account_created_by_adviser', $moderator, ['adviser_id' => $adviser->id, 'creator_id' => $request->user()->id]);
                Notification::create(['user_account_id' => $user->id, 'notification_type' => 'system', 'title' => 'Welcome to COMPASS',
                    'message' => 'Your Moderator account was created by '.$adviser->full_name.'. Your duty days are on the Schedules page.', 'link' => '/moderator/dashboard']);
            });

        return redirect()->route('adviser.moderators')
            ->with('success', 'Moderator account created. '.$moderator->first_name.' was emailed a link to set their password and shows as Awaiting activation until then.');
    }
}
