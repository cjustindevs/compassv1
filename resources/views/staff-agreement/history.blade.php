{{-- A staff member's own accept/decline history (Settings card and the read page). Needs $history. --}}
@php($reasons = ['new' => 'first time', 'password_reset' => 'after a password reset', 'updated' => 'after the agreement was updated', 'declined_before' => 'after declining earlier'])
@if($history->isEmpty())
    <p class="sa-empty">You have not made a decision yet.</p>
@else
    <ul class="sa-history">
        @foreach($history as $decision)
            <li>
                <span class="sa-badge {{ $decision->decision === 'accepted' ? 'is-ok' : 'is-no' }}">{{ $decision->decision === 'accepted' ? 'Accepted' : 'Did not accept' }}</span>
                <span>{{ $decision->decided_at->timezone('Asia/Manila')->format('M j, Y, g:i A') }} PHT</span>
                <span class="sa-muted">{{ $reasons[$decision->reason] ?? '' }}</span>
            </li>
        @endforeach
    </ul>
@endif
