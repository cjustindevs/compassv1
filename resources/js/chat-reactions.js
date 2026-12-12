import '../css/chat-reactions.css';
import { REACTIONS, REACTION_GROUPS, QUICK_REACTIONS } from './chat-reaction-list';

/**
 * Chat reactions (P-DAF faces) for the Seeker and Helper chat rooms.
 *
 * Each message gets a smile button (shown on hover or focus; always shown on touch screens) and,
 * on touch screens, press-and-hold. The picker shows six quick faces and a + for all of them.
 * Reactions sit as chips on the bubble's lower edge; yours has a purple ring and a click removes it.
 * One reaction per person per message. Reactions make no sound and send no notification.
 * The faces come from the inline sprite in partials/chat-reactions-sprite.blade.php.
 */
const byId = new Map(REACTIONS.map((r) => [r.id, r]));
const SMILE = '<svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" aria-hidden="true" focusable="false"><circle cx="12" cy="12" r="9"/><path d="M8.5 14.5c1 1.3 2.2 2 3.5 2s2.5-.7 3.5-2"/><path d="M9 9.5h.01M15 9.5h.01" stroke-width="2.6"/></svg>';
const PLUS = '<svg viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" aria-hidden="true" focusable="false"><path d="M12 5v14M5 12h14"/></svg>';

export function reactionFace(id, size) {
    return `<svg class="rx-face" viewBox="0 0 64 64" width="${size}" height="${size}" aria-hidden="true" focusable="false"><use href="#crx-rx-${id}" width="64" height="64"></use></svg>`;
}

export class ChatReactions {
    constructor(app) {
        this.app = app;
        this.state = new Map();
        // When this person last changed a message's reaction, so an older refresh can't put back stale chips.
        this.changedAt = new Map();
        this.locked = false;
        this.openFor = null;
        this.picker = this.buildPicker();
        document.addEventListener('pointerdown', (event) => {
            if (!this.picker.hidden && !this.picker.contains(event.target) && !event.target.closest('.msg-react-btn')) this.close();
        });
        document.addEventListener('keydown', (event) => { if (event.key === 'Escape' && !this.picker.hidden) this.close(true); });
        window.addEventListener('resize', () => this.close());
        app.messagesContainer?.addEventListener('scroll', () => this.close(), { passive: true });
    }

    get mine() { return String(this.app.currentUserId); }

    buildPicker() {
        const picker = document.createElement('div');
        picker.className = 'rx-picker';
        picker.hidden = true;
        picker.setAttribute('role', 'dialog');
        picker.setAttribute('aria-label', 'React to this message');
        const quick = QUICK_REACTIONS.map((id) => `<button type="button" class="rx-btn" data-rx="${id}" aria-label="${byId.get(id).name}" title="${byId.get(id).name}">${reactionFace(id, 36)}</button>`).join('');
        const groups = REACTION_GROUPS.map((name, g) => `<h3>${name}</h3><div class="rx-grid">${REACTIONS.filter((r) => r.group === g)
            .map((r) => `<button type="button" class="rx-cell" data-rx="${r.id}" aria-label="${r.name}" title="${r.name}">${reactionFace(r.id, 36)}<span>${r.name}</span></button>`).join('')}</div>`).join('');
        picker.innerHTML = `<div class="rx-quick">${quick}<button type="button" class="rx-more" aria-label="More reactions" title="More reactions" aria-expanded="false">${PLUS}</button></div><div class="rx-all" hidden>${groups}</div>`;
        picker.addEventListener('click', (event) => {
            const more = event.target.closest('.rx-more');
            if (more) {
                const all = picker.querySelector('.rx-all');
                all.hidden = !all.hidden;
                more.setAttribute('aria-expanded', String(!all.hidden));
                this.place();
                return;
            }
            const pick = event.target.closest('[data-rx]');
            if (pick && this.openFor) {
                const messageId = this.openFor.dataset.id;
                this.close(true);
                this.send(messageId, pick.dataset.rx);
            }
        });
        document.body.appendChild(picker);
        return picker;
    }

    /** Adds the react button, the chip row and press-and-hold to a freshly rendered message bubble. */
    decorate(div, isMine) {
        div.classList.toggle('is-mine', !!isMine);
        const button = document.createElement('button');
        button.type = 'button';
        button.className = 'msg-react-btn';
        button.setAttribute('aria-label', 'React to this message');
        button.title = 'React';
        button.setAttribute('aria-haspopup', 'dialog');
        button.innerHTML = SMILE;
        button.addEventListener('click', (event) => { event.stopPropagation(); this.toggle(div, button); });
        const chips = document.createElement('div');
        chips.className = 'msg-reactions';
        chips.hidden = true;
        chips.addEventListener('click', (event) => {
            const chip = event.target.closest('[data-rx]');
            if (chip && !this.locked) this.send(div.dataset.id, chip.dataset.rx);
        });
        div.append(button, chips);

        let hold = null;
        const cancel = () => { clearTimeout(hold); hold = null; };
        div.addEventListener('touchstart', (event) => {
            if (this.locked || event.target.closest('.msg-reactions, .msg-react-btn')) return;
            cancel();
            hold = setTimeout(() => { hold = null; this.open(div, button); navigator.vibrate?.(10); }, 450);
        }, { passive: true });
        ['touchend', 'touchmove', 'touchcancel'].forEach((name) => div.addEventListener(name, cancel, { passive: true }));
        div.addEventListener('contextmenu', (event) => { if (this.openFor === div) event.preventDefault(); });
    }

    /** Re-draws a message's chips from the server's list of {user_id, reaction}. `since`: when that list was requested. */
    update(messageId, reactions, since = null) {
        if (messageId == null || !Array.isArray(reactions)) return;
        const key = String(messageId);
        if (since != null && (this.changedAt.get(key) ?? -1) > since) return;
        this.state.set(key, reactions.filter((r) => byId.has(r.reaction)));
        const div = this.app.messagesContainer?.querySelector(`.message[data-id="${CSS.escape(key)}"]`);
        const chips = div?.querySelector('.msg-reactions');
        if (!chips) return;
        const list = this.state.get(key);
        const grouped = [];
        list.forEach((r) => {
            let entry = grouped.find((g) => g.reaction === r.reaction);
            if (!entry) grouped.push(entry = { reaction: r.reaction, users: [] });
            entry.users.push(String(r.user_id));
        });
        chips.innerHTML = grouped.map((g) => {
            const face = byId.get(g.reaction);
            const mine = g.users.includes(this.mine);
            const who = g.users.map((u) => (u === this.mine ? 'You' : this.app.peerName)).join(' and ');
            const label = `${who} reacted ${face.name}${mine ? '. Click to remove yours.' : ''}`;
            return `<button type="button" class="msg-reaction-chip${mine ? ' is-mine' : ''}" data-rx="${g.reaction}" aria-label="${this.app.escapeHtml(label)}" title="${this.app.escapeHtml(label)}"${this.locked ? ' disabled' : ''}>${reactionFace(g.reaction, 22)}${g.users.length > 1 ? `<span>${g.users.length}</span>` : ''}</button>`;
        }).join('');
        chips.hidden = grouped.length === 0;
        div.classList.toggle('has-reactions', grouped.length > 0);
        if (div === this.openFor) this.markMine();
    }

    toggle(div, button) {
        if (this.openFor === div && !this.picker.hidden) this.close(true);
        else this.open(div, button);
    }

    open(div, button) {
        if (this.locked) return;
        this.openFor?.classList.remove('rx-open');
        this.openFor = div;
        this.opener = button;
        div.classList.add('rx-open');
        this.picker.querySelector('.rx-all').hidden = true;
        this.picker.querySelector('.rx-more').setAttribute('aria-expanded', 'false');
        this.markMine();
        this.picker.hidden = false;
        this.place();
        this.picker.querySelector('.rx-btn')?.focus({ preventScroll: true });
    }

    markMine() {
        const current = (this.state.get(String(this.openFor?.dataset.id)) || []).find((r) => String(r.user_id) === this.mine)?.reaction;
        this.picker.querySelectorAll('[data-rx]').forEach((b) => {
            const on = b.dataset.rx === current;
            b.classList.toggle('is-mine', on);
            b.setAttribute('aria-pressed', String(on));
        });
    }

    place() {
        if (!this.openFor || this.picker.hidden) return;
        const rect = this.openFor.getBoundingClientRect();
        const box = this.picker.getBoundingClientRect();
        const margin = 8;
        let top = rect.top - box.height - margin;
        if (top < margin) top = Math.min(window.innerHeight - box.height - margin, rect.bottom + margin);
        let left = this.openFor.classList.contains('is-mine') ? rect.right - box.width : rect.left;
        left = Math.max(margin, Math.min(left, window.innerWidth - box.width - margin));
        this.picker.style.top = `${Math.max(margin, top)}px`;
        this.picker.style.left = `${left}px`;
    }

    close(returnFocus = false) {
        if (this.picker.hidden) return;
        this.picker.hidden = true;
        this.openFor?.classList.remove('rx-open');
        if (returnFocus) this.opener?.focus({ preventScroll: true });
        this.openFor = null;
    }

    lock() {
        this.locked = true;
        this.close();
        this.app.messagesContainer?.classList.add('reactions-locked');
        this.app.messagesContainer?.querySelectorAll('.msg-reaction-chip').forEach((chip) => { chip.disabled = true; });
    }

    async send(messageId, reaction) {
        if (this.locked || !messageId) return;
        this.changedAt.set(String(messageId), performance.now());
        try {
            const response = await fetch('/api/chat/react', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    Accept: 'application/json',
                    'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.content || '',
                },
                body: JSON.stringify({ message_id: Number(messageId), reaction }),
            });
            const data = await response.json().catch(() => ({}));
            if (!response.ok) {
                window.showToast?.(data.error || 'The reaction could not be saved. Try again.', 'warning');
                return;
            }
            this.changedAt.set(String(data.message_id), performance.now());
            this.update(data.message_id, data.reactions);
        } catch (_) {
            window.showToast?.('The reaction could not be saved. Check your connection and try again.', 'warning');
        }
    }
}
