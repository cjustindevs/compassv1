<?php

namespace App\Http\Controllers;

use App\Models\Referral;
use App\Services\IdentityVaultService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;

class IdentityVaultController extends Controller
{
    public function form(Request $request, Referral $referral)
    {
        abort_unless($request->user()->role === 'seeker' && $request->user()->helpSeeker?->id === $referral->session->seeker_id, 403);
        abort_unless($referral->canProvideIdentity(), 409, 'Identity details can be provided only after adviser approval, with your recorded consent, and while the referral is open.');
        return response()->view($request->boolean('embedded') ? 'session.identity-embedded' : 'session.identity', compact('referral'))->header('Cache-Control', 'no-store, private');
    }

    public function store(Request $request, Referral $referral, IdentityVaultService $vault)
    {
        // Never flash this form's input into the operational session database.
        $rules = array_fill_keys(IdentityVaultService::FIELDS, ['nullable', 'string', 'max:500']);
        $rules['real_name'] = ['required', 'string', 'max:200'];
        $rules['phone_number'] = ['nullable','required_without:email', 'string', 'regex:/^[+0-9 ()-]{7,30}$/'];
        $rules['email'] = ['nullable','required_without:phone_number', 'email', 'max:254'];
        $rules['age'] = ['nullable','integer','between:1,120'];
        $rules['gender'] = ['nullable','in:female,male,non_binary,prefer_not_to_say'];
        foreach (['emergency_contact_name','emergency_contact_phone','emergency_contact_relationship'] as $field) {
            $rules[$field] = $request->boolean('emergency_contact_authorized') ? ['nullable','string','max:200'] : ['prohibited'];
        }
        if ($request->boolean('emergency_contact_authorized')) {
            $rules['emergency_contact_name'][] = 'required_with:emergency_contact_phone,emergency_contact_relationship';
            $rules['emergency_contact_phone'][] = 'required_with:emergency_contact_name,emergency_contact_relationship';
            $rules['emergency_contact_phone'][] = 'regex:/^[+0-9 ()-]{7,30}$/';
        }
        $validator = Validator::make($request->only(IdentityVaultService::FIELDS), $rules, [
            'real_name.required' => 'Enter your full name so the Professional knows who they are meeting.',
        ]);
        if ($validator->fails()) {
            return response()->json(['message' => 'Please check the identity fields.', 'errors' => $validator->errors()], 422);
        }
        abort_unless($request->user()?->role === 'seeker' && $request->user()->is_active && $request->user()->helpSeeker?->id === $referral->session->seeker_id,403);
        abort_unless($referral->canProvideIdentity(),403);
        abort_unless($request->boolean('identity_disclosure'),422,'Confirm identity disclosure consent before submitting your details.');
        app(\App\Services\ConsentService::class)->decide($request->user(),'identity_disclosure','accepted',$referral->session_id,$referral->id,
            $request->boolean('emergency_contact_authorized') ? 'Referral contact and authorized emergency contact' : 'Referral contact');
        $vault->storeForReferral($referral, $validator->validated());
        // Earlier chat summaries reach the Professional only when the Seeker ticks this box; unticking it stops it.
        $referral->forceFill(['seeker_history_shared_at' => $request->boolean('share_earlier_summaries') ? ($referral->seeker_history_shared_at ?? now()) : null])->save();
        // Vault commits first. If operational coordination fails, a retry remains safe;
        // no professional can be assigned without the committed vault submission.
        // When the Adviser chose the Professional at approval, the referral goes to them now.
        $professional = app(\App\Services\ReferralManagementService::class)->deliverToPlannedProfessional($referral);
        if ($professional) {
            return response()->json(['message' => 'Details sent securely to '.$professional->full_name.'. They will contact you to set your first appointment.', 'professional' => $professional->full_name]);
        }
        // Updated details for a referral already with the Professional the Adviser chose: release the new version
        // to the same Professional on the Seeker's own consent, instead of asking the Adviser to release it again.
        $referral->refresh();
        if ($referral->professional_id && (int) $referral->professional_id === (int) $referral->planned_professional_id
            && in_array($referral->status, [\App\Models\Referral::STATUS_PENDING_PROFESSIONAL, \App\Models\Referral::STATUS_ACCEPTED, \App\Models\Referral::STATUS_IN_PROGRESS], true)) {
            $vault->releaseOnSeekerSubmission($referral);
            \App\Models\Notification::create([
                'user_account_id' => $referral->professional->user_account_id, 'title' => 'Seeker updated their contact details',
                'message' => 'Referral #'.$referral->id.': the Seeker updated their contact details. Open the referral to see the current details.',
                'notification_type' => 'referral', 'link' => '/professional/referral/'.$referral->id,
            ]);

            return response()->json(['message' => 'Your updated details were sent securely to '.$referral->professional->full_name.'.', 'professional' => $referral->professional->full_name]);
        }
        if ($referral->adviser?->user_account_id) {
            \App\Models\Notification::create([
                'user_account_id' => $referral->adviser->user_account_id, 'title' => 'Identity ready for release',
                'message' => 'Referral #' . $referral->id . ': identity details are saved. Open Professional coordination and assign a professional so the referral appears in their review queue. Identity release remains a separate authorized action.',
                'notification_type' => 'referral', 'link' => '/adviser/referral/' . $referral->id,
            ]);
        }
        return response()->json(['message' => 'Details saved securely. A COMPASS Adviser will coordinate the next step.']);
    }

    public function release(Request $request, Referral $referral, IdentityVaultService $vault)
    {
        $data=$request->validate(['fields'=>'nullable|array|min:1','fields.*'=>['required',\Illuminate\Validation\Rule::in(IdentityVaultService::FIELDS)],'reason'=>'nullable|string|min:20|max:1000']);
        $vault->releaseForReferral($referral,$data['fields'] ?? ['phone_number','email'],$data['reason'] ?? 'Contact details necessary for approved referral coordination');
        return back()->with('success', 'Identity released to the assigned professional.');
    }

    public function show(Referral $referral, IdentityVaultService $vault)
    {
        $identity = $vault->readForReferral($referral);
        return response()->view('professional.identity', compact('identity', 'referral'))
            ->header('Cache-Control', 'no-store, private')->header('Pragma', 'no-cache')->header('Referrer-Policy', 'no-referrer');
    }

    public function acknowledge(Referral $referral, IdentityVaultService $vault)
    {
        $vault->acknowledge($referral);
        return back()->with('success', 'Receipt acknowledged.');
    }

    public function emergency(Request $request, \App\Models\Session $session, IdentityVaultService $vault)
    {
        $reason = $request->input('reason');
        abort_unless(is_string($reason) && mb_strlen($reason) <= 1000, 422, 'A reason of 20–1000 characters is required.');
        $identity = $vault->emergencyRead($session, $reason);
        return response()->view('professional.emergency-identity', compact('identity', 'session'))
            ->header('Cache-Control', 'no-store, private')->header('Pragma', 'no-cache')->header('Referrer-Policy', 'no-referrer');
    }

    public const REVIEW_NOT_ALLOWED = 'Only the emergency coordinator for this case can record the identity access review. Ask the coordinator to record it, or have the case transferred to you from the emergency page.';

    public function reviewEmergency(Request $request, \App\Models\Session $session, IdentityVaultService $vault)
    {
        // Someone who may not record the review is told why on the same page instead of seeing a 403 screen.
        if (! $vault->canReviewEmergency($request->user(), $session)) {
            return back()->with('error', self::REVIEW_NOT_ALLOWED);
        }
        $data = $request->validate(['notes' => 'required|string|min:20|max:1000'], [
            'notes.required' => 'Write your review of the emergency identity access.',
            'notes.min' => 'Write at least 20 characters for the access review.',
        ]);
        abort_unless(mb_strlen(trim($data['notes'])) >= 20, 422);
        $vault->reviewEmergency($session, $data['notes']);
        return back()->with('success', 'Emergency access review recorded.');
    }
}
