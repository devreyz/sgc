@push('styles')
<style>
/* Sinorb Campo + Esmeralda — Portal de Preços (100% variáveis globais, claro + escuro) */
html, body { min-width: 0 }
.price-portal { grid-column: 1 / -1; width: min(100%, 74rem); margin-inline: auto; min-width: 0; display: grid; gap: 1rem; align-content: start }
.price-portal .price-hero { position: relative; overflow: hidden; padding: clamp(1.1rem, 3vw, 1.65rem); border-radius: var(--ui-radius-hero, 1.5rem); border: 1px solid color-mix(in srgb, var(--theme-accent, var(--ui-color-accent)) 18%, transparent); background: var(--theme-gradient-hero, var(--ui-color-primary)); color: var(--theme-hero-text, var(--ui-color-surface)); box-shadow: var(--ui-shadow-primary, var(--ui-shadow-sm)); display: flex; flex-wrap: wrap; justify-content: space-between; align-items: center; gap: .9rem }
.price-portal .price-hero::after { content: ""; position: absolute; right: -55px; top: -55px; width: 200px; height: 200px; border-radius: 999px; border: 28px solid color-mix(in srgb, var(--theme-hero-text, var(--ui-color-surface)) 5%, transparent); pointer-events: none }
.price-portal .price-hero h1 { position: relative; z-index: 1; margin: .12rem 0; color: inherit; font-size: clamp(1.4rem, 4vw, 2rem); font-weight: 800; letter-spacing: -.03em; overflow-wrap: anywhere }
.price-portal .price-hero p { position: relative; z-index: 1; margin: 0; color: color-mix(in srgb, var(--theme-hero-text, var(--ui-color-surface)) 80%, transparent); font-size: .88rem }
.price-portal .ui-btn { font-size: .875rem; font-weight: 700; border-radius: var(--ui-radius-control, 12px) }
.price-portal .ui-btn.ui-btn--primary { --ui-tone: var(--theme-on-emerald, var(--ui-color-surface)); background: var(--theme-gradient-brand, var(--ui-color-primary)); color: var(--theme-on-emerald, var(--ui-color-surface)); border-color: transparent; box-shadow: var(--ui-shadow-primary, none) }
.price-portal .ui-btn.ui-btn--primary:hover:not(:disabled) { filter: brightness(1.06); color: var(--theme-on-emerald, var(--ui-color-surface)) }
.price-portal .price-hero .ui-btn--primary { position: relative; z-index: 1; background: var(--theme-accent, var(--ui-color-accent)); color: var(--theme-on-accent, var(--ui-color-text)); border-color: transparent; box-shadow: none }
.price-portal .price-panel { min-width: 0; border: 1px solid var(--ui-color-border); background: var(--ui-color-surface); border-radius: var(--ui-radius-card, 1.25rem); padding: clamp(.95rem, 2vw, 1.35rem); box-shadow: var(--ui-shadow-sm); overflow-wrap: anywhere }
.price-portal .price-tile { min-width: 0; display: flex; justify-content: space-between; align-items: center; gap: .65rem; padding: .9rem; border: 1px solid var(--ui-color-border); border-radius: var(--ui-radius-control, 14px); background: var(--ui-color-surface-soft); overflow-wrap: anywhere; transition: border-color .15s, background .15s }
.price-portal a.price-tile:hover { border-color: var(--ui-color-primary); background: var(--ui-color-brand-soft, var(--ui-color-surface-soft)); text-decoration: none }
.price-portal .price-tile small { display: block; color: var(--ui-color-text-secondary); margin-top: .18rem }
.price-portal .price-dialog { width: min(30rem, calc(100% - 1.5rem)); max-height: 88dvh; margin: auto; overflow-y: auto; color: var(--ui-color-text); background: var(--ui-color-surface); border: 1px solid var(--ui-color-border); border-radius: 22px; padding: 1.25rem; box-shadow: var(--ui-shadow-lg) }
.price-portal .price-dialog::backdrop { background: var(--ui-color-backdrop, var(--ui-color-overlay)); backdrop-filter: blur(8px); -webkit-backdrop-filter: blur(8px) }
.price-portal :is(input.ui-input, textarea.ui-input, select.ui-input) { min-width: 0 }
.price-portal .price-paper-row { display: grid; grid-template-columns: minmax(0, 1fr) minmax(5.4rem, 8rem); align-items: center; gap: .65rem; padding-block: .65rem; border-bottom: 1px solid var(--ui-color-border) }
.price-portal .price-tile > :first-child, .price-portal .price-tile span, .price-portal input, .price-portal select { min-width: 0; max-width: 100% }
.price-portal .price-tile img { flex-shrink: 0 }
.price-portal .price-tile .ui-btn { flex-shrink: 0; overflow-wrap: normal; white-space: nowrap }
.price-portal .catalog-search { display: grid; grid-template-columns: minmax(0, 1fr) auto; gap: .55rem }
.price-portal .catalog-search input { width: 100% }
.price-portal .catalog-actions { flex-shrink: 0 }
.price-portal .catalog-actions:empty { display: none }
.price-portal .catalog-form { grid-template-columns: minmax(0, 1fr); align-items: end }
.price-portal .catalog-form > label { display: grid; gap: .35rem; min-width: 0; font-size: .875rem; font-weight: 700; color: var(--ui-color-text-secondary) }
.price-portal .catalog-form .ui-input { width: 100%; font-weight: 400 }
.price-portal .catalog-form > [data-campo-icon-picker], .price-portal .catalog-form > h2 { grid-column: 1 / -1 }
.price-portal .catalog-form > h2 { font-size: 1.1rem; font-weight: 800; color: var(--ui-color-text) }
.price-portal :is(#requests, #new-global) { scroll-margin-top: 5.25rem }
.price-portal #requests article { border-color: var(--ui-color-border) }
@media (min-width: 768px) {
    .price-portal #new-global, .price-portal #requests .catalog-form { grid-template-columns: repeat(2, minmax(0, 1fr)) }
    .price-portal #requests .catalog-form > div:last-child, .price-portal #new-global > button { justify-self: end }
}
@media (max-width: 767px) {
    .price-portal { padding-bottom: calc(6.5rem + env(safe-area-inset-bottom)) }
}
@media (max-width: 640px) {
    .price-portal .price-dialog { inset: auto 0 0; margin: 0; width: 100%; max-width: 100%; border-radius: 22px 22px 0 0; border-bottom: 0; padding: 1.15rem 1rem max(1.25rem, env(safe-area-inset-bottom)) }
}
@media (max-width: 480px) {
    .price-portal .catalog-entry:has(.catalog-actions > :nth-child(2)) { flex-direction: column; align-items: stretch }
    .price-portal .catalog-entry .catalog-actions { justify-content: flex-start }
    .price-portal .catalog-entry .catalog-actions:has(> :nth-child(2)) { padding-left: 3.25rem }
    .price-portal .price-dialog form, .price-portal [data-campo-icon-picker] { grid-template-columns: minmax(0, 1fr) }
    .price-portal [data-campo-icon-picker] { grid-column: 1 / -1 }
    .price-portal .price-panel > form > label.flex-1 { flex-basis: 100% }
}
.fiscal-entry label:not(:has(input[type=checkbox])) { display: grid; gap: .35rem; min-width: 0 }
.fiscal-entry .ui-input { width: 100%; min-width: 0 }
.fiscal-entry fieldset { min-width: 0; border: none; padding: 0; margin: 0 }
.fiscal-entry [hidden] { display: none !important }
[data-catalog-lookup] [hidden] { display: none !important }
#catalog-matches button { display: flex; align-items: center; gap: .7rem; text-align: left; padding: .55rem; border-radius: 14px; overflow-wrap: anywhere }
#catalog-matches button:is(:hover, :focus-visible) { background: color-mix(in srgb, currentColor 8%, transparent) }
#catalog-matches small { display: block; opacity: .8 }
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
