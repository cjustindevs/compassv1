@include('partials.referral-ui-styles')
@if($referral->help_seeker_consent && $referral->approved_at)
@php
    $viewerIsSeeker = auth()->user()->role === 'seeker';
    $formatLabels = ['in_person' => 'In person', 'video' => 'Video call', 'phone' => 'Phone call'];
    // The live appointment first; replaced, cancelled and past ones are kept as history below it.
    [$current, $earlier] = $referral->appointments->partition(fn ($a) => $a->status === 'scheduled' && $a->ends_at->isFuture());
    $statusLabel = fn ($a) => match (true) {
        $a->status === 'scheduled' && $a->ends_at->isFuture() => $a->starts_at->isPast() ? 'Happening now' : 'Upcoming',
        $a->status === 'scheduled' => 'Time has passed',
        $a->status === 'rescheduled' => 'Replaced by a new time',
        default => ucfirst(str_replace('_', ' ', $a->status)),
    };
    $responseLabel = fn ($a) => match ($a->seeker_response) {
        'confirmed' => $viewerIsSeeker ? 'You confirmed this time' : 'Confirmed',
        'reschedule_requested' => $viewerIsSeeker ? 'You asked for another time' : 'Asked for another time',
        default => $viewerIsSeeker ? 'Set for you. Ask for another time if it does not work' : 'No change requested',
    };
    $canRespond = fn ($a) => $viewerIsSeeker && $a->status === 'scheduled' && $a->starts_at->isFuture() && in_array($referral->status, ['accepted', 'in_progress'], true);
@endphp
<div class="referral-ui"><section class="ru-card ru-appointments" aria-labelledby="ru-appointments-title-{{ $referral->id }}">
    <h3 id="ru-appointments-title-{{ $referral->id }}">{{ $viewerIsSeeker ? 'Appointments with your Professional' : 'Professional appointments' }}</h3>
    <p class="ru-muted">Times are in Philippine Time (PHT).</p>
    @forelse($current as $appointment)
        @include('partials.referral-appointment-item', ['appointment' => $appointment, 'isCurrent' => true])
    @empty
        <p class="ru-appointment-empty">{{ $viewerIsSeeker ? 'No appointment yet. Your Professional will set a time and you will get a notification.' : 'No upcoming appointment.' }}</p>
    @endforelse
    @if($earlier->isNotEmpty())
        <details class="ru-appointment-history">
            <summary>Earlier times ({{ $earlier->count() }})</summary>
            @foreach($earlier as $appointment)
                @include('partials.referral-appointment-item', ['appointment' => $appointment, 'isCurrent' => false])
            @endforeach
        </details>
    @endif
    @if(auth()->user()->role === 'professional' && in_array($referral->status,['accepted','in_progress']) && !$referral->hasPendingCompletion())
        <form method="POST" action="{{ route('professional.referral.appointment',$referral) }}" class="ru-grid ru-appointment-form">
            @csrf
            <h4 class="ru-span">{{ $current->isNotEmpty() ? 'Change the appointment' : 'Set an appointment' }}</h4>
            <label>Meeting format<select name="meeting_format" required>@foreach($formatLabels as $value => $label)<option value="{{ $value }}" @selected(old('meeting_format') === $value)>{{ $label }}</option>@endforeach</select></label>
            <span aria-hidden="true"></span>
            <label>Starts (PHT)<input type="datetime-local" name="starts_at" required min="{{ now('Asia/Manila')->format('Y-m-d\TH:i') }}" value="{{ old('starts_at') }}"></label>
            <label>Ends (PHT)<input type="datetime-local" name="ends_at" required min="{{ now('Asia/Manila')->format('Y-m-d\TH:i') }}" value="{{ old('ends_at') }}"></label>
            <label class="ru-span">Where or how to join<textarea name="meeting_details" required maxlength="2000" placeholder="Meeting place or how to join the call. Do not include clinical notes.">{{ old('meeting_details') }}</textarea></label>
            @if($errors->any())<p role="alert" class="ru-error ru-span">{{ $errors->first() }}</p>@endif
            <div class="ru-span ru-form-foot"><button type="submit">Save appointment</button><p class="ru-muted">Saving a new time keeps the previous one in Earlier times.</p></div>
        </form>
    @endif
</section></div>
@endif
