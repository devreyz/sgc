@push('styles')
<style>
.price-portal { grid-column: 1 / -1; width: min(100%, 74rem); margin-inline: auto; min-width: 0; display: grid; gap: 1rem; align-content: start }
.price-portal .price-hero { padding: clamp(1rem, 3vw, 1.6rem); border-radius: var(--ui-radius-lg); background: var(--sgc-rail, #17392c); color: var(--sgc-rail-text, #fff); display: flex; flex-wrap: wrap; justify-content: space-between; align-items: center; gap: .9rem }
.price-portal .price-hero h1 { margin: .12rem 0; color: inherit; font-size: clamp(1.4rem, 4vw, 2rem); font-weight: 760; overflow-wrap: anywhere }
.price-portal .price-hero p { margin: 0; color: var(--sgc-rail-muted, #dce7db); font-size: .88rem }
.price-portal .price-hero .ui-btn--primary { background: var(--sgc-accent, #cfe866); color: var(--sgc-on-accent, #17392c); border-color: transparent }
.price-portal .price-panel { min-width: 0; border: 1px solid var(--ui-color-border); background: var(--ui-color-surface); border-radius: var(--ui-radius-lg); padding: clamp(.85rem, 2vw, 1.25rem) }
.price-portal .price-tile { min-width: 0; display: flex; justify-content: space-between; align-items: center; gap: .6rem; padding: .85rem; border: 1px solid var(--ui-color-border); border-radius: var(--ui-radius-md); background: var(--ui-color-surface-soft); overflow-wrap: anywhere }
.price-portal a.price-tile:hover { border-color: var(--ui-color-primary); text-decoration: none }
.price-portal .price-tile small { display: block; color: var(--ui-color-text-secondary); margin-top: .18rem }
.price-portal .price-dialog { width: min(30rem, calc(100% - 1.25rem)); max-height: 85dvh; margin: auto; overflow-y: auto; color: var(--ui-color-text); background: var(--ui-color-surface); border: 1px solid var(--ui-color-border); border-radius: var(--ui-radius-lg); padding: 1.1rem }
.price-portal .price-dialog::backdrop { background: rgb(10 27 19 / .62); backdrop-filter: blur(3px) }
.price-portal :is(input.ui-input, textarea.ui-input, select.ui-input) { min-width: 0 }
.price-portal .price-paper-row { display: grid; grid-template-columns: minmax(0, 1fr) minmax(5.4rem, 8rem); align-items: center; gap: .65rem; padding-block: .65rem; border-bottom: 1px solid var(--ui-color-border) }
</style>
@endpush
@push('scripts')
<script>
document.getElementById(@json(is_string(old('price_editor')) ? old('price_editor') : ''))?.showModal?.();
document.addEventListener('click', event => {
    const open = event.target.closest('[data-price-dialog]');
    if (open) document.getElementById(open.dataset.priceDialog)?.showModal();
    const close = event.target.closest('[data-price-close]');
    if (close) close.closest('dialog')?.close();
});
</script>
@endpush

