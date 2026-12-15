{{-- One referral on the Seeker's Referrals and Appointments page. $past: shown inside the folded "Past referrals" list. --}}
@php
    $past = $past ?? false;
    $statusLabel = ucwords(str_replace('_', ' ', $referral->status));
    $canDecide = $referral->approved_at && $referral->status === \App\Models\Referral::STATUS_PENDING_CONSENT;
    $recommendationSummary = $referral->referral_reason ?: ($referral->recommendation_form['session_summary'] ?? null);
    $shortSummary = $recommendationSummary ? \Illuminate\Support\Str::limit($recommendationSummary, 180) : null;
    // After agreeing, the Seeker must share contact details: a COMPASS Adviser cannot assign a Professional without them.
    $contactShared = ! $referral->canProvideIdentity() || app(\App\Services\IdentityVaultService::class)->hasCurrentSubmission($referral);
    $needsContact = ! $contactShared && in_array($referral->status, [\App\Models\Referral::STATUS_PENDING_PROFESSIONAL, \App\Models\Referral::STATUS_NO_PROFESSIONAL_AVAILABLE], true);
@endphp
<article class="referral-card" aria-labelledby="referral-title-{{ $referral->id }}">
    @unless($past)
    <header class="referral-heading">
        <div><h2 id="referral-title-{{ $referral->id }}">Referral #{{ $referral->id }}</h2><p class="referral-meta">{{ $referral->referral_date?->timezone('Asia/Manila')->format('M d, Y g:i A') }} PHT</p>@if($referral->professional_id && ($earlier = $referrals->where('professional_id', $referral->professional_id)->where('id', '<', $referral->id)->sortBy('id')->first()))<p class="referral-meta">Follow-up to Referral #{{ $earlier->id }} with the same Professional. They can see your earlier history with them.</p>@endif</div>
        <span class="status-badge {{ $canDecide || $needsContact ? '' : 'muted' }}">{{ $canDecide ? 'Your decision needed' : ($needsContact ? 'Your action needed' : $statusLabel) }}</span>
    </header>
    @include('partials.referral-tracker')
    @endunless
    <dl class="referral-facts"><div><dt>Priority</dt><dd>{{ ucfirst($referral->priority_level) }}</dd></div><div><dt>COMPASS review</dt><dd>{{ $referral->approved_at ? 'Approved' : 'Awaiting review' }}</dd></div></dl>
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
                <p>A COMPASS Adviser approved this recommendation. Agreeing allows the assigned Professional to review authorized referral records.</p>
                @include('partials.referral-consent-terms')
                <div class="referral-actions">
                    <form method="POST" action="{{ route('referrals.consent', $referral) }}" data-referral-decision="agree" data-confirm="Agree to this referral?" data-confirm-message="Your decision will be recorded. Next, you will be asked to share your contact details so a COMPASS Adviser can arrange your Professional." data-confirm-text="Agree to referral" data-confirm-class="bg-green-700 hover:bg-green-800">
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
            {{-- QA: one clear status (no repeated "pending" lines), what happens next, and what to do meanwhile.
                 A Seeker has no Adviser of their own, so the Adviser is "a COMPASS Adviser". --}}
            @php
                $named = $referral->professional && app(\App\Services\ConsentService::class)->valid($referral->session->seeker, 'identity_disclosure', $referral->id);
                $who = $named ? ' Your Professional is '.$referral->professional->full_name.'.' : ($referral->professional ? ' Their name appears here after you share your contact details below.' : '');
                $state = $needsContact
                    ? ['action', 'Share your contact details to continue', 'A COMPASS Adviser can only arrange your Professional after you share how they can reach you. Use Provide contact details below; your details are encrypted and shared only with the Professional assigned to you.']
                    : match ($referral->status) {
                    \App\Models\Referral::STATUS_PENDING_PROFESSIONAL => ! $referral->professional
                        ? ['wait', 'Choosing a Professional for you', 'Thank you for sharing your contact details. A COMPASS Adviser is choosing a Professional to review your referral. You will be notified when one is assigned.']
                        : ['wait', 'Please wait for the Professional', 'Your referral was sent to a Professional. They will review it and accept as soon as they can. You will get a notification when they respond.'.$who],
                    \App\Models\Referral::STATUS_NO_PROFESSIONAL_AVAILABLE => ['wait', 'Finding another Professional', 'No Professional was available yet. A COMPASS Adviser is arranging another one, and you will be notified.'],
                    \App\Models\Referral::STATUS_ACCEPTED, \App\Models\Referral::STATUS_IN_PROGRESS => ['done', 'Your Professional accepted', ($named ? $referral->professional->full_name.' will' : 'Your Professional will').' contact you using the details you shared to arrange your session. Watch your notifications.'],
                    default => $referral->professional
                        ? ['wait', 'Your referral is with a Professional', 'You will be notified about the next step.'.$who]
                        : ['wait', 'Choosing a Professional for you', 'A COMPASS Adviser is choosing a Professional to review your referral. You will be notified when one is assigned.'],
                };
            @endphp
            <div class="referral-status is-{{ $state[0] }}" role="status">
                <span class="referral-status-icon" aria-hidden="true"><x-ui-icon :name="['done' => 'check-circle', 'action' => 'lock'][$state[0]] ?? 'clock'" /></span>
                <div>
                    <strong>{{ $state[1] }}</strong>
                    <p>{{ $state[2] }}</p>
                    @if($state[0] === 'wait')<p class="referral-status-meanwhile">You do not need to do anything else right now. Meanwhile, you can keep talking to a peer Helper or use the self-help tools.</p>@endif
                </div>
            </div>
            <x-emergency-callout compact />
        @endif
        @if($referral->canProvideIdentity())
            <section class="referral-step" aria-labelledby="referral-contact-{{ $referral->id }}">
                @if($contactShared)
                <h3 id="referral-contact-{{ $referral->id }}">Your contact details are saved</h3>
                <p>They are kept separately (encrypted) and used only to arrange your session with the Professional. Update them if they change.</p>
                @else
                <h3 id="referral-contact-{{ $referral->id }}">Share your contact details <span class="referral-required">Needed to continue</span></h3>
                <p>You agreed to this referral. Your referral cannot go to a Professional until you share how they can reach you. Your details are kept separately (encrypted) and used only to arrange your session.</p>
                @endif
                <div class="referral-actions">
                    <button type="button" class="page-button" onclick="document.getElementById('identity-dialog-{{ $referral->id }}').showModal()">{{ $contactShared ? 'Update contact details' : 'Provide contact details' }}</button>
                    <form method="POST" action="{{ route('seeker.privacy.decision') }}" data-confirm="Withdraw this referral?" data-confirm-message="This closes only this referral and stops future Professional access. Your chats and the self-help tools stay available." data-confirm-text="Withdraw referral">
                        @csrf<input type="hidden" name="purpose" value="referral"><input type="hidden" name="decision" value="withdrawn"><input type="hidden" name="referral_id" value="{{ $referral->id }}"><button class="page-button danger" type="submit">Withdraw referral</button>
                    </form>
                </div>
            </section>
            @include('partials.referral-identity-modal')
        @elseif($referral->help_seeker_consent)
            <p>You agreed to this referral. It is no longer an open case, so no further action is available here.</p>
        @elseif($referral->status === \App\Models\Referral::STATUS_CONSENT_REQUESTED)
            <p>Your Helper recommended a referral. Open the consent request in your live chat to review the next step.</p>
        @elseif(in_array($referral->status, ['closed','declined','completed'], true))
            <p>{{ $referral->consent_declined_at ? 'You declined this referral. Your decision was recorded.' : 'This referral is '.strtolower($statusLabel).'.' }}</p>
        @else
            <p>This referral is awaiting review by a COMPASS Adviser. There is nothing to do right now.</p>
        @endif
    </div>
    @endif
    @if($referral->recommendation_form)
        <details class="referral-details"><summary>View full recommendation</summary>@include('partials.referral-recommendation')</details>
    @endif
    @include('partials.referral-appointments')
</article>
