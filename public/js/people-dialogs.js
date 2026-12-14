// Add a Helper / Add a Moderator: the main button stays disabled until every required field is filled in
// and every eligibility item is confirmed. A field shows its message once it has been left, so the form
// does not start covered in errors. The server checks everything again.
(() => {
    const messageFor = (field) => {
        if (field.validity.valueMissing) return field.dataset.requiredMessage || 'This field is required.';
        if (field.validity.typeMismatch) return 'Enter a valid email address, for example name@school.edu.';
        if (field.validity.tooShort) return `Write at least ${field.minLength} characters.`;
        if (field.validity.patternMismatch) return field.dataset.patternMessage || field.validationMessage;
        return field.validationMessage;
    };
    const show = (field) => {
        const wrap = field.closest('.people-field');
        const slot = wrap?.querySelector('[data-client-error]');
        if (!wrap || !slot) return;
        const message = field.checkValidity() ? '' : messageFor(field);
        slot.textContent = message;
        wrap.classList.toggle('is-invalid', message !== '');
        field.setAttribute('aria-invalid', message ? 'true' : 'false');
    };
    document.querySelectorAll('form[data-people-form]').forEach((form) => {
        const submit = form.querySelector('[data-people-submit]');
        const status = form.querySelector('[data-people-status]');
        const count = form.querySelector('[data-checklist-count]');
        const checks = [...form.querySelectorAll('.people-check input[type="checkbox"]')];
        const update = () => {
            const ready = form.checkValidity();
            if (submit) submit.disabled = !ready;
            if (status) status.textContent = ready ? 'Ready to create.' : 'Complete the required fields to continue.';
            if (count) {
                const done = checks.filter((box) => box.checked).length;
                count.textContent = `${done} of ${checks.length} confirmed`;
                count.classList.toggle('is-complete', done === checks.length);
            }
        };
        form.querySelectorAll('.people-field :is(input, select, textarea)').forEach((field) => {
            field.addEventListener('blur', () => { field.dataset.touched = '1'; show(field); });
            field.addEventListener('input', () => { if (field.dataset.touched) show(field); });
        });
        // An optional file (the Helper's certificate) is checked for size and type as soon as it is chosen.
        form.querySelectorAll('input[type="file"][data-max-bytes]').forEach((field) => {
            field.addEventListener('change', () => {
                const file = field.files && field.files[0];
                const allowed = (field.accept || '').split(',').map((type) => type.trim()).filter(Boolean);
                let message = '';
                if (file && file.size > Number(field.dataset.maxBytes)) message = field.dataset.sizeMessage || 'This file is too large.';
                else if (file && allowed.length && !allowed.includes(file.type)) message = 'Upload a JPG, PNG or WebP image, or a PDF.';
                field.setCustomValidity(message);
                field.dataset.touched = '1';
                show(field);
            });
        });
        form.addEventListener('input', update);
        form.addEventListener('change', update);
        // Fields the server sent back with an error are shown as invalid straight away.
        form.querySelectorAll('.people-field.is-invalid :is(input, select, textarea)').forEach((field) => { field.dataset.touched = '1'; });
        update();
    });
})();
