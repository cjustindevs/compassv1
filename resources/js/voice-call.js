import '../css/voice-call.css';
import Echo from 'laravel-echo';
import Pusher from 'pusher-js';
import { VoiceCallClient, PROBLEM_OUTCOMES } from './voice-call-client.mjs';

// The connection-details panel is gone; a small alert appears only while the call has a connection problem.
const PROBLEM_STATES = ['reconnecting', 'failed', 'unavailable'];
function watchConnectionProblems(root) {
    const alert = root.querySelector('[data-voice-alert]');
    const text = root.querySelector('[data-voice-alert-text]');
    const status = root.querySelector('[data-voice-status]');
    const retry = root.querySelector('[data-voice-retry]');
    if (!alert || typeof MutationObserver === 'undefined') return;
    const sync = () => {
        const problem = PROBLEM_STATES.includes(root.getAttribute('data-voice-state')) || (retry && !retry.hidden);
        alert.hidden = !problem;
        if (problem && text && status) text.textContent = status.textContent;
    };
    const observer = new MutationObserver(sync);
    observer.observe(root, { attributes: true, attributeFilter: ['data-voice-state'] });
    if (retry) observer.observe(retry, { attributes: true, attributeFilter: ['hidden'] });
    if (status) observer.observe(status, { childList: true, characterData: true, subtree: true });
    sync();
}

// Ringtone for an incoming call and a quiet ringback while the caller waits. When a call on this
// page finishes, an end tone plays (a different one for declined, missed or failed calls) and the
// chat is told so the call record appears in the conversation.
const CALL_STATES = ['ringing', 'incoming', 'connecting', 'connected', 'reconnecting'];
function watchRinging(root) {
    if (typeof MutationObserver === 'undefined') return;
    let previous = root.getAttribute('data-voice-state');
    const sync = () => {
        const state = root.getAttribute('data-voice-state');
        if (state === 'incoming') window.compassSounds?.ring('incoming');
        else if (state === 'ringing') window.compassSounds?.ring('ringback');
        else window.compassSounds?.stopRing();
        if (CALL_STATES.includes(previous) && ['ended', 'failed'].includes(state)) {
            const outcome = root.getAttribute('data-voice-outcome') || state;
            window.compassSounds?.callEnd?.(PROBLEM_OUTCOMES.includes(outcome) ? 'problem' : 'ended');
            window.dispatchEvent(new CustomEvent('compass:voice-call-finished', { detail: { outcome } }));
        }
        previous = state;
    };
    new MutationObserver(sync).observe(root, { attributes: true, attributeFilter: ['data-voice-state'] });
    sync();
}

function initialize() {
    document.querySelectorAll('[data-voice-call]').forEach(root => {
        let client, config;
        try {
            config = JSON.parse(root.querySelector('[data-voice-config]').textContent);
            const csrf = document.querySelector('meta[name="csrf-token"]').content;
            client = new VoiceCallClient(root,config,{window,document,navigator,RTCPeerConnection:window.RTCPeerConnection,
                MediaStream:window.MediaStream,AbortController:window.AbortController,csrf,fetch:window.fetch.bind(window),
                AudioContext:window.AudioContext || window.webkitAudioContext,MediaRecorder:window.MediaRecorder,
                setInterval:window.setInterval.bind(window),clearInterval:window.clearInterval.bind(window),
                setTimeout:window.setTimeout.bind(window),clearTimeout:window.clearTimeout.bind(window)});
        } catch {
            root.setAttribute('data-voice-state','unavailable');
            root.querySelector('[data-voice-title]').textContent = 'Call controls could not start';
            root.querySelector('[data-voice-status]').textContent = 'Reload this page in Safari or Chrome. Your messages remain available.';
            return;
        }
        watchConnectionProblems(root);
        watchRinging(root);
        const toggle = document.querySelector('[data-voice-toggle]');
        toggle?.addEventListener?.('click', () => { root.hidden = !root.hidden; toggle.setAttribute('aria-expanded',String(!root.hidden)); });
        const consent = root.querySelector('[data-voice-consent]'), consentDialog = root.querySelector('[data-voice-consent-dialog]');
        consent?.addEventListener?.('click', async () => {
            if (config.role === 'seeker') { if (!consentDialog.open) consentDialog.showModal(); return; }
            consent.disabled = true;
            try { const result = await client.request('requestConsent', {}); client.message(result.message); }
            catch (error) { client.message(error.message, 'unavailable'); }
            finally { consent.disabled = false; }
        });
        root.querySelector('[data-voice-consent-cancel]')?.addEventListener?.('click', () => consentDialog.close());
        root.querySelector('[data-voice-consent-save]')?.addEventListener?.('click', async event => {
            const error = root.querySelector('[data-voice-consent-error]');
            if (!root.querySelector('[data-voice-consent-check]').checked) { error.textContent = 'Confirm voice consent to enable calls.'; return; }
            if (!root.querySelector('[data-voice-recording-check]')?.checked) { error.textContent = 'Voice calls are recorded. Agree to the recording, or keep using messages.'; return; }
            event.target.disabled = true; error.textContent = '';
            try { await client.request('consent', {voice_participation:true, voice_recording:true}); consentDialog.close(); client.poll(); }
            catch (issue) { error.textContent = issue.message; }
            finally { event.target.disabled = false; }
        });
        // Helper: agree to the recording once per session; the agree tap also starts (or answers) the call.
        const agreement = root.querySelector('[data-voice-agreement-dialog]');
        if (agreement) {
            let answering = false;
            const check = root.querySelector('[data-voice-agreement-check]');
            const save = root.querySelector('[data-voice-agreement-save]');
            const label = root.querySelector('[data-voice-agreement-label]');
            // The main button stays off until the box is ticked, and says whether it calls or answers.
            const sync = () => { if (save) save.disabled = !check?.checked; };
            check?.addEventListener?.('change', () => { sync(); root.querySelector('[data-voice-agreement-error]').textContent = ''; });
            client.onAgreementNeeded = accept => {
                answering = accept;
                root.querySelector('[data-voice-agreement-error]').textContent = '';
                if (label) label.textContent = accept ? 'Agree and answer' : 'Agree and call';
                sync();
                if (!agreement.open) agreement.showModal();
            };
            root.querySelector('[data-voice-agreement-cancel]')?.addEventListener?.('click', () => agreement.close());
            root.querySelector('[data-voice-agreement-save]')?.addEventListener?.('click', () => {
                if (!root.querySelector('[data-voice-agreement-check]').checked) { root.querySelector('[data-voice-agreement-error]').textContent = 'Agree that this call is recorded to continue.'; return; }
                agreement.close();
                client.agreeAndBegin(answering);
            });
        }
        if (!config.socket.key) { client.connect(null); return; }
        try {
            const pusher = new Pusher(config.socket.key,{cluster:'mt1',wsHost:config.socket.host || window.location.hostname,
                wsPort:config.socket.port,wssPort:config.socket.port,forceTLS:config.socket.secure,enabledTransports:['ws','wss'],
                disableStats:true,channelAuthorization:{endpoint:'/broadcasting/auth',transport:'ajax',headers:{'X-CSRF-TOKEN':document.querySelector('meta[name="csrf-token"]').content}}});
            client.connect(new Echo({broadcaster:'reverb',client:pusher}));
        } catch {
            if (!client.interval) client.connect(null);
            client.transportFailed('The realtime connection could not start. Checking the secure call connection.');
        }
    });
}
if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded',initialize,{once:true});
else initialize();
