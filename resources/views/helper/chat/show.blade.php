@extends('layouts.helper')

@section('title', $session->session_type === 'voice' ? 'Voice Support' : 'Live Chat')

@section('heading', $session->session_type === 'voice' ? 'Voice Support' : 'Live Chat')
@section('subheading', 'Conversation with ' . ($seekerName ?? 'Seeker'))

@section('styles')
    @vite(['resources/js/chat.js'])
    <link rel="stylesheet" href="{{ asset('css/chat-workflow.css') }}?v={{ filemtime(public_path('css/chat-workflow.css')) }}">
    <style>
        .room-card { padding: 0; overflow: hidden; display: flex; flex-direction: column; }

        /* ─── Room header ─── */
        .room-header {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 12px;
            padding: 14px 20px;
            border-bottom: 1px solid var(--gray-200);
            background: #ffffff;
            flex-shrink: 0;
        }
        .room-header .back-link {
            color: var(--gray-500);
            text-decoration: none;
            font-size: 13px;
            font-weight: 600;
            display: flex;
            align-items: center;
            gap: 6px;
            transition: color 0.2s;
            flex-shrink: 0;
        }
        .room-header .back-link:hover { color: var(--gray-800); }
        .room-header .peer-info { display: flex; align-items: center; gap: 12px; min-width: 0; flex: 1; }
        .room-header .peer-info .avatar {
            width: 42px;
            height: 42px;
            border-radius: 50%;
            background: linear-gradient(135deg, #38C172, #038A45);
            display: flex;
            align-items: center;
            justify-content: center;
            color: white;
            font-weight: 700;
            font-size: 16px;
            text-transform: uppercase;
            flex-shrink: 0;
        }
        .room-header .peer-info .meta { min-width: 0; }
        .room-header .peer-info .name {
            font-weight: 600;
            font-size: 14px;
            color: var(--gray-800);
            white-space: nowrap;
            overflow: hidden;
            text-overflow: ellipsis;
        }
        .room-header .peer-info .status {
            font-size: 12px;
            color: #059669;
            display: flex;
            align-items: center;
            gap: 5px;
        }
        .room-header .peer-info .status .dot {
            width: 8px;
            height: 8px;
            border-radius: 50%;
            background: #10b981;
            display: inline-block;
            animation: pulse-dot 2s infinite;
        }
        @keyframes pulse-dot { 0%, 100% { opacity: 1; } 50% { opacity: 0.4; } }
        .room-header .session-badges { display: flex; align-items: center; gap: 10px; flex-shrink: 0; }
        .room-header .session-timer { font-size: 12px; color: #9ca3af; font-variant-numeric: tabular-nums; }
        .room-header .session-badges .end-btn {
            color: #ef4444;
            font-size: 13px;
            font-weight: 600;
            background: none;
            border: 1px solid #fecaca;
            cursor: pointer;
            display: flex;
            align-items: center;
            gap: 6px;
            padding: 6px 14px;
            border-radius: 20px;
            transition: all 0.2s;
            text-decoration: none;
        }
        .room-header .session-badges .end-btn:hover { background: #fef2f2; }
        .room-header .session-badges .action-btn {
            font-size: 13px;
            font-weight: 600;
            background: none;
            cursor: pointer;
            display: flex;
            align-items: center;
            gap: 6px;
            padding: 6px 14px;
            border-radius: 20px;
            transition: all 0.2s;
            text-decoration: none;
            border: 1px solid;
        }
        .room-header .session-badges .action-btn.emergency-btn {
            color: #b45309;
            border-color: #fcd34d;
        }
        .room-header .session-badges .action-btn.emergency-btn:hover { background: #fffbeb; }
        .room-header .session-badges .action-btn.referral-btn {
            color: #1d4ed8;
            border-color: #bfdbfe;
        }
        .room-header .session-badges .action-btn.referral-btn:hover { background: #eff6ff; }

        /* ─── Action modals ─── */
        .modal-overlay {
            display: none;
            position: fixed;
            inset: 0;
            background: rgba(0, 0, 0, 0.4);
            z-index: 300;
            align-items: center;
            justify-content: center;
            padding: 20px;
        }
        .modal-overlay.open { display: flex; }
        .modal-box {
            background: #ffffff;
            border-radius: 20px;
            padding: 28px 26px;
            width: 100%;
            max-width: 460px;
            box-shadow: 0 20px 60px rgba(0, 0, 0, 0.2);
            animation: modalIn 0.25s ease;
        }
        @keyframes modalIn {
            from { opacity: 0; transform: translateY(14px) scale(0.98); }
            to { opacity: 1; transform: translateY(0) scale(1); }
        }
        .modal-box h3 {
            font-size: 18px;
            font-weight: 700;
            color: var(--gray-800);
            margin-bottom: 6px;
            display: flex;
            align-items: center;
            gap: 10px;
        }
        .modal-box .modal-sub { font-size: 13px; color: var(--gray-500); margin-bottom: 18px; }
        .modal-box .modal-actions { display: flex; gap: 10px; justify-content: flex-end; margin-top: 18px; }
        .modal-box .modal-actions .btn { border: none; cursor: pointer; border-radius: 12px; font-size: 14px; font-weight: 600; padding: 10px 18px; transition: all 0.2s; }
        .modal-box .modal-actions .btn-cancel { background: var(--gray-100); color: var(--gray-600); }
        .modal-box .modal-actions .btn-cancel:hover { background: var(--gray-200); }
        .modal-box .modal-actions .btn-danger { background: #dc2626; color: white; }
        .modal-box .modal-actions .btn-danger:hover { background: #b91c1c; }
        .modal-box .modal-actions .btn-info { background: #2563eb; color: white; }
        .modal-box .modal-actions .btn-info:hover { background: #1d4ed8; }
        .modal-box .form-label { font-size: 13px; }
        .modal-box textarea,
        .modal-box select {
            width: 100%;
            border: 1px solid var(--gray-200);
            border-radius: 12px;
            padding: 10px 14px;
            font-size: 14px;
            outline: none;
            transition: border 0.2s;
            resize: vertical;
        }
        .modal-box textarea:focus,
        .modal-box select:focus { border-color: var(--green-500); }
        .modal-box .checkbox-row { display: flex; align-items: center; gap: 8px; font-size: 13px; color: var(--gray-600); margin-top: 10px; cursor: pointer; }

        /* ─── Messages ─── */
        .chat-window { height: calc(100dvh - 330px); min-height: 380px; }

        .empty-chat {
            flex: 1;
            display: flex;
            flex-direction: column;
            align-items: center;
            justify-content: center;
            text-align: center;
        }

        .chat-messages .message {
            max-width: 75%;
            padding: 10px 14px;
            border-radius: 16px;
            word-wrap: break-word;
            animation: fadeIn 0.3s ease;
        }
        @keyframes fadeIn {
            from { opacity: 0; transform: translateY(8px); }
            to { opacity: 1; transform: translateY(0); }
        }
        .chat-messages .message.helper {
            background: var(--green-500);
            color: white;
            align-self: flex-end;
            border-bottom-right-radius: 4px;
        }
        .chat-messages .message.seeker {
            background: #ffffff;
            border: 1px solid var(--gray-200);
            align-self: flex-start;
            border-bottom-left-radius: 4px;
        }
        .chat-messages .message .sender-name {
            font-size: 11px;
            font-weight: 700;
            display: block;
            margin-bottom: 3px;
            letter-spacing: 0.01em;
        }
        .chat-messages .message.helper .sender-name { color: rgba(255, 255, 255, 0.85); }
        .chat-messages .message.seeker .sender-name { color: var(--gray-500); }
        .chat-messages .message .text { font-size: 14px; line-height: 1.5; word-break: break-word; }
        .chat-messages .message .time {
            font-size: 11px;
            opacity: 0.65;
            display: block;
            text-align: right;
            margin-top: 4px;
        }
        .chat-messages .message.helper .time { color: rgba(255, 255, 255, 0.75); }
        .chat-messages .message.seeker .time { color: #9ca3af; }

        /* ─── Date dividers ─── */
        .date-divider {
            display: flex;
            align-items: center;
            justify-content: center;
            margin: 8px 0;
            gap: 12px;
        }
        .date-divider span {
            font-size: 11px;
            font-weight: 600;
            color: #9ca3af;
            background: #ffffff;
            border: 1px solid var(--gray-200);
            padding: 3px 14px;
            border-radius: 20px;
        }

        /* ─── Typing indicator ─── */
        .typing-indicator {
            align-self: flex-start;
            background: #ffffff;
            border: 1px solid var(--gray-200);
            border-radius: 16px;
            border-bottom-left-radius: 4px;
            padding: 12px 16px;
            display: flex;
            align-items: center;
            gap: 8px;
            max-width: 75%;
        }
        .typing-indicator .dots { display: flex; gap: 4px; }
        .typing-indicator .dots span {
            width: 7px;
            height: 7px;
            border-radius: 50%;
            background: #9ca3af;
            display: inline-block;
            animation: typing 1.4s infinite ease-in-out;
        }
        .typing-indicator .dots span:nth-child(2) { animation-delay: 0.2s; }
        .typing-indicator .dots span:nth-child(3) { animation-delay: 0.4s; }
        @keyframes typing {
            0%, 60%, 100% { transform: translateY(0); opacity: 0.4; }
            30% { transform: translateY(-5px); opacity: 1; }
        }
        .typing-indicator .label { font-size: 12px; color: var(--gray-500); }

        @media (max-width: 768px) {
            .chat-window { height: calc(100dvh - 260px); min-height: 320px; }
            .chat-messages .message { max-width: 85%; padding: 8px 12px; }
            .chat-messages .message .text { font-size: 13px; }
            .room-header { padding: 12px 14px; }
            .room-header .peer-info .avatar { width: 34px; height: 34px; font-size: 14px; }
            .room-header .peer-info .name { font-size: 14px; }
        }
        @media (max-width: 480px) {
            .chat-messages .message { max-width: 90%; }
        }

        .room-header{flex-wrap:wrap}
        .room-header .session-badges{margin-inline-start:auto;justify-content:flex-end;flex-wrap:wrap;max-width:100%}
        .room-header .session-timer{white-space:nowrap}
        .chat-session-end{margin:0;flex-shrink:0}
        .room-header .chat-session-end .end-btn{display:inline-flex;align-items:center;justify-content:center;gap:6px;min-height:40px;padding:8px 12px;border:1px solid #b91c1c;border-radius:8px;background:#b91c1c;color:#fff;font-size:13px;font-weight:600;cursor:pointer;white-space:nowrap}
        .room-header .chat-session-end .end-btn:hover{background:#991b1b}
        .room-header .chat-session-end .end-btn:disabled{background:#e5e7eb;border-color:#d1d5db;color:#4b5563;cursor:not-allowed}
        .room-header .end-hold-note{flex-basis:100%;margin:4px 0 0;font-size:13px;font-weight:600;color:#92400e}
        @media(max-width:768px){.room-header .session-badges{flex-basis:100%}.room-header .chat-session-end .end-btn{min-height:44px}}
    </style>
@include('session.referral-prompt')
@endsection

@section('content')
@include('partials.chat-reactions-sprite')
@include('partials.sensitive-guard', ['page' => 'Helper chat', 'target' => $session])
@include('session.connection-status')

    <input type="hidden" id="sessionId" value="{{ $session->id }}">
    <input type="hidden" id="currentUserId" value="{{ auth()->id() }}">
    <input type="hidden" id="currentUserRole" value="{{ auth()->user()->role }}">
    <input type="hidden" id="peerName" value="{{ $seekerName }}">

    <div class="card room-card">

        <!-- Room header -->
        <div class="room-header">
            <a href="{{ route('helper.chat') }}" class="back-link">
                <x-ui-icon name="arrow-left"  /> Back to Chats
            </a>
            <div class="peer-info">
                <div class="avatar">{{ \Illuminate\Support\Str::substr($seekerName ?? 'S', 0, 1) }}</div>
                <div class="meta">
                    <div class="name">{{ $seekerName ?? 'Seeker' }}</div>
                    <div class="status"><span class="dot"></span> {{ $session->session_type === 'voice' ? 'Session active' : 'Online' }}</div>
                </div>
            </div>
            <div class="session-badges">
                @if($session->session_status !== 'completed')
                    <span class="session-timer" id="sessionTimer">00:00</span>
                @endif
                <span class="status-badge {{ $session->session_status === 'active' ? 'active' : 'helper-assigned' }}">{{ $session->status_label }}</span>
                <x-voice-call-launcher :session="$session" />
                @if($session->isReferralEligible())
                    <button type="button" class="action-btn referral-btn" id="referralBtn" @disabled(!$session->canRecommendReferral()) title="Exchange messages or connect a voice call first"><x-ui-icon name="arrow-right"  /> Referral</button>
                @endif
                @if($session->session_status !== 'completed')
                    <button type="button" class="action-btn emergency-btn" id="emergencyBtn" @disabled(!$session->canReportEmergency()) title="A participant message or connected voice call is required"><x-ui-icon name="warning"  /> Emergency</button>
                    <form class="chat-session-end" method="POST" action="{{ route('helper.session.end', ['id' => $session->id]) }}"
                          data-confirm="End session?"
                          data-confirm-message="This will end the session for both you and the seeker."
                          data-confirm-text="End session"
                          data-confirm-class="bg-red-600 hover:bg-red-700 focus:ring-red-500">
                        @csrf
                        @php $holdForAdviser = $session->isActive() && $session->awaitingEmergencyAcknowledgement(); @endphp
                        <button type="submit" class="end-btn" id="endSessionBtn" @disabled($holdForAdviser)
                                title="{{ $holdForAdviser ? 'Stay with the Seeker until a COMPASS Adviser acknowledges the emergency.' : 'End the session for you and the Seeker' }}"><x-ui-icon name="stop-circle" /> End session</button>
                    </form>
                    <p class="end-hold-note" id="endHoldNote" role="status" @if(!$holdForAdviser) hidden @endif>Stay with the Seeker until a COMPASS Adviser acknowledges the emergency.</p>
                    <script>
                        // The chat reports whether the Helper may end the session; an emergency waiting for an Adviser keeps it open.
                        window.addEventListener('compass-session-state', function (event) {
                            var state = event.detail || {};
                            if (String(state.session_id) !== @json((string) $session->id) || typeof state.helper_can_end !== 'boolean') return;
                            var button = document.getElementById('endSessionBtn');
                            var note = document.getElementById('endHoldNote');
                            if (button) {
                                button.disabled = !state.helper_can_end;
                                button.title = state.helper_can_end ? 'End the session for you and the Seeker' : 'Stay with the Seeker until a COMPASS Adviser acknowledges the emergency.';
                            }
                            if (note) note.hidden = state.helper_can_end;
                        });
                    </script>
                @endif
            </div>
        </div>

        {{-- Private notes from the supervising Adviser (never shown to the Seeker). --}}
        @if($session->session_status === 'active')
        <div class="takeover-banner" data-takeover-banner role="status" hidden></div>
        <div class="ask-help" data-ask-help="{{ route('helper.chat.ask-help', $session->id) }}">
            <button type="button" class="btn btn-outline" data-ask-help-button><x-ui-icon name="help" /> Ask Moderator for help</button>
            <span data-ask-help-status role="status" aria-live="polite"></span>
        </div>
        <section class="coach-panel" data-coach-notes="{{ route('helper.chat.coach-notes', $session->id) }}" aria-labelledby="coachPanelTitle" hidden>
            <header><h3 id="coachPanelTitle">Guidance from your Adviser or Moderator</h3><span>Only you can see these</span></header>
            <ul data-coach-list aria-live="polite"></ul>
        </section>
        @endif
        @php $handoffBrief = app(\App\Services\SessionHandoffService::class)->forContinuation($session, auth()->user()->helper); @endphp
        @if($handoffBrief)
            @include('session.partials.handoff-brief', ['brief' => $handoffBrief])
        @endif
        <x-voice-call :session="$session" />
        <!-- Messages -->
        <div class="chat-window">
            <div class="chat-messages" id="chatMessages">
                <div class="empty-chat chat-empty" id="emptyChat">

                    <h3 style="font-size:16px;font-weight:700;color:var(--gray-800);margin-bottom:6px;">No messages yet</h3>
                    <p>Say hello to {{ $seekerName ?? 'the seeker' }} to get started.</p>
                </div>

                <!-- Typing indicator (shown via JavaScript) -->
                <div class="typing-indicator" id="typingIndicator" style="display:none;">
                    <div class="dots"><span></span><span></span><span></span></div>
                    <div class="label" id="typingLabel"></div>
                </div>
            </div>

            <!-- Input -->
            <div class="chat-input-row">
                <input type="text" id="messageInput" class="form-control" placeholder="Type a message..." autocomplete="off">
                <button id="sendButton" class="btn btn-primary" style="padding:10px 20px;"><x-ui-icon name="send"  /> Send</button>
            </div>
        </div>

    </div>

    <!-- ═══════════════ REFERRAL MODAL ═══════════════ -->
    @include('partials.helper-session-actions')

    <style>
        .coach-panel { margin: 0 16px 10px; background: #f2f8ff; border: 1px solid #c9ddf5; border-left: 4px solid #2a78d6; border-radius: 12px; padding: 10px 14px; }
        .coach-panel header { display: flex; justify-content: space-between; gap: 8px; flex-wrap: wrap; align-items: baseline; }
        .coach-panel h3 { margin: 0; font-size: 14px; font-weight: 700; color: #1c4f8a; }
        .coach-panel header span { font-size: 12px; color: #4d6a8a; }
        .coach-panel ul { list-style: none; margin: 6px 0 0; padding: 0; display: grid; gap: 4px; max-height: 140px; overflow-y: auto; }
        .coach-panel li { font-size: 13px; color: #22405f; line-height: 1.45; }
        .coach-panel li small { color: #4d6a8a; margin-right: 6px; }
        .ask-help { margin: 0 16px 10px; display: flex; gap: 12px; align-items: center; flex-wrap: wrap; }
        .ask-help [data-ask-help-status] { font-size: 14px; color: #334155; }
        .takeover-banner { margin: 0 16px 10px; background: #fff7e6; border: 1px solid #f3d08a; border-left: 4px solid #b45309; border-radius: 12px; padding: 10px 14px; font-size: 15px; color: #5b3a07; }
    </style>
    <script>
    (() => {
        const panel = document.querySelector('[data-coach-notes]');
        if (!panel) return;
        const list = panel.querySelector('[data-coach-list]');
        let after = 0;
        async function poll() {
            if (document.hidden) return;
            try {
                const res = await fetch(panel.dataset.coachNotes + '?after=' + after, { headers: { Accept: 'application/json' }, credentials: 'same-origin', cache: 'no-store' });
                if (!res.ok) return;
                const { notes, takeover, help } = await res.json();
                showTakeover(takeover);
                showHelp(help);
                notes.forEach((n) => {
                    const li = document.createElement('li');
                    const time = document.createElement('small'); time.textContent = n.time + ' · ' + n.adviser;
                    li.append(time, document.createTextNode(n.note));
                    list.append(li); after = Math.max(after, n.id);
                });
                if (notes.length) { panel.hidden = false; list.scrollTop = list.scrollHeight; }
            } catch (_) { /* try again on the next tick */ }
        }
        // A Moderator continuing the chat: the Helper reads along until it is handed back.
        const banner = document.querySelector('[data-takeover-banner]');
        const input = document.getElementById('messageInput');
        const send = document.getElementById('sendButton');
        function showTakeover(takeover) {
            if (!banner) return;
            banner.hidden = !takeover;
            banner.textContent = takeover ? takeover.moderator + ' (Moderator) is continuing this chat. You can read along; they will hand it back to you.' : '';
            if (input) { input.disabled = !!takeover; input.placeholder = takeover ? 'A Moderator is continuing this chat' : 'Type a message...'; }
            if (send) send.disabled = !!takeover;
        }
        const ask = document.querySelector('[data-ask-help]');
        const askButton = ask?.querySelector('[data-ask-help-button]');
        const askStatus = ask?.querySelector('[data-ask-help-status]');
        function showHelp(help) {
            if (!askStatus || !help) return;
            if (help.open) { askStatus.textContent = 'Waiting for your Moderator…'; askButton.disabled = true; }
            else if (help.answered_by) { askStatus.textContent = help.answered_by + ' is with you.'; askButton.disabled = false; }
        }
        askButton?.addEventListener('click', async () => {
            askButton.disabled = true;
            try {
                const res = await fetch(ask.dataset.askHelp, { method: 'POST', credentials: 'same-origin',
                    headers: { Accept: 'application/json', 'Content-Type': 'application/json', 'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.content || '' }, body: '{}' });
                const data = await res.json().catch(() => ({}));
                askStatus.textContent = res.ok ? data.message : (data.message || data.error || 'Could not reach a Moderator. Try again.');
                if (!res.ok) askButton.disabled = false;
            } catch (_) { askStatus.textContent = 'Could not reach a Moderator. Try again.'; askButton.disabled = false; }
        });
        poll();
        setInterval(poll, 6000);
    })();
    </script>

@endsection
