<style>
    /* Sinorb Campo + Esmeralda — Workspace de Serviços (100% variáveis globais, claro + escuro) */
    .service-grid { grid-column: 1 / -1; display: grid; gap: 1rem; min-width: 0; width: 100%; color: var(--ui-color-text); }
    .service-grid h1, .service-grid h2, .service-grid p { margin: 0; }
    .service-grid h1 { font-size: clamp(1.4rem, 3vw, 1.95rem); font-weight: 800; letter-spacing: -.03em; line-height: 1.15; color: var(--ui-color-text); }
    .sg-toolbar, .sg-filters, .sg-panel {
        position: relative;
        padding: 1.05rem 1.15rem;
        border: 1px solid var(--ui-color-border);
        border-radius: var(--ui-radius-card, 1.25rem);
        background: var(--ui-color-surface);
        box-shadow: var(--ui-shadow-sm);
    }
    .sg-toolbar { overflow: hidden; justify-content: space-between; }
    .sg-toolbar::before {
        content: "";
        position: absolute;
        inset: 0 0 auto;
        height: 3px;
        background: var(--theme-gradient-accent-bar, var(--ui-color-accent));
    }
    .sg-toolbar, .sg-actions, .sg-filters { display: flex; flex-wrap: wrap; align-items: center; gap: .65rem; }
    .sg-toolbar p, .sg-hint, .sg-table small { color: var(--ui-color-text-secondary); font-size: .82rem; }
    .sg-toolbar p { margin-top: .3rem; }
    .sg-panel { display: grid; gap: .85rem; }
    .sg-panel h2, .sg-dialog h2 { font-size: 1.05rem; font-weight: 800; color: var(--ui-color-text); }
    .sg-filters { align-items: flex-end; }
    .sg-filters label:first-child { flex: 1 1 18rem; }
    .service-grid label { display: grid; gap: .34rem; font-weight: 700; font-size: .82rem; color: var(--ui-color-text-secondary); }
    .service-grid input, .service-grid select, .service-grid textarea {
        min-width: 0;
        width: 100%;
        min-height: 2.65rem;
        padding: .5rem .72rem;
        border: 1px solid var(--ui-color-border-strong, var(--ui-color-border));
        border-radius: var(--ui-radius-control, 12px);
        color: var(--ui-color-text);
        background: var(--ui-color-surface);
        font: inherit;
        font-size: .88rem;
    }
    .service-grid :is(input, select, textarea):focus {
        border-color: var(--ui-color-primary);
        box-shadow: 0 0 0 3px color-mix(in srgb, var(--ui-color-primary) 16%, transparent);
        outline: none;
    }
    .service-grid :is(input, select, textarea, button, a):focus-visible {
        outline: 2px solid var(--ui-color-focus-ring, var(--ui-color-primary));
        outline-offset: 2px;
    }
    .sg-button {
        display: inline-flex;
        align-items: center;
        justify-content: center;
        gap: .4rem;
        min-height: 2.6rem;
        padding: .48rem .92rem;
        border: 1px solid var(--ui-color-border-strong, var(--ui-color-border));
        border-radius: var(--ui-radius-control, 12px);
        background: var(--ui-color-surface);
        color: var(--ui-color-text);
        text-decoration: none;
        font: inherit;
        font-size: .84rem;
        font-weight: 700;
        cursor: pointer;
        transition: background .15s, border-color .15s, color .15s, filter .15s;
    }
    .sg-button:hover:not(:disabled) { background: var(--ui-color-surface-soft); border-color: var(--ui-color-primary); color: var(--ui-color-primary); }
    .sg-primary {
        background: var(--theme-gradient-brand, var(--ui-color-primary));
        color: var(--theme-on-emerald, var(--ui-color-surface));
        border-color: transparent;
        box-shadow: var(--ui-shadow-primary, none);
    }
    .sg-primary:hover:not(:disabled) { filter: brightness(1.06); color: var(--theme-on-emerald, var(--ui-color-surface)); }
    .sg-button:disabled { opacity: .55; cursor: default; }
    .sg-scroll {
        overflow: auto;
        max-height: min(70dvh, 55rem);
        border: 1px solid var(--ui-color-border);
        border-radius: var(--ui-radius-card, 1.25rem);
        background: var(--ui-color-surface);
        box-shadow: var(--ui-shadow-sm);
    }
    .sg-table { width: 100%; min-width: 48rem; border-spacing: 0; border-collapse: collapse; font-size: .85rem; }
    .sg-table th, .sg-table td {
        text-align: left;
        padding: .7rem .8rem;
        border-bottom: 1px solid var(--ui-color-border);
        border-right: 1px solid var(--ui-color-border);
        vertical-align: middle;
        color: var(--ui-color-text);
    }
    .sg-table tr > :last-child { border-right: 0; }
    .sg-table thead th {
        position: sticky;
        top: 0;
        z-index: 2;
        background: var(--ui-color-table-head, var(--ui-color-surface-soft));
        color: var(--ui-color-text-secondary);
        font-size: .74rem;
        font-weight: 800;
        text-transform: uppercase;
        letter-spacing: .04em;
        white-space: nowrap;
    }
    .sg-table tbody tr:nth-child(even) { background: color-mix(in srgb, var(--ui-color-surface-soft) 55%, var(--ui-color-surface)); }
    .sg-table tbody tr:focus-within, .sg-table tbody tr:hover { background: var(--ui-color-row-hover, var(--ui-color-surface-soft)); }
    .sg-table small { display: block; margin-top: .15rem; font-weight: 400; color: var(--ui-color-text-secondary); }
    .sg-table a, .sg-link { color: var(--ui-color-primary); font-weight: 700; }
    .sg-table .sg-number { text-align: right; white-space: nowrap; font-variant-numeric: tabular-nums; }
    .sg-table .sg-empty { padding: 2.25rem; text-align: center; color: var(--ui-color-text-secondary); }
    .sg-row-actions { flex-wrap: nowrap; white-space: nowrap; }
    .sg-orders .sg-table th:first-child { min-width: 9rem; }
    .sg-orders .sg-table tbody th[scope="row"] { background: var(--ui-color-surface-soft); }
    .sg-orders .sg-table tbody td:nth-child(2) { white-space: nowrap; }
    .sg-orders .sg-table tbody th a { font-variant-numeric: tabular-nums; text-decoration-thickness: 1px; text-underline-offset: 3px; }
    .sg-orders .sg-row-actions .sg-button { min-height: 2.1rem; padding: .28rem .6rem; }
    .sg-orders .sg-row-edit { background: var(--ui-color-brand-soft, var(--ui-color-primary-soft)); }
    .sg-inline > td { background: var(--ui-color-surface-soft); padding: 1rem; }
    .sg-inline form { display: grid; gap: .75rem; max-width: 75rem; }
    .sg-inline .sg-fields { grid-template-columns: repeat(auto-fit, minmax(10rem, 1fr)); }
    .sg-inline .sg-actions { margin-top: .15rem; }
    .sg-inline[hidden], .agreements-workspace [hidden] { display: none !important; }
    .sg-link { background: transparent; border: 0; padding: 0; cursor: pointer; font: inherit; text-decoration: underline; }
    .sg-danger { color: var(--ui-color-danger); }
    .sg-state {
        display: inline-block;
        white-space: nowrap;
        padding: .22rem .58rem;
        border-radius: 999px;
        background: var(--ui-color-info-soft);
        color: var(--ui-color-info-strong, var(--ui-color-info));
        font-size: .74rem;
        font-weight: 750;
    }
    .sg-state[data-state="validated"] { background: var(--ui-color-success-soft); color: var(--ui-color-success-strong, var(--ui-color-success)); }
    .sg-state[data-state="cancelled"], .sg-state[data-state="rejected"] { background: var(--ui-color-danger-soft); color: var(--ui-color-danger-strong, var(--ui-color-danger)); }
    .sg-state[data-state="submitted"] { background: var(--ui-color-warning-soft); color: var(--ui-color-warning-strong, var(--ui-color-warning)); }
    .sg-dialog {
        width: min(94vw, 38rem);
        max-height: 88dvh;
        margin: auto;
        border: 1px solid var(--ui-color-border);
        border-radius: 22px;
        padding: 1.25rem;
        background: var(--ui-color-surface);
        color: var(--ui-color-text);
        box-shadow: var(--ui-shadow-lg);
    }
    .sg-dialog:not([open]) { display: none; }
    .sg-dialog::backdrop {
        background: var(--ui-color-backdrop, var(--ui-color-overlay));
        backdrop-filter: blur(8px);
        -webkit-backdrop-filter: blur(8px);
    }
    .sg-dialog form, .sg-dialog > div, .sg-dialog label { display: grid; gap: .8rem; }
    .sg-message {
        margin: 0;
        padding: .75rem .95rem;
        border-radius: var(--ui-radius-control, 12px);
        background: var(--ui-color-success-soft);
        border: 1px solid color-mix(in srgb, var(--ui-color-success) 25%, transparent);
        color: var(--ui-color-success-strong, var(--ui-color-success));
        font-weight: 600;
    }
    .sg-error {
        padding-left: 1.85rem;
        background: var(--ui-color-danger-soft);
        border-color: color-mix(in srgb, var(--ui-color-danger) 25%, transparent);
        color: var(--ui-color-danger-strong, var(--ui-color-danger));
    }
    .sg-entry .sg-table { min-width: 66rem; }
    .sg-entry .sg-table td { padding: .28rem; vertical-align: top; }
    .sg-entry .sg-table td input, .sg-entry .sg-table td select { min-width: 8rem; }
    .sg-entry [hidden] { display: none !important; }
    .sg-fields { display: grid; grid-template-columns: repeat(auto-fit, minmax(min(100%, 13rem), 1fr)); gap: .7rem; }
    .sg-mobile-label { display: none; }
    .service-grid details > summary { list-style: none; cursor: pointer; }
    .service-grid details > summary::-webkit-details-marker { display: none; }
    .service-grid details > summary::marker { content: ""; display: none; }
    .service-grid details[open] > :not(summary) { margin-inline: .85rem; }
    .service-grid details[open] > :last-child { margin-bottom: .85rem; }
    .service-grid details[open] > summary { border-bottom: 1px solid var(--ui-color-border); margin-bottom: .75rem; }
    @media (max-width: 767px) {
        .service-grid { padding-bottom: calc(6.5rem + env(safe-area-inset-bottom)); }
    }
    @media (max-width: 680px) {
        .sg-orders .sg-filters > label { flex: 1 1 8rem; }
        .sg-orders .sg-filters > label:first-child { flex-basis: 100%; }
        .sg-toolbar, .sg-panel, .sg-filters { padding: .85rem; }
        .sg-entry .sg-scroll { max-height: none; }
        .sg-entry .sg-table { display: block; min-width: 0; }
        .sg-entry .sg-table thead { display: none; }
        .sg-entry .sg-table tbody, .sg-entry .sg-table tr { display: grid; }
        .sg-entry .sg-table tr { grid-template-columns: repeat(2, minmax(0, 1fr)); padding: .6rem; border-bottom: 1px solid var(--ui-color-border); }
        .sg-entry .sg-table td { display: block; border: 0; }
        .sg-entry .sg-table td input, .sg-entry .sg-table td select { min-width: 0; }
        .sg-mobile-label { display: block; font-size: .75rem; font-weight: 700; margin-bottom: .2rem; color: var(--ui-color-text-secondary); }
        .sg-dialog { inset: auto 0 0; margin: 0; width: 100%; max-width: 100%; border-radius: 22px 22px 0 0; border-bottom: 0; padding: 1.15rem 1rem max(1.25rem, env(safe-area-inset-bottom)); }
    }
</style>
