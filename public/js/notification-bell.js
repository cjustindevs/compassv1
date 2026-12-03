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
})();
