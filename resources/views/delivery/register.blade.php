@extends('layouts.campo')

@section('title', 'Registrar Entrega')
@section('page-title', 'Registrar Entrega')
@section('user-role', 'Registrador')

@php
    $navProject = $project ?? $selectedProject ?? null;
    $navProjectId = data_get($navProject, 'id');
    $rawNavStatus = data_get($navProject, 'status', 'active');
    $projectStatusValue = $rawNavStatus instanceof \BackedEnum
        ? $rawNavStatus->value
        : (string) ($rawNavStatus ?? '');
    $bentoNavigation = \App\Support\PortalNavigation::make(
        'delivery',
        'register',
        $currentTenant->slug ?? request()->route('tenant'),
        $navProjectId ? ['project_id' => $navProjectId, 'project_active' => $projectStatusValue === 'active'] : []
    );
@endphp
{{-- ─────────────── MODAL DISTRIBUIR (componente unificado) ──────── --}}
<x-delivery.dist-modal
    :tenant-slug="$currentTenant->slug"
    :csrf="csrf_token()"
    :customers="$customers->map(fn($c)=>['id'=>$c->id,'name'=>$c->trade_name?:$c->name,'organization_name'=>$c->organization?->short_name??$c->organization?->name])->values()->all()"
/>
<x-delivery.quantity-adjustment-modal :tenant-slug="$currentTenant->slug" :csrf="csrf_token()" />
<x-delivery.notes-modal />


@section('content')
<x-campo-product-images />
@include('delivery._campo-style')
<div class="delivery-campo">

<style>
/* ─── Reset ─────────────────────────────────────── */
*, *::before, *::after { box-sizing: border-box; }

/* ─── Page wrapper ──────────────────────────────── */
.reg-page {
    width: 100%;
    max-width: none;
    margin: 0 auto;
    padding: 0.75rem 1rem 1rem;
    display: grid;
    grid-template-columns: 1fr;
    gap: 1rem;
    align-items: start;
}
@media (min-width: 900px) {
    .reg-page {
        grid-template-columns: minmax(320px, 420px) minmax(0, 1fr);
        gap: 1.25rem;
    }
}
@media (min-width: 1280px) {
    .reg-page {
        grid-template-columns: minmax(360px, 440px) minmax(0, 1fr);
    }
}
/* ─── Cards ─────────────────────────────────────── */
.card {
    background: var(--color-surface);
    border: 1px solid var(--color-border);
    border-radius: var(--radius-md);
    box-shadow: none;
    min-width: 0;
}
.card-header {
    padding: 0.9rem 1rem 0.75rem;
    border-bottom: 1px solid var(--color-border);
    font-size: 0.75rem;
    font-weight: 700;
    text-transform: uppercase;
    letter-spacing: 0.05em;
    color: var(--color-text-muted);
}
.card-body {
    padding: 0.75rem 1rem 1rem;
}
.entry-card,
.history-card {
    width: 100%;
}
.history-card {
    display: flex;
    flex-direction: column;
    min-height: 0;
}
@media (min-width: 900px) {
    .entry-card {
        position: sticky;
        top: 6rem;
        align-self: start;
    }
    .history-card {
        min-height: calc(100vh - 8.5rem);
    }
}

/* ─── Project bar ────────────────────────────────── */
.project-bar {
    width: 100%;
    max-width: none;
    margin: 0;
    display: flex;
    align-items: center;
    gap: 0.75rem;
    padding: 0.9rem 1rem;
    border-radius: var(--radius-md) var(--radius-md) 0 0;
    border: none;
    border-bottom: 1px solid var(--color-border);
    background: color-mix(in srgb, var(--color-primary) 4%, var(--color-surface));
    box-shadow: none;
}
@media (max-width: 560px) {
    .project-bar {
        padding: 0.75rem;
        gap: 0.6rem;
    }
}
.project-bar-icon {
    width: 36px;
    height: 36px;
    border-radius: var(--radius-md);
    background: color-mix(in srgb, var(--color-primary) 12%, transparent);
    display: flex;
    align-items: center;
    justify-content: center;
    color: var(--color-primary);
    flex-shrink: 0;
}
.project-bar-info {
    flex: 1;
    min-width: 0;
}
.project-bar-title {
    font-size: 0.9rem;
    font-weight: 600;
    color: var(--color-text);
    white-space: nowrap;
    overflow: hidden;
    text-overflow: ellipsis;
}
.project-bar-sub {
    font-size: 0.75rem;
    color: var(--color-text-muted);
    margin-top: 1px;
}
.project-bar-btn {
    flex-shrink: 0;
    padding: 0.45rem 0.75rem;
    border-radius: var(--radius-md);
    border: 1px solid color-mix(in srgb, var(--color-primary) 28%, var(--color-border));
    background: var(--color-surface);
    font-size: 0.8rem;
    color: var(--color-text);
    cursor: pointer;
    transition: background 0.15s;
    white-space: nowrap;
}
.project-bar-btn:hover {
    background: color-mix(in srgb, var(--color-primary) 7%, var(--color-surface));
}

/* ─── Selector rows ──────────────────────────────── */
.selector-row {
    display: flex;
    align-items: center;
    gap: 0.75rem;
    padding: 0.75rem 1rem;
    border-radius: var(--radius-md);
    border: 1px solid var(--color-border);
    background: var(--color-surface);
    cursor: pointer;
    transition: border-color 0.15s, background 0.15s;
    user-select: none;
}
.selector-row:hover { border-color: color-mix(in srgb, var(--color-primary) 45%, var(--color-border)); background: color-mix(in srgb, var(--color-primary) 3%, var(--color-surface)); }
.selector-row.selected { border-color: color-mix(in srgb, var(--color-primary) 60%, var(--color-border)); background: color-mix(in srgb, var(--color-primary) 4%, var(--color-surface)); }
.selector-row.disabled { opacity: 0.5; cursor: not-allowed; pointer-events: none; }
.sel-icon {
    width: 32px;
    height: 32px;
    border-radius: var(--radius-md);
    background: color-mix(in srgb, var(--color-border) 70%, transparent);
    display: flex;
    align-items: center;
    justify-content: center;
    color: var(--color-text-muted);
    flex-shrink: 0;
    transition: background 0.15s, color 0.15s;
}
.selector-row.selected .sel-icon { background: color-mix(in srgb, var(--color-primary) 15%, transparent); color: var(--color-primary); }
.sel-info { flex: 1; min-width: 0; }
.sel-label { font-size:.75rem; font-weight: 500; text-transform: uppercase; letter-spacing: 0.05em; color: var(--color-text-muted); }
.sel-value { font-size: 0.9rem; font-weight: 500; color: var(--color-text); white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
.sel-meta { font-size: 0.75rem; color: var(--color-text-muted); margin-top: 1px; }
.sel-chevron { color: var(--color-text-muted); flex-shrink: 0; }
.selector-row.selected .sel-chevron { color: var(--color-primary); }

/* ─── Form fields ────────────────────────────────── */
.form-divider { height: 1px; background: var(--color-border); margin: 0.5rem 0; }

.form-grid {
    display: grid;
    grid-template-columns: 1fr 1fr;
    gap: 0.75rem;
}
@media (max-width: 480px) { .form-grid { grid-template-columns: 1fr; } }

.field-label {
    font-size:.75rem;
    font-weight: 500;
    text-transform: uppercase;
    letter-spacing: 0.04em;
    color: var(--color-text-muted);
    margin-bottom: 0.3rem;
    display: block;
}
.field-input {
    width: 100%;
    padding: 0.55rem 0.75rem;
    border: 1px solid var(--color-border);
    border-radius: var(--radius-md);
    font-size: 0.9rem;
    color: var(--color-text);
    background: var(--color-surface);
    outline: none;
    transition: border-color 0.15s;
    font-family: inherit;
}
.field-input:focus { border-color: var(--color-primary); }

/* Quality pills */
.quality-pills { display: flex; gap: 0.4rem; }
.q-pill {
    flex: 1;
    padding: 0.5rem 0;
    text-align: center;
    border: 1px solid var(--color-border);
    border-radius: var(--radius-md);
    font-size: 0.85rem;
    font-weight: 600;
    cursor: pointer;
    transition: all 0.15s;
    color: var(--color-text-muted);
    background: transparent;
}
.q-pill:hover { border-color: var(--color-primary); color: var(--color-primary); }
.q-pill.active { background: var(--color-primary); border-color: var(--color-primary); color: #fff; }
.q-pill[data-q="B"].active { background: #f59e0b; border-color: #f59e0b; }
.q-pill[data-q="C"].active { background: #ef4444; border-color: #ef4444; }

/* Submit */
.btn-submit {
    width: 100%;
    padding: 0.85rem;
    margin-top: 0.75rem;
    background: var(--color-primary);
    color: #fff;
    border: none;
    border-radius: var(--radius-md);
    font-size: 0.95rem;
    font-weight: 600;
    cursor: pointer;
    transition: background 0.15s, opacity 0.15s;
    letter-spacing: 0.02em;
}
.btn-submit:hover:not(:disabled) { background: var(--color-primary-dark); }
.btn-submit:disabled { opacity: 0.45; cursor: not-allowed; }

/* ─── Mobile cards (histórico) ─────────────────── */
.mobile-card {
    --delivery-state: #94a3b8;
    --delivery-state-bg: var(--ui-color-surface-soft);
    background: var(--color-surface);
    border: 1px solid var(--color-border);
    border-radius: var(--radius-md);
    overflow: hidden;
    border-left: 2px solid var(--delivery-state);
    min-width: 0;
}
.mobile-card.status-pending  { --delivery-state:#d97706; --delivery-state-bg:var(--ui-color-warning-soft); }
.mobile-card.status-approved { --delivery-state:#2563eb; --delivery-state-bg:var(--ui-color-info-soft); }
.mobile-card.status-distributed { --delivery-state:#059669; --delivery-state-bg:var(--ui-color-success-soft); }
.mobile-card.status-rejected { --delivery-state:#dc2626; --delivery-state-bg:var(--ui-color-danger-soft); }
.mobile-card.status-cancelled { --delivery-state:#6b7280; --delivery-state-bg:#f3f4f6; }

.mc-head {
    display: grid;
    grid-template-columns: minmax(0, 1fr) auto auto;
    align-items: center;
    gap: 0.4rem;
    padding: 0.42rem 0.55rem;
    background: var(--delivery-state-bg);
    border-bottom: 1px solid color-mix(in srgb, var(--delivery-state) 16%, var(--color-border));
    min-width: 0;
}
.mc-state-icon {
    width: 22px;
    height: 22px;
    border-radius: 999px;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    color: var(--delivery-state);
    background: color-mix(in srgb, var(--delivery-state) 10%, var(--ui-color-surface));
    border: 1px solid color-mix(in srgb, var(--delivery-state) 18%, transparent);
}
.mc-state-icon svg {
    width: 12px;
    height: 12px;
}
.mc-head-main {
    min-width: 0;
    display: flex;
    align-items: center;
    gap: 0.28rem;
    white-space: nowrap;
    overflow: hidden;
}
.mc-head-line {
    display: contents;
    align-items: center;
    gap: 0.35rem;
    min-width: 0;
    font-size:.75rem;
    color: var(--color-text-secondary);
}
.mc-date {
    font-weight: 700;
    color: var(--color-text);
    white-space: nowrap;
    font-size:.75rem;
}
.mc-sep { color: var(--color-text-muted); opacity: .55; font-size:.75rem; }
.mc-head-product {
    min-width: 0;
    overflow: hidden;
    text-overflow: ellipsis;
    white-space: nowrap;
    color: var(--color-text);
    font-weight: 700;
    font-size: 0.8rem;
    flex: 1 1 auto;
}
.mc-head-qty {
    color: var(--color-text-secondary);
    font-size:.75rem;
    font-weight: 700;
    white-space: nowrap;
}
.mc-billed {
    font-size:.75rem;
    color: #4f46e5;
    background: var(--ui-color-violet-soft);
    border-radius: 99px;
    padding: 0.1rem 0.35rem;
    white-space: nowrap;
}
.mc-quality {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    width: 20px;
    height: 20px;
    border-radius: 50%;
    background: rgba(255,255,255,0.3);
    font-size:.75rem;
    font-weight: 700;
}
.mc-body {
    padding: 0.48rem 0.55rem;
    display: flex;
    flex-direction: column;
    gap: 0.42rem;
}
.mc-info-grid {
    display: grid;
    grid-template-columns: minmax(0, 1fr) auto;
    gap: 0.35rem 0.8rem;
    font-size: 0.76rem;
}
.mc-associate,
.mc-product {
    min-width: 0;
    overflow: hidden;
    text-overflow: ellipsis;
    white-space: nowrap;
}
.mc-associate { font-weight: 700; }
.mc-product { font-weight: 600; }
.mc-qty { font-weight: 700; }
.mc-net {
    color: var(--color-success);
    font-weight: 600;
    white-space: nowrap;
}
.mc-footer {
    display: flex;
    align-items: center;
    gap: 0.5rem;
    background: color-mix(in srgb, var(--color-border) 25%, var(--color-surface));
    padding: 0.3rem 0.45rem;
    border-radius: 6px;
    min-width: 0;
}
.mc-footer-label {
    font-size:.75rem;
    text-transform: uppercase;
    color: var(--color-text-secondary);
    white-space: nowrap;
}
@media (max-width: 520px) {
    .mc-info-grid {
        grid-template-columns: 1fr;
    }
    .mc-footer {
        flex-wrap: wrap;
    }
}

.badge-status { display:inline-flex; align-items:center; gap:.2rem; padding:.18rem .5rem; border-radius:99px; font-size:.75rem; font-weight:600; text-transform:uppercase; white-space:nowrap; }
.badge-status.pending  { background:rgba(245,158,11,.14); color:#d97706; }
.badge-status.approved { background:rgba(16,185,129,.14); color:#059669; }
.badge-status.rejected { background:rgba(239,68,68,.14); color:#dc2626; }
.badge-status.cancelled { background:rgba(107,114,128,.14); color: var(--ui-color-text-secondary); }

/* Ações (mini botões) */
.btn-approve, .btn-reject, .btn-edit, .btn-distribute, .btn-delete-approved {
    display:inline-flex; align-items:center; gap:.2rem; font-size:.75rem; font-weight:600;
    border-radius:var(--radius-md); border:none; cursor:pointer; padding:.25rem .5rem;
    transition:.15s; white-space:nowrap;
    background:rgba(16,185,129,.12); color:#059669; /* exemplo */
}
.btn-approve { background:rgba(16,185,129,.12); color:#059669; }
.btn-approve:hover:not(:disabled) { background:var(--color-success); color:#fff; }
.btn-reject  { background:rgba(239,68,68,.12); color:#dc2626; }
.btn-reject:hover:not(:disabled)  { background:var(--color-danger); color:#fff; }
.btn-edit    { background:rgba(59,130,246,.12); color:#2563eb; }
.btn-edit:hover:not(:disabled) { background:#2563eb; color:#fff; }
.btn-distribute { background:rgba(99,102,241,.12); color:#4f46e5; }
.btn-distribute:hover:not(:disabled) { background:#4f46e5; color:#fff; }
.btn-delete-approved { background:rgba(239,68,68,.08); color:#dc2626; }
.btn-delete-approved:hover:not(:disabled) { background:var(--color-danger); color:#fff; }

.btn-xs { padding:.22rem .5rem; font-size:.75rem; }

/* ─── Distribuição (barra) ─────────────────────── */
.mc-dist-indicator { display:flex; align-items:center; gap:.3rem; flex:1; min-width:0; cursor:pointer; border-radius:6px; }
.mc-dist-indicator:hover .mc-dist-bar-bg { background:#dbe3ea; }
.mc-dist-bar-bg { flex:1; height:7px; background:var(--ui-color-border); border-radius:99px; overflow:hidden; min-width:64px; max-width:160px; }
.mc-dist-bar-fill { height:100%; border-radius:99px; }
.mc-dist-bar-fill.full { background:#10b981; }
.mc-dist-bar-fill.partial { background:#93c5fd; }
.mc-dist-bar-fill.over { background:#fca5a5; }
.mc-dist-text { font-weight:700; font-size:.75rem; white-space:nowrap; }
.mc-actions { display:flex; gap:.3rem; margin-left:auto; flex-shrink:0; flex-wrap:wrap; justify-content:flex-end; }

.delivery-pagination {
    display:flex;
    align-items:center;
    justify-content:space-between;
    gap:.75rem;
    padding:.55rem .75rem .75rem;
    border-top:1px solid var(--color-border);
    flex-wrap:wrap;
}
.delivery-pagination-info { font-size:.76rem; color:var(--color-text-secondary); font-weight:600; }
.delivery-pagination-actions { display:flex; align-items:center; gap:.4rem; flex-wrap:wrap; }
.delivery-page-size {
    border:1px solid var(--color-border);
    border-radius:var(--radius-md);
    padding:.32rem .5rem;
    background:var(--color-surface);
    color:var(--color-text);
    font:inherit;
    font-size:.76rem;
}
.delivery-page-btn {
    border:1px solid var(--color-border);
    border-radius:var(--radius-md);
    background:var(--color-surface);
    color:var(--color-text);
    padding:.32rem .55rem;
    font-size:.76rem;
    font-weight:700;
    cursor:pointer;
}
.delivery-page-btn:disabled { opacity:.42; cursor:not-allowed; }

.dist-summary-overlay {
    position:fixed;
    inset:0;
    z-index:310000;
    display:none;
    align-items:center;
    justify-content:center;
    padding:1rem;
    background:rgba(15,23,42,.28);
}
.dist-summary-overlay.open { display:flex; }
.dist-summary-box {
    width:min(420px, 94vw);
    max-height:min(520px, 88dvh);
    overflow:auto;
    background:var(--color-surface);
    border:1px solid var(--color-border);
    border-radius:var(--radius-lg);
    box-shadow:0 18px 42px rgba(15,23,42,.24);
}
.dist-summary-head {
    display:flex;
    justify-content:space-between;
    gap:1rem;
    padding:.9rem 1rem;
    border-bottom:1px solid var(--color-border);
}
.dist-summary-title { font-weight:700; font-size:.92rem; color:var(--color-text); }
.dist-summary-sub { font-size:.76rem; color:var(--color-text-secondary); margin-top:.12rem; }
.dist-summary-close { border:0; background:transparent; color:var(--color-text-secondary); cursor:pointer; font-size:1.1rem; }
.dist-summary-body { padding:.85rem 1rem 1rem; display:grid; gap:.45rem; }
.dist-summary-row {
    display:flex;
    justify-content:space-between;
    gap:.75rem;
    padding:.55rem .65rem;
    border:1px solid var(--color-border);
    border-radius:var(--radius-md);
    background:var(--color-bg);
    font-size:.82rem;
}
.dist-summary-row strong { color:var(--color-text); }
.dist-summary-row span { color:var(--color-text-secondary); white-space:nowrap; }

/* Filter bar */
.history-filter {
    display: flex;
    align-items: center;
    gap: 0.5rem;
    padding: 0.6rem 1rem;
    border-bottom: 1px solid var(--color-border);
    background: color-mix(in srgb, var(--color-border) 30%, transparent);
    flex-wrap: wrap;
}
.history-filter label {
    font-size:.75rem;
    font-weight: 600;
    text-transform: uppercase;
    letter-spacing: 0.04em;
    color: var(--color-text-muted);
    white-space: nowrap;
}
.history-filter input[type=date] {
    padding: 0.3rem 0.5rem;
    border: 1px solid var(--color-border);
    border-radius: var(--radius-md);
    font-size: 0.82rem;
    color: var(--color-text);
    background: var(--color-surface);
    outline: none;
    font-family: inherit;
    min-width: 0;
    flex: 1;
    max-width: 140px;
}
.history-filter input,
.history-filter select {
    padding: 0.42rem 0.6rem;
    border: 1px solid var(--color-border);
    border-radius: var(--radius-md);
    font-size: 0.82rem;
    color: var(--color-text);
    background: var(--color-surface);
    outline: none;
    font-family: inherit;
    min-width: 0;
}
.history-filter input[type=search] {
    flex: 1 1 220px;
    max-width: none;
}
.history-filter select {
    flex: 1 1 130px;
    max-width: 180px;
}
.history-filter input[type=date] {
    flex: 1 1 120px;
    max-width: 145px;
}
.history-filter input:focus,
.history-filter select:focus { border-color: var(--color-primary); }
.history-filter .hf-clear {
    font-size: 0.75rem;
    color: var(--color-text-muted);
    background: transparent;
    border: none;
    cursor: pointer;
    padding: 0.25rem 0.4rem;
    border-radius: var(--radius-md);
    white-space: nowrap;
}
.history-filter .hf-clear:hover { color: var(--color-danger); background: color-mix(in srgb, var(--color-danger) 8%, transparent); }

/* Session list */
#session-list {
    flex: 1;
    min-height: 0;
    padding: 0.6rem;
    display: grid;
    grid-template-columns: 1fr;
    gap: 0.5rem;
    align-items: start;
}
.session-section-header {
    grid-column: 1 / -1;
    font-size:.75rem;
    font-weight: 700;
    text-transform: uppercase;
    letter-spacing: 0.06em;
    color: var(--color-text-secondary);
    padding: 0.4rem 0.1rem 0;
    border-top: 1px solid var(--color-border);
    margin-top: 0.15rem;
}
.session-collapsible {
    grid-column: 1 / -1;
    border: 1px solid var(--color-border);
    border-radius: var(--radius-md);
    background: var(--color-bg);
    overflow: hidden;
}
.session-collapsible > summary {
    display: flex;
    min-height: 42px;
    align-items: center;
    justify-content: space-between;
    gap: .5rem;
    padding: .55rem .7rem;
    color: var(--color-text-secondary);
    font-size:.75rem;
    font-weight: 750;
    cursor: pointer;
    list-style: none;
}
.session-collapsible > summary::-webkit-details-marker { display:none; }
.session-collapsible > summary::after { content:'+'; font-size:1rem; }
.session-collapsible[open] > summary::after { content:'-'; }
.session-collapsible-list { display:grid; gap:.5rem; padding:0 .5rem .5rem; }
.session-empty {
    grid-column: 1 / -1;
    text-align: center;
    padding: 1rem;
    color: var(--color-text-muted);
    font-size: 0.85rem;
}
.reg-integrity { border-bottom:1px solid var(--color-border); background:var(--color-bg); }
.reg-integrity[hidden], .reg-integrity-list[hidden] { display:none !important; }
.reg-integrity-head { display:flex; align-items:center; justify-content:space-between; gap:.6rem; padding:.55rem .8rem; }
.reg-integrity-counts { display:flex; gap:.45rem; flex-wrap:wrap; font-size:.75rem; font-weight:700; }
.reg-integrity-toggle { width:30px; height:30px; border:1px solid var(--color-border); background:var(--color-surface); color:var(--color-text-secondary); border-radius:var(--radius-md); cursor:pointer; display:flex; align-items:center; justify-content:center; }
.reg-integrity-list { padding:0 .8rem .65rem; display:flex; flex-direction:column; gap:.45rem; }
.reg-integrity-item { padding:.55rem .6rem; border:1px solid var(--color-border); border-left:3px solid #d97706; border-radius:var(--radius-md); background:var(--color-surface); }
.reg-integrity-item.critical { border-left-color:#dc2626; }
.reg-integrity-item.info { border-left-color:#2563eb; }
.reg-integrity-title { font-size:.77rem; font-weight:700; }
.reg-integrity-message { font-size:.75rem; color:var(--color-text-secondary); line-height:1.35; margin-top:.12rem; }
.reg-integrity-actions { display:flex; gap:.35rem; flex-wrap:wrap; margin-top:.42rem; }
.mc-status-pill { font-size:.75rem; font-weight:700; padding:.12rem .38rem; border-radius:999px; white-space:nowrap; }
.mc-status-pill.rejected { color:#b91c1c; background:var(--ui-color-danger-soft); border:1px solid #fecaca; }

/* ─── Modals ─────────────────────────────────────── */
.modal-overlay {
    display: none;
    position: fixed;
    inset: 0;
    background: rgba(0,0,0,0.45);
    z-index: 9000;
    align-items: flex-end;
    justify-content: center;
    padding: 0;
}
.modal-overlay.open { display: flex; }
@media (min-width: 600px) {
    .modal-overlay { align-items: center; padding: 1.5rem; }
}
.modal-box {
    background: var(--color-surface);
    border-radius: var(--radius-lg) var(--radius-lg) 0 0;
    width: 100%;
    max-width: 560px;
    max-height: 70vh;
    display: flex;
    flex-direction: column;
    box-shadow: 0 -4px 32px rgba(0,0,0,0.15);
    overflow: hidden;
}
@media (min-width: 600px) {
    .modal-box { border-radius: var(--radius-lg); max-height: 60vh; }
}
.modal-header {
    padding: 1rem 1rem 0.75rem;
    border-bottom: 1px solid var(--color-border);
    display: flex;
    align-items: center;
    justify-content: space-between;
    flex-shrink: 0;
}
.modal-title { font-size: 0.95rem; font-weight: 600; color: var(--color-text); }
.modal-close {
    width: 28px;
    height: 28px;
    border: none;
    background: transparent;
    cursor: pointer;
    color: var(--color-text-muted);
    border-radius: var(--radius-md);
    display: flex;
    align-items: center;
    justify-content: center;
    transition: background 0.15s;
}
.modal-close:hover { background: var(--color-border); }
.modal-search-wrap {
    padding: 0.75rem 1rem;
    border-bottom: 1px solid var(--color-border);
    flex-shrink: 0;
}
.modal-search {
    width: 100%;
    padding: 0.55rem 0.75rem;
    border: 1px solid var(--color-border);
    border-radius: var(--radius-md);
    font-size: 0.9rem;
    color: var(--color-text);
    background: var(--color-surface);
    outline: none;
    font-family: inherit;
    transition: border-color 0.15s;
}
.modal-search:focus { border-color: var(--color-primary); }
.modal-list { overflow-y: auto; flex: 1; }
.modal-item {
    display: flex;
    align-items: center;
    gap: 0.75rem;
    padding: 0.75rem 1rem;
    cursor: pointer;
    transition: background 0.1s;
    border-bottom: 1px solid color-mix(in srgb, var(--color-border) 50%, transparent);
}
.modal-item:last-child { border-bottom: none; }
.modal-item:hover { background: color-mix(in srgb, var(--color-primary) 6%, var(--color-surface)); }
.modal-item.highlighted { background: color-mix(in srgb, var(--color-primary) 10%, var(--color-surface)); }
.mi-avatar {
    width: 36px;
    height: 36px;
    border-radius: 50%;
    background: color-mix(in srgb, var(--color-primary) 12%, transparent);
    color: var(--color-primary);
    font-size: 0.8rem;
    font-weight: 700;
    display: flex;
    align-items: center;
    justify-content: center;
    flex-shrink: 0;
}
.mi-avatar.product { border-radius: var(--radius-md); background: color-mix(in srgb, var(--color-secondary) 12%, transparent); color: var(--color-secondary); }
.mi-avatar.project { border-radius: var(--radius-md); background: color-mix(in srgb, #f59e0b 12%, transparent); color: #b45309; }
.mi-info { flex: 1; min-width: 0; }
.mi-name { font-size: 0.9rem; font-weight: 500; color: var(--color-text); }
.mi-sub { font-size: 0.75rem; color: var(--color-text-muted); margin-top: 2px; }
.mi-badge {
    font-size:.75rem;
    font-weight: 600;
    padding: 0.15rem 0.45rem;
    border-radius: 999px;
    white-space: nowrap;
}
.mi-badge.green { background: color-mix(in srgb, var(--color-primary) 15%, transparent); color: var(--color-primary-dark); }
.mi-badge.amber { background: color-mix(in srgb, #f59e0b 15%, transparent); color: var(--ui-color-warning-strong); }
.mi-badge.red   { background: color-mix(in srgb, #ef4444 15%, transparent); color: var(--ui-color-danger-strong); }
.mi-limit-summary{display:flex;flex-wrap:wrap;gap:.25rem .65rem;margin-top:.35rem;font-size:.75rem;color:var(--color-text-muted)}
.mi-limit-summary strong{color:var(--color-text);font-weight:700}
.mi-limit-track{display:flex;height:7px;margin-top:.38rem;overflow:hidden;border-radius:5px;background:var(--ui-color-border)}
.mi-limit-used{height:100%;background:#d97706}
.mi-limit-free{height:100%;background:#15803d}
.product-modal-actions{display:flex;gap:.4rem;padding:.55rem .75rem;border-bottom:1px solid var(--color-border);background:var(--color-bg)}
.product-modal-actions .btn-small,.quota-footer .btn-small{min-height:36px;display:inline-flex;align-items:center;justify-content:center;gap:.3rem;border:1px solid var(--color-border);border-radius:7px;background:var(--color-surface);color:var(--color-text);padding:.42rem .6rem;font-size:.75rem;font-weight:750;cursor:pointer}
.product-modal-actions .btn-small.primary,.quota-footer .btn-small.primary{border-color:var(--color-primary);background:var(--color-primary);color:#fff}
.product-modal-actions .btn-small.danger,.quota-footer .btn-small.danger{border-color:#fecaca;background: var(--ui-color-surface);color:#b91c1c}
.product-modal-actions .btn-small:disabled,.quota-footer .btn-small:disabled{opacity:.55;cursor:not-allowed}
.mi-quota-edit{flex:none;width:34px;min-height:34px;display:inline-flex;align-items:center;justify-content:center;border:1px solid var(--color-border);border-radius:7px;background:var(--color-surface);color:var(--color-text);padding:.38rem;cursor:pointer}
.mi-quota-edit svg{width:14px;height:14px}
.quota-modal-box{width:min(620px,calc(100vw - 1rem));max-height:88dvh}
.quota-body{display:grid;gap:.7rem;padding:.75rem;overflow:auto;overscroll-behavior:contain}
.quota-picker-list{display:grid;gap:.35rem;max-height:52dvh;overflow:auto}
.quota-picker-item{display:flex;align-items:center;justify-content:space-between;gap:.6rem;min-height:58px;padding:.65rem;border:1px solid var(--color-border);border-radius:7px;background:var(--color-surface);color:var(--color-text);text-align:left;cursor:pointer}
.quota-picker-item strong{display:block;font-size:.82rem}.quota-picker-item span{display:block;margin-top:.12rem;color:var(--color-text-muted);font-size:.75rem}
.quota-picker-item:disabled{opacity:.55;cursor:not-allowed}
.quota-summary-grid{display:grid;grid-template-columns:repeat(4,minmax(0,1fr));gap:.4rem}
.quota-metric{padding:.55rem;border-radius:7px;background:var(--color-bg)}
.quota-metric span{display:block;color:var(--color-text-muted);font-size:.75rem}.quota-metric strong{display:block;margin-top:.12rem;font-size:.78rem}
.quota-progress-block{display:grid;gap:.25rem}.quota-progress-head{display:flex;justify-content:space-between;gap:.5rem;color:var(--color-text-muted);font-size:.75rem;font-weight:700}
.quota-progress{height:9px;overflow:hidden;border-radius:999px;background:var(--color-bg)}.quota-progress span{display:block;height:100%;border-radius:inherit;background:var(--color-primary);transition:width .18s ease}.quota-progress.warning span{background:#d97706}.quota-progress.danger span{background:#dc2626}
.quota-edit-grid{display:grid;grid-template-columns:minmax(0,1fr) 140px;gap:.65rem;align-items:end}
.quota-edit-grid label{display:grid;gap:.25rem;color:var(--color-text-muted);font-size:.75rem;font-weight:750}.quota-slider{width:100%;min-height:38px;accent-color:var(--color-primary);touch-action:pan-y}
.quota-feedback{min-height:1.2rem;color:var(--color-text-muted);font-size:.75rem;line-height:1.4}.quota-feedback.error{color:#b91c1c;font-weight:750}
.quota-footer{display:flex;align-items:center;justify-content:space-between;gap:.45rem;padding:.65rem .75rem;border-top:1px solid var(--color-border);background:var(--color-surface)}
@media(max-width:600px){.product-modal-actions{display:grid;grid-template-columns:1fr 1fr}.product-limit-item{align-items:flex-start;flex-wrap:wrap}.product-limit-item .mi-info{min-width:calc(100% - 54px)}.product-limit-item .mi-quota-edit{margin-left:48px}.quota-summary-grid{grid-template-columns:1fr 1fr}.quota-edit-grid{grid-template-columns:1fr}.quota-footer{padding-bottom:calc(.65rem + env(safe-area-inset-bottom))}}
.modal-empty {
    padding: 2rem 1rem;
    text-align: center;
    color: var(--color-text-muted);
    font-size: 0.85rem;
}

/* ─── Toast ──────────────────────────────────────── */
#toast-root {
    position: fixed;
    bottom: 1.5rem;
    left: 50%;
    transform: translateX(-50%);
    z-index: 9999;
    display: flex;
    flex-direction: column-reverse;
    align-items: center;
    gap: 0.5rem;
    pointer-events: none;
}
.toast {
    padding: 0.65rem 1.1rem;
    border-radius: var(--radius-md);
    font-size: 0.85rem;
    font-weight: 500;
    color: #fff;
    box-shadow: var(--shadow-md);
    animation: toastIn 0.2s ease;
    pointer-events: all;
    max-width: 360px;
    text-align: center;
}
.toast.success { background: var(--color-primary-dark); }
.toast.error   { background: var(--color-danger); }
.toast.info    { background: #374151; }
@keyframes toastIn { from { opacity: 0; transform: translateY(8px); } to { opacity: 1; transform: translateY(0); } }

.scroll-top-btn {
    position: fixed;
    right: 1rem;
    bottom: 1rem;
    z-index: 8500;
    width: 44px;
    height: 44px;
    border: 1px solid var(--color-border);
    border-radius: 50%;
    background: var(--color-surface);
    color: var(--color-primary);
    display: none;
    align-items: center;
    justify-content: center;
    box-shadow: var(--shadow-md);
    cursor: pointer;
    opacity: 0;
    pointer-events: none;
    transform: translateY(8px);
    transition: opacity 0.18s ease, transform 0.18s ease, background 0.15s ease;
}
.scroll-top-btn.visible {
    opacity: 1;
    pointer-events: auto;
    transform: translateY(0);
}
.scroll-top-btn:hover {
    background: color-mix(in srgb, var(--color-primary) 8%, var(--color-surface));
}
@media (max-width: 899px) {
    .scroll-top-btn {
        display: flex;
    }
}
.reg-page :is(#batch-add,#batch-panel,#btn-submit,#batch-cancel)[hidden]{display:none!important}
</style>


<style id="register-refined-ui">
.reg-page,.modal-overlay,.dist-summary-overlay,#toast-root{
--r-green: var(--ui-color-primary);--r-green-soft: var(--ui-color-primary-soft);--r-blue: var(--ui-color-info);--r-blue-soft: var(--ui-color-info-soft);
--r-sky: var(--ui-color-info);--r-sky-soft: var(--ui-color-info-soft);--r-violet: var(--ui-color-primary);--r-violet-soft: var(--ui-color-primary-soft);
--r-amber: var(--ui-color-warning);--r-amber-soft: var(--ui-color-warning-soft);--r-red: var(--ui-color-danger);--r-red-soft: var(--ui-color-danger-soft);
--r-slate:#64748b;--r-slate-soft:var(--ui-color-neutral-soft);--r-surface: var(--ui-color-surface);
--r-soft: var(--ui-color-surface-soft);--r-border: var(--ui-color-border);
--r-border-2: var(--ui-color-border-strong);--r-text: var(--ui-color-text);
--r-text-2: var(--ui-color-text-secondary);--r-text-3:var(--color-text-muted,#809087);
--r-shadow:0 4px 14px rgba(15,35,24,.045);--r-shadow-md:0 14px 34px rgba(15,35,24,.09)}
.reg-page{width: 100%;max-width:var(--app-workspace-max,1760px);padding:0 0 1rem;gap:.78rem}
.reg-page svg,.modal-overlay svg,.dist-summary-overlay svg{display:block;flex:0 0 auto;margin:0;vertical-align:middle}
.reg-page .card{overflow:hidden;border:1px solid var(--r-border);border-radius:15px;background: var(--ui-color-surface);box-shadow:var(--r-shadow)}
.reg-page .card-header{min-height:46px;padding:.56rem .7rem;border-bottom:1px solid var(--r-border);background:linear-gradient(180deg,var(--r-soft),var(--ui-color-surface));color:var(--r-text-2);font-size:.75rem;font-weight:700;letter-spacing:.03em}
.reg-page .card-body{padding:.62rem}
@media(min-width:1020px){.reg-page{grid-template-columns:minmax(330px,390px) minmax(0,1fr);gap:.82rem}.entry-card{position:sticky;top:5.7rem}.history-card{min-height:calc(100dvh - 7.6rem)}}
@media(min-width:1380px){.reg-page{grid-template-columns:405px minmax(0,1fr)}}

/* projeto */
.project-bar{position:relative;overflow:hidden;min-height:66px;padding:.72rem .82rem;gap:.62rem;border:0;border-bottom:1px solid var(--r-border);border-radius:0;background:var(--ui-color-surface)}
.project-bar::before{content:"";position:absolute;inset:0 0 auto;height:3px;background:var(--theme-gradient-accent-bar,var(--ui-color-accent))}
.project-bar-icon{width:40px;height:40px;border-radius:12px;background:var(--ui-color-brand-soft,var(--r-green-soft));color:var(--ui-color-primary);display:inline-flex;align-items:center;justify-content:center}
.project-bar-title{font-size:.88rem;font-weight:800;letter-spacing:-.02em;color:var(--r-text)}
.project-bar-sub{font-size:.75rem;color:var(--r-text-3)}
.project-bar-btn{min-height:36px;padding:.38rem .65rem;border:1px solid var(--ui-color-border-strong);border-radius:10px;background:var(--ui-color-surface);color:var(--ui-color-primary);font-size:.76rem;font-weight:750}
#pb-badge{display:inline-flex!important;align-items:center;min-height:24px;padding:.14rem .45rem!important;border:1px solid color-mix(in srgb,var(--ui-color-primary) 22%,transparent);border-radius:999px!important;background:var(--ui-color-brand-soft,var(--r-green-soft))!important;color:var(--ui-color-primary)!important;font-size:.72rem!important;font-weight:750!important}

/* entrada */
.entry-card .card-body{gap:.42rem!important}
.selector-row{position:relative;min-height:53px;gap:.46rem;padding:.46rem .52rem;border:1px solid var(--r-border);border-radius:10px;background: var(--ui-color-surface)}
.selector-row:hover{border-color:color-mix(in srgb,var(--r-blue) 22%,var(--r-border));background:var(--r-soft)}
.selector-row.selected{border-color:color-mix(in srgb,var(--r-blue) 18%,var(--r-border));background:linear-gradient(90deg,var(--r-blue-soft),var(--ui-color-surface) 68%)}
.selector-row.disabled{opacity:.5}
.sel-icon{width:31px;height:31px;border-radius:9px;background:var(--r-slate-soft);color:var(--r-slate);display:inline-flex;align-items:center;justify-content:center}
#sel-assoc.selected .sel-icon{background:var(--r-blue-soft);color:var(--r-blue)}
#sel-date .sel-icon{background:var(--r-violet-soft);color:var(--r-violet)}
#sel-product .sel-icon{background:var(--r-amber-soft);color:var(--r-amber)}
.sel-label{font-size:.75rem;font-weight:760;color:var(--r-text-3)}
.sel-value,.sel-date-display{font-size:.78rem;font-weight:780;color:var(--r-text)}
.sel-meta{font-size:.75rem;line-height:1.3;color:var(--r-text-3)}
.sel-chevron{display:inline-flex;align-items:center;justify-content:center;color:var(--r-slate)}
.form-divider{margin:.34rem 0 .46rem;background:var(--r-border)}
.form-grid{grid-template-columns:minmax(0,1fr) minmax(118px,.72fr);gap:.46rem}.form-grid>div:nth-child(3){grid-column:1/-1}
.field-label{margin-bottom:.2rem;font-size:.75rem;font-weight:760;color:var(--r-text-3)}
.field-input{min-height:40px;padding:.44rem .54rem;border:1px solid var(--r-border-2);border-radius:9px;background: var(--ui-color-surface);font-size:.79rem}
.field-input:focus{border-color:var(--r-blue);box-shadow:0 0 0 3px rgba(37,99,235,.07)}
.quality-pills{gap:.24rem}.q-pill{min-height:40px;padding:.35rem .25rem;border:1px solid var(--r-border);border-radius:9px;background: var(--ui-color-surface);color:var(--r-text-2);font-size:.75rem}
.q-pill.active,.q-pill[data-q="A"].active{border-color:rgba(22,138,77,.18);background:var(--r-green-soft);color:var(--r-green)}
.q-pill[data-q="B"].active{border-color:rgba(200,116,8,.18);background:var(--r-amber-soft);color:var(--ui-color-warning-strong)}
.q-pill[data-q="C"].active{border-color:rgba(207,63,63,.18);background:var(--r-red-soft);color:var(--ui-color-danger-strong)}
.btn-submit{min-height:46px;margin-top:.52rem;padding:.58rem .85rem;border:0;border-radius:var(--ui-radius-control,12px);background:var(--theme-gradient-brand,var(--r-green));color:var(--theme-on-emerald,var(--ui-color-surface));box-shadow:var(--ui-shadow-primary,none);font-size:.82rem;font-weight:750}
.btn-submit:disabled{box-shadow:none;opacity:.42}

/* histórico */
.history-card>.card-header{min-height:48px;padding:.56rem .68rem!important;color:var(--r-text);font-size:.75rem;letter-spacing:0;text-transform:none}
#session-list-title{min-width:0;overflow:hidden;text-overflow:ellipsis;white-space:nowrap}
#session-count{display:inline-flex;align-items:center;min-height:23px;padding:.12rem .36rem;border-radius:999px;background:var(--r-blue-soft);color:var(--r-blue)!important;font-size:.75rem!important}
.reg-integrity{border-bottom:1px solid var(--r-border);background:linear-gradient(90deg,var(--r-amber-soft),var(--ui-color-surface) 64%)}
.reg-integrity-head{min-height:50px;padding:.44rem .62rem}.reg-integrity-counts{gap:.34rem;font-size:.75rem}
.reg-integrity-toggle{width:31px;height:31px;border-radius:8px;display:inline-flex;align-items:center;justify-content:center}
.reg-integrity-list{padding:0 .62rem .55rem;gap:.32rem}.reg-integrity-item{padding:.44rem .48rem;border-radius:8px}.reg-integrity-title{font-size:.75rem}.reg-integrity-message{font-size:.75rem}

/* filtros: desktop denso; mobile só busca + status */
.history-filter{display:grid;grid-template-columns:minmax(180px,1.25fr) 132px minmax(120px,.7fr) minmax(120px,.7fr) 118px auto 118px auto;gap:.3rem;align-items:center;padding:.44rem .56rem;border-bottom:1px solid var(--r-border);background:var(--r-soft)}
.history-filter>label{display:none}.history-filter input,.history-filter select,.history-filter input[type=date],.history-filter input[type=search]{width:100%;min-width:0;max-width:none;min-height:35px;padding:.34rem .44rem;border:1px solid var(--r-border);border-radius:8px;background: var(--ui-color-surface);font-size:.75rem}
.history-filter input:focus,.history-filter select:focus{border-color:var(--r-blue);box-shadow:0 0 0 3px rgba(37,99,235,.055)}
.history-filter>span{font-size:.75rem!important;color:var(--r-text-3)!important;text-align:center}.history-filter .hf-clear{min-height:33px;padding:.3rem .4rem;border-radius:8px;color:var(--r-slate);font-size:.75rem;font-weight:720}

#session-list{padding:.46rem;gap:.38rem}
@media(min-width:1240px){#session-list{grid-template-columns:repeat(2,minmax(0,1fr))}.session-section-header,.session-collapsible,.session-empty{grid-column:1/-1}}
.session-section-header{margin-top:0;padding:.26rem .04rem .06rem;border-top:0;font-size:.75rem;color:var(--r-text-2)}
.session-collapsible{border:1px solid var(--r-border);border-radius:10px;background:var(--r-soft)}.session-collapsible>summary{min-height:38px;padding:.42rem .52rem;font-size:.75rem}.session-collapsible-list{gap:.36rem;padding:0 .4rem .4rem}

/* card de entrega */
.mobile-card{border:1px solid var(--r-border);border-left:3px solid var(--delivery-state);border-radius:10px;box-shadow:none}
.mc-head{min-height:37px;grid-template-columns:minmax(0,1fr) auto auto auto;gap:.28rem;padding:.32rem .42rem;background:linear-gradient(90deg,var(--delivery-state-bg),var(--ui-color-surface) 68%)}
.mc-head-main{gap:.22rem}.mc-date{font-size:.75rem}.mc-head-product{font-size:.75rem}.mc-head-qty{font-size:.75rem}.mc-sep{font-size:.75rem}
.mc-state-icon{width:23px;height:23px;background: var(--ui-color-surface);display:inline-flex;align-items:center;justify-content:center}.mc-billed,.mc-status-pill{font-size:.75rem}
.mc-body{gap:.3rem;padding:.36rem .42rem}.mc-info-grid{grid-template-columns:minmax(0,1fr) auto;gap:.24rem .54rem;font-size:.75rem}.mc-associate{font-weight:790}.mc-net{font-size:.75rem;color:var(--r-green)}
.mc-footer{min-height:37px;gap:.3rem;padding:.27rem .3rem;border:1px solid var(--r-border);border-radius:8px;background:var(--r-soft)}.mc-footer-label{font-size:.75rem;color:var(--r-text-3)}
.mc-dist-bar-bg{height:6px;min-width:48px;max-width:116px}.mc-dist-text{font-size:.75rem}.mc-actions{gap:.2rem;flex-wrap:nowrap}
.btn-approve,.btn-reject,.btn-edit,.btn-distribute,.btn-delete-approved,.delivery-note-trigger{display:inline-flex;align-items:center;justify-content:center;min-height:30px;gap:.2rem;padding:.25rem .38rem;border:1px solid var(--r-border);border-radius:8px;background: var(--ui-color-surface);font-size:.75rem;font-weight:760;line-height:1}
.btn-approve{border-color:rgba(22,138,77,.14);background:var(--r-green-soft);color:var(--r-green)}.btn-reject,.btn-delete-approved{border-color:rgba(207,63,63,.12);background:var(--r-red-soft);color:var(--r-red)}
.btn-edit{border-color:rgba(37,99,235,.12);background:var(--r-blue-soft);color:var(--r-blue)}.btn-distribute{border-color:rgba(124,58,237,.13);background:var(--r-violet-soft);color:var(--r-violet)}
.delivery-note-trigger{background: var(--ui-color-surface);color:var(--r-slate)}.mc-actions svg,.delivery-note-trigger svg{width:13px;height:13px}

/* paginação */
.delivery-pagination{min-height:47px;gap:.4rem;padding:.42rem .54rem;border-top:1px solid var(--r-border);background:linear-gradient(180deg,var(--ui-color-surface),var(--r-soft))}
.delivery-pagination-info{font-size:.75rem;color:var(--r-text-3)}.delivery-pagination-actions{gap:.24rem}.delivery-page-size,.delivery-page-btn{min-height:33px;padding:.3rem .42rem;border:1px solid var(--r-border);border-radius:8px;background: var(--ui-color-surface);color:var(--r-text-2);font-size:.75rem}
.delivery-page-btn{display:inline-flex;align-items:center;justify-content:center;gap:.2rem;font-weight:760}

/* modais */
.modal-overlay{z-index:100000;background:var(--ui-color-backdrop,var(--ui-color-overlay));backdrop-filter:blur(8px)}.modal-box{max-height:90dvh;border:1px solid var(--r-border);border-radius:22px 22px 0 0;background:var(--ui-color-surface);box-shadow:var(--ui-shadow-lg)}
.modal-header{min-height:54px;padding:.68rem .8rem;border-bottom:1px solid var(--r-border);background:var(--ui-color-surface)}
.modal-title{font-size:.78rem;font-weight:700}.modal-close{width:33px;height:33px;border:1px solid var(--r-border);border-radius:9px;background: var(--ui-color-surface);display:inline-flex;align-items:center;justify-content:center}
.modal-search-wrap{padding:.44rem .56rem}.modal-search{min-height:39px;padding:.42rem .52rem;border:1px solid var(--r-border-2);border-radius:9px;font-size:.75rem}.modal-search:focus{border-color:var(--r-blue);box-shadow:0 0 0 3px rgba(37,99,235,.06)}
.modal-item{min-height:54px;gap:.44rem;padding:.44rem .58rem}.modal-item:hover,.modal-item.highlighted{background:linear-gradient(90deg,var(--r-blue-soft),var(--ui-color-surface) 74%)}
.mi-avatar{width:33px;height:33px;display:inline-flex;align-items:center;justify-content:center;background:var(--r-blue-soft);color:var(--r-blue);font-size:.75rem}.mi-avatar.product{background:var(--r-violet-soft);color:var(--r-violet)}.mi-avatar.project{background:var(--r-amber-soft);color:var(--r-amber)}
.mi-name{font-size:.75rem;font-weight:780}.mi-sub{font-size:.75rem}.mi-badge{font-size:.75rem}.mi-limit-summary{font-size:.75rem;gap:.16rem .44rem;margin-top:.2rem}.mi-limit-track{height:6px;margin-top:.24rem}
.mi-quota-edit{width:31px;min-height:31px;border-radius:8px;display:inline-flex;align-items:center;justify-content:center;color:var(--r-violet)}
.product-modal-actions{gap:.28rem;padding:.38rem .54rem;background:var(--r-soft)}.product-modal-actions .btn-small,.quota-footer .btn-small{min-height:33px;border-radius:8px;font-size:.75rem}
.product-modal-actions .btn-small.primary,.quota-footer .btn-small.primary{border-color:rgba(124,58,237,.14);background:var(--r-violet-soft);color:var(--r-violet)}.quota-footer .btn-small.danger{border-color:rgba(207,63,63,.14);background:var(--r-red-soft);color:var(--r-red)}
.quota-modal-box{width:min(640px,calc(100vw - 1rem))}.quota-body{gap:.52rem;padding:.58rem}.quota-picker-list{gap:.25rem}.quota-picker-item{min-height:52px;padding:.48rem .52rem;border-radius:8px}
.quota-summary-grid{gap:.28rem}.quota-metric{padding:.42rem;border:1px solid var(--r-border);border-radius:8px;background:var(--r-soft)}.quota-metric span{font-size:.75rem}.quota-metric strong{font-size:.75rem}.quota-progress{height:7px}.quota-edit-grid{gap:.45rem}.quota-slider{accent-color:var(--r-violet)}.quota-footer{padding:.46rem .56rem}

/* distribuição e toast */
.dist-summary-overlay{background:rgba(15,23,42,.44);backdrop-filter:blur(2px)}.dist-summary-box{border:1px solid var(--r-border);border-radius:15px}.dist-summary-head{padding:.58rem .64rem;background:linear-gradient(180deg,var(--r-soft),var(--ui-color-surface))}.dist-summary-title{font-size:.78rem}.dist-summary-sub{font-size:.75rem}.dist-summary-body{gap:.28rem;padding:.5rem .58rem .6rem}.dist-summary-row{padding:.42rem .46rem;border-radius:8px;font-size:.75rem}
#toast-root{bottom:calc(1rem + env(safe-area-inset-bottom));width:min(420px,calc(100vw - 1.2rem))}.toast{width:fit-content;max-width:100%;padding:.48rem .68rem;border-radius:10px;font-size:.75rem;box-shadow:var(--r-shadow-md)}.toast.success{background:#166534}.toast.error{background:#991b1b}.toast.info{background:#334155}
.scroll-top-btn{display:none;right:.7rem;bottom:calc(4.8rem + env(safe-area-inset-bottom));width:40px;height:40px;border-radius:12px;color:var(--r-blue)}


.history-filter .hf-more{
    display:none;
    width:33px;
    min-width:33px;
    min-height:33px;
    padding:0;
    border:1px solid var(--r-border);
    border-radius:8px;
    background: var(--ui-color-surface);
    color:var(--r-violet);
    cursor:pointer;
    align-items:center;
    justify-content:center;
}
.history-filter .hf-more svg{width:14px;height:14px}
.history-filter .hf-more[aria-expanded="true"]{
    border-color:rgba(124,58,237,.16);
    background:var(--r-violet-soft);
}

/* tablet/mobile */
@media(max-width:1019px){.reg-page{grid-template-columns:1fr}.entry-card{position:static}.history-card{min-height:0}.history-filter{grid-template-columns:minmax(200px,1fr) 132px minmax(130px,.7fr) minmax(130px,.7fr) 118px auto 118px auto;overflow-x:auto;scrollbar-width:thin}.history-filter>*{min-width:108px}.history-filter #filter-history-search{min-width:210px}.history-filter .hf-clear,.history-filter>span{min-width:auto}.scroll-top-btn{display:inline-flex;align-items:center;justify-content:center}}
@media(max-width:720px){
.reg-page{gap:.56rem;padding-bottom:.7rem}.reg-page .card{border-radius:13px}.project-bar{min-height:57px;padding:.45rem .5rem}.project-bar-icon{width:34px;height:34px}.project-bar-title{font-size:.76rem}.project-bar-sub{font-size:.75rem}
.reg-page .card-header{min-height:41px;padding:.46rem .54rem}.reg-page .card-body{padding:.48rem}.entry-card .card-body{gap:.34rem!important}
.selector-row{min-height:48px;padding:.38rem .44rem;gap:.38rem}.sel-icon{width:28px;height:28px}.sel-label{font-size:.75rem}.sel-value,.sel-date-display{font-size:.75rem}.sel-meta{font-size:.75rem}
.form-grid{grid-template-columns:minmax(0,1fr) minmax(108px,.7fr);gap:.38rem}.field-input,.q-pill{min-height:37px}.btn-submit{min-height:41px;margin-top:.44rem;font-size:.75rem}
.history-filter{grid-template-columns:minmax(0,1fr) 104px 32px 32px;gap:.26rem;overflow:visible;padding:.38rem .46rem}.history-filter>*{min-width:0}.history-filter #filter-history-search{min-width:0;grid-column:1}.history-filter #filter-status{grid-column:2}.history-filter #filter-associate,.history-filter #filter-product,.history-filter #filter-date-from,.history-filter #filter-date-to,.history-filter>span{display:none}.history-filter .hf-more{display:inline-flex;grid-column:3}.history-filter .hf-clear{grid-column:4;width:32px;min-width:32px;padding:0;font-size:0;border:1px solid var(--r-border);background: var(--ui-color-surface)}.history-filter .hf-clear::before{content:"×";font-size:.95rem;line-height:1}.history-filter.show-advanced #filter-associate,.history-filter.show-advanced #filter-product,.history-filter.show-advanced #filter-date-from,.history-filter.show-advanced #filter-date-to{display:block}.history-filter.show-advanced #filter-associate{grid-column:1/3}.history-filter.show-advanced #filter-product{grid-column:3/5}.history-filter.show-advanced #filter-date-from{grid-column:1/3}.history-filter.show-advanced #filter-date-to{grid-column:3/5}
#session-list{padding:.34rem;gap:.3rem}.mobile-card{border-radius:9px}.mc-head{min-height:34px;padding:.27rem .35rem}.mc-date{font-size:.75rem}.mc-head-product{font-size:.75rem}.mc-head-qty{font-size:.75rem}.mc-state-icon{width:21px;height:21px}.mc-body{padding:.3rem .35rem}.mc-info-grid{font-size:.75rem}.mc-footer{min-height:35px;padding:.23rem .25rem}.mc-footer-label{display:none}.mc-dist-bar-bg{max-width:none}.mc-actions{gap:.15rem}
.mc-actions .btn-approve,.mc-actions .btn-reject,.mc-actions .btn-edit,.mc-actions .btn-distribute,.mc-actions .btn-delete-approved,.mc-actions .delivery-note-trigger{width:31px;min-width:31px;height:31px;min-height:31px;padding:0;font-size:0}.mc-action-label{display:none}.mc-actions svg,.delivery-note-trigger svg{width:13px;height:13px}
.delivery-pagination{padding:.36rem .42rem}.delivery-pagination-info{font-size:.75rem}.delivery-page-size{max-width:106px}.delivery-page-btn{width:33px;min-width:33px;padding:0;font-size:0}.delivery-page-label{display:none}.delivery-page-btn svg{width:13px;height:13px}
.modal-overlay{align-items:flex-end;padding:0}.modal-box,.quota-modal-box{width:100%;max-width:none;max-height:88dvh;border-right:0;border-bottom:0;border-left:0;border-radius:16px 16px 0 0}.modal-header{min-height:49px;padding:.46rem .54rem}.modal-search-wrap{padding:.36rem .46rem}.modal-item{min-height:50px;padding:.38rem .48rem}.mi-avatar{width:30px;height:30px}.mi-name{font-size:.75rem}.mi-sub{font-size:.75rem}.mi-limit-summary{font-size:.75rem}
.product-modal-actions{grid-template-columns:38px minmax(0,1fr);padding:.34rem .46rem}.product-modal-actions .btn-small{min-height:35px}#refresh-products-btn{width:38px;padding:0;font-size:0}#refresh-products-btn svg{width:14px;height:14px}#add-product-limit-btn{font-size:.75rem}
.quota-summary-grid{grid-template-columns:repeat(2,minmax(0,1fr))}.quota-footer{padding-bottom:calc(.48rem + env(safe-area-inset-bottom))}
.dist-summary-overlay{align-items:flex-end;padding:0}.dist-summary-box{width:100%;max-height:72dvh;border-right:0;border-bottom:0;border-left:0;border-radius:16px 16px 0 0}
#toast-root{bottom:calc(5rem + env(safe-area-inset-bottom))}
}
@media(max-width:390px){.form-grid{grid-template-columns:minmax(0,1fr) 102px}.history-filter{grid-template-columns:minmax(0,1fr) 94px 31px 31px}.mc-billed{display:none}.mc-head-product{max-width:34vw}.mc-dist-text{min-width:27px;text-align:right}}
@media(max-width:340px){.form-grid{grid-template-columns:1fr}.form-grid>div:nth-child(3){grid-column:auto}.mc-head-qty{display:none}}
@media(prefers-reduced-motion:reduce){.reg-page *,.modal-overlay *{animation-duration:.01ms!important;animation-iteration-count:1!important;transition-duration:.01ms!important;scroll-behavior:auto!important}}
</style>


<style id="register-desktop-system-ui">
/* =====================================================================
   REGISTER — padronização desktop/mobile
   Desktop: superfície operacional contínua, sem aparência de cards.
   Mobile: cards confortáveis, com áreas de toque maiores.
   ===================================================================== */

.reg-page {
    --rx-green: var(--ui-color-primary);
    --rx-green-soft: var(--ui-color-primary-soft);
    --rx-blue: var(--ui-color-info);
    --rx-blue-soft: var(--ui-color-info-soft);
    --rx-violet: var(--ui-color-primary);
    --rx-violet-soft: var(--ui-color-primary-soft);
    --rx-amber: var(--ui-color-warning);
    --rx-amber-soft: var(--ui-color-warning-soft);
    --rx-red: var(--ui-color-danger);
    --rx-red-soft: var(--ui-color-danger-soft);
    --rx-slate:#64748b;
    --rx-slate-soft:var(--ui-color-neutral-soft);
    --rx-border: var(--ui-color-border);
    --rx-border-2: var(--ui-color-border-strong);
    --rx-text: var(--ui-color-text);
    --rx-text-2: var(--ui-color-text-secondary);
    --rx-text-3:var(--color-text-muted,#809087);
    --rx-soft: var(--ui-color-surface-soft);
    --rx-surface: var(--ui-color-surface);
}

/* ícones sempre centralizados */
.reg-page .project-bar-icon,
.reg-page .sel-icon,
.reg-page .sel-chevron,
.reg-page .reg-integrity-toggle,
.reg-page .mc-state-icon,
.reg-page .mc-actions button,
.reg-page .delivery-note-trigger,
.reg-page .delivery-page-btn,
.modal-overlay .modal-close,
.modal-overlay .mi-quota-edit,
.scroll-top-btn {
    display:inline-flex;
    align-items:center;
    justify-content:center;
    line-height:0;
}
.reg-page svg,
.modal-overlay svg,
.scroll-top-btn svg {
    display:block;
    flex:0 0 auto;
    margin:0;
    vertical-align:middle;
}

/* ---------------------------------------------------------------------
   DESKTOP / TABLET — sem cards
   --------------------------------------------------------------------- */
@media (min-width: 768px) {
    .reg-page {
        display:grid;
        width: 100%;
        max-width:var(--app-workspace-max,1760px);
        grid-template-columns:minmax(0,1fr);
        gap:0;
        margin:0 auto;
        padding:0 0 1rem;
        overflow:hidden;
        border:1px solid var(--rx-border);
        border-radius:15px;
        background: var(--ui-color-surface);
        box-shadow:0 4px 14px rgba(15,35,24,.04);
    }

    /* Os wrappers permanecem por compatibilidade, mas deixam de parecer cards. */
    .reg-page .card,
    .reg-page .entry-card,
    .reg-page .history-card {
        width:100%;
        min-width:0;
        margin:0;
        overflow:visible;
        border:0;
        border-radius:0;
        background:transparent;
        box-shadow:none;
    }

    .reg-page .entry-card {
        position:static !important;
        top:auto !important;
        border-bottom:1px solid var(--rx-border);
    }

    .reg-page .history-card {
        min-height:0 !important;
    }

    /* Projeto = toolbar de contexto, não card. */
    .project-bar {
        min-height:58px;
        gap:.56rem;
        padding:.52rem .72rem;
        border:0;
        border-bottom:1px solid var(--rx-border);
        border-radius:0;
        background:
            radial-gradient(circle at 100% 0,rgba(37,99,235,.07),transparent 18rem),
            linear-gradient(180deg,var(--rx-soft),var(--ui-color-surface));
        box-shadow:none;
    }
    .project-bar-icon {
        width:34px;
        height:34px;
        border-radius:9px;
        background:var(--rx-blue-soft);
        color:var(--rx-blue);
    }
    .project-bar-title {font-size:.82rem;font-weight:700;color:var(--rx-text)}
    .project-bar-sub {font-size:.75rem;color:var(--rx-text-3)}
    .project-bar-btn {
        min-height:34px;
        padding:.34rem .52rem;
        border:1px solid var(--rx-border-2);
        border-radius:8px;
        background: var(--ui-color-surface);
        color:var(--rx-blue);
        font-size:.75rem;
        font-weight:780;
    }
    #pb-badge {
        min-height:23px !important;
        padding:.12rem .36rem !important;
        border:1px solid rgba(22,138,77,.13) !important;
        background:var(--rx-green-soft) !important;
        color:var(--rx-green) !important;
        font-size:.75rem !important;
    }

    /* Cabeçalho de seção simples. */
    .reg-page .card-header {
        display:flex;
        min-height:38px;
        align-items:center;
        padding:.42rem .72rem;
        border:0;
        border-bottom:1px solid var(--rx-border);
        border-radius:0;
        background: var(--ui-color-surface);
        color:var(--rx-text-2);
        font-size:.75rem;
        font-weight:700;
        letter-spacing:.025em;
        text-transform:uppercase;
    }

    /* Formulário de entrada em fluxo horizontal. */
    .entry-card .card-body {
        display:grid !important;
        grid-template-columns:minmax(190px,1fr) minmax(165px,.72fr) minmax(230px,1.18fr);
        gap:0;
        padding:0 !important;
        background: var(--ui-color-surface);
    }

    .selector-row {
        min-height:62px;
        gap:.48rem;
        padding:.52rem .64rem;
        border:0;
        border-right:1px solid var(--rx-border);
        border-radius:0;
        background: var(--ui-color-surface);
        box-shadow:none;
    }
    .selector-row:nth-of-type(3) {border-right:0}
    .selector-row:hover,
    .selector-row.selected {
        border-color:var(--rx-border);
        background:linear-gradient(180deg,var(--rx-blue-soft),var(--ui-color-surface));
    }
    .selector-row:focus-visible {
        outline:2px solid rgba(37,99,235,.22);
        outline-offset:-2px;
    }
    .sel-icon {
        width:31px;
        height:31px;
        border-radius:8px;
    }
    .sel-label {font-size:.75rem;font-weight:760;letter-spacing:.025em}
    .sel-value,.sel-date-display {font-size:.76rem;font-weight:790}
    .sel-meta {font-size:.75rem;line-height:1.3}

    #entry-fields {
        grid-column:1/-1;
        min-width:0;
        padding:.56rem .64rem .64rem;
        border-top:1px solid var(--rx-border);
        background:var(--rx-soft);
    }
    #entry-fields .form-divider {display:none}
    #entry-fields .form-grid {
        display:grid;
        grid-template-columns:minmax(150px,.75fr) minmax(180px,.9fr) minmax(260px,1.5fr);
        gap:.48rem;
        align-items:end;
    }
    #entry-fields .form-grid>div:nth-child(3) {grid-column:auto}
    .field-label {
        margin-bottom:.2rem;
        font-size:.75rem;
        font-weight:760;
        letter-spacing:.02em;
        text-transform:none;
    }
    .field-input {
        min-height:39px;
        padding:.42rem .52rem;
        border:1px solid var(--rx-border-2);
        border-radius:8px;
        background: var(--ui-color-surface);
        font-size:.76rem;
    }
    .field-input:focus {
        border-color:var(--rx-blue);
        box-shadow:0 0 0 3px rgba(37,99,235,.06);
    }
    .quality-pills {gap:.28rem}
    .q-pill {
        min-height:39px;
        padding:.34rem .25rem;
        border-radius:8px;
        background: var(--ui-color-surface);
        font-size:.75rem;
    }
    .btn-submit {
        width:auto;
        min-width:170px;
        min-height:40px;
        margin:.48rem 0 0 auto;
        padding:.46rem .78rem;
        border:1px solid rgba(22,138,77,.18);
        border-radius:8px;
        background:var(--rx-green-soft);
        box-shadow:none;
        color:var(--rx-green);
        font-size:.75rem;
        font-weight:700;
    }
    .btn-submit:hover:not(:disabled) {
        background:color-mix(in srgb,var(--rx-green-soft) 80%,var(--ui-color-surface));
        color:var(--rx-green);
    }

    /* Histórico = seção contínua. */
    .history-card>.card-header {
        min-height:44px;
        padding:.48rem .7rem !important;
        background:linear-gradient(180deg,var(--rx-soft),var(--ui-color-surface));
        color:var(--rx-text);
        font-size:.75rem;
        letter-spacing:0;
        text-transform:none;
    }
    #session-count {
        min-height:22px;
        padding:.1rem .34rem;
        border-radius:999px;
        background:var(--rx-blue-soft);
        color:var(--rx-blue) !important;
        font-size:.75rem !important;
    }

    /* Integridade só ocupa espaço quando o backend a exibe. */
    .reg-integrity {
        border:0;
        border-bottom:1px solid var(--rx-border);
        background:linear-gradient(90deg,var(--rx-amber-soft),var(--ui-color-surface) 48%);
    }
    .reg-integrity-head {min-height:44px;padding:.38rem .68rem}
    .reg-integrity-counts {font-size:.75rem}
    .reg-integrity-toggle {width:30px;height:30px;border-radius:8px}
    .reg-integrity-list {padding:0 .68rem .56rem;gap:0}
    .reg-integrity-item {
        padding:.48rem .04rem;
        border:0;
        border-top:1px solid var(--rx-border);
        border-radius:0;
        background:transparent;
    }
    .reg-integrity-item:first-child {border-top:0}

    /* Filtros = toolbar contínua. */
    .history-filter {
        display:grid;
        grid-template-columns:minmax(220px,1.4fr) 130px minmax(150px,.8fr) minmax(150px,.8fr) 120px auto 120px auto;
        gap:.32rem;
        align-items:center;
        padding:.48rem .64rem;
        overflow:visible;
        border:0;
        border-bottom:1px solid var(--rx-border);
        background:var(--rx-soft);
    }
    .history-filter>label {display:none}
    .history-filter input,
    .history-filter select,
    .history-filter input[type=date],
    .history-filter input[type=search] {
        width:100%;
        min-width:0;
        max-width:none;
        min-height:36px;
        padding:.36rem .46rem;
        border:1px solid var(--rx-border-2);
        border-radius:8px;
        background: var(--ui-color-surface);
        font-size:.75rem;
    }
    .history-filter input:focus,
    .history-filter select:focus {
        border-color:var(--rx-blue);
        box-shadow:0 0 0 3px rgba(37,99,235,.055);
    }
    .history-filter>span {font-size:.75rem!important;color:var(--rx-text-3)!important;text-align:center}
    .history-filter .hf-clear {
        min-height:34px;
        padding:.3rem .42rem;
        border:1px solid var(--rx-border);
        border-radius:8px;
        background: var(--ui-color-surface);
        color:var(--rx-slate);
        font-size:.75rem;
        font-weight:740;
    }

    /* Lista: sem grid de cards e sem caixas individuais. */
    #session-list {
        display:block;
        min-height:0;
        padding:0;
        background: var(--ui-color-surface);
    }
    .session-section-header {
        margin:0;
        padding:.42rem .68rem;
        border:0;
        border-bottom:1px solid var(--rx-border);
        background:var(--rx-soft);
        color:var(--rx-text-2);
        font-size:.75rem;
        letter-spacing:.035em;
    }
    .session-collapsible {
        margin:0;
        border:0;
        border-bottom:1px solid var(--rx-border);
        border-radius:0;
        background: var(--ui-color-surface);
    }
    .session-collapsible>summary {
        min-height:39px;
        padding:.4rem .68rem;
        border:0;
        background:var(--rx-soft);
        font-size:.75rem;
    }
    .session-collapsible-list {display:block;padding:0}
    .session-empty {padding:1.25rem .8rem;font-size:.76rem}

    /*
       O mesmo markup dos cards é reaproveitado por segurança, mas no desktop
       ele vira uma linha operacional contínua. Cards visuais só no mobile.
    */
    #session-list .mobile-card {
        display:grid;
        grid-template-columns:minmax(300px,1.05fr) minmax(0,1.95fr);
        min-width:0;
        margin:0;
        overflow:visible;
        border:0;
        border-bottom:1px solid var(--rx-border);
        border-left:0;
        border-radius:0;
        background: var(--ui-color-surface);
        box-shadow:none;
    }
    #session-list>.mobile-card:last-child,
    .session-collapsible-list>.mobile-card:last-child {border-bottom:0}
    #session-list .mobile-card:hover {background:color-mix(in srgb,var(--rx-blue-soft) 24%,var(--ui-color-surface))}

    .mc-head {
        display:grid;
        min-width:0;
        grid-template-columns:minmax(0,1fr) auto auto auto;
        gap:.3rem;
        align-items:center;
        padding:.52rem .64rem;
        border:0;
        border-right:1px solid var(--rx-border);
        border-radius:0;
        background:transparent;
    }
    .mc-head-main {
        display:grid;
        min-width:0;
        grid-template-columns:72px minmax(0,1fr) auto;
        gap:.38rem;
        align-items:center;
        overflow:hidden;
    }
    .mc-head-main .mc-sep {display:none}
    .mc-date {font-size:.75rem;font-weight:760;color:var(--rx-text-3)}
    .mc-head-product {font-size:.75rem;font-weight:700}
    .mc-head-qty {font-size:.75rem;font-weight:780}
    .mc-state-icon {width:26px;height:26px;border-radius:8px}
    .mc-billed,.mc-status-pill {font-size:.75rem}

    .mc-body {
        display:grid;
        min-width:0;
        grid-template-columns:minmax(150px,.78fr) minmax(150px,.9fr) minmax(265px,1.35fr);
        gap:.55rem;
        align-items:center;
        padding:.44rem .62rem;
        border-radius:0;
        background:transparent;
    }
    .mc-info-grid {
        display:grid;
        min-width:0;
        grid-template-columns:minmax(0,1fr);
        gap:.1rem;
        font-size:.75rem;
    }
    .mc-associate {font-size:.75rem;font-weight:790}
    .mc-net {font-size:.75rem;color:var(--rx-green)}
    .mc-body>div[style*="display:grid"] {
        min-width:0;
        padding:.18rem 0 !important;
        font-size:.75rem !important;
    }

    .mc-footer {
        display:flex;
        min-width:0;
        min-height:36px;
        align-items:center;
        gap:.34rem;
        padding:0;
        border:0;
        border-radius:0;
        background:transparent;
    }
    .mc-footer-label {display:none}
    .mc-dist-indicator {min-width:92px;max-width:160px}
    .mc-dist-bar-bg {width:auto;min-width:52px;max-width:none;flex:1;height:6px}
    .mc-dist-text {font-size:.75rem}
    .mc-actions {
        display:flex;
        gap:.22rem;
        margin-left:auto;
        flex-wrap:nowrap;
        justify-content:flex-end;
    }
    .mc-actions .btn-approve,
    .mc-actions .btn-reject,
    .mc-actions .btn-edit,
    .mc-actions .btn-distribute,
    .mc-actions .btn-delete-approved,
    .mc-actions .delivery-note-trigger {
        min-height:31px;
        padding:.28rem .38rem;
        border:1px solid var(--rx-border);
        border-radius:8px;
        background: var(--ui-color-surface);
        font-size:.75rem;
        font-weight:760;
    }
    .mc-actions .btn-approve {color:var(--rx-green);background:var(--rx-green-soft);border-color:rgba(22,138,77,.13)}
    .mc-actions .btn-reject,
    .mc-actions .btn-delete-approved {color:var(--rx-red);background: var(--ui-color-surface);border-color:rgba(207,63,63,.13)}
    .mc-actions .btn-edit {color:var(--rx-blue)}
    .mc-actions .btn-distribute {color:var(--rx-violet);background:var(--rx-violet-soft);border-color:rgba(124,58,237,.14)}
    .mc-actions svg,.delivery-note-trigger svg {width:13px;height:13px}

    .delivery-pagination {
        min-height:46px;
        margin:0;
        padding:.44rem .64rem;
        border:0;
        border-top:1px solid var(--rx-border);
        background:var(--rx-soft);
    }

    /* No desktop, modais continuam caixas centralizadas; cards não se aplicam. */
    .modal-overlay {align-items:center;padding:1rem}
    .modal-box,.quota-modal-box {
        width:min(620px,calc(100vw - 2rem));
        max-width:620px;
        max-height:82dvh;
        border:1px solid var(--rx-border);
        border-radius:14px;
        box-shadow:0 22px 58px rgba(15,23,42,.18);
    }
}

/* Notebook/tablet: linha continua em duas faixas, ainda sem cards. */
@media (min-width:768px) and (max-width:1040px) {
    .entry-card .card-body {
        grid-template-columns:1fr 1fr;
    }
    .selector-row:nth-of-type(2) {border-right:0}
    .selector-row:nth-of-type(3) {
        grid-column:1/-1;
        border-top:1px solid var(--rx-border);
    }
    #entry-fields .form-grid {grid-template-columns:1fr 1fr}
    #entry-fields .form-grid>div:nth-child(3) {grid-column:1/-1}

    .history-filter {
        grid-template-columns:minmax(190px,1fr) 120px minmax(120px,.7fr) minmax(120px,.7fr) 110px auto 110px auto;
        overflow-x:auto;
        scrollbar-width:thin;
    }

    #session-list .mobile-card {
        grid-template-columns:1fr;
    }
    .mc-head {
        border-right:0;
        border-bottom:1px solid color-mix(in srgb,var(--rx-border) 78%,transparent);
        padding:.45rem .62rem;
    }
    .mc-body {
        grid-template-columns:minmax(150px,.8fr) minmax(150px,.9fr) minmax(250px,1.3fr);
        padding:.4rem .62rem .48rem;
    }
}

/* ---------------------------------------------------------------------
   MOBILE — cards de verdade, confortáveis e tocáveis
   --------------------------------------------------------------------- */
@media (max-width:767px) {
    .reg-page {
        display:grid;
        width:100%;
        gap:.58rem;
        padding:0 0 .8rem;
        border:0;
        background:transparent;
        box-shadow:none;
    }

    .reg-page .card {
        overflow:hidden;
        border:1px solid var(--rx-border);
        border-radius:13px;
        background: var(--ui-color-surface);
        box-shadow:0 3px 12px rgba(15,35,24,.04);
    }

    .project-bar {
        min-height:60px;
        padding:.5rem .56rem;
        border-bottom:1px solid var(--rx-border);
        background:
            radial-gradient(circle at 100% 0,rgba(37,99,235,.07),transparent 12rem),
            linear-gradient(180deg,var(--rx-blue-soft),var(--ui-color-surface));
    }
    .project-bar-icon {width:36px;height:36px}
    .project-bar-title {font-size:.79rem}
    .project-bar-sub {font-size:.75rem}

    .reg-page .card-header {min-height:43px;padding:.48rem .58rem}
    .reg-page .card-body {padding:.54rem}
    .entry-card .card-body {gap:.42rem!important}

    .selector-row {
        min-height:54px;
        gap:.46rem;
        padding:.46rem .52rem;
        border:1px solid var(--rx-border);
        border-radius:10px;
        background: var(--ui-color-surface);
    }
    .sel-icon {width:31px;height:31px}
    .sel-label {font-size:.75rem}
    .sel-value,.sel-date-display {font-size:.76rem}
    .sel-meta {font-size:.75rem}

    .form-grid {grid-template-columns:minmax(0,1fr) minmax(116px,.72fr);gap:.44rem}
    .form-grid>div:nth-child(3) {grid-column:1/-1}
    .field-input,.q-pill {min-height:41px}
    .field-input {font-size:.78rem}
    .q-pill {font-size:.75rem}
    .btn-submit {min-height:45px;font-size:.76rem}

    .history-filter {
        grid-template-columns:minmax(0,1fr) 106px 38px 38px;
        gap:.3rem;
        padding:.42rem .48rem;
    }
    .history-filter #filter-history-search {grid-column:1;min-width:0}
    .history-filter #filter-status {grid-column:2}
    .history-filter .hf-more {display:inline-flex;width:38px;min-width:38px;min-height:38px;grid-column:3}
    .history-filter .hf-clear {
        width:38px;
        min-width:38px;
        min-height:38px;
        grid-column:4;
        padding:0;
        border:1px solid var(--rx-border);
        background: var(--ui-color-surface);
        font-size:0;
    }
    .history-filter .hf-clear::before {content:"×";font-size:1rem;line-height:1}

    #session-list {display:grid;padding:.48rem;gap:.48rem}
    .session-section-header {padding:.32rem .08rem .08rem;border:0;background:transparent}
    .session-collapsible {border:1px solid var(--rx-border);border-radius:11px;background:var(--rx-soft)}
    .session-collapsible>summary {min-height:42px;padding:.48rem .58rem}
    .session-collapsible-list {display:grid;gap:.48rem;padding:0 .48rem .48rem}

    #session-list .mobile-card {
        display:block;
        overflow:hidden;
        border:1px solid var(--rx-border);
        border-left:3px solid var(--delivery-state);
        border-radius:11px;
        background: var(--ui-color-surface);
        box-shadow:none;
    }
    .mc-head {
        min-height:42px;
        padding:.36rem .46rem;
        background:linear-gradient(90deg,var(--delivery-state-bg),var(--ui-color-surface) 72%);
    }
    .mc-date {font-size:.75rem}
    .mc-head-product {font-size:.75rem}
    .mc-head-qty {font-size:.75rem}
    .mc-state-icon {width:24px;height:24px}
    .mc-body {gap:.38rem;padding:.45rem .48rem}
    .mc-info-grid {grid-template-columns:minmax(0,1fr) auto;font-size:.75rem}
    .mc-associate {font-size:.75rem}
    .mc-net {font-size:.75rem}
    .mc-footer {
        min-height:42px;
        gap:.34rem;
        padding:.3rem .34rem;
        border:1px solid var(--rx-border);
        border-radius:9px;
        background:var(--rx-soft);
    }
    .mc-footer-label {display:none}
    .mc-dist-indicator {min-width:0;flex:1}
    .mc-dist-bar-bg {max-width:none}
    .mc-dist-text {font-size:.75rem}
    .mc-actions {gap:.22rem;flex-wrap:nowrap}
    .mc-actions .btn-approve,
    .mc-actions .btn-reject,
    .mc-actions .btn-edit,
    .mc-actions .btn-distribute,
    .mc-actions .btn-delete-approved,
    .mc-actions .delivery-note-trigger {
        width:38px;
        min-width:38px;
        height:38px;
        min-height:38px;
        padding:0;
        border-radius:9px;
        font-size:0;
    }
    .mc-actions svg,.delivery-note-trigger svg {width:15px;height:15px}
    .mc-action-label {display:none}

    .delivery-pagination {padding:.42rem .48rem}
    .delivery-page-btn {width:38px;min-width:38px;min-height:38px;padding:0;font-size:0}
    .delivery-page-size {min-height:38px}

    .modal-overlay {align-items:flex-end;padding:0}
    .modal-box,.quota-modal-box {
        width:100%;
        max-width:none;
        max-height:90dvh;
        border-right:0;
        border-bottom:0;
        border-left:0;
        border-radius:16px 16px 0 0;
    }
}

@media (max-width:390px) {
    .form-grid {grid-template-columns:1fr}
    .form-grid>div:nth-child(3) {grid-column:auto}
    .history-filter {grid-template-columns:minmax(0,1fr) 96px 38px 38px}
    .mc-footer {flex-wrap:wrap}
    .mc-dist-indicator {flex:1 1 100%}
    .mc-actions {width:100%;justify-content:flex-end}
}

@media (prefers-reduced-motion:reduce) {
    .reg-page *,
    .reg-page *::before,
    .reg-page *::after {
        animation-duration:.01ms!important;
        animation-iteration-count:1!important;
        transition-duration:.01ms!important;
        scroll-behavior:auto!important;
    }
}

</style>

<style id="register-deliveries-refinement">
/* =====================================================================
   REGISTRO DE ENTREGAS — refinamento visual
   Mesma linguagem de project-deliveries, sem alterar regras de negócio.
   ===================================================================== */

.reg-page {
    --rr-green: var(--ui-color-primary);
    --rr-green-soft: var(--ui-color-primary-soft);
    --rr-blue: var(--ui-color-info);
    --rr-blue-soft: var(--ui-color-info-soft);
    --rr-sky: var(--ui-color-info);
    --rr-sky-soft: var(--ui-color-info-soft);
    --rr-violet: var(--ui-color-primary);
    --rr-violet-soft: var(--ui-color-primary-soft);
    --rr-amber: var(--ui-color-warning);
    --rr-amber-soft: var(--ui-color-warning-soft);
    --rr-red: var(--ui-color-danger);
    --rr-red-soft: var(--ui-color-danger-soft);
    --rr-slate: #64748b;
    --rr-slate-soft: var(--ui-color-neutral-soft);

    --rr-border: var(--ui-color-border);
    --rr-border-strong: var(--ui-color-border-strong);
    --rr-text: var(--ui-color-text);
    --rr-text-2: var(--ui-color-text-secondary);
    --rr-text-3: var(--color-text-muted, #809087);
    --rr-soft: var(--ui-color-surface-soft);
    --rr-surface: var(--ui-color-surface);

    width: 100%;
    max-width: none;
    min-width: 0;
    margin: 0;
    padding: 0 0 1rem;
    overflow: visible;
    border: 0;
    background: transparent;
    box-shadow: none;
}

/* ---------- Cards principais ---------- */

.reg-page .entry-card,
.reg-page .history-card {
    min-width: 0;
    overflow: hidden;
    border: 1px solid var(--rr-border);
    border-radius: 15px;
    background: var(--ui-color-surface);
    box-shadow: 0 4px 14px rgba(15, 35, 24, .04);
}

.reg-page .entry-card {
    align-self: start;
}

.reg-page .history-card {
    min-height: 0 !important;
}

/* Desktop: registro fixo à esquerda, histórico livre à direita. */
@media (min-width: 1024px) {
    .reg-page {
        display: grid;
        grid-template-columns: minmax(330px, 390px) minmax(0, 1fr);
        gap: .82rem;
        align-items: start;
    }

    .reg-page .entry-card {
        position: sticky !important;
        top: var(--app-sticky-top, 92px) !important;
        z-index: 14;
    }
}

/* Tablet/mobile: fluxo único. */
@media (max-width: 1023px) {
    .reg-page {
        display: grid;
        grid-template-columns: minmax(0, 1fr);
        gap: .66rem;
    }

    .reg-page .entry-card {
        position: static !important;
        top: auto !important;
    }
}

/* ---------- Cabeçalho do projeto ---------- */

.reg-page .project-bar {
    min-height: 64px;
    gap: .55rem;
    padding: .58rem .64rem;
    border: 0;
    border-bottom: 1px solid var(--rr-border);
    border-radius: 0;
    background:
        radial-gradient(circle at 100% 0, rgba(37,99,235,.075), transparent 15rem),
        linear-gradient(180deg, var(--rr-soft), var(--ui-color-surface));
}

.reg-page .project-bar-icon {
    width: 38px;
    height: 38px;
    border-radius: 10px;
    background: var(--rr-blue-soft);
    color: var(--rr-blue);
}

.reg-page .project-bar-title {
    color: var(--rr-text);
    font-size: .85rem;
    font-weight:700;
    letter-spacing: -.015em;
}

.reg-page .project-bar-sub {
    margin-top: .03rem;
    color: var(--rr-text-3);
    font-size:.75rem;
    line-height: 1.3;
}

.reg-page .project-bar-btn {
    min-height: 35px;
    padding: .36rem .52rem;
    border: 1px solid rgba(37,99,235,.18);
    border-radius: 9px;
    background: var(--rr-blue-soft);
    color: var(--rr-blue);
    font-size:.75rem;
    font-weight:700;
}

.reg-page #pb-badge {
    min-height: 24px !important;
    display: inline-flex;
    align-items: center;
    padding: .12rem .38rem !important;
    border: 1px solid rgba(22,138,77,.14) !important;
    background: var(--rr-green-soft) !important;
    color: var(--rr-green) !important;
    font-size:.75rem !important;
    font-weight:700 !important;
}

/* ---------- Títulos ---------- */

.reg-page .card-header {
    min-height: 48px;
    padding: .52rem .62rem;
    border: 0;
    border-bottom: 1px solid var(--rr-border);
    background: var(--ui-color-surface);
    color: var(--rr-text);
    font-size:.75rem;
    font-weight:700;
    letter-spacing: 0;
    text-transform: none;
}

.reg-entry-title,
.reg-history-head,
.reg-history-title {
    display: flex !important;
    align-items: center;
}

.reg-entry-title {
    gap: .4rem;
}

.reg-history-head {
    justify-content: space-between !important;
    gap: .55rem;
}

.reg-history-title {
    min-width: 0;
    gap: .42rem;
}

.reg-history-title #session-list-title {
    min-width: 0;
    overflow: hidden;
    text-overflow: ellipsis;
    white-space: nowrap;
}

.reg-section-icon {
    display: inline-flex;
    width: 31px;
    height: 31px;
    flex: 0 0 31px;
    align-items: center;
    justify-content: center;
    border-radius: 9px;
}

.reg-section-icon-amber {
    background: var(--rr-amber-soft);
    color: var(--rr-amber);
}

.reg-section-icon-violet {
    background: var(--rr-violet-soft);
    color: var(--rr-violet);
}

#session-count {
    display: inline-flex;
    min-height: 24px;
    align-items: center;
    padding: .12rem .38rem;
    border-radius: 999px;
    background: var(--rr-blue-soft);
    color: var(--rr-blue) !important;
    font-size:.75rem !important;
    font-weight:700 !important;
    text-transform: none;
    letter-spacing: 0;
    white-space: nowrap;
}

/* ---------- Seletores ---------- */

.entry-card .card-body {
    display: grid !important;
    gap: .38rem !important;
    padding: .54rem !important;
    background: var(--ui-color-surface);
}

.selector-row {
    --sel-tone: var(--rr-blue);
    --sel-soft: var(--ui-color-surface-soft);

    position: relative;
    min-height: 56px;
    gap: .46rem;
    padding: .46rem .5rem;
    border: 1px solid var(--rr-border);
    border-radius: 10px;
    background: var(--ui-color-surface);
    box-shadow: none;
    transition:
        border-color .15s ease,
        background .15s ease,
        transform .15s ease;
}

#sel-date {
    --sel-tone: var(--rr-amber);
    --sel-soft: var(--ui-color-surface-soft);
}

#sel-product {
    --sel-tone: var(--rr-violet);
    --sel-soft: var(--ui-color-surface-soft);
}

.selector-row:hover:not(.disabled),
.selector-row:focus-visible:not(.disabled) {
    border-color: color-mix(in srgb, var(--sel-tone) 25%, var(--rr-border));
    background: linear-gradient(90deg, var(--sel-soft), var(--ui-color-surface) 78%);
    outline: none;
}

.selector-row.selected {
    border-color: color-mix(in srgb, var(--sel-tone) 22%, var(--rr-border));
    background: linear-gradient(90deg, var(--sel-soft), var(--ui-color-surface) 72%);
}

.selector-row.disabled {
    opacity: .52;
    background: var(--rr-soft);
}

.sel-icon {
    width: 32px;
    height: 32px;
    border-radius: 9px;
    background: var(--sel-soft);
    color: var(--sel-tone);
}

.selector-row.selected .sel-icon {
    background: var(--sel-soft);
    color: var(--sel-tone);
}

.sel-label {
    color: var(--rr-text-3);
    font-size:.75rem;
    font-weight: 760;
    letter-spacing: .025em;
}

.sel-value,
.sel-date-display {
    margin-top: .02rem;
    color: var(--rr-text);
    font-size: .77rem;
    font-weight:700;
}

.sel-meta {
    color: var(--rr-text-3);
    font-size:.75rem;
    line-height: 1.3;
}

.sel-chevron {
    color: color-mix(in srgb, var(--sel-tone) 65%, var(--rr-text-3));
}

/* ---------- Campos da entrega ---------- */

#entry-fields {
    min-width: 0;
    margin-top: .04rem;
    padding: .54rem;
    border: 1px solid var(--rr-border);
    border-radius: 11px;
    background:
        radial-gradient(circle at 100% 0, rgba(22,138,77,.055), transparent 12rem),
        var(--rr-soft);
}

#entry-fields .form-divider {
    display: none;
}

#entry-fields .form-grid {
    display: grid;
    grid-template-columns: minmax(0, 1fr) minmax(118px, .72fr);
    gap: .42rem;
    align-items: start;
}

#entry-fields .reg-notes-control {
    grid-column: 1 / -1;
}

.field-label {
    margin-bottom: .2rem;
    color: var(--rr-text-3);
    font-size:.75rem;
    font-weight: 760;
    letter-spacing: .02em;
    text-transform: none;
}

.field-input {
    min-height: 41px;
    padding: .43rem .52rem;
    border: 1px solid var(--rr-border-strong);
    border-radius: 9px;
    background: var(--ui-color-surface);
    color: var(--rr-text);
    font-size: .77rem;
}

.field-input:focus {
    border-color: var(--rr-blue);
    box-shadow: 0 0 0 3px rgba(37,99,235,.06);
}

.quality-pills {
    gap: .28rem;
}

.q-pill {
    min-height: 41px;
    padding: .34rem .25rem;
    border: 1px solid var(--rr-border-strong);
    border-radius: 9px;
    background: var(--ui-color-surface);
    color: var(--rr-text-2);
    font-size:.75rem;
}

.q-pill.active {
    border-color: rgba(22,138,77,.16);
    background: var(--rr-green-soft);
    color: var(--rr-green);
}

.q-pill[data-q="B"].active {
    border-color: rgba(200,116,8,.18);
    background: var(--rr-amber-soft);
    color: var(--rr-amber);
}

.q-pill[data-q="C"].active {
    border-color: rgba(207,63,63,.16);
    background: var(--rr-red-soft);
    color: var(--rr-red);
}

/* Observação discreta: permanece disponível inclusive no mobile. */

.reg-notes-control {
    min-width: 0;
}

.reg-notes-toggle {
    display: grid;
    width: 100%;
    min-height: 41px;
    grid-template-columns: auto minmax(0, 1fr) auto;
    gap: .42rem;
    align-items: center;
    padding: .36rem .44rem;
    border: 1px solid var(--rr-border);
    border-radius: 9px;
    background: var(--ui-color-surface);
    color: var(--rr-text-2);
    cursor: pointer;
    font: inherit;
    text-align: left;
    transition: .15s ease;
}

.reg-notes-toggle:hover,
.reg-notes-toggle:focus-visible,
.reg-notes-toggle.open {
    border-color: rgba(100,116,139,.24);
    background: var(--rr-slate-soft);
    outline: none;
}

.reg-notes-toggle.has-value {
    border-color: rgba(37,99,235,.16);
    background: var(--rr-blue-soft);
    color: var(--rr-blue);
}

.reg-notes-toggle-icon {
    display: inline-flex;
    width: 28px;
    height: 28px;
    align-items: center;
    justify-content: center;
    border-radius: 8px;
    background: var(--rr-slate-soft);
    color: var(--rr-slate);
}

.reg-notes-toggle.has-value .reg-notes-toggle-icon {
    background: var(--ui-color-surface);
    color: var(--rr-blue);
}

.reg-notes-toggle-copy {
    display: grid;
    min-width: 0;
    gap: .02rem;
}

.reg-notes-toggle-copy strong {
    color: currentColor;
    font-size:.75rem;
    font-weight: 790;
}

.reg-notes-toggle-copy small {
    color: var(--rr-text-3);
    font-size:.75rem;
}

.reg-notes-toggle-chevron {
    transition: transform .16s ease;
}

.reg-notes-toggle.open .reg-notes-toggle-chevron {
    transform: rotate(180deg);
}

.reg-notes-field {
    margin-top: .32rem;
}

.reg-notes-field textarea.field-input {
    min-height: 76px;
    resize: vertical;
    line-height: 1.4;
}

.reg-notes-field[hidden] {
    display: none !important;
}

.btn-submit {
    width: 100%;
    min-height: 44px;
    margin-top: .48rem;
    padding: .48rem .7rem;
    border: 1px solid rgba(22,138,77,.18);
    border-radius: 10px;
    background: var(--rr-green-soft);
    box-shadow: none;
    color: var(--rr-green);
    font-size:.75rem;
    font-weight:700;
}

.btn-submit:hover:not(:disabled),
.btn-submit:focus-visible:not(:disabled) {
    border-color: rgba(22,138,77,.27);
    background: color-mix(in srgb, var(--rr-green-soft) 80%, var(--ui-color-surface));
    color: var(--rr-green);
    outline: none;
}

/* ---------- Central de inconsistências ---------- */

.reg-integrity {
    border: 0;
    border-bottom: 1px solid var(--rr-border);
    background: linear-gradient(90deg, var(--rr-amber-soft), var(--ui-color-surface) 56%);
}

.reg-integrity-head {
    min-height: 44px;
    padding: .42rem .62rem;
}

.reg-integrity-counts {
    gap: .34rem;
    font-size:.75rem;
}

.reg-integrity-toggle {
    width: 31px;
    height: 31px;
    border: 1px solid var(--rr-border);
    border-radius: 9px;
    background: var(--ui-color-surface);
}

.reg-integrity-list {
    padding: 0 .62rem .56rem;
    gap: .3rem;
}

.reg-integrity-item {
    padding: .46rem .5rem;
    border: 1px solid var(--rr-border);
    border-left: 3px solid var(--rr-amber);
    border-radius: 9px;
    background: var(--ui-color-surface);
}

.reg-integrity-item.critical {
    border-left-color: var(--rr-red);
}

.reg-integrity-item.info {
    border-left-color: var(--rr-blue);
}

/* ---------- Filtros do histórico ---------- */

.history-filter {
    display: grid;
    grid-template-columns: minmax(200px, 1fr) 130px auto auto;
    gap: .32rem;
    align-items: center;
    padding: .48rem .56rem;
    overflow: visible;
    border: 0;
    border-bottom: 1px solid var(--rr-border);
    background: var(--rr-soft);
}

.history-filter > label,
.history-filter #filter-associate,
.history-filter #filter-product,
.history-filter #filter-date-from,
.history-filter #filter-date-to,
.history-filter > span {
    display: none;
}

.history-filter.filters-expanded {
    grid-template-columns:
        minmax(200px, 1.25fr)
        130px
        minmax(140px,.75fr)
        minmax(140px,.75fr)
        120px
        auto
        120px
        auto
        auto;
}

.history-filter.filters-expanded #filter-associate,
.history-filter.filters-expanded #filter-product,
.history-filter.filters-expanded #filter-date-from,
.history-filter.filters-expanded #filter-date-to,
.history-filter.filters-expanded > span {
    display: block;
}

.history-filter input,
.history-filter select,
.history-filter input[type=date],
.history-filter input[type=search] {
    width: 100%;
    min-width: 0;
    max-width: none;
    min-height: 38px;
    padding: .38rem .46rem;
    border: 1px solid var(--rr-border-strong);
    border-radius: 9px;
    background: var(--ui-color-surface);
    color: var(--rr-text);
    font-size:.75rem;
}

.history-filter input:focus,
.history-filter select:focus {
    border-color: var(--rr-blue);
    box-shadow: 0 0 0 3px rgba(37,99,235,.055);
}

.history-filter .hf-more,
.history-filter .hf-clear {
    display: inline-flex;
    min-height: 38px;
    align-items: center;
    justify-content: center;
    border: 1px solid var(--rr-border);
    border-radius: 9px;
    background: var(--ui-color-surface);
    color: var(--rr-slate);
    font: inherit;
    font-size:.75rem;
    font-weight: 760;
}

.history-filter .hf-more {
    width: 38px;
    min-width: 38px;
    padding: 0;
}

.history-filter .hf-more[aria-expanded="true"] {
    border-color: rgba(124,58,237,.16);
    background: var(--rr-violet-soft);
    color: var(--rr-violet);
}

.history-filter .hf-clear::before {
    content: none !important;
}

.history-filter .hf-clear {
    gap: .25rem;
    padding: 0 .46rem;
}

.history-filter .hf-clear .ph-duotone {
    font-size: 14px !important;
}

/* ---------- Histórico / itens ---------- */

#session-list {
    display: grid;
    min-height: 0;
    grid-template-columns: minmax(0, 1fr);
    gap: .48rem;
    padding: .52rem;
    background: var(--rr-soft);
}

@media (min-width: 1320px) {
    #session-list {
        grid-template-columns: repeat(2, minmax(0, 1fr));
    }

    .session-section-header,
    .session-collapsible,
    .session-empty {
        grid-column: 1 / -1;
    }
}

.session-section-header {
    margin: 0;
    padding: .28rem .08rem .04rem;
    border: 0;
    background: transparent;
    color: var(--rr-text-3);
    font-size:.75rem;
    font-weight:700;
    letter-spacing: .035em;
}

.session-collapsible {
    overflow: hidden;
    border: 1px solid var(--rr-border);
    border-radius: 11px;
    background: var(--ui-color-surface);
}

.session-collapsible > summary {
    min-height: 42px;
    padding: .45rem .56rem;
    background: var(--rr-soft);
    color: var(--rr-text-2);
    font-size:.75rem;
}

.session-collapsible-list {
    display: grid;
    gap: .48rem;
    padding: .48rem;
}

#session-list .mobile-card {
    --delivery-state: var(--rr-slate);
    --delivery-state-bg: var(--rr-slate-soft);

    display: block;
    min-width: 0;
    margin: 0;
    overflow: hidden;
    border: 1px solid var(--rr-border);
    border-left: 3px solid var(--delivery-state);
    border-radius: 11px;
    background: var(--ui-color-surface);
    box-shadow: 0 2px 8px rgba(15,35,24,.025);
    transition:
        border-color .15s ease,
        box-shadow .15s ease,
        transform .15s ease;
}

#session-list .mobile-card:hover {
    border-color: color-mix(in srgb, var(--delivery-state) 22%, var(--rr-border));
    box-shadow: 0 6px 16px rgba(15,35,24,.055);
    transform: translateY(-1px);
}

#session-list .mobile-card.status-pending {
    --delivery-state: var(--rr-amber);
    --delivery-state-bg: var(--rr-amber-soft);
}

#session-list .mobile-card.status-approved {
    --delivery-state: var(--rr-sky);
    --delivery-state-bg: var(--rr-sky-soft);
}

#session-list .mobile-card.status-distributed {
    --delivery-state: var(--rr-green);
    --delivery-state-bg: var(--rr-green-soft);
}

#session-list .mobile-card.status-rejected {
    --delivery-state: var(--rr-red);
    --delivery-state-bg: var(--rr-red-soft);
}

#session-list .mobile-card.status-cancelled {
    --delivery-state: var(--rr-slate);
    --delivery-state-bg: var(--rr-slate-soft);
}

#session-list .mc-head {
    display: grid;
    min-height: 43px;
    grid-template-columns: minmax(0, 1fr) auto auto auto;
    gap: .3rem;
    align-items: center;
    padding: .37rem .46rem;
    border: 0;
    border-bottom: 1px solid color-mix(in srgb, var(--delivery-state) 12%, var(--rr-border));
    background: linear-gradient(90deg, var(--delivery-state-bg), var(--ui-color-surface) 76%);
}

#session-list .mc-head-main {
    display: flex;
    min-width: 0;
    gap: .24rem;
    align-items: center;
    overflow: hidden;
}

#session-list .mc-date {
    flex: 0 0 auto;
    color: var(--rr-text-3);
    font-size:.75rem;
    font-weight: 760;
}

#session-list .mc-sep {
    color: var(--rr-text-3);
    opacity: .48;
}

#session-list .mc-head-product {
    min-width: 0;
    flex: 1 1 auto;
    color: var(--rr-text);
    font-size:.75rem;
    font-weight:700;
}

#session-list .mc-head-qty {
    flex: 0 0 auto;
    color: var(--rr-text-2);
    font-size:.75rem;
    font-weight: 790;
}

#session-list .mc-state-icon {
    width: 26px;
    height: 26px;
    border-radius: 8px;
    background: color-mix(in srgb, var(--delivery-state-bg) 74%, var(--ui-color-surface));
    color: var(--delivery-state);
}

#session-list .mc-billed,
#session-list .mc-status-pill {
    font-size:.75rem;
}

#session-list .mc-body {
    display: grid;
    gap: .38rem;
    padding: .44rem .48rem .48rem;
    background: var(--ui-color-surface);
}

#session-list .mc-info-grid {
    display: grid;
    grid-template-columns: minmax(0, 1fr) auto;
    gap: .3rem;
    align-items: center;
    font-size:.75rem;
}

#session-list .mc-associate {
    min-width: 0;
    overflow: hidden;
    color: var(--rr-text-2);
    font-size:.75rem;
    font-weight: 790;
    text-overflow: ellipsis;
    white-space: nowrap;
}

#session-list .mc-net {
    color: var(--rr-green);
    font-size:.75rem;
    font-weight:700;
}

#session-list .mc-body > div[style*="display:grid"] {
    padding: .15rem 0 !important;
    color: var(--rr-text-3) !important;
    font-size:.75rem !important;
}

#session-list .mc-footer {
    display: grid;
    min-width: 0;
    grid-template-columns: minmax(95px, 1fr) auto;
    gap: .34rem;
    align-items: center;
    min-height: 40px;
    padding: .28rem .3rem;
    border: 1px solid var(--rr-border);
    border-radius: 9px;
    background: var(--rr-soft);
}

#session-list .mc-footer-label {
    display: none;
}

#session-list .mc-dist-indicator {
    display: grid;
    min-width: 0;
    grid-template-columns: minmax(50px, 1fr) auto;
    gap: .3rem;
    align-items: center;
}

#session-list .mc-dist-bar-bg {
    width: 100%;
    min-width: 48px;
    max-width: none;
    height: 6px;
    background: color-mix(in srgb, var(--rr-border) 76%, var(--ui-color-surface));
}

#session-list .mc-dist-bar-fill.partial {
    background: var(--rr-amber);
}

#session-list .mc-dist-bar-fill.full {
    background: var(--rr-green);
}

#session-list .mc-dist-bar-fill.over {
    background: var(--rr-red);
}

#session-list .mc-dist-text {
    min-width: 28px;
    color: var(--rr-text-2);
    font-size:.75rem;
    font-weight: 790;
}

#session-list .mc-actions {
    display: flex;
    gap: .2rem;
    margin: 0;
    flex-wrap: nowrap;
    justify-content: flex-end;
}

#session-list .mc-actions .btn-approve,
#session-list .mc-actions .btn-reject,
#session-list .mc-actions .btn-edit,
#session-list .mc-actions .btn-distribute,
#session-list .mc-actions .btn-delete-approved,
#session-list .mc-actions .delivery-note-trigger {
    display: inline-flex;
    width: 34px;
    min-width: 34px;
    height: 34px;
    min-height: 34px;
    align-items: center;
    justify-content: center;
    padding: 0;
    border: 1px solid var(--rr-border);
    border-radius: 9px;
    background: var(--ui-color-surface);
    font-size: 0;
}

#session-list .mc-actions .btn-approve {
    border-color: rgba(22,138,77,.15);
    background: var(--rr-green-soft);
    color: var(--rr-green);
}

#session-list .mc-actions .btn-reject,
#session-list .mc-actions .btn-delete-approved {
    border-color: rgba(207,63,63,.14);
    background: var(--rr-red-soft);
    color: var(--rr-red);
}

#session-list .mc-actions .btn-edit {
    border-color: rgba(37,99,235,.14);
    background: var(--rr-blue-soft);
    color: var(--rr-blue);
}

#session-list .mc-actions .btn-distribute {
    border-color: rgba(124,58,237,.15);
    background: var(--rr-violet-soft);
    color: var(--rr-violet);
}

#session-list .mc-actions .delivery-note-trigger {
    border-color: rgba(100,116,139,.14);
    background: var(--rr-slate-soft);
    color: var(--rr-slate);
}

/* ---------- Paginação ---------- */

.delivery-pagination {
    min-height: 47px;
    margin: 0;
    padding: .44rem .56rem;
    border: 0;
    border-top: 1px solid var(--rr-border);
    background: var(--ui-color-surface);
}

.delivery-pagination-info {
    color: var(--rr-text-3);
    font-size:.75rem;
}

.delivery-page-size,
.delivery-page-btn {
    min-height: 36px;
    border: 1px solid var(--rr-border);
    border-radius: 9px;
    background: var(--ui-color-surface);
    color: var(--rr-text-2);
    font-size:.75rem;
}

/* ---------- Phosphor Duotone ---------- */

.reg-page .ph-duotone,
.modal-overlay .ph-duotone,
.dist-summary-overlay .ph-duotone,
.scroll-top-btn .ph-duotone {
    font-family: "Phosphor-Duotone" !important;
    font-style: normal !important;
    font-weight: normal !important;
    speak: never;
    line-height: 1 !important;
}

.project-bar-icon .ph-duotone,
.reg-section-icon .ph-duotone {
    font-size: 18px !important;
}

.selector-row .ph-duotone {
    font-size: 16px !important;
}

.reg-notes-toggle .ph-duotone {
    font-size: 15px !important;
}

.mc-state-icon .ph-duotone {
    font-size: 15px !important;
}

.mc-actions .ph-duotone,
.delivery-note-trigger .ph-duotone {
    font-size: 16px !important;
}

.history-filter .ph-duotone,
.delivery-page-btn .ph-duotone,
.reg-integrity-toggle .ph-duotone {
    font-size: 15px !important;
}

/* ---------- Responsivo ---------- */

@media (min-width: 768px) and (max-width: 1023px) {
    .entry-card .card-body {
        grid-template-columns: repeat(3, minmax(0, 1fr)) !important;
        gap: 0 !important;
        padding: 0 !important;
    }

    .selector-row {
        min-height: 61px;
        border-width: 0 1px 0 0;
        border-radius: 0;
    }

    .selector-row:nth-of-type(3) {
        border-right: 0;
    }

    #entry-fields {
        grid-column: 1 / -1;
        margin: 0;
        border-width: 1px 0 0;
        border-radius: 0;
    }

    #entry-fields .form-grid {
        grid-template-columns: minmax(150px,.78fr) minmax(150px,.72fr) minmax(220px,1.15fr);
    }

    #entry-fields .reg-notes-control {
        grid-column: auto;
    }
}

@media (max-width: 767px) {
    .reg-page {
        gap: .58rem;
        padding-bottom: .8rem;
    }

    .reg-page .entry-card,
    .reg-page .history-card {
        border-radius: 13px;
    }

    .reg-page .project-bar {
        min-height: 58px;
        padding: .48rem .52rem;
    }

    .reg-page .project-bar-icon {
        width: 35px;
        height: 35px;
    }

    .entry-card .card-body {
        padding: .48rem !important;
        gap: .36rem !important;
    }

    .selector-row {
        min-height: 52px;
        padding: .4rem .46rem;
    }

    #entry-fields {
        padding: .46rem;
    }

    #entry-fields .form-grid {
        grid-template-columns: minmax(0, 1fr) 118px;
        gap: .38rem;
    }

    #entry-fields .reg-notes-control {
        grid-column: 1 / -1;
    }

    .reg-notes-toggle {
        width: max-content;
        max-width: 100%;
        min-height: 36px;
        grid-template-columns: auto auto auto;
        padding: .26rem .34rem;
    }

    .reg-notes-toggle-icon {
        width: 25px;
        height: 25px;
    }

    .reg-notes-toggle-copy strong {
        font-size:.75rem;
    }

    .reg-notes-toggle-copy small {
        display: none;
    }

    .btn-submit {
        min-height: 44px;
    }

    .history-filter {
        grid-template-columns: minmax(0, 1fr) 104px 38px 38px;
        padding: .4rem .46rem;
    }

    .history-filter.filters-expanded {
        grid-template-columns: 1fr 1fr 38px 38px;
    }

    .history-filter.filters-expanded #filter-history-search {
        grid-column: 1 / -1;
    }

    .history-filter.filters-expanded #filter-status {
        grid-column: 1;
    }

    .history-filter.filters-expanded #filter-associate,
    .history-filter.filters-expanded #filter-product {
        display: block;
    }

    .history-filter.filters-expanded #filter-associate {
        grid-column: 1 / -1;
    }

    .history-filter.filters-expanded #filter-product {
        grid-column: 1 / -1;
    }

    .history-filter.filters-expanded #filter-date-from,
    .history-filter.filters-expanded #filter-date-to {
        display: block;
    }

    .history-filter.filters-expanded > span {
        display: none;
    }

    .history-filter .hf-clear {
        width: 38px;
        min-width: 38px;
        padding: 0;
    }

    .history-filter .hf-clear-label {
        display: none;
    }

    #session-list {
        padding: .44rem;
        gap: .44rem;
    }

    #session-list .mobile-card {
        border-radius: 10px;
    }

    #session-list .mc-head {
        min-height: 41px;
        padding: .34rem .42rem;
    }

    #session-list .mc-body {
        padding: .4rem .42rem .44rem;
    }

    #session-list .mc-footer {
        grid-template-columns: minmax(70px, 1fr) auto;
    }

    #session-list .mc-actions .btn-approve,
    #session-list .mc-actions .btn-reject,
    #session-list .mc-actions .btn-edit,
    #session-list .mc-actions .btn-distribute,
    #session-list .mc-actions .btn-delete-approved,
    #session-list .mc-actions .delivery-note-trigger {
        width: 36px;
        min-width: 36px;
        height: 36px;
        min-height: 36px;
    }

    .delivery-page-btn {
        width: 38px;
        min-width: 38px;
        padding: 0;
        font-size: 0;
    }
}

@media (max-width: 420px) {
    #entry-fields .form-grid {
        grid-template-columns: minmax(0, 1fr) 112px;
    }

    #session-list .mc-footer {
        grid-template-columns: 1fr;
    }

    #session-list .mc-actions {
        justify-content: flex-end;
    }
}

@media (prefers-reduced-motion: reduce) {
    .reg-page *,
    .reg-page *::before,
    .reg-page *::after {
        animation-duration: .01ms !important;
        animation-iteration-count: 1 !important;
        transition-duration: .01ms !important;
        scroll-behavior: auto !important;
    }
}
</style>


<style id="register-v2-final">
/* =====================================================================
   Registro v2 — alinhado a project-deliveries
   ===================================================================== */

.reg-page {
    --rv-green: var(--ui-color-primary);
    --rv-green-soft: var(--ui-color-primary-soft);
    --rv-blue: var(--ui-color-info);
    --rv-blue-soft: var(--ui-color-info-soft);
    --rv-sky: var(--ui-color-info);
    --rv-sky-soft: var(--ui-color-info-soft);
    --rv-violet: var(--ui-color-primary);
    --rv-violet-soft: var(--ui-color-primary-soft);
    --rv-amber: var(--ui-color-warning);
    --rv-amber-soft: var(--ui-color-warning-soft);
    --rv-red: var(--ui-color-danger);
    --rv-red-soft: var(--ui-color-danger-soft);
    --rv-slate:#64748b;
    --rv-slate-soft:var(--ui-color-neutral-soft);
    --rv-border: var(--ui-color-border);
    --rv-border-strong: var(--ui-color-border-strong);
    --rv-text: var(--ui-color-text);
    --rv-text-2: var(--ui-color-text-secondary);
    --rv-text-3:var(--color-text-muted,#809087);
    --rv-soft: var(--ui-color-surface-soft);
}

/* Seletores sempre empilhados, inclusive desktop. */
.entry-card .card-body {
    display:flex!important;
    flex-direction:column!important;
    gap:.38rem!important;
    padding:.54rem!important;
}

@media (min-width:768px) and (max-width:1023px) {
    .entry-card .card-body {
        display:flex!important;
        flex-direction:column!important;
        gap:.38rem!important;
        padding:.54rem!important;
    }

    .selector-row {
        min-height:56px!important;
        border:1px solid var(--rv-border)!important;
        border-radius:10px!important;
    }

    #entry-fields {
        margin-top:.04rem!important;
        border:1px solid var(--rv-border)!important;
        border-radius:11px!important;
    }
}

/* Mesma lógica de cores usada em project-deliveries. */
#sel-assoc {
    --sel-tone:var(--rv-blue)!important;
    --sel-soft: var(--ui-color-surface-soft);
}
#sel-date {
    --sel-tone:var(--rv-amber)!important;
    --sel-soft: var(--ui-color-surface-soft);
}
#sel-product {
    --sel-tone:var(--rv-violet)!important;
    --sel-soft: var(--ui-color-surface-soft);
}

/* Quantidade: números maiores, fortes e tabulares. */
#f-qty,
#edit-qty,
.quota-number,
.mc-head-qty,
.mc-dist-text,
.reg-session-qty,
.reg-session-dist-text {
    font-variant-numeric:tabular-nums;
    font-weight:700!important;
}

#f-qty {
    font-size:1.02rem!important;
    letter-spacing:.015em;
}

.sel-date-display {
    font-variant-numeric:tabular-nums;
    font-weight:700!important;
}

/* Header histórico */
.reg-history-head-actions {
    display:flex;
    align-items:center;
    gap:.34rem;
}

.reg-history-view-switch {
    display:flex;
    align-items:center;
    gap:.18rem;
    padding:.16rem;
    border:1px solid var(--rv-border);
    border-radius:9px;
    background:var(--rv-soft);
}

.reg-view-btn {
    display:inline-flex;
    width:31px;
    min-width:31px;
    height:31px;
    align-items:center;
    justify-content:center;
    padding:0;
    border:0;
    border-radius:7px;
    background:transparent;
    color:var(--rv-text-3);
    cursor:pointer;
}

.reg-view-btn.active {
    background: var(--ui-color-surface);
    color:var(--rv-violet);
    box-shadow:0 1px 4px rgba(15,35,24,.08);
}

.reg-view-btn .ph-duotone {
    font-size:15px!important;
}

@media (min-width:1100px) {
    .reg-history-view-switch {
        display:flex;
    }
}

/* Cards = mesmo padrão da project-deliveries. */
#session-list {
    background:var(--rv-soft)!important;
}

#session-list .mobile-card {
    padding:0!important;
    overflow:hidden!important;
    border:1px solid var(--rv-border)!important;
    border-left:3px solid var(--delivery-state)!important;
    border-radius:12px!important;
    background: var(--ui-color-surface)!important;
    box-shadow:none!important;
}

#session-list .mobile-card .mc-head {
    min-height:45px!important;
    padding:.5rem .58rem!important;
    border-bottom:1px solid var(--rv-border)!important;
    background:linear-gradient(90deg,var(--delivery-state-bg),var(--ui-color-surface) 72%)!important;
}

#session-list .mobile-card .mc-head-product {
    font-size:.79rem!important;
}

#session-list .mobile-card .mc-body {
    gap:.48rem!important;
    padding:.56rem .58rem .6rem!important;
    background: var(--ui-color-surface)!important;
}

#session-list .mobile-card .mc-associate {
    font-size:.75rem!important;
    font-weight:790!important;
}

#session-list .mc-footer {
    display:flex!important;
    min-width:0;
    align-items:center;
    gap:.4rem;
    flex-wrap:wrap;
    min-height:0!important;
    padding:.42rem .46rem!important;
    border:1px solid var(--rv-border)!important;
    border-radius:9px!important;
    background:var(--rv-soft)!important;
}

#session-list .mc-dist-indicator {
    flex:1 1 118px;
    min-width:105px;
    display:flex!important;
    align-items:center;
    gap:.3rem;
}

#session-list .mc-dist-bar-bg {
    width:auto!important;
    max-width:none!important;
    min-width:52px;
    flex:1 1 auto;
    height:6px!important;
}

#session-list .mc-actions {
    display:flex!important;
    gap:.18rem!important;
    align-items:center;
    justify-content:flex-end;
    flex:0 0 auto;
    flex-wrap:nowrap!important;
    margin:0!important;
    padding:0!important;
    border:0!important;
}

#session-list .mc-actions button,
#session-list .mc-actions .delivery-note-trigger {
    width:38px!important;
    min-width:38px!important;
    height:38px!important;
    min-height:38px!important;
    padding:0!important;
    display:inline-flex!important;
    align-items:center!important;
    justify-content:center!important;
    border-radius:9px!important;
    font-size:0!important;
    line-height:0!important;
}

#session-list .mc-actions .ph-duotone {
    font-size:16px!important;
}

/* Estado/ações iguais à tela project-deliveries. */
#session-list .btn-approve {
    background:var(--rv-green-soft)!important;
    color:var(--rv-green)!important;
    border-color:rgba(22,138,77,.15)!important;
}
#session-list .btn-reject,
#session-list .btn-delete-approved {
    background:var(--rv-red-soft)!important;
    color:var(--rv-red)!important;
    border-color:rgba(207,63,63,.14)!important;
}
#session-list .btn-edit {
    background:var(--rv-blue-soft)!important;
    color:var(--rv-blue)!important;
    border-color:rgba(37,99,235,.14)!important;
}
#session-list .btn-distribute {
    background:var(--rv-violet-soft)!important;
    color:var(--rv-violet)!important;
    border-color:rgba(124,58,237,.15)!important;
}
#session-list .delivery-note-trigger {
    background:var(--rv-slate-soft)!important;
    color:var(--rv-slate)!important;
    border-color:rgba(100,116,139,.14)!important;
}

/* Outros produtores: CTA claro e grande, sem parecer texto secundário. */
.session-collapsible {
    border:1px solid var(--rv-border)!important;
    border-radius:11px!important;
    background: var(--ui-color-surface)!important;
}

.session-collapsible > summary {
    display:flex!important;
    min-height:46px!important;
    align-items:center!important;
    justify-content:space-between!important;
    gap:.6rem!important;
    padding:.46rem .56rem!important;
    background:linear-gradient(90deg,var(--rv-blue-soft),var(--ui-color-surface) 72%)!important;
    color:var(--rv-blue)!important;
    list-style:none!important;
}

.session-collapsible > summary::after {
    content:none!important;
}

.session-other-main,
.session-other-cta {
    display:flex;
    align-items:center;
    gap:.34rem;
}

.session-other-main strong {
    color:var(--rv-text);
    font-size:.75rem;
    font-weight:700;
}

.session-other-main .ph-duotone {
    font-size:18px!important;
    color:var(--rv-blue);
}

.session-other-cta {
    min-height:30px;
    padding:.26rem .38rem;
    border:1px solid rgba(37,99,235,.14);
    border-radius:8px;
    background: var(--ui-color-surface);
    color:var(--rv-blue);
    font-size:.75rem;
    font-weight:790;
}

.session-other-cta .ph-duotone {
    font-size:13px!important;
    transition:transform .16s ease;
}

.session-collapsible[open] .session-other-cta .ph-duotone {
    transform:rotate(180deg);
}

/* Tabela desktop compacta */
.reg-session-table-wrap {
    overflow-x:auto;
    background: var(--ui-color-surface);
    scrollbar-width:thin;
}

.reg-session-table-wrap[hidden] {
    display:none!important;
}

.reg-session-table {
    width:100%;
    min-width:760px;
    border-collapse:separate;
    border-spacing:0;
    color:var(--rv-text);
    font-size:.75rem;
}

.reg-session-table th {
    padding:.52rem .52rem;
    border-bottom:1px solid var(--rv-border);
    background:var(--ui-color-surface-soft);
    color:var(--rv-text-3);
    font-size:.75rem;
    font-weight:780;
    text-align:left;
    white-space:nowrap;
}

.reg-session-table td {
    padding:.5rem .52rem;
    border-bottom:1px solid var(--rv-border);
    background: var(--ui-color-surface);
    vertical-align:middle;
}

.reg-session-table tr:last-child td {
    border-bottom:0;
}

.reg-session-table tbody tr:hover td {
    background:color-mix(in srgb,var(--rv-blue-soft) 28%,var(--ui-color-surface));
}

.reg-session-table tr.status-pending td:first-child {
    box-shadow:inset 3px 0 0 rgba(200,116,8,.52);
}
.reg-session-table tr.status-approved td:first-child,
.reg-session-table tr.status-distributed td:first-child {
    box-shadow:inset 3px 0 0 rgba(22,138,77,.42);
}
.reg-session-table tr.status-rejected td:first-child {
    box-shadow:inset 3px 0 0 rgba(207,63,63,.46);
}
.reg-session-table tr.status-cancelled td:first-child {
    box-shadow:inset 3px 0 0 rgba(100,116,139,.42);
}

.reg-table-date {
    display:flex;
    align-items:center;
    gap:.34rem;
    white-space:nowrap;
}

.reg-table-state {
    display:inline-flex;
    width:27px;
    height:27px;
    align-items:center;
    justify-content:center;
    border-radius:8px;
    background:var(--rv-slate-soft);
    color:var(--rv-slate);
}
tr.status-pending .reg-table-state {background:var(--rv-amber-soft);color:var(--rv-amber)}
tr.status-approved .reg-table-state {background:var(--rv-sky-soft);color:var(--rv-sky)}
tr.status-distributed .reg-table-state {background:var(--rv-green-soft);color:var(--rv-green)}
tr.status-rejected .reg-table-state {background:var(--rv-red-soft);color:var(--rv-red)}

.reg-table-state .ph-duotone {font-size:15px!important}

.reg-session-associate,
.reg-session-product {
    max-width:220px;
    overflow:hidden;
    text-overflow:ellipsis;
    white-space:nowrap;
}

.reg-session-associate {
    font-weight:780;
}

.reg-session-qty {
    font-size:.75rem;
    white-space:nowrap;
}

.reg-table-control-row {
    display:flex;
    min-width:0;
    align-items:center;
    gap:.3rem;
    flex-wrap:nowrap;
}

.reg-table-dist {
    display:flex;
    min-width:92px;
    max-width:126px;
    flex:1 1 100px;
    align-items:center;
    gap:.28rem;
    padding:0;
    border:0;
    background:transparent;
    color:inherit;
    cursor:pointer;
    font:inherit;
}

.reg-table-dist-bar {
    min-width:54px;
    flex:1 1 auto;
    height:6px;
    overflow:hidden;
    border-radius:999px;
    background:color-mix(in srgb,var(--rv-border) 72%,var(--ui-color-surface));
}

.reg-table-dist-fill {
    height:100%;
    border-radius:inherit;
}
.reg-table-dist-fill.partial {background:var(--rv-amber)}
.reg-table-dist-fill.full {background:var(--rv-green)}
.reg-table-dist-fill.over {background:var(--rv-red)}

.reg-table-actions {
    display:flex;
    gap:.18rem;
    align-items:center;
    flex:0 0 auto;
    flex-wrap:nowrap;
}

.reg-table-actions button,
.reg-table-actions .delivery-note-trigger {
    display:inline-flex;
    width:31px;
    min-width:31px;
    height:31px;
    min-height:31px;
    align-items:center;
    justify-content:center;
    padding:0;
    border:1px solid var(--rv-border);
    border-radius:8px;
    font-size:0;
    line-height:0;
}

.reg-table-actions .ph-duotone {
    font-size:14px!important;
}

.reg-table-action-label {
    display:none!important;
}

.reg-table-actions .btn-approve {
    background:var(--rv-green-soft)!important;
    color:var(--rv-green)!important;
    border-color:rgba(22,138,77,.15)!important;
}
.reg-table-actions .btn-reject,
.reg-table-actions .btn-delete-approved {
    background:var(--rv-red-soft)!important;
    color:var(--rv-red)!important;
    border-color:rgba(207,63,63,.14)!important;
}
.reg-table-actions .btn-edit {
    background:var(--rv-blue-soft)!important;
    color:var(--rv-blue)!important;
    border-color:rgba(37,99,235,.14)!important;
}
.reg-table-actions .btn-distribute {
    background:var(--rv-violet-soft)!important;
    color:var(--rv-violet)!important;
    border-color:rgba(124,58,237,.15)!important;
}
.reg-table-actions .delivery-note-trigger {
    background:var(--rv-slate-soft)!important;
    color:var(--rv-slate)!important;
    border-color:rgba(100,116,139,.14)!important;
}

/* Custom calendar */
.reg-calendar-overlay {
    z-index:350000!important;
}

.reg-calendar-box {
    width:min(430px,100%)!important;
    max-height:min(90dvh,720px)!important;
    overflow:hidden!important;
}

.reg-calendar-head {
    background:linear-gradient(180deg,var(--rv-soft),var(--ui-color-surface));
}

.reg-calendar-title-wrap {
    display:flex;
    min-width:0;
    align-items:center;
    gap:.44rem;
}

.reg-calendar-icon {
    display:inline-flex;
    width:36px;
    height:36px;
    align-items:center;
    justify-content:center;
    border-radius:10px;
    background:var(--rv-amber-soft);
    color:var(--rv-amber);
}

.reg-calendar-icon .ph-duotone {
    font-size:18px!important;
}

.reg-calendar-sub {
    margin-top:.03rem;
    color:var(--rv-text-3);
    font-size:.75rem;
}

.reg-calendar-manual {
    padding:.58rem .62rem .48rem;
    border-bottom:1px solid var(--rv-border);
    background: var(--ui-color-surface);
}

.reg-calendar-manual > label {
    display:block;
    margin-bottom:.22rem;
    color:var(--rv-text-3);
    font-size:.75rem;
    font-weight:760;
}

.reg-calendar-input-wrap {
    display:grid;
    grid-template-columns:auto minmax(0,1fr) auto;
    gap:.32rem;
    align-items:center;
    min-height:42px;
    padding:.25rem .28rem .25rem .5rem;
    border:1px solid var(--rv-border-strong);
    border-radius:10px;
    background: var(--ui-color-surface);
}

.reg-calendar-input-wrap:focus-within {
    border-color:var(--rv-amber);
    box-shadow:0 0 0 3px rgba(200,116,8,.07);
}

.reg-calendar-input-wrap > .ph-duotone {
    color:var(--rv-amber);
    font-size:16px!important;
}

#calendar-manual-input {
    width:100%;
    min-width:0;
    border:0;
    outline:0;
    background:transparent;
    color:var(--rv-text);
    font:inherit;
    font-size:.9rem;
    font-weight:700;
    font-variant-numeric:tabular-nums;
    letter-spacing:.035em;
}

.reg-calendar-use-btn,
.reg-calendar-nav-btn {
    display:inline-flex;
    align-items:center;
    justify-content:center;
    border:1px solid var(--rv-border);
    background: var(--ui-color-surface);
    color:var(--rv-text-2);
    cursor:pointer;
}

.reg-calendar-use-btn {
    width:34px;
    height:34px;
    border-radius:8px;
    background:var(--rv-green-soft);
    color:var(--rv-green);
    border-color:rgba(22,138,77,.14);
}

.reg-calendar-manual-help {
    min-height:15px;
    margin-top:.18rem;
    color:var(--rv-text-3);
    font-size:.75rem;
}

.reg-calendar-manual-help.error {
    color:var(--rv-red);
    font-weight:720;
}

.reg-calendar-nav {
    display:grid;
    grid-template-columns:auto minmax(0,1fr) auto;
    gap:.4rem;
    align-items:center;
    padding:.48rem .62rem .4rem;
}

.reg-calendar-nav strong {
    color:var(--rv-text);
    font-size:.75rem;
    font-weight:700;
    text-align:center;
    text-transform:capitalize;
}

.reg-calendar-nav-btn {
    width:34px;
    height:34px;
    border-radius:9px;
}

.reg-calendar-weekdays,
.reg-calendar-grid {
    display:grid;
    grid-template-columns:repeat(7,minmax(0,1fr));
    gap:.2rem;
    padding:0 .62rem;
}

.reg-calendar-weekdays {
    margin-bottom:.2rem;
}

.reg-calendar-weekdays span {
    padding:.22rem 0;
    color:var(--rv-text-3);
    font-size:.75rem;
    font-weight:760;
    text-align:center;
}

.reg-calendar-grid {
    padding-bottom:.58rem;
}

.reg-calendar-day {
    position:relative;
    display:inline-flex;
    min-width:0;
    aspect-ratio:1;
    align-items:center;
    justify-content:center;
    border:1px solid transparent;
    border-radius:9px;
    background: var(--ui-color-surface);
    color:var(--rv-text-2);
    cursor:pointer;
    font:inherit;
    font-size:.75rem;
    font-weight:740;
    font-variant-numeric:tabular-nums;
}

.reg-calendar-day:hover,
.reg-calendar-day:focus-visible,
.reg-calendar-day.cursor {
    border-color:rgba(37,99,235,.16);
    background:var(--rv-blue-soft);
    color:var(--rv-blue);
    outline:none;
}

.reg-calendar-day.today::after {
    content:"";
    position:absolute;
    bottom:4px;
    width:4px;
    height:4px;
    border-radius:999px;
    background:var(--rv-amber);
}

.reg-calendar-day.selected {
    border-color:rgba(22,138,77,.16);
    background:var(--rv-green-soft);
    color:var(--rv-green);
    font-weight:700;
}

.reg-calendar-day.outside {
    opacity:.25;
    cursor:default;
    pointer-events:none;
}

.reg-calendar-footer {
    display:flex;
    align-items:center;
    justify-content:space-between;
    gap:.5rem;
    padding:.48rem .62rem;
    border-top:1px solid var(--rv-border);
    background:var(--rv-soft);
}

.reg-calendar-today {
    display:inline-flex;
    min-height:34px;
    align-items:center;
    gap:.28rem;
    padding:.32rem .44rem;
    border:1px solid rgba(200,116,8,.15);
    border-radius:9px;
    background:var(--rv-amber-soft);
    color:var(--rv-amber);
    cursor:pointer;
    font:inherit;
    font-size:.75rem;
    font-weight:790;
}

.reg-calendar-shortcut {
    display:flex;
    align-items:center;
    gap:.18rem;
    color:var(--rv-text-3);
    font-size:.75rem;
}

.reg-calendar-shortcut kbd {
    min-width:20px;
    padding:.12rem .2rem;
    border:1px solid var(--rv-border);
    border-bottom-width:2px;
    border-radius:5px;
    background: var(--ui-color-surface);
    color:var(--rv-text-2);
    font:inherit;
    font-size:.75rem;
    text-align:center;
}

@media(max-width:767px) {
    .reg-calendar-overlay {
        align-items:flex-end!important;
        padding:0!important;
    }

    .reg-calendar-box {
        width:100%!important;
        max-height:92svh!important;
        border-radius:16px 16px 0 0!important;
    }

    .reg-calendar-shortcut {
        display:none;
    }
}


/* Foco do sheet não muda a densidade do layout. */
.modal-overlay.open .modal-box,
.dist-summary-overlay.open .dist-summary-box {
    animation:reg-sheet-in .18s cubic-bezier(.2,.75,.25,1);
}

@keyframes reg-sheet-in {
    from {opacity:.72;transform:translateY(10px) scale(.992)}
    to {opacity:1;transform:none}
}

@media(prefers-reduced-motion:reduce){
    .modal-overlay.open .modal-box,
    .dist-summary-overlay.open .dist-summary-box {
        animation:none;
    }
}

/* Cards escolhidos no desktop continuam em duas colunas, sem virar "mobile ampliado". */
@media(min-width:1100px) {
    #session-list[style*="display: grid"],
    #session-list[style*="display:grid"] {
        grid-template-columns:repeat(2,minmax(0,1fr))!important;
        gap:.52rem!important;
        padding:.56rem!important;
    }

    #session-list .session-section-header,
    #session-list .session-collapsible,
    #session-list .session-empty {
        grid-column:1/-1;
    }
}

/* O número é a informação operacional principal. */
#f-qty::placeholder,
#edit-qty::placeholder {
    font-weight:650;
    color:var(--rv-text-3);
}
</style>


<div class="reg-page">
    @if(!empty($linkedBuyerRequest) && !empty($linkedBuyerRequestSummary))
        <details open style="grid-column:1 / -1;border:1px solid color-mix(in srgb,var(--ui-color-primary,#173d32) 28%,var(--color-border));border-radius:16px;background:var(--color-surface);padding:.8rem 1rem">
            <summary style="display:flex;flex-wrap:wrap;align-items:center;justify-content:space-between;gap:.5rem;cursor:pointer;list-style:none;font-weight:750;font-size:.9rem;color:var(--color-text)">
                <span style="display:inline-flex;align-items:center;gap:.45rem">
                    <i class="ph-duotone ph-clipboard-text" style="color:var(--ui-color-primary,#173d32);font-size:1.15rem" aria-hidden="true"></i>
                    Atendendo Solicitação #{{ $linkedBuyerRequest->id }} · {{ $linkedBuyerRequest->organization?->short_name ?: $linkedBuyerRequest->organization?->name }}
                </span>
                <a href="{{ route('delivery.buyer-requests.show', ['tenant' => $currentTenant->slug, 'buyerRequest' => $linkedBuyerRequest->id]) }}" style="font-size:.78rem;color:var(--ui-color-primary,#173d32);text-decoration:none;font-weight:700">Ver detalhes →</a>
            </summary>
            <div style="margin-top:.65rem;display:flex;flex-wrap:wrap;gap:.45rem">
                @foreach(($linkedBuyerRequestSummary['items'] ?? []) as $itemRow)
                    <span style="display:inline-flex;align-items:center;gap:.35rem;padding:.35rem .65rem;border-radius:999px;border:1px solid var(--color-border);background:var(--ui-color-surface-soft,#f2f6f3);font-size:.78rem">
                        <strong>{{ $itemRow['product']?->name }}</strong>
                        @if($itemRow['customer'])<small style="opacity:.75">({{ $itemRow['customer']->trade_name ?: $itemRow['customer']->name }})</small>@endif
                        <span>· Pend.: <strong>{{ number_format((float) $itemRow['pending_quantity'], 3, ',', '.') }} {{ $itemRow['product']?->unit }}</strong></span>
                    </span>
                @endforeach
            </div>
        </details>
    @endif

   
    
    {{-- ─── ENTRY CARD ───────────────────────────────── --}}
    <div class="card entry-card">
        <div class="card-header reg-entry-title">
            <span class="reg-section-icon" aria-hidden="true"><i class="ph-duotone ph-package"></i></span>
            <div class="reg-entry-context">
                <strong>Nova entrega</strong>
                <div class="reg-entry-project">
                    <span id="pb-title">{{ $selectedProject['title'] ?? 'Nenhum projeto selecionado' }}</span>
                    <span id="pb-sub" @if(blank($selectedProject['customer_name'] ?? null)) hidden @endif>{{ $selectedProject['customer_name'] ?? '' }}</span>
                </div>
            </div>
            <button class="project-bar-btn" type="button" onclick="openModal('project')" id="pb-btn" @if($selectedProject) hidden @endif>Selecionar projeto</button>
            <span id="reg-entry-hint" class="reg-entry-hint reg-visually-hidden" aria-live="polite"></span>
        </div>

        <div class="card-body" style="display:flex;flex-direction:column;gap:0.6rem;">

            {{-- Associate selector --}}
            <div class="selector-row" id="sel-assoc" role="button" tabindex="0" aria-haspopup="dialog" aria-controls="modal-assoc" onclick="openModal('assoc')" onkeydown="if(event.key==='Enter'||event.key===' '){event.preventDefault();openModal('assoc')}">
                <div class="sel-icon">
                    <i data-lucide="user" style="width:16px;height:16px"></i>
                </div>
                <div class="sel-info">
                    <div class="sel-label">Associado</div>
                    <div class="sel-value" id="assoc-value">Nenhum selecionado</div>
                </div>
                <div class="sel-chevron">
                    <i data-lucide="chevron-right" style="width:16px;height:16px"></i>
                </div>
            </div>

            {{-- Date selector --}}
            <div
                class="selector-row"
                id="sel-date"
                role="button"
                tabindex="0"
                onclick="focusDateInput()"
                onkeydown="if(event.key === 'Enter' || event.key === ' '){ event.preventDefault(); focusDateInput(); }"
                aria-haspopup="dialog"
                aria-controls="modal-date"
            >
                <div class="sel-icon">
                    <i data-lucide="calendar" style="width:16px;height:16px"></i>
                </div>
                <div class="sel-info">
                    <div class="sel-label">Data da entrega</div>
                    <div class="sel-date-display" id="date-display">{{ date('d/m/Y') }}</div>
                </div>
                <input type="hidden" id="f-date" value="{{ date('Y-m-d') }}">
                <div class="sel-chevron">
                    <i data-lucide="chevron-right" style="width:16px;height:16px"></i>
                </div>
            </div>

            {{-- Product selector --}}
            <div class="selector-row disabled" id="sel-product" role="button" tabindex="0" aria-disabled="true" aria-haspopup="dialog" aria-controls="modal-product" onclick="openModal('product')" onkeydown="if(event.key==='Enter'||event.key===' '){event.preventDefault();if(!this.classList.contains('disabled'))openModal('product')}">
                <div class="sel-icon">
                    <i data-lucide="package" style="width:16px;height:16px"></i>
                </div>
                <div class="sel-info">
                    <div class="sel-label">Produto</div>
                    <div class="sel-value" id="product-value">Nenhum selecionado</div>
                    <div class="sel-meta" id="product-meta" style="display:none"></div>
                    <div class="sel-meta product-substitution-meta" id="product-substitution-meta" hidden></div>
                </div>
                <button
                    type="button"
                    class="product-substitution-trigger"
                    id="product-substitution-trigger"
                    onclick="event.stopPropagation(); openProductSubstitution()"
                    title="Calcular substituição de produto"
                    aria-label="Calcular substituição de produto"
                    aria-haspopup="dialog"
                    aria-controls="modal-product-substitution"
                    hidden
                >
                    <i class="ph-duotone ph-arrows-left-right"></i>
                </button>
                <div class="sel-chevron">
                    <i data-lucide="chevron-right" style="width:16px;height:16px"></i>
                </div>
            </div>

            {{-- Entry fields (appear after both are selected) --}}
            <div id="entry-fields" style="display:none">
                <div class="form-divider"></div>

                <div class="form-grid">
                    <div>
                        <label class="field-label" for="f-qty">Quantidade <span id="f-unit-lbl"></span></label>
                        <input class="field-input" type="number" id="f-qty" enterkeyhint="send" min="0.001" step="0.001" inputmode="decimal" autocomplete="off" placeholder="0" aria-describedby="reg-qty-hint">
                        <small class="reg-field-hint" id="reg-qty-hint">Informe a quantidade recebida.</small>
                    </div>
                    <div>
                        <label class="field-label">Qualidade</label>
                        <div class="quality-group quality-pills" id="quality-group">
                            <button type="button" class="q-pill active" data-q="A" aria-label="Qualidade A">A</button>
                            <button type="button" class="q-pill" data-q="B" aria-label="Qualidade B">B</button>
                            <button type="button" class="q-pill" data-q="C" aria-label="Qualidade C">C</button>
                        </div>
                    </div>
                    <div class="reg-notes-control">
                        <label class="field-label">Observações</label>

                        <button
                            type="button"
                            class="reg-notes-toggle"
                            id="reg-notes-toggle"
                            onclick="toggleEntryNotes()"
                            aria-controls="reg-notes-field"
                            aria-expanded="false"
                        >
                            <span class="reg-notes-toggle-icon" aria-hidden="true">
                                <i data-lucide="message-square-plus"></i>
                            </span>

                            <span class="reg-notes-toggle-copy">
                                <strong>Adicionar observação</strong>
                                <small id="reg-notes-toggle-hint">Opcional</small>
                            </span>

                            <i data-lucide="chevron-down" class="reg-notes-toggle-chevron"></i>
                        </button>

                        <div class="reg-notes-field" id="reg-notes-field" hidden>
                            <textarea
                                class="field-input"
                                id="f-notes"
                                placeholder="Digite uma observação opcional"
                                maxlength="1000"
                                rows="3"
                            ></textarea>
                        </div>
                    </div>
                </div>

                <button type="button" class="quick-chip w-full mb-2" id="batch-add" hidden>+ Adicionar à lista de produtos</button>
                <button type="button" class="quick-chip w-full mb-2" id="batch-cancel" hidden>Cancelar seleção e revisar lista</button>
                <button type="button" class="btn-submit" id="btn-submit" disabled onclick="submitEntry()" aria-busy="false">
                    <span style="display:inline-flex;align-items:center;justify-content:center;gap:.35rem">
                        <i data-lucide="package-plus" style="width:15px;height:15px"></i>
                        Registrar Entrega
                    </span>
                </button>
                <button hidden type="button" class="mt-2 w-full min-h-11 rounded-xl border border-current text-sm font-semibold" id="dot-review-entry" onclick="submitEntry(true)">Revisar com DOT</button>
            </div>

        </div>
    </div>

    <dialog id="batch-confirm" aria-labelledby="discard-title" class="m-auto rounded-2xl p-5 w-80 max-w-[92vw] bg-white text-stone-900 dark:bg-stone-900 dark:text-white backdrop:bg-black/50">
        <h2 id="discard-title" class="font-bold">Descartar a lista?</h2>
        <p class="my-3">Entregas já enviadas não serão canceladas. Se houve falha de conexão, confira o histórico antes de criar outra lista.</p>
        <div class="flex gap-3">
            <button type="button" class="quick-chip" id="batch-keep" autofocus>Manter lista</button>
            <button type="button" class="quick-chip" id="batch-delete">Descartar</button>
        </div>
    </dialog>
    <section id="batch-panel" class="card p-4" aria-labelledby="batch-title" hidden>
        <h2 id="batch-title" class="font-bold">Lista de produtos</h2>
        <p class="text-sm my-2" id="batch-context" tabindex="-1"></p>
        <ul id="batch-list"></ul>
        <p role="status" id="batch-status" class="my-2 text-sm"></p>
        <div class="flex flex-wrap gap-2">
            <button type="button" class="quick-chip" id="batch-discard">Descartar lista</button>
            <button type="button" class="btn-submit" id="batch-save">Registrar lista</button>
        </div>
    </section>

    @php
        $registerDeliveryStyleDummy = [
            'id' => 0, 'quantity' => 0, 'distributed_qty' => 0, 'unit' => 'un',
            'limit' => [], 'status_value' => 'pending', 'distributions' => [],
        ];
    @endphp
    @include('delivery.partials.project-delivery-mobile-card', [
        'delivery' => $registerDeliveryStyleDummy,
        'customers' => collect(),
        'stylesOnly' => true,
    ])

    {{-- ─── SESSION LIST ─────────────────────────────── --}}
    <div class="card history-card">
        <div class="card-header reg-history-head">
            <div class="reg-history-title">
                <span class="reg-section-icon reg-section-icon-violet" aria-hidden="true">
                    <i data-lucide="clock-counter-clockwise"></i>
                </span>
                <span id="session-list-title">Histórico de entregas</span>
            </div>

            <div class="reg-history-head-actions">
                <button type="button" class="reg-refresh-btn" onclick="refreshRegisterHistory(this)" aria-label="Atualizar histórico" title="Atualizar histórico">
                    <i class="ph-duotone ph-arrows-clockwise" aria-hidden="true"></i>
                </button>
                <span id="session-count"></span>

                <div class="reg-history-view-switch" id="reg-history-view-switch" role="group" aria-label="Visualização do histórico">
                    <button
                        type="button"
                        class="reg-view-btn"
                        data-history-view="cards"
                        onclick="setHistoryView('cards')"
                        title="Visualizar em cards"
                        aria-label="Visualizar em cards"
                    >
                        <i class="ph-duotone ph-squares-four"></i>
                    </button>

                    <button
                        type="button"
                        class="reg-view-btn"
                        data-history-view="table"
                        onclick="setHistoryView('table')"
                        title="Visualizar em tabela"
                        aria-label="Visualizar em tabela"
                    >
                        <i class="ph-duotone ph-table"></i>
                    </button>
                </div>
            </div>
        </div>
        @include('delivery.partials.group-distribution')
        <div class="reg-integrity" id="reg-integrity" hidden>
            <div class="reg-integrity-head">
                <div>
                    <div style="display:flex;align-items:center;gap:.35rem;font-size:.76rem;font-weight:700;">
                        <i data-lucide="shield-alert" style="width:15px;height:15px;color:#d97706"></i>
                        Pendências e inconsistências
                    </div>
                    <div class="reg-integrity-counts" style="margin-top:.25rem;">
                        <span id="reg-integrity-critical" style="color:#dc2626"></span>
                        <span id="reg-integrity-warning" style="color:#d97706"></span>
                        <span id="reg-integrity-info" style="color:#2563eb"></span>
                    </div>
                </div>
                <button type="button" class="reg-integrity-toggle" onclick="toggleRegisterIntegrity()" aria-controls="reg-integrity-list" aria-expanded="false" title="Expandir ou recolher pendencias">
                    <i data-lucide="chevron-down" style="width:15px;height:15px"></i>
                </button>
            </div>
            <div class="reg-integrity-list" id="reg-integrity-list" hidden></div>
        </div>
        <div class="history-filter" id="history-filter" role="search" aria-label="Pesquisar entregas">
            <div class="reg-history-search">
                <i class="ph-duotone ph-magnifying-glass" aria-hidden="true"></i>
                <input type="search" id="filter-history-search" oninput="renderSessionItems()" placeholder="Buscar produtor, produto ou data" aria-label="Buscar no histórico" autocomplete="off">
                <button type="button" class="reg-search-clear" onclick="document.getElementById('filter-history-search').value='';renderSessionItems();document.getElementById('filter-history-search').focus()" aria-label="Limpar busca" title="Limpar busca"><i class="ph-duotone ph-x"></i></button>
            </div>
            <label class="reg-status-filter" for="filter-status">
                <span class="reg-visually-hidden">Situação</span>
                <select id="filter-status" onchange="renderSessionItems()" aria-label="Filtrar por situação">
                    <option value="">Todas as situações</option>
                    <option value="pending">Pendentes</option>
                    <option value="approved">Aprovadas</option>
                    <option value="rejected">Rejeitadas</option>
                    <option value="cancelled">Canceladas</option>
                </select>
            </label>
            <button class="hf-more" id="history-filter-toggle" type="button" onclick="toggleHistoryFilters()" aria-controls="reg-advanced-filters" aria-expanded="false" title="Filtros adicionais">
                <i data-lucide="sliders-horizontal"></i><span>Filtros</span>
            </button>
            <button type="button" class="hf-clear" onclick="clearFilter()" title="Limpar filtros" aria-label="Limpar todos os filtros">
                <i data-lucide="eraser"></i><span class="hf-clear-label">Limpar</span>
            </button>
            <div class="reg-advanced-filters" id="reg-advanced-filters">
                <label>Produtor<input type="search" id="filter-associate" oninput="renderSessionItems()" placeholder="Nome do produtor" autocomplete="off"></label>
                <label>Produto<input type="search" id="filter-product" oninput="renderSessionItems()" placeholder="Nome do produto" autocomplete="off"></label>
                <label>Data inicial<input type="date" id="filter-date-from" oninput="renderSessionItems()"></label>
                <label>Data final<input type="date" id="filter-date-to" oninput="renderSessionItems()"></label>
                <x-quick-period start="#filter-date-from" end="#filter-date-to" />
            </div>
        </div>
        <div id="session-list">
            <div class="session-empty" id="session-empty">Selecione um projeto para ver o histórico de entregas</div>
        </div>

        <div class="reg-session-table-wrap" id="session-table-wrap" tabindex="0" role="region" aria-label="Tabela de entregas com rolagem horizontal" hidden>
            <table class="reg-session-table" aria-label="Histórico de entregas">
                <thead>
                    <tr>
                        <th>Data</th>
                        <th>Produtor</th>
                        <th>Produto</th>
                        <th>Quantidade</th>
                        <th scope="col">Distribuição</th>
                        <th scope="col">Ações</th>
                    </tr>
                </thead>
                <tbody id="session-table-body"></tbody>
            </table>
        </div>

        <div class="delivery-pagination" id="session-pagination" style="display:none">
            <div class="delivery-pagination-info" id="session-page-info"></div>
            <div class="delivery-pagination-actions">
                <select class="delivery-page-size" id="session-page-size" onchange="setSessionPageSize(this.value)">
                    <option value="30">30 ultimos</option>
                    <option value="50">50 ultimos</option>
                    <option value="100">100 ultimos</option>
                    <option value="all">Todos</option>
                </select>
                <button type="button" class="delivery-page-btn" id="session-prev" onclick="changeSessionPage(-1)" title="Página anterior" aria-label="Página anterior"><i data-lucide="chevron-left"></i><span class="delivery-page-label">Anterior</span></button>
                <button type="button" class="delivery-page-btn" id="session-next" onclick="changeSessionPage(1)" title="Próxima página" aria-label="Próxima página"><span class="delivery-page-label">Próxima</span><i data-lucide="chevron-right"></i></button>
            </div>
        </div>
    </div>

</div>

{{-- ─────────────────── MODALS ──────────────────── --}}

<button type="button" class="scroll-top-btn" id="scroll-top-btn" onclick="scrollToRegisterTop()" aria-label="Voltar ao topo">
    <i data-lucide="arrow-up" style="width:18px;height:18px"></i>
</button>


<div class="modal-overlay register-confirm-overlay" id="register-confirm-overlay" aria-hidden="true">
    <div
        class="modal-box register-confirm-box"
        role="alertdialog"
        aria-modal="true"
        aria-labelledby="register-confirm-title"
        aria-describedby="register-confirm-message"
    >
        <div class="register-confirm-head">
            <span class="register-confirm-icon" id="register-confirm-icon" aria-hidden="true">
                <i class="ph-duotone ph-question"></i>
            </span>

            <div class="register-confirm-copy">
                <strong id="register-confirm-title">Confirmar ação</strong>
                <p id="register-confirm-message"></p>
            </div>
        </div>

        <div class="register-confirm-challenge" id="register-confirm-challenge" hidden>
            <label for="register-confirm-code">Código de confirmação</label>
            <input id="register-confirm-code" type="text" autocomplete="off" spellcheck="false">
            <small id="register-confirm-code-error" hidden>Código incorreto.</small>
        </div>

        <div class="register-confirm-footer">
            <button type="button" class="register-confirm-btn cancel" id="register-confirm-cancel">
                Cancelar
            </button>

            <button type="button" class="register-confirm-btn confirm" id="register-confirm-ok">
                Confirmar
            </button>
        </div>
    </div>
</div>

<div class="dist-summary-overlay" id="dist-summary-overlay" aria-hidden="true">
    <div class="dist-summary-box" role="dialog" aria-modal="true" aria-labelledby="dist-summary-title">
        <div class="dist-summary-head">
            <div class="dist-summary-head-main">
                <span class="dist-summary-head-icon" aria-hidden="true">
                    <i class="ph-duotone ph-git-merge"></i>
                </span>

                <div>
                    <div class="dist-summary-title" id="dist-summary-title">Distribuições</div>
                    <div class="dist-summary-sub" id="dist-summary-sub"></div>
                </div>
            </div>

            <button type="button" class="dist-summary-close" onclick="closeDistSummary()" aria-label="Fechar">
                <i class="ph-duotone ph-x"></i>
            </button>
        </div>

        <div class="dist-summary-body">
            <div class="dist-summary-overview" id="dist-summary-overview"></div>
            <div class="dist-summary-list" id="dist-summary-list"></div>
        </div>
    </div>
</div>


{{-- Custom calendar --}}
<div class="modal-overlay reg-calendar-overlay" id="modal-date" aria-hidden="true">
    <div class="modal-box reg-calendar-box" role="dialog" aria-modal="true" aria-labelledby="calendar-title">
        <div class="modal-header reg-calendar-head">
            <div class="reg-calendar-title-wrap">
                <span class="reg-calendar-icon" aria-hidden="true">
                    <i class="ph-duotone ph-calendar-dots"></i>
                </span>
                <div>
                    <span class="modal-title" id="calendar-title">Data da entrega</span>
                    <div class="reg-calendar-sub">Selecione no calendário ou digite a data</div>
                </div>
            </div>

            <button class="modal-close" type="button" onclick="closeCalendarSheet()" aria-label="Fechar calendário">
                <i class="ph-duotone ph-x"></i>
            </button>
        </div>

        <div class="reg-calendar-body register-sheet-scroll">
            <div class="reg-calendar-manual">
                <label for="calendar-manual-input">Digitar manualmente</label>
                <div class="reg-calendar-input-wrap">
                    <i class="ph-duotone ph-keyboard"></i>
                    <input
                        id="calendar-manual-input"
                        type="text"
                        inputmode="numeric"
                        maxlength="10"
                        placeholder="dd/mm/aaaa"
                        autocomplete="off"
                        aria-describedby="calendar-manual-help"
                    >
                    <button
                        type="button"
                        class="reg-calendar-use-btn"
                        onclick="applyManualCalendarDate()"
                        title="Usar data digitada"
                        aria-label="Usar data digitada"
                    >
                        <i class="ph-duotone ph-check"></i>
                    </button>
                </div>
                <div class="reg-calendar-manual-help" id="calendar-manual-help">Formato: dia/mês/ano</div>
            </div>

            <div class="reg-calendar-month-card">
                <div class="reg-calendar-nav">
                    <button type="button" class="reg-calendar-nav-btn" onclick="calendarChangeMonth(-1)" aria-label="Mês anterior">
                        <i class="ph-duotone ph-caret-left"></i>
                    </button>

                    <strong id="calendar-month-label"></strong>

                    <button type="button" class="reg-calendar-nav-btn" onclick="calendarChangeMonth(1)" aria-label="Próximo mês">
                        <i class="ph-duotone ph-caret-right"></i>
                    </button>
                </div>

                <div class="reg-calendar-weekdays" aria-hidden="true">
                    <span>Dom</span><span>Seg</span><span>Ter</span><span>Qua</span><span>Qui</span><span>Sex</span><span>Sáb</span>
                </div>

                <div class="reg-calendar-grid" id="calendar-grid" role="grid" aria-label="Calendário"></div>
            </div>
        </div>

        <div class="reg-calendar-footer">
            <button type="button" class="reg-calendar-today" onclick="calendarUseToday()">
                <i class="ph-duotone ph-calendar-check"></i>
                Hoje
            </button>

            <span class="reg-calendar-shortcut">
                <kbd>←</kbd><kbd>→</kbd><kbd>↑</kbd><kbd>↓</kbd>
                <span>Navegar</span>
            </span>
        </div>
    </div>
</div>

{{-- Project modal --}}
<div class="modal-overlay" id="modal-project" aria-hidden="true">
    <div class="modal-box">
        <div class="modal-header">
            <span class="modal-title">Selecionar Projeto</span>
            <button class="modal-close" onclick="closeModal('project')">
                <i data-lucide="x" style="width:16px;height:16px"></i>
            </button>
        </div>
        <div class="modal-search-wrap">
            <input class="modal-search" type="search" id="search-project" placeholder="Buscar projeto..." oninput="filterList('project')" autocomplete="off">
        </div>
        <div class="modal-list" id="list-project"></div>
    </div>
</div>

{{-- Associate modal --}}
<div class="modal-overlay" id="modal-assoc" aria-hidden="true">
    <div class="modal-box">
        <div class="modal-header">
            <span class="modal-title">Selecionar Associado</span>
            <button class="modal-close" onclick="closeModal('assoc')">
                <i data-lucide="x" style="width:16px;height:16px"></i>
            </button>
        </div>
        <div class="modal-search-wrap">
            <input class="modal-search" type="search" id="search-assoc" placeholder="Buscar por nome ou registro..." oninput="filterList('assoc')" autocomplete="off">
        </div>
        <div class="modal-list" id="list-assoc"></div>
    </div>
</div>

{{-- Product modal --}}
<div class="modal-overlay" id="modal-product" aria-hidden="true">
    <div class="modal-box">
        <div class="modal-header">
            <span class="modal-title">Selecionar Produto</span>
            <button class="modal-close" onclick="closeModal('product')">
                <i data-lucide="x" style="width:16px;height:16px"></i>
            </button>
        </div>
        <div class="modal-search-wrap">
            <input class="modal-search" type="search" id="search-product" placeholder="Buscar produto..." oninput="filterList('product')" autocomplete="off">
        </div>
        <div class="product-modal-actions">
            <button class="btn-small" id="refresh-products-btn" type="button" onclick="refreshProductList()" title="Atualizar lista de produtos" aria-label="Atualizar lista de produtos">
                <i data-lucide="refresh-cw"></i>
                Atualizar lista
            </button>
            <button class="btn-small primary" id="add-product-limit-btn" type="button" onclick="openQuickQuota()" title="Adicionar produto e definir cota">
                <i data-lucide="package-plus"></i>
                Adicionar produto
            </button>
        </div>
        <div class="modal-list" id="list-product">
            <div class="modal-empty">Selecione um projeto primeiro</div>
        </div>
    </div>
</div>

{{-- Cálculo auxiliar de substituição: não cria registros adicionais. --}}
<div class="modal-overlay" id="modal-product-substitution" aria-hidden="true">
    <div class="modal-box product-substitution-box" role="dialog" aria-modal="true" aria-labelledby="product-substitution-title">
        <div class="modal-header">
            <div class="product-substitution-heading">
                <span class="product-substitution-heading-icon" aria-hidden="true">
                    <i class="ph-duotone ph-arrows-left-right"></i>
                </span>
                <div>
                    <span class="modal-title" id="product-substitution-title">Substituir produto</span>
                    <div class="mi-sub">Converta pelo mesmo valor financeiro</div>
                </div>
            </div>
            <button class="modal-close" type="button" onclick="closeProductSubstitution()" aria-label="Fechar substituição">
                <i class="ph-duotone ph-x"></i>
            </button>
        </div>

        <div class="product-substitution-body register-sheet-scroll">
            <div class="product-substitution-notice">
                <i class="ph-duotone ph-info"></i>
                <span>O sistema registrará somente o produto da cota. O produto realmente entregue ficará descrito nas observações.</span>
            </div>

            <div class="product-substitution-target">
                <span>Produto que será lançado</span>
                <strong id="product-substitution-target-name">—</strong>
                <small id="product-substitution-target-unit">—</small>
            </div>

            <label class="product-substitution-field" id="product-substitution-customer-field">
                <span>Tabela do produto lançado</span>
                <select class="field-input" id="product-substitution-customer" onchange="changeProductSubstitutionCustomer(this.value)"></select>
                <small>É a tabela usada para valorar o produto da cota que ficará registrado na entrega.</small>
            </label>
            <label class="product-substitution-advanced-toggle">
                <input type="checkbox" id="product-substitution-advanced" onchange="toggleAdvancedProductSubstitution(this.checked)">
                <span><strong>Usar duas tabelas diferentes</strong><small>Opção avançada para valorar o produto realmente entregue por outra tabela.</small></span>
            </label>
            <label class="product-substitution-field" id="product-substitution-actual-customer-field" hidden>
                <span>Tabela do produto realmente entregue</span>
                <select class="field-input" id="product-substitution-actual-customer" onchange="changeActualProductSubstitutionCustomer(this.value)"></select>
                <small>Use quando o produto entregue não tiver preço na tabela do contrato original.</small>
            </label>
            <div class="product-substitution-notice" id="product-substitution-price-source" aria-live="polite"></div>

            <div class="product-substitution-picker">
                <label class="product-substitution-field" for="product-substitution-search">
                    <span>Produto realmente entregue</span>
                    <input
                        class="modal-search"
                        type="search"
                        id="product-substitution-search"
                        placeholder="Buscar em todos os produtos com preço"
                        oninput="renderProductSubstitutionProducts()"
                        autocomplete="off"
                    >
                </label>
                <div class="product-substitution-list" id="product-substitution-list"></div>
            </div>

            <div class="product-substitution-calculation" id="product-substitution-calculation" hidden>
                <label class="product-substitution-field" for="product-substitution-quantity">
                    <span>Quantidade realmente entregue <b id="product-substitution-source-unit"></b></span>
                    <input
                        class="field-input"
                        type="number"
                        id="product-substitution-quantity"
                        min="0.001"
                        step="0.001"
                        placeholder="0"
                        oninput="updateProductSubstitutionCalculation()"
                    >
                </label>

                <div class="product-substitution-equation" id="product-substitution-equation" aria-live="polite"></div>
                <div class="product-substitution-result" id="product-substitution-result"></div>
            </div>
        </div>

        <div class="product-substitution-footer">
            <button type="button" class="reg-sheet-action secondary" onclick="closeProductSubstitution()">Cancelar</button>
            <button type="button" class="reg-sheet-action primary" id="product-substitution-apply" onclick="applyProductSubstitution()" disabled>
                <i class="ph-duotone ph-check-circle"></i>
                Usar quantidade calculada
            </button>
        </div>
    </div>
</div>

{{-- Gestão rápida de cota do associado --}}
<div class="modal-overlay" id="modal-quota" aria-hidden="true">
    <div class="modal-box quota-modal-box" role="dialog" aria-modal="true" aria-labelledby="quota-modal-title">
        <div class="modal-header">
            <div>
                <span class="modal-title" id="quota-modal-title">Limite do produto</span>
                <div class="mi-sub" id="quota-associate-name"></div>
            </div>
            <button class="modal-close" type="button" onclick="closeQuickQuota()" aria-label="Fechar">
                <i data-lucide="x" style="width:16px;height:16px"></i>
            </button>
        </div>
        <div class="quota-body" id="quota-body">
            <div class="modal-empty">Selecione um associado primeiro.</div>
        </div>
        <div class="quota-footer" id="quota-footer" hidden>
            <button class="btn-small danger" id="quota-delete-btn" type="button" onclick="deleteQuickQuota()" hidden>
                <i class="ph-duotone ph-trash"></i>
                Remover limite
            </button>
            <div style="display:flex;gap:.4rem;margin-left:auto">
                <button class="btn-small" type="button" onclick="closeQuickQuota()">Cancelar</button>
                <button class="btn-small primary" id="quota-save-btn" type="button" onclick="saveQuickQuota()">
                    <i data-lucide="save"></i>
                    Salvar limite
                </button>
            </div>
        </div>
    </div>
</div>

{{-- Toast root --}}
<div id="toast-root"></div>

{{-- ─────────────── MODAL EDITAR ENTREGA (mantido) ──────────────── --}}
<div class="modal-overlay" id="modal-edit" aria-hidden="true">
    <div class="modal-box reg-edit-box" role="dialog" aria-modal="true" aria-labelledby="reg-edit-title">
        <div class="modal-header">
            <div class="reg-sheet-title-wrap">
                <span class="reg-sheet-title-icon blue" aria-hidden="true">
                    <i class="ph-duotone ph-pencil-simple"></i>
                </span>
                <div>
                    <span class="modal-title" id="reg-edit-title">Editar entrega</span>
                    <div class="reg-sheet-subtitle">Ajuste os dados do registro</div>
                </div>
            </div>
            <button class="modal-close" onclick="closeModal('edit')" aria-label="Fechar">
                <i class="ph-duotone ph-x"></i>
            </button>
        </div>

        <div class="reg-edit-body register-sheet-scroll">
            <div class="reg-edit-context">
                <span class="reg-edit-context-icon" aria-hidden="true"><i class="ph-duotone ph-package"></i></span>
                <div><strong id="edit-context-product">Produto</strong><small id="edit-context-associate">Associado</small></div>
            </div>

            <div>
                <label class="field-label">Quantidade <span id="edit-unit-lbl"></span></label>
                <input class="field-input reg-number-input" type="number" id="edit-qty" min="0.001" step="0.001">
            </div>

            <div>
                <label class="field-label">Data da entrega</label>
                <input class="field-input reg-date-input" type="date" id="edit-date">
            </div>

            <div>
                <label class="field-label">Qualidade</label>
                <div class="quality-group" id="edit-quality-pills">
                    <button type="button" class="q-pill active" data-q="A">A</button>
                    <button type="button" class="q-pill" data-q="B">B</button>
                    <button type="button" class="q-pill" data-q="C">C</button>
                </div>
            </div>

            <div>
                <label class="field-label" for="edit-notes">Observações <span id="edit-notes-count">0/1000</span></label>
                <textarea class="field-input reg-edit-notes" id="edit-notes" rows="4" maxlength="1000" placeholder="Registre substituições, condições do produto ou outras informações úteis."></textarea>
                <div class="reg-edit-note-actions">
                    <small>As observações ficam visíveis no histórico da entrega.</small>
                    <button type="button" onclick="clearRegisterEditNotes()">Limpar</button>
                </div>
            </div>

            <div class="reg-edit-warning" id="edit-quantity-warning" hidden role="status" aria-live="polite"></div>
            <div class="reg-edit-linked" id="edit-linked-summary" hidden></div>
        </div>

        <div class="reg-edit-footer">
            <button type="button" class="reg-sheet-action secondary" onclick="closeModal('edit')">
                Cancelar
            </button>
            <button type="button" class="reg-sheet-action primary" id="edit-save-btn" onclick="saveEdit()">
                <i class="ph-duotone ph-floppy-disk"></i>
                Salvar alterações
            </button>
        </div>
    </div>
</div>


<style id="register-mobile-sheet-system-v3">
/* =====================================================================
   Sheets, calendário, confirmação e viewport móvel
   ===================================================================== */

/*
 * Os sheets ficam fora de .reg-page no DOM. Portanto, repetimos aqui
 * a mesma paleta usada na project-deliveries para que calendário,
 * confirmação, cota, edição e distribuição herdem as cores corretas.
 */
.reg-page,
.modal-overlay,
.dist-summary-overlay,
#dm-overlay,
#delivery-notes-overlay {
    --rv-green: var(--ui-color-primary);
    --rv-green-soft: var(--ui-color-primary-soft);
    --rv-blue: var(--ui-color-info);
    --rv-blue-soft: var(--ui-color-info-soft);
    --rv-sky: var(--ui-color-info);
    --rv-sky-soft: var(--ui-color-info-soft);
    --rv-violet: var(--ui-color-primary);
    --rv-violet-soft: var(--ui-color-primary-soft);
    --rv-amber: var(--ui-color-warning);
    --rv-amber-soft: var(--ui-color-warning-soft);
    --rv-red: var(--ui-color-danger);
    --rv-red-soft: var(--ui-color-danger-soft);
    --rv-slate:#64748b;
    --rv-slate-soft:var(--ui-color-neutral-soft);
    --rv-border: var(--ui-color-border);
    --rv-border-strong: var(--ui-color-border-strong);
    --rv-text: var(--ui-color-text);
    --rv-text-2: var(--ui-color-text-secondary);
    --rv-text-3:var(--color-text-muted,#809087);
    --rv-soft: var(--ui-color-surface-soft);
}

:root {
    --reg-vv-height: 100dvh;
    --reg-vv-top: 0px;
    --reg-keyboard-height: 0px;
}

html.register-sheet-open,
body.register-sheet-open {
    overscroll-behavior-y: none !important;
}

body.register-sheet-open {
    overflow: hidden !important;
}

/* Overlay ocupa exatamente a viewport visível, inclusive com teclado. */
.modal-overlay,
.dist-summary-overlay,
#dm-overlay,
#delivery-notes-overlay {
    box-sizing: border-box;
}

body.register-sheet-open .modal-overlay.open,
body.register-sheet-open .dist-summary-overlay.open,
body.register-sheet-open #dm-overlay.dm-open,
body.register-sheet-open #delivery-notes-overlay.open {
    top: var(--reg-vv-top) !important;
    bottom: auto !important;
    height: var(--reg-vv-height) !important;
    max-height: var(--reg-vv-height) !important;
    overscroll-behavior: none !important;
}

/* Somente o conteúdo interno deve rolar. */
.modal-box,
.quota-modal-box,
.dist-summary-box,
.reg-calendar-box,
.reg-edit-box {
    display: flex !important;
    flex-direction: column !important;
    min-height: 0 !important;
    overflow: hidden !important;
}

.modal-header,
.product-modal-actions,
.quota-footer,
.reg-edit-footer,
.dist-summary-head,
.reg-calendar-head,
.reg-calendar-footer {
    flex: 0 0 auto !important;
}

.modal-list,
.quota-body,
.reg-edit-body,
.dist-summary-body,
.reg-calendar-body,
.register-sheet-scroll,
#dm-overlay .dm-body {
    min-height: 0 !important;
    overflow-y: auto !important;
    overscroll-behavior: contain !important;
    -webkit-overflow-scrolling: touch;
    scrollbar-width: none;
}

.modal-list::-webkit-scrollbar,
.quota-body::-webkit-scrollbar,
.reg-edit-body::-webkit-scrollbar,
.dist-summary-body::-webkit-scrollbar,
.reg-calendar-body::-webkit-scrollbar,
.register-sheet-scroll::-webkit-scrollbar,
#dm-overlay .dm-body::-webkit-scrollbar {
    width: 0;
    height: 0;
}

/* Entrada do overlay e do sheet. */
.modal-overlay.open,
.dist-summary-overlay.open {
    animation: reg-overlay-fade .16s ease both;
}

.modal-overlay.open .modal-box,
.dist-summary-overlay.open .dist-summary-box,
#dm-overlay.dm-open .dm-box,
#delivery-notes-overlay.open > :first-child {
    animation: reg-sheet-enter .24s cubic-bezier(.22,.78,.24,1) both;
    transform-origin: bottom center;
}

@keyframes reg-overlay-fade {
    from { opacity: 0; }
    to { opacity: 1; }
}

@keyframes reg-sheet-enter {
    from {
        opacity: .72;
        transform: translateY(22px) scale(.992);
    }
    to {
        opacity: 1;
        transform: translateY(0) scale(1);
    }
}

/* ---------- Custom confirm ---------- */

.register-confirm-overlay {
    z-index: 410000 !important;
    place-items: center !important;
    padding: 1rem !important;
}

.register-confirm-box {
    width: min(430px, 100%) !important;
    border-radius: 16px !important;
}

.register-confirm-head {
    display: grid;
    grid-template-columns: auto minmax(0,1fr);
    gap: .58rem;
    align-items: start;
    padding: .78rem;
}

.register-confirm-icon {
    display: inline-flex;
    width: 42px;
    height: 42px;
    align-items: center;
    justify-content: center;
    border-radius: 11px;
    background: var(--rv-blue-soft);
    color: var(--rv-blue);
}

.register-confirm-icon .ph-duotone {
    font-size: 21px !important;
}

.register-confirm-box.danger .register-confirm-icon {
    background: var(--rv-red-soft);
    color: var(--rv-red);
}

.register-confirm-box.success .register-confirm-icon {
    background: var(--rv-green-soft);
    color: var(--rv-green);
}

.register-confirm-copy {
    min-width: 0;
}

.register-confirm-copy strong {
    display: block;
    color: var(--rv-text);
    font-size: .82rem;
    font-weight:700;
}

.register-confirm-copy p {
    margin: .13rem 0 0;
    color: var(--rv-text-2);
    font-size:.75rem;
    line-height: 1.48;
}

.register-confirm-challenge {
    display:grid;
    gap:.3rem;
    margin:0 .72rem .7rem;
    padding:.62rem;
    border:1px solid rgba(183,121,31,.2);
    border-radius:12px;
    background:var(--r-amber-soft,#fff7e8);
}
.register-confirm-challenge[hidden] {display:none!important}
.register-confirm-challenge label {color:var(--r-text-2,#52645a);font-size:.75rem;font-weight:780}
.register-confirm-challenge input {min-height:44px;padding:.55rem .65rem;border:1px solid var(--r-border,#dce7e0);border-radius:10px;background: var(--ui-color-surface);font:800 .85rem/1 system-ui;text-transform:uppercase}
.register-confirm-challenge input:focus {border-color:var(--r-green,#168a4d);outline:3px solid rgba(22,138,77,.12)}
.register-confirm-challenge small {color:var(--r-red,#c83f3f);font-size:.75rem;font-weight:750}

.register-confirm-footer {
    display: grid;
    grid-template-columns: 1fr 1fr;
    gap: .38rem;
    padding: .58rem .68rem calc(.58rem + env(safe-area-inset-bottom));
    border-top: 1px solid var(--rv-border);
    background: var(--rv-soft);
}

.register-confirm-btn {
    min-height: 42px;
    border: 1px solid var(--rv-border);
    border-radius: 10px;
    background: var(--ui-color-surface);
    color: var(--rv-text-2);
    cursor: pointer;
    font: inherit;
    font-size:.75rem;
    font-weight:700;
}

.register-confirm-btn.confirm {
    border-color: rgba(37,99,235,.16);
    background: var(--rv-blue-soft);
    color: var(--rv-blue);
}

.register-confirm-box.danger .register-confirm-btn.confirm {
    border-color: rgba(207,63,63,.16);
    background: var(--rv-red-soft);
    color: var(--rv-red);
}

.register-confirm-box.success .register-confirm-btn.confirm {
    border-color: rgba(22,138,77,.16);
    background: var(--rv-green-soft);
    color: var(--rv-green);
}

/* ---------- Todos os sheets ---------- */

.reg-sheet-title-wrap {
    display: flex;
    min-width: 0;
    align-items: center;
    gap: .44rem;
}

.reg-sheet-title-icon {
    display: inline-flex;
    width: 36px;
    height: 36px;
    flex: 0 0 36px;
    align-items: center;
    justify-content: center;
    border-radius: 10px;
}

.reg-sheet-title-icon.blue {
    background: var(--rv-blue-soft);
    color: var(--rv-blue);
}

.reg-sheet-subtitle {
    margin-top: .02rem;
    color: var(--rv-text-3);
    font-size:.75rem;
}

.reg-edit-box {
    width: min(430px, 100%) !important;
}

.reg-edit-body {
    display: grid;
    gap: .7rem;
    padding: .72rem;
}

.reg-edit-body .field-label {
    display: flex;
    align-items: baseline;
    justify-content: space-between;
    margin-bottom: .28rem;
}

.reg-edit-body #edit-unit-lbl {
    color: var(--rv-text-3);
    font-size:.75rem;
    font-weight: 760;
}

.reg-edit-body .field-input {
    margin: 0 !important;
    min-height: 44px;
}
.reg-edit-context {display:grid;grid-template-columns:36px minmax(0,1fr);gap:.5rem;align-items:center;padding:.52rem .58rem;border:1px solid var(--rv-border);border-left:3px solid var(--rv-blue);border-radius:9px;background:var(--rv-blue-soft)}
.reg-edit-context-icon {display:grid;width:34px;height:34px;place-items:center;border-radius:8px;background: var(--ui-color-surface);color:var(--rv-blue)}
.reg-edit-context strong,.reg-edit-context small {display:block;overflow:hidden;text-overflow:ellipsis;white-space:nowrap}
.reg-edit-context strong {font-size:.75rem;color:var(--rv-text)}
.reg-edit-context small {margin-top:.05rem;font-size:.75rem;color:var(--rv-text-3)}
.reg-edit-notes {min-height:92px!important;resize:vertical;line-height:1.45}
.reg-edit-note-actions {display:flex;align-items:center;justify-content:space-between;gap:.5rem;margin-top:.25rem}
.reg-edit-note-actions small {color:var(--rv-text-3);font-size:.75rem;line-height:1.35}
.reg-edit-note-actions button {padding:.12rem .2rem;border:0;background:transparent;color:var(--rv-blue);font:inherit;font-size:.75rem;font-weight:780;cursor:pointer}
.reg-edit-warning {padding:.48rem .55rem;border:1px solid rgba(200,116,8,.2);border-radius:8px;background:var(--rv-amber-soft);color:#8a5a13;font-size:.75rem;line-height:1.4}
.reg-edit-warning[hidden],.reg-edit-linked[hidden] {display:none!important}
.reg-edit-linked {padding:.45rem .55rem;border-radius:8px;background:var(--rv-soft);color:var(--rv-text-2);font-size:.75rem;line-height:1.4}

.reg-number-input {
    font-weight:700 !important;
    font-variant-numeric: tabular-nums;
}

.reg-edit-body .quality-group {
    display: grid;
    grid-template-columns: repeat(3, minmax(0,1fr));
    gap: .35rem;
    margin: 0 !important;
}

.reg-edit-footer {
    display: grid;
    grid-template-columns: minmax(105px,.7fr) minmax(160px,1fr);
    gap: .4rem;
    padding: .58rem .68rem calc(.58rem + env(safe-area-inset-bottom));
    border-top: 1px solid var(--rv-border);
    background: var(--ui-color-surface);
}

.reg-sheet-action {
    display: inline-flex;
    min-height: 43px;
    align-items: center;
    justify-content: center;
    gap: .28rem;
    border: 1px solid var(--rv-border);
    border-radius: 10px;
    background: var(--ui-color-surface);
    color: var(--rv-text-2);
    cursor: pointer;
    font: inherit;
    font-size:.75rem;
    font-weight:700;
}

.reg-sheet-action.primary {
    border-color: rgba(37,99,235,.16);
    background: var(--rv-blue-soft);
    color: var(--rv-blue);
}

/* Produto/cota: ações maiores e realmente tocáveis. */
.mi-quota-edit {
    width: 38px !important;
    min-width: 38px !important;
    height: 38px !important;
    min-height: 38px !important;
    padding: 0 !important;
    border-radius: 10px !important;
}

.mi-quota-edit .ph-duotone,
.mi-quota-edit i {
    font-size: 16px !important;
}

.product-modal-actions .btn-small,
.quota-footer .btn-small {
    min-height: 40px !important;
    padding: .42rem .62rem !important;
    border-radius: 10px !important;
    font-size:.75rem !important;
    font-weight:700 !important;
}

.quota-footer {
    gap: .42rem !important;
    padding: .56rem .62rem calc(.56rem + env(safe-area-inset-bottom)) !important;
}

.quota-footer > div {
    display: grid !important;
    grid-template-columns: minmax(92px,.7fr) minmax(130px,1fr);
    gap: .4rem !important;
    flex: 1 1 auto;
    margin-left: 0 !important;
}

.quota-footer #quota-delete-btn {
    flex: 0 0 auto;
}

/* ---------- Calendário premium ---------- */

.reg-calendar-box {
    width: min(455px, 100%) !important;
    max-height: min(92dvh, 760px) !important;
    border-radius: 17px !important;
}

.reg-calendar-head {
    min-height: 64px;
    padding: .62rem .68rem !important;
    background:
        radial-gradient(circle at 100% 0, rgba(200,116,8,.10), transparent 13rem),
        linear-gradient(180deg,var(--rv-soft),var(--ui-color-surface)) !important;
}

.reg-calendar-icon {
    width: 40px !important;
    height: 40px !important;
    border-radius: 11px !important;
}

.reg-calendar-body {
    padding: .62rem;
    background: var(--ui-color-surface);
}

.reg-calendar-selection {
    display: grid;
    grid-template-columns: auto minmax(0,1fr);
    gap: .48rem;
    align-items: center;
    margin-bottom: .5rem;
    padding: .48rem .54rem;
    border: 1px solid rgba(200,116,8,.15);
    border-radius: 11px;
    background: linear-gradient(90deg,var(--rv-amber-soft),var(--ui-color-surface) 82%);
}

.reg-calendar-selection-icon {
    display: inline-flex;
    width: 34px;
    height: 34px;
    align-items: center;
    justify-content: center;
    border-radius: 9px;
    background: var(--ui-color-surface);
    color: var(--rv-amber);
}

.reg-calendar-selection small {
    display: block;
    color: var(--rv-text-3);
    font-size:.75rem;
    font-weight: 740;
}

.reg-calendar-selection strong {
    display: block;
    margin-top: .02rem;
    color: var(--rv-text);
    font-size: .82rem;
    font-weight:700;
    font-variant-numeric: tabular-nums;
}

.reg-calendar-manual {
    padding: 0 !important;
    border: 0 !important;
    background: transparent !important;
}

.reg-calendar-input-wrap {
    min-height: 45px !important;
    padding: .25rem .3rem .25rem .56rem !important;
    border-radius: 11px !important;
}

#calendar-manual-input {
    font-size: .96rem !important;
    font-weight:700 !important;
}

.reg-calendar-use-btn {
    width: 36px !important;
    height: 36px !important;
    border-radius: 9px !important;
}

.reg-calendar-month-card {
    margin-top: .58rem;
    padding: .42rem .42rem .46rem;
    border: 1px solid var(--rv-border);
    border-radius: 13px;
    background: var(--rv-soft);
}

.reg-calendar-nav {
    padding: .08rem .05rem .42rem !important;
}

.reg-calendar-nav strong {
    font-size: .8rem !important;
    font-weight:700 !important;
}

.reg-calendar-nav-btn {
    width: 37px !important;
    height: 37px !important;
    border-radius: 10px !important;
    background: var(--ui-color-surface) !important;
}

.reg-calendar-weekdays,
.reg-calendar-grid {
    gap: .28rem !important;
    padding: 0 !important;
}

.reg-calendar-weekdays {
    margin-bottom: .22rem !important;
}

.reg-calendar-weekdays span {
    padding: .2rem 0 !important;
    font-size:.75rem !important;
}

.reg-calendar-day {
    min-height: 40px;
    aspect-ratio: 1;
    border-radius: 10px !important;
    background: var(--ui-color-surface) !important;
    font-size:.75rem !important;
    font-weight: 790 !important;
}

.reg-calendar-day:hover,
.reg-calendar-day:focus-visible,
.reg-calendar-day.cursor {
    border-color: rgba(200,116,8,.22) !important;
    background: var(--rv-amber-soft) !important;
    color: var(--rv-amber) !important;
    box-shadow: 0 0 0 2px rgba(200,116,8,.045);
}

.reg-calendar-day.selected {
    border-color: var(--rv-amber) !important;
    background: var(--rv-amber) !important;
    color: #fff !important;
    box-shadow: 0 5px 12px rgba(200,116,8,.18);
}

.reg-calendar-day.today:not(.selected)::after {
    background: var(--rv-blue) !important;
}

.reg-calendar-footer {
    min-height: 52px;
    padding: .48rem .62rem calc(.48rem + env(safe-area-inset-bottom)) !important;
    background: linear-gradient(180deg,var(--ui-color-surface),var(--rv-soft)) !important;
}

/* ---------- Detalhamento de distribuições ---------- */

.dist-summary-box {
    display: flex !important;
    flex-direction: column !important;
    width: min(520px, 100%) !important;
    max-height: min(86dvh, 680px) !important;
    overflow: hidden !important;
    border-radius: 16px !important;
}

.dist-summary-head {
    min-height: 60px;
    display: grid !important;
    grid-template-columns: minmax(0,1fr) auto !important;
    align-items: center !important;
    gap: .5rem !important;
    padding: .58rem .64rem !important;
}

.dist-summary-head-main {
    display: grid;
    min-width: 0;
    grid-template-columns: auto minmax(0,1fr);
    gap: .45rem;
    align-items: center;
}

.dist-summary-head-icon {
    display: inline-flex;
    width: 38px;
    height: 38px;
    align-items: center;
    justify-content: center;
    border-radius: 10px;
    background: var(--rv-violet-soft);
    color: var(--rv-violet);
}

.dist-summary-head-icon .ph-duotone {
    font-size: 18px !important;
}

.dist-summary-close {
    width: 34px !important;
    height: 34px !important;
    display: inline-flex !important;
    align-items: center;
    justify-content: center;
    border: 1px solid var(--rv-border) !important;
    border-radius: 9px !important;
    background: var(--ui-color-surface) !important;
}

.dist-summary-body {
    flex: 1 1 auto;
    display: grid !important;
    align-content: start;
    gap: .48rem !important;
    padding: .56rem !important;
    background: var(--rv-soft);
}

.dist-summary-overview {
    display: grid;
    grid-template-columns: repeat(3,minmax(0,1fr));
    gap: .34rem;
    padding: .44rem;
    border: 1px solid var(--rv-border);
    border-radius: 11px;
    background: var(--ui-color-surface);
}

.dist-summary-metric {
    min-width: 0;
    padding: .38rem .42rem;
    border-radius: 9px;
    background: var(--rv-soft);
}

.dist-summary-metric span {
    display: block;
    color: var(--rv-text-3);
    font-size:.75rem;
    font-weight: 730;
}

.dist-summary-metric strong {
    display: block;
    margin-top: .04rem;
    overflow: hidden;
    color: var(--rv-text);
    font-size:.75rem;
    font-weight:700;
    font-variant-numeric: tabular-nums;
    text-overflow: ellipsis;
    white-space: nowrap;
}

.dist-summary-progress {
    grid-column: 1 / -1;
    display: grid;
    grid-template-columns: minmax(0,1fr) auto;
    gap: .38rem;
    align-items: center;
}

.dist-summary-progress-track {
    height: 7px;
    overflow: hidden;
    border-radius: 999px;
    background: color-mix(in srgb,var(--rv-border) 80%,var(--ui-color-surface));
}

.dist-summary-progress-fill {
    display: block;
    height: 100%;
    border-radius: inherit;
    background: var(--rv-violet);
}

.dist-summary-progress-fill.complete {
    background: var(--rv-green);
}

.dist-summary-progress-fill.over {
    background: var(--rv-red);
}

.dist-summary-progress strong {
    color: var(--rv-text-2);
    font-size:.75rem;
    font-weight:700;
}

.dist-summary-list {
    display: grid;
    gap: .34rem;
}

.dist-summary-row {
    display: grid !important;
    grid-template-columns: auto minmax(0,1fr) auto !important;
    gap: .45rem !important;
    align-items: center !important;
    padding: .48rem .5rem !important;
    border: 1px solid var(--rv-border) !important;
    border-radius: 10px !important;
    background: var(--ui-color-surface) !important;
}

.dist-summary-row-icon {
    display: inline-flex;
    width: 32px;
    height: 32px;
    align-items: center;
    justify-content: center;
    border-radius: 9px;
    background: var(--rv-blue-soft);
    color: var(--rv-blue);
}

.dist-summary-row-icon .ph-duotone {
    font-size: 15px !important;
}

.dist-summary-row-main {
    min-width: 0;
}

.dist-summary-row-main strong {
    display: block;
    overflow: hidden;
    color: var(--rv-text);
    font-size:.75rem;
    font-weight:700;
    text-overflow: ellipsis;
    white-space: nowrap;
}

.dist-summary-row-main small {
    display: block;
    margin-top: .04rem;
    color: var(--rv-text-3);
    font-size:.75rem;
}

.dist-summary-row-values {
    min-width: 0;
    text-align: right;
}

.dist-summary-row-values strong {
    display: block;
    color: var(--rv-text);
    font-size:.75rem;
    font-weight:700;
    font-variant-numeric: tabular-nums;
}

.dist-summary-row-values small {
    display: block;
    margin-top: .04rem;
    color: var(--rv-green);
    font-size:.75rem;
    font-weight: 760;
}

/* ---------- Mobile ---------- */

@media(max-width:767px) {
    .modal-overlay,
    .dist-summary-overlay,
    #dm-overlay,
    #delivery-notes-overlay {
        align-items: flex-end !important;
        justify-content: center !important;
        padding: 0 !important;
    }

    .modal-box,
    .quota-modal-box,
    .reg-calendar-box,
    .reg-edit-box,
    .dist-summary-box,
    #dm-overlay .dm-box,
    #delivery-notes-overlay > :first-child {
        width: 100% !important;
        max-width: none !important;
        margin: 0 !important;
        border-right: 0 !important;
        border-bottom: 0 !important;
        border-left: 0 !important;
        border-radius: 18px 18px 0 0 !important;
        max-height: calc(var(--reg-vv-height) - 8px) !important;
    }

    body.register-keyboard-visible .modal-box,
    body.register-keyboard-visible .quota-modal-box,
    body.register-keyboard-visible .reg-calendar-box,
    body.register-keyboard-visible .reg-edit-box,
    body.register-keyboard-visible .dist-summary-box,
    body.register-keyboard-visible #dm-overlay .dm-box,
    body.register-keyboard-visible #delivery-notes-overlay > :first-child {
        max-height: var(--reg-vv-height) !important;
        border-radius: 14px 14px 0 0 !important;
    }

    .product-modal-actions {
        grid-template-columns: 46px minmax(0,1fr) !important;
        gap: .38rem !important;
        padding: .46rem .52rem !important;
    }

    .product-modal-actions .btn-small {
        min-height: 44px !important;
    }

    #refresh-products-btn {
        width: 46px !important;
        min-width: 46px !important;
        height: 44px !important;
    }

    #add-product-limit-btn {
        font-size:.75rem !important;
    }

    .product-limit-item {
        min-height: 62px !important;
        padding: .48rem .52rem !important;
    }

    .product-limit-item .mi-quota-edit {
        width: 42px !important;
        min-width: 42px !important;
        height: 42px !important;
        min-height: 42px !important;
    }

    .quota-footer {
        display: grid !important;
        grid-template-columns: 1fr !important;
    }

    .quota-footer #quota-delete-btn {
        width: 100% !important;
        min-height: 44px !important;
    }

    .quota-footer > div {
        width: 100%;
        grid-template-columns: 1fr 1.35fr !important;
    }

    .quota-footer .btn-small {
        min-height: 44px !important;
        font-size:.75rem !important;
    }

    .reg-edit-footer {
        grid-template-columns: 1fr 1.35fr;
    }

    .reg-edit-footer .reg-sheet-action {
        min-height: 45px;
    }

    .reg-calendar-box {
        max-height: calc(var(--reg-vv-height) - 4px) !important;
    }

    .reg-calendar-body {
        padding: .54rem;
    }

    .reg-calendar-month-card {
        margin-top: .5rem;
    }

    .reg-calendar-day {
        min-height: 39px;
    }

    .reg-calendar-shortcut {
        display: none !important;
    }

    .dist-summary-box {
        max-height: min(calc(var(--reg-vv-height) - 6px), 78dvh) !important;
    }

    .dist-summary-overview {
        grid-template-columns: repeat(3,minmax(0,1fr));
    }

    .dist-summary-metric {
        padding: .34rem .3rem;
    }

    .dist-summary-metric span {
        font-size:.75rem;
    }

    .dist-summary-metric strong {
        font-size:.75rem;
    }

    .register-confirm-overlay {
        align-items: flex-end !important;
        padding: 0 !important;
    }

    .register-confirm-box {
        width: 100% !important;
        max-width: none !important;
        border-radius: 18px 18px 0 0 !important;
    }

    .register-confirm-btn {
        min-height: 45px;
    }
}

@media(max-width:380px) {
    .reg-calendar-body {
        padding: .46rem;
    }

    .reg-calendar-day {
        min-height: 36px;
        font-size:.75rem !important;
    }

    .dist-summary-overview {
        grid-template-columns: 1fr 1fr;
    }

    .dist-summary-progress {
        grid-column: 1 / -1;
    }

    .dist-summary-metric:nth-child(3) {
        grid-column: 1 / -1;
    }
}

@media(prefers-reduced-motion:reduce) {
    .modal-overlay.open,
    .dist-summary-overlay.open,
    .modal-overlay.open .modal-box,
    .dist-summary-overlay.open .dist-summary-box,
    #dm-overlay.dm-open .dm-box,
    #delivery-notes-overlay.open > :first-child {
        animation: none !important;
    }
}
</style>

<style id="register-product-substitution-styles">
.product-substitution-trigger {
    display:inline-flex;
    width:38px;
    min-width:38px;
    height:38px;
    align-items:center;
    justify-content:center;
    border:1px solid rgba(124,58,237,.18);
    border-radius:10px;
    background:var(--r-violet-soft,#f4f0ff);
    color:var(--r-violet,#7c3aed);
    cursor:pointer;
}
.product-substitution-trigger[hidden] {display:none!important}
.product-substitution-trigger:hover,
.product-substitution-trigger:focus-visible {border-color:currentColor;outline:none}
.product-substitution-trigger.applied {border-color:rgba(22,138,77,.22);background:var(--r-green-soft,#eaf8ef);color:var(--r-green,#168a4d)}
.product-substitution-trigger i {font-size:18px;line-height:1}
.product-substitution-meta {color:var(--r-green,#168a4d)!important;font-weight:700}
.product-substitution-box {width:min(720px,calc(100vw - 1rem));max-height:min(90dvh,820px)}
.product-substitution-heading {display:flex;min-width:0;gap:.48rem;align-items:center}
.product-substitution-heading-icon {display:inline-flex;width:34px;height:34px;align-items:center;justify-content:center;border-radius:9px;background:var(--r-violet-soft,#f4f0ff);color:var(--r-violet,#7c3aed)}
.product-substitution-heading-icon i {font-size:18px}
.product-substitution-body {display:grid;grid-auto-rows:max-content;align-content:start;gap:.62rem;padding:.7rem}
.product-substitution-notice {display:grid;grid-template-columns:auto minmax(0,1fr);gap:.4rem;align-items:start;padding:.52rem .58rem;border:1px solid rgba(2,132,199,.14);border-radius:10px;background:var(--r-sky-soft,#edf8fe);color:var(--r-text-2,#52645a);font-size:.75rem;line-height:1.45}
.product-substitution-notice i {color:var(--r-sky,#0284c7);font-size:17px}
.product-substitution-target {display:grid;grid-template-columns:minmax(0,1fr) auto;gap:.12rem .5rem;padding:.55rem .62rem;border:1px solid var(--r-border,#dce7e0);border-left:3px solid var(--r-violet,#7c3aed);border-radius:10px;background: var(--ui-color-surface)}
.product-substitution-target span {grid-column:1/-1;color:var(--r-text-3,#809087);font-size:.75rem;font-weight:760;text-transform:uppercase}
.product-substitution-target strong {min-width:0;overflow:hidden;color:var(--r-text,#102018);font-size:.76rem;text-overflow:ellipsis;white-space:nowrap}
.product-substitution-target small {color:var(--r-violet,#7c3aed);font-size:.75rem;font-weight:780}
.product-substitution-field {display:grid;gap:.24rem;color:var(--r-text-2,#52645a);font-size:.75rem;font-weight:750}
.product-substitution-field[hidden] {display:none!important}
.product-substitution-field small {color:var(--r-text-3,#809087);font-size:.75rem;font-weight:500;line-height:1.4}
.product-substitution-advanced-toggle {display:flex;align-items:flex-start;gap:.48rem;padding:.5rem .58rem;border:1px solid var(--r-border,#dce7e0);border-radius:10px;background: var(--ui-color-surface);cursor:pointer}
.product-substitution-advanced-toggle input {width:16px;height:16px;margin:.08rem 0 0;accent-color:var(--r-violet,#7c3aed)}
.product-substitution-advanced-toggle span {display:grid;gap:.08rem}
.product-substitution-advanced-toggle strong {color:var(--r-text,#102018);font-size:.75rem}
.product-substitution-advanced-toggle small {color:var(--r-text-3,#809087);font-size:.75rem;line-height:1.35}
.product-substitution-picker {display:grid;min-height:0;gap:.35rem}
.product-substitution-list {display:grid;max-height:220px;gap:.24rem;overflow-y:auto;overscroll-behavior:contain}
.product-substitution-item {display:grid;width:100%;grid-template-columns:auto minmax(0,1fr) auto;gap:.46rem;align-items:center;padding:.48rem .54rem;border:1px solid var(--r-border,#dce7e0);border-radius:9px;background: var(--ui-color-surface);color:var(--r-text,#102018);cursor:pointer;text-align:left}
.product-substitution-item:hover,
.product-substitution-item.selected {border-color:rgba(124,58,237,.32);background:linear-gradient(90deg,var(--r-violet-soft,#f4f0ff),var(--ui-color-surface) 76%)}
.product-substitution-item-icon {display:inline-flex;width:32px;height:32px;align-items:center;justify-content:center;border-radius:8px;background:var(--r-violet-soft,#f4f0ff);color:var(--r-violet,#7c3aed);font-size:.75rem;font-weight:700}
.product-substitution-item-copy {display:grid;min-width:0;gap:.08rem}
.product-substitution-item-copy strong {overflow:hidden;font-size:.75rem;text-overflow:ellipsis;white-space:nowrap}
.product-substitution-item-copy small {color:var(--r-text-3,#809087);font-size:.75rem}
.product-substitution-price {color:var(--r-green,#168a4d);font-size:.75rem;font-weight:700;white-space:nowrap}
.product-substitution-empty {padding:.8rem;border:1px dashed var(--r-border,#dce7e0);border-radius:9px;color:var(--r-text-3,#809087);font-size:.75rem;text-align:center}
.product-substitution-calculation {display:grid;gap:.48rem;padding:.58rem;border:1px solid var(--r-border,#dce7e0);border-radius:10px;background:var(--r-soft,#f8faf9)}
.product-substitution-equation {min-height:34px;padding:.44rem .5rem;border-radius:8px;background: var(--ui-color-surface);color:var(--r-text-2,#52645a);font-size:.75rem;line-height:1.45}
.product-substitution-result {display:grid;gap:.12rem;padding:.52rem .56rem;border-radius:9px;background:var(--r-green-soft,#eaf8ef);color:var(--r-green,#168a4d)}
.product-substitution-result strong {font-size:.8rem}
.product-substitution-result span {font-size:.75rem;line-height:1.4}
.product-substitution-result.warning {background:var(--r-amber-soft,#fff7e8);color:var(--r-amber,#c87408)}
.product-substitution-footer {display:grid;flex:0 0 auto;grid-template-columns:1fr minmax(190px,1.35fr);gap:.4rem;padding:.52rem .62rem;border-top:1px solid var(--r-border,#dce7e0);background: var(--ui-color-surface)}
.product-substitution-footer .reg-sheet-action {min-height:42px}
@media(max-width:767px) {
    .product-substitution-trigger {width:36px;min-width:36px;height:36px}
    .product-substitution-box {width:100%;max-width:none;height:auto!important;max-height:min(90dvh,calc(var(--reg-vv-height,100dvh) - 4px))!important;border-right:0;border-bottom:0;border-left:0;border-radius:18px 18px 0 0!important}
    .product-substitution-body {flex:0 1 auto;grid-auto-rows:max-content;align-content:start;padding:.54rem}
    .product-substitution-list {max-height:min(32dvh,280px)}
    .product-substitution-item {min-height:50px}
    .product-substitution-footer {grid-template-columns:1fr 1.45fr;padding-bottom:calc(.52rem + env(safe-area-inset-bottom))}
}
</style>

<style id="register-campo-workbench">
/* Sinorb Campo | Registro de entregas — workbench operacional
 * Contratos Laravel, distribuicao, pagamentos e eventos permanecem no Blade.
 * Escopo: apenas a tela e os modais relacionados. Sem resets globais.
 */
.reg-page,.modal-overlay,.dist-summary-overlay,#toast-root,#dm-overlay,#delivery-notes-overlay {
  --cw-canvas:#f4f4ef;--cw-surface: var(--ui-color-surface);--cw-muted-surface:#f7f8f3;
  --cw-raised:#fffefb;--cw-border: var(--ui-color-border);--cw-border-strong: var(--ui-color-border-strong);
  --cw-ink:#202b24;--cw-secondary:#596a5e;--cw-muted: var(--ui-color-text-muted);
  --cw-forest:#173c2e;--cw-lime:#cfe866;--cw-accent-ink:#173c2e;
  --cw-green: var(--ui-color-primary);--cw-green-soft: var(--ui-color-primary-soft);
  --cw-amber: var(--ui-color-warning);--cw-amber-soft: var(--ui-color-warning-soft);
  --cw-blue: var(--ui-color-info);--cw-blue-soft: var(--ui-color-info-soft);
  --cw-red: var(--ui-color-danger);--cw-red-soft: var(--ui-color-danger-soft);
  --cw-gray:#6c7871;--cw-gray-soft:#f1f3ef;
  --cw-shadow:0 2px 12px rgba(22,43,30,.035);
  --cw-ease:cubic-bezier(.2,.75,.25,1);
  /* Aliases usados pelos estilos legados e por templates dinamicos. */
  --r-green: var(--ui-color-primary);--r-green-soft: var(--ui-color-primary-soft);
  --r-blue: var(--ui-color-info);--r-blue-soft: var(--ui-color-info-soft);
  --r-sky: var(--ui-color-info);--r-sky-soft: var(--ui-color-info-soft);
  --r-violet: var(--ui-color-primary);--r-violet-soft: var(--ui-color-primary-soft);
  --r-amber: var(--ui-color-warning);--r-amber-soft: var(--ui-color-warning-soft);
  --r-red: var(--ui-color-danger);--r-red-soft: var(--ui-color-danger-soft);
  --r-slate:var(--cw-gray);--r-slate-soft:var(--cw-gray-soft);
  --r-text: var(--ui-color-text);--r-text-2: var(--ui-color-text-secondary);--r-text-3:var(--cw-muted);
  --r-surface: var(--ui-color-surface);--r-soft: var(--ui-color-surface-soft);
  --r-border: var(--ui-color-border);--r-border-2: var(--ui-color-border-strong);
  --rv-green: var(--ui-color-primary);--rv-green-soft: var(--ui-color-primary-soft);
  --rv-blue: var(--ui-color-info);--rv-blue-soft: var(--ui-color-info-soft);
  --rv-sky: var(--ui-color-info);--rv-sky-soft: var(--ui-color-info-soft);
  --rv-violet: var(--ui-color-primary);--rv-violet-soft: var(--ui-color-primary-soft);
  --rv-amber: var(--ui-color-warning);--rv-amber-soft: var(--ui-color-warning-soft);
  --rv-red: var(--ui-color-danger);--rv-red-soft: var(--ui-color-danger-soft);
  --rv-slate:var(--cw-gray);--rv-slate-soft:var(--cw-gray-soft);
  --rv-text: var(--ui-color-text);--rv-text-2: var(--ui-color-text-secondary);--rv-text-3:var(--cw-muted);
  --rv-border: var(--ui-color-border);--rv-border-strong: var(--ui-color-border-strong);
  --rv-soft: var(--ui-color-surface-soft);
  --color-bg: var(--ui-color-canvas);--color-surface: var(--ui-color-surface);
  --color-surface-soft: var(--ui-color-surface-soft);--color-text: var(--ui-color-text);
  --color-text-secondary: var(--ui-color-text-secondary);--color-text-muted: var(--ui-color-text-muted);
  --color-border: var(--ui-color-border);--color-border-strong: var(--ui-color-border-strong);
  --color-primary:var(--cw-forest);--color-primary-dark:var(--cw-forest);
  --color-danger:var(--cw-red);--color-success:var(--cw-green);
  color:var(--cw-ink);
}
[data-theme='dark'] :is(.reg-page,.modal-overlay,.dist-summary-overlay,#toast-root,#dm-overlay,#delivery-notes-overlay) {
  --cw-canvas: var(--ui-color-canvas);
  --cw-surface: var(--ui-color-surface);
  --cw-raised: var(--ui-color-surface-soft);
  --cw-muted-surface: var(--ui-color-surface-soft);
  --cw-border: var(--ui-color-border);
  --cw-border-strong: var(--ui-color-border-strong);
  --cw-ink: var(--ui-color-text);
  --cw-secondary: var(--ui-color-text-secondary);
  --cw-muted: var(--ui-color-text-muted);
  --cw-forest: var(--ui-color-primary);
  --cw-lime: var(--theme-accent, var(--ui-color-accent));
  --cw-accent-ink: var(--theme-on-accent, var(--ui-color-text));
  --cw-green: var(--ui-color-primary);
  --cw-green-soft: var(--ui-color-primary-soft);
  --cw-amber: var(--ui-color-warning);
  --cw-amber-soft: var(--ui-color-warning-soft);
  --cw-blue: var(--ui-color-info);
  --cw-blue-soft: var(--ui-color-info-soft);
  --cw-red: var(--ui-color-danger);
  --cw-red-soft: var(--ui-color-danger-soft);
  --cw-gray: var(--ui-color-text-secondary);
  --cw-gray-soft: var(--ui-color-surface-soft);
  --cw-shadow: var(--ui-shadow-md);
  color-scheme: dark;
}
.reg-page {grid-column:1/-1!important;min-width:0;max-width:var(--app-workspace-max,1760px)!important;
  width:100%!important;margin:0 auto!important;padding:0 0 clamp(18px,3vw,40px)!important;
  display:grid!important;grid-template-columns:minmax(328px,390px) minmax(0,1fr)!important;
  align-items:start!important;gap:clamp(12px,1.35vw,20px)!important;color:var(--cw-ink)!important;
}
.reg-page [hidden],.modal-overlay [hidden],.dist-summary-overlay [hidden] {display:none!important}
.reg-page :is(button,a,input,select,textarea,[role='button']),
.modal-overlay :is(button,input,select,textarea),.dist-summary-overlay button {
  -webkit-tap-highlight-color:transparent;
}
.reg-page :is(button,a,input,select,textarea,[role='button']):focus-visible,
.modal-overlay :is(button,input,select,textarea,[role='button']):focus-visible,
.dist-summary-overlay button:focus-visible {
  outline:2px solid var(--cw-blue)!important;outline-offset:2px!important;
}
.reg-page :is(button,input,select,textarea),.modal-overlay :is(button,input,select,textarea) {font-family:inherit}
.reg-visually-hidden {position:absolute;width:1px;height:1px;overflow:hidden;clip:rect(0,0,0,0);white-space:nowrap}
/* Contexto de projeto ocupa toda a largura. */
.reg-page .reg-context {grid-column:1/-1;grid-row:1;min-width:0;display:flex;align-items:center;
  gap:clamp(10px,1.5vw,22px);padding:12px 16px;border:1px solid var(--cw-border);
  border-radius:16px;background:var(--cw-surface);box-shadow:var(--cw-shadow);
}
.reg-context-kicker {display:inline-flex;gap:8px;align-items:center;flex:0 0 auto;
  color:var(--cw-secondary);font-size:10px;font-weight:700;letter-spacing:.12em;white-space:nowrap;
}
.reg-context-kicker span {display:block;width:17px;height:6px;border-radius:7px;background:var(--cw-lime)}
.reg-page .project-bar {flex:1 1 auto;min-width:0;min-height:50px!important;display:flex!important;
  align-items:center;gap:11px;padding:0!important;border:0!important;border-radius:0!important;
  background:transparent!important;box-shadow:none!important;
}
.reg-page .project-bar-icon {display:grid;width:43px;height:43px;min-width:43px;place-items:center;
  border-radius:12px;background:var(--cw-forest)!important;color:var(--cw-accent-ink)!important;
}
.reg-page .project-bar-icon .ph-duotone {font-size:19px!important;color:inherit!important}
.reg-page .project-bar-info {flex:1;min-width:0}
.reg-page .project-bar-title {font-size:clamp(14px,1.4vw,17px)!important;line-height:1.25;
  font-weight:700!important;letter-spacing:-.025em;color:var(--cw-ink)!important;
}
.reg-page .project-bar-sub {color:var(--cw-secondary)!important;font-size:12px!important;margin-top:3px}
.reg-page .project-bar-btn {min-height:40px;display:inline-flex;gap:7px;align-items:center;
  padding:8px 13px!important;border:1px solid var(--cw-border-strong)!important;
  border-radius:10px!important;background:var(--cw-raised)!important;color:var(--cw-ink)!important;
  font-size:12px!important;font-weight:770!important;transition:background .16s,border-color .16s,transform .16s;
}
.reg-page .project-bar-btn:hover {border-color:var(--cw-forest)!important;background:var(--cw-muted-surface)!important;transform:translateY(-1px)}
/* Áreas operacionais: superfícies secas, sem gradiente decorativo. */
.reg-page .entry-card,.reg-page .history-card {min-width:0;overflow:hidden;
  border:1px solid var(--cw-border)!important;border-radius:16px!important;
  background:var(--cw-surface)!important;box-shadow:var(--cw-shadow)!important;
}
.reg-page .entry-card {grid-column:1;grid-row:2;align-self:start;scroll-margin-top:84px;
  transition:box-shadow .26s var(--cw-ease),border-color .26s var(--cw-ease);
}
.reg-page .history-card {grid-column:2;grid-row:2;min-height:0!important;display:flex;flex-direction:column;
  container-type:inline-size;
}
.reg-page .card-header {background:var(--cw-surface)!important;border-bottom:1px solid var(--cw-border)!important;
  color:var(--cw-ink)!important;letter-spacing:0!important;text-transform:none!important;
  font-size:14px!important;font-weight:700!important;padding:13px 16px!important;
  min-height:60px!important;
}
.reg-page .reg-entry-title {display:flex;gap:11px;align-items:center;flex-wrap:wrap;
  border-top:3px solid var(--cw-forest)!important;
}
.reg-page .reg-section-icon {display:grid!important;width:35px!important;height:35px!important;
  place-items:center;border-radius:10px!important;background:var(--cw-muted-surface)!important;
  color:var(--cw-forest)!important;flex:none;
}
.reg-page .reg-section-icon svg,.reg-page .reg-section-icon .ph-duotone {width:18px;height:18px}
.reg-entry-hint {margin-left:auto;color:var(--cw-muted)!important;font-size:11px!important;
  font-weight:700!important;line-height:1.4!important;text-transform:none!important;letter-spacing:0!important;
}
.reg-entry-hint.ready {color:var(--cw-green)!important}
.reg-entry-hint.ready::before {content:'●';font-size:8px;margin-right:5px}
.reg-page .entry-card .card-body {display:flex!important;flex-direction:column!important;
  gap:10px!important;padding:16px!important;background:var(--cw-surface)!important;
}
/* Campos clicáveis com feedback, sem bordas duplicadas. */
.reg-page .selector-row {position:relative;display:flex!important;align-items:center;
  gap:11px!important;min-height:66px!important;padding:11px 13px!important;
  border:1px solid var(--cw-border)!important;border-radius:12px!important;
  background:var(--cw-surface)!important;color:var(--cw-ink)!important;
  cursor:pointer;transition:border-color .17s var(--cw-ease),background .17s var(--cw-ease),transform .17s var(--cw-ease),box-shadow .17s;
}
.reg-page .selector-row:hover:not(.disabled),.reg-page .selector-row:focus-visible {
  border-color:var(--cw-border-strong)!important;background:var(--cw-muted-surface)!important;
  box-shadow:0 4px 12px rgba(30,44,35,.05);transform:translateY(-1px);
}
.reg-page .selector-row.selected {border-color:color-mix(in srgb,var(--cw-green) 40%,var(--cw-border))!important;
  background:var(--cw-surface)!important;
}
.reg-page .selector-row.selected::before {content:'';position:absolute;inset:11px auto 11px 0;width:3px;
  border-radius:0 4px 4px 0;background:var(--cw-green);
}
.reg-page .selector-row.disabled {cursor:not-allowed;opacity:.6}
.reg-page .sel-icon {display:grid!important;place-items:center;width:39px!important;height:39px!important;
  border-radius:10px!important;background:var(--cw-muted-surface)!important;
  color:var(--cw-secondary)!important;flex:none;
}
.reg-page .selector-row.selected .sel-icon {background:var(--cw-green-soft)!important;color:var(--cw-green)!important}
.reg-page .sel-icon .ph-duotone {font-size:19px!important}
.reg-page .sel-label {color:var(--cw-muted)!important;font-size:10px!important;font-weight:780!important;
  letter-spacing:.04em!important;text-transform:uppercase!important;line-height:1.2;
}
.reg-page :is(.sel-value,.sel-date-display) {margin-top:4px;color:var(--cw-ink)!important;
  font-size:14px!important;line-height:1.34;font-weight:780!important;white-space:normal;overflow-wrap:anywhere;
}
.reg-page .sel-meta {margin-top:4px;color:var(--cw-secondary)!important;font-size:11px!important}
.reg-page .sel-chevron {display:grid;place-items:center;margin-left:auto;color:var(--cw-muted)!important;
  transition:transform .17s;color:var(--cw-muted);
}
.reg-page .selector-row:hover .sel-chevron {transform:translateX(2px)}
.reg-page .product-substitution-trigger {width:38px!important;min-width:38px!important;height:38px!important;
  border:1px solid var(--cw-border)!important;border-radius:10px!important;
  background:var(--cw-muted-surface)!important;color:var(--cw-blue)!important;
}
.reg-page .product-substitution-trigger:hover {border-color:var(--cw-blue)!important;background:var(--cw-blue-soft)!important}
.reg-page #entry-fields {display:grid;gap:12px;margin-top:5px!important;padding:14px!important;
  border:1px solid var(--cw-border)!important;border-radius:12px!important;
  background:var(--cw-muted-surface)!important;overflow:hidden;
}
.reg-page #entry-fields[style*='none'] {display:none!important}
.reg-page .form-divider {display:none!important}
.reg-page .form-grid {display:grid!important;grid-template-columns:minmax(0,1fr) minmax(0,1fr)!important;
  gap:12px!important;align-items:start;
}
.reg-page .form-grid>div:nth-child(3) {grid-column:1/-1!important}
.reg-page .field-label {display:block;margin:0 0 6px!important;color:var(--cw-secondary)!important;
  font-size:12px!important;font-weight:770!important;text-transform:none!important;letter-spacing:0!important;
}
.reg-page .field-input,.modal-overlay .field-input {width:100%;min-width:0;min-height:44px;
  border:1px solid var(--cw-border-strong)!important;border-radius:10px!important;
  background:var(--cw-surface)!important;color:var(--cw-ink)!important;
  box-shadow:none!important;font-size:15px!important;padding:10px 12px!important;
  outline:none!important;transition:border-color .17s,box-shadow .17s;
}
.reg-page .field-input:focus,.modal-overlay .field-input:focus {
  border-color:var(--cw-blue)!important;box-shadow:0 0 0 3px color-mix(in srgb,var(--cw-blue) 12%,transparent)!important;
}
.reg-page #f-qty {font-size:23px!important;line-height:1.2;font-weight:700!important;
  font-variant-numeric:tabular-nums;letter-spacing:-.035em;text-align:left;
}
.reg-field-hint {display:block;margin-top:5px;font-size:10px;color:var(--cw-muted);line-height:1.4}
.reg-page .quality-pills {display:flex;gap:6px!important}
.reg-page .q-pill,.modal-overlay .q-pill {min-width:0;min-height:44px!important;border:1px solid var(--cw-border)!important;
  border-radius:10px!important;background:var(--cw-surface)!important;color:var(--cw-secondary)!important;
  font-size:14px!important;font-weight:700!important;
  transition:border-color .15s,background .15s,transform .15s;
}
.reg-page .q-pill:hover,.modal-overlay .q-pill:hover {transform:translateY(-1px);border-color:var(--cw-border-strong)!important}
.reg-page .q-pill[data-q='A'].active,.modal-overlay .q-pill[data-q='A'].active {border-color:var(--cw-green)!important;background:var(--cw-green-soft)!important;color:var(--cw-green)!important}
.reg-page .q-pill[data-q='B'].active,.modal-overlay .q-pill[data-q='B'].active {border-color:var(--cw-amber)!important;background:var(--cw-amber-soft)!important;color:var(--cw-amber)!important}
.reg-page .q-pill[data-q='C'].active,.modal-overlay .q-pill[data-q='C'].active {border-color:var(--cw-red)!important;background:var(--cw-red-soft)!important;color:var(--cw-red)!important}
.reg-page .reg-notes-toggle {min-height:46px!important;border:1px solid var(--cw-border)!important;
  background:var(--cw-surface)!important;color:var(--cw-ink)!important;border-radius:10px!important;
}
.reg-page .reg-notes-toggle:hover {background:var(--cw-muted-surface)!important}
.reg-page :is(.reg-notes-toggle-icon,.reg-notes-toggle-chevron) {color:var(--cw-secondary)!important}
.reg-page .reg-notes-toggle-copy strong {color:var(--cw-ink)!important}
.reg-page .reg-notes-toggle-copy small {color:var(--cw-muted)!important}
.reg-page .reg-notes-field .field-input {min-height:86px!important;resize:vertical}
/* Ação principal só ganha destaque quando possível registrar. */
.reg-page .btn-submit {position:relative;display:flex!important;align-items:center;justify-content:center;
  width:100%!important;min-height:52px!important;margin:0!important;border:1px solid var(--cw-forest)!important;
  border-radius:11px!important;background:var(--cw-forest)!important;color:var(--cw-accent-ink)!important;
  box-shadow:none!important;font-size:14px!important;font-weight:700!important;
  transition:background .18s,opacity .18s,transform .18s,box-shadow .18s;
}
.reg-page .btn-submit:not(:disabled):hover {transform:translateY(-2px);box-shadow:0 9px 20px color-mix(in srgb,var(--cw-forest) 18%,transparent)!important}
.reg-page .btn-submit:disabled {
  background:var(--cw-muted-surface)!important;
  border-color:var(--cw-border-strong)!important;
  color:var(--cw-secondary)!important;
  opacity:1!important;
  cursor:not-allowed!important;
  filter:none;
}
.reg-page .btn-submit[aria-busy='true'] {
  pointer-events:none;
  cursor:wait!important;
  background:var(--cw-green-soft)!important;
  color:var(--cw-green)!important;
}
.reg-page #btn-submit > span, .reg-page #btn-submit > span i {color:inherit!important}
.reg-page .btn-submit[aria-busy='true']::after {content:'';width:16px;height:16px;margin-left:10px;
  border:2px solid currentColor;border-top-color:transparent;border-radius:50%;animation:cw-spinner .7s linear infinite;
}
.reg-page .entry-card.reg-saved {border-color:var(--cw-green)!important;box-shadow:0 0 0 3px color-mix(in srgb,var(--cw-green) 14%,transparent)!important}
@keyframes cw-spinner {to{transform:rotate(360deg)}}
/* Recarregar histórico sem abandonar o projeto. */
.reg-page .reg-refresh-btn {display:inline-flex;align-items:center;justify-content:center;
  width:34px;min-width:34px;height:34px;padding:0;border:1px solid var(--cw-border)!important;
  border-radius:9px!important;background:var(--cw-surface)!important;
  color:var(--cw-secondary)!important;cursor:pointer;transition:background .15s,color .15s;
}
.reg-page .reg-refresh-btn:hover {background:var(--cw-muted-surface)!important;color:var(--cw-forest)!important}
.reg-page .reg-refresh-btn:disabled {opacity:.55;cursor:wait}
.reg-page .reg-refresh-btn.is-loading i {display:inline-block;animation:cw-spinner .75s linear infinite}
/* Histórico: titulo util, ações discretas e filtro bem compacto. */
.reg-page .history-card>.reg-history-head {display:flex!important;align-items:center;justify-content:space-between;
  gap:8px;min-height:62px!important;padding:11px 16px!important;
}
.reg-page .reg-history-title {min-width:0;gap:9px!important}
.reg-page #session-list-title {min-width:0;overflow:hidden;text-overflow:ellipsis;white-space:nowrap;
  font-size:14px!important;font-weight:700!important;color:var(--cw-ink)!important;
}
.reg-page #session-count {flex:none;border:1px solid var(--cw-border)!important;
  background:var(--cw-muted-surface)!important;color:var(--cw-secondary)!important;
  font-size:11px!important;font-weight:770!important;padding:5px 8px!important;white-space:nowrap;
}
.reg-page .reg-history-head-actions {display:flex;gap:8px;align-items:center;flex:none}
.reg-page .reg-history-view-switch {padding:3px;border:1px solid var(--cw-border)!important;
  border-radius:9px;background:var(--cw-muted-surface)!important;
}
.reg-page .reg-view-btn {color:var(--cw-secondary)!important;border-radius:7px!important}
.reg-page .reg-view-btn.active {background:var(--cw-surface)!important;color:var(--cw-forest)!important;box-shadow:var(--cw-shadow)!important}
.reg-page .history-filter {display:grid!important;grid-template-columns:minmax(0,1fr) minmax(138px,185px) auto auto!important;
  gap:8px!important;align-items:center!important;padding:11px 14px!important;
  overflow:visible!important;border-bottom:1px solid var(--cw-border)!important;
  background:var(--cw-surface)!important;
}
.reg-history-search {position:relative;display:flex;align-items:center;min-width:0;min-height:43px;
  border:1px solid var(--cw-border-strong);border-radius:10px;background:var(--cw-muted-surface);
  transition:border-color .16s,box-shadow .16s,background .16s;
}
.reg-history-search:focus-within {border-color:var(--cw-blue);background:var(--cw-surface);
  box-shadow:0 0 0 3px color-mix(in srgb,var(--cw-blue) 11%,transparent);
}
.reg-history-search>i {position:absolute;left:12px;top:50%;transform:translateY(-50%);
  color:var(--cw-secondary)!important;font-size:17px!important;pointer-events:none;
}
.reg-page #filter-history-search {display:block!important;flex:1 1 auto;width:100%!important;min-width:0!important;
  max-width:none!important;min-height:40px!important;padding:9px 32px 9px 39px!important;
  margin:0!important;border:0!important;border-radius:10px!important;background:transparent!important;
  color:var(--cw-ink)!important;font-size:13px!important;box-shadow:none!important;outline:0!important;
}
.reg-page #filter-history-search::placeholder {color:var(--cw-muted)!important}
.reg-history-search .reg-search-clear {position:absolute;right:6px;top:50%;transform:translateY(-50%);
  width:29px;min-height:29px;display:grid;place-items:center;border:0;border-radius:7px;
  background:transparent;color:var(--cw-muted);cursor:pointer;
}
.reg-history-search .reg-search-clear:hover {background:var(--cw-gray-soft)!important;color:var(--cw-ink)}
.reg-history-search input:placeholder-shown+.reg-search-clear {display:none}
.reg-page .reg-status-filter {display:block;min-width:0;max-width:none!important;margin:0}
.reg-page #filter-status {display:block!important;width:100%!important;min-width:0!important;max-width:none!important;
  min-height:43px!important;padding:8px 30px 8px 11px!important;
  border:1px solid var(--cw-border-strong)!important;border-radius:10px!important;
  background:var(--cw-surface)!important;color:var(--cw-ink)!important;font-size:12px!important;
  box-shadow:none!important;outline:0!important;cursor:pointer;
}
.reg-page #filter-status:focus {border-color:var(--cw-blue)!important}
.reg-page .history-filter .hf-more,.reg-page .history-filter .hf-clear {display:inline-flex!important;align-items:center;justify-content:center;
  gap:7px;min-height:43px!important;padding:8px 11px!important;border:1px solid var(--cw-border)!important;
  border-radius:10px!important;background:var(--cw-surface)!important;
  color:var(--cw-secondary)!important;font-size:12px!important;font-weight:750!important;white-space:nowrap;
}
.reg-page .history-filter .hf-more[aria-expanded='true'] {background:var(--cw-blue-soft)!important;border-color:var(--cw-blue)!important;color:var(--cw-blue)!important}
.reg-page .history-filter :is(.hf-more,.hf-clear):hover {border-color:var(--cw-border-strong)!important;background:var(--cw-muted-surface)!important}
.reg-page .history-filter :is(.hf-more,.hf-clear) svg {width:16px;height:16px}
.reg-advanced-filters {grid-column:1/-1;display:none!important;grid-template-columns:repeat(4,minmax(0,1fr));gap:10px;
  padding:12px 0 2px;border-top:1px solid var(--cw-border);animation:cw-expand .17s var(--cw-ease) both;
}
.reg-page .history-filter.filters-expanded .reg-advanced-filters {display:grid!important}
.reg-advanced-filters label {display:grid;gap:5px;min-width:0;color:var(--cw-secondary)!important;
  font-size:11px!important;font-weight:780!important;text-transform:none!important;letter-spacing:0!important;
}
.reg-page .reg-advanced-filters input {display:block!important;width:100%!important;max-width:none!important;
  min-width:0!important;min-height:40px!important;padding:8px 10px!important;
  border:1px solid var(--cw-border-strong)!important;border-radius:9px!important;
  background:var(--cw-surface)!important;color:var(--cw-ink)!important;
  font-size:13px!important;box-shadow:none!important;
}
@keyframes cw-expand {from{opacity:0;transform:translateY(-4px)}to{opacity:1;transform:none}}
/* Pendências são informações importantes, não decoracao. */
.reg-page .reg-integrity {border-bottom:1px solid var(--cw-border)!important;background:var(--cw-amber-soft)!important}
.reg-page .reg-integrity-title {color:var(--cw-ink)!important}
.reg-page .reg-integrity-item {border-radius:9px!important;background:var(--cw-surface)!important}
.reg-page .reg-integrity-toggle {background:var(--cw-surface)!important;color:var(--cw-amber)!important}
/* Histórico operável; produtor principal, produto secundário, status no cabeçalho. */
.reg-page #session-list {display:grid;align-content:start;grid-template-columns:1fr!important;
  padding:12px!important;gap:10px!important;background:var(--cw-muted-surface)!important;
}
.reg-page #session-list .session-section-header {margin:3px 0 0!important;padding:5px 4px!important;
  color:var(--cw-secondary)!important;font-size:11px!important;font-weight:700!important;
}
.reg-page #session-list .mobile-card {border:1px solid var(--cw-border)!important;
  border-left:3px solid var(--delivery-state)!important;border-radius:12px!important;
  background:var(--cw-surface)!important;box-shadow:none!important;overflow:hidden;
  transition:border-color .17s,transform .17s,box-shadow .17s;
}
.reg-page #session-list .mobile-card:hover {border-color:var(--cw-border-strong)!important;
  box-shadow:0 4px 14px rgba(22,43,30,.05)!important;transform:translateY(-1px);
}
.reg-page #session-list .mobile-card.status-pending {--delivery-state:var(--cw-amber);--delivery-state-bg:var(--cw-amber-soft)}
.reg-page #session-list .mobile-card.status-approved {--delivery-state:var(--cw-green);--delivery-state-bg:var(--cw-green-soft)}
.reg-page #session-list .mobile-card.status-distributed {--delivery-state:var(--cw-blue);--delivery-state-bg:var(--cw-blue-soft)}
.reg-page #session-list .mobile-card.status-rejected {--delivery-state:var(--cw-red);--delivery-state-bg:var(--cw-red-soft)}
.reg-page #session-list .mobile-card.status-cancelled {--delivery-state:var(--cw-gray);--delivery-state-bg:var(--cw-gray-soft)}
.reg-page #session-list .dc-head {display:grid;grid-template-columns:minmax(0,1fr) auto;
  gap:11px;padding:12px 14px!important;align-items:start;
  border-bottom:1px solid var(--cw-border)!important;background:var(--cw-surface)!important;
}
.reg-page #session-list .dc-main {display:flex;flex-direction:column;gap:7px;min-width:0}
.reg-page #session-list .dc-context {display:flex;gap:8px;align-items:center;justify-content:space-between;
  min-width:0;flex-wrap:wrap;order:0;
}
.reg-page #session-list .dc-primary-person {display:flex;align-items:center;gap:9px;min-width:0;
  flex:1 1 170px;color:var(--cw-ink)!important;
}
.reg-person-avatar {width:34px;height:34px;min-width:34px;display:grid;place-items:center;
  border-radius:10px;background:var(--cw-green-soft);color:var(--cw-green);
  font-size:11px;font-weight:700;letter-spacing:-.03em;
}
.reg-page #session-list .dc-associate {display:block;min-width:0;overflow:hidden;text-overflow:ellipsis;
  white-space:nowrap;color:var(--cw-ink)!important;font-size:14px!important;font-weight:700!important;
  letter-spacing:-.015em;
}
.reg-page #session-list .dc-context-item.date {display:inline-flex;align-items:center;gap:4px;
  font-size:11px!important;color:var(--cw-secondary)!important;white-space:nowrap;
}
.reg-page #session-list .dc-context-item.date i {font-size:13px}
.reg-page #session-list .dc-product-line {display:flex;align-items:center;gap:6px;min-width:0;order:1;
  padding-left:43px;flex-wrap:wrap;
}
.reg-page #session-list .dc-product-line>.ph-duotone {flex:none;color:var(--cw-muted)!important;font-size:13px!important}
.reg-page #session-list .dc-product {min-width:0;color:var(--cw-secondary)!important;
  font-size:12px!important;font-weight:670!important;line-height:1.4;
}
.reg-page #session-list .dc-side {display:flex;min-width:78px;flex-direction:column;
  gap:8px;align-items:flex-end;justify-content:flex-start;
}
.reg-page #session-list .dc-qty {color:var(--cw-ink)!important;font-size:16px!important;
  font-weight:700!important;font-variant-numeric:tabular-nums;white-space:nowrap;
}
.reg-page #session-list .mc-state-icon {display:grid;place-items:center;min-width:27px;height:27px;
  border:1px solid color-mix(in srgb,var(--delivery-state) 30%,var(--cw-border));
  border-radius:8px;background:var(--delivery-state-bg)!important;color:var(--delivery-state)!important;
}
.reg-page #session-list .dc-body {padding:10px 13px 12px!important;gap:8px!important;
  background:var(--cw-surface)!important;
}
.reg-page #session-list .dc-meter {padding:0!important;border:0!important;
  background:transparent!important;box-shadow:none!important;
}
.reg-page #session-list .dc-meter-head {display:flex;align-items:center;gap:8px;justify-content:space-between;flex-wrap:wrap}
.reg-page #session-list .dc-meter-label {font-size:11px!important;font-weight:720!important;color:var(--cw-secondary)!important}
.reg-page #session-list .dc-meter-value {font-size:11px!important;font-weight:780!important;color:var(--cw-ink)!important}
.reg-page #session-list :is(.dc-track,.mc-dist-bar-bg) {height:6px!important;border-radius:20px!important;
  background:var(--cw-border)!important;box-shadow:none!important;
}
.reg-page #session-list .dc-meter.dc-limit-meter .dc-track>span {background:var(--cw-green)!important}
.reg-page #session-list .dc-meter.dc-limit-meter.amber .dc-track>span {background:var(--cw-amber)!important}
.reg-page #session-list .dc-meter.dc-limit-meter.red .dc-track>span {background:var(--cw-red)!important}
.reg-page #session-list .mc-dist-indicator {display:flex!important;min-height:26px;gap:8px;cursor:pointer}
.reg-page #session-list .mc-dist-bar-fill.partial {background:var(--cw-blue)!important}
.reg-page #session-list .mc-dist-bar-fill.full {background:var(--cw-green)!important}
.reg-page #session-list .mc-dist-bar-fill.over {background:var(--cw-red)!important}
.reg-page #session-list .mc-dist-text {min-width:32px;text-align:right;color:var(--cw-secondary)!important;
  font-size:12px!important;font-weight:700!important;
}
.reg-page #session-list .mc-net {color:var(--cw-green)!important;font-size:12px!important}
/* Controles de risco e de fluxo, sem uso de cores aleatórias. */
.reg-page #session-list .mc-actions {display:flex!important;flex-wrap:wrap!important;
  gap:6px!important;width:100%;align-items:center;justify-content:flex-end!important;
  border-top:1px solid var(--cw-border)!important;padding:10px 0 0!important;margin:3px 0 0!important;
}
.reg-page #session-list .dc-action {display:inline-flex!important;align-items:center!important;justify-content:center!important;
  width:auto!important;min-width:42px!important;height:38px!important;min-height:38px!important;
  gap:6px!important;padding:8px 10px!important;border:1px solid var(--cw-border)!important;
  border-radius:9px!important;background:var(--cw-surface)!important;color:var(--cw-secondary)!important;
  font-size:11px!important;font-weight:780!important;line-height:1.2!important;white-space:nowrap;
  transition:border-color .15s,background .15s,transform .15s;
}
.reg-page #session-list .dc-action .ph-duotone {font-size:15px!important;line-height:1!important}
.reg-page #session-list .dc-action:hover:not(:disabled) {transform:translateY(-1px)}
.reg-page #session-list .dc-action.approve {border-color:color-mix(in srgb,var(--cw-green) 35%,var(--cw-border))!important;
  background:var(--cw-green-soft)!important;color:var(--cw-green)!important;
}
.reg-page #session-list .dc-action.distribute {border-color:color-mix(in srgb,var(--cw-blue) 30%,var(--cw-border))!important;
  background:var(--cw-blue-soft)!important;color:var(--cw-blue)!important;
}
.reg-page #session-list .dc-action.reject,
.reg-page #session-list .dc-action.delete {border-color:color-mix(in srgb,var(--cw-red) 25%,var(--cw-border))!important;
  background:var(--cw-red-soft)!important;color:var(--cw-red)!important;
}
.reg-page #session-list .dc-action.edit,.reg-page #session-list .dc-action.notes {
  background:var(--cw-muted-surface)!important;color:var(--cw-secondary)!important;
}
.reg-page #session-list .dc-action-label {display:inline!important;font-size:11px!important;font-weight:770!important}
.reg-page #session-list .mc-actions .dc-action.delete {margin-left:auto}
/* Sessão recolhível de outros produtores */
.reg-page #session-list .session-collapsible {border:1px solid var(--cw-border)!important;
  border-radius:12px!important;background:var(--cw-surface)!important;
}
.reg-page #session-list .session-collapsible>summary {display:flex!important;align-items:center;
  padding:11px 13px!important;min-height:48px!important;
  border:0!important;background:var(--cw-surface)!important;color:var(--cw-ink)!important;
}
.reg-page #session-list .session-other-main strong {color:var(--cw-ink)!important;font-size:12px!important}
.reg-page #session-list .session-other-main .ph-duotone {color:var(--cw-secondary)!important}
.reg-page #session-list .session-other-cta {color:var(--cw-blue)!important;
  border:1px solid var(--cw-border)!important;background:var(--cw-muted-surface)!important;border-radius:8px!important;
}
.reg-page .reg-session-table-wrap {background:var(--cw-surface)!important;overflow-x:auto}
.reg-page .reg-session-table {color:var(--cw-ink)!important;font-size:12px!important}
.reg-page .reg-session-table th {padding:12px 11px!important;background:var(--cw-muted-surface)!important;
  color:var(--cw-secondary)!important;border-color:var(--cw-border)!important;font-size:11px!important;
}
.reg-page .reg-session-table td {padding:12px 11px!important;background:var(--cw-surface)!important;
  color:var(--cw-ink)!important;border-color:var(--cw-border)!important;
}
.reg-page .reg-session-table tbody tr:hover td {background:var(--cw-muted-surface)!important}
.reg-page .reg-session-associate {font-weight:700!important;color:var(--cw-ink)!important}
.reg-page .reg-table-state {background:var(--cw-gray-soft)!important;color:var(--cw-secondary)!important}
.reg-page .reg-session-table tr.status-pending .reg-table-state {background:var(--cw-amber-soft)!important;color:var(--cw-amber)!important}
.reg-page .reg-session-table tr.status-approved .reg-table-state {background:var(--cw-green-soft)!important;color:var(--cw-green)!important}
.reg-page .reg-session-table tr.status-distributed .reg-table-state {background:var(--cw-blue-soft)!important;color:var(--cw-blue)!important}
.reg-page .reg-session-table tr.status-rejected .reg-table-state {background:var(--cw-red-soft)!important;color:var(--cw-red)!important}
.reg-page .reg-session-table .reg-table-actions button {border-radius:8px!important}
.reg-page .reg-session-table .reg-table-actions {display:flex;flex-wrap:nowrap;gap:.3rem}
.reg-page .reg-session-table .reg-table-actions button {min-width:40px;min-height:40px}
.reg-page .reg-session-table .reg-table-action-label {display:none!important}
.reg-page .reg-session-table-wrap:focus-visible {outline:2px solid var(--cw-green);outline-offset:-2px}
.reg-page .delivery-pagination {background:var(--cw-surface)!important;border-color:var(--cw-border)!important;
  padding:12px 13px!important;gap:10px!important;
}
.reg-page .delivery-pagination-info {color:var(--cw-secondary)!important;font-size:12px!important}
.reg-page .delivery-page-size,.reg-page .delivery-page-btn {min-height:38px!important;
  border:1px solid var(--cw-border)!important;border-radius:9px!important;
  background:var(--cw-surface)!important;color:var(--cw-ink)!important;font-size:12px!important;
}
.reg-page .session-empty {padding:32px 15px!important;color:var(--cw-muted)!important;font-size:13px!important}
/* Modais: foco na leitura e scroll interno, página sempre bloqueada pelo JS original. */
.modal-overlay,.dist-summary-overlay {background:rgba(9,18,15,.62)!important;backdrop-filter:blur(3px)}
.modal-overlay.open,.dist-summary-overlay.open {animation:cw-backdrop .18s ease-out both}
@keyframes cw-backdrop {from{opacity:0}to{opacity:1}}
.modal-overlay.open .modal-box,.dist-summary-overlay.open .dist-summary-box {animation:cw-dialog-in .22s var(--cw-ease) both!important}
@keyframes cw-dialog-in {from{opacity:.68;transform:translateY(12px) scale(.985)}to{opacity:1;transform:none}}
.modal-overlay .modal-box,.dist-summary-overlay .dist-summary-box {min-width:0;
  width:min(100%,560px);max-height:min(88dvh,800px)!important;
  border:1px solid var(--cw-border)!important;border-radius:16px!important;
  background:var(--cw-surface)!important;color:var(--cw-ink)!important;
  box-shadow:0 20px 55px rgba(0,0,0,.18)!important;
}
.modal-overlay :is(.modal-header,.reg-calendar-head,.register-confirm-head,.reg-edit-footer,.quota-footer,.reg-calendar-footer,.product-substitution-footer),
.dist-summary-overlay .dist-summary-head {padding:13px 16px!important;border-color:var(--cw-border)!important;
  background:var(--cw-surface)!important;
}
.modal-overlay .modal-title,.modal-overlay .register-confirm-title,.dist-summary-overlay .dist-summary-title {
  color:var(--cw-ink)!important;font-size:15px!important;font-weight:700!important;
}
.modal-overlay :is(.mi-sub,.reg-calendar-sub,.reg-sheet-subtitle,.register-confirm-msg),
.dist-summary-overlay .dist-summary-sub {color:var(--cw-secondary)!important;font-size:12px!important}
.modal-overlay .modal-close,.dist-summary-overlay .dist-summary-close {display:grid;place-items:center;
  min-width:36px;width:36px;height:36px;border:1px solid var(--cw-border)!important;
  border-radius:10px!important;background:var(--cw-muted-surface)!important;color:var(--cw-secondary)!important;
}
.modal-overlay .modal-close:hover,.dist-summary-overlay .dist-summary-close:hover {background:var(--cw-gray-soft)!important;color:var(--cw-ink)!important}
.modal-overlay .modal-search-wrap {padding:12px 14px!important;background:var(--cw-surface)!important;border-color:var(--cw-border)!important}
.modal-overlay :is(.modal-search,#calendar-manual-input,.reg-edit-body input,.reg-edit-body textarea,.quota-body input,.product-substitution-body input,.product-substitution-body select),
.modal-overlay .reg-calendar-input-wrap {border-color:var(--cw-border-strong)!important;background:var(--cw-surface)!important;
  color:var(--cw-ink)!important;border-radius:10px!important;box-shadow:none!important;
}
.modal-overlay :is(.modal-search,#calendar-manual-input,.reg-edit-body input,.reg-edit-body textarea):focus {border-color:var(--cw-blue)!important}
.modal-overlay .modal-list,.modal-overlay .quota-body,.modal-overlay .reg-edit-body,
.modal-overlay .reg-calendar-body,.modal-overlay .register-sheet-scroll,
.dist-summary-overlay .dist-summary-body {min-height:0!important;overflow-y:auto!important;overscroll-behavior:contain!important;
  background:var(--cw-surface)!important;
}
.modal-overlay .modal-item {border-color:var(--cw-border)!important;color:var(--cw-ink)!important;
  min-height:56px!important;transition:background .13s;
}
.modal-overlay .modal-item:hover,.modal-overlay .modal-item.highlighted {background:var(--cw-muted-surface)!important}
.modal-overlay .mi-name {color:var(--cw-ink)!important;font-size:14px!important;font-weight:780!important}
.modal-overlay .mi-sub {color:var(--cw-secondary)!important;font-size:12px!important}
.modal-overlay .mi-avatar {background:var(--cw-green-soft)!important;color:var(--cw-green)!important}
.modal-overlay .mi-avatar.product,.modal-overlay .mi-avatar.project {background:var(--cw-gray-soft)!important;color:var(--cw-secondary)!important}
.modal-overlay :is(.reg-calendar-month-card,.reg-calendar-selection,.reg-calendar-manual,.quota-metric,.product-substitution-target,.product-substitution-calculation,.product-substitution-equation),
.dist-summary-overlay .dist-summary-row {border-color:var(--cw-border)!important;
  background:var(--cw-muted-surface)!important;color:var(--cw-ink)!important;
}
.modal-overlay .reg-calendar-day {background:var(--cw-surface)!important;color:var(--cw-ink)!important}
.modal-overlay .reg-calendar-day.selected {background:var(--cw-forest)!important;color:var(--cw-accent-ink)!important;border-color:var(--cw-forest)!important}
.modal-overlay .reg-calendar-day.today:not(.selected) {border-color:var(--cw-green)!important;color:var(--cw-green)!important}
.modal-overlay .reg-calendar-day.cursor:not(.selected),.modal-overlay .reg-calendar-day:hover:not(.selected) {border-color:var(--cw-blue)!important;background:var(--cw-blue-soft)!important;color:var(--cw-blue)!important}
.modal-overlay .reg-calendar-weekdays {color:var(--cw-secondary)!important}
.modal-overlay :is(.reg-sheet-action.primary,.product-modal-actions .btn-small.primary,.quota-footer .btn-small.primary,.register-confirm-btn.confirm,.reg-calendar-use-btn) {
  border-color:var(--cw-forest)!important;background:var(--cw-forest)!important;color:var(--cw-accent-ink)!important;
}
.modal-overlay :is(.reg-sheet-action.secondary,.register-confirm-btn.cancel,.product-modal-actions .btn-small:not(.primary),.quota-footer .btn-small:not(.primary)) {
  border:1px solid var(--cw-border)!important;background:var(--cw-muted-surface)!important;color:var(--cw-ink)!important;
}
.modal-overlay :is(.register-confirm-btn,.reg-sheet-action,.quota-footer .btn-small,.reg-calendar-today) {min-height:42px!important;border-radius:10px!important}
.modal-overlay .register-confirm-btn.confirm.danger {background:var(--cw-red)!important;border-color:var(--cw-red)!important;color:#fff!important}
.modal-overlay :is(.quota-metric,.quota-picker-item,.product-substitution-item,.product-substitution-notice) {
  background:var(--cw-muted-surface)!important;border-color:var(--cw-border)!important;color:var(--cw-ink)!important;
}
.modal-overlay .product-substitution-result {background:var(--cw-green-soft)!important;color:var(--cw-green)!important}
.modal-overlay .product-substitution-result.warning {background:var(--cw-amber-soft)!important;color:var(--cw-amber)!important}
.modal-overlay .product-substitution-advanced-toggle {background:var(--cw-surface)!important;border-color:var(--cw-border)!important}
.modal-overlay .reg-calendar-selection strong,.modal-overlay .product-substitution-target strong {color:var(--cw-ink)!important}
.dist-summary-overlay .dist-summary-row strong {color:var(--cw-ink)!important}
.dist-summary-overlay .dist-summary-row span {color:var(--cw-secondary)!important}
#toast-root .toast {min-height:44px;max-width:100%;display:flex;align-items:center;justify-content:center;
  padding:12px 15px!important;border-radius:11px!important;box-shadow:0 9px 28px rgba(0,0,0,.13)!important;
  font-size:13px!important;font-weight:770!important;animation:cw-toast-in .22s var(--cw-ease) both;
}
#toast-root .toast.success {background:#1e6848!important;color:#fff!important}
#toast-root .toast.error {background:#af423e!important;color:#fff!important}
#toast-root .toast.info {background:#344957!important;color:#fff!important}
@keyframes cw-toast-in {from{opacity:0;transform:translateY(10px) scale(.98)}to{opacity:1;transform:none}}
.reg-page .scroll-top-btn {background:var(--cw-surface)!important;color:var(--cw-forest)!important}
/* responsivo: no desktop o cadastro permanece ao alcance sem criar dois scrolls concorrentes. */
@media(min-width:1120px) {
  .reg-page .entry-card {position:sticky!important;top:92px!important;max-height:calc(100dvh - 105px);
    overflow-y:auto!important;overscroll-behavior:contain;scrollbar-width:thin;
  }
  @container(min-width:890px) {
    #session-list {grid-template-columns:repeat(2,minmax(0,1fr))!important}
  }
}
@media(max-width:1119px) {
  .reg-page {grid-template-columns:1fr!important;max-width:100%!important}
  .reg-page .entry-card,.reg-page .history-card {grid-column:1!important}
  .reg-page .entry-card {grid-row:2!important}
  .reg-page .history-card {grid-row:3!important}
  .reg-page .entry-card {position:static!important;max-height:none!important;overflow:visible!important}
}
@media(max-width:820px) {
  .reg-page .reg-context {display:grid;grid-template-columns:1fr;gap:7px;padding:12px!important}
  .reg-page .project-bar {gap:9px;min-height:48px!important}
  .reg-page .reg-context-kicker {font-size:9px}
  .reg-page .history-filter {grid-template-columns:minmax(0,1fr) minmax(115px,160px) auto auto!important;gap:6px!important}
  .reg-page .reg-advanced-filters {grid-template-columns:repeat(2,minmax(0,1fr))}
}
@media(max-width:560px) {
  .reg-page {gap:10px!important;padding-bottom:calc(15px + env(safe-area-inset-bottom))!important}
  .reg-page .reg-context {padding:11px!important;border-radius:12px!important}
  .reg-page .project-bar-title {font-size:14px!important}
  .reg-page .project-bar-sub {font-size:11px!important}
  .reg-page .project-bar-btn {min-height:40px;padding:7px 10px!important}
  .reg-page :is(.entry-card,.history-card) {border-radius:12px!important}
  .reg-page .card-header {min-height:55px!important;padding:10px 12px!important}
  .reg-page .reg-entry-title {gap:8px}
  .reg-page .reg-entry-hint {flex:0 0 auto;width:calc(100% - 45px);min-width:0;margin:0 0 0 45px;font-size:10px!important;white-space:normal}
  .reg-page .entry-card .card-body {padding:12px!important;gap:8px!important}
  .reg-page .selector-row {min-height:61px!important;padding:9px 10px!important}
  .reg-page .sel-icon {width:36px!important;height:36px!important}
  .reg-page #entry-fields {padding:12px!important}
  .reg-page .form-grid {grid-template-columns:minmax(0,1fr) minmax(0,1fr)!important;gap:10px!important}
  .reg-page #f-qty {font-size:20px!important}
  .reg-page .reg-history-head-actions {gap:5px}
  .reg-page #session-list-title {font-size:13px!important}
  .reg-page #session-count {font-size:10px!important;padding:5px!important}
  .reg-page .history-filter {grid-template-columns:minmax(0,1fr) 42px 42px!important;gap:7px!important;padding:10px!important}
  .reg-page .reg-status-filter {grid-column:1/-1;grid-row:2}
  .reg-page .history-filter .hf-more {grid-column:2;grid-row:1;min-width:42px;padding:8px!important}
  .reg-page .history-filter .hf-clear {grid-column:3;grid-row:1;min-width:42px;padding:8px!important}
  .reg-page .history-filter :is(.hf-more,.hf-clear) span {display:none!important}
  .reg-page .history-filter .reg-advanced-filters {grid-column:1/-1}
  .reg-page #session-list {padding:8px!important;gap:8px!important}
  .reg-page #session-list .dc-head {padding:10px!important;gap:5px}
  .reg-page #session-list .dc-body {padding:10px!important}
  .reg-page #session-list .dc-product-line {padding-left:0}
  .reg-page #session-list .dc-context-item.date {font-size:10px!important}
  .reg-page #session-list .mc-actions {gap:5px!important;justify-content:flex-start!important}
  .reg-page #session-list .dc-action {min-height:39px!important;padding:8px 9px!important}
  .reg-page #session-list .mc-actions .dc-action.delete {margin-left:auto}
  .modal-overlay {align-items:flex-end!important;padding:0!important}
  .modal-overlay .modal-box {width:100%!important;max-width:none!important;
    max-height:min(92dvh,calc(var(--reg-vv-height,100dvh) - 3px))!important;
    border-radius:17px 17px 0 0!important;border-bottom:0!important;
  }
  .modal-overlay.open .modal-box {animation:cw-sheet-in .23s var(--cw-ease) both!important}
  @keyframes cw-sheet-in {from{opacity:.72;transform:translateY(24px)}to{opacity:1;transform:translateY(0)}}
  .dist-summary-overlay {align-items:flex-end!important;padding:0!important}
  .dist-summary-overlay .dist-summary-box {width:100%!important;max-width:none!important;
    max-height:90dvh!important;border-radius:17px 17px 0 0!important;
  }
  #toast-root {bottom:calc(78px + env(safe-area-inset-bottom))!important}
}
@media(max-width:370px) {
  .reg-page .form-grid {grid-template-columns:1fr!important}
  .reg-page .form-grid>div:nth-child(3) {grid-column:auto!important}
  .reg-page #session-list .dc-context-item.date {flex:1 1 100%;margin-left:43px}
  .reg-page #session-list .mc-actions .dc-action-label {display:none!important}
  .reg-page #session-list .dc-action {width:40px!important;min-width:40px!important;padding:0!important}
  .reg-page .reg-history-head-actions {flex-wrap:wrap;justify-content:flex-end}
}
@media(prefers-reduced-motion:reduce) {
  .reg-page :is(.selector-row,.mobile-card,.btn-submit,.project-bar-btn,.reg-search-clear),
  .modal-overlay.open,.dist-summary-overlay.open,
  .modal-overlay.open .modal-box,.dist-summary-overlay.open .dist-summary-box,
  #toast-root .toast,.reg-advanced-filters {animation:none!important;transition:none!important;transform:none!important}
}
.reg-page :is(#pb-btn, #pb-sub)[hidden] {display:none!important}
.reg-page .reg-context {padding:6px 10px!important}
.reg-page .project-bar {min-height:36px!important}
.reg-page .project-bar-icon {width:30px!important;height:30px!important}
.reg-page .project-bar-title {font-size:13px!important;white-space:normal;overflow-wrap:anywhere}
.reg-page .project-bar-sub {font-size:11px!important}
.reg-page .btn-submit:not(:disabled),
.modal-overlay :is(.reg-sheet-action.primary,.product-modal-actions .btn-small.primary,.quota-footer .btn-small.primary,.reg-calendar-use-btn):not(:disabled),
#dm-overlay #dm-save-btn:not(:disabled) {
  background:var(--sgc-accent,#cfe866)!important;
  border-color:var(--sgc-accent,#cfe866)!important;
  color:var(--sgc-on-accent,#173c2e)!important;
}
:is(.modal-overlay,.dist-summary-overlay,#dm-overlay) :is(input:not([type=checkbox],[type=radio],[type=hidden],[type=file]),select,textarea) {
  background:var(--cw-surface)!important;color:var(--cw-ink)!important;border-color:var(--cw-border-strong)!important;
}
:is(.modal-overlay,.dist-summary-overlay,#dm-overlay,#delivery-notes-overlay) :is(button,input,select,textarea):focus-visible {
  outline:2px solid var(--cw-green);outline-offset:2px;
}
[data-theme='dark'] :is(.modal-overlay,.dist-summary-overlay,#dm-overlay,#delivery-notes-overlay) {color-scheme:dark}
.reg-page .entry-card {
  --entry-forest: #173c2e;
  --entry-light: #f7faf3;
  --entry-muted: var(--ui-color-text-muted);
  --entry-lime: #cfe866;
  grid-row:1!important;
  overflow:hidden;
  border-color:var(--cw-border)!important;
}
.reg-page .history-card {grid-row:1!important}
@media(max-width:1119px) {
  .reg-page .history-card {grid-row:2!important}
}
.reg-page .reg-entry-title {
  gap:.65rem!important;
  min-height:0!important;
  padding:.8rem .9rem!important;
  border-top:0!important;
  border-bottom:0!important;
  border-radius:inherit;
  border-end-start-radius:0;
  border-end-end-radius:0;
  color:var(--entry-light)!important;
  background:
    radial-gradient(circle at 100% -85%, transparent 61%, #cfe8661c 61.3%, #cfe8660a 61.8%, transparent 75%),
    radial-gradient(circle at 100% -85%, #ffffff07 68%, transparent 68.3%),
    var(--entry-forest)!important;
}
.reg-entry-context {display:grid;gap:.15rem;min-width:0}
.reg-page .reg-entry-context > strong {color:var(--entry-light)!important;font-size:1rem}
.reg-entry-project {display:flex;flex-wrap:wrap;gap:.15rem .45rem;color:var(--entry-muted);font-size:.76rem;line-height:1.3;overflow-wrap:anywhere}
.reg-entry-project #pb-sub {padding-inline-start:.45rem;border-inline-start:1px solid #c7dacf55}
.reg-page .reg-entry-title .reg-section-icon {
  width:36px!important;height:36px!important;
  color:var(--entry-lime)!important;background:#cfe8661a!important;border-color:#cfe86636!important;
}
.reg-page .reg-entry-title .reg-section-icon i {color:inherit!important}
.reg-page .reg-entry-title .project-bar-btn {color:var(--entry-forest)!important;background:var(--entry-lime)!important}
.reg-page .reg-entry-title .project-bar-btn:focus-visible {outline:2px solid var(--entry-light);outline-offset:2px}
.reg-page .entry-card > .card-body {background:var(--cw-surface)!important}
.reg-page .entry-card .selector-row {min-height:52px!important;padding-block:.35rem!important}
#modal-date .reg-calendar-body {padding:.65rem!important;gap:.55rem!important}
#modal-date .reg-calendar-month-card {padding:.45rem!important}
#modal-date .reg-calendar-grid {gap:3px!important}
#modal-date .reg-calendar-day {min-width:0!important;min-height:38px!important;height:clamp(38px,8vw,46px)!important;aspect-ratio:auto!important;border-radius:8px!important}
#modal-date .reg-calendar-day.outside {background:transparent!important;border-color:transparent!important}
#modal-date .reg-calendar-day.selected {background:var(--sgc-accent,#cfe866)!important;color:var(--sgc-on-accent,#173c2e)!important;border-color:transparent!important}
#modal-date .reg-calendar-day.today::after {background:currentColor!important}
#modal-date .reg-calendar-nav strong {text-transform:none!important}
#modal-date .reg-calendar-manual {padding:.35rem!important}
#modal-date .reg-calendar-input-wrap {padding:.25rem!important}
#modal-date #calendar-manual-input {font-size:1rem!important}
#modal-date .reg-calendar-footer {padding:.45rem .65rem calc(.45rem + env(safe-area-inset-bottom))!important}
#modal-product .product-modal-actions {display:flex!important;gap:.45rem!important;padding:.45rem .7rem!important}
#modal-product #refresh-products-btn {width:auto!important;font-size:.75rem!important;padding-inline:.65rem!important}
#modal-product #add-product-limit-btn {font-size:.75rem!important}
#modal-product #add-product-limit-btn:disabled {background:var(--cw-muted-surface)!important;color:var(--cw-secondary)!important;opacity:1!important}
#modal-product .product-limit-item {display:grid!important;grid-template-columns:minmax(0,1fr) auto 44px;align-items:center!important;gap:.45rem!important;padding:.6rem .75rem!important}
#modal-product .product-limit-item .mi-info {min-width:0!important}
#modal-product .product-limit-item .mi-badge {grid-column:2;grid-row:1;margin:0!important;white-space:normal;text-align:center}
#modal-product .product-limit-item .mi-quota-edit {grid-column:3;grid-row:1;margin:0!important;width:44px!important;height:44px!important;color:var(--cw-green)!important}
#register-confirm-ok:not(.danger) {background:var(--sgc-accent,#cfe866)!important;color:var(--sgc-on-accent,#173c2e)!important}
#register-confirm-ok.danger {background:var(--cw-red-soft)!important;border-color:var(--cw-red)!important;color:var(--cw-red)!important}
#dm-overlay .dm-head {background:var(--cw-surface)!important}
#dm-overlay .dm-title-icon {background:var(--cw-green-soft)!important;color:var(--cw-green)!important}
#dm-overlay :is(.dm-head,.dm-progress-wrap,.dm-body,.dm-foot) {padding-inline:clamp(.65rem,3vw,1.1rem)!important}
#dm-overlay :is(#dm-existing-section,#dm-new-section) {border-radius:12px!important;background:var(--cw-surface)!important}
#dm-overlay :is(.dm-row,.dm-existing-row) {background:var(--cw-muted-surface)!important;border-color:var(--cw-border)!important}
#dm-overlay .dm-foot .btn-ghost::before {display:none!important}
#dm-overlay .dm-add-btn.primary {background:var(--cw-green-soft)!important;color:var(--cw-green)!important;border-color:var(--cw-border)!important}
#dm-overlay .dm-foot #dm-save-btn:disabled {background:var(--cw-muted-surface)!important;color:var(--cw-secondary)!important}
#dm-overlay .dm-allocation-empty {margin:0;padding:.65rem .75rem;color:var(--cw-secondary);font-size:.8rem}
.reg-page :is(.dc-action,.reg-refresh-btn), #dm-overlay :is(.dm-existing-actions button,.dm-add-btn) {transition:background-color .15s,border-color .15s,transform .15s}
.reg-page :is(.dc-action,.reg-refresh-btn):active, #dm-overlay :is(.dm-existing-actions button,.dm-add-btn):active {transform:scale(.96)}
.reg-page .dc-action i, #dm-overlay .dm-existing-actions button i {font-size:1rem;line-height:1}
.reg-page .dc-action:focus-visible {outline:2px solid var(--cw-green);outline-offset:2px}
.reg-page #session-list .dc-main {min-width:0}
.reg-page #session-list .dc-primary-person {min-width:0;max-width:100%}
.reg-page #session-list .dc-associate {min-width:0;white-space:normal;overflow-wrap:anywhere}
.reg-page #session-list .dc-context-item.date {margin-inline-start:0}
.reg-page #session-list .dc-side {min-width:0}
.reg-page #session-list .dc-qty {white-space:normal;text-align:end;overflow-wrap:anywhere}
.reg-page #session-list .dc-meter-head {flex-wrap:wrap;gap:.25rem .55rem}
.reg-page #session-list .mc-actions {
  display:grid!important;
  grid-template-columns:repeat(5,minmax(0,1fr));
  gap:.35rem!important;
}
.reg-page #session-list .mc-actions .dc-action {
  display:grid!important;justify-items:center;align-content:center;gap:.22rem;
  width:100%!important;min-width:0!important;min-height:44px!important;
  margin:0!important;padding:.3rem!important;text-align:center;
}
.reg-page #session-list .mc-actions .dc-action-label {
  display:none!important;
}
@media(max-width:650px) {
  .reg-page #session-list .dc-context-item.date {flex:0 0 100%}
  .reg-page #session-list .dc-product-line {padding-inline-start:0}
}
@media(prefers-reduced-motion:reduce) {
  .reg-page :is(.dc-action,.reg-refresh-btn), #dm-overlay :is(.dm-existing-actions button,.dm-add-btn) {transition:none;transform:none!important}
}
@media(max-width:360px) {
  #modal-product .product-limit-item {grid-template-columns:minmax(0,1fr) 44px}
  #modal-product .product-limit-item .mi-badge {grid-column:1;grid-row:2;justify-self:start}
  #modal-product .product-limit-item .mi-quota-edit {grid-column:2}
}
</style>

<script>
(function () {
'use strict';

/* ─── Constants ──────────────────────────────────── */
const TENANT      = @json($currentTenant->slug);
const CSRF        = @json(csrf_token());
const registerCsrfToken = () => document.querySelector('meta[name="csrf-token"]')?.content || CSRF;
const ITEMS_KEY   = 'sgc_items_' + TENANT;

const ROUTES = {
    demands    : (pid) => '/' + TENANT + '/delivery/projects/' + pid + '/demands',
    deliveries : (pid) => '/' + TENANT + '/delivery/projects/' + pid + '/deliveries-json',
    integrity  : (pid) => '/' + TENANT + '/delivery/projects/' + pid + '/integrity',
    resolveIntegrity : (pid) => '/' + TENANT + '/delivery/projects/' + pid + '/integrity/resolve',
    substitutionProducts : (customerId) => '/' + TENANT + '/delivery/sheet/products/' + customerId,
    store      : '/' + TENANT + '/delivery/projects/' + @json($selectedProject['id']) + '/register',
    del        : (id)  => '/' + TENANT + '/delivery/deliveries/' + id,
};

/* ─── PHP data ───────────────────────────────────── */
const ALL_PROJECTS   = @json($projects);
const ALL_ASSOCIATES = @json($associates);
const ALL_CUSTOMERS  = {{ Illuminate\Support\Js::from($customerPriceReferences) }};
const INITIAL_PROJECT = @json($selectedProject);  // null or project object
const INITIAL_ASSOCIATE_ID = Number(@json(request()->integer('associate'))) || null;

/* ─── State ──────────────────────────────────────── */
const S = {
    project   : null,
    associate : null,
    product   : null,
    demands   : [],
    quality   : 'A',
    submitting        : false,
    items             : [],
    loadingProjectId  : null,
    demandsRequestId  : 0,
    loadingDeliveries : false,
    deliveryReloadPending : null,
    deliveriesSyncedAt : 0,
    dateConfirmed     : false,
    keyboardStage     : 'project',
    listPage          : 1,
    listPerPage       : 30,
    historyView       : null,
};

const Q = {
    limits: null,
    products: [],
    selected: null,
    current: null,
    quantity: 0,
    busy: false,
    confirmDelete: false,
};

const PRODUCT_SUBSTITUTION = {
    customerId: null,
    actualCustomerId: null,
    useDifferentTables: false,
    targetProducts: [],
    actualProducts: [],
    targetReference: null,
    actualReference: null,
    actualProduct: null,
    loading: false,
    requestId: 0,
    appliedNote: '',
    appliedTargetId: null,
};

/* ─── DOM refs ───────────────────────────────────── */
const $ = (id) => document.getElementById(id);


/* ─── History-aware sheets ───────────────────────── */
const REGISTER_SHEET_STATE_KEY = '__sgcRegisterSheet';
let registerCurrentSheet = null;
let registerHandlingPopState = false;
const registerSheetRegistry = new Map();
const registerPreviousScrollRestoration = history.scrollRestoration;
history.scrollRestoration = 'manual';
window.addEventListener('pagehide', () => {
    history.scrollRestoration = registerPreviousScrollRestoration;
});
window.addEventListener('pageshow', event => {
    if (event.persisted) history.scrollRestoration = 'manual';
});

function isCompactDevice() {
    return window.matchMedia('(max-width: 767px)').matches;
}

function registerSheet(key, openDirect, closeDirect) {
    registerSheetRegistry.set(key, { openDirect, closeDirect });
}

function pushRegisterSheetState(key) {
    if (registerHandlingPopState) return;
    if (history.state?.[REGISTER_SHEET_STATE_KEY] === key) {
        registerCurrentSheet = key;
        return;
    }

    const nextState = {
        ...(history.state || {}),
        [REGISTER_SHEET_STATE_KEY]: key,
    };

    history.pushState(nextState, '', window.location.href);
    registerCurrentSheet = key;
}

function requestRegisterSheetClose(key, closeDirect) {
    if (registerHandlingPopState) {
        closeDirect?.();
        if (registerCurrentSheet === key) registerCurrentSheet = null;
        return;
    }

    if (
        registerCurrentSheet === key
        && history.state?.[REGISTER_SHEET_STATE_KEY] === key
    ) {
        history.back();
        return;
    }

    closeDirect?.();
    if (registerCurrentSheet === key) registerCurrentSheet = null;
}

function closeTopRegisterSheet() {
    if (!registerCurrentSheet) return false;

    if (history.state?.[REGISTER_SHEET_STATE_KEY] === registerCurrentSheet) {
        history.back();
        return true;
    }

    const handler = registerSheetRegistry.get(registerCurrentSheet);
    handler?.closeDirect?.();
    registerCurrentSheet = null;
    return true;
}

window.addEventListener('popstate', event => {
    const targetKey = event.state?.[REGISTER_SHEET_STATE_KEY] || null;
    const previousKey = registerCurrentSheet;

    registerHandlingPopState = true;

    try {
        if (previousKey && previousKey !== targetKey) {
            registerSheetRegistry.get(previousKey)?.closeDirect?.();
        }

        registerCurrentSheet = targetKey;

        if (targetKey) {
            registerSheetRegistry.get(targetKey)?.openDirect?.(true);
        }
    } finally {
        registerHandlingPopState = false;
        syncRegisterSheetEnvironment();
    }
});

/*
 * Um reload não deve restaurar um "sheet fantasma" no history.state.
 * Mantém as outras propriedades de state da aplicação.
 */
if (history.state?.[REGISTER_SHEET_STATE_KEY]) {
    history.replaceState(
        {
            ...(history.state || {}),
            [REGISTER_SHEET_STATE_KEY]: null,
        },
        '',
        window.location.href
    );
}


/* Sheets renderizados por componentes Blade externos (ex.: observações). */
function installExternalSheetHistoryObserver({
    selector,
    key,
    openClass = 'open',
}) {
    const element = document.querySelector(selector);
    if (!element || element.dataset.registerHistoryObserved === '1') return;

    element.dataset.registerHistoryObserved = '1';

    registerSheet(
        key,
        () => element.classList.add(openClass),
        () => element.classList.remove(openClass)
    );

    let wasOpen = element.classList.contains(openClass);

    const observer = new MutationObserver(() => {
        const isOpen = element.classList.contains(openClass);

        if (
            isOpen
            && !wasOpen
            && !registerHandlingPopState
            && registerCurrentSheet !== key
        ) {
            pushRegisterSheetState(key);
        } else if (
            !isOpen
            && wasOpen
            && !registerHandlingPopState
            && registerCurrentSheet === key
            && history.state?.[REGISTER_SHEET_STATE_KEY] === key
        ) {
            /*
             * O componente fechou por conta própria. Voltamos uma posição
             * para não deixar um estado de sheet fantasma no histórico.
             */
            history.back();
        }

        wasOpen = isOpen;
    });

    observer.observe(element, {
        attributes: true,
        attributeFilter: ['class'],
    });
}

function installExternalSheetHistoryObservers() {
    installExternalSheetHistoryObserver({
        selector: '#delivery-notes-overlay',
        key: 'notes',
    });
}


/* ─── Global sheet environment / custom confirm ──── */

let registerLockedScrollY = 0;
let registerBodyLockActive = false;
let registerTouchStartY = 0;
let registerConfirmResolver = null;
let registerConfirmLastFocus = null;
let registerConfirmExpectedCode = null;

function getRegisterOpenSheets() {
    return Array.from(document.querySelectorAll([
        '.modal-overlay.open',
        '.dist-summary-overlay.open',
        '#dm-overlay.dm-open',
        '#delivery-notes-overlay.open',
    ].join(',')));
}

function syncRegisterVisualViewport() {
    const vv = window.visualViewport;
    const height = vv?.height || window.innerHeight;
    const top = vv?.offsetTop || 0;
    const keyboardHeight = Math.max(
        0,
        window.innerHeight - height - top
    );
    const keyboardVisible = keyboardHeight > 110;

    document.documentElement.style.setProperty(
        '--reg-vv-height',
        `${Math.round(height)}px`
    );
    document.documentElement.style.setProperty(
        '--reg-vv-top',
        `${Math.round(top)}px`
    );
    document.documentElement.style.setProperty(
        '--reg-keyboard-height',
        `${Math.round(keyboardHeight)}px`
    );

    document.body.classList.toggle(
        'register-keyboard-visible',
        keyboardVisible
    );
}

function lockRegisterPageScroll() {
    if (registerBodyLockActive) return;

    registerLockedScrollY = window.scrollY || window.pageYOffset || 0;
    registerBodyLockActive = true;

    document.documentElement.classList.add('register-sheet-open');
    document.body.classList.add('register-sheet-open');

    document.body.style.position = 'fixed';
    document.body.style.top = `-${registerLockedScrollY}px`;
    document.body.style.left = '0';
    document.body.style.right = '0';
    document.body.style.width = '100%';

    syncRegisterVisualViewport();
}

function unlockRegisterPageScroll() {
    if (!registerBodyLockActive) return;

    registerBodyLockActive = false;

    document.documentElement.classList.remove('register-sheet-open');
    document.body.classList.remove(
        'register-sheet-open',
        'register-keyboard-visible'
    );

    document.body.style.position = '';
    document.body.style.top = '';
    document.body.style.left = '';
    document.body.style.right = '';
    document.body.style.width = '';

    window.scrollTo({top: registerLockedScrollY, behavior: 'instant'});
}

function syncRegisterSheetEnvironment() {
    if (registerHandlingPopState) return;
    const hasOpen = getRegisterOpenSheets().length > 0;

    if (hasOpen) {
        lockRegisterPageScroll();
        syncRegisterVisualViewport();
    } else {
        unlockRegisterPageScroll();
    }
}

function registerFindScrollableElement(target) {
    const openSheet = target?.closest?.(
        '.modal-overlay.open, .dist-summary-overlay.open, #dm-overlay.dm-open, #delivery-notes-overlay.open'
    );

    if (!openSheet) return null;

    let node = target instanceof Element ? target : null;

    while (node && node !== openSheet) {
        const style = window.getComputedStyle(node);
        const canScroll = (
            /(auto|scroll)/.test(style.overflowY)
            && node.scrollHeight > node.clientHeight + 1
        );

        if (canScroll) return node;
        node = node.parentElement;
    }

    return null;
}

/*
 * Evita pull-to-refresh e "bounce" no fundo da página enquanto há sheet.
 * Mantém o scroll normal da área interna do sheet.
 */
document.addEventListener('touchstart', event => {
    if (!registerBodyLockActive) return;
    registerTouchStartY = event.touches?.[0]?.clientY || 0;
}, { passive: true });

document.addEventListener('touchmove', event => {
    if (!registerBodyLockActive) return;
    if (!event.touches?.length) return;

    const target = event.target;

    if (
        target?.closest?.(
            'input[type="range"], [data-register-allow-touch="true"]'
        )
    ) {
        return;
    }

    const scrollable = registerFindScrollableElement(target);
    const currentY = event.touches[0].clientY;
    const deltaY = currentY - registerTouchStartY;

    if (!scrollable) {
        event.preventDefault();
        return;
    }

    const atTop = scrollable.scrollTop <= 0;
    const atBottom = (
        scrollable.scrollTop + scrollable.clientHeight
        >= scrollable.scrollHeight - 1
    );

    if ((atTop && deltaY > 0) || (atBottom && deltaY < 0)) {
        event.preventDefault();
    }
}, { passive: false });

if (window.visualViewport) {
    window.visualViewport.addEventListener(
        'resize',
        syncRegisterVisualViewport,
        { passive: true }
    );
    window.visualViewport.addEventListener(
        'scroll',
        syncRegisterVisualViewport,
        { passive: true }
    );
}

window.addEventListener(
    'orientationchange',
    () => window.setTimeout(syncRegisterVisualViewport, 80),
    { passive: true }
);

const registerSheetEnvironmentObserver = new MutationObserver(() => {
    syncRegisterSheetEnvironment();
});

document.querySelectorAll(
    '.modal-overlay, .dist-summary-overlay, #dm-overlay, #delivery-notes-overlay'
).forEach(element => {
    registerSheetEnvironmentObserver.observe(element, {
        attributes: true,
        attributeFilter: ['class'],
    });
});

function closeRegisterConfirmDirect(result = false) {
    const overlay = $('register-confirm-overlay');
    if (!overlay) return;

    overlay.classList.remove('open');
    overlay.setAttribute('aria-hidden', 'true');

    const resolver = registerConfirmResolver;
    registerConfirmResolver = null;
    registerConfirmExpectedCode = null;

    const focusTarget = registerConfirmLastFocus;
    registerConfirmLastFocus = null;

    resolver?.(result);
    focusTarget?.focus?.({ preventScroll: true });
}

function registerConfirm({
    title = 'Confirmar ação',
    message = 'Deseja continuar?',
    confirmLabel = 'Confirmar',
    cancelLabel = 'Cancelar',
    tone = 'default',
    icon = null,
    challengeCode = null,
} = {}) {
    const overlay = $('register-confirm-overlay');
    const box = overlay?.querySelector('.register-confirm-box');

    if (!overlay || !box) {
        return Promise.resolve(false);
    }

    if (registerConfirmResolver) {
        registerConfirmResolver(false);
        registerConfirmResolver = null;
    }

    registerConfirmLastFocus = document.activeElement;

    $('register-confirm-title').textContent = title;
    $('register-confirm-message').textContent = message;
    $('register-confirm-ok').textContent = confirmLabel;
    $('register-confirm-cancel').textContent = cancelLabel;

    const challenge = $('register-confirm-challenge');
    const codeInput = $('register-confirm-code');
    const codeError = $('register-confirm-code-error');
    registerConfirmExpectedCode = challengeCode
        ? String(challengeCode).trim().toUpperCase()
        : null;
    challenge.hidden = !registerConfirmExpectedCode;
    codeInput.value = '';
    codeError.hidden = true;

    box.classList.remove('danger', 'success');
    if (tone === 'danger') box.classList.add('danger');
    if (tone === 'success') box.classList.add('success');

    const iconName = icon || (
        tone === 'danger'
            ? 'warning'
            : tone === 'success'
                ? 'check-circle'
                : 'question'
    );

    $('register-confirm-icon').innerHTML =
        `<i class="ph-duotone ph-${iconName}"></i>`;

    registerSheet(
        'confirm',
        () => {
            overlay.classList.add('open');
            overlay.setAttribute('aria-hidden', 'false');
        },
        () => closeRegisterConfirmDirect(false)
    );

    overlay.classList.add('open');
    overlay.setAttribute('aria-hidden', 'false');
    pushRegisterSheetState('confirm');

    return new Promise(resolve => {
        registerConfirmResolver = resolve;

        if (!isCompactDevice()) {
            window.setTimeout(() => {
                $('register-confirm-cancel')?.focus({ preventScroll: true });
            }, 40);
        }
    });
}

function resolveRegisterConfirm(value) {
    if (value && registerConfirmExpectedCode) {
        const entered = String($('register-confirm-code')?.value || '').trim().toUpperCase();
        if (entered !== registerConfirmExpectedCode) {
            $('register-confirm-code-error').hidden = false;
            $('register-confirm-code')?.focus({ preventScroll: true });
            $('register-confirm-code')?.select?.();
            return;
        }
    }

    if (
        registerCurrentSheet === 'confirm'
        && history.state?.[REGISTER_SHEET_STATE_KEY] === 'confirm'
    ) {
        const resolver = registerConfirmResolver;
        registerConfirmResolver = null;
        registerConfirmExpectedCode = null;

        registerConfirmLastFocus?.focus?.({ preventScroll: true });
        registerConfirmLastFocus = null;

        $('register-confirm-overlay')?.classList.remove('open');
        $('register-confirm-overlay')?.setAttribute('aria-hidden', 'true');

        history.back();
        resolver?.(value);
        return;
    }

    closeRegisterConfirmDirect(value);
}

$('register-confirm-ok')?.addEventListener(
    'click',
    () => resolveRegisterConfirm(true)
);

$('register-confirm-cancel')?.addEventListener(
    'click',
    () => resolveRegisterConfirm(false)
);

$('register-confirm-overlay')?.addEventListener('click', event => {
    if (event.target === $('register-confirm-overlay')) {
        resolveRegisterConfirm(false);
    }
});

function registerIsNativeAndroid() {
    return Boolean(
        window.Capacitor?.isNativePlatform?.()
        && window.Capacitor?.getPlatform?.() === 'android'
    );
}

async function registerSecurityJson(response) {
    const data = await response.json().catch(() => ({}));
    if (!response.ok) throw new Error(data.message || 'Não foi possível confirmar sua identidade.');
    return data;
}

async function prepareRegisterPasskey(routes) {
    const data = await fetch(routes.options, {
        cache: 'no-store', credentials: 'same-origin', globalLoader: false,
        headers: {
            'Accept': 'application/json',
            'X-Requested-With': 'XMLHttpRequest',
            ...(registerIsNativeAndroid() ? { 'X-SGC-Platform': 'android' } : {}),
        },
    }).then(registerSecurityJson);

    if (!data?.options) throw new Error('O servidor não retornou um desafio de passkey válido.');
    return data.options;
}

async function verifyRegisterPasskey(routes, preparedOptions) {
    let credential;

    if (registerIsNativeAndroid()) {
        const nativeAuth = window.Capacitor?.Plugins?.NativeAuth;
        if (!nativeAuth?.passkeySignIn) {
            throw new Error('Atualize o aplicativo para confirmar com biometria ou passkey.');
        }
        const nativeCredential = await nativeAuth.passkeySignIn({
            requestJson: JSON.stringify(preparedOptions),
        });
        credential = JSON.parse(nativeCredential.credentialJson);
    } else {
        if (!window.SgcPreparedPasskey?.isSupported?.()) {
            throw new Error('Este navegador não oferece suporte a passkeys.');
        }
        credential = await window.SgcPreparedPasskey.authenticate(preparedOptions);
    }

    const result = await fetch(routes.submit, {
        method: 'POST', cache: 'no-store', credentials: 'same-origin', globalLoader: false,
        headers: {
            'Accept': 'application/json', 'Content-Type': 'application/json',
            'X-Requested-With': 'XMLHttpRequest',
            ...(registerIsNativeAndroid() ? { 'X-SGC-Platform': 'android' } : {}),
            'X-CSRF-TOKEN': registerCsrfToken(),
        },
        body: JSON.stringify({ credential }),
    }).then(registerSecurityJson);

    if (result?.csrf_token) {
        document.querySelector('meta[name="csrf-token"]')?.setAttribute('content', result.csrf_token);
    }

    return result;
}

window.SgcConfirmDestructiveAction = async function(subjectId, message, confirmationUrl = null) {
    const url = confirmationUrl
        || `/${TENANT}/delivery/distributions/${subjectId}/confirmation`;
    const issued = await fetch(url, {
        method: 'POST', cache: 'no-store', credentials: 'same-origin', globalLoader: false,
        headers: {
            'Accept': 'application/json', 'Content-Type': 'application/json',
            'X-Requested-With': 'XMLHttpRequest', 'X-CSRF-TOKEN': registerCsrfToken(),
        },
        body: '{}',
    }).then(registerSecurityJson);
    const confirmation = issued.confirmation || {};

    if (confirmation.passkey_available && registerIsNativeAndroid()) {
        try {
            const preparedOptions = await prepareRegisterPasskey(issued.passkey_routes);
            const accepted = await registerConfirm({
                title: 'Confirmar identidade',
                message: `${message}\n\nConfirme com impressão digital, reconhecimento facial, PIN ou passkey.`,
                confirmLabel: 'Confirmar com passkey',
                tone: 'danger',
                icon: 'fingerprint',
            });
            if (!accepted) return null;

            const reauth = await verifyRegisterPasskey(issued.passkey_routes, preparedOptions);
            return {
                confirmation_id: confirmation.id,
                csrf_token: reauth.csrf_token || registerCsrfToken(),
            };
        } catch (error) {
            toast('A passkey não foi concluída. Use o código de confirmação.', 'info');
        }
    }

    if (!confirmation.code) {
        toast('Não foi possível emitir a confirmação segura.', 'error');
        return null;
    }

    const accepted = await registerConfirm({
        title: 'Confirmação segura de exclusão',
        message: `${message}\n\nDigite o código de uso único: ${confirmation.code}`,
        confirmLabel: 'Excluir definitivamente',
        tone: 'danger',
        icon: 'shield-warning',
        challengeCode: confirmation.code,
    });
    if (!accepted) return null;

    return {
        confirmation_id: confirmation.id,
        confirmation_code: confirmation.code,
        csrf_token: registerCsrfToken(),
    };
};


/* ─── Custom calendar ────────────────────────────── */
const REGISTER_CALENDAR = {
    viewYear: new Date().getFullYear(),
    viewMonth: new Date().getMonth(),
    selectedIso: null,
    cursorIso: null,
};

function isoFromDateParts(year, month, day) {
    const y = Number(year);
    const m = Number(month);
    const d = Number(day);

    if (!Number.isInteger(y) || !Number.isInteger(m) || !Number.isInteger(d)) {
        return null;
    }

    const date = new Date(y, m - 1, d, 12, 0, 0, 0);

    if (
        date.getFullYear() !== y
        || date.getMonth() !== m - 1
        || date.getDate() !== d
    ) {
        return null;
    }

    return `${String(y).padStart(4, '0')}-${String(m).padStart(2, '0')}-${String(d).padStart(2, '0')}`;
}

function isoToBr(iso) {
    if (!iso) return '';
    const [y, m, d] = String(iso).split('-');
    return `${d}/${m}/${y}`;
}

function parseBrDate(value) {
    const match = String(value || '').match(/^(\d{2})\/(\d{2})\/(\d{4})$/);
    if (!match) return null;
    return isoFromDateParts(match[3], match[2], match[1]);
}

function maskCalendarDateInput(value) {
    const digits = String(value || '').replace(/\D/g, '').slice(0, 8);
    const parts = [];

    if (digits.length > 0) parts.push(digits.slice(0, 2));
    if (digits.length > 2) parts.push(digits.slice(2, 4));
    if (digits.length > 4) parts.push(digits.slice(4, 8));

    return parts.join('/');
}

function setCalendarViewFromIso(iso) {
    const [y, m] = String(iso || '').split('-').map(Number);
    if (!y || !m) return;

    REGISTER_CALENDAR.viewYear = y;
    REGISTER_CALENDAR.viewMonth = m - 1;
}

function calendarMonthLabel() {
    return new Intl.DateTimeFormat('pt-BR', {
        month: 'long',
        year: 'numeric',
    }).format(
        new Date(
            REGISTER_CALENDAR.viewYear,
            REGISTER_CALENDAR.viewMonth,
            1,
            12
        )
    );
}

function renderCalendar() {
    const grid = $('calendar-grid');
    const label = $('calendar-month-label');
    if (!grid || !label) return;

    label.textContent = calendarMonthLabel();

    const year = REGISTER_CALENDAR.viewYear;
    const month = REGISTER_CALENDAR.viewMonth;
    const first = new Date(year, month, 1, 12);
    const daysInMonth = new Date(year, month + 1, 0, 12).getDate();
    const weekOffset = first.getDay();
    const now = new Date();
    const todayIso = isoFromDateParts(now.getFullYear(), now.getMonth() + 1, now.getDate());

    const cells = [];

    for (let i = 0; i < weekOffset; i++) {
        cells.push('<span class="reg-calendar-day outside" aria-hidden="true"></span>');
    }

    for (let day = 1; day <= daysInMonth; day++) {
        const iso = isoFromDateParts(year, month + 1, day);
        const selected = iso === REGISTER_CALENDAR.selectedIso;
        const cursor = iso === REGISTER_CALENDAR.cursorIso;
        const today = iso === todayIso;

        cells.push(`
            <button
                type="button"
                class="reg-calendar-day${selected ? ' selected' : ''}${cursor ? ' cursor' : ''}${today ? ' today' : ''}"
                data-calendar-date="${iso}"
                role="gridcell"
                aria-selected="${selected ? 'true' : 'false'}"
                title="${isoToBr(iso)}"
                onclick="calendarSelectDate('${iso}')"
            >${day}</button>
        `);
    }

    grid.innerHTML = cells.join('');
}

function openCalendarDirect(fromHistory = false) {
    const overlay = $('modal-date');
    if (!overlay) return;

    const currentIso = $('f-date')?.value || new Date().toISOString().slice(0, 10);

    REGISTER_CALENDAR.selectedIso = currentIso;
    REGISTER_CALENDAR.cursorIso = currentIso;
    setCalendarViewFromIso(currentIso);

    const manual = $('calendar-manual-input');
    if (manual) manual.value = isoToBr(currentIso);

    const help = $('calendar-manual-help');
    help?.classList.remove('error');
    if (help) help.textContent = 'Formato: dia/mês/ano';

    renderCalendar();
    overlay.classList.add('open');
    overlay.setAttribute('aria-hidden', 'false');
    syncRegisterSheetEnvironment();

    if (!fromHistory && !isCompactDevice()) {
        window.setTimeout(() => {
            const selectedDay = document.querySelector(
                `[data-calendar-date="${REGISTER_CALENDAR.cursorIso}"]`
            );

            selectedDay?.focus({ preventScroll: true });
        }, 35);
    }
}

function openCalendarSheet() {
    registerSheet(
        'date',
        openCalendarDirect,
        () => {
            $('modal-date')?.classList.remove('open');
            $('modal-date')?.setAttribute('aria-hidden', 'true');
        }
    );

    openCalendarDirect(false);
    pushRegisterSheetState('date');
}

function closeCalendarDirect() {
    $('modal-date')?.classList.remove('open');
    $('modal-date')?.setAttribute('aria-hidden', 'true');
    syncRegisterSheetEnvironment();
}

function closeCalendarSheet() {
    requestRegisterSheetClose('date', closeCalendarDirect);
}

function calendarChangeMonth(delta) {
    REGISTER_CALENDAR.viewMonth += Number(delta || 0);

    if (REGISTER_CALENDAR.viewMonth < 0) {
        REGISTER_CALENDAR.viewMonth = 11;
        REGISTER_CALENDAR.viewYear -= 1;
    } else if (REGISTER_CALENDAR.viewMonth > 11) {
        REGISTER_CALENDAR.viewMonth = 0;
        REGISTER_CALENDAR.viewYear += 1;
    }

    renderCalendar();
}

function applyCalendarIso(iso) {
    if (!iso) return false;

    const input = $('f-date');
    if (!input) return false;

    input.value = iso;
    REGISTER_CALENDAR.selectedIso = iso;
    REGISTER_CALENDAR.cursorIso = iso;

    onDateChange(iso);
    closeCalendarSheet();

    return true;
}

function calendarSelectDate(iso) {
    applyCalendarIso(iso);
}

function calendarUseToday() {
    applyCalendarIso(new Date().toISOString().slice(0, 10));
}

function applyManualCalendarDate() {
    const input = $('calendar-manual-input');
    const help = $('calendar-manual-help');
    const iso = parseBrDate(input?.value || '');

    if (!iso) {
        help?.classList.add('error');
        if (help) help.textContent = 'Informe uma data válida no formato dd/mm/aaaa.';

        if (!isCompactDevice()) {
            input?.focus({ preventScroll: true });
            input?.select?.();
        }

        return;
    }

    applyCalendarIso(iso);
}

$('calendar-manual-input')?.addEventListener('input', event => {
    event.target.value = maskCalendarDateInput(event.target.value);

    const iso = parseBrDate(event.target.value);
    const help = $('calendar-manual-help');

    if (iso) {
        help?.classList.remove('error');
        if (help) help.textContent = 'Pressione Enter ou toque no botão para usar esta data.';

        REGISTER_CALENDAR.selectedIso = iso;
        REGISTER_CALENDAR.cursorIso = iso;
        setCalendarViewFromIso(iso);
        renderCalendar();
    } else if (String(event.target.value || '').length === 10) {
        help?.classList.add('error');
        if (help) help.textContent = 'Data inválida.';
    } else {
        help?.classList.remove('error');
        if (help) help.textContent = 'Ex.: 22/08/2026';
    }
});

$('calendar-manual-input')?.addEventListener('keydown', event => {
    if (event.key === 'Enter') {
        event.preventDefault();
        event.stopImmediatePropagation();
        applyManualCalendarDate();
    }
});

document.addEventListener('keydown', event => {
    if (!$('modal-date')?.classList.contains('open')) return;

    const manual = $('calendar-manual-input');

    if (event.target === manual) {
        if (event.key === 'Escape') {
            event.preventDefault();
            event.stopImmediatePropagation();
            closeCalendarSheet();
        }
        return;
    }

    if (event.key === 'Escape') {
        event.preventDefault();
        event.stopImmediatePropagation();
        closeCalendarSheet();
        return;
    }

    const cursor = REGISTER_CALENDAR.cursorIso
        || REGISTER_CALENDAR.selectedIso
        || $('f-date')?.value
        || new Date().toISOString().slice(0, 10);

    const [y, m, d] = cursor.split('-').map(Number);
    const base = new Date(y, m - 1, d, 12);

    let delta = null;

    if (event.key === 'ArrowLeft') delta = -1;
    if (event.key === 'ArrowRight') delta = 1;
    if (event.key === 'ArrowUp') delta = -7;
    if (event.key === 'ArrowDown') delta = 7;

    if (event.key === 'PageUp' || event.key === 'PageDown') {
        event.preventDefault();
        event.stopImmediatePropagation();
        calendarChangeMonth(event.key === 'PageUp' ? -1 : 1);
        return;
    }

    if (event.key === 'Enter') {
        event.preventDefault();
        event.stopImmediatePropagation();
        applyCalendarIso(cursor);
        return;
    }

    if (delta !== null) {
        event.preventDefault();
        event.stopImmediatePropagation();

        base.setDate(base.getDate() + delta);

        const nextIso = `${base.getFullYear()}-${String(base.getMonth() + 1).padStart(2, '0')}-${String(base.getDate()).padStart(2, '0')}`;

        REGISTER_CALENDAR.cursorIso = nextIso;
        REGISTER_CALENDAR.selectedIso = nextIso;
        REGISTER_CALENDAR.viewYear = base.getFullYear();
        REGISTER_CALENDAR.viewMonth = base.getMonth();

        if (manual) manual.value = isoToBr(nextIso);

        renderCalendar();

        window.requestAnimationFrame(() => {
            document.querySelector(`[data-calendar-date="${nextIso}"]`)?.focus?.({ preventScroll: true });
        });
    }
}, true);

/* ─── History view ───────────────────────────────── */
function defaultHistoryView() {
    try {
        const saved = localStorage.getItem('sgc.register.historyView');
        if (saved === 'cards' || saved === 'table') return saved;
    } catch {}
    return 'table';
}

function applyHistoryView() {
    const cards = $('session-list');
    const table = $('session-table-wrap');
    const view = S.historyView || defaultHistoryView();

    if (cards) cards.style.display = view === 'cards' ? 'grid' : 'none';

    if (table) {
        table.hidden = view !== 'table';
        table.style.display = view === 'table' ? 'block' : 'none';
    }

    document.querySelectorAll('[data-history-view]').forEach(button => {
        const active = button.dataset.historyView === view;
        button.classList.toggle('active', active);
        button.setAttribute('aria-pressed', active ? 'true' : 'false');
    });
}

function setHistoryView(view) {
    if (!['cards', 'table'].includes(view)) return;

    S.historyView = view;

    try { localStorage.setItem('sgc.register.historyView', view); } catch {}

    applyHistoryView();
}

let registerHistoryResizeTimer = null;

window.addEventListener('resize', () => {
    window.clearTimeout(registerHistoryResizeTimer);
    registerHistoryResizeTimer = window.setTimeout(applyHistoryView, 80);
}, { passive: true });

/* ─── Highlight state for modals ─────────────────── */

const REGISTER_ICON_MAP = Object.freeze({
    'folder-open': 'folder-open',
    'user': 'user',
    'calendar': 'calendar-dots',
    'chevron-right': 'caret-right',
    'chevron-left': 'caret-left',
    'chevron-down': 'caret-down',
    'package': 'package',
    'package-plus': 'package',
    'message-square-plus': 'chat-circle-dots',
    'message-square-text': 'chat-text',
    'shield-alert': 'shield-warning',
    'sliders-horizontal': 'sliders-horizontal',
    'arrow-up': 'arrow-up',
    'refresh-cw': 'arrows-clockwise',
    'plus': 'plus',
    'trash-2': 'trash',
    'loader-circle': 'spinner-gap',
    'save': 'floppy-disk',
    'triangle-alert': 'warning',
    'panel-top-close': 'sliders-horizontal',
    'check': 'check-circle',
    'x': 'x-circle',
    'pencil': 'pencil-simple',
    'route': 'git-merge',
    'clock-counter-clockwise': 'clock-counter-clockwise',
    'eraser': 'eraser',
});

function upgradeRegisterIcons(root = document) {
    root.querySelectorAll?.('[data-lucide]').forEach(element => {
        const requested = element.getAttribute('data-lucide') || '';
        const icon = REGISTER_ICON_MAP[requested] || requested || 'circle';

        const next = document.createElement('i');
        next.className = `ph-duotone ph-${icon}`;

        const title = element.getAttribute('title');
        const aria = element.getAttribute('aria-label');
        const hidden = element.getAttribute('aria-hidden');

        if (title) next.setAttribute('title', title);
        if (aria) next.setAttribute('aria-label', aria);
        if (hidden) next.setAttribute('aria-hidden', hidden);

        element.replaceWith(next);
    });
}

const modalHighlightIndex = { project: -1, assoc: -1, product: -1 };

function resetModalHighlight(type) {
    highlightModalItem(type, 0);
}

function highlightModalItem(type, index) {
    const list = document.getElementById('list-' + type);
    if (!list) return;
    const items = list.querySelectorAll('.modal-item');
    items.forEach(el => el.classList.remove('highlighted'));
    if (items.length === 0) {
        modalHighlightIndex[type] = -1;
        return;
    }
    if (index >= items.length) index = items.length - 1;
    if (index < 0) index = 0;
    modalHighlightIndex[type] = index;
    items[index].classList.add('highlighted');
    items[index].scrollIntoView({ block: 'nearest', behavior: 'smooth' });
}

function selectModalHighlight(type) {
    const index = modalHighlightIndex[type];
    if (index < 0) return;
    const items = document.querySelectorAll('#list-' + type + ' .modal-item');
    if (items[index]) {
        items[index].click();
    }
}

/* ─── Keyboard navigation on modal search inputs ─── */
document.addEventListener('keydown', function(e) {
    if (!e.target.classList.contains('modal-search')) return;
    const type = e.target.id.replace('search-', '');
    if (!type || !['project','assoc','product'].includes(type)) return;

    if (e.key === 'ArrowDown') {
        e.preventDefault();
        e.stopImmediatePropagation();
        const idx = modalHighlightIndex[type] + 1;
        highlightModalItem(type, idx);
    } else if (e.key === 'ArrowUp') {
        e.preventDefault();
        e.stopImmediatePropagation();
        const idx = modalHighlightIndex[type] - 1;
        highlightModalItem(type, idx);
    } else if (e.key === 'Enter') {
        e.preventDefault();
        e.stopImmediatePropagation();
        selectModalHighlight(type);
    }
});


/*
 * Navegação por teclado dos sheets de seleção também funciona quando
 * nenhum input recebeu foco (importante porque mobile não recebe autofocus).
 */
document.addEventListener('keydown', function(e) {
    if (e.target?.classList?.contains('modal-search')) return;
    if (isTypingField(e.target)) return;

    const type = ['project', 'assoc', 'product'].find(name =>
        $('modal-' + name)?.classList.contains('open')
    );

    if (!type) return;

    if (e.key === 'ArrowDown') {
        e.preventDefault();
        e.stopImmediatePropagation();
        highlightModalItem(type, modalHighlightIndex[type] + 1);
    } else if (e.key === 'ArrowUp') {
        e.preventDefault();
        e.stopImmediatePropagation();
        highlightModalItem(type, modalHighlightIndex[type] - 1);
    } else if (e.key === 'Enter') {
        e.preventDefault();
        e.stopImmediatePropagation();
        selectModalHighlight(type);
    }
}, true);

/* ─── Keep highlight in sync with mouse clicks ───── */
document.addEventListener('click', function(e) {
    const item = e.target.closest('.modal-item');
    if (!item) return;
    const list = item.closest('[id^="list-"]');
    if (!list) return;
    const type = list.id.replace('list-', '');
    const items = list.querySelectorAll('.modal-item');
    const index = Array.from(items).indexOf(item);
    if (index >= 0) {
        modalHighlightIndex[type] = index;
        items.forEach(el => el.classList.remove('highlighted'));
        item.classList.add('highlighted');
    }
});

/* ─── Init ───────────────────────────────────────── */
function init() {
    if (INITIAL_PROJECT) {
        applyProject(INITIAL_PROJECT);
        loadDemands(INITIAL_PROJECT.id, INITIAL_ASSOCIATE_ID);
    } else {
        renderSessionItems();
    }
    if (INITIAL_ASSOCIATE_ID) {
        const initialAssociate = ALL_ASSOCIATES.find(item => Number(item.id) === INITIAL_ASSOCIATE_ID);
        if (initialAssociate) selectAssociate(initialAssociate);
    }
    bindQualityPills();
    bindQtyInput();
    bindScrollTopButton();
    S.historyView = defaultHistoryView();
    applyHistoryView();
    
installDistModalHistoryBridge();

/*
 * O componente unificado ainda possui confirmações nativas em fluxos
 * legados de edição/remoção. Interceptamos somente esses pontos para
 * manter toda a experiência dentro do padrão visual do Sinorb.
 */
if (
    window.DistModal?.editExisting
    && window.DistModal?.saveExistingEdit
    && !window.__registerDistEditConfirmInstalled
) {
    window.__registerDistEditConfirmInstalled = true;

    const nativeDistEditExisting =
        window.DistModal.editExisting.bind(window.DistModal);
    const nativeDistSaveExisting =
        window.DistModal.saveExistingEdit.bind(window.DistModal);

    window.DistModal.editExisting = function(distributionId) {
        const row = document.getElementById('dmex-' + distributionId);

        if (row) {
            row.dataset.registerWasInReceipt =
                row.querySelector('.dm-status-badge.receipt') ? '1' : '0';
        }

        return nativeDistEditExisting(distributionId);
    };

    window.DistModal.saveExistingEdit = async function(distributionId) {
        const row = document.getElementById('dmex-' + distributionId);
        const needsReceiptConfirm =
            row?.dataset.registerWasInReceipt === '1';

        if (needsReceiptConfirm) {
            const confirmed = await registerConfirm({
                title: 'Editar distribuição vinculada',
                message: 'Esta distribuição está em um comprovante. Ao editar, o comprovante poderá precisar ser conferido novamente.',
                confirmLabel: 'Continuar edição',
                tone: 'danger',
                icon: 'warning',
            });

            if (!confirmed) {
                window.DistModal.cancelExistingEdit?.();
                return;
            }
        }

        const originalWindowConfirm = window.confirm;

        try {
            window.confirm = () => true;
            const result = nativeDistSaveExisting(distributionId);
            window.confirm = originalWindowConfirm;
            return await result;
        } finally {
            window.confirm = originalWindowConfirm;
        }
    };
}

if (
    window.DistModal?.deleteExisting
    && window.DistModal?.performDelete
    && !window.__registerDistDeleteConfirmInstalled
) {
    window.__registerDistDeleteConfirmInstalled = true;

    window.DistModal.deleteExisting = async function(distributionId) {
        const row = document.getElementById('dmex-' + distributionId);
        const inReceipt = !!row?.querySelector('.dm-status-badge.receipt');
        const receiptLabel = row?.querySelector('.dm-status-badge.receipt')?.getAttribute('title');
        const message = inReceipt
            ? `Esta distribuição está vinculada a ${receiptLabel || 'um comprovante'}. O vínculo e os totais serão recalculados.`
            : 'Deseja remover esta distribuição? Os totais da entrega serão atualizados.';
        const confirmation = await window.SgcConfirmDestructiveAction(distributionId, message);
        if (!confirmation) return;

        return window.DistModal.performDelete(distributionId, confirmation);
    };
}

syncRegisterSheetEnvironment();

    installExternalSheetHistoryObservers();
    syncKeyboardStage();
}

/* ─── Project ────────────────────────────────────── */
function applyProject(proj) {
    S.project = {
        id           : proj.id,
        title        : proj.title,
        customerName : proj.customer_name,
        allowAny     : proj.allow_any_product,
        adminFee     : proj.admin_fee_percentage,
        customerIds  : proj.customer_ids || proj.customerIds || [],
        defaultCustomerId: proj.default_customer_id || proj.defaultCustomerId || null,
    };
    $('pb-title').textContent = proj.title;
    $('pb-sub').textContent = S.project.customerIds.length === 1 ? (proj.customer_name || '') : '';
    $('pb-sub').hidden = !$('pb-sub').textContent;
    $('pb-btn').hidden = true;
    $('sel-product').classList.remove('disabled');
    if (S.loadingProjectId !== proj.id) {
        S.demands = [];
        S.product = null;
        resetProductSelector();
    }
    syncKeyboardStage();
    loadProjectDeliveries(proj.id);
}

let registerDeliveryRevision = 0;

async function loadProjectDeliveries(projectId, force = false) {
    if (S.loadingDeliveries) {
        if (force || String(S.project?.id) === String(projectId)) S.deliveryReloadPending = projectId;
        return;
    }
    S.loadingDeliveries = true;
    const requestRevision = registerDeliveryRevision;
    const empty = $('session-empty');
    if (empty) { empty.textContent = 'Carregando histórico…'; empty.style.display = 'block'; }
    try {
        const res = await fetch(ROUTES.deliveries(projectId) + '?_=' + Date.now(), {
            cache: 'no-store',
            headers: {
                'Accept': 'application/json',
                'X-Requested-With': 'XMLHttpRequest',
                'Cache-Control': 'no-cache',
            }
        });
        if (!res.ok) throw new Error('Erro ' + res.status);
        const items = await res.json();
        if (String(S.project?.id) !== String(projectId) || requestRevision !== registerDeliveryRevision) return;
        S.items = items.map(item => ({
            ...item,
            customerIds: item.customerIds || S.project?.customerIds || [],
            defaultCustomerId: item.defaultCustomerId || S.project?.defaultCustomerId || null,
        }));
        S.deliveriesSyncedAt = Date.now();
    } catch (e) {
        toast('Erro ao carregar histórico: ' + e.message, 'error');
    } finally {
        S.loadingDeliveries = false;
        if (String(S.project?.id) === String(projectId)) {
            renderSessionItems();
            loadRegisterIntegrity(projectId);
        }
        const pendingProjectId = S.deliveryReloadPending;
        S.deliveryReloadPending = null;
        if (pendingProjectId) loadProjectDeliveries(pendingProjectId, true);
    }
}

async function refreshRegisterHistory(button) {
    if (!S.project?.id || S.loadingDeliveries || button?.disabled) return;
    if (button) { button.disabled = true; button.classList.add('is-loading'); }
    try { await loadProjectDeliveries(S.project.id, true); }
    finally { if (button) { button.disabled = false; button.classList.remove('is-loading'); } }
}

function toggleRegisterIntegrity() {
    const list = $('reg-integrity-list');
    const btn = document.querySelector('.reg-integrity-toggle');
    if (!list || !btn) return;
    const opening = list.hidden;
    list.hidden = !opening;
    btn.setAttribute('aria-expanded', opening ? 'true' : 'false');
    const icon = btn.querySelector('i');
    if (icon) icon.setAttribute('data-lucide', opening ? 'chevron-up' : 'chevron-down');
    upgradeRegisterIcons(list);
}

function integrityActionLabel(key) {
    return ({
        open_distribution: 'Gerenciar distribuicoes',
        edit_distribution: 'Corrigir distribuicao',
        detach_missing_associate_receipt: 'Desvincular comprovante',
        delete_orphan_distribution: 'Excluir distribuicao orfa',
        restore_parent_delivery: 'Restaurar entrega-pai',
        open_producers: 'Abrir comprovantes',
    })[key] || 'Ver detalhes';
}

function renderRegisterIntegrity(integrity) {
    const root = $('reg-integrity');
    const list = $('reg-integrity-list');
    if (!root || !list) return;
    const counts = integrity?.counts || {};
    root.hidden = false;
    $('reg-integrity-critical').textContent = 'Critico: ' + (counts.critical || 0);
    $('reg-integrity-warning').textContent = 'Atencao: ' + (counts.warning || 0);
    $('reg-integrity-info').textContent = 'Info: ' + (counts.info || 0);

    const issues = ['critical', 'warning', 'info'].flatMap(severity =>
        (integrity?.[severity] || []).map(issue => ({ ...issue, severity }))
    );
    list.innerHTML = issues.map(issue => {
        const action = issue.actionKey
            ? `<button type="button" class="btn-edit btn-xs" data-integrity-action="${escAttr(issue.actionKey)}" data-delivery-id="${Number(issue.deliveryId || 0)}" data-distribution-id="${Number(issue.distributionId || 0)}" data-associate-id="${Number(issue.associateId || 0)}" data-associate-name="${escAttr(issue.associateName || '')}">${escHtml(integrityActionLabel(issue.actionKey))}</button>`
            : '';
        return `<div class="reg-integrity-item ${issue.severity}" data-integrity-item="${escAttr(issue.actionKey || '')}-${Number(issue.distributionId || 0)}">
            <div class="reg-integrity-title">${escHtml(issue.title || '')}</div>
            <div class="reg-integrity-message">${escHtml(issue.message || '')}</div>
            <div class="reg-integrity-message" style="font-weight:700">${escHtml(issue.action || '')}</div>
            ${action ? `<div class="reg-integrity-actions">${action}</div>` : ''}
        </div>`;
    }).join('') || '<div class="reg-integrity-message">Nenhuma pendencia encontrada.</div>';
    upgradeRegisterIcons(document);
}

async function loadRegisterIntegrity(projectId) {
    if (!projectId) return;
    try {
        const res = await fetch(ROUTES.integrity(projectId), { headers: { 'X-Requested-With': 'XMLHttpRequest' } });
        const data = await res.json();
        if (data.success && String(S.project?.id) === String(projectId)) {
            preserveRegisterHistoryPosition(() => renderRegisterIntegrity(data.integrity));
        }
    } catch (error) {
        // The delivery history remains usable if the advisory feed is temporarily unavailable.
    }
}

async function handleRegisterIntegrityAction(button) {
    const action = button.dataset.integrityAction;
    const deliveryId = Number(button.dataset.deliveryId || 0);
    const distributionId = Number(button.dataset.distributionId || 0);
    const associateId = Number(button.dataset.associateId || 0);
    const associateName = button.dataset.associateName || '';

    if (action === 'open_distribution' || action === 'edit_distribution') {
        openDistributeModal(deliveryId);
        if (action === 'edit_distribution' && distributionId) {
            setTimeout(() => DistModal.editExisting(distributionId), 120);
        }
        return;
    }
    if (action === 'open_producers') {
        const query = associateId ? `?associate=${associateId}&name=${encodeURIComponent(associateName)}` : '';
        window.location.href = '/' + TENANT + '/delivery/projects/' + S.project.id + '/producers' + query;
        return;
    }

    const question = action === 'detach_missing_associate_receipt'
        ? 'Desvincular este comprovante inexistente? A distribuicao voltara a ficar disponivel.'
        : action === 'restore_parent_delivery'
            ? 'Restaurar a entrega-pai excluida? Quantidades, valores e comprovantes nao serao alterados.'
            : 'Excluir esta distribuicao orfa? Esta correcao nao pode ser desfeita.';
    let confirmation = {};
    if (action === 'delete_orphan_distribution') {
        confirmation = await window.SgcConfirmDestructiveAction(distributionId, question);
        if (!confirmation) return;
    } else {
        const confirmed = await registerConfirm({
            title: 'Confirmar correção',
            message: question,
            confirmLabel: 'Continuar',
            tone: action === 'restore_parent_delivery' ? 'default' : 'danger',
            icon: action === 'restore_parent_delivery' ? 'arrow-counter-clockwise' : 'warning',
        });
        if (!confirmed) return;
    }

    button.disabled = true;
    try {
        const csrfToken = confirmation.csrf_token || registerCsrfToken();
        delete confirmation.csrf_token;
        const res = await fetch(ROUTES.resolveIntegrity(S.project.id), {
            method: 'POST',
            headers: { 'X-CSRF-TOKEN': csrfToken, 'Content-Type': 'application/json', 'Accept': 'application/json' },
            body: JSON.stringify({ action, distribution_id: distributionId, ...confirmation }),
        });
        const data = await res.json();
        if (!data.success) {
            toast(data.message || 'Nao foi possivel aplicar a correcao.', 'error');
            button.disabled = false;
            return;
        }
        renderRegisterIntegrity(data.integrity);
        loadProjectDeliveries(S.project.id);
        toast(data.message, 'success');
    } catch (error) {
        toast('Erro de comunicacao ao aplicar a correcao.', 'error');
        button.disabled = false;
    }
}

async function loadDemands(projectId, associateId = S.associate?.id) {
    const requestId = ++S.demandsRequestId;
    S.loadingProjectId = projectId;
    S.demands = [];
    S.product = null;
    resetProductSelector();

    try {
        const suffix = associateId ? '?associate_id=' + encodeURIComponent(associateId) : '';
        const res  = await fetch(ROUTES.demands(projectId) + suffix, {
            headers: { 'X-Requested-With': 'XMLHttpRequest' }
        });
        if (!res.ok) throw new Error('Erro ' + res.status);
        const demands = await res.json();
        if (requestId === S.demandsRequestId) S.demands = demands;
    } catch (e) {
        if (requestId === S.demandsRequestId) {
            toast('Erro ao carregar produtos: ' + e.message, 'error');
        }
    } finally {
        if (requestId === S.demandsRequestId) { S.loadingProjectId = null; renderBatch(); }
    }
}

async function refreshProductList() {
    if (!S.project) {
        toast('Selecione um projeto primeiro.', 'info');
        return;
    }

    const button = $('refresh-products-btn');
    const selectedProductId = S.product?.product_id || null;

    try {
        button.disabled = true;
        button.innerHTML = '<i data-lucide="loader-circle"></i> Atualizando';
        upgradeRegisterIcons(document);
        await loadDemands(S.project.id, S.associate?.id);

        if (selectedProductId) {
            S.product = S.demands.find(item => Number(item.product_id) === Number(selectedProductId)) || null;
            if (!S.product) resetProductSelector();
        }

        renderModalList('product');
        toast('Lista de produtos atualizada.', 'success');
    } finally {
        button.disabled = false;
        button.innerHTML = '<i data-lucide="refresh-cw"></i> Atualizar lista';
        upgradeRegisterIcons(document);
    }
}

function quotaBaseUrl() {
    return '/' + TENANT + '/delivery/projects/' + S.project.id + '/associates/' + S.associate.id;
}

async function openQuickQuota(productId = null) {
    if (!S.project || !S.associate) {
        toast('Selecione um associado antes de configurar produtos.', 'info');
        return;
    }

    const overlay = $('modal-quota');

    registerSheet(
        'quota',
        () => overlay.classList.add('open'),
        () => overlay.classList.remove('open')
    );

    overlay.classList.add('open');
    pushRegisterSheetState('quota');
    $('quota-associate-name').textContent = S.associate.nickname || S.associate.name;
    $('quota-footer').hidden = true;
    $('quota-body').innerHTML = '<div class="modal-empty">Carregando limites...</div>';
    Q.selected = null;
    Q.current = null;
    Q.confirmDelete = false;

    try {
        const [limitsResponse, productsResponse] = await Promise.all([
            fetch(quotaBaseUrl() + '/data/limits', {
                headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
            }),
            fetch(quotaBaseUrl() + '/data/products', {
                headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
            }),
        ]);
        const limits = await limitsResponse.json();
        const products = await productsResponse.json();
        if (!limitsResponse.ok) throw new Error(limits.message || 'Não foi possível carregar os limites.');
        if (!productsResponse.ok) throw new Error(products.message || 'Não foi possível carregar os produtos.');

        Q.limits = limits;
        Q.products = (products.data || []).filter(product =>
            S.project.allow_any_product || product.project_maximum !== null
        );

        if (productId) {
            selectQuickQuotaProduct(productId);
        } else {
            renderQuickQuotaPicker();
        }
    } catch (error) {
        $('quota-body').innerHTML = '<div class="modal-empty">' + escHtml(error.message) + '</div>';
    }
}

function closeQuickQuota(force = false) {
    if (Q.busy && !force) return;

    const closeDirect = () => {
        $('modal-quota')?.classList.remove('open');
        Q.selected = null;
        Q.current = null;
    };

    requestRegisterSheetClose('quota', closeDirect);
}

function renderQuickQuotaPicker() {
    $('quota-modal-title').textContent = 'Adicionar produto permitido';
    $('quota-footer').hidden = true;
    $('quota-body').innerHTML =
        '<input class="modal-search" id="quota-product-search" type="search" placeholder="Buscar produto..." autocomplete="off">' +
        '<div class="quota-picker-list" id="quota-picker-list"></div>';
    $('quota-product-search').addEventListener('input', renderQuickQuotaPickerItems);
    renderQuickQuotaPickerItems();
    if (!isCompactDevice()) {
        setTimeout(() => $('quota-product-search')?.focus({ preventScroll: true }), 40);
    }
}

function renderQuickQuotaPickerItems() {
    const list = $('quota-picker-list');
    if (!list) return;
    const term = normalizeSearch($('quota-product-search')?.value || '');
    const currentIds = new Set((Q.limits?.products || []).map(item => Number(item.product_id)));
    const items = Q.products.filter(product =>
        (!term || normalizeSearch(product.name).includes(term))
    );

    list.innerHTML = items.length ? items.map(product => {
        const existing = currentIds.has(Number(product.id));
        const available = product.available_for_associate === null
            ? null
            : Number(product.available_for_associate || 0);
        const delivered = Number(product.delivered_quantity || 0);
        const disabled = available !== null && available + .000001 < Math.max(delivered, .001);

        return '<button class="quota-picker-item" type="button" data-quota-product="' + Number(product.id) + '" ' + (disabled ? 'disabled' : '') + '>' +
            '<div>' + (product.icon_url ? '<img style="display:inline-block;margin-right:6px" width="30" height="30" alt="" loading="lazy" src="' + escHtml(product.icon_url) + '">' : '') + '<strong>' + escHtml(product.name) + '</strong><span>' +
                (existing ? 'Limite já configurado · ' : '') +
                money(Number(product.price || 0)) + ' por ' + escHtml(product.unit || 'unidade') +
            '</span></div><span>' +
                (disabled ? 'Sem saldo' : available === null ? 'Sem meta geral' : fmtQty(available, product.unit)) +
            '</span></button>';
    }).join('') : '<div class="modal-empty">Nenhum produto encontrado.</div>';

    list.querySelectorAll('[data-quota-product]').forEach(button => {
        button.addEventListener('click', () => selectQuickQuotaProduct(Number(button.dataset.quotaProduct)));
    });
}

function selectQuickQuotaProduct(productId) {
    const product = Q.products.find(item => Number(item.id) === Number(productId));
    if (!product) {
        $('quota-body').innerHTML = '<div class="modal-empty">Produto não disponível para este projeto.</div>';
        return;
    }

    Q.selected = product;
    Q.current = (Q.limits?.products || []).find(item => Number(item.product_id) === Number(productId)) || null;
    Q.quantity = Number(Q.current?.maximum_quantity ?? Math.max(Number(product.delivered_quantity || 0), .001));
    Q.confirmDelete = false;
    renderQuickQuotaEditor();
}

function quickQuotaOtherPlanned() {
    return Math.max(
        0,
        Number(Q.limits?.summary?.simulated_limit_value || 0)
        - Number(Q.current?.estimated_maximum_value || 0)
    );
}

function quickQuotaMaximum() {
    if (!Q.selected) return 0;
    const productMaximum = Q.selected.available_for_associate === null
        ? Infinity
        : Number(Q.selected.available_for_associate || 0);
    const financialLimit = Q.limits?.summary?.financial_limit === null
        ? Infinity
        : Number(Q.limits?.summary?.financial_limit || 0);
    const price = Number(Q.selected.price || 0);
    const financialMaximum = Number.isFinite(financialLimit) && price > 0
        ? Math.max(0, (financialLimit - quickQuotaOtherPlanned()) / price)
        : Infinity;

    return Math.max(
        Number(Q.selected.delivered_quantity || Q.current?.delivered_quantity || 0),
        Math.min(productMaximum, financialMaximum)
    );
}

function quickQuotaSliderMaximum() {
    const maximum = quickQuotaMaximum();
    return Number.isFinite(maximum)
        ? maximum
        : Math.max(100, Q.quantity, Math.ceil(Q.quantity * 1.5));
}

function renderQuickQuotaEditor() {
    const product = Q.selected;
    const delivered = Number(Q.current?.delivered_quantity ?? product.delivered_quantity ?? 0);
    const maximum = quickQuotaMaximum();
    Q.quantity = Math.max(delivered, Math.min(Q.quantity, maximum));
    $('quota-modal-title').textContent = Q.current ? 'Editar limite do produto' : 'Adicionar produto permitido';
    $('quota-footer').hidden = false;
    $('quota-delete-btn').hidden = !Q.current;
    $('quota-delete-btn').innerHTML = '<i class="ph-duotone ph-trash"></i> Remover limite';

    $('quota-body').innerHTML =
        '<div>' + campoProductImage(product,26) + ' <strong style="font-size:.92rem">' + escHtml(product.name) + '</strong><div class="mi-sub">' +
            money(Number(product.price || 0)) + ' por ' + escHtml(product.unit || 'unidade') + '</div></div>' +
        '<div class="quota-summary-grid">' +
            '<div class="quota-metric"><span>Já entregue</span><strong id="quota-delivered"></strong></div>' +
            '<div class="quota-metric"><span>Nova cota</span><strong id="quota-value-label"></strong></div>' +
            '<div class="quota-metric"><span>Saldo</span><strong id="quota-balance"></strong></div>' +
            '<div class="quota-metric"><span>Valor planejado</span><strong id="quota-planned-value"></strong></div>' +
        '</div>' +
        '<div class="quota-progress-block"><div class="quota-progress-head"><span>Uso da cota do associado</span><span id="quota-use-label"></span></div><div class="quota-progress" id="quota-use-progress"><span></span></div></div>' +
        '<div class="quota-progress-block"><div class="quota-progress-head"><span>Meta geral do projeto</span><span id="quota-project-label"></span></div><div class="quota-progress" id="quota-project-progress"><span></span></div></div>' +
        '<div class="quota-progress-block"><div class="quota-progress-head"><span>Teto financeiro do associado</span><span id="quota-financial-label"></span></div><div class="quota-progress" id="quota-financial-progress"><span></span></div></div>' +
        '<div class="quota-edit-grid"><label>Ajustar deslizando<input class="quota-slider" id="quota-range" type="range" min="' + delivered + '" max="' + quickQuotaSliderMaximum() + '" step=".001" value="' + Q.quantity + '"></label>' +
        '<label>Cota máxima (' + escHtml(product.unit || 'un') + ')<input class="field-input" id="quota-number" type="number" min="' + delivered + '" ' + (Number.isFinite(maximum) ? 'max="' + maximum + '"' : '') + ' step=".001" value="' + Q.quantity + '"></label></div>' +
        '<div class="quota-feedback" id="quota-feedback"></div>';

    $('quota-range').addEventListener('input', event => updateQuickQuota(event.target.value));
    $('quota-number').addEventListener('input', event => updateQuickQuota(event.target.value, true));
    $('quota-number').addEventListener('blur', commitQuickQuota);
    refreshQuickQuotaEditor();
    upgradeRegisterIcons(document);
}

function progressTone(element, percent) {
    element.classList.toggle('warning', percent >= 80 && percent < 100);
    element.classList.toggle('danger', percent >= 100);
}

function refreshQuickQuotaEditor(message = '') {
    if (!Q.selected) return;
    const product = Q.selected;
    const delivered = Number(Q.current?.delivered_quantity ?? product.delivered_quantity ?? 0);
    const maximum = quickQuotaMaximum();
    const price = Number(product.price || 0);
    const quantity = Number.isFinite(Q.quantity) ? Q.quantity : 0;
    const financialLimit = Q.limits?.summary?.financial_limit === null
        ? null
        : Number(Q.limits?.summary?.financial_limit || 0);
    const plannedTotal = quickQuotaOtherPlanned() + quantity * price;
    const usePercent = quantity > 0 ? Math.min(100, delivered / quantity * 100) : 0;
    const projectMaximum = product.project_maximum === null ? null : Number(product.project_maximum || 0);
    const projectAllocated = Number(product.allocated_to_others || 0) + quantity;
    const projectPercent = projectMaximum && projectMaximum > 0
        ? Math.min(100, projectAllocated / projectMaximum * 100)
        : 0;
    const financialPercent = financialLimit && financialLimit > 0
        ? Math.min(100, plannedTotal / financialLimit * 100)
        : 0;

    $('quota-delivered').textContent = fmtQty(delivered, product.unit);
    $('quota-value-label').textContent = Number.isFinite(Q.quantity) ? fmtQty(quantity, product.unit) : '—';
    $('quota-balance').textContent = Number.isFinite(Q.quantity) ? fmtQty(Math.max(0, quantity - delivered), product.unit) : '—';
    $('quota-planned-value').textContent = Number.isFinite(Q.quantity) ? money(quantity * price) : '—';
    $('quota-use-label').textContent = Math.round(usePercent) + '% entregue';
    $('quota-use-progress').querySelector('span').style.width = usePercent + '%';
    progressTone($('quota-use-progress'), usePercent);
    $('quota-project-label').textContent = projectMaximum === null
        ? 'Sem meta geral'
        : fmtQty(projectAllocated, product.unit) + ' de ' + fmtQty(projectMaximum, product.unit);
    $('quota-project-progress').querySelector('span').style.width = projectPercent + '%';
    progressTone($('quota-project-progress'), projectPercent);
    $('quota-financial-label').textContent = financialLimit === null
        ? 'Sem teto definido'
        : money(plannedTotal) + ' de ' + money(financialLimit);
    $('quota-financial-progress').querySelector('span').style.width = financialPercent + '%';
    progressTone($('quota-financial-progress'), financialPercent);
    $('quota-feedback').textContent = message || (!Number.isFinite(Q.quantity)
        ? 'Informe uma cota para continuar.'
        : (Number.isFinite(maximum)
            ? 'Máximo disponível agora: ' + fmtQty(maximum, product.unit) + '.'
            : 'Sem limite máximo de quantidade para este produto.')
    );
    const invalid = !Number.isFinite(Q.quantity) || Q.quantity <= 0 || Q.quantity < delivered - .000001 || Q.quantity > maximum + .000001;
    $('quota-feedback').classList.toggle('error', Boolean(message) || invalid);
    $('quota-save-btn').disabled = Q.busy || invalid;
}

function updateQuickQuota(rawValue, fromNumber = false) {
    if (fromNumber) {
        Q.quantity = rawValue === '' ? Number.NaN : Number(String(rawValue).replace(',', '.'));
        refreshQuickQuotaEditor();
        return;
    }
    const parsed = Number(String(rawValue).replace(',', '.'));
    if (!Number.isFinite(parsed)) return;

    const delivered = Number(Q.current?.delivered_quantity ?? Q.selected?.delivered_quantity ?? 0);
    const maximum = quickQuotaMaximum();
    Q.quantity = Math.max(delivered, Math.min(parsed, maximum));
    $('quota-number').value = Q.quantity;
    $('quota-range').max = quickQuotaSliderMaximum();
    $('quota-range').value = Q.quantity;
    refreshQuickQuotaEditor(parsed > maximum + .000001
        ? 'A cota foi limitada pela meta do projeto ou pelo teto financeiro.'
        : ''
    );
}

function commitQuickQuota() {
    if (!Number.isFinite(Q.quantity) || !Q.selected) return;

    const delivered = Number(Q.current?.delivered_quantity ?? Q.selected.delivered_quantity ?? 0);
    const maximum = quickQuotaMaximum();
    Q.quantity = Math.max(delivered, Math.min(Q.quantity, maximum));
    $('quota-number').value = Q.quantity;
    $('quota-range').max = quickQuotaSliderMaximum();
    $('quota-range').value = Q.quantity;
    refreshQuickQuotaEditor();
}

async function saveQuickQuota() {
    if (!Q.selected || Q.busy || !Number.isFinite(Q.quantity)) return;
    const button = $('quota-save-btn');

    try {
        Q.busy = true;
        button.disabled = true;
        button.innerHTML = '<i data-lucide="loader-circle"></i> Salvando';
        const response = await fetch(quotaBaseUrl() + '/limits/product', {
            method: 'PUT',
            headers: {
                Accept: 'application/json',
                'Content-Type': 'application/json',
                'X-CSRF-TOKEN': CSRF,
            },
            body: JSON.stringify({
                product_id: Q.selected.id,
                max_quantity: Number(Q.quantity.toFixed(3)),
            }),
        });
        const data = await response.json();
        if (!response.ok) throw new Error(data.message || Object.values(data.errors || {}).flat()[0] || 'Não foi possível salvar o limite.');

        await loadDemands(S.project.id, S.associate.id);
        closeQuickQuota(true);
        renderModalList('product');
        toast(data.message || 'Limite atualizado.', 'success');
    } catch (error) {
        refreshQuickQuotaEditor(error.message);
    } finally {
        Q.busy = false;
        button.disabled = false;
        button.innerHTML = '<i data-lucide="save"></i> Salvar limite';
        upgradeRegisterIcons(document);
    }
}

async function deleteQuickQuota() {
    if (!Q.current?.delete_url || Q.busy) return;

    const confirmed = await registerConfirm({
        title: 'Remover limite do produto',
        message: 'O limite será removido. As entregas já registradas serão preservadas.',
        confirmLabel: 'Remover limite',
        tone: 'danger',
        icon: 'trash',
    });

    if (!confirmed) return;

    const button = $('quota-delete-btn');

    try {
        Q.busy = true;
        button.disabled = true;

        const response = await fetch(Q.current.delete_url, {
            method: 'DELETE',
            headers: {
                Accept: 'application/json',
                'Content-Type': 'application/json',
                'X-CSRF-TOKEN': CSRF,
            },
            body: '{}',
        });

        const data = await response.json();

        if (!response.ok) {
            throw new Error(
                data.message || 'Não foi possível remover o limite.'
            );
        }

        await loadDemands(S.project.id, S.associate.id);
        closeQuickQuota(true);
        renderModalList('product');
        toast(data.message || 'Limite removido.', 'success');
    } catch (error) {
        refreshQuickQuotaEditor(error.message);
    } finally {
        Q.busy = false;
        button.disabled = false;
    }
}

/* ─── Associate ──────────────────────────────────── */
function selectAssociate(assoc) {
    S.associate = assoc;
    S.dateConfirmed = false;
    $('sel-assoc').classList.add('selected');
    $('assoc-value').textContent = assoc.nickname || assoc.name;
    closeModal('assoc');
    checkFormReady();
    renderSessionItems();
    syncKeyboardStage();
    if (S.project) loadDemands(S.project.id, assoc.id);
}

/* ─── Product ────────────────────────────────────── */
function selectProduct(demand) {
    if (
        S.product
        && Number(S.product.product_id) !== Number(demand.product_id)
    ) {
        clearAppliedProductSubstitution();
        $('f-qty').value = '';
    }

    S.product = demand;
    const el = $('sel-product');
    el.classList.add('selected');
    $('product-value').textContent = demand.product_name;
    const meta = $('product-meta');
    const parts = [];
    if (demand.associate_limit !== null && demand.associate_limit !== undefined) {
        parts.push('Seu limite: ' + fmtQty(demand.associate_limit, demand.product_unit));
        parts.push('Saldo: ' + fmtQty(Math.max(0, demand.associate_remaining), demand.product_unit));
    } else {
        parts.push('Entregue pelo associado: ' + fmtQty(demand.associate_delivered ?? demand.delivered_quantity, demand.product_unit));
    }
    if (demand.project_limit !== null && demand.project_limit !== undefined) {
        parts.push('Saldo do projeto: ' + fmtQty(Math.max(0, demand.project_remaining), demand.product_unit));
    }
    meta.textContent = parts.join(' | ');
    meta.style.display = 'block';
    const qtyInput = $('f-qty');
    if (demand.remaining_quantity !== null && demand.remaining_quantity !== undefined) {
        qtyInput.max = Math.max(0, demand.remaining_quantity);
    } else {
        qtyInput.removeAttribute('max');
    }
    $('f-unit-lbl').textContent = '(' + (demand.product_unit || 'un') + ')';
    $('product-substitution-trigger').hidden = false;
    closeModal('product');
    checkFormReady();
    syncKeyboardStage();
}

function resetProductSelector() {
    clearAppliedProductSubstitution();
    S.product = null;
    const el = $('sel-product');
    el.classList.remove('selected');
    $('product-value').textContent = 'Nenhum selecionado';
    $('product-meta').style.display = 'none';
    $('product-substitution-trigger').hidden = true;
    $('f-qty')?.removeAttribute('max');
    checkFormReady();
    syncKeyboardStage();
}

/* ─── Substituição auxiliar por equivalência financeira ───────── */
function productSubstitutionCustomers(onlyProjectCustomers = true) {
    const allowed = new Set(
        (S.project?.customerIds || []).map(Number)
    );
    const tables = new Set();

    return ALL_CUSTOMERS.filter(customer => {
        const tableId = Number(customer.price_table_id || 0);
        if ((onlyProjectCustomers && !allowed.has(Number(customer.id))) || !tableId || !customer.price_table_name || tables.has(tableId)) {
            return false;
        }
        tables.add(tableId);
        return true;
    });
}

function productSubstitutionReferenceOptions(references, placeholder = true) {
    return (placeholder ? '<option value="">Selecione a tabela de preços</option>' : '')
        + references.map(reference =>
            `<option value="${Number(reference.id)}">${escHtml(reference.price_table_name)} · ${escHtml(reference.name)}</option>`
        ).join('');
}

function clearAppliedProductSubstitution() {
    const noteField = $('f-notes');

    if (noteField && PRODUCT_SUBSTITUTION.appliedNote) {
        noteField.value = String(noteField.value || '')
            .split('\n')
            .filter(line => line.trim() !== PRODUCT_SUBSTITUTION.appliedNote)
            .join('\n')
            .trim();
        syncEntryNotesUi();
    }

    PRODUCT_SUBSTITUTION.appliedNote = '';
    PRODUCT_SUBSTITUTION.appliedTargetId = null;

    const meta = $('product-substitution-meta');
    if (meta) {
        meta.textContent = '';
        meta.hidden = true;
    }

    const trigger = $('product-substitution-trigger');
    trigger?.classList.remove('applied');
    if (trigger) {
        trigger.title = 'Calcular substituição de produto';
    }
}

function resetProductSubstitutionModal() {
    PRODUCT_SUBSTITUTION.targetProducts = [];
    PRODUCT_SUBSTITUTION.actualProducts = [];
    PRODUCT_SUBSTITUTION.targetReference = null;
    PRODUCT_SUBSTITUTION.actualReference = null;
    PRODUCT_SUBSTITUTION.actualProduct = null;
    PRODUCT_SUBSTITUTION.loading = false;
    PRODUCT_SUBSTITUTION.useDifferentTables = false;
    $('product-substitution-advanced').checked = false;
    $('product-substitution-actual-customer-field').hidden = true;
    $('product-substitution-search').value = '';
    $('product-substitution-quantity').value = '';
    $('product-substitution-calculation').hidden = true;
    $('product-substitution-equation').textContent = '';
    $('product-substitution-result').textContent = '';
    $('product-substitution-result').classList.remove('warning');
    $('product-substitution-apply').disabled = true;
}

function openProductSubstitutionDirect() {
    const overlay = $('modal-product-substitution');
    if (!overlay || !S.product) return;

    overlay.classList.add('open');
    overlay.setAttribute('aria-hidden', 'false');
    syncRegisterSheetEnvironment();
}

function openProductSubstitution() {
    if (!S.product) {
        toast('Selecione primeiro o produto que será lançado.', 'info');
        return;
    }

    const projectReferences = productSubstitutionCustomers(true);
    const actualReferenceTables = new Set();
    const references = [...projectReferences, ...productSubstitutionCustomers(false)].filter(reference => {
        const tableId = Number(reference.price_table_id);
        if (actualReferenceTables.has(tableId)) return false;
        actualReferenceTables.add(tableId);
        return true;
    });
    const actualReferences = references;
    if (references.length === 0) {
        toast('Este projeto não possui tabela de preços ativa para calcular a substituição.', 'error');
        return;
    }

    resetProductSubstitutionModal();
    $('product-substitution-target-name').textContent = S.product.product_name;
    $('product-substitution-target-unit').textContent = 'Unidade: ' + (S.product.product_unit || 'un');

    const select = $('product-substitution-customer');
    const actualSelect = $('product-substitution-actual-customer');
    select.innerHTML = productSubstitutionReferenceOptions(references, references.length > 1);
    actualSelect.innerHTML = productSubstitutionReferenceOptions(actualReferences);
    PRODUCT_SUBSTITUTION.customerId = projectReferences.length === 1
        ? Number(projectReferences[0].id)
        : (references.length === 1 ? Number(references[0].id) : null);
    PRODUCT_SUBSTITUTION.actualCustomerId = PRODUCT_SUBSTITUTION.customerId;
    select.value = PRODUCT_SUBSTITUTION.customerId ? String(PRODUCT_SUBSTITUTION.customerId) : '';
    actualSelect.value = PRODUCT_SUBSTITUTION.actualCustomerId ? String(PRODUCT_SUBSTITUTION.actualCustomerId) : '';
    $('product-substitution-customer-field').hidden = references.length === 1;
    $('product-substitution-price-source').textContent = references.length === 1
        ? 'Consultando a tabela de preços…'
        : 'Selecione a tabela do produto lançado. Por padrão, ela também será usada no produto entregue.';

    const key = 'product-substitution';
    registerSheet(
        key,
        openProductSubstitutionDirect,
        () => {
            $('modal-product-substitution')?.classList.remove('open');
            $('modal-product-substitution')?.setAttribute('aria-hidden', 'true');
            syncRegisterSheetEnvironment();
        }
    );

    openProductSubstitutionDirect();
    pushRegisterSheetState(key);
    if (PRODUCT_SUBSTITUTION.customerId) loadProductSubstitutionProducts();
}

function closeProductSubstitution() {
    requestRegisterSheetClose(
        'product-substitution',
        () => {
            $('modal-product-substitution')?.classList.remove('open');
            $('modal-product-substitution')?.setAttribute('aria-hidden', 'true');
            syncRegisterSheetEnvironment();
        }
    );
}

function changeProductSubstitutionCustomer(customerId) {
    PRODUCT_SUBSTITUTION.customerId = Number(customerId);
    if (!PRODUCT_SUBSTITUTION.useDifferentTables) {
        PRODUCT_SUBSTITUTION.actualCustomerId = PRODUCT_SUBSTITUTION.customerId;
        $('product-substitution-actual-customer').value = customerId || '';
    }
    PRODUCT_SUBSTITUTION.actualProduct = null;
    $('product-substitution-calculation').hidden = true;
    $('product-substitution-quantity').value = '';
    $('product-substitution-apply').disabled = true;
    $('product-substitution-price-source').textContent = 'Consultando as tabelas de preços…';
    loadProductSubstitutionProducts();
}

function toggleAdvancedProductSubstitution(enabled) {
    PRODUCT_SUBSTITUTION.useDifferentTables = Boolean(enabled);
    $('product-substitution-actual-customer-field').hidden = !enabled;
    if (!enabled) {
        PRODUCT_SUBSTITUTION.actualCustomerId = PRODUCT_SUBSTITUTION.customerId;
        $('product-substitution-actual-customer').value = PRODUCT_SUBSTITUTION.customerId
            ? String(PRODUCT_SUBSTITUTION.customerId)
            : '';
    }
    PRODUCT_SUBSTITUTION.actualProduct = null;
    $('product-substitution-calculation').hidden = true;
    $('product-substitution-quantity').value = '';
    $('product-substitution-apply').disabled = true;
    loadProductSubstitutionProducts();
}

function changeActualProductSubstitutionCustomer(customerId) {
    PRODUCT_SUBSTITUTION.actualCustomerId = Number(customerId);
    PRODUCT_SUBSTITUTION.actualProduct = null;
    $('product-substitution-calculation').hidden = true;
    $('product-substitution-quantity').value = '';
    $('product-substitution-apply').disabled = true;
    $('product-substitution-price-source').textContent = 'Consultando as tabelas de preços…';
    loadProductSubstitutionProducts();
}

async function fetchProductSubstitutionReference(customerId) {
    const response = await fetch(
        ROUTES.substitutionProducts(customerId) + '?substitution=1',
        { headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' } }
    );
    const data = await response.json();
    if (!response.ok) {
        throw new Error(data.message || data.error || 'Não foi possível consultar os preços.');
    }

    return {
        customerId: Number(data.customer?.id || customerId),
        customerName: data.customer?.name || '',
        tableId: Number(data.price_table?.id || 0),
        tableName: data.price_table?.name || '',
        products: (data.products || []).map(product => ({
            id: Number(product.id),
            name: product.name || 'Produto',
            unit: product.unit || 'un',
            price: Number(product.sale_price || 0),
        })).filter(product => product.price > 0),
    };
}

async function loadProductSubstitutionProducts() {
    const targetCustomerId = Number(PRODUCT_SUBSTITUTION.customerId || 0);
    const actualCustomerId = PRODUCT_SUBSTITUTION.useDifferentTables
        ? Number(PRODUCT_SUBSTITUTION.actualCustomerId || 0)
        : targetCustomerId;
    if (!targetCustomerId) {
        PRODUCT_SUBSTITUTION.targetProducts = [];
        PRODUCT_SUBSTITUTION.actualProducts = [];
        $('product-substitution-price-source').textContent = 'Selecione a tabela do produto lançado.';
        $('product-substitution-list').innerHTML = '<div class="product-substitution-empty">Escolha uma tabela para ver os produtos disponíveis.</div>';
        return;
    }
    if (!actualCustomerId) {
        PRODUCT_SUBSTITUTION.actualProducts = [];
        $('product-substitution-price-source').textContent = 'Selecione a tabela do produto realmente entregue.';
        renderProductSubstitutionProducts();
        return;
    }

    const requestId = ++PRODUCT_SUBSTITUTION.requestId;
    PRODUCT_SUBSTITUTION.loading = true;
    $('product-substitution-list').innerHTML = '<div class="product-substitution-empty">Carregando produtos e preços…</div>';

    try {
        const targetPromise = fetchProductSubstitutionReference(targetCustomerId);
        const [targetReference, actualReference] = await Promise.all([
            targetPromise,
            actualCustomerId === targetCustomerId
                ? targetPromise
                : fetchProductSubstitutionReference(actualCustomerId),
        ]);
        if (requestId !== PRODUCT_SUBSTITUTION.requestId) return;

        PRODUCT_SUBSTITUTION.targetReference = targetReference;
        PRODUCT_SUBSTITUTION.actualReference = actualReference;
        PRODUCT_SUBSTITUTION.targetProducts = targetReference.products;
        PRODUCT_SUBSTITUTION.actualProducts = actualReference.products;
        PRODUCT_SUBSTITUTION.loading = false;
        $('product-substitution-price-source').innerHTML = PRODUCT_SUBSTITUTION.useDifferentTables
            ? `<i class="ph-duotone ph-scales"></i><span><strong>Lançado:</strong> ${escHtml(targetReference.tableName)} · ${escHtml(targetReference.customerName)}<br><strong>Entregue:</strong> ${escHtml(actualReference.tableName)} · ${escHtml(actualReference.customerName)}</span>`
            : `<i class="ph-duotone ph-tag"></i><span><strong>Mesma tabela nos dois produtos:</strong> ${escHtml(targetReference.tableName)} · ${escHtml(targetReference.customerName)}</span>`;
        renderProductSubstitutionProducts();
    } catch (error) {
        if (requestId !== PRODUCT_SUBSTITUTION.requestId) return;
        PRODUCT_SUBSTITUTION.targetProducts = [];
        PRODUCT_SUBSTITUTION.actualProducts = [];
        $('product-substitution-price-source').textContent = error.message;
        $('product-substitution-list').innerHTML = `<div class="product-substitution-empty">${escHtml(error.message)}</div>`;
    } finally {
        if (requestId === PRODUCT_SUBSTITUTION.requestId) {
            PRODUCT_SUBSTITUTION.loading = false;
        }
    }
}

function renderProductSubstitutionProducts() {
    const list = $('product-substitution-list');
    if (!list || PRODUCT_SUBSTITUTION.loading) return;

    const term = normalizeSearch(
        $('product-substitution-search')?.value || ''
    );
    const targetId = Number(S.product?.product_id || 0);
    const products = PRODUCT_SUBSTITUTION.actualProducts.filter(product =>
        product.id !== targetId
        && (!term || normalizeSearch(product.name).includes(term))
    );

    if (products.length === 0) {
        list.innerHTML = '<div class="product-substitution-empty">Nenhum outro produto com preço foi encontrado na tabela selecionada.</div>';
        return;
    }

    list.innerHTML = products.map(product => `
        <button
            type="button"
            class="product-substitution-item${PRODUCT_SUBSTITUTION.actualProduct?.id === product.id ? ' selected' : ''}"
            data-substitution-product="${product.id}"
        >
            <span class="product-substitution-item-icon">${campoProductImage(product)}</span>
            <span class="product-substitution-item-copy">
                <strong>${escHtml(product.name)}</strong>
                <small>${escHtml(product.unit)}</small>
            </span>
            <span class="product-substitution-price">${money(product.price)}/${escHtml(product.unit)}</span>
        </button>
    `).join('');

    list.querySelectorAll('[data-substitution-product]').forEach(button => {
        button.addEventListener('click', () =>
            selectProductSubstitutionProduct(Number(button.dataset.substitutionProduct))
        );
    });
}

function selectProductSubstitutionProduct(productId) {
    PRODUCT_SUBSTITUTION.actualProduct = PRODUCT_SUBSTITUTION.actualProducts.find(
        product => product.id === Number(productId)
    ) || null;

    if (!PRODUCT_SUBSTITUTION.actualProduct) return;

    renderProductSubstitutionProducts();
    $('product-substitution-calculation').hidden = false;
    $('product-substitution-source-unit').textContent = '(' + PRODUCT_SUBSTITUTION.actualProduct.unit + ')';
    $('product-substitution-quantity').value = '';
    updateProductSubstitutionCalculation();
    $('product-substitution-quantity').focus({ preventScroll: true });
}

function productSubstitutionCalculation() {
    const actual = PRODUCT_SUBSTITUTION.actualProduct;
    const target = PRODUCT_SUBSTITUTION.targetProducts.find(product =>
        product.id === Number(S.product?.product_id || 0)
    );
    const actualQuantity = Number(
        $('product-substitution-quantity')?.value || 0
    );

    if (!actual || !target || actualQuantity <= 0 || actual.price <= 0 || target.price <= 0) {
        return null;
    }

    const actualTotal = actualQuantity * actual.price;
    const rawTargetQuantity = actualTotal / target.price;
    const targetQuantity = Number(rawTargetQuantity.toFixed(3));
    const targetTotal = targetQuantity * target.price;

    return {
        actual,
        target,
        actualQuantity,
        actualTotal,
        targetQuantity,
        targetTotal,
        difference: targetTotal - actualTotal,
    };
}

function productSubstitutionQuantity(value) {
    return Number(value || 0).toLocaleString('pt-BR', {
        minimumFractionDigits: 0,
        maximumFractionDigits: 3,
    });
}

function productSubstitutionInputQuantity(value) {
    return Number(value || 0).toFixed(3).replace(/\.?(?:0+)$/, '');
}

function updateProductSubstitutionCalculation() {
    const calculation = productSubstitutionCalculation();
    const equation = $('product-substitution-equation');
    const result = $('product-substitution-result');
    const apply = $('product-substitution-apply');
    const target = PRODUCT_SUBSTITUTION.targetProducts.find(product =>
        product.id === Number(S.product?.product_id || 0)
    );

    result.classList.remove('warning');

    if (!target) {
        equation.textContent = 'O produto que será lançado não possui preço na tabela selecionada.';
        result.innerHTML = '<strong>Escolha outra tabela para o produto lançado</strong><span>O cálculo exige um preço válido para cada produto.</span>';
        result.classList.add('warning');
        apply.disabled = true;
        return;
    }

    if (!calculation) {
        equation.textContent = `Informe a quantidade de ${PRODUCT_SUBSTITUTION.actualProduct?.name || 'produto'} realmente entregue.`;
        result.innerHTML = `<strong>Preço do produto lançado: ${money(target.price)}/${escHtml(target.unit)}</strong><span>O resultado aparecerá aqui.</span>`;
        apply.disabled = true;
        return;
    }

    equation.textContent =
        `${productSubstitutionQuantity(calculation.actualQuantity)} ${calculation.actual.unit}`
        + ` × ${money(calculation.actual.price)} = ${money(calculation.actualTotal)}`
        + ` ÷ ${money(calculation.target.price)}`;

    const maximum = S.product?.remaining_quantity;
    const tooSmall = calculation.targetQuantity < 0.001;
    const overLimit = maximum !== null
        && maximum !== undefined
        && calculation.targetQuantity > Number(maximum) + 0.0005;
    const rounding = Math.abs(calculation.difference) >= 0.005
        ? ` Diferença após arredondar: ${money(calculation.difference)}.`
        : '';

    result.innerHTML = `
        <strong>${productSubstitutionQuantity(calculation.targetQuantity)} ${escHtml(calculation.target.unit)} de ${escHtml(calculation.target.name)}</strong>
        <span>${tooSmall
            ? 'A quantidade convertida ficou abaixo do mínimo de 0,001.'
            : overLimit
                ? `Ultrapassa o saldo disponível de ${productSubstitutionQuantity(maximum)} ${escHtml(calculation.target.unit)}.`
            : `Valor convertido: ${money(calculation.targetTotal)}.${rounding}`}</span>
    `;
    result.classList.toggle('warning', tooSmall || overLimit);
    apply.disabled = tooSmall || overLimit;
}

function applyProductSubstitution() {
    const calculation = productSubstitutionCalculation();
    if (!calculation || $('product-substitution-apply').disabled) {
        toast('Complete o cálculo antes de aplicar a substituição.', 'info');
        return;
    }

    const note =
        `Substituição por equivalência financeira:\n`
        + `• Entregue: ${productSubstitutionQuantity(calculation.actualQuantity)} ${calculation.actual.unit} de ${calculation.actual.name}`
        + ` × ${money(calculation.actual.price)} = ${money(calculation.actualTotal)}.\n`
        + `• Lançado na cota: ${productSubstitutionQuantity(calculation.targetQuantity)} ${calculation.target.unit} de ${calculation.target.name}`
        + ` × ${money(calculation.target.price)} = ${money(calculation.targetTotal)}.`;

    const noteField = $('f-notes');
    let existing = String(noteField.value || '').trim();
    if (PRODUCT_SUBSTITUTION.appliedNote) {
        existing = existing.split('\n')
            .filter(line => line.trim() !== PRODUCT_SUBSTITUTION.appliedNote)
            .join('\n')
            .trim();
    }
    const combined = [existing, note].filter(Boolean).join('\n');

    if (combined.length > 1000) {
        toast('A observação ficou muito longa. Reduza o texto atual antes de aplicar.', 'error');
        return;
    }

    $('f-qty').value = productSubstitutionInputQuantity(
        calculation.targetQuantity
    );
    noteField.value = combined;
    PRODUCT_SUBSTITUTION.appliedNote = note;
    PRODUCT_SUBSTITUTION.appliedTargetId = Number(S.product.product_id);

    const summary =
        `${productSubstitutionQuantity(calculation.actualQuantity)} ${calculation.actual.unit} de ${calculation.actual.name}`
        + ` → ${productSubstitutionQuantity(calculation.targetQuantity)} ${calculation.target.unit}`;
    $('product-substitution-meta').textContent = summary;
    $('product-substitution-meta').hidden = false;
    $('product-substitution-trigger').classList.add('applied');
    $('product-substitution-trigger').title = 'Substituição aplicada: ' + summary;

    toggleEntryNotes(true);
    syncEntryNotesUi();
    checkFormReady();
    closeProductSubstitution();
    toast('Quantidade convertida e observação adicionada.', 'success');
}

/* ─── Form logic ─────────────────────────────────── */
function bindQualityPills() {
    document.querySelectorAll('.quality-group .q-pill').forEach(btn => {
        btn.addEventListener('click', () => {
            const group = btn.closest('.quality-group');
            group.querySelectorAll('.q-pill').forEach(b => b.classList.remove('active'));
            btn.classList.add('active');
            if (group.id !== 'edit-quality-pills') S.quality = btn.dataset.q;
        });
    });
}

function onDateChange(val) {
    if (!val) return;
    const [y, m, d] = val.split('-');
    $('date-display').textContent = d + '/' + m + '/' + y;
    $('sel-date').classList.add('selected');
    S.dateConfirmed = true;
    syncKeyboardStage();
}

function focusDateInput() {
    openCalendarSheet();
}

function clearFilter() {
    ['filter-history-search', 'filter-status', 'filter-associate', 'filter-product', 'filter-date-from', 'filter-date-to'].forEach(id => {
        const el = $(id);
        if (el) el.value = '';
    });
    renderSessionItems();
}

function toggleHistoryFilters() {
    const filter = $('history-filter');
    const button = $('history-filter-toggle');
    if (!filter || !button) return;

    const open = button.getAttribute('aria-expanded') === 'true';
    const nextOpen = !open;

    button.setAttribute('aria-expanded', nextOpen ? 'true' : 'false');
    button.setAttribute(
        'aria-label',
        nextOpen ? 'Ocultar filtros adicionais' : 'Mostrar mais filtros'
    );
    button.title = nextOpen ? 'Ocultar filtros' : 'Mais filtros';

    filter.classList.toggle('filters-expanded', nextOpen);

    upgradeRegisterIcons(filter);
}

function bindQtyInput() {
    $('f-qty').addEventListener('input', checkFormReady);
    $('f-qty').addEventListener('keydown', event => {
        if (event.key !== 'Enter' || event.isComposing || event.defaultPrevented || hasOpenModal()) return;
        event.preventDefault();
        event.stopPropagation();
        if (event.repeat || S.submitting) return;
        if (batch) $('batch-add').click();
        else submitEntry();
    });
}

@include('delivery.partials.product-batch')
@include('delivery.partials.group-distribution-script')

function checkFormReady() {
    const hasProject = !!S.project;
    const hasAssoc   = !!S.associate;
    const hasProd    = !!S.product;
    const hasQty     = parseFloat($('f-qty')?.value || 0) > 0;

    const showForm = hasAssoc && hasProd;
    $('batch-add').hidden = !showForm;
    $('batch-add').disabled = S.submitting || !hasQty || !!batch?.pending;
    renderBatch();
    $('entry-fields').style.display = showForm ? '' : 'none';

    if ($('btn-submit')) {
        $('btn-submit').hidden = !!batch;
        $('btn-submit').disabled = !!batch || !(hasProject && hasAssoc && hasProd && hasQty) || S.submitting;
        $('dot-review-entry').hidden = $('btn-submit').disabled || !S.product?.product_id || !document.getElementById('dotPanel');
        $('btn-submit').setAttribute('aria-busy', S.submitting ? 'true' : 'false');
    }
    document.querySelector('.entry-card')?.classList.toggle('reg-is-saving', S.submitting);
    const hint = $('reg-entry-hint');
    if (hint) {
        hint.textContent = S.submitting ? 'Registrando…'
            : !hasProject ? 'Selecione um projeto'
            : !hasAssoc ? 'Selecione um associado'
            : !hasProd ? 'Escolha o produto'
            : !hasQty ? 'Informe a quantidade'
            : 'Pronto para registrar';
        hint.classList.toggle('ready', hasProject && hasAssoc && hasProd && hasQty && !S.submitting);
    }

    const selProd = $('sel-product');
    if (hasProject) {
        selProd.classList.remove('disabled');
        selProd.setAttribute('aria-disabled', 'false');
    } else {
        selProd.classList.add('disabled');
        selProd.setAttribute('aria-disabled', 'true');
    }
}

function syncKeyboardStage() {
    if (!S.project) {
        S.keyboardStage = 'project';
        return;
    }
    if (!S.associate) {
        S.keyboardStage = 'associate';
        return;
    }
    if (!S.dateConfirmed) {
        S.keyboardStage = 'date';
        return;
    }
    if (!S.product) {
        S.keyboardStage = 'product';
        return;
    }
    S.keyboardStage = 'qty';
}

/* ─── Submit ─────────────────────────────────────── */
// Lume can open the existing controls. Commit still goes through the review path.
document.addEventListener('dot:tools', event => {
    const tools = {
        'Escolher agricultor': () => openModal('assoc'),
        'Escolher produto': () => openModal('product'),
        'Calendário de registro': () => openCalendarSheet(),
        'Substituir produto': () => openProductSubstitution(),
        'Cotas do produto': () => openQuickQuota(),
        'Filtros do histórico': () => {if ($('history-filter-toggle')?.getAttribute('aria-expanded') !== 'true') toggleHistoryFilters();$('history-filter')?.scrollIntoView({block:'center'});},
        'Histórico em tabela': () => setHistoryView('table'),
        'Histórico em cartões': () => setHistoryView('cards'),
        'Conferir integridade': () => {if ($('reg-integrity-list')?.hidden) toggleRegisterIntegrity();$('reg-integrity-list')?.scrollIntoView({block:'center'});},
        'Revisar formulário': () => submitEntry(true),
    };
    if (!S.project) tools['Escolher projeto'] = () => openModal('project');
    Object.assign(event.detail, tools);
});
document.addEventListener('dot:context', event => {
    if (S.project) event.detail.project = Number(S.project.id);
    event.detail.date = $('f-date').value;
});
document.addEventListener('dot:date', event => applyCalendarIso(event.detail));
document.addEventListener('dot:saved', async event => {
    if (!S.project) return;
    if (event.detail.manual && event.detail.receipt) {
        $('f-qty').value = '';
        $('f-notes').value = '';
        checkFormReady();
    }
    await loadProjectDeliveries(S.project.id, true);
});

async function submitEntry(review = false) {
    if (batch) {
        $('batch-panel').scrollIntoView({block:'center'});
        return toast('Adicione o produto à lista ou descarte a lista antes de registrar individualmente.', 'info');
    }
    if (S.submitting) return;

    const qty  = parseFloat($('f-qty').value || 0);
    const date = $('f-date').value;

    if (!S.project)   return toast('Selecione um projeto.', 'error');
    if (!S.associate) return toast('Selecione um associado.', 'error');
    if (!S.product)   return toast('Selecione um produto.', 'error');
    if (!Number.isFinite(qty) || qty <= 0 || !$('f-qty').checkValidity()) {
        $('f-qty').focus();
        return toast('Informe uma quantidade positiva com até três casas decimais.', 'error');
    }
    if (!date)        return toast('Informe a data.', 'error');

    S.submitting = true;
    checkFormReady();

    const payload = {
        sales_project_id  : S.project.id,
        project_demand_id : S.product.id ?? null,
        product_id        : S.product.product_id ?? null,
        associate_id      : S.associate.id,
        delivery_date     : date,
        quantity          : qty,
        quality_grade     : S.quality,
        notes             : $('f-notes').value.trim() || null,
    };

    if (review === true) {
        S.submitting = false;
        checkFormReady();
        const {sales_project_id, ...manual} = payload;
        if (!manual.product_id || document.dispatchEvent(new CustomEvent('dot:review', {cancelable:true, detail:manual}))) {
            toast('Revisão indisponível. Confira os campos e use Registrar Entrega.', 'error');
        }
        return;
    }

    try {
        const res  = await fetch(ROUTES.store, {
            method : 'POST',
            headers: {
                'Content-Type'     : 'application/json',
                'X-CSRF-TOKEN'     : CSRF,
                'X-Requested-With' : 'XMLHttpRequest',
            },
            body: JSON.stringify(payload),
        });
        const data = await res.json();

        if (data.success) {
            toast('Entrega registrada!', 'success');
            const entryCard = document.querySelector('.entry-card');
            entryCard?.classList.remove('reg-saved');
            if (entryCard) { void entryCard.offsetWidth; entryCard.classList.add('reg-saved'); }
            window.setTimeout(() => entryCard?.classList.remove('reg-saved'), 850);
            addSessionItem({
                id           : data.delivery.id,
                projectId    : S.project.id,
                associateId  : S.associate.id,
                productName  : S.product.product_name,
                productUnit  : S.product.product_unit || 'un',
                associateName: S.associate.name,
                qty          : qty,
                date         : date,
                quality      : S.quality,
                notes        : payload.notes || '',
                status       : 'pending',
                distributedQty: 0,
                distributions : [],
                has_billed   : false,
                dist_net_value: 0,
                customerIds   : S.project?.customerIds || [],
                defaultCustomerId: S.project?.defaultCustomerId || null,
                limit: {
                    associate_limit: S.product.associate_limit ?? null,
                    associate_delivered: (S.product.associate_delivered || 0) + qty,
                    associate_remaining: S.product.associate_limit == null ? null : Math.max(0, S.product.associate_limit - (S.product.associate_delivered || 0) - qty),
                    associate_percent: S.product.associate_limit > 0 ? Math.min(100, (((S.product.associate_delivered || 0) + qty) / S.product.associate_limit) * 100) : null,
                    project_remaining: S.product.project_limit == null ? null : Math.max(0, S.product.project_remaining - qty),
                },
            });
            await loadProjectDeliveries(S.project.id, true);
            S.product = null;
            resetProductSelector();
            $('f-qty').value  = '';
            $('f-notes').value = '';
            toggleEntryNotes(false);
            document.querySelectorAll('#quality-group .q-pill').forEach(b => b.classList.remove('active'));
            document.querySelector('#quality-group .q-pill[data-q="A"]').classList.add('active');
            S.quality = 'A';
            checkFormReady();
            if (S.project) loadDemands(S.project.id);
        } else {
            toast(data.message || 'Erro ao registrar.', 'error');
        }
    } catch (e) {
        toast('Erro de comunicação: ' + e.message, 'error');
    } finally {
        S.submitting = false;
        checkFormReady();
    }
}


/* ─── Observação da nova entrega ─────────────────── */
function syncEntryNotesUi() {
    const field = $('f-notes');
    const wrap = $('reg-notes-field');
    const button = $('reg-notes-toggle');
    const hint = $('reg-notes-toggle-hint');

    if (!field || !wrap || !button) return;

    const hasValue = !!String(field.value || '').trim();
    const open = !wrap.hidden;

    button.classList.toggle('open', open);
    button.classList.toggle('has-value', hasValue);
    button.setAttribute('aria-expanded', open ? 'true' : 'false');

    if (hint) {
        hint.textContent = hasValue ? 'Observação adicionada' : 'Opcional';
    }
}

function toggleEntryNotes(force = null) {
    const field = $('f-notes');
    const wrap = $('reg-notes-field');

    if (!field || !wrap) return;

    const shouldOpen = force === null
        ? wrap.hidden
        : !!force;

    wrap.hidden = !shouldOpen;
    syncEntryNotesUi();

    if (shouldOpen && !isCompactDevice()) {
        window.setTimeout(() => {
            field.focus({ preventScroll: true });
        }, 20);
    }
}

/* ─── Session list (agora com cards mobile) ──────── */
function addSessionItem(item) {
    if (item.distributedQty  === undefined) item.distributedQty  = 0;
    if (item.distributions   === undefined) item.distributions   = [];
    if (item.has_billed      === undefined) item.has_billed      = false;
    if (item.dist_net_value  === undefined) item.dist_net_value  = 0;
    S.items.unshift(item);
    renderSessionItems();
}

function renderSessionItems() {
    preserveRegisterHistoryPosition(drawSessionItems);
}

function preserveRegisterHistoryPosition(update) {
    const list = $('session-list');
    const table = $('session-table-wrap');
    const visibleRows = () => [...document.querySelectorAll('[data-history-delivery]')].filter(row => row.getClientRects().length);
    const rows = visibleRows();
    const viewportTop = document.querySelector('.app-header')?.getBoundingClientRect().bottom || 0;
    const index = rows.findIndex(row => {
        const rect = row.getBoundingClientRect();
        return rect.bottom > viewportTop && rect.top < window.innerHeight;
    });
    const focusedRow = document.activeElement?.closest('[data-history-delivery]');
    const focusedRect = focusedRow?.getBoundingClientRect();
    const activeRow = focusedRect && focusedRect.bottom > viewportTop && focusedRect.top < window.innerHeight
        ? focusedRow : null;
    const candidates = index < 0 ? [] : [activeRow, rows[index], rows[index + 1], rows[index - 1]].filter(Boolean);
    const positions = candidates.map(row => [row.dataset.historyDelivery, row.getBoundingClientRect().top]);
    const openGroups = new Set([...list.querySelectorAll('.session-collapsible[open]')].map(group => group.dataset.historyGroup));
    const horizontal = table?.scrollLeft || 0;
    const scrollY = registerBodyLockActive ? registerLockedScrollY : window.scrollY;

    update();

    list.querySelectorAll('.session-collapsible').forEach(group => {
        group.open = openGroups.has(group.dataset.historyGroup);
    });
    if (table) table.scrollLeft = horizontal;
    const updatedRows = new Map(visibleRows().map(row => [row.dataset.historyDelivery, row]));
    const anchor = positions.find(([id]) => updatedRows.has(id));
    const delta = anchor ? updatedRows.get(anchor[0]).getBoundingClientRect().top - anchor[1] : 0;
    const target = Math.max(0, (anchor && !registerBodyLockActive ? window.scrollY : scrollY) + delta);
    if (registerBodyLockActive) {
        registerLockedScrollY = target;
        document.body.style.top = `-${target}px`;
    } else {
        window.scrollTo({top: target, behavior: 'instant'});
    }
}

function drawSessionItems() {
    const list  = $('session-list');
    const count = $('session-count');
    const empty = $('session-empty');
    const titleEl = $('session-list-title');
    const projectId = S.project?.id ?? null;

    if (titleEl) {
        titleEl.textContent = S.project ? 'Historico - ' + S.project.title : 'Historico de entregas';
    }

    const filtered = projectId
        ? S.items.filter(i => i.projectId === projectId)
        : S.items.filter(i => !i.projectId);

    const searchText  = normalizeSearch($('filter-history-search')?.value || '');
    const status      = ($('filter-status')?.value || '').trim();
    const assocSearch = normalizeSearch($('filter-associate')?.value || '');
    const prodSearch  = normalizeSearch($('filter-product')?.value || '');
    const dateFrom    = ($('filter-date-from')?.value || '').trim();
    const dateTo      = ($('filter-date-to')?.value || '').trim();
    const usingFilter = !!(searchText || status || assocSearch || prodSearch || dateFrom || dateTo);

    const renderList = filtered.filter(i => {
        const itemStatus  = i.status || 'pending';
        const assocText   = normalizeSearch(i.associateName || '');
        const productText = normalizeSearch(i.productName || '');
        const dateText    = normalizeSearch(`${i.date || ''} ${i.date ? fmtDate(i.date) : ''}`);
        const fullText    = `${dateText} ${assocText} ${productText}`;

        if (searchText && !fullText.includes(searchText)) return false;
        if (status && itemStatus !== status) return false;
        if (assocSearch && !assocText.includes(assocSearch)) return false;
        if (prodSearch && !productText.includes(prodSearch)) return false;
        if (dateFrom && i.date < dateFrom) return false;
        if (dateTo && i.date > dateTo) return false;
        return true;
    });

    const perPage = S.listPerPage === 'all' ? renderList.length || 1 : parseInt(S.listPerPage || 30, 10);
    const totalPages = Math.max(1, Math.ceil(renderList.length / perPage));
    S.listPage = Math.min(Math.max(S.listPage || 1, 1), totalPages);
    const pageStart = (S.listPage - 1) * perPage;
    const pageItems = renderList.slice(pageStart, pageStart + perPage);

    Array.from(list.children).forEach(c => { if (c !== empty) c.remove(); });

    if (renderList.length === 0) {
        if (empty) {
            empty.textContent = usingFilter
                ? 'Nenhuma entrega encontrada para os filtros aplicados'
                : (projectId ? 'Nenhuma entrega registrada para este projeto' : 'Selecione um projeto para ver o historico de entregas');
            empty.style.display = 'block';
        }
        count.textContent = '';
        const tableBody = $('session-table-body');
        if (tableBody) tableBody.innerHTML = '';
        updateSessionPagination(0, 0, 0, 0, 1);
        applyHistoryView();

        /*
         * Mesmo que a preferência desktop seja tabela, estados vazios
         * precisam continuar visíveis.
         */
        list.style.display = 'grid';
        const tableWrap = $('session-table-wrap');
        if (tableWrap) {
            tableWrap.hidden = true;
            tableWrap.style.display = 'none';
        }

        return;
    }

    if (empty) empty.style.display = 'none';
    count.textContent = renderList.length + (usingFilter ? '/' + filtered.length : '') + ' registro' + (renderList.length !== 1 ? 's' : '');
    updateSessionPagination(renderList.length, pageStart + 1, Math.min(pageStart + perPage, renderList.length), S.listPage, totalPages);

    function buildActionsHtml(item, labelClass = 'dc-action-label') {
        const statusClass = item.status || 'pending';
        const isPending = statusClass === 'pending';
        const isApproved = statusClass === 'approved';
        const isRejected = statusClass === 'rejected';
        const isBilled = !!item.has_billed;

        let buttons = item.notes
            ? `<button class="delivery-note-trigger dc-action notes" type="button"
                data-delivery-notes="${escAttr(item.notes)}"
                data-delivery-notes-title="Observações da entrega"
                data-delivery-notes-meta="${escAttr(item.productName + ' · ' + item.associateName)}"
                title="Observações" aria-label="Observações">
                    <i class="ph-duotone ph-chat-text"></i>
                    <span class="${labelClass}">Observações</span>
               </button>`
            : '';

        if (Array.isArray(item.quantityAdjustments) && item.quantityAdjustments.length) {
            const history = item.quantityAdjustments.map(adjustment => {
                const kind = adjustment.kind === 'return' ? 'Devolução' : 'Rejeição';
                const author = adjustment.created_by ? ` · ${adjustment.created_by}` : '';
                const timestamp = adjustment.created_at ? ` · ${adjustment.created_at}` : '';
                return `${kind}: ${fmtQty(adjustment.quantity, item.productUnit)}${timestamp}${author}\nMotivo: ${adjustment.reason}`;
            }).join('\n\n');

            buttons += `<button class="delivery-note-trigger dc-action notes" type="button"
                data-delivery-notes="${escAttr(history)}"
                data-delivery-notes-title="Histórico de rejeições e devoluções"
                data-delivery-notes-meta="${escAttr(item.productName + ' · ' + item.associateName)}"
                title="Histórico de ajustes" aria-label="Histórico de ajustes">
                    <i class="ph-duotone ph-clock-counter-clockwise"></i>
                    <span class="${labelClass}">Histórico</span>
               </button>`;
        }

        if (isPending) {
            buttons += `<button class="btn-approve btn-xs dc-action approve" data-action="approve" data-id="${item.id}" title="Aprovar entrega" aria-label="Aprovar entrega"><i class="ph-duotone ph-check-circle"></i><span class="${labelClass}">Aprovar</span></button>`;
            buttons += `<button class="btn-reject btn-return-delivery btn-xs dc-action reject" data-id="${item.id}" data-mode="rejection" data-product="${escAttr(item.productName)}" data-unit="${escAttr(item.productUnit)}" data-current="${item.qty}" data-available="${item.returnableQty}" title="Rejeitar total ou parcialmente" aria-label="Rejeitar total ou parcialmente"><i class="ph-duotone ph-x-circle"></i><span class="${labelClass}">Rejeitar</span></button>`;
            buttons += `<button class="btn-edit btn-xs dc-action edit" data-action="edit" data-id="${item.id}" title="Editar entrega" aria-label="Editar entrega"><i class="ph-duotone ph-pencil-simple"></i><span class="${labelClass}">Editar</span></button>`;
            if (!isBilled) {
                buttons += `<button class="btn-delete-approved btn-xs dc-action delete" data-action="delete" data-id="${item.id}" title="Excluir entrega pendente" aria-label="Excluir entrega pendente"><i class="ph-duotone ph-trash"></i><span class="${labelClass}">Excluir</span></button>`;
            }
        } else if (isApproved) {
            buttons += `<button class="btn-distribute btn-xs dc-action distribute" data-action="distribute" data-id="${item.id}" title="Distribuir entrega" aria-label="Distribuir entrega"><i class="ph-duotone ph-git-merge"></i><span class="${labelClass}">Distribuir</span></button>`;
            buttons += `<button class="btn-edit btn-xs dc-action edit" data-action="edit" data-id="${item.id}" title="Editar entrega" aria-label="Editar entrega"><i class="ph-duotone ph-pencil-simple"></i><span class="${labelClass}">Editar</span></button>`;
            if (Number(item.returnableQty||0) > .00005) buttons += `<button class="btn-reject btn-return-delivery btn-xs dc-action reject" data-id="${item.id}" data-mode="return" data-product="${escAttr(item.productName)}" data-unit="${escAttr(item.productUnit)}" data-current="${item.qty}" data-available="${item.returnableQty}" title="Registrar devolução" aria-label="Registrar devolução"><i class="ph-duotone ph-arrow-u-down-left"></i><span class="${labelClass}">Devolver</span></button>`;

            if (!isBilled) {
                buttons += `<button class="btn-delete-approved btn-xs dc-action delete" data-action="delete-approved" data-id="${item.id}" title="Excluir entrega" aria-label="Excluir entrega"><i class="ph-duotone ph-trash"></i><span class="${labelClass}">Excluir</span></button>`;
            }
        } else if (isRejected) {
            if (!isBilled) {
                buttons += `<button class="btn-delete-approved btn-xs dc-action delete" data-action="delete" data-id="${item.id}" title="Excluir entrega rejeitada" aria-label="Excluir entrega rejeitada"><i class="ph-duotone ph-trash"></i><span class="${labelClass}">Excluir</span></button>`;
            }
        } else if (!isApproved && !isBilled) {
            buttons += `<button class="btn-delete-approved btn-xs dc-action delete" data-action="delete" data-id="${item.id}" title="Excluir entrega" aria-label="Excluir entrega"><i class="ph-duotone ph-trash"></i><span class="${labelClass}">Excluir</span></button>`;
        }

        return buttons;
    }

    function buildTableRow(item) {
        const distQty = parseFloat(item.distributedQty || 0);
        const totalQty = parseFloat(item.qty || 0);
        const rawPercent = totalQty > 0 ? Math.round((distQty / totalQty) * 100) : 0;
        const overDist = distQty > totalQty + 0.0005;
        const distPercent = Math.min(Math.max(rawPercent, 0), 100);
        const statusClass = item.status || 'pending';
        const visualClass = statusClass === 'approved' && distPercent >= 100 && !overDist
            ? 'distributed'
            : statusClass;
        const stateLabel = getDeliveryStateLabel(statusClass, distPercent, overDist);
        const stateIcon = getDeliveryStateIcon(statusClass, distPercent, overDist);
        const distJson = escAttr(JSON.stringify(item.distributions || []));
        const dateLabel = item.date ? isoToBr(item.date) : '—';
        const actions = buildActionsHtml(item, 'reg-table-action-label');

        return `
            <tr
                class="status-${visualClass}"
                data-history-delivery="${item.id}"
                data-delivery-id="${item.id}"
                data-total-qty="${totalQty}"
                data-unit="${escAttr(item.productUnit || '')}"
                data-product="${escAttr(item.productName)}"
                data-distributions="${distJson}"
                data-distributed="${distQty}"
            >
                <td>
                    <div class="reg-table-date">
                        <span class="reg-table-state" title="${escAttr(stateLabel)}" aria-label="${escAttr(stateLabel)}">${stateIcon}</span>
                        <strong>${escHtml(dateLabel)}</strong>
                    </div>
                </td>

                <td class="reg-session-associate" title="${escAttr(item.associateName)}">${escHtml(item.associateName)}</td>
                <td class="reg-session-product" title="${escAttr(item.productName)}">${escHtml(item.productName)}</td>
                <td class="reg-session-qty">${fmtQty(totalQty, item.productUnit)}</td>

                <td>
                    <div class="reg-table-control-row">
                        <button
                            type="button"
                            class="reg-table-dist"
                            data-summary="1"
                            title="${overDist ? 'Distribuição acima da quantidade registrada' : (distPercent >= 100 ? 'Totalmente distribuído' : 'Ver distribuição')}"
                            aria-label="Ver distribuição de ${escAttr(item.productName)}"
                        >
                            <span class="reg-table-dist-bar">
                                <span
                                    class="reg-table-dist-fill ${overDist ? 'over' : (distPercent >= 100 ? 'full' : 'partial')}"
                                    style="display:block;width:${overDist ? 100 : distPercent}%"
                                ></span>
                            </span>

                            <span class="reg-session-dist-text">${overDist ? '!' : distPercent + '%'}</span>
                        </button>

                    </div>
                </td>
                <td class="reg-table-action-cell">
                    <div class="reg-table-actions">${actions}</div>
                    </div>
                </td>
            </tr>
        `;
    }

    function buildCard(item) {
        const distQty = parseFloat(item.distributedQty || 0);
        const totalQty = parseFloat(item.qty || 0);
        const distPercent = totalQty > 0 ? Math.min(Math.round((distQty / totalQty) * 100), 100) : 0;
        const overDist = distQty > totalQty;
        const displayPercent = overDist ? 100 : distPercent;
        const statusClass = item.status || 'pending';
        const visualClass = statusClass === 'approved' && distPercent >= 100 && !overDist ? 'distributed' : statusClass;
        const isPending = statusClass === 'pending';
        const isApproved = statusClass === 'approved';
        const isRejected = statusClass === 'rejected';
        const isBilled = !!item.has_billed;
        const netValue = parseFloat(item.dist_net_value || 0);
        const dateStr = item.date ? fmtDate(item.date) + '/' + (item.date.split('-')[0]?.slice(2) || '') : '';
        const stateLabel = getDeliveryStateLabel(statusClass, distPercent, overDist);
        const stateIcon = getDeliveryStateIcon(statusClass, distPercent, overDist);
        const distJson = escAttr(JSON.stringify(item.distributions || []));
        const billedTag = isBilled ? '<span class="mc-billed">Fat.</span>' : '';
        const statusTag = `${isRejected ? '<span class="mc-status-pill rejected">Rejeitada</span>' : ''}${Number(item.adjustedQty||0)>0?`<span class="mc-status-pill rejected">${fmtQty(item.adjustedQty,item.productUnit)} ajustados</span>`:''}`;
        const limit = item.limit || {};
        const limitPct = limit.associate_percent == null ? null : Math.min(100, Number(limit.associate_percent));
        const limitColor = limitPct == null ? '#94a3b8' : limitPct >= 100 ? '#dc2626' : limitPct >= 80 ? '#d97706' : '#059669';
        const limitHtml = limit.associate_limit == null ? '' : `<div style="display:grid;grid-template-columns:auto 1fr auto;align-items:center;gap:.45rem;font-size:.75rem;color:var(--color-text-muted);padding:.2rem 0"><span>Limite</span><div style="height:5px;background:#e5e7eb;border-radius:4px;overflow:hidden"><span style="display:block;height:100%;width:${limitPct}%;background:${limitColor}"></span></div><strong style="color:var(--color-text)">${fmtQty(limit.associate_remaining,item.productUnit)} livres</strong></div>`;

        const actionsHtml = buildActionsHtml(item);

        return `<article class="mobile-card delivery-card-v2 status-${visualClass}" id="row-${item.id}" data-history-delivery="${item.id}" data-total-qty="${totalQty}" data-unit="${escAttr(item.productUnit || '')}" data-product="${escAttr(item.productName)}" data-distributions="${distJson}" data-distributed="${distQty}">
            <div class="dc-head mc-head"><div class="dc-main"><div class="dc-context"><span class="dc-context-item dc-primary-person"><span class="reg-person-avatar" aria-hidden="true">${escHtml(initials(item.associateName))}</span><strong class="dc-associate mc-associate" title="${escAttr(item.associateName)}">${escHtml(item.associateName)}</strong></span><span class="dc-context-item date"><i class="ph-duotone ph-calendar-dots"></i>${dateStr}</span></div><div class="dc-product-line"><i class="ph-duotone ph-package" aria-hidden="true"></i><strong class="dc-product mc-head-product" title="${escAttr(item.productName)}">${escHtml(item.productName)}</strong>${statusTag}${billedTag}</div></div><div class="dc-side"><strong class="dc-qty mc-head-qty">${fmtQty(totalQty,item.productUnit)}</strong><span class="mc-state-icon" title="${escAttr(stateLabel)}" role="img" aria-label="${escAttr(stateLabel)}">${stateIcon}</span></div></div>
            <div class="dc-body mc-body">${limit.associate_limit == null ? '' : `<div class="dc-meter dc-limit-meter ${limitPct >= 100 ? 'red' : limitPct >= 80 ? 'amber' : 'green'}"><div class="dc-meter-head"><span class="dc-meter-label"><i class="ph-duotone ph-gauge"></i>Cota</span><strong class="dc-meter-value">${fmtQty(limit.associate_remaining,item.productUnit)} livres</strong></div><div class="dc-track"><span style="width:${limitPct}%"></span></div></div>`}<div class="dc-meter dc-distribution"><div class="dc-meter-head"><span class="dc-meter-label"><i class="ph-duotone ph-git-merge"></i>Distribuição</span><strong class="dc-meter-value">${overDist ? 'Excedeu ' + fmtQty(distQty-totalQty,item.productUnit) : distPercent >= 100 ? 'Concluída' : fmtQty(totalQty-distQty,item.productUnit) + ' restantes'}</strong></div><div class="mc-dist-indicator" role="button" tabindex="0" data-summary="1"><div class="mc-dist-bar-bg"><div class="mc-dist-bar-fill ${overDist ? 'over' : distPercent >= 100 ? 'full' : 'partial'}" style="width:${displayPercent}%"></div></div><span class="mc-dist-text">${overDist ? '!' : distPercent + '%'}</span></div></div>${netValue > 0 ? `<strong class="mc-net">${money(netValue)}</strong>` : ''}<div class="dc-actions mc-actions">${actionsHtml}</div></div></article>`;
    }

    function buildSectionHeader(label) {
        const h = document.createElement('div');
        h.className = 'session-section-header';
        h.textContent = label;
        return h;
    }

    function buildCollapsibleSection(label, items) {
        const section = document.createElement('details');
        section.className = 'session-collapsible';
        section.dataset.historyGroup = `${projectId}:${S.associate?.id ?? ''}:${label}`;
        const summary = document.createElement('summary');
        summary.innerHTML = `
            <span class="session-other-main">
                <i class="ph-duotone ph-users-three" aria-hidden="true"></i>
                <strong>${escHtml(label)}</strong>
            </span>

            <span class="session-other-cta">
                Ver ${items.length}
                <i class="ph-duotone ph-caret-down" aria-hidden="true"></i>
            </span>
        `;
        const content = document.createElement('div');
        content.className = 'session-collapsible-list';
        items.forEach(item => {
            const card = document.createElement('div');
            card.innerHTML = buildCard(item);
            content.appendChild(card.firstElementChild);
        });
        section.append(summary, content);
        return section;
    }

    if (S.associate) {
        const assocItems = pageItems.filter(i => i.associateId === S.associate.id || (!i.associateId && i.associateName === S.associate.name));
        const othersItems = pageItems.filter(i => i.associateId !== S.associate.id && (i.associateId || i.associateName !== S.associate.name));

        if (assocItems.length > 0) {
            list.appendChild(buildSectionHeader(S.associate.name));
            assocItems.forEach(item => {
                const card = document.createElement('div');
                card.innerHTML = buildCard(item);
                list.appendChild(card.firstElementChild);
            });
        }
        if (othersItems.length > 0) {
            list.appendChild(buildCollapsibleSection('Outros produtores', othersItems));
        }
    } else {
        pageItems.forEach(item => {
            const card = document.createElement('div');
            card.innerHTML = buildCard(item);
            list.appendChild(card.firstElementChild);
        });
    }

    const tableBody = $('session-table-body');

    if (tableBody) {
        tableBody.innerHTML = pageItems.map(buildTableRow).join('');
    }

    applyHistoryView();
    upgradeRegisterIcons(document);
}
/* Helpers */
function fmtQty(n, unit) {
    const num = parseFloat(n) || 0;
    const str = num % 1 === 0 ? num.toString() : num.toFixed(2).replace(/\.?0+$/, '');
    return str + (unit ? '\u00a0' + unit : '');
}
function money(value) {
    return Number(value || 0).toLocaleString('pt-BR', {
        style: 'currency',
        currency: 'BRL',
    });
}
function fmtDate(iso) {
    if (!iso) return '';
    const [y, m, d] = iso.split('-');
    return d + '/' + m;
}
function escHtml(str) {
    return (str || '').replace(/&/g,'&amp;').replace(/</g,'&lt;').replace(/>/g,'&gt;').replace(/"/g,'&quot;');
}

/* ─── Delete item (pendente ou aprovada) ──────────── */
function escAttr(str) {
    return escHtml(str).replace(/'/g, '&#039;');
}
function getDeliveryStateLabel(status, percent, over) {
    if (over) return 'Distribuicao acima da quantidade registrada';
    if (status === 'approved' && percent >= 100) return 'Aprovada e 100% distribuida';
    if (status === 'approved') return 'Aprovada com distribuicao pendente';
    if (status === 'pending') return 'Pendente de aprovacao';
    if (status === 'rejected') return 'Rejeitada';
    return 'Cancelada';
}
function getDeliveryStateIcon(status, percent, over) {
    if (over) {
        return '<i class="ph-duotone ph-warning"></i>';
    }

    if (status === 'approved' && percent >= 100) {
        return '<i class="ph-duotone ph-check-circle"></i>';
    }

    if (status === 'approved') {
        return '<i class="ph-duotone ph-plus-circle"></i>';
    }

    if (status === 'pending') {
        return '<i class="ph-duotone ph-clock"></i>';
    }

    if (status === 'rejected') {
        return '<i class="ph-duotone ph-x-circle"></i>';
    }

    return '<i class="ph-duotone ph-minus-circle"></i>';
}
function updateSessionPagination(total, start, end, page, totalPages) {
    const wrap = $('session-pagination');
    if (!wrap) return;
    wrap.style.display = total > 0 ? 'flex' : 'none';
    $('session-page-info').textContent = total > 0 ? `${start}-${end} de ${total}` : '';
    $('session-prev').disabled = page <= 1;
    $('session-next').disabled = page >= totalPages;
}
function setSessionPageSize(value) {
    S.listPerPage = value === 'all' ? 'all' : parseInt(value || 30, 10);
    S.listPage = 1;
    renderSessionItems();
}
function changeSessionPage(delta) {
    S.listPage = Math.max(1, (S.listPage || 1) + delta);
    renderSessionItems();
}
function parseCardDistributions(card) {
    try { return JSON.parse(card?.dataset?.distributions || '[]') || []; }
    catch (e) { return []; }
}
function openDistSummaryFromElement(element) {
    const product = element?.dataset?.product || 'Produto';
    const unit = element?.dataset?.unit || '';
    const totalQty = parseFloat(element?.dataset?.totalQty || 0);
    const distQty = parseFloat(element?.dataset?.distributed || 0);
    const distributions = parseCardDistributions(element);

    const remaining = Math.max(0, totalQty - distQty);
    const rawPercent = totalQty > 0
        ? Math.round((distQty / totalQty) * 100)
        : 0;
    const percent = Math.max(0, rawPercent);
    const widthPercent = Math.min(100, percent);
    const over = distQty > totalQty + 0.0005;
    const complete = !over && totalQty > 0 && distQty >= totalQty - 0.0005;

    $('dist-summary-title').textContent = product;
    $('dist-summary-sub').textContent = distributions.length
        ? `${distributions.length} destino${distributions.length !== 1 ? 's' : ''}`
        : 'Nenhuma distribuição registrada';

    const progressClass = over
        ? ' over'
        : complete
            ? ' complete'
            : '';

    $('dist-summary-overview').innerHTML = `
        <div class="dist-summary-metric">
            <span>Entrega</span>
            <strong>${fmtQty(totalQty, unit)}</strong>
        </div>

        <div class="dist-summary-metric">
            <span>Distribuído</span>
            <strong>${fmtQty(distQty, unit)}</strong>
        </div>

        <div class="dist-summary-metric">
            <span>${over ? 'Excedente' : 'Saldo'}</span>
            <strong>${fmtQty(over ? distQty - totalQty : remaining, unit)}</strong>
        </div>

        <div class="dist-summary-progress">
            <div class="dist-summary-progress-track">
                <span
                    class="dist-summary-progress-fill${progressClass}"
                    style="width:${widthPercent}%"
                ></span>
            </div>
            <strong>${percent}%</strong>
        </div>
    `;

    $('dist-summary-list').innerHTML = distributions.length
        ? distributions.map((d, index) => {
            const customer =
                d.customer
                || d.customer_name
                || d.customerName
                || 'Cliente';

            const qty = parseFloat(d.qty || d.quantity || 0);
            const net = parseFloat(d.net || d.net_value || 0);

            return `
                <div class="dist-summary-row">
                    <span class="dist-summary-row-icon" aria-hidden="true">
                        <i class="ph-duotone ph-buildings"></i>
                    </span>

                    <div class="dist-summary-row-main">
                        <strong>${escHtml(customer)}</strong>
                        <small>Destino ${index + 1}</small>
                    </div>

                    <div class="dist-summary-row-values">
                        <strong>${fmtQty(qty, unit)}</strong>
                        ${net > 0
                            ? `<small>R$ ${net.toFixed(2).replace('.', ',')}</small>`
                            : '<small>Sem valor líquido</small>'}
                    </div>
                </div>
            `;
        }).join('')
        : `
            <div class="dist-summary-row">
                <span class="dist-summary-row-icon" aria-hidden="true">
                    <i class="ph-duotone ph-git-merge"></i>
                </span>
                <div class="dist-summary-row-main">
                    <strong>Nenhuma distribuição</strong>
                    <small>Esta entrega ainda não foi rateada.</small>
                </div>
                <div class="dist-summary-row-values">
                    <strong>0%</strong>
                </div>
            </div>
        `;

    registerSheet(
        'dist-summary',
        () => {
            $('dist-summary-overlay')?.classList.add('open');
            $('dist-summary-overlay')?.setAttribute('aria-hidden', 'false');
        },
        () => {
            $('dist-summary-overlay')?.classList.remove('open');
            $('dist-summary-overlay')?.setAttribute('aria-hidden', 'true');
        }
    );

    $('dist-summary-overlay')?.classList.add('open');
    $('dist-summary-overlay')?.setAttribute('aria-hidden', 'false');

    pushRegisterSheetState('dist-summary');
    upgradeRegisterIcons(document);
}

function openDistSummaryFromCard(card) {
    openDistSummaryFromElement(card);
}

function closeDistSummary() {
    requestRegisterSheetClose(
        'dist-summary',
        () => {
            $('dist-summary-overlay')?.classList.remove('open');
            $('dist-summary-overlay')?.setAttribute('aria-hidden', 'true');
        }
    );
}
async function deleteItem(id, btn, isApproved = false) {
    const msg = isApproved
        ? 'Excluir esta entrega aprovada? As distribuições associadas também serão removidas.'
        : 'Excluir este registro?';
    const confirmation = await window.SgcConfirmDestructiveAction(
        id,
        msg,
        `/${TENANT}/delivery/deliveries/${id}/confirmation`
    );
    if (!confirmation) return;
    btn.disabled = true;

    try {
        const csrfToken = confirmation.csrf_token || registerCsrfToken();
        delete confirmation.csrf_token;
        const res  = await fetch(ROUTES.del(id), {
            method : 'DELETE',
            headers: {
                'X-CSRF-TOKEN': csrfToken,
                'X-Requested-With': 'XMLHttpRequest',
                'Content-Type': 'application/json',
                'Accept': 'application/json',
            },
            body: JSON.stringify(confirmation),
        });
        const data = await res.json();
        if (data.success || res.status === 200) {
            S.items = S.items.filter(i => i.id !== id);
            if (S.project) await loadProjectDeliveries(S.project.id, true);
            else renderSessionItems();
            toast('Registro excluído.', 'info');
        } else {
            toast(data.message || 'Não foi possível excluir.', 'error');
            btn.disabled = false;
        }
    } catch (e) {
        toast('Erro: ' + e.message, 'error');
        btn.disabled = false;
    }
}

/* ─── Action delegation ────────────────────────── */
document.addEventListener('delivery-quantity-adjusted', async event => {
    if (S.project) await loadProjectDeliveries(S.project.id, true);
    else renderSessionItems();
    toast(event.detail?.message || 'Ajuste de quantidade registrado.', 'info');
});

document.addEventListener('click', function (e) {
    const cardSummary = e.target.closest('.mc-dist-indicator[data-summary]');
    if (cardSummary && cardSummary.closest('#session-list')) {
        openDistSummaryFromElement(cardSummary.closest('.mobile-card'));
        return;
    }

    const tableSummary = e.target.closest('.reg-table-dist[data-summary]');
    if (tableSummary && tableSummary.closest('#session-table-wrap')) {
        openDistSummaryFromElement(tableSummary.closest('tr'));
        return;
    }

    const integrityBtn = e.target.closest('[data-integrity-action]');
    if (integrityBtn) {
        handleRegisterIntegrityAction(integrityBtn);
        return;
    }

    const btn = e.target.closest('[data-action]');
    if (!btn || (!btn.closest('#session-list') && !btn.closest('#session-table-wrap'))) return;
    if (btn.disabled) return;
    const id     = parseInt(btn.dataset.id);
    const action = btn.dataset.action;
    if (action === 'approve')         approveItem(id, btn);
    else if (action === 'edit')       openEditModal(id);
    else if (action === 'distribute') openDistributeModal(id);
    else if (action === 'delete')          deleteItem(id, btn);
    else if (action === 'delete-approved') deleteItem(id, btn, true);
    else if (action === 'reject')     rejectItem(id, btn);
});

/* ─── Rejeitar ─────────────────────────────────── */
async function rejectItem(id, btn) {
    const confirmed = await registerConfirm({
        title: 'Rejeitar entrega',
        message: 'Deseja rejeitar esta entrega? Ela continuará registrada no histórico.',
        confirmLabel: 'Rejeitar',
        tone: 'danger',
        icon: 'x-circle',
    });

    if (!confirmed) return;
    btn.disabled = true;
    try {
        const res  = await fetch('/' + TENANT + '/delivery/deliveries/' + id + '/reject', {
            method : 'POST',
            headers: { 'X-CSRF-TOKEN': CSRF, 'X-Requested-With': 'XMLHttpRequest' },
        });
        const data = await res.json();
        if (data.success) {
            const item = S.items.find(i => i.id === id);
            if (item) item.status = 'rejected';
            if (S.project) await loadProjectDeliveries(S.project.id, true);
            else renderSessionItems();
            toast('Entrega rejeitada.', 'info');
        } else {
            toast(data.message || 'Erro ao rejeitar.', 'error');
            btn.disabled = false;
        }
    } catch (e) {
        toast('Erro: ' + e.message, 'error');
        btn.disabled = false;
    }
}

/* ─── Approve ────────────────────────────────────── */
async function approveItem(id, btn) {
    const confirmed = await registerConfirm({
        title: 'Aprovar entrega',
        message: 'Confirma a aprovação desta entrega?',
        confirmLabel: 'Aprovar',
        tone: 'success',
        icon: 'check-circle',
    });

    if (!confirmed) return;
    btn.disabled = true;
    try {
        const res  = await fetch('/' + TENANT + '/delivery/deliveries/' + id + '/approve', {
            method : 'POST',
            headers: { 'X-CSRF-TOKEN': CSRF, 'X-Requested-With': 'XMLHttpRequest' },
        });
        const data = await res.json();
        if (data.success) {
            const item = S.items.find(i => i.id === id);
            if (item) item.status = 'approved';
            if (S.project) await loadProjectDeliveries(S.project.id, true);
            else renderSessionItems();
            toast('Entrega aprovada!', 'success');
        } else {
            toast(data.message || 'Erro ao aprovar.', 'error');
            btn.disabled = false;
        }
    } catch (e) {
        toast('Erro: ' + e.message, 'error');
        btn.disabled = false;
    }
}

/* ─── Edit modal ─────────────────────────────────── */
let editingId = null;

function updateRegisterEditFeedback() {
    const item = S.items.find(i => i.id === editingId);
    if (!item) return;

    const quantity = Number($('edit-qty').value || 0);
    const distributed = Number(item.distributedQty || 0);
    const warning = $('edit-quantity-warning');
    const notes = $('edit-notes');
    $('edit-notes-count').textContent = `${String(notes?.value || '').length}/1000`;

    const inconsistent = distributed > 0 && quantity + 0.0005 < distributed;
    warning.hidden = !inconsistent;
    warning.textContent = inconsistent
        ? `A quantidade não pode ficar abaixo dos ${productSubstitutionQuantity(distributed)} ${item.productUnit || 'un'} já distribuídos. Ajuste primeiro as distribuições vinculadas.`
        : '';
}

function clearRegisterEditNotes() {
    const field = $('edit-notes');
    if (!field) return;
    field.value = '';
    updateRegisterEditFeedback();
    field.focus({ preventScroll: true });
}

function openEditModal(id) {
    const item = S.items.find(i => i.id === id);
    if (!item) return;
    editingId = id;
    $('edit-qty').value  = item.qty;
    $('edit-date').value = item.date;
    $('edit-notes').value = item.notes || '';
    $('edit-context-product').textContent = item.productName || 'Produto';
    $('edit-context-associate').textContent = item.associateName || 'Associado';
    $('edit-unit-lbl').textContent = '(' + (item.productUnit || 'un') + ')';
    document.querySelectorAll('#edit-quality-pills .q-pill').forEach(b => {
        b.classList.toggle('active', b.dataset.q === (item.quality || 'A'));
    });
    const distributed = Number(item.distributedQty || 0);
    $('edit-linked-summary').hidden = distributed <= 0;
    $('edit-linked-summary').textContent = distributed > 0
        ? `${item.distributions?.length || 0} distribuição(ões) vinculada(s), totalizando ${productSubstitutionQuantity(distributed)} ${item.productUnit || 'un'}.`
        : '';
    updateRegisterEditFeedback();
    openModal('edit');
}

async function saveEdit() {
    const item = S.items.find(i => i.id === editingId);
    if (!editingId || !item) return;
    const qty  = parseFloat($('edit-qty').value || 0);
    const date = $('edit-date').value;
    const notes = $('edit-notes').value.trim();
    const qual = document.querySelector('#edit-quality-pills .q-pill.active')?.dataset.q || 'A';
    if (qty <= 0) { toast('Quantidade inválida.', 'error'); return; }
    if (!date) { toast('Informe a data da entrega.', 'error'); return; }
    if (qty + 0.0005 < Number(item.distributedQty || 0)) {
        toast('A quantidade não pode ser menor que o total já distribuído.', 'error');
        return;
    }
    const saveBtn = $('edit-save-btn');
    saveBtn.disabled = true;
    try {
        const res  = await fetch('/' + TENANT + '/delivery/deliveries/' + editingId, {
            method : 'PUT',
            headers: { 'X-CSRF-TOKEN': CSRF, 'Content-Type': 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
            body   : JSON.stringify({
                quantity: qty,
                delivery_date: date,
                quality_grade: qual,
                notes: notes || null,
            }),
        });
        const data = await res.json();
        if (data.success) {
            item.qty     = qty;
            item.date    = date;
            item.quality = qual;
            item.notes   = notes;
            if (S.project) await loadProjectDeliveries(S.project.id, true);
            else renderSessionItems();
            closeModal('edit');
            toast('Entrega atualizada.', 'success');
        } else {
            toast(data.message || 'Erro ao editar.', 'error');
        }
    } catch (e) {
        toast('Erro: ' + e.message, 'error');
    } finally {
        saveBtn.disabled = false;
    }
}

$('edit-qty')?.addEventListener('input', updateRegisterEditFeedback);
$('edit-notes')?.addEventListener('input', updateRegisterEditFeedback);

/* ─── Distribute modal ───────────────────────────── */

let registerNativeDistModalOpen = null;
let registerNativeDistModalClose = null;
let registerLastDistModalConfig = null;

function openDistributionDirect(config, fromHistory = false) {
    if (!registerNativeDistModalOpen || !config) return;

    registerLastDistModalConfig = config;

    const body = document.querySelector('#dm-overlay .dm-body');

    /*
     * O componente legado tenta focar um campo ao abrir.
     * Em mobile deixamos o corpo inert durante essa janela e removemos
     * imediatamente depois; assim o sheet abre sem teclado automático.
     */
    if (isCompactDevice()) {
        body?.setAttribute('inert', '');
    }

    lockRegisterPageScroll();
    try {
        return registerNativeDistModalOpen(config);
    } finally {
        syncRegisterSheetEnvironment();

        if (isCompactDevice()) {
            window.setTimeout(() => body?.removeAttribute('inert'), 150);
        }
    }
}

function installDistModalHistoryBridge() {
    if (!window.DistModal?.open || window.__registerDistHistoryInstalled) return;

    window.__registerDistHistoryInstalled = true;

    registerNativeDistModalOpen = window.DistModal.open.bind(window.DistModal);
    registerNativeDistModalClose = window.DistModal.close?.bind(window.DistModal);

    window.DistModal.open = function(config, fromHistory = false) {
        const result = openDistributionDirect(config, fromHistory);

        registerSheet(
            'distribution',
            () => {
                if (registerLastDistModalConfig) {
                    openDistributionDirect(registerLastDistModalConfig, true);
                }
            },
            () => registerNativeDistModalClose?.()
        );

        if (!fromHistory) {
            pushRegisterSheetState('distribution');
        }

        return result;
    };

    if (registerNativeDistModalClose) {
        window.DistModal.close = function() {
            requestRegisterSheetClose(
                'distribution',
                () => registerNativeDistModalClose?.()
            );
        };
    }
}

installDistModalHistoryBridge();

function openDistributeModal(id) {
    const item = S.items.find(i => i.id === id);
    if (!item) return;
    if (item.status !== 'approved') { toast('Aprove a entrega antes de distribuir.', 'info'); return; }

    DistModal.open({
        id:          id,
        product:     item.productName,
        unit:        item.productUnit || 'un',
        qty:         item.qty,
        distributed: item.distributedQty || 0,
        existing:    (item.distributions || []).map(d => ({
            id: d.id || 0,
            customer_id: d.customer_id || d.customerId || null,
            customer: d.customer,
            qty: d.qty,
            unit_price: d.unit_price,
            price_inconsistent: d.price_inconsistent,
            net: d.net || 0,
            billed: !!d.billed,
            paid: !!d.paid,
            in_receipt: !!d.in_receipt,
            receipt_id: d.receipt_id || null,
            receipt_number: d.receipt_number || null,
            billing_receipt_id: d.billing_receipt_id || null,
            billing_receipt_number: d.billing_receipt_number || null,
            locked: !!d.locked,
            billing_status: d.billing_status || null,
        })),
        participants: item.customerIds || S.project?.customerIds || [],
        defaultCustomerId: item.defaultCustomerId || S.project?.defaultCustomerId || null,
        notes: item.notes || '',
        context: (item.projectId || S.project?.id || 0) + ':' + (item.associateId || S.associate?.id || 0),
    });
}

window._DistModalReload = async function() {
    if (S.project) await loadProjectDeliveries(S.project.id, true);
    toast('Distribuição salva!', 'success');
};

/* ─── Modals ─────────────────────────────────────── */
window._DistModalOnDelete = function(receptionId, data) {
    registerDeliveryRevision++;
    const id = receptionId || data?.parent_delivery_id;
    if (String(registerLastDistModalConfig?.id) === String(id)) {
        registerLastDistModalConfig.existing = (registerLastDistModalConfig.existing || [])
            .filter(d => String(d.id) !== String(data.deleted_id));
        registerLastDistModalConfig.distributed = data.dist_total_qty ?? 0;
    }
    const item = S.items.find(i => i.id === id);
    if (!item) return;

    item.distributedQty = data.dist_total_qty || 0;
    item.dist_net_value = data.dist_total_net || 0;
    item.distributions = (item.distributions || []).filter(d => String(d.id) !== String(data.deleted_id));

    if (S.project) {
        loadProjectDeliveries(S.project.id, true).then(() => {
            toast('Distribuição removida.', 'success');
        });
    } else {
        renderSessionItems();
        toast('Distribuição removida.', 'success');
    }
};

window._DistModalOnUpdate = function(receptionId, data) {
    registerDeliveryRevision++;
    const id = receptionId || data?.parent_delivery_id;
    if (String(registerLastDistModalConfig?.id) === String(id) && data.distribution) {
        registerLastDistModalConfig.existing = (registerLastDistModalConfig.existing || [])
            .map(d => String(d.id) === String(data.distribution.id) ? data.distribution : d);
        registerLastDistModalConfig.distributed = data.dist_total_qty ?? 0;
    }
    const item = S.items.find(i => i.id === id);
    if (!item) return;

    item.distributedQty = data.dist_total_qty || 0;
    item.dist_net_value = data.dist_total_net || 0;
    if (data.distribution) {
        item.distributions = (item.distributions || []).map(d =>
            String(d.id) === String(data.distribution.id) ? data.distribution : d
        );
    }

    renderSessionItems();
    toast('Distribuicao atualizada.', 'success');
};

function openModalDirect(type, fromHistory = false) {
    const overlay = $('modal-' + type);
    if (!overlay) return;

    overlay.classList.add('open');
    overlay.setAttribute('aria-hidden', 'false');
    syncRegisterSheetEnvironment();

    const search = $('search-' + type);

    if (search && !fromHistory) {
        search.value = '';

        /*
         * Em mobile não forçamos foco/teclado ao abrir sheets.
         * Desktop mantém a agilidade do teclado.
         */
        if (!isCompactDevice()) {
            window.setTimeout(() => search.focus({ preventScroll: true }), 50);
        }
    }

    if (['project', 'assoc', 'product'].includes(type)) {
        renderModalList(type);
        resetModalHighlight(type);
    }
}

function openModal(type) {
    if (type === 'product' && !S.project) {
        toast('Selecione um projeto primeiro.', 'info');
        return;
    }

    if (type === 'product' && S.demands.length === 0 && S.loadingProjectId) {
        toast('Aguarde, carregando produtos…', 'info');
        return;
    }

    const key = 'modal:' + type;

    registerSheet(
        key,
        () => openModalDirect(type, true),
        () => {
            $('modal-' + type)?.classList.remove('open');
            $('modal-' + type)?.setAttribute('aria-hidden', 'true');
            syncRegisterSheetEnvironment();
        }
    );

    openModalDirect(type, false);
    pushRegisterSheetState(key);
}

function closeModal(type) {
    const key = 'modal:' + type;

    requestRegisterSheetClose(
        key,
        () => {
            $('modal-' + type)?.classList.remove('open');
            $('modal-' + type)?.setAttribute('aria-hidden', 'true');
            syncRegisterSheetEnvironment();
        }
    );
}

function filterList(type) {
    renderModalList(type);
    // Sempre reposiciona o destaque para o primeiro item ao filtrar
    resetModalHighlight(type);
}

function renderModalList(type) {
    const list   = $('list-' + type);
    const search = normalizeSearch($('search-' + type)?.value || '');

    if (type === 'project') {
        renderProjectList(list, search);
    } else if (type === 'assoc') {
        renderAssocList(list, search);
    } else if (type === 'product') {
        renderProductList(list, search);
    }

    upgradeRegisterIcons(document);
}

function renderProjectList(list, search) {
    const items = ALL_PROJECTS.filter(p =>
        !search ||
        matchesRegisterTerms(search, p.title, p.customer_name)
    );
    if (items.length === 0) {
        list.innerHTML = '<div class="modal-empty">Nenhum projeto encontrado</div>';
        return;
    }
    list.innerHTML = items.map((p, i) =>
        '<div class="modal-item' + (S.project?.id === p.id ? ' highlighted' : '') + '" data-idx="' + i + '">' +
            '<div class="mi-avatar project">' + initials(p.title) + '</div>' +
            '<div class="mi-info">' +
                '<div class="mi-name">' + escHtml(p.title) + '</div>' +
                '<div class="mi-sub">' + escHtml(p.customer_name) + '</div>' +
            '</div>' +
        '</div>'
    ).join('');
    list.querySelectorAll('.modal-item').forEach(el => {
        el.addEventListener('click', () => {
            const idx = parseInt(el.dataset.idx);
            selectProject(items[idx]);
        });
    });
}

function renderAssocList(list, search) {
    const items = ALL_ASSOCIATES.filter(a =>
        !search ||
        matchesRegisterTerms(search, a.name, a.nickname, a.registration_number)
    );
    if (items.length === 0) {
        list.innerHTML = '<div class="modal-empty">Nenhum associado encontrado</div>';
        return;
    }
    list.innerHTML = items.map((a, i) =>
        '<div class="modal-item' + (S.associate?.id === a.id ? ' highlighted' : '') + '" data-idx="' + i + '">' +
            '<div class="mi-avatar">' + initials(a.nickname || a.name) + '</div>' +
            '<div class="mi-info">' +
                '<div class="mi-name">' + escHtml(a.nickname || a.name) + (a.nickname ? ' <span style="font-size:.75rem;font-weight:400;color:var(--color-text-muted)">' + escHtml(a.name) + '</span>' : '') + '</div>' +
                '<div class="mi-sub">' + (a.registration_number ? 'Reg: ' + escHtml(a.registration_number) : '') + '</div>' +
            '</div>' +
        '</div>'
    ).join('');
    list.querySelectorAll('.modal-item').forEach(el => {
        el.addEventListener('click', () => {
            const idx = parseInt(el.dataset.idx);
            selectAssociate(items[idx]);
        });
    });
}

function renderProductList(list, search) {
    if ($('add-product-limit-btn')) {
        $('add-product-limit-btn').disabled = !S.associate;
        $('add-product-limit-btn').title = S.associate
            ? 'Adicionar produto e definir cota'
            : 'Selecione um associado primeiro';
    }
    if (!S.project) {
        list.innerHTML = '<div class="modal-empty">Selecione um projeto primeiro</div>';
        return;
    }
    if (S.loadingProjectId) {
        list.innerHTML = '<div class="modal-empty">Carregando produtos…</div>';
        return;
    }
    // Rank only current, permitted demands. History never supplies a new record's values.
    const recent = new Set();
    if (S.associate && S.project) {
        for (const entry of S.items) {
            if (Number(entry.associateId) !== Number(S.associate.id) ||
                Number(entry.projectId) !== Number(S.project.id)) continue;
            recent.add(JSON.stringify([entry.productName, entry.productUnit]));
            if (recent.size === 3) break;
        }
    }
    const used = d => recent.has(JSON.stringify([d.product_name, d.product_unit]));
    const items = S.demands.filter(d => matchesRegisterTerms(search, d.product_name, d.product_unit));
    if (!search && recent.size) items.sort((a,b) => Number(used(b)) - Number(used(a)));
    if (items.length === 0) {
        list.innerHTML = '<div class="modal-empty">' + (search
            ? 'Nenhum produto encontrado para esta busca'
            : 'Nenhum produto com preco disponivel para os clientes deste projeto') + '</div>';
        return;
    }
    list.innerHTML = items.map((d, i) => {
        const hasLimit   = d.remaining_quantity !== null;
        const delivered  = d.associate_delivered ?? d.delivered_quantity ?? 0;
        const remaining  = hasLimit ? Math.max(0, d.remaining_quantity) : null;
        const completed  = hasLimit && remaining <= 0;
        const baseLimit  = hasLimit ? delivered + remaining : null;
        const percent    = baseLimit > 0 ? Math.min(100, Math.round((delivered / baseLimit) * 100)) : (completed ? 100 : 0);
        const badgeClass = completed ? 'red' : (percent >= 80 ? 'amber' : 'green');
        const badgeText  = hasLimit ? (completed ? 'Limite atingido' : 'Saldo: ' + fmtQty(remaining, d.product_unit)) : 'Sem limite';

        return '<div class="modal-item product-limit-item' + (S.product?.product_id === d.product_id ? ' highlighted' : '') + (completed ? ' disabled' : '') + '" data-idx="' + i + '" data-disabled="' + (completed ? '1' : '0') + '">' +
            (d.icon_url ? '<img width="36" height="36" alt="" loading="lazy" src="' + escHtml(d.icon_url) + '">' : '') +
            '<div class="mi-info">' +
                '<div class="mi-name">' + escHtml(d.product_name) + ' · ' + escHtml(d.product_unit || 'un') + (used(d) ? ' · Já entregue' : '') + '</div>' +
                (hasLimit ? '<div class="mi-limit-summary"><span>Limite efetivo <strong>' + fmtQty(baseLimit, d.product_unit) + '</strong></span><span>Entregue <strong>' + fmtQty(delivered, d.product_unit) + '</strong></span></div>' : '<div class="mi-sub">Produto sem limite de quantidade</div>') +
                (hasLimit ? '<div class="mi-limit-track" role="progressbar" aria-label="Quantidade entregue de ' + escHtml(d.product_name) + '" aria-valuemin="0" aria-valuemax="' + baseLimit + '" aria-valuenow="' + delivered + '"><span class="mi-limit-used" style="width:' + percent + '%" title="Entregue: ' + fmtQty(delivered, d.product_unit) + '"></span><span class="mi-limit-free" style="width:' + Math.max(0, 100 - percent) + '%" title="Disponivel: ' + fmtQty(remaining, d.product_unit) + '"></span></div>' : '') +
            '</div>' +
            '<button class="mi-quota-edit" type="button" data-edit-quota="' + Number(d.product_id) + '" title="' + (d.associate_limit != null ? 'Editar limite do associado' : 'Definir limite do associado') + '" aria-label="' + (d.associate_limit != null ? 'Editar limite do associado' : 'Definir limite do associado') + '">' +
                '<i data-lucide="' + (d.associate_limit != null ? 'pencil' : 'plus') + '"></i>' +
            '</button>' +
            '<span class="mi-badge ' + badgeClass + '">' + badgeText + '</span>' +
        '</div>';
    }).join('');
    list.querySelectorAll('[data-edit-quota]').forEach(button => {
        button.addEventListener('click', event => {
            event.preventDefault();
            event.stopPropagation();
            openQuickQuota(Number(button.dataset.editQuota));
        });
    });
    list.querySelectorAll('.modal-item').forEach(el => {
        el.addEventListener('click', event => {
            if (event.target.closest('[data-edit-quota]')) return;
            if (el.dataset.disabled === '1') return;
            const idx = parseInt(el.dataset.idx);
            selectProduct(items[idx]);
            if (!isCompactDevice()) {
                setTimeout(() => document.getElementById('f-qty')?.focus({ preventScroll: true }), 300);
            }
        });
    });
}

function selectProject(proj) {
    applyProject(proj);
    closeModal('project');
    loadDemands(proj.id, S.associate?.id);
}

/* ─── Keyboard ─────────────────────────────────── */
function hasOpenModal() {
    return !!document.querySelector('.modal-overlay.open, dialog[open]');
}

function isTypingField(el) {
    if (!el) return false;
    const tag = (el.tagName || '').toUpperCase();
    return el.isContentEditable || tag === 'INPUT' || tag === 'TEXTAREA' || tag === 'SELECT';
}

function isInteractiveControl(el) {
    if (!el) return false;
    const tag = (el.tagName || '').toUpperCase();
    if (tag === 'BUTTON' || tag === 'A') return true;
    return !!(el.closest && el.closest('[role="button"]'));
}

function nextRegisterStep() {
    if (!S.associate) {
        openModal('assoc');
        return;
    }
    if (!S.dateConfirmed) {
        focusDateInput();
        return;
    }
    if (!S.product) {
        if (!S.project) {
            openModal('project');
            return;
        }
        openModal('product');
        return;
    }

    const qty = $('f-qty');
    if (qty) qty.focus();
}

document.addEventListener('keydown', e => {
    if (e.key === 'Escape') {
        if (closeTopRegisterSheet()) {
            e.preventDefault();
            return;
        }

        ['project', 'assoc', 'product', 'edit'].forEach(t => {
            $('modal-' + t)?.classList.remove('open');
        });

        return;
    }

    if (hasOpenModal() || $('dist-summary-overlay')?.classList.contains('open')) return;

    if ((e.ctrlKey || e.metaKey) && e.key.toLowerCase() === 'k') {
        e.preventDefault();
        $('filter-history-search')?.focus();
        return;
    }

    if (e.key === 'Enter') {
        if (isTypingField(e.target) || isInteractiveControl(e.target)) return;
        e.preventDefault();
        submitEntry();
        return;
    }

    if (e.code === 'Space' || e.key === ' ' || e.key === 'Spacebar') {
        if (isTypingField(e.target) || isInteractiveControl(e.target)) return;
        e.preventDefault();
        nextRegisterStep();
    }
});

/* ─── Toast ──────────────────────────────────────── */
function toast(msg, type = 'info') {
    const el = document.createElement('div');
    el.className = 'toast ' + type;
    el.textContent = msg;
    $('toast-root').appendChild(el);
    setTimeout(() => el.remove(), 3200);
}

/* ─── Helpers ────────────────────────────────────── */
function initials(name) {
    return (name || '?').split(' ').slice(0, 2).map(w => w[0]).join('').toUpperCase();
}

function matchesRegisterTerms(search, ...values) {
    const haystack = normalizeSearch(values.join(' '));
    return search.split(/\s+/).every(term => haystack.includes(term));
}

function normalizeSearch(value) {
    return (value || '')
        .toString()
        .normalize('NFD')
        .replace(/[\u0300-\u036f]/g, '')
        .toLowerCase()
        .trim();
}

function bindScrollTopButton() {
    const btn = $('scroll-top-btn');
    if (!btn) return;

    const toggle = () => {
        btn.classList.toggle('visible', window.scrollY > 360);
    };

    toggle();
    window.addEventListener('scroll', toggle, { passive: true });
}

function scrollToRegisterTop() {
    window.scrollTo({ top: 0, behavior: 'smooth' });
}

/* ─── Boot ───────────────────────────────────────── */
init();
checkFormReady();
syncEntryNotesUi();
upgradeRegisterIcons(document);

function revalidateRegisterAfterExternalChange() {
    if (!S.project || S.loadingDeliveries) return;
    if (Date.now() - Number(S.deliveriesSyncedAt || 0) < 800) return;
    loadProjectDeliveries(S.project.id, true);
}

window.addEventListener('pageshow', event => {
    if (event.persisted) revalidateRegisterAfterExternalChange();
});
window.addEventListener('focus', revalidateRegisterAfterExternalChange);
document.addEventListener('visibilitychange', () => {
    if (document.visibilityState === 'visible') revalidateRegisterAfterExternalChange();
});

/*
 * Conteúdo de histórico e modais é refeito via innerHTML em vários fluxos.
 * O observer garante que todos os novos ícones recebam o mesmo Duotone.
 */
const registerIconObserver = new MutationObserver(mutations => {
    for (const mutation of mutations) {
        mutation.addedNodes.forEach(node => {
            if (!(node instanceof Element)) return;

            if (node.matches?.('[data-lucide]')) {
                upgradeRegisterIcons(node.parentElement || document);
            } else if (node.querySelector?.('[data-lucide]')) {
                upgradeRegisterIcons(node);
            }
        });
    }
});

if (document.body) {
    registerIconObserver.observe(document.body, {
        childList: true,
        subtree: true,
    });
}

$('f-notes')?.addEventListener('input', syncEntryNotesUi);

window.openModal            = openModal;
window.closeModal           = closeModal;
window.filterList           = filterList;
window.submitEntry          = submitEntry;
window.toggleEntryNotes      = toggleEntryNotes;
window.deleteItem           = deleteItem;
window.saveEdit             = saveEdit;
window.clearRegisterEditNotes = clearRegisterEditNotes;
window.focusDateInput       = focusDateInput;
window.openCalendarSheet     = openCalendarSheet;
window.closeCalendarSheet    = closeCalendarSheet;
window.calendarChangeMonth   = calendarChangeMonth;
window.calendarSelectDate    = calendarSelectDate;
window.calendarUseToday      = calendarUseToday;
window.applyManualCalendarDate = applyManualCalendarDate;
window.setHistoryView        = setHistoryView;
window.renderSessionItems   = renderSessionItems;
window.refreshRegisterHistory = refreshRegisterHistory;
window.clearFilter          = clearFilter;
window.toggleHistoryFilters = toggleHistoryFilters;
window.onDateChange         = onDateChange;
window.scrollToRegisterTop  = scrollToRegisterTop;
window.setSessionPageSize   = setSessionPageSize;
window.changeSessionPage    = changeSessionPage;
window.closeDistSummary     = closeDistSummary;
window.toggleRegisterIntegrity = toggleRegisterIntegrity;
window.refreshProductList   = refreshProductList;
window.openProductSubstitution = openProductSubstitution;
window.closeProductSubstitution = closeProductSubstitution;
window.changeProductSubstitutionCustomer = changeProductSubstitutionCustomer;
window.toggleAdvancedProductSubstitution = toggleAdvancedProductSubstitution;
window.changeActualProductSubstitutionCustomer = changeActualProductSubstitutionCustomer;
window.renderProductSubstitutionProducts = renderProductSubstitutionProducts;
window.updateProductSubstitutionCalculation = updateProductSubstitutionCalculation;
window.applyProductSubstitution = applyProductSubstitution;
window.openQuickQuota       = openQuickQuota;
window.closeQuickQuota      = closeQuickQuota;
window.saveQuickQuota       = saveQuickQuota;
window.deleteQuickQuota     = deleteQuickQuota;
window.addDistRegRow        = function() {};
window.saveDist             = function() {};

})();
</script>
</div>
@endsection
