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
    width: min(100%, var(--app-workspace-max, 1760px));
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
.member-metrics--wide .member-metric, .member-details-body .member-metric { padding: .68rem .85rem; border-radius: 12px; background: var(--member-soft); border: 1px solid color-mix(in srgb, var(--member-line) 80%, transparent); }
.member-metrics--wide:has(+ details) { margin-bottom: .5rem; }
.member-button, .member-page .portal-retry, .member-page .portal-tab-toolbar > button[type="submit"] {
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
.member-button:hover, .member-page .portal-retry:hover, .member-page .portal-tab-toolbar > button[type="submit"]:hover { filter: brightness(1.06); }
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
.member-page .portal-tab {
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
.member-page .portal-pagination {
    display: flex;
    align-items: center;
    justify-content: center;
    flex-wrap: wrap;
    gap: 6px;
    width: max-content;
    max-width: 100%;
    margin: 14px auto 0;
    padding: 5px;
    border: 1px solid var(--member-line);
    border-radius: 14px;
    background: var(--member-soft);
}
.member-page .portal-page-button {
    display: inline-flex;
    justify-content: center;
    align-items: center;
    gap: .35rem;
    min-width: 38px;
    height: 38px;
    min-height: 38px;
    padding: 0 11px;
    border: 1px solid var(--member-line);
    border-radius: 10px;
    color: var(--member-text);
    background: var(--member-card);
    font-weight: 760;
    font-size: .84rem;
    font-variant-numeric: tabular-nums;
    cursor: pointer;
    transition: background-color .15s ease, border-color .15s ease, color .15s ease;
}
.member-page .portal-page-button:hover:not(:disabled):not(.active) {
    border-color: var(--ui-color-primary);
    background: var(--ui-color-primary-soft, var(--member-soft));
    color: var(--ui-color-primary);
}
html[data-theme="dark"] .member-page .portal-page-button:hover:not(:disabled):not(.active),
[data-theme="dark"] .member-page .portal-page-button:hover:not(:disabled):not(.active) {
    color: var(--member-accent);
    border-color: color-mix(in srgb, var(--member-accent) 45%, transparent);
}
.member-page .portal-tab.active, .member-page .portal-page-button.active {
    background: var(--member-brand);
    color: var(--member-on-brand);
    border-color: transparent;
    box-shadow: var(--ui-shadow-primary, none);
}
.member-page .portal-page-button:disabled { opacity: .38; cursor: not-allowed; }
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
    width: min(100%, var(--app-workspace-max, 1760px));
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
/* Extrato — Hero, KPIs, Barra de progresso e Gráficos SVG interativos */
.ledger-hero {
    position: relative;
    isolation: isolate;
    overflow: hidden;
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    justify-content: space-between;
    gap: .75rem 1rem;
    padding: clamp(.95rem, 2.2vw, 1.3rem);
    border: 1px solid color-mix(in srgb, var(--member-accent) 20%, transparent);
    border-radius: var(--ui-radius-hero, 1.5rem);
    background: var(--member-hero);
    color: var(--member-hero-ink);
    box-shadow: var(--ui-shadow-primary, var(--ui-shadow-sm));
}
.ledger-hero::before {
    content: "";
    position: absolute;
    inset: 0 0 auto;
    height: 3px;
    background: var(--theme-gradient-accent-bar, var(--member-accent));
    pointer-events: none;
}
.ledger-hero::after {
    content: "";
    position: absolute;
    right: -54px;
    top: -64px;
    z-index: -1;
    width: 190px;
    height: 190px;
    border-radius: 999px;
    border: 24px solid color-mix(in srgb, var(--member-hero-ink) 6%, transparent);
    pointer-events: none;
}
.ledger-hero-main { display: flex; align-items: center; gap: .78rem; min-width: 0; flex: 1 1 240px; }
.ledger-hero-icon {
    display: grid; flex: 0 0 auto; place-items: center; width: 44px; height: 44px; border-radius: 13px;
    border: 1px solid color-mix(in srgb, var(--member-hero-ink) 18%, transparent);
    background: color-mix(in srgb, var(--member-hero-ink) 12%, transparent);
    color: var(--member-accent); font-size: 1.35rem;
}
.ledger-hero-copy { min-width: 0; }
.ledger-hero-eyebrow {
    display: inline-flex; align-items: center; gap: .32rem; margin-bottom: .22rem; padding: .14rem .52rem;
    border-radius: 999px; border: 1px solid var(--theme-hero-pill-border, color-mix(in srgb, var(--member-hero-ink) 18%, transparent));
    background: var(--theme-hero-pill-bg, color-mix(in srgb, var(--member-hero-ink) 12%, transparent));
    color: var(--member-accent); font-size: .68rem; font-weight: 780; letter-spacing: .04em; text-transform: uppercase;
}
.ledger-hero-copy h1 { color: var(--member-hero-ink); font-size: clamp(1.18rem, 3.4vw, 1.52rem); line-height: 1.16; }
.ledger-hero-copy p { color: var(--theme-hero-muted, color-mix(in srgb, var(--member-hero-ink) 80%, transparent)); font-size: .82rem; line-height: 1.35; margin-top: .18rem; }
.ledger-hero-actions { display: flex; flex-wrap: wrap; align-items: center; gap: .45rem; }
.ledger-hero-btn {
    display: inline-flex; align-items: center; justify-content: center; gap: .38rem;
    flex: 0 0 auto; min-height: 36px; padding: .36rem .82rem;
    border-radius: 999px;
    border: 1px solid var(--theme-hero-pill-border, color-mix(in srgb, var(--member-hero-ink) 20%, transparent));
    background: var(--theme-hero-pill-bg, color-mix(in srgb, var(--member-hero-ink) 13%, transparent));
    color: var(--member-hero-ink); font-size: .8rem; font-weight: 720; text-decoration: none; white-space: nowrap;
}
.ledger-hero-btn i { color: var(--member-accent); font-size: .95rem; }
.ledger-hero-btn:hover { background: color-mix(in srgb, var(--member-hero-ink) 22%, transparent); }

/* Barra de busca e filtros de Meus Projetos */
.projects-filter-card {
    display: grid;
    gap: 10px;
    padding: 12px 14px;
}
.projects-search-row {
    display: grid;
    grid-template-columns: minmax(0, 1fr) auto;
    gap: 8px;
    align-items: center;
}
.projects-search-field {
    position: relative;
    min-width: 0;
}
.projects-search-field > .ph-magnifying-glass {
    position: absolute;
    left: 13px;
    top: 50%;
    transform: translateY(-50%);
    font-size: 1.05rem;
    color: var(--ui-color-text-muted, var(--member-muted));
    pointer-events: none;
}
.projects-search-field input[type="search"] {
    box-sizing: border-box;
    width: 100%;
    min-width: 0;
    min-height: 44px;
    padding: 0 36px 0 40px;
    border: 1px solid var(--member-line-strong);
    border-radius: 12px;
    background: var(--member-soft);
    color: var(--member-text);
    font: inherit;
    font-size: .92rem;
    outline: none;
    transition: border-color .15s ease, background .15s ease, box-shadow .15s ease;
}
.projects-search-field input[type="search"]::placeholder {
    color: var(--ui-color-text-muted, var(--member-muted));
}
.projects-search-field input[type="search"]:focus {
    background: var(--member-card);
    border-color: var(--ui-color-primary);
    box-shadow: 0 0 0 3px color-mix(in srgb, var(--member-accent) 30%, transparent);
}
.projects-search-clear-inline {
    position: absolute;
    right: 6px;
    top: 50%;
    transform: translateY(-50%);
    display: grid;
    place-items: center;
    width: 28px;
    height: 28px;
    border: 0;
    border-radius: 999px;
    background: color-mix(in srgb, var(--member-text) 9%, transparent);
    color: var(--member-muted);
    cursor: pointer;
}
.projects-search-clear-inline:hover { color: var(--member-text); }
.projects-search-submit {
    min-height: 44px;
    padding: 0 16px;
    border-radius: 12px;
    white-space: nowrap;
}
.projects-filter-footer {
    display: flex;
    align-items: center;
    gap: 8px;
    min-width: 0;
}
.projects-status-chips {
    display: flex;
    align-items: center;
    gap: 6px;
    flex: 1 1 auto;
    min-width: 0;
    overflow-x: auto;
    padding-bottom: 2px;
    scrollbar-width: none;
    -webkit-overflow-scrolling: touch;
}
.projects-status-chips::-webkit-scrollbar { display: none; }
.projects-status-chip {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    flex: 0 0 auto;
    min-height: 34px;
    padding: 0 12px;
    border: 1px solid var(--member-line);
    border-radius: 999px;
    background: var(--member-soft);
    color: var(--member-muted);
    font: inherit;
    font-size: .78rem;
    font-weight: 720;
    white-space: nowrap;
    cursor: pointer;
    transition: background .15s ease, color .15s ease, border-color .15s ease;
}
.projects-status-chip:hover {
    border-color: var(--ui-color-primary);
    color: var(--member-text);
}
.projects-status-chip.is-active {
    background: var(--member-brand);
    border-color: transparent;
    color: var(--member-on-brand);
}
.projects-clear-pill {
    flex: 0 0 auto;
    min-height: 34px;
    padding: 0 12px;
    border-radius: 999px;
    font-size: .78rem;
    white-space: nowrap;
}
html[data-theme="dark"] .projects-search-field input[type="search"],
[data-theme="dark"] .projects-search-field input[type="search"] { color-scheme: dark; }

.ledger-kpi-grid { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: .65rem; }
.ledger-kpi-card {
    display: flex; align-items: center; gap: .72rem; min-width: 0; padding: .8rem .88rem;
    border: 1px solid var(--member-line); border-radius: 14px; background: var(--member-soft);
}
.ledger-kpi-icon {
    display: grid; flex: 0 0 auto; place-items: center; width: 40px; height: 40px; border-radius: 12px;
    background: var(--theme-emerald-soft, var(--ui-color-primary-soft)); color: var(--theme-emerald-a, var(--ui-color-primary)); font-size: 1.2rem;
}
html[data-theme="dark"] .ledger-kpi-card[data-tone="primary"] .ledger-kpi-icon { color: var(--theme-accent); }
.ledger-kpi-card[data-tone="info"] .ledger-kpi-icon { background: var(--ui-color-info-soft); color: var(--ui-color-info-strong, var(--ui-color-info)); }
.ledger-kpi-card[data-tone="success"] .ledger-kpi-icon { background: var(--ui-color-success-soft); color: var(--ui-color-success-strong, var(--ui-color-success)); }
.ledger-kpi-card[data-tone="violet"] .ledger-kpi-icon { background: var(--ui-color-violet-soft, var(--ui-color-primary-soft)); color: var(--ui-color-violet-strong, var(--ui-color-primary)); }
.ledger-summary-copy { min-width: 0; }
.ledger-summary-copy span { display: block; color: var(--member-muted); font-size: .78rem; font-weight: 600; }
.ledger-summary-copy strong { display: block; margin-top: .12rem; color: var(--member-text); font-size: clamp(.98rem, 3.2vw, 1.22rem); font-weight: 800; font-variant-numeric: tabular-nums; overflow-wrap: anywhere; }

.ledger-progress-wrap { margin-top: .85rem; padding-top: .75rem; border-top: 1px solid var(--member-line); }
.ledger-progress-meta { display: flex; justify-content: space-between; align-items: center; font-size: .8rem; color: var(--member-muted); margin-bottom: .4rem; }
.ledger-progress-meta strong { color: var(--ui-color-success-strong, var(--ui-color-success)); font-variant-numeric: tabular-nums; }
.ledger-progress-track { height: 10px; border-radius: 999px; background: var(--ui-color-surface-muted); overflow: hidden; }
.ledger-progress-fill { display: block; height: 100%; border-radius: 999px; background: linear-gradient(90deg, var(--theme-emerald-a, var(--ui-color-primary)), var(--ui-color-success)); transition: width .35s ease; }

.ledger-charts-panel { display: grid; gap: .85rem; }
.ledger-charts-head { display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: .75rem; }
.ledger-charts-title { display: flex; align-items: center; gap: .7rem; min-width: 0; }
.ledger-charts-title p { font-size: .8rem; color: var(--member-muted); margin-top: .1rem; }
.ledger-period-chips { display: flex; flex-wrap: wrap; gap: .38rem; }
.ledger-chip-btn {
    min-height: 36px; padding: .35rem .78rem; border: 1px solid var(--member-line-strong); border-radius: 999px;
    background: var(--member-card); color: var(--member-muted); font: inherit; font-size: .78rem; font-weight: 700; cursor: pointer;
    transition: background-color .14s ease, border-color .14s ease, color .14s ease;
}
.ledger-chip-btn:hover { border-color: var(--ui-color-primary); color: var(--member-text); }
.ledger-chip-btn.is-active { background: var(--member-brand); color: var(--member-on-brand); border-color: transparent; }

.ledger-chart-tabs { display: flex; flex-wrap: wrap; gap: .4rem; border-bottom: 1px solid var(--member-line); padding-bottom: .65rem; }
.ledger-chart-tab {
    display: inline-flex; align-items: center; gap: .38rem; min-height: 38px; padding: .4rem .82rem;
    border: 1px solid var(--member-line); border-radius: 10px; background: var(--member-soft); color: var(--member-muted);
    font: inherit; font-size: .8rem; font-weight: 720; cursor: pointer;
}
.ledger-chart-tab.is-active {
    background: var(--theme-emerald-soft, var(--ui-color-primary-soft));
    border-color: var(--theme-emerald-border, var(--ui-color-primary));
    color: var(--theme-emerald-a, var(--ui-color-primary));
}
html[data-theme="dark"] .ledger-chart-tab.is-active { color: var(--theme-accent); }

.ledger-chart-stage { min-height: 210px; display: grid; align-items: center; gap: .65rem; }
.ledger-inline-legend { display: flex; flex-wrap: wrap; gap: .85rem; font-size: .8rem; font-weight: 650; color: var(--member-muted); }
.ledger-inline-legend span { display: inline-flex; align-items: center; gap: .4rem; }
.ledger-inline-legend i { width: 10px; height: 10px; border-radius: 3px; display: inline-block; }
.ledger-svg-scroll { overflow-x: auto; padding-bottom: .25rem; }
.ledger-bar-svg { width: 100%; height: auto; display: block; }
.ledger-axis-text { font-size: 11px; fill: var(--ui-color-text-muted); font-variant-numeric: tabular-nums; }
.ledger-axis-label { font-size: 11.5px; font-weight: 700; fill: var(--ui-color-text-secondary); }
.ledger-bar-group { cursor: pointer; }
.ledger-bar-group:hover rect:not([fill="transparent"]) { opacity: .82; }

.ledger-donut-layout { display: grid; grid-template-columns: minmax(170px, 210px) minmax(0, 1fr); align-items: center; gap: 1.15rem; }
.ledger-donut-wrap { display: grid; place-items: center; }
.ledger-donut-svg { width: min(100%, 190px); height: auto; }
.ledger-donut-seg { cursor: pointer; transition: opacity .15s ease; }
.ledger-donut-seg:hover { opacity: .82; }
.ledger-donut-pct { font-size: 28px; font-weight: 850; fill: var(--ui-color-text); font-variant-numeric: tabular-nums; }
.ledger-donut-sub { font-size: 12px; font-weight: 600; fill: var(--ui-color-text-secondary); }
.ledger-legend-list { display: grid; gap: .5rem; }
.ledger-legend-item {
    display: grid; grid-template-columns: auto minmax(0, 1fr) auto auto; align-items: center; gap: .6rem; width: 100%;
    padding: .62rem .8rem; border: 1px solid var(--member-line); border-radius: 12px; background: var(--member-soft);
    color: var(--member-text); text-align: left; font: inherit; font-size: .84rem; cursor: pointer;
}
.ledger-legend-item:hover { border-color: var(--ui-color-primary); }
.ledger-legend-dot { width: 12px; height: 12px; border-radius: 4px; }
.ledger-legend-name { font-weight: 680; }
.ledger-legend-item strong { font-variant-numeric: tabular-nums; font-weight: 800; }
.ledger-legend-item small { color: var(--member-muted); font-size: .78rem; min-width: 3rem; text-align: right; font-variant-numeric: tabular-nums; }

.ledger-project-bars { display: grid; gap: .65rem; }
.ledger-proj-row {
    display: grid; gap: .4rem; width: 100%; padding: .7rem .85rem; border: 1px solid var(--member-line);
    border-radius: 12px; background: var(--member-soft); text-align: left; font: inherit; cursor: pointer;
}
.ledger-proj-row:hover { border-color: var(--ui-color-primary); }
.ledger-proj-meta { display: flex; flex-wrap: wrap; justify-content: space-between; gap: .35rem .75rem; font-size: .84rem; }
.ledger-proj-meta strong { color: var(--member-text); font-weight: 760; }
.ledger-proj-meta span { color: var(--member-muted); font-size: .78rem; font-variant-numeric: tabular-nums; }
.ledger-proj-track { height: 12px; border-radius: 999px; background: var(--ui-color-surface-muted); overflow: hidden; }
.ledger-proj-bar-total { display: block; height: 100%; border-radius: 999px; background: var(--ui-color-info); overflow: hidden; }
.ledger-proj-bar-paid { display: block; height: 100%; border-radius: 999px; background: var(--ui-color-success); }

.ledger-chart-detail {
    padding: .68rem .9rem; border: 1px solid var(--theme-emerald-border, var(--member-line)); border-radius: 12px;
    background: var(--theme-emerald-soft, var(--member-soft)); color: var(--member-text); font-size: .84rem;
}
.ledger-chart-empty { display: grid; justify-items: center; gap: .35rem; padding: 2rem 1rem; text-align: center; color: var(--member-muted); }
.ledger-chart-empty i { font-size: 2rem; color: var(--ui-color-text-muted); }
.ledger-chart-empty strong { color: var(--member-text); font-size: .92rem; }
.ledger-chart-empty span { font-size: .82rem; max-width: 360px; }

.ledger-tx-filters {
    display: grid;
    gap: 10px;
    margin-bottom: 12px;
    padding: 12px;
    border: 1px solid var(--member-line);
    border-radius: 14px;
    background: var(--member-soft);
}
.ledger-tx-filters .ledger-period-chips {
    display: flex;
    flex-wrap: nowrap;
    gap: 6px;
    overflow-x: auto;
    padding-bottom: 2px;
    scrollbar-width: none;
    -webkit-overflow-scrolling: touch;
}
.ledger-tx-filters .ledger-period-chips::-webkit-scrollbar { display: none; }
.ledger-tx-filters .ledger-chip-btn {
    flex: 0 0 auto;
    min-height: 32px;
    padding: 0 11px;
    font-size: .76rem;
    white-space: nowrap;
}
.ledger-page .portal-tabs {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(0, 1fr));
    gap: 4px;
    padding: 4px;
    margin-bottom: 14px;
    border: 1px solid var(--member-line);
    border-radius: 14px;
    background: var(--member-soft);
}
.ledger-page .portal-tab {
    width: 100%;
    min-width: 0;
    min-height: 40px;
    padding: 6px 8px;
    border: 1px solid transparent;
    border-radius: 10px;
    background: transparent;
    color: var(--member-muted);
    font-size: .78rem;
    font-weight: 740;
    white-space: nowrap;
    overflow: hidden;
    text-overflow: ellipsis;
}
.ledger-page .portal-tab:hover { color: var(--member-text); background: color-mix(in srgb, var(--member-card) 65%, transparent); }
.ledger-page .portal-tab.active {
    background: var(--member-brand);
    color: var(--member-on-brand);
    border-color: transparent;
    box-shadow: var(--ui-shadow-xs, none);
}
.ledger-page .portal-tab-toolbar {
    display: grid;
    grid-template-columns: repeat(2, minmax(0, 1fr));
    gap: 8px;
    align-items: end;
    margin-bottom: 0;
}
.ledger-page .portal-tab-toolbar label {
    font-size: .76rem;
    font-weight: 700;
    color: var(--member-muted);
    gap: 4px;
}
.ledger-page .portal-tab-toolbar :is(input, select, .sgc-date-trigger, .sgc-select-trigger, [class*="trigger"], button:not([type="submit"])) {
    background: var(--member-card) !important;
    color: var(--member-text) !important;
    border: 1px solid var(--member-line-strong) !important;
    box-shadow: none !important;
    min-height: 44px;
    border-radius: 12px;
    font-size: .88rem;
    font-weight: 600;
}
.ledger-page .portal-tab-toolbar > button[type="submit"] {
    width: 100%;
    min-height: 44px;
    border-radius: 12px;
    white-space: nowrap;
}
@media (min-width: 680px) {
    .ledger-page .portal-tab-toolbar {
        grid-template-columns: repeat(3, minmax(0, 1fr)) auto;
    }
    .ledger-page .portal-tab-toolbar > button[type="submit"] {
        width: auto;
        padding-inline: 18px;
    }
}
@media (max-width: 390px) {
    .ledger-page .portal-tab {
        font-size: .72rem;
        gap: .24rem;
        padding: 6px 4px;
    }
    .ledger-page .portal-tab i { font-size: .92rem; }
}
.ledger-panel-enter {
    animation: ledger-enter 220ms cubic-bezier(.22, .72, .24, 1) both;
}
@keyframes ledger-enter {
    from { opacity: 0; transform: translate3d(0, 8px, 0); }
    to { opacity: 1; transform: translate3d(0, 0, 0); }
}

/* Lista de projetos Campo */
.projects-list { display: grid; grid-template-columns: repeat(auto-fit, minmax(min(100%, 340px), 1fr)); gap: .85rem; }
.project-list-card {
    display: grid;
    gap: .85rem;
    min-width: 0;
    padding: clamp(.95rem, 2vw, 1.15rem);
    border: 1px solid var(--member-line);
    border-radius: 16px;
    background: var(--member-soft);
    transition: border-color .15s ease, box-shadow .15s ease, transform .15s ease;
}
.project-list-card:hover { border-color: var(--ui-color-primary); box-shadow: var(--ui-shadow-sm); transform: translateY(-1px); }
.project-list-head { display: flex; flex-wrap: wrap; align-items: flex-start; justify-content: space-between; gap: .65rem; }
.project-list-title-link { display: flex; align-items: center; gap: .7rem; min-width: 0; flex: 1 1 200px; text-decoration: none; color: inherit; }
.project-list-title-copy { display: grid; gap: .15rem; min-width: 0; }
.project-list-title-copy strong { color: var(--member-text); font-size: .98rem; font-weight: 800; line-height: 1.25; overflow-wrap: anywhere; }
.project-list-title-copy span { color: var(--member-muted); font-size: .78rem; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
.project-list-badges { display: flex; flex-wrap: wrap; gap: .35rem; align-items: center; }
.project-list-progress { display: grid; gap: .38rem; padding: .65rem .75rem; border: 1px solid var(--member-line); border-radius: 12px; background: var(--member-card); }
.project-list-progress-meta { display: flex; flex-wrap: wrap; justify-content: space-between; gap: .25rem .6rem; font-size: .76rem; color: var(--member-muted); font-variant-numeric: tabular-nums; }
.project-list-progress-meta strong { color: var(--member-text); font-weight: 800; }
.project-list-track { height: 8px; border-radius: 999px; background: var(--ui-color-surface-muted); overflow: hidden; }
.project-list-track span { display: block; height: 100%; border-radius: 999px; background: var(--ui-color-success); transition: width .3s ease; }
.project-list-progress.is-warning .project-list-track span { background: var(--ui-color-warning); }
.project-list-progress.is-danger .project-list-track span { background: var(--ui-color-danger); }
.project-list-stats { display: grid; grid-template-columns: repeat(3, minmax(0, 1fr)); gap: .5rem; margin: 0; }
.project-list-stats .member-metric { padding: .6rem .65rem; border: 1px solid var(--member-line); border-radius: 11px; background: var(--member-card); }
.project-list-stats .member-metric dd { font-size: clamp(.86rem, 2.5vw, 1.02rem); }
.project-list-foot { display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: .6rem; padding-top: .2rem; border-top: 1px solid var(--member-line); }
.project-list-foot .member-details { flex: 1 1 160px; }
@media (max-width: 480px) {
    .project-list-stats { grid-template-columns: 1fr 1fr; }
    .project-list-stats .member-metric:last-child { grid-column: 1 / -1; }
    .project-list-foot .member-button { width: 100%; }
}

@media (min-width: 680px) {
    .ledger-kpi-grid { grid-template-columns: repeat(4, minmax(0, 1fr)); }
}
@media (max-width: 620px) {
    .ledger-donut-layout { grid-template-columns: 1fr; }
    .ledger-donut-wrap { padding-bottom: .25rem; }
}
@media (prefers-reduced-motion: reduce) {
    .member-page .portal-skeleton, .member-page .portal-loading-value, .ledger-panel-enter { animation: none; }
    .member-details summary::after, .ledger-progress-fill { transition: none; }
}
</style>
@endpush
@endonce
