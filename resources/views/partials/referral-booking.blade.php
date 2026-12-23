{{-- Booking (client, Dec 23): the Seeker asks for one of the Professional's open times; the Professional approves or declines it. --}}
@php
    $booking = app(\App\Services\AppointmentBooking::class);
    $bookingRole = auth()->user()->role;
    $pendingRequest = $booking->pendingFor($referral);
    $lastRequest = $referral->appointmentRequests()->first();
    $bookingOpen = in_array($bookingRole, ['seeker', 'professional'], true) && $booking->canBook($referral);
@endphp
@if($bookingOpen || $pendingRequest)
<div class="referral-ui"><section class="ru-card rb-booking" id="booking-{{ $referral->id }}" aria-labelledby="rb-title-{{ $referral->id }}">
    <h3 id="rb-title-{{ $referral->id }}">{{ $bookingRole === 'seeker' ? 'Ask for a time' : 'Appointment requests' }}</h3>
    @error('starts_at')<p class="ru-error" role="alert">{{ $message }}</p>@enderror
    @error('request')<p class="ru-error" role="alert">{{ $message }}</p>@enderror
    @if($bookingRole === 'seeker')
        @if($pendingRequest)
            <p>You asked for <strong>{{ $booking->when($pendingRequest) }}</strong>. Your Professional will approve it or ask you to choose another time.</p>
            <form method="POST" action="{{ route('seeker.booking.cancel', $pendingRequest->id) }}">@csrf<button type="submit" class="page-button light">Cancel this request</button></form>
        @else
            @if($lastRequest?->status === \App\Models\AppointmentRequest::DECLINED)<p class="ru-muted">Your Professional could not take {{ $booking->when($lastRequest) }}: {{ $lastRequest->decline_reason }}</p>@endif
            @php($slots = $booking->openSlots($referral)->groupBy(fn ($slot) => $slot['starts_at']->format('Y-m-d')))
            @if($slots->isEmpty())
                <p class="ru-muted">Your Professional has no open times in the next {{ \App\Services\AppointmentBooking::DAYS_AHEAD }} days. You can write to them below.</p>
            @else
                <p class="ru-muted">Open one-hour times from your Professional's schedule (PHT). Your Professional approves the time before it is booked.</p>
                <form method="POST" action="{{ route('seeker.booking.request', $referral->id) }}" class="rb-form">
                    @csrf
                    @foreach($slots->take(7) as $day => $daySlots)
                        <fieldset class="rb-day"><legend>{{ \Illuminate\Support\Carbon::parse($day)->format('D, M j') }}</legend>
                            @foreach($daySlots as $slot)<label class="rb-slot"><input type="radio" name="starts_at" value="{{ $slot['starts_at']->format('Y-m-d H:i') }}" required>{{ $slot['starts_at']->format('g:i A') }}</label>@endforeach
                        </fieldset>
                    @endforeach
                    <label class="rb-note">Note for your Professional <span class="ru-muted">(optional)</span><input name="seeker_note" maxlength="300"></label>
                    <button type="submit" class="page-button">Ask for this time</button>
                </form>
            @endif
        @endif
    @else
        @if($pendingRequest)
            <p>The Seeker asked for <strong>{{ $booking->when($pendingRequest) }}</strong>.@if($pendingRequest->seeker_note) Note: “{{ $pendingRequest->seeker_note }}”@endif</p>
            <form method="POST" action="{{ route('professional.booking.approve', $pendingRequest->id) }}" class="ru-grid rb-form">
                @csrf
                <label>Meeting format<select name="meeting_format" required>@foreach(['in_person' => 'In person', 'video' => 'Video call', 'phone' => 'Phone call'] as $value => $label)<option value="{{ $value }}">{{ $label }}</option>@endforeach</select></label>
                <label class="ru-span">Where or how to join<textarea name="meeting_details" required maxlength="2000" placeholder="Meeting place or how to join the call."></textarea></label>
                <div class="ru-span"><button type="submit">Approve this time</button></div>
            </form>
            <form method="POST" action="{{ route('professional.booking.decline', $pendingRequest->id) }}" class="rb-form">
                @csrf
                <label>Why this time does not work<input name="decline_reason" required minlength="5" maxlength="300"></label>
                <button type="submit" class="btn-secondary">Decline and ask for another time</button>
            </form>
        @elseif(! $referral->professional?->weekly_availability)
            <p class="ru-muted">Set your weekly hours in <a href="{{ route('professional.profile') }}">Profile</a> so the Seeker can ask for a time.</p>
        @else
            <p class="ru-muted">No request waiting. The Seeker chooses from your weekly hours ({{ $referral->professional->availabilitySummary() }}).</p>
        @endif
    @endif
</section></div>
<style>.rb-form{display:grid;gap:10px;margin-top:8px}.rb-day{border:0;padding:0;margin:0;display:flex;flex-wrap:wrap;gap:8px;align-items:center}.rb-day legend{font-weight:700;font-size:15px;margin-bottom:4px}.rb-slot{display:inline-flex;gap:6px;align-items:center;padding:8px 12px;min-height:44px;border:1px solid #b9d7c5;border-radius:10px;font-size:15px;cursor:pointer}.rb-slot:has(input:checked){background:#e7f6ed;border-color:#049b50}.rb-note{display:grid;gap:4px;font-size:15px}.rb-note input,.rb-form input[name=decline_reason]{min-height:44px;padding:8px 10px;border:1px solid #cbd5e1;border-radius:10px;font:inherit}</style>
@endif
