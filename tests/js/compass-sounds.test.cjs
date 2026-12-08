const test = require('node:test');
const assert = require('node:assert/strict');
const fs = require('node:fs');
const vm = require('node:vm');
const path = require('node:path');

// Loads public/js/compass-sounds.js with a fake browser that counts the tones it plays.
function load(stored = {}) {
    const store = { ...stored };
    const played = [];
    const listeners = {};
    const inputs = [];
    class FakeContext {
        constructor() { this.state = 'running'; this.currentTime = 0; this.destination = {}; }
        resume() { this.state = 'running'; return Promise.resolve(); }
        createOscillator() { return { type: '', frequency: {}, connect: (g) => g, start() { played.push(this.frequency.value); }, stop() {} }; }
        createGain() { return { gain: { setValueAtTime() {}, linearRampToValueAtTime() {}, exponentialRampToValueAtTime() {} }, connect: (d) => d }; }
    }
    const window = {
        AudioContext: FakeContext,
        localStorage: { getItem: (k) => (k in store ? store[k] : null), setItem: (k, v) => { store[k] = String(v); } },
        addEventListener: (type, fn) => { listeners[type] = fn; },
    };
    const document = { readyState: 'complete', querySelectorAll: () => inputs, addEventListener() {} };
    vm.runInNewContext(fs.readFileSync(path.join(__dirname, '../../public/js/compass-sounds.js'), 'utf8'),
        { window, document, setInterval: () => 1, clearInterval() {}, setTimeout: () => 2, Date, Promise, String });
    listeners.pointerdown(); // a click unlocks audio
    return { sounds: window.compassSounds, played, store, inputs, document };
}

test('sounds play by default and stop when switched off for this device', () => {
    const on = load();
    on.sounds.chime(); on.sounds.ring('incoming'); on.sounds.callEnd('problem');
    assert.ok(on.played.length >= 8);

    const quiet = load({ 'compass-sounds-messages': 'false', 'compass-sounds-calls': 'false' });
    quiet.sounds.chime(); quiet.sounds.ring('incoming'); quiet.sounds.callEnd('problem');
    assert.equal(quiet.played.length, 0);

    const callsOnly = load({ 'compass-sounds-messages': 'false' });
    callsOnly.sounds.chime();
    assert.equal(callsOnly.played.length, 0);
    callsOnly.sounds.callEnd('ended');
    assert.equal(callsOnly.played.length, 2);
});

test('an old Admin "In-app sounds" off is carried over', () => {
    const r = load({ 'compass-admin-in-app-sounds': 'false' });
    assert.equal(r.store['compass-sounds-messages'], 'false');
    r.sounds.chime();
    assert.equal(r.played.length, 0);
});

test('settings switches show the saved choice and save changes', () => {
    const r = load({ 'compass-sounds-calls': 'false' });
    const handlers = {};
    const make = (kind) => ({ dataset: {}, checked: true, getAttribute: () => kind, addEventListener: (t, fn) => { handlers[kind] = fn; }, closest: () => null });
    const messages = make('messages'), calls = make('calls');
    r.inputs.push(messages, calls);
    r.sounds.bindSettings();
    assert.equal(messages.checked, true);
    assert.equal(calls.checked, false);
    messages.checked = false; handlers.messages();
    assert.equal(r.store['compass-sounds-messages'], 'false');
    calls.checked = true; handlers.calls();
    assert.equal(r.store['compass-sounds-calls'], 'true');
});
