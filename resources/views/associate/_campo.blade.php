@once
@push('styles')
<style>
/* Sinorb Campo + Esmeralda — Portal do Associado / Membro & Contribuições (100% variáveis globais) */
.member-page {
    --member-canvas: var(--ui-color-canvas);
    --member-card: var(--ui-color-surface);
    --member-soft: var(--ui-color-surface-soft);
    --member-line: var(--ui-color-border);
    --member-line-strong: var(--ui-color-border-strong, var(--ui-color-border));
    --member-text: var(--ui-color-text);
    --member-muted: var(--ui-color-text-secondary);
    --member-hero: var(--theme-gradient-hero, var(--ui-color-primary));
    --member-hero-ink: var(--theme-hero-text, var(--ui-color-surface));
    --member-brand: var(--theme-gradient-brand, var(--ui-color-primary));
    --member-on-brand: var(--theme-on-emerald, var(--ui-color-surface));
    --member-accent: var(--theme-accent, var(--ui-color-accent));
    --member-on-accent: var(--theme-on-accent, var(--ui-color-text));
    width: min(100%, 1160px);
    min-width: 0;
    margin-inline: auto;
    display: grid;
    gap: clamp(.75rem, 2vw, 1.05rem);
    align-content: start;
    color: var(--member-text);
}
.member-page--narrow { width: min(100%, 660px); }
.member-page [hidden] { display: none; }
.member-page :is(h1,h2,p,dl,dd) { margin: 0; }
.member-page :is(a,button,summary,input,select):focus-visible {
    outline: 2px solid var(--ui-color-focus-ring, var(--ui-color-primary));
    outline-offset: 2px;
}
.member-page h1 { font-size: clamp(1.25rem, 4vw, 1.75rem); font-weight: 800; letter-spacing: -.03em; line-height: 1.16; overflow-wrap: anywhere; }
.member-page h2 { font-size: 1rem; font-weight: 780; line-height: 1.25; }
.member-page p { color: var(--member-muted); margin-block: .25rem; }
.member-heading, .member-panel {
    min-width: 0;
    padding: clamp(.9rem, 2vw, 1.25rem);
}
.member-panel {
    border: 1px solid var(--member-line);
    border-radius: var(--ui-radius-card, 1.25rem);
    background: var(--member-card);
    box-shadow: var(--ui-shadow-sm);
}
.member-panel > p { margin-block: .75rem 1rem; }
.member-heading, .member-hero-profile, .member-panel-heading, .member-actions {
    display: flex;
    align-items: center;
    gap: .65rem;
}
.member-heading { padding-block: .35rem; padding-inline: 0; }
.member-heading > div { min-width: 0; }
.member-heading p { font-size: .875rem; }
.member-panel-heading { justify-content: space-between; margin-bottom: .65rem; flex-wrap: wrap; }
.member-panel-heading h2 { display: flex; gap: .4rem; align-items: center; }
.member-actions { flex-wrap: wrap; }
.member-icon {
    width: 2.45rem;
    height: 2.45rem;
    flex: 0 0 auto;
    display: grid;
    place-items: center;
    border-radius: 12px;
    color: var(--ui-color-primary);
    background: var(--ui-color-brand-soft, var(--ui-color-success-soft));
    font-size: 1.2rem;
}
.member-product-thumb {
    width: 2.55rem;
    height: 2.55rem;
    flex: 0 0 2.55rem;
    display: grid;
    place-items: center;
    border-radius: 12px;
    background: var(--ui-color-surface-soft);
    border: 1px solid var(--ui-color-border);
    overflow: hidden;
    padding: 3px;
}
.member-product-thumb img {
    width: 100%;
    height: 100%;
    object-fit: contain;
    display: block;
}
.member-dashboard-top, .member-dashboard-tools, .member-dashboard-grid {
    display: grid;
    gap: clamp(.75rem, 2vw, 1.05rem);
    min-width: 0;
}
.member-hero {
    position: relative;
    overflow: hidden;
    display: grid;
    grid-template-columns: minmax(0, 1fr) auto;
    align-items: end;
    gap: 1rem .65rem;
    color: var(--member-hero-ink);
    background: var(--member-hero);
    border: 1px solid color-mix(in srgb, var(--member-accent) 18%, transparent);
    border-radius: var(--ui-radius-hero, 1.5rem);
    box-shadow: var(--ui-shadow-primary, var(--ui-shadow-sm));
    padding: clamp(1rem, 3vw, 1.55rem);
}
.member-hero::after {
    content: "";
    position: absolute;
    right: -55px;
    top: -55px;
    width: 210px;
    height: 210px;
    border-radius: 999px;
    border: 30px solid color-mix(in srgb, var(--member-hero-ink) 5%, transparent);
    pointer-events: none;
}
.member-hero-profile { grid-column: 1 / -1; position: relative; z-index: 1; }
.member-hero-profile .member-icon {
    color: var(--member-accent);
    background: color-mix(in srgb, var(--member-hero-ink) 14%, transparent);
    border: 1px solid color-mix(in srgb, var(--member-hero-ink) 16%, transparent);
}
.member-hero-balance { position: relative; z-index: 1; min-width: 0; display: grid; gap: .2rem; }
.member-hero-balance span { font-size: .85rem; color: color-mix(in srgb, var(--member-hero-ink) 78%, transparent); }
.member-hero-balance strong { font-size: clamp(1.2rem, 6vw, 2.3rem); font-weight: 800; line-height: 1.05; overflow-wrap: anywhere; font-variant-numeric: tabular-nums; }
.member-page .member-hero-action {
    position: relative;
    z-index: 1;
    color: var(--member-on-accent);
    background: var(--member-accent);
    border-color: transparent;
    border-radius: var(--ui-radius-control, 12px);
    box-shadow: none;
}
.member-shortcuts { display: grid; grid-template-columns: repeat(3, minmax(0, 1fr)); gap: .55rem; }
.member-shortcuts a {
    min-width: 0;
    display: grid;
    gap: .38rem;
    justify-items: center;
    align-content: center;
    text-align: center;
    overflow-wrap: anywhere;
    padding: .75rem .35rem;
    border: 1px solid var(--member-line);
    border-radius: var(--ui-radius-card, 1rem);
    background: var(--member-card);
    box-shadow: var(--ui-shadow-sm);
    color: var(--member-text);
    font-size: clamp(.72rem, 2.8vw, .85rem);
    font-weight: 700;
    transition: border-color .15s, background .15s, transform .15s;
}
.member-shortcuts a:hover { border-color: var(--ui-color-primary); background: var(--member-soft); transform: translateY(-1px); }
.member-metrics { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: .6rem; }
.member-metric { display: grid; align-content: start; min-width: 0; gap: .2rem; color: var(--member-text); }
.member-metric :is(span,dt) { color: var(--member-muted); font-size: .76rem; line-height: 1.25; }
.member-metric :is(strong,dd) { font-size: clamp(.98rem, 3.7vw, 1.3rem); font-weight: 800; font-variant-numeric: tabular-nums; overflow-wrap: anywhere; }
.member-metrics--wide .member-metric, .member-details-body .member-metric { padding: .65rem .75rem; border-radius: 12px; background: var(--member-soft); border: 1px solid var(--member-line); }
.member-metrics--wide:has(+ details) { margin-bottom: .5rem; }
.member-button, .member-page .portal-retry, .member-page .portal-tab-toolbar button {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    gap: .4rem;
    padding: .52rem .9rem;
    min-height: 2.6rem;
    border: 1px solid transparent;
    border-radius: var(--ui-radius-control, 12px);
    color: var(--member-on-brand);
    background: var(--member-brand);
    box-shadow: var(--ui-shadow-primary, none);
    font-size: .82rem;
    font-weight: 750;
    text-align: center;
    cursor: pointer;
    transition: filter .15s, transform .15s;
}
.member-button:hover, .member-page .portal-retry:hover, .member-page .portal-tab-toolbar button:hover { filter: brightness(1.06); }
.member-page .member-button--quiet { color: var(--member-text); background: var(--member-soft); border-color: var(--member-line-strong); box-shadow: none; }
.member-text-link { display: inline-flex; align-items: center; gap: .35rem; color: var(--ui-color-primary); font-weight: 750; font-size: .82rem; }
.member-text-link:hover { text-decoration: underline; }
.member-chip, .member-page .delivery-result-count {
    display: inline-flex;
    align-items: center;
    gap: .3rem;
    padding: .24rem .6rem;
    border-radius: 999px;
    background: var(--member-soft);
    color: var(--member-muted);
    font-size: .72rem;
    font-weight: 750;
}
.member-chip:empty { display: none; }
.member-chip:is(.approved,.paid,.member-count) { color: var(--ui-color-success-strong, var(--ui-color-success)); background: var(--ui-color-success-soft); }
.member-chip:is(.pending,.partially_paid,.pending_payment) { color: var(--ui-color-warning-strong, var(--ui-color-warning)); background: var(--ui-color-warning-soft); }
.member-chip:is(.rejected,.cancelled) { color: var(--ui-color-danger-strong, var(--ui-color-danger)); background: var(--ui-color-danger-soft); }
.member-record { min-width: 0; border-top: 1px solid var(--member-line); padding-block: .72rem; }
.member-record:last-child { padding-bottom: .1rem; }
.member-record-head { display: flex; flex-wrap: wrap; align-items: center; gap: .5rem; }
.member-record-copy { flex: 1 1 9rem; display: grid; gap: .15rem; min-width: 0; overflow-wrap: anywhere; }
.member-record-copy > strong { font-size: .92rem; line-height: 1.24; font-weight: 750; color: var(--member-text); }
.member-record-copy > span { font-size: .78rem; color: var(--member-muted); }
.member-record-value { font-size: .89rem; font-weight: 800; font-variant-numeric: tabular-nums; text-align: end; overflow-wrap: anywhere; }
.member-record-head > a.member-icon { margin-inline-start: auto; }
.member-record a.member-icon:hover, a.member-metric:hover { background: var(--member-soft); }
.member-details { min-width: 0; }
.member-details summary {
    display: flex;
    align-items: center;
    gap: .35rem;
    min-height: 2.5rem;
    color: var(--member-muted);
    cursor: pointer;
    list-style: none;
    font-size: .82rem;
    font-weight: 700;
}
.member-details summary::-webkit-details-marker { display: none; }
.member-details summary::after {
    content: "";
    width: .42rem;
    height: .42rem;
    margin-inline: auto .3rem;
    border: solid currentColor;
    border-width: 0 1.5px 1.5px 0;
    transform: rotate(45deg);
    transition: transform 150ms ease;
}
.member-details[open] summary::after { transform: rotate(225deg); }
.member-details-body { margin-block: 0 .35rem; }
.member-filter, .member-page .portal-tab-toolbar { display: flex; align-items: end; gap: .55rem; flex-wrap: wrap; }
.member-page .portal-tab-toolbar { margin-bottom: .65rem; }
.member-filter label, .member-page .portal-tab-toolbar label {
    flex: 1 1 8rem;
    min-width: 0;
    display: grid;
    gap: .28rem;
    color: var(--member-muted);
    font-size: .8rem;
    font-weight: 700;
}
.member-page :is(.member-filter,.portal-tab-toolbar) :is(input,select) {
    box-sizing: border-box;
    appearance: auto;
    width: 100%;
    min-width: 0;
    min-height: 2.65rem;
    padding: .48rem .68rem;
    border: 1px solid var(--member-line-strong);
    border-radius: var(--ui-radius-control, 12px);
    background: var(--member-card);
    color: var(--member-text);
    font-size: .95rem;
}
[data-theme="dark"] .member-page :is(input,select) { color-scheme: dark; }
.member-page .portal-tabs { display: flex; flex-wrap: wrap; gap: .4rem; margin-bottom: .55rem; }
.member-page .portal-tab, .member-page .portal-page-button {
    display: inline-flex;
    justify-content: center;
    align-items: center;
    gap: .35rem;
    min-height: 2.45rem;
    padding: .38rem .72rem;
    border: 1px solid var(--member-line);
    border-radius: 999px;
    color: var(--member-text);
    background: var(--member-card);
    font-weight: 700;
    font-size: .8rem;
    cursor: pointer;
}
.member-page .portal-tab.active, .member-page .portal-page-button.active {
    background: var(--member-brand);
    color: var(--member-on-brand);
    border-color: transparent;
    box-shadow: var(--ui-shadow-primary, none);
}
.member-page .portal-page-button:disabled { opacity: .4; }
.member-page .portal-pagination { display: flex; justify-content: center; gap: .3rem; flex-wrap: wrap; padding-top: .75rem; }
.member-page :is(.portal-async-error,.member-empty,.projects-empty-content,.delivery-empty-content,.ledger-empty > div) {
    display: grid;
    justify-items: center;
    gap: .4rem;
    text-align: center;
    padding: 1.35rem .75rem;
    color: var(--member-muted);
    overflow-wrap: anywhere;
}
.member-page .portal-skeleton { border-radius: 10px; min-height: 2.8rem; background: var(--member-soft); margin-block: .35rem; }
.member-page .portal-loading-value, .member-page [aria-busy="true"] .portal-skeleton { animation: member-loading 1.2s ease-in-out infinite alternate; }
.member-page .ledger-panel .portal-async-error { grid-column: 1 / -1; }
@keyframes member-loading { to { opacity: .48; } }

.member-page:is(.project-workspace,.project-details-page,.delivery-simulator) {
    width: min(100%, 1160px);
    max-width: 100%;
}
.member-page :is(.project-head,.sim-header,.pd-hero,.pd-surface) { border-radius: var(--ui-radius-card, 1.25rem); }
.member-page .project-head, .member-page .sim-header { background: var(--member-card); border-color: var(--member-line); }
.member-page .project-head .head-copy h1, .member-page .sim-header h1 { line-height: 1.2; }
.member-page .project-head .head-start, .member-page .project-head .head-copy { min-width: 0; }
.member-page .project-head .head-actions { gap: .35rem; }
.member-page .tabs.ui-tabs { background: var(--member-card); border-color: var(--member-line); }
.member-page .tabs .tab.active {
    background: var(--member-brand);
    color: var(--member-on-brand);
    border-color: transparent;
}
.member-page.project-workspace .section-shell { border-radius: var(--ui-radius-card, 1.25rem); }
.member-page.project-workspace .section-head { padding: clamp(.75rem, 2.4vw, 1.15rem); }
.member-page.delivery-simulator {
    --sim-text: var(--member-text);
    --sim-muted: var(--member-muted);
    --sim-soft: var(--member-soft);
    --sim-border: var(--member-line);
    --sim-border-strong: var(--member-line-strong);
    --sim-card: var(--member-card);
    --sim-green: var(--ui-color-success);
    --sim-green-soft: var(--ui-color-success-soft);
    --sim-violet: var(--ui-color-primary);
    --sim-violet-soft: var(--ui-color-brand-soft, var(--ui-color-success-soft));
    --sim-blue: var(--ui-color-info);
    --sim-blue-soft: var(--ui-color-info-soft);
}
.member-page.delivery-simulator :is(.sim-panel,.sim-panel-head,.sim-allocation,.sim-allocation-head,.sim-summary,.sim-history,.sim-choice,.sim-product-option,.sim-back,.sim-icon-button,.sim-mode-button,.sim-small-button,.sim-option,.sim-input,.sim-select) {
    background: var(--member-card);
    color: var(--member-text);
    border-color: var(--member-line);
}
.member-page.delivery-simulator :is(.sim-choice.is-active,.sim-mode-button.is-active,.sim-product-option.is-selected) {
    background: var(--ui-color-brand-soft, var(--ui-color-success-soft));
    border-color: var(--ui-color-primary);
}
.member-page.delivery-simulator :is(.sim-explainer,.sim-custom-card,.sim-quota-overview,.sim-history-body,.sim-history-card,.sim-capacity) {
    background: var(--member-soft);
    color: var(--member-text);
    border-color: var(--member-line);
}
.member-page.delivery-simulator .sim-step-bar,
.member-page.delivery-simulator .sim-progress { background: var(--member-soft); }
.member-page.delivery-simulator + .sim-action-bar { background: var(--ui-color-surface); border-color: var(--ui-color-border); }
.member-page.delivery-simulator + .sim-action-bar .sim-button { background: var(--ui-color-surface-soft); color: var(--ui-color-text); border-color: var(--ui-color-border); }
.member-page.delivery-simulator + .sim-action-bar .sim-button:is(.primary,.success) {
    background: var(--member-brand);
    color: var(--member-on-brand);
    border-color: transparent;
}
@media (min-width: 620px) {
    .member-metrics--wide { grid-template-columns: repeat(4, minmax(0, 1fr)); }
}
@media (min-width: 860px) {
    .member-dashboard-top { grid-template-columns: minmax(0, 1fr) minmax(0, 1fr); }
    .member-dashboard-grid { grid-template-columns: repeat(2, minmax(0, 1fr)); align-items: start; }
}
@media (max-width: 767px) {
    .member-page { padding-bottom: calc(6.5rem + env(safe-area-inset-bottom)); }
}
@media (max-width: 370px) {
    .member-page .member-hero { grid-template-columns: minmax(0, 1fr); }
    .member-hero-action { justify-self: start; }
}
@media (prefers-reduced-motion: reduce) {
    .member-page .portal-skeleton, .member-page .portal-loading-value { animation: none; }
    .member-details summary::after { transition: none; }
}
</style>
@endpush
@endonce
