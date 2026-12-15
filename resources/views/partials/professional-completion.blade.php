@once
<link rel="stylesheet" href="{{ asset('css/referral-completion.css') }}?v={{ filemtime(public_path('css/referral-completion.css')) }}">
@endonce
@php
    $completionReports = $referral->completionReviews()->with('professional','reviewer')->latest('id')->get();
    $latestCompletion = $completionReports->first();
    $completionPending = $latestCompletion && $latestCompletion->review_status === 'pending' && $latestCompletion->professional_id === $referral->professional_id;
    $completionActive = in_array($referral->status, \App\Models\Referral::ACTIVE_STATUSES, true) && $referral->help_seeker_consent;
@endphp
<section class="completion-card" id="professionalCompletion">
    <h2>Complete the referral</h2>
    @if($errors->any())<div role="alert">@foreach($errors->all() as $error)<p>{{ $error }}</p>@endforeach</div>@endif
    @if(session('success'))<p role="status">{{ session('success') }}</p>@endif
    @if($completionPending && $completionActive)
        <span class="completion-status pending">Awaiting Adviser resolution</span>
        <p>Your completion report is saved. The Adviser must review it before the referral is completed. Any emergency is resolved separately.</p>
    @elseif($completionActive)
        @if($latestCompletion?->review_status === 'follow_up_requested')
            <span class="completion-status pending">Reopened by your Adviser</span><p class="completion-note">{{ $latestCompletion->review_notes }}</p>
        @endif
        <p>When your work is finished, write a short outcome summary and complete the referral. It closes straight away; the Adviser is told and can reopen it within {{ \App\Services\ReferralCompletionService::REOPEN_DAYS }} days.</p>
        <button type="button" class="completion-button primary" data-dialog-open="completionReportDialog">Complete referral</button>
    @elseif($referral->status === 'completed')<span class="completion-status">Completed</span><p>Referral support has concluded.@if($latestCompletion?->review_status === \App\Services\ReferralCompletionService::CLOSED && ($reopenBy = \App\Services\ReferralCompletionService::reopenDeadline($referral))?->isFuture()) The Adviser can reopen it until {{ $reopenBy->timezone('Asia/Manila')->format('M d, Y g:i A') }} PHT.@endif Linked emergency status is recorded separately.</p>
    @else<p>Completion reporting is available after acceptance and while referral consent remains active.</p>@endif
    @if($completionReports->isNotEmpty())<details><summary>View submitted reports and decisions</summary>
        @foreach($completionReports as $report)<article><strong>{{ ucwords(str_replace('_',' ',$report->review_status)) }}</strong><p class="completion-muted">Submitted {{ $report->created_at->timezone('Asia/Manila')->format('M d, Y g:i A') }} PHT by {{ $report->professional?->full_name }}</p><p class="completion-note">{{ $report->summary }}</p><p>Follow-up needed: {{ $report->follow_up_required ? 'Yes' : 'No' }}</p>@if($report->follow_up_notes)<p class="completion-note">{{ $report->follow_up_notes }}</p>@endif @if($report->reviewed_at)<p class="completion-note">Adviser decision: {{ $report->review_notes }}</p>@if($report->appointment_disposition_notes)<p class="completion-note">Appointment / follow-up disposition: {{ $report->appointment_disposition_notes }}</p>@endif<p class="completion-muted">{{ $report->reviewed_at->timezone('Asia/Manila')->format('M d, Y g:i A') }} PHT</p>@endif</article>@endforeach
    </details>@endif
</section>
@if($completionActive && !$completionPending)
<dialog id="completionReportDialog" class="completion-dialog workflow-dialog" aria-labelledby="completionReportTitle">
<header class="workflow-dialog__header"><h2 id="completionReportTitle">Complete referral #{{ $referral->id }}</h2><button type="button" class="completion-button" aria-label="Close completion report" data-dialog-close>Close</button></header>
<form method="POST" action="{{ route('referrals.completion.submit',$referral) }}" onsubmit="return window.confirm('Complete and close this referral? The Adviser can reopen it within {{ \App\Services\ReferralCompletionService::REOPEN_DAYS }} days. Any emergency is reviewed separately.')">@csrf
<div class="completion-body completion-form workflow-dialog__body">
<p>Record the work completed and the next steps. Include only information necessary for the authorized review.</p>
<label>Outcome summary<textarea name="outcome" required minlength="10" maxlength="2000">{{ old('outcome') }}</textarea></label>
<fieldset class="completion-next" data-next-support>
<legend>What support comes next for the Seeker?</legend>
@foreach(\App\Services\ReferralCompletionService::NEXT_SUPPORT as $value => $label)
<label class="completion-choice"><input type="radio" name="next_support" value="{{ $value }}" required @checked(old('next_support', 'none') === $value)> {{ $label }}</label>
@endforeach
<label data-next-service @if(old('next_support') !== 'other_service') hidden @endif>Which service?<input type="text" name="next_support_service" maxlength="200" value="{{ old('next_support_service') }}" placeholder="For example: university guidance office"></label>
</fieldset>
<label>Notes for the next support <span class="completion-muted">(optional)</span><textarea name="follow_up_notes" maxlength="2000">{{ old('follow_up_notes') }}</textarea></label>
<p class="completion-muted">Appointments stay in the record: past times are marked completed and future times are cancelled.</p>
</div><footer class="workflow-dialog__footer"><button type="button" class="completion-button" data-dialog-close>Cancel</button><button type="submit" class="completion-button primary">Complete and close referral</button></footer>
</form></dialog>
<script>document.addEventListener('change',e=>{if(e.target.name!=='next_support')return;const f=e.target.closest('[data-next-support]');const box=f.querySelector('[data-next-service]');box.hidden=e.target.value!=='other_service';box.querySelector('input').required=!box.hidden;});</script>
@if($errors->has('outcome') || $errors->has('follow_up_required') || $errors->has('follow_up_notes') || $errors->has('next_support') || $errors->has('next_support_service'))<script>document.addEventListener('DOMContentLoaded',()=>document.getElementById('completionReportDialog').showModal());</script>@endif
@endif
