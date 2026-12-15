const { test } = require('node:test');
const assert = require('node:assert/strict');
const fs = require('node:fs');
const vm = require('node:vm');

// Loads ChatApp in a sandbox with a fake clock, fetch and timers.
function room() {
    let now = 1_700_000_000_000;
    const requests = [], timers = [];
    const container = { children: [], appendChild(node) { this.children = this.children.filter(n => n !== node); this.children.push(node); node.parentNode = this; },
        insertBefore(node, before) { if (!before) return this.appendChild(node); this.children.splice(this.children.indexOf(before), 0, node); node.parentNode = this; } };
    const indicator = { style: { display: 'none' } };
    const context = vm.createContext({
        document: { addEventListener() {}, getElementById: () => null, querySelector: () => ({ content: 'csrf' }) },
        performance: { now: () => now }, Date: { now: () => now },
        fetch: (url, options) => { requests.push({ url, body: JSON.parse(options.body) }); return Promise.resolve({ ok: true }); },
        setTimeout: (fn, ms) => { timers.push({ fn, at: now + ms }); return timers.length; },
        clearTimeout: id => { if (timers[id - 1]) timers[id - 1].cleared = true; },
        clearInterval() {}, window: { dispatchEvent() {} },
        CustomEvent: class {},
    });
    vm.runInContext(fs.readFileSync('resources/js/ui-icon.js', 'utf8').replace('export function uiIcon', 'function uiIcon'), context);
    vm.runInContext(fs.readFileSync('resources/js/chat.js', 'utf8').replace(/^import .*;\r?\n/gm, ''), context);
    const app = Object.create(vm.runInContext('ChatApp.prototype', context));
    Object.assign(app, { sessionId: 17, peerName: 'Peer Helper', ended: false, channel: null, typingIndicator: indicator, typingSentAt: 0, peerTypingVisible: false,
        typingLabel: { textContent: '' }, messagesContainer: container, scrollToBottom() {} });
    const run = () => timers.filter(t => !t.cleared && !t.ran && t.at <= now).forEach(t => { t.ran = true; t.fn(); });
    return { app, requests, indicator, container, advance: ms => { now += ms; run(); } };
}

test('typing is sent to the server at most every few seconds and stops after a pause', () => {
    const { app, requests, advance } = room();
    app.emitTyping(); app.emitTyping(); advance(1000); app.emitTyping();
    assert.deepEqual(requests.map(r => r.body.typing), [true]);
    assert.equal(requests[0].url, '/api/chat/typing');
    assert.equal(requests[0].body.session_id, 17);
    advance(1600);
    assert.deepEqual(requests.map(r => r.body.typing), [true, false]);
});

test('the polled peer_typing value shows and hides the indicator, which also hides itself', () => {
    const { app, indicator, advance } = room();
    app.applyPeerTyping(true);
    assert.equal(indicator.style.display, 'flex');
    app.applyPeerTyping(false);
    assert.equal(indicator.style.display, 'none');
    app.applyPeerTyping(undefined);
    assert.equal(indicator.style.display, 'none');
    app.applyPeerTyping(true); advance(8000);
    assert.equal(indicator.style.display, 'none');
});

test('new messages go above a visible typing indicator', () => {
    const { app, container, indicator } = room();
    app.applyPeerTyping(true);
    const message = {};
    app.appendToConversation(message);
    assert.deepEqual(container.children, [message, indicator]);
});
