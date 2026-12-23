@extends('layouts.app')

@section('title', 'COMPASS – Helper Progress')

@section('content')
@php($isModerator = auth()->user()->role === 'moderator')
<x-ui.page-header title="Helper Progress" :description="'Training, duty and evaluation progress for each Helper. Duty hours and attendance cover the last 6 months (since '.\Illuminate\Support\Carbon::parse($semesterStart)->format('M j, Y').'); only hours a Moderator verified count.'" />

@if($isModerator)
<form method="GET" class="at-filter"><label>Show<select name="helpers"><option value="">All Helpers</option><option value="mine" @selected(request('helpers') === 'mine')>Paired with me</option></select></label><button type="submit" class="btn-secondary">Show</button></form>
@endif

<x-ui.card :title="'Helpers ('.$helpers->count().')'">
    <div class="at-table"><table>
        <thead><tr><th>Helper</th><th>Moderator</th><th>Verified training</th><th>Verified duty hours</th><th>Late</th><th>Absent</th><th>Completed sessions</th><th>Competency</th></tr></thead>
        <tbody>
        @forelse($helpers as $helper)
            @php($att = $attendance->get($helper->id))
            @php($evals = $evaluations->get($helper->id, collect()))
            <tr>
                <td><strong>{{ $helper->full_name }}</strong><small>{{ $helper->user?->is_active ? 'Active' : 'Deactivated' }}</small></td>
                <td>{{ $pairedWith->get($helper->id)?->moderator?->full_name ?? 'Not paired' }}</td>
                <td>{{ number_format((float) ($training->get($helper->id)?->hours ?? 0), 1) }} h<small>{{ (int) ($training->get($helper->id)?->records ?? 0) }} records</small></td>
                <td>{{ number_format($att['verified_hours'] ?? 0, 2) }} h @if(($att['unverified'] ?? 0) > 0)<small>{{ $att['unverified'] }} waiting for verification</small>@endif</td>
                <td>{{ $att['late'] ?? 0 }}</td>
                <td>{{ $att['absent'] ?? 0 }}</td>
                <td>{{ (int) $sessions->get($helper->id, 0) }}</td>
                <td>@if($evals->isEmpty())Not evaluated yet @else Average {{ number_format($evals->avg('overall_score'), 2) }} / 5<small>Latest {{ number_format((float) $evals->last()->overall_score, 2) }} ({{ $evals->count() }} {{ \Illuminate\Support\Str::plural('evaluation', $evals->count()) }})</small>@endif</td>
            </tr>
        @empty
            <tr><td colspan="8">No Helpers yet.</td></tr>
        @endforelse
        </tbody>
    </table></div>
</x-ui.card>
<style>
.at-filter{display:flex;flex-wrap:wrap;gap:10px 14px;align-items:end;margin:0 0 16px}.at-filter label{display:grid;gap:4px;font-weight:600;font-size:15px}.at-filter select{font:inherit;font-weight:400;min-height:44px;padding:8px 10px;border:1px solid #cbd5e1;border-radius:10px}
.at-table{overflow-x:auto}.at-table table{width:100%;border-collapse:collapse;font-size:15px}.at-table th,.at-table td{padding:10px;border-bottom:1px solid #e5e7eb;text-align:left;vertical-align:top}.at-table small{display:block;color:#64748b}
</style>
@endsection
