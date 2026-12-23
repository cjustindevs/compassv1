{{-- Referral pop-up on Seeker pages (panel comment, Dec 15): a referral waiting on the Seeker opens a
     short pop-up with the Helper's reason. "Agree and continue" goes straight to the contact-details form,
     so deciding and sharing details is one flow. The live chat has its own referral pop-up, so it is skipped there.
     "Not now" hides it for this browser tab session only; the referral card and notification stay. --}}
@once
@auth
@if(auth()->user()->role === 'seeker' && auth()->user()->helpSeeker && ! request()->routeIs('session.chat'))
@php
    $promptSeekerId = auth()->user()->helpSeeker->id;
    $promptBase = \App\Models\Referral::with('session.seeker')->whereHas('session', fn ($q) => $q->where('seeker_id', $promptSeekerId));
    $promptReferral = (clone $promptBase)->whereNotNull('approved_at')->where('status', \App\Models\Referral::STATUS_PENDING_CONSENT)->latest('id')->first();
    $promptMode = $promptReferral ? 'decide' : null;
    if (! $promptReferral) {
        $vault = app(\App\Services\IdentityVaultService::class);
        $promptReferral = (clone $promptBase)->where('help_seeker_consent', true)
            ->whereIn('status', [\App\Models\Referral::STATUS_PENDING_PROFESSIONAL, \App\Models\Referral::STATUS_NO_PROFESSIONAL_AVAILABLE])
            ->latest('id')->get()->first(fn ($r) => $r->canProvideIdentity() && ! $vault->hasCurrentSubmission($r));
        $promptMode = $promptReferral ? 'contact' : null;
    }
    // The referrals page already opens the contact form itself right after "Agree".
    if ($promptMode === 'contact' && (string) (session('identity_referral_id') ?? request('identity')) === (string) $promptReferral->id) {
        $promptMode = null;
    }
    $promptUrgency = ['emergency' => 'As soon as possible', 'high' => 'As soon as possible', 'moderate' => 'Within the next few weeks', 'low' => 'When you are ready'];
@endphp
@if($promptMode)
<dialog id="seekerReferralPrompt" class="referral-prompt" aria-labelledby="seekerReferralPromptTitle" data-referral-prompt="{{ $promptReferral->id }}:{{ $promptMode }}">
    <header class="referral-prompt__head">
        <span class="referral-prompt__icon" aria-hidden="true"><x-ui-icon :name="$promptMode === 'decide' ? 'user-check' : 'lock'" /></span>
        <div>
            <h2 id="seekerReferralPromptTitle">{{ $promptMode === 'decide' ? 'A COMPASS Adviser approved a referral for you' : 'One more step: share your contact details' }}</h2>
            <p>{{ $promptMode === 'decide' ? 'Your Helper recommended connecting you with a psychology Professional. It is your choice.' : 'You agreed to the referral. The Professional can only reach you after you share how.' }}</p>
        </div>
    </header>
    <div class="referral-prompt__body">
        @if($promptMode === 'decide')
            <section aria-labelledby="seekerReferralReason">
                <h3 id="seekerReferralReason">Why your Helper recommends this</h3>
                <p class="referral-prompt__reason">{{ $promptReferral->referral_reason ?: 'Your Helper believes a Professional can support you further.' }}</p>
                @if(isset($promptUrgency[$promptReferral->priority_level]))<p class="referral-prompt__meta">Suggested timing: {{ $promptUrgency[$promptReferral->priority_level] }}</p>@endif
            </section>
            <section aria-labelledby="seekerReferralNext">
                <h3 id="seekerReferralNext">If you agree</h3>
                <ol class="referral-prompt__steps">
                    <li>You share how a Professional can reach you, on the next screen.</li>
                    <li>{{ $promptReferral->planned_professional_id ? 'Your referral and those details go securely to the Professional chosen for you.' : 'A COMPASS Adviser assigns a Professional and shares your details securely.' }}</li>
                    <li>The Professional contacts you to set up your session.</li>
                </ol>
            </section>
            <details class="referral-prompt__terms"><summary>Read the referral consent terms</summary>@include('partials.referral-consent-terms')</details>
        @else
            <p class="referral-prompt__reason">Your details are encrypted and shared only with the Professional for this referral. Helpers and Moderators never see them.</p>
        @endif
    </div>
    <footer class="referral-prompt__foot">
        <button type="button" class="rp-btn" data-referral-prompt-dismiss>Not now</button>
        @if($promptMode === 'decide')
            <form method="POST" action="{{ route('referrals.consent', $promptReferral) }}" data-confirm="Decline this referral?" data-confirm-message="This records your decision not to proceed. You can keep using the self-help tools and talking to a peer Helper." data-confirm-text="Decline referral">
                @csrf<input type="hidden" name="consent_given" value="0"><button type="submit" class="rp-btn danger">Decline</button>
            </form>
            <form method="POST" action="{{ route('referrals.consent', $promptReferral) }}">
                @csrf<input type="hidden" name="consent_given" value="1"><button type="submit" class="rp-btn primary">Agree and continue</button>
            </form>
        @else
            <a class="rp-btn primary" href="{{ route('seeker.referrals', ['identity' => $promptReferral->id]) }}" data-referral-prompt-contact="identity-dialog-{{ $promptReferral->id }}">Share contact details</a>
        @endif
    </footer>
</dialog>
<script>
(() => {
    const dialog = document.getElementById('seekerReferralPrompt');
    const key = 'compass-referral-prompt:' + dialog.dataset.referralPrompt;
    dialog.querySelector('[data-referral-prompt-dismiss]').addEventListener('click', () => { try { sessionStorage.setItem(key, '1'); } catch (e) {} dialog.close(); });
    dialog.querySelector('[data-referral-prompt-contact]')?.addEventListener('click', event => {
        const identity = document.getElementById(event.currentTarget.dataset.referralPromptContact);
        if (identity?.showModal) { event.preventDefault(); dialog.close(); identity.showModal(); }
    });
    const open = () => {
        try { if (sessionStorage.getItem(key)) return; } catch (e) {}
        if (document.querySelector('dialog[open]')) return;
        dialog.showModal();
    };
    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', () => setTimeout(open, 50)); else setTimeout(open, 50);
})();
</script>
@endif
@endif
@endauth
@endonce
