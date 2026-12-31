@extends('layouts.campo')

@section('title', 'Portal do associado')
@section('page-title', 'Portal do associado')
@section('user-role', 'Associado')
@section('notification-permission-entry', 'true')

@include('associate._campo')

@push('styles')
<style>
    /* Sinorb Campo + Esmeralda — Dashboard do Associado */
    .member-home {
        --home-hero: var(--theme-gradient-hero, #173c2e);
        --home-hero-ink: var(--theme-hero-text, #f6fbf7);
        --home-hero-muted: var(--theme-hero-muted, rgba(246, 251, 247, .82));
        --home-lime: var(--theme-accent, #c7f464);
        --home-on-lime: var(--theme-on-accent, #102a1f);
        --home-paper: var(--ui-color-surface, #fffefb);
        --home-soft: var(--ui-color-surface-soft, #f2f4ef);
        --home-line: var(--ui-color-border, #d9e0d7);
        --home-line-strong: var(--ui-color-border-strong, #c2cdc0);
        --home-ink: var(--ui-color-text, #1d2922);
        --home-muted: var(--ui-color-text-secondary, #5a6a60);
        --home-positive: var(--ui-color-success-strong, #177c43);
        --home-positive-soft: var(--ui-color-success-soft, #edf8f1);
        --home-positive-border: var(--ui-color-success-border, #cde8d6);
        --home-warn: var(--ui-color-warning-strong, #9a6700);
        --home-warn-soft: var(--ui-color-warning-soft, #fff7e8);
        --home-warn-border: var(--ui-color-warning-border, #efdcb8);
        --home-danger: var(--ui-color-danger-strong, #b91c1c);
        --home-danger-soft: var(--ui-color-danger-soft, #fff1f1);
        --home-danger-border: var(--ui-color-danger-border, #f1cccc);
        --home-info: var(--ui-color-info-strong, #1d4ed8);
        --home-info-soft: var(--ui-color-info-soft, #eef4ff);
        --home-info-border: var(--ui-color-info-border, #d4e2f8);
        --home-brand: var(--ui-color-primary, #173c2e);
        --home-on-brand: var(--theme-on-emerald, #ffffff);
        --home-accent: var(--home-lime);
        --home-surface: var(--home-paper);
        --home-border: var(--home-line);
        --home-text: var(--home-ink);
        --home-radius: var(--ui-radius-card, 1.25rem);
        width: min(100%, var(--app-workspace-max, 1760px));
        gap: clamp(12px, 2vw, 18px);
        color: var(--home-ink);
    }
    .member-home .home-activity-stack { grid-area: auto; }
    .member-home .home-activity {
        border: 1px solid var(--home-line);
        border-radius: var(--home-radius);
        background: var(--home-paper);
        box-shadow: var(--ui-shadow-sm, 0 4px 16px rgb(18 42 27 / .04));
        padding: clamp(14px, 2.2vw, 18px);
    }
    .member-home .home-recent-list-details {
        margin-top: 12px;
        padding-top: 8px;
        border-top: 1px solid var(--home-line);
    }
    .member-home .home-recent-list-details summary {
        font-size: .8rem;
        font-weight: 720;
        color: var(--home-muted);
        min-height: 38px;
    }
    .member-home .home-activity-footer-link {
        display: inline-flex;
        align-items: center;
        gap: 5px;
        margin-top: 10px;
        font-size: .82rem;
        font-weight: 740;
        color: var(--home-brand);
    }
    html[data-theme="dark"] .member-home .home-activity-footer-link,
    [data-theme="dark"] .member-home .home-activity-footer-link {
        color: var(--home-lime);
    }
    .member-home *, .member-home *::before, .member-home *::after { box-sizing: border-box; }
    .member-home a { text-decoration: none; }

    /* Hero Esmeralda */
    .member-home .home-hero {
        position: relative;
        isolation: isolate;
        overflow: hidden;
        min-width: 0;
        padding: clamp(16px, 3vw, 24px);
        display: grid;
        align-content: space-between;
        gap: 16px;
        border: 1px solid color-mix(in srgb, var(--home-lime) 18%, transparent);
        border-radius: var(--ui-radius-hero, 1.5rem);
        background: var(--home-hero);
        color: var(--home-hero-ink);
        box-shadow: var(--ui-shadow-primary, 0 12px 28px rgba(15, 42, 31, .14));
    }
    .member-home .home-hero::before {
        content: "";
        position: absolute;
        inset: 0 0 auto;
        height: 3px;
        background: var(--theme-gradient-accent-bar, var(--home-lime));
        pointer-events: none;
    }
    .member-home .home-rings {
        position: absolute;
        z-index: -1;
        right: -67px;
        top: -89px;
        width: 280px;
        height: 280px;
        pointer-events: none;
        color: var(--home-lime);
        opacity: .16;
    }
    .member-home .home-hero-head {
        display: flex;
        align-items: flex-start;
        justify-content: space-between;
        gap: 12px;
        min-width: 0;
    }
    .member-home .home-greeting { display: flex; gap: 12px; align-items: center; min-width: 0; flex: 1 1 auto; }
    .member-home .home-avatar {
        display: grid; flex: 0 0 46px; width: 46px; height: 46px; place-items: center;
        background: color-mix(in srgb, var(--home-hero-ink) 11%, transparent);
        border: 1px solid color-mix(in srgb, var(--home-hero-ink) 20%, transparent);
        border-radius: 14px;
        color: var(--home-lime); font-size: 26px;
    }
    .member-home .home-greeting > div { min-width: 0; }
    .member-home .home-greeting h1 {
        color: var(--home-hero-ink);
        font-size: clamp(1.22rem, 3.6vw, 1.56rem);
        font-weight: 820;
        line-height: 1.18;
        letter-spacing: -.03em;
    }
    .member-home .home-greeting-date {
        display: inline-flex;
        align-items: center;
        gap: 5px;
        margin: 4px 0 0;
        color: var(--home-hero-muted);
        font-size: .78rem;
        line-height: 1.3;
    }
    .member-home .home-greeting-date i { color: var(--home-lime); font-size: 14px; flex: 0 0 auto; }
    .member-home .home-greeting-org {
        display: block;
        margin: 2px 0 0;
        color: color-mix(in srgb, var(--home-hero-ink) 70%, transparent);
        font-size: .74rem;
        line-height: 1.3;
        white-space: normal;
        overflow-wrap: anywhere;
    }

    /* Status strip inside hero for non-producers */
    .member-home .home-member-strip {
        display: grid;
        grid-template-columns: repeat(3, minmax(0, 1fr));
        gap: 8px;
    }
    .member-home .home-strip-stat {
        display: grid;
        gap: 3px;
        min-width: 0;
        padding: 10px 12px;
        border-radius: 13px;
        border: 1px solid color-mix(in srgb, var(--home-hero-ink) 15%, transparent);
        background: color-mix(in srgb, var(--home-hero-ink) 9%, transparent);
    }
    .member-home .home-strip-stat span {
        display: inline-flex;
        align-items: center;
        gap: 5px;
        color: var(--home-hero-muted);
        font-size: .7rem;
        font-weight: 620;
    }
    .member-home .home-strip-stat span i { color: var(--home-lime); font-size: 13px; }
    .member-home .home-strip-stat strong {
        color: var(--home-hero-ink);
        font-size: clamp(.86rem, 2.2vw, 1.02rem);
        font-weight: 800;
        line-height: 1.2;
        overflow: hidden;
        text-overflow: ellipsis;
        white-space: nowrap;
        font-variant-numeric: tabular-nums;
    }

    /* Balance & weather bottom area inside hero */
    .member-home .home-hero-bottom {
        display: flex;
        align-items: flex-end;
        justify-content: space-between;
        gap: 16px;
        min-width: 0;
        padding-top: 12px;
        border-top: 1px solid color-mix(in srgb, var(--home-hero-ink) 12%, transparent);
    }
    .member-home .home-balance { display: grid; gap: 5px; min-width: 0; flex: 1 1 auto; }
    .member-home .home-balance-label { color: var(--home-hero-muted); font-size: .82rem; font-weight: 560; }
    .member-home .home-balance strong {
        color: var(--home-hero-ink); font-size: clamp(1.6rem, 5vw, 2.4rem); line-height: 1.05;
        letter-spacing: -.04em; font-weight: 820; font-variant-numeric: tabular-nums; overflow-wrap: anywhere;
    }
    .member-home .home-caption { display: flex; align-items: center; gap: 6px; margin-top: 2px; color: var(--home-hero-muted); font-size: .74rem; line-height: 1.3; }
    .member-home .home-caption i { font-size: 14px; color: var(--home-lime); }
    .member-home .home-weather-chip--spacious {
        max-width: none;
        min-width: 205px;
        min-height: 58px;
        flex: 0 1 auto;
        padding: .6rem .88rem;
        border-radius: 16px;
        gap: .7rem;
        cursor: pointer;
    }
    .member-home .home-weather-chip--spacious .home-weather-chip__copy small {
        white-space: nowrap;
        overflow: visible;
        text-overflow: clip;
    }
    .member-home .home-weather-chip--solo {
        width: 100%;
        justify-content: flex-start;
    }
    .member-home .home-weather-chip__caret {
        margin-left: auto;
        opacity: .72;
        font-size: 16px;
        color: var(--home-hero-ink);
        flex: 0 0 auto;
    }

    .member-home .home-top { display: grid; gap: 12px; min-width: 0; }
    .member-home .home-top > :only-child { grid-column: 1 / -1; }
    .member-home .home-metrics {
        display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 10px; min-width: 0;
    }
    .member-home .home-metric {
        min-width: 0; display: flex; align-items: flex-start; flex-direction: column; gap: 10px;
        padding: 14px; border: 1px solid var(--home-line); border-radius: 16px;
        background: var(--home-paper); color: var(--home-ink);
        box-shadow: var(--ui-shadow-xs, none);
    }
    .member-home .home-metric-top { width: 100%; display: flex; justify-content: space-between; align-items: center; }
    .member-home .home-metric-icon {
        display: grid; width: 38px; height: 38px; place-items: center; border-radius: 11px;
        background: var(--home-positive-soft); color: var(--home-positive); font-size: 20px;
    }
    .member-home .home-metric-icon.is-pending { background: var(--home-warn-soft); color: var(--home-warn); }
    .member-home .home-metric-top > i { color: var(--home-muted); font-size: 15px; }
    .member-home .home-metric-copy { display: grid; gap: 3px; min-width: 0; width: 100%; }
    .member-home .home-metric-copy span { font-size: .78rem; color: var(--home-muted); line-height: 1.3; }
    .member-home .home-metric-copy strong { font-size: clamp(1.08rem, 3.6vw, 1.5rem); font-weight: 800; letter-spacing: -.025em; line-height: 1.15; overflow-wrap: anywhere; font-variant-numeric: tabular-nums; }

    /* Panels */
    .member-home .home-panel {
        border: 1px solid var(--home-line);
        border-radius: var(--home-radius);
        background: var(--home-paper);
        padding: clamp(14px, 2.2vw, 18px);
        min-width: 0;
        box-shadow: var(--ui-shadow-sm, 0 4px 16px rgb(18 42 27 / .04));
    }
    .member-home .home-panel-accent { border-top: 3px solid var(--panel-tone, var(--home-positive)); }
    .member-home .home-section-title { font-size: .98rem; font-weight: 790; letter-spacing: -.02em; color: var(--home-ink); }
    .member-home .home-section-heading { display: flex; justify-content: space-between; align-items: center; gap: 8px; margin-bottom: 13px; flex-wrap: wrap; }
    .member-home .home-section-heading h2 { display: flex; align-items: center; gap: 8px; min-width: 0; }
    .member-home .home-section-badge { display: inline-grid; place-items: center; width: 32px; height: 32px; border-radius: 10px; background: var(--panel-soft, var(--home-positive-soft)); color: var(--panel-tone, var(--home-positive)); font-size: 17px; flex: 0 0 auto; }
    .member-home .home-link { display: inline-flex; align-items: center; gap: 4px; min-height: 32px; color: var(--ui-color-primary, #173c2e); font-size: .8rem; font-weight: 740; white-space: nowrap; }
    .member-home .home-link i { font-size: 14px; }

    /* Shortcuts Grid */
    .member-home .home-shortcuts {
        display: grid;
        grid-template-columns: repeat(2, minmax(0, 1fr));
        gap: 9px;
    }
    .member-home .home-shortcut {
        display: flex;
        align-items: center;
        gap: 11px;
        min-width: 0;
        min-height: 60px;
        padding: 10px 12px;
        border: 1px solid var(--home-line);
        border-radius: 14px;
        background: var(--home-soft);
        color: var(--home-ink);
        transition: border-color .15s ease, background .15s ease, transform .15s ease;
    }
    .member-home .home-shortcut-icon {
        display: grid;
        place-items: center;
        width: 40px;
        height: 40px;
        flex: 0 0 40px;
        border: 1px solid color-mix(in srgb, var(--sc-tone, var(--home-positive)) 24%, var(--home-line));
        border-radius: 12px;
        background: var(--sc-soft, var(--home-positive-soft));
        color: var(--sc-tone, var(--home-positive));
        font-size: 20px;
    }
    .member-home .home-shortcut-copy { display: grid; gap: 1px; min-width: 0; }
    .member-home .home-shortcut-copy strong { font-size: .86rem; font-weight: 760; line-height: 1.22; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; color: var(--home-ink); }
    .member-home .home-shortcut-copy small { font-size: .72rem; color: var(--home-muted); line-height: 1.25; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
    .member-home .home-shortcut[data-sc="projects"] { --sc-tone: #167956; --sc-soft: color-mix(in srgb, #167956 12%, var(--home-paper)); }
    .member-home .home-shortcut[data-sc="deliveries"] { --sc-tone: #b7791f; --sc-soft: color-mix(in srgb, #d97706 13%, var(--home-paper)); }
    .member-home .home-shortcut[data-sc="services"] { --sc-tone: #2563eb; --sc-soft: color-mix(in srgb, #2563eb 11%, var(--home-paper)); }
    .member-home .home-shortcut[data-sc="contributions"] { --sc-tone: #7c3aed; --sc-soft: color-mix(in srgb, #7c3aed 11%, var(--home-paper)); }
    .member-home .home-shortcut[data-sc="ledger"] { --sc-tone: #0f766e; --sc-soft: color-mix(in srgb, #0f766e 12%, var(--home-paper)); }
    .member-home .home-shortcut[data-sc="card"] { --sc-tone: #15803d; --sc-soft: color-mix(in srgb, #16a34a 12%, var(--home-paper)); }
    .member-home .home-shortcut[data-sc="profile"] { --sc-tone: #475569; --sc-soft: color-mix(in srgb, #64748b 12%, var(--home-paper)); }
    .member-home .home-shortcut[data-sc="notifications"] { --sc-tone: #c2410c; --sc-soft: color-mix(in srgb, #ea580c 12%, var(--home-paper)); }

    /* Status Pills */
    .member-home .home-status-pill {
        display: inline-flex;
        align-items: center;
        gap: 4px;
        min-height: 24px;
        padding: 3px 9px;
        border-radius: 999px;
        border: 1px solid var(--home-line);
        background: var(--home-soft);
        color: var(--home-muted);
        font-size: .72rem;
        font-weight: 760;
        white-space: nowrap;
    }
    .member-home .home-status-pill.is-ok { background: var(--home-positive-soft); border-color: var(--home-positive-border); color: var(--home-positive); }
    .member-home .home-status-pill.is-warn { background: var(--home-warn-soft); border-color: var(--home-warn-border); color: var(--home-warn); }
    .member-home .home-status-pill.is-danger { background: var(--home-danger-soft); border-color: var(--home-danger-border); color: var(--home-danger); }
    .member-home .home-status-pill.is-info { background: var(--home-info-soft); border-color: var(--home-info-border); color: var(--home-info); }

    /* Mini KPI Row inside Widgets */
    .member-home .home-mini-kpis {
        display: grid;
        grid-template-columns: repeat(3, minmax(0, 1fr));
        gap: 8px;
        margin-bottom: 12px;
    }
    .member-home .home-mini-kpi {
        display: grid;
        gap: 2px;
        min-width: 0;
        padding: 10px;
        border-radius: 12px;
        background: var(--home-soft);
        border: 1px solid var(--home-line);
    }
    .member-home .home-mini-kpi span { font-size: .72rem; color: var(--home-muted); font-weight: 600; }
    .member-home .home-mini-kpi strong { font-size: 1rem; color: var(--home-ink); font-weight: 820; font-variant-numeric: tabular-nums; overflow-wrap: anywhere; }
    .member-home .home-mini-kpi.is-danger strong { color: var(--home-danger); }
    .member-home .home-mini-kpi.is-ok strong { color: var(--home-positive); }
    .member-home .home-mini-kpi.is-warn strong { color: var(--home-warn); }

    /* Clean OK / Empty Banner inside Widgets */
    .member-home .home-widget-banner {
        display: flex;
        align-items: center;
        gap: 10px;
        padding: 11px 13px;
        border-radius: 13px;
        border: 1px solid var(--home-positive-border);
        background: var(--home-positive-soft);
        color: var(--home-positive);
        font-size: .82rem;
        line-height: 1.35;
    }
    .member-home .home-widget-banner i { font-size: 20px; flex: 0 0 auto; }
    .member-home .home-widget-banner strong { display: block; font-weight: 780; }
    .member-home .home-widget-banner small { display: block; color: var(--home-muted); font-size: .74rem; margin-top: 1px; }
    .member-home .home-widget-empty {
        display: flex;
        align-items: center;
        gap: 11px;
        padding: 13px;
        border: 1px dashed var(--home-line-strong);
        border-radius: 13px;
        background: var(--home-soft);
        color: var(--home-muted);
    }
    .member-home .home-widget-empty i { font-size: 22px; flex: 0 0 auto; color: var(--home-muted); }
    .member-home .home-widget-empty strong { display: block; color: var(--home-ink); font-size: .84rem; font-weight: 760; }
    .member-home .home-widget-empty small { display: block; font-size: .76rem; line-height: 1.35; margin-top: 2px; }

    /* Widget Item List */
    .member-home .home-item-list { display: grid; gap: 0; margin-top: 10px; }
    .member-home .home-item-list-label {
        font-size: .73rem;
        font-weight: 740;
        color: var(--home-muted);
        text-transform: uppercase;
        letter-spacing: .04em;
        margin: 12px 0 4px;
    }
    .member-home .home-item-row {
        display: grid;
        grid-template-columns: minmax(0, 1fr) auto;
        align-items: center;
        gap: 10px;
        padding: 11px 0;
        border-top: 1px solid var(--home-line);
    }
    .member-home .home-item-row:first-child { border-top: 0; padding-top: 4px; }
    .member-home .home-item-row:last-child { padding-bottom: 2px; }
    .member-home .home-item-copy { min-width: 0; display: grid; gap: 2px; }
    .member-home .home-item-copy strong { font-size: .86rem; font-weight: 760; color: var(--home-ink); overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
    .member-home .home-item-copy span { font-size: .75rem; color: var(--home-muted); overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
    .member-home .home-item-meta { display: grid; justify-items: end; gap: 4px; flex: 0 0 auto; }
    .member-home .home-item-value { font-size: .88rem; font-weight: 820; color: var(--home-ink); font-variant-numeric: tabular-nums; white-space: nowrap; }

    /* Highlight Digital Card Widget */
    .member-home .home-card-highlight {
        position: relative;
        overflow: hidden;
        display: grid;
        gap: 12px;
        padding: 16px;
        border-radius: var(--home-radius);
        border: 1px solid color-mix(in srgb, var(--home-brand) 24%, var(--home-line));
        background: linear-gradient(135deg, color-mix(in srgb, var(--home-brand) 8%, var(--home-paper)), var(--home-paper));
        box-shadow: var(--ui-shadow-sm, none);
    }
    .member-home .home-card-highlight-top { display: flex; align-items: center; gap: 12px; min-width: 0; }
    .member-home .home-card-highlight-icon {
        display: grid;
        place-items: center;
        width: 46px;
        height: 46px;
        flex: 0 0 46px;
        border-radius: 14px;
        background: var(--home-positive-soft);
        color: var(--home-positive);
        border: 1px solid var(--home-positive-border);
        font-size: 24px;
    }
    .member-home .home-card-highlight-copy { min-width: 0; flex: 1; display: grid; gap: 2px; }
    .member-home .home-card-highlight-copy strong { font-size: .95rem; font-weight: 800; color: var(--home-ink); overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
    .member-home .home-card-highlight-copy small { font-size: .76rem; color: var(--home-muted); overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
    .member-home .home-card-cta {
        display: inline-flex;
        align-items: center;
        justify-content: center;
        gap: 7px;
        width: 100%;
        min-height: 44px;
        padding: 10px 14px;
        border: 0;
        border-radius: 12px;
        background: var(--theme-gradient-brand, var(--ui-color-primary));
        color: var(--theme-on-emerald, #ffffff);
        font-size: .84rem;
        font-weight: 760;
        cursor: pointer;
    }

    /* Identity Secondary Rows */
    .member-home .home-identity { padding: 4px 16px; }
    .member-home .home-identity-row { display: flex; align-items: center; min-height: 62px; gap: 12px; color: var(--home-ink); width: 100%; padding: 11px 0; text-align: left; background: transparent; border: 0; cursor: pointer; }
    .member-home .home-identity-row + .home-identity-row, .member-home .home-identity form { border-top: 1px solid var(--home-line); }
    .member-home .home-identity form { margin: 0; }
    .member-home .home-identity form:first-child { border-top: 0; }
    .member-home .home-identity-icon { display: grid; width: 40px; height: 40px; flex: 0 0 40px; place-items: center; border-radius: 12px; background: var(--home-soft); color: var(--home-brand); font-size: 20px; }
    .member-home .home-identity-copy { display: grid; flex: 1; min-width: 0; gap: 2px; }
    .member-home .home-identity-copy strong { font-size: .86rem; font-weight: 740; line-height: 1.25; overflow-wrap: anywhere; }
    .member-home .home-identity-copy small { font-size: .74rem; color: var(--home-muted); line-height: 1.35; }
    .member-home .home-identity-row > i { margin-left: auto; color: var(--home-muted); font-size: 16px; }
    .member-home .home-identity-row.is-logout .home-identity-icon { background: var(--home-danger-soft); color: var(--home-danger); }

    /* Body Grid */
    .member-home .home-body { display: grid; gap: 14px; min-width: 0; }
    .member-home .home-widgets-grid { display: grid; gap: 14px; min-width: 0; }
    .member-home .home-activity-grid { display: grid; gap: 14px; min-width: 0; }
    .member-home .home-feed { min-width: 0; }
    .member-home .home-feed .member-record { padding: 13px 0; }
    .member-home .home-feed .member-record:last-child { padding-bottom: 0; }
    .member-home .home-skeleton-list { display: grid; gap: 10px; }
    .member-home .home-skeleton-row { display: flex; align-items: center; gap: 10px; min-height: 48px; }
    .member-home .home-skeleton-row + .home-skeleton-row { border-top: 1px solid var(--home-line); padding-top: 10px; }
    .member-home .home-skeleton-row .portal-skeleton { margin: 0; min-height: 0; animation: member-loading 1.2s ease-in-out infinite alternate; }
    .member-home .home-skeleton-avatar { width: 37px; height: 37px; flex: 0 0 37px; border-radius: 11px !important; }
    .member-home .home-skeleton-copy { display: grid; gap: 7px; flex: 1; }
    .member-home .home-skeleton-title { width: 65%; height: 10px; }
    .member-home .home-skeleton-sub { width: 42%; height: 8px; }
    .member-home .home-skeleton-value { width: 46px; height: 12px; }

    /* Financial Accordion */
    .member-home .home-financial { padding: 4px 16px; }
    .member-home .home-financial summary { display: flex; align-items: center; gap: 11px; min-height: 62px; color: var(--home-ink); }
    .member-home .home-financial summary .home-identity-copy { flex: 1; }
    .member-home .home-financial .member-details-body {
        grid-template-columns: 1fr;
        gap: 0;
        margin: 4px 0 12px;
        padding: 2px 14px;
        border: 1px solid var(--home-line);
        border-radius: 14px;
        background: var(--home-soft);
    }
    .member-home .home-financial .member-details-body .member-metric {
        display: flex; justify-content: space-between; align-items: center; gap: 10px;
        padding: 12px 0; border: 0; border-radius: 0; background: transparent;
    }
    .member-home .home-financial .member-details-body .member-metric + .member-metric { border-top: 1px solid var(--home-line); }
    .member-home .home-financial dt { font-size: .8rem; color: var(--home-muted); font-weight: 600; }
    .member-home .home-financial dd { font-size: .9rem; color: var(--home-ink); font-weight: 800; text-align: right; font-variant-numeric: tabular-nums; }

    /* Dark Mode Refinements */
    html[data-theme="dark"] .member-home .home-link,
    [data-theme="dark"] .member-home .home-link { color: var(--home-lime); }
    html[data-theme="dark"] .member-home .home-identity-icon,
    [data-theme="dark"] .member-home .home-identity-icon { color: var(--home-lime); }

    @media (hover: hover) {
        .member-home .home-shortcut:hover { border-color: var(--ui-color-primary); background: var(--home-paper); transform: translateY(-1px); }
        .member-home .home-card-cta:hover { filter: brightness(1.06); }
        .member-home .home-metric:hover { background: var(--home-soft); }
        .member-home .home-link:hover { text-decoration: underline; }
    }
    .member-home :is(a,button,summary):active { opacity: .86; }

    @media (min-width: 640px) {
        .member-home .home-shortcuts {
            grid-template-columns: repeat(auto-fill, minmax(min(100%, 210px), 1fr));
        }
    }
    @media (min-width: 900px) {
        .member-home .home-top {
            grid-template-columns: minmax(0, 1.65fr) minmax(300px, .85fr);
            align-items: stretch;
            gap: 14px;
        }
        .member-home .home-metrics {
            grid-template-columns: 1fr;
            align-content: stretch;
            gap: 10px;
        }
        .member-home .home-metric {
            flex-direction: row;
            align-items: center;
            gap: 14px;
            padding: 16px 18px;
        }
        .member-home .home-metric-top { display: contents; }
        .member-home .home-metric-icon { order: 1; flex: 0 0 42px; width: 42px; height: 42px; }
        .member-home .home-metric-copy { order: 2; flex: 1 1 auto; }
        .member-home .home-metric-top > i { order: 3; margin-left: auto; flex: 0 0 auto; }
        .member-home .home-widgets-grid { grid-template-columns: repeat(2, minmax(0, 1fr)); align-items: start; }
        .member-home .home-widgets-grid > :only-child { grid-column: 1 / -1; }
        .member-home .home-main-column, .member-home .home-side-column { display: grid; gap: 14px; min-width: 0; }
    }
    @media (min-width: 960px) {
        .member-home .home-body {
            grid-template-columns: minmax(0, 1.72fr) minmax(310px, .82fr);
            gap: 16px;
            align-items: start;
        }
    }
    @media (min-width: 1280px) {
        .member-home .home-shortcuts {
            grid-template-columns: repeat(auto-fill, minmax(min(100%, 220px), 1fr));
        }
    }
    @media (max-width: 899px) {
        .member-home .home-main-column, .member-home .home-side-column { display: contents; }
    }
    @media (max-width: 520px) {
        .member-home .home-hero-head { flex-wrap: wrap; align-items: center; }
        .member-home .home-hero-bottom { display: grid; gap: 12px; align-items: stretch; }
        .member-home .home-weather-chip--spacious { width: 100%; min-width: 0; max-width: none; justify-content: flex-start; padding: .62rem .85rem; }
        .member-home .home-member-strip { grid-template-columns: repeat(2, minmax(0, 1fr)); }
        .member-home .home-member-strip > :last-child { grid-column: 1 / -1; }
    }
    @media (prefers-reduced-motion: reduce) {
        .member-home *, .member-home *::before, .member-home *::after { animation-duration: .01ms !important; transition-duration: .01ms !important; }
    }
</style>
@endpush

@section('content')
@php
    $firstName = \Illuminate\Support\Str::of($associate->display_name ?: 'Associado')->trim()->before(' ');
    $todayLabel = today($organizationTimezone ?? config('app.timezone'))->locale('pt_BR')->translatedFormat('l, d \\d\\e F');
    $contribSummary = $contributionSummary ?? ['visible' => false, 'pending' => 0, 'overdue' => 0, 'open_balance_cents' => 0, 'paid_count' => 0, 'recent_paid' => collect()];
    $servicesData = $recentServices ?? ['orders' => [], 'total_count' => 0, 'open_count' => 0, 'due_cents' => 0];
    $unreadInit = (int) ($unreadNotifications ?? 0);
    $cardUrl = $cardLogin ? route('member-card.confirm-own') : route('wallet.show', $portalRoute);
    $contribVisible = (bool) ($contribSummary['visible'] || $memberActivity['contributions']);
    $contribPending = (int) ($contribSummary['pending'] ?? 0);
    $contribOverdue = (int) ($contribSummary['overdue'] ?? 0);
    $contribPaidCount = (int) ($contribSummary['paid_count'] ?? 0);
    $contribBalance = (int) ($contribSummary['open_balance_cents'] ?? 0);
    $contribStatusClass = $contribOverdue > 0 ? 'is-danger' : ($contribPending > 0 ? 'is-warn' : 'is-ok');
    $contribStatusLabel = $contribOverdue > 0 ? $contribOverdue.' vencida'.($contribOverdue === 1 ? '' : 's') : ($contribPending > 0 ? $contribPending.' em aberto' : 'Em dia');

    $shortcuts = [];
    if ($memberActivity['projects']) {
        $shortcuts[] = ['key' => 'projects', 'label' => 'Projetos', 'hint' => 'Cotas e vendas', 'icon' => 'ph-folder-open', 'url' => route('associate.projects', $portalRoute)];
    }
    if ($memberActivity['deliveries']) {
        $shortcuts[] = ['key' => 'deliveries', 'label' => 'Entregas', 'hint' => 'Histórico e status', 'icon' => 'ph-package', 'url' => route('associate.deliveries', $portalRoute)];
    }
    $shortcuts[] = ['key' => 'services', 'label' => 'Serviços', 'hint' => 'Ordens utilizadas', 'icon' => 'ph-wrench', 'url' => route('associate.services', $portalRoute)];
    if ($contribVisible) {
        $shortcuts[] = ['key' => 'contributions', 'label' => 'Mensalidades', 'hint' => $contribStatusLabel, 'icon' => 'ph-calendar-check', 'url' => route('contributions.member', $portalRoute)];
    }
    if ($memberActivity['ledger']) {
        $shortcuts[] = ['key' => 'ledger', 'label' => 'Extrato', 'hint' => 'Recibos e pagos', 'icon' => 'ph-wallet', 'url' => route('associate.ledger', $portalRoute)];
    }
    $shortcuts[] = ['key' => 'card', 'label' => 'Carteirinha', 'hint' => 'Acesso e impressão', 'icon' => 'ph-identification-card', 'url' => $cardUrl];
    if (! $cardLogin) {
        $shortcuts[] = ['key' => 'profile', 'label' => 'Perfil', 'hint' => 'Conta e segurança', 'icon' => 'ph-user-gear', 'url' => route('profile.show', $portalRoute)];
    }
@endphp

<main class="associate-dashboard ui-page member-page member-home" data-associate-page="dashboard">
    <div class="home-top member-dashboard-top">
        <section @class(['home-hero', 'home-hero--identity' => ! $memberActivity['sales']]) aria-labelledby="member-greeting">
            <svg class="home-rings" viewBox="0 0 280 280" fill="none" aria-hidden="true" focusable="false">
                <circle cx="183" cy="100" r="49" stroke="currentColor" stroke-width=".85"/>
                <circle cx="183" cy="100" r="70" stroke="currentColor" stroke-width=".85"/>
                <circle cx="183" cy="100" r="91" stroke="currentColor" stroke-width=".85"/>
                <circle cx="183" cy="100" r="112" stroke="currentColor" stroke-width=".85"/>
                <circle cx="183" cy="100" r="133" stroke="currentColor" stroke-width=".85"/>
            </svg>

            <div class="home-hero-head">
                <div class="home-greeting">
                    <span class="home-avatar"><i class="ph-duotone ph-user-circle" aria-hidden="true"></i></span>
                    <div>
                        <h1 id="member-greeting">Olá, {{ $firstName }}</h1>
                        <p class="home-greeting-date">
                            <i class="ph ph-sun-horizon" aria-hidden="true"></i>
                            <span>{{ $todayLabel }}</span>
                        </p>
                        @if(! empty($organizationName))
                            <span class="home-greeting-org">{{ $organizationName }}</span>
                        @endif
                    </div>
                </div>

                @if(! empty($canSwitchOrganization))
                    <nav class="home-hero-hubbar" aria-label="Organizações">
                        <a class="home-hub-pill" href="{{ route('tenant.select', ['switch' => 1]) }}">
                            <i class="ph ph-arrows-left-right" aria-hidden="true"></i>
                            <span>Organizações</span>
                        </a>
                    </nav>
                @endif
            </div>

            @if($memberActivity['sales'])
                <div class="home-hero-bottom">
                    <div class="home-balance">
                        <span class="home-balance-label">A receber</span>
                        <strong data-member-summary="receivable">—</strong>
                        <span class="home-caption"><i class="ph ph-wallet" aria-hidden="true"></i> Recebimentos de vendas</span>
                    </div>

                    @if(! empty($weatherUrl))
                        <button
                            type="button"
                            class="home-weather-chip home-weather-chip--spacious"
                            data-member-weather
                            data-weather-url="{{ $weatherUrl }}"
                            aria-haspopup="dialog"
                            aria-controls="member-weather-dialog"
                            aria-label="Ver previsão do tempo"
                        >
                            <span class="home-weather-chip__icon" aria-hidden="true">
                                <i class="ph-duotone ph-cloud-sun" data-weather-icon></i>
                            </span>
                            <span class="home-weather-chip__copy">
                                <strong data-weather-temp>--°</strong>
                                <small data-weather-summary>Carregando tempo…</small>
                            </span>
                            <i class="ph ph-caret-right home-weather-chip__caret" aria-hidden="true"></i>
                        </button>
                    @endif
                </div>
            @else
                @if(! empty($weatherUrl))
                    <button
                        type="button"
                        class="home-weather-chip home-weather-chip--spacious home-weather-chip--solo"
                        data-member-weather
                        data-weather-url="{{ $weatherUrl }}"
                        aria-haspopup="dialog"
                        aria-controls="member-weather-dialog"
                        aria-label="Ver previsão do tempo"
                    >
                        <span class="home-weather-chip__icon" aria-hidden="true">
                            <i class="ph-duotone ph-cloud-sun" data-weather-icon></i>
                        </span>
                        <span class="home-weather-chip__copy">
                            <strong data-weather-temp>--°</strong>
                            <small data-weather-summary>Carregando tempo…</small>
                        </span>
                        <i class="ph ph-caret-right home-weather-chip__caret" aria-hidden="true"></i>
                    </button>
                @endif

                <div class="home-member-strip" aria-label="Resumo do associado">
                    <div class="home-strip-stat">
                        <span><i class="ph-fill ph-check-circle" aria-hidden="true"></i> Situação</span>
                        <strong>Associado ativo</strong>
                    </div>
                    <div class="home-strip-stat">
                        <span><i class="ph-fill ph-calendar-check" aria-hidden="true"></i> Mensalidades</span>
                        <strong>{{ $contribVisible ? $contribStatusLabel : 'Sem cobranças' }}</strong>
                    </div>
                    <div class="home-strip-stat">
                        <span><i class="ph-fill ph-wrench" aria-hidden="true"></i> Serviços</span>
                        <strong>{{ $servicesData['total_count'] }} {{ $servicesData['total_count'] === 1 ? 'ordem' : 'ordens' }}</strong>
                    </div>
                </div>
            @endif
        </section>

        @if($memberActivity['deliveries'] || $memberActivity['sales'])
            <div class="home-metrics member-metrics" aria-label="Resumo das atividades">
                @if($memberActivity['deliveries'])
                    <a class="home-metric member-metric" href="{{ route('associate.deliveries', $portalRoute + ['status' => 'pending']) }}">
                        <div class="home-metric-top">
                            <span class="home-metric-icon is-pending"><i class="ph-duotone ph-clock" aria-hidden="true"></i></span>
                            <i class="ph ph-arrow-up-right" aria-hidden="true"></i>
                        </div>
                        <div class="home-metric-copy">
                            <span>Entregas pendentes</span>
                            <strong data-member-summary="pending_deliveries">—</strong>
                        </div>
                    </a>
                @endif
                @if($memberActivity['sales'])
                    <a class="home-metric member-metric" href="{{ route('associate.ledger', $portalRoute + ['section' => 'payments']) }}">
                        <div class="home-metric-top">
                            <span class="home-metric-icon"><i class="ph-duotone ph-hand-coins" aria-hidden="true"></i></span>
                            <i class="ph ph-arrow-up-right" aria-hidden="true"></i>
                        </div>
                        <div class="home-metric-copy">
                            <span>Recebido neste mês</span>
                            <strong data-member-summary="paid_this_month">—</strong>
                        </div>
                    </a>
                @endif
            </div>
        @endif
    </div>

    <div data-member-dashboard-error hidden></div>

    <div class="home-body">
        <div class="home-main-column">
            <section class="home-panel home-quick-access" aria-labelledby="member-shortcuts-title">
                <header class="home-section-heading">
                    <h2 class="home-section-title" id="member-shortcuts-title">Acesso rápido</h2>
                </header>
                <nav class="home-shortcuts" aria-label="Atalhos do associado">
                    @foreach($shortcuts as $shortcut)
                        <a class="home-shortcut" data-sc="{{ $shortcut['key'] ?? 'default' }}" href="{{ $shortcut['url'] }}">
                            <span class="home-shortcut-icon"><i class="ph-duotone {{ $shortcut['icon'] }}" aria-hidden="true"></i></span>
                            <span class="home-shortcut-copy">
                                <strong>{{ $shortcut['label'] }}</strong>
                                @if(! empty($shortcut['hint']))
                                    <small>{{ $shortcut['hint'] }}</small>
                                @endif
                            </span>
                        </a>
                    @endforeach
                </nav>
            </section>

            @php
                $memberActivityTabs = array_filter([
                    'deliveries' => ! empty($activityDeliveries) ? 'Entregas' : null,
                    'finance' => ! empty($hasActivityFinance) ? 'Financeiro' : null,
                ]);
                $memberInitialTab = array_key_first($memberActivityTabs);
            @endphp

            @php
                $oppTenant = request()->route('tenant');
                $oppTenantSlug = is_object($oppTenant) ? $oppTenant->slug : $oppTenant;
            @endphp
            @if(($openOpportunitiesCount ?? 0) > 0 && $oppTenantSlug)
                <a href="{{ route('associate.opportunities.index', ['tenant' => $oppTenantSlug]) }}" style="display:flex;align-items:center;justify-content:space-between;gap:.75rem;padding:.9rem 1rem;border-radius:18px;border:1px solid color-mix(in srgb,var(--home-brand) 28%,var(--home-line));background:var(--home-paper);color:var(--home-ink);box-shadow:var(--ui-shadow-xs,0 2px 8px rgb(15 41 31/.04));text-decoration:none">
                    <span style="display:flex;align-items:center;gap:.7rem;min-width:0">
                        <span style="display:grid;place-items:center;width:40px;height:40px;border-radius:12px;background:var(--home-positive-soft);color:var(--home-positive);font-size:1.25rem;flex:0 0 auto" aria-hidden="true">
                            <i class="ph-duotone ph-handshake"></i>
                        </span>
                        <span style="min-width:0;display:grid;gap:.12rem">
                            <strong style="font-size:.92rem">{{ $openOpportunitiesCount }} {{ $openOpportunitiesCount === 1 ? 'pedido aberto para entrega' : 'pedidos abertos para entrega' }}</strong>
                            <small style="font-size:.76rem;color:var(--home-muted)">Reserve sua parte ou combine a divisão com outros produtores (opcional).</small>
                        </span>
                    </span>
                    <span style="font-size:.8rem;font-weight:750;color:var(--home-brand);white-space:nowrap">Ver →</span>
                </a>
            @endif

            @if($memberActivityTabs)
                <div class="home-activity-stack home-activity" data-member-activity>
                    @if(count($memberActivityTabs) > 1)
                        <div class="home-activity-tabs" role="tablist" aria-label="Atividade do associado">
                            @foreach($memberActivityTabs as $tabKey => $tabLabel)
                                <button
                                    type="button"
                                    role="tab"
                                    id="member-tab-{{ $tabKey }}"
                                    aria-controls="member-panel-{{ $tabKey }}"
                                    aria-selected="{{ $tabKey === $memberInitialTab ? 'true' : 'false' }}"
                                    tabindex="{{ $tabKey === $memberInitialTab ? 0 : -1 }}"
                                >{{ $tabLabel }}</button>
                            @endforeach
                        </div>
                    @endif

                    @if(! empty($activityDeliveries))
                        <section
                            id="member-panel-deliveries"
                            @if(count($memberActivityTabs) > 1) role="tabpanel" aria-labelledby="member-tab-deliveries" @endif
                            data-hub-delivery-chart="{{ route('associate.activity.deliveries.month', $portalRoute) }}"
                            data-delivery-analytics-url="{{ route('associate.activity.deliveries.analytics', $portalRoute) }}"
                            data-delivery-day-url="{{ route('associate.activity.deliveries.day', $portalRoute) }}"
                            data-active-scope="personal"
                            data-current-month="{{ now('America/Sao_Paulo')->format('Y-m') }}"
                            aria-labelledby="member-cal-delivery-title"
                        >
                            <header class="home-delivery-head">
                                <h2 id="member-cal-delivery-title" data-delivery-heading>{{ $activityDeliveries['title'] }}</h2>
                                <div class="home-view-toggle" data-active-mode="calendar" role="group" aria-label="Visualização das entregas">
                                    <span class="home-view-slider" aria-hidden="true"></span>
                                    <button type="button" class="is-active" data-delivery-view="calendar" aria-pressed="true"><i class="ph ph-calendar-blank" aria-hidden="true"></i> Calendário</button>
                                    <button type="button" data-delivery-view="charts" aria-pressed="false"><i class="ph ph-chart-line-up" aria-hidden="true"></i> Gráficos</button>
                                </div>
                            </header>

                            <div data-delivery-calendar-pane>
                                <div class="home-delivery-month-bar">
                                    <button type="button" data-delivery-back aria-label="Mês anterior" title="Mês anterior"><i class="ph ph-caret-left" aria-hidden="true"></i></button>
                                    <div class="home-delivery-month-meta">
                                        <strong data-delivery-month-title>{{ $activityDeliveries['label'] }}</strong>
                                        <button type="button" class="home-delivery-today" data-delivery-today-jump hidden>Hoje</button>
                                    </div>
                                    <button type="button" data-delivery-forward aria-label="Próximo mês" title="Próximo mês"><i class="ph ph-caret-right" aria-hidden="true"></i></button>
                                </div>
                                <p class="home-cal-summary" data-delivery-month-summary>{{ $activityDeliveries['total'] }} {{ $activityDeliveries['total'] === 1 ? 'entrega' : 'entregas' }} · {{ $activityDeliveries['active_days'] ?? 0 }} {{ ($activityDeliveries['active_days'] ?? 0) === 1 ? 'dia ativo' : 'dias ativos' }}</p>
                                <div class="home-delivery-cal-host" data-delivery-scroll tabindex="0" role="region" aria-label="Calendário mensal de entregas">
                                    @include('hub.delivery-month', ['month' => $activityDeliveries])
                                </div>
                                <div class="home-cal-legend" aria-hidden="true">
                                    <span><i class="swatch heat-0"></i> Sem entregas</span>
                                    <span><i class="swatch heat-1"></i> Poucas</span>
                                    <span><i class="swatch heat-2"></i> Moderado</span>
                                    <span><i class="swatch heat-3"></i> Alto</span>
                                </div>
                                <p class="home-muted home-chart-caption" data-chart-caption aria-live="polite">Toque em um dia com entregas para ver os detalhes ou deslize para trocar de mês.</p>
                            </div>

                            <div class="home-delivery-charts" data-delivery-charts-pane hidden>
                                <div class="home-charts-toolbar">
                                    <div class="home-period-chips" role="group" aria-label="Período do gráfico">
                                        <button type="button" data-delivery-period="30d" data-analytics-period="30d">30d</button>
                                        <button type="button" class="is-active" data-delivery-period="90d" data-analytics-period="90d">90d</button>
                                        <button type="button" data-delivery-period="6m" data-analytics-period="6m">6m</button>
                                        <button type="button" data-delivery-period="year" data-analytics-period="year">Ano</button>
                                        <button type="button" data-delivery-period="all" data-analytics-period="all">Tudo</button>
                                    </div>
                                    <div class="home-chart-type-toggle" role="group" aria-label="Tipo de gráfico">
                                        <button type="button" class="is-active" data-delivery-chart-type="line" data-chart-type="line" aria-pressed="true"><i class="ph ph-chart-line-up" aria-hidden="true"></i> Linha</button>
                                        <button type="button" data-delivery-chart-type="bars" data-chart-type="bars" aria-pressed="false"><i class="ph ph-chart-bar" aria-hidden="true"></i> Barras</button>
                                    </div>
                                </div>
                                <div class="home-analytics-body" data-delivery-analytics-body aria-live="polite"></div>
                            </div>

                            <p class="home-muted home-delivery-status" data-delivery-status role="status"></p>
                            <a class="home-activity-footer-link" href="{{ route('associate.deliveries', $portalRoute) }}">Ver histórico completo <i class="ph ph-arrow-right" aria-hidden="true"></i></a>

                            @if($memberActivity['deliveries'])
                                <details class="member-details home-recent-list-details">
                                    <summary>Ver últimas entregas em lista</summary>
                                    <div data-member-dashboard-deliveries aria-live="polite">
                                        <div class="home-skeleton-list" aria-hidden="true">
                                            @for($row = 0; $row < 3; $row++)
                                                <div class="home-skeleton-row">
                                                    <span class="portal-skeleton home-skeleton-avatar"></span>
                                                    <span class="home-skeleton-copy"><span class="portal-skeleton home-skeleton-title"></span><span class="portal-skeleton home-skeleton-sub"></span></span>
                                                    <span class="portal-skeleton home-skeleton-value"></span>
                                                </div>
                                            @endfor
                                        </div>
                                        <span class="sr-only">Carregando entregas.</span>
                                    </div>
                                </details>
                            @endif
                        </section>
                    @endif

                    @if(! empty($hasActivityFinance))
                        <section
                            id="member-panel-finance"
                            @if(count($memberActivityTabs) > 1) role="tabpanel" aria-labelledby="member-tab-finance" @else aria-label="Financeiro" @endif
                            @if($memberInitialTab !== 'finance') hidden @endif
                            data-home-finance-url="{{ route('associate.activity.finances', $portalRoute) }}"
                        >
                            <div data-home-finance-content>@include('hub.finance-placeholder')</div>
                            <p class="home-muted" data-home-finance-status role="status"></p>
                            <button class="home-link" type="button" data-home-finance-retry hidden>Tentar novamente</button>
                            <a class="home-activity-footer-link" href="{{ route('associate.ledger', $portalRoute) }}">Abrir extrato completo <i class="ph ph-arrow-right" aria-hidden="true"></i></a>
                        </section>
                    @endif
                </div>
            @endif

            <div class="home-widgets-grid">
                @if($contribVisible)
                    <section class="home-panel home-panel-accent" style="--panel-tone:#7c3aed;--panel-soft:color-mix(in srgb,#7c3aed 12%,var(--home-paper))" aria-labelledby="member-contributions-widget-title">
                        <header class="home-section-heading">
                            <h2 class="home-section-title" id="member-contributions-widget-title">
                                <span class="home-section-badge"><i class="ph-duotone ph-calendar-check" aria-hidden="true"></i></span>
                                Mensalidades
                                <span class="home-status-pill {{ $contribStatusClass }}">{{ $contribStatusLabel }}</span>
                            </h2>
                            <a class="home-link" href="{{ route('contributions.member', $portalRoute) }}">Ver histórico <i class="ph ph-arrow-right" aria-hidden="true"></i></a>
                        </header>

                        <div class="home-mini-kpis">
                            <div @class(['home-mini-kpi', 'is-warn' => $contribPending > 0 && $contribOverdue === 0])>
                                <span>Em aberto</span>
                                <strong>{{ $contribPending }}</strong>
                            </div>
                            <div @class(['home-mini-kpi', 'is-danger' => $contribOverdue > 0])>
                                <span>Vencidas</span>
                                <strong>{{ $contribOverdue }}</strong>
                            </div>
                            <div class="home-mini-kpi is-ok">
                                <span>Pagas</span>
                                <strong>{{ $contribPaidCount }}</strong>
                            </div>
                        </div>

                        @if($contributionDue->isNotEmpty())
                            @if($contribBalance > 0)
                                <div class="home-widget-banner" style="border-color:var(--home-warn-border);background:var(--home-warn-soft);color:var(--home-warn);margin-bottom:6px">
                                    <i class="ph-fill ph-clock-countdown" aria-hidden="true"></i>
                                    <div>
                                        <strong>Saldo em aberto: R$ {{ number_format($contribBalance / 100, 2, ',', '.') }}</strong>
                                        <small>Confira os próximos vencimentos abaixo.</small>
                                    </div>
                                </div>
                            @endif
                            <div class="home-item-list">
                                @foreach($contributionDue as $charge)
                                    @php
                                        $isChargeOverdue = $charge->due_on?->lt(today('America/Sao_Paulo'));
                                    @endphp
                                    <article class="home-item-row">
                                        <div class="home-item-copy">
                                            <strong>{{ $charge->description }}</strong>
                                            <span>Vencimento {{ $charge->due_on->format('d/m/Y') }}</span>
                                        </div>
                                        <div class="home-item-meta">
                                            <span class="home-item-value">R$ {{ number_format($charge->balanceCents() / 100, 2, ',', '.') }}</span>
                                            <span class="home-status-pill {{ $isChargeOverdue ? 'is-danger' : 'is-warn' }}">{{ $charge->status_label }}</span>
                                        </div>
                                    </article>
                                @endforeach
                            </div>
                        @else
                            <div class="home-widget-banner">
                                <i class="ph-fill ph-check-circle" aria-hidden="true"></i>
                                <div>
                                    <strong>Todas as mensalidades estão em dia</strong>
                                    <small>Nenhuma cobrança pendente no momento.</small>
                                </div>
                            </div>
                            @if($contribSummary['recent_paid']->isNotEmpty())
                                <div class="home-item-list-label">Últimos pagamentos</div>
                                <div class="home-item-list">
                                    @foreach($contribSummary['recent_paid'] as $paidCharge)
                                        <article class="home-item-row">
                                            <div class="home-item-copy">
                                                <strong>{{ $paidCharge->description }}</strong>
                                                <span>Vencimento {{ $paidCharge->due_on->format('d/m/Y') }}</span>
                                            </div>
                                            <div class="home-item-meta">
                                                <span class="home-item-value">R$ {{ number_format($paidCharge->amount_cents / 100, 2, ',', '.') }}</span>
                                                <span class="home-status-pill is-ok">Pago</span>
                                            </div>
                                        </article>
                                    @endforeach
                                </div>
                            @endif
                        @endif
                    </section>
                @endif

                <section class="home-panel home-panel-accent" style="--panel-tone:#2563eb;--panel-soft:color-mix(in srgb,#2563eb 12%,var(--home-paper))" aria-labelledby="member-services-widget-title">
                    <header class="home-section-heading">
                        <h2 class="home-section-title" id="member-services-widget-title">
                            <span class="home-section-badge"><i class="ph-duotone ph-wrench" aria-hidden="true"></i></span>
                            Serviços utilizados
                            @if($servicesData['total_count'] > 0)
                                <span class="home-status-pill is-info">{{ $servicesData['total_count'] }}</span>
                            @endif
                        </h2>
                        <a class="home-link" href="{{ route('associate.services', $portalRoute) }}">Ver todos <i class="ph ph-arrow-right" aria-hidden="true"></i></a>
                    </header>

                    @if($servicesData['total_count'] > 0)
                        <div class="home-mini-kpis">
                            <div class="home-mini-kpi">
                                <span>Total</span>
                                <strong>{{ $servicesData['total_count'] }}</strong>
                            </div>
                            <div @class(['home-mini-kpi', 'is-warn' => $servicesData['open_count'] > 0])>
                                <span>Em aberto</span>
                                <strong>{{ $servicesData['open_count'] }}</strong>
                            </div>
                            <div class="home-mini-kpi">
                                <span>Pendente</span>
                                <strong>R$ {{ number_format($servicesData['due_cents'] / 100, 2, ',', '.') }}</strong>
                            </div>
                        </div>
                        <div class="home-item-list">
                            @foreach($servicesData['orders'] as $order)
                                @php
                                    $orderPillClass = $order['is_due']
                                        ? 'is-warn'
                                        : ($order['payment'] === 'Pago' ? 'is-ok' : ($order['state'] === 'Cancelado' ? 'is-danger' : 'is-info'));
                                @endphp
                                <article class="home-item-row">
                                    <div class="home-item-copy">
                                        <strong>{{ $order['name'] }}</strong>
                                        <span>
                                            {{ $order['date'] ?: 'Sem data' }}@if(! empty($order['provider'])) · {{ $order['provider'] }}@endif
                                        </span>
                                    </div>
                                    <div class="home-item-meta">
                                        @if(! empty($order['amounts']))
                                            <span class="home-item-value">R$ {{ number_format($order['amounts']['total'] / 100, 2, ',', '.') }}</span>
                                        @endif
                                        <span class="home-status-pill {{ $orderPillClass }}">{{ $order['payment'] }}</span>
                                    </div>
                                </article>
                            @endforeach
                        </div>
                    @else
                        <div class="home-widget-empty">
                            <i class="ph-duotone ph-wrench" aria-hidden="true"></i>
                            <div>
                                <strong>Nenhum serviço registrado ainda</strong>
                                <small>Quando você utilizar serviços da associação, as ordens e valores aparecerão aqui.</small>
                            </div>
                        </div>
                    @endif
                </section>
            </div>

            @if($memberActivity['projects'])
                <div class="home-activity-grid">
                    <section class="home-panel home-panel-accent home-feed dash-section ui-section" style="--panel-tone:#167956;--panel-soft:color-mix(in srgb,#167956 12%,var(--home-paper))" aria-labelledby="member-projects-title">
                        <header class="home-section-heading">
                            <h2 class="home-section-title" id="member-projects-title">
                                <span class="home-section-badge"><i class="ph-duotone ph-folder-open" aria-hidden="true"></i></span>
                                Projetos em andamento
                                <span class="member-chip member-count" data-member-summary="active_projects">—</span>
                            </h2>
                            <a class="home-link" href="{{ route('associate.projects', $portalRoute) }}">Ver todos <i class="ph ph-arrow-right" aria-hidden="true"></i></a>
                        </header>
                        <div data-member-dashboard-projects aria-live="polite">
                            <div class="home-skeleton-list" aria-hidden="true">
                                @for($row = 0; $row < 2; $row++)
                                    <div class="home-skeleton-row">
                                        <span class="portal-skeleton home-skeleton-avatar"></span>
                                        <span class="home-skeleton-copy"><span class="portal-skeleton home-skeleton-title"></span><span class="portal-skeleton home-skeleton-sub"></span></span>
                                        <span class="portal-skeleton home-skeleton-value"></span>
                                    </div>
                                @endfor
                            </div>
                            <span class="sr-only">Carregando projetos.</span>
                        </div>
                    </section>
                </div>
            @endif
        </div>

        <aside class="home-side-column" aria-label="Informações do associado">
            <section class="home-card-highlight" aria-label="Minha carteirinha">
                <div class="home-card-highlight-top">
                    <span class="home-card-highlight-icon"><i class="ph-duotone ph-identification-card" aria-hidden="true"></i></span>
                    <div class="home-card-highlight-copy">
                        <strong>Minha carteirinha</strong>
                        <small>{{ $associate->display_name }}</small>
                    </div>
                    <span class="home-status-pill is-ok">Digital</span>
                </div>
                <a class="home-card-cta" href="{{ $cardUrl }}">
                    <i class="ph ph-qr-code" aria-hidden="true"></i>
                    <span>{{ $cardLogin ? 'Confirmar e abrir carteirinha' : 'Abrir e imprimir carteirinha' }}</span>
                </a>
            </section>

            <section class="home-panel home-identity" aria-label="Minha conta">
                @if($cardLogin)
                    @if($account?->status && $hasFullAccess)
                        <a class="home-identity-row" href="{{ route('login', ['account' => 1]) }}">
                            <span class="home-identity-icon"><i class="ph-duotone ph-shield-check" aria-hidden="true"></i></span>
                            <span class="home-identity-copy"><strong>Acessar sistema completo</strong><small>Entre com sua conta</small></span>
                            <i class="ph ph-caret-right" aria-hidden="true"></i>
                        </a>
                    @endif
                    <form method="post" action="{{ route('member-card.logout') }}" data-sgc-navigation-message="Encerrando sessão…">
                        @csrf
                        <button type="submit" class="home-identity-row is-logout">
                            <span class="home-identity-icon"><i class="ph ph-sign-out" aria-hidden="true"></i></span>
                            <span class="home-identity-copy"><strong>Sair</strong><small>Encerrar acesso pela carteirinha</small></span>
                            <i class="ph ph-caret-right" aria-hidden="true"></i>
                        </button>
                    </form>
                @else
                    <a class="home-identity-row" href="{{ route('profile.show', $portalRoute) }}">
                        <span class="home-identity-icon"><i class="ph-duotone ph-user-gear" aria-hidden="true"></i></span>
                        <span class="home-identity-copy"><strong>Perfil e segurança</strong><small>Dados pessoais, senha e passkeys</small></span>
                        <i class="ph ph-caret-right" aria-hidden="true"></i>
                    </a>
                    <a class="home-identity-row" href="{{ route('notifications.index', $portalRoute) }}">
                        <span class="home-identity-icon"><i class="ph-duotone ph-bell-ringing" aria-hidden="true"></i></span>
                        <span class="home-identity-copy"><strong>Central de notificações</strong><small>Avisos e comunicados da associação</small></span>
                        <i class="ph ph-caret-right" aria-hidden="true"></i>
                    </a>
                @endif
            </section>

            @if($serviceIncome)
                <section class="home-panel" aria-labelledby="member-service-income">
                    <header class="home-section-heading">
                        <h2 class="home-section-title" id="member-service-income"><i class="ph-duotone ph-hand-coins" aria-hidden="true"></i> Serviços prestados</h2>
                    </header>
                    <dl class="member-metrics member-metrics--wide">
                        @if($serviceIncome['due'] > 0)
                            <div class="member-metric"><dt>A receber por serviços</dt><dd>R$ {{ number_format($serviceIncome['due'] / 100, 2, ',', '.') }}</dd></div>
                        @endif
                        @if($serviceIncome['paid'] > 0)
                            <div class="member-metric"><dt>Recebido por serviços</dt><dd>R$ {{ number_format($serviceIncome['paid'] / 100, 2, ',', '.') }}</dd></div>
                        @endif
                    </dl>
                </section>
            @endif

            @if($memberActivity['sales'])
                <details class="home-panel home-financial member-details">
                    <summary>
                        <span class="home-identity-icon"><i class="ph-duotone ph-chart-bar" aria-hidden="true"></i></span>
                        <span class="home-identity-copy"><strong>Detalhes financeiros</strong><small>Outros valores e emissões</small></span>
                    </summary>
                    <dl class="member-metrics member-details-body">
                        <div class="member-metric"><dt>Aguardando emissão</dt><dd data-member-summary="unbilled">—</dd></div>
                        <div class="member-metric"><dt>Emitido neste mês</dt><dd data-member-summary="issued_this_month">—</dd></div>
                        <div class="member-metric"><dt>Total líquido</dt><dd data-member-summary="total_net">—</dd></div>
                    </dl>
                </details>
            @endif
        </aside>
    </div>

    @if(! empty($activityDeliveries))
        <x-campo-modal
            id="home-delivery-day-dialog"
            title="Entregas do dia"
            subtitle="Carregando..."
            icon="ph-package"
            variant="sheet"
            size="md"
        >
            <div class="home-day-body" data-modal-dynamic-body aria-live="polite"></div>
            <x-slot:footer>
                <a class="home-day-btn is-primary" id="home-day-dialog-link" href="{{ $activityDeliveries['url'] }}">
                    <i class="ph ph-arrow-square-out" aria-hidden="true"></i>
                    Abrir entregas
                </a>
            </x-slot:footer>
        </x-campo-modal>
    @endif

    @if(! empty($weatherUrl))
        <x-campo-modal
            id="member-weather-dialog"
            title="Previsão do tempo"
            subtitle="Carregando local…"
            icon="ph-cloud-sun"
            variant="sheet"
            size="md"
        >
            <div data-weather-dialog-body>
                <p class="home-muted">Consultando previsão…</p>
            </div>
        </x-campo-modal>
    @endif
</main>

@if($memberActivity['projects'] || $memberActivity['deliveries'] || $memberActivity['sales'])
    @include('associate._ajax', ['dataUrl' => route('associate.data.dashboard', $portalRoute)])
@endif
@endsection

@push('scripts')
@if(! empty($activityDeliveries))
<script src="{{ asset('assets/hub-deliveries.js') }}?v=7" defer></script>
@endif
<script>
(() => {
    const activity = document.querySelector('[data-member-activity]');
    if (activity) {
        const tabs = [...activity.querySelectorAll('.home-activity-tabs > [role="tab"]')];
        const deliveriesPanel = activity.querySelector('#member-panel-deliveries');
        const finance = activity.querySelector('[data-home-finance-url]');
        const financeStatus = finance?.querySelector('[data-home-finance-status]');
        const financeRetry = finance?.querySelector('[data-home-finance-retry]');
        let financeLoading = false;
        let financeLoaded = false;
        let financeFetchedAt = 0;
        const TAB_TTL_MS = 30_000;

        async function fetchFragment(url, selector) {
            const response = await fetch(url, { headers: { 'X-Requested-With': 'XMLHttpRequest' } });
            if (!response.ok || response.redirected) throw new Error('Fragment unavailable');
            const template = document.createElement('template');
            template.innerHTML = (await response.text()).trim();
            const result = template.content.querySelector(selector);
            if (!result) throw new Error('Unexpected fragment');
            return result;
        }

        const selectFinanceSeries = (scope, value) => {
            const series = [...scope.querySelectorAll('[data-finance-series]')];
            if (!series.some(item => item.dataset.financeSeries === value)) return;
            series.forEach(item => { item.hidden = item.dataset.financeSeries !== value; });
        };

        const alignFinanceSeries = scope => {
            const plot = scope.querySelector('[data-finance-series]:not([hidden]) .home-finance-days');
            const movement = plot?.querySelector('[data-finance-movement]');
            if (!movement || !plot.clientWidth || plot.dataset.positioned) return;
            const offset = movement.getBoundingClientRect().left - plot.getBoundingClientRect().left;
            plot.scrollLeft += Math.max(0, offset - plot.clientWidth / 4);
            plot.dataset.positioned = 'true';
        };

        async function loadFinance({ silent = false } = {}) {
            if (!finance || financeLoading) return;
            if (financeLoaded && Date.now() - financeFetchedAt < TAB_TTL_MS) return;
            financeLoading = true;
            if (!silent && !financeLoaded) {
                finance.setAttribute('aria-busy', 'true');
                if (financeStatus) financeStatus.textContent = '';
                if (financeRetry) financeRetry.hidden = true;
            }
            try {
                const summary = await fetchFragment(finance.dataset.homeFinanceUrl, '[data-hub-finances]');
                finance.querySelector('[data-home-finance-content]')?.replaceChildren(summary);
                alignFinanceSeries(summary);
                financeLoaded = true;
                financeFetchedAt = Date.now();
                if (financeStatus) financeStatus.textContent = '';
            } catch {
                if (!financeLoaded) {
                    if (financeStatus) financeStatus.textContent = 'Não foi possível carregar os valores.';
                    if (financeRetry) financeRetry.hidden = false;
                }
            } finally {
                financeLoading = false;
                finance.setAttribute('aria-busy', 'false');
            }
        }

        const selectTab = selected => {
            tabs.forEach(tab => {
                const active = tab === selected;
                const panel = document.getElementById(tab.getAttribute('aria-controls'));
                tab.setAttribute('aria-selected', String(active));
                tab.tabIndex = active ? 0 : -1;
                if (!panel) return;
                panel.hidden = !active;
                if (active && deliveriesPanel && panel === deliveriesPanel) {
                    window.SgcHubDeliveries?.refreshIfStale?.();
                } else if (active && finance && panel === finance) {
                    if (financeLoaded) {
                        alignFinanceSeries(finance);
                        loadFinance({ silent: true });
                    } else {
                        loadFinance();
                    }
                }
            });
        };

        tabs.forEach((tab, index) => {
            tab.addEventListener('click', () => selectTab(tab));
            tab.addEventListener('keydown', event => {
                const target = {
                    ArrowLeft: (index + tabs.length - 1) % tabs.length,
                    ArrowRight: (index + 1) % tabs.length,
                    Home: 0,
                    End: tabs.length - 1,
                }[event.key];
                if (target === undefined) return;
                event.preventDefault();
                tabs[target].focus();
                selectTab(tabs[target]);
            });
        });

        financeRetry?.addEventListener('click', () => loadFinance());
        if (finance && !finance.hidden) loadFinance();

        finance?.addEventListener('change', event => {
            if (!event.target.matches('[data-finance-select]')) return;
            const scope = event.target.closest('[data-finance-month-result]');
            if (!scope) return;
            selectFinanceSeries(scope, event.target.value);
            alignFinanceSeries(scope);
        });

        finance?.addEventListener('click', async event => {
            const button = event.target.closest('[data-chart-period]');
            if (!button?.dataset.chartPeriod) return;
            const chart = finance.querySelector('[data-finance-history]');
            if (!chart || chart.getAttribute('aria-busy') === 'true') return;
            chart.setAttribute('aria-busy', 'true');
            try {
                const url = new URL(finance.dataset.homeFinanceUrl, window.location.href);
                url.searchParams.set('month', button.dataset.chartPeriod);
                const result = await fetchFragment(url, '[data-finance-month-result]');
                const selection = chart.querySelector('[data-finance-series]:not([hidden])')?.dataset.financeSeries;
                if (selection) selectFinanceSeries(result, selection);
                chart.replaceChildren(result);
                alignFinanceSeries(result);
            } catch {
                if (financeStatus) financeStatus.textContent = 'Não foi possível carregar o período.';
            } finally {
                chart.removeAttribute('aria-busy');
            }
        });
    }

    const weatherBtn = document.querySelector('[data-member-weather]');
    const weatherDialog = document.getElementById('member-weather-dialog');
    if (!weatherBtn) return;

    let weatherData = null;
    const esc = v => String(v ?? '').replace(/[&<>'"]/g, c => ({ '&':'&amp;','<':'&lt;','>':'&gt;',"'":'&#039;','"':'&quot;' }[c]));

    const renderWeatherChip = (data) => {
        const tempEl = weatherBtn.querySelector('[data-weather-temp]');
        const sumEl = weatherBtn.querySelector('[data-weather-summary]');
        const iconEl = weatherBtn.querySelector('[data-weather-icon]');
        if (!data?.available || !data.current) {
            if (tempEl) tempEl.textContent = '--°';
            if (sumEl) sumEl.textContent = data?.location || 'Tempo indisponível';
            return;
        }
        if (tempEl) tempEl.textContent = `${data.current.temp}°`;
        if (sumEl) {
            const rain = data.current.rain_prob > 0 ? ` · ${data.current.rain_prob}% chuva` : '';
            sumEl.textContent = `${data.current.condition}${rain}`;
        }
        if (iconEl && data.current.icon) {
            iconEl.className = `ph-duotone ${data.current.icon}`;
        }
    };

    const renderWeatherDialog = (data) => {
        if (!weatherDialog) return;
        const locEl = weatherDialog.querySelector('.campo-modal-subtitle');
        const bodyEl = weatherDialog.querySelector('[data-weather-dialog-body]');
        const iconEl = weatherDialog.querySelector('.campo-modal-icon i');

        if (!data?.available || !data.current) {
            if (locEl) locEl.textContent = data?.location || 'Local indisponível';
            if (bodyEl) bodyEl.innerHTML = '<p class="home-muted">Não foi possível obter a previsão agora. Tente novamente mais tarde.</p>';
            return;
        }
        if (locEl) locEl.textContent = `${data.location} · Atualizado às ${data.updated_at || '--:--'}`;
        if (iconEl && data.current.icon) iconEl.className = `ph-duotone ${data.current.icon}`;

        const daysHtml = (data.daily || []).map(day => `
            <div class="home-weather-day">
                <i class="ph-duotone ${esc(day.icon)}" aria-hidden="true"></i>
                <div class="home-weather-day__copy">
                    <strong>${esc(day.label)}</strong>
                    <small>${esc(day.short_date)} · ${esc(day.condition)}</small>
                </div>
                <div class="home-weather-day__meta">
                    ${day.rain_prob > 0 ? `<span class="home-weather-rain"><i class="ph ph-drop" aria-hidden="true"></i> ${day.rain_prob}%</span>` : ''}
                    <strong>${day.temp_max}° <span>/ ${day.temp_min}°</span></strong>
                </div>
            </div>`).join('');

        const hourlyHtml = (data.hourly || []).length
            ? `<div class="home-weather-hourly" aria-label="Próximas horas">${data.hourly.map((hour, idx) => `
                <div class="home-weather-hour">
                    <small>${idx === 0 ? 'Agora' : esc(hour.time)}</small>
                    <i class="ph-duotone ${esc(hour.icon)}" aria-hidden="true"></i>
                    <strong>${hour.temp}°</strong>
                    ${hour.rain_prob > 0 ? `<span class="home-weather-hour__rain">${hour.rain_prob}%</span>` : '<span class="home-weather-hour__rain" style="opacity:.35">—</span>'}
                </div>`).join('')}</div>`
            : '';

        const sourceHtml = data.source
            ? `<p class="home-weather-source">Fonte: ${esc(data.source)}</p>`
            : '';

        if (bodyEl) {
            bodyEl.innerHTML = `
                <div class="home-weather-current">
                    <strong class="home-weather-current__temp">${data.current.temp}°C</strong>
                    <span>${esc(data.current.condition)}</span>
                </div>
                <div class="home-weather-metrics">
                    <div><small>Sensação</small><strong>${data.current.feels_like}°</strong></div>
                    <div><small>Umidade</small><strong>${data.current.humidity}%</strong></div>
                    <div><small>Vento</small><strong>${data.current.wind_kmh} km/h</strong></div>
                </div>
                ${hourlyHtml}
                <div class="home-weather-days">${daysHtml}</div>
                ${sourceHtml}`;
        }
    };

    const fetchWeather = async () => {
        try {
            const response = await fetch(weatherBtn.dataset.weatherUrl, {
                headers: { Accept: 'application/json' },
                credentials: 'same-origin',
            });
            if (!response.ok) return;
            weatherData = await response.json();
            renderWeatherChip(weatherData);
            if (weatherDialog?.classList.contains('is-open')) renderWeatherDialog(weatherData);
        } catch {
            renderWeatherChip({ available: false });
        }
    };

    if ('requestIdleCallback' in window) window.requestIdleCallback(fetchWeather, { timeout: 1200 });
    else setTimeout(fetchWeather, 150);

    weatherBtn.addEventListener('click', () => {
        if (!weatherDialog) return;
        renderWeatherDialog(weatherData);
        if (window.SgcOverlayManager?.open) {
            window.SgcOverlayManager.open(weatherDialog);
        } else {
            weatherDialog.hidden = false;
            weatherDialog.classList.add('is-open');
            weatherDialog.setAttribute('aria-hidden', 'false');
        }
    });
})();
</script>
@endpush
