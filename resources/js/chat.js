import { uiIcon } from './ui-icon';
import './bootstrap';
import '../css/chat-records.css';
import { ChatReactions } from './chat-reactions';
/**
 * Consolidated chat logic for both the Seeker and Helper chat rooms.
 *
 * Expects these hidden inputs on the page:
 *   #sessionId        – the counseling session id
 *   #currentUserId    – auth()->id()
 *   #currentUserRole  – auth()->user()->role ('seeker' | 'helper')
 *   #peerName         – display name of the other party
 *
 * Renders message bubbles into #chatMessages, listens on the private
 * `session.{id}` Echo channel, shows a typing indicator via whispers,
 * and falls back to polling when the websocket is unavailable.
 */
class ChatApp {
    constructor(sessionId, currentUserId, currentUserRole, peerName) {
        this.sessionId = sessionId;
        this.currentUserId = String(currentUserId);
        this.currentUserRole = currentUserRole;
        this.peerName = peerName || 'Peer';

        this.messagesContainer = document.getElementById('chatMessages');
        this.messageInput = document.getElementById('messageInput');
        this.sendButton = document.getElementById('sendButton');
        this.emptyState = document.getElementById('emptyChat');
        this.typingIndicator = document.getElementById('typingIndicator');
        this.typingLabel = document.getElementById('typingLabel');

        this.renderedIds = new Set();
        this.lastRenderedDay = null;
        this.typingTimeout = null;
        this.typingSentAt = 0;
        this.peerTypingVisible = false;
        this.peerTypingHide = null;
        this.channel = null;
        this.ended = false;
        this.deadlineReached = false;
        this.statusPending = false;
        this.remainingSeconds = null;
        this.statusReceivedAt = null;

        // Reactions (P-DAF faces) on each message: picker, chips and live updates.
        this.reactions = new ChatReactions(this);

        this.initEcho();
        this.loadMessages();
        // The call panel says when a call finishes, so its record shows in the conversation right away.
        window.addEventListener('compass:voice-call-finished', () => { if (!this.ended) this.loadMessages(false); });
        this.bindEvents();
        this.checkSessionStatus();
        this.statusInterval = setInterval(() => this.checkSessionStatus(), 5000);
        this.watchVisibility();
        this.timerInterval = setInterval(() => this.updateSessionTimer(), 1000);
    }

    // A hidden tab skips status checks (the 15-second connection heartbeat keeps running) and checks at once when shown.
    watchVisibility() {
        document.addEventListener('visibilitychange', () => { if (!document.hidden) return this.checkSessionStatus(); });
    }

    async checkSessionStatus() {
        if (this.ended || this.statusPending || document.hidden) return;
        this.statusPending = true;
        try {
            const response = await fetch(`/api/chat/status/${this.sessionId}`, {
                headers: { 'Accept': 'application/json' }, cache: 'no-store',
            });
            if (response.ok) {
                const body = await response.json();
                this.applyPeerTyping(body.peer_typing);
                this.applySessionState(body.session);
            }
        } catch (_) { /* Keep the composer locked at the deadline and retry. */ }
        finally { this.statusPending = false; }
    }

    async applySessionState(state) {
        if (state?.session_id != null && String(state.session_id) !== String(this.sessionId)) return;
        if (!state || this.ended) return;
        if (state.requires_completion) {
            this.setInputDisabled(true);
            try {
                const response = await fetch(`/api/chat/expire/${this.sessionId}`, {method:'POST',headers:{'Accept':'application/json','X-CSRF-TOKEN':document.querySelector('meta[name="csrf-token"]').content}});
                if (!response.ok) return;
                const data = await response.json(); state=data.session;
            } catch (_) { return; }
        }
        if (state.ended) {
            this.handleSessionEnded(state);
            return;
        }
        this.remainingSeconds = state.remaining_seconds;
        this.statusReceivedAt = performance.now();
        // An open emergency case pauses the time limit: keep the conversation open.
        this.emergencyHold = !!state.emergency_hold;
        if (this.emergencyHold && this.deadlineReached) {
            this.deadlineReached = false;
            this.setInputDisabled(false);
        }
        window.dispatchEvent(new CustomEvent('compass-session-state', {detail: state}));
        this.updateSessionTimer();
    }

    updateSessionTimer() {
        if (this.ended) return;
        const timer = document.getElementById('sessionTimer');
        if (this.remainingSeconds == null) {
            if (timer) timer.textContent = 'Waiting to start';
            return;
        }
        if (this.emergencyHold) {
            if (timer) {
                timer.textContent = 'Time limit paused';
                timer.classList?.remove('session-ending-soon');
            }
            return;
        }
        const remaining = Math.max(0, Math.ceil(this.remainingSeconds - (performance.now() - this.statusReceivedAt) / 1000));
        if (timer) timer.textContent = `${String(Math.floor(remaining / 60)).padStart(2, '0')}:${String(remaining % 60).padStart(2, '0')} remaining`;
        if (timer) timer.classList?.toggle('session-ending-soon', remaining > 0 && remaining <= 900);
        if (remaining === 0) {
            this.deadlineReached = true;
            this.setInputDisabled(true);
            this.checkSessionStatus();
        }
    }

    // ─────────────────────────── Websocket ───────────────────────────

    initEcho() {
        this.channelReady = false;
        if (!window.Echo) {
            this.enablePollingFallback();
            return;
        }

        // The backend broadcasts MessageSent on a PRIVATE channel.
        this.channel = window.Echo.private(`session.${this.sessionId}`);

        this.channel
            .subscribed(() => { this.channelReady = true; this.loadMessages(false); })
            .error(() => { this.channelReady = false; this.loadMessages(false); })
            .listen('.MessageSent', (event) => {
                this.appendMessage(event);
            })
            .listen('.MessageReactionsUpdated', (event) => {
                this.reactions.update(event.message_id, event.reactions);
            })
            .listenForWhisper('typing', (event) => {
                this.showTyping(!!event.typing);
            })
            .listen('.SessionEnded', (event) => {
                this.handleSessionEnded(event);
            })
            .listen('.SessionUpdated', (event) => {
                if (window.showToast) {
                    window.showToast(event.message || 'Session updated', 'info');
                }
            });

        // Safety net: if the websocket ever drops, keep the conversation flowing.
        window.Echo.connector?.pusher?.connection?.bind('disconnected', () => { this.channelReady = false; });
        this.enablePollingFallback();
    }

    enablePollingFallback() {
        const state = () => window.Echo?.connector?.pusher?.connection?.state;
        this.messageInterval = setInterval(() => {
            if (!this.ended && !document.hidden && (state() !== 'connected' || !this.channelReady || Date.now() - (this.lastMessageSync || 0) > 14000)) {
                this.loadMessages(false);
            }
        }, 3000);
        document.addEventListener('visibilitychange', () => { if (!document.hidden && !this.ended) this.loadMessages(false); });
        window.addEventListener('online', () => { if (!this.ended) this.loadMessages(false); });
    }

    // ─────────────────────────── Messages ───────────────────────────

    loadMessages(initial = true) {
        if (this.messagesPending) return;
        this.messagesPending = true;
        const follow = initial || this.isNearBottom();
        const startedAt = performance.now();
        fetch(`/api/chat/messages/${this.sessionId}`, {
            headers: { 'Accept': 'application/json' }, cache:'no-store',
        })
            .then((response) => { if (!response.ok) throw new Error('Chat temporarily unavailable'); return response.json(); })
            .then((data) => {
                if (!data.success) return;
                this.lastMessageSync = Date.now();
                this.applyPeerTyping(data.peer_typing);
                this.applySessionState(data.session);
                this.removeEmptyState();
                data.messages.forEach((msg) => { msg.reactionsAt = startedAt; this.renderMessage(msg); });
                (data.calls || []).forEach((call) => this.renderCall(call));
                this.messagesContainer.dataset.historyLoaded = 'true';
                if (follow) {
                    this.scrollToBottom();
                }
            })
            .catch(() => { /* Retry automatically without losing the typed draft. */ })
            .finally(() => { this.messagesPending = false; });
    }

    appendMessage(event) {
        this.removeEmptyState();
        this.renderMessage({
            id: event.id,
            message: event.message,
            sender_id: event.sender_id,
            sender_role: event.sender_role,
            sender_name: event.sender_name,
            sent_datetime: event.sent_datetime,
            sent_datetime_iso: event.sent_datetime_iso,
        });
    }

    renderMessage(msg) {
        if (!msg || msg.id == null) return;
        if (this.renderedIds.has(msg.id)) {
            // Already shown: only its reactions can have changed.
            if (Array.isArray(msg.reactions)) this.reactions.update(msg.id, msg.reactions, msg.reactionsAt);
            return;
        }
        this.renderedIds.add(msg.id);

        const isCurrentUser = this.isCurrentUser(msg);
        // Soft chime for a new message from the other person (not for history loading).
        if (!isCurrentUser && this.messagesContainer.dataset.historyLoaded === 'true') window.compassSounds?.chime();
        const role = this.roleFor(msg, isCurrentUser);
        const senderName = isCurrentUser
            ? 'You'
            : (msg.sender_name || (role === 'helper' ? 'Peer Helper' : 'Seeker'));

        // Day divider (only when the backend provides a full timestamp)
        if (msg.sent_datetime_iso) {
            const day = new Date(msg.sent_datetime_iso).toDateString();
            if (this.lastRenderedDay !== day) {
                this.lastRenderedDay = day;
                this.appendToConversation(this.buildDayDivider(msg.sent_datetime_iso));
            }
        }

        const div = document.createElement('div');
        div.className = `message ${role}`;
        div.dataset.id = msg.id;
        div.dataset.senderId = String(msg.sender_id ?? '');
        if (msg.sent_datetime_iso) div.dataset.at = msg.sent_datetime_iso;
        div.innerHTML = `
            <strong class="sender-name">${this.escapeHtml(senderName)}</strong>
            <div class="text">${this.escapeHtml(msg.message)}</div>
            <span class="time">${this.formatTime(msg)}</span>
        `;
        this.reactions.decorate(div, isCurrentUser);
        this.appendToConversation(div);
        this.reactions.update(msg.id, msg.reactions || []);
        if (this.ended) this.reactions.lock();

        if (this.isNearBottom()) {
            this.scrollToBottom();
        }
    }

    // A finished call shown in the conversation ("Missed call", "Call declined", "Voice call 4m 12s"),
    // placed by time so both people can see how many calls were missed or declined.
    renderCall(call) {
        if (!call || call.id == null || this.renderedIds.has(call.id)) return;
        this.renderedIds.add(call.id);
        const el = document.createElement('div');
        el.className = `call-record call-record--${String(call.kind || 'ended').replace(/[^a-z_]/g, '')}`;
        el.dataset.id = call.id;
        el.dataset.at = call.at;
        const seconds = Number.isFinite(call.duration) ? call.duration : null;
        const length = seconds === null ? '' : (seconds >= 60 ? `${Math.floor(seconds / 60)}m ${seconds % 60}s` : `${seconds}s`);
        const time = this.formatTime({ sent_datetime_iso: call.at });
        el.innerHTML = `
            <span class="call-record__icon" aria-hidden="true"><svg viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M22 16.9v3a2 2 0 0 1-2.2 2 19.8 19.8 0 0 1-8.6-3.1 19.5 19.5 0 0 1-6-6A19.8 19.8 0 0 1 2.1 4.2 2 2 0 0 1 4.1 2h3a2 2 0 0 1 2 1.7c.1.9.4 1.8.7 2.7a2 2 0 0 1-.5 2.1L8 9.8a16 16 0 0 0 6 6l1.3-1.3a2 2 0 0 1 2.1-.4c.9.3 1.8.6 2.7.7a2 2 0 0 1 1.7 2z"/></svg></span>
            <span class="call-record__text"><strong>${this.escapeHtml(call.label)}</strong><span>${length ? this.escapeHtml(length) + ', ' : ''}${this.escapeHtml(time)}</span></span>
        `;
        const at = Date.parse(call.at);
        const later = Number.isNaN(at) ? null : [...this.messagesContainer.querySelectorAll('[data-at]')]
            .find((node) => node !== el && Date.parse(node.dataset.at) > at);
        if (later) this.messagesContainer.insertBefore(el, later);
        else this.messagesContainer.appendChild(el);
        if (this.isNearBottom()) this.scrollToBottom();
    }

    buildDayDivider(iso) {
        const divider = document.createElement('div');
        divider.className = 'date-divider';
        divider.innerHTML = `<span>${this.escapeHtml(this.dayLabel(iso))}</span>`;
        return divider;
    }

    sendMessage() {
        if (this.ended || this.deadlineReached) return;
        const message = this.messageInput.value.trim();
        if (!message) return;

        // The server clears the typing signal when the message is saved.
        this.stopTyping(false);
        this.setInputDisabled(true);

        fetch('/api/chat/send', {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
                'Accept': 'application/json',
                'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.content,
            },
            body: JSON.stringify({ session_id: this.sessionId, message }),
        })
            .then((response) => response.json())
            .then((data) => {
                if (data.success) {
                    this.messageInput.value = '';
                    // Render locally so the sender gets instant feedback, even if
                    // the websocket is momentarily unavailable. Echo will re-append
                    // the same message with the same id, which the dedup guard skips.
                    this.renderMessage(data.message);
                } else {
                    this.checkSessionStatus();
                    alert(data.error || 'Could not send the message. Please try again.');
                }
            })
            .catch(() => alert('Network error — could not send the message.'))
            .finally(() => {
                this.setInputDisabled(false);
                this.messageInput.focus();
            });
    }

    // ─────────────────────────── Session ended ───────────────────────────

    handleSessionEnded(event) {
        if (event.session_id != null && String(event.session_id) !== String(this.sessionId)) return;
        if (this.ended) return;
        this.ended = true;
        this.reactions?.lock();
        clearInterval(this.statusInterval);
        clearInterval(this.timerInterval);
        clearInterval(this.messageInterval);
        this.setInputDisabled(true);
        this.showTyping(false);

        const endedBy = event.ended_by || 'the other party';
        const message = event.message || `The session has been ended by ${endedBy}.`;

        this.showEndedOverlay(message);

        // Give the user a moment to read the notice, then move them along:
        // seeker → evaluation page, helper → session notes.
        const url = this.safePath(this.currentUserRole === 'helper'
            ? (event.helper_redirect || `/helper/session/${this.sessionId}/notes`)
            : (event.seeker_redirect || `/session/evaluation?session_id=${this.sessionId}`));

        setTimeout(() => {
            window.location.href = url;
        }, 3000);
    }

    showEndedOverlay(message) {
        const existing = document.getElementById('sessionEndedOverlay');
        if (existing) existing.remove();

        const overlay = document.createElement('div');
        overlay.id = 'sessionEndedOverlay';
        overlay.style.cssText = [
            'position:fixed',
            'inset:0',
            'z-index:9999',
            'background:rgba(22,59,45,0.55)',
            'backdrop-filter:blur(6px)',
            'display:flex',
            'align-items:center',
            'justify-content:center',
            'padding:20px',
        ].join(';');

        overlay.innerHTML = `
            <div style="background:#ffffff;border-radius:20px;padding:32px 28px;max-width:420px;width:100%;text-align:center;box-shadow:0 20px 60px rgba(0,0,0,0.25);">
                <div style="width:64px;height:64px;border-radius:50%;background:#FEF2F2;display:flex;align-items:center;justify-content:center;font-size:26px;margin:0 auto 16px;">${uiIcon('hand', '')}</div>
                <h3 style="margin:0 0 8px;font-size:18px;font-weight:800;color:#163B2D;">Session Ended</h3>
                <p style="margin:0 0 20px;font-size:14px;color:#6B7280;line-height:1.6;">${this.escapeHtml(message)}</p>
                <p style="margin:0;font-size:13px;color:#9CA3AF;">Redirecting you…</p>
            </div>
        `;

        document.body.appendChild(overlay);
    }

    // ─────────────────────────── Typing indicator ───────────────────────────

    // Live updates carry typing as a whisper. The server keeps a short-lived
    // copy too, so the other person still sees it through polling when
    // live updates are not running.
    emitTyping() {
        if (this.ended) return;
        this.channel?.whisper('typing', { typing: true });
        if (Date.now() - this.typingSentAt > 2500) {
            this.typingSentAt = Date.now();
            this.postTyping(true);
        }
        clearTimeout(this.typingTimeout);
        this.typingTimeout = setTimeout(() => this.stopTyping(), 1500);
    }

    stopTyping(notifyServer = true) {
        clearTimeout(this.typingTimeout);
        this.channel?.whisper('typing', { typing: false });
        if (this.typingSentAt && notifyServer) this.postTyping(false);
        this.typingSentAt = 0;
    }

    postTyping(typing) {
        fetch('/api/chat/typing', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json', 'Accept': 'application/json',
                'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.content },
            body: JSON.stringify({ session_id: this.sessionId, typing }),
        }).catch(() => { /* Typing is a courtesy signal; never interrupt the chat. */ });
    }

    applyPeerTyping(value) {
        if (typeof value === 'boolean') this.showTyping(value);
    }

    // New messages always go above a visible typing indicator.
    appendToConversation(node) {
        const indicator = this.typingIndicator;
        const before = indicator && this.peerTypingVisible && indicator.parentNode === this.messagesContainer ? indicator : null;
        this.messagesContainer.insertBefore(node, before);
    }

    showTyping(visible) {
        if (!this.typingIndicator) return;
        // Hide by itself if the other person leaves without a "stopped" signal.
        clearTimeout(this.peerTypingHide);
        if (visible) this.peerTypingHide = setTimeout(() => this.showTyping(false), 7000);
        if (visible === this.peerTypingVisible) return;
        this.peerTypingVisible = visible;

        if (visible) {
            if (this.typingLabel) {
                this.typingLabel.textContent = `${this.peerName} is typing`;
            }
            // Keep the indicator at the bottom, below the newest messages.
            this.messagesContainer.appendChild(this.typingIndicator);
            this.typingIndicator.style.display = 'flex';
            this.scrollToBottom();
        } else {
            this.typingIndicator.style.display = 'none';
        }
    }

    // ─────────────────────────── Helpers ───────────────────────────

    isCurrentUser(msg) {
        return String(msg.sender_id) === this.currentUserId
            || (msg.sender_id == null && msg.sender_role === this.currentUserRole);
    }

    roleFor(msg, isCurrentUser) {
        if (isCurrentUser) return this.currentUserRole;
        if (msg.sender_role === 'seeker' || msg.sender_role === 'helper') return msg.sender_role;
        return this.currentUserRole === 'helper' ? 'seeker' : 'helper';
    }

    removeEmptyState() {
        if (this.emptyState) {
            this.emptyState.remove();
            this.emptyState = null;
        }
    }

    setInputDisabled(disabled) {
        this.messageInput.disabled = disabled || this.ended || this.deadlineReached;
        this.sendButton.disabled = disabled || this.ended || this.deadlineReached;
    }

    isNearBottom() {
        return this.messagesContainer.scrollHeight
            - this.messagesContainer.scrollTop
            - this.messagesContainer.clientHeight < 120;
    }

    scrollToBottom() {
        this.messagesContainer.scrollTop = this.messagesContainer.scrollHeight;
    }

    formatTime(msg) {
        if (msg.sent_datetime_iso) {
            try {
                return new Date(msg.sent_datetime_iso).toLocaleTimeString([], {
                    hour: 'numeric',
                    minute: '2-digit',
                });
            } catch (e) { /* fall through */ }
        }
        return msg.sent_datetime || msg.time || '';
    }

    dayLabel(iso) {
        const date = new Date(iso);
        const today = new Date();
        const yesterday = new Date();
        yesterday.setDate(today.getDate() - 1);

        const same = (a, b) => a.toDateString() === b.toDateString();

        if (same(date, today)) return 'Today';
        if (same(date, yesterday)) return 'Yesterday';

        return date.toLocaleDateString([], {
            month: 'short',
            day: 'numeric',
            year: date.getFullYear() === today.getFullYear() ? undefined : 'numeric',
        });
    }

    escapeHtml(text) {
        const div = document.createElement('div');
        div.textContent = text ?? '';
        return div.innerHTML;
    }

    safePath(url, fallback = '/') {
        if (typeof url !== 'string' || !url.startsWith('/') || url.startsWith('//')) {
            return fallback;
        }

        return url;
    }

    // ─────────────────────────── Events ───────────────────────────

    bindEvents() {
        this.sendButton.addEventListener('click', () => this.sendMessage());
        this.messageInput.addEventListener('keydown', (e) => {
            if (e.key === 'Enter' && !e.shiftKey) {
                e.preventDefault();
                this.sendMessage();
            }
        });
        this.messageInput.addEventListener('input', () => this.emitTyping());
        this.messageInput.addEventListener('blur', () => this.stopTyping());
    }
}

document.addEventListener('DOMContentLoaded', function () {
    const sessionId = document.getElementById('sessionId')?.value;
    const currentUserId = document.getElementById('currentUserId')?.value;
    const currentUserRole = document.getElementById('currentUserRole')?.value;
    const peerName = document.getElementById('peerName')?.value;

    if (sessionId && currentUserId) {
        window.chatApp = new ChatApp(sessionId, currentUserId, currentUserRole, peerName);
    }
});
