@extends('layouts.app')

@section('title', 'COMPASS – Referral Detail')

@push('styles')
<style>
    /* Referral detail (Dec 12 makeover): progress tracker, one "What to do now" card, the reasons in the
       main column and people / consent / record facts in a side panel, each shown once. */
    .referral-detail-page :is(p,dd){ overflow-wrap: anywhere; }
    .rd-flash { border-radius: 12px; padding: 12px 16px; font-size: 14px; font-weight: 500; margin-bottom: 16px; }
    .rd-flash p { margin: 0; }
    .rd-flash--ok { background: #EAF8F0; color: #027039; border: 1px solid #D0F0D8; }
    .rd-flash--err { background: #FEF2F2; color: #B91C1C; border: 1px solid #FECACA; }
    .rd-note { margin: 0 0 12px; font-size: 14px; color: var(--compass-muted, #6B7280); }
    .rd-note--tight { margin: 8px 0 0; }

    /* Progress tracker */
    .rd-steps { display: grid; grid-template-columns: repeat(6, minmax(0, 1fr)); gap: 0; margin: 0 0 20px; padding: 16px 12px 14px; list-style: none; background: #fff; border: 1px solid #E1EAE4; border-radius: 16px; }
    .rd-step { position: relative; display: flex; flex-direction: column; align-items: center; gap: 6px; min-width: 0; text-align: center; }
    .rd-step::before { content: ""; position: absolute; top: 15px; right: 50%; width: 100%; height: 3px; background: #E1EAE4; z-index: 0; }
    .rd-step:first-child::before { display: none; }
    .rd-step.is-done::before, .rd-step.is-current::before { background: #2FA36B; }
    .rd-step-dot { position: relative; z-index: 1; display: grid; place-items: center; width: 32px; height: 32px; border-radius: 50%; border: 2px solid #D5E3DA; background: #fff; color: #6B7A72; font-size: 13px; font-weight: 700; }
    .rd-step.is-done .rd-step-dot { background: #2FA36B; border-color: #2FA36B; color: #fff; }
    .rd-step.is-current .rd-step-dot { border-color: #087341; color: #087341; box-shadow: 0 0 0 4px #DCF3E5; }
    .rd-step.is-stopped .rd-step-dot { border-color: #9CA3AF; background: #F3F4F6; color: #4B5563; }
    .rd-step-dot svg { width: 16px; height: 16px; }
    .rd-step-label { font-size: 13px; font-weight: 600; line-height: 1.3; color: #4A5D53; }
    .rd-step.is-current .rd-step-label { color: #0E5B37; }
    .rd-step-state { font-size: 12px; color: #6B7A72; }
    .rd-step.is-current .rd-step-state { color: #087341; font-weight: 600; }

    /* Two columns: the work on the left, the facts on the right */
    .rd-layout { display: grid; grid-template-columns: minmax(0, 1fr) 320px; gap: 20px; align-items: start; }
    .rd-main { display: flex; flex-direction: column; gap: 16px; min-width: 0; }
    .rd-main > * { margin: 0 !important; }
    .rd-side { display: flex; flex-direction: column; gap: 16px; min-width: 0; position: sticky; top: 16px; }
    .rd-panel { padding: 16px 18px; background: #fff; border: 1px solid #E1EAE4; border-radius: 16px; }
    .rd-panel h2 { margin: 0 0 10px; font-size: 15px; font-weight: 700; color: #163B2D; }
    .rd-panel dl { display: grid; gap: 10px; margin: 0; }
    .rd-panel dl > div { display: grid; grid-template-columns: 112px minmax(0, 1fr); gap: 8px; align-items: baseline; }
    .rd-panel dt { font-size: 13px; color: #5F6B66; }
    .rd-panel dd { margin: 0; font-size: 14px; font-weight: 600; color: #1F2937; }
    .rd-panel dd.is-waiting { color: #B45309; }
    .rd-panel dd.is-ok { color: #087341; }
    .rd-panel .rd-note { font-size: 13px; margin: 10px 0 0; }
    .rd-panel .btn-outline { width: 100%; justify-content: center; margin-top: 12px; }

    /* What to do now */
    .referral-next-step { border: 1px solid #CFE9DA; border-left: 4px solid #087341; background: #F6FCF8; }
    .referral-next-step .ui-card-title { font-size: 18px; }
    .referral-next-step p { margin: 0; font-size: 15px; line-height: 1.55; color: #1F2937; }
    .rd-next-actions { display: flex; flex-wrap: wrap; gap: 8px; margin-top: 14px; }
    .rd-next-actions > * { margin: 0 !important; }
    .referral-next-step,#professionalAssignment,#professionalIdentityRelease,#professionalTransfer{scroll-margin-top:20px}

    /* Why this referral */
    .rd-block { margin-bottom: 16px; }
    .rd-block:last-child { margin-bottom: 0; }
    .rd-block h3 { margin: 0 0 8px; font-size: 15px; font-weight: 700; color: var(--compass-text, #1F2937); }
    .rd-block .rd-box { margin: 0; padding: 12px 16px; background: #F6F9F7; border-radius: 12px; color: #374151; line-height: 1.55; }
    .rd-screen { display: grid; grid-template-columns: repeat(auto-fit, minmax(160px, 1fr)); gap: 10px 20px; margin: 0; }
    .rd-screen dt { font-size: 13px; color: #5F6B66; }
    .rd-screen dd { margin: 2px 0 0; font-size: 14px; font-weight: 600; color: #1F2937; }

    /* Folded tools */
    .rd-fold { background: #fff; border: 1px solid #E1EAE4; border-radius: 16px; }
    .rd-fold > summary { display: flex; align-items: center; justify-content: space-between; gap: 12px; padding: 16px 18px; cursor: pointer; list-style: none; font-size: 15px; font-weight: 700; color: #163B2D; }
    .rd-fold > summary::-webkit-details-marker { display: none; }
    .rd-fold > summary::after { content: ""; width: 9px; height: 9px; border-right: 2px solid #5F6B66; border-bottom: 2px solid #5F6B66; transform: rotate(45deg); transition: transform .15s; flex: none; }
    .rd-fold[open] > summary::after { transform: rotate(-135deg); }
    .rd-fold > summary small { margin-left: auto; font-size: 13px; font-weight: 500; color: #5F6B66; }
    .rd-fold-body { padding: 0 18px 18px; }
    .rd-fold .ui-card, .rd-fold .completion-card, .rd-fold section { margin: 0; border: 0; box-shadow: none; padding: 0; }
    .rd-fold-body > section, .rd-fold-body > .ui-card { padding: 0 !important; }
    .rd-fold-body .ui-card-header { display: none; }

    .coordination-form label, .referral-release label { font-size: 14px; font-weight: 600; color: #1F2937; }
    .coordination-form textarea, .coordination-form select, .referral-release textarea { width:100%; border:1px solid #d1d5db; border-radius:10px; padding:10px 12px; font:inherit; margin:6px 0 12px; }
    .coordination-form textarea, .referral-release textarea { min-height:76px; }
    /* Identity release permissions */
    .ir-recipient { display: flex; align-items: center; gap: 12px; margin: 0 0 14px; padding: 12px 14px; border-radius: 12px; background: #F6F9F7; }
    .ir-recipient p { margin: 0; font-size: 14px; line-height: 1.5; color: #374151; }
    .ir-avatar { flex: none; display: grid; place-items: center; width: 36px; height: 36px; border-radius: 50%; background: #DCF3E5; color: #0E5B37; font-size: 13px; font-weight: 700; }
    .ir-locked, .ir-done { display: flex; align-items: flex-start; gap: 10px; margin: 0 0 14px; padding: 12px 14px; border-radius: 12px; font-size: 14px; line-height: 1.5; }
    .ir-locked { background: #FFF7E6; border: 1px solid #F5D9A8; color: #7A4A00; }
    .ir-done { background: #EAF8F0; border: 1px solid #CFE9DA; color: #0E5B37; }
    .ir-locked .compass-icon, .ir-done .compass-icon { flex: none; width: 18px; height: 18px; margin-top: 2px; }
    .ir-step { margin: 0 0 16px; padding: 0; border: 0; min-width: 0; }
    .ir-step > legend, .ir-legend { display: flex; align-items: center; gap: 8px; margin: 0 0 10px; padding: 0; font-size: 15px; font-weight: 700; color: #163B2D; }
    .ir-num { display: grid; place-items: center; flex: none; width: 24px; height: 24px; border-radius: 50%; background: #087341; color: #fff; font-size: 12px; font-weight: 700; }
    .ir-step:disabled .ir-num, .ir-step:has(textarea:disabled) .ir-num, .referral-release:has(.ir-locked) .ir-final .ir-num { background: #9CA3AF; }
    .ir-presets { display: flex; flex-wrap: wrap; gap: 6px; margin: 0 0 12px; }
    .ir-preset, .ir-suggest { min-height: 36px; padding: 6px 12px; border: 1px solid #CFE3D6; border-radius: 999px; background: #fff; color: #087341; font: inherit; font-size: 13px; font-weight: 600; cursor: pointer; }
    .ir-preset:hover, .ir-suggest:hover { background: #F0F8F3; }
    .ir-preset:disabled, .ir-suggest:disabled { color: #9CA3AF; border-color: #E5E7EB; cursor: not-allowed; background: #fff; }
    .ir-groups { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 10px; }
    .ir-group { margin: 0; padding: 10px 12px 12px; border: 1px solid #E1EAE4; border-radius: 12px; min-width: 0; }
    .ir-group legend { padding: 0 4px; font-size: 13px; font-weight: 700; color: #4A5D53; }
    .ir-field { display: flex; align-items: center; gap: 10px; min-height: 40px; padding: 6px 10px; margin-top: 4px; border: 1px solid transparent; border-radius: 9px; font-size: 14px; font-weight: 500; color: #1F2937; cursor: pointer; }
    .ir-field:hover { background: #F6F9F7; }
    .ir-field input { width: 18px; height: 18px; flex: none; accent-color: #087341; color: #087341; border-radius: 4px; }
    .ir-field:has(input:checked) { background: #EDF9F1; border-color: #9DD9B6; }
    .ir-step:disabled .ir-field { cursor: not-allowed; color: #6B7280; }
    .ir-summary { margin: 10px 0 0; font-size: 13px; font-weight: 600; color: #0E5B37; }
    .ir-summary.is-empty { color: #B45309; }
    .referral-release textarea { width: 100%; min-height: 84px; margin: 0; padding: 10px 12px; border: 1px solid #d1d5db; border-radius: 10px; font: inherit; }
    .referral-release textarea:disabled { background: #F9FAFB; cursor: not-allowed; }
    .ir-reason-row { display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: 8px; margin-top: 8px; }
    .ir-count { font-size: 12px; color: #6B7280; }
    .ir-count.is-ok { color: #087341; font-weight: 600; }
    .ir-final { padding-top: 14px; border-top: 1px solid #EDF2EF; margin-bottom: 0; }
    .ir-final .rd-note { margin: 0 0 12px; }
    .referral-release button[type="submit"]:disabled { opacity: .5; cursor: not-allowed; }
    .referral-detail-page :is(input,select,textarea,button,summary,a):focus-visible { outline:2px solid #049b50; outline-offset:3px; }

    @media (max-width: 1100px) {
        .rd-layout { grid-template-columns: minmax(0, 1fr); }
        .rd-side { position: static; display: grid; grid-template-columns: repeat(auto-fit, minmax(240px, 1fr)); }
    }
    /* Narrow content (phones, tablets with the menu open): the tracker becomes a compact vertical list. */
    @media (max-width: 900px) {
        .rd-steps { grid-template-columns: minmax(0, 1fr); gap: 0; padding: 10px 14px; }
        .rd-step { flex-direction: row; align-items: center; gap: 12px; padding: 4px 0; text-align: left; }
        .rd-step::before { top: -50%; left: 13px; right: auto; width: 3px; height: 100%; }
        .rd-step-dot { flex: none; width: 26px; height: 26px; font-size: 12px; }
        .rd-step-dot svg { width: 14px; height: 14px; }
        .rd-step.is-current .rd-step-dot { box-shadow: 0 0 0 3px #DCF3E5; }
        .rd-step-state { margin-left: auto; }
    }
    @media (max-width: 768px) {
        .ir-groups { grid-template-columns: minmax(0, 1fr); }
        .rd-next-actions > * { flex: 1 1 100%; justify-content: center; }
        .rd-panel dl > div { grid-template-columns: 104px minmax(0, 1fr); }
    }
</style>
@endpush

@section('content')
@include('partials.sensitive-guard', ['page' => 'Referral details', 'target' => $referral])
@php
    $identityReady = app(\App\Services\IdentityVaultService::class)->hasCurrentSubmission($referral);
    $priorityTone = ['low' => 'neutral', 'moderate' => 'amber', 'high' => 'red', 'emergency' => 'red'];
    $statusLabel = ucwords(str_replace('_', ' ', $referral->status));
    $statusTone = in_array($referral->status, ['completed'], true) ? 'green' : (in_array($referral->status, ['declined', 'closed'], true) ? 'neutral' : 'amber');
    $seekerAlias = $referral->session->seeker->generated_alias ?? 'Anonymous';
    $helperName = trim(($referral->helper->first_name ?? '').' '.($referral->helper->last_name ?? '')) ?: 'Not recorded';
    $stopped = in_array($referral->status, ['declined', 'closed'], true);
    $professionalPending = in_array($referral->status, ['pending_professional', 'no_professional_available'], true);
    // Each step is done only when it really is; the current step is the first one not done.
    $stepsDone = [
        true,
        (bool) $referral->approved_at,
        (bool) $referral->help_seeker_consent,
        $identityReady || (bool) $referral->identity_disclosed,
        $referral->professional_id && ! $professionalPending,
        $referral->status === 'completed',
    ];
    $stage = collect($stepsDone)->search(fn ($done) => ! $done);
    $stage = $stage === false ? count($stepsDone) : $stage;
    $stepLabels = ['Helper recommends', 'Adviser review', 'Seeker consent', 'Contact details', 'Professional', 'Completed'];
    $canReview = in_array($referral->status, [\App\Models\Referral::STATUS_PENDING_ADVISER, \App\Models\Referral::STATUS_CONSENT_REQUESTED], true)
        && ! $referral->reviewed_at && ! $referral->approved_at && ! $referral->professional_id
        && ! ($referral->clarification_requested_at && ! $referral->clarification_received_at);
    $isResponsibleAdviser = (int) $referral->adviser_id === (int) auth()->user()->adviser->id;
@endphp
<div class="referral-detail-page">
    <x-ui.page-header :title="'Referral for '.$seekerAlias"
        :description="'Referred '.$referral->created_at->timezone('Asia/Manila')->format('M d, Y').($helperName !== 'Not recorded' ? ' by '.$helperName : '')"
        :back-href="route('adviser.referrals')" back-label="Back to Referral Queue">
        <x-slot:actions>
            <x-ui.badge :tone="$priorityTone[$referral->priority_level] ?? 'neutral'">{{ ucfirst($referral->priority_level) }} priority</x-ui.badge>
            <x-ui.badge :tone="$statusTone">{{ $statusLabel }}</x-ui.badge>
        </x-slot:actions>
    </x-ui.page-header>

    @if(session('success'))
        <div class="rd-flash rd-flash--ok">{{ session('success') }}</div>
    @endif
    @if($errors->any())<div class="rd-flash rd-flash--err" role="alert">@foreach($errors->all() as $error)<p>{{ $error }}</p>@endforeach</div>@endif
    @if(session('error'))
        <div class="rd-flash rd-flash--err">{{ session('error') }}</div>
    @endif

    <ol class="rd-steps" aria-label="Referral progress" data-referral-progress>
        @foreach($stepLabels as $i => $label)
            @php($state = $stepsDone[$i] ? 'done' : ($stopped ? 'stopped' : ($i === $stage ? 'current' : 'upcoming')))
            <li class="rd-step is-{{ $state }}" @if($state === 'current') aria-current="step" @endif>
                <span class="rd-step-dot" aria-hidden="true">@if($state === 'done')<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3" stroke-linecap="round" stroke-linejoin="round"><path d="M5 12.5l4.5 4.5L19 7.5"/></svg>@else{{ $i + 1 }}@endif</span>
                <span class="rd-step-label">{{ $label }}</span>
                <span class="rd-step-state">{{ $state === 'current' && $i === 5 ? 'In progress' : ['done' => 'Done', 'current' => 'Now', 'upcoming' => 'Next', 'stopped' => 'Stopped'][$state] }}</span>
            </li>
        @endforeach
    </ol>

    <div class="rd-layout">
        <div class="rd-main">
            @include('adviser.partials.referral-next-step', ['canReview' => $canReview, 'isResponsibleAdviser' => $isResponsibleAdviser])
            @include('adviser.partials.completion-review')

            @if ($referral->session?->risk_level === 'emergency')
                <form class="form-maximized ui-card" method="POST" action="{{ route('identity.emergency-review', $referral->session) }}">
                    @csrf
                    <label>Emergency identity access review
                        <textarea name="notes" required minlength="20" maxlength="1000" class="block w-full" placeholder="Record your review of the emergency responder's access."></textarea>
                    </label>
                    <button class="btn-primary" type="submit">Record access review</button>
                </form>
            @endif

            @if($referral->approved_at && ! $referral->professional_id && $referral->plannedProfessional && ! in_array($referral->status, ['completed', 'closed', 'declined'], true))
                <x-ui.card title="Professional chosen">
                    <p class="rd-note">{{ $referral->plannedProfessional->full_name }} will receive this referral, with the Seeker's contact details, as soon as the Seeker agrees and shares them. No further step is needed from you. To choose someone else, use the form below once the Seeker has shared their details.</p>
                </x-ui.card>
            @endif
            @if($referral->approved_at && $referral->help_seeker_consent && $professionalPending)
                @php($assignmentCandidates = $professionals->where('id', '!=', $referral->professional_id))
                <x-ui.card id="professionalAssignment" :title="$referral->professional_id ? 'Change Professional' : 'Assign a professional'">
                    @if($referral->professional_id)<p class="rd-note">Currently assigned: {{ $referral->professional?->full_name }}. Record a reason to transfer the pending assignment. Identity release must be authorized for the new recipient.</p>@endif
                    <p class="rd-note">After the Seeker saves their identity details, assign an available professional here. The referral appears in their review queue only after assignment. Identity release is a separate authorized action.</p>
                    <form method="POST" action="{{ route('adviser.referral.assign', $referral->case_reference) }}" class="coordination-form" data-confirm="Assign and notify Professional?" data-confirm-message="The selected Professional will receive this referral for review. Personal details remain subject to separate identity release." data-confirm-text="Assign and notify">@csrf
                        <label for="professional">Professional</label><select name="professional_id" id="professional" required class="w-full rounded-lg border-gray-300"><option value="">Choose a professional</option>@foreach($assignmentCandidates as $professional)<option value="{{ $professional->id }}" @selected((string)old('professional_id', $assignmentCandidates->count() === 1 ? $professional->id : '') === (string)$professional->id)>{{ $professional->full_name }}</option>@endforeach</select>
                        <label for="assignmentReason">Assignment reason</label><textarea name="reason" id="assignmentReason" required maxlength="1000" class="w-full rounded-lg border-gray-300">{{ old('reason') }}</textarea>
                        <button class="btn btn-primary" @disabled($assignmentCandidates->isEmpty() || ! $identityReady)>{{ $referral->professional_id ? 'Change and notify Professional' : 'Assign and notify Professional' }}</button>
                        @if($assignmentCandidates->isEmpty())<p class="rd-note rd-note--tight">No other active, available Professional can receive this assignment. The current assignment remains unchanged.</p>@endif
                    </form>
                </x-ui.card>
            @endif

            @if ($referral->approved_at && $referral->help_seeker_consent && $referral->professional_id && !in_array($referral->status, ['completed', 'closed', 'declined']) && $isResponsibleAdviser)
                @php($releaseIsNow = $identityReady && ! $referral->identity_disclosed)
                @include('adviser.partials.identity-release')
            @endif

            <x-ui.card title="Why this referral">
                <div class="rd-block">
                    <h3>Reason for Referral</h3>
                    <p class="rd-box">{{ $referral->referral_reason }}</p>
                </div>

                <div class="rd-block">
                    <h3>Session Notes</h3>
                    <div class="rd-box">
                        <p style="margin:0">{{ $sessionReport->session_summary ?? 'No session summary available.' }}</p>
                        @if($sessionReport && $sessionReport->personal_reflection)
                            <p class="rd-note rd-note--tight"><strong>Reflection:</strong> {{ $sessionReport->personal_reflection }}</p>
                        @endif
                    </div>
                </div>

                @if($referral->clarification_requested_at && !$referral->clarification_received_at && in_array($referral->status,[\App\Models\Referral::STATUS_PENDING_ADVISER,\App\Models\Referral::STATUS_CONSENT_REQUESTED]))
                    <div class="rd-flash rd-flash--err"> This referral was returned to the Helper for revision. Approval is blocked until the Helper responds with the requested clarification.</div>
                @endif

                @if($referral->clarification_requested_at)
                    <section class="rd-block" aria-label="Referral clarification">
                        <h3>{{ $referral->clarification_received_at ? 'Clarification received' : 'Awaiting Helper clarification' }}</h3>
                        <div class="rd-box"><p style="margin:0">{{ $referral->clarification_question }}</p>@if($referral->clarification_response)<p class="rd-note rd-note--tight">{{ $referral->clarification_response }}</p>@endif</div>
                    </section>
                @endif

                @if($referral->approved_at && $referral->session?->screeningResponses()->exists())
                    @php($intake=$referral->session->screeningResponses()->oldest('id')->first())
                    @php($safetyAnswer=$intake->responses['suicidal_thoughts']??'Not recorded')
                    @php($safetyText = match (true) { $safetyAnswer === true, $safetyAnswer === 1, $safetyAnswer === '1', $safetyAnswer === 'yes' => 'Yes', $safetyAnswer === false, $safetyAnswer === 0, $safetyAnswer === '0', $safetyAnswer === 'no' => 'No', default => ucwords(str_replace('_',' ',(string)$safetyAnswer)) })
                    <div class="rd-block">
                        <h3>Pre-session screening summary</h3>
                        <dl class="rd-screen">
                            <div><dt>Concern</dt><dd>{{ $referral->session->concern_label??'Not recorded' }}</dd></div>
                            <div><dt>Safety answer</dt><dd>{{ $safetyText }}</dd></div>
                            <div><dt>Description</dt><dd>{{ $intake->responses['description']??'Not provided' }}</dd></div>
                        </dl>
                        <p class="rd-note rd-note--tight">Recorded {{ $intake->created_at?->timezone('Asia/Manila')->format('M d, Y g:i A') }}. Original responses are retained.</p>
                    </div>
                @endif

                @if($referral->recommendation_form)
                    <details class="rd-fold" style="margin-top:4px"><summary>Full recommendation <small>From the Helper</small></summary><div class="rd-fold-body">@include('partials.referral-recommendation')</div></details>
                @endif
            </x-ui.card>

            @if(in_array($referral->status, \App\Models\Referral::ACTIVE_STATUSES, true))
                @php($pendingTransfer = \Illuminate\Support\Facades\DB::table('referral_professional_transfers')->where('referral_id', $referral->id)->where('status', 'pending')->first())
                <details class="rd-fold" id="professionalTransfer" @if($pendingTransfer) open @endif>
                    <summary>Transfer Professional responsibility <small>{{ $pendingTransfer ? 'Transfer pending' : 'Only if needed' }}</small></summary>
                    <div class="rd-fold-body">
                    @if($pendingTransfer)<p class="rd-note">Transfer #{{ $pendingTransfer->id }} is awaiting receiving Professional acceptance. The current Professional remains responsible.</p><form method="POST" action="{{ route('adviser.referral.transfer.cancel', $referral) }}">@csrf<button class="btn" type="submit">Cancel pending transfer</button></form>
                    @elseif($referral->hasPendingCompletion())<p class="rd-note">Review the Professional completion report before requesting a transfer.</p>
                    @else
                    @php($transferCandidates = $professionals->where('id', '!=', $referral->professional_id))
                    @if($transferCandidates->isEmpty())<p class="rd-note">No other active, available Professional can receive a transfer.</p>@endif
                    <form class="coordination-form" method="POST" action="{{ route('adviser.referral.transfer', $referral) }}">@csrf
                        <label for="transferProfessional">Receiving Professional</label><select id="transferProfessional" name="professional_id" required><option value="">Choose a different Professional</option>@foreach($transferCandidates as $professional)<option value="{{ $professional->id }}">{{ $professional->full_name }}</option>@endforeach</select>
                        <label for="transferReason">Transfer reason</label><textarea id="transferReason" name="reason" required minlength="10" maxlength="1000"></textarea>
                        <button class="btn-primary" type="submit" @disabled($transferCandidates->isEmpty())>Request Professional transfer</button>
                    </form>@endif
                    </div>
                </details>
            @endif

            @include('partials.referral-appointments')
            <x-supervision-history :record="$referral" />
        </div>

        <aside class="rd-side" aria-label="Referral facts">
            <section class="rd-panel" aria-labelledby="rdPeople">
                <h2 id="rdPeople">People</h2>
                <dl>
                    <div><dt>Seeker</dt><dd>{{ $seekerAlias }}</dd></div>
                    <div><dt>Helper</dt><dd>{{ $helperName }}</dd></div>
                    <div><dt>Professional</dt><dd class="{{ $referral->professional ? '' : 'is-waiting' }}">{{ $referral->professional?->full_name ?? 'Not yet assigned' }}</dd></div>
                    <div><dt>Adviser</dt><dd>{{ $referral->adviser?->full_name ?? 'Awaiting assignment' }}</dd></div>
                </dl>
            </section>
            <section class="rd-panel" aria-labelledby="rdConsent">
                <h2 id="rdConsent">Consent and contact details</h2>
                <dl>
                    <div><dt>Referral consent</dt><dd class="{{ $referral->help_seeker_consent ? 'is-ok' : 'is-waiting' }}">{{ $referral->help_seeker_consent ? 'Granted' : 'Not Granted' }}</dd></div>
                    <div><dt>Contact details</dt><dd class="{{ $identityReady ? 'is-ok' : 'is-waiting' }}">{{ $identityReady ? 'Current submission available' : 'Awaiting current Seeker submission' }}</dd></div>
                    <div><dt>Identity released</dt><dd>{{ $referral->identity_disclosed ? 'Yes' : 'No' }}</dd></div>
                </dl>
                @if(! $identityReady && $referral->approved_at && $referral->help_seeker_consent)
                    <p role="status" class="rd-note">The Seeker must open Referral decisions and submit identity disclosure. Release stays unavailable until current details are saved.</p>
                @endif
                @if($referral->professional)
                    <p class="rd-note">Active cases retain their assignment; identity release authorizes access to selected contact details.</p>
                @endif
            </section>
            <section class="rd-panel" aria-labelledby="rdRecord">
                <h2 id="rdRecord">Record</h2>
                <dl>
                    <div><dt>Case reference</dt><dd>{{ $referral->case_label }}</dd></div>
                    <div><dt>Referred</dt><dd>{{ $referral->created_at->timezone('Asia/Manila')->format('M d, Y') }}</dd></div>
                    @if($referral->approved_at)<div><dt>Approved</dt><dd>{{ $referral->approved_at->timezone('Asia/Manila')->format('M d, Y') }}</dd></div>@endif
                </dl>
                <a href="{{ route('adviser.session.show', $referral->session_id) }}" class="btn-outline"><x-ui-icon name="eye" class="mr-2" /> View Session</a>
            </section>
        </aside>
    </div>

    <!-- Approve Modal -->
    <dialog class="workflow-dialog adviser-review-dialog" id="approveModal" aria-label="Approve referral">
        <div class="modal-box av-referral-dialog">
            <div class="flex items-center gap-3 mb-4">

                <h3 class="text-xl font-bold text-gray-800">Approve Referral</h3>
            </div>
            <p class="text-gray-500 text-sm mb-4">Choose the Professional and add a short note. The Seeker then sees the Helper's reason and decides; if they agree and share contact details, the referral goes to this Professional automatically.</p>

            <form class="form-maximized" id="approveForm" method="POST" action="{{ route('adviser.referral.approve', $referral->case_reference) }}"><div class="workflow-dialog__body">
                @csrf<input type="hidden" name="_workflow_action" value="approveModal">
                @error('review_notes')<p role="alert">{{ $message }}</p>@enderror
                <div class="mb-4">
                    <label class="block text-sm font-medium text-gray-700 mb-2" for="plannedProfessional">Professional who will see the Seeker</label>
                    <select id="plannedProfessional" name="planned_professional_id" class="w-full p-3 border border-gray-300 rounded-xl" aria-describedby="plannedProfessionalHelp">
                        @if($professionals->isNotEmpty())<option value="">Choose later</option>@else<option value="">No Professional is available now; choose later</option>@endif
                        @foreach($professionals as $professional)<option value="{{ $professional->id }}" @selected((string) old('planned_professional_id') === (string) $professional->id)>{{ $professional->full_name }}{{ $professional->specialization ? ' · '.$professional->specialization : '' }}</option>@endforeach
                    </select>
                    <small id="plannedProfessionalHelp" class="text-xs text-gray-500">Nothing is shared with them until the Seeker agrees.</small>
                    @error('planned_professional_id')<p role="alert" class="text-red-700">{{ $message }}</p>@enderror
                </div>
                <div class="mb-4">
                    <label class="block text-sm font-medium text-gray-700 mb-2">Review Notes <span class="text-red-500">*</span></label>
                    <textarea name="review_notes" class="w-full p-3 border border-gray-300 rounded-xl focus:border-green-500 focus:ring-2 focus:ring-green-200 outline-none" rows="4" placeholder="Summarize your assessment of this referral..." required maxlength="1000">{{ old('review_notes') }}</textarea>
                </div>
                </div><div class="workflow-dialog__footer av-referral-actions">
                    <button type="button" class="btn-outline flex-1" onclick="closeApproveModal()">Cancel</button>
                    <button type="submit" class="btn-primary flex-1">Approve Referral</button>
                </div>
            </form>
        </div>
    </dialog>

    <!-- Request Revision Modal -->
    <dialog class="workflow-dialog adviser-review-dialog" id="reviseModal" aria-label="Request referral revision">
        <div class="modal-box av-referral-dialog">
            <div class="flex items-center gap-3 mb-4">

                <h3 class="text-xl font-bold text-gray-800">Request Revision</h3>
            </div>
            <p class="text-gray-500 text-sm mb-4">Return this referral to the Helper with comments. The Helper can revise the recommendation, and approval stays blocked until they respond.</p>

            <form class="form-maximized" id="reviseForm" method="POST" action="{{ route('adviser.referral.request-info', $referral->case_reference) }}"><div class="workflow-dialog__body">
                @csrf<input type="hidden" name="_workflow_action" value="reviseModal">
                @error('info_request')<p role="alert">{{ $message }}</p>@enderror
                <div class="mb-4">
                    <label class="block text-sm font-medium text-gray-700 mb-2">Comments for the Helper <span class="text-red-500">*</span></label>
                    <textarea name="info_request" class="w-full p-3 border border-gray-300 rounded-xl focus:border-green-500 focus:ring-2 focus:ring-green-200 outline-none" rows="4" placeholder="Explain what to revise or clarify in the recommendation..." required minlength="10" maxlength="2000">{{ old('info_request') }}</textarea>
                </div>
                </div><div class="workflow-dialog__footer av-referral-actions">
                    <button type="button" class="btn-outline flex-1" onclick="closeReviseModal()">Cancel</button>
                    <button type="submit" class="btn-primary flex-1" style="background:#f59e0b;">Request Revision</button>
                </div>
            </form>
        </div>
    </dialog>

    <!-- Reject Modal -->
    <dialog class="workflow-dialog adviser-review-dialog" id="rejectModal" aria-label="Reject referral">
        <div class="modal-box av-referral-dialog">
            <div class="flex items-center gap-3 mb-4">

                <h3 class="text-xl font-bold text-gray-800">Reject Referral</h3>
            </div>
            <p class="text-gray-500 text-sm mb-4">Record why this recommendation will not proceed. This does not resolve a linked emergency.</p>

            <form class="form-maximized" id="rejectForm" method="POST" action="{{ route('adviser.referral.decline', $referral->case_reference) }}"><div class="workflow-dialog__body">
                @csrf<input type="hidden" name="_workflow_action" value="rejectModal">
                @error('rejection_reason')<p role="alert">{{ $message }}</p>@enderror
                <div class="mb-4">
                    <label class="block text-sm font-medium text-gray-700 mb-2">Rejection reason <span class="text-red-500">*</span></label>
                    <textarea name="rejection_reason" class="w-full p-3 border border-gray-300 rounded-xl focus:border-green-500 focus:ring-2 focus:ring-green-200 outline-none" rows="4" placeholder="Explain why this referral is being rejected..." required>{{ old('rejection_reason') }}</textarea>
                </div>
                </div><div class="workflow-dialog__footer av-referral-actions">
                    <button type="button" class="btn-outline flex-1" onclick="closeRejectModal()">Cancel</button>
                    <button type="submit" class="btn-danger flex-1">Reject Referral</button>
                </div>
            </form>
        </div>
    </dialog>


    <script>
        function openApproveModal() {
            window.CompassDialogs.open(document.getElementById('approveModal'), document.activeElement);
        }

        function closeApproveModal() {
            window.CompassDialogs.close(document.getElementById('approveModal'));
        }

        function openRejectModal(id) {
            window.CompassDialogs.open(document.getElementById('rejectModal'), document.activeElement);
        }

        function closeRejectModal() {
            window.CompassDialogs.close(document.getElementById('rejectModal'));
        }

        function openReviseModal() {
            window.CompassDialogs.open(document.getElementById('reviseModal'), document.activeElement);
        }

        function closeReviseModal() {
            window.CompassDialogs.close(document.getElementById('reviseModal'));
        }

        document.getElementById('rejectModal')?.addEventListener('click', function(e) {
            if (e.target === this) {
                window.CompassDialogs.close(this);
            }
        });
        @if($errors->any() && in_array(old('_workflow_action'), ['approveModal','reviseModal','rejectModal']))
        document.addEventListener('DOMContentLoaded', () => window.CompassDialogs.open(document.getElementById(@json(old('_workflow_action')))));
        @endif
    </script>

</div>
@endsection
