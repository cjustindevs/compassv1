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
            ->whereIn('status',Referral::SEEKER_WITHDRAWABLE)
            ->latest('id')->first();
    }
    public function decision(Request $request) {
        Gate::authorize('seeker-workflow');
        $data=$request->validate(['purpose'=>'required|in:privacy_policy,informed_consent,referral','decision'=>'required|in:declined,withdrawn','referral_id'=>'nullable|integer']);
        if ($data['purpose']!=='referral' && $this->openReferral($request->user()->helpSeeker->id)) {
            return redirect()->route('seeker.privacy')->withErrors(['purpose'=>'You have an open referral. Withdraw the referral first from Referrals and appointments; you can then withdraw this consent.']);
        }
        $withdrawn = DB::transaction(function () use($request,$data) {
            if ($data['purpose']==='referral') {
                $referral=Referral::lockForUpdate()->findOrFail($data['referral_id'] ?? 0); Gate::authorize('update',$referral);
                abort_unless($referral->seekerCanWithdraw(),409,'This referral is no longer open, so there is nothing to withdraw.');
                // Declining an open referral here is a withdrawal. ConsentService sets the status:
                // Withdrawn by Seeker, or a safety review first for an emergency referral.
                app(ConsentService::class)->decide($request->user(),'referral','withdrawn',$referral->session_id,$referral->id);
                return $referral->refresh();
            } else {
                app(ConsentService::class)->decide($request->user(),$data['purpose'],$data['decision']);
                Session::where('seeker_id',$request->user()->helpSeeker->id)->whereNotIn('session_status',['completed','evaluated','cancelled','no_show'])->get()
                    ->each(fn($s)=>app(SeekerWorkflowService::class)->cancel($request->user(),$s));
            }
            return null;
        });
        if ($withdrawn) {
            return redirect()->route('seeker.referrals')->with('success', $withdrawn->awaitingWithdrawalReview()
                ? 'Your withdrawal was received. Because this was an emergency referral, a Professional or Moderator will check on your safety before it closes. If you are in danger now, call 911 or the NCMH crisis line 1553.'
                : 'Referral #'.$withdrawn->id.' was withdrawn. No further professional action will be taken. Peer support and the self-help tools are still available.');
        }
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
