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
    {{-- Things anyone on the case can do right now, not just read. --}}
    <nav class="ec-actions" aria-label="Emergency actions">
        <button type="button" class="ec-action is-primary" data-dialog-open="ecRecord"><x-ui-icon name="clipboard" /><span><strong>Record an action</strong><small>Called a hotline, checked on the Helper…</small></span></button>
        @if($canGuide)<button type="button" class="ec-action" data-dialog-open="ecGuide"><x-ui-icon name="send" /><span><strong>Guide the Helper</strong><small>Send {{ $case->helper_first_name ?: 'the Helper' }} an instruction</small></span></button>@endif
        @if($recipients->isNotEmpty())<button type="button" class="ec-action" data-dialog-open="ecMessage"><x-ui-icon name="message" /><span><strong>Message the coordinator</strong><small>Offer backup or ask for an update</small></span></button>@endif
        @if($watchUrl)<a class="ec-action" href="{{ $watchUrl }}"><x-ui-icon name="eye" /><span><strong>Watch live session</strong><small>Read-only, recorded in the audit log</small></span></a>@endif
        <a class="ec-action is-danger" href="tel:1553"><x-ui-icon name="phone" /><span><strong>Call NCMH 1553</strong><small>Crisis line, free, 24/7</small></span></a>
    </nav>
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

    <section class="cm-card" aria-labelledby="ecLogTitle">
        <h2 id="ecLogTitle">Actions taken</h2>
        @if($actions->isEmpty())
            <p class="cm-muted">No actions recorded yet.@unless($terminal) After you call a hotline, check on the Helper or join the session, use <strong>Record an action</strong> so everyone on the case knows.@endunless</p>
        @else
            <ul class="ec-log">
                @foreach($actions as $entry)
                    <li>
                        <span class="ec-log-icon" aria-hidden="true"><x-ui-icon :name="$entry->action === \App\Models\EmergencyCoordinationAction::GUIDED ? 'send' : (str_starts_with($entry->action, 'called') ? 'phone' : 'check-circle')" size="16" /></span>
                        <span><strong>{{ $entry->label }}</strong>@if($entry->note)<span class="ec-log-note">{{ $entry->note }}</span>@endif<small>{{ $entry->actor_name }} · {{ $entry->created_at->timezone('Asia/Manila')->format('M d, g:i A') }}</small></span>
                    </li>
                @endforeach
            </ul>
        @endif
    </section>
    </div>

    <aside class="ec-side">
        <section class="cm-card" aria-labelledby="ecTimelineTitle">
            <h2 id="ecTimelineTitle">Response timeline</h2>
            <ol class="ec-timeline">
                @foreach($timeline as $step)
                    <li class="{{ $step['at'] ? 'is-done' : ($step['pending'] ? 'is-pending' : 'is-waiting') }}">
                        <span class="ec-dot" aria-hidden="true"></span>
                        <span class="ec-step">{{ $step['label'] }}</span>
                        <span class="ec-when">@if($step['at']){{ $step['at']->copy()->timezone('Asia/Manila')->format('M d, g:i A') }}@unless($loop->first) · {{ $since->diffForHumans($step['at'], ['syntax' => \Carbon\CarbonInterface::DIFF_ABSOLUTE, 'parts' => 2]) }} {{ $step['at']->lt($since) ? 'before' : 'after' }} @endunless @elseif($step['pending']) In progress @else Not yet @endif</span>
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
@unless($terminal)
<dialog id="ecRecord" class="workflow-dialog" aria-labelledby="ecRecordTitle">
    <header class="workflow-dialog__header"><div><small>Emergency #{{ $case->id }}</small><h2 id="ecRecordTitle">Record an action</h2><p>Everyone on this case sees it, and the coordinator is notified. Do not include the Seeker's personal or clinical details.</p></div><button type="button" data-dialog-close aria-label="Close">&times;</button></header>
    <form method="POST" action="{{ route($role.'.emergency.record', [$case->source, $case->id]) }}" data-ec-choice-form>
        @csrf
        <input type="hidden" name="_ec_form" value="ecRecord">
        <div class="workflow-dialog__body">
            <fieldset class="ec-choices"><legend class="sr-only">What did you do?</legend>
                @foreach(\App\Models\EmergencyCoordinationAction::ACTIONS as $key => $label)
                    <label class="ec-choice"><input type="radio" name="action" value="{{ $key }}" required @checked(old('action') === $key)> <span><strong>{{ $label }}</strong></span></label>
                @endforeach
            </fieldset>
            <label class="ec-note"><span>Note <span class="cm-muted" data-ec-note-hint>(optional)</span></span><textarea name="note" rows="2" maxlength="300" data-ec-note-for="other" placeholder="For example: Campus security is on the way to the dormitory.">{{ old('_ec_form') === 'ecRecord' ? old('note') : '' }}</textarea></label>
        </div>
        <footer class="workflow-dialog__footer"><button type="button" class="cm-button" data-dialog-close>Cancel</button><button type="submit" class="cm-button cm-primary">Record action</button></footer>
    </form>
</dialog>
@if($canGuide)
<dialog id="ecGuide" class="workflow-dialog" aria-labelledby="ecGuideTitle">
    <header class="workflow-dialog__header"><div><small>Emergency #{{ $case->id }}</small><h2 id="ecGuideTitle">Guide the Helper</h2><p>{{ trim($case->helper_first_name.' '.$case->helper_last_name) ?: 'The Helper' }} gets a notification in their session. The Seeker does not see it.</p></div><button type="button" data-dialog-close aria-label="Close">&times;</button></header>
    <form method="POST" action="{{ route($role.'.emergency.guide', [$case->source, $case->id]) }}" data-ec-choice-form>
        @csrf
        <input type="hidden" name="_ec_form" value="ecGuide">
        <div class="workflow-dialog__body">
            <fieldset class="ec-choices"><legend class="sr-only">Guidance</legend>
                @foreach(\App\Models\EmergencyCoordinationAction::GUIDANCE as $key => $text)
                    <label class="ec-choice"><input type="radio" name="guidance" value="{{ $key }}" required @checked(old('guidance') === $key)> <span><strong>{{ $text ?? 'Write your own guidance' }}</strong></span></label>
                @endforeach
            </fieldset>
            <label class="ec-note" data-ec-own hidden><span>Your guidance</span><textarea name="note" rows="2" maxlength="300" data-ec-note-for="note" placeholder="For example: Keep the chat open; an Adviser is calling campus security.">{{ old('_ec_form') === 'ecGuide' ? old('note') : '' }}</textarea></label>
        </div>
        <footer class="workflow-dialog__footer"><button type="button" class="cm-button" data-dialog-close>Cancel</button><button type="submit" class="cm-button cm-primary">Send to Helper</button></footer>
    </form>
</dialog>
@endif
@if($recipients->isNotEmpty())
<dialog id="ecMessage" class="workflow-dialog" aria-labelledby="ecMessageTitle">
    <header class="workflow-dialog__header"><div><small>Emergency #{{ $case->id }}</small><h2 id="ecMessageTitle">Message the coordinator</h2><p>Sends a notification to {{ $recipients->map->full_name->join(', ', ' and ') }}. Do not include the Seeker's personal or clinical details.</p></div><button type="button" data-dialog-close aria-label="Close">&times;</button></header>
    <form method="POST" action="{{ route($role.'.emergency.message', [$case->source, $case->id]) }}" class="ec-message" data-ec-message>
        <div class="workflow-dialog__body">
            <input type="hidden" name="_ec_form" value="ecMessage">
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
        </div>
        <footer class="workflow-dialog__footer"><button type="button" class="cm-button" data-dialog-close>Cancel</button><button type="submit" class="cm-button cm-primary">Send message</button></footer>
    </form>
</dialog>
@endif
@endunless
<style>
.ec-status { display: flex; flex-wrap: wrap; align-items: center; gap: 8px 16px; margin: 0 0 16px; font-size: 14px; }
.ec-pill { display: inline-flex; align-items: center; padding: 4px 12px; border-radius: 999px; font-weight: 700; font-size: 13px; }
.ec-pill.is-open { background: #fef2f2; color: #b91c1c; border: 1px solid #fecaca; }
.ec-pill.is-closed { background: #f1f5f9; color: #475569; border: 1px solid #e2e8f0; }
.ec-flash { display: flex; align-items: center; gap: 8px; margin: 0 0 12px; padding: 10px 14px; border-radius: 10px; background: #ecfdf3; border: 1px solid #bbe5cb; color: #0b4a2a; font-size: 14px; font-weight: 600; }
.ec-flash.is-error { background: #fef2f2; border-color: #fecaca; color: #991b1b; }
.ec-actions { display: grid; grid-template-columns: repeat(auto-fit, minmax(200px, 1fr)); gap: 10px; margin: 0 0 16px; }
.ec-action { display: flex; align-items: flex-start; gap: 10px; min-height: 64px; padding: 12px 14px; border: 1px solid #dfe7e2; border-radius: 12px; background: #fff; color: #1f2937; font: inherit; text-align: left; text-decoration: none; cursor: pointer; transition: border-color .15s, background .15s; }
.ec-action:hover { border-color: #04803f; background: #f6fcf8; }
.ec-action:focus-visible { outline: 3px solid #267cce; outline-offset: 2px; }
.ec-action > svg { flex: none; margin-top: 2px; color: #04803f; }
.ec-action span { display: grid; gap: 2px; min-width: 0; }
.ec-action strong { font-size: 14px; }
.ec-action small { font-size: 12px; color: #6b7280; }
.ec-action.is-primary { background: #04803f; border-color: #04803f; color: #fff; }
.ec-action.is-primary > svg, .ec-action.is-primary small { color: #e6f6ec; }
.ec-action.is-primary:hover { background: #036b35; }
.ec-action.is-danger > svg, .ec-action.is-danger strong { color: #b91c1c; }
.ec-action.is-danger:hover { border-color: #b91c1c; background: #fef2f2; }
.ec-log { list-style: none; margin: 8px 0 0; padding: 0; display: grid; gap: 10px; }
.ec-log li { display: flex; gap: 10px; align-items: flex-start; }
.ec-log-icon { display: inline-grid; place-items: center; flex: none; width: 28px; height: 28px; border-radius: 50%; background: #ecfdf3; color: #04803f; }
.ec-log li > span:last-child { display: grid; gap: 2px; min-width: 0; font-size: 14px; }
.ec-log-note { color: #374151; overflow-wrap: anywhere; }
.ec-log small { color: #6b7280; font-size: 12px; }
.ec-choices { border: 0; margin: 0 0 10px; padding: 0; display: grid; gap: 8px; }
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
.ec-choice input[type="radio"] { flex: none; margin: 5px 0 0; accent-color: #04803f; }
.ec-choice span { display: grid; }
.ec-choice small { color: #6b7280; font-size: 12px; }
.ec-note textarea { width: 100%; border: 1px solid #d1d5db; border-radius: 10px; padding: 10px 12px; font: inherit; font-size: 15px; }
.ec-message .cm-button { margin-top: 8px; }
@media (max-width: 960px) { .ec-layout { grid-template-columns: 1fr; } }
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
    // Record an action / Guide the Helper: the note becomes required for "Other" or "Write your own".
    document.querySelectorAll('[data-ec-choice-form]').forEach((choiceForm) => {
        const area = choiceForm.querySelector('[data-ec-note-for]');
        const own = choiceForm.querySelector('[data-ec-own]');
        const hint = choiceForm.querySelector('[data-ec-note-hint]');
        const sync = () => {
            const picked = choiceForm.querySelector('input[type="radio"]:checked');
            const needs = !!picked && picked.value === area.dataset.ecNoteFor;
            area.required = needs;
            if (own) own.hidden = !needs;
            if (hint) hint.textContent = needs ? '(required)' : '(optional)';
        };
        choiceForm.addEventListener('change', sync); sync();
    });
    // After a mistake, reopen the dialog the person was using.
    const reopen = @json(old('_ec_form'));
    if (reopen && document.getElementById(reopen)?.showModal) document.getElementById(reopen).showModal();
})();
</script>
<script src="{{ asset('js/helper-candidates.js') }}?v={{ filemtime(public_path('js/helper-candidates.js')) }}" defer></script>
@endsection
