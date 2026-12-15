@extends('layouts.app')
@section('title', 'Emergency coordination - COMPASS')
@section('content')
@include('partials.management-ui-styles')
@php($role = auth()->user()->role)
<div class="cm-page">
    <header class="cm-header"><h1>Emergency coordination #{{ $case->id }}</h1><a class="cm-button" href="{{ $role === 'moderator' ? route('moderator.emergency') : route('adviser.emergencies') }}">Back to emergencies</a></header>
    @if(session('success'))<p class="ec-flash" role="status"><x-ui-icon name="check-circle" /> {{ session('success') }}</p>@endif
    @if($errors->any())<div class="ec-flash is-error" role="alert">{{ $errors->first() }}</div>@endif
    @php($since = \Illuminate\Support\Carbon::parse($case->triggered_at))
    @php($until = $case->resolved_at ? \Illuminate\Support\Carbon::parse($case->resolved_at) : null)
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
    <section class="cm-card">
        <h2>Case overview</h2>
        <p>Seeker: {{ $case->seeker_alias ?? 'Anonymous' }}</p>
        <p>Status: {{ app(\App\Services\ModeratorEmergencyCases::class)->statusLabel($case) }}</p>
        <p>Primary Adviser: {{ trim(($case->primary_adviser_first_name ?? '').' '.($case->primary_adviser_last_name ?? '')) ?: 'Unassigned' }}</p><p>Helper: {{ trim($case->helper_first_name.' '.$case->helper_last_name) ?: 'Unassigned' }}</p>
        @if($case->helper_id)<p>Support: {{ $case->support_status === 'helper_assigned' && !$case->helper_accepted_at ? 'Awaiting Helper acceptance' : ucwords(str_replace('_', ' ', $case->support_status ?? 'Status unavailable')) }}</p>@endif
        <p>Responsible emergency coordinator: <strong>{{ trim($case->adviser_first_name.' '.$case->adviser_last_name) ?: 'Awaiting coordination' }}</strong></p>
        @if($role === 'adviser' && (int)auth()->user()->adviser?->id !== (int)$case->adviser_id && (int)auth()->user()->adviser?->id !== (int)$case->primary_adviser_id)<p class="cm-muted">Shared coordination view. This case is assigned to the coordinator shown above.</p>@endif
        @if($terminal)<p>This emergency has concluded. Assignment is no longer available.</p>@if($case->resolved_at)<p>Resolved {{ \Illuminate\Support\Carbon::parse($case->resolved_at)->timezone('Asia/Manila')->format('M d, Y g:i A') }} PHT. Clinical resolution notes remain restricted to authorized reviewers.</p>@endif
        @else
        @include('partials.emergency.helper-assignment')
        @endif
        @if($role === 'adviser' && $case->source === 'emergency_alerts' && in_array((int)auth()->user()->adviser?->id, [(int)$case->adviser_id, (int)$case->primary_adviser_id], true))<p><a class="cm-button" href="{{ route('adviser.emergencies.show', $case->id) }}">Open the emergency page</a></p>@endif
    </section>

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
