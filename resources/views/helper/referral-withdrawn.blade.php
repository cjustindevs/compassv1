@extends('layouts.helper')

@section('title', 'Referral Status')
@section('heading', 'Referral Status')
@section('subheading', 'Referral #' . $referral->id)

@section('content')
    <a href="{{ route('helper.cases.show', ['id' => $referral->session_id]) }}" class="btn btn-secondary btn-sm mb-4"><x-ui-icon name="arrow-left" /> Back to case</a>
    <div class="card">
        <div class="card-header"><h3>{{ \App\Models\Referral::statusLabel($referral->status) }}</h3></div>
        @include('referral-withdrawals.partials.record', ['showReviewDate' => false])
        <p class="text-sm text-gray-600 mt-3">The Seeker withdrew this referral. Its details are no longer shown; a minimal record is kept for documentation.</p>
    </div>
@endsection
