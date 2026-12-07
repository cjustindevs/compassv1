// Spoken guidance for self-help. Browsers ship many voices and the default is often the most
// robotic one (e.g. "Microsoft David" on Windows), so pick the most natural English voice the
// device has and let the person choose another. The choice is remembered on this device.
(function () {
    'use strict';

    var KEY = 'compass.selfhelp.voice';

    function score(voice) {
        var name = String(voice.name || '').toLowerCase();
        var lang = String(voice.lang || '').toLowerCase().replace('_', '-');
        if (lang.indexOf('en') !== 0) return -1;
        var s = 0;
        if (/natural|neural/.test(name)) s += 60;
        else if (/online/.test(name)) s += 45;
        if (/google/.test(name)) s += 35;
        if (/enhanced|premium/.test(name)) s += 15;
        if (/\b(aria|jenny|emma|ava|ana|michelle|libby|sonia|maisie|natasha|rosa|samantha|allison|serena|karen|moira|tessa|susan|kate|zoe|fiona)\b/.test(name)) s += 20;
        // Novelty voices (macOS "Bells", "Zarvox", ...) are never offered.
        if (/(novelty|whisper|bells|bad news|good news|bubbles|cellos|organ|trinoids|zarvox|jester|superstar|boing|wobble)/.test(name)) return -1;
        if (/\b(david|mark|hazel|george|fred|albert|junior)\b/.test(name) && !/natural|online|neural/.test(name)) s -= 10;
        if (lang === 'en-ph') s += 8;
        else if (lang === 'en-us' || lang === 'en-gb' || lang === 'en-au') s += 4;
        return Math.max(0, s);
    }

    function englishVoices(voices) {
        return (voices || []).filter(function (v) { return score(v) >= 0; })
            .sort(function (a, b) { return score(b) - score(a) || String(a.name).localeCompare(String(b.name)); });
    }

    function pickVoice(voices, preferredName) {
        if (preferredName) {
            for (var i = 0; i < (voices || []).length; i++) if (voices[i].name === preferredName) return voices[i];
        }
        return englishVoices(voices)[0] || null;
    }

    var REGIONS = { 'en-us': 'US', 'en-gb': 'UK', 'en-au': 'Australia', 'en-ph': 'Philippines', 'en-in': 'India', 'en-ca': 'Canada', 'en-ie': 'Ireland', 'en-nz': 'New Zealand', 'en-za': 'South Africa', 'en-sg': 'Singapore' };

    // "Microsoft Aria Online (Natural) - English (United States)" -> "Aria · US · natural"
    function friendlyName(voice) {
        var raw = String(voice.name || 'Voice');
        var natural = /natural|neural|online|enhanced|premium/i.test(raw);
        var name = raw.replace(/^(Microsoft|Google|Apple)\s+/i, '')
            .replace(/\s*-\s*English.*$/i, '')
            .replace(/\s*\((Natural|Enhanced|Premium)\)/ig, '')
            .replace(/\s+Online\b/i, '')
            .replace(/\s+Desktop\b/i, '')
            .trim() || raw;
        var lang = String(voice.lang || '').toLowerCase().replace('_', '-');
        var region = REGIONS[lang] && name.toUpperCase().indexOf(REGIONS[lang].toUpperCase()) === -1 ? ' · ' + REGIONS[lang] : '';
        return name + region + (natural ? ' · natural' : '');
    }

    var api = { score: score, englishVoices: englishVoices, pickVoice: pickVoice, friendlyName: friendlyName };
    if (typeof module === 'object' && module.exports) module.exports = api;
    if (typeof window === 'undefined' || !('speechSynthesis' in window)) return;

    var listeners = [];
    function saved() { try { return localStorage.getItem(KEY) || ''; } catch (e) { return ''; } }
    function voices() { return englishVoices(speechSynthesis.getVoices()); }
    function current() { return pickVoice(speechSynthesis.getVoices(), saved()); }

    speechSynthesis.addEventListener && speechSynthesis.addEventListener('voiceschanged', function () {
        listeners.forEach(function (fn) { fn(); });
    });

    api.voices = voices;
    api.current = current;
    api.onChange = function (fn) { listeners.push(fn); };
    api.choose = function (name) { try { localStorage.setItem(KEY, name); } catch (e) { /* private mode */ } };
    // Speak calmly: a little slower than normal, natural pitch.
    api.speak = function (text, options) {
        options = options || {};
        try {
            speechSynthesis.cancel();
            var u = new SpeechSynthesisUtterance(text);
            var v = current();
            if (v) {
                try { u.voice = v; u.lang = v.lang; } catch (e) { /* keep the default voice */ }
            }
            u.rate = options.rate || 0.88;
            u.pitch = 1;
            if (options.onend) { u.onend = options.onend; u.onerror = options.onend; }
            speechSynthesis.speak(u);
            return u;
        } catch (e) {
            // Speech is optional: never let it stop the exercise.
            if (options.onend) options.onend();
            return null;
        }
    };
    api.stop = function () { speechSynthesis.cancel(); };
    // Fill any <select data-voice-choice> on the page; changing it plays a short sample.
    api.bindPickers = function (scope) {
        var selects = Array.prototype.slice.call((scope || document).querySelectorAll('select[data-voice-choice]'));
        if (!selects.length) return;
        function fill() {
            var list = voices(), now = current();
            selects.forEach(function (select) {
                var wrap = select.closest('[data-voice-picker]') || select;
                wrap.hidden = list.length < 2;
                select.innerHTML = '';
                list.forEach(function (v) {
                    var o = document.createElement('option');
                    o.value = v.name; o.textContent = friendlyName(v);
                    if (now && v.name === now.name) o.selected = true;
                    select.appendChild(o);
                });
            });
        }
        selects.forEach(function (select) {
            select.addEventListener('change', function () {
                api.choose(select.value);
                selects.forEach(function (other) { other.value = select.value; });
                api.speak('Hello. Let us take a slow, easy breath together.');
            });
        });
        fill();
        api.onChange(fill);
    };
    window.CompassVoice = api;
})();
