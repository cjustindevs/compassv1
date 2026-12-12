/*
 * Notification bell in the top-right corner. Headers that reserve a spot ([data-notification-slot],
 * for example the Seeker home header and the phone app bar) get the bell there; pages without a
 * visible spot get a slim bar at the top of the main content with the bell on the right. Admin pages
 * render the bell in their own header. The unread count refreshes every 45 seconds while the page is
 * visible, when the window regains focus, and when live notices arrive.
 */
(() => {
    'use strict';
    const meta = document.querySelector('meta[name="compass-bell"]');
    if (!meta) return;
    const cfg = JSON.parse(meta.content);
    const sprite = document.querySelector('meta[name="compass-icon-sprite"]')?.content || '';

    const makeBell = () => {
        const a = document.createElement('a');
        a.className = 'ui-bell';
        a.href = cfg.url;
        a.title = 'Notifications';
        a.dataset.notificationBell = '';
        a.dataset.countUrl = cfg.countUrl;
        a.innerHTML = `<svg class="compass-icon" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false"><use href="${sprite}#bell"></use></svg>`
            + '<span class="ui-bell-count" data-bell-count hidden></span>';
        return a;
    };

    // Reserved header spots first.
    document.querySelectorAll('[data-notification-slot]').forEach((slot) => {
        if (!slot.querySelector('[data-notification-bell]')) slot.appendChild(makeBell());
    });

    // Fallback: a slim bar at the top of the main content, shown only when no header bell is visible.
    let bar = null;
    const main = document.querySelector('.main-content > .workspace-content, .main-content');
    const slotBells = () => [...document.querySelectorAll('[data-notification-slot] [data-notification-bell]')];
    if (main && !document.querySelector('.admin-header')) {
        bar = document.createElement('div');
        bar.className = 'ui-bellbar';
        bar.appendChild(makeBell());
        main.prepend(bar);
    }
    const placeBar = () => {
        if (!bar) return;
        bar.hidden = slotBells().some((b) => b.offsetParent !== null);
    };

    const bells = () => [...document.querySelectorAll('[data-notification-bell]')];
    function render(count) {
        bells().forEach((bell) => {
            const badge = bell.querySelector('[data-bell-count]');
            if (badge) { badge.hidden = count < 1; badge.textContent = count > 99 ? '99+' : String(count); }
            bell.setAttribute('aria-label', count ? `Notifications, ${count} unread` : 'Notifications');
            bell.classList.toggle('has-unread', count > 0);
        });
    }
    async function refresh() {
        if (document.hidden) return;
        try {
            const response = await fetch(cfg.countUrl, { credentials: 'same-origin', headers: { Accept: 'application/json' } });
            if (response.ok) render(Number((await response.json()).count) || 0);
        } catch { /* the next check will try again */ }
    }

    render(Number(cfg.count) || 0);
    placeBar();
    let resizeTimer = null;
    window.addEventListener('resize', () => { clearTimeout(resizeTimer); resizeTimer = setTimeout(placeBar, 150); });
    setInterval(refresh, 45000);
    document.addEventListener('visibilitychange', () => { if (!document.hidden) refresh(); });
    window.addEventListener('compass:notifications-changed', (event) => render(Number(event.detail?.count) || 0));
    window.addEventListener('focus', refresh);

    /*
     * Helpers and Seekers (QA Dec 12): the bell opens a small dropdown of recent notifications on the
     * current page, so an open chat is never interrupted. "View all notifications" opens the full page.
     * If a notification is opened while a chat message is half typed, the draft is kept for this tab and
     * put back when the person returns to the chat.
     */
    const DRAFT_KEY = 'compass-chat-draft:' + location.pathname;
    const chatInput = () => document.querySelector('#messageInput');
    const input = chatInput();
    if (input && !input.value) {
        try {
            const saved = sessionStorage.getItem(DRAFT_KEY);
            if (saved) { input.value = saved; input.dispatchEvent(new Event('input', { bubbles: true })); }
            sessionStorage.removeItem(DRAFT_KEY);
        } catch { /* storage unavailable */ }
    }
    if (!cfg.dropdown || !cfg.recentUrl) return;

    const keepDraft = () => {
        const field = chatInput();
        try { if (field && field.value.trim()) sessionStorage.setItem(DRAFT_KEY, field.value); } catch { /* storage unavailable */ }
    };
    const csrf = document.querySelector('meta[name="csrf-token"]')?.content || '';
    const panel = document.createElement('section');
    panel.className = 'ui-bell-panel';
    panel.id = 'compassBellPanel';
    panel.hidden = true;
    panel.setAttribute('aria-label', 'Recent notifications');
    panel.innerHTML = '<header class="ui-bell-panel__head"><h2>Notifications</h2><span data-bell-panel-unread></span></header>'
        + '<div class="ui-bell-panel__body" data-bell-panel-body aria-live="polite"></div>'
        + `<a class="ui-bell-panel__all" href="${cfg.url}">View all notifications</a>`;
    document.body.appendChild(panel);
    const body = panel.querySelector('[data-bell-panel-body]');
    panel.querySelector('.ui-bell-panel__all').addEventListener('click', keepDraft);
    let opener = null;

    const text = (value) => { const span = document.createElement('span'); span.textContent = value ?? ''; return span.innerHTML; };
    function place() {
        if (!opener) return;
        const rect = opener.getBoundingClientRect();
        if (window.innerWidth <= 600) { panel.style.left = '12px'; panel.style.right = '12px'; }
        else { panel.style.left = 'auto'; panel.style.right = Math.max(12, window.innerWidth - rect.right) + 'px'; }
        panel.style.top = Math.round(rect.bottom + 8) + 'px';
    }
    async function load() {
        body.innerHTML = '<p class="ui-bell-panel__note">Loading…</p>';
        try {
            const response = await fetch(cfg.recentUrl, { credentials: 'same-origin', headers: { Accept: 'application/json' } });
            if (!response.ok) throw new Error('failed');
            const data = await response.json();
            render(Number(data.unread) || 0);
            panel.querySelector('[data-bell-panel-unread]').textContent = data.unread ? `${data.unread} unread` : 'All caught up';
            if (!data.items.length) { body.innerHTML = '<p class="ui-bell-panel__note">No notifications yet.</p>'; return; }
            body.innerHTML = '<ul class="ui-bell-panel__list">' + data.items.map((item) => `<li>
                <a class="ui-bell-item${item.read ? '' : ' is-unread'}" href="${item.link ? text(item.link) : text(cfg.url)}" data-read-url="${text(item.read_url)}" data-read="${item.read ? '1' : '0'}">
                    <span class="ui-bell-item__dot" aria-hidden="true"></span>
                    <span class="ui-bell-item__copy"><strong>${text(item.title)}</strong>${item.message ? `<span>${text(item.message)}</span>` : ''}<small>${text(item.time)}${item.read ? '' : ' · Unread'}</small></span>
                </a></li>`).join('') + '</ul>';
        } catch {
            body.innerHTML = `<p class="ui-bell-panel__note">Notifications could not load. <a href="${cfg.url}">Open the notifications page</a>.</p>`;
        }
    }
    function close(returnFocus) {
        if (panel.hidden) return;
        panel.hidden = true;
        bells().forEach((bell) => bell.setAttribute('aria-expanded', 'false'));
        if (returnFocus && opener) opener.focus();
    }
    function open(bell) {
        opener = bell;
        bells().forEach((b) => b.setAttribute('aria-expanded', String(b === bell)));
        panel.hidden = false;
        place();
        load();
    }
    const wire = (bell) => {
        bell.setAttribute('aria-haspopup', 'true');
        bell.setAttribute('aria-expanded', 'false');
        bell.setAttribute('aria-controls', panel.id);
        bell.addEventListener('click', (event) => {
            if (event.ctrlKey || event.metaKey || event.shiftKey || event.button === 1) return;
            event.preventDefault();
            if (!panel.hidden && opener === bell) close(false); else open(bell);
        });
    };
    bells().forEach(wire);

    body.addEventListener('click', (event) => {
        const item = event.target.closest('.ui-bell-item');
        if (!item) return;
        keepDraft();
        if (item.dataset.read === '0' && item.dataset.readUrl) {
            event.preventDefault();
            const go = () => { location.href = item.href; };
            fetch(item.dataset.readUrl, { method: 'POST', credentials: 'same-origin', keepalive: true,
                headers: { Accept: 'application/json', 'X-CSRF-TOKEN': csrf } }).finally(go);
        }
    });
    document.addEventListener('click', (event) => {
        if (panel.hidden || panel.contains(event.target) || event.target.closest('[data-notification-bell]')) return;
        close(false);
    });
    document.addEventListener('keydown', (event) => { if (event.key === 'Escape') close(true); });
    window.addEventListener('resize', place);
    window.addEventListener('scroll', place, { passive: true });
})();
