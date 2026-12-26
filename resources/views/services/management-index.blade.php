@extends('layouts.campo')

@section('title', 'Gestão de serviços')
@section('page-title', 'Gestão de serviços')
@section('user-role', 'Gestão de serviços')

@php
    $tenant = request()->route('tenant');
    $bentoNavigation = \App\Support\PortalNavigation::make('services', 'queue', $tenant->slug);
    $canEdit = auth()->user()->checkPermissionTo('edit_service_order');
    $canExpense = auth()->user()->checkPermissionTo('manage_service_expenses');
    $canOperate = auth()->user()->checkPermissionTo('operate_all_service_orders_portal');
    $canViewFinancials = auth()->user()->checkPermissionTo('view_service_financials');
    $canManageAgreements = auth()->user()->checkPermissionTo('manage_service_agreements');
    $canCreate = auth()->user()->checkPermissionTo('create_service_order');
    $canApprove = auth()->user()->checkPermissionTo('approve_service_execution');
    // As linhas de execução usam este mesmo número de colunas.
    $columnCount = 6 + ($canViewFinancials ? 2 : 0);
    $states = [
        'scheduled' => 'Agendado',
        'in_progress' => 'Em execução',
        'submitted' => 'Em conferência',
        'rejected' => 'Em correção',
        'validated' => 'Validado',
        'cancelled' => 'Cancelado',
    ];
    $hasFilters = request()->anyFilled(['q', 'status', 'from', 'to', 'undated']);
    $hasPeriodFilter = request()->anyFilled(['from', 'to', 'undated']);
    $ordersTotal = $orders->total();
@endphp

@section('content')
{{-- Mantido por compatibilidade com os formulários e linhas expandidas do módulo. --}}
@include('services._management-index-style')
@include('services._financial-status-style')

<style>
/* Sinorb CAMPO / Gestão de serviços: CSS local, sem alterar a shell ou outros módulos. */
.cm-page {
    --cm-bg: var(--ui-color-canvas);
    --cm-panel: var(--ui-color-surface);
    --cm-panel-alt: var(--ui-color-surface-soft);
    --cm-ink: var(--ui-color-text);
    --cm-heading: var(--ui-color-text);
    --cm-muted: var(--ui-color-text-secondary);
    --cm-subtle: var(--ui-color-text-muted);
    --cm-line: var(--ui-color-border);
    --cm-line-soft: color-mix(in srgb, var(--ui-color-border) 68%, transparent);
    --cm-brand: var(--ui-color-primary);
    --cm-on-brand: var(--theme-on-emerald, var(--ui-color-surface));
    --cm-mark: var(--theme-accent, var(--ui-color-accent));
    --cm-mark-ink: var(--theme-on-accent, var(--ui-color-text));
    --cm-shadow: var(--ui-shadow-sm);
    --cm-warning-fg: var(--ui-color-warning-strong, var(--ui-color-warning));
    --cm-warning-bg: var(--ui-color-warning-soft);
    --cm-warning-line: var(--ui-color-warning-border, var(--ui-color-border));
    --cm-info-fg: var(--ui-color-info-strong, var(--ui-color-info));
    --cm-info-bg: var(--ui-color-info-soft);
    --cm-info-line: var(--ui-color-info-border, var(--ui-color-border));
    --cm-progress-fg: var(--ui-color-cyan-strong, var(--ui-color-info));
    --cm-progress-bg: var(--ui-color-cyan-soft, var(--ui-color-info-soft));
    --cm-progress-line: var(--ui-color-cyan-border, var(--ui-color-border));
    --cm-review-fg: var(--ui-color-violet-strong, var(--ui-color-primary));
    --cm-review-bg: var(--ui-color-violet-soft, var(--ui-color-primary-soft));
    --cm-review-line: var(--ui-color-violet-border, var(--ui-color-border));
    --cm-success-fg: var(--ui-color-success-strong, var(--ui-color-success));
    --cm-success-bg: var(--ui-color-success-soft);
    --cm-success-line: var(--ui-color-success-border, var(--ui-color-border));
    --cm-danger-fg: var(--ui-color-danger-strong, var(--ui-color-danger));
    --cm-danger-bg: var(--ui-color-danger-soft);
    --cm-danger-line: var(--ui-color-danger-border, var(--ui-color-border));
    --cm-neutral-fg: var(--ui-color-text-secondary);
    --cm-neutral-bg: var(--ui-color-surface-soft);
    --cm-neutral-line: var(--ui-color-border);
    display: grid;
    grid-column: 1 / -1;
    width: 100%;
    min-width: 0;
    gap: 1rem;
    margin: 0 auto;
    padding-bottom: max(1.25rem, env(safe-area-inset-bottom, 0px));
    color: var(--cm-ink);
    font-family: var(--ui-font-sans, Inter, ui-sans-serif, system-ui, sans-serif);
}
[data-theme="dark"] .cm-page, .dark .cm-page {
    --cm-bg: var(--ui-color-canvas);
    --cm-panel: var(--ui-color-surface);
    --cm-panel-alt: var(--ui-color-surface-soft);
    --cm-ink: var(--ui-color-text);
    --cm-heading: var(--ui-color-text);
    --cm-muted: var(--ui-color-text-secondary);
    --cm-subtle: var(--ui-color-text-muted);
    --cm-line: var(--ui-color-border);
    --cm-line-soft: var(--ui-color-border);
    --cm-brand: var(--ui-color-primary);
    --cm-on-brand: var(--theme-on-emerald, var(--ui-color-surface));
    --cm-mark: var(--theme-accent, var(--ui-color-accent));
    --cm-mark-ink: var(--theme-on-accent, var(--ui-color-text));
    --cm-shadow: var(--ui-shadow-sm);
    --cm-warning-fg: var(--ui-color-warning-strong, var(--ui-color-warning));
    --cm-warning-bg: var(--ui-color-warning-soft);
    --cm-warning-line: var(--ui-color-warning-border, var(--ui-color-border));
    --cm-info-fg: var(--ui-color-info-strong, var(--ui-color-info));
    --cm-info-bg: var(--ui-color-info-soft);
    --cm-info-line: var(--ui-color-info-border, var(--ui-color-border));
    --cm-progress-fg: var(--ui-color-cyan-strong, var(--ui-color-info));
    --cm-progress-bg: var(--ui-color-cyan-soft, var(--ui-color-info-soft));
    --cm-progress-line: var(--ui-color-cyan-border, var(--ui-color-border));
    --cm-review-fg: var(--ui-color-violet-strong, var(--ui-color-primary));
    --cm-review-bg: var(--ui-color-violet-soft, var(--ui-color-primary-soft));
    --cm-review-line: var(--ui-color-violet-border, var(--ui-color-border));
    --cm-success-fg: var(--ui-color-success-strong, var(--ui-color-success));
    --cm-success-bg: var(--ui-color-success-soft);
    --cm-success-line: var(--ui-color-success-border, var(--ui-color-border));
    --cm-danger-fg: var(--ui-color-danger-strong, var(--ui-color-danger));
    --cm-danger-bg: #3a2329;
    --cm-danger-line: #6c3e44;
    --cm-neutral-fg: #b7c0c7;
    --cm-neutral-bg: #282f36;
    --cm-neutral-line: #424d56;
    color-scheme: dark;
}
.cm-page *, .cm-page *::before, .cm-page *::after { box-sizing: border-box; }
.cm-page [hidden], .cm-dialog[hidden] { display: none !important; }
.cm-page a { text-decoration: none; }
.cm-page button, .cm-page select, .cm-page input, .cm-page textarea { font: inherit; }
.cm-page :is(a,button,input,select,summary,textarea):focus-visible,
.cm-dialog :is(button,select,textarea):focus-visible { outline: 2px solid var(--cm-brand); outline-offset: 3px; }
.cm-page :is(button,a) { -webkit-tap-highlight-color: transparent; }
.cm-heading { display: flex; align-items: flex-start; justify-content: space-between; flex-wrap: wrap; gap: 1rem; padding: .3rem .1rem .15rem; }
.cm-heading-copy { min-width: 0; }
.cm-eyebrow { display: inline-flex; gap: .5rem; align-items: center; color: var(--cm-brand); font-size: .72rem; font-weight: 800; letter-spacing: .055em; text-transform: uppercase; }
.cm-eyebrow::before { content: ""; width: 22px; height: 3px; flex: 0 0 auto; border-radius: 99px; background: var(--theme-gradient-accent-bar, var(--cm-brand)); }
.cm-heading h1 { margin: .42rem 0 .25rem; color: var(--cm-heading); font-size: clamp(1.5rem, 2.65vw, 2.05rem); font-weight: 830; letter-spacing: -.038em; line-height: 1.14; }
.cm-heading p { margin: 0; color: var(--cm-muted); font-size: .87rem; line-height: 1.48; }
.cm-toolbar-actions { display: flex; flex-wrap: wrap; gap: .5rem; align-items: center; }
.cm-btn { display: inline-flex; min-height: 42px; align-items: center; justify-content: center; gap: .45rem; padding: .58rem .85rem; border: 1px solid var(--cm-line); border-radius: 10px; background: var(--cm-panel); color: var(--cm-ink); font-size: .78rem; font-weight: 760; cursor: pointer; white-space: nowrap; transition: background-color .14s, border-color .14s, transform .14s; }
.cm-btn:hover { border-color: var(--cm-brand); background: var(--cm-panel-alt); }
.cm-btn svg, .cm-search-icon svg, .cm-filter-icon svg, .cm-empty-icon svg { width: 17px; height: 17px; flex: none; stroke: currentColor; stroke-width: 1.9; fill: none; stroke-linecap: round; stroke-linejoin: round; }
.cm-btn-primary { border-color: transparent; background: var(--theme-gradient-brand, var(--cm-brand)); color: var(--cm-on-brand); box-shadow: var(--ui-shadow-primary, none); }
.cm-btn-primary:hover { background: var(--theme-gradient-brand, var(--cm-brand)); color: var(--cm-on-brand); filter: brightness(1.06); }
.cm-btn-primary > i { font-size: 1rem; }
.cm-btn-danger { color: var(--cm-danger-fg); border-color: var(--cm-danger-line); background: var(--cm-danger-bg); }
.cm-filters { display: grid; grid-template-columns: minmax(260px, 1fr) minmax(178px, 232px) auto; gap: .7rem; align-items: end; padding: .9rem; border: 1px solid var(--cm-line); border-radius: 13px; background: var(--cm-panel); box-shadow: var(--cm-shadow); }
.cm-field { display: grid; gap: .38rem; min-width: 0; }
.cm-field-label { display: block; color: var(--cm-muted); font-size: .72rem; font-weight: 770; }
.cm-control { position: relative; min-width: 0; }
.cm-page .cm-field :is(input,select), .cm-dialog :is(input:not([type="hidden"], [type="checkbox"], [type="radio"]),select,textarea) { display: block; width: 100%; min-width: 0; min-height: 44px; margin: 0; padding: .63rem .82rem; border: 1px solid var(--cm-line) !important; border-radius: 9px !important; background: var(--cm-panel-alt) !important; color: var(--cm-ink) !important; box-shadow: none !important; font-size: .84rem; font-weight: 500; line-height: 1.35; }
.cm-page .cm-field input::placeholder { color: var(--cm-subtle) !important; opacity: 1; }
.cm-page .cm-field :is(input,select):focus, .cm-dialog :is(select,textarea):focus { border-color: var(--cm-brand) !important; outline: 2px solid color-mix(in srgb, var(--cm-brand) 22%, transparent) !important; outline-offset: 0 !important; box-shadow: none !important; }
.cm-page .cm-field input[type="search"] { -webkit-appearance: none; appearance: none; padding-left: 2.55rem !important; }
.cm-search-icon { position: absolute; inset: 0 auto 0 .78rem; display: grid; place-items: center; pointer-events: none; color: var(--cm-subtle); }
.cm-search-icon svg { width: 18px; height: 18px; }
.cm-control select { appearance: none !important; -webkit-appearance: none !important; padding-right: 2.3rem !important; cursor: pointer; }
.cm-control select option { background: var(--cm-panel); color: var(--cm-ink); }
.cm-filter-icon { position: absolute; right: .77rem; top: 50%; transform: translateY(-50%); color: var(--cm-muted); pointer-events: none; }
.cm-filter-icon svg { width: 16px; height: 16px; }
.cm-filter-actions { display: flex; align-items: center; gap: .4rem; }
.cm-filter-actions .cm-btn { min-width: 93px; }
.cm-clear { display: inline-flex; min-height: 42px; padding: .4rem .55rem; align-items: center; justify-content: center; border-radius: 8px; color: var(--cm-muted); font-size: .77rem; font-weight: 720; }
.cm-clear:hover { color: var(--cm-brand); background: var(--cm-panel-alt); }
.cm-period { grid-column: 1 / -1; border-top: 1px solid var(--cm-line-soft); padding-top: .6rem; }
.cm-period summary { display: flex; align-items: center; gap: .42rem; width: fit-content; min-height: 30px; color: var(--cm-muted); font-size: .74rem; font-weight: 760; cursor: pointer; list-style: none; }
.cm-period summary::-webkit-details-marker { display: none; }
.cm-period summary svg { width: 15px; height: 15px; stroke: currentColor; stroke-width: 2; fill: none; transition: transform .15s; }
.cm-period[open] summary svg { transform: rotate(180deg); }
.cm-period-fields { display: grid; grid-template-columns: repeat(2,minmax(0,230px)); gap: .65rem; padding-top: .7rem; }
.cm-period-note { margin-left: auto; font-size: .7rem; font-weight: 650; color: var(--cm-subtle); }
.cm-results { display: flex; align-items: center; justify-content: space-between; flex-wrap: wrap; gap: .5rem; padding: .05rem .15rem; color: var(--cm-muted); font-size: .76rem; }
.cm-results strong { color: var(--cm-heading); font-weight: 820; }
.cm-active-filter { display: inline-flex; gap: .35rem; align-items: center; color: var(--cm-muted); }
.cm-active-filter::before { content: ""; width: 6px; height: 6px; border-radius: 50%; background: var(--cm-mark); box-shadow: 0 0 0 1px var(--cm-line); }
.cm-list { min-width: 0; overflow: hidden; border: 1px solid var(--cm-line); border-radius: 13px; background: var(--cm-panel); box-shadow: var(--cm-shadow); }
.cm-list-head { display: flex; align-items: center; gap: .7rem; justify-content: space-between; flex-wrap: wrap; padding: .86rem 1rem; border-bottom: 1px solid var(--cm-line); }
.cm-list-head-title { display: flex; gap: .66rem; align-items: center; min-width: 0; }
.cm-list-mark { display: grid; width: 35px; height: 35px; flex: none; place-items: center; border-radius: 9px; background: var(--cm-panel-alt); color: var(--cm-brand); border: 1px solid var(--cm-line-soft); }
.cm-list-mark svg { width: 18px; height: 18px; stroke: currentColor; stroke-width: 1.8; fill: none; }
.cm-list-head h2 { margin: 0; color: var(--cm-heading); font-size: .95rem; font-weight: 820; letter-spacing: -.015em; }
.cm-list-head p { margin: .1rem 0 0; color: var(--cm-muted); font-size: .7rem; }
.cm-count { display: inline-flex; align-items: center; gap: .4rem; padding: .36rem .62rem; border-radius: 8px; background: var(--cm-panel-alt); color: var(--cm-muted); font-size: .72rem; font-variant-numeric: tabular-nums; font-weight: 730; }
.cm-count::before { content: ""; width: 6px; height: 6px; background: var(--cm-mark); border-radius: 50%; }
.cm-page .sg-scroll.cm-scroll { width: 100%; min-width: 0; overflow-x: auto; scrollbar-width: thin; scrollbar-color: var(--cm-line) transparent; }
.cm-page .sg-table.cm-table { width: 100%; min-width: 0; border-spacing: 0; border-collapse: separate; table-layout: auto; }
.cm-page .cm-list[data-order-view="table"] .cm-table { min-width: 52rem; }
.cm-scroll:focus-visible { outline: 2px solid var(--cm-brand); outline-offset: -2px; }
.cm-list[data-order-view="table"] .cm-table tbody > tr.cm-order > :is(td,th) { padding-block: .55rem; }
.cm-list[data-order-view="table"] .cm-order-actions { flex-wrap: nowrap; }
.cm-list[data-order-view="table"] .cm-person { display: flex; min-width: 0; }
.cm-list[data-order-view="table"] .cm-col-person { width: 24%; }
.cm-list[data-order-view="table"] .cm-col-execution { width: 23%; }
.cm-list[data-order-view="table"] .cm-col-actions { width: 1%; }
@media(max-width: 900px) {
    .cm-list[data-order-view="table"] .cm-icon-action { block-size: 44px; inline-size: 44px; }
}
.cm-table th, .cm-table td { box-sizing: border-box; }
.cm-table thead th { padding: .82rem .75rem; border-bottom: 1px solid var(--cm-line); background: var(--cm-panel-alt); color: var(--cm-muted); font-size: .66rem; font-weight: 780; text-transform: uppercase; text-align: left; letter-spacing: .045em; white-space: nowrap; }
.cm-table thead th:first-child { padding-left: 1rem; }
.cm-table tbody > tr.cm-order > :is(td,th) { padding: 1rem .75rem; border-bottom: 1px solid var(--cm-line-soft); background: var(--cm-panel); text-align: left; vertical-align: middle; font-size: .76rem; font-weight: 480; color: var(--cm-ink); }
.cm-table tbody > tr.cm-order > :first-child { padding-left: 1rem; }
.cm-table tbody > tr.cm-order:last-child > :is(td,th) { border-bottom: 0; }
@media (hover:hover) { .cm-table tbody > tr.cm-order:hover > :is(td,th) { background: var(--cm-panel-alt); } }
.cm-person { display: grid; grid-template-columns: 36px minmax(0,1fr); align-items: center; gap: .65rem; min-width: 210px; }
.cm-avatar { display: grid; width: 36px; height: 36px; place-items: center; flex: none; border-radius: 10px; background: var(--cm-brand); color: var(--cm-on-brand); font-size: .85rem; font-weight: 850; text-transform: uppercase; }
.cm-person-name { display: block; color: var(--cm-heading) !important; font-size: .84rem; font-weight: 840 !important; line-height: 1.35; overflow-wrap: anywhere; }
.cm-person-name:hover { text-decoration: underline; text-underline-offset: 3px; }
.cm-person-ref { display: block; margin-top: .2rem; color: var(--cm-subtle); font-size: .67rem; line-height: 1.35; }
.cm-service { display: block; min-width: 160px; color: var(--cm-ink); font-size: .76rem; font-weight: 740; line-height: 1.4; overflow-wrap: anywhere; }
.cm-provider { display: block; max-width: 185px; color: var(--cm-muted); font-size: .74rem; line-height: 1.42; overflow-wrap: anywhere; }
.cm-date { display: block; white-space: nowrap; font-size: .76rem; font-weight: 740; color: var(--cm-ink); font-variant-numeric: tabular-nums; }
.cm-date-group { display: grid; justify-items: start; gap: .24rem; }
.cm-execution { display: grid; align-content: center; gap: .18rem; min-width: 110px; color: var(--cm-muted); }
.cm-execution-summary { display: flex; flex-wrap: wrap; align-items: baseline; gap: .15rem .65rem; }
.cm-execution-detail { overflow-wrap: anywhere; }
.cm-execution-detail b { color: var(--cm-ink); font-weight: 700; }
.cm-execution strong { color: var(--cm-ink); font-size: .76rem; font-weight: 800; }
.cm-execution small { color: var(--cm-muted); font-size: .67rem; line-height: 1.35; }
.cm-state { --st-fg: var(--cm-neutral-fg); --st-bg: var(--cm-neutral-bg); --st-line: var(--cm-neutral-line); display: inline-flex; gap: .43rem; align-items: center; width: fit-content; max-width: 100%; min-height: 30px; padding: .3rem .56rem; border: 1px solid var(--st-line); border-radius: 8px; background: var(--st-bg); color: var(--st-fg); font-size: .69rem; font-weight: 800; line-height: 1.25; white-space: nowrap; }
.cm-state::before { content: ""; width: 7px; height: 7px; flex: none; border-radius: 50%; background: var(--st-fg); }
.cm-date-group .cm-state { min-height: 0; padding: .19rem .4rem; white-space: normal; }
.cm-state[data-state="scheduled"], .cm-state[data-state="agendado"] { --st-fg: var(--cm-info-fg); --st-bg: var(--cm-info-bg); --st-line: var(--cm-info-line); }
.cm-state[data-state="in_progress"], .cm-state[data-state="processing"] { --st-fg: var(--cm-progress-fg); --st-bg: var(--cm-progress-bg); --st-line: var(--cm-progress-line); }
.cm-state[data-state="submitted"], .cm-state[data-state="awaiting_review"] { --st-fg: var(--cm-review-fg); --st-bg: var(--cm-review-bg); --st-line: var(--cm-review-line); }
.cm-state[data-state="rejected"], .cm-state[data-state="correction_requested"] { --st-fg: var(--cm-danger-fg); --st-bg: var(--cm-danger-bg); --st-line: var(--cm-danger-line); }
.cm-state[data-state="validated"], .cm-state[data-state="completed"], .cm-state[data-state="approved"] { --st-fg: var(--cm-success-fg); --st-bg: var(--cm-success-bg); --st-line: var(--cm-success-line); }
.cm-state[data-state="cancelled"], .cm-state[data-state="canceled"] { --st-fg: var(--cm-neutral-fg); --st-bg: var(--cm-neutral-bg); --st-line: var(--cm-neutral-line); }
.cm-state[data-state="pending"], .cm-state[data-state="draft"] { --st-fg: var(--cm-warning-fg); --st-bg: var(--cm-warning-bg); --st-line: var(--cm-warning-line); }
.cm-number { white-space: nowrap; font-variant-numeric: tabular-nums; text-align: right !important; font-size: .75rem; font-weight: 730; }
.cm-number .cm-mobile-label { display: none; }
.cm-plain-link { color: var(--cm-brand) !important; text-decoration: none; font-size: .73rem; font-weight: 770; }
.cm-plain-link:hover { text-decoration: underline; }
.cm-order-actions { display: flex; flex-wrap: wrap; justify-content: flex-end; gap: .35rem; align-items: center; min-width: 7rem; }
.cm-order .cm-icon-action {
    display: inline-grid; place-items: center; flex: 0 0 auto; inline-size: 38px; block-size: 38px; padding: 0;
    border: 1px solid var(--cm-line); border-radius: 10px; background: var(--cm-panel); color: var(--cm-muted);
    line-height: 1; text-decoration: none; cursor: pointer;
    transition: background-color .16s, border-color .16s, color .16s, transform .16s;
}
.cm-icon-action > i { position: relative; display: inline-block; inline-size: 20px; block-size: 20px; font-size: 20px; font-style: normal; font-weight: 400; line-height: 1; }
.cm-page :is(.cm-btn, .cm-plus, .cm-search-icon, .cm-filter-icon, .cm-list-mark, .cm-empty-icon) > i { position: relative; display: inline-block; flex: none; inline-size: 20px; block-size: 20px; font-size: 20px; font-style: normal; font-weight: 400; line-height: 1; }
.cm-page .cm-plus > i, .cm-page .cm-filter-icon > i { inline-size: 16px; block-size: 16px; font-size: 16px; }
.cm-period summary > i { font-size: 16px; transition: transform .15s; }
.cm-period[open] summary > i { transform: rotate(180deg); }
.cm-icon-action > span { display: none; }
.cm-order .cm-icon-primary { color: var(--cm-brand); background: var(--cm-panel-alt); }
.cm-order .cm-icon-danger { color: var(--cm-danger-fg); }
@media (hover: hover) {
    .cm-order .cm-icon-action:hover { border-color: var(--cm-brand); color: var(--cm-brand); background: var(--cm-panel-alt); }
    .cm-order .cm-icon-danger:hover { color: var(--cm-danger-fg); background: var(--cm-danger-bg); border-color: var(--cm-danger-line); }
}
.cm-order .cm-icon-action:active { transform: scale(.92); }
.cm-icon-action:focus-visible { outline: 2px solid var(--cm-brand); outline-offset: 2px; }
.cm-mobile-label { display: none; }
.cm-empty { padding: 3.4rem 1rem !important; text-align: center !important; }
.cm-empty-icon { display: grid; width: 46px; height: 46px; margin: 0 auto .8rem; place-items: center; border: 1px solid var(--cm-line); border-radius: 12px; background: var(--cm-panel-alt); color: var(--cm-brand); }
.cm-empty strong { display: block; margin-bottom: .35rem; color: var(--cm-heading); font-size: .98rem; }
.cm-empty p { margin: 0; color: var(--cm-muted); font-size: .79rem; }
.cm-empty .cm-btn { margin-top: .95rem; }
.cm-pagination { padding: .85rem 1rem; border-top: 1px solid var(--cm-line); background: var(--cm-panel); }
.cm-pagination nav { margin: 0; }
/* Anexos/expansões existentes continuam recebendo o CSS de _management-index-style. */
.cm-page .sg-scroll { overflow-x: auto; }
.cm-page .sg-row-edit { cursor: pointer; }
.cm-page .sg-state { color: inherit; }
/* Modal de remoção: estilo local com cores coerentes com o tema. */
.cm-dialog { --cm-panel: var(--ui-color-surface); --cm-ink: var(--ui-color-text); --cm-muted: var(--ui-color-text-secondary); --cm-heading: var(--ui-color-text); --cm-line: var(--ui-color-border); --cm-panel-alt: var(--ui-color-surface-soft); --cm-brand: var(--ui-color-primary); --cm-danger-fg: var(--ui-color-danger-strong, var(--ui-color-danger)); --cm-danger-bg: var(--ui-color-danger-soft); --cm-danger-line: var(--ui-color-danger-border, var(--ui-color-border)); width: min(94vw, 460px); max-height: min(86dvh, 640px); margin: auto; padding: 0; border: 1px solid var(--cm-line); border-radius: 22px; background: var(--cm-panel); color: var(--cm-ink); overflow-y: auto; box-shadow: var(--ui-shadow-lg); }
[data-theme="dark"] .cm-dialog, .dark .cm-dialog { --cm-panel: var(--ui-color-surface); --cm-ink: var(--ui-color-text); --cm-muted: var(--ui-color-text-secondary); --cm-heading: var(--ui-color-text); --cm-line: var(--ui-color-border); --cm-panel-alt: var(--ui-color-surface-soft); --cm-brand: var(--ui-color-primary); --cm-danger-fg: var(--ui-color-danger-strong, var(--ui-color-danger)); --cm-danger-bg: var(--ui-color-danger-soft); --cm-danger-line: var(--ui-color-danger-border, var(--ui-color-border)); color-scheme: dark; }
.cm-dialog::backdrop { background: var(--ui-color-backdrop, var(--ui-color-overlay)); backdrop-filter: blur(8px); }
.cm-dialog form { display: grid; gap: 1rem; padding: 1.2rem; }
.cm-dialog h3 { margin: 0; font-size: 1.05rem; font-weight: 830; color: var(--cm-heading); }
.cm-dialog p { margin: -.5rem 0 0; color: var(--cm-muted); font-size: .78rem; line-height: 1.5; }
.cm-dialog label { display: grid; gap: .36rem; color: var(--cm-ink); font-size: .74rem; font-weight: 750; }
.cm-dialog label[hidden] { display: none; }
.cm-dialog label[data-purge-notes]:not([hidden]) { display: flex; align-items: center; gap: .55rem; }
.cm-dialog [data-purge-notes] input { accent-color: var(--cm-brand); flex: none; }
.cm-dialog textarea { min-height: 92px; resize: vertical; }
.cm-dialog-actions { display: flex; gap: .55rem; justify-content: flex-end; padding-top: .45rem; border-top: 1px solid var(--cm-line); }
.cm-dialog-actions .cm-btn { border-color: var(--cm-line); }
.cm-dialog-actions .cm-btn-danger { border-color: var(--cm-danger-line); }
/* Acessibilidade e telas pequenas */
@media (max-width: 1180px) { .cm-filters { grid-template-columns: minmax(230px,1fr) minmax(150px,210px) auto; } }
.cm-list[data-order-view="cards"] .sg-table.cm-table, .cm-list[data-order-view="cards"] .cm-table tbody { display: block; width: 100%; min-width: 0; }
.cm-list[data-order-view="cards"] .cm-table thead { display: none; }
.cm-list[data-order-view="cards"] .sg-scroll.cm-scroll { overflow: visible; }
.cm-list[data-order-view="cards"] .cm-table tbody { padding: .8rem; }
.cm-list[data-order-view="cards"] .cm-table tbody > tr.cm-order { display: grid; grid-template-columns: repeat(2,minmax(0,1fr)); gap: .65rem .9rem; margin-bottom: .68rem; padding: .85rem; border: 1px solid var(--cm-line); border-radius: 11px; background: var(--cm-panel); }
.cm-list[data-order-view="cards"] .cm-table tbody > tr.cm-order:last-child { margin-bottom: 0; }
.cm-list[data-order-view="cards"] .cm-table tbody > tr.cm-order > :is(td,th) { display: block; min-width: 0; padding: 0 !important; border: 0 !important; background: none !important; }
.cm-list[data-order-view="cards"] .cm-table tbody > tr.cm-order .cm-col-person { grid-column: 1 / -1; }
.cm-list[data-order-view="cards"] .cm-person { min-width: 0; }
.cm-list[data-order-view="cards"] .cm-person-name { font-size: .92rem; }
.cm-list[data-order-view="cards"] .cm-table tbody > tr.cm-order .cm-col-service { grid-area: 2 / 1; }
.cm-list[data-order-view="cards"] .cm-service { min-width: 0; }
.cm-list[data-order-view="cards"] .cm-table tbody > tr.cm-order .cm-col-provider { grid-area: 3 / 1; }
.cm-list[data-order-view="cards"] .cm-table tbody > tr.cm-order .cm-col-date { grid-area: 2 / 2; }
.cm-list[data-order-view="cards"] .cm-table tbody > tr.cm-order .cm-col-execution { grid-area: 3 / 2; }
.cm-list[data-order-view="cards"] .cm-table tbody > tr.cm-order .cm-col-actions { grid-column: 1 / -1; padding-top: .6rem !important; border-top: 1px solid var(--cm-line-soft) !important; }
.cm-list[data-order-view="cards"] .cm-order-actions { justify-content: flex-start; gap: .35rem; padding: .3rem; background: var(--cm-panel-alt); border-radius: 12px; }
.cm-list[data-order-view="cards"] .cm-order .cm-icon-action { inline-size: 56px; block-size: 50px; padding-inline: .2rem; align-content: center; gap: .22rem; }
.cm-list[data-order-view="cards"] .cm-icon-action > i { inline-size: 22px; block-size: 22px; font-size: 22px; }
.cm-list[data-order-view="cards"] .cm-icon-action > span { display: block; font-family: var(--ui-font-sans, Inter, ui-sans-serif, system-ui, sans-serif); font-size: .625rem; line-height: 1.15; font-weight: 600; white-space: nowrap; }
.cm-list[data-order-view="cards"] .cm-table tbody > tr.cm-order > .cm-col-actions { border-top: 1px solid var(--cm-line) !important; margin-top: .25rem; }
.cm-list[data-order-view="cards"] .cm-mobile-label { display: block; margin-bottom: .22rem; color: var(--cm-subtle); font-size: .65rem; font-weight: 730; }
.cm-list[data-order-view="cards"] .cm-number .cm-mobile-label { display: block; }
.cm-list[data-order-view="cards"] .cm-provider { max-width: none; }
.cm-list[data-order-view="cards"] .cm-table tbody > tr:not(.cm-order):not([hidden]) { display: block; width: 100%; max-width: 100%; margin: .35rem 0 .7rem; }
.cm-list[data-order-view="cards"] .cm-table tbody > tr:not(.cm-order) > td { display: block; width: 100%; max-width: 100%; padding: .5rem; }
@media (max-width: 640px) {
    .cm-page { gap: .75rem; }
    .cm-heading { gap: .75rem; }
    .cm-heading h1 { margin-top: .33rem; font-size: 1.45rem; }
    .cm-heading p { font-size: .78rem; }
    .cm-toolbar-actions { width: 100%; display: grid; grid-template-columns: repeat(2,minmax(0,1fr)); }
    .cm-toolbar-actions .cm-btn-primary { grid-column: 1 / -1; grid-row: 1; }
    .cm-toolbar-actions .cm-btn { min-width: 0; }
    .cm-filters { padding: .75rem; grid-template-columns: minmax(0,1fr) auto; gap: .65rem; }
    .cm-filters .cm-search-field { grid-column: 1 / -1; }
    .cm-filters .cm-status-field { min-width: 0; }
    .cm-filter-actions .cm-btn { min-width: 78px; padding-inline: .65rem; }
    .cm-period-fields { grid-template-columns: repeat(2,minmax(0,1fr)); }
    .cm-list-head { padding: .76rem .8rem; }
    .cm-list[data-order-view="cards"] .cm-table tbody { padding: .65rem; }
    .cm-list[data-order-view="cards"] .cm-table tbody > tr.cm-order { padding: .78rem; }
}
@media (max-width: 375px) {
    .cm-filters { grid-template-columns: 1fr; }
    .cm-filters .cm-status-field { grid-column: 1; }
    .cm-filter-actions { justify-content: space-between; }
    .cm-filter-actions .cm-btn { flex: 1; }
    .cm-period-fields { grid-template-columns: 1fr; }
}
@media (prefers-reduced-motion: reduce) { .cm-page *, .cm-page *::before, .cm-page *::after { animation-duration: .01ms !important; transition-duration: .01ms !important; scroll-behavior: auto !important; } }
.cm-page .cm-dialog {
    background: var(--cm-panel);
    color: var(--cm-ink);
    border: 1px solid var(--cm-line);
    padding: 0;
    max-height: 88dvh;
    overscroll-behavior: contain;
}
.cm-page .cm-operation-dialog { width: min(94vw, 660px); }
.cm-page .cm-dialog form { gap: 1.15rem; }
.cm-dialog .sg-fields { padding-block: .9rem; border-block: 1px solid var(--cm-line); }
.cm-dialog-errors { margin: 0; padding: .7rem .8rem .7rem 1.7rem; border-radius: 8px; background: var(--cm-danger-bg); color: var(--cm-danger-fg); }
.cm-dialog :is(input,select,textarea,button,a):focus-visible { outline: 2px solid var(--cm-brand); outline-offset: 2px; }
.cm-dialog[open] { animation: cm-dialog-enter .2s ease-out; }
.cm-dialog[open]::backdrop { animation: cm-backdrop-enter .2s ease-out; }
.cm-dialog [data-pending] { display: inline-flex; align-items: center; justify-content: center; gap: .5rem; }
.cm-dialog [data-pending]::before { content: ""; width: .85rem; height: .85rem; border: 2px solid currentColor; border-inline-end-color: transparent; border-radius: 50%; animation: cm-spin .7s linear infinite; }
.cm-dialog form[aria-busy="true"] button { cursor: wait; }
.cm-dialog form[aria-busy="true"] button:disabled:not([data-pending]) { opacity: .55; }
.cm-submit-status { position: absolute; width: 1px; height: 1px; padding: 0; overflow: hidden; clip-path: inset(50%); white-space: nowrap; }
html:has(.cm-dialog[open]) { overflow: hidden; }
@keyframes cm-dialog-enter { from { opacity: 0; transform: translateY(12px); } }
@keyframes cm-backdrop-enter { from { opacity: 0; } }
@keyframes cm-spin { to { transform: rotate(1turn); } }
@media (max-width: 640px) {
    .cm-page .cm-dialog {
        inset: auto 0 0;
        width: 100%;
        max-width: none;
        max-height: 88dvh;
        margin: 0;
        border-radius: 20px 20px 0 0;
    }
    .cm-dialog form { padding-bottom: max(1.2rem, env(safe-area-inset-bottom)); }
    .cm-dialog :is(.sg-actions,.cm-dialog-actions) > * { flex: 1 1 auto; text-align: center; }
}
@media (min-width: 901px) {
    .cm-person, .cm-service, .cm-execution { min-width: 0; }
    .cm-table :is(th,td) { overflow-wrap: anywhere; }
}
@media (prefers-reduced-motion: reduce) {
    .cm-dialog[open]::backdrop { animation: none; }
    .cm-order .cm-icon-action:active { transform: none; }
}
.cm-mobile-settings { display: none; }
.cm-filters-bar { display: contents; }
.cm-filters-drawer { display: contents; }
.cm-quick-links-grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(130px, 1fr)); gap: .5rem; }
.cm-quick-links-grid .cm-btn { width: 100%; justify-content: flex-start; }
@media (max-width: 767px) {
    .cm-mobile-settings { display: block; }
    .cm-filters { display: grid; grid-template-columns: minmax(0, 1fr); gap: .65rem; padding: .78rem; }
    .cm-filters-bar { display: flex; align-items: flex-end; gap: .5rem; width: 100%; }
    .cm-filters-bar > .cm-search-field { flex: 1 1 auto; min-width: 0; }
    .cm-filters-bar > .cm-search-field > .cm-field-label { display: none; }
    .cm-filter-toggle { flex: 0 0 auto; min-height: 44px; border-radius: 10px; padding-inline: .8rem; }
    .cm-filters.is-filters-open .cm-filters-drawer {
        display: grid;
        grid-template-columns: minmax(0, 1fr);
        gap: .7rem;
        padding-top: .75rem;
        border-top: 1px solid var(--cm-line-soft);
    }
    .cm-filters.is-filters-open .cm-filter-actions {
        display: grid;
        grid-template-columns: 1fr auto;
    }
}
</style>

<div class="sg-orders cm-page">
    <header class="cm-heading">
        <div class="cm-heading-copy">
            <span class="cm-eyebrow">Operação de serviços</span>
            <h1>Ordens de serviço</h1>
            <p>Acompanhe beneficiários, execuções e conferências.</p>
        </div>
        <div class="cm-toolbar-actions" aria-label="Ações de serviços">
            @if($canExpense)
                <a class="cm-btn" href="{{ route('services.management.expenses', $tenant->slug) }}">
                    <i class="ph ph-receipt" aria-hidden="true"></i> Despesas
                </a>
            @endif
            @if($canManageAgreements)
                <a class="cm-btn" href="{{ route('services.management.agreements', $tenant->slug) }}">
                    <i class="ph ph-handshake" aria-hidden="true"></i> Acordos
                </a>
            @endif
            @if($canCreate)
                <a class="cm-btn cm-btn-primary" href="{{ route('services.management.create', $tenant->slug) }}">
                    <i class="ph ph-plus" aria-hidden="true"></i>
                    Lançar serviço
                </a>
            @endif
        </div>
    </header>

    {{-- Mantém os alertas reais (sucesso, erro, validação) do módulo. --}}
    @include('services._workspace-messages')

    @php
        $canManageCatalog = auth()->user()->checkPermissionTo('manage_service_catalog');
        $canManageProviders = auth()->user()->checkPermissionTo('manage_service_providers');
        $canViewReports = auth()->user()->checkPermissionTo('view_service_reports');
    @endphp
    @if($canManageProviders || $canManageCatalog || $canViewReports)
        <details class="sgc-accordion cm-mobile-settings">
            <summary>
                <span class="sgc-accordion-label">
                    <i class="ph-duotone ph-squares-four" aria-hidden="true"></i>
                    Cadastros e ferramentas de serviços
                </span>
                <i class="ph ph-caret-down sgc-accordion-caret" aria-hidden="true"></i>
            </summary>
            <div class="sgc-accordion-body">
                <div class="cm-quick-links-grid">
                    @if($canManageProviders)
                        <a class="cm-btn" href="{{ route('services.providers.index', $tenant->slug) }}">
                            <i class="ph ph-users-three" aria-hidden="true"></i> Prestadores
                        </a>
                    @endif
                    @if($canManageCatalog)
                        <a class="cm-btn" href="{{ route('services.catalog.index', $tenant->slug) }}">
                            <i class="ph ph-wrench" aria-hidden="true"></i> Catálogo
                        </a>
                    @endif
                    @if($canViewReports)
                        <a class="cm-btn" href="{{ route('services.management.reports', $tenant->slug) }}">
                            <i class="ph ph-chart-bar" aria-hidden="true"></i> Prestação de contas
                        </a>
                    @endif
                </div>
            </div>
        </details>
    @endif

    <form class="cm-filters" method="get" action="{{ route('services.management.index', $tenant->slug) }}" role="search" aria-label="Filtrar ordens" data-mobile-filters>
        <div class="cm-filters-bar">
            <label class="cm-field cm-search-field">
                <span class="cm-field-label">Buscar ordem ou pessoa</span>
                <span class="cm-control">
                    <span class="cm-search-icon" aria-hidden="true"><i class="ph-duotone ph-magnifying-glass"></i></span>
                    <input type="search" name="q" value="{{ request('q') }}" placeholder="Beneficiário, serviço, número ou prestador" autocomplete="off" data-mobile-filters-ignore>
                </span>
            </label>
            <button type="button" class="sgc-filter-toggle-btn sgc-filter-toggle-only-mobile cm-filter-toggle" data-mobile-filters-toggle aria-expanded="false">
                <i class="ph ph-sliders-horizontal" aria-hidden="true"></i>
                <span>Filtros</span>
                <span class="sgc-filter-count" data-mobile-filters-count hidden>0</span>
                <i class="ph ph-caret-down" aria-hidden="true"></i>
            </button>
        </div>
        <div class="cm-filters-drawer" data-mobile-filters-body>
            <label class="cm-field cm-status-field">
                <span class="cm-field-label">Situação</span>
                <span class="cm-control">
                    <select name="status">
                        <option value="">Todas as situações</option>
                        @foreach($states as $key => $label)
                            <option value="{{ $key }}" @selected(request('status') === $key)>{{ $label }}</option>
                        @endforeach
                        <option value="awaiting_billing" @selected(request('status') === 'awaiting_billing')>Aguardando faturamento</option>
                        <option value="billed" @selected(request('status') === 'billed')>Faturadas</option>
                    </select>
                    <span class="cm-filter-icon" aria-hidden="true"><i class="ph-duotone ph-caret-down"></i></span>
                </span>
            </label>
            <div class="cm-filter-actions">
                <button class="cm-btn cm-btn-primary" type="submit">Filtrar</button>
                @if($hasFilters)
                    <a class="cm-clear" href="{{ route('services.management.index', $tenant->slug) }}" aria-label="Limpar filtros">Limpar</a>
                @endif
            </div>
            <details class="cm-period" @if($hasPeriodFilter) open @endif>
                <summary>
                    Filtrar por período
                    <i class="ph ph-caret-down" aria-hidden="true"></i>
                    @if($hasPeriodFilter)<span class="cm-period-note">Período aplicado</span>@endif
                </summary>
                <div class="cm-period-fields">
                    <label class="cm-field"><span class="cm-field-label">De</span><input type="date" name="from" value="{{ request('from') }}"></label>
                    <label class="cm-field"><span class="cm-field-label">Até</span><input type="date" name="to" value="{{ request('to') }}"></label>
                </div>
                <label class="cm-undated-check"><input type="checkbox" name="undated" value="1" @checked(request()->boolean('undated'))> Mostrar só ordens sem data</label>
            </details>
        </div>
    </form>

    <div class="cm-results" aria-live="polite">
        <span><strong>{{ number_format($ordersTotal, 0, ',', '.') }}</strong> {{ $ordersTotal === 1 ? 'ordem encontrada' : 'ordens encontradas' }}</span>
        @if($hasFilters)
            <span class="cm-active-filter">Filtros aplicados</span>
        @endif
    </div>

    <section class="cm-list" data-order-list="management" data-compact-query="(max-width: 900px)" aria-labelledby="cm-history-title">
        <header class="cm-list-head">
            <div class="cm-list-head-title">
                <span class="cm-list-mark" aria-hidden="true"><i class="ph-duotone ph-list-checks"></i></span>
                <div><h2 id="cm-history-title">Histórico de ordens</h2><p>Beneficiários e acompanhamento operacional</p></div>
            </div>
            @if($orders->count()) @include('services._order-view-switch') @endif
            <span class="cm-count">{{ $orders->count() }} nesta página</span>
        </header>

        <div class="sg-scroll cm-scroll" tabindex="0" role="region" aria-label="Histórico de ordens de serviço; deslize horizontalmente se necessário">
            <table class="sg-table cm-table" aria-label="Ordens de serviço">
                <thead>
                    <tr>
                        <th scope="col">Beneficiário / OS</th>
                        <th scope="col">Serviço</th>
                        <th scope="col">Prestador</th>
                        <th scope="col">Data / situação</th>
                        <th scope="col">Execução</th>
                        @if($canViewFinancials)
                            <th scope="col" class="cm-number">Cobrança do cliente</th>
                            <th scope="col" class="cm-number">Valor do prestador</th>
                        @endif

                        <th scope="col">Ações</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($orders as $order)
                        @php
                            $beneficiaryName = data_get($order->beneficiary_snapshot, 'name') ?: 'Beneficiário não informado';
                            $providerName = data_get($order->provider_snapshot, 'name') ?: 'Não informado';
                            $serviceName = $order->service?->name ?: 'Serviço não informado';
                            $orderUrl = route('services.management.show', [$tenant->slug, $order]);
                            $canEditOrder = $canEdit && \App\Services\Services\ServiceOrderDetails::editable($order);
                            $canEditExecution = $canEdit && in_array($order->execution?->status, ['draft', 'in_progress', 'submitted', 'rejected'], true);
                            $canValidateOrder = $canApprove && $order->execution?->status === 'submitted';
                            $executionStatus = $order->execution?->status;
                            $canRemoveOrder = $canEdit && !$order->isBilled() && in_array($executionStatus, ['draft', 'in_progress', 'submitted', 'rejected', 'validated', 'cancelled'], true);
                            $financialState = $statuses->financialState($order);
                            $executionDate = $order->execution_date ?? $order->scheduled_at ?? $order->scheduled_date;
                            $displayQuantity = $order->execution?->management_preview['primary_quantity'] ?? $order->execution?->quantity;
                            $initial = \Illuminate\Support\Str::upper(\Illuminate\Support\Str::substr(trim($beneficiaryName), 0, 1));
                        @endphp
                        <tr class="sg-order cm-order">
                            <th scope="row" class="cm-col-person">
                                <div class="cm-person">
                                    <span class="cm-avatar" aria-hidden="true">{{ $initial ?: '?' }}</span>
                                    <div>
                                        @if($order->trashed())<span class="cm-person-name">{{ $beneficiaryName }}</span>
                                        @else<a class="cm-person-name" href="{{ $orderUrl }}">{{ $beneficiaryName }}</a>@endif
                                        <span class="cm-person-ref">{{ $order->number }}</span>
                                    </div>
                                </div>
                            </th>
                            <td class="cm-col-service"><span class="cm-mobile-label">Serviço</span><span class="cm-service">{{ $serviceName }}</span></td>
                            <td class="cm-col-provider"><span class="cm-mobile-label">Prestador</span><span class="cm-provider">{{ $providerName }}</span></td>
                            <td class="cm-col-date">
                                <span class="cm-mobile-label">Data / situação</span>
                                <div class="cm-date-group">
                                    @if($executionDate)
                                        <time class="cm-date" datetime="{{ $executionDate->format('Y-m-d') }}" aria-label="{{ $order->execution_date ? 'Data de execução' : 'Data agendada' }}: {{ $executionDate->format('d/m/Y') }}">{{ $executionDate->format('d/m/Y') }}</time>
                                    @else
                                        <span class="cm-date">Sem data</span>
                                    @endif
                                    @if($financialState)
                                        @include('services._financial-status')
                                    @else
                                        <span class="cm-state" data-state="{{ $order->operational_status }}">{{ $statuses->resolve($order) }}</span>
                                    @endif
                                    @if($order->isBilled())
                                        <span class="cm-state" data-state="validated">Faturada</span>
                                    @elseif($order->operational_status === 'validated')
                                        <span class="cm-micro">Aguardando faturamento</span>
                                    @endif
                                </div>
                            </td>
                            <td class="cm-col-execution">
                                <span class="cm-mobile-label">Execução</span>
                                <div class="cm-execution">
                                    <div class="cm-execution-summary">
                                        @if($displayQuantity !== null)
                                            <strong>{{ \App\Support\PdfQuantityFormatter::format($displayQuantity) }} {{ $order->execution->unit }}</strong>
                                        @endif
                                        @if($order->start_time || $order->end_time)
                                            <small>{{ $order->start_time ? substr($order->start_time, 0, 5) : '-' }} a {{ $order->end_time ? substr($order->end_time, 0, 5) : '-' }}</small>
                                        @endif
                                    </div>
                                    @forelse(collect(data_get($order->execution?->catalog_snapshot, 'fields', []))->filter(fn ($field) => ($field['visible_to_management'] ?? true) && ($field['reportable'] ?? false) && in_array($field['phase'] ?? null, ['start', 'execution', 'finish'], true) && is_scalar(data_get($order->execution?->values, $field['key'])))->take(3) as $field)
                                        <small class="cm-execution-detail">{{ $field['label'] }} · <b>{{ data_get($order->execution->values, $field['key']) }} {{ $field['unit'] ?? '' }}</b></small>
                                    @empty
                                        @if(!$order->start_time && !$order->end_time && $order->execution?->quantity === null)
                                            <small>—</small>
                                        @endif
                                    @endforelse
                                </div>
                            </td>
                            @if($canViewFinancials)
                                <td class="cm-number"><span class="cm-mobile-label">Cobrança do cliente</span>@include('services._order-value', ['valueDirection' => 'receivable'])</td>
                                <td class="cm-number"><span class="cm-mobile-label">Valor do prestador</span>@include('services._order-value', ['valueDirection' => 'payable'])</td>
                            @endif
                            <td class="cm-col-actions">
                                <div class="cm-order-actions" role="group" aria-label="Ações da ordem {{ $order->number }}">
                                    @unless($order->trashed())<a class="cm-icon-action cm-icon-primary" href="{{ $orderUrl }}" aria-label="Abrir ordem" title="Abrir ordem"><i class="ph ph-eye" aria-hidden="true"></i><span aria-hidden="true">Abrir</span></a>@endunless
                                    @if($canEditOrder)
                                        <button class="cm-icon-action" type="button" data-order-dialog="details-{{ $order->id }}" aria-controls="details-{{ $order->id }}" aria-label="Editar detalhes da ordem" title="Editar detalhes"><i class="ph ph-note-pencil" aria-hidden="true"></i><span aria-hidden="true">Editar</span></button>
                                    @endif
                                    @if($canEditExecution)
                                        <button class="cm-icon-action" type="button" data-order-dialog="execution-{{ $order->id }}" aria-controls="execution-{{ $order->id }}" aria-label="Editar execução" title="Editar execução"><i class="ph ph-gauge" aria-hidden="true"></i><span aria-hidden="true">Execução</span></button>
                                    @endif
                                    @if($canValidateOrder)
                                        <button class="cm-icon-action" type="button" data-order-dialog="approve-{{ $order->id }}" aria-controls="approve-{{ $order->id }}" aria-label="Validar execução" title="Validar execução"><i class="ph ph-seal-check" aria-hidden="true"></i><span aria-hidden="true">Validar</span></button>
                                    @endif
                                    @if($accounts->isNotEmpty() && $order->execution?->isFrozen())
                                        @foreach($order->execution->obligations as $obligation)
                                            @continue(!in_array($obligation->status, ['open', 'partially_paid'], true) || !auth()->user()->checkPermissionTo($obligation->direction === 'payable' ? 'manage_service_payables' : 'manage_service_receivables'))
                                            @if($negotiated->contains($obligation->id))
                                                @if($canManageAgreements)
                                                    <a class="cm-icon-action" href="{{ route('services.management.agreements', $tenant->slug) }}" aria-label="Ver parcelas" title="Ver parcelas"><i class="ph ph-handshake" aria-hidden="true"></i><span aria-hidden="true">Parcelas</span></a>
                                                @endif
                                                @continue
                                            @endif
                                            @php
                                                $paymentLabel = $obligation->direction === 'payable' ? 'Pagar prestador' : 'Registrar recebimento';
                                            @endphp
                                            <button class="cm-icon-action" data-money-flow="{{ $obligation->direction === 'payable' ? 'outgoing' : 'incoming' }}" type="button" data-order-dialog="payment-{{ $obligation->id }}" aria-controls="payment-{{ $obligation->id }}" aria-label="{{ $paymentLabel }}" title="{{ $paymentLabel }}"><i class="ph {{ $obligation->direction === 'payable' ? 'ph-wallet' : 'ph-hand-coins' }}" aria-hidden="true"></i><span aria-hidden="true">{{ $obligation->direction === 'payable' ? 'Pagar' : 'Receber' }}</span></button>
                                        @endforeach
                                    @endif
                                    @if($canExpense && !$order->trashed())
                                        <a class="cm-icon-action" href="{{ route('services.management.expenses', ['tenant' => $tenant->slug, 'order' => $order->id]) }}" aria-label="Despesas da ordem" title="Despesas da ordem"><i class="ph ph-receipt" aria-hidden="true"></i><span aria-hidden="true">Despesas</span></a>
                                    @endif
                                    @if($canRemoveOrder)
                                        <button class="cm-icon-action" type="button" data-remove-url="{{ route('services.management.remove', [$tenant->slug, $order]) }}"
                                            data-order="{{ $order->number }}" data-order-id="{{ $order->id }}" data-execution-status="{{ $executionStatus }}"
                                            aria-haspopup="dialog" aria-label="Opções da ordem" title="Opções da ordem"><i class="ph ph-dots-three" aria-hidden="true"></i><span aria-hidden="true">Opções</span></button>
                                    @endif
                                </div>
                            </td>
                        </tr>

                    @empty
                        <tr>
                            <td colspan="{{ $columnCount }}" class="cm-empty">
                                <span class="cm-empty-icon" aria-hidden="true"><i class="ph-duotone ph-clipboard-text"></i></span>
                                <strong>Nenhuma ordem encontrada</strong>
                                <p>{{ $hasFilters ? 'Experimente ajustar ou limpar os filtros.' : 'As ordens registradas aparecerão aqui.' }}</p>
                                @if($hasFilters)
                                    <a class="cm-btn" href="{{ route('services.management.index', $tenant->slug) }}">Limpar filtros</a>
                                @endif
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        <div class="cm-pagination">{{ $orders->links('vendor.pagination.bento') }}</div>
    </section>

    @foreach($orders as $order)
        @include('services._order-action-dialogs')
        @if($canApprove && $order->execution?->status === 'submitted')
            <dialog class="cm-dialog sg-dialog" id="approve-{{ $order->id }}" aria-labelledby="approve-title-{{ $order->id }}">
                <form method="post" action="{{ route('services.management.approve', [$tenant->slug, $order]) }}">
                    @csrf
                    <input type="hidden" name="operation_key" value="{{ \Illuminate\Support\Str::uuid() }}">
                    <h3 id="approve-title-{{ $order->id }}">Validar {{ $order->number }}</h3>
                    <input type="hidden" name="lock_version" value="{{ $order->execution->lock_version }}">
                    @include('services._order-review-summary')
                    <p>A validação conclui a execução e registra os valores a pagar ou receber.</p>
                    <div class="cm-dialog-actions">
                        <button class="cm-btn" type="button" data-dialog-close>Voltar</button>
                        <button class="cm-btn cm-btn-primary" type="submit">Validar execução</button>
                    </div>
                </form>
            </dialog>
        @endif
    @endforeach

    @if($canEdit)
        <dialog class="cm-dialog sg-dialog" id="sg-remove" aria-labelledby="sg-remove-title">
            <form method="post">
                @csrf
                @method('DELETE')
                <h3 id="sg-remove-title">Opções da ordem <span data-order-number></span></h3>
                <p data-removal-help></p>
                <input type="hidden" name="removal_order" value="{{ old('removal_order') }}">
                @if(old('removal_order') && $errors->any())
                    <ul class="cm-dialog-errors" role="alert">
                        @foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach
                    </ul>
                @endif
                <label>Ação
                    <select name="action">
                        <option value="cancel" @selected(old('action') === 'cancel')>Anular e manter no histórico</option>
                        @if(auth()->user()->checkPermissionTo('create_service_order'))
                            <option value="cancel_replace" @selected(old('action') === 'cancel_replace')>Anular e abrir rascunho para corrigir</option>
                        @endif
                        <option value="delete" @selected(old('action') === 'delete')>Excluir da lista e guardar registro</option>
                        <option value="reopen" @selected(old('action') === 'reopen')>Reabrir para corrigir com o mesmo número</option>
                        <option value="purge" @selected(old('action') === 'purge')>Excluir definitivamente e liberar número</option>
                    </select>
                </label>
                <label>Motivo
                    <textarea name="reason" required minlength="5" maxlength="500" rows="3" placeholder="Descreva o motivo">{{ old('reason') }}</textarea>
                </label>
                <label data-purge-confirmation hidden>Digite o número da ordem para confirmar
                    <input type="text" name="confirmation" maxlength="64" autocomplete="off" value="{{ old('confirmation') }}">
                </label>
                <label data-purge-notes hidden>
                    <input type="checkbox" name="delete_generated_notes" value="1" @checked(old('delete_generated_notes', true)) disabled>
                    Excluir também as notas e vias da OS em rascunho
                </label>
                <div class="cm-dialog-actions">
                    <button class="cm-btn" type="button" data-dialog-close>Voltar</button>
                    <button class="cm-btn cm-btn-danger" type="submit">Confirmar</button>
                </div>
            </form>
        </dialog>
    @endif
</div>

<script>
(() => {
    const root = document.querySelector('.cm-page');
    if (!root) return;

    const dialogs = root.querySelectorAll('.cm-dialog');
    let opener;
    function openDialog(dialog, button) {
        if (!dialog || dialog.open) return;
        opener = button;
        dialog.showModal();
    }

    root.querySelectorAll('[data-order-dialog]').forEach(button => {
        button.setAttribute('aria-haspopup', 'dialog');
        button.removeAttribute('aria-expanded');
        button.addEventListener('click', () => openDialog(document.getElementById(button.dataset.orderDialog), button));
    });
    dialogs.forEach(dialog => {
        const form = dialog.querySelector('form');
        form.setAttribute('data-sgc-no-navigation-loading', '');
        const status = document.createElement('span');
        status.className = 'cm-submit-status';
        status.setAttribute('role', 'status');
        dialog.append(status);
        let restoreSubmission;

        form.addEventListener('submit', event => {
            if (restoreSubmission) {
                event.preventDefault();
                return;
            }
            if (event.defaultPrevented) return;

            const submitter = event.submitter || form.querySelector('button[type="submit"]');
            const buttons = [...form.querySelectorAll('button:not(:disabled)')];
            const originalLabel = submitter?.textContent;
            // Keep the selected intent in the native POST when disabling its button.
            const intent = document.createElement('input');
            intent.type = 'hidden';
            if (event.submitter?.name) {
                intent.name = event.submitter.name;
                intent.value = event.submitter.value;
                form.append(intent);
            }
            restoreSubmission = () => {
                intent.remove();
                buttons.forEach(button => { button.disabled = false; });
                submitter?.removeAttribute('data-pending');
                if (submitter) submitter.textContent = originalLabel;
                form.removeAttribute('aria-busy');
                status.textContent = '';
                restoreSubmission = undefined;
            };
            form.setAttribute('aria-busy', 'true');
            status.textContent = 'Enviando. Aguarde a conclusão da operação.';
            if (submitter) {
                submitter.setAttribute('data-pending', '');
                submitter.textContent = 'Enviando…';
            }
            buttons.forEach(button => { button.disabled = true; });
        });
        window.addEventListener('pageshow', () => restoreSubmission?.());
        dialog.addEventListener('cancel', event => {
            if (restoreSubmission) event.preventDefault();
        });
        dialog.querySelector('[data-dialog-close]')?.addEventListener('click', () => dialog.close());
        dialog.addEventListener('click', event => {
            if (restoreSubmission || event.target !== dialog) return;
            const bounds = dialog.getBoundingClientRect();
            if (event.clientX < bounds.left || event.clientX > bounds.right
                || event.clientY < bounds.top || event.clientY > bounds.bottom) dialog.close();
        });
        dialog.addEventListener('close', () => opener?.focus({preventScroll: true}));
    });
    openDialog(root.querySelector('[data-reopen]'));

    const dialog = document.getElementById('sg-remove');
    if (dialog) {
        const form = dialog.querySelector('form');
        const orderInput = form.elements.removal_order;
        const retryOrder = orderInput.value;
        const requestedOrder = new URLSearchParams(window.location.search).get('order_options');
        const confirmation = form.querySelector('[data-purge-confirmation]');
        const notes = form.querySelector('[data-purge-notes]');
        const descriptions = {
            reopen: 'A ordem volta para edição com o mesmo número. Revise os valores e finalize novamente depois de corrigir.',
            purge: 'Despesas e arquivos serão desvinculados. Pagamentos avulsos serão estornados no Sinorb e manterão o número no histórico. Sem pagamentos, o número será liberado.',
            cancel: 'A ordem fica na lista de anuladas e mantém seu número.',
            delete: 'A ordem sai da lista principal. O número fica reservado.',
            cancel_replace: 'A ordem original fica anulada e uma nova ordem é criada.',
        };
        function showActionInstructions() {
            const action = form.elements.action.value;
            confirmation.hidden = action !== 'purge';
            form.elements.confirmation.required = action === 'purge';
            form.elements.confirmation.disabled = action !== 'purge';
            notes.hidden = action !== 'purge';
            form.elements.delete_generated_notes.disabled = action !== 'purge';
            form.querySelector('[data-removal-help]').textContent = descriptions[action] || '';
        }
        form.elements.action.addEventListener('change', showActionInstructions);
        root.querySelectorAll('[data-remove-url]').forEach((button) => {
            function showRemoval(restore = false) {
                if (!restore) {
                    form.elements.reason.value = '';
                    form.elements.confirmation.value = '';
                    form.elements.delete_generated_notes.checked = true;
                    form.querySelector('.cm-dialog-errors')?.remove();
                }
                orderInput.value = button.dataset.orderId;
                form.setAttribute('action', button.dataset.removeUrl);
                form.querySelector('[data-order-number]').textContent = button.dataset.order;
                const status = button.dataset.executionStatus;
                const allowed = status === 'cancelled' ? ['reopen', 'purge']
                    : status === 'validated' ? ['reopen', 'purge', 'cancel', 'cancel_replace']
                    : status === 'in_progress' ? ['purge', 'delete', 'cancel', 'cancel_replace']
                    : ['cancel', 'purge', 'cancel_replace', ...(['draft', 'submitted'].includes(status) ? ['delete'] : [])];
                for (const option of form.elements.action.options) {
                    option.hidden = option.disabled = !allowed.includes(option.value);
                }
                if (!restore || !allowed.includes(form.elements.action.value)) form.elements.action.value = allowed[0];
                showActionInstructions();
                openDialog(dialog, button);
            }
            button.addEventListener('click', () => showRemoval());
            if (retryOrder === button.dataset.orderId) showRemoval(true);
            else if (!retryOrder && requestedOrder === button.dataset.orderId) showRemoval();
        });
    }
})();
</script>
@endsection
