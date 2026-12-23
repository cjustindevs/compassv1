@php
    // One path from an emergency to a Professional: the coordinator sends an urgent referral.
    // Changing the Professional, consent and identity release all continue on the referral page.
    $linkedReferral = $alert->referral;
    $canReviewLinkedReferral = $linkedReferral && \App\Models\Referral::whereKey($linkedReferral->id)->forAdviser((int) auth()->user()->adviser->id)->exists();
@endphp
<section class="ui-card er-professional-handoff" id="emergencyProfessionalHandoff" aria-labelledby="emergencyHandoffTitle">
    <div class="er-card-head"><h2 id="emergencyHandoffTitle" class="er-card-title">Urgent referral</h2>@if($linkedReferral)<x-ui.badge :tone="$linkedReferral->isOpen() ? 'amber' : 'green'">Referral #{{ $linkedReferral->id }} · {{ \App\Models\Referral::statusLabel($linkedReferral->status) }}</x-ui.badge>@endif</div>
    @if($linkedReferral)
        <dl class="er-facts er-facts-2">
            <div><dt>Professional</dt><dd>{{ $linkedReferral->professional?->full_name ?? 'Not chosen yet' }}</dd></div>
            <div><dt>Professional response</dt><dd>{{ $linkedReferral->accepted_at ? 'Accepted the referral' : ($linkedReferral->professional_notified_at ? 'Notified, waiting for a response' : 'Not sent to the Professional yet') }}</dd></div>
        </dl>
        @if($linkedReferral->completionReviews()->exists())<p role="status"><strong>Professional completion report:</strong> {{ ucwords(str_replace('_',' ',$linkedReferral->completionReviews()->latest('id')->value('review_status'))) }}. The case is resolved once this emergency is resolved too.</p>@endif
        @if($canReviewLinkedReferral)
            <a class="btn {{ $linkedReferral->isOpen() ? 'btn-primary' : 'btn-outline' }}" href="{{ route('adviser.referral.show', $linkedReferral->id) }}">{{ $linkedReferral->isOpen() ? 'Open the referral' : 'View referral' }}</a>
            <p class="er-help">Consent, contact details and any change of Professional are handled on the referral page.</p>
        @else
            <p role="status">Referral reviewer: {{ $linkedReferral->adviser?->full_name ?? 'Awaiting assignment' }}. Coordinate with this reviewer to continue the referral.</p>
        @endif
    @elseif($terminal)
        <p>No referral was sent before this emergency concluded.</p>
    @else
        @php($sendable = $professionals->reject(fn ($p) => $p->isFull()))
        <div class="er-send-referral" id="sendReferralNow">
            <p class="er-help">Choose the Professional. The Seeker is asked to agree and share contact details, then the urgent referral goes straight to that Professional.</p>
            <form method="POST" action="{{ route('adviser.emergencies.send-referral', $alert->id) }}" data-confirm data-confirm-message="Send this urgent referral? The Seeker is asked to agree first; nothing reaches the Professional until they do." data-confirm-text="Send urgent referral">
                @csrf
                <div class="er-field"><label for="sendProfessional">Professional</label><select id="sendProfessional" name="professional_id" required><option value="">Choose a Professional</option>@foreach($sendable as $professional)<option value="{{ $professional->id }}" @selected((string)old('professional_id') === (string)$professional->id)>{{ $professional->full_name }} · {{ $professional->caseloadLabel() }}</option>@endforeach</select></div>
                <div class="er-field"><label for="sendReason">Reason for the referral <span class="er-meta">(the Seeker reads this)</span></label><textarea id="sendReason" name="referral_reason" required minlength="10" maxlength="2000" rows="3" placeholder="For example: to get urgent support from a psychologist after what you shared today.">{{ old('referral_reason') }}</textarea></div>
                <button type="submit" class="btn btn-primary" @disabled($sendable->isEmpty())>Send urgent referral</button>
                @if($sendable->isEmpty())<p role="status">No Professional can take a new referral right now. Keep coordinating the emergency and try again shortly.</p>@endif
            </form>
        </div>
    @endif
</section>
@foreach($alert->chatIncidents as $report)
<section class="ui-card"><h2 class="er-card-title">During-chat report</h2><dl class="er-report"><div><dt>What the Helper reported</dt><dd class="er-message">{{ $report->description }}</dd></div>@if($report->immediate_action)<div><dt>Action recorded by Helper</dt><dd class="er-message">{{ $report->immediate_action }}</dd></div>@endif</dl></section>
@endforeach
