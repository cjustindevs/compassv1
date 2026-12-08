{{-- One appointment inside partials.referral-appointments (uses its $statusLabel, $responseLabel, $canRespond, $formatLabels). --}}
@php($start = $appointment->starts_at->copy()->timezone('Asia/Manila'))
@php($end = $appointment->ends_at->copy()->timezone('Asia/Manila'))
<article class="ru-entry ru-appointment {{ $isCurrent ? 'is-current' : 'is-earlier' }}" id="appointment-{{ $appointment->id }}">
    <header class="ru-appointment-heading">
        <div>
            <h4>{{ $start->format('l, M j, Y') }}</h4>
            <p>{{ $start->format('g:i A') }} to {{ $end->format('g:i A') }} PHT</p>
        </div>
        <span class="ru-appointment-status">{{ $statusLabel($appointment) }}</span>
    </header>
    <dl class="ru-appointment-facts">
        <div><dt>Meeting format</dt><dd>{{ $formatLabels[$appointment->meeting_format] ?? 'See the details below' }}</dd></div>
        <div><dt>{{ $viewerIsSeeker ? 'Your response' : "Seeker's response" }}</dt><dd>{{ $responseLabel($appointment) }}</dd></div>
    </dl>
    @if(filled($appointment->meeting_details))
        <div class="ru-appointment-instructions"><span>Where or how to join</span><p>{{ $appointment->meeting_details }}</p></div>
    @endif
    @if($canRespond($appointment))
        @if($appointment->seeker_response === 'reschedule_requested')
            <p class="ru-appointment-note" role="status">Your Professional was told you need another time. This time stays until they send a new one.</p>
        @endif
        <form method="POST" action="{{ route('seeker.appointment.respond',$appointment) }}" class="ru-actions">
            @csrf
            @if($appointment->seeker_response !== 'confirmed')
                <button name="decision" value="confirmed">Confirm appointment</button>
            @endif
            @if($appointment->seeker_response !== 'reschedule_requested')
                <button name="decision" value="reschedule_requested" class="ru-button-secondary">Ask for another time</button>
            @endif
        </form>
    @endif
</article>
