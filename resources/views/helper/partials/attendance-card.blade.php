{{-- Helper time in and time out (Dec 23). Late is more than 15 minutes after the duty starts. --}}
@php($attendance = app(\App\Services\HelperAttendanceService::class)->today($helper))
@php($record = $attendance['record'])
<div class="helper-attendance" id="attendance">
    <h3>Attendance</h3>
    @if(session('success') && str_starts_with((string) session('success'), 'Timed '))<p class="helper-attendance__ok" role="status">{{ session('success') }}</p>@endif
    @if(isset($errors) && $errors->has('attendance'))<p class="helper-attendance__err" role="alert">{{ $errors->first('attendance') }}</p>@endif
    @if($record?->isOpen())
        <p>Timed in at <strong>{{ $record->time_in->copy()->timezone('Asia/Manila')->format('g:i A') }} PHT</strong> · {{ implode(', ', $record->remarks()) }}. You are timed out automatically when your duty ends.</p>
        <form method="POST" action="{{ route('helper.attendance.out') }}" data-confirm="Time out now? You cannot time in again for this duty." data-confirm-text="Time out">@csrf<button type="submit" class="btn btn-secondary btn-sm">Time out</button></form>
    @elseif($record)
        <p>{{ $record->absent ? 'This duty is marked Absent.' : 'Timed in '.$record->time_in?->copy()->timezone('Asia/Manila')->format('g:i A').', timed out '.$record->time_out?->copy()->timezone('Asia/Manila')->format('g:i A').' PHT.' }} {{ implode(', ', $record->remarks()) }}{{ $record->verified_at ? ' · Verified' : '' }}</p>
    @elseif($attendance['duty'])
        <p>Duty {{ $attendance['duty']->shift_label }} PHT. Time in when you start. After {{ \App\Models\HelperAttendance::LATE_AFTER_MINUTES }} minutes past the start it counts as Late.</p>
        <form method="POST" action="{{ route('helper.attendance.in') }}">@csrf<button type="submit" class="btn btn-primary btn-sm">Time in</button></form>
    @else
        <p class="hf-muted">You can time in from {{ \App\Models\HelperAttendance::EARLY_TIME_IN_MINUTES }} minutes before a scheduled duty.</p>
    @endif
</div>
<style>.helper-attendance{border:1px solid #dfe8e2;border-radius:10px;padding:12px;margin-top:10px;font-size:15px}.helper-attendance h3{font-size:15px;font-weight:700;margin:0 0 6px}.helper-attendance p{margin:0 0 8px}.helper-attendance__ok{color:#166534}.helper-attendance__err{color:#b91c1c}</style>
