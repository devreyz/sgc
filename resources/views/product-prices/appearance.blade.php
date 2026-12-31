@push('styles')
<style>
/* Sinorb Campo + Esmeralda — Portal de Produtos e Preços (Light + Dark, responsivo, sem blur pesado) */
html, body { min-width: 0; }
.price-portal {
    --pp-card: var(--ui-color-surface, #fffefb);
    --pp-soft: var(--ui-color-surface-soft, #f2f4ef);
    --pp-line: var(--ui-color-border, #d9e0d7);
    --pp-line-strong: var(--ui-color-border-strong, #bbc9bd);
    --pp-text: var(--ui-color-text, #1d2922);
    --pp-muted: var(--ui-color-text-secondary, #5a6a60);
    --pp-faint: var(--ui-color-text-muted, #7a877d);
    --pp-primary: var(--ui-color-primary, #173c2e);
    --pp-accent: var(--theme-accent, var(--ui-color-accent, #c7f464));
    --pp-on-accent: var(--theme-on-accent, #102a1f);
    --pp-brand-grad: var(--theme-gradient-brand, var(--ui-color-primary, #173c2e));
    --pp-on-brand: var(--theme-on-emerald, #ffffff);
    --pp-hero-bg: var(--theme-gradient-hero, #173c2e);
    --pp-hero-ink: var(--theme-hero-text, #f6fbf7);
    --pp-hero-muted: var(--theme-hero-muted, rgba(246, 251, 247, .82));
    --pp-success: var(--ui-color-success, #22864c);
    --pp-success-soft: var(--ui-color-success-soft, #edf8f1);
    --pp-warning: var(--ui-color-warning, #c38418);
    --pp-warning-soft: var(--ui-color-warning-soft, #fff7e8);
    --pp-danger: var(--ui-color-danger, #cf5050);
    --pp-danger-soft: var(--ui-color-danger-soft, #fff1f1);
    --pp-info: var(--ui-color-info, #3478d4);
    --pp-info-soft: var(--ui-color-info-soft, #eef4ff);

    grid-column: 1 / -1;
    width: min(100%, var(--app-workspace-max, 1760px));
    max-width: 100%;
    margin-inline: auto;
    min-width: 0;
    display: grid;
    gap: clamp(.85rem, 2vw, 1.15rem);
    align-content: start;
    overflow-x: clip;
    color: var(--pp-text);
}
.price-portal > *, .price-portal .price-panel > * { min-width: 0; max-width: 100%; }

/* Hero Esmeralda Campo */
.price-portal .price-hero {
    position: relative;
    isolation: isolate;
    overflow: hidden;
    display: grid;
    gap: 1rem;
    padding: clamp(1.1rem, 2.8vw, 1.6rem);
    border-radius: var(--ui-radius-hero, 1.5rem);
    border: 1px solid color-mix(in srgb, var(--pp-accent) 20%, transparent);
    background: var(--pp-hero-bg);
    color: var(--pp-hero-ink);
    box-shadow: var(--ui-shadow-primary, var(--ui-shadow-sm));
}
.price-portal .price-hero::before {
    content: "";
    position: absolute;
    inset: 0 0 auto;
    height: 3px;
    background: var(--theme-gradient-accent-bar, var(--pp-accent));
    pointer-events: none;
}
.price-portal .price-hero::after {
    content: "";
    position: absolute;
    right: -55px;
    top: -65px;
    z-index: -1;
    width: 210px;
    height: 210px;
    border-radius: 999px;
    border: 26px solid color-mix(in srgb, var(--pp-hero-ink) 6%, transparent);
    pointer-events: none;
}
.price-portal .price-hero-row {
    display: flex;
    flex-wrap: wrap;
    justify-content: space-between;
    align-items: center;
    gap: .9rem;
    position: relative;
    z-index: 1;
}
.price-portal .price-hero-eyebrow {
    display: inline-flex;
    align-items: center;
    gap: .35rem;
    margin-bottom: .25rem;
    color: var(--pp-accent);
    font-size: .72rem;
    font-weight: 800;
    letter-spacing: .06em;
    text-transform: uppercase;
}
.price-portal .price-hero h1 {
    margin: .1rem 0;
    color: var(--pp-hero-ink);
    font-size: clamp(1.32rem, 3.4vw, 1.9rem);
    font-weight: 820;
    letter-spacing: -.028em;
    line-height: 1.18;
    overflow-wrap: anywhere;
}
.price-portal .price-hero p {
    margin: 0;
    color: var(--pp-hero-muted);
    font-size: .87rem;
    line-height: 1.4;
}
.price-portal .price-hero-actions { display: flex; flex-wrap: wrap; gap: .5rem; align-items: center; }
.price-portal .price-hero-kpis {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(min(100%, 145px), 1fr));
    gap: .6rem;
    position: relative;
    z-index: 1;
}
.price-portal .price-hero-kpi {
    display: grid;
    gap: .15rem;
    min-width: 0;
    padding: .7rem .85rem;
    border-radius: 13px;
    border: 1px solid rgba(255, 255, 255, .14);
    background: rgba(255, 255, 255, .09);
}
.price-portal .price-hero-kpi span { font-size: .72rem; color: var(--pp-hero-muted); font-weight: 620; }
.price-portal .price-hero-kpi strong { font-size: clamp(1.05rem, 2.5vw, 1.35rem); font-weight: 830; color: var(--pp-hero-ink); font-variant-numeric: tabular-nums; }

/* Botões Campo */
.price-portal .ui-btn {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    gap: .42rem;
    min-height: 40px;
    padding: .48rem .92rem;
    font-size: .85rem;
    font-weight: 720;
    border-radius: var(--ui-radius-control, 12px);
    text-decoration: none;
    cursor: pointer;
    transition: filter .15s ease, border-color .15s ease, background-color .15s ease;
}
.price-portal .ui-btn.ui-btn--primary {
    --ui-tone: var(--pp-on-brand);
    background: var(--pp-brand-grad);
    color: var(--pp-on-brand);
    border-color: transparent;
    box-shadow: var(--ui-shadow-primary, none);
}
.price-portal .ui-btn.ui-btn--primary:hover:not(:disabled) { filter: brightness(1.06); color: var(--pp-on-brand); }
.price-portal .ui-btn--soft { background: var(--pp-soft); border: 1px solid var(--pp-line); color: var(--pp-text); }
.price-portal .ui-btn--soft:hover:not(:disabled) { border-color: var(--pp-primary); }
.price-portal .ui-btn--ghost { background: transparent; border: 1px solid var(--pp-line); color: var(--pp-muted); }
.price-portal .ui-btn--ghost:hover:not(:disabled) { color: var(--pp-text); background: var(--pp-soft); }
.price-portal .ui-btn--danger { background: var(--pp-danger-soft); border: 1px solid color-mix(in srgb, var(--pp-danger) 30%, transparent); color: var(--pp-danger); }
.price-portal .price-hero .ui-btn--primary { background: var(--pp-accent); color: var(--pp-on-accent); border-color: transparent; box-shadow: none; }
.price-portal .price-hero .ui-btn--soft { background: rgba(255, 255, 255, .14); border-color: rgba(255, 255, 255, .24); color: var(--pp-hero-ink); }
.price-portal .price-hero .ui-btn--soft:hover { background: rgba(255, 255, 255, .24); color: var(--pp-hero-ink); }

/* Abas */
.price-portal .pp-tabs {
    display: flex;
    gap: .4rem;
    padding: .42rem;
    border: 1px solid var(--pp-line);
    border-radius: 15px;
    background: var(--pp-card);
    box-shadow: var(--ui-shadow-sm);
    overflow-x: auto;
    scrollbar-width: none;
}
.price-portal .pp-tabs::-webkit-scrollbar { display: none; }
.price-portal .pp-tab {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    gap: .45rem;
    flex: 1 1 auto;
    min-height: 40px;
    padding: .48rem .95rem;
    border-radius: 10px;
    color: var(--pp-muted);
    font-size: .84rem;
    font-weight: 720;
    text-decoration: none;
    white-space: nowrap;
    transition: background-color .15s ease, color .15s ease;
}
.price-portal .pp-tab:hover { background: var(--pp-soft); color: var(--pp-text); }
.price-portal .pp-tab.is-active { background: var(--pp-brand-grad); color: var(--pp-on-brand); box-shadow: var(--ui-shadow-primary, none); font-weight: 800; }

/* Painéis e Cards */
.price-portal .price-panel {
    min-width: 0;
    display: grid;
    gap: .95rem;
    border: 1px solid var(--pp-line);
    background: var(--pp-card);
    border-radius: var(--ui-radius-card, 1.25rem);
    padding: clamp(.95rem, 2.2vw, 1.4rem);
    box-shadow: var(--ui-shadow-sm);
    overflow-wrap: anywhere;
}
.price-portal .pp-panel-head { display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: .65rem; }
.price-portal .pp-panel-head h2 { margin: 0; font-size: 1.08rem; font-weight: 800; color: var(--pp-text); display: flex; align-items: center; gap: .45rem; }
.price-portal .pp-panel-head p { margin: .15rem 0 0; font-size: .8rem; color: var(--pp-muted); }

/* Filtros */
.price-portal .pp-filters {
    display: grid;
    grid-template-columns: minmax(0, 1.5fr) repeat(3, minmax(0, .8fr)) auto;
    gap: .55rem;
    align-items: end;
}
@media (max-width: 900px) {
    .price-portal .pp-filters { grid-template-columns: repeat(2, minmax(0, 1fr)); }
    .price-portal .pp-filters .pp-filter-search { grid-column: 1 / -1; }
}
@media (max-width: 520px) {
    .price-portal .pp-filters { grid-template-columns: 1fr; }
}

.price-portal :is(input.ui-input, textarea.ui-input, select.ui-input) {
    width: 100%;
    min-width: 0;
    min-height: 42px;
    border: 1px solid var(--pp-line-strong);
    border-radius: 11px;
    background: var(--pp-card);
    color: var(--pp-text);
    padding: .5rem .75rem;
    font-size: .92rem;
}
.price-portal :is(input.ui-input, textarea.ui-input, select.ui-input):focus {
    outline: none;
    border-color: var(--pp-primary);
    box-shadow: 0 0 0 3px color-mix(in srgb, var(--pp-accent) 30%, transparent);
}
[data-theme="dark"] .price-portal :is(input, select, textarea) { color-scheme: dark; }

/* Grid de Produtos e Tabelas */
.price-portal .pp-grid {
    display: grid;
    grid-template-columns: repeat(auto-fill, minmax(min(100%, 310px), 1fr));
    gap: .7rem;
}
.price-portal .price-tile {
    min-width: 0;
    display: flex;
    justify-content: space-between;
    align-items: center;
    gap: .7rem;
    padding: .85rem .95rem;
    border: 1px solid var(--pp-line);
    border-radius: 14px;
    background: var(--pp-soft);
    color: var(--pp-text);
    overflow-wrap: anywhere;
    transition: border-color .15s ease, background-color .15s ease;
}
.price-portal .price-tile:hover { border-color: var(--pp-primary); background: var(--pp-card); text-decoration: none; }
.price-portal .price-tile small { display: block; color: var(--pp-muted); margin-top: .18rem; font-size: .78rem; }
.price-portal .price-tile img { flex-shrink: 0; }
.price-portal .price-tile .ui-btn { flex-shrink: 0; white-space: nowrap; }

.price-portal .pp-badges { display: flex; flex-wrap: wrap; gap: .3rem; margin-top: .32rem; }
.price-portal .pp-badge {
    display: inline-flex;
    align-items: center;
    gap: .25rem;
    padding: .14rem .5rem;
    border-radius: 999px;
    border: 1px solid var(--pp-line);
    background: var(--pp-card);
    color: var(--pp-muted);
    font-size: .68rem;
    font-weight: 740;
    white-space: nowrap;
}
.price-portal .pp-badge.is-high { background: var(--pp-success-soft); border-color: color-mix(in srgb, var(--pp-success) 30%, transparent); color: var(--pp-success); }
.price-portal .pp-badge.is-medium { background: var(--pp-info-soft); border-color: color-mix(in srgb, var(--pp-info) 30%, transparent); color: var(--pp-info); }
.price-portal .pp-badge.is-low { background: var(--pp-warning-soft); border-color: color-mix(in srgb, var(--pp-warning) 30%, transparent); color: var(--pp-warning); }
.price-portal .pp-badge.is-off { background: var(--pp-danger-soft); border-color: color-mix(in srgb, var(--pp-danger) 30%, transparent); color: var(--pp-danger); }

/* Linhas / Cards da tabela de preços */
.price-portal .pp-price-list { display: grid; grid-template-columns: repeat(auto-fill, minmax(min(100%, 340px), 1fr)); gap: .72rem; list-style: none; padding: 0; margin: 0; }
.price-portal .pp-item-card {
    display: grid;
    gap: .7rem;
    padding: .9rem 1rem;
    border: 1px solid var(--pp-line);
    border-radius: 16px;
    background: var(--pp-card);
    box-shadow: var(--ui-shadow-xs, none);
    transition: border-color .16s ease, opacity .16s ease, background-color .16s ease;
}
.price-portal .pp-item-card:hover { border-color: var(--pp-line-strong); }
.price-portal .pp-item-card.is-inactive {
    background: var(--pp-soft);
    border-style: dashed;
    border-color: var(--pp-line-strong);
    opacity: .78;
}
.price-portal .pp-item-card-head {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: .65rem;
    min-width: 0;
}
.price-portal .pp-item-card-title {
    display: flex;
    align-items: center;
    gap: .68rem;
    min-width: 0;
    flex: 1 1 auto;
}
.price-portal .pp-item-card-meta { display: flex; flex-wrap: wrap; align-items: center; gap: .32rem; margin-top: .15rem; }
.price-portal .pp-unit-pill {
    display: inline-flex;
    align-items: center;
    padding: .12rem .48rem;
    border-radius: 999px;
    background: var(--pp-soft);
    border: 1px solid var(--pp-line);
    color: var(--pp-muted);
    font-size: .7rem;
    font-weight: 760;
    white-space: nowrap;
    flex-shrink: 0;
}
.price-portal .pp-item-card-foot {
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    gap: .45rem;
    padding-top: .6rem;
    border-top: 1px solid var(--pp-line);
}
.price-portal .pp-price-field {
    position: relative;
    display: flex;
    align-items: center;
    flex: 1 1 130px;
    min-width: 0;
}
.price-portal .pp-price-prefix {
    position: absolute;
    left: .72rem;
    font-size: .82rem;
    font-weight: 780;
    color: var(--pp-muted);
    pointer-events: none;
}
.price-portal .pp-price-input {
    width: 100% !important;
    padding-left: 2.25rem !important;
    text-align: right;
    font-weight: 820;
    font-variant-numeric: tabular-nums;
}
.price-portal .pp-toggle-btn {
    display: inline-flex;
    align-items: center;
    gap: .3rem;
    min-height: 32px;
    padding: 0 .68rem;
    border-radius: 999px;
    border: 1px solid color-mix(in srgb, var(--pp-success) 32%, transparent);
    background: var(--pp-success-soft);
    color: var(--pp-success);
    font-size: .72rem;
    font-weight: 780;
    white-space: nowrap;
    cursor: pointer;
    flex-shrink: 0;
    transition: background-color .15s ease, color .15s ease, border-color .15s ease;
}
.price-portal .pp-toggle-btn.is-off {
    border-color: var(--pp-line-strong);
    background: var(--pp-card);
    color: var(--pp-muted);
}
.price-portal .pp-status-pills { display: flex; flex-wrap: wrap; gap: .38rem; }
.price-portal .pp-status-pill {
    display: inline-flex;
    align-items: center;
    gap: .3rem;
    min-height: 34px;
    padding: 0 .82rem;
    border: 1px solid var(--pp-line);
    border-radius: 999px;
    background: var(--pp-soft);
    color: var(--pp-muted);
    font-size: .78rem;
    font-weight: 750;
    cursor: pointer;
}
.price-portal .pp-status-pill.is-active {
    background: var(--pp-brand-grad);
    border-color: transparent;
    color: var(--pp-on-brand);
}
.price-portal .pp-default-banner {
    display: flex;
    align-items: flex-start;
    gap: .55rem;
    padding: .7rem .9rem;
    border-radius: 13px;
    border: 1px solid color-mix(in srgb, var(--pp-accent) 42%, transparent);
    background: rgba(255, 255, 255, .1);
    color: var(--pp-hero-ink);
    font-size: .8rem;
    line-height: 1.38;
    position: relative;
    z-index: 1;
}
.price-portal .pp-default-banner i { font-size: 1.05rem; color: var(--pp-accent); flex-shrink: 0; margin-top: 1px; }
.price-portal .pp-tools-accordion {
    border: 1px solid var(--pp-line);
    border-radius: 14px;
    background: var(--pp-soft);
    padding: .72rem .9rem;
}
.price-portal .pp-tools-accordion summary {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: .5rem;
    font-size: .84rem;
    font-weight: 780;
    color: var(--pp-text);
    cursor: pointer;
    list-style: none;
}
.price-portal .pp-tools-accordion summary::-webkit-details-marker { display: none; }
.price-portal .pp-tools-accordion[open] summary { margin-bottom: .75rem; padding-bottom: .55rem; border-bottom: 1px solid var(--pp-line); }

/* Comparação responsiva: cards no mobile, tabela completa no desktop */
.price-portal .pp-compare-mobile { display: none; gap: .6rem; }
.price-portal .pp-compare-desktop { display: block; overflow-x: auto; }
.price-portal .pp-compare-card {
    display: grid;
    gap: .55rem;
    padding: .85rem .95rem;
    border: 1px solid var(--pp-line);
    border-radius: 14px;
    background: var(--pp-soft);
}
.price-portal .pp-compare-card-head { display: flex; align-items: center; justify-content: space-between; gap: .6rem; }
.price-portal .pp-compare-grid { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: .5rem; }
.price-portal .pp-compare-cell { display: grid; gap: .1rem; padding: .5rem .65rem; border-radius: 10px; background: var(--pp-card); border: 1px solid var(--pp-line); }
.price-portal .pp-compare-cell small { font-size: .68rem; color: var(--pp-muted); overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
.price-portal .pp-compare-cell strong { font-size: .92rem; font-variant-numeric: tabular-nums; color: var(--pp-text); }
@media (max-width: 720px) {
    .price-portal .pp-compare-mobile { display: grid; }
    .price-portal .pp-compare-desktop { display: none; }
}

/* Gráficos SVG e Barras */
.price-portal .pp-chart-grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(min(100%, 340px), 1fr)); gap: 1rem; }
.price-portal .pp-bar-list { display: grid; gap: .7rem; }
.price-portal .pp-bar-row { display: grid; gap: .28rem; }
.price-portal .pp-bar-meta { display: flex; justify-content: space-between; gap: .6rem; font-size: .82rem; }
.price-portal .pp-bar-meta span { color: var(--pp-muted); min-width: 0; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
.price-portal .pp-bar-meta strong { color: var(--pp-text); font-weight: 800; white-space: nowrap; font-variant-numeric: tabular-nums; }
.price-portal .pp-bar-track { height: 10px; border-radius: 999px; background: var(--pp-soft); border: 1px solid var(--pp-line); overflow: hidden; }
.price-portal .pp-bar-fill { display: block; height: 100%; border-radius: 999px; background: var(--pp-success); }

/* Matriz de Sazonalidade por Região */
.price-portal .pp-region-pills { display: flex; flex-wrap: wrap; gap: .38rem; }
.price-portal .pp-region-pill {
    display: inline-flex;
    align-items: center;
    min-height: 34px;
    padding: 0 .82rem;
    border: 1px solid var(--pp-line);
    border-radius: 999px;
    background: var(--pp-soft);
    color: var(--pp-muted);
    font-size: .78rem;
    font-weight: 740;
    text-decoration: none;
}
.price-portal .pp-region-pill.is-active { background: var(--pp-brand-grad); color: var(--pp-on-brand); border-color: transparent; }
.price-portal .pp-season-scroll { overflow-x: auto; max-width: 100%; overscroll-behavior-x: contain; touch-action: pan-x pan-y; }
.price-portal .pp-season-table { width: 100%; min-width: 680px; border-collapse: separate; border-spacing: 0 5px; font-size: .78rem; }
.price-portal .pp-season-table th { padding: .35rem .25rem; color: var(--pp-faint); font-weight: 760; text-align: center; }
.price-portal .pp-season-table th:first-child { text-align: left; padding-left: .5rem; min-width: 160px; }
.price-portal .pp-season-table th.is-current { color: var(--pp-primary); }
.price-portal .pp-season-cell { padding: .28rem .2rem; text-align: center; }
.price-portal .pp-season-dot { display: inline-block; width: 100%; min-width: 26px; height: 22px; border-radius: 6px; line-height: 22px; font-size: .64rem; font-weight: 800; }
.price-portal .pp-season-dot.is-high { background: var(--pp-success-soft); color: var(--pp-success); border: 1px solid color-mix(in srgb, var(--pp-success) 30%, transparent); }
.price-portal .pp-season-dot.is-medium { background: var(--pp-info-soft); color: var(--pp-info); border: 1px solid color-mix(in srgb, var(--pp-info) 24%, transparent); }
.price-portal .pp-season-dot.is-low { background: var(--pp-warning-soft); color: var(--pp-warning); border: 1px solid color-mix(in srgb, var(--pp-warning) 30%, transparent); }
.price-portal .pp-season-dot.is-now { outline: 2px solid var(--pp-primary); outline-offset: 1px; }

/* Dialog sem blur pesado */
.price-portal .price-dialog {
    width: min(38rem, calc(100% - 1.5rem));
    max-height: 90dvh;
    margin: auto;
    overflow-y: auto;
    color: var(--pp-text);
    background: var(--pp-card);
    border: 1px solid var(--pp-line);
    border-radius: 22px;
    padding: 1.25rem;
    box-shadow: var(--ui-shadow-lg);
}
.price-portal .price-dialog::backdrop { background: rgba(11, 27, 21, 0.56); }
.price-portal .pp-form-section {
    grid-column: 1 / -1;
    display: grid;
    gap: .75rem;
    padding: .85rem;
    border: 1px solid var(--pp-line);
    border-radius: 14px;
    background: var(--pp-soft);
}
.price-portal .pp-form-section-title { display: flex; align-items: center; justify-content: space-between; gap: .5rem; flex-wrap: wrap; font-size: .82rem; font-weight: 800; color: var(--pp-text); }
.price-portal .pp-form-grid-2 { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: .7rem; }

/* Catálogo & Lookup */
.price-portal .price-paper-row { display: grid; grid-template-columns: minmax(0, 1fr) minmax(5.4rem, 8rem); align-items: center; gap: .65rem; padding-block: .65rem; border-bottom: 1px solid var(--pp-line); }
.price-portal .catalog-search { display: grid; grid-template-columns: minmax(0, 1fr) auto; gap: .55rem; }
.price-portal .catalog-actions { flex-shrink: 0; }
.price-portal .catalog-actions:empty { display: none; }
.price-portal .catalog-form { grid-template-columns: minmax(0, 1fr); align-items: end; }
.price-portal .catalog-form > label { display: grid; gap: .35rem; min-width: 0; font-size: .85rem; font-weight: 700; color: var(--pp-muted); }
.price-portal .catalog-form > [data-campo-icon-picker], .price-portal .catalog-form > h2 { grid-column: 1 / -1; }
.price-portal :is(#requests, #new-global) { scroll-margin-top: 5.25rem; }
.fiscal-entry label:not(:has(input[type=checkbox])) { display: grid; gap: .35rem; min-width: 0; }
.fiscal-entry fieldset { min-width: 0; border: none; padding: 0; margin: 0; }
.fiscal-entry [hidden], [data-catalog-lookup] [hidden] { display: none !important; }
#catalog-matches button { display: flex; align-items: center; gap: .7rem; text-align: left; padding: .58rem .7rem; border: 1px solid var(--pp-line); background: var(--pp-card); border-radius: 12px; cursor: pointer; }
#catalog-matches button:is(:hover, :focus-visible) { border-color: var(--pp-primary); background: var(--pp-soft); }
#catalog-matches small { display: block; color: var(--pp-muted); font-size: .74rem; }

html[data-theme="dark"] .price-portal .pp-badge.is-high,
[data-theme="dark"] .price-portal .pp-badge.is-high { color: #6ee7b7; }
html[data-theme="dark"] .price-portal .pp-season-dot.is-high,
[data-theme="dark"] .price-portal .pp-season-dot.is-high { color: #6ee7b7; }
html[data-theme="dark"] .price-portal .price-dialog::backdrop,
[data-theme="dark"] .price-portal .price-dialog::backdrop { background: rgba(2, 8, 6, 0.72); }

@media (min-width: 768px) {
    .price-portal #new-global, .price-portal #requests .catalog-form { grid-template-columns: repeat(2, minmax(0, 1fr)); }
    .price-portal #requests .catalog-form > div:last-child, .price-portal #new-global > button { justify-self: end; }
}
@media (max-width: 767px) {
    .price-portal { padding-bottom: calc(6.5rem + env(safe-area-inset-bottom)); }
    .price-portal .pp-tabs { display: none; }
}
@media (max-width: 640px) {
    .price-portal .price-dialog { inset: auto 0 0; margin: 0; width: 100%; max-width: 100%; border-radius: 22px 22px 0 0; border-bottom: 0; padding: 1.15rem 1rem max(1.25rem, env(safe-area-inset-bottom)); }
    .price-portal .pp-form-grid-2 { grid-template-columns: 1fr; }
}
@media (max-width: 480px) {
    .price-portal .catalog-entry:has(.catalog-actions > :nth-child(2)) { flex-direction: column; align-items: stretch; }
    .price-portal .catalog-entry .catalog-actions { justify-content: flex-start; }
    .price-portal .pp-price-row-actions { width: 100%; justify-content: flex-end; }
    .price-portal .pp-price-input { flex: 1 1 110px; width: auto !important; }
}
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
