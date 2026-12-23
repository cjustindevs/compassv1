{{-- Moderator on a live session (Dec 23): answer a request for help, guide the Helper, take over a chat and hand it back. --}}
@php
    $takeovers = app(\App\Services\SessionTakeovers::class);
    $takeover = $takeovers->active($session);
    $takeoverBlocker = $takeovers->blocker($session);
    $helpRequest = app(\App\Services\HelperHelpRequests::class)->open($session);
    $mine = $takeover && $takeover->moderator_user_id === auth()->id();
@endphp
<section class="ui-card lm-actions" id="moderatorActions" aria-labelledby="lmTitle">
    <h2 class="ui-card-title" id="lmTitle">Support the Helper</h2>
    @if(session('success'))<p class="lm-flash" role="status">{{ session('success') }}</p>@endif
    @if($errors->any())<div class="lm-error" role="alert">@foreach($errors->all() as $error)<p>{{ $error }}</p>@endforeach</div>@endif

    @if($helpRequest)
        <div class="lm-help" role="alert">
            <p><strong>{{ $session->helper?->full_name }} asked for help</strong>{{ $helpRequest->message ? ': '.$helpRequest->message : '.' }}</p>
            <form method="POST" action="{{ route('moderator.live.help.answer', $session->id) }}">@csrf<button type="submit" class="btn-primary">I'm on it</button></form>
        </div>
    @endif

    <form method="POST" action="{{ route('moderator.live.guide', $session->id) }}" class="lm-form">
        @csrf
        <label for="lmGuide">Guide the Helper <span class="lm-sub">(only the Helper sees this)</span></label>
        <textarea id="lmGuide" name="note" rows="2" required maxlength="1000" placeholder="For example: Ask how they are keeping safe tonight."></textarea>
        <button type="submit" class="btn-secondary">Send guidance</button>
    </form>

    @if($takeoverBlocker)
        <p class="lm-sub">{{ $takeoverBlocker }}</p>
    @elseif($mine)
        <div class="lm-takeover is-mine" role="status">
            <p><strong>You are continuing this chat.</strong> The Seeker sees {{ $session->helper?->public_alias ?? 'the Helper' }}'s name. The Helper reads along.</p>
            <form method="POST" action="{{ route('moderator.live.takeover.send', $session->id) }}" class="lm-form">
                @csrf
                <label for="lmMessage">Message to the Seeker</label>
                <textarea id="lmMessage" name="message" rows="2" required maxlength="1000"></textarea>
                <button type="submit" class="btn-primary">Send</button>
            </form>
            <form method="POST" action="{{ route('moderator.live.handback', $session->id) }}" data-confirm="Hand the chat back?" data-confirm-message="The Helper can reply to the Seeker again." data-confirm-text="Hand back">@csrf<button type="submit" class="btn-outline">Hand back to the Helper</button></form>
        </div>
    @elseif($takeover)
        <p class="lm-takeover" role="status">{{ $takeover->moderatorUser?->moderator?->full_name ?? 'Another Moderator' }} is continuing this chat.</p>
    @else
        <details class="lm-takeover-open" @if($errors->has('reason')) open @endif>
            <summary>Take over this chat</summary>
            <p class="lm-sub">Use this when the Helper needs you to continue. The Seeker is not told; messages show under the Helper's name. The real sender is kept in the record.</p>
            <form method="POST" action="{{ route('moderator.live.takeover', $session->id) }}" class="lm-form">
                @csrf
                <label for="lmReason">Reason <span class="lm-sub">(kept in the audit log)</span></label>
                <textarea id="lmReason" name="reason" rows="2" required minlength="10" maxlength="300">{{ old('reason') }}</textarea>
                <button type="submit" class="btn-primary">Take over chat</button>
            </form>
        </details>
    @endif
</section>
<style>
.lm-actions{display:grid;gap:12px;margin-bottom:16px}
.lm-form{display:grid;gap:6px}.lm-form label{font-weight:600;font-size:15px}.lm-form textarea{border:1px solid #cbd5e1;border-radius:12px;padding:10px 12px;font:inherit;font-size:16px}
.lm-form button{justify-self:start;min-height:44px}
.lm-sub{font-weight:400;font-size:14px;color:#475569;margin:0}
.lm-help{background:#fff4f4;border:1px solid #f3c2c2;border-left:4px solid #d6293c;border-radius:12px;padding:10px 14px;display:flex;justify-content:space-between;gap:12px;align-items:center;flex-wrap:wrap}
.lm-help p{margin:0;font-size:15px}
.lm-takeover{background:#fff7e6;border:1px solid #f3d08a;border-radius:12px;padding:10px 14px;margin:0;display:grid;gap:10px;font-size:15px}
.lm-takeover p{margin:0}.lm-takeover-open summary{cursor:pointer;font-weight:600;font-size:15px;min-height:44px;display:flex;align-items:center}
.lm-flash{margin:0;color:#065f46;font-size:15px}.lm-error p{margin:0;color:#b91c1c;font-size:15px}
</style>
