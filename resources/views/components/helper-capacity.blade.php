@props(['helper'])
@php($used = $helper->currentAssignedSessionsCount())
<div class="helper-capacity"><strong>{{ $used }}/{{ \App\Support\ProgramRules::sessionsPerDuty() }}</strong> duty sessions
@php($live = $helper->assignmentBlockers()->where(fn ($q) => $q->where('session_status', 'active')->orWhereNotNull('helper_accepted_at'))->count())
@php($waiting = $helper->assignmentBlockers()->where('session_status', 'helper_assigned')->whereNull('helper_accepted_at')->count())
{{-- A request that is only assigned does not use capacity until the Helper accepts it. --}}
<small>{{ $live }}/1 live session</small>
@if($waiting)<small>Requests waiting: {{ $waiting }}</small>@endif
@if($used >= \App\Support\ProgramRules::sessionsPerDuty())<span>At Capacity</span>@endif</div>
@once<style>.helper-capacity{font-size:12px;line-height:1.6;white-space:nowrap}.helper-capacity strong{font-size:14px;font-variant-numeric:tabular-nums}.helper-capacity small{display:block;color:#64748b}.helper-capacity>span{display:inline-block;padding:2px 7px;border-radius:5px;background:#fff2dd;color:#824b0d;font-size:11px;font-weight:600}</style>@endonce
