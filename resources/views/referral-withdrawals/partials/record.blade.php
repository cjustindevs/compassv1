{{-- Referral History for a withdrawn referral: only these four facts are shown, never the case details or the Seeker's identity. --}}
@php($tz = 'Asia/Manila')
<dl class="withdrawal-record">
    <div><dt>Referral ID</dt><dd>#{{ $referral->id }}</dd></div>
    <div><dt>Referral date</dt><dd>{{ ($referral->referral_date ?? $referral->created_at)?->timezone($tz)->format('M j, Y') ?? '—' }}</dd></div>
    <div><dt>Withdrawal date</dt><dd>{{ $referral->withdrawn_at?->timezone($tz)->format('M j, Y g:i A') ?? '—' }}</dd></div>
    <div><dt>Status</dt><dd><span class="withdrawal-status {{ $referral->awaitingWithdrawalReview() ? 'is-review' : '' }}">{{ \App\Models\Referral::statusLabel($referral->status) }}</span></dd></div>
</dl>
@if(! empty($showReviewDate) && $referral->withdrawal_reviewed_at)
    <p class="withdrawal-note">Safety review completed on {{ $referral->withdrawal_reviewed_at->timezone($tz)->format('M j, Y g:i A') }}.</p>
@endif
@once
<style>
.withdrawal-record{display:grid;grid-template-columns:repeat(auto-fit,minmax(160px,1fr));gap:12px;margin:0}
.withdrawal-record div{background:#f7faf8;border:1px solid #e3ece6;border-radius:10px;padding:10px 12px}
.withdrawal-record dt{font-size:12px;color:#5b6b62;margin:0 0 2px}
.withdrawal-record dd{margin:0;font-weight:700;color:#1f2a24}
.withdrawal-status{display:inline-block;border-radius:99px;padding:2px 10px;background:#eef1ef;color:#3d4a43;font-size:13px}
.withdrawal-status.is-review{background:#fff1e6;color:#9a3d00}
.withdrawal-note{margin:10px 0 0;font-size:13px;color:#3d4a43}
</style>
@endonce
