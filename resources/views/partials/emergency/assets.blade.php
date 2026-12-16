<style>
.ec-status { display: flex; flex-wrap: wrap; align-items: center; gap: 8px 16px; margin: 0 0 16px; font-size: 14px; }
.ec-pill { display: inline-flex; align-items: center; padding: 4px 12px; border-radius: 999px; font-weight: 700; font-size: 13px; }
.ec-pill.is-open { background: #fef2f2; color: #b91c1c; border: 1px solid #fecaca; }
.ec-pill.is-closed { background: #f1f5f9; color: #475569; border: 1px solid #e2e8f0; }
.ec-flash { display: flex; align-items: center; gap: 8px; margin: 0 0 12px; padding: 10px 14px; border-radius: 10px; background: #ecfdf3; border: 1px solid #bbe5cb; color: #0b4a2a; font-size: 14px; font-weight: 600; }
.ec-flash.is-error { background: #fef2f2; border-color: #fecaca; color: #991b1b; }
.ec-actions { display: grid; grid-template-columns: repeat(auto-fit, minmax(200px, 1fr)); gap: 10px; margin: 0 0 16px; }
.ec-action { display: flex; align-items: flex-start; gap: 10px; min-height: 64px; padding: 12px 14px; border: 1px solid #dfe7e2; border-radius: 12px; background: #fff; color: #1f2937; font: inherit; text-align: left; text-decoration: none; cursor: pointer; transition: border-color .15s, background .15s; }
.ec-action:hover { border-color: #04803f; background: #f6fcf8; }
.ec-action:focus-visible { outline: 3px solid #267cce; outline-offset: 2px; }
.ec-action > svg { flex: none; margin-top: 2px; color: #04803f; }
.ec-action span { display: grid; gap: 2px; min-width: 0; }
.ec-action strong { font-size: 14px; }
.ec-action small { font-size: 12px; color: #6b7280; }
.ec-action.is-primary { background: #04803f; border-color: #04803f; color: #fff; }
.ec-action.is-primary > svg, .ec-action.is-primary small { color: #e6f6ec; }
.ec-action.is-primary:hover { background: #036b35; }
.ec-action.is-danger > svg, .ec-action.is-danger strong { color: #b91c1c; }
.ec-action.is-danger:hover { border-color: #b91c1c; background: #fef2f2; }
.ec-log { list-style: none; margin: 8px 0 0; padding: 0; display: grid; gap: 10px; }
.ec-log li { display: flex; gap: 10px; align-items: flex-start; }
.ec-log-icon { display: inline-grid; place-items: center; flex: none; width: 28px; height: 28px; border-radius: 50%; background: #ecfdf3; color: #04803f; }
.ec-log li > span:last-child { display: grid; gap: 2px; min-width: 0; font-size: 14px; }
.ec-log-note { color: #374151; overflow-wrap: anywhere; }
.ec-log small { color: #6b7280; font-size: 12px; }
.ec-choices { border: 0; margin: 0 0 10px; padding: 0; display: grid; gap: 8px; }
.ec-layout { display: grid; grid-template-columns: minmax(0, 1fr) minmax(280px, 360px); gap: 16px; align-items: start; }
.ec-main, .ec-side { display: grid; gap: 16px; min-width: 0; }
.ec-layout .cm-card { margin: 0; }
.ec-timeline { list-style: none; margin: 8px 0 0; padding: 0; }
.ec-timeline li { position: relative; display: grid; gap: 2px; padding: 0 0 14px 24px; }
.ec-timeline li::before { content: ""; position: absolute; left: 5px; top: 14px; bottom: 0; width: 2px; background: #e5e7eb; }
.ec-timeline li:last-child::before { display: none; }
.ec-dot { position: absolute; left: 0; top: 4px; width: 12px; height: 12px; border-radius: 50%; border: 2px solid #cbd5e1; background: #fff; }
.ec-timeline li.is-done .ec-dot { background: #04803f; border-color: #04803f; }
.ec-timeline li.is-pending .ec-dot { border-color: #d97706; background: #fef3c7; }
.ec-step { font-size: 14px; font-weight: 600; color: #1f2937; }
.ec-timeline li.is-waiting .ec-step { color: #6b7280; font-weight: 500; }
.ec-when { font-size: 12px; color: #6b7280; }
.ec-hotlines { list-style: none; margin: 8px 0 0; padding: 0; display: grid; gap: 8px; }
.ec-hotlines li { display: flex; align-items: center; justify-content: space-between; gap: 12px; padding: 10px 12px; border: 1px solid #e5e7eb; border-radius: 10px; }
.ec-hotlines span { display: grid; min-width: 0; }
.ec-hotlines small { color: #6b7280; font-size: 12px; }
.ec-hotlines a { flex: none; font-weight: 700; font-size: 16px; color: #b91c1c; text-decoration: none; font-variant-numeric: tabular-nums; }
.ec-message fieldset { border: 0; margin: 8px 0; padding: 0; display: grid; gap: 8px; }
.ec-choice { display: flex; align-items: flex-start; gap: 10px; padding: 10px 12px; border: 1px solid #e5e7eb; border-radius: 10px; cursor: pointer; }
.ec-choice:has(input:checked) { border-color: #04803f; background: #f0fdf4; }
.ec-choice input[type="radio"] { flex: none; margin: 5px 0 0; accent-color: #04803f; }
.ec-choice span { display: grid; }
.ec-choice small { color: #6b7280; font-size: 12px; }
.ec-note textarea { width: 100%; border: 1px solid #d1d5db; border-radius: 10px; padding: 10px 12px; font: inherit; font-size: 15px; }
.ec-message .cm-button { margin-top: 8px; }
.ec-banner { display: flex; align-items: flex-start; gap: 10px; margin: 4px 0 16px; padding: 12px 14px; border-radius: 10px; background: #eff6ff; border: 1px solid #bfdbfe; color: #1e3a8a; font-size: 14px; }
.ec-banner > svg { flex: none; margin-top: 2px; }
.ec-facts { display: grid; grid-template-columns: repeat(auto-fit, minmax(200px, 1fr)); gap: 12px 24px; margin: 12px 0 0; }
.ec-facts div { display: grid; gap: 2px; min-width: 0; padding-bottom: 10px; border-bottom: 1px solid #eef2ef; }
.ec-facts dt { font-size: 12px; font-weight: 600; color: #6b7280; }
.ec-facts dd { margin: 0; font-size: 15px; color: #1f2937; overflow-wrap: anywhere; }
.ec-empty { color: #6b7280; font-style: italic; }
.ec-closed { margin: 16px 0 0; padding: 12px 14px; border-radius: 10px; background: #f1f5f9; color: #334155; font-size: 14px; }
.ec-open-page { margin: 16px 0 0; }
.ec-help { margin: 0 0 12px; color: #4b5563; font-size: 14px; }
.ec-reason { display: flex; align-items: flex-start; gap: 8px; margin: 0 0 12px; padding: 10px 12px; border-radius: 10px; background: #fffbeb; border: 1px solid #fde68a; color: #78350f; font-size: 14px; }
.ec-reason > svg { flex: none; margin-top: 2px; }
.ec-assign-actions { display: flex; flex-wrap: wrap; align-items: center; gap: 10px; }
.ec-assign-actions form { margin: 0; }
.ec-assign-actions .cm-button[disabled] { opacity: .55; cursor: not-allowed; }
@media (max-width: 960px) { .ec-layout { grid-template-columns: 1fr; } }
@media (max-width: 480px) { .ec-assign-actions > * , .ec-assign-actions .cm-button { width: 100%; } }
</style>
<script>
(() => {
    const since = document.querySelector('[data-ec-since]');
    if (since) {
        const start = new Date(since.dataset.ecSince).getTime();
        const tick = () => {
            const minutes = Math.max(0, Math.floor((Date.now() - start) / 60000));
            since.textContent = minutes < 60 ? `${minutes} min` : `${Math.floor(minutes / 60)} h ${minutes % 60} min`;
        };
        tick(); setInterval(tick, 30000);
    }
    const form = document.querySelector('[data-ec-message]');
    if (form) {
        const note = form.querySelector('[data-ec-note]');
        const sync = () => { const writing = form.kind.value === 'note'; note.hidden = !writing; note.querySelector('textarea').required = writing; };
        form.addEventListener('change', sync); sync();
    }
    // Record an action / Guide the Helper: the note becomes required for "Other" or "Write your own".
    document.querySelectorAll('[data-ec-choice-form]').forEach((choiceForm) => {
        const area = choiceForm.querySelector('[data-ec-note-for]');
        const own = choiceForm.querySelector('[data-ec-own]');
        const hint = choiceForm.querySelector('[data-ec-note-hint]');
        const sync = () => {
            const picked = choiceForm.querySelector('input[type="radio"]:checked');
            const needs = !!picked && picked.value === area.dataset.ecNoteFor;
            area.required = needs;
            if (own) own.hidden = !needs;
            if (hint) hint.textContent = needs ? '(required)' : '(optional)';
        };
        choiceForm.addEventListener('change', sync); sync();
    });
    // After a mistake, reopen the dialog the person was using.
    const reopen = @json(old('_ec_form'));
    if (reopen && document.getElementById(reopen)?.showModal) document.getElementById(reopen).showModal();
})();
</script>
<script src="{{ asset('js/helper-candidates.js') }}?v={{ filemtime(public_path('js/helper-candidates.js')) }}" defer></script>
