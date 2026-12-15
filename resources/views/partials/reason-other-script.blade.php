{{-- Shows the [data-reason-other] text box, and makes it required, while "Other" is chosen in the same form. --}}
@once
<script>
(() => {
    const sync = (select) => {
        const box = select.form?.querySelector('[data-reason-other]');
        if (!box) return;
        const other = select.value === 'other';
        box.hidden = !other;
        box.required = other;
        if (other && document.activeElement === select) box.focus();
    };
    document.addEventListener('change', (event) => {
        if (event.target.matches('select') && event.target.form?.querySelector('[data-reason-other]')) sync(event.target);
    });
    document.querySelectorAll('[data-reason-other]').forEach((box) => {
        const select = box.form?.querySelector('select[name="reason"], select[name="recommended_action"]');
        if (select) sync(select);
    });
})();
</script>
@endonce
