<dialog class="chat-action-dialog" id="referralModal" aria-labelledby="referralModalTitle" data-chat-open-modal="{{ $errors->any() ? old('_chat_action','') : '' }}">
        <div class="modal-box">
            <h3 id="referralModalTitle"> Recommend a Referral</h3>
            <p class="modal-sub">Four short fields. Your Adviser checks it, then the Seeker decides.</p>

            <div id="referralStateChip" hidden style="margin-bottom:14px;padding:10px 14px;border-radius:12px;font-size:13px;font-weight:600;"></div>

            <form method="POST" action="{{ route('helper.session.referral.consent', ['id' => $session->id]) }}" id="referralConsentForm"><div class="workflow-form-body">
                @csrf
                <input type="hidden" name="_chat_action" value="referral">
                <input type="hidden" name="form_version" value="{{ \App\Services\ReferralForm::VERSION }}">
                <div class="referral-fields">
                <p class="text-sm mb-3">Session #{{ $session->id }} · {{ $session->seeker?->generated_alias }} · {{ ucfirst($session->risk_level ?? 'Pending review') }} risk. Your Adviser checks this first; then the Seeker sees your reason and decides.</p>
                <fieldset class="mb-3"><legend class="form-label">Why a referral? <span class="text-red-500" aria-hidden="true">*</span></legend>
                    @foreach(\App\Services\ReferralForm::INDICATORS as $indicator)
                        <label class="block text-sm mb-1"><input type="checkbox" name="indicators[]" value="{{ $indicator }}" @checked(in_array($indicator, old('indicators', []))) @if($indicator === 'Other') data-referral-other @endif> {{ $indicator }}</label>
                    @endforeach
                    <div class="referral-field" id="referralOtherField" @if(! in_array('Other', old('indicators', []))) hidden @endif>
                        <label class="form-label" for="referralOther">Other reason</label>
                        <input id="referralOther" name="indicator_other" maxlength="300" value="{{ old('indicator_other') }}">
                        @error('indicator_other')<p role="alert" class="text-red-700">{{ $message }}</p>@enderror
                    </div>
                    @error('indicators')<p role="alert" class="text-red-700">{{ $message }}</p>@enderror
                </fieldset>
                <div class="referral-field"><label class="form-label" for="referralSummary">Reason for the Seeker <span class="text-red-500" aria-hidden="true">*</span></label>
                <textarea id="referralSummary" name="summary" rows="3" required maxlength="500" aria-describedby="referralSummaryHelp" placeholder="Example: You mentioned feeling this way for weeks. A Professional can give you more support than peer listening can.">{{ old('summary') }}</textarea>
                <small id="referralSummaryHelp" class="text-xs text-gray-500">The Seeker reads this in their referral pop-up. Use plain, kind words.</small>
                @error('summary')<p role="alert" class="text-red-700">{{ $message }}</p>@enderror
                </div>
                <div class="referral-field"><label class="form-label" for="referralNotes">Notes for the Adviser <span class="text-red-500" aria-hidden="true">*</span></label>
                <textarea id="referralNotes" name="adviser_notes" rows="5" required maxlength="4000" aria-describedby="referralNotesHelp">{{ old('adviser_notes') }}</textarea>
                <small id="referralNotesHelp" class="text-xs text-gray-500">What happened in the session, what you noticed, and what you already did. Only Advisers and the Professional see this.</small>
                @error('adviser_notes')<p role="alert" class="text-red-700">{{ $message }}</p>@enderror
                </div>
                <div class="referral-field"><label class="form-label" for="referral-urgency">How urgent? <span class="text-red-500" aria-hidden="true">*</span></label>
                <select id="referral-urgency" name="recommended_urgency" required>@foreach(['routine'=>'Routine','priority'=>'Priority','urgent'=>'Urgent','emergency'=>'Emergency'] as $urgency=>$label)<option value="{{ $urgency }}" @selected(old('recommended_urgency') === $urgency)>{{ $label }}</option>@endforeach</select>
                </div>
                <div class="referral-field">
                <label class="form-label" for="referral-office">Suggested Professional or office (optional)</label>
                <input id="referral-office" name="receiving_office" maxlength="200" value="{{ old('receiving_office') }}">
                </div>
                </div>
                </div><div class="modal-actions">
                    <button type="button" class="btn btn-cancel modal-close" data-modal="referralModal">Cancel</button>
                    <button type="submit" class="btn btn-info" id="requestConsentBtn"><x-ui-icon name="send" style="margin-right:6px;" /> Submit for Adviser Review</button>
                </div>
            </form>
            <form method="POST" id="referralClarificationForm" hidden><div class="workflow-form-body">@csrf
                <p id="referralClarificationQuestion"></p>
                <label class="form-label" for="referralClarification">Response to Adviser</label><textarea id="referralClarification" name="response" required minlength="10" maxlength="2000" rows="4">{{ old('response') }}</textarea>
                </div><div class="modal-actions"><button type="button" class="modal-close" data-modal="referralModal">Cancel</button><button type="submit" class="btn-info">Submit revision</button></div>
            </form>


        </div>
    </dialog>

    <!-- ═══════════════ EMERGENCY MODAL ═══════════════ -->
    <dialog class="chat-action-dialog" id="emergencyModal" aria-labelledby="emergencyModalTitle">
        <div class="modal-box">
            <h3 id="emergencyModalTitle"> Flag as Emergency</h3>
            <p class="modal-sub">Report immediate risk to staff.</p>
            <div id="emergencyReferralState" hidden style="margin-bottom:14px;padding:10px 14px;border-radius:12px;font-size:13px;font-weight:600;background:#fffbeb;color:#92400e;"></div>
            <form method="POST" action="{{ route('helper.session.emergency', ['id' => $session->id]) }}"><div class="workflow-form-body">
                @csrf
                <input type="hidden" name="_chat_action" value="emergency">
                <div class="emergency-fields">
                <label class="form-label" for="emergencyDesc">Describe the emergency</label>
                <textarea id="emergencyDesc" name="description" rows="4" required maxlength="1000" placeholder="Describe the situation and any immediate risk...">{{ old('description') }}</textarea>
                <label class="form-label" style="margin-top:14px;" for="emergencyAction">Immediate action taken (optional)</label>
                <textarea id="emergencyAction" name="immediate_action" rows="2" maxlength="500" placeholder="Record the immediate support or escalation steps you took...">{{ old('immediate_action') }}</textarea>
                </div>
                </div><div class="modal-actions">
                    <button type="button" class="btn btn-cancel modal-close" data-modal="emergencyModal">Cancel</button>
                    <button type="submit" class="btn btn-danger"><x-ui-icon name="warning" style="margin-right:6px;" /> Flag Emergency</button>
                </div>
            </form>
        </div>
    </dialog>

    <script src="{{ asset('js/chat-workflow.js') }}?v={{ filemtime(public_path('js/chat-workflow.js')) }}" defer></script>
