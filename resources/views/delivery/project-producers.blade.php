@extends('layouts.campo')

@php
    $tenantSlug = $tenant->slug ?? request()->route('tenant');
    $memberTerm = $tenant->associateTerm() ?: 'Membro';
    $memberTermPlural = $tenant->associateTerm(plural: true) ?: 'Membros';
    $memberTermLower = mb_strtolower($memberTerm);
    $memberTermPluralLower = mb_strtolower($memberTermPlural);
    $projectStatusValue = $project->status instanceof \BackedEnum ? $project->status->value : (string) ($project->status ?? '');
    $bentoNavigation = \App\Support\PortalNavigation::make(
        'delivery',
        'producers',
        $tenantSlug,
        ['project_id' => $project->id, 'project_active' => $projectStatusValue === 'active']
    );

    $projectPeriod = collect([
        $project->start_date?->format('d/m/Y'),
        $project->end_date?->format('d/m/Y'),
    ])->filter()->implode(' a ');

    $projectStatusValue = $project->status->value
        ?? (is_string($project->status ?? null)
            ? $project->status
            : 'active');

    $projectStatusLabel = is_object($project->status ?? null)
        && method_exists($project->status, 'getLabel')
            ? $project->status->getLabel()
            : match ($projectStatusValue) {
                'active' => 'Em execução',
                'draft' => 'Rascunho',
                'completed' => 'Concluído',
                'cancelled' => 'Cancelado',
                default => ucfirst((string) $projectStatusValue),
            };

    $projectStatusIcon = match ($projectStatusValue) {
        'active' => 'ph-play-circle',
        'draft' => 'ph-note-pencil',
        'completed' => 'ph-check-circle',
        'cancelled' => 'ph-x-circle',
        default => 'ph-circle',
    };
@endphp

@section('title', 'Comprovantes de '.$memberTermPluralLower)
@section('page-title', 'Comprovantes de '.$memberTermPluralLower)
@section('page-subtitle', 'Acompanhe e gere comprovantes por associado.')
@section('user-role', 'Registrador')

<x-delivery.notes-modal />

@section('content')
<x-campo-product-images />
@include('delivery._campo-style')
<div class="delivery-campo">

@once
<link
    rel="stylesheet"
    href="https://unpkg.com/@phosphor-icons/web@2.1.1/src/fill/style.css"
>
@endonce


<style>
    .pr,
    .pr-overlay,
    .pr-dialog,
    .pr-toast-wrap {
        --pr-blue: var(--ui-color-info);
        --pr-blue-soft: var(--ui-color-info-soft);
        --pr-blue-border: var(--ui-color-info-border);

        --pr-violet: var(--ui-color-primary);
        --pr-violet-soft: var(--ui-color-primary-soft);
        --pr-violet-border: var(--ui-color-primary-border);

        --pr-green: var(--ui-color-primary);
        --pr-green-soft: var(--ui-color-primary-soft);
        --pr-green-border: var(--ui-color-primary-border);

        --pr-amber: var(--ui-color-warning);
        --pr-amber-soft: var(--ui-color-warning-soft);
        --pr-amber-border: var(--ui-color-warning-border);

        --pr-red: var(--ui-color-danger);
        --pr-red-soft: var(--ui-color-danger-soft);
        --pr-red-border: var(--ui-color-danger-border);

        --pr-cyan: var(--ui-color-info);
        --pr-cyan-soft: var(--ui-color-info-soft);
        --pr-cyan-border: var(--ui-color-info-border, var(--ui-color-border));

        --pr-slate: var(--ui-color-text-secondary);
        --pr-slate-soft: var(--ui-color-surface-soft);

        --pr-text: var(--ui-color-text);
        --pr-secondary: var(--ui-color-text-secondary);
        --pr-muted-text: var(--ui-color-text-muted);
        --pr-border: var(--ui-color-border);
        --pr-border-strong: var(--ui-color-border-strong);
        --pr-surface: var(--ui-color-surface);
        --pr-soft: var(--ui-color-surface-soft);
    }

    .pr {
        display: grid;
        width: min(100%, 1320px);
        min-width: 0;
        grid-column: 1 / -1;
        gap: .72rem;
        margin: 0 auto;
        padding-bottom: 1rem;
        color: var(--pr-text);
    }

    .pr *,
    .pr *::before,
    .pr *::after,
    .pr-overlay *,
    .pr-overlay *::before,
    .pr-overlay *::after,
    .pr-dialog *,
    .pr-dialog *::before,
    .pr-dialog *::after,
    .pr-toast-wrap *,
    .pr-toast-wrap *::before,
    .pr-toast-wrap *::after {
        box-sizing: border-box;
    }

    .pr a {
        text-decoration: none;
    }

    .pr button,
    .pr input,
    .pr select,
    .pr textarea,
    .pr-dialog button {
        font: inherit;
    }

    /* =========================================================
       CABEÇALHO
       ========================================================= */

    .pr-head {
        --head-tone: var(--pr-blue);
        --head-soft: var(--ui-color-surface-soft);
        --head-border: var(--ui-color-border);

        display: grid;
        min-width: 0;
        grid-template-columns: 40px 40px minmax(0, 1fr) auto;
        gap: .55rem;
        align-items: center;
        padding: .72rem .8rem;
        border: 1px solid var(--pr-border);
        border-radius: 12px;
        background: var(--ui-color-surface);
    }

    .pr-head.status-draft {
        --head-tone: var(--pr-amber);
        --head-soft: var(--ui-color-surface-soft);
        --head-border: var(--ui-color-border);
    }

    .pr-head.status-completed {
        --head-tone: var(--pr-green);
        --head-soft: var(--ui-color-surface-soft);
        --head-border: var(--ui-color-border);
    }

    .pr-head.status-cancelled {
        --head-tone: var(--pr-red);
        --head-soft: var(--ui-color-surface-soft);
        --head-border: var(--ui-color-border);
    }

    .pr-back,
    .pr-head-icon,
    .pr-head-action {
        display: grid;
        width: 40px;
        height: 40px;
        place-items: center;
        border-radius: 9px;
    }

    .pr-back,
    .pr-head-action {
        border: 1px solid var(--pr-border);
        background: var(--ui-color-surface);
        color: var(--pr-secondary);
    }

    .pr-back:hover,
    .pr-back:focus-visible,
    .pr-head-action:hover,
    .pr-head-action:focus-visible {
        border-color: var(--pr-blue-border);
        outline: none;
        background: var(--pr-blue-soft);
        color: var(--pr-blue);
    }

    .pr-head-icon {
        background: var(--head-soft);
        color: var(--head-tone);
        font-size: 1rem;
    }

    .pr-head-copy {
        min-width: 0;
    }

    .pr-head-copy h1 {
        margin: 0;
        overflow: hidden;
        color: var(--pr-text);
        font-size: clamp(1.04rem, 2vw, 1.2rem);
        font-weight:700;
        line-height: 1.2;
        text-overflow: ellipsis;
        white-space: nowrap;
    }

    .pr-head-meta {
        display: flex;
        min-width: 0;
        gap: .3rem .52rem;
        align-items: center;
        flex-wrap: wrap;
        margin-top: .16rem;
        color: var(--pr-muted-text);
        font-size: .78rem;
        line-height: 1.4;
    }

    .pr-head-meta > span {
        display: inline-flex;
        min-width: 0;
        gap: .24rem;
        align-items: center;
    }

    .pr-head-meta i {
        color: var(--pr-blue);
        font-size: .78rem;
    }

    .pr-head-side {
        display: flex;
        gap: .4rem;
        align-items: center;
    }

    .pr-project-status {
        display: inline-flex;
        min-height: 30px;
        gap: .26rem;
        align-items: center;
        padding: .25rem .42rem;
        border: 1px solid var(--head-border);
        border-radius: 7px;
        background: var(--head-soft);
        color: var(--head-tone);
        font-size:.75rem;
        font-weight: 780;
        white-space: nowrap;
    }

    /* =========================================================
       BOTÕES
       ========================================================= */

    .pr-btn {
        --button-tone: var(--pr-secondary);
        --button-bg: var(--ui-color-canvas);
        --button-border: var(--ui-color-border);

        display: inline-flex;
        min-height: 39px;
        gap: .32rem;
        align-items: center;
        justify-content: center;
        padding: .42rem .6rem;
        border: 1px solid var(--button-border);
        border-radius: 8px;
        background: var(--button-bg);
        color: var(--button-tone);
        cursor: pointer;
        font-size: .8rem;
        font-weight: 760;
        white-space: nowrap;
    }

    .pr-btn > i {
        font-size: .84rem;
    }

    .pr-btn:hover:not(:disabled),
    .pr-btn:focus-visible:not(:disabled) {
        outline: none;
        filter: brightness(.985);
    }

    .pr-btn.primary {
        --button-tone: var(--sgc-on-accent);
        --button-bg: var(--sgc-accent);
        --button-border: var(--sgc-accent);
    }

    .pr-btn.primary:hover:not(:disabled) {
        --button-bg: var(--sgc-accent-hover);
    }

    .pr-btn[hidden] { display: none; }

    .pr-btn:focus-visible:not(:disabled) {
        outline: 2px solid var(--ui-color-primary);
        outline-offset: 2px;
    }

    .pr-btn.danger {
        --button-tone: var(--pr-red);
        --button-bg: var(--ui-color-canvas);
        --button-border: var(--ui-color-border);
    }

    .pr-btn.icon {
        width: 39px;
        min-width: 39px;
        padding: 0;
    }

    .pr-btn:disabled {
        cursor: not-allowed;
        opacity: .48;
    }

    .pr-actions,
    .pr-pager,
    .pr-card-actions,
    .pr-receipt-actions,
    .pr-modal-actions {
        display: flex;
        gap: .4rem;
        align-items: center;
        flex-wrap: wrap;
    }

    /* =========================================================
       RESUMO
       ========================================================= */

    .pr-overview {
        min-width: 0;
        overflow: hidden;
        border: 1px solid var(--pr-border);
        border-radius: 12px;
        background: var(--ui-color-surface);
    }

    .pr-overview-head {
        display: flex;
        min-width: 0;
        min-height: 54px;
        gap: .7rem;
        align-items: center;
        justify-content: space-between;
        padding: .58rem .66rem;
        border-bottom: 1px solid var(--pr-border);
    }

    .pr-overview-title {
        display: grid;
        min-width: 0;
        grid-template-columns: 31px minmax(0, 1fr);
        gap: .42rem;
        align-items: center;
    }

    .pr-overview-icon {
        display: grid;
        width: 31px;
        height: 31px;
        place-items: center;
        border-radius: 8px;
        background: var(--pr-violet-soft);
        color: var(--pr-violet);
        font-size: .78rem;
    }

    .pr-overview-copy {
        min-width: 0;
    }

    .pr-overview-copy h2,
    .pr-overview-copy p {
        margin: 0;
    }

    .pr-overview-copy h2 {
        color: var(--pr-text);
        font-size: .9rem;
        font-weight:700;
    }

    .pr-overview-copy p {
        margin-top: .03rem;
        color: var(--pr-muted-text);
        font-size: .76rem;
        line-height: 1.4;
    }

    .pr-overview-action {
        color: var(--pr-blue);
        font-size: .76rem;
        font-weight: 760;
        white-space: nowrap;
    }

    .pr-summary {
        display: grid;
        min-width: 0;
        grid-template-columns: repeat(5, minmax(0, 1fr));
        background: var(--pr-soft);
    }

    .pr-stat {
        --stat-tone: var(--pr-slate);
        --stat-soft: var(--ui-color-surface-soft);

        display: grid;
        min-width: 0;
        min-height: 68px;
        grid-template-columns: 32px minmax(0, 1fr);
        gap: .42rem;
        align-items: center;
        padding: .52rem .58rem;
        border: 0;
        border-right: 1px solid var(--pr-border);
        background: var(--ui-color-surface);
        color: var(--pr-text);
        text-align: left;
        cursor: pointer;
    }

    .pr-stat:last-child {
        border-right: 0;
    }

    .pr-stat[data-summary-filter="all"] {
        --stat-tone: var(--pr-blue);
        --stat-soft: var(--ui-color-surface-soft);
    }

    .pr-stat[data-summary-filter="pending"] {
        --stat-tone: var(--pr-amber);
        --stat-soft: var(--ui-color-surface-soft);
    }

    .pr-stat[data-summary-filter="complement"] {
        --stat-tone: var(--pr-violet);
        --stat-soft: var(--ui-color-surface-soft);
    }

    .pr-stat[data-summary-filter="obsolete"] {
        --stat-tone: var(--pr-red);
        --stat-soft: var(--ui-color-surface-soft);
    }

    .pr-stat[data-summary-filter="paid"] {
        --stat-tone: var(--pr-green);
        --stat-soft: var(--ui-color-surface-soft);
    }

    .pr-stat:hover,
    .pr-stat:focus-visible,
    .pr-stat.active {
        outline: none;
        background: var(--stat-soft);
    }

    .pr-stat.active {
        box-shadow: inset 0 -2px var(--stat-tone);
    }

    .pr-stat-icon {
        display: grid;
        width: 32px;
        height: 32px;
        place-items: center;
        border-radius: 8px;
        background: var(--stat-soft);
        color: var(--stat-tone);
        font-size: .76rem;
    }

    .pr-stat-copy {
        min-width: 0;
    }

    .pr-stat-copy strong,
    .pr-stat-copy small {
        display: block;
    }

    .pr-stat-copy strong {
        color: var(--stat-tone);
        font-size: .94rem;
        font-weight:700;
        line-height: 1;
    }

    .pr-stat-copy small {
        margin-top: .1rem;
        color: var(--pr-secondary);
        font-size:.75rem;
        font-weight: 700;
        line-height: 1.3;
    }

    /* =========================================================
       BUSCA / FILTROS
       ========================================================= */

    .pr-tools-shell {
        display: grid;
        min-width: 0;
        grid-template-columns: minmax(0, 1fr) auto;
        gap: .5rem;
        align-items: center;
        padding: .6rem;
        border: 1px solid var(--pr-border);
        border-radius: 12px;
        background: var(--ui-color-surface);
    }

    .pr-tools {
        display: grid;
        min-width: 0;
        grid-template-columns: minmax(240px, 1fr) minmax(210px, 280px);
        gap: .5rem;
    }

    .pr-search {
        position: relative;
        min-width: 0;
    }

    .pr-search > i {
        position: absolute;
        top: 50%;
        left: .68rem;
        z-index: 1;
        color: var(--pr-muted-text);
        font-size: .88rem;
        pointer-events: none;
        transform: translateY(-50%);
    }

    .pr-control {
        width: 100%;
        min-width: 0;
        min-height: 42px;
        border: 1px solid var(--pr-border-strong);
        border-radius: 8px;
        outline: none;
        background: var(--ui-color-surface);
        color: var(--pr-text);
        font-size: .84rem;
    }

    input.pr-control {
        padding: .5rem .6rem;
    }

    .pr-search .pr-control {
        padding-left: 2.05rem;
    }

    select.pr-control {
        padding: .5rem 1.9rem .5rem .6rem;
        cursor: pointer;
    }

    .pr-control:focus {
        border-color: var(--pr-blue);
        box-shadow: 0 0 0 3px var(--pr-blue-soft);
    }

    /* =========================================================
       LISTA DOS MEMBROS
       ========================================================= */

    .pr-grid {
        display: grid;
        min-width: 0;
        gap: 0;
        overflow: hidden;
        border: 1px solid var(--pr-border);
        border-radius: 12px;
        background: var(--ui-color-surface);
    }

    .pr-card {
        --card-tone: var(--pr-slate);
        --card-soft: var(--ui-color-surface-soft);

        display: grid;
        min-width: 0;
        grid-template-columns: minmax(0, 1.2fr) minmax(300px, .9fr) auto;
        grid-template-areas:
            "head values actions"
            "progress values actions";
        gap: .5rem .72rem;
        align-items: center;
        padding: .66rem .7rem;
        border-bottom: 1px solid var(--pr-border);
        background: var(--ui-color-surface);
    }

    .pr-card:last-child {
        border-bottom: 0;
    }

    .pr-card.is-warning {
        --card-tone: var(--pr-amber);
        --card-soft: var(--ui-color-surface-soft);
    }

    .pr-card.is-danger {
        --card-tone: var(--pr-red);
        --card-soft: var(--ui-color-surface-soft);
    }

    .pr-card.is-success {
        --card-tone: var(--pr-green);
        --card-soft: var(--ui-color-surface-soft);
    }

    .pr-card.is-blue {
        --card-tone: var(--pr-blue);
        --card-soft: var(--ui-color-surface-soft);
    }

    .pr-card.is-violet {
        --card-tone: var(--pr-violet);
        --card-soft: var(--ui-color-surface-soft);
    }

    .pr-card-head {
        grid-area: head;
        display: flex;
        min-width: 0;
        gap: .55rem;
        align-items: center;
        justify-content: space-between;
    }

    .pr-person {
        display: grid;
        min-width: 0;
        grid-template-columns: 36px minmax(0, 1fr);
        gap: .48rem;
        align-items: center;
    }

    .pr-avatar {
        display: grid;
        width: 36px;
        height: 36px;
        place-items: center;
        border-radius: 9px;
        background: var(--card-soft);
        color: var(--card-tone);
        font-size:.75rem;
        font-weight:700;
    }

    .pr-card h2 {
        margin: 0;
        overflow: hidden;
        color: var(--pr-text);
        font-size: .86rem;
        font-weight:700;
        line-height: 1.3;
        text-overflow: ellipsis;
        white-space: nowrap;
    }

    .pr-sub {
        margin-top: .04rem;
        overflow: hidden;
        color: var(--pr-muted-text);
        font-size:.75rem;
        line-height: 1.4;
        text-overflow: ellipsis;
        white-space: nowrap;
    }

    .pr-badge {
        --badge-tone: var(--pr-secondary);
        --badge-soft: var(--ui-color-surface-soft);
        --badge-border: var(--ui-color-border);

        display: inline-flex;
        width: max-content;
        max-width: 100%;
        min-height: 26px;
        gap: .22rem;
        align-items: center;
        padding: .2rem .36rem;
        border: 1px solid var(--badge-border);
        border-radius: 7px;
        background: var(--badge-soft);
        color: var(--badge-tone);
        font-size:.75rem;
        font-weight: 760;
        white-space: nowrap;
    }

    .pr-badge.green {
        --badge-tone: var(--pr-green);
        --badge-soft: var(--ui-color-surface-soft);
        --badge-border: var(--ui-color-border);
    }

    .pr-badge.yellow {
        --badge-tone: var(--pr-amber);
        --badge-soft: var(--ui-color-surface-soft);
        --badge-border: var(--ui-color-border);
    }

    .pr-badge.red {
        --badge-tone: var(--pr-red);
        --badge-soft: var(--ui-color-surface-soft);
        --badge-border: var(--ui-color-border);
    }

    .pr-badge.blue {
        --badge-tone: var(--pr-blue);
        --badge-soft: var(--ui-color-surface-soft);
        --badge-border: var(--ui-color-border);
    }

    .pr-meter {
        grid-area: progress;
        height: 6px;
        overflow: hidden;
        border-radius: 999px;
        background: var(--ui-color-surface-muted);
    }

    .pr-meter span {
        display: block;
        height: 100%;
        border-radius: inherit;
        background: var(--card-tone);
    }

    .pr-progress-label {
        grid-area: progress;
        display: flex;
        gap: .5rem;
        align-items: center;
        justify-content: space-between;
        margin-top: 18px;
        color: var(--pr-muted-text);
        font-size:.75rem;
        line-height: 1.3;
    }

    .pr-progress-label strong {
        color: var(--card-tone);
        font-weight:700;
    }

    .pr-values {
        grid-area: values;
        display: grid;
        min-width: 0;
        grid-template-columns: repeat(3, minmax(0, 1fr));
        overflow: hidden;
        border: 1px solid var(--pr-border);
        border-radius: 8px;
        background: var(--pr-soft);
    }

    .pr-value {
        min-width: 0;
        padding: .48rem .5rem;
    }

    .pr-value + .pr-value {
        border-left: 1px solid var(--pr-border);
    }

    .pr-value span,
    .pr-value strong {
        display: block;
    }

    .pr-value span {
        color: var(--pr-muted-text);
        font-size:.75rem;
        font-weight: 680;
    }

    .pr-value strong {
        margin-top: .04rem;
        overflow: hidden;
        color: var(--pr-text);
        font-size: .78rem;
        font-weight:700;
        line-height: 1.3;
        text-overflow: ellipsis;
        white-space: nowrap;
    }

    .pr-value:nth-child(2) strong {
        color: var(--pr-green);
    }

    .pr-value:nth-child(3) strong {
        color: var(--card-tone);
    }

    .pr-card-actions {
        grid-area: actions;
        display: grid;
        grid-template-columns: 1fr;
        min-width: 155px;
        gap: .38rem;
    }

    .pr-card-actions .pr-btn {
        width: 100%;
    }

    /* =========================================================
       CARREGAMENTO / EMPTY / PAGINAÇÃO
       ========================================================= */

    .pr-loading,
    .pr-empty {
        display: grid;
        min-height: 160px;
        place-items: center;
        padding: 1rem;
        color: var(--pr-muted-text);
        font-size: .8rem;
        line-height: 1.5;
        text-align: center;
    }

    .pr-loading-ring {
        width: 28px;
        height: 28px;
        margin: 0 auto .55rem;
        border: 3px solid var(--pr-border);
        border-top-color: var(--pr-violet);
        border-radius: 50%;
        animation: pr-spin .7s linear infinite;
    }

    @keyframes pr-spin {
        to {
            transform: rotate(360deg);
        }
    }

    .pr-footer {
        display: flex;
        min-width: 0;
        gap: .65rem;
        align-items: center;
        justify-content: space-between;
        padding: .5rem .58rem;
        border: 1px solid var(--pr-border);
        border-radius: 10px;
        background: var(--pr-soft);
    }

    .pr-page-info {
        min-width: 0;
        color: var(--pr-secondary);
        font-size: .76rem;
        font-weight: 680;
    }

    /* =========================================================
       SHEET
       ========================================================= */

    .pr-overlay {
        position: fixed;
        z-index: 100000;
        inset: 0;
        display: grid;
        place-items: stretch end;
        padding: 0;
        background: var(--ui-color-overlay);
    }

    .pr-overlay[hidden] {
        display: none !important;
    }

    .pr-sheet {
        display: flex;
        width: min(48rem, 100%);
        height: 100%;
        max-height: 100%;
        min-width: 0;
        flex-direction: column;
        overflow: hidden;
        border-left: 1px solid var(--pr-border);
        background: var(--pr-soft);
        color: var(--pr-text);
        animation: pr-sheet-desktop-enter 180ms ease both;
    }

    .pr-sheet-head {
        display: grid;
        flex: none;
        grid-template-columns: 38px minmax(0, 1fr) auto;
        gap: .5rem;
        align-items: center;
        padding: .72rem .78rem;
        border-bottom: 1px solid var(--pr-border);
        background: var(--ui-color-surface);
    }

    .pr-sheet-icon {
        display: grid;
        width: 38px;
        height: 38px;
        place-items: center;
        border-radius: 9px;
        background: var(--pr-blue-soft);
        color: var(--pr-blue);
        font-size: .9rem;
    }

    .pr-sheet-head h2 {
        margin: 0;
        color: var(--pr-text);
        font-size: .9rem;
        font-weight:700;
    }

    .pr-sheet-head p {
        margin: .04rem 0 0;
        color: var(--pr-muted-text);
        font-size:.75rem;
        line-height: 1.4;
    }

    .pr-sheet-body {
        min-height: 0;
        flex: 1;
        overflow-y: auto;
        padding: .72rem;
        overscroll-behavior: contain;
        background: var(--pr-soft);
    }

    .pr-sheet-footer {
        display: flex;
        flex: none;
        gap: .65rem;
        align-items: center;
        justify-content: space-between;
        padding:
            .62rem
            .72rem
            calc(.62rem + env(safe-area-inset-bottom));
        border-top: 1px solid var(--pr-border);
        background: var(--ui-color-surface);
    }

    .pr-sheet-summary {
        min-width: 0;
    }

    .pr-sheet-summary span,
    .pr-sheet-summary strong {
        display: block;
    }

    .pr-sheet-summary span {
        color: var(--pr-muted-text);
        font-size:.75rem;
        font-weight: 670;
    }

    .pr-sheet-summary strong {
        margin-top: .03rem;
        color: var(--pr-text);
        font-size: .8rem;
        font-weight:700;
        overflow-wrap: anywhere;
    }

    .pr-state-loading {
        display: grid;
        min-height: 230px;
        place-items: center;
        color: var(--pr-secondary);
        font-size: .8rem;
        text-align: center;
    }

    @keyframes pr-sheet-desktop-enter {
        from {
            opacity: .6;
            transform: translateX(28px);
        }

        to {
            opacity: 1;
            transform: translateX(0);
        }
    }

    @keyframes pr-sheet-mobile-enter {
        from {
            opacity: .7;
            transform: translateY(24px);
        }

        to {
            opacity: 1;
            transform: translateY(0);
        }
    }

    /* =========================================================
       CONFIGURAÇÃO PDF / INTEGRIDADE
       ========================================================= */

    .pr-columns,
    .pr-issues,
    .pr-receipt,
    .pr-dist {
        overflow: hidden;
        border: 1px solid var(--pr-border);
        border-radius: 9px;
        background: var(--ui-color-surface);
    }

    .pr-columns {
        margin-bottom: .68rem;
    }

    .pr-columns summary,
    .pr-issues > summary {
        display: flex;
        min-height: 42px;
        gap: .38rem;
        align-items: center;
        padding: .5rem .58rem;
        cursor: pointer;
        color: var(--pr-secondary);
        font-size: .76rem;
        font-weight: 780;
        list-style: none;
        background: var(--ui-color-surface);
    }

    .pr-columns summary::-webkit-details-marker,
    .pr-issues > summary::-webkit-details-marker {
        display: none;
    }

    .pr-columns summary::before {
        color: var(--pr-violet);
        content: "\e3c8";
        font-family: "Phosphor-Fill";
        font-size: .8rem;
    }

    .pr-columns summary::after,
    .pr-issues > summary::after {
        margin-left: auto;
        color: var(--pr-muted-text);
        content: "\e136";
        font-family: "Phosphor-Fill";
        font-size: .8rem;
        transition: transform 150ms ease;
    }

    .pr-columns[open] summary::after,
    .pr-issues[open] > summary::after {
        transform: rotate(180deg);
    }

    .pr-column-grid {
        display: grid;
        grid-template-columns: repeat(2, minmax(0, 1fr));
        gap: .38rem .5rem;
        padding: .58rem;
        border-top: 1px solid var(--pr-border);
    }

    .pr-column-grid label {
        display: flex;
        min-width: 0;
        gap: .34rem;
        align-items: center;
        color: var(--pr-secondary);
        font-size: .76rem;
        line-height: 1.4;
    }

    .pr-column-grid input,
    .pr-dist input {
        accent-color: var(--pr-blue);
    }

    .pr-scale-wrap {
        padding: .1rem .58rem .5rem;
    }

    .pr-scale-wrap label {
        display: block;
        margin-bottom: .24rem;
        color: var(--pr-secondary);
        font-size:.75rem;
        font-weight: 740;
    }

    .pr-print-status {
        min-height: 1rem;
        padding: 0 .58rem .55rem;
        color: var(--pr-muted-text);
        font-size:.75rem;
        line-height: 1.4;
    }

    .pr-print-status.saved {
        color: var(--pr-green);
    }

    .pr-print-status.error {
        color: var(--pr-red);
    }

    .pr-ready {
        display: flex;
        gap: .38rem;
        align-items: center;
        margin-bottom: .62rem;
        padding: .5rem .56rem;
        border: 1px solid var(--pr-green-border);
        border-radius: 8px;
        background: var(--pr-green-soft);
        color: var(--pr-green);
        font-size: .76rem;
        font-weight: 740;
        line-height: 1.4;
    }

    .pr-issues {
        margin-bottom: .68rem;
    }

    .pr-issues > summary i {
        color: var(--pr-amber);
        font-size: .86rem;
    }

    .pr-issue-list {
        display: grid;
        gap: .45rem;
        padding: .5rem;
        border-top: 1px solid var(--pr-border);
    }

    .pr-issue {
        --issue-tone: var(--pr-amber);
        --issue-soft: var(--ui-color-surface-soft);
        --issue-border: var(--ui-color-border);

        padding: .56rem;
        border: 1px solid var(--issue-border);
        border-radius: 8px;
        background: var(--issue-soft);
    }

    .pr-issue.critical {
        --issue-tone: var(--pr-red);
        --issue-soft: var(--ui-color-surface-soft);
        --issue-border: var(--ui-color-border);
    }

    .pr-issue-title {
        display: flex;
        gap: .45rem;
        align-items: center;
        justify-content: space-between;
        color: var(--pr-text);
        font-size: .78rem;
        font-weight:700;
    }

    .pr-issue p {
        margin: .22rem 0 0;
        color: var(--pr-secondary);
        font-size:.75rem;
        line-height: 1.5;
    }

    .pr-issue-action {
        margin-top: .45rem;
    }

    /* =========================================================
       COMPROVANTES
       ========================================================= */

    .pr-section-head {
        display: flex;
        gap: .7rem;
        align-items: end;
        justify-content: space-between;
        margin-bottom: .48rem;
    }

    .pr-section-head h3,
    .pr-section-head p {
        margin: 0;
    }

    .pr-section-head h3 {
        color: var(--pr-text);
        font-size: .84rem;
        font-weight:700;
    }

    .pr-section-head p {
        margin-top: .04rem;
        color: var(--pr-muted-text);
        font-size:.75rem;
    }

    .pr-receipts {
        display: grid;
        gap: .46rem;
    }

    .pr-receipt {
        padding: .58rem;
    }

    .pr-receipt-top {
        display: flex;
        gap: .55rem;
        align-items: flex-start;
        justify-content: space-between;
    }

    .pr-receipt h4 {
        margin: 0;
        font-size: .82rem;
    }

    .pr-receipt-link {
        padding: 0;
        border: 0;
        background: transparent;
        color: var(--pr-blue);
        cursor: pointer;
        font: inherit;
        font-weight:700;
        text-align: left;
    }

    .pr-receipt-meta {
        display: flex;
        gap: .3rem .5rem;
        flex-wrap: wrap;
        margin-top: .18rem;
        color: var(--pr-muted-text);
        font-size:.75rem;
        line-height: 1.4;
    }

    .pr-receipt-meta strong {
        color: var(--pr-text);
    }

    .pr-receipt-note {
        margin-top: .42rem;
        padding: .42rem .48rem;
        border: 1px solid var(--pr-red-border);
        border-radius: 7px;
        background: var(--pr-red-soft);
        color: #9e3636;
        font-size:.75rem;
        line-height: 1.45;
    }

    .pr-receipt-actions {
        margin-top: .48rem;
    }

    /* =========================================================
       SELEÇÃO DE DISTRIBUIÇÕES
       ========================================================= */

    .pr-selection-tools {
        display: flex;
        gap: .55rem;
        align-items: center;
        justify-content: space-between;
        margin-bottom: .5rem;
        padding: .56rem;
        border: 1px solid var(--pr-border);
        border-radius: 9px;
        background: var(--ui-color-surface);
    }

    .pr-selection-tools strong {
        color: var(--pr-text);
        font-size: .82rem;
        font-weight:700;
    }

    .pr-selection-list {
        display: grid;
        gap: .45rem;
    }

    .pr-dist {
        --dist-tone: var(--pr-blue);
        --dist-soft: var(--ui-color-surface-soft);
        --dist-border: var(--ui-color-border);

        display: grid;
        min-width: 0;
        grid-template-columns: 20px minmax(0, 1fr);
        gap: .52rem;
        padding: .58rem;
        cursor: pointer;
    }

    .pr-dist:has(input:checked) {
        border-color: var(--dist-border);
        background: var(--dist-soft);
    }

    .pr-dist.disabled {
        cursor: not-allowed;
        opacity: .58;
    }

    .pr-dist input {
        width: 18px;
        height: 18px;
        margin-top: .08rem;
    }

    .pr-dist-head {
        display: flex;
        min-width: 0;
        gap: .5rem;
        align-items: flex-start;
        justify-content: space-between;
    }

    .pr-dist h4 {
        margin: 0;
        color: var(--pr-text);
        font-size: .8rem;
        font-weight:700;
        line-height: 1.35;
        overflow-wrap: anywhere;
    }

    .pr-dist-client {
        margin-top: .05rem;
        color: var(--pr-muted-text);
        font-size:.75rem;
        line-height: 1.4;
    }

    .pr-dist-values {
        display: grid;
        min-width: 0;
        grid-template-columns: repeat(4, minmax(0, 1fr));
        overflow: hidden;
        margin-top: .46rem;
        border: 1px solid var(--pr-border);
        border-radius: 7px;
        background: var(--pr-soft);
    }

    .pr-dist-value {
        min-width: 0;
        padding: .4rem .44rem;
    }

    .pr-dist-value + .pr-dist-value {
        border-left: 1px solid var(--pr-border);
    }

    .pr-dist-value span,
    .pr-dist-value strong {
        display: block;
    }

    .pr-dist-value span {
        color: var(--pr-muted-text);
        font-size:.75rem;
    }

    .pr-dist-value strong {
        margin-top: .03rem;
        overflow: hidden;
        color: var(--pr-text);
        font-size:.75rem;
        font-weight: 780;
        line-height: 1.3;
        text-overflow: ellipsis;
        white-space: nowrap;
    }

    .pr-dist-error {
        margin-top: .4rem;
        color: var(--pr-red);
        font-size:.75rem;
        font-weight: 720;
        line-height: 1.4;
    }

    /* =========================================================
       CONFIRMAÇÃO
       ========================================================= */

    .pr-dialog {
        width: min(430px, calc(100vw - 1rem));
        margin: auto;
        padding: 0;
        overflow: hidden;
        border: 0;
        border-radius: 12px;
        background: var(--ui-color-surface);
        color: var(--pr-text);
        box-shadow: 0 24px 68px rgba(8, 24, 15, .22);
    }

    .pr-dialog::backdrop {
        background: rgba(10, 22, 14, .48);
    }

    .pr-dialog-body {
        padding: .76rem;
    }

    .pr-dialog h3 {
        margin: 0;
        color: var(--pr-text);
        font-size: .88rem;
        font-weight:700;
    }

    .pr-dialog p {
        margin: .25rem 0 0;
        color: var(--pr-secondary);
        font-size: .8rem;
        line-height: 1.5;
    }

    .pr-dialog-actions {
        display: flex;
        justify-content: flex-end;
        gap: .4rem;
        padding: .6rem .76rem;
        border-top: 1px solid var(--pr-border);
        background: var(--pr-soft);
    }

    /* =========================================================
       TOAST
       ========================================================= */

    .pr-toast-wrap {
        position: fixed;
        z-index: 100100;
        right: 1rem;
        bottom: calc(1rem + var(--app-bottom-nav-height, 0px));
        display: grid;
        width: min(360px, calc(100% - 2rem));
        gap: .42rem;
    }

    .pr-toast {
        padding: .6rem .68rem;
        border: 1px solid var(--pr-green-border);
        border-radius: 9px;
        background: var(--ui-color-surface);
        color: var(--pr-secondary);
        box-shadow: 0 12px 30px rgba(15, 23, 42, .12);
        font-size: .78rem;
        line-height: 1.45;
    }

    .pr-toast.error {
        border-color: var(--pr-red-border);
    }

    /* =========================================================
       RESPONSIVO
       ========================================================= */

    @media (max-width: 1080px) {
        .pr-card {
            grid-template-columns: minmax(0, 1fr) minmax(280px, .85fr);
            grid-template-areas:
                "head actions"
                "values actions"
                "progress actions";
        }
    }

    @media (max-width: 820px) {
        .pr-summary {
            grid-template-columns: repeat(3, minmax(0, 1fr));
        }

        .pr-stat:nth-child(3) {
            border-right: 0;
        }

        .pr-stat:nth-child(n + 4) {
            border-top: 1px solid var(--pr-border);
        }

        .pr-tools-shell,
        .pr-tools {
            grid-template-columns: 1fr;
        }

        .pr-tools-shell > .pr-btn {
            width: 100%;
        }

        .pr-card {
            grid-template-columns: 1fr;
            grid-template-areas:
                "head"
                "values"
                "progress"
                "actions";
        }

        .pr-card-actions {
            grid-template-columns: repeat(2, minmax(0, 1fr));
            min-width: 0;
        }

        .pr-sheet {
            width: 100%;
            height: 100%;
            max-height: 100%;
            align-self: end;
            border-top: 1px solid var(--pr-border);
            border-left: 0;
            border-radius: 0;
            animation-name: pr-sheet-mobile-enter;
        }

        .pr-sheet-head {
            padding-top: calc(.72rem + env(safe-area-inset-top));
        }

        .pr-sheet-body {
            overflow-x: hidden;
        }
    }

    @media (max-width: 620px) {
        .pr {
            gap: .58rem;
        }

        .pr-head {
            grid-template-columns: 36px minmax(0, 1fr) auto;
            padding: .62rem;
        }

        .pr-back {
            width: 36px;
            height: 36px;
        }

        .pr-head-icon {
            display: none;
        }

        .pr-head-copy h1 {
            font-size: 1.04rem;
        }

        .pr-head-meta {
            font-size:.75rem;
        }

        .pr-head-side {
            grid-column: 2 / -1;
            justify-content: flex-start;
        }

        .pr-overview-copy p,
        .pr-overview-action {
            display: none;
        }

        .pr-summary {
            grid-template-columns: repeat(2, minmax(0, 1fr));
        }

        .pr-stat,
        .pr-stat:nth-child(3),
        .pr-stat:nth-child(n + 4) {
            min-height: 62px;
            border-top: 0;
            border-right: 0;
        }

        .pr-stat:nth-child(even) {
            border-left: 1px solid var(--pr-border);
        }

        .pr-stat:nth-child(n + 3) {
            border-top: 1px solid var(--pr-border);
        }

        .pr-stat:last-child {
            grid-column: 1 / -1;
            border-left: 0;
        }

        .pr-tools-shell {
            padding: .5rem;
        }

        .pr-control {
            min-height: 46px;
            font-size: 16px;
        }

        .pr-grid {
            border-radius: 10px;
        }

        .pr-card {
            padding: .62rem;
        }

        .pr-card-head {
            align-items: flex-start;
        }

        .pr-person {
            grid-template-columns: 34px minmax(0, 1fr);
        }

        .pr-avatar {
            width: 34px;
            height: 34px;
        }

        .pr-card h2 {
            white-space: normal;
        }

        .pr-values {
            grid-template-columns: 1fr 1fr;
        }

        .pr-value:nth-child(1) {
            grid-column: 1 / -1;
            border-bottom: 1px solid var(--pr-border);
        }

        .pr-value:nth-child(2) {
            border-left: 0;
        }

        .pr-card-actions {
            grid-template-columns: 1fr;
        }

        .pr-sheet-head,
        .pr-sheet-body,
        .pr-sheet-footer {
            padding-right: .62rem;
            padding-left: .62rem;
        }

        .pr-sheet-footer {
            align-items: stretch;
            flex-direction: column;
        }

        .pr-modal-actions {
            display: grid;
            width: 100%;
            grid-template-columns: repeat(auto-fit, minmax(min(100%, 8.5rem), 1fr));
        }

        .pr-modal-actions .pr-btn {
            width: 100%;
            min-height: 44px;
        }

        .pr-column-grid {
            grid-template-columns: 1fr;
        }

        .pr-receipt-top,
        .pr-selection-tools {
            align-items: stretch;
            flex-direction: column;
        }

        .pr-receipt-actions {
            display: grid;
            grid-template-columns: 1fr;
        }

        .pr-receipt-actions .pr-btn,
        .pr-selection-tools .pr-btn {
            width: 100%;
        }

        .pr-dist-values {
            grid-template-columns: repeat(2, minmax(0, 1fr));
        }

        .pr-dist-value + .pr-dist-value {
            border-left: 0;
        }

        .pr-dist-value:nth-child(even) {
            border-left: 1px solid var(--pr-border);
        }

        .pr-dist-value:nth-child(n + 3) {
            border-top: 1px solid var(--pr-border);
        }

        .pr-footer {
            align-items: stretch;
            flex-direction: column;
        }

        .pr-page-info {
            text-align: center;
        }

        .pr-pager {
            display: grid;
            width: 100%;
            grid-template-columns: 1fr 1fr;
        }

        .pr-pager .pr-btn {
            width: 100%;
        }

        .pr-dialog-actions {
            display: grid;
            grid-template-columns: 1fr 1fr;
        }

        .pr-dialog-actions .pr-btn {
            width: 100%;
            min-height: 44px;
        }

        .pr-toast-wrap {
            right: .62rem;
            left: .62rem;
            width: auto;
        }
    }

    @media (max-width: 380px) {
        .pr-head {
            grid-template-columns: 36px minmax(0, 1fr);
        }

        .pr-head-action {
            display: none;
        }

        .pr-head-side {
            grid-column: 2;
        }

        .pr-modal-actions,
        .pr-dialog-actions {
            grid-template-columns: 1fr;
        }
    }

    @media (prefers-reduced-motion: reduce) {
        .pr *,
        .pr *::before,
        .pr *::after,
        .pr-overlay *,
        .pr-overlay *::before,
        .pr-overlay *::after,
        .pr-dialog *,
        .pr-dialog *::before,
        .pr-dialog *::after {
            animation-duration: .01ms !important;
            animation-iteration-count: 1 !important;
            scroll-behavior: auto !important;
            transition-duration: .01ms !important;
        }
    }
    /* Hierarquia dos documentos: resumo, vínculos e ações. */
    .pr-document-summary{display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:.6rem;margin:0 0 1rem}
    .pr-document-summary>div{padding:.8rem;border:1px solid var(--pr-border);border-radius:12px;background: var(--ui-color-surface)}
    .pr-document-summary small{display:block;color:var(--pr-muted-text);font-size:.75rem;line-height:1.4}
    .pr-document-summary strong{display:block;margin-top:.2rem;font-size:1.2rem;color:var(--pr-text)}
    .pr-document-summary>div:last-child{background:var(--ui-color-info-soft);border-color:var(--ui-color-info-border)}
    .pr-receipts{gap:.9rem}.pr-sheet .pr-receipt{padding:1rem;border-radius:15px;box-shadow:0 3px 12px #0f172a04}
    .pr-receipt-heading{display:flex;align-items:center;gap:.65rem;min-width:0}
    .pr-receipt-emblem{display:grid;place-items:center;flex:none;width:39px;height:45px;background:var(--ui-color-violet-soft);border:1px solid var(--ui-color-violet-border);border-radius:10px;color:var(--ui-color-violet-strong);font-size:1.2rem}
    .pr-receipt-heading small{display:block;color:var(--pr-muted-text);font-size:.75rem;margin-bottom:.1rem}
    .pr-sheet .pr-receipt h4{font-size:1rem}.pr-sheet .pr-receipt-link{color:var(--pr-text)}
    .pr-receipt-metrics{display:grid;grid-template-columns:1fr 1fr 1.3fr;margin:.9rem 0;gap:.5rem}
    .pr-receipt-metrics>div{min-width:0;padding:.55rem .65rem;border-radius:9px;background: var(--ui-color-surface-soft)}
    .pr-receipt-metrics small{display:block;color:var(--pr-muted-text);font-size:.75rem}
    .pr-receipt-metrics strong{display:block;margin-top:.2rem;font-size:.8rem;overflow-wrap:anywhere}
    .pr-receipt-metrics .is-amount{background:var(--ui-color-success-soft);color:var(--ui-color-success-strong)}.pr-receipt-metrics .is-amount strong{font-size:1rem}
    .pr-reference-heading{display:block;font-size:.75rem;color:var(--pr-muted-text);margin:0 0 .35rem;font-weight:750;letter-spacing:.03em}
    .pr-documents{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:.55rem;margin:.75rem 0}
    .pr-document-stack{display:grid;gap:.4rem;align-content:start;min-width:0}
    .pr-document-chip{display:flex;gap:.5rem;align-items:flex-start;padding:.65rem .7rem;border:1px solid var(--ui-color-info-border);border-left:3px solid var(--ui-color-info);border-radius:9px;background:var(--ui-color-info-soft);color:var(--ui-color-info-strong);font-size:.75rem;min-width:0}
    .pr-document-chip>i{font-size:1rem;margin-top:.05rem;flex:none}.pr-document-chip>div{min-width:0}
    .pr-document-chip strong,.pr-document-chip small{display:block;overflow-wrap:anywhere;line-height:1.4}
    .pr-document-chip strong{font-size:.8rem}.pr-document-chip small{margin-top:.15rem;font-size:.75rem;opacity:.85}
    .pr-document-chip[data-tone=neutral]{background: var(--ui-color-surface-soft);border-color: var(--ui-color-border);border-left-color:var(--ui-color-border-strong);color: var(--ui-color-text-secondary)}
    .pr-document-chip[data-tone=warning]{background:var(--ui-color-warning-soft);border-color:var(--ui-color-warning-border);border-left-color:var(--ui-color-warning);color:var(--ui-color-warning-strong)}
    .pr-document-chip[data-tone=success]{background:var(--ui-color-success-soft);border-color:var(--ui-color-success-border);border-left-color:var(--ui-color-success);color:var(--ui-color-success-strong)}
    .pr-receipt-main-actions{display:flex;flex-wrap:wrap;gap:.45rem;margin-top:.9rem}.pr-receipt-main-actions>.pr-btn{flex:1;min-height:40px}
    .pr-receipt-secondary{margin-top:.65rem;padding-top:.6rem;border-top:1px solid var(--pr-border)}
    .pr-receipt-secondary>summary{cursor:pointer;font-size:.75rem;color:var(--pr-muted-text);padding:.25rem 0}
    .pr-sheet .pr-dist{padding:.85rem;border-radius:13px;gap:.7rem}.pr-sheet .pr-dist h4{font-size:.9rem}
    .pr-dist.disabled{opacity:.8}.pr-dist.disabled .pr-dist-check{opacity:.5}
    .pr-dist-meta{margin-top:.25rem;color:var(--pr-muted-text);font-size:.75rem;line-height:1.5}
    .pr-dist-readonly{grid-template-columns:minmax(0,1fr);cursor:default}
    .pr-dist-readonly .pr-dist-values{grid-template-columns:repeat(3,minmax(0,1fr))}
    .pr-inspection-filters{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));align-items:stretch;padding:.8rem;background: var(--ui-color-surface-soft)}
    .pr-inspection-filters label{display:grid;gap:.35rem;font-size:.75rem;color:var(--pr-secondary);min-width:0}.pr-inspection-filters select{width:100%;min-width:0}
    .pr-sheet .pr-section-head{align-items:center;margin:.8rem 0;flex-wrap:wrap}
    @media(max-width:520px){.pr-documents{grid-template-columns:1fr}.pr-sheet .pr-receipt{padding:.8rem}.pr-receipt-top{flex-wrap:wrap}.pr-receipt-metrics{grid-template-columns:1fr 1fr}.pr-receipt-metrics .is-amount{grid-column:1/-1;display:flex;align-items:center;justify-content:space-between;gap:.5rem}.pr-document-summary{gap:.35rem}.pr-document-summary>div{padding:.6rem .5rem}.pr-inspection-filters{grid-template-columns:1fr}.pr-sheet .pr-dist{padding:.7rem}.pr-document-summary strong{font-size:1.1rem}}
</style>


<main
    class="pr"
    id="producerReceipts"
    data-tenant="{{ $tenantSlug }}"
    data-project="{{ $project->id }}"
    data-project-title="{{ $project->title ?: 'Projeto' }}"
    data-document-path="Comprovantes/{{ now()->format('Y/m') }}/{{ \Illuminate\Support\Str::slug($project->title ?: 'projeto-'.$project->id) }}"
    data-list-url="{{ route('delivery.projects.producers-data', ['tenant' => $tenantSlug, 'project' => $project->id]) }}"
    data-preferences-url="{{ route('delivery.projects.receipt-print-preferences.update', ['tenant' => $tenantSlug, 'project' => $project->id]) }}"
>
    <header
        class="pr-head status-{{ $projectStatusValue }}"
        aria-labelledby="pr-page-title"
    >
        <a
            class="pr-back"
            href="{{ route('delivery.projects.deliveries', ['tenant' => $tenantSlug, 'project' => $project->id]) }}"
            aria-label="Voltar às entregas do projeto"
            title="Voltar às entregas"
        >
            <i class="ph-fill ph-arrow-left" aria-hidden="true"></i>
        </a>

        <span class="pr-head-icon" aria-hidden="true">
            <i class="ph-fill ph-receipt"></i>
        </span>

        <div class="pr-head-copy">
            <h1 id="pr-page-title">{{ $project->title }}</h1>

            <div class="pr-head-meta">
                <span>
                    <i class="ph-fill ph-users-three" aria-hidden="true"></i>
                    Comprovantes de {{ $memberTermPluralLower }}
                </span>

                @if($projectPeriod)
                    <span>
                        <i class="ph-fill ph-calendar-dots" aria-hidden="true"></i>
                        {{ $projectPeriod }}
                    </span>
                @endif
            </div>
        </div>

        <div class="pr-head-side">
            <span class="pr-project-status">
                <i class="ph-fill {{ $projectStatusIcon }}" aria-hidden="true"></i>
                {{ $projectStatusLabel }}
            </span>

            <a
                class="pr-head-action"
                href="{{ route('delivery.projects.associates.index', ['tenant' => $tenantSlug, 'project' => $project->id]) }}"
                aria-label="Participação e limites"
                title="Participação e limites"
            >
                <i class="ph-fill ph-sliders-horizontal" aria-hidden="true"></i>
            </a>
        </div>
    </header>

    <section class="pr-overview" aria-labelledby="pr-overview-title">
        <header class="pr-overview-head">
            <div class="pr-overview-title">
                <span class="pr-overview-icon" aria-hidden="true">
                    <i class="ph-fill ph-chart-donut"></i>
                </span>

                <div class="pr-overview-copy">
                    <h2 id="pr-overview-title">Situação dos comprovantes</h2>
                    <p>Use os indicadores para filtrar a lista.</p>
                </div>
            </div>

            <a
                class="pr-overview-action"
                href="{{ route('delivery.projects.associates.index', ['tenant' => $tenantSlug, 'project' => $project->id]) }}"
            >
                Participação e limites
            </a>
        </header>

        <div
            class="pr-summary"
            id="pr-summary"
            aria-label="Resumo dos comprovantes"
        ></div>
    </section>

    <section class="pr-tools-shell" aria-label="Busca e filtros">
        <div class="pr-tools">
            <label class="pr-search">
                <i class="ph-fill ph-magnifying-glass" aria-hidden="true"></i>

                <input
                    class="pr-control"
                    id="pr-search"
                    type="search"
                    placeholder="Buscar {{ $memberTermLower }} ou matrícula"
                    autocomplete="off"
                    aria-label="Buscar {{ $memberTermLower }} ou matrícula"
                >
            </label>

            <select
                class="pr-control"
                id="pr-filter"
                aria-label="Filtrar {{ $memberTermPluralLower }}"
            >
                <option value="all">Todos os {{ $memberTermPluralLower }}</option>
                <option value="pending">Com distribuições pendentes</option>
                <option value="complement">Precisam de complemento</option>
                <option value="obsolete">Com comprovante obsoleto</option>
                <option value="billed">Comprovantes bloqueados</option>
                <option value="paid">Pagos ou parcialmente pagos</option>
            </select>
        </div>

        <button
            class="pr-btn"
            type="button"
            onclick="document.getElementById('pr-search').value='';document.getElementById('pr-filter').value='all';document.getElementById('pr-filter').dispatchEvent(new Event('change'));"
            title="Limpar filtros"
        >
            <i class="ph-fill ph-funnel-x" aria-hidden="true"></i>
            Limpar
        </button>
    </section>

    <section class="pr-grid" id="pr-grid" aria-live="polite">
        <div class="pr-loading">
            <div>
                <div class="pr-loading-ring"></div>
                Carregando {{ $memberTermPluralLower }}...
            </div>
        </div>
    </section>

    <footer class="pr-footer">
        <span class="pr-page-info" id="pr-page-info">-</span>

        <div class="pr-pager">
            <button class="pr-btn" id="pr-prev" type="button">
                <i class="ph-fill ph-caret-left" aria-hidden="true"></i>
                Anterior
            </button>

            <button class="pr-btn" id="pr-next" type="button">
                Próxima
                <i class="ph-fill ph-caret-right" aria-hidden="true"></i>
            </button>
        </div>
    </footer>
</main>

<div
    class="pr-overlay"
    id="pr-modal"
    role="dialog"
    aria-modal="true"
    aria-labelledby="pr-modal-title"
    hidden
>
    <section class="pr-sheet">
        <header class="pr-sheet-head">
            <span class="pr-sheet-icon" aria-hidden="true">
                <i class="ph-fill ph-files"></i>
            </span>

            <div>
                <h2 id="pr-modal-title">Comprovantes</h2>
                <p id="pr-modal-person">{{ $memberTerm }}</p>
            </div>

            <button
                class="pr-btn icon"
                id="pr-modal-close"
                type="button"
                aria-label="Fechar"
            >
                <i class="ph-fill ph-x" aria-hidden="true"></i>
            </button>
        </header>

        <div class="pr-sheet-body">
            <details class="pr-columns" id="pr-print-settings">
                <summary>
                    Aparência do PDF
                </summary>

                <div class="pr-scale-wrap">
                    <label for="pr-receipt-table-mode">Tabelas do comprovante</label>
                    <select id="pr-receipt-table-mode" class="pr-control" aria-describedby="pr-receipt-table-help" data-receipt-presentation>
                        <option value="">Seguir o padrão de cada modelo</option>
                        @foreach(\App\Services\AssociateReceiptPresentation::TABLE_MODES as $value => $label)
                            <option value="{{ $value }}">{{ $label }}</option>
                        @endforeach
                    </select>
                </div>
                <p class="pr-print-status" id="pr-receipt-table-help">O resumo agrupa as distribuições vinculadas ao comprovante por produto e unidade. Exibir ambas as tabelas mantém os mesmos totais do documento.</p>

                <div class="pr-column-grid">
                    <div id="pr-fee-columns" style="display:contents"></div>

                    <label>
                        <input
                            class="pr-column"
                            type="checkbox"
                            value="delivery_date"
                            checked
                        >
                        Exibir coluna de data da entrega
                    </label>

                    <label>
                        <input
                            class="pr-column"
                            type="checkbox"
                            value="unit_price"
                            checked
                        >
                        Valor unitário
                    </label>

                    <label>
                        <input
                            class="pr-column"
                            type="checkbox"
                            value="gross"
                            checked
                        >
                        Valor bruto
                    </label>

                    <label>
                        <input
                            class="pr-column"
                            type="checkbox"
                            value="admin_fee"
                        >
                        Taxa administrativa
                    </label>

                    <label>
                        <input
                            class="pr-column"
                            type="checkbox"
                            value="net"
                        >
                        Valor líquido
                    </label>
                </div>

                <div class="pr-scale-wrap">
                    <label for="pr-delivery-date-mode">Preenchimento da data de entrega</label>
                    <select id="pr-delivery-date-mode" class="pr-control" data-receipt-presentation>
                        <option value="original">Data original de cada entrega</option>
                        <option value="blank">Deixar em branco</option>
                        <option value="custom">Usar uma data personalizada</option>
                    </select>
                </div>
                <div class="pr-scale-wrap" id="pr-delivery-date-field" hidden>
                    <label for="pr-delivery-date">Data de entrega personalizada no PDF</label>
                    <input type="date" id="pr-delivery-date" class="pr-control" data-receipt-presentation>
                </div>
                <div class="pr-scale-wrap">
                    <label for="pr-issued-date">Data de emissão no PDF</label>
                    <input type="date" id="pr-issued-date" class="pr-control" aria-describedby="pr-issued-date-help" data-receipt-presentation>
                </div>
                <p class="pr-print-status" id="pr-issued-date-help">Deixe em branco para usar a data registrada na emissão.</p>
                <div class="pr-column-grid">
                    <label><input type="checkbox" id="pr-hide-issued-date" data-receipt-presentation> Ocultar data de emissão</label>
                    <label><input type="checkbox" id="pr-hide-generation-timestamp" data-receipt-presentation> Ocultar data e hora de geração</label>
                    <label><input type="checkbox" id="pr-hide-verification-qr" data-receipt-presentation> Ocultar seção de validação (QR Code e código)</label>
                </div>

                <div class="pr-scale-wrap">
                    <label for="pr-table-scale">
                        Escala da tabela
                    </label>

                    <select
                        id="pr-table-scale"
                        class="pr-control"
                    >
                        <option value="100">100% · Normal</option>
                        <option value="90">90% · Compacta</option>
                        <option value="80">80% · Reduzida</option>
                        <option value="70">70% · Muito reduzida</option>
                    </select>
                </div>

                <div class="pr-print-status" id="pr-print-status">
                    Configuração compartilhada por todos os comprovantes deste projeto.
                </div>
            </details>

            <div class="pr-state-loading" id="pr-modal-loading">
                <div>
                    <div class="pr-loading-ring"></div>
                    Carregando comprovantes...
                </div>
            </div>

            <div id="pr-overview" hidden>
                <div class="pr-document-summary" id="pr-document-summary"></div>
                <div id="pr-issues-slot"></div>

                <div class="pr-section-head">
                    <div>
                        <h3>Histórico de comprovantes</h3>
                        <p>Consulte as distribuições, visualize o PDF ou atualize o visual sem alterar a validação.</p>
                    </div>
                    <button class="pr-btn" type="button" data-inspect-distributions="all"><i class="ph-fill ph-list-magnifying-glass"></i> Todas as distribuições</button>
                </div>

                <div class="pr-receipts" id="pr-receipts"></div>
            </div>

            <div id="pr-inspection" hidden>
                <div class="pr-selection-tools">
                    <div><strong id="pr-inspection-title">Distribuições</strong><div class="pr-sub" id="pr-inspection-help">Consulte os vínculos sem alterar os documentos.</div></div>
                    <button class="pr-btn primary" id="pr-inspection-create" type="button" hidden><i class="ph-fill ph-plus"></i> Criar com disponíveis deste filtro</button>
                </div>
                <div class="pr-selection-tools pr-inspection-filters">
                    <label>Folha de faturamento <select class="pr-control" id="pr-inspection-billing"></select></label>
                    <label>Comprovante do membro <select class="pr-control" id="pr-inspection-coverage"><option value="all">Todos</option><option value="without">Sem comprovante</option><option value="with">Com comprovante</option></select></label>
                </div>
                <div class="pr-selection-list" id="pr-inspection-list"></div>
            </div>

            <div id="pr-selection" hidden>
                <div id="pr-selection-issues"></div>

                <div class="pr-selection-tools">
                    <div>
                        <strong id="pr-selection-title">
                            Novo comprovante
                        </strong>

                        <div class="pr-sub" id="pr-selection-help">
                            Escolha as distribuições.
                        </div>
                    </div>

                    <button class="pr-btn" id="pr-toggle-all" type="button">
                        <i class="ph-fill ph-list-checks" aria-hidden="true"></i>
                        Marcar disponíveis
                    </button>
                </div>

                <label class="pr-selection-tools">Folha de faturamento <select class="pr-control" id="pr-selection-billing"></select></label>
                <button class="pr-btn" type="button" data-inspect-distributions="all"><i class="ph-fill ph-list-magnifying-glass"></i> Consultar todas as distribuições e vínculos</button>

                <div
                    class="pr-selection-list"
                    id="pr-distributions"
                ></div>
            </div>
        </div>

        <footer class="pr-sheet-footer">
            <div class="pr-sheet-summary">
                <span id="pr-footer-label">
                    Distribuições selecionadas
                </span>

                <strong id="pr-footer-value">
                    0 itens · R$ 0,00
                </strong>
            </div>

            <div class="pr-modal-actions">
                <button
                    class="pr-btn"
                    id="pr-modal-back"
                    type="button"
                >
                    Fechar
                </button>

                <button
                    class="pr-btn primary"
                    id="pr-modal-primary"
                    type="button"
                    hidden
                ></button>
            </div>
        </footer>
    </section>
</div>

<dialog class="pr-dialog" id="pr-confirm">
    <div class="pr-dialog-body">
        <h3>Confirmar correção</h3>
        <p id="pr-confirm-message"></p>
    </div>

    <div class="pr-dialog-actions">
        <button
            class="pr-btn"
            id="pr-confirm-cancel"
            type="button"
        >
            Cancelar
        </button>

        <button
            class="pr-btn danger"
            id="pr-confirm-ok"
            type="button"
        >
            Confirmar
        </button>
    </div>
</dialog>

<div class="pr-toast-wrap" id="pr-toasts"></div>

<script>
(() => {
    const root = document.getElementById('producerReceipts');
    if (!root) return;

    // Keep the fixed panel outside the page grid and its animation container.
    const overlay = document.getElementById('pr-modal');
    if (overlay) document.body.append(overlay);

    const tenant = root.dataset.tenant;
    const project = Number(root.dataset.project);
    const memberTerm = @js($memberTerm);
    const memberTermLower = @js($memberTermLower);
    const memberTermPlural = @js($memberTermPlural);
    const memberTermPluralLower = @js($memberTermPluralLower);
    const csrf = document.querySelector('meta[name="csrf-token"]')?.content || '';
    const state = {
        page: 1, lastPage: 1, filter: 'all', timer: null, busy: false,
        associateId: null, associateName: '', check: null, receiptId: null, distributions: [],
        inspectionRows: [], inspectionRequest: 0,
        preferenceTimer: null, preferencePromise: null, printPreferencesDirty: false,
        confirmResolver: null,
        confirmDecision: null,
    };
    const $ = id => document.getElementById(id);
    const esc = value => String(value ?? '').replace(/[&<>"']/g, char => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#039;'}[char]));
    const money = value => Number(value || 0).toLocaleString('pt-BR', { style:'currency', currency:'BRL' });
    const qty = value => Number(value || 0).toLocaleString('pt-BR', { maximumFractionDigits:3 });
    const icons = () => {};
    const initials = name => String(name || '?').trim().split(/\s+/).slice(0,2).map(part => part[0] || '').join('').toUpperCase();

    const HISTORY_KEY = 'sgcProducerReceiptsLayer';

    function currentLayer() {
        return history.state?.[HISTORY_KEY] || null;
    }

    function pushLayer(layer) {
        if (currentLayer() === layer) return;

        history.pushState(
            {
                ...(history.state || {}),
                [HISTORY_KEY]: layer,
            },
            '',
            window.location.href
        );
    }

    function stripLayerFromCurrentEntry(url = window.location.href) {
        if (!history.state?.[HISTORY_KEY]) return;

        const nextState = {
            ...(history.state || {}),
        };

        delete nextState[HISTORY_KEY];

        history.replaceState(
            nextState,
            '',
            url
        );
    }

    function closeConfirmDirect(value = false) {
        const dialog = $('pr-confirm');

        if (dialog?.open) {
            dialog.close();
        }

        $('pr-confirm-ok').onclick = null;
        $('pr-confirm-cancel').onclick = null;

        const resolver = state.confirmResolver;

        state.confirmResolver = null;
        state.confirmDecision = null;

        resolver?.(value);
    }

    async function json(url, options = {}) {
        const response = await fetch(url, {
            credentials:'same-origin',
            ...options,
            headers:{ Accept:'application/json', 'X-CSRF-TOKEN':csrf, ...(options.headers || {}) },
        });
        const data = await response.json().catch(() => ({}));
        if (!response.ok || data.success === false) {
            throw new Error(data.message || Object.values(data.errors || {}).flat()[0] || 'Não foi possível concluir a operação.');
        }
        return data;
    }

    function toast(message, type = 'success') {
        const node = document.createElement('div');
        node.className = `pr-toast ${type === 'error' ? 'error' : ''}`;
        node.textContent = message;
        $('pr-toasts').appendChild(node);
        setTimeout(() => node.remove(), 4500);
    }

    function badge(status, label, locked = false) {
        const tone = ['obsolete','cancelled'].includes(status) ? 'red'
            : status === 'paid' ? 'green'
            : status === 'partially_paid' ? 'blue'
            : locked || status === 'pending_payment' ? 'yellow' : '';
        return `<span class="pr-badge ${tone}">${esc(label || status || 'Rascunho')}</span>`;
    }

    function renderSummary(summary) {
        const items = [
            ['all', memberTermPlural, summary.producers || 0, 'ph-users-three'],
            ['pending', 'Distribuições pendentes', summary.pending_distributions || 0, 'ph-clock-countdown'],
            ['complement', 'Precisam de complemento', summary.needs_complement || 0, 'ph-puzzle-piece'],
            ['obsolete', 'Comprovantes obsoletos', summary.obsolete_receipts || 0, 'ph-warning-circle'],
            ['paid', 'Pagos ou parciais', summary.paid_receipts || 0, 'ph-wallet'],
        ];
        $('pr-summary').innerHTML = items.map(([filter,label,value,icon]) => `
            <button class="pr-stat ${state.filter === filter ? 'active' : ''}" type="button" data-summary-filter="${filter}">
                <span class="pr-stat-icon" aria-hidden="true"><i class="ph-fill ${icon}"></i></span>
                <span class="pr-stat-copy"><strong>${value}</strong><small>${label}</small></span>
            </button>`).join('');
    }

    function producerCard(row) {
        const covered = Math.max(0, Number(row.deliveries || 0) - Number(row.pending_distributions || 0));
        const percent = row.deliveries > 0 ? Math.min(100, covered / row.deliveries * 100) : 0;
        const receipt = row.latest_receipt;
        const status = receipt
            ? badge(receipt.status, receipt.status_label, receipt.is_locked)
            : '<span class="pr-badge">Sem comprovante</span>';
        const actionLabel = ['obsolete','cancelled'].includes(receipt?.status)
            ? 'Revisar comprovante'
            : row.pending_distributions > 0
                ? `Incluir ${row.pending_distributions} pendente(s)`
                : receipt ? 'Abrir comprovantes' : 'Criar comprovante';
        const cardTone = ['obsolete','cancelled'].includes(receipt?.status)
            ? 'is-danger'
            : Number(row.pending_distributions || 0) > 0
                ? 'is-warning'
                : receipt?.status === 'paid'
                    ? 'is-success'
                    : receipt?.status === 'partially_paid'
                        ? 'is-blue'
                        : receipt
                            ? 'is-violet'
                            : 'is-slate';
        return `<article class="pr-card ${cardTone}">
            <div class="pr-card-head">
                <div class="pr-person">
                    <div class="pr-avatar">${esc(initials(row.name))}</div>
                    <div><h2>${esc(row.name)}</h2><div class="pr-sub">${row.registration && row.registration !== '-' ? `Matrícula ${esc(row.registration)}` : `${row.receipt_count} comprovante(s)`}</div></div>
                </div>
                ${status}
            </div>
            <div class="pr-meter ${percent >= 100 ? 'done' : ''}" role="progressbar" aria-label="Distribuições em comprovantes" aria-valuemin="0" aria-valuemax="100" aria-valuenow="${Math.round(percent)}"><span style="width:${percent}%"></span></div>
            <div class="pr-progress-label"><span>Incluídas em comprovantes</span><strong>${covered} de ${row.deliveries}</strong></div>
            <div class="pr-values">
                <div class="pr-value"><span>Quantidade entregue</span><strong>${qty(row.quantity)}</strong></div>
                <div class="pr-value"><span>Valor líquido</span><strong>${money(row.net_value)}</strong></div>
                <div class="pr-value"><span>A incluir</span><strong>${row.pending_distributions}</strong></div>
            </div>
            <div class="pr-card-actions">
                <a class="pr-btn" href="/${encodeURIComponent(tenant)}/delivery/projects/${project}/associates/${row.associate_id}">
                    <i class="ph-fill ph-user"></i> Ver cadastro
                </a>
                <button class="pr-btn primary" type="button" data-open-receipts="${row.associate_id}" data-associate-name="${esc(row.name)}">
                    <i class="ph-fill ph-file-check"></i> ${esc(actionLabel)}
                </button>
            </div>
        </article>`;
    }

    async function loadProducers(reset = false) {
        if (reset) state.page = 1;
        $('pr-grid').innerHTML = `<div class="pr-loading"><div><div class="pr-loading-ring"></div>Carregando ${esc(memberTermPluralLower)}...</div></div>`;
        const params = new URLSearchParams({
            page: state.page,
            filter: state.filter,
            search: $('pr-search').value.trim(),
            per_page: 18,
        });
        try {
            const data = await json(`${root.dataset.listUrl}?${params}`);
            renderSummary(data.summary || {});
            $('pr-grid').innerHTML = data.rows?.length
                ? data.rows.map(producerCard).join('')
                : `<div class="pr-empty">Nenhum ${esc(memberTermLower)} encontrado neste filtro.</div>`;
            state.page = data.pagination?.current_page || 1;
            state.lastPage = data.pagination?.last_page || 1;
            $('pr-page-info').textContent = `${data.pagination?.total || 0} ${memberTermPluralLower} · página ${state.page} de ${state.lastPage}`;
            $('pr-prev').disabled = state.page <= 1;
            $('pr-next').disabled = state.page >= state.lastPage;
            icons();
        } catch (error) {
            $('pr-grid').innerHTML = `<div class="pr-empty">${esc(error.message)}</div>`;
        }
    }

    function setModalView(view) {
        $('pr-modal-loading').hidden = view !== 'loading';
        $('pr-overview').hidden = view !== 'overview';
        $('pr-selection').hidden = view !== 'selection';
        $('pr-inspection').hidden = view !== 'inspection';
        $('pr-modal-primary').hidden = view !== 'selection';
        $('pr-footer-label').textContent = view === 'selection' ? 'Distribuições selecionadas' : `Situação do ${memberTermLower}`;
        if (view !== 'selection') $('pr-footer-value').textContent = state.check?.uncovered_count ? `${state.check.uncovered_count} pendente(s)` : 'Sem distribuições pendentes';
        $('pr-modal-back').textContent = view === 'inspection' || (view === 'selection' && state.check?.has_receipts) ? 'Voltar' : 'Fechar';
    }

    function actionableIssues() {
        return (state.check?.issues || []).filter(issue => issue.severity === 'critical' || issue.severity === 'warning');
    }

    function issueAction(issue) {
        if (!issue.actionKey) return '';
        const labels = {
            open_distribution:'Abrir distribuição',
            edit_distribution:'Corrigir distribuição',
            detach_missing_associate_receipt:'Desvincular comprovante',
            delete_orphan_distribution:'Excluir registro órfão',
            restore_parent_delivery:'Restaurar entrega-pai',
            open_producers:'Selecionar pendentes',
        };
        return `<button class="pr-btn ${issue.severity === 'critical' ? 'danger' : ''}" type="button"
            data-issue-action="${esc(issue.actionKey)}"
            data-delivery-id="${Number(issue.deliveryId || 0)}"
            data-distribution-id="${Number(issue.distributionId || 0)}">
            ${esc(labels[issue.actionKey] || 'Resolver')}
        </button>`;
    }

    function renderIssues(targetId) {
        const target = $(targetId);
        const issues = actionableIssues();
        if (!issues.length) {
            target.innerHTML = `<div class="pr-ready"><i class="ph-fill ph-check-circle"></i> Nenhuma pendência deste ${esc(memberTermLower)} bloqueia o comprovante.</div>`;
            return;
        }
        const critical = issues.filter(issue => issue.severity === 'critical').length;
        const warning = issues.filter(issue => issue.severity === 'warning').length;
        target.innerHTML = `<details class="pr-issues" ${critical ? 'open' : ''}>
            <summary><i class="ph-fill ${critical ? 'ph-warning-circle' : 'ph-warning'}"></i>
                ${critical ? `${critical} correção(ões) necessária(s)` : `${warning} aviso(s) operacional(is)`}
            </summary>
            <div class="pr-issue-list">${issues.map(issue => `<article class="pr-issue ${esc(issue.severity)}">
                <div class="pr-issue-title"><span>${esc(issue.title)}</span>${badge(issue.severity === 'critical' ? 'obsolete' : 'pending_payment', issue.severity === 'critical' ? 'Crítico' : 'Atenção')}</div>
                <p>${esc(issue.message)}</p>
                <p><strong>Como resolver:</strong> ${esc(issue.action || '')}</p>
                <div class="pr-issue-action">${issueAction(issue)}</div>
            </article>`).join('')}</div>
        </details>`;
    }

    function renderReceipts() {
        renderIssues('pr-issues-slot');
        const receipts = state.check?.receipts || [];
        $('pr-document-summary').innerHTML = `
            <div><small>Comprovantes</small><strong>${receipts.length}</strong></div>
            <div><small>Distribuições cobertas</small><strong>${receipts.filter(receipt => receipt.status !== 'cancelled').reduce((total, receipt) => total + Number(receipt.distribution_count || 0), 0)}</strong></div>
            <div><small>A incluir em comprovante</small><strong>${Number(state.check?.uncovered_count || 0)}</strong></div>`;
        $('pr-receipts').innerHTML = receipts.length ? receipts.map(receipt => `
            <article class="pr-receipt">
                <div class="pr-receipt-top">
                    <div class="pr-receipt-heading">
                        <span class="pr-receipt-emblem" aria-hidden="true"><i class="ph-fill ph-receipt"></i></span>
                        <div><small>Comprovante do ${esc(memberTermLower)}</small><h4><button class="pr-receipt-link" type="button" data-inspect-distributions="${receipt.id}">${esc(receipt.number)}</button></h4></div>
                    </div>
                    ${badge(receipt.status, receipt.status_label, !receipt.can_update)}
                </div>
                <div class="pr-receipt-metrics">
                    <div><small>Emissão</small><strong>${esc(receipt.issued_at)}</strong></div>
                    <div><small>Distribuições</small><strong>${Number(receipt.distribution_count || 0)} itens</strong></div>
                    <div class="is-amount"><small>Valor líquido</small><strong>${money(receipt.total_net_value)}</strong></div>
                </div>
                ${['obsolete','cancelled'].includes(receipt.status) ? `<div class="pr-receipt-note">${esc(receipt.obsolete_reason || (receipt.status === 'cancelled' ? 'Comprovante cancelado; snapshot mantido para histórico.' : 'Este comprovante precisa ser regenerado.'))}${receipt.obsolete_at ? ` · ${esc(receipt.obsolete_at)}` : ''}</div>` : ''}
                <span class="pr-reference-heading">FATURAMENTO DO CLIENTE</span>
                <div class="pr-document-stack">${billingReferencesHtml({billing_references:receipt.billing_receipts || []})}</div>
                <div class="pr-receipt-main-actions">
                    <button class="pr-btn primary" type="button" data-inspect-distributions="${receipt.id}"><i class="ph-fill ph-list-magnifying-glass"></i> Ver distribuições</button>
                    ${!['obsolete','cancelled'].includes(receipt.status) ? `<button class="pr-btn" type="button" data-reprint-url="${esc(receipt.reprint_url)}?preview=1"><i class="ph-fill ph-printer"></i> Abrir PDF / imprimir</button>` : ''}
                </div>
                ${(receipt.can_update || receipt.can_regenerate || !['obsolete','cancelled'].includes(receipt.status)) ? `<details class="pr-receipt-secondary"><summary>Editar ou atualizar documento</summary><div class="pr-receipt-actions">
                    ${receipt.can_update ? `<button class="pr-btn" type="button" data-edit-receipt="${receipt.id}"><i class="ph-fill ph-list-checks"></i> ${receipt.status === 'obsolete' ? 'Editar e regenerar' : 'Alterar distribuições'}</button>` : ''}
                    ${receipt.can_regenerate && receipt.distribution_count > 0 ? `<button class="pr-btn danger" type="button" data-regenerate="${receipt.id}"><i class="ph-fill ph-arrows-clockwise"></i> Regenerar agora</button>` : ''}
                    ${!['obsolete','cancelled'].includes(receipt.status) ? `<button class="pr-btn" type="button" data-refresh-document="${esc(receipt.refresh_url)}" title="Atualiza a aparência e preserva o código de validação"><i class="ph-fill ph-arrow-clockwise"></i> Atualizar PDF</button>` : ''}
                </div></details>` : ''}
            </article>`).join('') : `<div class="pr-empty">Nenhum comprovante gerado para este ${esc(memberTermLower)}.</div>`;
        $('pr-modal-primary').hidden = false;
        $('pr-modal-primary').innerHTML = '<i class="ph-fill ph-plus"></i> Novo comprovante';
        $('pr-modal-primary').dataset.action = 'new';
        $('pr-modal-primary').disabled = false;
        $('pr-modal-primary').title = '';
        setModalView('overview');
        $('pr-modal-primary').hidden = false;
        icons();
    }

    async function openModal(associateId, name) {
        state.associateId = Number(associateId);
        state.associateName = name;
        state.receiptId = null;
        state.check = null;
        $('pr-modal-person').textContent = name;

        const wasClosed = $('pr-modal').hidden;

        $('pr-modal').hidden = false;

        if (wasClosed) {
            pushLayer('sheet');
        }

        setModalView('loading');
        try {
            state.check = await json(`/${tenant}/delivery/projects/${project}/associates/${state.associateId}/receipt-check`);
            renderFeeColumns();
            if (state.check.has_receipts) renderReceipts();
            else await openSelection();
        } catch (error) {
            closeModal();
            toast(error.message, 'error');
        }
    }

    function distributionCard(item) {
        const invalid = !item.selectable;
        const checked = item.in_current_receipt && !invalid;
        const reason = !item.customer_name || item.customer_name === '—'
            ? 'Informe um cliente para esta distribuição.'
            : Number(item.unit_price) <= 0 ? 'Configure um preço válido antes de incluir.'
            : invalid && item.billing_receipt_id ? 'A alteração de um comprovante existente com itens faturados exige conferência financeira.' : '';
        return `<label class="pr-dist ${invalid ? 'disabled' : ''}">
            <input class="pr-dist-check" type="checkbox" value="${item.id}" data-net="${item.net_value}" ${checked ? 'checked' : ''} ${invalid ? 'disabled' : ''}>
            <div>
                <div class="pr-dist-head">
                    <div><h4>${campoProductImage(item,26)} ${esc(item.product_name)}</h4><div class="pr-dist-client">${esc(item.customer_name || 'Cliente não informado')}</div></div>
                    ${item.in_current_receipt ? '<span class="pr-badge blue">Incluída</span>' : '<span class="pr-badge">Disponível</span>'}
                </div>
                <div class="pr-documents">${memberReferenceHtml(item)}<div><span class="pr-reference-heading">FATURAMENTO DO CLIENTE</span><div class="pr-document-stack">${billingReferencesHtml(item)}</div></div></div>
                <div class="pr-dist-values">
                    <div class="pr-dist-value"><span>Data</span><strong>${esc(item.delivery_date)}</strong></div>
                    <div class="pr-dist-value"><span>Quantidade</span><strong>${qty(item.quantity)} ${esc(item.unit)}</strong></div>
                    <div class="pr-dist-value"><span>Preço unitário</span><strong>${money(item.unit_price)}</strong></div>
                    <div class="pr-dist-value"><span>Valor líquido</span><strong>${money(item.net_value)}</strong></div>
                </div>
                ${item.notes ? `<button type="button" class="delivery-note-trigger"
                    data-delivery-notes="${esc(item.notes)}"
                    data-delivery-notes-title="Observações da entrega"
                    data-delivery-notes-meta="${esc(item.product_name + ' · ' + item.delivery_date)}">Observações</button>` : ''}
                ${reason ? `<div class="pr-dist-error">${esc(reason)}</div>` : ''}
            </div>
        </label>`;
    }

    function billingReferences(row) {
        return row.billing_references?.length ? row.billing_references : (row.billing_receipt_id ? [{
            id: row.billing_receipt_id, number: row.billing_receipt_number || '#' + row.billing_receipt_id,
            status: row.billing_receipt_status || '', source: 'linked',
        }] : []);
    }

    function billingReferenceLabel(reference) {
        if (reference.source === 'snapshot') return `Referência histórica na folha ${reference.number} · sem vínculo atual`;
        return `Folha de faturamento ${reference.number}${reference.source === 'draft' ? ' · Rascunho' : reference.status ? ' · ' + reference.status : ''}`;
    }

    function billingReferencesHtml(row) {
        const references = billingReferences(row);
        return references.length ? references.map(reference => `<div class="pr-document-chip" data-tone="${reference.source === 'linked' ? 'info' : 'warning'}"><i class="ph-fill ph-files" aria-hidden="true"></i><div><strong>Folha ${esc(reference.number)}</strong><small>${reference.source === 'snapshot' ? 'Referência histórica · sem vínculo atual' : reference.source === 'draft' ? 'Em rascunho · seleção salva' : esc(reference.status || 'Vinculada')}</small></div></div>`).join('')
            : '<div class="pr-document-chip" data-tone="neutral"><i class="ph-fill ph-file-dashed" aria-hidden="true"></i><div><strong>Sem folha vinculada</strong><small>Nenhum faturamento identificado</small></div></div>';
    }

    function memberReferenceHtml(row) {
        const included = Boolean(row.associate_receipt_id || row.in_current_receipt);
        return `<div><span class="pr-reference-heading">COMPROVANTE DO ${esc(memberTerm.toUpperCase())}</span><div class="pr-document-chip" data-tone="${included ? 'success' : 'neutral'}"><i class="ph-fill ${included ? 'ph-receipt' : 'ph-plus-circle'}" aria-hidden="true"></i><div><strong>${included ? esc(row.associate_receipt_number || 'Neste comprovante') : 'Sem comprovante'}</strong><small>${included ? esc(row.associate_receipt_status || 'Distribuição incluída') : 'Ainda não incluída em comprovante'}</small></div></div></div>`;
    }

    function billingOptions(rows) {
        const billings = new Map();
        rows.forEach(row => {
            billingReferences(row).forEach(reference => billings.set(String(reference.id), reference));
        });
        return '<option value="all">Todas as folhas</option><option value="none">Sem folha de faturamento</option>'
            + [...billings].map(([id, reference]) => `<option value="${esc(id)}">${esc(billingReferenceLabel(reference))}</option>`).join('');
    }

    function matchesBilling(row, value) {
        const references = billingReferences(row);
        return value === 'all' || (value === 'none' ? !references.length : references.some(reference => String(reference.id) === value));
    }

    function filteredInspectionRows() {
        const coverage = $('pr-inspection-coverage').value;
        return state.inspectionRows.filter(row => matchesBilling(row, $('pr-inspection-billing').value)
            && (coverage === 'all' || (coverage === 'with' ? row.associate_receipt_id : !row.associate_receipt_id)));
    }

    function renderInspection() {
        const rows = filteredInspectionRows();
        $('pr-inspection-list').innerHTML = rows.map(row => `<article class="pr-dist pr-dist-readonly">
            <div>
                <div class="pr-dist-head"><div><h4>${campoProductImage(row,26)} ${esc(row.product_name)}</h4><div class="pr-dist-meta">${esc(row.customer_name)} · ${esc(row.delivery_date)} · #${row.id}</div></div>${row.removed ? '<span class="pr-badge">Removida</span>' : row.paid ? '<span class="pr-badge blue">Paga ao membro</span>' : ''}</div>
                <div class="pr-documents">${memberReferenceHtml(row)}<div><span class="pr-reference-heading">FATURAMENTO DO CLIENTE</span><div class="pr-document-stack">${billingReferencesHtml(row)}</div></div></div>
                <div class="pr-dist-values">
                    <div class="pr-dist-value"><span>Quantidade</span><strong>${qty(row.quantity)} ${esc(row.unit)}</strong></div>
                    <div class="pr-dist-value"><span>Preço unitário</span><strong>${money(row.unit_price)}</strong></div>
                    <div class="pr-dist-value"><span>Valor bruto</span><strong>${money(row.gross_value)}</strong></div>
                </div>
                <a class="pr-btn" href="/${tenant}/delivery/projects/${project}/deliveries?open_delivery=${row.parent_delivery_id}"><i class="ph-fill ph-arrow-square-out"></i> Abrir entrega de origem</a>
            </div>
        </article>`).join('') || '<div class="pr-empty">Nenhuma distribuição neste filtro.</div>';
        $('pr-inspection-create').hidden = !rows.some(row => row.available_for_receipt);
        $('pr-footer-label').textContent = 'Distribuições exibidas · valor bruto';
        $('pr-footer-value').textContent = `${rows.length} item(ns) · ${money(rows.reduce((sum, row) => sum + Number(row.gross_value || 0), 0))}`;
    }

    async function openInspection(receiptId = null) {
        const requestId = ++state.inspectionRequest;
        const associateId = state.associateId;
        setModalView('loading');
        const params = new URLSearchParams({ inspect: '1' });
        if (receiptId) params.set('receipt_id', String(receiptId));
        try {
            const rows = await json(`/${tenant}/delivery/projects/${project}/associates/${associateId}/deliveries?${params}`);
            if (requestId !== state.inspectionRequest || associateId !== state.associateId) return;
            state.inspectionRows = rows;
            const receipt = state.check?.receipts?.find(item => Number(item.id) === Number(receiptId));
            $('pr-inspection-title').textContent = receipt ? `Distribuições · comprovante ${receipt.number}` : 'Todas as distribuições do membro';
            $('pr-inspection-help').textContent = receipt?.status === 'cancelled'
                ? 'Comprovante cancelado: itens históricos identificados pelo registro salvo. Os vínculos abaixo são os atuais.'
                : 'Consulte comprovantes e folhas, inclusive de itens pagos. Para criar, use somente os itens disponíveis.';
            $('pr-inspection-billing').innerHTML = billingOptions(rows);
            $('pr-inspection-coverage').value = 'all';
            setModalView('inspection');
            renderInspection();
        } catch (error) {
            if (associateId !== state.associateId) return;
            toast(error.message, 'error');
            state.check?.has_receipts ? renderReceipts() : closeModal();
        }
    }

    function renderSelectionRows(preselected = null) {
        const ids = preselected || selectedIds();
        const rows = state.distributions.filter(row => matchesBilling(row, $('pr-selection-billing').value));
        $('pr-distributions').innerHTML = rows.length ? rows.map(distributionCard).join('')
            : '<div class="pr-empty">Não há distribuições disponíveis neste filtro.</div>';
        $('pr-distributions').querySelectorAll('.pr-dist-check:not(:disabled)').forEach(input => input.checked = ids.includes(Number(input.value)));
        updateSelection();
    }

    async function openSelection(receiptId = null, preselected = null, billingFilter = 'all') {
        state.receiptId = receiptId ? Number(receiptId) : null;
        setModalView('loading');
        const params = new URLSearchParams({ approved_only:'1' });
        if (state.receiptId) params.set('receipt_id', String(state.receiptId));
        try {
            state.distributions = await json(`/${tenant}/delivery/projects/${project}/associates/${state.associateId}/deliveries?${params}`);
            $('pr-selection-title').textContent = state.receiptId ? 'Alterar comprovante' : 'Novo comprovante';
            $('pr-selection-help').textContent = state.receiptId
                ? 'Os itens marcados permanecerão no comprovante.'
                : 'Marque somente as distribuições que deseja incluir.';
            renderIssues('pr-selection-issues');
            $('pr-selection-billing').innerHTML = billingOptions(state.distributions);
            $('pr-selection-billing').closest('label').hidden = !!state.receiptId;
            $('pr-selection-billing').value = billingFilter;
            if (!$('pr-selection-billing').value) $('pr-selection-billing').value = 'all';
            $('pr-modal-primary').innerHTML = state.receiptId
                ? '<i class="ph-fill ph-floppy-disk"></i> Salvar e gerar PDF'
                : '<i class="ph-fill ph-file-arrow-down"></i> Gerar comprovante';
            $('pr-modal-primary').dataset.action = 'save';
            setModalView('selection');
            renderSelectionRows(preselected || state.distributions.filter(row => row.in_current_receipt).map(row => Number(row.id)));
            icons();
        } catch (error) {
            toast(error.message, 'error');
            state.check?.has_receipts ? renderReceipts() : closeModal();
        }
    }

    function selectedIds() {
        return [...document.querySelectorAll('.pr-dist-check:checked')].map(input => Number(input.value));
    }

    function updateSelection() {
        const selected = [...document.querySelectorAll('.pr-dist-check:checked')];
        const total = selected.reduce((sum,input) => sum + Number(input.dataset.net || 0), 0);
        $('pr-footer-value').textContent = `${selected.length} item(ns) · ${money(total)}`;
        const critical = Number(state.check?.critical_issues || 0);
        $('pr-modal-primary').disabled = !selected.length || state.busy || critical > 0;
        $('pr-modal-primary').title = critical > 0
            ? 'Corrija as inconsistências críticas antes de gerar o comprovante.'
            : '';
        const available = [...document.querySelectorAll('.pr-dist-check:not(:disabled)')];
        $('pr-toggle-all').innerHTML = available.length && available.every(input => input.checked)
            ? '<i class="ph-fill ph-list-dashes"></i> Desmarcar'
            : '<i class="ph-fill ph-list-checks"></i> Marcar disponíveis';
        icons();
    }

    function columns() {
        return [...document.querySelectorAll('.pr-column:checked')].map(input => input.value);
    }

    function tableScale() {
        return Number($('pr-table-scale')?.value || 100);
    }

    function updatePresentationFields() {
        $('pr-delivery-date-field').hidden = $('pr-delivery-date-mode').value !== 'custom';
        $('pr-issued-date').disabled = $('pr-hide-issued-date').checked;
    }

    function applyPrintPreferences() {
        const preferences = state.check?.print_preferences || {};
        const selected = Array.isArray(preferences.columns) ? preferences.columns : ['delivery_date', 'unit_price', 'gross'];
        document.querySelectorAll('.pr-column').forEach(input => {
            input.checked = selected.includes(input.value);
        });
        const scale = [70, 80, 90, 100].includes(Number(preferences.table_scale))
            ? Number(preferences.table_scale)
            : 100;
        $('pr-table-scale').value = String(scale);
        const presentation = preferences.presentation || {};
        $('pr-receipt-table-mode').value = presentation.table_mode || '';
        $('pr-delivery-date-mode').value = presentation.delivery_date_mode || 'original';
        $('pr-delivery-date').value = presentation.delivery_date || '';
        $('pr-issued-date').value = presentation.issued_date || '';
        $('pr-hide-issued-date').checked = Boolean(presentation.hide_issued_date);
        $('pr-hide-generation-timestamp').checked = Boolean(presentation.hide_generation_timestamp);
        $('pr-hide-verification-qr').checked = Boolean(presentation.hide_verification_qr);
        state.printPreferencesDirty = false;
        updatePresentationFields();
    }

    async function savePrintPreferences(showFeedback = true) {
        clearTimeout(state.preferenceTimer);
        const status = $('pr-print-status');
        status.className = 'pr-print-status';
        if ($('pr-delivery-date-mode').value === 'custom' && !$('pr-delivery-date').value) {
            const message = 'Informe a data de entrega personalizada.';
            status.classList.add('error');
            status.textContent = message;
            throw new Error(message);
        }
        status.textContent = 'Salvando configuração do projeto...';

        const payload = {
            visible_columns:columns(),
            table_scale:tableScale(),
            presentation:{
                table_mode:$('pr-receipt-table-mode').value || null,
                delivery_date_mode:$('pr-delivery-date-mode').value,
                delivery_date:$('pr-delivery-date').value || null,
                issued_date:$('pr-issued-date').value || null,
                hide_issued_date:$('pr-hide-issued-date').checked,
                hide_generation_timestamp:$('pr-hide-generation-timestamp').checked,
                hide_verification_qr:$('pr-hide-verification-qr').checked,
            },
        };
        const previous = state.preferencePromise;
        const request = (previous ? previous.catch(() => null) : Promise.resolve())
            .then(() => json(root.dataset.preferencesUrl, {
                method:'PUT',
                headers:{ 'Content-Type':'application/json' },
                body:JSON.stringify(payload),
            }));
        state.preferencePromise = request;

        try {
            const data = await request;
            if (state.check) state.check.print_preferences = data.print_preferences;
            if (state.preferencePromise === request) {
                state.printPreferencesDirty = false;
                status.classList.add('saved');
                status.textContent = 'Configuração salva para todos os comprovantes deste projeto.';
            }
            if (showFeedback) toast(data.message);
            return data;
        } catch (error) {
            status.classList.add('error');
            status.textContent = error.message;
            throw error;
        } finally {
            if (state.preferencePromise === request) state.preferencePromise = null;
        }
    }

    async function flushPrintPreferencesIfNeeded() {
        if (state.printPreferencesDirty) {
            return savePrintPreferences(false);
        }
        if (state.preferencePromise) {
            await state.preferencePromise;
        }
        return null;
    }

    function schedulePrintPreferenceSave() {
        clearTimeout(state.preferenceTimer);
        state.preferenceTimer = setTimeout(() => {
            savePrintPreferences(false).catch(error => toast(error.message, 'error'));
        }, 350);
    }

    function renderFeeColumns() {
        const options = state.check?.fee_columns || {};
        $('pr-fee-columns').innerHTML = Object.entries(options).map(([value, label]) =>
            `<label><input class="pr-column" type="checkbox" value="${esc(value)}"> ${esc(label)}</label>`
        ).join('');
        applyPrintPreferences();
    }

    async function downloadPdf(data) {
        // window.SgcNavigation?.show('Abrindo documento', 'Preparando o visualizador');
        const bytes = atob(data.pdf);
        const array = new Uint8Array(bytes.length);
        for (let index = 0; index < bytes.length; index++) array[index] = bytes.charCodeAt(index);
        const pdf = new Blob([array], { type:'application/pdf' });
        const receiptTitle = data.document_title
            || `Comprovante Nº ${data.receipt_number || ''} · ${root.dataset.projectTitle || 'Projeto'}`;
        if (window.SgcDocuments) return window.SgcDocuments.openPdf(pdf, data.filename, receiptTitle, {
            relativePath: root.dataset.documentPath,
            documentTitle: receiptTitle,
        });
        const url = URL.createObjectURL(pdf); const link = document.createElement('a');
        link.href = url; link.download = data.filename; link.click(); URL.revokeObjectURL(url);
    }

    async function saveReceipt() {
        const ids = selectedIds();
        if (!ids.length || state.busy || Number(state.check?.critical_issues || 0) > 0) return;
        state.busy = true;
        updateSelection();
        $('pr-modal-primary').innerHTML = '<i class="ph-fill ph-spinner-gap"></i> Processando...';
        try {
            await savePrintPreferences(false);
            const url = state.receiptId
                ? `/${tenant}/delivery/projects/${project}/receipts/${state.receiptId}/distributions`
                : `/${tenant}/delivery/projects/${project}/receipt-selected`;
            const data = await json(url, {
                method: state.receiptId ? 'PUT' : 'POST',
                headers:{ 'Content-Type':'application/json' },
                body:JSON.stringify({ delivery_ids:ids, visible_columns:columns(), table_scale:tableScale() }),
            });
            await downloadPdf(data);
            toast(data.message || `Comprovante ${data.receipt_number} gerado.`);
            await openModal(state.associateId, state.associateName);
            loadProducers();
        } catch (error) {
            toast(error.message, 'error');
        } finally {
            state.busy = false;
            $('pr-modal-primary').innerHTML = state.receiptId
                ? '<i class="ph-fill ph-floppy-disk"></i> Salvar e gerar PDF'
                : '<i class="ph-fill ph-file-arrow-down"></i> Gerar comprovante';
            updateSelection();
        }
    }

    async function regenerate(receiptId, button) {
        if (state.busy) return;
        state.busy = true;
        button.disabled = true;
        try {
            await savePrintPreferences(false);
            const data = await json(`/${tenant}/delivery/projects/${project}/receipts/${receiptId}/regenerate`, {
                method:'POST',
                headers:{ 'Content-Type':'application/json' },
                body:JSON.stringify({ visible_columns:columns(), table_scale:tableScale() }),
            });
            await downloadPdf(data);
            toast(data.message);
            await openModal(state.associateId, state.associateName);
            loadProducers();
        } catch (error) {
            toast(error.message, 'error');
        } finally {
            state.busy = false;
            button.disabled = false;
        }
    }


    async function openReceiptPdf(url, title, fallbackMessage = 'Não foi possível abrir o comprovante.') {
        if (window.SgcDocuments?.fetchPdf && window.SgcDocuments?.openPdf) {
            const documentPdf = await window.SgcDocuments.fetchPdf(url, title);
            if (!documentPdf) throw new Error(fallbackMessage);
            await window.SgcDocuments.openPdf(documentPdf.blob, documentPdf.fileName, documentPdf.title, {
                relativePath: documentPdf.relativePath || root.dataset.documentPath,
                origin: documentPdf.origin,
                documentTitle: documentPdf.title,
            });
            return;
        }
        const response = await fetch(url, {
            credentials: 'same-origin',
            cache: 'no-store',
            headers: { Accept: 'application/pdf' },
        });
        const contentType = response.headers.get('content-type') || '';
        if (!response.ok || !contentType.includes('pdf')) {
            const payload = contentType.includes('application/json') ? await response.json().catch(() => null) : null;
            throw new Error(payload?.message || fallbackMessage);
        }
        const blob = await response.blob();
        const blobUrl = URL.createObjectURL(blob);
        window.SgcNavigation?.hide();
        const opened = window.open(blobUrl, '_blank', 'noopener');
        if (!opened) {
            const link = document.createElement('a');
            link.href = blobUrl;
            link.download = 'comprovante-sinorb.pdf';
            link.dataset.sgcDirectDownload = 'true';
            document.body.appendChild(link);
            link.click();
            link.remove();
        }
        window.setTimeout(() => URL.revokeObjectURL(blobUrl), 60000);
    }

    async function refreshDocument(url, button) {
        if (state.busy) return;
        const confirmed = await confirmAction('Aplicar as configurações de aparência atuais? O código de validação, os valores e os pagamentos serão preservados.');
        if (!confirmed) return;
        state.busy = true;
        button.disabled = true;
        try {
            await flushPrintPreferencesIfNeeded();
            const data = await json(url, { method:'POST' });
            toast(data.message);
            window.SgcNavigation?.show('Atualizando documento', 'Aplicando o layout atual do PDF');
            await openReceiptPdf(data.reprint_url, `Comprovante · ${root.dataset.projectTitle}`, 'O comprovante foi atualizado, mas não foi possível abrir o PDF atualizado.');
            await openModal(state.associateId, state.associateName);
        } catch (error) {
            window.SgcNavigation?.hide();
            toast(error.message, 'error');
        } finally {
            state.busy = false;
            button.disabled = false;
        }
    }

    function confirmAction(message) {
        return new Promise(resolve => {
            const dialog = $('pr-confirm');

            state.confirmResolver = resolve;
            state.confirmDecision = null;

            $('pr-confirm-message').textContent = message;

            if (!dialog.open) {
                dialog.showModal();
            }

            pushLayer('confirm');

            const finish = value => {
                state.confirmDecision = value;

                if (currentLayer() === 'confirm') {
                    history.back();
                    return;
                }

                closeConfirmDirect(value);
            };

            $('pr-confirm-ok').onclick = () => finish(true);
            $('pr-confirm-cancel').onclick = () => finish(false);
        });
    }

    async function handleIssue(button) {
        const action = button.dataset.issueAction;
        const deliveryId = Number(button.dataset.deliveryId || 0);
        const distributionId = Number(button.dataset.distributionId || 0);
        if (action === 'open_producers') {
            if (! $('pr-selection').hidden) {
                $('pr-distributions').scrollIntoView({ behavior:'smooth', block:'start' });
                toast('Selecione as distribuições pendentes abaixo.');
                return;
            }
            await openSelection();
            return;
        }
        if (action === 'open_distribution' || action === 'edit_distribution') {
            const params = new URLSearchParams({ open_delivery:String(deliveryId) });
            if (action === 'edit_distribution' && distributionId) params.set('edit_distribution', String(distributionId));
            window.location.href = `/${tenant}/delivery/projects/${project}/deliveries?${params}`;
            return;
        }
        const message = action === 'detach_missing_associate_receipt'
            ? 'Desvincular o comprovante inexistente? A distribuição voltará a ficar disponível.'
            : action === 'restore_parent_delivery'
                ? 'Restaurar a entrega-pai excluída? Quantidades, valores e comprovantes não serão alterados.'
                : 'Excluir esta distribuição órfã? Esta ação não pode ser desfeita.';
        if (!await confirmAction(message)) return;
        button.disabled = true;
        try {
            await json(`/${tenant}/delivery/projects/${project}/integrity/resolve`, {
                method:'POST',
                headers:{ 'Content-Type':'application/json' },
                body:JSON.stringify({ action, distribution_id:distributionId }),
            });
            toast('Correção aplicada.');
            await openModal(state.associateId, state.associateName);
            loadProducers();
        } catch (error) {
            toast(error.message, 'error');
            button.disabled = false;
        }
    }

    function closeModal(options = {}) {
        if (state.busy) return;

        const fromHistory =
            options.fromHistory === true;

        if (
            !fromHistory
            && currentLayer() === 'sheet'
        ) {
            history.back();
            return;
        }

        $('pr-modal').hidden = true;

        state.associateId = null;
        state.check = null;
        state.receiptId = null;
        state.distributions = [];
        state.inspectionRows = [];
        ++state.inspectionRequest;
    }

    root.addEventListener('click', event => {
        const summary = event.target.closest('[data-summary-filter]');
        if (summary) {
            state.filter = summary.dataset.summaryFilter;
            $('pr-filter').value = state.filter;
            loadProducers(true);
            return;
        }
        const open = event.target.closest('[data-open-receipts]');
        if (open) openModal(open.dataset.openReceipts, open.dataset.associateName);
    });
    $('pr-search').addEventListener('input', () => {
        clearTimeout(state.timer);
        state.timer = setTimeout(() => loadProducers(true), 280);
    });
    $('pr-filter').addEventListener('change', event => {
        state.filter = event.target.value;
        loadProducers(true);
    });
    $('pr-prev').addEventListener('click', () => { state.page = Math.max(1, state.page - 1); loadProducers(); });
    $('pr-next').addEventListener('click', () => { state.page = Math.min(state.lastPage, state.page + 1); loadProducers(); });
    $('pr-modal-close').addEventListener('click', closeModal);
    $('pr-modal-back').addEventListener('click', () => {
        if ((! $('pr-selection').hidden || ! $('pr-inspection').hidden) && state.check?.has_receipts) renderReceipts();
        else if (! $('pr-inspection').hidden) openSelection();
        else closeModal();
    });
    $('pr-modal').addEventListener('click', event => {
        const button = event.target.closest('[data-inspect-distributions]');
        if (button) openInspection(button.dataset.inspectDistributions === 'all' ? null : Number(button.dataset.inspectDistributions));
    });
    $('pr-inspection-billing').addEventListener('change', renderInspection);
    $('pr-inspection-coverage').addEventListener('change', renderInspection);
    $('pr-inspection-create').addEventListener('click', () => {
        const ids = filteredInspectionRows().filter(row => row.available_for_receipt).map(row => Number(row.id));
        openSelection(null, ids, $('pr-inspection-billing').value);
    });
    $('pr-selection-billing').addEventListener('change', () => renderSelectionRows());
    $('pr-modal-primary').addEventListener('click', () => {
        if ($('pr-modal-primary').dataset.action === 'new') openSelection();
        else saveReceipt();
    });
    $('pr-toggle-all').addEventListener('click', () => {
        const inputs = [...document.querySelectorAll('.pr-dist-check:not(:disabled)')];
        const mark = !inputs.every(input => input.checked);
        inputs.forEach(input => input.checked = mark);
        updateSelection();
    });
    $('pr-distributions').addEventListener('change', event => {
        if (event.target.classList.contains('pr-dist-check')) updateSelection();
    });
    $('pr-print-settings')?.addEventListener('change', event => {
        if (event.target.classList.contains('pr-column') || event.target.id === 'pr-table-scale' || event.target.matches('[data-receipt-presentation]')) {
            state.printPreferencesDirty = true;
            updatePresentationFields();
            schedulePrintPreferenceSave();
        }
    });
    $('pr-receipts').addEventListener('click', event => {
        const preview = event.target.closest('[data-preview-url]');
        if (preview) {
            preview.disabled = true;
            window.SgcNavigation?.show('Abrindo documento', 'Buscando o comprovante');
            flushPrintPreferencesIfNeeded()
                .then(async () => {
                    await openReceiptPdf(preview.dataset.previewUrl, `Comprovante · ${root.dataset.projectTitle}`);
                })
                .catch(error => { window.SgcNavigation?.hide(); toast(error.message, 'error'); })
                .finally(() => { preview.disabled = false; });
            return;
        }
        const edit = event.target.closest('[data-edit-receipt]');
        if (edit) { openSelection(edit.dataset.editReceipt); return; }
        const refresh = event.target.closest('[data-regenerate]');
        if (refresh) regenerate(Number(refresh.dataset.regenerate), refresh);
        const refreshDocumentButton = event.target.closest('[data-refresh-document]');
        if (refreshDocumentButton) {
            refreshDocument(refreshDocumentButton.dataset.refreshDocument, refreshDocumentButton);
            return;
        }
        const reprint = event.target.closest('[data-reprint-url]');
        if (reprint) {
            reprint.disabled = true;
            window.SgcNavigation?.show('Abrindo documento', 'Preparando o comprovante');
            flushPrintPreferencesIfNeeded()
                .then(async () => {
                    await openReceiptPdf(reprint.dataset.reprintUrl, `Comprovante · ${root.dataset.projectTitle}`);
                })
                .catch(error => { window.SgcNavigation?.hide(); toast(error.message, 'error'); })
                .finally(() => { reprint.disabled = false; });
        }
    });
    $('pr-issues-slot').addEventListener('click', event => {
        const action = event.target.closest('[data-issue-action]');
        if (action) handleIssue(action);
    });
    $('pr-selection-issues').addEventListener('click', event => {
        const action = event.target.closest('[data-issue-action]');
        if (action) handleIssue(action);
    });


    $('pr-confirm')?.addEventListener('cancel', event => {
        event.preventDefault();

        state.confirmDecision = false;

        if (currentLayer() === 'confirm') {
            history.back();
            return;
        }

        closeConfirmDirect(false);
    });

    $('pr-modal')?.addEventListener('click', event => {
        if (
            event.target === $('pr-modal')
            && !state.busy
        ) {
            closeModal();
        }
    });

    window.addEventListener('popstate', () => {
        const layer = currentLayer();

        if (
            $('pr-confirm')?.open
            && layer !== 'confirm'
        ) {
            closeConfirmDirect(
                state.confirmDecision ?? false
            );
        }

        if (
            !$('pr-modal').hidden
            && layer !== 'sheet'
            && !$('pr-confirm')?.open
        ) {
            closeModal({
                fromHistory: true,
            });
        }
    });

    if (
        history.state?.[HISTORY_KEY]
        && $('pr-modal').hidden
        && !$('pr-confirm')?.open
    ) {
        stripLayerFromCurrentEntry();
    }

    if (new URLSearchParams(location.search).get('filter') === 'obsolete') {
        state.filter = 'obsolete';
        $('pr-filter').value = state.filter;
    }
    loadProducers(true);
    const auto = Number(new URLSearchParams(location.search).get('associate') || 0);
    if (auto) {
        stripLayerFromCurrentEntry(
            location.pathname
        );

        openModal(
            auto,
            new URLSearchParams(location.search).get('name')
                || memberTerm
        );
    }
})();
</script>
</div>
@endsection
