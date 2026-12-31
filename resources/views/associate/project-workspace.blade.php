@extends('layouts.campo')

@section('title', $project->title)
@section('page-title', $project->title)
@section('page-subtitle', 'Acompanhe seus valores, entregas, comprovantes e preços neste projeto.')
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

    $hasConfiguredLimits = (bool) ($hasConfiguredLimits ?? false);
@endphp

@section('content')
<x-campo-product-images />
<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/@phosphor-icons/web@2.1.2/src/regular/style.css">
<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/@phosphor-icons/web@2.1.2/src/fill/style.css">

<style>
/* Sinorb Campo — Portal do associado / Projeto de venda (simplificado e responsivo) */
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
    width: min(100%, var(--app-workspace-max, 1760px));
    max-width: 100%;
    min-width: 0;
    gap: clamp(12px, 2vw, 18px);
    margin: 0 auto;
    overflow-x: clip;
    padding-bottom: calc(28px + env(safe-area-inset-bottom, 0px));
    color: var(--text);
}
.project-workspace *, .project-workspace *::before, .project-workspace *::after,
.info-dialog *, .info-dialog *::before, .info-dialog *::after { box-sizing: border-box; }
.project-workspace > *, .project-workspace .section-shell, .project-workspace .section-body > * { min-width: 0; max-width: 100%; }
.project-workspace :is(button, input, select, a) { font-family: inherit; }
.project-workspace :is(button, a, input, select):focus-visible,
.info-dialog :is(button, a):focus-visible { outline: 2px solid var(--pw-accent); outline-offset: 2px; }
.project-workspace [hidden] { display: none !important; }
.project-workspace :is(.pw-kpi-value, .pw-hero-stat strong, .table-cell.value, .metric-value, .record-stat strong, .price-range, .price-destination strong, .pw-flow-value, .pw-chart-axis, .pw-bar-val) {
    font-variant-numeric: tabular-nums;
}

/* ==================== Hero Esmeralda Sinorb Campo ==================== */
.project-workspace .project-head {
    position: relative;
    isolation: isolate;
    overflow: hidden;
    display: grid;
    gap: 14px;
    min-width: 0;
    padding: clamp(14px, 2.4vw, 22px);
    border: 1px solid color-mix(in srgb, var(--pw-accent) 20%, transparent);
    border-radius: var(--pw-radius-hero);
    background: var(--pw-hero-bg);
    color: var(--pw-hero-ink);
    box-shadow: var(--ui-shadow-primary, 0 12px 28px rgba(15, 42, 31, .14));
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
    width: 220px;
    height: 220px;
    border-radius: 999px;
    border: 28px solid color-mix(in srgb, var(--pw-hero-ink) 6%, transparent);
    pointer-events: none;
}
.project-workspace .pw-hero-top {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 8px;
    flex-wrap: wrap;
}
.project-workspace .pw-hero-top-left,
.project-workspace .head-actions {
    display: flex;
    align-items: center;
    gap: 6px;
    flex-wrap: wrap;
    min-width: 0;
}
.project-workspace .pw-back-pill,
.project-workspace .pw-hero-action {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    gap: 6px;
    min-height: 36px;
    padding: 0 12px;
    border: 1px solid var(--pw-hero-pill-border);
    border-radius: 999px;
    background: var(--pw-hero-pill-bg);
    color: var(--pw-hero-ink);
    font-size: 12.5px;
    font-weight: 700;
    line-height: 1;
    text-decoration: none;
    cursor: pointer;
    white-space: nowrap;
    transition: background .16s var(--pw-motion), transform .16s var(--pw-motion);
}
.project-workspace .pw-back-pill:hover,
.project-workspace .pw-hero-action:hover {
    background: color-mix(in srgb, var(--pw-hero-ink) 22%, transparent);
    color: var(--pw-hero-ink);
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
.project-workspace .pw-hero-action--icon { width: 36px; min-width: 36px; padding: 0; }
.project-workspace .pw-hero-action i, .project-workspace .pw-back-pill i { font-size: 16px; }

.project-workspace .head-start { display: flex; align-items: flex-start; gap: 12px; min-width: 0; }
.project-workspace .head-icon {
    display: grid;
    place-items: center;
    width: 48px;
    height: 48px;
    flex: 0 0 auto;
    border-radius: 15px;
    border: 1px solid color-mix(in srgb, var(--pw-hero-ink) 18%, transparent);
    background: color-mix(in srgb, var(--pw-hero-ink) 12%, transparent);
    color: var(--pw-accent);
}
.project-workspace .head-icon i { font-size: 24px; }
.project-workspace .head-copy { min-width: 0; flex: 1 1 auto; }
.project-workspace .pw-hero-eyebrow {
    display: inline-flex;
    align-items: center;
    gap: 5px;
    margin-bottom: 4px;
    color: var(--pw-accent);
    font-size: 11px;
    font-weight: 800;
    letter-spacing: .06em;
    text-transform: uppercase;
}
.project-workspace .head-copy h1 {
    margin: 0;
    color: var(--pw-hero-ink);
    font-size: clamp(18px, 2.3vw, 26px);
    font-weight: 820;
    letter-spacing: -.025em;
    line-height: 1.2;
    overflow-wrap: anywhere;
    display: -webkit-box;
    -webkit-line-clamp: 2;
    -webkit-box-orient: vertical;
    overflow: hidden;
}
.project-workspace .meta {
    display: flex;
    align-items: center;
    gap: 4px 12px;
    flex-wrap: wrap;
    margin-top: 6px;
    font-size: 12.5px;
    font-weight: 560;
    color: var(--pw-hero-muted);
}
.project-workspace .meta > span { display: inline-flex; align-items: center; gap: 5px; min-width: 0; max-width: 100%; }
.project-workspace .meta i { font-size: 14px; color: var(--pw-accent); flex: 0 0 auto; }
.project-workspace .meta-text { overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }

.project-workspace .project-status {
    display: inline-flex;
    align-items: center;
    gap: 5px;
    min-height: 28px;
    padding: 3px 10px;
    border-radius: 999px;
    border: 1px solid rgba(255, 255, 255, .24);
    background: rgba(255, 255, 255, .14);
    color: var(--pw-hero-ink);
    font-size: 11.5px;
    font-weight: 760;
    line-height: 1;
    white-space: nowrap;
}
.project-workspace .project-status i { font-size: 13px; }
.project-workspace .project-head.status-active .project-status { background: rgba(199, 244, 100, .2); border-color: rgba(199, 244, 100, .42); color: #eefdd0; }
.project-workspace .project-head.status-completed .project-status { background: rgba(52, 211, 153, .2); border-color: rgba(52, 211, 153, .42); color: #d1fae5; }
.project-workspace .project-head.status-draft .project-status,
.project-workspace .project-head.status-suspended .project-status { background: rgba(251, 191, 36, .22); border-color: rgba(251, 191, 36, .42); color: #fef3c7; }
.project-workspace .project-head.status-cancelled .project-status { background: rgba(248, 113, 113, .22); border-color: rgba(248, 113, 113, .42); color: #fee2e2; }

/* Destaques compactos ao vivo */
.project-workspace .pw-hero-stats {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(min(100%, 150px), 1fr));
    gap: 8px;
}
.project-workspace .pw-hero-stat {
    display: grid;
    gap: 2px;
    min-width: 0;
    padding: 10px 13px;
    border-radius: 13px;
    border: 1px solid rgba(255, 255, 255, .14);
    background: rgba(255, 255, 255, .09);
}
.project-workspace .pw-hero-stat span { display: inline-flex; align-items: center; gap: 5px; color: var(--pw-hero-muted); font-size: 11px; font-weight: 640; }
.project-workspace .pw-hero-stat span i { font-size: 13px; color: var(--pw-accent); }
.project-workspace .pw-hero-stat strong { color: var(--pw-hero-ink); font-size: clamp(14px, 1.8vw, 18px); font-weight: 820; line-height: 1.2; overflow-wrap: anywhere; }

/* ==================== Abas Desktop (Mobile usa Bottom Nav contextual) ==================== */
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
    border: 1px solid var(--border);
    border-radius: 16px;
    background: var(--surface);
    box-shadow: var(--pw-shadow);
}
.project-workspace .tab {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    gap: 7px;
    flex: 1 1 0;
    min-height: 42px;
    padding: 8px 12px;
    border: 1px solid transparent;
    border-radius: 11px;
    background: transparent;
    color: var(--text2);
    font: inherit;
    font-size: 13px;
    font-weight: 700;
    cursor: pointer;
    white-space: nowrap;
    transition: background .16s var(--pw-motion), color .16s var(--pw-motion);
}
.project-workspace .tab i { font-size: 16px; color: var(--muted); }
.project-workspace .tab:hover { background: var(--soft); color: var(--text); }
.project-workspace .tab.active {
    background: var(--pw-brand-grad);
    color: var(--pw-on-brand);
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
.project-workspace .tab.active .tab-count { background: rgba(255, 255, 255, .22); color: var(--pw-on-brand); }
.project-workspace #aw-content {
    min-width: 0;
    scroll-margin-top: 78px;
    transition: opacity 160ms var(--pw-motion), transform 160ms var(--pw-motion);
}
.project-workspace #aw-content[aria-busy="true"] { cursor: progress; }
.project-workspace #aw-content.is-switching {
    opacity: .62;
    transform: translate3d(0, 4px, 0);
}
.project-workspace .pw-panel-enter {
    animation: pw-panel-in 240ms var(--pw-motion) both;
}
@keyframes pw-panel-in {
    from { opacity: 0; transform: translate3d(0, 10px, 0); }
    to { opacity: 1; transform: translate3d(0, 0, 0); }
}
.project-workspace .pw-tab-progress {
    position: fixed;
    top: var(--app-header-rendered-height, 0px);
    left: 0;
    right: 0;
    z-index: 48;
    height: 3px;
    overflow: hidden;
    pointer-events: none;
    opacity: 0;
    background: color-mix(in srgb, var(--pw-brand) 16%, transparent);
    transition: opacity 160ms ease;
}
.project-workspace .pw-tab-progress.is-active { opacity: 1; }
.project-workspace .pw-tab-progress > span {
    display: block;
    width: 38%;
    height: 100%;
    border-radius: 999px;
    background: linear-gradient(90deg, var(--pw-brand), var(--pw-accent), var(--pw-brand));
    animation: pw-progress-slide 1.05s cubic-bezier(.4, 0, .2, 1) infinite;
    will-change: transform;
}
@keyframes pw-progress-slide {
    0% { transform: translate3d(-110%, 0, 0); }
    100% { transform: translate3d(360%, 0, 0); }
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
    gap: 10px;
    min-height: 62px;
    padding: clamp(12px, 2vw, 18px) clamp(13px, 2.2vw, 22px);
    border-bottom: 1px solid var(--border);
    background: var(--surface);
}
.project-workspace .section-title { display: flex; align-items: center; gap: 10px; min-width: 0; }
.project-workspace .section-title-icon {
    display: grid;
    place-items: center;
    flex: 0 0 auto;
    width: 38px;
    height: 38px;
    border-radius: 11px;
    background: var(--section-soft, var(--pw-brand-soft));
    color: var(--section-tone, var(--pw-brand));
    font-size: 19px;
}
.project-workspace .section-copy { min-width: 0; }
.project-workspace .section-copy h2 { margin: 0; color: var(--text); font-size: clamp(14.5px, 2vw, 16px); font-weight: 800; line-height: 1.25; }
.project-workspace .section-copy p { margin: 2px 0 0; color: var(--muted); font-size: 12px; line-height: 1.35; }
.project-workspace .section-actions { display: flex; align-items: center; gap: 7px; flex: 0 0 auto; }
.project-workspace .section-count {
    display: inline-flex;
    align-items: center;
    min-height: 26px;
    padding: 3px 9px;
    border-radius: 999px;
    background: var(--soft);
    border: 1px solid var(--border);
    color: var(--text2);
    font-size: 11.5px;
    font-weight: 740;
    white-space: nowrap;
}
.project-workspace .section-body { display: grid; gap: 14px; min-width: 0; padding: clamp(12px, 2.2vw, 20px); }
.project-workspace #aw-results-host { display: grid; gap: 14px; min-width: 0; }

/* Sub-toggle segmentado (Entregas/Destinos e Comprovantes/Pagamentos) */
.project-workspace .pw-subtoggle {
    display: grid;
    grid-template-columns: repeat(2, minmax(0, 1fr));
    gap: 5px;
    padding: 5px;
    border: 1px solid var(--border);
    border-radius: 13px;
    background: var(--soft);
}
.project-workspace .pw-subtoggle-btn {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    gap: 6px;
    min-height: 40px;
    padding: 6px 10px;
    border: 1px solid transparent;
    border-radius: 9px;
    background: transparent;
    color: var(--text2);
    font: inherit;
    font-size: 12.5px;
    font-weight: 720;
    cursor: pointer;
    white-space: nowrap;
    overflow: hidden;
    text-overflow: ellipsis;
    transition: background .15s ease, color .15s ease, border-color .15s ease;
}
.project-workspace .pw-subtoggle-btn.is-active {
    background: var(--surface);
    border-color: var(--border);
    color: var(--text);
    box-shadow: var(--ui-shadow-xs, 0 1px 4px rgb(0 0 0 / .06));
    font-weight: 800;
}

.project-workspace .pw-subcard { min-width: 0; padding: clamp(12px, 2vw, 18px); border: 1px solid var(--border); border-radius: 15px; background: var(--surface); }
.project-workspace .pw-subcard--soft { background: var(--soft); }
.project-workspace .pw-subcard-head { display: flex; align-items: center; justify-content: space-between; gap: 9px; flex-wrap: wrap; margin-bottom: 12px; }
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
.project-workspace .pw-subcard-title h3 { margin: 0; color: var(--text); font-size: 14.5px; font-weight: 790; line-height: 1.25; }
.project-workspace .pw-subcard-title p { margin: 2px 0 0; color: var(--muted); font-size: 12px; line-height: 1.35; }

/* ==================== Controles & Filtros ==================== */
.project-workspace :is(.btn, .pager-btn, .info-btn, .note-btn) {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    gap: 6px;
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
    transition: border-color .15s ease, background .15s ease, filter .15s ease;
}
.project-workspace :is(.btn, .pager-btn, .info-btn, .note-btn):hover:not(:disabled) { border-color: var(--border-strong); background: var(--soft); }
.project-workspace :is(.btn, .pager-btn):disabled { opacity: .48; cursor: not-allowed; }
.project-workspace .btn.primary { background: var(--pw-brand-grad); color: var(--pw-on-brand); border-color: transparent; }
.project-workspace .btn.primary:hover:not(:disabled) { filter: brightness(1.06); }
.project-workspace .info-btn { width: 36px; min-width: 36px; height: 36px; padding: 0; border-radius: 999px; color: var(--text2); }

.project-workspace .filterbar { display: grid; grid-template-columns: minmax(0, 1fr) minmax(150px, 210px); align-items: center; gap: 9px; }
.project-workspace .filterbar.single { grid-template-columns: minmax(0, 1fr); }
.project-workspace .searchbox { position: relative; min-width: 0; }
.project-workspace .searchbox i { position: absolute; left: 13px; top: 50%; transform: translateY(-50%); font-size: 18px; color: var(--muted); pointer-events: none; }
.project-workspace :is(.filter-input, .filter-select) {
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
    font-size: 15px;
    line-height: 1.35;
    outline: none;
    transition: border-color .15s ease, box-shadow .15s ease;
}
.project-workspace .filter-input { padding-left: 42px; }
.project-workspace :is(.filter-input, .filter-select):focus { border-color: var(--pw-brand); box-shadow: 0 0 0 3px color-mix(in srgb, var(--pw-accent) 32%, transparent); }
.project-workspace :is(.filter-input, .filter-select)::placeholder { color: var(--muted); opacity: 1; }
.project-workspace .filter-select { color-scheme: light; }

.project-workspace .pw-chip-row { display: flex; flex-wrap: wrap; gap: 6px; }
.project-workspace .pw-chip-btn {
    display: inline-flex;
    align-items: center;
    gap: 5px;
    min-height: 36px;
    padding: 0 12px;
    border: 1px solid var(--border);
    border-radius: 999px;
    background: var(--soft);
    color: var(--text2);
    font: inherit;
    font-size: 12px;
    font-weight: 720;
    cursor: pointer;
}
.project-workspace .pw-chip-btn.is-active { background: var(--pw-brand-grad); border-color: transparent; color: var(--pw-on-brand); }

/* ==================== Resumo: KPIs + Progresso + Gráficos ==================== */
.project-workspace .quota-alert {
    display: flex;
    align-items: flex-start;
    gap: 10px;
    padding: 12px 14px;
    border: 1px solid var(--amber-border);
    border-radius: 13px;
    background: var(--amber-soft);
    color: var(--amber);
    font-size: 13px;
    line-height: 1.45;
}
.project-workspace .quota-alert.danger { border-color: var(--red-border); background: var(--red-soft); color: var(--red); }
.project-workspace .quota-alert i { font-size: 19px; flex: 0 0 auto; margin-top: 1px; }
.project-workspace .quota-alert strong { display: block; font-weight: 800; }
.project-workspace .quota-alert span { color: var(--text2); }

.project-workspace .pw-kpi-grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(min(100%, 210px), 1fr)); gap: 9px; }
.project-workspace .pw-kpi-card {
    display: grid;
    align-content: start;
    gap: 6px;
    min-width: 0;
    padding: 13px;
    border: 1px solid var(--border);
    border-radius: 15px;
    background: var(--soft);
}
.project-workspace .pw-kpi-top { display: flex; align-items: center; justify-content: space-between; gap: 7px; }
.project-workspace .pw-kpi-icon {
    display: grid;
    place-items: center;
    width: 34px;
    height: 34px;
    flex: 0 0 auto;
    border-radius: 10px;
    background: var(--kpi-soft, var(--pw-brand-soft));
    color: var(--kpi-tone, var(--pw-brand));
    font-size: 17px;
}
.project-workspace .pw-kpi-label { color: var(--text2); font-size: 12px; font-weight: 700; line-height: 1.25; min-width: 0; }
.project-workspace .pw-kpi-value { color: var(--text); font-size: clamp(16px, 2.2vw, 21px); font-weight: 830; line-height: 1.15; letter-spacing: -.02em; overflow-wrap: anywhere; }
.project-workspace .pw-kpi-hint { color: var(--muted); font-size: 11.5px; line-height: 1.3; }
.project-workspace .pw-kpi-pill {
    display: inline-flex;
    align-items: center;
    width: max-content;
    max-width: 100%;
    padding: 3px 8px;
    border-radius: 999px;
    font-size: 11px;
    font-weight: 760;
    background: var(--green-soft);
    color: var(--green-strong);
    border: 1px solid var(--green-border);
    overflow-wrap: anywhere;
}
.project-workspace .pw-kpi-pill.is-pending { background: var(--amber-soft); color: var(--amber); border-color: var(--amber-border); }

.project-workspace .pw-visual-grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(min(100%, 340px), 1fr)); gap: 12px; }

/* Donut SVG da cota */
.project-workspace .pw-donut-box { display: grid; grid-template-columns: 136px minmax(0, 1fr); align-items: center; gap: 14px; }
.project-workspace .pw-donut-svg-wrap { position: relative; width: 136px; height: 136px; display: grid; place-items: center; margin: 0 auto; }
.project-workspace .pw-donut-svg { width: 100%; height: 100%; transform: rotate(-90deg); }
.project-workspace .pw-donut-track { fill: none; stroke: var(--soft); stroke-width: 14; }
.project-workspace .pw-donut-arc { fill: none; stroke-width: 14; stroke-linecap: round; transition: stroke-dashoffset .55s var(--pw-motion); }
.project-workspace .pw-donut-center { position: absolute; inset: 0; display: grid; place-content: center; text-align: center; pointer-events: none; }
.project-workspace .pw-donut-center strong { color: var(--text); font-size: 19px; font-weight: 850; line-height: 1.05; font-variant-numeric: tabular-nums; }
.project-workspace .pw-donut-center span { color: var(--muted); font-size: 10.5px; font-weight: 680; margin-top: 2px; }
.project-workspace .pw-donut-legend { display: grid; gap: 8px; min-width: 0; }
.project-workspace .pw-legend-row { display: grid; grid-template-columns: 10px minmax(0, 1fr) auto; align-items: center; gap: 8px; padding: 8px 10px; border-radius: 10px; background: var(--soft); font-size: 12px; }
.project-workspace .pw-legend-dot { width: 10px; height: 10px; border-radius: 3px; }
.project-workspace .pw-legend-row span { color: var(--text2); font-weight: 640; min-width: 0; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
.project-workspace .pw-legend-row strong { color: var(--text); font-weight: 800; font-variant-numeric: tabular-nums; white-space: nowrap; }

/* Barras de fluxo financeiro */
.project-workspace .pw-flow-list { display: grid; gap: 10px; }
.project-workspace .pw-flow-row { display: grid; gap: 4px; min-width: 0; }
.project-workspace .pw-flow-meta { display: flex; align-items: baseline; justify-content: space-between; gap: 8px; font-size: 12.5px; min-width: 0; }
.project-workspace .pw-flow-meta span:first-child { color: var(--text2); font-weight: 680; min-width: 0; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
.project-workspace .pw-flow-value { color: var(--text); font-size: 13px; font-weight: 800; white-space: nowrap; flex: 0 0 auto; }
.project-workspace .pw-flow-track { height: 9px; border-radius: 999px; background: var(--soft); overflow: hidden; }
.project-workspace .pw-flow-fill { display: block; height: 100%; border-radius: 999px; background: var(--bar-tone, var(--pw-brand)); transition: width .4s var(--pw-motion); }
.project-workspace .pw-received-strip { display: grid; gap: 6px; margin-top: 12px; padding-top: 11px; border-top: 1px solid var(--border); }
.project-workspace .pw-received-strip-meta { display: flex; justify-content: space-between; align-items: center; gap: 8px; font-size: 12px; color: var(--text2); }
.project-workspace .pw-received-strip-meta strong { color: var(--green-strong); font-weight: 800; }

/* Painel interativo de gráficos */
.project-workspace .pw-chart-tabs { display: flex; flex-wrap: wrap; gap: 6px; padding-bottom: 11px; border-bottom: 1px solid var(--border); margin-bottom: 12px; }
.project-workspace .pw-chart-tab {
    display: inline-flex;
    align-items: center;
    gap: 6px;
    min-height: 36px;
    padding: 0 12px;
    border: 1px solid var(--border);
    border-radius: 10px;
    background: var(--soft);
    color: var(--text2);
    font: inherit;
    font-size: 12px;
    font-weight: 720;
    cursor: pointer;
}
.project-workspace .pw-chart-tab.is-active { background: var(--pw-brand-soft); border-color: var(--pw-brand); color: var(--pw-brand); }
.project-workspace .pw-chart-stage { min-height: 185px; display: grid; gap: 10px; min-width: 0; }
.project-workspace .pw-chart-legend { display: flex; flex-wrap: wrap; gap: 12px; font-size: 12px; font-weight: 660; color: var(--text2); }
.project-workspace .pw-chart-legend span { display: inline-flex; align-items: center; gap: 5px; }
.project-workspace .pw-chart-legend i { width: 10px; height: 10px; border-radius: 3px; display: inline-block; }
.project-workspace .pw-svg-scroll { max-width: 100%; overflow-x: auto; overflow-y: hidden; overscroll-behavior-x: contain; touch-action: pan-x pan-y; padding-bottom: 4px; }
.project-workspace .pw-bar-svg { width: 100%; height: auto; display: block; }
.project-workspace .pw-chart-axis { font-size: 11px; fill: var(--muted); }
.project-workspace .pw-chart-label { font-size: 11.5px; font-weight: 720; fill: var(--text2); }
.project-workspace .pw-svg-point { cursor: pointer; }
.project-workspace .pw-hbar-list { display: grid; gap: 8px; }
.project-workspace .pw-hbar-item {
    display: grid;
    gap: 6px;
    width: 100%;
    padding: 10px 12px;
    border: 1px solid var(--border);
    border-radius: 12px;
    background: var(--soft);
    color: var(--text);
    text-align: left;
    font: inherit;
    cursor: pointer;
}
.project-workspace .pw-hbar-item.is-selected { border-color: var(--pw-brand); background: var(--surface); }
.project-workspace .pw-hbar-head { display: grid; grid-template-columns: auto minmax(0, 1fr) auto; align-items: center; gap: 9px; }
.project-workspace .pw-hbar-thumb { display: grid; place-items: center; width: 32px; height: 32px; border-radius: 9px; background: var(--surface); border: 1px solid var(--border); color: var(--bar-color, var(--pw-brand)); overflow: hidden; }
.project-workspace .pw-hbar-copy { min-width: 0; }
.project-workspace .pw-hbar-copy strong { display: block; color: var(--text); font-size: 13px; font-weight: 770; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
.project-workspace .pw-hbar-copy span { display: block; color: var(--muted); font-size: 11px; margin-top: 2px; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
.project-workspace .pw-hbar-right { text-align: right; flex: 0 0 auto; }
.project-workspace .pw-bar-val { display: block; color: var(--text); font-size: 13px; font-weight: 820; white-space: nowrap; }
.project-workspace .pw-hbar-right small { color: var(--muted); font-size: 11px; font-weight: 700; }
.project-workspace .pw-hbar-track { height: 8px; border-radius: 999px; background: var(--surface); border: 1px solid var(--border); overflow: hidden; }
.project-workspace .pw-hbar-fill { display: block; height: 100%; border-radius: 999px; background: var(--bar-color, var(--green)); }
.project-workspace .pw-chart-detail { padding: 10px 13px; border: 1px solid var(--green-border); border-radius: 12px; background: var(--green-soft); color: var(--text); font-size: 12.5px; line-height: 1.45; overflow-wrap: anywhere; }

/* Detalhamento passo a passo (expansível limpo, sem bordas duplas) */
.project-workspace .pw-breakdown-details { border: 1px solid var(--border); border-radius: 15px; background: var(--surface); overflow: hidden; }
.project-workspace .pw-breakdown-details summary {
    display: flex;
    align-items: center;
    gap: 10px;
    padding: 13px 15px;
    cursor: pointer;
    list-style: none;
    color: var(--text);
    background: var(--soft);
}
.project-workspace .pw-breakdown-details summary::-webkit-details-marker { display: none; }
.project-workspace .pw-breakdown-details summary::after {
    content: "";
    width: 7px;
    height: 7px;
    margin-left: auto;
    border: solid var(--text2);
    border-width: 0 1.8px 1.8px 0;
    transform: rotate(45deg);
    transition: transform 150ms ease;
}
.project-workspace .pw-breakdown-details[open] summary::after { transform: rotate(225deg); }
.project-workspace .metric-table { display: grid; background: var(--surface); }
.project-workspace .metric-row { display: grid; grid-template-columns: 36px minmax(0, 1fr) auto; align-items: center; gap: 10px; min-width: 0; padding: 11px 14px; border-top: 1px solid var(--border); }
.project-workspace .metric-icon { display: grid; place-items: center; width: 34px; height: 34px; border-radius: 10px; background: var(--metric-soft, var(--soft)); color: var(--metric-tone, var(--text2)); font-size: 16px; }
.project-workspace .metric-copy { min-width: 0; }
.project-workspace .metric-copy span, .project-workspace .metric-copy strong { display: block; }
.project-workspace .metric-copy span { font-size: 13px; font-weight: 760; color: var(--text); }
.project-workspace .metric-copy strong { margin-top: 2px; font-size: 11.5px; font-weight: 500; color: var(--muted); line-height: 1.3; }
.project-workspace .metric-value { color: var(--text); font-size: 14px; font-weight: 820; text-align: right; white-space: nowrap; }
.project-workspace .fee-breakdown { grid-column: 2 / -1; display: flex; gap: 6px; flex-wrap: wrap; }
.project-workspace .fee-chip { display: inline-flex; align-items: center; gap: 5px; padding: 4px 9px; border: 1px solid var(--border); background: var(--soft); border-radius: 999px; color: var(--text2); font-size: 11.5px; }
.project-workspace .fee-chip strong { color: var(--text); font-variant-numeric: tabular-nums; }

/* Atalhos rápidos */
.project-workspace .pw-quick-links { display: grid; grid-template-columns: repeat(auto-fit, minmax(min(100%, 185px), 1fr)); gap: 8px; }
.project-workspace .pw-quick-link { display: flex; align-items: center; gap: 10px; padding: 12px 13px; border: 1px solid var(--border); border-radius: 13px; background: var(--soft); color: var(--text); text-align: left; font: inherit; cursor: pointer; }
.project-workspace .pw-quick-link:hover { border-color: var(--pw-brand); background: var(--surface); }
.project-workspace .pw-quick-link i { font-size: 20px; color: var(--ql-tone, var(--pw-brand)); flex: 0 0 auto; }
.project-workspace .pw-quick-link strong { display: block; font-size: 13px; font-weight: 770; }
.project-workspace .pw-quick-link span { display: block; font-size: 11.5px; color: var(--muted); }

/* ==================== KPIs Compactos ==================== */
.project-workspace .kpis { display: grid; grid-template-columns: repeat(auto-fit, minmax(min(100%, 150px), 1fr)); gap: 8px; }
.project-workspace .kpi { display: flex; flex-direction: column; gap: 4px; min-width: 0; padding: 12px; border: 1px solid var(--border); border-radius: 13px; background: var(--soft); }
.project-workspace .kpi span { color: var(--muted); font-size: 11.5px; font-weight: 660; line-height: 1.25; }
.project-workspace .kpi strong { color: var(--text); font-size: clamp(14.5px, 2vw, 16px); font-weight: 820; line-height: 1.2; overflow-wrap: anywhere; }
.project-workspace .kpi.green strong { color: var(--green-strong); }
.project-workspace .kpi.amber strong { color: var(--amber); }
.project-workspace .kpi.purple strong { color: var(--purple); }

/* ==================== Tabelas e Linhas ==================== */
.project-workspace .data-table { width: 100%; max-width: 100%; min-width: 0; overflow-x: auto; border: 1px solid var(--border); border-radius: 14px; background: var(--surface); }
.project-workspace .table-head, .project-workspace .table-row { display: grid; align-items: center; gap: 11px; min-width: 720px; padding: 0 14px; }
.project-workspace .table-head { min-height: 42px; border-bottom: 1px solid var(--border); background: var(--soft); color: var(--text2); font-size: 11px; font-weight: 780; letter-spacing: .04em; text-transform: uppercase; }
.project-workspace .table-head > span:not(:first-child) { text-align: right; }
.project-workspace .table-head > span:nth-child(2) { text-align: left; }
.project-workspace .table-row { min-height: 64px; padding-block: 11px; border-bottom: 1px solid var(--border); background: var(--surface); }
.project-workspace .table-row:last-child { border-bottom: 0; }
.project-workspace .table-cell { min-width: 0; color: var(--text2); font-size: 13px; line-height: 1.35; overflow-wrap: anywhere; }
.project-workspace .table-cell strong { color: var(--text); font-size: 13px; font-weight: 760; }
.project-workspace .table-cell.value { font-size: 13px; text-align: right; font-weight: 780; white-space: nowrap; }
.project-workspace .limits-table :is(.table-head, .table-row) { grid-template-columns: minmax(175px, 1.4fr) 92px 96px 100px 100px minmax(125px, .9fr); }
.project-workspace .receipts-table :is(.table-head, .table-row) { grid-template-columns: 94px minmax(150px, 1fr) 114px 98px 94px 98px 118px; }
.project-workspace .payments-table :is(.table-head, .table-row) { grid-template-columns: 102px minmax(160px, 1fr) minmax(130px, .7fr) 120px; }
.project-workspace .product-cell { display: flex; align-items: center; gap: 9px; min-width: 0; }
.project-workspace .product-icon { display: grid; place-items: center; flex: 0 0 auto; width: 36px; height: 36px; border-radius: 10px; background: var(--row-soft, var(--pw-brand-soft)); color: var(--row-tone, var(--pw-brand)); overflow: hidden; font-size: 17px; }
.project-workspace .product-copy { min-width: 0; }
.project-workspace .product-copy strong, .project-workspace .product-copy span { display: block; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
.project-workspace .product-copy span { margin-top: 2px; color: var(--muted); font-size: 11.5px; }
.project-workspace .progress-cell { min-width: 0; }
.project-workspace .tiny-progress { height: 7px; overflow: hidden; border-radius: 99px; background: var(--soft); }
.project-workspace .tiny-progress span { display: block; height: 100%; max-width: 100%; border-radius: inherit; background: var(--row-tone, var(--green)); }
.project-workspace .progress-caption { display: flex; justify-content: space-between; gap: 7px; margin-top: 5px; color: var(--text2); font-size: 11px; font-weight: 700; }
.project-workspace .row-warning { --row-tone: var(--amber); --row-soft: var(--amber-soft); }
.project-workspace .row-danger { --row-tone: var(--red); --row-soft: var(--red-soft); }
.project-workspace .receipt-superseded-note { grid-column: 1 / -1; display: flex; align-items: center; gap: 6px; padding: 7px 10px; border-radius: 9px; background: var(--soft); color: var(--text2); font-size: 12px; }

/* Badges */
.project-workspace .status-badge {
    --badge-tone: var(--slate);
    --badge-bg: var(--slate-soft);
    --badge-border: var(--slate-border);
    display: inline-flex;
    gap: 4px;
    align-items: center;
    width: max-content;
    max-width: 100%;
    min-height: 24px;
    padding: 3px 9px;
    border: 1px solid var(--badge-border);
    border-radius: 999px;
    background: var(--badge-bg);
    color: var(--badge-tone);
    font-size: 11px;
    font-weight: 780;
    line-height: 1.2;
    white-space: nowrap;
}
.project-workspace .status-badge i { font-size: 12.5px; }
.project-workspace .status-badge:is(.pending, .draft, .open, .partially_paid, .status-warning) { --badge-tone: var(--amber); --badge-bg: var(--amber-soft); --badge-border: var(--amber-border); }
.project-workspace .status-badge:is(.approved, .paid, .completed, .validated, .distributed, .status-success) { --badge-tone: var(--green-strong); --badge-bg: var(--green-soft); --badge-border: var(--green-border); }
.project-workspace .status-badge:is(.rejected, .correction_requested, .status-danger) { --badge-tone: var(--red); --badge-bg: var(--red-soft); --badge-border: var(--red-border); }
.project-workspace .status-badge:is(.active, .in_progress, .scheduled, .status-info) { --badge-tone: var(--blue); --badge-bg: var(--blue-soft); --badge-border: var(--blue-border); }
.project-workspace .status-badge:is(.submitted, .under_review, .awaiting_review, .status-review) { --badge-tone: var(--purple); --badge-bg: var(--purple-soft); --badge-border: var(--purple-border); }
.project-workspace .status-badge:is(.cancelled, .canceled, .obsolete, .status-neutral) { --badge-tone: var(--slate); --badge-bg: var(--slate-soft); --badge-border: var(--slate-border); }
.project-workspace .note-btn { min-height: 34px; padding: 5px 10px; font-size: 12px; }

/* ==================== Entregas e Destinos Unificados ==================== */
.project-workspace .pw-page-strip { display: flex; flex-wrap: wrap; gap: 7px; }
.project-workspace .pw-strip-chip { display: inline-flex; align-items: center; gap: 5px; padding: 6px 11px; border: 1px solid var(--border); border-radius: 999px; background: var(--soft); color: var(--text2); font-size: 12px; font-weight: 660; max-width: 100%; }
.project-workspace .pw-strip-chip strong { color: var(--text); font-weight: 800; font-variant-numeric: tabular-nums; }

.project-workspace .record-grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(min(100%, 310px), 1fr)); gap: 11px; }
.project-workspace .record-card { --record-tone: var(--border-strong); position: relative; min-width: 0; overflow: hidden; border: 1px solid var(--border); border-radius: 15px; background: var(--surface); }
.project-workspace .record-card::before { content: ""; position: absolute; inset: 0 auto 0 0; width: 4px; background: var(--record-tone); pointer-events: none; }
.project-workspace .record-card:is(.warning, .status-warning) { --record-tone: var(--amber); }
.project-workspace .record-card:is(.danger, .status-danger) { --record-tone: var(--red); }
.project-workspace .record-card:is(.success, .status-success) { --record-tone: var(--green); }
.project-workspace .record-card:is(.distribution, .status-info) { --record-tone: var(--blue); }
.project-workspace .record-card:is(.neutral, .status-neutral) { --record-tone: var(--slate); }
.project-workspace .record-head { display: grid; grid-template-columns: 36px minmax(0, 1fr) auto; align-items: center; gap: 9px; min-width: 0; padding: 12px 13px 12px 16px; border-bottom: 1px solid var(--border); }
.project-workspace .record-icon { display: grid; place-items: center; width: 36px; height: 36px; border-radius: 10px; background: var(--soft); color: var(--record-tone); font-size: 17px; overflow: hidden; }
.project-workspace .record-title { min-width: 0; }
.project-workspace .record-title strong, .project-workspace .record-title span { display: block; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
.project-workspace .record-title strong { font-size: 13.5px; font-weight: 800; color: var(--text); }
.project-workspace .record-title span { margin-top: 2px; font-size: 11.5px; color: var(--muted); }
.project-workspace .record-date { padding: 3px 8px; border-radius: 8px; background: var(--soft); font-size: 11px; font-weight: 760; color: var(--text2); white-space: nowrap; }
.project-workspace .record-body { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 1px; background: var(--border); }
.project-workspace .record-stat { display: grid; align-content: start; gap: 4px; min-width: 0; padding: 10px 13px; background: var(--surface); }
.project-workspace .record-stat span:not(.status-badge) { color: var(--muted); font-size: 11px; font-weight: 680; }
.project-workspace .record-stat strong { color: var(--text); font-size: 13.5px; font-weight: 790; line-height: 1.25; overflow-wrap: anywhere; }
.project-workspace .record-stat.emphasis strong { font-size: 14.5px; color: var(--green-strong); }
.project-workspace .record-progress { padding: 9px 13px 9px 16px; border-top: 1px solid var(--border); background: var(--surface); }
.project-workspace .record-progress-meta { display: flex; justify-content: space-between; font-size: 11px; color: var(--text2); margin-bottom: 5px; font-weight: 680; }

/* Destinos embutidos no cartão de entrega */
.project-workspace .delivery-dests { border-top: 1px solid var(--border); background: var(--soft); }
.project-workspace .delivery-dests summary {
    display: flex;
    align-items: center;
    gap: 6px;
    padding: 9px 13px 9px 16px;
    font-size: 12px;
    font-weight: 740;
    color: var(--text2);
    cursor: pointer;
    list-style: none;
}
.project-workspace .delivery-dests summary::-webkit-details-marker { display: none; }
.project-workspace .delivery-dests summary::after { content: ""; width: 6px; height: 6px; margin-left: auto; border: solid currentColor; border-width: 0 1.6px 1.6px 0; transform: rotate(45deg); transition: transform 150ms ease; }
.project-workspace .delivery-dests[open] summary::after { transform: rotate(225deg); }
.project-workspace .delivery-dests-list { display: grid; gap: 6px; padding: 0 12px 10px 16px; }
.project-workspace .delivery-dest-row {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 10px;
    padding: 8px 10px;
    border: 1px solid var(--border);
    border-radius: 10px;
    background: var(--surface);
    font-size: 12px;
}
.project-workspace .delivery-dest-row > div { min-width: 0; }
.project-workspace .delivery-dest-row strong { display: block; color: var(--text); font-weight: 760; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
.project-workspace .delivery-dest-row small { display: block; color: var(--muted); font-size: 11px; }
.project-workspace .delivery-dest-row .val { font-weight: 820; color: var(--green-strong); white-space: nowrap; font-variant-numeric: tabular-nums; }

.project-workspace .record-foot { display: flex; align-items: center; gap: 6px; flex-wrap: wrap; padding: 9px 13px 9px 16px; background: var(--soft); border-top: 1px solid var(--border); }
.project-workspace .record-foot:empty { display: none; }

/* ==================== Preços ==================== */
.project-workspace .price-list { display: grid; gap: 10px; }
.project-workspace .price-card { min-width: 0; overflow: hidden; border: 1px solid var(--border); border-radius: 14px; background: var(--surface); }
.project-workspace .price-head { display: grid; grid-template-columns: minmax(0, 1fr) auto; align-items: center; gap: 10px; padding: 12px 14px; border-bottom: 1px solid var(--border); background: var(--soft); }
.project-workspace .price-product { display: flex; align-items: center; gap: 10px; min-width: 0; }
.project-workspace .price-product-thumb { display: grid; place-items: center; width: 36px; height: 36px; flex: 0 0 auto; border-radius: 10px; background: var(--surface); border: 1px solid var(--border); overflow: hidden; }
.project-workspace .price-product-copy { min-width: 0; }
.project-workspace .price-product-copy strong { display: block; color: var(--text); font-size: 14px; font-weight: 800; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
.project-workspace .price-product-copy span { display: block; margin-top: 2px; color: var(--muted); font-size: 11.5px; }
.project-workspace .price-range { padding: 4px 10px; border-radius: 999px; border: 1px solid var(--green-border); background: var(--green-soft); color: var(--green-strong); font-size: 13px; font-weight: 820; white-space: nowrap; }
.project-workspace .price-destination { display: grid; gap: 5px; padding: 10px 14px; font-size: 12.5px; color: var(--text2); }
.project-workspace .price-destination + .price-destination { border-top: 1px solid var(--border); }
.project-workspace .price-dest-top { display: grid; grid-template-columns: minmax(0, 1fr) auto; align-items: center; gap: 10px; }
.project-workspace .price-dest-top strong { font-size: 13.5px; color: var(--text); white-space: nowrap; font-variant-numeric: tabular-nums; }
.project-workspace .price-dest-top small { color: var(--muted); font-size: 11px; }
.project-workspace .price-best-badge { display: inline-flex; align-items: center; gap: 3px; margin-left: 5px; padding: 2px 7px; border-radius: 999px; background: var(--green-soft); color: var(--green-strong); font-size: 10.5px; font-weight: 780; }
.project-workspace .price-bar-track { height: 6px; border-radius: 999px; background: var(--soft); overflow: hidden; }
.project-workspace .price-bar-fill { display: block; height: 100%; border-radius: 999px; background: var(--cyan); }
.project-workspace .price-destination.is-best .price-bar-fill { background: var(--green); }

/* ==================== Paginação, Vazios & Skeleton ==================== */
.project-workspace .pager { display: grid; grid-template-columns: auto auto auto; gap: 7px; align-items: center; width: max-content; max-width: 100%; margin: 4px auto 0; padding: 5px; border: 1px solid var(--border); border-radius: 12px; background: var(--soft); }
.project-workspace .pager-label { display: grid; min-height: 38px; place-items: center; padding: 0 12px; border-radius: 8px; background: var(--surface); color: var(--text2); font-size: 12px; font-weight: 780; }
.project-workspace .state-box { display: grid; min-height: 170px; place-items: center; padding: 22px 14px; border: 1px dashed var(--border-strong); border-radius: 14px; background: var(--soft); text-align: center; }
.project-workspace .state-icon { display: grid; place-items: center; width: 46px; height: 46px; margin: 0 auto 9px; border-radius: 13px; background: var(--surface); border: 1px solid var(--border); color: var(--text2); font-size: 22px; }
.project-workspace .state-box.error .state-icon { background: var(--red-soft); border-color: var(--red-border); color: var(--red); }
.project-workspace .state-box strong { display: block; color: var(--text); font-size: 14px; font-weight: 780; }
.project-workspace .state-box p { display: block; max-width: 400px; margin: 5px auto 0; color: var(--text2); font-size: 12.5px; line-height: 1.45; }
.project-workspace .state-actions { display: flex; justify-content: center; flex-wrap: wrap; gap: 8px; margin-top: 12px; }
.project-workspace .skeleton-list { display: grid; gap: 9px; }
.project-workspace .skeleton-kpis { display: grid; grid-template-columns: repeat(auto-fit, minmax(min(100%, 150px), 1fr)); gap: 9px; margin-bottom: 12px; }
.project-workspace .skeleton { height: 64px; border-radius: 12px; background: var(--soft); overflow: hidden; position: relative; }
.project-workspace .skeleton.is-kpi { height: 82px; border-radius: 14px; }
.project-workspace .skeleton.is-bar { height: 42px; border-radius: 11px; }
.project-workspace .skeleton.is-card { height: 112px; border-radius: 15px; }
.project-workspace .skeleton-status-pill {
    display: inline-flex;
    align-items: center;
    gap: 6px;
    min-height: 26px;
    padding: 3px 10px;
    border-radius: 999px;
    background: var(--pw-brand-soft);
    color: var(--pw-brand);
    font-size: 11.5px;
    font-weight: 760;
    white-space: nowrap;
}
html[data-theme="dark"] .project-workspace .skeleton-status-pill,
[data-theme="dark"] .project-workspace .skeleton-status-pill { color: var(--pw-accent); }
.project-workspace .pw-spinner {
    width: 12px;
    height: 12px;
    border: 2px solid currentColor;
    border-right-color: transparent;
    border-radius: 999px;
    animation: pw-spin .7s linear infinite;
}
@keyframes pw-spin { to { transform: rotate(360deg); } }
.project-workspace .skeleton::after { content: ""; position: absolute; inset: 0; width: 35%; background: linear-gradient(90deg, transparent, color-mix(in srgb, var(--surface) 65%, transparent), transparent); animation: pw-shimmer 1.3s linear infinite; }
@keyframes pw-shimmer { from { transform: translateX(-110%); } to { transform: translateX(380%); } }

/* ==================== Dialog / Bottom Sheet sem Blur ==================== */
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
.info-dialog .dialog-panel { width: min(100%, 480px); overflow: hidden; border: 1px solid var(--dia-border); border-radius: 20px; background: var(--dia-surface); box-shadow: 0 24px 64px rgba(0, 0, 0, .24); }
.info-dialog .dialog-grip { display: none; width: 40px; height: 4px; margin: 9px auto 0; border-radius: 999px; background: var(--dia-border); }
.info-dialog .dialog-head { display: grid; grid-template-columns: 36px minmax(0, 1fr) 38px; align-items: center; gap: 10px; padding: 14px 16px; border-bottom: 1px solid var(--dia-border); }
.info-dialog .dialog-icon { display: grid; place-items: center; width: 36px; height: 36px; border-radius: 11px; background: var(--dia-soft); color: var(--dia-brand); font-size: 18px; }
.info-dialog .dialog-head h2 { margin: 0; font-size: 15px; font-weight: 800; color: var(--dia-text); }
.info-dialog .dialog-close { display: grid; place-items: center; min-width: 38px; min-height: 38px; border: 1px solid var(--dia-border); border-radius: 999px; background: var(--dia-soft); color: var(--dia-secondary); cursor: pointer; }
.info-dialog .dialog-body { max-height: min(62dvh, 460px); overflow-y: auto; padding: 16px; color: var(--dia-secondary); font-size: 14px; line-height: 1.6; white-space: pre-wrap; }
.info-dialog .dialog-foot { display: flex; justify-content: flex-end; padding: 12px 16px; border-top: 1px solid var(--dia-border); background: var(--dia-soft); }
.project-workspace .receipts-table .action-col .btn,
.info-dialog .dialog-foot .btn { min-height: 42px; padding: 0 16px; border-radius: 11px; background: var(--theme-gradient-brand, var(--ui-color-primary)); border-color: transparent; color: var(--theme-on-emerald, var(--ui-color-surface)); font: inherit; font-size: 13px; font-weight: 760; cursor: pointer; }

/* ==================== Dark Mode ==================== */
html[data-theme="dark"] .project-workspace .filter-select,
[data-theme="dark"] .project-workspace .filter-select { color-scheme: dark; }
html[data-theme="dark"] .project-workspace .pw-chart-tab.is-active,
[data-theme="dark"] .project-workspace .pw-chart-tab.is-active { color: var(--pw-accent); border-color: color-mix(in srgb, var(--pw-accent) 45%, transparent); background: color-mix(in srgb, var(--pw-accent) 12%, var(--surface)); }
html[data-theme="dark"] .project-workspace :is(.pw-kpi-pill, .price-range, .price-best-badge, .status-badge.approved, .status-badge.paid, .status-badge.completed, .status-badge.status-success),
[data-theme="dark"] .project-workspace :is(.pw-kpi-pill, .price-range, .price-best-badge, .status-badge.approved, .status-badge.paid, .status-badge.completed, .status-badge.status-success) { color: #6ee7b7; }
html[data-theme="dark"] .project-workspace :is(.kpi.green strong, .pw-received-strip-meta strong, .record-stat.emphasis strong, .delivery-dest-row .val),
[data-theme="dark"] .project-workspace :is(.kpi.green strong, .pw-received-strip-meta strong, .record-stat.emphasis strong, .delivery-dest-row .val) { color: #6ee7b7; }
html[data-theme="dark"] .info-dialog::backdrop, [data-theme="dark"] .info-dialog::backdrop { background: rgba(2, 8, 6, 0.72); }

/* ==================== Responsivo Mobile (Bottom Nav Contextual) ==================== */
@media (max-width: 767px) {
    .project-workspace { gap: 11px; padding-bottom: calc(96px + env(safe-area-inset-bottom, 0px)); }
    /* No mobile, a barra inferior já exibe as abas contextuais do projeto */
    .project-workspace .tabs-wrap { display: none; }
    .project-workspace .project-head { padding: 14px; gap: 12px; border-radius: 18px; }
    .project-workspace .head-icon { width: 42px; height: 42px; border-radius: 12px; }
    .project-workspace .head-icon i { font-size: 20px; }
    .project-workspace .head-copy h1 { font-size: 18px; }
    .project-workspace .pw-hero-stats { grid-template-columns: repeat(auto-fit, minmax(min(100%, 130px), 1fr)); gap: 6px; }
    .project-workspace .pw-hero-stat { padding: 8px 10px; }
    .project-workspace .pw-hero-stat strong { font-size: 14.5px; }
    .project-workspace .section-copy p { display: none; }
    .project-workspace .filterbar { grid-template-columns: 1fr; }
    .project-workspace .pw-kpi-grid { grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 8px; }
    .project-workspace .pw-kpi-card { padding: 11px; }
    .project-workspace .pw-kpi-value { font-size: 15.5px; }
    .project-workspace .pw-donut-box { grid-template-columns: 1fr; text-align: center; }
    .project-workspace .pw-donut-svg-wrap { width: 122px; height: 122px; }
    .project-workspace .metric-row { grid-template-columns: 34px minmax(0, 1fr); gap: 7px 9px; }
    .project-workspace .metric-value { grid-column: 2; text-align: left; }
    .project-workspace .fee-breakdown { grid-column: 2; }

    /* Tabelas em cards */
    .project-workspace .data-table { border: 0; overflow: visible; background: transparent; }
    .project-workspace .table-head { display: none; }
    .project-workspace .table-row,
    .project-workspace .limits-table .table-row,
    .project-workspace .receipts-table .table-row,
    .project-workspace .payments-table .table-row {
        display: grid;
        grid-template-columns: repeat(2, minmax(0, 1fr));
        min-width: 0;
        gap: 9px;
        margin-bottom: 9px;
        padding: 12px;
        border: 1px solid var(--border);
        border-radius: 13px;
        background: var(--surface);
    }
    .project-workspace .table-row:last-child { margin-bottom: 0; border-bottom: 1px solid var(--border); }
    .project-workspace .table-cell, .project-workspace .table-cell.value { display: grid; gap: 3px; min-width: 0; text-align: left; white-space: normal; overflow-wrap: anywhere; }
    .project-workspace .table-cell::before { content: attr(data-label); font-size: 11px; font-weight: 700; color: var(--muted); }
    .project-workspace .table-cell.product-wide, .project-workspace .progress-cell, .project-workspace .action-col { grid-column: 1 / -1; }
    .project-workspace .table-cell.product-wide::before, .project-workspace .action-col::before { display: none; }
    .project-workspace .row-warning, .project-workspace .row-danger { border-left: 4px solid var(--row-tone); }
    .project-workspace .receipts-table .action-col .btn { width: 100%; }
}
@media (max-width: 640px) {
    .info-dialog { padding: 0; overflow: hidden; }
    .info-dialog[open] { place-items: end stretch; }
    .info-dialog .dialog-grip { display: block; }
    .info-dialog .dialog-panel { display: grid; width: 100%; max-height: 92dvh; grid-template-rows: auto auto minmax(0, 1fr) auto; border-radius: 22px 22px 0 0; border-bottom: 0; }
    .info-dialog .dialog-body { min-height: 0; max-height: none; overscroll-behavior: contain; }
    .info-dialog .dialog-foot { padding-bottom: calc(14px + env(safe-area-inset-bottom)); }
    .info-dialog .dialog-foot .btn { width: 100%; }
}
@media (max-width: 390px) {
    .project-workspace .pw-hero-stats { grid-template-columns: 1fr; }
    .project-workspace .pw-hero-stat { display: flex; align-items: center; justify-content: space-between; }
    .project-workspace .record-head { grid-template-columns: 34px minmax(0, 1fr); }
    .project-workspace .record-date { grid-column: 2; width: max-content; }
    .project-workspace .price-head { grid-template-columns: 1fr; }
    .project-workspace .pager { grid-template-columns: 1fr 1fr; width: 100%; }
    .project-workspace .pager-label { grid-column: 1 / -1; grid-row: 1; }
    .project-workspace .pager-btn { width: 100%; }
}
@media (prefers-reduced-motion: reduce) {
    .project-workspace *, .project-workspace *::before, .project-workspace *::after, .info-dialog * { scroll-behavior: auto !important; animation-duration: .01ms !important; transition-duration: .01ms !important; }
}
</style>

@include('associate._campo')
<main class="project-workspace ui-page member-page" id="associate-workspace" data-has-limits="{{ $hasConfiguredLimits ? '1' : '0' }}">
    <div class="pw-tab-progress" id="pw-tab-progress" aria-hidden="true"><span></span></div>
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
                <a class="pw-hero-action pw-hero-action--accent" href="{{ $projectSimulatorUrl }}" aria-label="Simular entregas" title="Simular entregas">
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
                        <span><i class="ph ph-calendar-dots" aria-hidden="true"></i><span class="meta-text">{{ $projectPeriod }}</span></span>
                    @endif
                    @if($projectCustomerLabel)
                        <span><i class="ph ph-buildings" aria-hidden="true"></i><span class="meta-text">{{ $projectCustomerLabel }}</span></span>
                    @endif
                </div>
            </div>
        </div>

        <div class="pw-hero-stats" id="pw-hero-highlights" aria-live="polite">
            <div class="pw-hero-stat">
                <span><i class="ph-fill ph-wallet" aria-hidden="true"></i> Líquido</span>
                <strong data-hero-stat="net">—</strong>
            </div>
            <div class="pw-hero-stat">
                <span><i class="ph-fill ph-check-circle" aria-hidden="true"></i> Já pago</span>
                <strong data-hero-stat="paid">—</strong>
            </div>
            @if($hasConfiguredLimits)
                <div class="pw-hero-stat">
                    <span><i class="ph-fill ph-gauge" aria-hidden="true"></i> Saldo da cota</span>
                    <strong data-hero-stat="remaining">—</strong>
                </div>
            @else
                <div class="pw-hero-stat">
                    <span><i class="ph-fill ph-clock-countdown" aria-hidden="true"></i> A receber</span>
                    <strong data-hero-stat="receivable">—</strong>
                </div>
            @endif
        </div>
    </header>

    <div class="tabs-wrap ui-tabs-wrap ui-tabs-wrap--sticky">
        <nav class="tabs ui-tabs" aria-label="Seções do projeto" role="tablist">
            <button class="tab ui-tab active" type="button" id="aw-tab-summary" aria-controls="aw-content" data-section="summary" role="tab" aria-selected="true"><i class="ph-fill ph-chart-donut"></i><span>Resumo</span></button>
            <button class="tab ui-tab" type="button" id="aw-tab-deliveries" aria-controls="aw-content" data-section="deliveries" role="tab" aria-selected="false"><i class="ph-fill ph-package"></i><span>Entregas</span><span class="tab-count" data-tab-count="deliveries" hidden></span></button>
            <button class="tab ui-tab" type="button" id="aw-tab-receipts" aria-controls="aw-content" data-section="receipts" role="tab" aria-selected="false"><i class="ph-fill ph-receipt"></i><span>Comprovantes</span><span class="tab-count" data-tab-count="receipts" hidden></span></button>
            <button class="tab ui-tab" type="button" id="aw-tab-prices" aria-controls="aw-content" data-section="prices" role="tab" aria-selected="false"><i class="ph-fill ph-tag"></i><span>Preços</span></button>
            @if($hasConfiguredLimits)
                <button class="tab ui-tab" type="button" id="aw-tab-limits" aria-controls="aw-content" data-section="limits" role="tab" aria-selected="false"><i class="ph-fill ph-gauge"></i><span>Limites</span><span class="tab-count" data-tab-count="limits" hidden></span></button>
            @endif
        </nav>
    </div>

    <section class="project-content" id="aw-content" role="tabpanel" aria-labelledby="aw-tab-summary" aria-live="polite" aria-busy="true">
        <section class="section-shell"><div class="section-body"><div class="skeleton-list">@for($index = 0; $index < 4; $index++)<div class="skeleton"></div>@endfor</div></div></section>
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
    const HAS_LIMITS = @json($hasConfiguredLimits);
    const root = document.getElementById('aw-content');
    const dialog = document.getElementById('workspace-info-dialog');
    const dialogTitle = document.getElementById('workspace-info-title');
    const dialogBody = document.getElementById('workspace-info-body');

    const state = {
        section: 'summary',
        deliveryView: 'deliveries', // 'deliveries' | 'distributions'
        financeView: 'receipts',    // 'receipts' | 'payments'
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
    };

    const sections = {
        summary: { title: 'Resumo do projeto', subtitle: 'Valores principais e gráficos das suas entregas.', icon: 'ph-chart-donut', tone: 'var(--blue)', soft: 'var(--blue-soft)' },
        deliveries: { title: 'Entregas e destinos', subtitle: 'Entregas físicas e para quais clientes foram destinadas.', icon: 'ph-package', tone: 'var(--amber)', soft: 'var(--amber-soft)' },
        receipts: { title: 'Comprovantes e pagamentos', subtitle: 'Documentos emitidos e valores já pagos.', icon: 'ph-receipt', tone: 'var(--purple)', soft: 'var(--purple-soft)' },
        prices: { title: 'Tabela de preços', subtitle: 'Valor pago por produto em cada destino.', icon: 'ph-tag', tone: 'var(--cyan)', soft: 'var(--cyan-soft)' },
        ...(HAS_LIMITS ? { limits: { title: 'Produtos e limites', subtitle: 'Quanto foi entregue e quanto ainda está disponível.', icon: 'ph-gauge', tone: 'var(--purple)', soft: 'var(--purple-soft)' } } : {}),
    };

    const info = {
        summary: ['Como ler o resumo', 'Aqui exibimos apenas valores em reais (R$). Quantidades físicas não são somadas entre si porque cada produto usa uma unidade diferente (kg, unidade, litro ou maço). Toque nos gráficos para ver detalhes.'],
        deliveries: ['Sobre entregas e destinos', 'Em "Por entrega", cada cartão mostra a entrega física e, se expandido, os destinos vinculados. Em "Entregas por destino", você vê cada parcela enviada a um cliente com preço e valor bruto.'],
        receipts: ['Sobre comprovantes e pagamentos', 'Em "Comprovantes", estão os documentos financeiros emitidos (toque em Abrir PDF). Em "Pagamentos", ficam os valores já pagos vinculados a esses comprovantes.'],
        prices: ['Sobre os preços', 'O valor final depende do destino da distribuição. Quando o mesmo produto tem preços diferentes, destacamos o maior preço disponível.'],
        limits: ['Como ler os limites', 'Cada produto exibe preço de referência, entregue, limite configurado e saldo restante. Verde indica livre, amarelo alerta proximidade e vermelho indica limite atingido.'],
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
        const net = Number(data.total_net || 0);
        const paid = Number(data.paid || 0);
        const receivable = Math.max(0, net - paid);
        const netEl = document.querySelector('[data-hero-stat="net"]');
        const paidEl = document.querySelector('[data-hero-stat="paid"]');
        const remEl = document.querySelector('[data-hero-stat="remaining"]');
        const recEl = document.querySelector('[data-hero-stat="receivable"]');
        if (netEl) netEl.textContent = money(net);
        if (paidEl) paidEl.textContent = money(paid);
        if (remEl) remEl.textContent = data.financial_remaining == null ? 'Sem limite' : money(data.financial_remaining);
        if (recEl) recEl.textContent = money(receivable);

        const counts = data.analytics?.counts || {};
        ['deliveries', 'receipts', 'limits'].forEach(key => {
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

    function syncBottomNav(section) {
        document.querySelectorAll('#app-portal-navigation .nav-tab[data-nav-key]').forEach(btn => {
            const active = btn.dataset.navKey === section;
            btn.classList.toggle('active', active);
            if (active) btn.setAttribute('aria-current', 'page');
            else btn.removeAttribute('aria-current');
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

    const tabProgress = document.getElementById('pw-tab-progress');
    const setTabProgress = active => {
        if (tabProgress) tabProgress.classList.toggle('is-active', Boolean(active));
    };
    const animatePanelEnter = el => {
        if (!el) return;
        const reduced = window.matchMedia?.('(prefers-reduced-motion: reduce)').matches;
        if (reduced) return;
        el.classList.remove('pw-panel-enter');
        void el.offsetWidth;
        el.classList.add('pw-panel-enter');
    };
    const loading = (sectionKey = state.section) => {
        const s = sections[sectionKey] || sections.summary;
        const kpiBlock = sectionKey === 'summary' || sectionKey === 'limits'
            ? '<div class="skeleton-kpis"><div class="skeleton is-kpi"></div><div class="skeleton is-kpi"></div><div class="skeleton is-kpi"></div></div>'
            : '<div class="skeleton-list" style="margin-bottom:10px"><div class="skeleton is-bar"></div></div>';
        const cards = sectionKey === 'deliveries' || sectionKey === 'prices'
            ? '<div class="skeleton-list"><div class="skeleton is-card"></div><div class="skeleton is-card"></div></div>'
            : '<div class="skeleton-list"><div class="skeleton"></div><div class="skeleton"></div><div class="skeleton"></div></div>';
        return `<section class="section-shell pw-panel-enter" aria-busy="true">
            <header class="section-head" style="--section-tone:${s.tone};--section-soft:${s.soft}">
                <div class="section-title"><span class="section-title-icon"><i class="ph-fill ${esc(s.icon)}"></i></span>
                <div class="section-copy"><h2>${esc(s.title)}</h2><p>${esc(s.subtitle)}</p></div></div>
                <div class="section-actions"><span class="skeleton-status-pill"><span class="pw-spinner" aria-hidden="true"></span>Carregando…</span></div>
            </header>
            <div class="section-body">${kpiBlock}${cards}</div>
        </section>`;
    };
    const loadingList = () => `<div class="skeleton-list pw-panel-enter">${Array.from({ length: 3 }, () => '<div class="skeleton"></div>').join('')}</div>`;
    const empty = (title, text, icon = 'ph-inbox', actionsHtml = '') => `<div class="state-box"><div><span class="state-icon"><i class="ph-fill ${esc(icon)}"></i></span><strong>${esc(title)}</strong><p>${esc(text)}</p>${actionsHtml ? `<div class="state-actions">${actionsHtml}</div>` : ''}</div></div>`;
    const errorBox = message => `<div class="state-box error"><div><span class="state-icon"><i class="ph-fill ph-warning-circle"></i></span><strong>Não foi possível carregar</strong><p>${esc(message)}</p><div class="state-actions"><button class="btn primary" type="button" onclick="awRefresh()"><i class="ph ph-arrows-clockwise"></i>Tentar novamente</button></div></div></div>`;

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

    window.addEventListener('bento:navigation-action', event => {
        const action = String(event.detail?.action || '');
        if (!action.startsWith('pw:')) return;
        const target = action.slice(3);
        if (sections[target]) setSection(target);
    });

    function currentEndpointKey() {
        if (state.section === 'deliveries') return state.deliveryView;
        if (state.section === 'receipts') return state.financeView;
        return state.section;
    }

    function setSection(section, options = {}) {
        if (section === 'distributions') {
            state.deliveryView = 'distributions';
            section = 'deliveries';
        } else if (section === 'payments') {
            state.financeView = 'payments';
            section = 'receipts';
        }
        if (!sections[section]) section = 'summary';
        state.section = section;
        state.page = 1;

        document.querySelectorAll('.tab[data-section]').forEach(button => {
            const active = button.dataset.section === section;
            button.classList.toggle('active', active);
            button.setAttribute('aria-selected', active ? 'true' : 'false');
            active ? button.setAttribute('aria-current', 'page') : button.removeAttribute('aria-current');
        });
        syncBottomNav(section);
        document.getElementById('aw-content')?.setAttribute('aria-labelledby', `aw-tab-${section}`);
        if (!options.skipHash) history.replaceState(history.state || {}, '', `#${section}`);
        load({ preserveShell: false });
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

    window.awSetDeliveryView = view => {
        if (state.deliveryView === view) return;
        state.deliveryView = view;
        state.page = 1;
        load({ preserveShell: false });
    };
    window.awSetFinanceView = view => {
        if (state.financeView === view) return;
        state.financeView = view;
        state.page = 1;
        load({ preserveShell: false });
    };

    async function api(url) {
        const response = await fetch(url, { headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' }, signal: state.abort?.signal });
        const data = await response.json().catch(() => ({ message: 'O servidor retornou uma resposta inválida.' }));
        if (!response.ok) throw new Error(data.message || 'Não foi possível carregar os dados.');
        return data;
    }

    function params(endpointKey) {
        const filters = state.filters[endpointKey] || {};
        const p = new URLSearchParams({ page: String(state.page) });
        if (filters.search) p.set('search', filters.search);
        if (filters.status) p.set('status', filters.status);
        return p.toString();
    }

    async function load({ preserveShell = false } = {}) {
        state.abort?.abort();
        const controller = new AbortController();
        state.abort = controller;
        const endpointKey = currentEndpointKey();
        const host = preserveShell ? document.getElementById('aw-results-host') : null;
        root.setAttribute('aria-busy', 'true');
        setTabProgress(true);
        if (host) {
            host.innerHTML = loadingList();
        } else {
            root.classList.add('is-switching');
            root.innerHTML = loading(state.section);
        }

        try {
            const data = await api(`${AW_BASE}/data/${endpointKey}?${params(endpointKey)}`);
            if (controller.signal.aborted || state.abort !== controller) return;
            if (endpointKey === 'summary') {
                state.summaryData = data;
                updateHeroStats(data);
                renderSummary(data);
            } else if (endpointKey === 'limits') {
                renderLimits(data);
            } else if (endpointKey === 'prices') {
                renderPrices(data);
            } else if (endpointKey === 'deliveries') {
                renderDeliveries(data);
            } else if (endpointKey === 'distributions') {
                renderDistributions(data);
            } else if (endpointKey === 'receipts') {
                renderReceipts(data);
            } else if (endpointKey === 'payments') {
                renderPayments(data);
            }
            if (!preserveShell) {
                animatePanelEnter(root.firstElementChild);
            } else {
                animatePanelEnter(document.getElementById('aw-results-host'));
            }
        } catch (e) {
            if (e.name !== 'AbortError' && !controller.signal.aborted && state.abort === controller) {
                const targetHost = document.getElementById('aw-results-host');
                if (preserveShell && targetHost) targetHost.innerHTML = errorBox(e.message);
                else root.innerHTML = `<section class="section-shell pw-panel-enter"><div class="section-body">${errorBox(e.message)}</div></section>`;
            }
        } finally {
            if (state.abort === controller) {
                root.setAttribute('aria-busy', 'false');
                root.classList.remove('is-switching');
                setTabProgress(false);
            }
        }
    }

    window.awRefresh = () => load({ preserveShell: false });

    /* ==================== Gráficos Interativos ==================== */
    function buildMonthlyChartSvg(months) {
        const padL = 52, padR = 16, padT = 16, padB = 34;
        const colW = Math.max(54, Math.min(88, Math.floor(540 / Math.max(months.length, 1))));
        const innerW = Math.max(240, months.length * colW);
        const W = padL + innerW + padR, H = 210, chartH = H - padT - padB;
        const maxVal = Math.max(...months.map(m => Math.max(Number(m.gross || 0), Number(m.net || 0))), 1);

        const gridLines = [0, 0.5, 1].map(step => {
            const y = padT + chartH - (step * chartH);
            return `<line x1="${padL}" y1="${y.toFixed(1)}" x2="${W - padR}" y2="${y.toFixed(1)}" stroke="var(--border)" stroke-dasharray="${step === 0 ? 'none' : '3 4'}" />
                <text x="${padL - 8}" y="${(y + 4).toFixed(1)}" text-anchor="end" class="pw-chart-axis">${esc(shortMoney(maxVal * step))}</text>`;
        }).join('');

        const linePoints = [];
        const bars = months.map((m, idx) => {
            const cx = padL + (idx * colW) + (colW / 2);
            const gVal = Number(m.gross || 0), nVal = Number(m.net || 0);
            const gH = Math.max(gVal > 0 ? 4 : 0, (gVal / maxVal) * chartH);
            const nH = Math.max(nVal > 0 ? 4 : 0, (nVal / maxVal) * chartH);
            const bw = Math.min(18, Math.floor(colW * 0.28));
            linePoints.push(`${cx.toFixed(1)},${(padT + chartH - nH).toFixed(1)}`);
            return `<g class="pw-svg-point" role="button" tabindex="0" onclick="awSelectChartItem(${idx})" aria-label="${esc(m.label)}">
                <rect x="${(cx - colW / 2 + 2).toFixed(1)}" y="${padT}" width="${(colW - 4).toFixed(1)}" height="${chartH}" fill="transparent" />
                <rect x="${(cx - bw - 2).toFixed(1)}" y="${(padT + chartH - gH).toFixed(1)}" width="${bw}" height="${gH.toFixed(1)}" rx="4" fill="var(--blue)" opacity="0.82" />
                <rect x="${(cx + 2).toFixed(1)}" y="${(padT + chartH - nH).toFixed(1)}" width="${bw}" height="${nH.toFixed(1)}" rx="4" fill="var(--green)" />
                <text x="${cx.toFixed(1)}" y="${H - 12}" text-anchor="middle" class="pw-chart-label">${esc(m.label)}</text>
            </g>`;
        }).join('');

        const trendLine = linePoints.length > 1 ? `<polyline fill="none" stroke="var(--amber)" stroke-width="2" stroke-linejoin="round" points="${linePoints.join(' ')}" />` : '';
        const trendDots = linePoints.map((pt, idx) => { const [x, y] = pt.split(','); return `<circle cx="${x}" cy="${y}" r="${state.selectedChartIndex === idx ? 5 : 3.2}" fill="var(--surface)" stroke="var(--amber)" stroke-width="2" onclick="awSelectChartItem(${idx})" />`; }).join('');

        return `<div class="pw-chart-legend"><span><i style="background:var(--blue)"></i>Bruto</span><span><i style="background:var(--green)"></i>Líquido</span><span><i style="background:var(--amber)"></i>Tendência</span></div>
            <div class="pw-svg-scroll"><svg class="pw-bar-svg" viewBox="0 0 ${W} ${H}" style="min-width:${Math.min(W, 340)}px" role="img" aria-label="Evolução mensal">${gridLines}${bars}${trendLine}${trendDots}</svg></div>`;
    }

    function buildProductBars(products) {
        const max = Math.max(...products.map(p => Number(p.gross || 0)), 1);
        return `<div class="pw-hbar-list">${products.map((p, idx) => {
            const color = chartPalette[idx % chartPalette.length];
            const width = Math.max(4, (Number(p.gross || 0) / max) * 100);
            return `<button type="button" class="pw-hbar-item ${state.selectedChartIndex === idx ? 'is-selected' : ''}" style="--bar-color:${color}" onclick="awSelectChartItem(${idx})">
                <div class="pw-hbar-head">
                    <span class="pw-hbar-thumb">${campoProductImage(p, 24)}</span>
                    <div class="pw-hbar-copy"><strong>${esc(p.product_name || 'Produto')}</strong><span>${qty(p.quantity)} ${esc(p.unit || 'un')}</span></div>
                    <div class="pw-hbar-right"><span class="pw-bar-val">${money(p.gross)}</span><small>${pct(p.share_percent)}</small></div>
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
            return `<button type="button" class="pw-hbar-item ${state.selectedChartIndex === idx ? 'is-selected' : ''}" style="--bar-color:${color}" onclick="awSelectChartItem(${idx})">
                <div class="pw-hbar-head">
                    <span class="pw-hbar-thumb"><i class="ph-fill ph-map-pin" style="font-size:16px"></i></span>
                    <div class="pw-hbar-copy"><strong>${esc(d.customer || 'Destino')}</strong><span>${Number(d.count || 0)} registro(s)</span></div>
                    <div class="pw-hbar-right"><span class="pw-bar-val">${money(d.gross)}</span><small>${pct(d.share_percent)}</small></div>
                </div>
                <div class="pw-hbar-track"><span class="pw-hbar-fill" style="width:${width.toFixed(1)}%"></span></div>
            </button>`;
        }).join('')}</div>`;
    }

    function renderAnalyticsBody() {
        const stage = document.getElementById('pw-chart-stage');
        const detail = document.getElementById('pw-chart-detail');
        if (!stage) return;
        const analytics = state.summaryData?.analytics || {};
        const noDataActions = `<button type="button" class="btn primary" onclick="awSetSection('prices')"><i class="ph ph-tag"></i>Ver preços</button>`;

        if (state.chartMode === 'monthly') {
            stage.innerHTML = (analytics.by_month || []).length ? buildMonthlyChartSvg(analytics.by_month) : empty('Sem entregas confirmadas ainda', 'O gráfico mensal aparecerá assim que houver entregas destinadas.', 'ph-chart-line-up', noDataActions);
        } else if (state.chartMode === 'products') {
            stage.innerHTML = (analytics.by_product || []).length ? buildProductBars(analytics.by_product) : empty('Nenhum produto contabilizado', 'Os produtos entregues aparecerão aqui.', 'ph-package', noDataActions);
        } else {
            stage.innerHTML = (analytics.by_destination || []).length ? buildDestinationBars(analytics.by_destination) : empty('Nenhum destino registrado ainda', 'Os clientes que receberam suas entregas aparecerão aqui.', 'ph-map-pin', noDataActions);
        }

        if (detail) {
            let html = '';
            if (state.selectedChartIndex !== null) {
                if (state.chartMode === 'monthly') {
                    const m = (analytics.by_month || [])[state.selectedChartIndex];
                    if (m) html = `<strong>${esc(m.label)}</strong> · ${Number(m.count || 0)} entrega(s) · Bruto: <strong>${money(m.gross)}</strong> · Líquido: <strong>${money(m.net)}</strong>`;
                } else if (state.chartMode === 'products') {
                    const p = (analytics.by_product || [])[state.selectedChartIndex];
                    if (p) html = `<strong>${esc(p.product_name)}</strong> · ${qty(p.quantity)} ${esc(p.unit || 'un')} · Bruto: <strong>${money(p.gross)}</strong> (${pct(p.share_percent)})`;
                } else {
                    const d = (analytics.by_destination || [])[state.selectedChartIndex];
                    if (d) html = `<strong>${esc(d.customer)}</strong> · ${Number(d.count || 0)} registro(s) · Bruto: <strong>${money(d.gross)}</strong> (${pct(d.share_percent)})`;
                }
            }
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
        animatePanelEnter(document.getElementById('pw-chart-stage'));
    };
    window.awSelectChartItem = idx => { state.selectedChartIndex = state.selectedChartIndex === idx ? null : idx; renderAnalyticsBody(); };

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
            ? `<div class="quota-alert ${raw >= 100 ? 'danger' : 'warning'}" role="status"><i class="ph-fill ${raw >= 100 ? 'ph-warning-circle' : 'ph-gauge'}"></i><div><strong>${raw >= 100 ? 'Limite financeiro atingido' : 'Cota próxima do limite'}</strong><span>${raw >= 100 ? 'Todo o limite previsto neste projeto foi comprometido.' : 'Acompanhe o saldo antes de planejar novas entregas.'}</span></div></div>`
            : '';

        const counts = data.analytics?.counts || {};
        const showLimitsCard = hasLimit;

        root.innerHTML = `<section class="section-shell">${sectionHead('', 'summary')}<div class="section-body">
            ${quotaAlert}

            <div class="pw-kpi-grid">
                <article class="pw-kpi-card" style="--kpi-tone:var(--green-strong);--kpi-soft:var(--green-soft)">
                    <div class="pw-kpi-top"><span class="pw-kpi-label">Valor líquido das entregas</span><span class="pw-kpi-icon"><i class="ph-fill ph-wallet"></i></span></div>
                    <div class="pw-kpi-value">${money(net)}</div>
                    <span class="pw-kpi-hint">Após ${adjLabel}</span>
                </article>
                <article class="pw-kpi-card" style="--kpi-tone:var(--blue);--kpi-soft:var(--blue-soft)">
                    <div class="pw-kpi-top"><span class="pw-kpi-label">Já pago</span><span class="pw-kpi-icon"><i class="ph-fill ph-check-circle"></i></span></div>
                    <div class="pw-kpi-value">${money(paid)}</div>
                    ${receivable > 0.005 ? `<span class="pw-kpi-pill is-pending">A receber: ${money(receivable)}</span>` : (net > 0 ? '<span class="pw-kpi-pill">Tudo quitado</span>' : '<span class="pw-kpi-hint">Nenhum pagamento ainda</span>')}
                </article>
                <article class="pw-kpi-card" style="--kpi-tone:var(--purple);--kpi-soft:var(--purple-soft)">
                    <div class="pw-kpi-top"><span class="pw-kpi-label">Cota comprometida</span><span class="pw-kpi-icon"><i class="ph-fill ph-gauge"></i></span></div>
                    <div class="pw-kpi-value">${money(committed)}</div>
                    <span class="pw-kpi-hint">Bruto com destino</span>
                </article>
                ${showLimitsCard ? `<article class="pw-kpi-card" style="--kpi-tone:var(--amber);--kpi-soft:var(--amber-soft)">
                    <div class="pw-kpi-top"><span class="pw-kpi-label">Saldo da cota</span><span class="pw-kpi-icon"><i class="ph-fill ph-coins"></i></span></div>
                    <div class="pw-kpi-value">${money(available)}</div>
                    <span class="pw-kpi-hint">Limite: ${money(limitTotal)}</span>
                </article>` : `<article class="pw-kpi-card" style="--kpi-tone:var(--cyan);--kpi-soft:var(--cyan-soft)">
                    <div class="pw-kpi-top"><span class="pw-kpi-label">Ainda a receber</span><span class="pw-kpi-icon"><i class="ph-fill ph-clock-countdown"></i></span></div>
                    <div class="pw-kpi-value">${money(receivable)}</div>
                    <span class="pw-kpi-hint">Saldo líquido em aberto</span>
                </article>`}
            </div>

            <div class="pw-visual-grid">
                ${showLimitsCard ? `<article class="pw-subcard">
                    <div class="pw-subcard-head">
                        <div class="pw-subcard-title"><span class="pw-subcard-icon" style="--card-tone:${donutTone};--card-soft:var(--soft)"><i class="ph-fill ph-chart-donut"></i></span><div><h3>Uso da sua cota</h3><p>Limite financeiro utilizado</p></div></div>
                        <a class="btn" href="${AW_SIMULATOR_URL}" style="min-height:34px;padding:0 11px;font-size:12px"><i class="ph ph-calculator"></i>Simular</a>
                    </div>
                    <div class="pw-donut-box">
                        <div class="pw-donut-svg-wrap" role="img" aria-label="${pct(raw)} utilizado">
                            <svg class="pw-donut-svg" viewBox="0 0 140 140"><circle class="pw-donut-track" cx="70" cy="70" r="${radius}" /><circle class="pw-donut-arc" cx="70" cy="70" r="${radius}" stroke="${donutTone}" stroke-dasharray="${circumference.toFixed(2)}" stroke-dashoffset="${dashOffset.toFixed(2)}" /></svg>
                            <div class="pw-donut-center"><strong>${pct(raw)}</strong><span>utilizado</span></div>
                        </div>
                        <div class="pw-donut-legend">
                            <div class="pw-legend-row"><i class="pw-legend-dot" style="background:var(--border-strong)"></i><span>Limite</span><strong>${money(limitTotal)}</strong></div>
                            <div class="pw-legend-row"><i class="pw-legend-dot" style="background:${donutTone}"></i><span>Comprometido</span><strong>${money(committed)}</strong></div>
                            <div class="pw-legend-row"><i class="pw-legend-dot" style="background:var(--green)"></i><span>Saldo</span><strong>${money(available)}</strong></div>
                        </div>
                    </div>
                </article>` : ''}

                <article class="pw-subcard">
                    <div class="pw-subcard-head"><div class="pw-subcard-title"><span class="pw-subcard-icon" style="--card-tone:var(--blue);--card-soft:var(--blue-soft)"><i class="ph-fill ph-chart-bar"></i></span><div><h3>Fluxo do seu valor</h3><p>Bruto, ajustes, líquido e pago</p></div></div></div>
                    <div class="pw-flow-list">
                        <div class="pw-flow-row"><div class="pw-flow-meta"><span>Bruto confirmado</span><span class="pw-flow-value">${money(gross)}</span></div><div class="pw-flow-track"><span class="pw-flow-fill" style="--bar-tone:var(--blue);width:${((gross / chartMax) * 100).toFixed(1)}%"></span></div></div>
                        ${adjValue > 0.005 ? `<div class="pw-flow-row"><div class="pw-flow-meta"><span>${adjustment > 0.005 ? 'Acréscimos' : 'Taxas e descontos'} (${pct2(data.effective_fee_percentage)})</span><span class="pw-flow-value">${adjSignal}${money(adjValue)}</span></div><div class="pw-flow-track"><span class="pw-flow-fill" style="--bar-tone:var(--amber);width:${Math.max(3, (adjValue / chartMax) * 100).toFixed(1)}%"></span></div></div>` : ''}
                        <div class="pw-flow-row"><div class="pw-flow-meta"><span>Valor líquido das entregas</span><span class="pw-flow-value">${money(net)}</span></div><div class="pw-flow-track"><span class="pw-flow-fill" style="--bar-tone:var(--purple);width:${((net / chartMax) * 100).toFixed(1)}%"></span></div></div>
                        <div class="pw-flow-row"><div class="pw-flow-meta"><span>Valor pago</span><span class="pw-flow-value">${money(paid)}</span></div><div class="pw-flow-track"><span class="pw-flow-fill" style="--bar-tone:var(--green);width:${((paid / chartMax) * 100).toFixed(1)}%"></span></div></div>
                        ${receivable > 0.005 ? `<div class="pw-flow-row"><div class="pw-flow-meta"><span>Ainda a receber</span><span class="pw-flow-value">${money(receivable)}</span></div><div class="pw-flow-track"><span class="pw-flow-fill" style="--bar-tone:var(--cyan);width:${((receivable / chartMax) * 100).toFixed(1)}%"></span></div></div>` : ''}
                    </div>
                    <div class="pw-received-strip"><div class="pw-received-strip-meta"><span>Recebimento do líquido</span><strong>${pct(receivedPct)} pago</strong></div><div class="pw-flow-track"><span class="pw-flow-fill" style="--bar-tone:var(--green);width:${receivedPct.toFixed(1)}%"></span></div></div>
                </article>
            </div>

            <article class="pw-subcard">
                <div class="pw-subcard-head"><div class="pw-subcard-title"><span class="pw-subcard-icon" style="--card-tone:var(--green-strong);--card-soft:var(--green-soft)"><i class="ph-fill ph-trend-up"></i></span><div><h3>Gráficos das suas entregas</h3><p>Toque em um item para ver detalhes</p></div></div></div>
                <div class="pw-chart-tabs" role="tablist">
                    <button type="button" class="pw-chart-tab ${state.chartMode === 'monthly' ? 'is-active' : ''}" data-pw-chart="monthly" role="tab" aria-selected="${state.chartMode === 'monthly' ? 'true' : 'false'}" onclick="awSetChartMode('monthly')"><i class="ph ph-chart-line-up"></i>Mensal</button>
                    <button type="button" class="pw-chart-tab ${state.chartMode === 'products' ? 'is-active' : ''}" data-pw-chart="products" role="tab" aria-selected="${state.chartMode === 'products' ? 'true' : 'false'}" onclick="awSetChartMode('products')"><i class="ph ph-package"></i>Produtos</button>
                    <button type="button" class="pw-chart-tab ${state.chartMode === 'destinations' ? 'is-active' : ''}" data-pw-chart="destinations" role="tab" aria-selected="${state.chartMode === 'destinations' ? 'true' : 'false'}" onclick="awSetChartMode('destinations')"><i class="ph ph-map-pin"></i>Destinos</button>
                </div>
                <div class="pw-chart-stage" id="pw-chart-stage"></div>
                <div class="pw-chart-detail" id="pw-chart-detail" hidden></div>
            </article>

            <details class="pw-breakdown-details">
                <summary><span class="pw-subcard-icon" style="--card-tone:var(--pw-brand);--card-soft:var(--surface)"><i class="ph-fill ph-list-numbers"></i></span><div><strong style="display:block;font-size:14px">Entenda o cálculo do seu valor</strong><small style="color:var(--muted);font-size:12px">Toque para expandir taxas e descontos</small></div></summary>
                <div class="metric-table">
                    ${metric('var(--purple)', 'var(--purple-soft)', 'ph-gauge', 'Cota comprometida', 'Bruto das entregas com destino confirmado', money(committed))}
                    ${hasLimit ? metric('var(--green-strong)', 'var(--green-soft)', 'ph-wallet', 'Saldo da cota', 'Valor bruto ainda disponível', money(available)) : ''}
                    ${metric('var(--blue)', 'var(--blue-soft)', 'ph-coins', 'Entregas confirmadas', 'Bruto antes dos ajustes', money(gross))}
                    <div class="metric-row" style="--metric-tone:var(--amber);--metric-soft:var(--amber-soft)"><span class="metric-icon"><i class="ph-fill ph-percent"></i></span><div class="metric-copy"><span>${adjustment > 0.005 ? 'Acréscimos e ajustes' : 'Taxas e descontos'}</span><strong>${pct2(data.effective_fee_percentage)} efetivos</strong></div><span class="metric-value">${adjSignal}${money(adjValue)}</span>${breakdownHtml}</div>
                    ${metric('var(--purple)', 'var(--purple-soft)', 'ph-receipt', 'Valor líquido das entregas', 'Resultado final após taxas', money(net))}
                    ${metric('var(--green-strong)', 'var(--green-soft)', 'ph-check-circle', 'Valor pago', 'Pagamentos já registrados', money(paid))}
                    ${data.project?.payment_forecast ? metric('var(--cyan)', 'var(--cyan-soft)', 'ph-calendar-check', 'Previsão de pagamento', data.project.payment_forecast_note || 'Estimativa do projeto', esc(data.project.payment_forecast)) : ''}
                </div>
            </details>

            <div class="pw-quick-links">
                <button type="button" class="pw-quick-link" style="--ql-tone:var(--amber)" onclick="awSetSection('deliveries')"><i class="ph-fill ph-package"></i><div><strong>Entregas</strong><span>${Number(counts.deliveries || 0)} registro(s)</span></div></button>
                <button type="button" class="pw-quick-link" style="--ql-tone:var(--purple)" onclick="awSetSection('receipts')"><i class="ph-fill ph-receipt"></i><div><strong>Comprovantes</strong><span>${Number(counts.receipts || 0)} vigente(s)</span></div></button>
                <button type="button" class="pw-quick-link" style="--ql-tone:var(--cyan)" onclick="awSetSection('prices')"><i class="ph-fill ph-tag"></i><div><strong>Preços</strong><span>Consultar tabela</span></div></button>
                ${HAS_LIMITS ? `<button type="button" class="pw-quick-link" style="--ql-tone:var(--green-strong)" onclick="awSetSection('limits')"><i class="ph-fill ph-gauge"></i><div><strong>Limites</strong><span>${Number(counts.limits || 0)} produto(s)</span></div></button>` : ''}
            </div>
        </div></section>`;

        renderAnalyticsBody();
    }

    function metric(tone, soft, icon, label, help, value) {
        return `<div class="metric-row" style="--metric-tone:${tone};--metric-soft:${soft}"><span class="metric-icon"><i class="ph-fill ${icon}"></i></span><div class="metric-copy"><span>${esc(label)}</span><strong>${esc(help)}</strong></div><span class="metric-value">${value}</span></div>`;
    }

    /* ==================== Limites ==================== */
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
                <div class="table-cell product-wide" data-label="Produto"><div class="product-cell"><span class="product-icon">${campoProductImage(p, 24)}</span><div class="product-copy"><strong>${esc(name)}</strong><span>${esc(unit || 'un')}</span></div></div></div>
                <div class="table-cell value" data-label="Preço">${price > 0 ? money(price) : '—'}</div>
                <div class="table-cell value" data-label="Entregue">${qty(delivered)} ${esc(unit)}</div>
                <div class="table-cell value" data-label="Limite">${has ? `${qty(max)} ${esc(unit)}` : 'Sem limite'}</div>
                <div class="table-cell value" data-label="Disponível">${has ? `${qty(Math.max(0, Number(remaining || 0)))} ${esc(unit)}` : 'Livre'}</div>
                <div class="table-cell progress-cell" data-label="Uso">${has ? `<div class="tiny-progress"><span style="width:${clamp(raw)}%"></span></div><div class="progress-caption"><span>${pct(raw)}</span><span>${Number(raw) >= 100 ? 'Atingido' : Number(raw) >= 80 ? 'Atenção' : 'Disponível'}</span></div>` : '<span class="status-badge approved">Sem limite</span>'}</div>
            </div>`;
        }).join('');
        listHost.innerHTML = rows ? `<div class="data-table limits-table"><div class="table-head"><span>Produto</span><span>Preço</span><span>Entregue</span><span>Limite</span><span>Disponível</span><span>Uso</span></div>${rows}</div>` : empty('Nenhum produto neste filtro', 'Limpe a busca ou troque o filtro.', 'ph-package');
    }

    window.awLimitsFilter = filter => {
        state.limitsFilter = filter;
        document.querySelectorAll('[data-limit-filter]').forEach(btn => btn.classList.toggle('is-active', btn.dataset.limitFilter === filter));
        renderLimitsRows();
    };
    window.awLimitsSearch = val => { state.limitsSearch = val || ''; renderLimitsRows(); };

    function renderLimits(data) {
        state.limitsData = data;
        const s = data.summary || {}, products = data.products || [];
        const financialPercent = s.financial_limit === null ? 0 : (Number(s.financial_limit) > 0 ? Number(s.financial_consumed || 0) / Number(s.financial_limit) * 100 : 0);
        root.innerHTML = `<section class="section-shell">${sectionHead(`${products.length} item(ns)`, 'limits')}<div class="section-body">
            <div class="kpis">
                <article class="kpi purple"><span>Limite financeiro</span><strong>${s.financial_limit === null ? 'Sem limite' : money(s.financial_limit)}</strong></article>
                <article class="kpi amber"><span>Utilizado</span><strong>${money(s.financial_consumed)}</strong></article>
                <article class="kpi green"><span>Disponível</span><strong>${s.financial_remaining === null ? 'Sem limite' : money(s.financial_remaining)}</strong></article>
                <article class="kpi"><span>Uso da cota</span><strong>${s.financial_limit === null ? 'Livre' : pct(financialPercent)}</strong></article>
            </div>
            ${products.length ? `<div class="filterbar single"><div class="searchbox"><i class="ph ph-magnifying-glass"></i><input class="filter-input" type="search" value="${esc(state.limitsSearch)}" placeholder="Filtrar produto..." oninput="awLimitsSearch(this.value)"></div></div>
            <div class="pw-chip-row">
                <button type="button" class="pw-chip-btn ${state.limitsFilter === 'all' ? 'is-active' : ''}" data-limit-filter="all" onclick="awLimitsFilter('all')">Todos</button>
                <button type="button" class="pw-chip-btn ${state.limitsFilter === 'available' ? 'is-active' : ''}" data-limit-filter="available" onclick="awLimitsFilter('available')">Disponíveis</button>
                <button type="button" class="pw-chip-btn ${state.limitsFilter === 'warning' ? 'is-active' : ''}" data-limit-filter="warning" onclick="awLimitsFilter('warning')">Perto</button>
                <button type="button" class="pw-chip-btn ${state.limitsFilter === 'full' ? 'is-active' : ''}" data-limit-filter="full" onclick="awLimitsFilter('full')">Atingidos</button>
            </div>` : ''}
            <div id="pw-limits-list-host"></div>
        </div></section>`;
        renderLimitsRows();
    }

    /* ==================== Helpers de Shell Persistente para Busca (Não fecha teclado SGC!) ==================== */
    function ensureSearchShell(sectionKey, controlsHtml, countText) {
        const existingShell = root.querySelector(`[data-aw-shell="${sectionKey}"]`);
        const existingHost = document.getElementById('aw-results-host');
        if (existingShell && existingHost) {
            const countEl = existingShell.querySelector('.section-count');
            if (countEl) countEl.textContent = countText;
            return existingHost;
        }
        root.innerHTML = `<section class="section-shell" data-aw-shell="${sectionKey}">${sectionHead(countText, state.section)}<div class="section-body">${controlsHtml}<div id="aw-results-host"></div></div></section>`;
        return document.getElementById('aw-results-host');
    }

    function pager(data) {
        const current = Number(data.current_page || 1), last = Number(data.last_page || 1); if (last <= 1) return '';
        return `<div class="pager"><button class="pager-btn" type="button" ${current <= 1 ? 'disabled' : ''} onclick="awGo(${current - 1})"><i class="ph ph-caret-left"></i>Anterior</button><span class="pager-label">${current} de ${last}</span><button class="pager-btn" type="button" ${current >= last ? 'disabled' : ''} onclick="awGo(${current + 1})">Próxima<i class="ph ph-caret-right"></i></button></div>`;
    }

    /* ==================== Preços ==================== */
    function renderPrices(data) {
        const records = data.data || [];
        const controls = `<div class="filterbar single"><div class="searchbox"><i class="ph ph-magnifying-glass"></i><input class="filter-input" id="aw-search" type="search" value="${esc(state.filters.prices.search || '')}" placeholder="Buscar produto ou cliente..." autocomplete="off" oninput="awDebounce()"></div></div>`;
        const host = ensureSearchShell('prices', controls, `${Number(data.total || 0)} produto(s)`);
        const rows = records.map(item => {
            const dests = item.destinations || [];
            const maxPrice = Math.max(...dests.map(d => Number(d.price || 0)), 1);
            const hasSpread = dests.length > 1 && new Set(dests.map(d => Number(d.price || 0).toFixed(2))).size > 1;
            return `<article class="price-card">
                <div class="price-head">
                    <div class="price-product"><span class="price-product-thumb">${campoProductImage(item, 24)}</span><div class="price-product-copy"><strong>${esc(item.product_name)}</strong><span>${esc(item.unit || 'un')} · ${Number(item.destination_count || dests.length || 0)} destino(s)</span></div></div>
                    <div class="price-range">${esc(item.price_label)}</div>
                </div>
                <div>${dests.map(d => {
                    const p = Number(d.price || 0), isBest = hasSpread && Math.abs(p - maxPrice) < 0.005;
                    return `<div class="price-destination ${isBest ? 'is-best' : ''}"><div class="price-dest-top"><span>${esc(d.customer)}${d.price_table ? ` <small>· ${esc(d.price_table)}</small>` : ''}${isBest ? '<span class="price-best-badge"><i class="ph-fill ph-star"></i>Maior</span>' : ''}</span><strong>${money(p)}</strong></div>${hasSpread ? `<div class="price-bar-track"><span class="price-bar-fill" style="width:${Math.max(8, (p / maxPrice) * 100).toFixed(1)}%"></span></div>` : ''}</div>`;
                }).join('')}</div>
            </article>`;
        }).join('');
        host.innerHTML = `${rows ? `<div class="price-list">${rows}</div>` : empty('Nenhum preço encontrado', 'Não há produto para o filtro informado.', 'ph-tag')}${pager(data)}`;
    }

    /* ==================== Entregas + Destinos Unificados ==================== */
    function deliveriesControls(view) {
        const f = state.filters[view] || { search: '', status: '' };
        const ph = view === 'distributions' ? 'Buscar produto ou cliente...' : 'Buscar produto...';
        return `<div class="pw-subtoggle" role="tablist" aria-label="Modo de exibição">
                <button type="button" class="pw-subtoggle-btn ${view === 'deliveries' ? 'is-active' : ''}" role="tab" aria-selected="${view === 'deliveries' ? 'true' : 'false'}" onclick="awSetDeliveryView('deliveries')"><i class="ph ph-package"></i>Por entrega</button>
                <button type="button" class="pw-subtoggle-btn ${view === 'distributions' ? 'is-active' : ''}" role="tab" aria-selected="${view === 'distributions' ? 'true' : 'false'}" onclick="awSetDeliveryView('distributions')"><i class="ph ph-map-pin"></i>Entregas por destino</button>
            </div>
            <div class="filterbar"><div class="searchbox"><i class="ph ph-magnifying-glass"></i><input class="filter-input" id="aw-search" type="search" value="${esc(f.search)}" placeholder="${ph}" autocomplete="off" oninput="awDebounce()"></div><select class="filter-select" id="aw-status" onchange="awApplyFilters()">
                <option value="" ${f.status === '' ? 'selected' : ''}>Todos os status</option><option value="pending" ${f.status === 'pending' ? 'selected' : ''}>Pendentes</option><option value="approved" ${f.status === 'approved' ? 'selected' : ''}>Aprovadas</option><option value="rejected" ${f.status === 'rejected' ? 'selected' : ''}>Rejeitadas</option><option value="cancelled" ${f.status === 'cancelled' ? 'selected' : ''}>Canceladas</option>
            </select></div>`;
    }

    function renderDeliveries(data) {
        const records = data.data || [];
        const host = ensureSearchShell('deliveries', deliveriesControls('deliveries'), `${Number(data.total || records.length)} registro(s)`);
        const pageNet = records.reduce((s, r) => s + Number(r.net || 0), 0);
        const strip = records.length ? `<div class="pw-page-strip"><span class="pw-strip-chip"><i class="ph ph-wallet"></i> Líquido listado: <strong>${money(pageNet)}</strong></span></div>` : '';
        const rows = records.map(item => {
            const totalQ = Math.max(Number(item.quantity || 0), 0), distQ = Math.max(Number(item.distributed || 0), 0);
            const distPct = totalQ > 0 ? clamp((distQ / totalQ) * 100) : 0;
            const remaining = Number(item.remaining || 0), note = String(item.notes || '').trim(), reject = String(item.rejection_reason || '').trim();
            const dists = Array.isArray(item.distributions) ? item.distributions : [];
            const distsHtml = dists.length ? `<details class="delivery-dests"><summary><i class="ph ph-map-pin"></i>Ver ${dists.length} destino(s) vinculado(s)</summary><div class="delivery-dests-list">${dists.map(d => `<div class="delivery-dest-row"><div><strong>${esc(d.customer || 'Destino')}</strong><small>${qty(d.quantity)} ${esc(item.unit)} × ${money(d.unit_price)}</small></div><span class="val">${money(d.gross)}</span></div>`).join('')}</div></details>` : '';
            return `<article class="record-card status-${statusCategory(item.status)}">
                <header class="record-head"><span class="record-icon">${campoProductImage({ product_name: item.product }, 24)}</span><div class="record-title"><strong>${esc(item.product || 'Produto')}</strong><span>${esc(item.quality || 'Qualidade não informada')}</span></div><span class="record-date">${esc(item.date || '-')}</span></header>
                <div class="record-body">
                    <div class="record-stat"><span>Situação</span><strong>${badge(item.status, item.status_label)}</strong></div>
                    <div class="record-stat"><span>Entregue</span><strong>${qty(item.quantity)} ${esc(item.unit)}</strong></div>
                    <div class="record-stat"><span>Com destino</span><strong>${qty(item.distributed)} ${esc(item.unit)}</strong></div>
                    <div class="record-stat emphasis"><span>Valor líquido</span><strong>${Number(item.distribution_count || 0) > 0 ? money(item.net) : 'Aguardando destino'}</strong></div>
                </div>
                <div class="record-progress"><div class="record-progress-meta"><span>Destinação</span><span>${pct(distPct)}</span></div><div class="tiny-progress"><span style="width:${distPct.toFixed(1)}%;background:${distPct >= 99.9 ? 'var(--green)' : 'var(--amber)'}"></span></div></div>
                ${distsHtml}
                <footer class="record-foot">${remaining > 0 ? `<span class="status-badge pending">${qty(remaining)} ${esc(item.unit)} sem destino</span>` : ''}${note ? `<button type="button" class="note-btn" data-aw-note="${esc(note)}" data-aw-note-title="Observações da entrega" data-aw-note-meta="${esc(`${item.product || 'Produto'} · ${item.date || ''}`)}"><i class="ph ph-note"></i>Observações</button>` : ''}${reject ? `<button type="button" class="note-btn" data-aw-note="${esc(reject)}" data-aw-note-title="Avaliação de qualidade" data-aw-note-meta="${esc(`${item.product || 'Produto'} · ${item.date || ''}`)}"><i class="ph ph-warning-circle"></i>Avaliação</button>` : ''}</footer>
            </article>`;
        }).join('');
        host.innerHTML = `${strip}${rows ? `<div class="record-grid">${rows}</div>` : empty('Nenhuma entrega encontrada', 'Ajuste os filtros ou aguarde novas entregas.', 'ph-package')}${pager(data)}`;
    }

    function renderDistributions(data) {
        const records = data.data || [];
        const host = ensureSearchShell('distributions', deliveriesControls('distributions'), `${Number(data.total || records.length)} destino(s)`);
        const pageGross = records.reduce((s, r) => s + Number(r.gross || 0), 0);
        const strip = records.length ? `<div class="pw-page-strip"><span class="pw-strip-chip"><i class="ph ph-coins"></i> Bruto listado: <strong>${money(pageGross)}</strong></span></div>` : '';
        const rows = records.map(item => `<article class="record-card distribution">
            <header class="record-head"><span class="record-icon"><i class="ph-fill ph-map-pin"></i></span><div class="record-title"><strong>${esc(item.product || 'Produto')}</strong><span>${esc(item.customer || 'Destino não informado')}</span></div><span class="record-date">${esc(item.date || '-')}</span></header>
            <div class="record-body">
                <div class="record-stat"><span>Quantidade</span><strong>${qty(item.quantity)} ${esc(item.unit)}</strong></div>
                <div class="record-stat"><span>Unitário</span><strong>${money(item.unit_price)}</strong></div>
                <div class="record-stat emphasis"><span>Valor bruto</span><strong>${money(item.gross)}</strong></div>
                <div class="record-stat"><span>Comprovante</span><strong>${item.receipt ? esc(item.receipt) : 'Pendente'}</strong></div>
            </div>
            <footer class="record-foot">${item.receipt ? `<span class="status-badge approved"><i class="ph ph-receipt"></i>${esc(item.receipt)}</span>` : '<span class="status-badge pending">Sem comprovante</span>'}${String(item.notes || '').trim() ? `<button type="button" class="note-btn" data-aw-note="${esc(item.notes)}" data-aw-note-title="Observações da distribuição" data-aw-note-meta="${esc(`${item.product || 'Produto'} · ${item.customer || 'Cliente'} · ${item.date || ''}`)}"><i class="ph ph-note"></i>Observações</button>` : ''}</footer>
        </article>`).join('');
        host.innerHTML = `${strip}${rows ? `<div class="record-grid">${rows}</div>` : empty('Nenhum destino encontrado', 'Ainda não há destinos para o filtro informado.', 'ph-map-pin')}${pager(data)}`;
    }

    /* ==================== Comprovantes + Pagamentos Unificados ==================== */
    function financeHeaderHtml(view) {
        const net = Number(state.summaryData?.total_net || 0), paid = Number(state.summaryData?.paid || 0), rec = Math.max(0, net - paid);
        const strip = state.summaryData ? `<div class="pw-page-strip">
            <span class="pw-strip-chip"><i class="ph ph-receipt"></i> Líquido: <strong>${money(net)}</strong></span>
            <span class="pw-strip-chip"><i class="ph ph-check-circle"></i> Pago: <strong>${money(paid)}</strong></span>
            <span class="pw-strip-chip"><i class="ph ph-clock-countdown"></i> A receber: <strong>${money(rec)}</strong></span>
        </div>` : '';
        return `${strip}<div class="pw-subtoggle" role="tablist" aria-label="Documentos financeiros">
            <button type="button" class="pw-subtoggle-btn ${view === 'receipts' ? 'is-active' : ''}" role="tab" aria-selected="${view === 'receipts' ? 'true' : 'false'}" onclick="awSetFinanceView('receipts')"><i class="ph ph-receipt"></i>Comprovantes</button>
            <button type="button" class="pw-subtoggle-btn ${view === 'payments' ? 'is-active' : ''}" role="tab" aria-selected="${view === 'payments' ? 'true' : 'false'}" onclick="awSetFinanceView('payments')"><i class="ph ph-wallet"></i>Pagamentos</button>
        </div>`;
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
            ${item.current_receipt ? `<div class="receipt-superseded-note"><i class="ph ph-info"></i>Substituído pelo vigente <strong>${esc(item.current_receipt)}</strong>.</div>` : ''}
        </div>`).join('');
        root.innerHTML = `<section class="section-shell">${sectionHead(`${Number(data.total || records.length)} comprovante(s)`, 'receipts')}<div class="section-body">${financeHeaderHtml('receipts')}${rows ? `<div class="data-table receipts-table"><div class="table-head"><span>Data</span><span>Comprovante</span><span>Status</span><span>Bruto</span><span>Ajustes</span><span>Líquido</span><span class="action-col">Ação</span></div>${rows}</div>` : empty('Nenhum comprovante ainda', 'Os comprovantes deste projeto aparecerão aqui.', 'ph-receipt')}${pager(data)}</div></section>`;
    }

    function renderPayments(data) {
        const records = data.data || [];
        const rows = records.map(item => `<div class="table-row">
            <div class="table-cell" data-label="Data"><strong>${esc(item.date || '—')}</strong></div>
            <div class="table-cell product-wide" data-label="Comprovante"><div class="product-cell"><span class="product-icon" style="--row-tone:var(--green-strong);--row-soft:var(--green-soft)"><i class="ph-fill ph-wallet"></i></span><div class="product-copy"><strong>${esc(item.receipt || 'Pagamento')}</strong><span>Pagamento registrado</span></div></div></div>
            <div class="table-cell" data-label="Método"><span class="status-badge status-info">${esc(item.method || 'Não informado')}</span></div>
            <div class="table-cell value" data-label="Valor pago" style="color:var(--green-strong)">${money(item.amount)}</div>
        </div>`).join('');
        root.innerHTML = `<section class="section-shell">${sectionHead(`${Number(data.total || records.length)} pagamento(s)`, 'receipts')}<div class="section-body">${financeHeaderHtml('payments')}${rows ? `<div class="data-table payments-table"><div class="table-head"><span>Data</span><span>Comprovante</span><span>Método</span><span>Valor pago</span></div>${rows}</div>` : empty('Nenhum pagamento registrado', 'Os pagamentos vinculados aos comprovantes aparecerão aqui.', 'ph-wallet')}${pager(data)}</div></section>`;
    }

    window.awDebounce = () => { clearTimeout(state.timer); state.timer = setTimeout(() => applyFilters(), 350); };
    function applyFilters() {
        const key = currentEndpointKey();
        const f = state.filters[key];
        if (!f) return;
        f.search = document.getElementById('aw-search')?.value || '';
        if (Object.prototype.hasOwnProperty.call(f, 'status')) f.status = document.getElementById('aw-status')?.value || '';
        state.page = 1;
        load({ preserveShell: true });
    }
    window.awApplyFilters = applyFilters;
    window.awGo = page => {
        state.page = Math.max(1, Number(page || 1));
        load({ preserveShell: Boolean(document.getElementById('aw-results-host')) });
        document.querySelector('#aw-content')?.scrollIntoView({ behavior: window.matchMedia?.('(prefers-reduced-motion: reduce)').matches ? 'auto' : 'smooth', block: 'start' });
    };

    const initialHash = location.hash.replace('#', '');
    setSection(initialHash || 'summary', { skipHash: !initialHash, instant: true });
})();
</script>
@endpush
