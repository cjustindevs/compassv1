@extends('layouts.app')
@section('title', (auth()->user()->role === 'moderator' ? 'Reconnection requests' : 'Connection review') . ' - COMPASS')
@section('content')
@include('partials.referral-ui-styles')
@php
    $moderator = auth()->user()->role === 'moderator';
@endphp
<x-ui.page-header :title="$moderator ? 'Reconnection requests' : 'Connection review'" :description="$moderator ? 'Help Seekers reconnect with support when a chat is interrupted.' : 'Review invitations to continue an interrupted chat.'">
    <x-slot:actions><a class="btn btn-outline" href="{{ url()->full() }}"><x-ui-icon name="refresh" /> Refresh</a></x-slot:actions>
</x-ui.page-header>
<div class="referral-ui connection-review">
    @if(session('success'))<div class="cr-alert" role="status"> {{ session('success') }}</div>@endif
    @if($errors->any())<div class="cr-alert cr-error" role="alert">{{ $errors->first() }}</div>@endif
    <section class="cr-summary" aria-label="Connection overview">
        <div class="cr-count"><div><strong>{{ $incidents->total() }}</strong><span class="ru-muted">{{ $moderator ? 'Connections in this view' : 'Replacement offers' }}</span></div></div>
        <p class="ru-muted">Use Refresh to check for the latest updates.</p>
    </section>
    @if($moderator)
    <form method="GET" class="cr-filter"><label for="connection-state">Connection status</label><select name="state" id="connection-state" onchange="this.form.submit()">@foreach(['active'=>'Active','declined'=>'Declined offers','cancelled'=>'Cancelled','completed'=>'Completed','all'=>'All history'] as $value=>$label)<option value="{{ $value }}" @selected($state === $value)>{{ $label }}</option>@endforeach</select><noscript><button>Apply</button></noscript></form>
    @endif
    <div class="cr-list-heading"><h2>{{ $moderator ? ($state==='active' ? 'Chats needing attention':'Connection history') : 'Your invitations' }}</h2><span class="ru-muted">Philippine Time (PHT)</span></div>
    @forelse($incidents as $incident)
    @php
        $emergency = $incident->session->requires_immediate_action || $incident->session->risk_level === 'emergency';
        $labels = ['interrupted'=>'Reconnecting', 'waiting'=>'Seeker chose to wait', 'requested'=>'Replacement requested', 'offered'=>'Awaiting Helper response', 'reconnected'=>'Original Helper reconnected', 'transferred'=>'Transferred to another Helper', 'closed'=>'Connection review closed'];
        $explanations = ['interrupted'=>'Allow the reconnection window to finish. The Seeker can then request a replacement.', 'waiting'=>'The Seeker is waiting for their original Helper. No replacement is requested.', 'requested'=>'The Seeker asked for another Helper. Offers go out automatically, one eligible Helper at a time, and matching retries every minute. You can also retry now.', 'offered'=>'An invitation has been sent. The Helper must accept before the chat is transferred.', 'reconnected'=>'The original Helper reconnected.', 'transferred'=>'A replacement Helper accepted and continued the chat.', 'closed'=>'This connection review has ended.'];
        $connectionState = in_array($incident->session->session_status, ['cancelled','no_show']) ? 'Cancelled' : (($incident->session->isActive() && in_array($incident->status,['interrupted','waiting','requested','offered'])) ? 'Active' : 'Completed');
        $absenceMinutes = app(\App\Services\SessionReconnectionService::class)->absentMinutes($incident->session, $incident);
    @endphp
    <section class="ru-card">
        <div class="cr-header"><h2>Interrupted chat <span class="ru-muted">#{{ $incident->session_id }}</span></h2><span class="cr-badge">{{ $moderator ? $connectionState.' | ' : '' }}{{ $labels[$incident->status] ?? ucfirst($incident->status) }}</span></div>
        @php
            $reconnect = app(\App\Services\SessionReconnectionService::class);
            $blocked = $connectionState === 'Active' && $reconnect->replacementBlocked($incident->session);
            $canInvite = $moderator && $connectionState === 'Active' && in_array($incident->status, ['requested', 'offered'], true) && ! $blocked;
        @endphp
        <p>{{ $blocked ? 'This chat is flagged as an emergency but has no open emergency case, so another Helper cannot join yet. The responsible Adviser has been told; coordinate with them.' : ($emergency && $connectionState === 'Active' ? 'Emergency chat: only Helpers qualified for emergency-level support can take it. The responsible Adviser is told about each invitation.' : ($explanations[$incident->status] ?? 'See the recorded session status.')) }}</p>
        @if($moderator && $incident->last_declined_at)<p class="ru-muted">Last replacement offer declined: {{ \Illuminate\Support\Carbon::parse($incident->last_declined_at)->timezone('Asia/Manila')->format('M j, g:i A') }} PHT. {{ $connectionState === 'Active' ? 'The request remains open for another eligible Helper.' : 'See the final session status below.' }}</p>@endif
        <dl class="cr-details"><div><dt>Interruption detected</dt><dd>{{ $incident->detected_at->timezone('Asia/Manila')->format('M j, g:i A') }} PHT</dd></div><div><dt>{{ $connectionState === 'Active' ? 'Disconnected for' : 'Final status' }}</dt><dd>{{ $connectionState === 'Active' ? $absenceMinutes.' minutes' : $connectionState }}</dd></div><div><dt>Session deadline</dt><dd>{{ $incident->session->start_time?->copy()->addMinutes(\App\Support\ProgramRules::sessionMinutes())->timezone('Asia/Manila')->format('g:i A') ?? 'Unavailable' }} PHT</dd></div></dl>
        <div class="cr-bottom">
        @if($moderator)
            <p class="ru-muted">Only eligible Helpers receive an offer. The original session deadline stays the same.</p>
            @if($canInvite)
            <button type="button" class="ru-button" data-dialog-open="invite-{{ $incident->id }}">Invite a Helper</button>
            @endif
            @if($connectionState === 'Active')
            {{-- Opens Emergency coordination for an open emergency, otherwise the read-only Live session. --}}
            <a class="ru-button" href="{{ route('moderator.sessions.show',$incident->session_id) }}">{{ $emergency ? 'Open emergency coordination' : 'Watch live peer support' }}</a>
            @endif
        @else
            @if($incident->status === 'offered' && $incident->session->isActive() && auth()->user()->helper)
                @include('session.partials.handoff-brief', ['brief' => app(\App\Services\SessionHandoffService::class)->brief($incident->session, auth()->user()->helper), 'open' => true])
            @endif
            <p class="ru-muted">Earlier private messages are not shared. Please introduce yourself when the new chat opens.</p>
            <form method="POST" action="{{ route('reconnections.accept',$incident) }}" class="ru-actions" data-connection-form>@csrf<button type="submit" name="accept" value="1">Accept and open chat</button><button type="submit" name="accept" value="0" class="cr-secondary">Decline offer</button></form>
        @endif
        </div>
    </section>
    @if($canInvite)
    @php($candidates = $reconnect->inviteCandidates($incident->session))
    <dialog id="invite-{{ $incident->id }}" class="workflow-dialog" aria-labelledby="invite-title-{{ $incident->id }}">
        <header class="workflow-dialog__header"><div><small>Interrupted chat #{{ $incident->session_id }}</small><h2 id="invite-title-{{ $incident->id }}">Invite a Helper</h2><p>The Helper you choose gets the offer and a notification, and has 2 minutes to accept. {{ $incident->status === 'offered' ? 'The current offer to another Helper is withdrawn.' : '' }}</p></div><button type="button" data-dialog-close aria-label="Close">&times;</button></header>
        <form method="POST" action="{{ route('reconnections.invite', $incident) }}" data-connection-form>
            @csrf
            <div class="workflow-dialog__body">
                @if($candidates->isEmpty())
                    <p class="ru-muted">No eligible Helper is available right now. Matching keeps trying every minute, and you will be notified if nobody is found.</p>
                @else
                <fieldset class="cr-choices"><legend class="sr-only">Choose a Helper</legend>
                    @foreach($candidates as $candidate)
                    <label class="cr-choice"><input type="radio" name="helper_id" value="{{ $candidate->id }}" required @checked($loop->first && $incident->offered_helper_id !== $candidate->id)> <span><strong>{{ trim($candidate->first_name.' '.$candidate->last_name) }}</strong><small>{{ $loop->first ? 'Best match · ' : '' }}{{ $incident->offered_helper_id === $candidate->id ? 'Has the current offer · ' : '' }}Competency level {{ max((int) $candidate->competency_risk_level, (int) $candidate->competency_level) }}</small></span></label>
                    @endforeach
                </fieldset>
                @endif
                <p class="ru-muted">Listed: Helpers on duty and ready now, qualified for this chat's risk level, with no conflict with this Seeker. The Helper who disconnected and anyone who declined are left out.{{ $emergency ? ' Emergency chats need a Helper at competency level 4 or higher.' : '' }}</p>
            </div>
            <footer class="workflow-dialog__footer"><button type="button" class="cm-button" data-dialog-close>Cancel</button>@if($candidates->isNotEmpty())<button type="submit" class="cm-button cm-primary">Send invitation</button>@endif</footer>
        </form>
    </dialog>
    @endif
    @empty
        <div class="ru-card cr-empty"><h2>{{ $moderator ? 'No connections match this status' : 'No replacement offers' }}</h2><p class="ru-muted">{{ $moderator ? 'New connection interruptions will appear here. You will also receive a notification.' : 'You will receive a notification when a Moderator sends you an offer.' }}</p><a class="ru-button" href="{{ route($moderator ? 'moderator.dashboard' : 'helper.dashboard') }}">Back to dashboard</a></div>
    @endforelse
    {{ $incidents->links() }}
</div>
<style>
.connection-review{width:100%;max-width:1600px;margin:0 auto;padding:0;min-width:0}
.cr-header,.cr-bottom{display:flex;align-items:center;justify-content:space-between;gap:16px;flex-wrap:wrap}
.cr-header p{margin-bottom:0}.cr-header .ru-button{gap:8px;flex-shrink:0}
.cr-summary{display:flex;align-items:center;justify-content:space-between;gap:20px;flex-wrap:wrap;padding:20px 24px;background:#fff;border:1px solid #e0e9e3;border-radius:16px;margin-bottom:26px}
.cr-count{display:flex;gap:14px;align-items:center}.cr-count-icon,.cr-empty-icon{display:flex;align-items:center;justify-content:center;background:#eaf7ef;color:#078749;border-radius:12px;width:46px;height:46px;font-size:18px;flex-shrink:0}
.cr-count strong{display:block;font-size:32px;line-height:1.2;font-weight:700;color:#203c30}.cr-count .ru-muted{display:block;margin-top:4px}.cr-summary p{margin:0}
.cr-list-heading{display:flex;justify-content:space-between;align-items:center;gap:12px;margin-bottom:12px}.cr-list-heading h2{margin:0;font-size:20px}
.cr-filter{display:flex;gap:12px;align-items:center;flex-wrap:wrap;margin:0 0 18px}.cr-filter select{min-height:44px;font-size:15px;border:1px solid #ccd9d1;border-radius:8px;padding:8px 12px}
.cr-badge{padding:6px 10px;background:#edf7f1;color:#17633c;border-radius:20px;font-size:12px;font-weight:600}
.cr-details{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:16px;padding:16px;background:#f7faf8;border-radius:10px;margin:16px 0}
.cr-bottom{border-top:1px solid #e0e9e3;padding-top:16px}.cr-bottom p{flex:1 1 280px;margin:0!important}.cr-bottom .ru-actions{margin:0}
.connection-review button.cr-secondary{background:#fff;color:#52645a;border-color:#ccd9d1}
.cr-alert{padding:14px 16px;background:#edf9f1;border:1px solid #cbe4d3;border-radius:10px;margin:16px 0}.cr-error{background:#fff4f2;color:#a12a21;border-color:#efc7c1}
.connection-review .ru-card{margin-top:0;margin-bottom:16px}.connection-review .cr-empty{text-align:center;padding:40px 24px}.cr-empty-icon{margin:0 auto 16px;width:52px;height:52px;border-radius:50%;font-size:20px}.cr-empty p{max-width:460px;margin:10px auto 20px}.cr-empty h2{font-size:18px}
.connection-review .cr-choices{border:0;margin:0 0 12px;padding:0;display:grid;gap:8px}
.connection-review .cr-choice{display:flex;align-items:flex-start;gap:10px;padding:10px 12px;border:1px solid #e0e9e3;border-radius:10px;cursor:pointer;font-weight:400}
.connection-review .cr-choice:has(input:checked){border-color:#078749;background:#f0faf4}
.connection-review .cr-choice input[type="radio"]{display:inline-block;flex:none;width:auto;margin:4px 0 0;padding:0;accent-color:#078749}
.connection-review .cr-choice span{display:grid}.connection-review .cr-choice small{color:#64748b;font-size:12px;font-weight:400}
@media(max-width:768px){.cr-summary{padding:18px}.cr-summary>p{flex-basis:100%}.cr-details{grid-template-columns:1fr}.cr-bottom form,.cr-bottom button{width:100%}.cr-bottom .ru-actions{display:grid}.cr-header{align-items:flex-start}.cr-list-heading{align-items:flex-start;flex-wrap:wrap}.connection-review .cr-empty{padding:32px 18px}}
</style>
<script>
document.querySelectorAll('[data-connection-form]').forEach(form=>form.addEventListener('submit',event=>{
 if(form.dataset.busy){event.preventDefault();return;}
 form.dataset.busy='true';form.setAttribute('aria-busy','true');
 const button=event.submitter;
 if(button?.name){const field=document.createElement('input');field.type='hidden';field.name=button.name;field.value=button.value;form.appendChild(field);}
 form.querySelectorAll('button').forEach(b=>b.disabled=true);
 if(button)button.textContent='Please wait...';
}));
</script>
@endsection
