{{-- The emergency case linked to this referral: one resolution, and its timeline from the first report. --}}
@php
    $caseSteps = array_merge([
        ['label' => 'Emergency raised', 'at' => $caseAlert->triggered_at, 'pending' => false],
        ['label' => 'Acknowledged by the coordinator', 'at' => $caseAlert->acknowledged_at, 'pending' => false],
    ], app(\App\Services\CaseResolution::class)->referralSteps($caseAlert));
    $caseOutcome = \App\Services\CaseResolution::outcomeLabel($caseAlert->resolution_outcome);
@endphp
<section class="ui-card case-timeline" id="emergency-context" aria-labelledby="caseTimelineTitle">
    <h2 id="caseTimelineTitle" class="case-timeline__title">Linked emergency case #{{ $caseAlert->id }}</h2>
    <p class="case-timeline__state">
        @if($caseAlert->case_resolved_at) Case resolved{{ $caseOutcome ? ' · '.$caseOutcome : '' }}.
        @elseif($caseAlert->resolved_at) Emergency resolved{{ $caseOutcome ? ' · '.$caseOutcome : '' }}. The case is resolved when this referral finishes.
        @else Emergency open. The responsible Adviser coordinates it; keep working with the Seeker here. @endif
    </p>
    <ol class="case-timeline__list">
        @foreach($caseSteps as $step)
            <li class="{{ $step['at'] ? 'is-done' : ($step['pending'] ? 'is-pending' : '') }}"><span>{{ $step['label'] }}</span><time>@if($step['at']){{ \Illuminate\Support\Carbon::parse($step['at'])->timezone('Asia/Manila')->format('M d, g:i A') }} PHT@elseif($step['pending'])In progress@else Not yet @endif</time></li>
        @endforeach
    </ol>
</section>
@once
<style>
.case-timeline{border-left:4px solid #d6293c;margin-bottom:16px}.case-timeline__title{font-weight:700;font-size:18px;margin:0 0 4px}.case-timeline__state{margin:0 0 10px}
.case-timeline__list{list-style:none;margin:0;padding:0;display:grid;gap:6px}.case-timeline__list li{display:flex;justify-content:space-between;gap:12px;padding:6px 0 6px 14px;border-left:3px solid #d5dbe3;font-size:15px}
.case-timeline__list li.is-done{border-left-color:#087341}.case-timeline__list li.is-pending{border-left-color:#b45309}.case-timeline__list time{color:#475569;white-space:nowrap}
</style>
@endonce
