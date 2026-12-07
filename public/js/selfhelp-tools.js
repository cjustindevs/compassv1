/*
 * COMPASS self-help formats: breathing, grounding, muscle relaxation and guided practice players,
 * plus the checklist and guide interactions. Each player has three stages: start (optional "how do
 * you feel?"), run, and done ("how do you feel now?"). Nothing typed into a tool is sent anywhere;
 * finishing a tool marks the resource complete and checklist ticks are saved.
 */
(() => {
    'use strict';
    const reduced = matchMedia('(prefers-reduced-motion: reduce)').matches;
    const FEEL = ['Very tense', 'Tense', 'Okay', 'Calm', 'Very calm'];
    const fmt = (seconds) => `${Math.floor(seconds / 60)}:${String(Math.max(0, seconds) % 60).padStart(2, '0')}`;

    // Spoken cues (optional, per tool). public/js/calm-voice.js picks the most natural voice on the
    // device and remembers the person's choice; without it, fall back to the default voice.
    const voice = {
        on: false,
        say(text) {
            if (!this.on || !('speechSynthesis' in window)) return;
            if (window.CompassVoice) { window.CompassVoice.speak(text); return; }
            speechSynthesis.cancel();
            const u = new SpeechSynthesisUtterance(text);
            u.rate = 0.9;
            speechSynthesis.speak(u);
        },
        stop() { if ('speechSynthesis' in window) speechSynthesis.cancel(); },
    };
    window.addEventListener('pagehide', () => voice.stop());

    // Calming music (public/js/calm-music.js) can play together with the voice guide.
    let music = null;
    function musicPlayer() {
        const AudioCtx = window.AudioContext || window.webkitAudioContext;
        if (!music && AudioCtx && window.CompassCalmMusic) music = window.CompassCalmMusic.createPlayer(AudioCtx);
        return music;
    }
    window.addEventListener('pagehide', () => music?.stop());

    // A soft tone at each change, generated in the browser.
    let audio = null;
    function chime(freq = 528) {
        try {
            audio ||= new (window.AudioContext || window.webkitAudioContext)();
            const osc = audio.createOscillator(), gain = audio.createGain();
            osc.frequency.value = freq; osc.type = 'sine';
            gain.gain.setValueAtTime(0.0001, audio.currentTime);
            gain.gain.exponentialRampToValueAtTime(0.08, audio.currentTime + 0.03);
            gain.gain.exponentialRampToValueAtTime(0.0001, audio.currentTime + 0.6);
            osc.connect(gain).connect(audio.destination); osc.start(); osc.stop(audio.currentTime + 0.65);
        } catch { /* sound is optional */ }
    }
    const buzz = () => { if (navigator.vibrate) navigator.vibrate(20); };

    function shell(root) {
        const stages = Object.fromEntries([...root.querySelectorAll('[data-stage]')].map((el) => [el.dataset.stage, el]));
        const state = { before: null, after: null };
        const show = (name) => {
            Object.entries(stages).forEach(([key, el]) => { el.hidden = key !== name; });
            const target = stages[name]?.querySelector('[data-focus]') || stages[name];
            if (target) { target.setAttribute('tabindex', '-1'); target.focus({ preventScroll: true }); }
            root.scrollIntoView({ behavior: reduced ? 'auto' : 'smooth', block: 'start' });
        };
        root.querySelectorAll('[data-feel]').forEach((group) => {
            group.addEventListener('click', (event) => {
                const button = event.target.closest('button[data-value]');
                if (!button) return;
                group.querySelectorAll('button').forEach((b) => b.setAttribute('aria-pressed', String(b === button)));
                state[group.dataset.feel] = Number(button.dataset.value);
                if (group.dataset.feel === 'after') result();
            });
        });
        function result() {
            const out = root.querySelector('[data-result]');
            if (!out || state.after == null) return;
            const { before, after } = state;
            let text = 'Thank you for taking this time for yourself.', tone = 'better';
            if (before != null) {
                if (after > before) text = `You feel ${after - before > 1 ? 'much ' : ''}calmer than when you started (${FEEL[before - 1]} → ${FEEL[after - 1]}).`;
                else if (after === before) { text = 'About the same as before. That is okay; these skills grow with practice.'; tone = 'same'; }
                else { text = 'Still feeling tense? Try another tool below, or talk to someone in COMPASS.'; tone = 'worse'; }
            }
            out.textContent = text; out.dataset.tone = tone; out.hidden = false;
        }
        const finish = () => {
            voice.stop();
            show('done');
            if (typeof window.compassResourceDone === 'function') window.compassResourceDone();
        };
        root.querySelector('[data-again]')?.addEventListener('click', () => {
            state.after = null;
            root.querySelectorAll('[data-feel="after"] button').forEach((b) => b.setAttribute('aria-pressed', 'false'));
            const out = root.querySelector('[data-result]'); if (out) out.hidden = true;
            show('start');
        });
        root.querySelectorAll('[data-voice]').forEach((button) => {
            if (!('speechSynthesis' in window)) { button.hidden = true; return; }
            button.addEventListener('click', () => {
                voice.on = !voice.on;
                root.querySelectorAll('[data-voice]').forEach((b) => b.setAttribute('aria-pressed', String(voice.on)));
                if (!voice.on) voice.stop();
            });
        });
        if (!('speechSynthesis' in window)) root.querySelectorAll('[data-voice-picker]').forEach((el) => { el.hidden = true; });
        else window.CompassVoice?.bindPickers(root);
        root.querySelectorAll('[data-music]').forEach((button) => {
            if (!musicPlayer()) { button.hidden = true; return; }
            button.hidden = false;
            button.addEventListener('click', () => {
                const player = musicPlayer();
                const on = !player.playing;
                on ? player.start() : player.stop();
                root.querySelectorAll('[data-music]').forEach((b) => {
                    b.setAttribute('aria-pressed', String(on));
                    const label = b.querySelector('[data-music-label]');
                    if (label) label.textContent = on ? 'Stop music' : 'Calming music';
                });
            });
        });
        return { show, finish, stages };
    }

    // ── Breathing: choose a pattern and a length; the circle grows and shrinks with a countdown ──
    function breathing(root, config) {
        const ui = shell(root);
        const run = ui.stages.run;
        const circle = run.querySelector('[data-circle]'), phaseEl = run.querySelector('[data-phase]'), countEl = run.querySelector('[data-count]');
        const cyclesEl = run.querySelector('[data-cycles]'), leftEl = run.querySelector('[data-left]'), bar = run.querySelector('[data-bar]');
        const pauseBtn = run.querySelector('[data-pause]');
        let timer = null, paused = false, phase = 0, left = 0, total = 0, elapsed = 0, cycles = 0, pattern = null;
        const scales = { in: 1, hold: null, out: 0.55, rest: null };
        function enter(i) {
            phase = i;
            const [label, seconds, kind] = pattern.phases[i];
            left = seconds;
            phaseEl.textContent = label;
            countEl.textContent = String(left);
            if (scales[kind] != null) { circle.style.transitionDuration = reduced ? '0s' : `${seconds}s`; circle.style.transform = `scale(${scales[kind]})`; }
            voice.say(label);
            if (root.querySelector('[data-sound]')?.getAttribute('aria-pressed') === 'true') chime(kind === 'in' ? 528 : kind === 'out' ? 396 : 440);
            buzz();
        }
        function tick() {
            if (paused) return;
            elapsed += 1; left -= 1;
            leftEl.textContent = fmt(total - elapsed) + ' left';
            bar.style.width = Math.min(100, (elapsed / total) * 100) + '%';
            if (elapsed >= total) { stop(); ui.finish(); return; }
            if (left <= 0) {
                const next = (phase + 1) % pattern.phases.length;
                if (next === 0) { cycles += 1; cyclesEl.textContent = `${cycles} ${cycles === 1 ? 'breath' : 'breaths'}`; }
                enter(next);
            } else countEl.textContent = String(left);
        }
        function stop() { clearInterval(timer); timer = null; circle.style.transitionDuration = '0.6s'; circle.style.transform = 'scale(.55)'; }
        root.querySelector('[data-start]').addEventListener('click', () => {
            const key = root.querySelector('input[name="pattern"]:checked')?.value || config.pattern;
            pattern = config.patterns.find((p) => p.key === key) || config.patterns[0];
            total = Number(root.querySelector('input[name="minutes"]:checked')?.value || 1) * 60;
            elapsed = 0; cycles = 0; paused = false; cyclesEl.textContent = 'First breath';
            pauseBtn.textContent = 'Pause'; leftEl.textContent = fmt(total) + ' left'; bar.style.width = '0%';
            ui.show('run'); enter(0);
            clearInterval(timer); timer = setInterval(tick, 1000);
        });
        pauseBtn.addEventListener('click', () => { paused = !paused; pauseBtn.textContent = paused ? 'Resume' : 'Pause'; phaseEl.textContent = paused ? 'Paused' : pattern.phases[phase][0]; });
        run.querySelector('[data-stop]').addEventListener('click', () => { stop(); ui.finish(); });
        root.querySelector('[data-sound]')?.addEventListener('click', (e) => { const b = e.currentTarget; b.setAttribute('aria-pressed', String(b.getAttribute('aria-pressed') !== 'true')); });
    }

    // ── Grounding 5-4-3-2-1: one sense at a time; typed words stay on this device ──
    function grounding(root, config) {
        const ui = shell(root);
        const run = ui.stages.run;
        const dots = run.querySelector('[data-senses]'), icon = run.querySelector('[data-icon]'), ask = run.querySelector('[data-ask]');
        const hint = run.querySelector('[data-hint]'), items = run.querySelector('[data-items]'), next = run.querySelector('[data-next]');
        const iconHref = icon?.dataset.sprite || '';
        let index = 0;
        dots.innerHTML = config.senses.map(() => '<li></li>').join('');
        function render() {
            const sense = config.senses[index];
            [...dots.children].forEach((li, i) => { li.className = i < index ? 'is-done' : (i === index ? 'is-now' : ''); });
            icon.innerHTML = `<svg class="compass-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><use href="${iconHref}#${sense.icon}"></use></svg>`;
            ask.innerHTML = `Name <b>${sense.count}</b> ${sense.count === 1 ? 'thing' : 'things'} you can <b>${sense.sense.toUpperCase()}</b>`;
            hint.textContent = sense.hint;
            items.innerHTML = Array.from({ length: sense.count }, (_, i) => `<input type="text" maxlength="60" autocomplete="off" aria-label="${sense.sense} ${i + 1}" placeholder="${i + 1}.">`).join('');
            next.textContent = index === config.senses.length - 1 ? 'Finish' : 'Next sense';
            items.querySelector('input')?.focus({ preventScroll: true });
            voice.say(`Name ${sense.count} ${sense.count === 1 ? 'thing' : 'things'} you can ${sense.sense}. ${sense.hint}`);
        }
        items.addEventListener('keydown', (e) => {
            if (e.key !== 'Enter') return;
            e.preventDefault();
            const inputs = [...items.querySelectorAll('input')], at = inputs.indexOf(e.target);
            if (at < inputs.length - 1) inputs[at + 1].focus(); else next.click();
        });
        root.querySelector('[data-start]').addEventListener('click', () => { index = 0; ui.show('run'); render(); });
        next.addEventListener('click', () => { if (index < config.senses.length - 1) { index += 1; render(); } else ui.finish(); });
        run.querySelector('[data-stop]').addEventListener('click', () => ui.finish());
    }

    // ── Muscle relaxation: tense, release, next group; the dial counts down ──
    function relaxation(root, config) {
        const ui = shell(root);
        const run = ui.stages.run;
        const dial = run.querySelector('[data-dial]'), num = run.querySelector('[data-num]'), phaseEl = run.querySelector('[data-phase]');
        const groupEl = run.querySelector('[data-group]'), instr = run.querySelector('[data-instr]'), nextEl = run.querySelector('[data-next-group]');
        const list = run.querySelector('[data-list]'), pauseBtn = run.querySelector('[data-pause]');
        let g = 0, phase = 'tense', left = 0, timer = null, paused = false;
        list.innerHTML = config.groups.map((x) => `<li>${x.name.replace(/[<>&]/g, '')}</li>`).join('');
        function render() {
            const group = config.groups[g], total = phase === 'tense' ? config.tense : config.release;
            phaseEl.textContent = phase === 'tense' ? 'Tense' : 'Release';
            phaseEl.dataset.phase = phase;
            groupEl.textContent = group.name;
            instr.textContent = phase === 'tense' ? group.instruction.split(/,?\s*then\s+/i)[0] : 'Let go. Notice how it feels as the muscles soften.';
            num.textContent = String(left);
            dial.style.setProperty('--p', String(Math.round((1 - left / total) * 100)));
            nextEl.textContent = config.groups[g + 1] ? `Next: ${config.groups[g + 1].name}` : 'Last one';
            [...list.children].forEach((li, i) => { li.className = i < g ? 'is-done' : (i === g ? 'is-now' : ''); });
        }
        function enter(nextPhase) {
            phase = nextPhase;
            left = phase === 'tense' ? config.tense : config.release;
            render();
            voice.say(phase === 'tense' ? `${config.groups[g].name}. ${config.groups[g].instruction.split(/,?\s*then\s+/i)[0]}. Hold.` : 'And release.');
            buzz();
        }
        function tick() {
            if (paused) return;
            left -= 1;
            if (left > 0) { render(); return; }
            if (phase === 'tense') { enter('release'); return; }
            if (g < config.groups.length - 1) { g += 1; enter('tense'); } else { clearInterval(timer); ui.finish(); }
        }
        root.querySelector('[data-start]').addEventListener('click', () => {
            g = 0; paused = false; pauseBtn.textContent = 'Pause';
            ui.show('run'); enter('tense');
            clearInterval(timer); timer = setInterval(tick, 1000);
        });
        pauseBtn.addEventListener('click', () => { paused = !paused; pauseBtn.textContent = paused ? 'Resume' : 'Pause'; });
        run.querySelector('[data-skip]').addEventListener('click', () => { if (g < config.groups.length - 1) { g += 1; enter('tense'); } else { clearInterval(timer); ui.finish(); } });
        run.querySelector('[data-stop]').addEventListener('click', () => { clearInterval(timer); ui.finish(); });
    }

    // ── Guided practice: timed cues that move on by themselves ──
    function guided(root, config) {
        const ui = shell(root);
        const run = ui.stages.run;
        const title = run.querySelector('[data-cue-title]'), text = run.querySelector('[data-cue-text]');
        const bar = run.querySelector('[data-bar]'), leftEl = run.querySelector('[data-left]'), stepEl = run.querySelector('[data-step]');
        const pauseBtn = run.querySelector('[data-pause]');
        const cues = config.cues;
        const total = cues.reduce((s, c) => s + c.seconds, 0);
        let i = 0, left = 0, elapsed = 0, timer = null, paused = false;
        function enter(n) {
            i = n; left = cues[i].seconds;
            title.textContent = cues[i].title; text.textContent = cues[i].text;
            stepEl.textContent = `${i + 1} of ${cues.length}`;
            voice.say(cues[i].text);
        }
        function tick() {
            if (paused) return;
            left -= 1; elapsed += 1;
            leftEl.textContent = fmt(total - elapsed) + ' left';
            bar.style.width = Math.min(100, (elapsed / total) * 100) + '%';
            if (left <= 0) { if (i < cues.length - 1) enter(i + 1); else { clearInterval(timer); ui.finish(); } }
        }
        root.querySelector('[data-start]').addEventListener('click', () => {
            elapsed = 0; paused = false; pauseBtn.textContent = 'Pause'; bar.style.width = '0%'; leftEl.textContent = fmt(total) + ' left';
            ui.show('run'); enter(0);
            clearInterval(timer); timer = setInterval(tick, 1000);
        });
        pauseBtn.addEventListener('click', () => { paused = !paused; pauseBtn.textContent = paused ? 'Resume' : 'Pause'; if (paused) voice.stop(); });
        run.querySelector('[data-skip]').addEventListener('click', () => {
            elapsed += left; left = 0;
            if (i < cues.length - 1) enter(i + 1); else { clearInterval(timer); ui.finish(); }
        });
        run.querySelector('[data-stop]').addEventListener('click', () => { clearInterval(timer); ui.finish(); });
    }

    // ── Checklist: ticks are saved for next time ──
    function checklist(root) {
        const boxes = [...root.querySelectorAll('input[type="checkbox"][data-key]')];
        const countEl = root.querySelector('[data-count]'), bar = root.querySelector('[data-bar]');
        const url = root.dataset.url, csrf = document.querySelector('meta[name="csrf-token"]')?.content;
        let timer = null;
        const render = () => {
            const done = boxes.filter((b) => b.checked).length;
            countEl.textContent = `${done} of ${boxes.length} done`;
            bar.style.width = (boxes.length ? done / boxes.length * 100 : 0) + '%';
        };
        const save = () => fetch(url, { method: 'POST', credentials: 'same-origin',
            headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': csrf },
            body: JSON.stringify({ checked: boxes.filter((b) => b.checked).map((b) => b.dataset.key) }) }).catch(() => {});
        boxes.forEach((b) => b.addEventListener('change', () => { render(); clearTimeout(timer); timer = setTimeout(save, 600); }));
        render();
    }

    // ── Guide: self-check reveals the tip; myth cards flip ──
    function guide(root) {
        const check = root.querySelector('[data-selfcheck]');
        if (check) {
            const tip = check.querySelector('[data-tip]'), count = check.querySelector('[data-tip-count]');
            check.addEventListener('change', () => {
                const n = check.querySelectorAll('input:checked').length;
                tip.hidden = n === 0;
                if (count) count.textContent = `You ticked ${n}.`;
            });
        }
        root.querySelectorAll('[data-myth]').forEach((card) => card.addEventListener('click', () => {
            const flipped = card.getAttribute('aria-pressed') !== 'true';
            card.setAttribute('aria-pressed', String(flipped));
            card.querySelector('span').textContent = flipped ? 'Fact' : 'Myth';
            card.querySelector('p').textContent = flipped ? card.dataset.fact : card.dataset.myth;
            card.querySelector('small').textContent = flipped ? 'Tap to see the myth' : 'Tap to see the fact';
        }));
    }

    const players = { breathing, grounding, relaxation, guided };
    document.querySelectorAll('[data-tool]').forEach((root) => {
        const config = JSON.parse(root.querySelector('[data-tool-config]')?.textContent || '{}');
        players[root.dataset.tool]?.(root, config);
    });
    document.querySelectorAll('[data-checklist]').forEach(checklist);
    document.querySelectorAll('[data-guide]').forEach(guide);
})();
