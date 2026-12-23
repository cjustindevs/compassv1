{{-- Live character count under each textarea[data-char-counter]; uses its minlength and maxlength. --}}
@once
<style>.char-counter{display:block;font-size:14px;color:#52675b;margin-top:4px}.char-counter.is-short{color:#9a5b00}.char-counter.is-full{color:#b42318}</style>
<script>
(() => {
    const attach = (field) => {
        if (field.dataset.charCounterReady) return;
        field.dataset.charCounterReady = '1';
        const min = parseInt(field.getAttribute('minlength') || '0', 10), max = parseInt(field.getAttribute('maxlength') || '0', 10);
        const out = document.createElement('span');
        out.className = 'char-counter';
        out.setAttribute('aria-live', 'polite');
        field.insertAdjacentElement('afterend', out);
        const update = () => {
            const n = field.value.trim().length;
            let text = n + (max ? ' of ' + max : '') + ' characters';
            if (min && n < min) text += ' (write at least ' + min + ')';
            out.textContent = text;
            out.classList.toggle('is-short', !!min && n > 0 && n < min);
            out.classList.toggle('is-full', !!max && field.value.length >= max);
        };
        field.addEventListener('input', update);
        update();
    };
    const run = () => document.querySelectorAll('textarea[data-char-counter]').forEach(attach);
    document.readyState === 'loading' ? document.addEventListener('DOMContentLoaded', run) : run();
})();
</script>
@endonce
