@extends('layouts.app')
@section('title', 'Emergency coordination - COMPASS')
@section('content')
@include('partials.management-ui-styles')
@php($role = auth()->user()->role)
<div class="cm-page">
    <header class="cm-header"><h1>Emergency coordination #{{ $case->id }}</h1><a class="cm-button" href="{{ $role === 'moderator' ? route('moderator.emergency') : route('adviser.emergencies') }}">Back to emergencies</a></header>
    @if(session('success'))<p role="status">{{ session('success') }}</p>@endif
    @if($errors->any())<div role="alert">{{ $errors->first() }}</div>@endif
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
        @if($watchUrl)<a class="cm-button cm-primary ec-watch" href="{{ $watchUrl }}"><x-ui-icon name="eye" /> Watch live session</a>@endif
    </div>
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
        @elseif(!$current)<p>This record has been superseded by a newer emergency report. Open the Active tab for the current incident.</p>
        @elseif($case->helper_id)<p>Helper assignment is recorded. Acceptance and support progress remain visible in the operational session list.</p>
        @elseif($canAssign)
            <p>Assign an eligible Helper for temporary peer support. Emergency coordination continues separately.</p>
            <button type="button" class="cm-button cm-primary" data-dialog-open="emergency-assignment">Assign Helper</button>
            <dialog id="emergency-assignment" class="workflow-dialog" aria-labelledby="assignment-title">
            <header class="workflow-dialog__header"><div><small>Emergency #{{ $case->id }}</small><h2 id="assignment-title">Assign Helper</h2><p>Readiness, duty, capacity and risk suitability are rechecked when you confirm.</p></div><button type="button" data-dialog-close aria-label="Close assignment">&times;</button></header>
            <form method="POST" data-helper-options="{{ route($role.'.emergency.helpers', [$case->source, $case->id]) }}" action="{{ route($role.'.emergency.assign', [$case->source, $case->id]) }}">
                @csrf
                <div class="workflow-dialog__body">
                <label>Find a Helper<input type="search" data-helper-search placeholder="Search eligible Helpers" autocomplete="off"></label>
                <div class="cm-field"><label for="emergencyHelper">Eligible Helper</label>
                <select name="helper_id" id="emergencyHelper" required><option value="">Select a Helper</option>
                    @foreach($helpers as $helper)<option value="{{ $helper['id'] }}">{{ $helper['label'] }}</option>@endforeach
                </select></div>
                <p data-helper-reason role="status">{{ $helperChoices['reason'] }}</p>
                @include('partials.helper-unavailable', ['choices'=>$helperChoices])
                </div>
                <footer class="workflow-dialog__footer"><button type="button" class="cm-button" data-dialog-close>Cancel</button><button class="cm-button cm-primary" type="submit" @disabled($helpers->isEmpty())>Confirm assignment</button></footer>
            </form>
            </dialog>
            @if($helpers->isEmpty())<p>No eligible Helper is available for assignment. Adviser coordination does not require waiting 15 minutes.</p>@endif
            <form method="POST" action="{{ route($role.'.emergency.escalation', [$case->source, $case->id]) }}">@csrf<button class="cm-button cm-primary" type="submit">Request Adviser Escalation</button></form>
        @else<p>No queued assignment is actionable for this record. Review the current request state with the responsible Adviser.</p>
            <form method="POST" action="{{ route($role.'.emergency.escalation', [$case->source, $case->id]) }}">@csrf<button class="cm-button" type="submit">Request Adviser Escalation</button></form>
        @endif
        @if($role === 'adviser' && $case->source === 'emergency_alerts' && in_array((int)auth()->user()->adviser?->id, [(int)$case->adviser_id, (int)$case->primary_adviser_id], true))<p><a class="cm-button" href="{{ route('adviser.emergencies.show', $case->id) }}">Open authorized Adviser review and Professional handoff</a></p>@endif
    </section>

    @if($recipients->isNotEmpty())
    <section class="cm-card" aria-labelledby="ecMessageTitle">
        <h2 id="ecMessageTitle">Message the coordinator</h2>
        <p class="cm-muted">Sends a notification to {{ $recipients->map->full_name->join(', ', ' and ') }}. Do not include the Seeker's personal or clinical details.</p>
        <form method="POST" action="{{ route($role.'.emergency.message', [$case->source, $case->id]) }}" class="ec-message" data-ec-message>
            @csrf
            <fieldset>
                <legend class="sr-only">Message</legend>
                <label class="ec-choice"><input type="radio" name="kind" value="backup" @checked(old('kind', 'backup') === 'backup')> <span><strong>Offer backup</strong><small>Tell them you are available to help with this case.</small></span></label>
                <label class="ec-choice"><input type="radio" name="kind" value="update" @checked(old('kind') === 'update')> <span><strong>Ask for an update</strong><small>Ask for a short status update.</small></span></label>
                <label class="ec-choice"><input type="radio" name="kind" value="note" @checked(old('kind') === 'note')> <span><strong>Write a message</strong><small>Up to 300 characters.</small></span></label>
            </fieldset>
            <label class="ec-note" data-ec-note @if(old('kind') !== 'note') hidden @endif><span class="sr-only">Your message</span><textarea name="note" rows="3" maxlength="300" placeholder="For example: The Helper asked for guidance; I am staying on the chat.">{{ old('note') }}</textarea></label>
            @error('note')<p class="cm-error" role="alert">{{ $message }}</p>@enderror
            @error('kind')<p class="cm-error" role="alert">{{ $message }}</p>@enderror
            <button type="submit" class="cm-button cm-primary">Send message</button>
        </form>
    </section>
    @endif
    </div>

    <aside class="ec-side">
        <section class="cm-card" aria-labelledby="ecTimelineTitle">
            <h2 id="ecTimelineTitle">Response timeline</h2>
            <ol class="ec-timeline">
                @foreach($timeline as $step)
                    <li class="{{ $step['at'] ? 'is-done' : ($step['pending'] ? 'is-pending' : 'is-waiting') }}">
                        <span class="ec-dot" aria-hidden="true"></span>
                        <span class="ec-step">{{ $step['label'] }}</span>
                        <span class="ec-when">@if($step['at']){{ $step['at']->copy()->timezone('Asia/Manila')->format('M d, g:i A') }}@unless($loop->first) · {{ $since->diffForHumans($step['at'], ['syntax' => \Carbon\CarbonInterface::DIFF_ABSOLUTE, 'parts' => 2]) }} after @endunless @elseif($step['pending'])In progress@else Not yet @endif</span>
                    </li>
                @endforeach
            </ol>
        </section>
        <section class="cm-card" aria-labelledby="ecHotlinesTitle">
            <h2 id="ecHotlinesTitle">Emergency hotlines</h2>
            <ul class="ec-hotlines">
                <li><span><strong>Emergency services</strong><small>Police, fire and ambulance</small></span><a href="tel:911">911</a></li>
                <li><span><strong>NCMH crisis line</strong><small>Free, 24/7</small></span><a href="tel:1553">1553</a></li>
                @foreach($hotlines as $hotline)
                    @continue(in_array(preg_replace('/\D/', '', $hotline->hotline), ['911', '1553'], true))
                    <li><span><strong>{{ $hotline->agency_name }}</strong>@if($hotline->description)<small>{{ \Illuminate\Support\Str::limit($hotline->description, 70) }}</small>@endif</span><a href="tel:{{ preg_replace('/[^+0-9]/', '', $hotline->hotline) }}">{{ $hotline->hotline }}</a></li>
                @endforeach
            </ul>
        </section>
    </aside>
    </div>
</div>
<style>
.ec-status { display: flex; flex-wrap: wrap; align-items: center; gap: 8px 16px; margin: 0 0 16px; font-size: 14px; }
.ec-pill { display: inline-flex; align-items: center; padding: 4px 12px; border-radius: 999px; font-weight: 700; font-size: 13px; }
.ec-pill.is-open { background: #fef2f2; color: #b91c1c; border: 1px solid #fecaca; }
.ec-pill.is-closed { background: #f1f5f9; color: #475569; border: 1px solid #e2e8f0; }
.ec-watch { margin-left: auto; display: inline-flex; align-items: center; gap: 6px; }
.ec-layout { display: grid; grid-template-columns: minmax(0, 1fr) minmax(280px, 360px); gap: 16px; align-items: start; }
.ec-main, .ec-side { display: grid; gap: 16px; min-width: 0; }
.ec-layout .cm-card { margin: 0; }
.ec-timeline { list-style: none; margin: 8px 0 0; padding: 0; }
.ec-timeline li { position: relative; display: grid; gap: 2px; padding: 0 0 14px 24px; }
.ec-timeline li::before { content: ""; position: absolute; left: 5px; top: 14px; bottom: 0; width: 2px; background: #e5e7eb; }
.ec-timeline li:last-child::before { display: none; }
.ec-dot { position: absolute; left: 0; top: 4px; width: 12px; height: 12px; border-radius: 50%; border: 2px solid #cbd5e1; background: #fff; }
.ec-timeline li.is-done .ec-dot { background: #04803f; border-color: #04803f; }
.ec-timeline li.is-pending .ec-dot { border-color: #d97706; background: #fef3c7; }
.ec-step { font-size: 14px; font-weight: 600; color: #1f2937; }
.ec-timeline li.is-waiting .ec-step { color: #6b7280; font-weight: 500; }
.ec-when { font-size: 12px; color: #6b7280; }
.ec-hotlines { list-style: none; margin: 8px 0 0; padding: 0; display: grid; gap: 8px; }
.ec-hotlines li { display: flex; align-items: center; justify-content: space-between; gap: 12px; padding: 10px 12px; border: 1px solid #e5e7eb; border-radius: 10px; }
.ec-hotlines span { display: grid; min-width: 0; }
.ec-hotlines small { color: #6b7280; font-size: 12px; }
.ec-hotlines a { flex: none; font-weight: 700; font-size: 16px; color: #b91c1c; text-decoration: none; font-variant-numeric: tabular-nums; }
.ec-message fieldset { border: 0; margin: 8px 0; padding: 0; display: grid; gap: 8px; }
.ec-choice { display: flex; align-items: flex-start; gap: 10px; padding: 10px 12px; border: 1px solid #e5e7eb; border-radius: 10px; cursor: pointer; }
.ec-choice:has(input:checked) { border-color: #04803f; background: #f0fdf4; }
.ec-choice input { margin-top: 3px; accent-color: #04803f; }
.ec-choice span { display: grid; }
.ec-choice small { color: #6b7280; font-size: 12px; }
.ec-note textarea { width: 100%; border: 1px solid #d1d5db; border-radius: 10px; padding: 10px 12px; font: inherit; font-size: 15px; }
.ec-message .cm-button { margin-top: 8px; }
@media (max-width: 960px) { .ec-layout { grid-template-columns: 1fr; } .ec-watch { margin-left: 0; } }
</style>
<script>
(() => {
    const since = document.querySelector('[data-ec-since]');
    if (since) {
        const start = new Date(since.dataset.ecSince).getTime();
        const tick = () => {
            const minutes = Math.max(0, Math.floor((Date.now() - start) / 60000));
            since.textContent = minutes < 60 ? `${minutes} min` : `${Math.floor(minutes / 60)} h ${minutes % 60} min`;
        };
        tick(); setInterval(tick, 30000);
    }
    const form = document.querySelector('[data-ec-message]');
    if (form) {
        const note = form.querySelector('[data-ec-note]');
        const sync = () => { const writing = form.kind.value === 'note'; note.hidden = !writing; note.querySelector('textarea').required = writing; };
        form.addEventListener('change', sync); sync();
    }
})();
</script>
<script src="{{ asset('js/helper-candidates.js') }}?v={{ filemtime(public_path('js/helper-candidates.js')) }}" defer></script>
@endsection
