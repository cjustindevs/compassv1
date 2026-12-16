@extends('layouts.app')
@section('title', 'Emergency coordination - COMPASS')
@section('content')
@include('partials.management-ui-styles')
@php $role = auth()->user()->role; @endphp
<div class="cm-page">
    <header class="cm-header"><h1>Emergency coordination #{{ $case->id }}</h1><a class="cm-button" href="{{ $role === 'moderator' ? route('moderator.emergency') : route('adviser.emergencies') }}">Back to emergencies</a></header>
    @if(session('success'))<p class="ec-flash" role="status"><x-ui-icon name="check-circle" /> {{ session('success') }}</p>@endif
    @if($errors->any())<div class="ec-flash is-error" role="alert">{{ $errors->first() }}</div>@endif
    @php $since = \Illuminate\Support\Carbon::parse($case->triggered_at); @endphp
    @php $until = $case->resolved_at ? \Illuminate\Support\Carbon::parse($case->resolved_at) : null; @endphp
    <div class="ec-status" role="status">
        <span class="ec-pill {{ $terminal ? 'is-closed' : 'is-open' }}">{{ app(\App\Services\ModeratorEmergencyCases::class)->statusLabel($case) }}</span>
        @if($until)
            <span>Resolved after {{ $since->diffForHumans($until, true) }}</span>
        @else
            <span>Open for <strong data-ec-since="{{ $since->toIso8601String() }}">{{ $since->diffForHumans(null, true) }}</strong></span>
        @endif
        <span class="cm-muted">Raised {{ $since->copy()->timezone('Asia/Manila')->format('M d, g:i A') }} PHT</span>
    </div>
    @unless($terminal)
    @include('partials.emergency.quick-actions')
    @endunless
    <div class="ec-layout">
    <div class="ec-main">
    @php
        $coordinator = trim($case->adviser_first_name.' '.$case->adviser_last_name);
        $primaryAdviser = trim(($case->primary_adviser_first_name ?? '').' '.($case->primary_adviser_last_name ?? ''));
        $caseHelper = trim($case->helper_first_name.' '.$case->helper_last_name);
    @endphp
    <section class="cm-card" aria-labelledby="ecOverviewTitle">
        <h2 id="ecOverviewTitle">Case overview</h2>
        @if($role === 'adviser' && (int)auth()->user()->adviser?->id !== (int)$case->adviser_id && (int)auth()->user()->adviser?->id !== (int)$case->primary_adviser_id)
            <p class="ec-banner" role="note"><x-ui-icon name="circle-info" /><span><strong>Shared coordination view.</strong> {{ $coordinator ?: 'Another Adviser' }} is coordinating this case. You can follow it here and help when asked.</span></p>
        @endif
        <dl class="ec-facts">
            <div><dt>Seeker</dt><dd>{{ $case->seeker_alias ?? 'Anonymous' }}</dd></div>
            <div><dt>Status</dt><dd>{{ app(\App\Services\ModeratorEmergencyCases::class)->statusLabel($case) }}</dd></div>
            <div><dt>Emergency coordinator</dt><dd>@if($coordinator)<strong>{{ $coordinator }}</strong>@else<span class="ec-empty">Waiting for an Adviser</span>@endif</dd></div>
            <div><dt>Primary Adviser</dt><dd>@if($primaryAdviser){{ $primaryAdviser }}@else<span class="ec-empty">Not assigned yet</span>@endif</dd></div>
            <div><dt>Helper</dt><dd>@if($caseHelper){{ $caseHelper }}@else<span class="ec-empty">Not assigned yet</span>@endif</dd></div>
            @if($case->helper_id)<div><dt>Helper support</dt><dd>{{ $case->support_status === 'helper_assigned' && !$case->helper_accepted_at ? 'Waiting for the Helper to accept' : ucwords(str_replace('_', ' ', $case->support_status ?? 'Status unavailable')) }}</dd></div>@endif
        </dl>
        @if($terminal)
            <p class="ec-closed">This emergency has concluded, so a Helper can no longer be assigned.@if($case->resolved_at) Resolved {{ \Illuminate\Support\Carbon::parse($case->resolved_at)->timezone('Asia/Manila')->format('M d, Y g:i A') }} PHT. Resolution notes are visible only to authorized reviewers.@endif</p>
        @endif
        @if($role === 'adviser' && $case->source === 'emergency_alerts' && in_array((int)auth()->user()->adviser?->id, [(int)$case->adviser_id, (int)$case->primary_adviser_id], true))<p class="ec-open-page"><a class="cm-button cm-primary" href="{{ route('adviser.emergencies.show', $case->id) }}">Open the emergency page</a></p>@endif
    </section>

    @unless($terminal)
    <section class="cm-card" aria-labelledby="ecPeerTitle">
        <h2 id="ecPeerTitle">Temporary peer support</h2>
        @include('partials.emergency.helper-assignment')
    </section>
    @endunless

    @include('partials.emergency.actions-log')
    </div>

    <aside class="ec-side">
        @include('partials.emergency.timeline')
        @include('partials.emergency.hotlines')
    </aside>
    </div>
</div>
@unless($terminal)
@include('partials.emergency.dialogs')
@endunless
@include('partials.emergency.assets')
@endsection
