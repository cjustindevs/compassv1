// Collapsed sidebar helpers for every role sidebar and the Administrator sidebar:
//  - a label pops out next to an icon on hover or keyboard focus ("Pending Evaluations · 5"),
//  - every icon link keeps a spoken name even though its text is hidden in the rail,
//  - the collapse button always says whether it will expand or collapse.
(() => {
    if (window.__compassSidebarRail) return;
    window.__compassSidebarRail = true;

    const TARGETS = '.nav-item, .sidebar-toggle, .logout-btn, .sidebar-logout-button, .sidebar-user';

    function start() {
        const rails = [...document.querySelectorAll('#sidebar, #adminSidebar')];
        if (!rails.length) return;

        const tip = document.createElement('div');
        tip.className = 'rail-tip';
        tip.id = 'railTip';
        tip.setAttribute('role', 'tooltip');
        tip.hidden = true;
        document.body.appendChild(tip);
        let current = null;

        const collapsed = (rail) => rail.classList.contains('collapsed')
            || (rail.id === 'sidebar' && document.documentElement.classList.contains('sidebar-collapsed-preload'));
        const text = (node) => (node?.textContent || '').replace(/\s+/g, ' ').trim();

        function labelFor(el, rail) {
            if (el.matches('.sidebar-toggle')) return collapsed(rail) ? 'Expand sidebar' : 'Collapse sidebar';
            if (el.matches('.sidebar-user')) {
                return [text(el.querySelector('.user-name')), text(el.querySelector('.user-role'))].filter(Boolean).join(' · ');
            }
            const name = text(el.querySelector('.nav-text, .logout-text')) || el.dataset.railLabel || el.getAttribute('aria-label') || '';
            const badge = el.querySelector('.nav-badge');
            const count = badge && !badge.hidden && badge.style.display !== 'none' ? text(badge) : '';
            return count && count !== '0' ? `${name} · ${count}` : name;
        }

        function show(el, rail) {
            if (!collapsed(rail) || window.innerWidth <= 768) return hide();
            const label = labelFor(el, rail);
            if (!label) return hide();
            current = el;
            tip.textContent = label;
            const box = el.getBoundingClientRect();
            tip.style.top = `${Math.round(box.top + box.height / 2)}px`;
            tip.style.left = `${Math.round(rail.getBoundingClientRect().right + 10)}px`;
            tip.hidden = false;
            el.setAttribute('aria-describedby', tip.id);
        }

        function hide() {
            current?.removeAttribute('aria-describedby');
            current = null;
            tip.hidden = true;
        }

        rails.forEach((rail) => {
            // Spoken names: the visible text is hidden in the rail, so keep it on the link itself.
            // The rail label replaces the slow native tooltip (title), which would show a second label.
            rail.querySelectorAll('.nav-item').forEach((item) => {
                const name = text(item.querySelector('.nav-text'));
                if (name && !item.hasAttribute('aria-label')) item.setAttribute('aria-label', name);
                if (item.title) { item.dataset.railLabel = item.title; item.removeAttribute('title'); }
            });
            const toggle = rail.querySelector('.sidebar-toggle');
            toggle?.removeAttribute('title');
            const syncToggle = () => {
                if (!toggle || window.innerWidth <= 768) return;
                const isCollapsed = collapsed(rail);
                toggle.setAttribute('aria-expanded', String(!isCollapsed));
                toggle.setAttribute('aria-label', isCollapsed ? 'Expand sidebar' : 'Collapse sidebar');
            };
            new MutationObserver(() => { syncToggle(); if (!collapsed(rail)) hide(); })
                .observe(rail, { attributes: true, attributeFilter: ['class'] });
            syncToggle();

            rail.addEventListener('pointerover', (event) => {
                const el = event.target.closest(TARGETS);
                if (el && rail.contains(el)) show(el, rail);
            });
            rail.addEventListener('pointerleave', hide);
            rail.addEventListener('focusin', (event) => {
                const el = event.target.closest(TARGETS);
                if (el && el.matches(':focus-visible')) show(el, rail);
            });
            rail.addEventListener('focusout', hide);
            rail.addEventListener('click', hide);
            // The menu has no visible scrollbar; fade its bottom edge while more items are below.
            const nav = rail.querySelector('.sidebar-nav');
            if (nav) {
                // A visible "More" button as well, because the fade alone was easy to miss (QA Dec 7).
                const moreBtn = document.createElement('button');
                moreBtn.type = 'button';
                moreBtn.className = 'sidebar-more';
                moreBtn.hidden = true;
                moreBtn.innerHTML = '<span>More</span><svg viewBox="0 0 24 24" width="14" height="14" aria-hidden="true"><path d="M6 9l6 6 6-6" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"/></svg>';
                moreBtn.setAttribute('aria-label', 'Show more menu items');
                moreBtn.addEventListener('click', () => nav.scrollBy({ top: nav.clientHeight * 0.8, behavior: matchMedia('(prefers-reduced-motion: reduce)').matches ? 'auto' : 'smooth' }));
                nav.after(moreBtn);
                const more = () => {
                    const below = nav.scrollTop + nav.clientHeight < nav.scrollHeight - 2;
                    nav.toggleAttribute('data-more', below);
                    moreBtn.hidden = !below;
                };
                nav.addEventListener('scroll', () => { hide(); more(); }, { passive: true });
                window.addEventListener('resize', more);
                new MutationObserver(more).observe(rail, { attributes: true, attributeFilter: ['class'] });
                if (typeof ResizeObserver !== 'undefined') new ResizeObserver(more).observe(nav);
                more();
            }
        });
        document.addEventListener('keydown', (event) => { if (event.key === 'Escape') hide(); });
        window.addEventListener('resize', hide);
    }

    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', start, { once: true });
    else start();
})();
