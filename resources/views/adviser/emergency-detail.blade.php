@extends('layouts.app')
@section('title', 'Emergency Review - COMPASS')
@section('content')
@include('partials.sensitive-guard', ['page' => 'Emergency details', 'target' => $alert])
@include('partials.management-ui-styles')
@php
    $role = 'adviser';
    $risk = strtolower($alert->risk_level ?? '');
    $history = \Illuminate\Support\Facades\DB::table('emergency_review_actions')->where('emergency_alert_id', $alert->id)->orderByDesc('id')->get();
    $since = \Illuminate\Support\Carbon::parse($case->triggered_at);
    $pht = fn ($value) => $value ? \Illuminate\Support\Carbon::parse($value)->timezone('Asia/Manila')->format('M d, g:i A').' PHT' : null;
    $documented = $history->whereIn('action', ['instruction', 'coordination', 'referral_sent', 'referral_requested'])->isNotEmpty();
    // A step is done when what it asks for has happened. The first step not done is where the coordinator is now.
    $steps = [
        'acknowledge' => ['label' => 'Acknowledge', 'hint' => 'Let everyone know you are coordinating', 'done' => (bool) $alert->acknowledged_at],
        'safe' => ['label' => 'Keep safe', 'hint' => 'Support the Helper and the Seeker now', 'done' => (bool) $case->helper_accepted_at || $actions->isNotEmpty() || $documented],
        'help' => ['label' => 'Get help', 'hint' => 'Refer the Seeker to a Professional', 'done' => (bool) $alert->referral_id],
        'resolve' => ['label' => 'Resolve', 'hint' => 'Record the outcome and follow-up', 'done' => (bool) $terminal],
    ];
    $currentStep = $terminal ? null : (collect($steps)->search(fn ($step) => ! $step['done']) ?: 'resolve');
@endphp
<div class="er-page">
    <x-ui.page-header title="Emergency review" description="Acknowledge, keep the Seeker safe, get professional help, then resolve" :back-href="route('adviser.emergencies')" back-label="Back to Emergencies" />
    @if(session('success'))<div class="er-alert" role="status">{{ session('success') }}</div>@endif
    @if($errors->any())<div class="er-alert er-error" role="alert">@foreach($errors->all() as $error)<p>{{ $error }}</p>@endforeach</div>@endif

    <x-ui.card :title="'Case #'.$alert->id" :subtitle="$alert->session?->seeker?->generated_alias ? 'Seeker '.$alert->session->seeker->generated_alias : null" class="er-summary">
        <x-slot:actions>
            <x-ui.badge :tone="$terminal ? 'green' : 'amber'">{{ ucwords(str_replace('_', ' ', $alert->status)) }}</x-ui.badge>
            @if($risk)<x-ui.badge :tone="in_array($risk, ['emergency','critical','high']) ? 'red' : ($risk === 'moderate' ? 'amber' : 'green')">{{ ucfirst($risk) }} risk</x-ui.badge>@endif
        </x-slot:actions>
        <dl class="er-facts">
            <div><dt>Seeker alias</dt><dd>{{ $alert->session?->seeker?->generated_alias ?? 'Anonymous' }}</dd></div>
            <div><dt>Helper</dt><dd>{{ $alert->session?->helper?->full_name ?? 'Unassigned' }}</dd></div>
            <div><dt>Emergency coordinator</dt><dd>{{ $alert->adviser?->full_name ?? 'Unassigned' }}</dd></div>
            <div><dt>Primary Adviser</dt><dd>{{ $alert->session?->helper?->adviser?->full_name ?? 'Unassigned' }}</dd></div>
            <div><dt>Detected</dt><dd>{{ $alert->triggered_at ? $alert->triggered_at->copy()->timezone('Asia/Manila')->format('M d, g:i A').' PHT' : 'Not recorded' }}</dd></div>
            <div><dt>{{ $case->resolved_at ? 'Resolved after' : 'Open for' }}</dt><dd>@if($case->resolved_at){{ $since->diffForHumans(\Illuminate\Support\Carbon::parse($case->resolved_at), true) }}@else<span data-ec-since="{{ $since->toIso8601String() }}">{{ $since->diffForHumans(null, true) }}</span>@endif</dd></div>
        </dl>
        <div class="er-reason"><h3>Reason for escalation</h3><p class="er-message">{{ $alert->trigger_reason }}</p></div>
    </x-ui.card>

    {{-- The four steps. Each links to its section below; a tick shows it is done. --}}
    <ol class="er-steps" aria-label="Emergency steps">
        @foreach($steps as $key => $step)
            <li class="{{ trim(($step['done'] ? 'is-done ' : '').($currentStep === $key ? 'is-current' : '')) }}">
                <a href="#step-{{ $key }}"@if($currentStep === $key) aria-current="step"@endif>
                    <span class="er-step-mark" aria-hidden="true">@if($step['done'])<x-ui-icon name="check" size="16" />@else{{ $loop->iteration }}@endif</span>
                    <span><strong>{{ $step['label'] }}</strong><small>{{ $step['done'] ? 'Done' : $step['hint'] }}</small></span>
                </a>
            </li>
        @endforeach
    </ol>

    <div class="er-grid">
        <div class="er-stack">
            {{-- Step 1 --}}
            <section class="ui-card er-step-card" id="step-acknowledge" aria-labelledby="stepAcknowledgeTitle">
                <div class="er-card-head"><h2 id="stepAcknowledgeTitle" class="er-card-title">1. Acknowledge</h2>@if($alert->acknowledged_at)<x-ui.badge tone="green">Done</x-ui.badge>@endif</div>
                @if($alert->acknowledged_at)
                    <p class="er-help">Acknowledged {{ $pht($alert->acknowledged_at) }}. Staff are reminded if 5 minutes pass without recorded progress.</p>
                @elseif(!$terminal)
                    <p class="er-help">This tells the Helper and the other staff that you are coordinating. Until someone acknowledges, staff are reminded every minute.</p>
                    <form method="POST" action="{{ route('adviser.emergencies.action', $alert->id) }}" class="er-inline-form">@csrf
                        <input type="hidden" name="action" value="acknowledged">
                        <input type="hidden" name="notes" value="Acknowledged. I am coordinating this emergency.">
                        <button type="submit" class="btn btn-primary">Acknowledge and coordinate</button>
                    </form>
                @endif
                @unless($terminal)
                    <div class="er-action">
                        <p>Coordinator: <strong>{{ app(\App\Services\EmergencyCoordinator::class)->name($alert->adviser) }}</strong>. Hand this case to another Adviser if you cannot stay with it.</p>
                        <section data-focus-panel data-focus-label="Transfer coordinator" data-focus-open="{{ old('handoff_reason') ? 'true' : 'false' }}">
                            <p>Current coordinator: <strong>{{ app(\App\Services\EmergencyCoordinator::class)->name($alert->adviser) }}</strong></p>
                            <form method="POST" action="{{ route('adviser.emergencies.coordinator', $alert->id) }}">@csrf
                                <input type="hidden" name="expected_adviser_id" value="{{ $alert->adviser_id }}">
                                <div class="er-field"><label for="coordinatorId">New responsible coordinator</label><select id="coordinatorId" name="adviser_id" required><option value="">Select an Adviser</option>@foreach($coordinators as $coordinator)<option value="{{ $coordinator->id }}" @selected((string)old('adviser_id') === (string)$coordinator->id)>{{ app(\App\Services\EmergencyCoordinator::class)->name($coordinator) }}</option>@endforeach</select></div>
                                <div class="er-field"><label for="handoffReason">Handoff reason</label><textarea id="handoffReason" name="handoff_reason" required minlength="10" maxlength="1000">{{ old('handoff_reason') }}</textarea></div>
                                <button type="submit" class="btn btn-primary" @disabled($coordinators->isEmpty())>Transfer and notify</button>
                            </form>
                        </section>
                    </div>
                @endunless
            </section>

            {{-- Step 2 --}}
            <section class="ui-card er-step-card" id="step-safe" aria-labelledby="stepSafeTitle">
                <div class="er-card-head"><h2 id="stepSafeTitle" class="er-card-title">2. Keep safe</h2>@if($steps['safe']['done'])<x-ui.badge tone="green">Done</x-ui.badge>@endif</div>
                @unless($terminal)
                    <p class="er-help">Act now and record what you did, so everyone on the case sees it.</p>
                    @include('partials.emergency.quick-actions')
                    <div class="er-subsection">
                        <h3>Peer support</h3>
                        @include('partials.emergency.helper-assignment')
                    </div>
                    <div class="er-action">
                        <p>Write down instructions you gave or coordination you arranged.</p>
                        <section data-focus-panel data-focus-label="Document instructions" data-focus-open="{{ old('action') && !in_array(old('action'), ['rejected', 'acknowledged'], true) ? 'true' : 'false' }}" aria-labelledby="recordTitle">
                            <h2 id="recordTitle">Document instructions or coordination</h2><p class="er-help">This is kept in the emergency record. The Helper is told that an action was recorded.</p>
                            <form method="POST" action="{{ route('adviser.emergencies.action',$alert->id) }}">@csrf
                                <div class="er-field"><label for="reviewAction">Type</label><select id="reviewAction" name="action"><option value="instruction" @selected(old('action')==='instruction')>Instructions</option><option value="coordination" @selected(old('action')==='coordination')>Coordination</option></select></div>
                                <div class="er-field"><label for="reviewNotes">Notes</label><textarea id="reviewNotes" name="notes" required maxlength="2000" rows="3" placeholder="Describe your response and next steps">{{ !in_array(old('action'), ['rejected', 'acknowledged'], true) ? old('notes') : '' }}</textarea></div>
                                <button type="submit" class="btn btn-primary">Save to the record</button>
                            </form>
                        </section>
                    </div>
                @endunless
                @include('partials.emergency.actions-log')
            </section>

            {{-- Step 3 --}}
            <div class="er-step-group" id="step-help">
                <h2 class="er-step-heading">3. Get help @if($steps['help']['done'])<x-ui.badge tone="green">Done</x-ui.badge>@endif</h2>
                @include('adviser.partials.emergency-handoff')
            </div>

            {{-- Step 4 --}}
            <section class="ui-card er-step-card" id="step-resolve" aria-labelledby="stepResolveTitle">
                <div class="er-card-head"><h2 id="stepResolveTitle" class="er-card-title">4. Resolve</h2>@if($terminal)<x-ui.badge tone="green">{{ ucfirst($alert->status) }}</x-ui.badge>@endif</div>
                @if(!$terminal)
                    <div class="er-actions">
                    <div class="er-action is-primary">
                        <p>Close the emergency once the Seeker is safe. The case is resolved when its urgent referral, if any, has also finished.</p>
                        <section data-focus-panel data-focus-label="Resolve emergency" data-focus-open="{{ old('resolution_notes') || old('resolution_outcome') ? 'true' : 'false' }}" aria-labelledby="resolveTitle">
                            <h2 id="resolveTitle">Resolve emergency</h2><p class="er-help">Choose how it ended and add the follow-up plan.</p>
                            <form method="POST" action="{{ route('adviser.emergencies.resolve', $alert->id) }}">@csrf
                                <fieldset class="er-field"><legend>Outcome</legend>
                                    @foreach(\App\Services\CaseResolution::OUTCOMES as $value => $label)
                                        <label class="er-choice"><input type="radio" name="resolution_outcome" value="{{ $value }}" required @checked(old('resolution_outcome') === $value)> {{ $label }}</label>
                                    @endforeach
                                </fieldset>
                                <div class="er-field"><label for="resolutionNotes">Follow-up plan and notes</label><textarea id="resolutionNotes" name="resolution_notes" required rows="3" maxlength="1000" placeholder="What was done and what happens next">{{ old('resolution_notes') }}</textarea></div>
                                <button type="submit" class="btn btn-primary">Mark resolved</button>
                            </form>
                        </section>
                    </div>
                    <div class="er-action">
                        <p>{{ $alert->review_decision === 'rejected' ? 'Returned to the Helper for follow-up.' : 'Not an emergency after all? Ask the Helper to clarify. This does not resolve the emergency.' }}</p>
                        <details data-focus-panel data-focus-label="Return to Helper" data-focus-open="{{ old('action') === 'rejected' ? 'true' : 'false' }}" aria-labelledby="returnTitle" @if(old('action') === 'rejected') open @endif >
                            <summary id="returnTitle">Return to Helper</summary><p class="er-help">Request clarification or follow-up. This does not resolve the emergency.</p>
                            @if($alert->review_decision === 'rejected')<div class="er-alert"><strong>Returned for follow-up</strong><p class="er-message">{{ $alert->rejection_reason }}</p></div>@else
                            <form method="POST" action="{{ route('adviser.emergencies.action',$alert->id) }}">@csrf<input type="hidden" name="action" value="rejected">
                                <div class="er-field"><label for="rejectionReason">Reason and next steps</label><textarea id="rejectionReason" name="notes" required maxlength="2000" rows="3" placeholder="Explain what the Helper needs to clarify">{{ old('action') === 'rejected' ? old('notes') : '' }}</textarea></div>
                                <button type="submit" class="btn btn-outline">Return to Helper</button>
                            </form>@endif
                        </details>
                    </div>
                    </div>
                @else
                    <p class="er-help">Resolved {{ $pht($alert->resolved_at) ?? '' }}.@if($alert->case_resolved_at) Case resolved {{ $pht($alert->case_resolved_at) }}.@elseif($alert->referral) The case is resolved when referral #{{ $alert->referral->id }} finishes.@endif</p>
                    @if($outcome = \App\Services\CaseResolution::outcomeLabel($alert->resolution_outcome))<p><strong>Outcome:</strong> {{ $outcome }}</p>@endif
                    <p class="er-message">{{ $alert->resolution_notes }}</p>
                @endif
            </section>

            {{-- Case information for reference. --}}
            @include('adviser.partials.emergency-screening-summary')
            <details class="ui-card er-collapsible" aria-labelledby="documentationTitle">
                <summary id="documentationTitle">Supporting documentation</summary>
                <p class="er-message">{{ $alert->session?->report?->session_summary ?? 'No session summary submitted yet.' }}</p>
                @if($alert->session)<a class="btn btn-outline" href="{{ route('adviser.session.show', $alert->session_id) }}">Review session documentation</a>@endif
            </details>
        </div>

        <aside class="er-stack er-side">
            @include('partials.emergency.timeline')
            @include('partials.emergency.hotlines')
            <section class="ui-card" aria-labelledby="historyTitle">
                <div class="er-card-head"><h2 id="historyTitle" class="er-card-title">Review record</h2><span class="er-meta">Latest first, PHT</span></div>
                @forelse($history as $action)
                    <article class="er-history-item"><div class="er-history-head"><strong>{{ ucwords(str_replace('_', ' ', $action->action)) }}</strong><time>{{ \Illuminate\Support\Carbon::parse($action->created_at)->timezone('Asia/Manila')->format('M d, g:i A') }}</time></div>@if($action->notes)<p class="er-message">{{ $action->notes }}</p>@endif</article>
                @empty<div class="er-empty">Nothing recorded yet.</div>@endforelse
            </section>
        </aside>
    </div>
</div>
@unless($terminal)
@include('partials.emergency.dialogs')
@endunless
@include('partials.emergency.assets')
<style>
.er-page{min-width:0}
.er-card-title{margin:0 0 12px;font-size:20px;font-weight:700;color:var(--compass-text,#1f2937)}
.er-card-head{display:flex;align-items:baseline;justify-content:space-between;flex-wrap:wrap;gap:8px}
.er-meta{font-size:13px;color:var(--compass-muted,#6b7280)}
.er-alert{padding:12px 16px;border:1px solid #bde3cb;background:#effaf3;color:#24643d;border-radius:12px;margin-bottom:16px;font-size:14px}.er-alert p{margin:0}
.er-error{border-color:#ecc8c8;background:#fff4f4;color:#9b3030}
.er-grid{display:grid;grid-template-columns:minmax(0,1.6fr) minmax(300px,1fr);gap:16px;align-items:start}
.er-stack{display:grid;gap:16px;min-width:0}.er-stack>.ui-card{margin-bottom:0}
.er-facts{display:grid;grid-template-columns:repeat(auto-fit,minmax(160px,1fr));gap:12px 24px;margin:0 0 14px}
.er-summary .er-facts{margin-bottom:0}.er-summary .er-reason{margin-top:16px}
.er-facts dt{font-size:13px;color:var(--compass-muted,#6b7280);margin-bottom:4px}.er-facts dd{margin:0;font-weight:600;overflow-wrap:anywhere}
.er-facts-2{grid-template-columns:repeat(2,minmax(0,1fr))}
.er-reason{border-left:3px solid #d36154;background:#fff6f4;padding:12px 14px;border-radius:8px}
.er-reason h3{color:#913a30;font-size:14px;font-weight:700;margin:0 0 4px}.er-reason p{margin:0}
.er-actions .er-action{display:flex;align-items:center;justify-content:space-between;gap:12px;padding:12px 0;border-top:1px solid var(--compass-divider,#e5e7eb)}
.er-actions .er-action:first-of-type{border-top:0;padding-top:0}
.er-action>p{margin:0;font-size:14px;line-height:1.45;color:var(--compass-muted,#6b7280);flex:1;min-width:0}
.er-action>[data-focus-panel]{flex:none;margin:0;padding:0;border:0;background:none;box-shadow:none}
.er-action .focus-panel-button{min-height:44px;padding:8px 16px;border-radius:999px;border:1px solid #bfd9c9;background:#fff;color:#05683a;font-weight:600;font-size:14px;white-space:nowrap;cursor:pointer}
.er-action .focus-panel-button:hover{background:#f1f8f4}
.er-action.is-primary .focus-panel-button{background:#078749;border-color:#078749;color:#fff}.er-action.is-primary .focus-panel-button:hover{background:#05683a}
.er-history-item{padding:10px 0;border-top:1px solid var(--compass-divider,#e5e7eb)}.er-history-item:first-of-type{border-top:0;padding-top:0}
.er-history-head{display:flex;justify-content:space-between;gap:8px;font-size:14px}.er-history-head time{color:var(--compass-muted,#6b7280);font-size:13px;white-space:nowrap}
.er-history-item p{margin:4px 0 0;font-size:14px}
.er-status{margin:0 0 12px;padding:10px 12px;border-radius:8px;background:#f4f7f5;color:#40564b;font-size:14px}
.er-report{display:grid;gap:12px;margin:0}.er-report dt{font-size:13px;color:var(--compass-muted,#6b7280);margin-bottom:4px}.er-report dd{margin:0}
.er-empty{background:#f7faf8;border-radius:12px;padding:14px;color:var(--compass-muted,#6b7280);font-size:14px}
.er-page details.ui-card>summary{cursor:pointer;font-weight:700;font-size:16px;color:var(--compass-text,#1f2937)}
.er-page details[open]>summary{margin-bottom:12px}
.er-send-referral{border:1px solid #dce8df;border-radius:12px;padding:14px;margin:0 0 14px}.er-send-referral h3{font-size:16px;font-weight:700;margin:0 0 4px}
fieldset.er-field{border:0;padding:0;margin:0 0 12px}fieldset.er-field legend{font-weight:600;margin-bottom:6px}.er-choice{display:flex;align-items:center;gap:10px;min-height:40px;padding:4px 0;font-weight:500;cursor:pointer}.er-choice input{width:18px;height:18px}
.er-professional-handoff{border-top:3px solid #049b50;scroll-margin-top:20px}.er-professional-handoff button:disabled{opacity:.6;cursor:not-allowed}
.er-message{white-space:pre-wrap;overflow-wrap:anywhere;margin:8px 0;line-height:1.5}
.er-help{margin:6px 0 12px;color:var(--compass-muted,#6b7280);font-size:14px}
.er-field{margin-bottom:12px}.er-field label{display:block;font-size:14px;font-weight:600;margin-bottom:6px}
.er-field :is(input,select,textarea){width:100%;max-width:100%;min-height:44px;border:1px solid #d1d5db;border-radius:12px;padding:10px 12px;font:inherit;background:#fff;color:inherit}
.er-field textarea{min-height:76px;resize:vertical}
.er-page :is(input,select,textarea,button,summary,a):focus-visible{outline:2px solid #049b50;outline-offset:3px}
@media(max-width:1100px){.er-grid{grid-template-columns:1fr}}
@media(max-width:600px){:is(.er-actions,.er-step-card) .er-action{flex-direction:column;align-items:stretch}.er-action .focus-panel-button{width:100%}}
.er-steps{list-style:none;margin:0 0 16px;padding:0;display:grid;grid-template-columns:repeat(4,minmax(0,1fr));gap:8px}
.er-steps a{display:flex;align-items:flex-start;gap:10px;height:100%;padding:12px 14px;border:1px solid #dfe7e2;border-radius:12px;background:#fff;color:var(--compass-text,#1f2937);text-decoration:none}
.er-steps a:hover{border-color:#04803f;background:#f6fcf8}
.er-steps span:last-child{display:grid;gap:2px;min-width:0}.er-steps strong{font-size:14px}.er-steps small{font-size:12px;color:var(--compass-muted,#6b7280)}
.er-step-mark{display:inline-grid;place-items:center;flex:none;width:28px;height:28px;border-radius:50%;border:2px solid #cbd5e1;font-size:13px;font-weight:700;color:#475569;background:#fff}
.er-steps .is-done .er-step-mark{background:#04803f;border-color:#04803f;color:#fff}
.er-steps .is-current a{border-color:#b91c1c;background:#fef2f2}.er-steps .is-current .er-step-mark{border-color:#b91c1c;color:#b91c1c}
.er-step-card,.er-step-group{scroll-margin-top:20px}
.er-step-group{display:grid;gap:12px}.er-step-group>.ui-card{margin-bottom:0}
.er-step-heading{margin:4px 0 0;font-size:20px;font-weight:700;display:flex;align-items:center;gap:8px;color:var(--compass-text,#1f2937)}
.er-subsection{border-top:1px solid var(--compass-divider,#e5e7eb);padding-top:12px;margin-top:4px}.er-subsection h3{font-size:16px;font-weight:700;margin:0 0 6px}.er-subsection p{font-size:14px;margin:0 0 8px}
.er-step-card .er-action{display:flex;align-items:center;justify-content:space-between;gap:12px;padding:12px 0;border-top:1px solid var(--compass-divider,#e5e7eb)}
.er-step-card .ec-actions{margin-bottom:12px}
.er-step-card section[aria-labelledby="ecLogTitle"]{margin:12px 0 0;padding:12px 0 0;border:0;border-top:1px solid var(--compass-divider,#e5e7eb);box-shadow:none;background:none}
.er-step-card section[aria-labelledby="ecLogTitle"] h2{font-size:16px;margin:0}
.er-inline-form{margin:0 0 8px}
@media(max-width:900px){.er-steps{grid-template-columns:repeat(2,minmax(0,1fr))}}
</style>
@endsection
