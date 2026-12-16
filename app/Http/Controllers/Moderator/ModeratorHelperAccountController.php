<?php

namespace App\Http\Controllers\Moderator;

use App\Http\Controllers\Controller;
use App\Models\Adviser;
use App\Models\Helper;
use App\Models\Notification;
use App\Models\User;
use App\Services\StaffAccountProvisioner;
use App\Services\SupportAudit;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * QA: Moderators add Helpers and choose the supervising Adviser. A Moderator cannot vouch for a
 * student's enrollment or training, so the Helper starts "pending verification" and the chosen
 * Adviser verifies them with the existing verification step before they can take sessions.
 */
class ModeratorHelperAccountController extends Controller
{
    public function create(Request $request): View
    {
        abort_unless($request->user()?->role === 'moderator' && $request->user()->is_active, 403);

        return view('moderator.helper-create', ['advisers' => $this->advisers()]);
    }

    public function store(Request $request, StaffAccountProvisioner $accounts): RedirectResponse
    {
        abort_unless($request->user()?->role === 'moderator' && $request->user()->is_active, 403);
        $data = $request->validate([
            'first_name' => 'required|string|max:100',
            'last_name' => 'required|string|max:100',
            'email' => 'required|email:rfc|max:255',
            'student_id' => Helper::STUDENT_ID_RULE,
            'adviser_id' => 'required|integer',
        ], ['adviser_id.required' => 'Choose the Adviser who will supervise this Helper.',
            'student_id.required' => 'Enter the Helper\'s Student ID.',
            'student_id.regex' => 'Use letters, numbers, dashes or slashes only.',
        ]);
        $data['student_id'] = Helper::normalizeStudentId($data['student_id']);
        if (Helper::studentIdTaken($data['student_id'])) {
            throw ValidationException::withMessages(['student_id' => 'This Student ID already has a Helper account.']);
        }
        if ($same = Helper::withSameName($data['first_name'], $data['last_name'])) {
            throw ValidationException::withMessages(['first_name' => 'A Helper named '.$same->full_name.' already exists. Check Manage Team before adding them again.']);
        }

        $adviser = $this->advisers()->firstWhere('id', (int) $data['adviser_id']);
        if (! $adviser) {
            throw ValidationException::withMessages(['adviser_id' => 'Choose an active Adviser from the list.']);
        }
        if (! Helper::canAddHelperToAdviser($adviser->id)) {
            throw ValidationException::withMessages(['adviser_id' => $adviser->full_name.' already supervises '.\App\Support\ProgramRules::helpersPerAdviser().' Helpers. Choose another Adviser.']);
        }

        $helper = $accounts->create('helper', Helper::class, $data, ['adviser_id' => $adviser->id, 'verification_status' => 'pending', 'student_id' => $data['student_id']],
            'COMPASS - Your Helper account',
            'A COMPASS Moderator created your Helper account. Your Adviser '.$adviser->full_name.' will verify your enrollment and training before you can take sessions.',
            function (User $user, Helper $helper) use ($adviser, $request) {
                SupportAudit::record('helper_account_created_by_moderator', $helper, ['adviser_id' => $adviser->id, 'creator_id' => $request->user()->id]);
                Notification::create(['user_account_id' => $user->id, 'notification_type' => 'system', 'title' => 'Welcome to COMPASS',
                    'message' => 'Your Helper account was created. Your Adviser '.$adviser->full_name.' will verify your enrollment and training before you can take sessions.',
                    'link' => '/helper/dashboard']);
                Notification::create(['user_account_id' => $adviser->user_account_id, 'notification_type' => 'assignment', 'title' => 'New Helper to verify',
                    'message' => 'A Moderator added '.$helper->full_name.' under your supervision. Verify their enrollment and training before they can take sessions.',
                    'link' => '/adviser/helper/'.$helper->id]);
            });

        return redirect()->route('moderator.manage')
            ->with('success', 'Helper account created for '.$helper->full_name.'. '.$adviser->full_name.' was asked to verify them, and the Helper was emailed a link to set their password.');
    }

    /** Active, approved Advisers with how many Helper places they have left. */
    private function advisers()
    {
        return Adviser::whereHas('user', fn ($q) => $q->where('role', 'adviser')->where('is_active', true)->approved())
            ->orderBy('first_name')->orderBy('last_name')->orderBy('id')->get()
            ->each(fn (Adviser $adviser) => $adviser->remaining_slots = Helper::getRemainingSlotsForAdviser($adviser->id));
    }
}
