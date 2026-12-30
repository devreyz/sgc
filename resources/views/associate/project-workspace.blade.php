@extends('layouts.campo')

@section('title', $project->title)
@section('page-title', $project->title)
@section('page-subtitle', 'Acompanhe sua participação, limites, gráficos e movimentações neste projeto.')
@section('user-role', 'Associado')

@php
    $tenantSlug = request()->route('tenant') instanceof \App\Models\Tenant
        ? request()->route('tenant')->slug
        : request()->route('tenant');

    $projectPeriod = collect([
        $project->start_date?->format('d/m/Y'),
        $project->end_date?->format('d/m/Y'),
    ])->filter()->implode(' a ');

    $projectStatusValue = $project->status->value
        ?? (is_string($project->status ?? null) ? $project->status : 'active');

    $projectStatusLabel = is_object($project->status ?? null) && method_exists($project->status, 'getLabel')
        ? $project->status->getLabel()
        : match ($projectStatusValue) {
            'active' => 'Em execução',
            'draft' => 'Rascunho',
            'completed' => 'Concluído',
            'cancelled' => 'Cancelado',
            'suspended' => 'Suspenso',
            'deliveries_closed' => 'Entregas encerradas',
            'archived' => 'Arquivado',
            default => ucfirst((string) $projectStatusValue),
        };

    $projectStatusIcon = match ($projectStatusValue) {
        'active' => 'ph-play-circle',
        'draft' => 'ph-note-pencil',
        'completed' => 'ph-check-circle',
        'cancelled' => 'ph-x-circle',
        'suspended' => 'ph-pause-circle',
        'deliveries_closed' => 'ph-lock-simple',
        default => 'ph-circle',
    };

    $projectCustomerLabel = '';
    if ($project->relationLoaded('customers') && $project->customers->count() > 1) {
        $projectCustomerLabel = $project->customers->count().' destinos vinculados';
    } elseif ($project->customer) {
        $projectCustomerLabel = $project->customer->trade_name ?: $project->customer->name;
    } elseif ($project->relationLoaded('customers') && $project->customers->count() === 1) {
        $singleCustomer = $project->customers->first();
        $projectCustomerLabel = $singleCustomer->trade_name ?: $singleCustomer->name;
    }

    $projectSimulatorUrl = route('associate.projects.simulator', [
        'tenant' => $tenantSlug,
        'project' => $project->id,
    ]);

    $projectQuotaShareUrl = route('associate.projects.simulator', [
        'tenant' => $tenantSlug,
        'project' => $project->id,
        'share' => 'real-quotas',
    ]);
@endphp

@section('content')
<x-campo-product-images />
<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/@phosphor-icons/web@2.1.2/src/regular/style.css">
<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/@phosphor-icons/web@2.1.2/src/fill/style.css">

<style>
/* Sinorb Campo — Portal do associado / Projeto de venda */
.project-workspace {
    --green: var(--ui-color-success, #22864c);
    --green-strong: var(--ui-color-success-strong, #177c43);
    --green-soft: var(--ui-color-success-soft, #edf8f1);
    --green-border: var(--ui-color-success-border, #cde8d6);
    --blue: var(--ui-color-info, #3478d4);
    --blue-soft: var(--ui-color-info-soft, #eef4ff);
    --blue-border: var(--ui-color-info-border, #d4e2f8);
    --purple: var(--ui-color-violet, #8a4bd2);
    --purple-soft: var(--ui-color-violet-soft, #f5effc);
    --purple-border: var(--ui-color-violet-border, #e5d8f5);
    --cyan: var(--ui-color-cyan, #168eae);
    --cyan-soft: var(--ui-color-cyan-soft, #edf8fb);
    --cyan-border: var(--ui-color-cyan-border, #d2eaf0);
    --amber: var(--ui-color-warning, #c38418);
    --amber-soft: var(--ui-color-warning-soft, #fff7e8);
    --amber-border: var(--ui-color-warning-border, #efdcb8);
    --red: var(--ui-color-danger, #cf5050);
    --red-soft: var(--ui-color-danger-soft, #fff1f1);
    --red-border: var(--ui-color-danger-border, #f1cccc);
    --slate: var(--ui-color-neutral, #64748b);
    --slate-soft: var(--ui-color-neutral-soft, #f2f5f7);
    --slate-border: var(--ui-color-neutral-border, #dfe5e9);
    --text: var(--ui-color-text, #1d2922);
    --text2: var(--ui-color-text-secondary, #5a6a60);
    --muted: var(--ui-color-text-muted, #7a877d);
    --border: var(--ui-color-border, #d9e0d7);
    --border-strong: var(--ui-color-border-strong, #bbc9bd);
    --surface: var(--ui-color-surface, #fffefb);
    --soft: var(--ui-color-surface-soft, #f2f4ef);
    --raised: var(--ui-color-surface-raised, #fffefb);
    --pw-accent: var(--theme-accent, var(--ui-color-accent, #c7f464));
    --pw-on-accent: var(--theme-on-accent, #102a1f);
    --pw-brand: var(--ui-color-primary, #173c2e);
    --pw-brand-grad: var(--theme-gradient-brand, var(--ui-color-primary, #173c2e));
    --pw-on-brand: var(--theme-on-emerald, #ffffff);
    --pw-brand-soft: var(--ui-color-primary-soft, #e7f0e7);
    --pw-hero-bg: var(--theme-gradient-hero, #173c2e);
    --pw-hero-ink: var(--theme-hero-text, #f6fbf7);
    --pw-hero-muted: var(--theme-hero-muted, rgba(246, 251, 247, .82));
    --pw-hero-pill-bg: var(--theme-hero-pill-bg, rgba(255, 255, 255, .13));
    --pw-hero-pill-border: var(--theme-hero-pill-border, rgba(255, 255, 255, .20));
    --pw-radius-card: var(--ui-radius-card, 1.25rem);
    --pw-radius-hero: var(--ui-radius-hero, 1.5rem);
    --pw-radius-ctrl: var(--ui-radius-control, 12px);
    --pw-shadow: var(--ui-shadow-sm, 0 4px 16px rgb(18 42 27 / .045));
    --pw-motion: cubic-bezier(.22, .72, .24, 1);

    display: grid;
    grid-column: 1 / -1;
    width: min(100%, 1160px);
    min-width: 0;
    gap: clamp(12px, 2vw, 18px);
    margin: 0 auto;
    padding-bottom: calc(28px + env(safe-area-inset-bottom, 0px));
    color: var(--text);
}
.project-workspace *, .project-workspace *::before, .project-workspace *::after,
.info-dialog *, .info-dialog *::before, .info-dialog *::after { box-sizing: border-box; }
.project-workspace :is(button, input, select, a) { font-family: inherit; }
.project-workspace :is(button, a, input, select):focus-visible,
.info-dialog :is(button, a):focus-visible { outline: 2px solid var(--pw-accent); outline-offset: 2px; }
.project-workspace [hidden] { display: none !important; }
.project-workspace :is(.hero-value, .pw-kpi-value, .pw-hero-stat strong, .table-cell.value, .metric-value, .record-stat strong, .price-range, .price-destination strong, .sim-total, .pw-flow-value, .pw-chart-axis, .pw-bar-val) {
    font-variant-numeric: tabular-nums;
}

/* ==================== Hero Esmeralda Sinorb Campo ==================== */
.project-workspace .project-head {
    position: relative;
    isolation: isolate;
    overflow: hidden;
    display: grid;
    gap: 16px;
    min-width: 0;
    padding: clamp(16px, 2.6vw, 24px);
    border: 1px solid color-mix(in srgb, var(--pw-accent) 20%, transparent);
    border-radius: var(--pw-radius-hero);
    background: var(--pw-hero-bg);
    color: var(--pw-hero-ink);
    box-shadow: var(--ui-shadow-primary, 0 14px 32px rgba(15, 42, 31, .16));
}
.project-workspace .project-head::before {
    content: "";
    position: absolute;
    inset: 0 0 auto;
    height: 3px;
    background: var(--theme-gradient-accent-bar, var(--pw-accent));
    pointer-events: none;
}
.project-workspace .project-head::after {
    content: "";
    position: absolute;
    right: -68px;
    top: -78px;
    z-index: -1;
    width: 240px;
    height: 240px;
    border-radius: 999px;
    border: 30px solid color-mix(in srgb, var(--pw-hero-ink) 6%, transparent);
    pointer-events: none;
}
.project-workspace .pw-hero-top {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 10px;
    flex-wrap: wrap;
}
.project-workspace .pw-hero-top-left,
.project-workspace .head-actions {
    display: flex;
    align-items: center;
    gap: 8px;
    flex-wrap: wrap;
}
.project-workspace .pw-back-pill,
.project-workspace .pw-hero-action {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    gap: 7px;
    min-height: 38px;
    padding: 0 13px;
    border: 1px solid var(--pw-hero-pill-border);
    border-radius: 999px;
    background: var(--pw-hero-pill-bg);
    color: var(--pw-hero-ink);
    font-size: 13px;
    font-weight: 700;
    line-height: 1;
    text-decoration: none;
    cursor: pointer;
    white-space: nowrap;
    transition: background .16s var(--pw-motion), border-color .16s var(--pw-motion), transform .16s var(--pw-motion);
}
.project-workspace .pw-back-pill:hover,
.project-workspace .pw-hero-action:hover {
    background: color-mix(in srgb, var(--pw-hero-ink) 22%, transparent);
    color: var(--pw-hero-ink);
    transform: translateY(-1px);
}
.project-workspace .pw-hero-action--accent {
    background: var(--pw-accent);
    border-color: transparent;
    color: var(--pw-on-accent);
    font-weight: 800;
}
.project-workspace .pw-hero-action--accent:hover {
    background: var(--pw-accent);
    color: var(--pw-on-accent);
    filter: brightness(1.06);
}
.project-workspace .pw-hero-action--icon {
    width: 38px;
    min-width: 38px;
    padding: 0;
}
.project-workspace .pw-hero-action i,
.project-workspace .pw-back-pill i { font-size: 17px; }

.project-workspace .head-start {
    display: flex;
    align-items: flex-start;
    gap: 14px;
    min-width: 0;
}
.project-workspace .head-icon {
    display: grid;
    place-items: center;
    width: 52px;
    height: 52px;
    flex: 0 0 auto;
    border-radius: 16px;
    border: 1px solid color-mix(in srgb, var(--pw-hero-ink) 18%, transparent);
    background: color-mix(in srgb, var(--pw-hero-ink) 12%, transparent);
    color: var(--pw-accent);
}
.project-workspace .head-icon i { font-size: 26px; }
.project-workspace .head-copy { min-width: 0; flex: 1 1 auto; }
.project-workspace .pw-hero-eyebrow {
    display: inline-flex;
    align-items: center;
    gap: 5px;
    margin-bottom: 5px;
    color: var(--pw-accent);
    font-size: 11px;
    font-weight: 800;
    letter-spacing: .06em;
    text-transform: uppercase;
}
.project-workspace .head-copy h1 {
    margin: 0;
    color: var(--pw-hero-ink);
    font-size: clamp(20px, 2.5vw, 28px);
    font-weight: 820;
    letter-spacing: -.028em;
    line-height: 1.18;
    display: -webkit-box;
    -webkit-line-clamp: 2;
    -webkit-box-orient: vertical;
    overflow: hidden;
}
.project-workspace .meta {
    display: flex;
    align-items: center;
    gap: 6px 14px;
    flex-wrap: wrap;
    margin-top: 8px;
    font-size: 13px;
    font-weight: 560;
    color: var(--pw-hero-muted);
}
.project-workspace .meta > span {
    display: inline-flex;
    align-items: center;
    gap: 6px;
    min-width: 0;
}
.project-workspace .meta i { font-size: 15px; color: var(--pw-accent); }
.project-workspace .meta-text { overflow: hidden; text-overflow: ellipsis; white-space: nowrap; max-width: 100%; }

.project-workspace .project-status {
    display: inline-flex;
    align-items: center;
    gap: 6px;
    min-height: 30px;
    padding: 4px 11px;
    border-radius: 999px;
    border: 1px solid rgba(255, 255, 255, .24);
    background: rgba(255, 255, 255, .14);
    color: var(--pw-hero-ink);
    font-size: 12px;
    font-weight: 760;
    line-height: 1;
    white-space: nowrap;
}
.project-workspace .project-status i { font-size: 14px; }
.project-workspace .project-head.status-active .project-status {
    background: rgba(199, 244, 100, .2);
    border-color: rgba(199, 244, 100, .42);
    color: #eefdd0;
}
.project-workspace .project-head.status-completed .project-status {
    background: rgba(52, 211, 153, .2);
    border-color: rgba(52, 211, 153, .42);
    color: #d1fae5;
}
.project-workspace .project-head.status-draft .project-status,
.project-workspace .project-head.status-suspended .project-status {
    background: rgba(251, 191, 36, .22);
    border-color: rgba(251, 191, 36, .42);
    color: #fef3c7;
}
.project-workspace .project-head.status-cancelled .project-status {
    background: rgba(248, 113, 113, .22);
    border-color: rgba(248, 113, 113, .42);
    color: #fee2e2;
}

/* 3 mini destaques ao vivo no rodapé do Hero */
.project-workspace .pw-hero-stats {
    display: grid;
    grid-template-columns: repeat(3, minmax(0, 1fr));
    gap: 10px;
}
.project-workspace .pw-hero-stat {
    display: grid;
    gap: 3px;
    min-width: 0;
    padding: 11px 14px;
    border-radius: 14px;
    border: 1px solid rgba(255, 255, 255, .14);
    background: rgba(255, 255, 255, .09);
}
.project-workspace .pw-hero-stat span {
    display: inline-flex;
    align-items: center;
    gap: 5px;
    color: var(--pw-hero-muted);
    font-size: 11.5px;
    font-weight: 640;
}
.project-workspace .pw-hero-stat span i { font-size: 13px; color: var(--pw-accent); }
.project-workspace .pw-hero-stat strong {
    color: var(--pw-hero-ink);
    font-size: clamp(15px, 2vw, 19px);
    font-weight: 820;
    line-height: 1.2;
    overflow-wrap: anywhere;
}

/* ==================== Abas Campo Renovadas ==================== */
.project-workspace .tabs-wrap {
    position: sticky;
    z-index: 34;
    top: var(--pw-sticky-offset, 0px);
    min-width: 0;
}
.project-workspace .tabs {
    display: flex;
    align-items: center;
    gap: 6px;
    min-width: 0;
    padding: 6px;
    overflow-x: auto;
    overscroll-behavior-x: contain;
    scrollbar-width: none;
    border: 1px solid var(--border);
    border-radius: 16px;
    background: var(--surface);
    box-shadow: var(--pw-shadow);
}
.project-workspace .tabs::-webkit-scrollbar { display: none; }
.project-workspace .tab {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    gap: 7px;
    flex: 0 0 auto;
    min-height: 42px;
    min-width: max-content;
    padding: 8px 13px;
    border: 1px solid transparent;
    border-radius: 11px;
    background: transparent;
    color: var(--text2);
    font: inherit;
    font-size: 13px;
    font-weight: 700;
    cursor: pointer;
    white-space: nowrap;
    transition: background .16s var(--pw-motion), color .16s var(--pw-motion), border-color .16s var(--pw-motion), transform .16s var(--pw-motion);
}
.project-workspace .tab i { font-size: 16px; color: var(--muted); transition: color .16s ease; }
.project-workspace .tab:hover { background: var(--soft); color: var(--text); }
.project-workspace .tab.active {
    background: var(--pw-brand-grad);
    color: var(--pw-on-brand);
    border-color: transparent;
    box-shadow: var(--ui-shadow-primary, none);
    font-weight: 800;
}
.project-workspace .tab.active i { color: var(--pw-on-brand); }
.project-workspace .tab-count {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    min-width: 20px;
    height: 20px;
    padding: 0 6px;
    border-radius: 999px;
    background: var(--soft);
    color: var(--text2);
    font-size: 11px;
    font-weight: 800;
    line-height: 1;
}
.project-workspace .tab.active .tab-count {
    background: rgba(255, 255, 255, .22);
    color: var(--pw-on-brand);
}
.project-workspace #aw-content { min-width: 0; scroll-margin-top: 78px; }
.project-workspace #aw-content[aria-busy="true"] { cursor: progress; }

@media (min-width: 1024px) {
    .project-workspace .tabs {
        justify-content: space-between;
        overflow-x: visible;
        flex-wrap: wrap;
    }
    .project-workspace .tab { flex: 1 1 auto; }
}

/* ==================== Shells de Seção ==================== */
.project-workspace .section-shell {
    min-width: 0;
    border: 1px solid var(--border);
    border-radius: var(--pw-radius-card);
    background: var(--surface);
    box-shadow: var(--pw-shadow);
    overflow: hidden;
}
.project-workspace .section-head {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 12px;
    min-height: 68px;
    padding: clamp(12px, 2vw, 18px) clamp(14px, 2.2vw, 22px);
    border-bottom: 1px solid var(--border);
    background: var(--surface);
}
.project-workspace .section-title { display: flex; align-items: center; gap: 11px; min-width: 0; }
.project-workspace .section-title-icon {
    display: grid;
    place-items: center;
    flex: 0 0 auto;
    width: 40px;
    height: 40px;
    border-radius: 12px;
    background: var(--section-soft, var(--pw-brand-soft));
    color: var(--section-tone, var(--pw-brand));
}
.project-workspace .section-title-icon i { font-size: 20px; }
.project-workspace .section-copy { min-width: 0; }
.project-workspace .section-copy h2 { margin: 0; color: var(--text); font-size: 16px; font-weight: 800; letter-spacing: -.015em; line-height: 1.25; }
.project-workspace .section-copy p { margin: 2px 0 0; color: var(--muted); font-size: 12.5px; line-height: 1.4; }
.project-workspace .section-actions { display: flex; align-items: center; gap: 8px; flex: 0 0 auto; }
.project-workspace .section-count {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    min-height: 28px;
    padding: 4px 10px;
    border-radius: 999px;
    background: var(--soft);
    border: 1px solid var(--border);
    color: var(--text2);
    font-size: 12px;
    font-weight: 740;
    white-space: nowrap;
}
.project-workspace .section-body {
    display: grid;
    gap: 16px;
    min-width: 0;
    padding: clamp(14px, 2.2vw, 22px);
}
.project-workspace .pw-subcard {
    min-width: 0;
    padding: clamp(14px, 2vw, 20px);
    border: 1px solid var(--border);
    border-radius: 16px;
    background: var(--surface);
}
.project-workspace .pw-subcard--soft { background: var(--soft); }
.project-workspace .pw-subcard-head {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 10px;
    flex-wrap: wrap;
    margin-bottom: 14px;
}
.project-workspace .pw-subcard-title { display: flex; align-items: center; gap: 9px; min-width: 0; }
.project-workspace .pw-subcard-icon {
    display: grid;
    place-items: center;
    width: 34px;
    height: 34px;
    flex: 0 0 auto;
    border-radius: 10px;
    background: var(--card-soft, var(--pw-brand-soft));
    color: var(--card-tone, var(--pw-brand));
    font-size: 17px;
}
.project-workspace .pw-subcard-title h3 { margin: 0; color: var(--text); font-size: 15px; font-weight: 790; line-height: 1.25; }
.project-workspace .pw-subcard-title p { margin: 2px 0 0; color: var(--muted); font-size: 12px; line-height: 1.35; }

/* ==================== Botões e Controles ==================== */
.project-workspace :is(.btn, .pager-btn, .info-btn, .sim-fill, .sim-remove, .note-btn) {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    gap: 7px;
    min-height: 40px;
    padding: 8px 13px;
    border: 1px solid var(--border);
    border-radius: var(--pw-radius-ctrl);
    background: var(--surface);
    color: var(--text);
    font: inherit;
    font-size: 13px;
    font-weight: 720;
    line-height: 1.25;
    text-decoration: none;
    cursor: pointer;
    transition: border-color .15s ease, background .15s ease, color .15s ease, filter .15s ease;
}
.project-workspace :is(.btn, .pager-btn, .info-btn, .sim-fill, .sim-remove, .note-btn):hover:not(:disabled) {
    border-color: var(--border-strong);
    background: var(--soft);
}
.project-workspace :is(.btn, .pager-btn, .sim-fill, .sim-remove):disabled { opacity: .48; cursor: not-allowed; }
.project-workspace .btn.primary {
    background: var(--pw-brand-grad);
    color: var(--pw-on-brand);
    border-color: transparent;
    box-shadow: var(--ui-shadow-primary, none);
}
.project-workspace .btn.primary:hover:not(:disabled) {
    background: var(--pw-brand-grad);
    color: var(--pw-on-brand);
    filter: brightness(1.06);
}
.project-workspace .info-btn { width: 38px; min-width: 38px; height: 38px; padding: 0; border-radius: 999px; color: var(--text2); }

.project-workspace .filterbar {
    display: grid;
    grid-template-columns: minmax(0, 1fr) minmax(170px, 220px);
    align-items: center;
    gap: 10px;
}
.project-workspace .filterbar.single { grid-template-columns: minmax(0, 1fr); }
.project-workspace .searchbox { position: relative; min-width: 0; }
.project-workspace .searchbox i {
    position: absolute;
    left: 13px;
    top: 50%;
    transform: translateY(-50%);
    font-size: 18px;
    color: var(--muted);
    pointer-events: none;
}
.project-workspace :is(.filter-input, .filter-select, .sim-control) {
    display: block;
    width: 100%;
    min-width: 0;
    min-height: 44px;
    padding: 10px 13px;
    border: 1px solid var(--border-strong);
    border-radius: var(--pw-radius-ctrl);
    background: var(--surface);
    color: var(--text);
    font: inherit;
    font-size: 14px;
    line-height: 1.35;
    outline: none;
    transition: border-color .15s ease, box-shadow .15s ease;
}
.project-workspace .filter-input { padding-left: 42px; }
.project-workspace :is(.filter-input, .filter-select, .sim-control):focus {
    border-color: var(--pw-brand);
    box-shadow: 0 0 0 3px color-mix(in srgb, var(--pw-accent) 32%, transparent);
}
.project-workspace :is(.filter-input, .filter-select, .sim-control)::placeholder { color: var(--muted); opacity: 1; }
.project-workspace :is(.filter-select, .sim-control) { color-scheme: light; }

.project-workspace .pw-chip-row { display: flex; flex-wrap: wrap; gap: 7px; }
.project-workspace .pw-chip-btn {
    display: inline-flex;
    align-items: center;
    gap: 6px;
    min-height: 36px;
    padding: 0 12px;
    border: 1px solid var(--border);
    border-radius: 999px;
    background: var(--soft);
    color: var(--text2);
    font: inherit;
    font-size: 12.5px;
    font-weight: 720;
    cursor: pointer;
    transition: background .14s ease, color .14s ease, border-color .14s ease;
}
.project-workspace .pw-chip-btn:hover { border-color: var(--border-strong); color: var(--text); }
.project-workspace .pw-chip-btn.is-active {
    background: var(--pw-brand-grad);
    border-color: transparent;
    color: var(--pw-on-brand);
}

/* ==================== Resumo: KPIs + Progresso + Gráficos ==================== */
.project-workspace .quota-alert {
    display: flex;
    align-items: flex-start;
    gap: 11px;
    padding: 13px 15px;
    border: 1px solid var(--amber-border);
    border-radius: 14px;
    background: var(--amber-soft);
    color: var(--amber);
    font-size: 13px;
    line-height: 1.45;
}
.project-workspace .quota-alert.danger { border-color: var(--red-border); background: var(--red-soft); color: var(--red); }
.project-workspace .quota-alert i { font-size: 20px; flex: 0 0 auto; margin-top: 1px; }
.project-workspace .quota-alert strong { display: block; font-weight: 800; }
.project-workspace .quota-alert span { color: var(--text2); }

.project-workspace .pw-kpi-grid {
    display: grid;
    grid-template-columns: repeat(4, minmax(0, 1fr));
    gap: 10px;
}
.project-workspace .pw-kpi-card {
    display: grid;
    align-content: start;
    gap: 8px;
    min-width: 0;
    padding: 14px;
    border: 1px solid var(--border);
    border-radius: 16px;
    background: var(--soft);
    transition: border-color .16s ease, transform .16s ease;
}
.project-workspace .pw-kpi-card:hover { border-color: var(--border-strong); }
.project-workspace .pw-kpi-top { display: flex; align-items: center; justify-content: space-between; gap: 8px; }
.project-workspace .pw-kpi-icon {
    display: grid;
    place-items: center;
    width: 36px;
    height: 36px;
    border-radius: 11px;
    background: var(--kpi-soft, var(--pw-brand-soft));
    color: var(--kpi-tone, var(--pw-brand));
    font-size: 18px;
}
.project-workspace .pw-kpi-label { color: var(--text2); font-size: 12px; font-weight: 700; line-height: 1.3; }
.project-workspace .pw-kpi-value { color: var(--text); font-size: clamp(18px, 2.2vw, 22px); font-weight: 830; line-height: 1.15; letter-spacing: -.02em; overflow-wrap: anywhere; }
.project-workspace .pw-kpi-hint { color: var(--muted); font-size: 11.5px; line-height: 1.35; }
.project-workspace .pw-kpi-pill {
    display: inline-flex;
    align-items: center;
    gap: 4px;
    width: max-content;
    max-width: 100%;
    padding: 3px 8px;
    border-radius: 999px;
    font-size: 11px;
    font-weight: 760;
    background: var(--green-soft);
    color: var(--green-strong);
    border: 1px solid var(--green-border);
}
.project-workspace .pw-kpi-pill.is-pending {
    background: var(--amber-soft);
    color: var(--amber);
    border-color: var(--amber-border);
}

.project-workspace .pw-visual-grid {
    display: grid;
    grid-template-columns: minmax(0, .92fr) minmax(0, 1.08fr);
    gap: 14px;
}

/* SVG Donut da cota */
.project-workspace .pw-donut-box {
    display: grid;
    grid-template-columns: 148px minmax(0, 1fr);
    align-items: center;
    gap: 16px;
}
.project-workspace .pw-donut-svg-wrap { position: relative; width: 148px; height: 148px; display: grid; place-items: center; margin: 0 auto; }
.project-workspace .pw-donut-svg { width: 148px; height: 148px; transform: rotate(-90deg); }
.project-workspace .pw-donut-track { fill: none; stroke: var(--soft); stroke-width: 14; }
.project-workspace .pw-donut-arc { fill: none; stroke-width: 14; stroke-linecap: round; transition: stroke-dashoffset .6s var(--pw-motion); }
.project-workspace .pw-donut-center {
    position: absolute;
    inset: 0;
    display: grid;
    place-content: center;
    text-align: center;
    pointer-events: none;
}
.project-workspace .pw-donut-center strong { color: var(--text); font-size: 21px; font-weight: 850; line-height: 1.05; font-variant-numeric: tabular-nums; }
.project-workspace .pw-donut-center span { color: var(--muted); font-size: 11px; font-weight: 680; margin-top: 3px; }
.project-workspace .pw-donut-legend { display: grid; gap: 10px; min-width: 0; }
.project-workspace .pw-legend-row {
    display: grid;
    grid-template-columns: 10px minmax(0, 1fr) auto;
    align-items: center;
    gap: 8px;
    padding: 8px 10px;
    border-radius: 10px;
    background: var(--soft);
    font-size: 12.5px;
}
.project-workspace .pw-legend-dot { width: 10px; height: 10px; border-radius: 3px; }
.project-workspace .pw-legend-row span { color: var(--text2); font-weight: 640; }
.project-workspace .pw-legend-row strong { color: var(--text); font-weight: 800; font-variant-numeric: tabular-nums; white-space: nowrap; }

/* Fluxo financeiro visual */
.project-workspace .pw-flow-list { display: grid; gap: 11px; }
.project-workspace .pw-flow-row { display: grid; gap: 5px; }
.project-workspace .pw-flow-meta { display: flex; align-items: baseline; justify-content: space-between; gap: 10px; font-size: 12.5px; }
.project-workspace .pw-flow-meta span { color: var(--text2); font-weight: 680; }
.project-workspace .pw-flow-value { color: var(--text); font-size: 13px; font-weight: 800; white-space: nowrap; }
.project-workspace .pw-flow-track { height: 10px; border-radius: 999px; background: var(--soft); overflow: hidden; }
.project-workspace .pw-flow-fill { display: block; height: 100%; border-radius: 999px; background: var(--bar-tone, var(--pw-brand)); transition: width .45s var(--pw-motion); }
.project-workspace .pw-received-strip {
    display: grid;
    gap: 6px;
    margin-top: 12px;
    padding-top: 12px;
    border-top: 1px solid var(--border);
}
.project-workspace .pw-received-strip-meta { display: flex; justify-content: space-between; align-items: center; gap: 8px; font-size: 12px; color: var(--text2); }
.project-workspace .pw-received-strip-meta strong { color: var(--green-strong); font-weight: 800; }

/* Painel interativo de gráficos */
.project-workspace .pw-chart-tabs {
    display: flex;
    flex-wrap: wrap;
    gap: 6px;
    padding-bottom: 12px;
    border-bottom: 1px solid var(--border);
    margin-bottom: 14px;
}
.project-workspace .pw-chart-tab {
    display: inline-flex;
    align-items: center;
    gap: 6px;
    min-height: 38px;
    padding: 0 13px;
    border: 1px solid var(--border);
    border-radius: 10px;
    background: var(--soft);
    color: var(--text2);
    font: inherit;
    font-size: 12.5px;
    font-weight: 720;
    cursor: pointer;
    transition: background .14s ease, border-color .14s ease, color .14s ease;
}
.project-workspace .pw-chart-tab.is-active {
    background: var(--pw-brand-soft);
    border-color: var(--pw-brand);
    color: var(--pw-brand);
}
.project-workspace .pw-chart-stage { min-height: 200px; display: grid; gap: 12px; }
.project-workspace .pw-chart-legend { display: flex; flex-wrap: wrap; gap: 14px; font-size: 12px; font-weight: 660; color: var(--text2); }
.project-workspace .pw-chart-legend span { display: inline-flex; align-items: center; gap: 6px; }
.project-workspace .pw-chart-legend i { width: 10px; height: 10px; border-radius: 3px; display: inline-block; }
.project-workspace .pw-svg-scroll { overflow-x: auto; padding-bottom: 4px; }
.project-workspace .pw-bar-svg { width: 100%; height: auto; display: block; }
.project-workspace .pw-chart-axis { font-size: 11px; fill: var(--muted); }
.project-workspace .pw-chart-label { font-size: 11.5px; font-weight: 720; fill: var(--text2); }
.project-workspace .pw-svg-point { cursor: pointer; }
.project-workspace .pw-svg-point:hover rect { opacity: .82; }
.project-workspace .pw-svg-point:hover circle { r: 6; }

/* Barras horizontais interativas (Produtos e Destinos) */
.project-workspace .pw-hbar-list { display: grid; gap: 9px; }
.project-workspace .pw-hbar-item {
    display: grid;
    gap: 7px;
    width: 100%;
    padding: 11px 13px;
    border: 1px solid var(--border);
    border-radius: 13px;
    background: var(--soft);
    color: var(--text);
    text-align: left;
    font: inherit;
    cursor: pointer;
    transition: border-color .15s ease, background .15s ease;
}
.project-workspace .pw-hbar-item:hover,
.project-workspace .pw-hbar-item.is-selected {
    border-color: var(--pw-brand);
    background: var(--surface);
}
.project-workspace .pw-hbar-head {
    display: grid;
    grid-template-columns: auto minmax(0, 1fr) auto;
    align-items: center;
    gap: 10px;
}
.project-workspace .pw-hbar-thumb {
    display: grid;
    place-items: center;
    width: 34px;
    height: 34px;
    border-radius: 10px;
    background: var(--surface);
    border: 1px solid var(--border);
    color: var(--bar-color, var(--pw-brand));
    overflow: hidden;
}
.project-workspace .pw-hbar-copy { min-width: 0; }
.project-workspace .pw-hbar-copy strong { display: block; color: var(--text); font-size: 13.5px; font-weight: 770; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
.project-workspace .pw-hbar-copy span { display: block; color: var(--muted); font-size: 11.5px; margin-top: 2px; }
.project-workspace .pw-hbar-right { text-align: right; }
.project-workspace .pw-bar-val { display: block; color: var(--text); font-size: 13.5px; font-weight: 820; white-space: nowrap; }
.project-workspace .pw-hbar-right small { color: var(--muted); font-size: 11px; font-weight: 700; }
.project-workspace .pw-hbar-track { height: 9px; border-radius: 999px; background: var(--surface); border: 1px solid var(--border); overflow: hidden; }
.project-workspace .pw-hbar-fill { display: block; height: 100%; border-radius: 999px; background: var(--bar-color, var(--green)); transition: width .4s var(--pw-motion); }

.project-workspace .pw-chart-detail {
    padding: 11px 14px;
    border: 1px solid var(--green-border);
    border-radius: 12px;
    background: var(--green-soft);
    color: var(--text);
    font-size: 13px;
    line-height: 1.45;
}

/* Detalhamento passo a passo */
.project-workspace .metric-table {
    display: grid;
    border: 1px solid var(--border);
    border-radius: 14px;
    overflow: hidden;
    background: var(--surface);
}
.project-workspace .metric-row {
    display: grid;
    grid-template-columns: 38px minmax(0, 1fr) auto;
    align-items: center;
    gap: 11px;
    min-width: 0;
    min-height: 60px;
    padding: 11px 14px;
    background: var(--surface);
}
.project-workspace .metric-row + .metric-row { border-top: 1px solid var(--border); }
.project-workspace .metric-icon {
    display: grid;
    place-items: center;
    width: 36px;
    height: 36px;
    border-radius: 11px;
    background: var(--metric-soft, var(--soft));
    color: var(--metric-tone, var(--text2));
    font-size: 17px;
}
.project-workspace .metric-copy { min-width: 0; }
.project-workspace .metric-copy span, .project-workspace .metric-copy strong { display: block; }
.project-workspace .metric-copy span { font-size: 13px; font-weight: 760; color: var(--text); }
.project-workspace .metric-copy strong { margin-top: 2px; font-size: 12px; font-weight: 500; color: var(--muted); line-height: 1.35; }
.project-workspace .metric-value { color: var(--text); font-size: 14.5px; font-weight: 820; text-align: right; white-space: nowrap; }
.project-workspace .fee-breakdown { grid-column: 2 / -1; display: flex; gap: 6px; flex-wrap: wrap; }
.project-workspace .fee-chip {
    display: inline-flex;
    align-items: center;
    gap: 5px;
    padding: 4px 9px;
    border: 1px solid var(--border);
    background: var(--soft);
    border-radius: 999px;
    color: var(--text2);
    font-size: 11.5px;
}
.project-workspace .fee-chip strong { color: var(--text); font-variant-numeric: tabular-nums; }

/* Atalhos rápidos do Resumo */
.project-workspace .pw-quick-links {
    display: grid;
    grid-template-columns: repeat(4, minmax(0, 1fr));
    gap: 9px;
}
.project-workspace .pw-quick-link {
    display: flex;
    align-items: center;
    gap: 10px;
    padding: 12px 13px;
    border: 1px solid var(--border);
    border-radius: 14px;
    background: var(--soft);
    color: var(--text);
    text-align: left;
    font: inherit;
    cursor: pointer;
    transition: border-color .15s ease, background .15s ease, transform .15s ease;
}
.project-workspace .pw-quick-link:hover { border-color: var(--pw-brand); background: var(--surface); transform: translateY(-1px); }
.project-workspace .pw-quick-link i { font-size: 20px; color: var(--ql-tone, var(--pw-brand)); flex: 0 0 auto; }
.project-workspace .pw-quick-link strong { display: block; font-size: 13px; font-weight: 770; }
.project-workspace .pw-quick-link span { display: block; font-size: 11.5px; color: var(--muted); }

/* ==================== KPIs Compactos (Limites, Páginas) ==================== */
.project-workspace .kpis { display: grid; grid-template-columns: repeat(4, minmax(0, 1fr)); gap: 9px; }
.project-workspace .kpi {
    display: flex;
    flex-direction: column;
    gap: 5px;
    min-width: 0;
    padding: 13px;
    border: 1px solid var(--border);
    border-radius: 14px;
    background: var(--soft);
}
.project-workspace .kpi span { color: var(--muted); font-size: 12px; font-weight: 660; line-height: 1.3; }
.project-workspace .kpi strong { color: var(--text); font-size: 16px; font-weight: 820; line-height: 1.25; overflow-wrap: anywhere; }
.project-workspace .kpi.green strong { color: var(--green-strong); }
.project-workspace .kpi.amber strong { color: var(--amber); }
.project-workspace .kpi.purple strong { color: var(--purple); }

/* ==================== Tabelas e Linhas ==================== */
.project-workspace .data-table {
    width: 100%;
    min-width: 0;
    overflow-x: auto;
    border: 1px solid var(--border);
    border-radius: 14px;
    background: var(--surface);
}
.project-workspace .table-head, .project-workspace .table-row {
    display: grid;
    align-items: center;
    gap: 12px;
    min-width: 760px;
    padding: 0 14px;
}
.project-workspace .table-head {
    min-height: 44px;
    border-bottom: 1px solid var(--border);
    background: var(--soft);
    color: var(--text2);
    font-size: 11px;
    font-weight: 780;
    letter-spacing: .04em;
    text-transform: uppercase;
}
.project-workspace .table-head > span:not(:first-child) { text-align: right; }
.project-workspace .table-head > span:nth-child(2) { text-align: left; }
.project-workspace .table-row {
    min-height: 66px;
    padding-block: 11px;
    border-bottom: 1px solid var(--border);
    background: var(--surface);
    transition: background .12s ease;
}
.project-workspace .table-row:last-child { border-bottom: 0; }
.project-workspace .table-row:hover { background: var(--soft); }
.project-workspace .table-cell { min-width: 0; color: var(--text2); font-size: 13px; line-height: 1.4; }
.project-workspace .table-cell strong { color: var(--text); font-size: 13.5px; font-weight: 760; }
.project-workspace .table-cell.value { font-size: 13px; text-align: right; font-weight: 780; white-space: nowrap; }
.project-workspace .limits-table :is(.table-head, .table-row) { grid-template-columns: minmax(185px, 1.4fr) 96px 100px 105px 105px minmax(135px, .9fr); }
.project-workspace .receipts-table :is(.table-head, .table-row) { grid-template-columns: 98px minmax(160px, 1fr) 118px 105px 100px 105px 128px; }
.project-workspace .payments-table :is(.table-head, .table-row) { grid-template-columns: 108px minmax(180px, 1fr) minmax(145px, .7fr) 130px; }
.project-workspace .product-cell { display: flex; align-items: center; gap: 10px; min-width: 0; }
.project-workspace .product-icon {
    display: grid;
    place-items: center;
    flex: 0 0 auto;
    width: 38px;
    height: 38px;
    border-radius: 11px;
    background: var(--row-soft, var(--pw-brand-soft));
    color: var(--row-tone, var(--pw-brand));
    overflow: hidden;
    font-size: 18px;
}
.project-workspace .product-copy { min-width: 0; }
.project-workspace .product-copy strong, .project-workspace .product-copy span { display: block; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
.project-workspace .product-copy span { margin-top: 2px; color: var(--muted); font-size: 11.5px; }
.project-workspace .progress-cell { min-width: 0; }
.project-workspace .tiny-progress, .project-workspace .sim-progress { height: 8px; overflow: hidden; border-radius: 99px; background: var(--soft); }
.project-workspace .tiny-progress span, .project-workspace .sim-progress span { display: block; height: 100%; max-width: 100%; border-radius: inherit; background: var(--row-tone, var(--green)); transition: width .3s var(--pw-motion); }
.project-workspace .progress-caption { display: flex; justify-content: space-between; gap: 7px; margin-top: 5px; color: var(--text2); font-size: 11.5px; font-weight: 700; }
.project-workspace .row-warning { --row-tone: var(--amber); --row-soft: var(--amber-soft); }
.project-workspace .row-danger { --row-tone: var(--red); --row-soft: var(--red-soft); }
.project-workspace .row-warning .progress-caption, .project-workspace .row-danger .progress-caption { color: var(--row-tone); }
.project-workspace .receipt-superseded-note {
    grid-column: 1 / -1;
    display: flex;
    align-items: center;
    gap: 7px;
    margin-top: 4px;
    padding: 7px 10px;
    border-radius: 9px;
    background: var(--soft);
    color: var(--text2);
    font-size: 12px;
}

/* Badges semânticos */
.project-workspace .status-badge {
    --badge-tone: var(--slate);
    --badge-bg: var(--slate-soft);
    --badge-border: var(--slate-border);
    display: inline-flex;
    gap: 5px;
    align-items: center;
    width: max-content;
    max-width: 100%;
    min-height: 26px;
    padding: 4px 10px;
    border: 1px solid var(--badge-border);
    border-radius: 999px;
    background: var(--badge-bg);
    color: var(--badge-tone);
    font-size: 11.5px;
    font-weight: 780;
    line-height: 1.2;
    white-space: nowrap;
}
.project-workspace .status-badge i { font-size: 13px; }
.project-workspace .status-badge:is(.pending, .draft, .open, .partially_paid, .status-warning) { --badge-tone: var(--amber); --badge-bg: var(--amber-soft); --badge-border: var(--amber-border); }
.project-workspace .status-badge:is(.approved, .paid, .completed, .validated, .distributed, .status-success) { --badge-tone: var(--green-strong); --badge-bg: var(--green-soft); --badge-border: var(--green-border); }
.project-workspace .status-badge:is(.rejected, .correction_requested, .status-danger) { --badge-tone: var(--red); --badge-bg: var(--red-soft); --badge-border: var(--red-border); }
.project-workspace .status-badge:is(.active, .in_progress, .scheduled, .status-info) { --badge-tone: var(--blue); --badge-bg: var(--blue-soft); --badge-border: var(--blue-border); }
.project-workspace .status-badge:is(.submitted, .under_review, .awaiting_review, .status-review) { --badge-tone: var(--purple); --badge-bg: var(--purple-soft); --badge-border: var(--purple-border); }
.project-workspace .status-badge:is(.cancelled, .canceled, .obsolete, .status-neutral) { --badge-tone: var(--slate); --badge-bg: var(--slate-soft); --badge-border: var(--slate-border); }
.project-workspace .note-btn { min-height: 36px; padding: 6px 11px; font-size: 12px; }

/* ==================== Registros de Entrega e Destino ==================== */
.project-workspace .pw-page-strip {
    display: flex;
    flex-wrap: wrap;
    gap: 8px;
}
.project-workspace .pw-strip-chip {
    display: inline-flex;
    align-items: center;
    gap: 6px;
    padding: 7px 12px;
    border: 1px solid var(--border);
    border-radius: 999px;
    background: var(--soft);
    color: var(--text2);
    font-size: 12.5px;
    font-weight: 660;
}
.project-workspace .pw-strip-chip strong { color: var(--text); font-weight: 800; font-variant-numeric: tabular-nums; }

.project-workspace .record-grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(min(100%, 340px), 1fr)); gap: 12px; }
.project-workspace .record-card {
    --record-tone: var(--border-strong);
    position: relative;
    min-width: 0;
    overflow: hidden;
    border: 1px solid var(--border);
    border-radius: 15px;
    background: var(--surface);
    transition: border-color .16s ease, box-shadow .16s ease;
}
.project-workspace .record-card::before { content: ""; position: absolute; inset: 0 auto 0 0; width: 4px; background: var(--record-tone); pointer-events: none; }
.project-workspace .record-card:hover { box-shadow: var(--pw-shadow); border-color: var(--border-strong); }
.project-workspace .record-card:is(.warning, .status-warning) { --record-tone: var(--amber); }
.project-workspace .record-card:is(.danger, .status-danger) { --record-tone: var(--red); }
.project-workspace .record-card:is(.success, .status-success) { --record-tone: var(--green); }
.project-workspace .record-card:is(.distribution, .status-info) { --record-tone: var(--blue); }
.project-workspace .record-card:is(.neutral, .status-neutral) { --record-tone: var(--slate); }
.project-workspace .record-head {
    display: grid;
    grid-template-columns: 38px minmax(0, 1fr) auto;
    align-items: center;
    gap: 10px;
    min-width: 0;
    padding: 13px 14px 13px 17px;
    border-bottom: 1px solid var(--border);
}
.project-workspace .record-icon {
    display: grid;
    place-items: center;
    width: 38px;
    height: 38px;
    border-radius: 11px;
    background: var(--soft);
    color: var(--record-tone);
    font-size: 18px;
    overflow: hidden;
}
.project-workspace .record-title { min-width: 0; }
.project-workspace .record-title strong, .project-workspace .record-title span { display: block; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
.project-workspace .record-title strong { font-size: 14px; font-weight: 800; color: var(--text); }
.project-workspace .record-title span { margin-top: 2px; font-size: 12px; color: var(--muted); }
.project-workspace .record-date {
    padding: 4px 8px;
    border-radius: 8px;
    background: var(--soft);
    font-size: 11.5px;
    font-weight: 760;
    color: var(--text2);
    white-space: nowrap;
}
.project-workspace .record-body { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 1px; background: var(--border); }
.project-workspace .record-stat { display: grid; align-content: start; gap: 5px; min-width: 0; padding: 12px 14px; background: var(--surface); }
.project-workspace .record-stat span:not(.status-badge) { color: var(--muted); font-size: 11.5px; font-weight: 680; line-height: 1.25; }
.project-workspace .record-stat strong { color: var(--text); font-size: 14px; font-weight: 790; line-height: 1.25; overflow-wrap: anywhere; }
.project-workspace .record-stat.emphasis strong { font-size: 15.5px; color: var(--green-strong); }
.project-workspace .record-progress { padding: 10px 14px 10px 17px; border-top: 1px solid var(--border); background: var(--surface); }
.project-workspace .record-progress-meta { display: flex; justify-content: space-between; font-size: 11.5px; color: var(--text2); margin-bottom: 5px; font-weight: 680; }
.project-workspace .record-foot { display: flex; align-items: center; gap: 7px; flex-wrap: wrap; padding: 10px 13px 10px 17px; background: var(--soft); border-top: 1px solid var(--border); }
.project-workspace .record-foot:empty { display: none; }

/* ==================== Preços por Destino ==================== */
.project-workspace .price-list { display: grid; gap: 11px; }
.project-workspace .price-card { min-width: 0; overflow: hidden; border: 1px solid var(--border); border-radius: 15px; background: var(--surface); }
.project-workspace .price-head {
    display: grid;
    grid-template-columns: minmax(0, 1fr) auto;
    align-items: center;
    gap: 12px;
    padding: 13px 15px;
    border-bottom: 1px solid var(--border);
    background: var(--soft);
}
.project-workspace .price-product { display: flex; align-items: center; gap: 11px; min-width: 0; }
.project-workspace .price-product-thumb {
    display: grid;
    place-items: center;
    width: 38px;
    height: 38px;
    flex: 0 0 auto;
    border-radius: 11px;
    background: var(--surface);
    border: 1px solid var(--border);
    overflow: hidden;
}
.project-workspace .price-product-copy { min-width: 0; }
.project-workspace .price-product-copy strong { display: block; color: var(--text); font-size: 14.5px; font-weight: 800; }
.project-workspace .price-product-copy span { display: block; margin-top: 2px; color: var(--muted); font-size: 12px; }
.project-workspace .price-range {
    padding: 5px 11px;
    border-radius: 999px;
    border: 1px solid var(--green-border);
    background: var(--green-soft);
    color: var(--green-strong);
    font-size: 13.5px;
    font-weight: 820;
    white-space: nowrap;
}
.project-workspace .price-destination { display: grid; gap: 6px; padding: 11px 15px; font-size: 13px; color: var(--text2); }
.project-workspace .price-destination + .price-destination { border-top: 1px solid var(--border); }
.project-workspace .price-dest-top { display: grid; grid-template-columns: minmax(0, 1fr) auto; align-items: center; gap: 11px; }
.project-workspace .price-dest-top strong { font-size: 14px; color: var(--text); white-space: nowrap; font-variant-numeric: tabular-nums; }
.project-workspace .price-dest-top small { color: var(--muted); font-size: 11.5px; }
.project-workspace .price-best-badge {
    display: inline-flex;
    align-items: center;
    gap: 3px;
    margin-left: 6px;
    padding: 2px 7px;
    border-radius: 999px;
    background: var(--green-soft);
    color: var(--green-strong);
    font-size: 10.5px;
    font-weight: 780;
}
.project-workspace .price-bar-track { height: 6px; border-radius: 999px; background: var(--soft); overflow: hidden; }
.project-workspace .price-bar-fill { display: block; height: 100%; border-radius: 999px; background: var(--cyan); }
.project-workspace .price-destination.is-best .price-bar-fill { background: var(--green); }

/* ==================== Simulador ==================== */
.project-workspace .sim-summary {
    position: sticky;
    top: var(--pw-sim-sticky-top, 64px);
    z-index: 7;
    display: grid;
    grid-template-columns: repeat(3, minmax(0, 1fr));
    gap: 9px;
    padding: 12px;
    border: 1px solid var(--border-strong);
    border-radius: 14px;
    background: var(--surface);
    box-shadow: var(--pw-shadow);
}
.project-workspace .sim-summary.is-over { border-color: var(--red-border); }
.project-workspace .sim-kpi { min-width: 0; padding: 11px; border-radius: 10px; background: var(--soft); }
.project-workspace .sim-kpi span, .project-workspace .sim-kpi strong { display: block; }
.project-workspace .sim-kpi span { font-size: 12px; color: var(--muted); font-weight: 660; }
.project-workspace .sim-kpi strong { margin-top: 4px; font-size: 16px; font-weight: 820; color: var(--text); overflow-wrap: anywhere; }
.project-workspace .sim-kpi.emphasis strong { color: var(--green-strong); }
.project-workspace .sim-summary.is-over .sim-kpi.emphasis strong { color: var(--red); }
.project-workspace .sim-progress { grid-column: 1 / -1; height: 7px; }
.project-workspace .sim-progress span { background: var(--green); }
.project-workspace .sim-summary.is-over .sim-progress span { background: var(--red); }
.project-workspace .sim-actions { display: flex; gap: 8px; align-items: center; flex-wrap: wrap; }
.project-workspace .sim-hint { margin-right: auto; color: var(--muted); font-size: 12.5px; font-weight: 600; }
.project-workspace .sim-picker { padding: 13px; border: 1px solid var(--border); border-radius: 14px; background: var(--soft); }
.project-workspace .sim-picker[hidden] { display: none; }
.project-workspace .sim-picker-list { display: grid; grid-template-columns: repeat(auto-fill, minmax(min(100%, 205px), 1fr)); gap: 8px; margin-top: 10px; }
.project-workspace .sim-picker-group + .sim-picker-group { margin-top: 16px; padding-top: 14px; border-top: 1px solid var(--border); }
.project-workspace .sim-picker-group-head strong, .project-workspace .sim-picker-group-head span { display: block; }
.project-workspace .sim-picker-group-head strong { color: var(--text); font-size: 13px; }
.project-workspace .sim-picker-group-head span { margin-top: 3px; color: var(--muted); font-size: 12px; }
.project-workspace .sim-picker-item {
    display: flex;
    align-items: center;
    gap: 9px;
    min-height: 56px;
    min-width: 0;
    padding: 10px 12px;
    border: 1px solid var(--border);
    border-radius: 11px;
    background: var(--surface);
    color: var(--text);
    text-align: left;
    cursor: pointer;
    font: inherit;
}
.project-workspace .sim-picker-item:hover:not(:disabled) { border-color: var(--pw-brand); }
.project-workspace .sim-picker-item:disabled { opacity: .44; cursor: not-allowed; }
.project-workspace .sim-picker-item strong, .project-workspace .sim-picker-item small { display: block; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
.project-workspace .sim-picker-item strong { font-size: 13px; font-weight: 770; }
.project-workspace .sim-picker-item small { margin-top: 3px; color: var(--muted); font-size: 11.5px; }
.project-workspace .sim-list { display: grid; gap: 10px; }
.project-workspace .sim-row {
    display: grid;
    grid-template-columns: minmax(175px, 1.05fr) minmax(180px, .95fr) minmax(150px, .7fr) auto;
    align-items: end;
    gap: 11px;
    min-width: 0;
    padding: 14px;
    border: 1px solid var(--border);
    border-radius: 14px;
    background: var(--surface);
}
.project-workspace .sim-product { display: flex; align-items: center; gap: 10px; min-width: 0; align-self: center; }
.project-workspace .sim-product-icon { display: grid; place-items: center; width: 38px; height: 38px; flex: 0 0 auto; border-radius: 11px; background: var(--pw-brand-soft); color: var(--pw-brand); overflow: hidden; }
.project-workspace .sim-product-copy { min-width: 0; }
.project-workspace .sim-product-copy strong, .project-workspace .sim-product-copy span { display: block; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
.project-workspace .sim-product-copy strong { color: var(--text); font-size: 13.5px; font-weight: 780; }
.project-workspace .sim-product-copy span { margin-top: 3px; color: var(--muted); font-size: 11.5px; }
.project-workspace .sim-tag {
    display: inline-flex !important;
    width: max-content;
    max-width: 100%;
    padding: 3px 8px;
    border: 1px solid var(--green-border);
    border-radius: 999px;
    background: var(--green-soft);
    color: var(--green-strong) !important;
    font-size: 10.5px !important;
    font-weight: 760 !important;
}
.project-workspace .sim-tag.extra { border-color: var(--slate-border); background: var(--slate-soft); color: var(--slate) !important; }
.project-workspace .sim-field { min-width: 0; }
.project-workspace .sim-field label { display: block; margin-bottom: 5px; color: var(--text2); font-size: 12px; font-weight: 720; }
.project-workspace .sim-qty { display: grid; grid-template-columns: minmax(0, 1fr) auto; gap: 6px; }
.project-workspace .sim-fill { min-height: 44px; color: var(--pw-brand); font-size: 12px; }
.project-workspace .sim-remove { min-height: 44px; width: 44px; padding: 0; color: var(--red); }
.project-workspace .sim-total { display: block; margin-bottom: 8px; text-align: right; white-space: nowrap; color: var(--text); font-size: 14.5px; font-weight: 830; }
.project-workspace .sim-note { grid-column: 1 / -1; color: var(--muted); font-size: 12px; line-height: 1.4; }
.project-workspace .sim-note.warning { color: var(--amber); font-weight: 750; }

/* ==================== Paginação, Estados Vazios e Skeleton ==================== */
.project-workspace .pager {
    display: grid;
    grid-template-columns: auto auto auto;
    gap: 8px;
    align-items: center;
    width: max-content;
    max-width: 100%;
    margin: 4px auto 0;
    padding: 6px;
    border: 1px solid var(--border);
    border-radius: 13px;
    background: var(--soft);
}
.project-workspace .pager-label { display: grid; min-height: 40px; place-items: center; padding: 0 13px; border-radius: 9px; background: var(--surface); color: var(--text2); font-size: 12.5px; font-weight: 780; }
.project-workspace .state-box {
    display: grid;
    min-height: 190px;
    place-items: center;
    padding: 26px 16px;
    border: 1px dashed var(--border-strong);
    border-radius: 14px;
    background: var(--soft);
    text-align: center;
}
.project-workspace .state-icon {
    display: grid;
    place-items: center;
    width: 48px;
    height: 48px;
    margin: 0 auto 10px;
    border-radius: 14px;
    background: var(--surface);
    border: 1px solid var(--border);
    color: var(--text2);
    font-size: 24px;
}
.project-workspace .state-box.error .state-icon { background: var(--red-soft); border-color: var(--red-border); color: var(--red); }
.project-workspace .state-box strong { display: block; color: var(--text); font-size: 14.5px; font-weight: 780; }
.project-workspace .state-box p { display: block; max-width: 430px; margin: 6px auto 0; color: var(--text2); font-size: 13px; line-height: 1.5; }
.project-workspace .state-actions { display: flex; justify-content: center; flex-wrap: wrap; gap: 8px; margin-top: 14px; }
.project-workspace .skeleton-list { display: grid; gap: 10px; }
.project-workspace .skeleton { height: 68px; border-radius: 12px; background: var(--soft); overflow: hidden; position: relative; }
.project-workspace .skeleton::after {
    content: "";
    position: absolute;
    inset: 0;
    width: 35%;
    background: linear-gradient(90deg, transparent, color-mix(in srgb, var(--surface) 65%, transparent), transparent);
    animation: pw-shimmer 1.3s linear infinite;
}
@keyframes pw-shimmer { from { transform: translateX(-110%); } to { transform: translateX(380%); } }

/* ==================== Dialog / Bottom Sheet sem Blur Pesado ==================== */
.info-dialog {
    --dia-border: var(--ui-color-border, #d9e0d7);
    --dia-surface: var(--ui-color-surface, #fffefb);
    --dia-soft: var(--ui-color-surface-soft, #f0f0e9);
    --dia-text: var(--ui-color-text, #1d2922);
    --dia-secondary: var(--ui-color-text-secondary, #5a6a60);
    --dia-brand: var(--ui-color-primary, #173c2e);
    position: fixed;
    inset: 0;
    z-index: 2500;
    width: 100%;
    height: 100%;
    max-width: none;
    max-height: none;
    margin: 0;
    padding: max(16px, env(safe-area-inset-top)) max(12px, env(safe-area-inset-right)) max(16px, env(safe-area-inset-bottom)) max(12px, env(safe-area-inset-left));
    overflow: auto;
    border: 0;
    background: transparent;
    color: var(--dia-text);
}
.info-dialog:not([open]) { display: none; }
.info-dialog[open] { display: grid; place-items: center; }
.info-dialog::backdrop { background: rgba(11, 27, 21, 0.56); }
.info-dialog .dialog-panel {
    width: min(100%, 490px);
    overflow: hidden;
    border: 1px solid var(--dia-border);
    border-radius: 20px;
    background: var(--dia-surface);
    box-shadow: 0 24px 64px rgba(0, 0, 0, .24);
}
.info-dialog .dialog-grip {
    display: none;
    width: 40px;
    height: 4px;
    margin: 9px auto 0;
    border-radius: 999px;
    background: var(--dia-border);
}
.info-dialog .dialog-head {
    display: grid;
    grid-template-columns: 38px minmax(0, 1fr) 40px;
    align-items: center;
    gap: 10px;
    padding: 14px 16px;
    border-bottom: 1px solid var(--dia-border);
}
.info-dialog .dialog-icon { display: grid; place-items: center; width: 38px; height: 38px; border-radius: 12px; background: var(--dia-soft); color: var(--dia-brand); font-size: 19px; }
.info-dialog .dialog-head h2 { margin: 0; font-size: 15.5px; font-weight: 800; color: var(--dia-text); }
.info-dialog .dialog-close {
    display: grid;
    place-items: center;
    min-width: 40px;
    min-height: 40px;
    border: 1px solid var(--dia-border);
    border-radius: 999px;
    background: var(--dia-soft);
    color: var(--dia-secondary);
    cursor: pointer;
}
.info-dialog .dialog-body {
    max-height: min(62dvh, 460px);
    overflow-y: auto;
    padding: 18px;
    color: var(--dia-secondary);
    font-size: 14px;
    line-height: 1.65;
    white-space: pre-wrap;
}
.info-dialog .dialog-foot { display: flex; justify-content: flex-end; padding: 12px 16px; border-top: 1px solid var(--dia-border); background: var(--dia-soft); }
.project-workspace .receipts-table .action-col .btn,
.info-dialog .dialog-foot .btn {
    min-height: 42px;
    padding: 0 18px;
    border-radius: 12px;
    background: var(--theme-gradient-brand, var(--ui-color-primary));
    border-color: transparent;
    color: var(--theme-on-emerald, var(--ui-color-surface));
    font: inherit;
    font-size: 13px;
    font-weight: 760;
    cursor: pointer;
}
.project-workspace .receipts-table .action-col .btn:hover,
.info-dialog .dialog-foot .btn:hover { filter: brightness(1.06); }

/* ==================== Dark Mode ==================== */
html[data-theme="dark"] .project-workspace :is(.filter-select, .sim-control),
[data-theme="dark"] .project-workspace :is(.filter-select, .sim-control) { color-scheme: dark; }
html[data-theme="dark"] .project-workspace .pw-chart-tab.is-active,
[data-theme="dark"] .project-workspace .pw-chart-tab.is-active {
    color: var(--pw-accent);
    border-color: color-mix(in srgb, var(--pw-accent) 45%, transparent);
    background: color-mix(in srgb, var(--pw-accent) 12%, var(--surface));
}
html[data-theme="dark"] .project-workspace :is(.pw-kpi-pill, .price-range, .price-best-badge, .sim-tag, .status-badge.approved, .status-badge.paid, .status-badge.completed, .status-badge.status-success),
[data-theme="dark"] .project-workspace :is(.pw-kpi-pill, .price-range, .price-best-badge, .sim-tag, .status-badge.approved, .status-badge.paid, .status-badge.completed, .status-badge.status-success) {
    color: #6ee7b7;
}
html[data-theme="dark"] .project-workspace :is(.kpi.green strong, .pw-received-strip-meta strong, .record-stat.emphasis strong, .sim-kpi.emphasis strong),
[data-theme="dark"] .project-workspace :is(.kpi.green strong, .pw-received-strip-meta strong, .record-stat.emphasis strong, .sim-kpi.emphasis strong) {
    color: #6ee7b7;
}
html[data-theme="dark"] .info-dialog::backdrop,
[data-theme="dark"] .info-dialog::backdrop { background: rgba(2, 8, 6, 0.72); }

/* ==================== Responsivo Mobile & Tablet ==================== */
@media (max-width: 1023px) {
    .project-workspace .pw-kpi-grid { grid-template-columns: repeat(2, minmax(0, 1fr)); }
    .project-workspace .pw-visual-grid { grid-template-columns: 1fr; }
    .project-workspace .pw-quick-links { grid-template-columns: repeat(2, minmax(0, 1fr)); }
    .project-workspace .sim-row { grid-template-columns: minmax(0, 1fr) minmax(170px, .85fr); }
    .project-workspace .sim-row .sim-field:last-of-type { grid-column: 1 / -1; }
}
@media (max-width: 767px) {
    .project-workspace { gap: 11px; padding-bottom: calc(92px + env(safe-area-inset-bottom, 0px)); }
    .project-workspace .project-head { padding: 15px; gap: 13px; border-radius: 20px; }
    .project-workspace .head-icon { width: 44px; height: 44px; border-radius: 13px; }
    .project-workspace .head-icon i { font-size: 22px; }
    .project-workspace .head-copy h1 { font-size: 19px; }
    .project-workspace .pw-hero-stats { grid-template-columns: 1fr; gap: 7px; }
    .project-workspace .pw-hero-stat { display: flex; align-items: center; justify-content: space-between; padding: 9px 12px; }
    .project-workspace .pw-hero-stat strong { font-size: 15px; }
    .project-workspace .pw-donut-box { grid-template-columns: 1fr; text-align: center; }
    .project-workspace .tabs { border-radius: 14px; padding: 5px; gap: 4px; }
    .project-workspace .tab { min-height: 40px; padding: 7px 11px; font-size: 12.5px; }
    .project-workspace .section-copy p { display: none; }
    .project-workspace .filterbar { grid-template-columns: 1fr; }
    .project-workspace .kpis { grid-template-columns: repeat(2, minmax(0, 1fr)); }
    .project-workspace .metric-row { grid-template-columns: 36px minmax(0, 1fr); gap: 8px 10px; }
    .project-workspace .metric-value { grid-column: 2; text-align: left; }
    .project-workspace .fee-breakdown { grid-column: 2; }

    /* Tabelas viram cards legíveis no mobile */
    .project-workspace .data-table { border: 0; overflow: visible; background: transparent; }
    .project-workspace .table-head { display: none; }
    .project-workspace .table-row,
    .project-workspace .limits-table .table-row,
    .project-workspace .receipts-table .table-row,
    .project-workspace .payments-table .table-row {
        display: grid;
        grid-template-columns: repeat(2, minmax(0, 1fr));
        min-width: 0;
        gap: 10px;
        margin-bottom: 10px;
        padding: 13px;
        border: 1px solid var(--border);
        border-radius: 14px;
        background: var(--surface);
    }
    .project-workspace .table-row:last-child { margin-bottom: 0; border-bottom: 1px solid var(--border); }
    .project-workspace .table-cell, .project-workspace .table-cell.value { display: grid; gap: 3px; min-width: 0; text-align: left; white-space: normal; overflow-wrap: anywhere; }
    .project-workspace .table-cell::before { content: attr(data-label); font-size: 11px; font-weight: 700; color: var(--muted); }
    .project-workspace .table-cell.product-wide, .project-workspace .progress-cell, .project-workspace .action-col { grid-column: 1 / -1; }
    .project-workspace .table-cell.product-wide::before, .project-workspace .action-col::before { display: none; }
    .project-workspace .row-warning, .project-workspace .row-danger { border-left: 4px solid var(--row-tone); }
    .project-workspace .receipts-table .action-col .btn { width: 100%; }

    .project-workspace .sim-summary { grid-template-columns: 1fr 1fr; }
    .project-workspace .sim-kpi.emphasis { grid-column: 1 / -1; }
    .project-workspace .sim-row { grid-template-columns: minmax(0, 1fr) auto; }
    .project-workspace .sim-row .sim-product { grid-column: 1; grid-row: 1; }
    .project-workspace .sim-row .sim-remove { grid-column: 2; grid-row: 1; }
    .project-workspace .sim-row .sim-total { grid-column: 1; grid-row: 2; text-align: left; margin: 0; }
    .project-workspace .sim-row .sim-field { grid-column: 1 / -1 !important; }
    .project-workspace .pw-quick-links { grid-template-columns: 1fr 1fr; }
}
@media (max-width: 640px) {
    .info-dialog { padding: 0; overflow: hidden; }
    .info-dialog[open] { place-items: end stretch; }
    .info-dialog .dialog-grip { display: block; }
    .info-dialog .dialog-panel {
        display: grid;
        width: 100%;
        max-height: 92dvh;
        grid-template-rows: auto auto minmax(0, 1fr) auto;
        border-radius: 22px 22px 0 0;
        border-bottom: 0;
    }
    .info-dialog .dialog-body { min-height: 0; max-height: none; overscroll-behavior: contain; }
    .info-dialog .dialog-foot { padding-bottom: calc(14px + env(safe-area-inset-bottom)); }
    .info-dialog .dialog-foot .btn { width: 100%; }
}
@media (max-width: 480px) {
    .project-workspace .pw-kpi-grid { grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 8px; }
    .project-workspace .pw-kpi-card { padding: 12px; }
    .project-workspace .pw-kpi-value { font-size: 16.5px; }
    .project-workspace .pw-hero-action span.pw-hide-xs { display: none; }
    .project-workspace .pw-hero-action--text { padding: 0 11px; }
    .project-workspace .record-head { grid-template-columns: 36px minmax(0, 1fr); gap: 8px; }
    .project-workspace .record-date { grid-column: 2; width: max-content; }
    .project-workspace .price-head { grid-template-columns: 1fr; }
    .project-workspace .pager { grid-template-columns: 1fr 1fr; width: 100%; }
    .project-workspace .pager-label { grid-column: 1 / -1; grid-row: 1; }
    .project-workspace .pager-btn { width: 100%; }
    .project-workspace .pw-quick-links { grid-template-columns: 1fr; }
}
@media (prefers-reduced-motion: reduce) {
    .project-workspace *, .project-workspace *::before, .project-workspace *::after,
    .info-dialog * { scroll-behavior: auto !important; animation-duration: .01ms !important; animation-iteration-count: 1 !important; transition-duration: .01ms !important; }
}
</style>

@include('associate._campo')
<main class="project-workspace ui-page member-page" id="associate-workspace">
    <header class="project-head ui-section status-{{ $projectStatusValue }}" aria-labelledby="workspace-title">
        <div class="pw-hero-top">
            <div class="pw-hero-top-left">
                <a class="pw-back-pill" href="{{ route('associate.projects', ['tenant' => $tenantSlug]) }}" aria-label="Voltar aos projetos">
                    <i class="ph ph-arrow-left" aria-hidden="true"></i>
                    <span>Meus projetos</span>
                </a>
                <span class="project-status ui-badge" data-status="{{ $projectStatusValue }}">
                    <i class="ph-fill {{ $projectStatusIcon }}" aria-hidden="true"></i>
                    {{ $projectStatusLabel }}
                </span>
            </div>

            <div class="head-actions">
                <a class="pw-hero-action pw-hero-action--icon" href="{{ $projectQuotaShareUrl }}" aria-label="Compartilhar cotas reais" title="Compartilhar cotas reais">
                    <i class="ph ph-share-network" aria-hidden="true"></i>
                </a>
                <a class="pw-hero-action pw-hero-action--accent pw-hero-action--text" href="{{ $projectSimulatorUrl }}" aria-label="Abrir simulador em página própria" title="Simular entregas">
                    <i class="ph ph-calculator" aria-hidden="true"></i>
                    <span>Simular</span>
                </a>
                <button class="pw-hero-action pw-hero-action--icon" type="button" onclick="awRefresh()" aria-label="Atualizar dados" title="Atualizar dados">
                    <i class="ph ph-arrows-clockwise" aria-hidden="true"></i>
                </button>
            </div>
        </div>

        <div class="head-start">
            <span class="head-icon ui-icon-box" aria-hidden="true">
                <i class="ph-fill ph-folder-open"></i>
            </span>
            <div class="head-copy">
                <span class="pw-hero-eyebrow"><i class="ph-fill ph-leaf" aria-hidden="true"></i> Projeto de venda</span>
                <h1 id="workspace-title">{{ $project->title }}</h1>
                <div class="meta">
                    @if($projectPeriod)
                        <span>
                            <i class="ph ph-calendar-dots" aria-hidden="true"></i>
                            <span class="meta-text">{{ $projectPeriod }}</span>
                        </span>
                    @endif
                    @if($projectCustomerLabel)
                        <span>
                            <i class="ph ph-buildings" aria-hidden="true"></i>
                            <span class="meta-text">{{ $projectCustomerLabel }}</span>
                        </span>
                    @endif
                </div>
            </div>
        </div>

        <div class="pw-hero-stats" id="pw-hero-highlights" aria-live="polite">
            <div class="pw-hero-stat">
                <span><i class="ph-fill ph-wallet" aria-hidden="true"></i> Líquido confirmado</span>
                <strong data-hero-stat="net">—</strong>
            </div>
            <div class="pw-hero-stat">
                <span><i class="ph-fill ph-check-circle" aria-hidden="true"></i> Já pago</span>
                <strong data-hero-stat="paid">—</strong>
            </div>
            <div class="pw-hero-stat">
                <span><i class="ph-fill ph-gauge" aria-hidden="true"></i> Saldo da cota</span>
                <strong data-hero-stat="remaining">—</strong>
            </div>
        </div>
    </header>

    <div class="tabs-wrap ui-tabs-wrap ui-tabs-wrap--sticky">
        <nav class="tabs ui-tabs" aria-label="Seções do projeto" role="tablist">
            <button class="tab ui-tab active" type="button" id="aw-tab-summary" aria-controls="aw-content" data-section="summary" data-tone="info" role="tab" aria-selected="true"><i class="ph-fill ph-chart-donut"></i><span>Resumo</span></button>
            <button class="tab ui-tab" type="button" id="aw-tab-limits" aria-controls="aw-content" data-section="limits" data-tone="violet" role="tab" aria-selected="false"><i class="ph-fill ph-gauge"></i><span>Limites</span><span class="tab-count" data-tab-count="limits" hidden></span></button>
            <button class="tab ui-tab" type="button" id="aw-tab-prices" aria-controls="aw-content" data-section="prices" data-tone="cyan" role="tab" aria-selected="false"><i class="ph-fill ph-tag"></i><span>Preços</span></button>
            <button class="tab ui-tab" type="button" id="aw-tab-simulator" aria-controls="aw-content" data-section="simulator" data-tone="success" role="tab" aria-selected="false"><i class="ph-fill ph-calculator"></i><span>Simular</span></button>
            <button class="tab ui-tab" type="button" id="aw-tab-deliveries" aria-controls="aw-content" data-section="deliveries" data-tone="warning" role="tab" aria-selected="false"><i class="ph-fill ph-package"></i><span>Entregas</span><span class="tab-count" data-tab-count="deliveries" hidden></span></button>
            <button class="tab ui-tab" type="button" id="aw-tab-distributions" aria-controls="aw-content" data-section="distributions" data-tone="info" role="tab" aria-selected="false"><i class="ph-fill ph-map-pin"></i><span>Destinos</span><span class="tab-count" data-tab-count="distributions" hidden></span></button>
            <button class="tab ui-tab" type="button" id="aw-tab-receipts" aria-controls="aw-content" data-section="receipts" data-tone="violet" role="tab" aria-selected="false"><i class="ph-fill ph-receipt"></i><span>Comprovantes</span><span class="tab-count" data-tab-count="receipts" hidden></span></button>
            <button class="tab ui-tab" type="button" id="aw-tab-payments" aria-controls="aw-content" data-section="payments" data-tone="success" role="tab" aria-selected="false"><i class="ph-fill ph-wallet"></i><span>Pagamentos</span><span class="tab-count" data-tab-count="payments" hidden></span></button>
        </nav>
    </div>

    <section class="project-content" id="aw-content" role="tabpanel" aria-labelledby="aw-tab-summary" aria-live="polite" aria-busy="true">
        <section class="section-shell"><div class="section-body"><div class="skeleton-list">@for($index = 0; $index < 5; $index++)<div class="skeleton"></div>@endfor</div></div></section>
    </section>
</main>

<dialog class="info-dialog" id="workspace-info-dialog" aria-labelledby="workspace-info-title">
    <div class="dialog-panel">
        <div class="dialog-grip" aria-hidden="true"></div>
        <header class="dialog-head">
            <span class="dialog-icon"><i class="ph-fill ph-info"></i></span>
            <h2 id="workspace-info-title">Sobre esta informação</h2>
            <button type="button" class="dialog-close" id="workspace-info-close" aria-label="Fechar"><i class="ph ph-x"></i></button>
        </header>
        <div class="dialog-body" id="workspace-info-body"></div>
        <footer class="dialog-foot"><button type="button" class="btn" id="workspace-info-confirm">Entendi</button></footer>
    </div>
</dialog>
@endsection

@push('scripts')
<script>
(() => {
    const AW_BASE = @json(url('/'.$tenantSlug.'/associate/projects/'.$project->id));
    const AW_SIMULATOR_URL = @json($projectSimulatorUrl);
    const root = document.getElementById('aw-content');
    const dialog = document.getElementById('workspace-info-dialog');
    const dialogTitle = document.getElementById('workspace-info-title');
    const dialogBody = document.getElementById('workspace-info-body');

    const state = {
        section: 'summary',
        page: 1,
        abort: null,
        timer: null,
        summaryData: null,
        chartMode: 'monthly',
        selectedChartIndex: null,
        limitsData: null,
        limitsSearch: '',
        limitsFilter: 'all',
        filters: {
            prices: { search: '' },
            deliveries: { search: '', status: '' },
            distributions: { search: '', status: '' },
        },
        simulator: {
            products: [], rows: [], initialized: false, pickerOpen: false,
            pickerSearch: '', summary: {}, catalogTruncated: false, deliveryEnabledTotal: 0,
        },
    };

    const sections = {
        summary: { title: 'Resumo do projeto', subtitle: 'Seus valores, uso da cota e gráficos de entregas em um só lugar.', icon: 'ph-chart-donut', tone: 'var(--blue)', soft: 'var(--blue-soft)' },
        limits: { title: 'Produtos e limites', subtitle: 'Quanto já foi entregue e quanto ainda está disponível por produto.', icon: 'ph-gauge', tone: 'var(--purple)', soft: 'var(--purple-soft)' },
        prices: { title: 'Tabela de preços', subtitle: 'Consulte o valor pago por produto em cada destino.', icon: 'ph-tag', tone: 'var(--cyan)', soft: 'var(--cyan-soft)' },
        simulator: { title: 'Simulação de entrega', subtitle: 'Planeje quantidades antes de entregar sem alterar os dados do projeto.', icon: 'ph-calculator', tone: 'var(--green)', soft: 'var(--green-soft)' },
        deliveries: { title: 'Minhas entregas', subtitle: 'Entregas físicas realizadas e quanto já foi destinado.', icon: 'ph-package', tone: 'var(--amber)', soft: 'var(--amber-soft)' },
        distributions: { title: 'Entregas por destino', subtitle: 'Veja para onde cada quantidade foi enviada e o valor gerado.', icon: 'ph-map-pin', tone: 'var(--blue)', soft: 'var(--blue-soft)' },
        receipts: { title: 'Comprovantes', subtitle: 'Documentos financeiros emitidos e disponíveis para visualização.', icon: 'ph-receipt', tone: 'var(--purple)', soft: 'var(--purple-soft)' },
        payments: { title: 'Pagamentos', subtitle: 'Valores já registrados como pagos nos seus comprovantes.', icon: 'ph-wallet', tone: 'var(--green)', soft: 'var(--green-soft)' },
    };

    const info = {
        summary: ['Como ler o resumo', 'Aqui você acompanha apenas valores em reais (R$). Quantidades físicas não são somadas entre si porque cada produto pode usar uma unidade diferente (kg, unidade, litro ou maço). Use os gráficos abaixo para ver sua evolução mensal, os produtos com maior valor e os principais destinos.'],
        limits: ['Como ler os limites', 'Cada produto mostra o preço de referência, quanto você já entregou, o limite configurado e o saldo restante. Verde indica cota livre, amarelo alerta que está perto do limite e vermelho mostra que atingiu 100%.'],
        prices: ['Sobre os preços', 'O valor final depende do destino escolhido na distribuição. Quando o mesmo produto tem preços diferentes por cliente, destacamos o maior preço disponível para facilitar sua consulta.'],
        simulator: ['Como usar a simulação', 'A simulação usa seu saldo disponível e os preços atuais do projeto. Ela serve apenas para planejamento e não registra entrega nem altera sua cota.'],
        deliveries: ['Sobre as entregas', 'Cada cartão representa uma entrega física. A barra mostra quanto dessa entrega já foi destinada a um cliente; depois da destinação, ela entra no fluxo de comprovante e pagamento.'],
        distributions: ['Sobre os destinos', 'Cada registro representa uma parcela enviada para um cliente específico. É nesta etapa que o preço unitário, o valor bruto e o comprovante passam a valer.'],
        receipts: ['Sobre os comprovantes', 'O comprovante agrupa entregas confirmadas. O valor líquido é o valor bruto após taxas, descontos ou acréscimos. Quando um comprovante é substituído, ele fica marcado como histórico.'],
        payments: ['Sobre os pagamentos', 'Esta aba lista apenas os pagamentos já registrados e vinculados aos comprovantes deste projeto.'],
    };

    const chartPalette = ['#22864c', '#3478d4', '#8a4bd2', '#168eae', '#c38418', '#cf5050', '#0f766e', '#64748b'];

    const money = v => Number(v || 0).toLocaleString('pt-BR', { style: 'currency', currency: 'BRL' });
    const shortMoney = v => {
        const n = Number(v || 0);
        if (Math.abs(n) >= 1000) return 'R$' + (n / 1000).toLocaleString('pt-BR', { maximumFractionDigits: 1 }) + 'k';
        return 'R$' + n.toLocaleString('pt-BR', { maximumFractionDigits: 0 });
    };
    const qty = v => Number(v || 0).toLocaleString('pt-BR', { minimumFractionDigits: 0, maximumFractionDigits: 3 });
    const pct = v => Number(v || 0).toLocaleString('pt-BR', { minimumFractionDigits: 1, maximumFractionDigits: 1 }) + '%';
    const pct2 = v => Number(v || 0).toLocaleString('pt-BR', { minimumFractionDigits: 2, maximumFractionDigits: 2 }) + '%';
    const esc = v => String(v ?? '').replace(/[&<>"']/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#039;' }[c]));
    const clamp = v => Math.max(0, Math.min(100, Number(v || 0)));
    const toneClass = v => Number(v || 0) >= 100 ? 'row-danger' : Number(v || 0) >= 80 ? 'row-warning' : '';

    function statusCategory(status) {
        const value = String(status ?? '').trim().toLowerCase().replace(/[\s-]+/g, '_');
        if (['approved', 'validated', 'completed', 'paid', 'distributed', 'finished', 'done'].includes(value)) return 'success';
        if (['pending', 'draft', 'open', 'partially_paid', 'waiting', 'awaiting_delivery'].includes(value)) return 'warning';
        if (['rejected', 'correction_requested', 'blocked', 'failed'].includes(value)) return 'danger';
        if (['active', 'in_progress', 'scheduled', 'processing'].includes(value)) return 'info';
        if (['submitted', 'under_review', 'awaiting_review'].includes(value)) return 'review';
        return 'neutral';
    }
    function badge(status, label) {
        const value = String(status ?? '').trim().toLowerCase().replace(/[^a-z0-9_-]/g, '_');
        const category = statusCategory(status);
        const icons = { success: 'ph-check-circle', warning: 'ph-clock-countdown', danger: 'ph-warning-circle', info: 'ph-info', review: 'ph-clipboard-text', neutral: 'ph-minus-circle' };
        return `<span class="status-badge ${esc(value)} status-${category}"><i class="ph-fill ${icons[category]}" aria-hidden="true"></i>${esc(label || status || 'Sem situação')}</span>`;
    }

    function updateHeroStats(data) {
        const netEl = document.querySelector('[data-hero-stat="net"]');
        const paidEl = document.querySelector('[data-hero-stat="paid"]');
        const remEl = document.querySelector('[data-hero-stat="remaining"]');
        if (netEl) netEl.textContent = money(data.total_net || 0);
        if (paidEl) paidEl.textContent = money(data.paid || 0);
        if (remEl) {
            remEl.textContent = data.financial_remaining == null
                ? 'Sem limite'
                : money(data.financial_remaining);
        }
        const counts = data.analytics?.counts || {};
        ['limits', 'deliveries', 'distributions', 'receipts', 'payments'].forEach(key => {
            const el = document.querySelector(`[data-tab-count="${key}"]`);
            if (!el) return;
            const n = Number(counts[key] ?? 0);
            if (n > 0) {
                el.textContent = n > 99 ? '99+' : String(n);
                el.hidden = false;
            } else {
                el.hidden = true;
            }
        });
    }

    function sectionHead(count = '', section = state.section) {
        const s = sections[section] || sections.summary;
        return `<header class="section-head" style="--section-tone:${s.tone};--section-soft:${s.soft}">
            <div class="section-title"><span class="section-title-icon"><i class="ph-fill ${esc(s.icon)}"></i></span>
            <div class="section-copy"><h2>${esc(s.title)}</h2><p>${esc(s.subtitle)}</p></div></div>
            <div class="section-actions">${count ? `<span class="section-count">${esc(count)}</span>` : ''}
            <button type="button" class="info-btn" onclick="awOpenInfo('${esc(section)}')" aria-label="Explicar esta seção" title="Como ler esta seção"><i class="ph ph-info"></i></button></div>
        </header>`;
    }

    const loading = () => `<section class="section-shell"><div class="section-body"><div class="skeleton-list">${Array.from({ length: 5 }, () => '<div class="skeleton"></div>').join('')}</div></div></section>`;
    const empty = (title, text, icon = 'ph-inbox', actionsHtml = '') => `<div class="state-box"><div><span class="state-icon"><i class="ph-fill ${esc(icon)}"></i></span><strong>${esc(title)}</strong><p>${esc(text)}</p>${actionsHtml ? `<div class="state-actions">${actionsHtml}</div>` : ''}</div></div>`;
    const errorBox = message => `<section class="section-shell"><div class="section-body"><div class="state-box error"><div><span class="state-icon"><i class="ph-fill ph-warning-circle"></i></span><strong>Não foi possível carregar esta seção</strong><p>${esc(message)}</p><div class="state-actions"><button class="btn primary" type="button" onclick="awRefresh()"><i class="ph ph-arrows-clockwise"></i>Tentar novamente</button></div></div></div></div></section>`;

    function openInfo(section) {
        const item = info[section] || info.summary;
        dialogTitle.textContent = item[0];
        dialogBody.textContent = item[1];
        dialog.showModal();
    }
    window.awOpenInfo = openInfo;
    document.getElementById('workspace-info-close')?.addEventListener('click', () => dialog.close());
    document.getElementById('workspace-info-confirm')?.addEventListener('click', () => dialog.close());
    dialog?.addEventListener('click', e => { if (e.target === dialog) dialog.close(); });

    root?.addEventListener('click', e => {
        const b = e.target.closest('[data-aw-note]');
        if (!b) return;
        const note = String(b.dataset.awNote || '').trim();
        if (!note) return;
        dialogTitle.textContent = b.dataset.awNoteTitle || 'Observações';
        const meta = String(b.dataset.awNoteMeta || '').trim();
        dialogBody.textContent = meta ? `${meta}\n\n${note}` : note;
        dialog.showModal();
    });

    const sectionTabs = [...document.querySelectorAll('.tab[data-section]')];
    sectionTabs.forEach(button => {
        button.addEventListener('click', () => setSection(button.dataset.section));
        button.addEventListener('keydown', event => {
            const direction = event.key === 'ArrowRight' ? 1 : event.key === 'ArrowLeft' ? -1 : 0;
            if (!direction && !['Home', 'End'].includes(event.key)) return;
            event.preventDefault();
            const at = sectionTabs.indexOf(button);
            const next = event.key === 'Home' ? 0 : event.key === 'End' ? sectionTabs.length - 1 : (at + direction + sectionTabs.length) % sectionTabs.length;
            sectionTabs[next]?.focus();
            if (sectionTabs[next]) setSection(sectionTabs[next].dataset.section);
        });
    });

    function setSection(section, options = {}) {
        if (!sections[section]) return;
        state.section = section;
        state.page = 1;
        document.querySelectorAll('.tab[data-section]').forEach(button => {
            const active = button.dataset.section === section;
            button.classList.toggle('active', active);
            button.setAttribute('aria-selected', active ? 'true' : 'false');
            active ? button.setAttribute('aria-current', 'page') : button.removeAttribute('aria-current');
            if (active && innerWidth < 1024) button.scrollIntoView({ behavior: 'smooth', inline: 'center', block: 'nearest' });
        });
        document.getElementById('aw-content')?.setAttribute('aria-labelledby', `aw-tab-${section}`);
        if (!options.skipHash) history.replaceState(history.state || {}, '', `#${section}`);
        load();
        if (!options.instant) {
            const panel = document.getElementById('aw-content');
            const y = panel?.getBoundingClientRect().top ?? 0;
            if (panel && (y < 64 || y > window.innerHeight * 0.85)) {
                const reduced = window.matchMedia?.('(prefers-reduced-motion: reduce)').matches;
                panel.scrollIntoView({ behavior: reduced ? 'auto' : 'smooth', block: 'start' });
            }
        }
    }
    window.awSetSection = setSection;

    async function api(url) {
        const response = await fetch(url, { headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' }, signal: state.abort?.signal });
        const data = await response.json().catch(() => ({ message: 'O servidor retornou uma resposta inválida.' }));
        if (!response.ok) throw new Error(data.message || 'Não foi possível carregar os dados.');
        return data;
    }

    function params() {
        const filters = state.filters[state.section] || {};
        const p = new URLSearchParams({ page: String(state.page) });
        if (filters.search) p.set('search', filters.search);
        if (filters.status) p.set('status', filters.status);
        return p.toString();
    }

    async function load() {
        state.abort?.abort();
        const controller = new AbortController();
        state.abort = controller;
        const section = state.section;
        root.setAttribute('aria-busy', 'true');
        root.innerHTML = loading();
        try {
            const data = await api(`${AW_BASE}/data/${section}?${params()}`);
            if (controller.signal.aborted || state.abort !== controller) return;
            if (section === 'summary') {
                state.summaryData = data;
                updateHeroStats(data);
            }
            ({ summary: renderSummary, limits: renderLimits, prices: renderPrices, simulator: renderSimulator, deliveries: renderDeliveries, distributions: renderDistributions, receipts: renderReceipts, payments: renderPayments }[section] || renderSummary)(data);
        } catch (e) {
            if (e.name !== 'AbortError' && !controller.signal.aborted && state.abort === controller) root.innerHTML = errorBox(e.message);
        } finally {
            if (state.abort === controller) root.setAttribute('aria-busy', 'false');
        }
    }

    function refresh() { load(); }
    window.awRefresh = refresh;

    /* ==================== Gráficos Interativos do Resumo ==================== */
    function buildMonthlyChartSvg(months) {
        const padL = 56, padR = 18, padT = 18, padB = 38;
        const colW = Math.max(58, Math.min(92, Math.floor(560 / Math.max(months.length, 1))));
        const innerW = Math.max(260, months.length * colW);
        const W = padL + innerW + padR;
        const H = 225;
        const chartH = H - padT - padB;
        const maxVal = Math.max(...months.map(m => Math.max(Number(m.gross || 0), Number(m.net || 0))), 1);

        const gridLines = [0, 0.25, 0.5, 0.75, 1].map(step => {
            const y = padT + chartH - (step * chartH);
            const v = maxVal * step;
            return `<line x1="${padL}" y1="${y.toFixed(1)}" x2="${W - padR}" y2="${y.toFixed(1)}" stroke="var(--border)" stroke-dasharray="${step === 0 ? 'none' : '3 4'}" />
                <text x="${padL - 8}" y="${(y + 4).toFixed(1)}" text-anchor="end" class="pw-chart-axis">${esc(shortMoney(v))}</text>`;
        }).join('');

        const linePoints = [];
        const bars = months.map((m, idx) => {
            const cx = padL + (idx * colW) + (colW / 2);
            const gVal = Number(m.gross || 0);
            const nVal = Number(m.net || 0);
            const gH = Math.max(gVal > 0 ? 4 : 0, (gVal / maxVal) * chartH);
            const nH = Math.max(nVal > 0 ? 4 : 0, (nVal / maxVal) * chartH);
            const bw = Math.min(20, Math.floor(colW * 0.28));
            const gY = padT + chartH - gH;
            const nY = padT + chartH - nH;
            linePoints.push(`${cx.toFixed(1)},${nY.toFixed(1)}`);
            return `<g class="pw-svg-point" role="button" tabindex="0" onclick="awSelectChartItem(${idx})" onkeydown="if(event.key==='Enter'||event.key===' '){event.preventDefault();awSelectChartItem(${idx})}" aria-label="${esc(m.label)}: Bruto ${money(gVal)}, Líquido ${money(nVal)}">
                <rect x="${(cx - colW / 2 + 2).toFixed(1)}" y="${padT}" width="${(colW - 4).toFixed(1)}" height="${chartH}" fill="transparent" />
                <rect x="${(cx - bw - 2).toFixed(1)}" y="${gY.toFixed(1)}" width="${bw}" height="${gH.toFixed(1)}" rx="4" fill="var(--blue)" opacity="0.82" />
                <rect x="${(cx + 2).toFixed(1)}" y="${nY.toFixed(1)}" width="${bw}" height="${nH.toFixed(1)}" rx="4" fill="var(--green)" />
                <text x="${cx.toFixed(1)}" y="${H - 14}" text-anchor="middle" class="pw-chart-label">${esc(m.label)}</text>
            </g>`;
        }).join('');

        const trendLine = linePoints.length > 1
            ? `<polyline fill="none" stroke="var(--amber)" stroke-width="2.2" stroke-linejoin="round" stroke-linecap="round" points="${linePoints.join(' ')}" />`
            : '';
        const trendDots = linePoints.map((pt, idx) => {
            const [x, y] = pt.split(',');
            return `<circle class="pw-svg-point" cx="${x}" cy="${y}" r="${state.selectedChartIndex === idx ? 5.5 : 3.5}" fill="var(--surface)" stroke="var(--amber)" stroke-width="2" onclick="awSelectChartItem(${idx})" />`;
        }).join('');

        return `<div class="pw-chart-legend">
            <span><i style="background:var(--blue)"></i>Valor bruto</span>
            <span><i style="background:var(--green)"></i>Valor líquido</span>
            <span><i style="background:var(--amber)"></i>Tendência líquida</span>
        </div>
        <div class="pw-svg-scroll">
            <svg class="pw-bar-svg" viewBox="0 0 ${W} ${H}" style="min-width:${Math.min(W, 380)}px" role="img" aria-label="Evolução mensal das entregas">
                ${gridLines}
                ${bars}
                ${trendLine}
                ${trendDots}
            </svg>
        </div>`;
    }

    function buildProductBars(products) {
        const max = Math.max(...products.map(p => Number(p.gross || 0)), 1);
        return `<div class="pw-hbar-list">${products.map((p, idx) => {
            const color = chartPalette[idx % chartPalette.length];
            const width = Math.max(4, (Number(p.gross || 0) / max) * 100);
            const selected = state.selectedChartIndex === idx ? 'is-selected' : '';
            return `<button type="button" class="pw-hbar-item ${selected}" style="--bar-color:${color}" onclick="awSelectChartItem(${idx})">
                <div class="pw-hbar-head">
                    <span class="pw-hbar-thumb">${campoProductImage(p, 26)}</span>
                    <div class="pw-hbar-copy">
                        <strong>${esc(p.product_name || 'Produto')}</strong>
                        <span>${qty(p.quantity)} ${esc(p.unit || 'un')} · ${Number(p.count || 0)} ${Number(p.count || 0) === 1 ? 'registro' : 'registros'}</span>
                    </div>
                    <div class="pw-hbar-right">
                        <span class="pw-bar-val">${money(p.gross)}</span>
                        <small>${pct(p.share_percent)}</small>
                    </div>
                </div>
                <div class="pw-hbar-track"><span class="pw-hbar-fill" style="width:${width.toFixed(1)}%"></span></div>
            </button>`;
        }).join('')}</div>`;
    }

    function buildDestinationBars(destinations) {
        const max = Math.max(...destinations.map(d => Number(d.gross || 0)), 1);
        return `<div class="pw-hbar-list">${destinations.map((d, idx) => {
            const color = chartPalette[idx % chartPalette.length];
            const width = Math.max(4, (Number(d.gross || 0) / max) * 100);
            const selected = state.selectedChartIndex === idx ? 'is-selected' : '';
            return `<button type="button" class="pw-hbar-item ${selected}" style="--bar-color:${color}" onclick="awSelectChartItem(${idx})">
                <div class="pw-hbar-head">
                    <span class="pw-hbar-thumb"><i class="ph-fill ph-map-pin" style="font-size:17px"></i></span>
                    <div class="pw-hbar-copy">
                        <strong>${esc(d.customer || 'Destino não informado')}</strong>
                        <span>${Number(d.count || 0)} ${Number(d.count || 0) === 1 ? 'entrega destinada' : 'entregas destinadas'}</span>
                    </div>
                    <div class="pw-hbar-right">
                        <span class="pw-bar-val">${money(d.gross)}</span>
                        <small>${pct(d.share_percent)}</small>
                    </div>
                </div>
                <div class="pw-hbar-track"><span class="pw-hbar-fill" style="width:${width.toFixed(1)}%"></span></div>
            </button>`;
        }).join('')}</div>`;
    }

    function chartDetailHtml(analytics) {
        if (state.selectedChartIndex === null) return '';
        if (state.chartMode === 'monthly') {
            const m = (analytics.by_month || [])[state.selectedChartIndex];
            if (!m) return '';
            return `<div class="pw-chart-detail"><strong>${esc(m.label)}</strong> · ${Number(m.count || 0)} ${Number(m.count || 0) === 1 ? 'entrega confirmada' : 'entregas confirmadas'} · Bruto: <strong>${money(m.gross)}</strong> · Líquido: <strong>${money(m.net)}</strong></div>`;
        }
        if (state.chartMode === 'products') {
            const p = (analytics.by_product || [])[state.selectedChartIndex];
            if (!p) return '';
            return `<div class="pw-chart-detail"><strong>${esc(p.product_name)}</strong> · Total entregue: <strong>${qty(p.quantity)} ${esc(p.unit || 'un')}</strong> · Bruto: <strong>${money(p.gross)}</strong> (${pct(p.share_percent)} do projeto)</div>`;
        }
        const d = (analytics.by_destination || [])[state.selectedChartIndex];
        if (!d) return '';
        return `<div class="pw-chart-detail"><strong>${esc(d.customer)}</strong> · ${Number(d.count || 0)} ${Number(d.count || 0) === 1 ? 'distribuição' : 'distribuições'} · Bruto: <strong>${money(d.gross)}</strong> (${pct(d.share_percent)} do projeto)</div>`;
    }

    function renderAnalyticsBody() {
        const stage = document.getElementById('pw-chart-stage');
        const detail = document.getElementById('pw-chart-detail');
        if (!stage) return;
        const analytics = state.summaryData?.analytics || {};
        const months = analytics.by_month || [];
        const products = analytics.by_product || [];
        const destinations = analytics.by_destination || [];

        const noDataActions = `<button type="button" class="btn primary" onclick="awSetSection('prices')"><i class="ph ph-tag"></i>Ver preços</button><a class="btn" href="${AW_SIMULATOR_URL}"><i class="ph ph-calculator"></i>Simular entrega</a>`;

        if (state.chartMode === 'monthly') {
            stage.innerHTML = months.length
                ? buildMonthlyChartSvg(months)
                : empty('Sem entregas confirmadas ainda', 'Assim que suas entregas forem aprovadas e destinadas, o gráfico mensal aparecerá aqui.', 'ph-chart-line-up', noDataActions);
        } else if (state.chartMode === 'products') {
            stage.innerHTML = products.length
                ? buildProductBars(products)
                : empty('Nenhum produto contabilizado', 'Os produtos com maior participação financeira serão exibidos aqui.', 'ph-package', noDataActions);
        } else {
            stage.innerHTML = destinations.length
                ? buildDestinationBars(destinations)
                : empty('Nenhum destino registrado ainda', 'Aqui você verá para quais clientes ou escolas suas entregas foram destinadas.', 'ph-map-pin', noDataActions);
        }

        if (detail) {
            const html = chartDetailHtml(analytics);
            detail.innerHTML = html;
            detail.hidden = !html;
        }
    }

    window.awSetChartMode = mode => {
        state.chartMode = mode;
        state.selectedChartIndex = null;
        document.querySelectorAll('[data-pw-chart]').forEach(btn => {
            const active = btn.dataset.pwChart === mode;
            btn.classList.toggle('is-active', active);
            btn.setAttribute('aria-selected', active ? 'true' : 'false');
        });
        renderAnalyticsBody();
    };

    window.awSelectChartItem = idx => {
        state.selectedChartIndex = state.selectedChartIndex === idx ? null : idx;
        renderAnalyticsBody();
    };

    function renderSummary(data) {
        const raw = Number(data.financial_percent || 0), percent = clamp(raw);
        const hasLimit = data.financial_limit !== null && data.financial_limit !== undefined;
        const limitTotal = hasLimit ? Number(data.financial_limit || 0) : null;
        const committed = Number(data.financial_consumed || 0);
        const available = data.financial_remaining == null ? null : Number(data.financial_remaining || 0);
        const gross = Number(data.total_gross || 0), net = Number(data.total_net || 0), paid = Number(data.paid || 0);
        const receivable = Math.max(0, net - paid), adjustment = net - gross, adjValue = Math.abs(adjustment);
        const adjSignal = adjustment < -0.005 ? '-' : adjustment > 0.005 ? '+' : '';
        const adjLabel = adjustment < -0.005 ? 'taxas e descontos' : adjustment > 0.005 ? 'acréscimos e ajustes' : 'sem ajustes';
        const receivedPct = net > 0 ? clamp((paid / net) * 100) : 0;
        const chartMax = Math.max(gross, net, paid, receivable, 1);
        const donutTone = raw >= 100 ? 'var(--red)' : raw >= 80 ? 'var(--amber)' : 'var(--green)';
        const radius = 56, circumference = 2 * Math.PI * radius;
        const dashOffset = hasLimit ? circumference * (1 - (percent / 100)) : circumference;

        const breakdown = Array.isArray(data.fee_breakdown) ? data.fee_breakdown.filter(f => Math.abs(Number(f.amount || 0)) > 0.0005) : [];
        const breakdownHtml = breakdown.length
            ? `<div class="fee-breakdown">${breakdown.map(f => `<span class="fee-chip">${esc(f.name||f.label||'Taxa ou desconto')} <strong>${f.nature === 'accrual' ? '+' : '-'}${money(Math.abs(Number(f.amount || 0)))}</strong></span>`).join('')}</div>`
            : '';

        const quotaAlert = hasLimit && raw >= 80
            ? `<div class="quota-alert ${raw >= 100 ? 'danger' : 'warning'}" role="status"><i class="ph-fill ${raw >= 100 ? 'ph-warning-circle' : 'ph-gauge'}" aria-hidden="true"></i><div><strong>${raw >= 100 ? 'Limite financeiro atingido' : 'Sua cota está próxima do limite'}</strong><span>${raw >= 100 ? 'Você já comprometeu todo o limite previsto neste projeto.' : 'Vale acompanhar o saldo antes de planejar novas entregas.'}</span></div></div>`
            : '';

        const counts = data.analytics?.counts || {};

        root.innerHTML = `<section class="section-shell">${sectionHead('', 'summary')}<div class="section-body">
            ${quotaAlert}

            <div class="pw-kpi-grid">
                <article class="pw-kpi-card" style="--kpi-tone:var(--green-strong);--kpi-soft:var(--green-soft)">
                    <div class="pw-kpi-top"><span class="pw-kpi-label">Valor líquido das entregas</span><span class="pw-kpi-icon"><i class="ph-fill ph-wallet"></i></span></div>
                    <div class="pw-kpi-value">${money(net)}</div>
                    <span class="pw-kpi-hint">Seu valor final após ${adjLabel}</span>
                </article>
                <article class="pw-kpi-card" style="--kpi-tone:var(--blue);--kpi-soft:var(--blue-soft)">
                    <div class="pw-kpi-top"><span class="pw-kpi-label">Já pago</span><span class="pw-kpi-icon"><i class="ph-fill ph-check-circle"></i></span></div>
                    <div class="pw-kpi-value">${money(paid)}</div>
                    ${receivable > 0.005
                        ? `<span class="pw-kpi-pill is-pending">A receber: ${money(receivable)}</span>`
                        : (net > 0 ? `<span class="pw-kpi-pill">Tudo quitado</span>` : `<span class="pw-kpi-hint">Nenhum pagamento ainda</span>`)}
                </article>
                <article class="pw-kpi-card" style="--kpi-tone:var(--purple);--kpi-soft:var(--purple-soft)">
                    <div class="pw-kpi-top"><span class="pw-kpi-label">Cota comprometida</span><span class="pw-kpi-icon"><i class="ph-fill ph-gauge"></i></span></div>
                    <div class="pw-kpi-value">${money(committed)}</div>
                    <span class="pw-kpi-hint">Entregas brutas com destino</span>
                </article>
                <article class="pw-kpi-card" style="--kpi-tone:var(--amber);--kpi-soft:var(--amber-soft)">
                    <div class="pw-kpi-top"><span class="pw-kpi-label">Saldo da cota</span><span class="pw-kpi-icon"><i class="ph-fill ph-coins"></i></span></div>
                    <div class="pw-kpi-value">${available === null ? 'Sem limite' : money(available)}</div>
                    <span class="pw-kpi-hint">${limitTotal !== null ? `Limite total: ${money(limitTotal)}` : 'Sem teto financeiro definido'}</span>
                </article>
            </div>

            <div class="pw-visual-grid">
                <article class="pw-subcard">
                    <div class="pw-subcard-head">
                        <div class="pw-subcard-title">
                            <span class="pw-subcard-icon" style="--card-tone:${donutTone};--card-soft:var(--soft)"><i class="ph-fill ph-chart-donut"></i></span>
                            <div><h3>Uso da sua cota</h3><p>Quanto do limite financeiro já foi usado</p></div>
                        </div>
                        <a class="btn" href="${AW_SIMULATOR_URL}" style="min-height:34px;padding:0 11px;font-size:12px"><i class="ph ph-calculator"></i>Simular</a>
                    </div>
                    <div class="pw-donut-box">
                        <div class="pw-donut-svg-wrap" role="img" aria-label="${hasLimit ? pct(raw) + ' da cota utilizada' : 'Sem limite definido'}">
                            <svg class="pw-donut-svg" viewBox="0 0 140 140">
                                <circle class="pw-donut-track" cx="70" cy="70" r="${radius}" />
                                <circle class="pw-donut-arc" cx="70" cy="70" r="${radius}" stroke="${hasLimit ? donutTone : 'var(--border-strong)'}" stroke-dasharray="${circumference.toFixed(2)}" stroke-dashoffset="${dashOffset.toFixed(2)}" />
                            </svg>
                            <div class="pw-donut-center">
                                <strong>${hasLimit ? pct(raw) : 'Livre'}</strong>
                                <span>${hasLimit ? 'utilizado' : 'sem teto'}</span>
                            </div>
                        </div>
                        <div class="pw-donut-legend">
                            <div class="pw-legend-row"><i class="pw-legend-dot" style="background:var(--border-strong)"></i><span>Limite total</span><strong>${limitTotal !== null ? money(limitTotal) : 'Sem limite'}</strong></div>
                            <div class="pw-legend-row"><i class="pw-legend-dot" style="background:${donutTone}"></i><span>Comprometido</span><strong>${money(committed)}</strong></div>
                            <div class="pw-legend-row"><i class="pw-legend-dot" style="background:var(--green)"></i><span>Saldo restante</span><strong>${available !== null ? money(available) : 'Livre'}</strong></div>
                        </div>
                    </div>
                </article>

                <article class="pw-subcard">
                    <div class="pw-subcard-head">
                        <div class="pw-subcard-title">
                            <span class="pw-subcard-icon" style="--card-tone:var(--blue);--card-soft:var(--blue-soft)"><i class="ph-fill ph-chart-bar"></i></span>
                            <div><h3>Para onde vai seu valor</h3><p>Comparativo entre bruto, ajustes, líquido e pago</p></div>
                        </div>
                    </div>
                    <div class="pw-flow-list">
                        <div class="pw-flow-row">
                            <div class="pw-flow-meta"><span>Bruto confirmado</span><span class="pw-flow-value">${money(gross)}</span></div>
                            <div class="pw-flow-track"><span class="pw-flow-fill" style="--bar-tone:var(--blue);width:${((gross / chartMax) * 100).toFixed(1)}%"></span></div>
                        </div>
                        ${adjValue > 0.005 ? `<div class="pw-flow-row">
                            <div class="pw-flow-meta"><span>${adjustment > 0.005 ? 'Acréscimos e ajustes' : 'Taxas e descontos'} (${pct2(data.effective_fee_percentage)})</span><span class="pw-flow-value">${adjSignal}${money(adjValue)}</span></div>
                            <div class="pw-flow-track"><span class="pw-flow-fill" style="--bar-tone:var(--amber);width:${Math.max(3, (adjValue / chartMax) * 100).toFixed(1)}%"></span></div>
                        </div>` : ''}
                        <div class="pw-flow-row">
                            <div class="pw-flow-meta"><span>Valor líquido das entregas</span><span class="pw-flow-value">${money(net)}</span></div>
                            <div class="pw-flow-track"><span class="pw-flow-fill" style="--bar-tone:var(--purple);width:${((net / chartMax) * 100).toFixed(1)}%"></span></div>
                        </div>
                        <div class="pw-flow-row">
                            <div class="pw-flow-meta"><span>Valor pago</span><span class="pw-flow-value">${money(paid)}</span></div>
                            <div class="pw-flow-track"><span class="pw-flow-fill" style="--bar-tone:var(--green);width:${((paid / chartMax) * 100).toFixed(1)}%"></span></div>
                        </div>
                        ${receivable > 0.005 ? `<div class="pw-flow-row">
                            <div class="pw-flow-meta"><span>Ainda a receber</span><span class="pw-flow-value">${money(receivable)}</span></div>
                            <div class="pw-flow-track"><span class="pw-flow-fill" style="--bar-tone:var(--cyan);width:${((receivable / chartMax) * 100).toFixed(1)}%"></span></div>
                        </div>` : ''}
                    </div>
                    <div class="pw-received-strip">
                        <div class="pw-received-strip-meta"><span>Progresso de recebimento do líquido</span><strong>${pct(receivedPct)} pago</strong></div>
                        <div class="pw-flow-track"><span class="pw-flow-fill" style="--bar-tone:var(--green);width:${receivedPct.toFixed(1)}%"></span></div>
                    </div>
                </article>
            </div>

            <article class="pw-subcard">
                <div class="pw-subcard-head">
                    <div class="pw-subcard-title">
                        <span class="pw-subcard-icon" style="--card-tone:var(--green-strong);--card-soft:var(--green-soft)"><i class="ph-fill ph-trend-up"></i></span>
                        <div><h3>Gráficos das suas entregas</h3><p>Toque em um mês, produto ou destino para ver os detalhes</p></div>
                    </div>
                </div>
                <div class="pw-chart-tabs" role="tablist" aria-label="Tipo de gráfico">
                    <button type="button" class="pw-chart-tab ${state.chartMode === 'monthly' ? 'is-active' : ''}" data-pw-chart="monthly" role="tab" aria-selected="${state.chartMode === 'monthly' ? 'true' : 'false'}" onclick="awSetChartMode('monthly')"><i class="ph ph-chart-line-up"></i>Evolução mensal</button>
                    <button type="button" class="pw-chart-tab ${state.chartMode === 'products' ? 'is-active' : ''}" data-pw-chart="products" role="tab" aria-selected="${state.chartMode === 'products' ? 'true' : 'false'}" onclick="awSetChartMode('products')"><i class="ph ph-package"></i>Top produtos</button>
                    <button type="button" class="pw-chart-tab ${state.chartMode === 'destinations' ? 'is-active' : ''}" data-pw-chart="destinations" role="tab" aria-selected="${state.chartMode === 'destinations' ? 'true' : 'false'}" onclick="awSetChartMode('destinations')"><i class="ph ph-map-pin"></i>Entregas por destino</button>
                </div>
                <div class="pw-chart-stage" id="pw-chart-stage"></div>
                <div class="pw-chart-detail" id="pw-chart-detail" hidden></div>
            </article>

            <article class="pw-subcard pw-subcard--soft">
                <div class="pw-subcard-head" style="margin-bottom:10px">
                    <div class="pw-subcard-title">
                        <span class="pw-subcard-icon" style="--card-tone:var(--pw-brand);--card-soft:var(--surface)"><i class="ph-fill ph-list-numbers"></i></span>
                        <div><h3>Entenda o cálculo do seu valor</h3><p>Resumo passo a passo do que entra e do que é descontado</p></div>
                    </div>
                </div>
                <div class="metric-table">
                    ${metric('var(--purple)', 'var(--purple-soft)', 'ph-gauge', 'Cota comprometida', 'Valor bruto das entregas com destino confirmado', money(committed))}
                    ${hasLimit ? metric('var(--green-strong)', 'var(--green-soft)', 'ph-wallet', 'Saldo da cota', 'Valor bruto ainda disponível neste projeto', money(available)) : ''}
                    ${metric('var(--blue)', 'var(--blue-soft)', 'ph-coins', 'Entregas confirmadas', 'Valor bruto antes dos ajustes aplicados', money(gross))}
                    <div class="metric-row" style="--metric-tone:var(--amber);--metric-soft:var(--amber-soft)"><span class="metric-icon"><i class="ph-fill ph-percent"></i></span><div class="metric-copy"><span>${adjustment > 0.005 ? 'Acréscimos e ajustes' : 'Taxas e descontos'}</span><strong>${pct2(data.effective_fee_percentage)} efetivos sobre o bruto</strong></div><span class="metric-value">${adjSignal}${money(adjValue)}</span>${breakdownHtml}</div>
                    ${metric('var(--purple)', 'var(--purple-soft)', 'ph-receipt', 'Valor líquido das entregas', 'Resultado final após taxas e descontos', money(net))}
                    ${metric('var(--green-strong)', 'var(--green-soft)', 'ph-check-circle', 'Valor pago', 'Total de pagamentos já registrados', money(paid))}
                    ${data.project?.payment_forecast ? metric('var(--cyan)', 'var(--cyan-soft)', 'ph-calendar-check', 'Previsão de pagamento', data.project.payment_forecast_note || 'Data estimada pelo projeto', esc(data.project.payment_forecast)) : ''}
                </div>
            </article>

            <div class="pw-quick-links" aria-label="Atalhos rápidos do projeto">
                <button type="button" class="pw-quick-link" style="--ql-tone:var(--purple)" onclick="awSetSection('limits')"><i class="ph-fill ph-gauge"></i><div><strong>Ver limites</strong><span>${Number(counts.limits || 0)} produto(s)</span></div></button>
                <button type="button" class="pw-quick-link" style="--ql-tone:var(--amber)" onclick="awSetSection('deliveries')"><i class="ph-fill ph-package"></i><div><strong>Minhas entregas</strong><span>${Number(counts.deliveries || 0)} registro(s)</span></div></button>
                <button type="button" class="pw-quick-link" style="--ql-tone:var(--blue)" onclick="awSetSection('receipts')"><i class="ph-fill ph-receipt"></i><div><strong>Comprovantes</strong><span>${Number(counts.receipts || 0)} vigente(s)</span></div></button>
                <button type="button" class="pw-quick-link" style="--ql-tone:var(--green-strong)" onclick="awSetSection('payments')"><i class="ph-fill ph-wallet"></i><div><strong>Pagamentos</strong><span>${Number(counts.payments || 0)} pago(s)</span></div></button>
            </div>
        </div></section>`;

        renderAnalyticsBody();
    }

    function metric(tone, soft, icon, label, help, value) {
        return `<div class="metric-row" style="--metric-tone:${tone};--metric-soft:${soft}"><span class="metric-icon"><i class="ph-fill ${icon}"></i></span><div class="metric-copy"><span>${esc(label)}</span><strong>${esc(help)}</strong></div><span class="metric-value">${value}</span></div>`;
    }

    /* ==================== Limites com Gráfico e Filtro Local ==================== */
    function renderLimitsRows() {
        const listHost = document.getElementById('pw-limits-list-host');
        if (!listHost) return;
        const products = state.limitsData?.products || [];
        const term = state.limitsSearch.trim().toLocaleLowerCase('pt-BR');
        const filtered = products.filter(p => {
            const name = String(p.product || p.product_name || '').toLocaleLowerCase('pt-BR');
            if (term && !name.includes(term)) return false;
            const max = p.maximum_quantity ?? p.associate_limit ?? p.project_limit;
            const has = max !== null && max !== undefined;
            const delivered = Number(p.delivered_quantity ?? p.associate_delivered ?? 0);
            const raw = p.percent ?? p.limit_percent ?? (Number(max) > 0 ? delivered / Number(max) * 100 : 0);
            if (state.limitsFilter === 'available') return !has || Number(raw) < 80;
            if (state.limitsFilter === 'warning') return has && Number(raw) >= 80 && Number(raw) < 100;
            if (state.limitsFilter === 'full') return has && Number(raw) >= 100;
            return true;
        });

        const rows = filtered.map(p => {
            const name = p.product || p.product_name || 'Produto', unit = p.unit || p.product_unit || '';
            const max = p.maximum_quantity ?? p.associate_limit ?? p.project_limit;
            const delivered = Number(p.delivered_quantity ?? p.associate_delivered ?? 0);
            const remaining = p.remaining_quantity ?? p.associate_remaining ?? p.project_remaining;
            const raw = p.percent ?? p.limit_percent ?? (Number(max) > 0 ? delivered / Number(max) * 100 : 0);
            const price = Number(p.reference_unit_price ?? p.unit_price ?? 0), has = max !== null && max !== undefined;
            return `<div class="table-row ${toneClass(raw)}">
                <div class="table-cell product-wide" data-label="Produto"><div class="product-cell"><span class="product-icon">${campoProductImage(p, 26)}</span><div class="product-copy"><strong>${esc(name)}</strong><span>${esc(unit || 'Unidade não informada')}</span></div></div></div>
                <div class="table-cell value" data-label="Preço">${price > 0 ? money(price) : '—'}</div>
                <div class="table-cell value" data-label="Entregue">${qty(delivered)} ${esc(unit)}</div>
                <div class="table-cell value limit-col" data-label="Limite">${has ? `${qty(max)} ${esc(unit)}` : 'Sem limite'}</div>
                <div class="table-cell value" data-label="Disponível">${has ? `${qty(Math.max(0, Number(remaining || 0)))} ${esc(unit)}` : 'Livre'}</div>
                <div class="table-cell progress-cell" data-label="Uso">${has ? `<div class="tiny-progress"><span style="width:${clamp(raw)}%"></span></div><div class="progress-caption"><span>${pct(raw)}</span><span>${Number(raw) >= 100 ? 'Atingido' : Number(raw) >= 80 ? 'Atenção' : 'Disponível'}</span></div>` : '<span class="status-badge approved">Sem limite</span>'}</div>
            </div>`;
        }).join('');

        listHost.innerHTML = rows
            ? `<div class="data-table limits-table"><div class="table-head"><span>Produto</span><span>Preço</span><span>Entregue</span><span class="limit-col">Limite</span><span>Disponível</span><span>Uso</span></div>${rows}</div>`
            : empty('Nenhum produto neste filtro', 'Limpe a busca ou selecione outra situação.', 'ph-package');
    }

    window.awLimitsFilter = filter => {
        state.limitsFilter = filter;
        document.querySelectorAll('[data-limit-filter]').forEach(btn => {
            btn.classList.toggle('is-active', btn.dataset.limitFilter === filter);
        });
        renderLimitsRows();
    };
    window.awLimitsSearch = val => {
        state.limitsSearch = val || '';
        renderLimitsRows();
    };

    function renderLimits(data) {
        state.limitsData = data;
        const s = data.summary || {}, products = data.products || [];
        const financialPercent = s.financial_limit === null ? 0 : (Number(s.financial_limit) > 0 ? Number(s.financial_consumed || 0) / Number(s.financial_limit) * 100 : 0);

        const withLimit = products
            .filter(p => (p.maximum_quantity ?? p.associate_limit ?? p.project_limit) !== null && (p.maximum_quantity ?? p.associate_limit ?? p.project_limit) !== undefined)
            .map(p => {
                const max = Number(p.maximum_quantity ?? p.associate_limit ?? p.project_limit ?? 0);
                const del = Number(p.delivered_quantity ?? p.associate_delivered ?? 0);
                const raw = Number(p.percent ?? p.limit_percent ?? (max > 0 ? (del / max) * 100 : 0));
                return { ...p, _max: max, _del: del, _raw: raw };
            })
            .sort((a, b) => b._raw - a._raw)
            .slice(0, 6);

        const topChartHtml = withLimit.length ? `<article class="pw-subcard pw-subcard--soft">
            <div class="pw-subcard-head" style="margin-bottom:10px">
                <div class="pw-subcard-title">
                    <span class="pw-subcard-icon" style="--card-tone:var(--purple);--card-soft:var(--purple-soft)"><i class="ph-fill ph-chart-bar-horizontal"></i></span>
                    <div><h3>Produtos com maior uso da cota</h3><p>Acompanhe rapidamente os itens mais próximos do limite</p></div>
                </div>
            </div>
            <div class="pw-flow-list">
                ${withLimit.map(p => {
                    const color = p._raw >= 100 ? 'var(--red)' : p._raw >= 80 ? 'var(--amber)' : 'var(--green)';
                    return `<div class="pw-flow-row">
                        <div class="pw-flow-meta"><span>${esc(p.product || p.product_name || 'Produto')} (${qty(p._del)} / ${qty(p._max)} ${esc(p.unit || p.product_unit || '')})</span><span class="pw-flow-value" style="color:${color}">${pct(p._raw)}</span></div>
                        <div class="pw-flow-track" style="background:var(--surface)"><span class="pw-flow-fill" style="--bar-tone:${color};width:${clamp(p._raw).toFixed(1)}%"></span></div>
                    </div>`;
                }).join('')}
            </div>
        </article>` : '';

        root.innerHTML = `<section class="section-shell">${sectionHead(`${products.length} ${products.length === 1 ? 'produto' : 'produtos'}`, 'limits')}<div class="section-body">
            <div class="kpis">
                <article class="kpi purple"><span>Limite financeiro</span><strong>${s.financial_limit === null ? 'Sem limite' : money(s.financial_limit)}</strong></article>
                <article class="kpi amber"><span>Utilizado</span><strong>${money(s.financial_consumed)}</strong></article>
                <article class="kpi green"><span>Disponível</span><strong>${s.financial_remaining === null ? 'Sem limite' : money(s.financial_remaining)}</strong></article>
                <article class="kpi"><span>Uso da cota</span><strong>${s.financial_limit === null ? 'Livre' : pct(financialPercent)}</strong></article>
            </div>
            ${topChartHtml}
            ${products.length ? `<div class="filterbar single"><div class="searchbox"><i class="ph ph-magnifying-glass"></i><input class="filter-input" type="search" value="${esc(state.limitsSearch)}" placeholder="Filtrar produto por nome..." oninput="awLimitsSearch(this.value)"></div></div>
            <div class="pw-chip-row">
                <button type="button" class="pw-chip-btn ${state.limitsFilter === 'all' ? 'is-active' : ''}" data-limit-filter="all" onclick="awLimitsFilter('all')">Todos (${products.length})</button>
                <button type="button" class="pw-chip-btn ${state.limitsFilter === 'available' ? 'is-active' : ''}" data-limit-filter="available" onclick="awLimitsFilter('available')">Disponíveis</button>
                <button type="button" class="pw-chip-btn ${state.limitsFilter === 'warning' ? 'is-active' : ''}" data-limit-filter="warning" onclick="awLimitsFilter('warning')">Perto do limite</button>
                <button type="button" class="pw-chip-btn ${state.limitsFilter === 'full' ? 'is-active' : ''}" data-limit-filter="full" onclick="awLimitsFilter('full')">Atingidos</button>
            </div>` : ''}
            <div id="pw-limits-list-host"></div>
        </div></section>`;
        renderLimitsRows();
    }

    function priceTools() {
        return `<div class="filterbar single"><div class="searchbox"><i class="ph ph-magnifying-glass"></i><input class="filter-input" id="aw-search" type="search" value="${esc(state.filters.prices.search || '')}" placeholder="Buscar produto ou cliente..." autocomplete="off" oninput="awDebounce()"></div></div>`;
    }

    function renderPrices(data) {
        const records = data.data || [];
        const rows = records.map(item => {
            const dests = item.destinations || [];
            const maxPrice = Math.max(...dests.map(d => Number(d.price || 0)), 1);
            const hasSpread = dests.length > 1 && new Set(dests.map(d => Number(d.price || 0).toFixed(2))).size > 1;
            return `<article class="price-card">
                <div class="price-head">
                    <div class="price-product">
                        <span class="price-product-thumb">${campoProductImage(item, 26)}</span>
                        <div class="price-product-copy">
                            <strong>${esc(item.product_name)}</strong>
                            <span>${esc(item.unit || 'un')} · ${Number(item.destination_count || dests.length || 0)} destino(s)</span>
                        </div>
                    </div>
                    <div class="price-range">${esc(item.price_label)}</div>
                </div>
                <div>${dests.map(d => {
                    const p = Number(d.price || 0);
                    const isBest = hasSpread && Math.abs(p - maxPrice) < 0.005;
                    const barW = Math.max(8, (p / maxPrice) * 100);
                    return `<div class="price-destination ${isBest ? 'is-best' : ''}">
                        <div class="price-dest-top">
                            <span>${esc(d.customer)}${d.price_table ? ` <small>· ${esc(d.price_table)}</small>` : ''}${isBest ? '<span class="price-best-badge"><i class="ph-fill ph-star"></i>Maior preço</span>' : ''}</span>
                            <strong>${money(p)}</strong>
                        </div>
                        ${hasSpread ? `<div class="price-bar-track"><span class="price-bar-fill" style="width:${barW.toFixed(1)}%"></span></div>` : ''}
                    </div>`;
                }).join('')}</div>
            </article>`;
        }).join('');
        root.innerHTML = `<section class="section-shell">${sectionHead(`${Number(data.total || 0)} ${Number(data.total || 0) === 1 ? 'produto' : 'produtos'}`, 'prices')}<div class="section-body">${priceTools()}${rows ? `<div class="price-list">${rows}</div>` : empty('Nenhum preço encontrado', 'Não há produto com preço para os clientes e filtros selecionados.', 'ph-tag')}${pager(data)}</div></section>`;
    }

    function simProduct(id) { return state.simulator.products.find(p => Number(p.product_id) === Number(id)); }
    function defaultDestination(product) { return [...(product?.destinations || [])].filter(d => Number(d.price || 0) > 0).sort((a, b) => Number(b.price) - Number(a.price))[0] || null; }
    function rowDestination(row, product) { return (product?.destinations || []).find(d => Number(d.customer_id) === Number(row.destinationId)) || defaultDestination(product); }
    function simInit() { state.simulator.rows = []; state.simulator.initialized = true; }
    function simTotals() {
        const rows = state.simulator.rows.map(row => { const product = simProduct(row.productId), destination = rowDestination(row, product), price = Number(destination?.price || 0), quantity = Math.max(0, Number(row.quantity || 0)); return { row, product, destination, price, quantity, total: price * quantity }; });
        return { rows, total: rows.reduce((s, i) => s + i.total, 0) };
    }

    function pickerItems() {
        const search = state.simulator.pickerSearch.trim().toLocaleLowerCase('pt-BR');
        const selected = new Set(state.simulator.rows.map(r => Number(r.productId)));
        const products = state.simulator.products.filter(p => !search || `${p.product_name} ${p.unit}`.toLocaleLowerCase('pt-BR').includes(search));
        if (!products.length) return empty('Nenhum produto encontrado', 'Tente outro termo.', 'ph-magnifying-glass');
        const button = p => `<button type="button" class="sim-picker-item" onclick="awSimAdd(${Number(p.product_id)})" ${selected.has(Number(p.product_id)) ? 'disabled' : ''}>${campoProductImage(p, 26)}<span style="min-width:0"><strong>${esc(p.product_name)}</strong><small>${p.delivery_enabled ? 'Liberado · ' : ''}${esc(p.price_label)} · ${esc(p.unit || 'un')}</small></span></button>`;
        const group = (title, text, items) => items.length ? `<div class="sim-picker-group"><div class="sim-picker-group-head"><strong>${title}</strong><span>${text}</span></div><div class="sim-picker-list">${items.map(button).join('')}</div></div>` : '';
        return group('Produtos liberados para entrega', 'Têm demanda ou cota configurada para este projeto.', products.filter(p => p.delivery_enabled).slice(0, 12)) + group('Outros produtos para simular', 'Servem para comparar cenários.', products.filter(p => !p.delivery_enabled).slice(0, search ? 18 : 12));
    }

    function simRow(item) {
        const { row, product, destination, price, quantity, total } = item; if (!product || !destination) return '';
        const options = (product.destinations || []).map(o => `<option value="${Number(o.customer_id)}" ${Number(o.customer_id) === Number(destination.customer_id) ? 'selected' : ''}>${esc(o.customer)} · ${money(o.price)}</option>`).join('');
        const remaining = product.remaining_quantity;
        const exceeds = product.configured && remaining !== null && remaining !== undefined && quantity > Number(remaining) + 0.0005;
        return `<article class="sim-row"><div class="sim-product"><span class="sim-product-icon">${campoProductImage(product, 26)}</span><div class="sim-product-copy"><strong>${esc(product.product_name)}</strong><span>${esc(product.unit || 'un')} · ${money(price)} por ${esc(product.unit || 'un')}</span>${product.delivery_enabled ? '<span class="sim-tag">Liberado para entrega</span>' : '<span class="sim-tag extra">Somente simulação</span>'}</div></div>
        <div class="sim-field"><label>Preço e destino</label><select class="sim-control" onchange="awSimDestinationChange(${Number(product.product_id)},this.value)" ${product.destinations.length === 1 ? 'disabled' : ''}>${options}</select></div>
        <div class="sim-field"><label>Quantidade (${esc(product.unit || 'un')})</label><div class="sim-qty"><input class="sim-control" id="sim-quantity-${Number(product.product_id)}" type="number" min="0" step="0.001" inputmode="decimal" value="${quantity > 0 ? quantity : ''}" oninput="awSimQuantity(${Number(product.product_id)},this.value)"><button type="button" class="sim-fill" onclick="awSimFill(${Number(product.product_id)})">Completar</button></div></div>
        <div><span class="sim-total" id="sim-total-${Number(product.product_id)}">${money(total)}</span><button type="button" class="sim-remove" onclick="awSimRemove(${Number(product.product_id)})" aria-label="Remover"><i class="ph ph-trash"></i></button></div>
        <div class="sim-note ${exceeds ? 'warning' : ''}" id="sim-note-${Number(product.product_id)}">${exceeds ? `Acima dos ${qty(remaining)} ${esc(product.unit || '')} disponíveis.` : (product.configured && remaining !== null ? `${qty(remaining)} ${esc(product.unit || '')} disponíveis na configuração atual.` : 'Produto sem cota configurada: use apenas para comparar um cenário.')}</div></article>`;
    }

    function renderSimulator(data) {
        const s = state.simulator;
        s.products = data.products || [];
        s.summary = data.summary || {};
        s.catalogTruncated = !!data.catalog_truncated;
        s.deliveryEnabledTotal = Number(data.delivery_enabled_total ?? s.deliveryEnabledTotal ?? 0);
        if (!s.initialized) simInit(); else s.rows = s.rows.filter(r => simProduct(r.productId));
        const totals = simTotals(), available = s.summary.financial_remaining, remaining = available === null ? null : Number(available || 0) - totals.total, percent = available && Number(available) > 0 ? Math.min(100, totals.total / Number(available) * 100) : 0;
        root.innerHTML = `<section class="section-shell">${sectionHead(`${s.rows.length} produto(s)`, 'simulator')}<div class="section-body">
            <div class="sim-summary ${remaining !== null && remaining < -0.005 ? 'is-over' : ''}" id="simulation-summary">
                <div class="sim-kpi"><span>Disponível</span><strong>${available === null ? 'Sem limite' : money(available)}</strong></div>
                <div class="sim-kpi"><span>Total simulado</span><strong id="simulation-total">${money(totals.total)}</strong></div>
                <div class="sim-kpi emphasis"><span id="simulation-balance-label">${remaining !== null && remaining < 0 ? 'Valor excedente' : 'Saldo após simulação'}</span><strong id="simulation-balance">${remaining === null ? 'Livre' : money(Math.abs(remaining))}</strong></div>
                <div class="sim-progress"><span id="simulation-progress" style="width:${percent}%"></span></div>
            </div>
            <div class="sim-actions"><span class="sim-hint">${s.deliveryEnabledTotal} produto(s) liberado(s) para entrega</span><button type="button" class="btn primary" onclick="awSimTogglePicker()"><i class="ph ph-plus"></i>Escolher produto</button><a class="btn" href="${AW_SIMULATOR_URL}"><i class="ph ph-arrow-square-out"></i>Abrir completo</a>${s.rows.length ? '<button type="button" class="btn" onclick="awSimReset()"><i class="ph ph-arrow-counter-clockwise"></i>Recomeçar</button>' : ''}</div>
            <div class="sim-picker" id="simulation-picker" ${s.pickerOpen ? '' : 'hidden'}><div class="searchbox"><i class="ph ph-magnifying-glass"></i><input class="filter-input" type="search" value="${esc(s.pickerSearch)}" placeholder="Buscar produto para simular..." oninput="awSimSearch(this.value)"></div><div id="simulation-picker-list">${pickerItems()}</div></div>
            ${totals.rows.length ? `<div class="sim-list">${totals.rows.map(simRow).join('')}</div>` : empty('Escolha um produto', 'Comece pelos produtos liberados ou compare outro item da tabela de preços.', 'ph-calculator')}
            ${s.catalogTruncated ? '<div class="pw-strip-chip"><i class="ph-fill ph-info"></i> O catálogo é grande: os primeiros 250 produtos estão disponíveis aqui.</div>' : ''}
        </div></section>`;
    }

    function simUpdate() {
        const totals = simTotals(), available = state.simulator.summary.financial_remaining, remaining = available === null ? null : Number(available || 0) - totals.total;
        document.getElementById('simulation-summary')?.classList.toggle('is-over', remaining !== null && remaining < -0.005);
        const t = document.getElementById('simulation-total'); if (t) t.textContent = money(totals.total);
        const b = document.getElementById('simulation-balance'); if (b) b.textContent = remaining === null ? 'Livre' : money(Math.abs(remaining));
        const l = document.getElementById('simulation-balance-label'); if (l) l.textContent = remaining !== null && remaining < 0 ? 'Valor excedente' : 'Saldo após simulação';
        const p = document.getElementById('simulation-progress'); if (p) p.style.width = `${available && Number(available) > 0 ? Math.min(100, totals.total / Number(available) * 100) : 0}%`;
        totals.rows.forEach(item => {
            const total = document.getElementById(`sim-total-${item.row.productId}`); if (total) total.textContent = money(item.total);
            const note = document.getElementById(`sim-note-${item.row.productId}`), r = item.product?.remaining_quantity;
            const exceeds = item.product?.configured && r !== null && r !== undefined && item.quantity > Number(r) + 0.0005;
            if (note) { note.classList.toggle('warning', exceeds); note.textContent = exceeds ? `Acima dos ${qty(r)} ${item.product.unit || ''} disponíveis.` : (item.product?.configured && r !== null ? `${qty(r)} ${item.product.unit || ''} disponíveis na configuração atual.` : 'Produto sem cota configurada: use apenas para comparar um cenário.'); }
        });
    }

    window.awSimQuantity = (id, value) => { const row = state.simulator.rows.find(r => Number(r.productId) === Number(id)); if (!row) return; row.quantity = value === '' ? 0 : Math.max(0, Number(String(value).replace(',', '.')) || 0); simUpdate(); };
    window.awSimDestinationChange = (id, destinationId) => { const row = state.simulator.rows.find(r => Number(r.productId) === Number(id)); if (!row) return; row.destinationId = Number(destinationId); renderSimulator({ products: state.simulator.products, summary: state.simulator.summary, catalog_truncated: state.simulator.catalogTruncated, delivery_enabled_total: state.simulator.deliveryEnabledTotal }); };
    window.awSimFill = id => { const totals = simTotals(), current = totals.rows.find(i => Number(i.row.productId) === Number(id)), available = state.simulator.summary.financial_remaining; if (!current || current.price <= 0 || available === null) return; const others = totals.total - current.total; let q = Math.max(0, (Number(available) - others) / current.price); if (current.product.configured && current.product.remaining_quantity !== null) q = Math.min(q, Number(current.product.remaining_quantity)); current.row.quantity = Math.floor(q * 1000) / 1000; const input = document.getElementById(`sim-quantity-${id}`); if (input) input.value = current.row.quantity > 0 ? current.row.quantity : ''; simUpdate(); };
    window.awSimAdd = id => { if (state.simulator.rows.some(r => Number(r.productId) === Number(id))) return; const product = simProduct(id), destination = defaultDestination(product); if (!product || !destination) return; state.simulator.rows.push({ productId: Number(id), destinationId: Number(destination.customer_id), quantity: 0 }); state.simulator.pickerOpen = false; renderSimulator({ products: state.simulator.products, summary: state.simulator.summary, catalog_truncated: state.simulator.catalogTruncated, delivery_enabled_total: state.simulator.deliveryEnabledTotal }); };
    window.awSimRemove = id => { state.simulator.rows = state.simulator.rows.filter(r => Number(r.productId) !== Number(id)); renderSimulator({ products: state.simulator.products, summary: state.simulator.summary, catalog_truncated: state.simulator.catalogTruncated, delivery_enabled_total: state.simulator.deliveryEnabledTotal }); };
    window.awSimTogglePicker = () => { state.simulator.pickerOpen = !state.simulator.pickerOpen; const p = document.getElementById('simulation-picker'); if (p) p.hidden = !state.simulator.pickerOpen; if (state.simulator.pickerOpen) p?.querySelector('input')?.focus(); };
    window.awSimSearch = value => { state.simulator.pickerSearch = value || ''; const list = document.getElementById('simulation-picker-list'); if (list) list.innerHTML = pickerItems(); };
    window.awSimReset = () => { state.simulator.initialized = false; state.simulator.pickerOpen = false; state.simulator.pickerSearch = ''; simInit(); renderSimulator({ products: state.simulator.products, summary: state.simulator.summary, catalog_truncated: state.simulator.catalogTruncated, delivery_enabled_total: state.simulator.deliveryEnabledTotal }); };

    function tools(section) {
        const f = state.filters[section] || { search: '', status: '' };
        const placeholder = section === 'distributions' ? 'Buscar produto ou cliente...' : 'Buscar produto...';
        return `<div class="filterbar"><div class="searchbox"><i class="ph ph-magnifying-glass"></i><input class="filter-input" id="aw-search" type="search" value="${esc(f.search)}" placeholder="${placeholder}" oninput="awDebounce()"></div><select class="filter-select" id="aw-status" onchange="awApplyFilters()">
            <option value="" ${f.status === '' ? 'selected' : ''}>Todos os status</option><option value="pending" ${f.status === 'pending' ? 'selected' : ''}>Pendentes</option><option value="approved" ${f.status === 'approved' ? 'selected' : ''}>Aprovadas</option><option value="rejected" ${f.status === 'rejected' ? 'selected' : ''}>Rejeitadas</option><option value="cancelled" ${f.status === 'cancelled' ? 'selected' : ''}>Canceladas</option>
        </select></div>`;
    }

    function pager(data) {
        const current = Number(data.current_page || 1), last = Number(data.last_page || 1); if (last <= 1) return '';
        return `<div class="pager"><button class="pager-btn" type="button" ${current <= 1 ? 'disabled' : ''} onclick="awGo(${current - 1})"><i class="ph ph-caret-left"></i>Anterior</button><span class="pager-label">Página ${current} de ${last}</span><button class="pager-btn" type="button" ${current >= last ? 'disabled' : ''} onclick="awGo(${current + 1})">Próxima<i class="ph ph-caret-right"></i></button></div>`;
    }

    function renderDeliveries(data) {
        const records = data.data || [];
        const pageNet = records.reduce((s, r) => s + Number(r.net || 0), 0);
        const pagePending = records.filter(r => Number(r.remaining || 0) > 0).length;
        const strip = records.length ? `<div class="pw-page-strip">
            <span class="pw-strip-chip"><i class="ph ph-list-checks"></i> Nesta página: <strong>${records.length}</strong> entrega(s)</span>
            <span class="pw-strip-chip"><i class="ph ph-wallet"></i> Líquido listado: <strong>${money(pageNet)}</strong></span>
            ${pagePending > 0 ? `<span class="pw-strip-chip"><i class="ph ph-clock-countdown"></i> Aguardando destino: <strong>${pagePending}</strong></span>` : ''}
        </div>` : '';
        const rows = records.map(item => {
            const totalQ = Math.max(Number(item.quantity || 0), 0);
            const distQ = Math.max(Number(item.distributed || 0), 0);
            const distPct = totalQ > 0 ? clamp((distQ / totalQ) * 100) : 0;
            const remaining = Number(item.remaining || 0), note = String(item.notes || '').trim(), reject = String(item.rejection_reason || '').trim();
            const tone = statusCategory(item.status);
            return `<article class="record-card status-${tone}">
                <header class="record-head"><span class="record-icon">${campoProductImage({ product_name: item.product }, 26)}</span><div class="record-title"><strong>${esc(item.product || 'Produto')}</strong><span>${esc(item.quality || 'Qualidade não informada')}</span></div><span class="record-date">${esc(item.date || '-')}</span></header>
                <div class="record-body">
                    <div class="record-stat"><span>Situação</span><strong>${badge(item.status, item.status_label)}</strong></div>
                    <div class="record-stat"><span>Quantidade entregue</span><strong>${qty(item.quantity)} ${esc(item.unit)}</strong></div>
                    <div class="record-stat"><span>Com destino</span><strong>${qty(item.distributed)} ${esc(item.unit)}</strong></div>
                    <div class="record-stat emphasis"><span>Valor líquido</span><strong>${Number(item.distribution_count || 0) > 0 ? money(item.net) : 'Aguardando destino'}</strong></div>
                </div>
                <div class="record-progress">
                    <div class="record-progress-meta"><span>Progresso de destinação</span><span>${pct(distPct)}</span></div>
                    <div class="tiny-progress"><span style="width:${distPct.toFixed(1)}%;background:${distPct >= 99.9 ? 'var(--green)' : 'var(--amber)'}"></span></div>
                </div>
                <footer class="record-foot">${remaining > 0 ? `<span class="status-badge pending">${qty(remaining)} ${esc(item.unit)} sem destino</span>` : '<span class="status-badge approved"><i class="ph ph-check"></i>Totalmente destinada</span>'}${note ? `<button type="button" class="note-btn" data-aw-note="${esc(note)}" data-aw-note-title="Observações da entrega" data-aw-note-meta="${esc(`${item.product || 'Produto'} · ${item.date || ''}`)}"><i class="ph ph-note"></i>Observações</button>` : ''}${reject ? `<button type="button" class="note-btn" data-aw-note="${esc(reject)}" data-aw-note-title="Avaliação de qualidade" data-aw-note-meta="${esc(`${item.product || 'Produto'} · ${item.date || ''}`)}"><i class="ph ph-warning-circle"></i>Avaliação</button>` : ''}</footer>
            </article>`;
        }).join('');
        root.innerHTML = `<section class="section-shell">${sectionHead(`${Number(data.total || records.length)} ${Number(data.total || records.length) === 1 ? 'registro' : 'registros'}`, 'deliveries')}<div class="section-body">${tools('deliveries')}${strip}${rows ? `<div class="record-grid">${rows}</div>` : empty('Nenhuma entrega encontrada', 'Ajuste os filtros ou aguarde novas entregas.', 'ph-package')}${pager(data)}</div></section>`;
    }

    function renderDistributions(data) {
        const records = data.data || [];
        const pageGross = records.reduce((s, r) => s + Number(r.gross || 0), 0);
        const strip = records.length ? `<div class="pw-page-strip">
            <span class="pw-strip-chip"><i class="ph ph-map-pin"></i> Nesta página: <strong>${records.length}</strong> destino(s)</span>
            <span class="pw-strip-chip"><i class="ph ph-coins"></i> Valor bruto listado: <strong>${money(pageGross)}</strong></span>
        </div>` : '';
        const rows = records.map(item => `<article class="record-card distribution">
            <header class="record-head"><span class="record-icon"><i class="ph-fill ph-map-pin"></i></span><div class="record-title"><strong>${esc(item.product || 'Produto')}</strong><span>${esc(item.customer || 'Destino não informado')}</span></div><span class="record-date">${esc(item.date || '-')}</span></header>
            <div class="record-body">
                <div class="record-stat"><span>Quantidade destinada</span><strong>${qty(item.quantity)} ${esc(item.unit)}</strong></div>
                <div class="record-stat"><span>Preço unitário</span><strong>${money(item.unit_price)}</strong></div>
                <div class="record-stat emphasis"><span>Valor bruto</span><strong>${money(item.gross)}</strong></div>
                <div class="record-stat"><span>Comprovante</span><strong>${item.receipt ? esc(item.receipt) : 'Pendente'}</strong></div>
            </div>
            <footer class="record-foot">${item.receipt ? `<span class="status-badge approved"><i class="ph ph-receipt"></i>${esc(item.receipt)}</span>` : '<span class="status-badge pending">Pendente de comprovante</span>'}${String(item.notes || '').trim() ? `<button type="button" class="note-btn" data-aw-note="${esc(item.notes)}" data-aw-note-title="Observações da distribuição" data-aw-note-meta="${esc(`${item.product || 'Produto'} · ${item.customer || 'Cliente'} · ${item.date || ''}`)}"><i class="ph ph-note"></i>Observações</button>` : ''}</footer>
        </article>`).join('');
        root.innerHTML = `<section class="section-shell">${sectionHead(`${Number(data.total || records.length)} ${Number(data.total || records.length) === 1 ? 'destino' : 'destinos'}`, 'distributions')}<div class="section-body">${tools('distributions')}${strip}${rows ? `<div class="record-grid">${rows}</div>` : empty('Nenhuma entrega por destino encontrada', 'Ainda não há destinos para os filtros selecionados.', 'ph-map-pin')}${pager(data)}</div></section>`;
    }

    function renderReceipts(data) {
        const records = data.data || [];
        const rows = records.map(item => `<div class="table-row status-${statusCategory(item.status)}">
            <div class="table-cell" data-label="Data"><strong>${esc(item.date || '—')}</strong></div>
            <div class="table-cell product-wide" data-label="Comprovante"><div class="product-cell"><span class="product-icon" style="--row-tone:var(--purple);--row-soft:var(--purple-soft)"><i class="ph-fill ph-receipt"></i></span><div class="product-copy"><strong>${esc(item.number)}</strong><span>${Number(item.distribution_count || 0)} distribuição(ões)</span></div></div></div>
            <div class="table-cell" data-label="Status">${badge(item.status, item.status_label)}</div>
            <div class="table-cell value" data-label="Bruto">${money(item.gross)}</div>
            <div class="table-cell value" data-label="Ajustes">${money(item.fees)}</div>
            <div class="table-cell value" data-label="Líquido">${money(item.net)}</div>
            <div class="table-cell action-col" data-label="Ação">${item.preview_url ? `<a class="btn" data-sgc-pdf href="${esc(item.preview_url)}" target="_blank" rel="noopener"><i class="ph ph-file-pdf"></i>Abrir PDF</a>` : '<span class="status-badge obsolete">Histórico</span>'}</div>
            ${item.current_receipt ? `<div class="receipt-superseded-note"><i class="ph ph-info"></i>Substituído pelo comprovante vigente <strong>${esc(item.current_receipt)}</strong>.</div>` : ''}
        </div>`).join('');
        root.innerHTML = `<section class="section-shell">${sectionHead(`${Number(data.total || records.length)} ${Number(data.total || records.length) === 1 ? 'comprovante' : 'comprovantes'}`, 'receipts')}<div class="section-body">${rows ? `<div class="data-table receipts-table"><div class="table-head"><span>Data</span><span>Comprovante</span><span>Status</span><span>Bruto</span><span>Ajustes</span><span>Líquido</span><span class="action-col">Ação</span></div>${rows}</div>` : empty('Nenhum comprovante ainda', 'Os comprovantes gerados para este projeto aparecerão aqui.', 'ph-receipt')}${pager(data)}</div></section>`;
    }

    function renderPayments(data) {
        const records = data.data || [];
        const pageTotal = records.reduce((s, r) => s + Number(r.amount || 0), 0);
        const strip = records.length ? `<div class="pw-page-strip">
            <span class="pw-strip-chip"><i class="ph ph-check-circle"></i> Total listado nesta página: <strong>${money(pageTotal)}</strong></span>
        </div>` : '';
        const rows = records.map(item => `<div class="table-row">
            <div class="table-cell" data-label="Data"><strong>${esc(item.date || '—')}</strong></div>
            <div class="table-cell product-wide" data-label="Comprovante"><div class="product-cell"><span class="product-icon" style="--row-tone:var(--green-strong);--row-soft:var(--green-soft)"><i class="ph-fill ph-wallet"></i></span><div class="product-copy"><strong>${esc(item.receipt || 'Pagamento')}</strong><span>Pagamento registrado</span></div></div></div>
            <div class="table-cell" data-label="Método"><span class="status-badge status-info">${esc(item.method || 'Não informado')}</span></div>
            <div class="table-cell value" data-label="Valor pago" style="color:var(--green-strong)">${money(item.amount)}</div>
        </div>`).join('');
        root.innerHTML = `<section class="section-shell">${sectionHead(`${Number(data.total || records.length)} ${Number(data.total || records.length) === 1 ? 'pagamento' : 'pagamentos'}`, 'payments')}<div class="section-body">${strip}${rows ? `<div class="data-table payments-table"><div class="table-head"><span>Data</span><span>Comprovante</span><span>Método</span><span>Valor pago</span></div>${rows}</div>` : empty('Nenhum pagamento registrado', 'Os pagamentos vinculados aos comprovantes aparecerão aqui.', 'ph-wallet')}${pager(data)}</div></section>`;
    }

    window.awDebounce = () => { clearTimeout(state.timer); state.timer = setTimeout(() => applyFilters(), 350); };
    function applyFilters() {
        const f = state.filters[state.section]; if (!f) return;
        f.search = document.getElementById('aw-search')?.value || '';
        if (Object.prototype.hasOwnProperty.call(f, 'status')) f.status = document.getElementById('aw-status')?.value || '';
        state.page = 1;
        load();
    }
    window.awApplyFilters = applyFilters;
    window.awGo = page => {
        state.page = Math.max(1, Number(page || 1));
        load();
        document.querySelector('#aw-content')?.scrollIntoView({ behavior: window.matchMedia?.('(prefers-reduced-motion: reduce)').matches ? 'auto' : 'smooth', block: 'start' });
    };

    const initial = location.hash.replace('#', '');
    setSection(sections[initial] ? initial : 'summary', { skipHash: !sections[initial], instant: true });
})();
</script>
@endpush
