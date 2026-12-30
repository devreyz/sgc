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
    width: min(100%, 1180px);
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
    gap: 1rem;
    padding: clamp(1.05rem, 2.8vw, 1.55rem);
    border-radius: var(--ui-radius-hero, 1.5rem);
    border: 1px solid color-mix(in srgb, var(--bp-accent) 20%, transparent);
    background: var(--bp-hero-bg);
    color: var(--bp-hero-ink);
    box-shadow: var(--ui-shadow-primary, var(--ui-shadow-sm));
}
.buyer-page .bp-hero::before { content: ""; position: absolute; inset: 0 0 auto; height: 3px; background: var(--theme-gradient-accent-bar, var(--bp-accent)); pointer-events: none; }
.buyer-page .bp-hero::after { content: ""; position: absolute; right: -60px; top: -65px; z-index: -1; width: 210px; height: 210px; border-radius: 999px; border: 26px solid color-mix(in srgb, var(--bp-hero-ink) 6%, transparent); pointer-events: none; }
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
    white-space: nowrap;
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
    padding: clamp(.95rem, 2.2vw, 1.35rem);
    border: 1px solid var(--bp-line);
    border-radius: var(--ui-radius-card, 1.25rem);
    background: var(--bp-card);
    box-shadow: var(--ui-shadow-sm);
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

html[data-theme="dark"] .buyer-page .bp-badge.is-success,
[data-theme="dark"] .buyer-page .bp-badge.is-success { color: #6ee7b7; }
@media (max-width: 767px) {
    .buyer-page { padding-bottom: calc(6.5rem + env(safe-area-inset-bottom)); }
    .buyer-page .bp-hero-kpis { grid-template-columns: repeat(2, minmax(0, 1fr)); }
}
</style>
@endpush
@endonce
