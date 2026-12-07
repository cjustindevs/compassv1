/*
 * Sensitive-page guard. Websites cannot block phone cameras or every capture
 * tool, so this discourages capture and records attempts:
 *  - Print Screen / Mac screenshot keys: blur, best-effort clipboard clear, notice, log.
 *  - Window loses focus or tab is hidden: blur (often catches snipping tools), not logged.
 *  - No selecting, copying, dragging or right-clicking page text (form fields still work).
 *  - Printing shows a blank page with a notice; Ctrl+P and the print dialog are logged.
 *  - Optional faint watermark with the viewer's name, role and the time.
 */
(function () {
    'use strict';

    var REPEAT_MS = 30000;

    function screenshotKind(event) {
        var key = event.key || '';
        if (key === 'PrintScreen' || event.code === 'PrintScreen') return 'screenshot_key';
        // macOS: Cmd+Shift+3/4/5; Windows: Win+Shift+S (when the browser sees it).
        if (event.metaKey && event.shiftKey && ['3', '4', '5', 's', 'S'].indexOf(key) !== -1) return 'screenshot_key';
        if ((event.ctrlKey || event.metaKey) && !event.shiftKey && !event.altKey && (key === 'p' || key === 'P')) return 'print';
        return null;
    }

    function isEditable(element) {
        return !!(element && element.closest && element.closest('input, textarea, select, [contenteditable=""], [contenteditable="true"]'));
    }

    function escapeXml(text) {
        return String(text).replace(/[&<>"']/g, function (c) {
            return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c];
        });
    }

    function watermarkImage(text) {
        var svg = '<svg xmlns="http://www.w3.org/2000/svg" width="460" height="230">'
            + '<text x="230" y="120" text-anchor="middle" transform="rotate(-20 230 115)" font-family="Arial, sans-serif" font-size="14" fill="#6b7280" fill-opacity="0.13">'
            + escapeXml(text) + '</text></svg>';
        return 'url("data:image/svg+xml;charset=utf-8,' + encodeURIComponent(svg) + '")';
    }

    if (typeof module === 'object' && module.exports) {
        module.exports = { screenshotKind: screenshotKind, isEditable: isEditable, watermarkImage: watermarkImage };
    }
    if (typeof document === 'undefined') return;

    function start() {
        var marker = document.querySelector('[data-sensitive-guard]');
        if (!marker || marker.dataset.started) return;
        marker.dataset.started = '1';

        var region = (marker.dataset.region && document.querySelector(marker.dataset.region)) || marker.parentElement || document.body;
        region.setAttribute('data-sensitive-region', '');

        var printNotice = document.createElement('div');
        printNotice.className = 'sensitive-print-notice';
        printNotice.textContent = 'This page has private session information and cannot be printed.';
        region.insertBefore(printNotice, region.firstChild);

        if (marker.dataset.watermark) {
            var mark = document.createElement('div');
            mark.className = 'sensitive-watermark';
            mark.setAttribute('aria-hidden', 'true');
            mark.style.backgroundImage = watermarkImage(marker.dataset.watermark);
            document.body.appendChild(mark);
        }

        var notice = document.createElement('div');
        notice.className = 'sensitive-guard-notice';
        notice.setAttribute('role', 'status');
        notice.setAttribute('aria-live', 'polite');
        notice.hidden = true;
        document.body.appendChild(notice);

        var noticeTimer = null;
        var unblurTimer = null;
        var lastReported = {};

        function notify() {
            notice.textContent = marker.dataset.notice || 'Screenshots and copying are not allowed on this page.';
            notice.hidden = false;
            clearTimeout(noticeTimer);
            noticeTimer = setTimeout(function () { notice.hidden = true; }, 5000);
        }

        function report(action) {
            if (!marker.dataset.logUrl || !window.fetch) return;
            var now = Date.now();
            if (lastReported[action] && now - lastReported[action] < REPEAT_MS) return;
            lastReported[action] = now;
            fetch(marker.dataset.logUrl, {
                method: 'POST',
                credentials: 'same-origin',
                keepalive: true,
                headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': marker.dataset.csrf || '', 'X-Requested-With': 'XMLHttpRequest' },
                body: JSON.stringify({ action: action, context: marker.dataset.context })
            }).catch(function () {});
        }

        function hide() { region.classList.add('is-sensitive-hidden'); }
        function show() { region.classList.remove('is-sensitive-hidden'); }
        function visibleAgain() { if (!document.hidden && document.hasFocus()) show(); }

        function screenshot() {
            hide();
            notify();
            report('screenshot_key');
            try {
                if (navigator.clipboard && navigator.clipboard.writeText) navigator.clipboard.writeText(' ').catch(function () {});
            } catch (e) { /* best effort only */ }
            clearTimeout(unblurTimer);
            unblurTimer = setTimeout(visibleAgain, 2500);
        }

        function printAttempt() { notify(); report('print'); }

        document.addEventListener('keydown', function (event) {
            var kind = screenshotKind(event);
            if (kind === 'screenshot_key') screenshot();
            else if (kind === 'print') printAttempt();
        }, true);
        // Windows only sends keyup for Print Screen.
        document.addEventListener('keyup', function (event) {
            if (screenshotKind(event) === 'screenshot_key') screenshot();
        }, true);
        window.addEventListener('beforeprint', printAttempt);

        function blockCopy(event) {
            if (isEditable(document.activeElement)) return;
            var selection = document.getSelection ? document.getSelection() : null;
            if (!selection || selection.isCollapsed) return;
            var node = selection.anchorNode;
            var element = node && (node.nodeType === 1 ? node : node.parentElement);
            if ((element && region.contains(element)) || (selection.containsNode && selection.containsNode(region, true))) {
                event.preventDefault();
                notify();
                report('copy');
            }
        }
        document.addEventListener('copy', blockCopy, true);
        document.addEventListener('cut', blockCopy, true);

        region.addEventListener('contextmenu', function (event) {
            if (isEditable(event.target) || (event.target.closest && event.target.closest('a[href]'))) return;
            event.preventDefault();
        });
        region.addEventListener('dragstart', function (event) {
            if (!isEditable(event.target)) event.preventDefault();
        });

        window.addEventListener('blur', function () {
            setTimeout(function () {
                var active = document.activeElement;
                if (active && active.tagName === 'IFRAME') return; // focus moved into an embedded frame on this page
                if (!document.hasFocus()) hide();
            }, 0);
        });
        window.addEventListener('focus', function () { clearTimeout(unblurTimer); show(); });
        document.addEventListener('visibilitychange', function () {
            if (document.hidden) hide();
            else visibleAgain();
        });
    }

    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', start);
    else start();
})();
