@extends('layouts.app')

@section('title', 'COMPASS – Helper Attendance')

@section('content')
@php
    $isModerator = auth()->user()->role === 'moderator';
    $prefix = $isModerator ? 'moderator' : 'adviser';
@endphp
<x-ui.page-header title="Helper Attendance" :description="'Time in, time out and remarks for each duty, in Philippine Time. Late means more than '.\App\Models\HelperAttendance::LATE_AFTER_MINUTES.' minutes after the duty starts. Only hours a Moderator verified count in reports.'.($isModerator ? '' : ' Moderators verify each duty; this page is read-only for Advisers.')">
    <x-slot:actions><a class="btn-secondary" href="{{ request()->fullUrlWithQuery(['export' => 'csv']) }}"><x-ui-icon name="download" /> Export CSV</a></x-slot:actions>
</x-ui.page-header>

@if(session('success'))<div class="ui-flash ui-flash-success" role="status">{{ session('success') }}</div>@endif
@if($errors->any())<div class="ui-flash ui-flash-error" role="alert">@foreach($errors->all() as $error)<p>{{ $error }}</p>@endforeach</div>@endif

<form method="GET" class="at-filter">
    <label>From<input type="date" name="from" value="{{ $from }}"></label>
    <label>To<input type="date" name="to" value="{{ $to }}"></label>
    <label>Helper<select name="helper_id"><option value="">All Helpers</option>@foreach($helpers as $helper)<option value="{{ $helper->id }}" @selected((string) request('helper_id') === (string) $helper->id)>{{ $helper->full_name }}</option>@endforeach</select></label>
    @if($isModerator)<label>Show<select name="helpers"><option value="">All Helpers</option><option value="mine" @selected(request('helpers') === 'mine')>Paired with me</option></select></label>@endif
    <button type="submit" class="btn-secondary">Show</button>
</form>

<x-ui.card title="Totals for these dates">
    @if($totals->isEmpty())
        <p class="at-muted">No attendance in these dates.</p>
    @else
        <div class="at-table"><table>
            <thead><tr><th>Helper</th><th>Verified hours</th><th>Late</th><th>Absent</th><th>Left early</th><th>Waiting for verification</th></tr></thead>
            <tbody>@foreach($totals as $helperId => $total)<tr>
                <td>{{ $helpers->firstWhere('id', $helperId)?->full_name }}</td><td>{{ number_format($total['verified_hours'], 2) }} h</td>
                <td>{{ $total['late'] }}</td><td>{{ $total['absent'] }}</td><td>{{ $total['left_early'] }}</td><td>{{ $total['unverified'] }}</td>
            </tr>@endforeach</tbody>
        </table></div>
    @endif
</x-ui.card>

<x-ui.card title="Duties">
    <div class="at-table"><table>
        <thead><tr><th>Helper</th><th>Duty</th><th>Time in</th><th>Time out</th><th>Remarks</th><th>Recorded</th><th>Verified</th></tr></thead>
        <tbody>
        @forelse($records as $row)
            <tr>
                <td><strong>{{ $row->helper?->full_name }}</strong></td>
                <td>{{ $row->schedule?->date?->format('M j, Y') }}<small>{{ $row->schedule?->shift_label }}</small></td>
                <td>{{ $row->time_in?->copy()->timezone('Asia/Manila')->format('g:i A') ?? '—' }}</td>
                <td>{{ $row->time_out?->copy()->timezone('Asia/Manila')->format('g:i A') ?? ($row->isOpen() ? 'On duty' : '—') }}</td>
                <td>@foreach($row->remarks() as $remark)<x-ui.badge :tone="str_starts_with($remark, 'On time') ? 'green' : ($remark === 'Absent' ? 'red' : 'amber')">{{ $remark }}</x-ui.badge> @endforeach</td>
                <td>{{ \App\Models\HelperAttendance::hoursLabel($row->workedMinutes()) }}</td>
                <td>
                    @if($row->verified_at)
                        {{ \App\Models\HelperAttendance::hoursLabel($row->verified_minutes) }}<small>by {{ $row->verifier?->moderator?->full_name ?? 'a Moderator' }}@if($row->verification_note) · {{ $row->verification_note }}@endif</small>
                    @elseif($isModerator && $row->isClosed())
                        <form method="POST" action="{{ route('moderator.attendance.verify', $row->id) }}" class="at-verify">
                            @csrf
                            <label>Minutes<input type="number" name="verified_minutes" min="0" max="1440" value="{{ $row->workedMinutes() }}" aria-label="Verified minutes for {{ $row->helper?->full_name }}"></label>
                            <label>Note <small>(needed if you change the minutes)</small><input name="verification_note" maxlength="300"></label>
                            <button type="submit" class="btn-primary">Verify</button>
                        </form>
                    @else
                        <span class="at-muted">{{ $row->isClosed() ? 'Not verified yet' : 'After time out' }}</span>
                    @endif
                </td>
            </tr>
        @empty
            <tr><td colspan="7">No duties in these dates.</td></tr>
        @endforelse
        </tbody>
    </table></div>
    {{ $records->links() }}
</x-ui.card>
<style>
.at-filter{display:flex;flex-wrap:wrap;gap:10px 14px;align-items:end;margin:0 0 16px}.at-filter label,.at-verify label{display:grid;gap:4px;font-weight:600;font-size:15px}
.at-filter :is(input,select),.at-verify input{font:inherit;font-weight:400;min-height:44px;padding:8px 10px;border:1px solid #cbd5e1;border-radius:10px}
.at-table{overflow-x:auto}.at-table table{width:100%;border-collapse:collapse;font-size:15px}.at-table th,.at-table td{padding:10px;border-bottom:1px solid #e5e7eb;text-align:left;vertical-align:top}
.at-table small{display:block;color:#64748b}.at-muted{color:#64748b}.at-verify{display:grid;gap:6px;min-width:200px}.at-verify input[type=number]{max-width:110px}
</style>
@endsection
