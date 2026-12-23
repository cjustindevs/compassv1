{{-- Adviser progress view (panel, Dec 23): status, appointments, requests, contact and the notes the Professional shared. Message text stays private. --}}
@php
    $noAnswer = app(\App\Services\SeekerNoAnswer::class);
    $since = $noAnswer->waitingSince($referral);
    $shared = $referral->professionalNotes()->where('shared_with_adviser', true)->get();
    $messageCount = $referral->messages()->count();
    $lastMessage = $referral->messages()->reorder()->latest('id')->first();
@endphp
<section class="card progress-card" id="progress-{{ $referral->id }}" aria-labelledby="progressTitle">
    <h2 id="progressTitle">Case progress</h2>
    @if($referral->seeker_no_answer_at)
        <div class="progress-alert" role="alert">
            <p><strong>No answer from the Seeker</strong> since {{ $since?->copy()->timezone('Asia/Manila')->format('M j, Y') ?? $referral->seeker_no_answer_at->copy()->timezone('Asia/Manila')->format('M j, Y') }} ({{ $noAnswer->limitDays() }} days or more). Decide the next step: keep waiting, or close or withdraw the referral.</p>
            @if((int) $referral->adviser_id === (int) auth()->user()->adviser?->id)
                <form method="POST" action="{{ route('adviser.referral.keep-waiting', $referral->id) }}">@csrf<button type="submit" class="btn-secondary">Keep waiting</button></form>
            @endif
        </div>
    @elseif($since)
        <p class="progress-muted">Waiting for the Seeker since {{ $since->copy()->timezone('Asia/Manila')->format('M j, Y g:i A') }} PHT. They are reminded daily; after {{ $noAnswer->limitDays() }} days it comes back to you.</p>
    @endif
    <dl class="progress-facts">
        <div><dt>Status</dt><dd>{{ \App\Models\Referral::statusLabel($referral->status) }}</dd></div>
        <div><dt>Appointments</dt><dd>{{ $referral->appointments->where('status', 'scheduled')->filter(fn ($a) => $a->ends_at->isFuture())->count() }} upcoming · {{ $referral->appointments->where('status', 'completed')->count() }} completed</dd></div>
        <div><dt>Time requests</dt><dd>{{ $referral->appointmentRequests()->where('status', 'pending')->exists() ? 'One waiting for the Professional' : 'None waiting' }}</dd></div>
        <div><dt>Messages</dt><dd>{{ $messageCount }}{{ $lastMessage ? ' · last '.$lastMessage->created_at->copy()->timezone('Asia/Manila')->format('M j, g:i A') : '' }}</dd></div>
    </dl>
    <h3>Notes the Professional shared</h3>
    @forelse($shared as $note)
        <article class="progress-note"><p class="progress-muted">{{ $note->created_at->copy()->timezone('Asia/Manila')->format('M j, Y') }} · {{ $note->intervention_type_label }}</p><p>{{ $note->notes }}</p>@if($note->follow_up_plan)<p class="progress-muted">Plan: {{ $note->follow_up_plan }}</p>@endif</article>
    @empty
        <p class="progress-muted">No notes shared yet. Professionals choose which notes to share.</p>
    @endforelse
    <p class="progress-muted">Messages between the Professional and the Seeker are private to them.</p>
</section>
<style>.progress-card{padding:18px;margin-bottom:16px}.progress-card h2{font-size:18px;font-weight:700;margin:0 0 10px}.progress-card h3{font-size:15px;font-weight:700;margin:14px 0 6px}.progress-facts{display:grid;grid-template-columns:repeat(auto-fit,minmax(180px,1fr));gap:10px;margin:0}.progress-facts dt{font-size:13px;color:#64748b}.progress-facts dd{margin:2px 0 0;font-weight:600;font-size:15px}.progress-note{border:1px solid #e3ebe6;border-radius:10px;padding:10px 12px;margin-bottom:8px}.progress-note p{margin:0 0 4px;font-size:15px;white-space:pre-wrap}.progress-muted{color:#64748b;font-size:14px}.progress-alert{border:1px solid #f3d19c;background:#fffaf1;border-radius:10px;padding:12px;margin-bottom:10px;display:flex;gap:12px;align-items:center;justify-content:space-between;flex-wrap:wrap}.progress-alert p{margin:0}</style>
