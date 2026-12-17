{{-- A referral the Seeker withdrew: only the ID, dates and status. While an emergency referral waits for its safety check, say so and show the hotlines. --}}
<article class="referral-card" aria-labelledby="referral-title-{{ $referral->id }}">
    @unless($past ?? false)
    <header class="referral-heading">
        <div><h2 id="referral-title-{{ $referral->id }}">Referral #{{ $referral->id }}</h2></div>
        <span class="status-badge muted">{{ \App\Models\Referral::statusLabel($referral->status) }}</span>
    </header>
    @endunless
    @if($referral->awaitingWithdrawalReview())
        <div class="referral-status is-wait" role="status">
            <span class="referral-status-icon" aria-hidden="true"><x-ui-icon name="clock" /></span>
            <div>
                <strong>A safety check comes first</strong>
                <p>You asked to withdraw this referral. Because it was an emergency referral, a Professional or Moderator will check on your safety before it closes. You do not need to do anything else.</p>
            </div>
        </div>
        <x-emergency-callout />
    @endif
    @include('referral-withdrawals.partials.record', ['showReviewDate' => false])
</article>
