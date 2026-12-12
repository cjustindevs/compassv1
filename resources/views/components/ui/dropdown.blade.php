@props(['label', 'icon' => null])
{{-- A small menu button (e.g. Export → CSV / PDF). Works without JavaScript; the script only closes it on outside click or Escape. --}}
<details class="ui-dropdown" {{ $attributes }}>
    <summary class="btn-secondary ui-dropdown-toggle" aria-haspopup="menu">@if($icon)<x-ui-icon :name="$icon" /> @endif{{ $label }} <x-ui-icon name="chevron-down" class="ui-dropdown-caret" /></summary>
    <div class="ui-dropdown-menu" role="menu">{{ $slot }}</div>
</details>
@once
@push('scripts')
<script>
(() => {
    const close = (except) => document.querySelectorAll('details.ui-dropdown[open]').forEach((d) => { if (d !== except) d.removeAttribute('open'); });
    document.addEventListener('click', (e) => close(e.target.closest('details.ui-dropdown')));
    document.addEventListener('keydown', (e) => { if (e.key === 'Escape') close(null); });
    // On a phone the menu opens from whichever edge of its button keeps it on screen.
    document.addEventListener('toggle', (e) => {
        const d = e.target;
        if (!(d instanceof HTMLDetailsElement) || !d.matches('.ui-dropdown') || !d.open) return;
        const menu = d.querySelector('.ui-dropdown-menu');
        if (!menu) return;
        menu.style.left = ''; menu.style.right = '';
        const r = menu.getBoundingClientRect();
        if (r.right > innerWidth - 8) { menu.style.left = 'auto'; menu.style.right = '0'; }
        else if (r.left < 8) { menu.style.left = '0'; menu.style.right = 'auto'; }
    }, true);
})();
</script>
@endpush
@endonce
