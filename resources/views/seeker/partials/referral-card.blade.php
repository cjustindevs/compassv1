{{-- One referral on the Seeker's Referrals and Appointments page. $past: shown inside the folded "Past referrals" list. --}}
@php
    $past = $past ?? false;
    $statusLabel = ucwords(str_replace('_', ' ', $referral->status));
    $canDecide = $referral->approved_at && $referral->status === \App\Models\Referral::STATUS_PENDING_CONSENT;
    $recommendationSummary = $referral->referral_reason ?: ($referral->recommendation_form['session_summary'] ?? null);
    $shortSummary = $recommendationSummary ? \Illuminate\Support\Str::limit($recommendationSummary, 180) : null;
@endphp
<article class="referral-card" aria-labelledby="referral-title-{{ $referral->id }}">
    @unless($past)
    <header class="referral-heading">
        <div><h2 id="referral-title-{{ $referral->id }}">Referral #{{ $referral->id }}</h2><p class="referral-meta">{{ $referral->referral_date?->timezone('Asia/Manila')->format('M d, Y g:i A') }} PHT</p>@if($referral->professional_id && ($earlier = $referrals->where('professional_id', $referral->professional_id)->where('id', '<', $referral->id)->sortBy('id')->first()))<p class="referral-meta">Follow-up to Referral #{{ $earlier->id }} with the same Professional. They can see your earlier history with them.</p>@endif</div>
        <span class="status-badge {{ $canDecide ? '' : 'muted' }}">{{ $canDecide ? 'Your decision needed' : $statusLabel }}</span>
    </header>
    @endunless
    <dl class="referral-facts"><div><dt>Priority</dt><dd>{{ ucfirst($referral->priority_level) }}</dd></div><div><dt>Adviser review</dt><dd>{{ $referral->approved_at ? 'Approved' : 'Awaiting review' }}</dd></div></dl>
    <div class="{{ $canDecide ? 'referral-overview' : '' }}">
        <section aria-label="Recommendation overview">
            <h3>Why this was recommended</h3>
            <p class="referral-summary">{{ $shortSummary ?: 'Professional support has been recommended. Review the recommendation details below.' }}</p>
            @if($recommendationSummary && $shortSummary !== $recommendationSummary)
                <details class="referral-more"><summary>Read the full reason</summary><p>{{ $recommendationSummary }}</p></details>
            @endif
        </section>
        @if($canDecide)
            <section class="referral-decision" aria-labelledby="referral-decision-{{ $referral->id }}">
                <h3 id="referral-decision-{{ $referral->id }}">Would you like to proceed?</h3>
                <p>Your Adviser approved this recommendation. Agreeing allows the assigned Professional to review authorized referral records.</p>
                @include('partials.referral-consent-terms')
                <div class="referral-actions">
                    <form method="POST" action="{{ route('referrals.consent', $referral) }}" data-referral-decision="agree" data-confirm="Agree to this referral?" data-confirm-message="Your decision will be recorded. Contact details and identity disclosure remain a separate step." data-confirm-text="Agree to referral" data-confirm-class="bg-green-700 hover:bg-green-800">
                        @csrf<input type="hidden" name="consent_given" value="1"><button class="page-button" type="submit">Agree to referral</button>
                    </form>
                    <form method="POST" action="{{ route('referrals.consent', $referral) }}" data-referral-decision="decline" data-confirm="Decline this referral?" data-confirm-message="This records your decision not to proceed. You can continue using self-help tools. An open safety review is handled separately." data-confirm-text="Decline referral">
                        @csrf<input type="hidden" name="consent_given" value="0"><button class="page-button danger" type="submit">Decline referral</button>
                    </form>
                </div>
            </section>
        @endif
    </div>
    @if(!$canDecide)
    <div class="referral-next">
        @if($referral->approved_at && $referral->help_seeker_consent)
            <div class="referral-coordination">
                @if($referral->professional && app(\App\Services\ConsentService::class)->valid($referral->session->seeker, 'identity_disclosure', $referral->id))
                    <p><strong>Your assigned professional: {{ $referral->professional->full_name }}</strong></p>
                @elseif($referral->professional)
                    <p>Your Professional's name appears here after you provide contact details for coordination below.</p>
                @else
                    <p><strong>Professional assignment pending.</strong> After your identity details are saved, your Adviser assigns a Professional for review.</p>
                @endif
                {{-- QA: tell the Seeker to wait for the Professional, and what to do meanwhile. --}}
                @php
                    $waitNote = match ($referral->status) {
                        \App\Models\Referral::STATUS_PENDING_PROFESSIONAL => ['Please wait for the Professional', 'Your referral was sent to a Professional. They will review it and accept as soon as they can. You will get a notification when they respond. You do not need to do anything else right now.'],
                        \App\Models\Referral::STATUS_NO_PROFESSIONAL_AVAILABLE => ['Finding another Professional', 'No Professional was available yet. Your Adviser is arranging another one, and you will be notified.'],
                        \App\Models\Referral::STATUS_ACCEPTED, \App\Models\Referral::STATUS_IN_PROGRESS => ['Your Professional accepted', 'Your Professional will contact you using the details you shared to arrange your session. Watch your notifications.'],
                        default => null,
                    };
                @endphp
                @if($waitNote)
                    <div class="referral-wait" role="status"><strong>{{ $waitNote[0] }}</strong><p>{{ $waitNote[1] }} Meanwhile, you can keep talking to a peer Helper or use the self-help tools.</p></div>
                    <x-emergency-callout compact />
                @endif
            </div>
        @endif
        @if($referral->canProvideIdentity())
            <p>You agreed to this referral. Contact details are optional and collected separately for coordination.</p>
            <div class="referral-actions">
                <button type="button" class="page-button light" onclick="document.getElementById('identity-dialog-{{ $referral->id }}').showModal()">Provide contact details for coordination</button>
                <form method="POST" action="{{ route('seeker.privacy.decision') }}" data-confirm="Withdraw referral consent and stop future professional access?">
                    @csrf<input type="hidden" name="purpose" value="referral"><input type="hidden" name="decision" value="withdrawn"><input type="hidden" name="referral_id" value="{{ $referral->id }}"><button class="page-button danger" type="submit">Withdraw referral consent</button>
                </form>
            </div>
            @include('partials.referral-identity-modal')
        @elseif($referral->help_seeker_consent)
            <p>You agreed to this referral. It is no longer an open case, so no further action is available here.</p>
        @elseif($referral->status === \App\Models\Referral::STATUS_CONSENT_REQUESTED)
            <p>Your Helper recommended a referral. Open the consent request in your live chat to review the next step.</p>
        @elseif(in_array($referral->status, ['closed','declined','completed'], true))
            <p>{{ $referral->consent_declined_at ? 'You declined this referral. Your decision was recorded.' : 'This referral is '.strtolower($statusLabel).'.' }}</p>
        @else
            <p>This referral is awaiting your Adviser's review. There is nothing to do right now.</p>
        @endif
    </div>
    @endif
    @if($referral->recommendation_form)
        <details class="referral-details"><summary>View full recommendation</summary>@include('partials.referral-recommendation')</details>
    @endif
    @include('partials.referral-appointments')
</article>
