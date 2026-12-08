/*
 * COMPASS sounds: a soft two-note chime for new messages and notifications,
 * a gentle ringtone for an incoming voice call, and a quiet ringback for the
 * caller. Generated with Web Audio, so no sound files are downloaded.
 *
 * Browsers only allow sound after the person has clicked or typed on the
 * page, so the first interaction unlocks audio; before that, sounds are
 * skipped silently. Usage: window.compassSounds.chime(),
 * window.compassSounds.ring('incoming' | 'ringback'), window.compassSounds.stopRing(),
 * window.compassSounds.callEnd('ended' | 'problem') when a call finishes.
 *
 * Each person can turn sounds off in Settings > Sounds, per device: "messages" (chimes for
 * messages and notifications) and "calls" (ringtone, ringback and end tones). The choice is kept
 * in localStorage as compass-sounds-messages / compass-sounds-calls = 'true' | 'false'.
 */
(function () {
    if (window.compassSounds) return;
    const AudioCtx = window.AudioContext || window.webkitAudioContext;
    let ctx = null;
    let unlocked = false;
    let lastChime = 0;
    let ringTimer = null;
    let ringKind = null;

    const KEYS = { messages: 'compass-sounds-messages', calls: 'compass-sounds-calls' };
    const read = (key) => { try { return window.localStorage.getItem(key); } catch (e) { return null; } };
    const write = (key, value) => { try { window.localStorage.setItem(key, value); } catch (e) { /* this page load only */ } };
    // The Admin "In-app sounds" switch saved under its own key before; carry an old choice over once.
    if (read(KEYS.messages) === null && read('compass-admin-in-app-sounds') !== null) write(KEYS.messages, read('compass-admin-in-app-sounds'));
    const enabled = (kind) => read(KEYS[kind]) !== 'false';

    const context = () => {
        if (!AudioCtx) return null;
        if (!ctx) {
            try { ctx = new AudioCtx(); } catch (e) { return null; }
        }
        return ctx;
    };
    const unlock = () => {
        const audio = context();
        if (!audio) return;
        if (audio.state === 'suspended') audio.resume().catch(() => {});
        unlocked = true;
    };
    ['pointerdown', 'keydown', 'touchstart'].forEach((type) => window.addEventListener(type, unlock, { capture: true, passive: true }));

    const tone = (freq, start, duration, volume, type) => {
        const audio = context();
        if (!audio || audio.state !== 'running') return;
        const osc = audio.createOscillator();
        const gain = audio.createGain();
        const at = audio.currentTime + start;
        osc.type = type || 'sine';
        osc.frequency.value = freq;
        gain.gain.setValueAtTime(0, at);
        gain.gain.linearRampToValueAtTime(volume, at + 0.015);
        gain.gain.exponentialRampToValueAtTime(0.001, at + duration);
        osc.connect(gain).connect(audio.destination);
        osc.start(at);
        osc.stop(at + duration + 0.05);
    };

    const chime = () => {
        const now = Date.now();
        if (!unlocked || !enabled('messages') || now - lastChime < 1500) return;
        lastChime = now;
        tone(880, 0, 0.25, 0.14);
        tone(1318.5, 0.12, 0.4, 0.14);
    };

    const patterns = {
        // Incoming call: a short four-note phrase every 1.6 s.
        incoming: { every: 1600, play: () => [659.3, 784, 987.8, 784].forEach((f, i) => tone(f, i * 0.16, 0.35, 0.13, 'triangle')) },
        // Caller waiting: one soft double tone every 3 s.
        ringback: { every: 3000, play: () => { tone(440, 0, 0.9, 0.05); tone(480, 0, 0.9, 0.05); } },
    };

    const stopRing = () => {
        clearInterval(ringTimer);
        ringTimer = null;
        ringKind = null;
    };
    const ring = (kind) => {
        const pattern = patterns[kind];
        if (!pattern || !enabled('calls')) return stopRing();
        if (ringKind === kind) return;
        stopRing();
        ringKind = kind;
        pattern.play();
        ringTimer = setInterval(pattern.play, pattern.every);
        // Never ring forever: calls time out long before this.
        setTimeout(() => { if (ringKind === kind) stopRing(); }, 60000);
    };

    // Call finished: a soft falling pair of notes when a call ends normally, and three short low
    // tones when it was declined, missed or failed, so the difference can be heard.
    let lastEnd = 0;
    const callEnd = (kind) => {
        stopRing();
        const now = Date.now();
        if (!unlocked || !enabled('calls') || now - lastEnd < 1500) return;
        lastEnd = now;
        if (kind === 'problem') {
            [0, 0.3, 0.6].forEach((at) => { tone(415.3, at, 0.22, 0.1, 'triangle'); tone(349.2, at, 0.22, 0.06); });
        } else {
            tone(659.3, 0, 0.3, 0.12, 'triangle');
            tone(440, 0.2, 0.5, 0.12, 'triangle');
        }
    };

    // Settings > Sounds switches ([data-sound-setting="messages" | "calls"]). Turning one on plays a sample.
    const bindSettings = () => {
        document.querySelectorAll('input[data-sound-setting]').forEach((input) => {
            const kind = input.getAttribute('data-sound-setting');
            if (!KEYS[kind] || input.dataset.soundBound) return;
            input.dataset.soundBound = 'true';
            input.checked = enabled(kind);
            input.addEventListener('change', () => {
                write(KEYS[kind], String(input.checked));
                const status = input.closest('[data-sound-settings]')?.querySelector('[data-sound-status]');
                const name = kind === 'calls' ? 'Call sounds' : 'Message and notification sounds';
                if (status) status.textContent = `${name} are ${input.checked ? "on" : "off"} for this device.`;
                if (!input.checked) { if (kind === 'calls') stopRing(); return; }
                unlock();
                const sample = () => {
                    if (kind === 'calls') { tone(659.3, 0, 0.35, 0.13, 'triangle'); tone(784, 0.16, 0.35, 0.13, 'triangle'); tone(987.8, 0.32, 0.35, 0.13, 'triangle'); }
                    else { tone(880, 0, 0.25, 0.14); tone(1318.5, 0.12, 0.4, 0.14); }
                };
                const audio = context();
                if (audio && audio.state !== 'running') audio.resume().then(sample).catch(() => {});
                else sample();
            });
        });
    };
    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', bindSettings, { once: true });
    else bindSettings();

    window.addEventListener('pagehide', stopRing);
    window.compassSounds = { chime, ring, stopRing, callEnd, enabled, bindSettings };
})();
