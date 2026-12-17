@extends('layouts.app')

@section('title', 'COMPASS – Referral #'.$referral->id)

@section('content')
<x-ui.page-header :title="'Referral #'.$referral->id" :description="\App\Models\Referral::statusLabel($referral->status)" :back-href="$backUrl" back-label="Back to referrals" />

@if(session('success'))<div class="ui-flash ui-flash-success" role="status">{{ session('success') }}</div>@endif
@if(session('error'))<div class="ui-flash ui-flash-error" role="alert">{{ session('error') }}</div>@endif

@if($referral->awaitingWithdrawalReview() && $canReview)
    <x-ui.card title="Safety review needed" subtitle="The Seeker withdrew this emergency referral. Check on their safety before it closes." class="withdrawal-urgent">
        <p class="withdrawal-alias">Seeker: <strong>{{ $referral->session?->seeker?->generated_alias ?? 'Unknown' }}</strong></p>
        @if($referral->session && auth()->user()->role === 'professional' && app(\App\Services\IdentityVaultService::class)->canEmergencyRead(auth()->user(), $referral->session))
            <form method="POST" action="{{ route('identity.emergency', $referral->session) }}" class="withdrawal-identity">
                @csrf
                <label>Life-threatening emergency justification <textarea name="reason" required minlength="20" maxlength="1000"></textarea></label>
                <button class="btn-secondary">Open emergency identity (audited)</button>
            </form>
        @endif
        @include('referral-withdrawals.partials.review-form', ['action' => $reviewAction])
    </x-ui.card>
@endif

<x-ui.card title="Referral history">
    @include('referral-withdrawals.partials.record', ['showReviewDate' => true])
    <p class="withdrawal-note">The Seeker withdrew this referral. Its details and the Seeker's personal information are no longer shown; a minimal record is kept for documentation.</p>
</x-ui.card>

<style>
.withdrawal-urgent{border-left:4px solid #d03b3b;margin-bottom:16px}
.withdrawal-alias{margin:0 0 8px}
.withdrawal-identity{display:grid;gap:6px;margin:8px 0;padding:10px;border:1px dashed #f5c2c2;border-radius:10px}
.withdrawal-identity textarea{border:1px solid #cfdcd4;border-radius:8px;padding:8px;width:100%}
.ui-flash{border-radius:12px;padding:12px 16px;margin-bottom:16px;font-weight:500}
.ui-flash-success{background:#eaf8f0;color:#027039;border:1px solid #d0f0d8}
.ui-flash-error{background:#fff5f5;color:#9b1c1c;border:1px solid #f5c2c2}
</style>
@endsection
