<?php
namespace App\Services;
use App\Models\{Adviser, HelpSeeker, Helper, Notification, QueueRequest, ScreeningResponse, Session, User};
use Illuminate\Support\Facades\{DB, Gate};
class SeekerWorkflowService {
    use \App\Traits\BroadcastsSafely;
    public function __construct(private ConsentService $consents, private RiskClassificationService $risk) {}
    public function current(User $user): ?Session {
        Gate::authorize('seeker-workflow');
        $session = Session::where('seeker_id',$user->helpSeeker->id)
            ->whereNotIn('session_status',['completed','evaluated','cancelled','no_show'])
            ->orderByRaw("CASE WHEN session_status = 'active' THEN 0 ELSE 1 END")->latest('id')->first();
        // Resume existing short-intake requests without creating a second request.
        if ($session && $session->workflow_state === 'adviser_review_required' && !$session->submitted_at
            && $session->permitsParallelScreeningSupport()) {
            Session::whereKey($session->id)->where('workflow_state', 'adviser_review_required')->whereNull('submitted_at')
                ->update(['session_status'=>'screening_completed', 'workflow_state'=>$session->concern_id ? 'session_preferences_required' : 'concern_required']);
            $session->refresh();
        }
        return $session;
    }
    public function screen(User $user, array $answers, ?array $compactDetails = null): Session {
        $this->consents->requireGeneral($user);
        return DB::transaction(function () use ($user,$answers,$compactDetails) {
            HelpSeeker::whereKey($user->helpSeeker->id)->lockForUpdate()->firstOrFail();
            $existing = $this->current($user);
            abort_if($existing,409,'Open your active request before starting another request.');
            $review = false;
            $version = $compactDetails !== null ? ($compactDetails['screening_form_version'] ?? CompactScreening::VERSION) : ScreeningInstrument::VERSION;
            try { $result = $version === CompactScreening::SINGLE_VERSION ? app(CompactScreening::class)->classifySingle($answers)
                : ($version === CompactScreening::FORM_VERSION ? app(CompactScreening::class)->classifyForm($answers)
                : ($compactDetails !== null ? app(CompactScreening::class)->classify($answers) : $this->risk->classifyRisk($answers))); }
            catch (\RuntimeException $e) { $review = true; $result = ['risk_level'=>null,'rule_code'=>'review_unresolved','priority'=>2,'action'=>'adviser_review_required','reason'=>'Unresolved screening responses']; }
            $emergency = $result['risk_level'] === 'emergency';
            $fastSafety=$version===CompactScreening::SINGLE_VERSION && ($answers['suicidal_thoughts']??null)==='yes';
            $parallelIntake=$version===CompactScreening::SINGLE_VERSION && in_array($answers['suicidal_thoughts']??null,['yes','prefer_not_to_say'],true);
            $review = $emergency || ($review || ($compactDetails === null && !ScreeningInstrument::approved()) || $result['risk_level']==='high');
            $adviser = $review ? $this->pickReviewer() : null;
            $session = Session::create(['seeker_id'=>$user->helpSeeker->id,'risk_level'=>$result['risk_level'],
                'session_type'=>'chat','session_status'=>$emergency?'emergency':($review&&!$parallelIntake?'pending_review':'screening_completed'),
                'workflow_state'=>$emergency?'emergency_escalated':($review&&!$parallelIntake?'adviser_review_required':($compactDetails !== null ? 'session_preferences_required' : 'concern_required')),
                'requires_adviser_review'=>$review,'review_adviser_id'=>$adviser?->id,
                'requires_closer_monitoring'=>$result['risk_level']==='moderate','elevated_priority'=>$result['risk_level']==='moderate',
                'concern_id'=>$compactDetails['concern_id'] ?? null,'concern_ids'=>$compactDetails['concern_ids'] ?? null,'completion_status'=>'pending','created_date'=>now()]);
            $screening = ScreeningResponse::create(['seeker_id'=>$session->seeker_id,'session_id'=>$session->id,
                'responses'=>$answers + ($compactDetails !== null ? ['description'=>$compactDetails['description'] ?? null,'custom_concern'=>$compactDetails['custom_concern'] ?? null] : []),'risk_level'=>$result['risk_level'],'priority'=>$result['priority'],
                'action'=>$result['action'],'reason'=>$result['reason'],'classified_at'=>now(),'classified_by'=>'system',
                'is_active'=>true,'is_complete'=>!$review,'instrument_version'=>$version,
                'rule_code'=>$result['rule_code'],'review_status'=>$review?'adviser_review_required':'complete',
                'actor_id'=>$user->id,'evidence_source'=>'seeker_responses']);
            if ($result['risk_level']==='high' && $adviser && !$fastSafety) {
                $referral=\App\Models\Referral::create(['session_id'=>$session->id,'helper_id'=>null,'adviser_id'=>$adviser->id,'priority_level'=>'high','help_seeker_consent'=>false,'referral_reason'=>'Preliminary screening requires urgent professional review.','referral_date'=>now(),'status'=>'pending_adviser']);
                SupportAudit::record('referral_proposed',$referral);
            }
            SupportAudit::record('screening_submitted',$screening,['instrument_version'=>$version]);
            SupportAudit::record($review?'screening_review_required':'risk_classified',$screening,['rule_code'=>$result['rule_code']]);
            if ($emergency) app(EmergencyEscalationService::class)->escalateEmergency($session,$user->helpSeeker,['reason'=>$result['reason'],'screening_id'=>$screening->id,'rule_code'=>$result['rule_code']]);
            if ($fastSafety) app(EmergencyEscalationService::class)->escalateEmergency($session,$user->helpSeeker,['reason'=>'Disclosed safety concern needs urgent staff review alongside prioritized peer support. A current plan was not assessed.','screening_id'=>$screening->id,'rule_code'=>$result['rule_code'],'preserve_classification'=>true]);
            if ($review && $adviser && !$fastSafety) Notification::create(['user_account_id'=>$adviser->user_account_id,'title'=>'Screening review required',
                'message'=>$emergency ? 'An emergency screening needs your review. Temporary peer support does not replace emergency coordination.' : 'A screening needs review alongside peer support.','notification_type'=>'system','link'=>'/adviser/screenings#screening-'.$session->id]);
            \App\Models\SeekerRequestDraft::where('seeker_id', $session->seeker_id)->delete();
            return $session;
        });
    }
    public function concern(User $user, array $data): Session {
        $this->consents->requireGeneral($user);
        return DB::transaction(function () use($user,$data) {
            $session = $this->current($user); abort_unless($session,409);
            $session = Session::whereKey($session->id)->lockForUpdate()->firstOrFail();
            Gate::authorize('update',$session); abort_unless($session->workflow_state==='concern_required',409);
            $session->update(['concern_id'=>$data['concern_id'],'concern_category'=>\App\Models\ConcernCategory::findOrFail($data['concern_id'])->concern_name,'workflow_state'=>'session_preferences_required']);
            SupportAudit::record('concern_selected',$session);
            // Optional narrative stays in the restricted screening record rather than queue metadata.
            $screening = $session->screeningResponses()->latest('id')->firstOrFail();
            if (!empty($data['description'])) ScreeningResponse::create(array_merge($screening->only(['seeker_id','session_id','risk_level','priority','action','reason','instrument_version','rule_code','review_status']),[
                'responses'=>['concern_description'=>$data['description']],'classified_at'=>now(),'classified_by'=>'seeker','is_complete'=>true,'actor_id'=>$user->id,'evidence_source'=>'concern_description']));
            return $session;
        });
    }
    public function submit(User $user, array $data): Session {
        $this->consents->requireGeneral($user);
        return DB::transaction(function () use ($user,$data) {
            HelpSeeker::whereKey($user->helpSeeker->id)->lockForUpdate()->firstOrFail();
            $session=$this->current($user); abort_unless($session,409);
            $session=Session::whereKey($session->id)->lockForUpdate()->firstOrFail();
            Gate::authorize('update',$session);
            if ($session->submitted_at) return $session;
            abort_unless($session->workflow_state==='session_preferences_required' && $session->concern_id && (!$session->requires_adviser_review || $session->permitsParallelScreeningSupport()) && $session->risk_level!=='emergency',409,'Complete the required steps before submitting.');
            $mode = $data['support_mode'] ?? 'chat';
            $agreed = fn ($value) => in_array($value,[true,1,'1','yes','on','true'],true);
            abort_unless($mode === 'chat' || ($mode === 'voice' && app(VoiceConfiguration::class)->ready() && $agreed($data['voice_participation'] ?? null) && $agreed($data['voice_recording'] ?? null)),422,'Voice participation and recording consent are required for voice.');
            if ($mode === 'voice') {
                // Separate records for voice participation, recording and live supervision (no automatic transcription).
                app(ConsentService::class)->decide($user,'voice_participation','accepted',$session->id,null,'Live audio with the assigned Helper.');
                app(ConsentService::class)->decide($user,'voice_recording','accepted',$session->id,null,VoiceRecordingService::SEEKER_SCOPE);
                app(ConsentService::class)->decide($user,'voice_supervision','accepted',$session->id,null,VoiceSupervisionService::SCOPE);
            }
            $session->update(['workflow_state'=>'ready_for_submission','session_type'=>$mode,'voice_consent_obtained'=>$mode==='voice','voice_recording_consent'=>$mode==='voice']);
            $user->update(['preferred_language'=>$data['preferred_language'],'preferred_communication_mode'=>$mode]);
            // Asked for the previous Helper again: matching tries them first, otherwise anyone eligible.
            $preferred = $agreed($data['same_helper'] ?? null) ? app(SeekerHistoryService::class)->previousHelper($user->helpSeeker) : null;
            $session->update(['workflow_state'=>'submitted','submitted_at'=>now(),'preferred_language'=>$data['preferred_language'],'preferred_helper_id'=>$preferred?->id]);
            \App\Models\SeekerRequestDraft::where('seeker_id', $session->seeker_id)->delete();
            $queue=QueueRequest::create(['seeker_id'=>$session->seeker_id,'request_date'=>now(),'queued_at'=>now(),
                'request_status'=>'waiting','priority_level'=>$session->queuePriorityLevel(),'preferred_session_type'=>$mode,'voice_consent'=>$mode==='voice']);
            app(QueueManagementService::class)->prepareQueue($queue);
            $session->update(['queue_request_id'=>$queue->id,'session_status'=>'waiting','workflow_state'=>'queued']);
            SupportAudit::record('request_submitted',$session); SupportAudit::record('queue_entry_created',$queue);
            foreach (User::where('role','moderator')->where('is_active',true)->get() as $moderator) Notification::create([
                'user_account_id'=>$moderator->id,'title'=>'Support request waiting','message'=>'A new request is awaiting an eligible helper.','notification_type'=>'system','link'=>'/moderator/queue']);
            DB::afterCommit(fn()=>app(HelperMatchingService::class)->matchWaitingRequests());
            DB::afterCommit(fn()=>$this->broadcastQueueUpdate());
            return $session;
        });
    }
    /** $closedByAdministrator: the Seeker's account is being deactivated, so an Administrator withdraws the request for them. */
    public function cancel(User $user, Session $session, bool $expired = false, bool $closedByAdministrator = false): void {
        if (!$expired && !$closedByAdministrator) Gate::authorize('update',$session);
        DB::transaction(function () use ($session,$expired,$closedByAdministrator) {
            $session=Session::whereKey($session->id)->lockForUpdate()->firstOrFail();
            if (in_array($session->session_status,['completed','evaluated','cancelled','no_show'])) return;
            abort_if($session->isActive() && $expired,409);
            $assignedHelper=$session->helper;
            $pendingRecommendation=$assignedHelper && $session->session_status==='helper_assigned' && !$session->helper_accepted_at;
            $liveChat=$assignedHelper && $session->isActive();
            $session->update(['session_status'=>'cancelled','completion_status'=>'cancelled','workflow_state'=>'closed',
                $expired?'expired_at':'cancelled_at'=>now(),'end_time'=>$session->isActive()?now():null]);
            $session->queue?->update(['request_status'=>$expired?'expired':'cancelled',$expired?'expired_at':'cancelled_at'=>now()]);
            if ($assignedHelper) { $assignedHelper->syncSessionCounters(); if (!$assignedHelper->activeSessions()->exists() && $assignedHelper->status==='busy') app(HelperWorkflowMaintenance::class)->restoreOperationalStatus($assignedHelper); }
            if ($pendingRecommendation && $assignedHelper->user) Notification::create(['user_account_id'=>$assignedHelper->user->id,'title'=>'Request withdrawn','message'=>'A recommendation was withdrawn before you could accept it. You may receive another match.','notification_type'=>'system','link'=>'/helper/cases']);
            // A live chat closed by the Seeker (for example by withdrawing consent): the Helper is told and their chat screen closes.
            if ($liveChat && !$expired && $assignedHelper->user) {
                Notification::create(['user_account_id'=>$assignedHelper->user->id,'title'=>'The Seeker closed the session','message'=>'The Seeker withdrew from the session, so the chat has closed. Complete your session notes.','notification_type'=>'session','link'=>'/helper/session/'.$session->id.'/notes']);
                DB::afterCommit(fn()=>$this->broadcastSafely(new \App\Events\SessionEnded($session,'seeker')));
            }
            SupportAudit::record($expired?'request_expired':'request_cancelled',$session,$closedByAdministrator?['reason'=>'seeker_account_deactivated']:[]);
            Notification::create(['user_account_id'=>$session->seeker->user_account_id,'title'=>$expired?'Request expired':'Request cancelled',
                'message'=>'Your request has closed. Its history is retained. You can start a new request.','notification_type'=>'system','link'=>'/seeker/requests']);
            DB::afterCommit(fn()=>$this->broadcastQueueUpdate());
        });
    }
    public function accept(User $user, Session $session, bool $notifySeeker = true): Session {
        abort_unless($user->role==='helper' && $user->is_active && (int)$session->helper_id===(int)$user->helper?->id,403);
        return DB::transaction(function () use ($user,$session,$notifySeeker) {
            $helper=Helper::whereKey($session->helper_id)->lockForUpdate()->firstOrFail();
            $session=Session::whereKey($session->id)->lockForUpdate()->firstOrFail();
            abort_unless((int)$session->helper_id===(int)$helper->id,403);
            if ($session->helper_accepted_at && in_array($session->session_status,['helper_assigned','active'])) return $session;
            abort_unless($session->isHelperAssigned(),409);
            abort_if($session->pre_session_brief_expires_at?->isPast(),409,'This recommendation expired. Await a new match.');
            app(HelperEligibilityService::class)->requireEligible($helper,$session);
            abort_unless(app(ConsentService::class)->valid($session->seeker,'privacy_policy') && app(ConsentService::class)->valid($session->seeker,'informed_consent'),409,'Current seeker consent is required.');
            $session->update(['helper_accepted_at'=>now(),'match_status'=>'accepted','workflow_state'=>'session_ready']);
            $session->queue?->update(['helper_accepted_at'=>now(),'assigned_at'=>now()]);
            // The Helper chose this request: the other one waiting for them goes back to the queue.
            app(PairedOffers::class)->releaseOthers($helper,$session);
            if ($helper->non_response_count > 0) {
                $helper->update(['non_response_count' => 0]);
            }
            SupportAudit::record('helper_accepted',$session);
            // Accept and start together sends only the "session has started" notice.
            if ($notifySeeker) Notification::create(['user_account_id'=>$session->seeker->user_account_id,'title'=>'Helper accepted your request','message'=>'Your helper is preparing the session. Chat opens when the session starts.','notification_type'=>'session','link'=>'/request/matching']);
            return $session;
        });
    }
    public function start(User $user,Session $session): Session {
        abort_unless($user->role==='helper' && $user->is_active && (int)$session->helper_id===(int)$user->helper?->id,403);
        return DB::transaction(function()use($user,$session){
            $helper=Helper::whereKey($user->helper->id)->lockForUpdate()->firstOrFail();
            $session=Session::whereKey($session->id)->lockForUpdate()->firstOrFail();
            abort_unless((int)$session->helper_id===(int)$helper->id,403);
            if($session->isActive() && $session->helper_accepted_at)return $session;
            abort_unless($session->isHelperAssigned() && $session->helper_accepted_at,409,'Accept this recommendation before starting.');
            app(HelperEligibilityService::class)->requireEligible($helper,$session);
            abort_unless(app(ConsentService::class)->valid($session->seeker,'privacy_policy') && app(ConsentService::class)->valid($session->seeker,'informed_consent'),409);
            $session->update(['session_status'=>'active','start_time'=>now(),'match_status'=>'assigned','workflow_state'=>'session_active']);
            $helper->update(['status'=>'busy']);$helper->syncSessionCounters();
            SupportAudit::record('session_started',$session);
            Notification::create(['user_account_id'=>$session->seeker->user_account_id,'title'=>'Your session has started','message'=>'Your helper is ready. You can open chat.','notification_type'=>'session','link'=>'/session/chat?session_id='.$session->id]);
            if($session->requires_immediate_action) Notification::create(['user_account_id'=>$helper->user_account_id,'title'=>'Consider a referral for this Seeker','message'=>'This session was flagged for safety. If professional support could help, recommend a referral from the chat. An Adviser reviews it and the Seeker decides.','notification_type'=>'referral','link'=>'/helper/chat/'.$session->id]);
            DB::afterCommit(fn()=>$this->broadcastSafely(new \App\Events\SessionUpdated($session,$session->seeker->user_account_id)));
            return $session;
        });
    }
    /**
     * Assign a screening review to the active adviser with the fewest
     * unresolved pending reviews, then the fewest handled helpers, then oldest.
     */
    private function pickReviewer(): ?Adviser {
        return Adviser::whereHas('user',fn($q)=>$q->where('is_active',true))
            ->withCount(['reviewSessions as pending_review_count'=>fn($q)=>$q->where('requires_adviser_review',true)
                ->whereDoesntHave('screeningResponses',fn($r)=>$r->where('review_status','reviewed'))])
            ->withCount('helpers as handled_count')
            ->orderBy('pending_review_count')->orderBy('handled_count')->orderBy('id')->first();
    }
    /** Push fresh queue stats to every active moderator channel. */
    protected function broadcastQueueUpdate(): void {
        foreach (User::where('role','moderator')->where('is_active',true)->pluck('id') as $moderatorId) {
            $this->broadcastSafely(new \App\Events\QueueUpdated($moderatorId));
        }
    }
}
