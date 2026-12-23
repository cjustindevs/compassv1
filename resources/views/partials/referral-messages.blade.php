{{-- Professional and Seeker messages (client, Dec 23). Only those two read them; Advisers see only that messages exist. --}}
@php
    $messaging = app(\App\Services\ReferralMessages::class);
    $messageRole = $messaging->participant($referral, auth()->user());
@endphp
@if($messageRole && ($messaging->open($referral) || $referral->messages()->exists()))
@php
    $thread = $messaging->thread($referral, auth()->user());
    $other = $messageRole === 'seeker' ? $referral->professional?->user : $referral->session?->seeker?->user;
@endphp
<div class="referral-ui"><section class="ru-card rm-messages" id="messages-{{ $referral->id }}" aria-labelledby="rm-title-{{ $referral->id }}">
    <h3 id="rm-title-{{ $referral->id }}">{{ $messageRole === 'seeker' ? 'Messages with your Professional' : 'Messages with the Seeker' }}</h3>
    <p class="ru-muted"><span class="rm-presence">{{ $messageRole === 'seeker' ? 'Your Professional' : 'The Seeker' }}: {{ \App\Services\ReferralMessages::presence($other) }}</span> · Only you and {{ $messageRole === 'seeker' ? 'your Professional' : 'the Seeker' }} can read these messages.@if($messageRole === 'seeker') For an emergency, call 911 or a hotline.@endif</p>
    <ol class="rm-list">
        @forelse($thread as $message)
            <li class="{{ $message->sender_role === $messageRole ? 'is-mine' : '' }}"><span>{{ $message->sender_role === $messageRole ? 'You' : ($messageRole === 'seeker' ? 'Professional' : 'Seeker') }} · {{ $message->created_at->copy()->timezone('Asia/Manila')->format('M j, g:i A') }}</span><p>{{ $message->body }}</p></li>
        @empty
            <li class="rm-empty">No messages yet.</li>
        @endforelse
    </ol>
    @if($messaging->open($referral))
        <form method="POST" action="{{ route('referral.messages.send', $referral->id) }}" class="rm-form">
            @csrf
            <label for="rm-body-{{ $referral->id }}" class="sr-only">Message</label>
            <textarea id="rm-body-{{ $referral->id }}" name="body" rows="3" maxlength="2000" required placeholder="Write a message"></textarea>
            @error('body')<p class="ru-error" role="alert">{{ $message }}</p>@enderror
            <button type="submit">Send message</button>
        </form>
    @else
        <p class="ru-muted">Messages are closed for this referral.</p>
    @endif
</section></div>
<style>.rm-list{list-style:none;margin:10px 0;padding:0;display:grid;gap:8px;max-height:360px;overflow:auto}.rm-list li{border:1px solid #e3ebe6;border-radius:10px;padding:10px 12px;max-width:85%}.rm-list li.is-mine{margin-left:auto;background:#f1faf4;border-color:#cce7d6}.rm-list li span{font-size:13px;color:#64748b}.rm-list li p{margin:4px 0 0;font-size:15px;white-space:pre-wrap;overflow-wrap:anywhere}.rm-empty{color:#64748b}.rm-form{display:grid;gap:8px}.rm-form textarea{font:inherit;font-size:15px;padding:10px;border:1px solid #cbd5e1;border-radius:10px}.rm-presence{font-weight:600;color:#163b2d}</style>
@endif
