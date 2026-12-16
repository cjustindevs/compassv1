@extends('layouts.helper')
@section('title','Dashboard')
{{-- Page titles match the menu item (Dashboard) on every role; the greeting moves to the line below. --}}
@section('heading','Dashboard')
@section('subheading','Good '.(now('Asia/Manila')->hour < 12 ? 'morning' : (now('Asia/Manila')->hour < 18 ? 'afternoon' : 'evening')).', '.(($helper ?? null)?->first_name ?? 'Helper').'. Here is what is happening with your sessions today.')
@section('header-actions')<x-analytics-period :action="route('helper.dashboard')" :dates="$analyticsDates" />@endsection
@section('content')
<div class="hf-page">
@if(isset($helperProfileMissing) && $helperProfileMissing)
<section class="card empty-state">
<h3>Your Helper profile is incomplete</h3>
<p>Contact your Adviser or administrator to finish onboarding.</p>
</section>
@else
{{-- Urgent first: a live session, an emergency, or a reason you cannot take sessions. --}}
@if($activeSessionData)
<section class="card">
<header class="card-header">
<h3>Active Session</h3>
<span class="hf-status">Live</span>
</header>
<p>{{ $activeSessionData['alias'] }} / {{ $activeSessionData['mode'] }} / {{ $activeSessionData['elapsed'] }} elapsed</p>
@if($activeSessionData['elapsed_minutes'] >= \App\Support\ProgramRules::sessionMinutes() - 5)
<p class="hf-muted">{{ $activeSessionData['elapsed_minutes'] >= \App\Support\ProgramRules::sessionMinutes() ? \App\Support\ProgramRules::sessionMinutes().'-minute limit exceeded. End and document this session.' : 'Approaching the '.\App\Support\ProgramRules::sessionMinutes().'-minute session limit.' }}</p>
@endif<a class="btn btn-primary btn-sm" href="{{ route('helper.cases.show',$activeSessionData['id']) }}">Resume session</a>
</section>
@endif
@if(count($emergencyCases))
<section class="card">
<header class="card-header">
<h3>Emergency support</h3>
<span class="hf-status hf-status-danger">Attention required</span>
</header>
<p class="hf-muted">{{ $emergencyCases[0]['alias'] }} / {{ $emergencyCases[0]['incident'] }}</p>
<a href="{{ route('helper.cases.show',$emergencyCases[0]['id']) }}" class="btn btn-secondary btn-sm">Open assigned case</a>
</section>
@endif
@if($helper)
@php
    $helperBlockers = app(\App\Services\HelperEligibilityService::class)->reasons($helper);
    $dutyStartsAt = $helperBlockers !== [] ? app(\App\Services\HelperEligibilityService::class)->readyWhenDutyStarts($helper) : null;
@endphp
@if($dutyStartsAt)
<section class="card hf-blockers hf-ready-soon" role="status">
    <header class="hf-blockers-head">
        <span class="hf-blockers-icon" aria-hidden="true"><x-ui-icon name="check-circle" /></span>
        <div>
            <h3>You're ready</h3>
            <p>You're ready. Sessions can reach you when your duty starts at {{ $dutyStartsAt->format('g:i A') }} PHT.</p>
        </div>
    </header>
</section>
@elseif($helperBlockers !== [])
@php
    // What the Helper can do about each reason themselves (the rest are for their Adviser or Moderator).
    $blockerActions = [
        'A current passed readiness check is required.' => ['Take the readiness check', route('helper.readiness')],
        'You are not on an official duty shift.' => ['See duty calendar', route('helper.calendar')],
        'Availability is not set to Available.' => ['Set availability', route('helper.availability')],
    ];
@endphp
<section class="card hf-blockers" role="status" aria-labelledby="hfBlockersTitle">
    <header class="hf-blockers-head">
        <span class="hf-blockers-icon" aria-hidden="true"><x-ui-icon name="warning" /></span>
        <div>
            <h3 id="hfBlockersTitle">You can't take sessions yet</h3>
            <p>{{ count($helperBlockers) === 1 ? 'One thing needs to change' : count($helperBlockers).' things need to change' }} before new sessions can reach you.</p>
        </div>
    </header>
    <ul class="hf-blockers-list">
        @foreach($helperBlockers as $reason)
            <li><span>{{ $reason }}</span>@if(isset($blockerActions[$reason]))<a class="btn btn-primary btn-sm" href="{{ $blockerActions[$reason][1] }}">{{ $blockerActions[$reason][0] }}</a>@endif</li>
        @endforeach
    </ul>
    <details class="hf-eligibility-note"><summary>See the full checklist</summary><x-eligibility-check :helper="$helper" /></details>
</section>
@endif @endif
@include('helper.partials.duty-summary')
@php
    $m = $performance['metrics']; $n = $performance['samples'];
    $metricValue = fn ($key, $unit = '') => \App\Services\SessionPerformance::number($m[$key], $unit);
    $reportLink = route('helper.reports', $analyticsDates + ['period'=>request('period','monthly')]);
    // QA's three Helper cards. Helpfulness and documentation stay on Helper Reports and in the Workload row below.
    $performanceCards = [
        ['label'=>'Completed sessions','value'=>$m['completed'],'detail'=>null,'link'=>$reportLink,'icon'=>'check-circle'],
        ['label'=>'Competency score','value'=>$m['competency'] === null ? 'N/A' : $metricValue('competency'),'detail'=>null,'samples'=>$n['competency'],'link'=>route('helper.competency'),'icon'=>'star'],
        ['label'=>'Assigned sessions','value'=>$helper->sessions()->whereIn('session_status',['active','helper_assigned'])->count(),'detail'=>'Open now','link'=>route('helper.cases'),'icon'=>'clipboard','attention'=>true],
    ];
@endphp
<x-performance-cards :cards="$performanceCards" />
<p class="hf-muted" style="margin:6px 0 0"><a class="link hf-inline-link" href="{{ route('helper.competency') }}#how-ratings-work">How do ratings work?</a> See where your Seeker and Adviser ratings come from and how they are used.</p>
<section class="card hf-glance" aria-label="Workload">
<div><span class="hf-glance-label">Capacity</span><x-helper-capacity :helper="$helper" /></div>
<div><span class="hf-glance-label">Pending documentation</span><strong>{{ $helper->sessions()->whereNotNull('start_time')->whereNotNull('end_time')->where('end_time','<=',now())->where('documentation_status', '!=', 'submitted')->whereIn('session_status',['completed','evaluated','cancelled','no_show'])->count() }}</strong></div>
<div><span class="hf-glance-label">Upcoming Session</span>@if($upcomingSession)<strong>{{ $upcomingSession->scheduled_start->copy()->timezone('Asia/Manila')->format('M d, g:i A') }} PHT</strong><small>{{ $upcomingSession->reference_number }}</small>@else<strong>None scheduled</strong>@endif</div>
</section>
<style>.hf-glance{display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:12px 24px;margin:14px 0}.hf-glance>div{display:grid;gap:4px;align-content:start;min-width:0}.hf-glance-label{font-size:12px;color:#64748b}.hf-glance strong{font-size:16px;color:#163b2d}.hf-glance small{font-size:12px;color:#64748b}@media(max-width:700px){.hf-glance{grid-template-columns:1fr}}.helper-performance-details{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:12px;margin:14px 0}.helper-performance-details dt{font-size:12px;color:#64748b}.helper-performance-details dd{font-size:14px;margin:4px 0}@media(max-width:560px){.helper-performance-details{grid-template-columns:1fr}}</style>
<link rel="stylesheet" href="{{ asset('css/dashboard-overview.css') }}">

<section class="card" style="margin-bottom:20px">
<header class="card-header">
<h3>Upcoming duties</h3>
<a href="{{ route('helper.calendar') }}" class="link">Duty schedule</a>
</header>
<div class="helper-upcoming-list" data-duty-upcoming>
@forelse($dutySummary['upcoming'] as $duty)<article class="helper-duty-item"><strong>{{ $duty['date'] }}</strong><p>{{ $duty['time'] }}</p>@if($duty['notes'])<small>{{ $duty['notes'] }}</small>@endif</article>
@empty<p class="hf-muted">No upcoming duty scheduled.</p>@endforelse
</div>
</section>
<div class="hf-grid" style="margin-bottom:20px">
    <div>
<section class="card">
<header class="card-header">
<h3>Documentation to complete</h3>
</header>
<ul class="hf-list">
@forelse($documentationTasks as $task)
<li>
<div class="hf-actions" style="justify-content:space-between">
<span>{{ $task->reference_number }} / {{ $task->end_time?->lt(now()->subHours(24)) ? 'Overdue' : 'Pending' }}</span>
<a class="btn btn-secondary btn-sm" href="{{ route('helper.session.notes',$task->id) }}">Open documentation</a>
</div>
</li>
@empty<li class="hf-muted">No session documentation is waiting for you.</li>
@endforelse</ul>
</section>
</div>
    <section class="card">
<header class="card-header">
<h3>Recent Activity</h3>
<a class="link" href="{{ route('helper.notifications') }}">View all</a>
</header>
<ul class="hf-list">
@forelse($recentActivity as $activity)
<li>
<header>
<strong>{{ $activity['message'] }}</strong>
<time>{{ $activity['time'] }}</time>
</header>
<p class="hf-muted">{{ \Illuminate\Support\Str::limit($activity['detail'],160) }}</p>
@if(!empty($activity['link']))
<a class="link" href="{{ $activity['link'] }}">Open update</a>
@endif</li>
@empty<li class="hf-muted">No important updates yet.</li>
@endforelse</ul>
</section>
</div>
<section class="card">
<header class="card-header">
<h3>Assigned Cases</h3>
<a class="link" href="{{ route('helper.cases') }}">View all</a>
</header>
<div class="table-container">
<table>
<thead>
<tr>
<th>Case</th>
<th>Seeker alias</th>
<th>Concern</th>
<th>Status</th>
<th>Action</th>
</tr>
</thead>
<tbody>
@forelse($activeCases as $case)
<tr>
<td>{{ $case['reference'] }}</td>
<td>{{ $case['alias'] }}</td>
<td>{{ $case['notes'] }}</td>
<td>
<span class="hf-status">{{ ucwords(str_replace('_',' ',$case['status'])) }}</span>
</td>
<td>
<a class="btn btn-secondary btn-sm" href="{{ route('helper.cases.show',$case['id']) }}">Open case</a>
</td>
</tr>
@empty<tr>
<td colspan="5">
<div class="empty-state">
<h3>No assigned cases</h3>
<p>You do not need to take action. New assignments will appear here when a case becomes available.</p>
</div>
</td>
</tr>
@endforelse</tbody>
</table>
</div>
</section>
<section class="card">
<header class="card-header">
<h3>Recent Sessions</h3>
<a class="link" href="{{ route('helper.reports') }}">View all</a>
</header>
<div class="table-container">
<table>
<thead>
<tr>
<th>Session</th>
<th>Category</th>
<th>Status</th>
<th>Date (PHT)
</th>
<th>Action</th>
</tr>
</thead>
<tbody>
@forelse($recentSessions as $session)
<tr>
<td>{{ $session->reference_number }}</td>
<td>{{ $session->concern_label ?? 'Unrecorded' }}</td>
<td>
<span class="hf-status hf-status-muted">{{ $session->status_label }}</span>
</td>
<td>{{ ($session->end_time ?? $session->created_date ?? $session->created_at)?->copy()->timezone('Asia/Manila')->format('M d, Y') }}</td>
<td>
<a class="link" href="{{ route('helper.cases.show',$session->id) }}">View session</a>
</td>
</tr>
@empty<tr>
<td colspan="5" class="empty-state">Your recent session history will appear here.</td>
</tr>
@endforelse</tbody>
</table>
</div>
</section>
{{-- Analytics last: growth and case overview for the selected period. --}}
@php
    $growthRows = $performance['evaluations']->filter(fn ($e) => $e->rubric_version === \App\Services\CompetencyRubric::VERSION);
    $growthChart = ['title'=>'Competency growth trend','unit'=>'Scale 1–5','values'=>$growthRows->groupBy(fn ($e) => $e->evaluation_date->timezone('Asia/Manila')->format('M Y'))->map(fn ($group) => round($group->avg('normalized_score'),2))->all(),'definition'=>'Average finalized evaluations per month on the current rubric, rated 1-5. Missing months have no evaluation; no performance is inferred. At least two evaluations are needed for growth.'];
@endphp
@if($growthRows->count() >= 2)<x-dashboard-chart :chart="$growthChart" :smooth="true" />@else<section class="card" style="margin:14px 0"><h3>Competency growth</h3><p class="hf-muted">Insufficient history. At least two evaluations on the current rubric are required.</p></section>@endif
@if(!empty($caseCharts))<x-report-charts :groups="$caseCharts" heading="Case overview" caption="Selected period · Philippine Time" />@endif
@endif
</div>
@endsection
