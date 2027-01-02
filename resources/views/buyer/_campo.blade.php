@once
@push('styles')
<style>
/* Sinorb Campo + Esmeralda — Portal da Organização Compradora (100% responsivo, Light & Dark) */
.buyer-page {
    --bp-card: var(--ui-color-surface, #fffefb);
    --bp-soft: var(--ui-color-surface-soft, #f2f4ef);
    --bp-line: var(--ui-color-border, #d9e0d7);
    --bp-line-strong: var(--ui-color-border-strong, #bbc9bd);
    --bp-text: var(--ui-color-text, #1d2922);
    --bp-muted: var(--ui-color-text-secondary, #5a6a60);
    --bp-faint: var(--ui-color-text-muted, #7a877d);
    --bp-primary: var(--ui-color-primary, #173c2e);
    --bp-accent: var(--theme-accent, var(--ui-color-accent, #c7f464));
    --bp-on-accent: var(--theme-on-accent, #102a1f);
    --bp-brand-grad: var(--theme-gradient-brand, var(--ui-color-primary, #173c2e));
    --bp-on-brand: var(--theme-on-emerald, #ffffff);
    --bp-hero-bg: var(--theme-gradient-hero, #173c2e);
    --bp-hero-ink: var(--theme-hero-text, #f6fbf7);
    --bp-hero-muted: var(--theme-hero-muted, rgba(246, 251, 247, .82));
    --bp-success: var(--ui-color-success, #22864c);
    --bp-success-soft: var(--ui-color-success-soft, #edf8f1);
    --bp-warning: var(--ui-color-warning, #c38418);
    --bp-warning-soft: var(--ui-color-warning-soft, #fff7e8);
    --bp-danger: var(--ui-color-danger, #cf5050);
    --bp-danger-soft: var(--ui-color-danger-soft, #fff1f1);
    --bp-info: var(--ui-color-info, #3478d4);
    --bp-info-soft: var(--ui-color-info-soft, #eef4ff);

    grid-column: 1 / -1;
    width: min(100%, var(--app-workspace-max, 1760px));
    max-width: 100%;
    margin-inline: auto;
    min-width: 0;
    display: grid;
    gap: clamp(.8rem, 2vw, 1.15rem);
    align-content: start;
    overflow-x: clip;
    color: var(--bp-text);
}
.buyer-page > *, .buyer-page .bp-panel > * { min-width: 0; max-width: 100%; }

.buyer-page .bp-hero {
    position: relative;
    isolation: isolate;
    overflow: hidden;
    display: grid;
    gap: .82rem;
    padding: clamp(1rem, 2.2vw, 1.4rem) clamp(1.1rem, 2.6vw, 1.65rem);
    border-radius: 22px;
    background: var(--bp-hero-bg);
    color: var(--bp-hero-ink);
    box-shadow: var(--ui-shadow-primary, var(--ui-shadow-sm));
    --cx-ring-size: 5.5rem;
}
.buyer-page .bp-hero::before {
    position: absolute;
    z-index: -1;
    inset: 0;
    border-radius: inherit;
    pointer-events: none;
    content: "";
    background: radial-gradient(
        circle at 98% 145%,
        transparent calc(var(--cx-ring-size) - 1px),
        var(--bp-accent) var(--cx-ring-size),
        transparent calc(var(--cx-ring-size) + 1px),
        transparent calc(var(--cx-ring-size) * 1.375 - 1px),
        var(--bp-accent) calc(var(--cx-ring-size) * 1.375),
        transparent calc(var(--cx-ring-size) * 1.375 + 1px),
        transparent calc(var(--cx-ring-size) * 1.77 - 1px),
        var(--bp-accent) calc(var(--cx-ring-size) * 1.77),
        transparent calc(var(--cx-ring-size) * 1.77 + 1px)
    );
    opacity: .12;
}
.buyer-page .bp-hero-row { display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: .8rem; position: relative; z-index: 1; }
.buyer-page .bp-eyebrow { display: inline-flex; align-items: center; gap: .35rem; margin-bottom: .25rem; color: var(--bp-accent); font-size: .72rem; font-weight: 800; letter-spacing: .06em; text-transform: uppercase; }
.buyer-page .bp-hero h1 { margin: 0; color: var(--bp-hero-ink); font-size: clamp(1.28rem, 3vw, 1.85rem); font-weight: 820; line-height: 1.18; letter-spacing: -.025em; overflow-wrap: anywhere; }
.buyer-page .bp-hero p { margin: .25rem 0 0; color: var(--bp-hero-muted); font-size: .86rem; line-height: 1.4; }
.buyer-page .bp-hero-actions { display: flex; flex-wrap: wrap; gap: .45rem; align-items: center; }

.buyer-page .bp-hero-kpis { display: grid; grid-template-columns: repeat(auto-fit, minmax(min(100%, 145px), 1fr)); gap: .55rem; position: relative; z-index: 1; }
.buyer-page .bp-hero-kpi { display: grid; gap: .15rem; padding: .68rem .85rem; border-radius: 13px; border: 1px solid rgba(255, 255, 255, .14); background: rgba(255, 255, 255, .09); min-width: 0; }
.buyer-page .bp-hero-kpi span { font-size: .72rem; color: var(--bp-hero-muted); font-weight: 640; }
.buyer-page .bp-hero-kpi strong { font-size: clamp(1.02rem, 2.3vw, 1.32rem); font-weight: 830; color: var(--bp-hero-ink); font-variant-numeric: tabular-nums; overflow-wrap: anywhere; }

.buyer-page .bp-btn {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    gap: .4rem;
    min-height: 40px;
    padding: .48rem .95rem;
    border: 1px solid var(--bp-line);
    border-radius: 12px;
    background: var(--bp-soft);
    color: var(--bp-text);
    font: inherit;
    font-size: .85rem;
    font-weight: 720;
    text-decoration: none;
    cursor: pointer;
    min-width: 0;
    max-width: 100%;
    white-space: normal;
    overflow-wrap: anywhere;
    text-align: center;
}
.buyer-page .bp-btn:hover { border-color: var(--bp-primary); }
.buyer-page .bp-btn--primary { background: var(--bp-brand-grad); color: var(--bp-on-brand); border-color: transparent; box-shadow: var(--ui-shadow-primary, none); }
.buyer-page .bp-btn--accent { background: var(--bp-accent); color: var(--bp-on-accent); border-color: transparent; font-weight: 800; }
.buyer-page .bp-btn--ghost-hero { background: rgba(255, 255, 255, .14); border-color: rgba(255, 255, 255, .24); color: var(--bp-hero-ink); }
.buyer-page .bp-btn--danger { background: var(--bp-danger-soft); border-color: color-mix(in srgb, var(--bp-danger) 30%, transparent); color: var(--bp-danger); }

.buyer-page .bp-panel {
    min-width: 0;
    display: grid;
    gap: .85rem;
    padding: clamp(.95rem, 2vw, 1.25rem);
    border: 1px solid var(--bp-line);
    border-radius: 20px;
    background: var(--bp-card);
    box-shadow: var(--ui-shadow-xs);
}
.buyer-page .bp-panel-head { display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: .6rem; }
.buyer-page .bp-panel-head h2 { margin: 0; font-size: 1.04rem; font-weight: 800; display: flex; align-items: center; gap: .42rem; color: var(--bp-text); }
.buyer-page .bp-panel-head p { margin: .15rem 0 0; font-size: .8rem; color: var(--bp-muted); }

.buyer-page .bp-grid-2 { display: grid; grid-template-columns: repeat(auto-fit, minmax(min(100%, 340px), 1fr)); gap: .9rem; }
.buyer-page .bp-grid-cards { display: grid; grid-template-columns: repeat(auto-fill, minmax(min(100%, 300px), 1fr)); gap: .75rem; }

.buyer-page .bp-item {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: .75rem;
    padding: .85rem .95rem;
    border: 1px solid var(--bp-line);
    border-radius: 14px;
    background: var(--bp-soft);
    color: var(--bp-text);
    text-decoration: none;
    transition: border-color .15s ease, background-color .15s ease;
    min-width: 0;
}
.buyer-page a.bp-item:hover { border-color: var(--bp-primary); background: var(--bp-card); }
.buyer-page .bp-item strong { display: block; font-size: .92rem; font-weight: 780; overflow-wrap: anywhere; }
.buyer-page .bp-item small { display: block; font-size: .78rem; color: var(--bp-muted); margin-top: .15rem; }

.buyer-page .bp-badge {
    display: inline-flex;
    align-items: center;
    gap: .28rem;
    padding: .22rem .6rem;
    border-radius: 999px;
    border: 1px solid var(--bp-line);
    background: var(--bp-card);
    color: var(--bp-muted);
    font-size: .72rem;
    font-weight: 760;
    white-space: nowrap;
}
.buyer-page .bp-badge.is-success { background: var(--bp-success-soft); border-color: color-mix(in srgb, var(--bp-success) 30%, transparent); color: var(--bp-success); }
.buyer-page .bp-badge.is-warning { background: var(--bp-warning-soft); border-color: color-mix(in srgb, var(--bp-warning) 30%, transparent); color: var(--bp-warning); }
.buyer-page .bp-badge.is-danger { background: var(--bp-danger-soft); border-color: color-mix(in srgb, var(--bp-danger) 30%, transparent); color: var(--bp-danger); }
.buyer-page .bp-badge.is-info { background: var(--bp-info-soft); border-color: color-mix(in srgb, var(--bp-info) 30%, transparent); color: var(--bp-info); }

.buyer-page .bp-alert { padding: .8rem 1rem; border-radius: 13px; border: 1px solid var(--bp-line); font-size: .86rem; font-weight: 640; }
.buyer-page .bp-alert.is-success { background: var(--bp-success-soft); border-color: color-mix(in srgb, var(--bp-success) 30%, transparent); color: var(--bp-success); }
.buyer-page .bp-alert.is-danger { background: var(--bp-danger-soft); border-color: color-mix(in srgb, var(--bp-danger) 30%, transparent); color: var(--bp-danger); }

.buyer-page :is(input.bp-input, select.bp-input, textarea.bp-input) {
    width: 100%;
    min-width: 0;
    min-height: 42px;
    padding: .5rem .75rem;
    border: 1px solid var(--bp-line-strong);
    border-radius: 11px;
    background: var(--bp-card);
    color: var(--bp-text);
    font: inherit;
    font-size: .92rem;
}
.buyer-page textarea.bp-input { min-height: 88px; resize: vertical; }
[data-theme="dark"] .buyer-page :is(input, select, textarea) { color-scheme: dark; }

.buyer-page .bp-table-wrap { overflow-x: auto; max-width: 100%; overscroll-behavior-x: contain; touch-action: pan-x pan-y; }
.buyer-page .bp-table { width: 100%; min-width: 620px; border-collapse: collapse; font-size: .84rem; }
.buyer-page .bp-table th { padding: .62rem .7rem; border-bottom: 1px solid var(--bp-line); background: var(--bp-soft); color: var(--bp-muted); font-size: .7rem; font-weight: 800; text-transform: uppercase; letter-spacing: .04em; text-align: left; }
.buyer-page .bp-table td { padding: .72rem .7rem; border-bottom: 1px solid var(--bp-line); color: var(--bp-text); vertical-align: middle; }
.buyer-page .bp-table tr:last-child td { border-bottom: 0; }
.buyer-page .bp-num { text-align: right; font-variant-numeric: tabular-nums; white-space: nowrap; }

.buyer-page .bp-bar-list { display: grid; gap: .65rem; }
.buyer-page .bp-bar-row { display: grid; gap: .25rem; }
.buyer-page .bp-bar-meta { display: flex; justify-content: space-between; gap: .6rem; font-size: .82rem; }
.buyer-page .bp-bar-meta span { color: var(--bp-muted); overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
.buyer-page .bp-bar-meta strong { color: var(--bp-text); font-variant-numeric: tabular-nums; white-space: nowrap; }
.buyer-page .bp-bar-track { height: 9px; border-radius: 999px; background: var(--bp-soft); border: 1px solid var(--bp-line); overflow: hidden; }
.buyer-page .bp-bar-fill { display: block; height: 100%; border-radius: 999px; background: var(--bp-success); }

/* Fluxo / stepper de faturamento */
.buyer-page .bp-stepper { display: grid; grid-template-columns: repeat(5, minmax(0, 1fr)); gap: .4rem; }
.buyer-page .bp-step { display: grid; gap: .3rem; padding: .62rem .68rem; border: 1px solid var(--bp-line); border-radius: 12px; background: var(--bp-soft); color: var(--bp-muted); min-width: 0; }
.buyer-page .bp-step-head { display: flex; align-items: center; gap: .38rem; font-size: .74rem; font-weight: 800; }
.buyer-page .bp-step-dot { display: inline-grid; place-items: center; width: 20px; height: 20px; border-radius: 999px; background: var(--bp-card); border: 1px solid var(--bp-line-strong); font-size: .68rem; flex-shrink: 0; color: var(--bp-muted); }
.buyer-page .bp-step span.bp-step-sub { font-size: .7rem; color: var(--bp-faint); line-height: 1.25; }
.buyer-page .bp-step.is-done { background: var(--bp-success-soft); border-color: color-mix(in srgb, var(--bp-success) 32%, transparent); color: var(--bp-success); }
.buyer-page .bp-step.is-done .bp-step-dot { background: var(--bp-success); border-color: var(--bp-success); color: #fff; }
.buyer-page .bp-step.is-active { background: var(--bp-card); border-color: var(--bp-primary); color: var(--bp-primary); box-shadow: 0 0 0 2px color-mix(in srgb, var(--bp-primary) 12%, transparent); }
.buyer-page .bp-step.is-active .bp-step-dot { background: var(--bp-primary); border-color: var(--bp-primary); color: #fff; }
.buyer-page .bp-step.is-warning { background: var(--bp-warning-soft); border-color: color-mix(in srgb, var(--bp-warning) 35%, transparent); color: var(--bp-warning); }
.buyer-page .bp-step.is-warning .bp-step-dot { background: var(--bp-warning); border-color: var(--bp-warning); color: #fff; }

/* Callouts contextuais */
.buyer-page .bp-callout { display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: .75rem; padding: .85rem 1rem; border-radius: 14px; border: 1px solid var(--bp-line); background: var(--bp-soft); color: var(--bp-text); font-size: .84rem; line-height: 1.4; }
.buyer-page .bp-callout-body { display: flex; align-items: flex-start; gap: .62rem; flex: 1; min-width: min(100%, 220px); }
.buyer-page .bp-callout-body > i { font-size: 1.2rem; margin-top: .08rem; flex-shrink: 0; }
.buyer-page .bp-callout-body strong { display: block; font-size: .88rem; font-weight: 800; }
.buyer-page .bp-callout-body span { display: block; font-size: .8rem; opacity: .92; margin-top: .1rem; }
.buyer-page .bp-callout.is-warning { background: var(--bp-warning-soft); border-color: color-mix(in srgb, var(--bp-warning) 36%, transparent); color: var(--bp-text); }
.buyer-page .bp-callout.is-warning .bp-callout-body > i { color: var(--bp-warning); }
.buyer-page .bp-callout.is-info { background: var(--bp-info-soft); border-color: color-mix(in srgb, var(--bp-info) 30%, transparent); color: var(--bp-text); }
.buyer-page .bp-callout.is-info .bp-callout-body > i { color: var(--bp-info); }
.buyer-page .bp-callout.is-success { background: var(--bp-success-soft); border-color: color-mix(in srgb, var(--bp-success) 32%, transparent); color: var(--bp-text); }
.buyer-page .bp-callout.is-success .bp-callout-body > i { color: var(--bp-success); }

/* Barra compacta de progresso financeiro */
.buyer-page .bp-progress { display: grid; gap: .32rem; }
.buyer-page .bp-progress-meta { display: flex; justify-content: space-between; gap: .5rem; font-size: .74rem; color: var(--bp-muted); font-weight: 700; }
.buyer-page .bp-progress-meta strong { color: var(--bp-text); font-variant-numeric: tabular-nums; }
.buyer-page .bp-progress-track { height: 7px; border-radius: 999px; background: var(--bp-soft); border: 1px solid var(--bp-line); overflow: hidden; }
.buyer-page .bp-progress-fill { display: block; height: 100%; border-radius: 999px; background: var(--bp-success); }
.buyer-page .bp-hero .bp-progress-track { background: rgba(255, 255, 255, .16); border-color: rgba(255, 255, 255, .12); }
.buyer-page .bp-hero .bp-progress-fill { background: var(--bp-accent); }
.buyer-page .bp-hero .bp-progress-meta, .buyer-page .bp-hero .bp-progress-meta strong { color: var(--bp-hero-ink); }

/* Cards mobile de distribuições / itens */
.buyer-page .bp-dist-cards { display: none; gap: .6rem; }
.buyer-page .bp-dist-card { display: grid; gap: .5rem; padding: .8rem .9rem; border: 1px solid var(--bp-line); border-radius: 13px; background: var(--bp-soft); min-width: 0; }
.buyer-page .bp-dist-card-top { display: flex; align-items: flex-start; justify-content: space-between; gap: .6rem; }
.buyer-page .bp-dist-product { display: flex; align-items: center; gap: .55rem; min-width: 0; }
.buyer-page .bp-dist-product strong { display: block; font-size: .88rem; font-weight: 800; line-height: 1.25; overflow-wrap: anywhere; }
.buyer-page .bp-dist-product small { display: block; font-size: .75rem; color: var(--bp-muted); margin-top: .08rem; }
.buyer-page .bp-dist-value { font-size: .95rem; font-weight: 830; color: var(--bp-text); font-variant-numeric: tabular-nums; white-space: nowrap; }
.buyer-page .bp-dist-meta { display: flex; flex-wrap: wrap; gap: .35rem .85rem; padding-top: .45rem; border-top: 1px solid var(--bp-line); font-size: .76rem; color: var(--bp-muted); font-variant-numeric: tabular-nums; }
.buyer-page .bp-dist-meta span { display: inline-flex; align-items: center; gap: .25rem; }

/* Área de envio de documentos e notas */
.buyer-page .bp-upload-box { display: grid; gap: .8rem; padding: .95rem; border: 1.5px dashed var(--bp-line-strong); border-radius: 14px; background: var(--bp-soft); }
.buyer-page .bp-upload-head { display: flex; align-items: center; gap: .5rem; font-size: .9rem; font-weight: 800; color: var(--bp-text); }
.buyer-page .bp-upload-head i { color: var(--bp-primary); font-size: 1.15rem; }
.buyer-page .bp-file-input { width: 100%; padding: .6rem .75rem; border: 1px solid var(--bp-line-strong); border-radius: 11px; background: var(--bp-card); color: var(--bp-text); font: inherit; font-size: .84rem; }
.buyer-page .bp-file-input::file-selector-button { margin-right: .65rem; padding: .35rem .7rem; border: 0; border-radius: 8px; background: var(--bp-primary); color: #fff; font: inherit; font-size: .78rem; font-weight: 700; cursor: pointer; }

/* Grade de atalhos rápidos */
.buyer-page .bp-quick-grid { display: grid; grid-template-columns: repeat(4, minmax(0, 1fr)); gap: .6rem; }
.buyer-page .bp-quick-tile { display: grid; gap: .35rem; justify-items: start; padding: .82rem .9rem; border: 1px solid var(--bp-line); border-radius: 14px; background: var(--bp-card); color: var(--bp-text); text-decoration: none; box-shadow: var(--ui-shadow-sm); transition: border-color .15s ease; min-width: 0; }
.buyer-page .bp-quick-tile:hover { border-color: var(--bp-primary); }
.buyer-page .bp-quick-icon { display: inline-grid; place-items: center; width: 34px; height: 34px; border-radius: 10px; background: var(--bp-soft); color: var(--bp-primary); font-size: 1.1rem; }
.buyer-page .bp-quick-tile strong { font-size: .84rem; font-weight: 800; }
.buyer-page .bp-quick-tile small { font-size: .72rem; color: var(--bp-muted); line-height: 1.25; }

/* Faixa de metadados compactos */
.buyer-page .bp-meta-strip { display: flex; flex-wrap: wrap; gap: .4rem; align-items: center; }
.buyer-page .bp-meta-chip { display: inline-flex; align-items: center; gap: .28rem; padding: .2rem .55rem; border-radius: 999px; background: var(--bp-card); border: 1px solid var(--bp-line); font-size: .72rem; color: var(--bp-muted); font-weight: 660; white-space: nowrap; }

/* Abas segmentadas (somatória / por unidade / individuais) */
.buyer-page .bp-tabs { display: flex; flex-wrap: wrap; gap: .38rem; padding: .3rem; border-radius: 13px; border: 1px solid var(--bp-line); background: var(--bp-soft); }
.buyer-page .bp-tab { flex: 1 1 auto; display: inline-flex; align-items: center; justify-content: center; gap: .38rem; min-height: 38px; padding: .4rem .8rem; border: 0; border-radius: 10px; background: transparent; color: var(--bp-muted); font: inherit; font-size: .8rem; font-weight: 760; cursor: pointer; white-space: nowrap; transition: background-color .15s ease, color .15s ease; }
.buyer-page .bp-tab:hover { color: var(--bp-text); }
.buyer-page .bp-tab.is-active { background: var(--bp-primary); color: var(--bp-on-brand); box-shadow: var(--ui-shadow-sm); }
.buyer-page .bp-tab-count { display: inline-flex; align-items: center; justify-content: center; min-width: 20px; height: 18px; padding: 0 5px; border-radius: 999px; font-size: .68rem; font-weight: 800; background: color-mix(in srgb, currentColor 14%, transparent); }
.buyer-page .bp-tab-panel[hidden] { display: none !important; }

/* Faixa rápida de somatória */
.buyer-page .bp-summary-strip { display: grid; grid-template-columns: repeat(auto-fit, minmax(min(100%, 150px), 1fr)); gap: .55rem; }
.buyer-page .bp-summary-tile { display: grid; gap: .18rem; padding: .72rem .85rem; border-radius: 13px; border: 1px solid var(--bp-line); background: var(--bp-soft); text-decoration: none; color: var(--bp-text); }
.buyer-page .bp-summary-tile span { font-size: .72rem; color: var(--bp-muted); font-weight: 680; }
.buyer-page .bp-summary-tile strong { font-size: 1.05rem; font-weight: 830; font-variant-numeric: tabular-nums; overflow-wrap: anywhere; }

/* Cartão/acordeão por unidade recebedora */
.buyer-page .bp-unit-list { display: grid; gap: .75rem; }
.buyer-page .bp-unit-card { border: 1px solid var(--bp-line); border-radius: 14px; background: var(--bp-soft); overflow: hidden; }
.buyer-page .bp-unit-card > summary { list-style: none; cursor: pointer; display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: .6rem; padding: .85rem 1rem; background: var(--bp-card); }
.buyer-page .bp-unit-card > summary::-webkit-details-marker { display: none; }
.buyer-page .bp-unit-card[open] > summary { border-bottom: 1px solid var(--bp-line); }
.buyer-page .bp-unit-body { padding: .85rem 1rem; display: grid; gap: .65rem; }

/* Linha de cópia de link */
.buyer-page .bp-copy-row { display: flex; flex-wrap: wrap; gap: .45rem; align-items: center; padding: .55rem .7rem; border-radius: 11px; border: 1px solid var(--bp-line); background: var(--bp-card); }
.buyer-page .bp-copy-row code { flex: 1 1 180px; min-width: 0; font-size: .74rem; color: var(--bp-muted); overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }

.buyer-page .bp-diff-pos { color: var(--bp-info); font-weight: 800; }
.buyer-page .bp-diff-neg { color: var(--bp-danger); font-weight: 800; }
.buyer-page .bp-diff-zero { color: var(--bp-success); font-weight: 800; }

html[data-theme="dark"] .buyer-page .bp-badge.is-success,
[data-theme="dark"] .buyer-page .bp-badge.is-success { color: #6ee7b7; }
html[data-theme="dark"] .buyer-page .bp-step.is-active,
[data-theme="dark"] .buyer-page .bp-step.is-active { color: var(--bp-accent); border-color: var(--bp-accent); }
html[data-theme="dark"] .buyer-page .bp-step.is-active .bp-step-dot,
[data-theme="dark"] .buyer-page .bp-step.is-active .bp-step-dot { background: var(--bp-accent); border-color: var(--bp-accent); color: var(--bp-on-accent); }
html[data-theme="dark"] .buyer-page .bp-quick-icon,
[data-theme="dark"] .buyer-page .bp-quick-icon { color: var(--bp-accent); }

/* Layouts fluidos padrão Hub (desktop 2 colunas) */
.buyer-page .bp-workspace-grid {
    display: grid;
    grid-template-columns: minmax(0, 1fr);
    gap: clamp(.85rem, 1.8vw, 1.15rem);
    align-items: start;
    min-width: 0;
}
.buyer-page .bp-workspace-main,
.buyer-page .bp-workspace-side {
    display: grid;
    gap: clamp(.8rem, 1.6vw, 1.1rem);
    align-content: start;
    min-width: 0;
}

.buyer-page .bp-hero-back {
    min-height: 30px;
    padding: 0 .68rem;
    font-size: .76rem;
    margin-bottom: .45rem;
}
.buyer-page .bp-btn--sm {
    min-height: 34px;
    padding: .28rem .72rem;
    font-size: .76rem;
}
.buyer-page .bp-badge--lg {
    font-size: .82rem;
    padding: .35rem .8rem;
}

.buyer-page .bp-filter-bar {
    display: flex;
    flex-wrap: wrap;
    gap: .55rem;
    align-items: end;
}
.buyer-page .bp-field {
    display: grid;
    gap: .28rem;
    min-width: 0;
    color: var(--bp-muted);
    font-size: .74rem;
    font-weight: 760;
}
.buyer-page .bp-field--grow {
    flex: 1 1 190px;
}

.buyer-page .bp-empty {
    display: grid;
    justify-items: center;
    gap: .4rem;
    padding: 1.5rem 1rem;
    border: 1px dashed var(--bp-line-strong);
    border-radius: 14px;
    background: var(--bp-soft);
    text-align: center;
    color: var(--bp-muted);
    font-size: .84rem;
    grid-column: 1 / -1;
}
.buyer-page .bp-empty > i {
    font-size: 1.65rem;
    color: var(--bp-primary);
    opacity: .85;
}
html[data-theme="dark"] .buyer-page .bp-empty > i,
[data-theme="dark"] .buyer-page .bp-empty > i {
    color: var(--bp-accent);
}
.buyer-page .bp-empty strong {
    color: var(--bp-text);
    font-size: .9rem;
    font-weight: 780;
}

.buyer-page .bp-note-box {
    padding: .85rem .95rem;
    border: 1px solid var(--bp-line);
    border-radius: 12px;
    background: var(--bp-soft);
    color: var(--bp-text);
    font-size: .86rem;
    line-height: 1.45;
}

.buyer-page .bp-item--card {
    flex-direction: column;
    align-items: stretch;
    gap: .58rem;
}
.buyer-page .bp-item-foot {
    display: flex;
    flex-wrap: wrap;
    justify-content: space-between;
    align-items: center;
    gap: .4rem .8rem;
    padding-top: .45rem;
    border-top: 1px solid var(--bp-line);
    font-size: .78rem;
    color: var(--bp-muted);
}
.buyer-page .bp-item-amount {
    font-size: 1rem;
    font-weight: 820;
    color: var(--bp-text);
    font-variant-numeric: tabular-nums;
    white-space: nowrap;
}
.buyer-page .bp-inline-product {
    display: inline-flex;
    align-items: center;
    gap: .45rem;
}
.buyer-page .bp-section-sep {
    display: grid;
    gap: .5rem;
    padding-top: .75rem;
    border-top: 1px solid var(--bp-line);
}
.buyer-page .bp-row-end {
    display: flex;
    flex-wrap: wrap;
    justify-content: flex-end;
    gap: .55rem;
}
.buyer-page .bp-form-grid {
    display: grid;
    gap: .8rem;
}
.buyer-page .bp-unread-item {
    border-color: var(--bp-primary);
    background: var(--bp-card);
}
.buyer-page .bp-req-row {
    display: grid;
    gap: .65rem;
    padding: .9rem;
    border: 1px solid var(--bp-line);
    border-radius: 14px;
    background: var(--bp-soft);
}
.buyer-page .bp-req-row-fields {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(min(100%, 180px), 1fr));
    gap: .65rem;
    align-items: end;
}
.buyer-page .bp-req-row-foot {
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    justify-content: space-between;
    gap: .5rem;
    font-size: .8rem;
    color: var(--bp-muted);
}
.buyer-page .bp-summary-box {
    display: grid;
    gap: .75rem;
    padding: .95rem;
    border: 1px solid var(--bp-line);
    border-radius: 14px;
    background: var(--bp-soft);
}
.buyer-page .bp-summary-line {
    display: flex;
    justify-content: space-between;
    align-items: center;
    gap: .5rem;
    font-size: .84rem;
    color: var(--bp-muted);
}
.buyer-page .bp-summary-line strong {
    color: var(--bp-text);
    font-size: 1.05rem;
    font-variant-numeric: tabular-nums;
}

@media (min-width: 1100px) {
    .buyer-page .bp-workspace-grid {
        grid-template-columns: minmax(0, 1.55fr) minmax(320px, .85fr);
    }
    .buyer-page .bp-sticky-side {
        position: sticky;
        top: 5.5rem;
    }
}

@media (max-width: 900px) {
    .buyer-page .bp-stepper { grid-template-columns: repeat(2, minmax(0, 1fr)); }
    .buyer-page .bp-quick-grid { grid-template-columns: repeat(2, minmax(0, 1fr)); }
}
@media (max-width: 767px) {
    .buyer-page { padding-bottom: calc(6.5rem + env(safe-area-inset-bottom)); }
    .buyer-page .bp-hero-kpis { grid-template-columns: repeat(2, minmax(0, 1fr)); }
    .buyer-page .bp-desktop-table { display: none; }
    .buyer-page .bp-dist-cards { display: grid; }
}
@media print {
    .buyer-page .bp-hero-actions,
    .buyer-page .bp-filter-bar,
    .buyer-page .bp-btn { display: none !important; }
    .buyer-page .bp-panel,
    .buyer-page .bp-hero { box-shadow: none !important; break-inside: avoid; }
}
.buyer-page .bp-dist-cards-expanded { display: grid; }
.buyer-page .bp-item.bp-item-stack { flex-direction: column; align-items: stretch; gap: .55rem; }
.bp-conference-fields {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(min(100%, 180px), 1fr));
    gap: .6rem;
}
.bp-conference-row {
    display: grid;
    grid-template-columns: minmax(0, 1fr) minmax(0, 7.5rem);
    align-items: center;
    gap: .55rem;
    padding: .6rem .7rem;
    border: 1px solid var(--ui-color-border);
    border-radius: var(--ui-radius-lg);
    background: var(--ui-color-surface-soft);
    overflow-wrap: anywhere;
}
</style>
@endpush
@endonce
