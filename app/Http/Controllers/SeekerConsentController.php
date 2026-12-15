<?php
namespace App\Http\Controllers;
use App\Models\{ConsentRecord, Referral, Session};
use App\Services\{ConsentService, SeekerWorkflowService};
use Illuminate\Http\Request;
use Illuminate\Support\Facades\{DB, Gate};
class SeekerConsentController extends Controller {
    public function index(Request $request) {
        Gate::authorize('seeker-workflow');
        return view('seeker.privacy',['records'=>ConsentRecord::where('seeker_id',$request->user()->helpSeeker->id)->latest('id')->get(),
            'openReferral'=>$this->openReferral($request->user()->helpSeeker->id)]);
    }
    // Panel comment (Dec 15): general consent cannot be withdrawn while a referral is open; the Seeker withdraws the referral first.
    private function openReferral(int $seekerId): ?Referral {
        return Referral::whereHas('session',fn($q)=>$q->where('seeker_id',$seekerId))
            ->whereIn('status',[Referral::STATUS_PENDING_ADVISER,Referral::STATUS_PENDING_ADVISER_ASSIGNMENT,Referral::STATUS_CONSENT_REQUESTED,Referral::STATUS_PENDING_CONSENT,Referral::STATUS_PENDING_PROFESSIONAL,Referral::STATUS_NO_PROFESSIONAL_AVAILABLE,Referral::STATUS_ACCEPTED,Referral::STATUS_IN_PROGRESS])
            ->latest('id')->first();
    }
    public function decision(Request $request) {
        Gate::authorize('seeker-workflow');
        $data=$request->validate(['purpose'=>'required|in:privacy_policy,informed_consent,referral','decision'=>'required|in:declined,withdrawn','referral_id'=>'nullable|integer']);
        if ($data['purpose']!=='referral' && $this->openReferral($request->user()->helpSeeker->id)) {
            return redirect()->route('seeker.privacy')->withErrors(['purpose'=>'You have an open referral. Withdraw the referral first from Referrals and appointments; you can then withdraw this consent.']);
        }
        DB::transaction(function () use($request,$data) {
            if ($data['purpose']==='referral') {
                $referral=Referral::lockForUpdate()->findOrFail($data['referral_id'] ?? 0); Gate::authorize('update',$referral);
                abort_unless($referral->isOpen(),409,'This referral is no longer open, so there is no consent to withdraw.');
                app(ConsentService::class)->decide($request->user(),'referral',$data['decision'],$referral->session_id,$referral->id);
                $referral->update(['help_seeker_consent'=>false,'status'=>'closed','closed_date'=>now()]);
            } else {
                app(ConsentService::class)->decide($request->user(),$data['purpose'],$data['decision']);
                Session::where('seeker_id',$request->user()->helpSeeker->id)->whereNotIn('session_status',['completed','evaluated','cancelled','no_show'])->get()
                    ->each(fn($s)=>app(SeekerWorkflowService::class)->cancel($request->user(),$s));
            }
        });
        return redirect()->route('seeker.privacy')->with('success','Your decision was recorded. Past records are retained for authorized safety, referral and institutional recordkeeping; withdrawal does not erase past records.');
    }
    public function referrals(Request $request) {
        Gate::authorize('seeker-workflow');
        $seekerId = $request->user()->helpSeeker->id;
        // QA Dec 12: a live chat stays one click away ("Back to Chat") while reading a referral.
        $liveChat = \App\Models\Session::where('seeker_id', $seekerId)->where('session_status', \App\Models\Session::STATUS_ACTIVE)
            ->whereNotNull('helper_id')->whereNotNull('helper_accepted_at')->latest('id')->first();
        return view('seeker.referrals',[
            'referrals'=>Referral::whereHas('session',fn($q)=>$q->where('seeker_id',$seekerId))->latest('id')->get(),
            'chatUrl'=>$liveChat ? route('session.chat', ['session_id' => $liveChat->id]) : null,
        ]);
    }
}
