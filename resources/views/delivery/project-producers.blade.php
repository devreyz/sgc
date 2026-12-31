@extends('layouts.campo')

@php
    $tenantSlug = $tenant->slug ?? request()->route('tenant');
    $memberTerm = $tenant->associateTerm() ?: 'Membro';
    $memberTermPlural = $tenant->associateTerm(plural: true) ?: 'Membros';
    $memberTermLower = mb_strtolower($memberTerm);
    $memberTermPluralLower = mb_strtolower($memberTermPlural);
    $projectStatusValue = $project->status instanceof \BackedEnum
        ? $project->status->value
        : (is_string($project->status ?? null) ? $project->status : 'active');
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

    $projectStatusTone = match ($projectStatusValue) {
        'active' => 'success',
        'draft' => 'warning',
        'completed' => 'info',
        'cancelled' => 'danger',
        default => 'neutral',
    };
@endphp

@section('title', 'Comprovantes de '.$memberTermPluralLower)
@section('page-title', 'Comprovantes de '.$memberTermPluralLower)
@section('page-subtitle', 'Acompanhe e gere comprovantes por associado.')
@section('user-role', 'Registrador')

<x-delivery.notes-modal />

@push('styles')
<style>
    .pr-page,
    .pr-overlay,
    .pr-toast-wrap {
        --pr-accent: var(--theme-accent, #c7f464);
        --pr-primary: var(--theme-emerald-a, #173c2e);
        --pr-primary-soft: var(--theme-emerald-soft, #e7f0e7);
        --pr-primary-border: var(--theme-emerald-border, #c1d8c5);
        --pr-surface: var(--ui-color-surface, #fffefb);
        --pr-soft: var(--ui-color-surface-soft, #f2f4ef);
        --pr-border: var(--ui-color-border, #d9e0d7);
        --pr-border-strong: var(--ui-color-border-strong, #bbc9bd);
        --pr-text: var(--ui-color-text, #1d2922);
        --pr-secondary: var(--ui-color-text-secondary, #5a6a60);
        --pr-muted: var(--ui-color-text-muted, #7a877d);
        --pr-success: var(--ui-color-success-strong, #1b6b3a);
        --pr-success-soft: var(--ui-color-success-soft, #e8f4e9);
        --pr-success-border: var(--ui-color-success-border, #b7dfc0);
        --pr-warning: var(--ui-color-warning-strong, #926122);
        --pr-warning-soft: var(--ui-color-warning-soft, #fbf1db);
        --pr-warning-border: var(--ui-color-warning-border, #e8cf9b);
        --pr-danger: var(--ui-color-danger-strong, #9d372a);
        --pr-danger-soft: var(--ui-color-danger-soft, #f9e9e5);
        --pr-danger-border: var(--ui-color-danger-border, #ecc0b9);
        --pr-info: var(--ui-color-info-strong, #245373);
        --pr-info-soft: var(--ui-color-info-soft, #e9f2f6);
        --pr-info-border: var(--ui-color-info-border, #bcd6e6);
    }

    html[data-theme="dark"] :is(.pr-page, .pr-overlay, .pr-toast-wrap) {
        --pr-primary: var(--theme-accent, #c7f464);
    }

    /* Faixa interativa de indicadores */
    .pr-summary {
        display: grid;
        grid-template-columns: repeat(auto-fit, minmax(min(100%, 165px), 1fr));
        gap: .62rem;
        min-width: 0;
    }
    .pr-stat {
        display: flex;
        align-items: center;
        gap: .7rem;
        min-width: 0;
        padding: .82rem .92rem;
        border: 1.5px solid var(--pr-border);
        border-radius: 18px;
        background: var(--pr-surface);
        color: var(--pr-text);
        text-align: left;
        cursor: pointer;
        box-shadow: var(--ui-shadow-xs);
        transition: border-color .15s ease, background-color .15s ease, transform .14s ease, box-shadow .15s ease;
    }
    .pr-stat:hover {
        border-color: var(--pr-primary-border);
        transform: translateY(-1px);
    }
    .pr-stat.active {
        border-color: var(--ui-color-primary, #173c2e);
        background: color-mix(in srgb, var(--pr-primary-soft) 58%, var(--pr-surface));
        box-shadow: 0 0 0 2px color-mix(in srgb, var(--ui-color-primary, #173c2e) 14%, transparent);
    }
    html[data-theme="dark"] .pr-stat.active {
        border-color: var(--theme-accent, #c7f464);
    }
    .pr-stat-icon {
        display: grid;
        place-items: center;
        width: 40px;
        height: 40px;
        flex: 0 0 40px;
        border-radius: 12px;
        background: var(--stat-soft, var(--pr-primary-soft));
        color: var(--stat-tone, var(--pr-primary));
        font-size: 1.2rem;
    }
    .pr-stat[data-summary-filter="all"] { --stat-tone: var(--pr-info); --stat-soft: var(--pr-info-soft); }
    .pr-stat[data-summary-filter="pending"] { --stat-tone: var(--pr-warning); --stat-soft: var(--pr-warning-soft); }
    .pr-stat[data-summary-filter="complement"] { --stat-tone: var(--pr-primary); --stat-soft: var(--pr-primary-soft); }
    .pr-stat[data-summary-filter="obsolete"] { --stat-tone: var(--pr-danger); --stat-soft: var(--pr-danger-soft); }
    .pr-stat[data-summary-filter="paid"] { --stat-tone: var(--pr-success); --stat-soft: var(--pr-success-soft); }
    .pr-stat-copy {
        display: grid;
        gap: .08rem;
        min-width: 0;
        line-height: 1.18;
    }
    .pr-stat-copy strong {
        font-size: clamp(1.08rem, 2vw, 1.32rem);
        font-weight: 820;
        color: var(--pr-text);
        font-variant-numeric: tabular-nums;
    }
    .pr-stat-copy small {
        font-size: .72rem;
        font-weight: 660;
        color: var(--pr-secondary);
        overflow: hidden;
        text-overflow: ellipsis;
        white-space: nowrap;
    }

    /* Grid responsivo de cards de produtores */
    .pr-cards-grid {
        display: grid;
        grid-template-columns: repeat(auto-fill, minmax(min(100%, 330px), 1fr));
        gap: .78rem;
        min-width: 0;
    }
    @media (min-width: 1480px) {
        .pr-cards-grid {
            grid-template-columns: repeat(3, minmax(0, 1fr));
        }
    }
    .pr-card {
        --card-tone: var(--pr-secondary);
        --card-soft: var(--pr-soft);
        display: grid;
        gap: .72rem;
        min-width: 0;
        padding: 1rem;
        border: 1px solid var(--pr-border);
        border-radius: 18px;
        background: var(--pr-surface);
        color: var(--pr-text);
        box-shadow: var(--ui-shadow-xs);
        transition: border-color .15s ease, transform .14s ease, box-shadow .15s ease;
    }
    .pr-card:hover {
        border-color: var(--pr-primary-border);
        transform: translateY(-1px);
        box-shadow: var(--ui-shadow-sm);
    }
    .pr-card.is-warning { --card-tone: var(--pr-warning); --card-soft: var(--pr-warning-soft); }
    .pr-card.is-danger { --card-tone: var(--pr-danger); --card-soft: var(--pr-danger-soft); }
    .pr-card.is-success { --card-tone: var(--pr-success); --card-soft: var(--pr-success-soft); }
    .pr-card.is-info { --card-tone: var(--pr-info); --card-soft: var(--pr-info-soft); }
    .pr-card.is-emerald { --card-tone: var(--pr-primary); --card-soft: var(--pr-primary-soft); }

    .pr-card-head {
        display: flex;
        align-items: flex-start;
        justify-content: space-between;
        gap: .6rem;
        min-width: 0;
    }
    .pr-person {
        display: flex;
        align-items: center;
        gap: .65rem;
        min-width: 0;
        flex: 1 1 auto;
    }
    .pr-avatar {
        display: grid;
        place-items: center;
        width: 42px;
        height: 42px;
        flex: 0 0 42px;
        border-radius: 13px;
        background: var(--card-soft);
        color: var(--card-tone);
        font-size: .84rem;
        font-weight: 820;
    }
    .pr-person-copy {
        min-width: 0;
    }
    .pr-person-copy h2 {
        margin: 0;
        font-size: .92rem;
        font-weight: 800;
        line-height: 1.24;
        color: var(--pr-text);
        overflow-wrap: anywhere;
    }
    .pr-person-copy .pr-sub {
        margin-top: .1rem;
        font-size: .74rem;
        color: var(--pr-secondary);
    }

    .pr-progress-wrap {
        display: grid;
        gap: .3rem;
    }
    .pr-progress-meta {
        display: flex;
        justify-content: space-between;
        align-items: center;
        gap: .5rem;
        font-size: .73rem;
        color: var(--pr-secondary);
        font-weight: 660;
    }
    .pr-progress-meta strong {
        color: var(--card-tone);
        font-variant-numeric: tabular-nums;
    }
    .pr-meter {
        height: 7px;
        border-radius: 999px;
        background: var(--pr-soft);
        border: 1px solid var(--pr-border);
        overflow: hidden;
    }
    .pr-meter span {
        display: block;
        height: 100%;
        border-radius: inherit;
        background: var(--card-tone);
        transition: width .24s ease;
    }

    .pr-values {
        display: grid;
        grid-template-columns: repeat(2, minmax(0, 1fr));
        gap: .45rem;
    }
    .pr-profile-btn {
        display: inline-grid;
        place-items: center;
        width: 34px;
        height: 34px;
        flex: 0 0 34px;
        border: 1px solid var(--pr-border);
        border-radius: 10px;
        background: var(--pr-soft);
        color: var(--pr-secondary);
        font-size: 1rem;
        text-decoration: none;
        transition: border-color .14s ease, color .14s ease, background-color .14s ease;
    }
    .pr-profile-btn:hover {
        border-color: var(--pr-primary-border);
        background: var(--pr-primary-soft);
        color: var(--pr-primary);
    }
    .pr-card-receipts {
        border: 1px solid var(--pr-border);
        border-radius: 12px;
        background: var(--pr-soft);
        overflow: hidden;
    }
    .pr-card-receipts > summary {
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: .5rem;
        min-height: 38px;
        padding: .42rem .68rem;
        cursor: pointer;
        list-style: none;
        font-size: .74rem;
        font-weight: 720;
        color: var(--pr-text);
    }
    .pr-card-receipts > summary::-webkit-details-marker { display: none; }
    .pr-card-receipts > summary:hover { background: color-mix(in srgb, var(--pr-primary-soft) 55%, var(--pr-soft)); }
    .pr-card-receipts-meta {
        min-width: 0;
        overflow: hidden;
        text-overflow: ellipsis;
        white-space: nowrap;
        color: var(--pr-secondary);
        font-weight: 600;
        font-size: .71rem;
    }
    .pr-card-receipts[open] > summary {
        border-bottom: 1px solid var(--pr-border);
    }
    .pr-card-receipts[open] .pr-caret { transform: rotate(180deg); }
    .pr-caret {
        flex: 0 0 auto;
        font-size: .82rem;
        color: var(--pr-secondary);
        transition: transform .15s ease;
    }
    .pr-mini-table-wrap {
        overflow-x: auto;
        background: var(--pr-surface);
    }
    .pr-mini-table {
        width: 100%;
        border-collapse: collapse;
        font-size: .72rem;
    }
    .pr-mini-table th {
        padding: .38rem .52rem;
        text-align: left;
        font-size: .64rem;
        font-weight: 780;
        text-transform: uppercase;
        letter-spacing: .03em;
        color: var(--pr-secondary);
        background: var(--pr-soft);
        border-bottom: 1px solid var(--pr-border);
        white-space: nowrap;
    }
    .pr-mini-table td {
        padding: .46rem .52rem;
        border-bottom: 1px solid var(--pr-border);
        color: var(--pr-text);
        vertical-align: middle;
    }
    .pr-mini-table tr:last-child td { border-bottom: 0; }
    .pr-mini-num { text-align: right; font-variant-numeric: tabular-nums; white-space: nowrap; }
    .pr-mini-num-strong { font-weight: 780; }
    .pr-mini-actions {
        display: flex;
        align-items: center;
        justify-content: flex-end;
        gap: .28rem;
        white-space: nowrap;
    }
    .pr-mini-btn {
        display: inline-flex;
        align-items: center;
        justify-content: center;
        gap: .22rem;
        min-height: 28px;
        padding: .18rem .48rem;
        border: 1px solid var(--pr-border-strong);
        border-radius: 8px;
        background: var(--pr-surface);
        color: var(--pr-text);
        font: inherit;
        font-size: .68rem;
        font-weight: 720;
        cursor: pointer;
    }
    .pr-mini-btn:hover {
        border-color: var(--pr-primary-border);
        background: var(--pr-primary-soft);
        color: var(--pr-primary);
    }
    .pr-mini-btn.is-primary {
        border-color: transparent;
        background: var(--ui-color-primary, #173c2e);
        color: var(--theme-on-emerald, #ffffff);
    }
    html[data-theme="dark"] .pr-mini-btn.is-primary {
        background: var(--theme-accent, #c7f464);
        color: var(--theme-on-accent, #102a1f);
    }
    .pr-value {
        display: grid;
        gap: .08rem;
        padding: .52rem .6rem;
        border: 1px solid var(--pr-border);
        border-radius: 12px;
        background: var(--pr-soft);
        min-width: 0;
    }
    .pr-value span {
        font-size: .66rem;
        font-weight: 700;
        color: var(--pr-secondary);
        text-transform: uppercase;
        letter-spacing: .03em;
        overflow: hidden;
        text-overflow: ellipsis;
        white-space: nowrap;
    }
    .pr-value strong {
        font-size: .82rem;
        font-weight: 820;
        color: var(--pr-text);
        font-variant-numeric: tabular-nums;
        overflow: hidden;
        text-overflow: ellipsis;
        white-space: nowrap;
    }
    .pr-value.is-net strong { color: var(--pr-success); }
    .pr-value.is-pending strong { color: var(--card-tone); }

    .pr-card-actions {
        display: grid;
        grid-template-columns: repeat(2, minmax(0, 1fr));
        gap: .45rem;
        padding-top: .1rem;
    }
    .pr-card-actions.is-single {
        grid-template-columns: 1fr;
    }
    .pr-card-actions .cx-btn {
        min-height: 38px;
        padding: .34rem .62rem;
        font-size: .77rem;
    }

    /* Loading & empty */
    .pr-loading,
    .pr-empty {
        grid-column: 1 / -1;
        display: grid;
        place-items: center;
        gap: .45rem;
        min-height: 150px;
        padding: 1.5rem 1rem;
        border: 1px dashed var(--pr-border-strong);
        border-radius: 16px;
        background: var(--pr-soft);
        color: var(--pr-secondary);
        text-align: center;
        font-size: .84rem;
    }
    .pr-loading-ring {
        width: 28px;
        height: 28px;
        margin: 0 auto .45rem;
        border: 3px solid var(--pr-border);
        border-top-color: var(--pr-primary);
        border-radius: 50%;
        animation: pr-spin .7s linear infinite;
    }
    @keyframes pr-spin { to { transform: rotate(360deg); } }

    .pr-pager-bar {
        display: flex;
        flex-wrap: wrap;
        align-items: center;
        justify-content: space-between;
        gap: .65rem;
        padding: .75rem .95rem;
        border: 1px solid var(--pr-border);
        border-radius: 16px;
        background: var(--pr-surface);
        box-shadow: var(--ui-shadow-xs);
    }
    .pr-page-info {
        font-size: .8rem;
        font-weight: 680;
        color: var(--pr-secondary);
    }
    .pr-pager {
        display: flex;
        gap: .45rem;
    }

    /* =========================================================
       SHEET CAMPO V2 (#pr-modal)
       ========================================================= */
    .pr-overlay .pr-sheet {
        max-width: 780px;
    }
    @media (max-width: 640px) {
        .pr-overlay .pr-sheet {
            max-width: 100% !important;
            height: 92dvh;
            max-height: 92dvh;
        }
    }
    .pr-sheet-tabs {
        display: grid;
        grid-template-columns: repeat(3, minmax(0, 1fr));
        gap: .25rem;
        padding: .24rem;
        margin: 0 0 .58rem;
        border: 1px solid var(--pr-border);
        border-radius: 12px;
        background: var(--pr-soft);
    }
    .pr-sheet-tab {
        display: inline-flex;
        align-items: center;
        justify-content: center;
        gap: .26rem;
        min-height: 36px;
        padding: .28rem .35rem;
        border: 0;
        border-radius: 9px;
        background: transparent;
        color: var(--pr-secondary);
        font: inherit;
        font-size: .74rem;
        font-weight: 740;
        cursor: pointer;
        white-space: nowrap;
        overflow: hidden;
        text-overflow: ellipsis;
        transition: background-color .15s ease, color .15s ease;
    }
    .pr-sheet-tab i {
        flex: 0 0 auto;
        font-size: .92rem;
    }
    .pr-sheet-tab:hover { color: var(--pr-text); }
    .pr-sheet-tab.is-active {
        background: var(--ui-color-primary, #173c2e);
        color: var(--theme-on-emerald, #ffffff);
        box-shadow: var(--ui-shadow-xs);
    }
    html[data-theme="dark"] .pr-sheet-tab.is-active {
        background: var(--theme-accent, #c7f464);
        color: var(--theme-on-accent, #102a1f);
    }

    .pr-sheet-summary {
        display: grid;
        gap: .06rem;
        min-width: 0;
        flex: 1 1 140px;
    }
    .pr-sheet-summary span {
        font-size: .7rem;
        font-weight: 660;
        color: var(--pr-secondary);
    }
    .pr-sheet-summary strong {
        font-size: .88rem;
        font-weight: 820;
        color: var(--pr-text);
        font-variant-numeric: tabular-nums;
        overflow-wrap: anywhere;
    }
    .pr-modal-actions {
        display: flex;
        flex-wrap: wrap;
        gap: .45rem;
        align-items: center;
    }
    @media (max-width: 640px) {
        .pr-overlay .campo-modal-head {
            padding: .72rem .9rem;
        }
        .pr-overlay .campo-modal-body {
            padding: .68rem .85rem;
        }
        .pr-overlay .campo-modal-foot {
            flex-direction: column;
            align-items: stretch;
            gap: .42rem;
            padding: .58rem .85rem calc(.62rem + env(safe-area-inset-bottom, 0px));
        }
        .pr-sheet-summary {
            flex: 0 0 auto;
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: .5rem;
        }
        .pr-modal-actions {
            display: grid;
            grid-template-columns: repeat(2, minmax(0, 1fr));
            width: 100%;
            gap: .42rem;
        }
        .pr-modal-actions .campo-modal-btn {
            width: 100%;
            min-height: 40px;
            padding: .42rem .75rem;
            font-size: .82rem;
        }
        .pr-modal-actions .campo-modal-btn:only-child,
        .pr-modal-actions .campo-modal-btn[hidden] + .campo-modal-btn {
            grid-column: 1 / -1;
        }
    }

    /* Botões internos legados mapeados para Campo v2 */
    .pr-btn {
        display: inline-flex;
        align-items: center;
        justify-content: center;
        gap: .36rem;
        min-height: 38px;
        padding: .42rem .78rem;
        border: 1px solid var(--pr-border-strong);
        border-radius: 11px;
        background: var(--pr-surface);
        color: var(--pr-text);
        font: inherit;
        font-size: .8rem;
        font-weight: 720;
        line-height: 1.15;
        text-decoration: none;
        white-space: nowrap;
        cursor: pointer;
        transition: border-color .14s ease, background-color .14s ease, color .14s ease;
    }
    .pr-btn:hover:not(:disabled) {
        border-color: var(--pr-primary-border);
        background: var(--pr-primary-soft);
        color: var(--pr-primary);
    }
    .pr-btn.primary {
        border-color: transparent;
        background: var(--theme-gradient-brand, var(--ui-color-primary, #173c2e));
        color: var(--theme-on-emerald, #ffffff);
        box-shadow: var(--ui-shadow-primary, none);
    }
    .pr-btn.primary:hover:not(:disabled) {
        background: var(--theme-gradient-brand-hover, var(--ui-color-primary-strong, #214d3a));
        color: var(--theme-on-emerald, #ffffff);
    }
    .pr-btn.danger {
        border-color: var(--pr-danger-border);
        background: var(--pr-danger-soft);
        color: var(--pr-danger);
    }
    .pr-btn.danger:hover:not(:disabled) {
        background: var(--ui-color-danger, #a94a3b);
        color: #ffffff;
    }
    .pr-btn:disabled {
        opacity: .52;
        cursor: not-allowed;
    }
    .pr-btn[hidden] { display: none !important; }

    /* Badges */
    .pr-badge {
        display: inline-flex;
        align-items: center;
        gap: .26rem;
        width: max-content;
        max-width: 100%;
        min-height: 24px;
        padding: .16rem .56rem;
        border: 1px solid var(--pr-border);
        border-radius: 999px;
        background: var(--pr-soft);
        color: var(--pr-secondary);
        font-size: .69rem;
        font-weight: 760;
        white-space: nowrap;
    }
    .pr-badge.green { background: var(--pr-success-soft); border-color: var(--pr-success-border); color: var(--pr-success); }
    .pr-badge.yellow { background: var(--pr-warning-soft); border-color: var(--pr-warning-border); color: var(--pr-warning); }
    .pr-badge.red { background: var(--pr-danger-soft); border-color: var(--pr-danger-border); color: var(--pr-danger); }
    .pr-badge.blue { background: var(--pr-info-soft); border-color: var(--pr-info-border); color: var(--pr-info); }

    /* Controles internos do sheet */
    .pr-control {
        width: 100%;
        min-width: 0;
        min-height: 42px;
        padding: .46rem .75rem;
        border: 1px solid var(--pr-border-strong);
        border-radius: 12px;
        background: var(--pr-surface);
        color: var(--pr-text);
        font: inherit;
        font-size: .86rem;
    }
    .pr-control:focus {
        outline: none;
        border-color: var(--ui-color-primary, #173c2e);
        box-shadow: 0 0 0 3px var(--theme-emerald-ring, rgba(23, 60, 46, .18));
    }

    /* Aparência do PDF */
    .pr-columns,
    .pr-issues {
        overflow: hidden;
        margin-bottom: .55rem;
        border: 1px solid var(--pr-border);
        border-radius: 14px;
        background: var(--pr-surface);
    }
    .pr-columns > summary,
    .pr-issues > summary {
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: .5rem;
        min-height: 40px;
        padding: .48rem .78rem;
        color: var(--pr-text);
        font-size: .8rem;
        font-weight: 760;
        cursor: pointer;
        list-style: none;
    }
    .pr-columns > summary::-webkit-details-marker,
    .pr-issues > summary::-webkit-details-marker { display: none; }
    .pr-columns > summary:hover,
    .pr-issues > summary:hover { background: var(--pr-soft); }
    .pr-columns-body {
        display: grid;
        gap: .75rem;
        padding: .85rem .9rem;
        border-top: 1px solid var(--pr-border);
    }
    .pr-column-grid {
        display: grid;
        grid-template-columns: repeat(auto-fit, minmax(min(100%, 200px), 1fr));
        gap: .45rem .65rem;
    }
    .pr-column-grid label {
        display: flex;
        align-items: center;
        gap: .42rem;
        padding: .42rem .58rem;
        border: 1px solid var(--pr-border);
        border-radius: 10px;
        background: var(--pr-soft);
        color: var(--pr-text);
        font-size: .78rem;
        font-weight: 600;
        cursor: pointer;
    }
    .pr-column-grid input,
    .pr-dist input {
        accent-color: var(--ui-color-primary, #173c2e);
    }
    .pr-scale-wrap {
        display: grid;
        gap: .28rem;
    }
    .pr-scale-wrap label {
        font-size: .75rem;
        font-weight: 740;
        color: var(--pr-secondary);
    }
    .pr-print-status {
        margin: 0;
        font-size: .74rem;
        color: var(--pr-secondary);
        line-height: 1.4;
    }
    .pr-print-status.saved { color: var(--pr-success); font-weight: 700; }
    .pr-print-status.error { color: var(--pr-danger); font-weight: 700; }

    /* Avisos de integridade */
    .pr-ready {
        display: flex;
        align-items: center;
        gap: .45rem;
        margin-bottom: .75rem;
        padding: .68rem .85rem;
        border: 1px solid var(--pr-success-border);
        border-radius: 13px;
        background: var(--pr-success-soft);
        color: var(--pr-success);
        font-size: .8rem;
        font-weight: 720;
    }
    .pr-issue-list {
        display: grid;
        gap: .5rem;
        padding: .75rem .9rem;
        border-top: 1px solid var(--pr-border);
    }
    .pr-issue {
        display: grid;
        gap: .35rem;
        padding: .75rem .85rem;
        border: 1px solid var(--pr-warning-border);
        border-radius: 12px;
        background: var(--pr-warning-soft);
        color: var(--pr-text);
    }
    .pr-issue.critical {
        border-color: var(--pr-danger-border);
        background: var(--pr-danger-soft);
    }
    .pr-issue-title {
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: .5rem;
        font-size: .82rem;
        font-weight: 780;
    }
    .pr-issue p {
        margin: 0;
        font-size: .77rem;
        line-height: 1.42;
        color: var(--pr-secondary);
    }

    /* Resumo dentro do sheet */
    .pr-document-summary {
        display: grid;
        grid-template-columns: repeat(3, minmax(0, 1fr));
        gap: .42rem;
        margin-bottom: .58rem;
    }
    .pr-document-summary > div {
        padding: .52rem .68rem;
        border: 1px solid var(--pr-border);
        border-radius: 12px;
        background: var(--pr-soft);
    }
    .pr-document-summary small {
        display: block;
        font-size: .68rem;
        font-weight: 660;
        color: var(--pr-secondary);
    }
    .pr-document-summary strong {
        display: block;
        margin-top: .08rem;
        font-size: 1.08rem;
        font-weight: 840;
        color: var(--pr-text);
        font-variant-numeric: tabular-nums;
    }
    .pr-document-summary > div:last-child {
        background: var(--pr-info-soft);
        border-color: var(--pr-info-border);
    }

    .pr-section-head {
        display: flex;
        flex-wrap: wrap;
        align-items: center;
        justify-content: space-between;
        gap: .35rem .55rem;
        margin: .52rem 0 .45rem;
    }
    .pr-section-head h3 {
        margin: 0;
        font-size: .92rem;
        font-weight: 800;
        color: var(--pr-text);
    }
    .pr-section-head p {
        margin: .1rem 0 0;
        font-size: .75rem;
        color: var(--pr-secondary);
    }

    /* Cards de comprovantes */
    .pr-receipts {
        display: grid;
        gap: .75rem;
    }
    .pr-receipt {
        display: grid;
        gap: .72rem;
        padding: .95rem;
        border: 1px solid var(--pr-border);
        border-radius: 16px;
        background: var(--pr-surface);
        box-shadow: var(--ui-shadow-xs);
    }
    .pr-receipt-top {
        display: flex;
        flex-wrap: wrap;
        align-items: flex-start;
        justify-content: space-between;
        gap: .6rem;
    }
    .pr-receipt-heading {
        display: flex;
        align-items: center;
        gap: .65rem;
        min-width: 0;
    }
    .pr-receipt-emblem {
        display: grid;
        place-items: center;
        width: 40px;
        height: 44px;
        flex: 0 0 40px;
        border-radius: 12px;
        background: var(--pr-primary-soft);
        color: var(--pr-primary);
        font-size: 1.2rem;
    }
    .pr-receipt-heading small {
        display: block;
        font-size: .71rem;
        color: var(--pr-secondary);
    }
    .pr-receipt-heading h4 {
        margin: .08rem 0 0;
        font-size: .98rem;
    }
    .pr-receipt-link {
        padding: 0;
        border: 0;
        background: transparent;
        color: var(--pr-text);
        font: inherit;
        font-weight: 820;
        cursor: pointer;
        text-align: left;
    }
    .pr-receipt-link:hover { color: var(--pr-primary); }
    .pr-receipt-metrics {
        display: grid;
        grid-template-columns: repeat(3, minmax(0, 1fr));
        gap: .45rem;
    }
    .pr-receipt-metrics > div {
        padding: .55rem .68rem;
        border-radius: 11px;
        background: var(--pr-soft);
        border: 1px solid var(--pr-border);
        min-width: 0;
    }
    .pr-receipt-metrics small {
        display: block;
        font-size: .68rem;
        font-weight: 700;
        color: var(--pr-secondary);
    }
    .pr-receipt-metrics strong {
        display: block;
        margin-top: .14rem;
        font-size: .84rem;
        color: var(--pr-text);
        font-variant-numeric: tabular-nums;
    }
    .pr-receipt-metrics .is-amount {
        background: var(--pr-success-soft);
        border-color: var(--pr-success-border);
    }
    .pr-receipt-metrics .is-amount strong {
        color: var(--pr-success);
        font-size: .94rem;
    }
    .pr-receipt-note {
        padding: .55rem .72rem;
        border: 1px solid var(--pr-danger-border);
        border-radius: 11px;
        background: var(--pr-danger-soft);
        color: var(--pr-danger);
        font-size: .76rem;
        line-height: 1.4;
    }
    .pr-reference-heading {
        display: block;
        margin-bottom: .32rem;
        font-size: .68rem;
        font-weight: 780;
        letter-spacing: .04em;
        color: var(--pr-secondary);
        text-transform: uppercase;
    }
    .pr-documents {
        display: grid;
        grid-template-columns: repeat(2, minmax(0, 1fr));
        gap: .55rem;
    }
    .pr-document-stack {
        display: grid;
        gap: .38rem;
        min-width: 0;
    }
    .pr-document-chip {
        display: flex;
        align-items: flex-start;
        gap: .48rem;
        padding: .58rem .68rem;
        border: 1px solid var(--pr-info-border);
        border-left: 3px solid var(--ui-color-info, #386a8b);
        border-radius: 10px;
        background: var(--pr-info-soft);
        color: var(--pr-info);
        font-size: .74rem;
        min-width: 0;
    }
    .pr-document-chip[data-tone="neutral"] {
        background: var(--pr-soft);
        border-color: var(--pr-border);
        border-left-color: var(--pr-border-strong);
        color: var(--pr-secondary);
    }
    .pr-document-chip[data-tone="warning"] {
        background: var(--pr-warning-soft);
        border-color: var(--pr-warning-border);
        border-left-color: var(--ui-color-warning, #926122);
        color: var(--pr-warning);
    }
    .pr-document-chip[data-tone="success"] {
        background: var(--pr-success-soft);
        border-color: var(--pr-success-border);
        border-left-color: var(--ui-color-success, #207346);
        color: var(--pr-success);
    }
    .pr-document-chip > i { font-size: 1rem; flex: 0 0 auto; margin-top: .08rem; }
    .pr-document-chip strong { display: block; font-size: .78rem; color: inherit; overflow-wrap: anywhere; }
    .pr-document-chip small { display: block; font-size: .71rem; opacity: .9; margin-top: .08rem; }
    .pr-receipt-main-actions {
        display: flex;
        flex-wrap: wrap;
        gap: .45rem;
    }
    .pr-receipt-main-actions > .pr-btn {
        flex: 1 1 140px;
        min-height: 40px;
    }
    .pr-receipt-secondary {
        padding-top: .55rem;
        border-top: 1px solid var(--pr-border);
    }
    .pr-receipt-secondary > summary {
        font-size: .76rem;
        font-weight: 700;
        color: var(--pr-secondary);
        cursor: pointer;
        padding: .2rem 0;
        list-style: none;
    }
    .pr-receipt-actions {
        display: flex;
        flex-wrap: wrap;
        gap: .42rem;
        margin-top: .5rem;
    }

    /* Ferramentas e cards de seleção/inspeção */
    .pr-selection-tools {
        display: flex;
        flex-wrap: wrap;
        align-items: center;
        justify-content: space-between;
        gap: .6rem;
        margin-bottom: .65rem;
        padding: .75rem .85rem;
        border: 1px solid var(--pr-border);
        border-radius: 14px;
        background: var(--pr-soft);
    }
    .pr-selection-tools strong {
        font-size: .86rem;
        font-weight: 800;
        color: var(--pr-text);
    }
    .pr-selection-tools .pr-sub {
        font-size: .74rem;
        color: var(--pr-secondary);
        margin-top: .1rem;
    }
    .pr-inspection-filters {
        display: grid;
        grid-template-columns: repeat(2, minmax(0, 1fr));
        gap: .6rem;
    }
    .pr-inspection-filters label,
    .pr-selection-billing-label {
        display: grid;
        gap: .28rem;
        font-size: .74rem;
        font-weight: 720;
        color: var(--pr-secondary);
    }
    .pr-selection-list {
        display: grid;
        gap: .6rem;
    }
    .pr-dist {
        display: grid;
        grid-template-columns: 22px minmax(0, 1fr);
        gap: .6rem;
        padding: .85rem;
        border: 1.5px solid var(--pr-border);
        border-radius: 15px;
        background: var(--pr-surface);
        cursor: pointer;
        transition: border-color .14s ease, background-color .14s ease;
    }
    .pr-dist:has(input:checked) {
        border-color: var(--ui-color-primary, #173c2e);
        background: color-mix(in srgb, var(--pr-primary-soft) 45%, var(--pr-surface));
    }
    .pr-dist.disabled {
        opacity: .72;
        cursor: not-allowed;
    }
    .pr-dist-readonly {
        grid-template-columns: minmax(0, 1fr);
        cursor: default;
    }
    .pr-dist input[type="checkbox"] {
        width: 18px;
        height: 18px;
        margin-top: .18rem;
    }
    .pr-dist-body {
        display: grid;
        gap: .6rem;
        min-width: 0;
    }
    .pr-dist-head {
        display: flex;
        align-items: flex-start;
        justify-content: space-between;
        gap: .5rem;
        min-width: 0;
    }
    .pr-dist h4 {
        margin: 0;
        display: flex;
        align-items: center;
        gap: .42rem;
        font-size: .88rem;
        font-weight: 780;
        color: var(--pr-text);
        overflow-wrap: anywhere;
    }
    .pr-dist-client,
    .pr-dist-meta {
        margin-top: .12rem;
        font-size: .74rem;
        color: var(--pr-secondary);
    }
    .pr-dist-values {
        display: grid;
        grid-template-columns: repeat(4, minmax(0, 1fr));
        gap: .4rem;
    }
    .pr-dist-readonly .pr-dist-values {
        grid-template-columns: repeat(3, minmax(0, 1fr));
    }
    .pr-dist-value {
        padding: .42rem .54rem;
        border: 1px solid var(--pr-border);
        border-radius: 10px;
        background: var(--pr-soft);
        min-width: 0;
    }
    .pr-dist-value span {
        display: block;
        font-size: .66rem;
        font-weight: 700;
        color: var(--pr-secondary);
    }
    .pr-dist-value strong {
        display: block;
        margin-top: .08rem;
        font-size: .78rem;
        font-weight: 800;
        color: var(--pr-text);
        font-variant-numeric: tabular-nums;
        overflow: hidden;
        text-overflow: ellipsis;
        white-space: nowrap;
    }
    .pr-dist-error {
        font-size: .74rem;
        font-weight: 720;
        color: var(--pr-danger);
    }

    .pr-state-loading {
        display: grid;
        place-items: center;
        min-height: 220px;
        color: var(--pr-secondary);
        font-size: .84rem;
        text-align: center;
    }

    /* Toasts */
    .pr-toast-wrap {
        position: fixed;
        z-index: 100100;
        right: 1rem;
        bottom: calc(1rem + var(--app-bottom-nav-height, 0px));
        display: grid;
        width: min(360px, calc(100% - 2rem));
        gap: .45rem;
    }
    .pr-toast {
        padding: .7rem .88rem;
        border: 1px solid var(--pr-success-border);
        border-radius: 13px;
        background: var(--pr-surface);
        color: var(--pr-text);
        box-shadow: var(--ui-shadow-md);
        font-size: .8rem;
        font-weight: 660;
        line-height: 1.4;
    }
    .pr-toast.error {
        border-color: var(--pr-danger-border);
        background: var(--pr-danger-soft);
        color: var(--pr-danger);
    }

    @media (max-width: 640px) {
        .pr-summary {
            grid-template-columns: repeat(2, minmax(0, 1fr));
        }
        .pr-stat:last-child {
            grid-column: 1 / -1;
        }
        .pr-values {
            grid-template-columns: repeat(2, minmax(0, 1fr));
        }
        .pr-document-summary {
            gap: .36rem;
        }
        .pr-document-summary > div {
            padding: .48rem .52rem;
        }
        .pr-documents,
        .pr-inspection-filters {
            grid-template-columns: 1fr;
        }
        .pr-receipt-metrics {
            grid-template-columns: 1fr 1fr;
        }
        .pr-receipt-metrics .is-amount {
            grid-column: 1 / -1;
            display: flex;
            align-items: center;
            justify-content: space-between;
        }
        .pr-dist-values {
            grid-template-columns: repeat(2, minmax(0, 1fr));
        }
        .pr-toast-wrap {
            right: .75rem;
            left: .75rem;
            width: auto;
        }
    }
</style>
@endpush

@section('content')
<x-campo-product-images />
@include('delivery._campo-style')

<main
    class="cx-page pr-page delivery-campo"
    id="producerReceipts"
    data-tenant="{{ $tenantSlug }}"
    data-project="{{ $project->id }}"
    data-project-title="{{ $project->title ?: 'Projeto' }}"
    data-document-path="Comprovantes/{{ now()->format('Y/m') }}/{{ \Illuminate\Support\Str::slug($project->title ?: 'projeto-'.$project->id) }}"
    data-list-url="{{ route('delivery.projects.producers-data', ['tenant' => $tenantSlug, 'project' => $project->id]) }}"
    data-preferences-url="{{ route('delivery.projects.receipt-print-preferences.update', ['tenant' => $tenantSlug, 'project' => $project->id]) }}"
>
    <x-campo.hero
        :back-url="route('delivery.projects.deliveries', ['tenant' => $tenantSlug, 'project' => $project->id])"
        back-label="Entregas"
        :eyebrow="'Comprovantes de '.$memberTermPluralLower.($projectPeriod ? ' · '.$projectPeriod : '')"
        eyebrow-icon="receipt"
        :title="$project->title"
        :subtitle="'Acompanhe a cobertura de entregas, emita novos comprovantes e ajuste a aparência do PDF para cada '.$memberTermLower.'.'"
    >
        <x-slot:side>
            <x-campo.pill :tone="$projectStatusTone" dot lg>{{ $projectStatusLabel }}</x-campo.pill>
        </x-slot:side>
        <x-slot:actions>
            <a class="cx-hero-pill" href="{{ route('delivery.projects.deliveries', ['tenant' => $tenantSlug, 'project' => $project->id]) }}">
                <i class="ph-duotone ph-truck" aria-hidden="true"></i>
                <span>Entregas</span>
            </a>
            <a class="cx-hero-pill cx-hero-pill--accent" href="{{ route('delivery.projects.associates.index', ['tenant' => $tenantSlug, 'project' => $project->id]) }}">
                <i class="ph ph-sliders-horizontal" aria-hidden="true"></i>
                <span>Participação e limites</span>
            </a>
        </x-slot:actions>
    </x-campo.hero>

    <section class="pr-summary" id="pr-summary" aria-label="Resumo dos comprovantes"></section>

    <x-campo.card title="Buscar e filtrar" subtitle="Clique nos indicadores acima ou pesquise pelo nome ou matrícula." icon="magnifying-glass" tone="emerald">
        <div class="cx-filter-bar">
            <label class="cx-field cx-field--grow">
                <span>Buscar {{ $memberTermLower }}</span>
                <input
                    class="cx-input"
                    id="pr-search"
                    type="search"
                    placeholder="Nome ou matrícula..."
                    autocomplete="off"
                >
            </label>

            <label class="cx-field cx-field--grow">
                <span>Situação</span>
                <select class="cx-input" id="pr-filter" data-campo-select data-campo-label="Situação">
                    <option value="all">Todos os {{ $memberTermPluralLower }}</option>
                    <option value="pending">Com distribuições pendentes</option>
                    <option value="complement">Precisam de complemento</option>
                    <option value="obsolete">Com comprovante obsoleto</option>
                    <option value="billed">Comprovantes bloqueados</option>
                    <option value="paid">Pagos ou parcialmente pagos</option>
                </select>
            </label>

            <button
                class="cx-btn"
                type="button"
                id="pr-clear-filters"
                title="Limpar filtros"
            >
                <i class="ph ph-funnel-x" aria-hidden="true"></i>
                <span>Limpar</span>
            </button>
        </div>
    </x-campo.card>

    <section class="pr-cards-grid" id="pr-grid" aria-live="polite">
        <div class="pr-loading">
            <div>
                <div class="pr-loading-ring"></div>
                Carregando {{ $memberTermPluralLower }}...
            </div>
        </div>
    </section>

    <footer class="pr-pager-bar">
        <span class="pr-page-info" id="pr-page-info">-</span>

        <div class="pr-pager">
            <button class="cx-btn cx-btn--sm" id="pr-prev" type="button">
                <i class="ph ph-caret-left" aria-hidden="true"></i>
                <span>Anterior</span>
            </button>

            <button class="cx-btn cx-btn--sm" id="pr-next" type="button">
                <span>Próxima</span>
                <i class="ph ph-caret-right" aria-hidden="true"></i>
            </button>
        </div>
    </footer>
</main>

{{-- SHEET PRINCIPAL NO PADRÃO CAMPO V2 (100% opaco, animação translate3d) --}}
<div
    class="campo-overlay is-sheet pr-overlay"
    id="pr-modal"
    role="dialog"
    aria-modal="true"
    aria-labelledby="pr-modal-title"
    aria-hidden="true"
    data-campo-modal
    data-back-history
    hidden
>
    <section class="campo-modal-card campo-sheet is-lg pr-sheet">
        <div class="campo-modal-grip" aria-hidden="true"></div>

        <header class="campo-modal-head">
            <div class="campo-modal-head-main">
                <span class="campo-modal-icon" aria-hidden="true">
                    <i class="ph-duotone ph-files"></i>
                </span>
                <div class="campo-modal-heading">
                    <h2 id="pr-modal-title" class="campo-modal-title">Comprovantes</h2>
                    <p id="pr-modal-person" class="campo-modal-subtitle">{{ $memberTerm }}</p>
                </div>
            </div>

            <button
                class="campo-modal-close"
                id="pr-modal-close"
                type="button"
                aria-label="Fechar comprovantes"
            >
                <i class="ph ph-x" aria-hidden="true"></i>
            </button>
        </header>

        <div class="campo-modal-body">
            {{-- Barra segmentada de navegação rápida em 1 toque --}}
            <nav class="pr-sheet-tabs" id="pr-sheet-tabs" role="tablist" aria-label="Seções do comprovante">
                <button type="button" class="pr-sheet-tab is-active" role="tab" aria-selected="true" data-sheet-tab="overview">
                    <i class="ph-duotone ph-receipt" aria-hidden="true"></i>
                    <span>Comprovantes</span>
                </button>
                <button type="button" class="pr-sheet-tab" role="tab" aria-selected="false" data-sheet-tab="selection">
                    <i class="ph-duotone ph-plus-circle" aria-hidden="true"></i>
                    <span>Criar</span>
                </button>
                <button type="button" class="pr-sheet-tab" role="tab" aria-selected="false" data-sheet-tab="inspection">
                    <i class="ph-duotone ph-truck" aria-hidden="true"></i>
                    <span>Entregas</span>
                </button>
            </nav>

            <details class="pr-columns" id="pr-print-settings">
                <summary>
                    <span style="display:inline-flex;align-items:center;gap:.42rem">
                        <i class="ph-duotone ph-sliders-horizontal" style="color:var(--pr-primary);font-size:1.05rem" aria-hidden="true"></i>
                        Aparência do PDF
                    </span>
                    <i class="ph ph-caret-down" style="color:var(--pr-secondary)" aria-hidden="true"></i>
                </summary>

                <div class="pr-columns-body">
                    <div class="pr-scale-wrap">
                        <label for="pr-receipt-table-mode">Tabelas do comprovante</label>
                        <select id="pr-receipt-table-mode" class="pr-control" aria-describedby="pr-receipt-table-help" data-receipt-presentation>
                            <option value="">Seguir o padrão de cada modelo</option>
                            @foreach(\App\Services\AssociateReceiptPresentation::TABLE_MODES as $value => $label)
                                <option value="{{ $value }}">{{ $label }}</option>
                            @endforeach
                        </select>
                        <p class="pr-print-status" id="pr-receipt-table-help">O resumo agrupa as distribuições vinculadas ao comprovante por produto e unidade. Exibir ambas as tabelas mantém os mesmos totais do documento.</p>
                    </div>

                    <div class="pr-column-grid">
                        <div id="pr-fee-columns" style="display:contents"></div>

                        <label>
                            <input class="pr-column" type="checkbox" value="delivery_date" checked>
                            <span>Data da entrega</span>
                        </label>
                        <label>
                            <input class="pr-column" type="checkbox" value="unit_price" checked>
                            <span>Valor unitário</span>
                        </label>
                        <label>
                            <input class="pr-column" type="checkbox" value="gross" checked>
                            <span>Valor bruto</span>
                        </label>
                        <label>
                            <input class="pr-column" type="checkbox" value="admin_fee">
                            <span>Taxa administrativa</span>
                        </label>
                        <label>
                            <input class="pr-column" type="checkbox" value="net">
                            <span>Valor líquido</span>
                        </label>
                    </div>

                    <div class="cx-grid-2">
                        <div class="pr-scale-wrap">
                            <label for="pr-delivery-date-mode">Preenchimento da data de entrega</label>
                            <select id="pr-delivery-date-mode" class="pr-control" data-receipt-presentation>
                                <option value="original">Data original de cada entrega</option>
                                <option value="blank">Deixar em branco</option>
                                <option value="custom">Usar uma data personalizada</option>
                            </select>
                        </div>

                        <div class="pr-scale-wrap" id="pr-delivery-date-field" hidden>
                            <label for="pr-delivery-date">Data personalizada no PDF</label>
                            <input type="date" id="pr-delivery-date" class="pr-control" data-receipt-presentation>
                        </div>

                        <div class="pr-scale-wrap">
                            <label for="pr-issued-date">Data de emissão no PDF</label>
                            <input type="date" id="pr-issued-date" class="pr-control" aria-describedby="pr-issued-date-help" data-receipt-presentation>
                            <p class="pr-print-status" id="pr-issued-date-help">Em branco usa a data registrada na emissão.</p>
                        </div>

                        <div class="pr-scale-wrap">
                            <label for="pr-table-scale">Escala da tabela</label>
                            <select id="pr-table-scale" class="pr-control">
                                <option value="100">100% · Normal</option>
                                <option value="90">90% · Compacta</option>
                                <option value="80">80% · Reduzida</option>
                                <option value="70">70% · Muito reduzida</option>
                            </select>
                        </div>
                    </div>

                    <div class="pr-column-grid">
                        <label><input type="checkbox" id="pr-hide-issued-date" data-receipt-presentation> <span>Ocultar data de emissão</span></label>
                        <label><input type="checkbox" id="pr-hide-generation-timestamp" data-receipt-presentation> <span>Ocultar data e hora de geração</span></label>
                        <label><input type="checkbox" id="pr-hide-verification-qr" data-receipt-presentation> <span>Ocultar validação (QR Code e código)</span></label>
                    </div>

                    <p class="pr-print-status" id="pr-print-status">
                        Configuração compartilhada por todos os comprovantes deste projeto.
                    </p>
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
                        <p>Visualize o PDF, confira os itens ou atualize a aparência sem alterar a validação.</p>
                    </div>
                </div>

                <div class="pr-receipts" id="pr-receipts"></div>
            </div>

            <div id="pr-inspection" hidden>
                <div class="pr-selection-tools">
                    <div>
                        <strong id="pr-inspection-title">Distribuições</strong>
                        <div class="pr-sub" id="pr-inspection-help">Consulte os vínculos sem alterar os documentos.</div>
                    </div>
                    <button class="pr-btn primary" id="pr-inspection-create" type="button" hidden>
                        <i class="ph ph-plus" aria-hidden="true"></i>
                        <span>Criar com disponíveis</span>
                    </button>
                </div>
                <div class="pr-selection-tools pr-inspection-filters">
                    <label>
                        <span>Folha de faturamento</span>
                        <select class="pr-control" id="pr-inspection-billing"></select>
                    </label>
                    <label>
                        <span>Comprovante do membro</span>
                        <select class="pr-control" id="pr-inspection-coverage">
                            <option value="all">Todos</option>
                            <option value="without">Sem comprovante</option>
                            <option value="with">Com comprovante</option>
                        </select>
                    </label>
                </div>
                <div class="pr-selection-list" id="pr-inspection-list"></div>
            </div>

            <div id="pr-selection" hidden>
                <div id="pr-selection-issues"></div>

                <div class="pr-selection-tools">
                    <div>
                        <strong id="pr-selection-title">Novo comprovante</strong>
                        <div class="pr-sub" id="pr-selection-help">Escolha as distribuições que deseja incluir.</div>
                    </div>
                    <button class="pr-btn" id="pr-toggle-all" type="button">
                        <i class="ph ph-list-checks" aria-hidden="true"></i>
                        <span>Marcar disponíveis</span>
                    </button>
                </div>

                <div class="pr-selection-tools" style="display:block">
                    <label class="pr-selection-billing-label">
                        <span>Folha de faturamento</span>
                        <select class="pr-control" id="pr-selection-billing"></select>
                    </label>
                </div>

                <div class="pr-selection-list" id="pr-distributions"></div>
            </div>
        </div>

        <footer class="campo-modal-foot">
            <div class="pr-sheet-summary">
                <span id="pr-footer-label">Distribuições selecionadas</span>
                <strong id="pr-footer-value">0 itens · R$ 0,00</strong>
            </div>

            <div class="pr-modal-actions">
                <button class="campo-modal-btn" id="pr-modal-back" type="button">Fechar</button>
                <button class="campo-modal-btn is-primary" id="pr-modal-primary" type="button" hidden></button>
            </div>
        </footer>
    </section>
</div>

<x-campo-modal
    id="pr-confirm"
    title="Confirmar ação"
    subtitle="Revise antes de continuar."
    icon="ph-warning-circle"
    variant="modal"
    size="sm"
    data-back-history
    style="z-index: 9600;"
>
    <p id="pr-confirm-message" style="margin:0;font-size:.88rem;line-height:1.5;color:var(--ui-color-text-secondary,#5a6a60)"></p>
    <x-slot:footer>
        <button class="campo-modal-btn" id="pr-confirm-cancel" type="button">Cancelar</button>
        <button class="campo-modal-btn is-danger" id="pr-confirm-ok" type="button">Confirmar</button>
    </x-slot:footer>
</x-campo-modal>

<div class="pr-toast-wrap" id="pr-toasts"></div>

@push('scripts')
<script>
(() => {
    const root = document.getElementById('producerReceipts');
    if (!root) return;

    const overlay = document.getElementById('pr-modal');
    const confirmModal = document.getElementById('pr-confirm');
    if (overlay) document.body.append(overlay);
    if (confirmModal) document.body.append(confirmModal);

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
        activeView: 'loading',
    };

    const $ = id => document.getElementById(id);
    const esc = value => String(value ?? '').replace(/[&<>"']/g, char => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#039;'}[char]));
    const money = value => Number(value || 0).toLocaleString('pt-BR', { style:'currency', currency:'BRL' });
    const qty = value => Number(value || 0).toLocaleString('pt-BR', { maximumFractionDigits:3 });
    const initials = name => String(name || '?').trim().split(/\s+/).slice(0,2).map(part => part[0] || '').join('').toUpperCase();

    const HISTORY_KEY = 'sgcProducerReceiptsLayer';

    function currentLayer() {
        return history.state?.[HISTORY_KEY] || null;
    }

    function pushLayer(layer) {
        if (currentLayer() === layer) return;
        history.pushState({ ...(history.state || {}), [HISTORY_KEY]: layer }, '', window.location.href);
    }

    function stripLayerFromCurrentEntry(url = window.location.href) {
        if (!history.state?.[HISTORY_KEY]) return;
        const nextState = { ...(history.state || {}) };
        delete nextState[HISTORY_KEY];
        history.replaceState(nextState, '', url);
    }

    function showOverlay(el) {
        if (!el) return;
        if (window.SgcOverlayManager?.open) {
            window.SgcOverlayManager.open(el);
        } else {
            el.hidden = false;
            el.classList.add('is-open');
            el.setAttribute('aria-hidden', 'false');
        }
    }

    function hideOverlay(el) {
        if (!el) return;
        if (window.SgcOverlayManager?.close) {
            window.SgcOverlayManager.close(el);
        } else {
            el.classList.remove('is-open');
            el.setAttribute('aria-hidden', 'true');
            el.hidden = true;
        }
    }

    function isOverlayOpen(el) {
        return Boolean(el && !el.hidden && el.classList.contains('is-open'));
    }

    function closeConfirmDirect(value = false) {
        const resolver = state.confirmResolver;
        state.confirmResolver = null;
        state.confirmDecision = null;
        $('pr-confirm-ok').onclick = null;
        $('pr-confirm-cancel').onclick = null;

        if (confirmModal && isOverlayOpen(confirmModal)) {
            hideOverlay(confirmModal);
        }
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
            ['all', memberTermPlural, summary.producers || 0, 'users-three'],
            ['pending', 'Pendentes', summary.pending_distributions || 0, 'clock-countdown'],
            ['complement', 'Complemento', summary.needs_complement || 0, 'puzzle-piece'],
            ['obsolete', 'Obsoletos', summary.obsolete_receipts || 0, 'warning-circle'],
            ['paid', 'Pagos / parciais', summary.paid_receipts || 0, 'wallet'],
        ];
        $('pr-summary').innerHTML = items.map(([filter, label, value, icon]) => `
            <button class="pr-stat ${state.filter === filter ? 'active' : ''}" type="button" data-summary-filter="${filter}">
                <span class="pr-stat-icon" aria-hidden="true"><i class="ph-duotone ph-${icon}"></i></span>
                <span class="pr-stat-copy"><strong>${value}</strong><small>${label}</small></span>
            </button>`).join('');
    }

    function producerCard(row) {
        const covered = Math.max(0, Number(row.deliveries || 0) - Number(row.pending_distributions || 0));
        const percent = row.deliveries > 0 ? Math.min(100, Math.round(covered / row.deliveries * 100)) : 0;
        const receipt = row.latest_receipt;
        const receipts = Array.isArray(row.receipts) ? row.receipts : [];
        const hasReceipts = receipts.length > 0 || Number(row.receipt_count || 0) > 0;
        const pendingCount = Number(row.pending_distributions || 0);
        const isObsolete = ['obsolete', 'cancelled'].includes(receipt?.status);
        const status = receipt
            ? badge(receipt.status, receipt.status_label, receipt.is_locked)
            : '<span class="pr-badge">Sem comprovante</span>';

        const cardTone = isObsolete
            ? 'is-danger'
            : pendingCount > 0
                ? 'is-warning'
                : receipt?.status === 'paid'
                    ? 'is-success'
                    : receipt?.status === 'partially_paid'
                        ? 'is-info'
                        : receipt ? 'is-emerald' : '';

        const primaryLabel = isObsolete
            ? 'Revisar'
            : pendingCount > 0
                ? `+ Incluir ${pendingCount}`
                : hasReceipts ? '+ Novo' : '+ Criar comprovante';
        const primaryTab = isObsolete ? 'overview' : 'selection';
        const profileUrl = `/${encodeURIComponent(tenant)}/delivery/projects/${project}/associates/${row.associate_id}`;
        const safeName = esc(row.name);

        const receiptsTableHtml = receipts.length ? `
            <details class="pr-card-receipts">
                <summary>
                    <span style="display:inline-flex;align-items:center;gap:.35rem;flex:0 0 auto">
                        <i class="ph-duotone ph-receipt" style="color:var(--pr-primary);font-size:.96rem" aria-hidden="true"></i>
                        Comprovantes (${receipts.length})
                    </span>
                    <span class="pr-card-receipts-meta">Último: ${esc(receipts[0].number)} · ${esc(receipts[0].issued_at)}</span>
                    <i class="ph ph-caret-down pr-caret" aria-hidden="true"></i>
                </summary>
                <div class="pr-mini-table-wrap">
                    <table class="pr-mini-table">
                        <thead>
                            <tr>
                                <th>Nº / Emissão</th>
                                <th class="pr-mini-num">Valor</th>
                                <th>Status</th>
                                <th class="pr-mini-num">Ações</th>
                            </tr>
                        </thead>
                        <tbody>
                            ${receipts.map(r => `
                                <tr>
                                    <td>
                                        <strong style="display:block;font-weight:780">${esc(r.number)}</strong>
                                        <small style="color:var(--pr-secondary);font-size:.66rem">${esc(r.issued_at)} · ${Number(r.distribution_count || 0)} itens</small>
                                    </td>
                                    <td class="pr-mini-num pr-mini-num-strong">${money(r.total_net_value)}</td>
                                    <td>${badge(r.status, r.status_label, r.is_locked)}</td>
                                    <td class="pr-mini-num">
                                        <div class="pr-mini-actions">
                                            ${r.reprint_url ? `<button type="button" class="pr-mini-btn is-primary" data-quick-reprint="${esc(r.reprint_url)}" data-quick-title="Comprovante ${esc(r.number)}" title="Abrir PDF"><i class="ph ph-file-pdf" aria-hidden="true"></i> PDF</button>` : ''}
                                            <button type="button" class="pr-mini-btn" data-open-receipt-inspect="${r.id}" data-associate-id="${row.associate_id}" data-associate-name="${safeName}" title="Ver itens"><i class="ph ph-list-magnifying-glass" aria-hidden="true"></i> Itens</button>
                                        </div>
                                    </td>
                                </tr>
                            `).join('')}
                        </tbody>
                    </table>
                </div>
            </details>` : '';

        return `<article class="pr-card ${cardTone}">
            <div class="pr-card-head">
                <div class="pr-person">
                    <div class="pr-avatar">${esc(initials(row.name))}</div>
                    <div class="pr-person-copy">
                        <h2>${safeName}</h2>
                        <div class="pr-sub">${row.registration && row.registration !== '-' ? `Mat. ${esc(row.registration)} · ` : ''}${row.receipt_count} comprovante(s)</div>
                    </div>
                </div>
                <div style="display:flex;align-items:center;gap:.35rem;flex:0 0 auto">
                    ${status}
                    <a class="pr-profile-btn" href="${profileUrl}" aria-label="Ver cadastro de ${safeName}" title="Ver cadastro">
                        <i class="ph-duotone ph-user" aria-hidden="true"></i>
                    </a>
                </div>
            </div>
            <div class="pr-progress-wrap">
                <div class="pr-progress-meta">
                    <span>Cobertura em comprovantes</span>
                    <strong>${covered} de ${row.deliveries} (${percent}%)</strong>
                </div>
                <div class="pr-meter" role="progressbar" aria-label="Distribuições em comprovantes" aria-valuemin="0" aria-valuemax="100" aria-valuenow="${percent}">
                    <span style="width:${percent}%"></span>
                </div>
            </div>
            <div class="pr-values">
                <div class="pr-value is-net"><span>Valor líquido</span><strong>${money(row.net_value)}</strong></div>
                <div class="pr-value is-pending"><span>A incluir</span><strong>${pendingCount} pendente(s)</strong></div>
            </div>
            ${receiptsTableHtml}
            <div class="pr-card-actions ${hasReceipts ? '' : 'is-single'}">
                ${hasReceipts ? `<button class="cx-btn" type="button" data-open-receipts="${row.associate_id}" data-associate-name="${safeName}" data-open-tab="overview">
                    <i class="ph-duotone ph-receipt" aria-hidden="true"></i>
                    <span>Comprovantes (${row.receipt_count})</span>
                </button>` : ''}
                <button class="cx-btn cx-btn--primary" type="button" data-open-receipts="${row.associate_id}" data-associate-name="${safeName}" data-open-tab="${primaryTab}">
                    <i class="ph ${isObsolete ? 'ph-warning-circle' : 'ph-plus-circle'}" aria-hidden="true"></i>
                    <span>${esc(primaryLabel)}</span>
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
                : `<div class="pr-empty"><i class="ph-duotone ph-users-three" style="font-size:1.8rem;color:var(--pr-primary)" aria-hidden="true"></i><strong>Nenhum ${esc(memberTermLower)} encontrado</strong><span>Ajuste os filtros ou a busca para visualizar outros registros.</span></div>`;
            state.page = data.pagination?.current_page || 1;
            state.lastPage = data.pagination?.last_page || 1;
            $('pr-page-info').textContent = `${data.pagination?.total || 0} ${memberTermPluralLower} · página ${state.page} de ${state.lastPage}`;
            $('pr-prev').disabled = state.page <= 1;
            $('pr-next').disabled = state.page >= state.lastPage;
        } catch (error) {
            $('pr-grid').innerHTML = `<div class="pr-empty">${esc(error.message)}</div>`;
        }
    }

    function syncSheetTabs(view) {
        document.querySelectorAll('#pr-sheet-tabs [data-sheet-tab]').forEach(tab => {
            const active = tab.dataset.sheetTab === view;
            tab.classList.toggle('is-active', active);
            tab.setAttribute('aria-selected', active ? 'true' : 'false');
        });
    }

    function setModalView(view) {
        state.activeView = view;
        $('pr-modal-loading').hidden = view !== 'loading';
        $('pr-overview').hidden = view !== 'overview';
        $('pr-selection').hidden = view !== 'selection';
        $('pr-inspection').hidden = view !== 'inspection';
        $('pr-modal-primary').hidden = view !== 'selection' && view !== 'overview';
        $('pr-footer-label').textContent = view === 'selection' ? 'Distribuições selecionadas' : `Situação do ${memberTermLower}`;
        if (view !== 'selection') {
            $('pr-footer-value').textContent = state.check?.uncovered_count
                ? `${state.check.uncovered_count} pendente(s)`
                : 'Sem distribuições pendentes';
        }
        $('pr-modal-back').textContent = (view === 'inspection' || (view === 'selection' && state.check?.has_receipts)) ? 'Voltar' : 'Fechar';
        if (view !== 'loading') syncSheetTabs(view);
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
            target.innerHTML = `<div class="pr-ready"><i class="ph-duotone ph-check-circle" style="font-size:1.1rem" aria-hidden="true"></i> Nenhuma pendência deste ${esc(memberTermLower)} bloqueia o comprovante.</div>`;
            return;
        }
        const critical = issues.filter(issue => issue.severity === 'critical').length;
        const warning = issues.filter(issue => issue.severity === 'warning').length;
        target.innerHTML = `<details class="pr-issues" ${critical ? 'open' : ''}>
            <summary>
                <span style="display:inline-flex;align-items:center;gap:.42rem">
                    <i class="ph-duotone ${critical ? 'ph-warning-circle' : 'ph-warning'}" style="color:${critical ? 'var(--pr-danger)' : 'var(--pr-warning)'};font-size:1.05rem" aria-hidden="true"></i>
                    ${critical ? `${critical} correção(ões) necessária(s)` : `${warning} aviso(s) operacional(is)`}
                </span>
                <i class="ph ph-caret-down" style="color:var(--pr-secondary)" aria-hidden="true"></i>
            </summary>
            <div class="pr-issue-list">${issues.map(issue => `<article class="pr-issue ${esc(issue.severity)}">
                <div class="pr-issue-title"><span>${esc(issue.title)}</span>${badge(issue.severity === 'critical' ? 'obsolete' : 'pending_payment', issue.severity === 'critical' ? 'Crítico' : 'Atenção')}</div>
                <p>${esc(issue.message)}</p>
                <p><strong>Como resolver:</strong> ${esc(issue.action || '')}</p>
                <div>${issueAction(issue)}</div>
            </article>`).join('')}</div>
        </details>`;
    }

    function renderReceipts() {
        renderIssues('pr-issues-slot');
        const receipts = state.check?.receipts || [];
        $('pr-document-summary').innerHTML = `
            <div><small>Comprovantes</small><strong>${receipts.length}</strong></div>
            <div><small>Cobertas</small><strong>${receipts.filter(r => r.status !== 'cancelled').reduce((total, r) => total + Number(r.distribution_count || 0), 0)}</strong></div>
            <div><small>A incluir</small><strong>${Number(state.check?.uncovered_count || 0)}</strong></div>`;
        $('pr-receipts').innerHTML = receipts.length ? receipts.map(receipt => `
            <article class="pr-receipt">
                <div class="pr-receipt-top">
                    <div class="pr-receipt-heading">
                        <span class="pr-receipt-emblem" aria-hidden="true"><i class="ph-duotone ph-receipt"></i></span>
                        <div>
                            <small>Comprovante do ${esc(memberTermLower)}</small>
                            <h4><button class="pr-receipt-link" type="button" data-inspect-distributions="${receipt.id}">${esc(receipt.number)}</button></h4>
                        </div>
                    </div>
                    ${badge(receipt.status, receipt.status_label, !receipt.can_update)}
                </div>
                <div class="pr-receipt-metrics">
                    <div><small>Emissão</small><strong>${esc(receipt.issued_at)}</strong></div>
                    <div><small>Distribuições</small><strong>${Number(receipt.distribution_count || 0)} itens</strong></div>
                    <div class="is-amount"><small>Valor líquido</small><strong>${money(receipt.total_net_value)}</strong></div>
                </div>
                ${['obsolete','cancelled'].includes(receipt.status) ? `<div class="pr-receipt-note">${esc(receipt.obsolete_reason || (receipt.status === 'cancelled' ? 'Comprovante cancelado; snapshot mantido para histórico.' : 'Este comprovante precisa ser regenerado.'))}${receipt.obsolete_at ? ` · ${esc(receipt.obsolete_at)}` : ''}</div>` : ''}
                <div>
                    <span class="pr-reference-heading">Faturamento do cliente</span>
                    <div class="pr-document-stack">${billingReferencesHtml({billing_references:receipt.billing_receipts || []})}</div>
                </div>
                <div class="pr-receipt-main-actions">
                    <button class="pr-btn primary" type="button" data-inspect-distributions="${receipt.id}">
                        <i class="ph ph-list-magnifying-glass" aria-hidden="true"></i> Ver distribuições
                    </button>
                    ${!['obsolete','cancelled'].includes(receipt.status) ? `<button class="pr-btn" type="button" data-reprint-url="${esc(receipt.reprint_url)}?preview=1"><i class="ph ph-printer" aria-hidden="true"></i> Abrir PDF</button>` : ''}
                </div>
                ${(receipt.can_update || receipt.can_regenerate || !['obsolete','cancelled'].includes(receipt.status)) ? `<details class="pr-receipt-secondary"><summary>Editar ou atualizar documento</summary><div class="pr-receipt-actions">
                    ${receipt.can_update ? `<button class="pr-btn" type="button" data-edit-receipt="${receipt.id}"><i class="ph ph-list-checks" aria-hidden="true"></i> ${receipt.status === 'obsolete' ? 'Editar e regenerar' : 'Alterar distribuições'}</button>` : ''}
                    ${receipt.can_regenerate && receipt.distribution_count > 0 ? `<button class="pr-btn danger" type="button" data-regenerate="${receipt.id}"><i class="ph ph-arrows-clockwise" aria-hidden="true"></i> Regenerar agora</button>` : ''}
                    ${!['obsolete','cancelled'].includes(receipt.status) ? `<button class="pr-btn" type="button" data-refresh-document="${esc(receipt.refresh_url)}" title="Atualiza a aparência e preserva o código de validação"><i class="ph ph-arrow-clockwise" aria-hidden="true"></i> Atualizar PDF</button>` : ''}
                </div></details>` : ''}
            </article>`).join('') : `<div class="pr-empty">Nenhum comprovante gerado para este ${esc(memberTermLower)}.</div>`;
        $('pr-modal-primary').hidden = false;
        $('pr-modal-primary').innerHTML = '<i class="ph ph-plus" aria-hidden="true"></i> Novo comprovante';
        $('pr-modal-primary').dataset.action = 'new';
        $('pr-modal-primary').disabled = false;
        $('pr-modal-primary').title = '';
        setModalView('overview');
    }

    async function openModal(associateId, name, initialView = null, inspectReceiptId = null) {
        state.associateId = Number(associateId);
        state.associateName = name;
        state.receiptId = null;
        state.check = null;
        $('pr-modal-person').textContent = name;

        const wasClosed = !isOverlayOpen(overlay);
        showOverlay(overlay);
        if (wasClosed) {
            pushLayer('sheet');
        }

        setModalView('loading');
        try {
            state.check = await json(`/${tenant}/delivery/projects/${project}/associates/${state.associateId}/receipt-check`);
            renderFeeColumns();
            if (initialView === 'inspection') {
                await openInspection(inspectReceiptId);
            } else if (initialView === 'selection') {
                await openSelection();
            } else if (initialView === 'overview' || state.check.has_receipts) {
                renderReceipts();
            } else {
                await openSelection();
            }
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
            <div class="pr-dist-body">
                <div class="pr-dist-head">
                    <div style="min-width:0">
                        <h4>${campoProductImage(item,26)} <span>${esc(item.product_name)}</span></h4>
                        <div class="pr-dist-client">${esc(item.customer_name || 'Cliente não informado')}</div>
                    </div>
                    ${item.in_current_receipt ? '<span class="pr-badge blue">Incluída</span>' : '<span class="pr-badge">Disponível</span>'}
                </div>
                <div class="pr-documents">${memberReferenceHtml(item)}<div><span class="pr-reference-heading">Faturamento do cliente</span><div class="pr-document-stack">${billingReferencesHtml(item)}</div></div></div>
                <div class="pr-dist-values">
                    <div class="pr-dist-value"><span>Data</span><strong>${esc(item.delivery_date)}</strong></div>
                    <div class="pr-dist-value"><span>Qtd.</span><strong>${qty(item.quantity)} ${esc(item.unit)}</strong></div>
                    <div class="pr-dist-value"><span>Unitário</span><strong>${money(item.unit_price)}</strong></div>
                    <div class="pr-dist-value"><span>Líquido</span><strong>${money(item.net_value)}</strong></div>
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
        return references.length ? references.map(reference => `<div class="pr-document-chip" data-tone="${reference.source === 'linked' ? 'info' : 'warning'}"><i class="ph-duotone ph-files" aria-hidden="true"></i><div><strong>Folha ${esc(reference.number)}</strong><small>${reference.source === 'snapshot' ? 'Referência histórica · sem vínculo atual' : reference.source === 'draft' ? 'Em rascunho · seleção salva' : esc(reference.status || 'Vinculada')}</small></div></div>`).join('')
            : '<div class="pr-document-chip" data-tone="neutral"><i class="ph-duotone ph-file-dashed" aria-hidden="true"></i><div><strong>Sem folha vinculada</strong><small>Nenhum faturamento identificado</small></div></div>';
    }

    function memberReferenceHtml(row) {
        const included = Boolean(row.associate_receipt_id || row.in_current_receipt);
        return `<div><span class="pr-reference-heading">Comprovante do ${esc(memberTerm)}</span><div class="pr-document-chip" data-tone="${included ? 'success' : 'neutral'}"><i class="ph-duotone ${included ? 'ph-receipt' : 'ph-plus-circle'}" aria-hidden="true"></i><div><strong>${included ? esc(row.associate_receipt_number || 'Neste comprovante') : 'Sem comprovante'}</strong><small>${included ? esc(row.associate_receipt_status || 'Distribuição incluída') : 'Ainda não incluída'}</small></div></div></div>`;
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
            <div class="pr-dist-body">
                <div class="pr-dist-head">
                    <div style="min-width:0">
                        <h4>${campoProductImage(row,26)} <span>${esc(row.product_name)}</span></h4>
                        <div class="pr-dist-meta">${esc(row.customer_name)} · ${esc(row.delivery_date)} · #${row.id}</div>
                    </div>
                    ${row.removed ? '<span class="pr-badge">Removida</span>' : row.paid ? '<span class="pr-badge blue">Paga</span>' : ''}
                </div>
                <div class="pr-documents">${memberReferenceHtml(row)}<div><span class="pr-reference-heading">Faturamento do cliente</span><div class="pr-document-stack">${billingReferencesHtml(row)}</div></div></div>
                <div class="pr-dist-values">
                    <div class="pr-dist-value"><span>Quantidade</span><strong>${qty(row.quantity)} ${esc(row.unit)}</strong></div>
                    <div class="pr-dist-value"><span>Unitário</span><strong>${money(row.unit_price)}</strong></div>
                    <div class="pr-dist-value"><span>Bruto</span><strong>${money(row.gross_value)}</strong></div>
                </div>
                <div>
                    <a class="pr-btn" href="/${tenant}/delivery/projects/${project}/deliveries?open_delivery=${row.parent_delivery_id}">
                        <i class="ph ph-arrow-square-out" aria-hidden="true"></i> Abrir entrega de origem
                    </a>
                </div>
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
            $('pr-inspection-title').textContent = receipt ? `Distribuições · ${receipt.number}` : `Todas as distribuições`;
            $('pr-inspection-help').textContent = receipt?.status === 'cancelled'
                ? 'Comprovante cancelado: itens históricos identificados pelo registro salvo.'
                : 'Consulte comprovantes e folhas, inclusive de itens pagos.';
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
            $('pr-selection-billing').closest('.pr-selection-tools').hidden = !!state.receiptId;
            $('pr-selection-billing').value = billingFilter;
            if (!$('pr-selection-billing').value) $('pr-selection-billing').value = 'all';
            $('pr-modal-primary').innerHTML = state.receiptId
                ? '<i class="ph ph-floppy-disk" aria-hidden="true"></i> Salvar e gerar PDF'
                : '<i class="ph ph-file-arrow-down" aria-hidden="true"></i> Gerar comprovante';
            $('pr-modal-primary').dataset.action = 'save';
            setModalView('selection');
            renderSelectionRows(preselected || state.distributions.filter(row => row.in_current_receipt).map(row => Number(row.id)));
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
        const total = selected.reduce((sum, input) => sum + Number(input.dataset.net || 0), 0);
        $('pr-footer-value').textContent = `${selected.length} item(ns) · ${money(total)}`;
        const critical = Number(state.check?.critical_issues || 0);
        $('pr-modal-primary').disabled = !selected.length || state.busy || critical > 0;
        $('pr-modal-primary').title = critical > 0
            ? 'Corrija as inconsistências críticas antes de gerar o comprovante.'
            : '';
        const available = [...document.querySelectorAll('.pr-dist-check:not(:disabled)')];
        $('pr-toggle-all').innerHTML = available.length && available.every(input => input.checked)
            ? '<i class="ph ph-list-dashes" aria-hidden="true"></i> <span>Desmarcar</span>'
            : '<i class="ph ph-list-checks" aria-hidden="true"></i> <span>Marcar disponíveis</span>';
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
            `<label><input class="pr-column" type="checkbox" value="${esc(value)}"> <span>${esc(label)}</span></label>`
        ).join('');
        applyPrintPreferences();
    }

    async function downloadPdf(data) {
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
        $('pr-modal-primary').innerHTML = '<i class="ph ph-spinner-gap" aria-hidden="true"></i> Processando...';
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
                ? '<i class="ph ph-floppy-disk" aria-hidden="true"></i> Salvar e gerar PDF'
                : '<i class="ph ph-file-arrow-down" aria-hidden="true"></i> Gerar comprovante';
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
        const associateId = state.associateId;
        const associateName = state.associateName;
        const confirmed = await confirmAction('Aplicar as configurações de aparência atuais? O código de validação, os valores e os pagamentos serão preservados.');
        if (!confirmed) return;
        state.busy = true;
        button.disabled = true;
        try {
            await flushPrintPreferencesIfNeeded();
            const data = await json(url, { method:'POST' });
            if (!data.reprint_url) {
                throw new Error('O comprovante foi atualizado, mas o endereço do PDF não foi retornado.');
            }
            const refreshPdfUrl = new URL(data.reprint_url, window.location.origin);
            refreshPdfUrl.searchParams.set('preview', '1');
            refreshPdfUrl.searchParams.set('refresh_document', '1');
            refreshPdfUrl.searchParams.set('_', String(Date.now()));
            window.SgcNavigation?.show('Atualizando documento', 'Aplicando o layout atual do PDF');
            await openReceiptPdf(
                refreshPdfUrl.toString(),
                `Comprovante · ${root.dataset.projectTitle}`,
                'O comprovante foi atualizado, mas não foi possível abrir o PDF atualizado.'
            );
            window.SgcNavigation?.hide();
            toast(data.message || 'Comprovante atualizado.');

            if (associateId && isOverlayOpen(overlay) && state.associateId === associateId) {
                try {
                    const refreshed = await json(`/${tenant}/delivery/projects/${project}/associates/${associateId}/receipt-check`);
                    if (state.associateId === associateId) {
                        state.associateName = associateName || state.associateName;
                        state.check = refreshed;
                        renderFeeColumns();
                        renderReceipts();
                    }
                } catch {}
            }
            loadProducers();
        } catch (error) {
            window.SgcNavigation?.hide();
            toast(error.message, 'error');
        } finally {
            state.busy = false;
            button.disabled = false;
        }
    }

    function confirmAction(message) {
        if (state.confirmResolver) {
            closeConfirmDirect(false);
        }
        return new Promise(resolve => {
            state.confirmResolver = resolve;
            state.confirmDecision = null;
            $('pr-confirm-message').textContent = message;
            showOverlay(confirmModal);

            const finish = value => {
                state.confirmDecision = value;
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

    function resetModalState() {
        state.associateId = null;
        state.check = null;
        state.receiptId = null;
        state.distributions = [];
        state.inspectionRows = [];
        ++state.inspectionRequest;
    }

    function closeModal(options = {}) {
        if (state.busy) return;
        const fromHistory = options.fromHistory === true;
        if (!fromHistory && currentLayer() === 'sheet') {
            history.back();
            return;
        }
        hideOverlay(overlay);
        resetModalState();
    }

    // Sincroniza histórico quando o overlay é fechado via gesto swipe-down ou clique no backdrop
    if (overlay) {
        const syncCloseObserver = new MutationObserver(() => {
            if (!overlay.classList.contains('is-open') && !overlay.classList.contains('is-closing') && state.associateId !== null) {
                resetModalState();
                if (currentLayer() === 'sheet') {
                    stripLayerFromCurrentEntry();
                }
            }
        });
        syncCloseObserver.observe(overlay, { attributes: true, attributeFilter: ['class', 'hidden'] });
    }

    // Garante resolução da Promise se #pr-confirm for fechado via botão X, backdrop ou Escape
    if (confirmModal) {
        const syncConfirmCloseObserver = new MutationObserver(() => {
            if (!confirmModal.classList.contains('is-open') && state.confirmResolver) {
                closeConfirmDirect(false);
            }
        });
        syncConfirmCloseObserver.observe(confirmModal, { attributes: true, attributeFilter: ['class', 'hidden'] });
    }

    // Abas internas do sheet (navegação em 1 toque)
    document.querySelectorAll('#pr-sheet-tabs [data-sheet-tab]').forEach(tab => {
        tab.addEventListener('click', () => {
            if (!state.associateId || state.busy) return;
            const target = tab.dataset.sheetTab;
            if (target === 'overview') {
                renderReceipts();
            } else if (target === 'selection') {
                openSelection();
            } else if (target === 'inspection') {
                openInspection(null);
            }
        });
    });

    root.addEventListener('click', event => {
        const quickPdf = event.target.closest('[data-quick-reprint]');
        if (quickPdf) {
            quickPdf.disabled = true;
            window.SgcNavigation?.show('Abrindo documento', 'Preparando o comprovante');
            openReceiptPdf(quickPdf.dataset.quickReprint, quickPdf.dataset.quickTitle || `Comprovante · ${root.dataset.projectTitle}`)
                .catch(error => { window.SgcNavigation?.hide(); toast(error.message, 'error'); })
                .finally(() => { quickPdf.disabled = false; });
            return;
        }
        const inspectBtn = event.target.closest('[data-open-receipt-inspect]');
        if (inspectBtn) {
            openModal(inspectBtn.dataset.associateId, inspectBtn.dataset.associateName, 'inspection', Number(inspectBtn.dataset.openReceiptInspect));
            return;
        }
        const summary = event.target.closest('[data-summary-filter]');
        if (summary) {
            state.filter = summary.dataset.summaryFilter;
            $('pr-filter').value = state.filter;
            window.SgcCustomControls?.sync?.($('pr-filter'));
            loadProducers(true);
            return;
        }
        const open = event.target.closest('[data-open-receipts]');
        if (open) openModal(open.dataset.openReceipts, open.dataset.associateName, open.dataset.openTab || null);
    });

    $('pr-clear-filters')?.addEventListener('click', () => {
        $('pr-search').value = '';
        $('pr-filter').value = 'all';
        window.SgcCustomControls?.sync?.($('pr-filter'));
        state.filter = 'all';
        loadProducers(true);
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
    $('pr-modal-close').addEventListener('click', () => closeModal());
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

    window.addEventListener('popstate', () => {
        const layer = currentLayer();
        if (confirmModal && isOverlayOpen(confirmModal)) {
            closeConfirmDirect(false);
            if (overlay && isOverlayOpen(overlay) && currentLayer() !== 'sheet') {
                pushLayer('sheet');
            }
            return;
        }
        if (overlay && isOverlayOpen(overlay) && layer !== 'sheet') {
            closeModal({ fromHistory: true });
        }
    });

    if (history.state?.[HISTORY_KEY] && !isOverlayOpen(overlay) && !(confirmModal && isOverlayOpen(confirmModal))) {
        stripLayerFromCurrentEntry();
    }

    if (new URLSearchParams(location.search).get('filter') === 'obsolete') {
        state.filter = 'obsolete';
        $('pr-filter').value = state.filter;
    }
    loadProducers(true);
    const auto = Number(new URLSearchParams(location.search).get('associate') || 0);
    if (auto) {
        stripLayerFromCurrentEntry(location.pathname);
        openModal(auto, new URLSearchParams(location.search).get('name') || memberTerm);
    }
})();
</script>
@endpush
@endsection
