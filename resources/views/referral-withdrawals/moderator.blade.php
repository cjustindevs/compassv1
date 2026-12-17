@extends('layouts.app')

@section('title', 'COMPASS – Withdrawn referrals')

@section('content')
<x-ui.page-header title="Withdrawn referrals" description="Emergency referrals the Seeker withdrew need a safety assessment before they close. The Professional or any Moderator can record it; the first one completes it." />

@if(session('success'))<div class="ui-flash ui-flash-success" role="status">{{ session('success') }}</div>@endif
@if(session('error'))<div class="ui-flash ui-flash-error" role="alert">{{ session('error') }}</div>@endif

<x-ui.card title="Safety reviews waiting" :subtitle="$pending->count() ? $pending->count().' waiting' : null">
    @forelse($pending as $referral)
        <article class="withdrawal-pending" id="withdrawal-{{ $referral->id }}">
            <h3>Referral #{{ $referral->id }} · {{ $referral->session?->seeker?->generated_alias ?? 'Unknown Seeker' }}</h3>
            <p>Withdrawn {{ $referral->withdrawn_at?->timezone('Asia/Manila')->format('M j, Y g:i A') }} ({{ $referral->withdrawn_at?->diffForHumans() }}).
                Professional: {{ $referral->professional ? trim($referral->professional->first_name.' '.$referral->professional->last_name) : 'none assigned' }}.</p>
            @include('referral-withdrawals.partials.review-form', ['action' => route('moderator.referral-withdrawals.review', $referral->id)])
        </article>
    @empty
        <x-ui.empty title="No safety reviews waiting" text="When a Seeker withdraws an emergency referral, it appears here until its safety assessment is recorded." />
    @endforelse
</x-ui.card>

<x-ui.card title="Referral history" subtitle="Withdrawn by Seeker. Only the referral ID and dates are kept visible.">
    @if($history->count())
        <div class="withdrawal-table-wrap">
            <table class="withdrawal-table">
                <thead><tr><th scope="col">Referral ID</th><th scope="col">Referral date</th><th scope="col">Withdrawal date</th><th scope="col">Status</th></tr></thead>
                <tbody>
                @foreach($history as $referral)
                    <tr><td>#{{ $referral->id }}</td>
                        <td>{{ ($referral->referral_date ?? $referral->created_at)?->timezone('Asia/Manila')->format('M j, Y') }}</td>
                        <td>{{ $referral->withdrawn_at?->timezone('Asia/Manila')->format('M j, Y g:i A') ?? '—' }}</td>
                        <td>{{ \App\Models\Referral::statusLabel($referral->status) }}@if($referral->withdrawal_reviewed_at)<small> · safety review {{ $referral->withdrawal_reviewed_at->timezone('Asia/Manila')->format('M j, Y') }}</small>@endif</td></tr>
                @endforeach
                </tbody>
            </table>
        </div>
        {{ $history->links() }}
    @else
        <x-ui.empty title="No withdrawn referrals yet" />
    @endif
</x-ui.card>

<style>
.withdrawal-pending{border:1px solid #f5c2c2;border-left:4px solid #d03b3b;border-radius:12px;padding:14px;margin-bottom:12px}
.withdrawal-pending h3{font-weight:700;margin:0 0 4px}
.withdrawal-pending p{margin:0;color:#3d4a43;font-size:14px}
.withdrawal-table-wrap{overflow-x:auto}
.withdrawal-table{width:100%;border-collapse:collapse;font-size:14px}
.withdrawal-table th,.withdrawal-table td{text-align:left;padding:10px;border-bottom:1px solid #e5ede8}
.withdrawal-table small{color:#5b6b62}
.ui-flash{border-radius:12px;padding:12px 16px;margin-bottom:16px;font-weight:500}
.ui-flash-success{background:#eaf8f0;color:#027039;border:1px solid #d0f0d8}
.ui-flash-error{background:#fff5f5;color:#9b1c1c;border:1px solid #f5c2c2}
.ui-card+.ui-card{margin-top:16px}
</style>
@endsection
