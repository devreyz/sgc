@extends('layouts.campo')

@section('title', $simulatorTitle ?? 'Simular entrega')
@section('page-title', $simulatorTitle ?? 'Simular entrega')
@section('page-subtitle', $simulatorSubtitle ?? $project->title)
@section('user-role', $simulatorRole ?? 'Associado')

@php
    $tenantSlug = request()->route('tenant') instanceof \App\Models\Tenant
        ? request()->route('tenant')->slug
        : request()->route('tenant');

    $bentoNavigation = $simulatorNavigation ?? \App\Support\PortalNavigation::make(
        'associate',
        null,
        $tenantSlug
    );

    $simulatorEndpoint ??= route('associate.projects.data', [
        'tenant' => $tenantSlug,
        'project' => $project->id,
        'section' => 'simulator',
    ]);
    $simulatorBackUrl ??= route('associate.projects.show', [
        'tenant' => $tenantSlug,
        'project' => $project->id,
    ]);
    $simulatorHeading ??= 'Simular entrega';
    $simulatorProjectLabel ??= $project->title;
@endphp

@push('styles')
<style>
    /* Sinorb Campo + Esmeralda — Simulador de Entregas e Compartilhamento de Cotas */
    .delivery-simulator {
        --sim-brand: var(--ui-color-primary, #173c2e);
        --sim-brand-grad: var(--theme-gradient-brand, #173c2e);
        --sim-on-brand: var(--theme-on-emerald, #ffffff);
        --sim-brand-soft: var(--ui-color-primary-soft, #e7f0e7);
        --sim-hero: var(--theme-gradient-hero, #173c2e);
        --sim-hero-ink: var(--theme-hero-text, #f6fbf7);
        --sim-hero-muted: var(--theme-hero-muted, rgba(246, 251, 247, .82));
        --sim-accent: var(--theme-accent, #c7f464);
        --sim-on-accent: var(--theme-on-accent, #102a1f);
        --sim-green: var(--ui-color-success-strong, #177c43);
        --sim-green-soft: var(--ui-color-success-soft, #edf8f1);
        --sim-green-border: var(--ui-color-success-border, #cde8d6);
        --sim-blue: var(--ui-color-info-strong, #1d4ed8);
        --sim-blue-soft: var(--ui-color-info-soft, #eef4ff);
        --sim-blue-border: var(--ui-color-info-border, #d4e2f8);
        --sim-violet: var(--ui-color-violet-strong, #6d28d9);
        --sim-violet-soft: var(--ui-color-violet-soft, #f5effc);
        --sim-violet-border: var(--ui-color-violet-border, #e5d8f5);
        --sim-amber: var(--ui-color-warning-strong, #9a6700);
        --sim-amber-soft: var(--ui-color-warning-soft, #fff7e8);
        --sim-amber-border: var(--ui-color-warning-border, #efdcb8);
        --sim-red: var(--ui-color-danger-strong, #b91c1c);
        --sim-red-soft: var(--ui-color-danger-soft, #fff1f1);
        --sim-red-border: var(--ui-color-danger-border, #f1cccc);
        --sim-text: var(--ui-color-text, #1d2922);
        --sim-secondary: var(--ui-color-text-secondary, #5a6a60);
        --sim-muted: var(--ui-color-text-muted, #6f7f75);
        --sim-border: var(--ui-color-border, #d9e0d7);
        --sim-border-strong: var(--ui-color-border-strong, #bcc8ba);
        --sim-surface: var(--ui-color-surface, #fffefb);
        --sim-soft: var(--ui-color-surface-soft, #f2f4ef);
        --sim-radius-card: var(--ui-radius-card, 1.25rem);
        --sim-radius-hero: var(--ui-radius-hero, 1.5rem);
        --sim-radius-ctrl: var(--ui-radius-control, 12px);
        --sim-shadow: var(--ui-shadow-sm, 0 4px 16px rgb(18 42 27 / .045));
        --sim-motion: cubic-bezier(.22, .72, .24, 1);

        display: grid;
        grid-column: 1 / -1;
        width: min(100%, var(--app-workspace-max, 1760px));
        max-width: 100%;
        min-width: 0;
        gap: clamp(12px, 2vw, 16px);
        margin: 0 auto;
        padding-bottom: calc(96px + env(safe-area-inset-bottom, 0px));
        color: var(--sim-text);
    }

    .delivery-simulator *,
    .delivery-simulator *::before,
    .delivery-simulator *::after,
    .sim-action-bar *,
    .sim-share-sheet * {
        box-sizing: border-box;
    }

    .delivery-simulator .ph,
    .delivery-simulator .ph-duotone,
    .sim-action-bar .ph,
    .sim-share-sheet .ph {
        line-height: 1;
    }

    .delivery-simulator [hidden],
    .sim-share-sheet[hidden],
    .sim-toast[hidden] {
        display: none !important;
    }

    .delivery-simulator :is(button, a, input, select):focus-visible,
    .sim-action-bar button:focus-visible,
    .sim-share-sheet button:focus-visible {
        outline: 2px solid var(--sim-accent);
        outline-offset: 2px;
    }

    /* Hero Esmeralda */
    .delivery-simulator .sim-header,
    .member-page.delivery-simulator .sim-header {
        position: relative;
        isolation: isolate;
        overflow: hidden;
        display: grid;
        grid-template-columns: auto minmax(0, 1fr) auto;
        gap: 12px;
        align-items: center;
        min-height: 76px;
        padding: clamp(14px, 2.4vw, 20px);
        border: 1px solid color-mix(in srgb, var(--sim-accent) 20%, transparent);
        border-radius: var(--sim-radius-hero);
        background: var(--sim-hero);
        color: var(--sim-hero-ink);
        box-shadow: var(--ui-shadow-primary, 0 12px 28px rgba(15, 42, 31, .14));
    }
    .delivery-simulator .sim-header::before {
        content: "";
        position: absolute;
        inset: 0 0 auto;
        height: 3px;
        background: var(--theme-gradient-accent-bar, var(--sim-accent));
        pointer-events: none;
    }
    .delivery-simulator .sim-header::after {
        content: "";
        position: absolute;
        right: -54px;
        top: -66px;
        z-index: -1;
        width: 190px;
        height: 190px;
        border-radius: 999px;
        border: 24px solid color-mix(in srgb, var(--sim-hero-ink) 6%, transparent);
        pointer-events: none;
    }
    .delivery-simulator .sim-back,
    .delivery-simulator .sim-icon-button,
    .member-page.delivery-simulator .sim-back,
    .member-page.delivery-simulator .sim-icon-button {
        display: inline-flex;
        width: 44px;
        height: 44px;
        align-items: center;
        justify-content: center;
        border: 1px solid var(--theme-hero-pill-border, rgba(255, 255, 255, .22));
        border-radius: 13px;
        background: var(--theme-hero-pill-bg, rgba(255, 255, 255, .14));
        color: var(--sim-hero-ink);
        font: inherit;
        text-decoration: none;
        cursor: pointer;
        transition: background .15s ease, transform .15s ease;
    }
    .delivery-simulator .sim-back:hover,
    .delivery-simulator .sim-icon-button:hover {
        background: color-mix(in srgb, var(--sim-hero-ink) 24%, transparent);
    }
    .delivery-simulator .sim-back .ph,
    .delivery-simulator .sim-icon-button .ph {
        font-size: 1.2rem;
    }
    .delivery-simulator .sim-header-copy { min-width: 0; }
    .delivery-simulator .sim-header-copy h1 {
        margin: 0;
        color: var(--sim-hero-ink);
        font-size: clamp(1.12rem, 2.6vw, 1.42rem);
        font-weight: 820;
        letter-spacing: -.025em;
        line-height: 1.2;
        overflow: hidden;
        text-overflow: ellipsis;
        white-space: nowrap;
    }
    .delivery-simulator .sim-header-copy p {
        margin: 3px 0 0;
        color: var(--sim-hero-muted);
        font-size: .84rem;
        font-weight: 560;
        overflow: hidden;
        text-overflow: ellipsis;
        white-space: nowrap;
    }

    /* Progresso de Etapas */
    .delivery-simulator .sim-steps {
        display: grid;
        grid-template-columns: repeat(3, minmax(0, 1fr));
        gap: 10px;
        padding: 12px 14px;
        border: 1px solid var(--sim-border);
        border-radius: 16px;
        background: var(--sim-surface);
        box-shadow: var(--sim-shadow);
    }
    .delivery-simulator .sim-step { display: grid; min-width: 0; gap: 6px; }
    .delivery-simulator .sim-step-bar { height: 6px; overflow: hidden; border-radius: 999px; background: var(--sim-soft); }
    .delivery-simulator .sim-step-bar > span {
        display: block;
        width: 0;
        height: 100%;
        border-radius: inherit;
        background: linear-gradient(90deg, var(--sim-brand), var(--sim-accent));
        transition: width .24s var(--sim-motion);
    }
    .delivery-simulator .sim-step.is-complete .sim-step-bar > span,
    .delivery-simulator .sim-step.is-current .sim-step-bar > span { width: 100%; }
    .delivery-simulator .sim-step-label {
        overflow: hidden;
        color: var(--sim-muted);
        font-size: .78rem;
        font-weight: 700;
        text-overflow: ellipsis;
        white-space: nowrap;
    }
    .delivery-simulator .sim-step.is-current .sim-step-label { color: var(--sim-brand); font-weight: 820; }
    html[data-theme="dark"] .delivery-simulator .sim-step.is-current .sim-step-label,
    [data-theme="dark"] .delivery-simulator .sim-step.is-current .sim-step-label { color: var(--sim-accent); }

    /* Painéis com Animação de Transição */
    .delivery-simulator .sim-panel {
        min-width: 0;
        overflow: hidden;
        border: 1px solid var(--sim-border);
        border-radius: var(--sim-radius-card);
        background: var(--sim-surface);
        box-shadow: var(--sim-shadow);
        animation: sim-step-in 220ms var(--sim-motion) both;
    }
    @keyframes sim-step-in {
        from { opacity: 0; transform: translate3d(0, 8px, 0); }
        to { opacity: 1; transform: translate3d(0, 0, 0); }
    }
    .delivery-simulator .sim-panel-head {
        display: grid;
        grid-template-columns: auto minmax(0, 1fr);
        gap: 12px;
        align-items: center;
        padding: clamp(14px, 2.2vw, 18px);
        border-bottom: 1px solid var(--sim-border);
        background: var(--sim-surface);
    }
    .delivery-simulator .sim-panel-head-icon {
        display: inline-flex;
        width: 44px;
        height: 44px;
        align-items: center;
        justify-content: center;
        border-radius: 13px;
        background: var(--sim-brand-soft);
        color: var(--sim-brand);
    }
    .delivery-simulator .sim-panel-head-icon.blue { background: var(--sim-blue-soft); color: var(--sim-blue); }
    .delivery-simulator .sim-panel-head-icon.green { background: var(--sim-green-soft); color: var(--sim-green); }
    .delivery-simulator .sim-panel-head-icon .ph-duotone { font-size: 1.4rem; }
    .delivery-simulator .sim-panel-head-copy { min-width: 0; }
    .delivery-simulator .sim-eyebrow {
        display: inline-flex;
        align-items: center;
        margin-bottom: 2px;
        color: var(--sim-green);
        font-size: .72rem;
        font-weight: 800;
        letter-spacing: .05em;
        text-transform: uppercase;
    }
    .delivery-simulator .sim-panel-head h2 {
        margin: 0;
        color: var(--sim-text);
        font-size: clamp(1rem, 2vw, 1.18rem);
        font-weight: 820;
        line-height: 1.2;
    }
    .delivery-simulator .sim-panel-head p { margin: 3px 0 0; color: var(--sim-secondary); font-size: .84rem; line-height: 1.38; }
    .delivery-simulator .sim-panel-body { display: grid; gap: 14px; padding: clamp(14px, 2.2vw, 20px); }

    /* Explicação / Saldo */
    .delivery-simulator .sim-explainer {
        display: flex;
        align-items: flex-start;
        gap: 11px;
        padding: 12px 14px;
        border: 1px solid var(--sim-border);
        border-radius: 13px;
        background: var(--sim-soft);
        color: var(--sim-secondary);
        font-size: .84rem;
        line-height: 1.45;
    }
    .delivery-simulator .sim-explainer-icon {
        display: grid;
        place-items: center;
        width: 34px;
        height: 34px;
        flex: 0 0 auto;
        border-radius: 10px;
        background: var(--sim-surface);
        color: var(--sim-brand);
        font-size: 1.1rem;
    }
    .delivery-simulator .sim-explainer strong { display: block; color: var(--sim-text); font-weight: 780; margin-bottom: 2px; }
    .delivery-simulator .sim-quota-overview {
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: 12px;
        flex-wrap: wrap;
        padding: 14px 16px;
        border: 1px solid var(--sim-green-border);
        border-radius: 15px;
        background: var(--sim-green-soft);
    }
    .delivery-simulator .sim-quota-overview-copy strong { display: block; color: var(--sim-text); font-size: .9rem; font-weight: 780; }
    .delivery-simulator .sim-quota-overview-copy span { display: block; margin-top: 2px; color: var(--sim-secondary); font-size: .78rem; }
    .delivery-simulator .sim-quota-overview-value {
        color: var(--sim-green);
        font-size: clamp(1.25rem, 3.6vw, 1.65rem);
        font-weight: 850;
        font-variant-numeric: tabular-nums;
        white-space: nowrap;
    }

    /* Cards de Escolha (Etapa 1) */
    .delivery-simulator .sim-choice-grid { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 10px; }
    .delivery-simulator .sim-choice {
        display: grid;
        grid-template-columns: auto minmax(0, 1fr) auto;
        gap: 11px;
        align-items: center;
        min-height: 76px;
        padding: 13px 14px;
        border: 1.5px solid var(--sim-border);
        border-radius: 15px;
        background: var(--sim-surface);
        color: var(--sim-text);
        text-align: left;
        font: inherit;
        cursor: pointer;
        transition: border-color .15s ease, background .15s ease, box-shadow .15s ease;
    }
    .delivery-simulator .sim-choice:hover { border-color: var(--sim-border-strong); background: var(--sim-soft); }
    .delivery-simulator .sim-choice.is-active {
        border-color: var(--sim-brand);
        background: var(--sim-brand-soft);
        box-shadow: 0 0 0 1px var(--sim-brand);
    }
    .delivery-simulator .sim-choice-icon {
        display: grid;
        place-items: center;
        width: 42px;
        height: 42px;
        border-radius: 12px;
        background: var(--sim-soft);
        color: var(--sim-brand);
        font-size: 1.25rem;
    }
    .delivery-simulator .sim-choice.is-active .sim-choice-icon { background: var(--sim-surface); }
    .delivery-simulator .sim-choice-copy { min-width: 0; }
    .delivery-simulator .sim-choice-copy strong { display: block; color: var(--sim-text); font-size: .9rem; font-weight: 790; }
    .delivery-simulator .sim-choice-copy small { display: block; margin-top: 2px; color: var(--sim-secondary); font-size: .78rem; line-height: 1.3; }
    .delivery-simulator .sim-choice-check { font-size: 1.35rem; color: var(--sim-muted); }
    .delivery-simulator .sim-choice.is-active .sim-choice-check { color: var(--sim-green); }

    /* Valor customizado & avisos */
    .delivery-simulator .sim-custom-card {
        display: grid;
        gap: 12px;
        padding: 14px;
        border: 1px solid var(--sim-border);
        border-radius: 14px;
        background: var(--sim-soft);
    }
    .delivery-simulator .sim-custom-preview {
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: 10px;
        padding-top: 10px;
        border-top: 1px solid var(--sim-border);
        font-size: .86rem;
        color: var(--sim-secondary);
    }
    .delivery-simulator .sim-custom-preview strong { color: var(--sim-text); font-size: 1.05rem; font-weight: 840; font-variant-numeric: tabular-nums; }
    .delivery-simulator .sim-note {
        display: flex;
        align-items: flex-start;
        gap: 9px;
        padding: 11px 13px;
        border: 1px solid var(--sim-amber-border);
        border-radius: 12px;
        background: var(--sim-amber-soft);
        color: var(--sim-amber);
        font-size: .82rem;
        line-height: 1.4;
    }
    .delivery-simulator .sim-note .ph-duotone { font-size: 1.15rem; flex: 0 0 auto; }
    .delivery-simulator .sim-feedback {
        margin: 0;
        padding: 10px 13px;
        border: 1px solid var(--sim-red-border);
        border-radius: 11px;
        background: var(--sim-red-soft);
        color: var(--sim-red);
        font-size: .84rem;
        font-weight: 700;
    }

    /* Campos e inputs */
    .delivery-simulator .sim-field { display: grid; gap: 6px; min-width: 0; }
    .delivery-simulator .sim-field label { color: var(--sim-text); font-size: .82rem; font-weight: 720; }
    .delivery-simulator .sim-input,
    .delivery-simulator .sim-select,
    .delivery-simulator .sim-search {
        display: block;
        width: 100%;
        min-width: 0;
        min-height: 46px;
        padding: 10px 13px;
        border: 1px solid var(--sim-border-strong);
        border-radius: var(--sim-radius-ctrl);
        background: var(--sim-surface);
        color: var(--sim-text);
        font: inherit;
        font-size: .95rem;
        outline: none;
        transition: border-color .15s ease, box-shadow .15s ease;
    }
    .delivery-simulator .sim-money-input,
    .delivery-simulator .sim-quantity-input { font-variant-numeric: tabular-nums; font-weight: 760; }
    .delivery-simulator .sim-input:focus,
    .delivery-simulator .sim-select:focus,
    .delivery-simulator .sim-search:focus {
        border-color: var(--sim-brand);
        box-shadow: 0 0 0 3px color-mix(in srgb, var(--sim-accent) 32%, transparent);
    }

    /* Histórico salvo no aparelho */
    .delivery-simulator .sim-history { border: 1px solid var(--sim-border); border-radius: 15px; background: var(--sim-surface); overflow: hidden; }
    .delivery-simulator .sim-history summary {
        display: grid;
        grid-template-columns: auto minmax(0, 1fr) auto;
        align-items: center;
        gap: 10px;
        min-height: 54px;
        padding: 10px 14px;
        background: var(--sim-soft);
        cursor: pointer;
        list-style: none;
    }
    .delivery-simulator .sim-history summary::-webkit-details-marker { display: none; }
    .delivery-simulator .sim-history-icon {
        display: grid;
        place-items: center;
        width: 36px;
        height: 36px;
        border-radius: 10px;
        background: var(--sim-surface);
        color: var(--sim-brand);
        font-size: 1.1rem;
    }
    .delivery-simulator .sim-history-copy strong { display: block; font-size: .88rem; color: var(--sim-text); }
    .delivery-simulator .sim-history-copy span { display: block; font-size: .76rem; color: var(--sim-muted); }
    .delivery-simulator .sim-history-caret { color: var(--sim-secondary); transition: transform .15s ease; }
    .delivery-simulator .sim-history[open] .sim-history-caret { transform: rotate(180deg); }
    .delivery-simulator .sim-history-body { display: grid; gap: 10px; padding: 12px 14px; background: var(--sim-soft); border-top: 1px solid var(--sim-border); }
    .delivery-simulator .sim-history-toolbar { display: flex; justify-content: flex-end; }
    .delivery-simulator .sim-history-list { display: grid; gap: 9px; }
    .delivery-simulator .sim-history-card { display: grid; gap: 10px; padding: 12px; border: 1px solid var(--sim-border); border-radius: 13px; background: var(--sim-surface); }
    .delivery-simulator .sim-history-card-head { display: flex; align-items: center; gap: 10px; min-width: 0; }
    .delivery-simulator .sim-history-card-icon {
        display: grid;
        place-items: center;
        width: 36px;
        height: 36px;
        flex: 0 0 auto;
        border-radius: 10px;
        background: var(--sim-brand-soft);
        color: var(--sim-brand);
        font-size: 1.1rem;
    }
    .delivery-simulator .sim-history-actions { display: flex; flex-wrap: wrap; gap: 7px; }

    /* Etapa 2 — Busca & Produtos */
    .delivery-simulator .sim-product-tools { display: grid; grid-template-columns: minmax(0, 1fr) auto; gap: 10px; align-items: center; }
    .delivery-simulator .sim-search-wrap { position: relative; min-width: 0; }
    .delivery-simulator .sim-search-wrap .ph {
        position: absolute;
        left: 13px;
        top: 50%;
        transform: translateY(-50%);
        color: var(--sim-muted);
        font-size: 1.1rem;
        pointer-events: none;
    }
    .delivery-simulator .sim-search { padding-left: 40px; }
    .delivery-simulator .sim-segmented {
        display: inline-grid;
        grid-template-columns: repeat(2, minmax(0, 1fr));
        gap: 4px;
        padding: 4px;
        border: 1px solid var(--sim-border);
        border-radius: 12px;
        background: var(--sim-soft);
    }
    .delivery-simulator .sim-segmented button {
        min-height: 38px;
        padding: 0 14px;
        border: 1px solid transparent;
        border-radius: 9px;
        background: transparent;
        color: var(--sim-secondary);
        font: inherit;
        font-size: .82rem;
        font-weight: 740;
        cursor: pointer;
        white-space: nowrap;
    }
    .delivery-simulator .sim-segmented button.is-active {
        background: var(--sim-surface);
        border-color: var(--sim-border);
        color: var(--sim-brand);
        box-shadow: var(--ui-shadow-xs, 0 1px 4px rgb(0 0 0 / .06));
    }
    .delivery-simulator .sim-selection-status { display: flex; align-items: center; justify-content: space-between; gap: 8px; color: var(--sim-secondary); font-size: .82rem; }
    .delivery-simulator .sim-selected-count { display: inline-flex; align-items: center; gap: 5px; color: var(--sim-green); font-weight: 740; }
    .delivery-simulator .sim-selected-fallback { padding: 11px 13px; border: 1px solid var(--sim-border); border-radius: 13px; background: var(--sim-soft); }
    .delivery-simulator .sim-selected-fallback-head { display: flex; align-items: center; justify-content: space-between; gap: 8px; margin-bottom: 8px; font-size: .8rem; color: var(--sim-secondary); }
    .delivery-simulator .sim-selected-fallback-head strong { color: var(--sim-text); font-weight: 780; }
    .delivery-simulator .sim-selected-chips { display: flex; flex-wrap: wrap; gap: 7px; }
    .delivery-simulator .sim-selected-chip {
        display: inline-flex;
        align-items: center;
        gap: 6px;
        min-height: 34px;
        padding: 4px 6px 4px 8px;
        border: 1px solid var(--sim-border);
        border-radius: 999px;
        background: var(--sim-surface);
        color: var(--sim-text);
        font-size: .8rem;
        font-weight: 680;
    }
    .delivery-simulator .sim-selected-chip button {
        display: inline-grid;
        place-items: center;
        width: 24px;
        height: 24px;
        border: 0;
        border-radius: 999px;
        background: var(--sim-soft);
        color: var(--sim-secondary);
        cursor: pointer;
    }
    .delivery-simulator .sim-selected-empty { font-size: .8rem; color: var(--sim-muted); }
    .delivery-simulator .sim-product-list { display: grid; grid-template-columns: repeat(auto-fit, minmax(min(100%, 290px), 1fr)); gap: 9px; }
    .delivery-simulator .sim-product-option {
        display: grid;
        grid-template-columns: auto minmax(0, 1fr) auto;
        gap: 11px;
        align-items: center;
        min-height: 76px;
        padding: 12px;
        border: 1.5px solid var(--sim-border);
        border-radius: 14px;
        background: var(--sim-surface);
        color: var(--sim-text);
        text-align: left;
        font: inherit;
        cursor: pointer;
        transition: border-color .15s ease, background .15s ease;
    }
    .delivery-simulator .sim-product-option:hover { border-color: var(--sim-border-strong); background: var(--sim-soft); }
    .delivery-simulator .sim-product-option.is-selected { border-color: var(--sim-brand); background: var(--sim-brand-soft); }
    .delivery-simulator .sim-product-option-icon {
        display: grid;
        place-items: center;
        width: 46px;
        height: 46px;
        border-radius: 12px;
        background: var(--sim-soft);
        border: 1px solid var(--sim-border);
        color: var(--sim-green);
        overflow: hidden;
    }
    .delivery-simulator .sim-product-option-copy { min-width: 0; }
    .delivery-simulator .sim-product-option-copy strong { display: block; color: var(--sim-text); font-size: .9rem; font-weight: 790; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
    .delivery-simulator .sim-product-option-copy small { display: block; margin-top: 2px; color: var(--sim-secondary); font-size: .78rem; font-variant-numeric: tabular-nums; }
    .delivery-simulator .sim-product-badges { display: flex; flex-wrap: wrap; gap: 5px; margin-top: 5px; }
    .delivery-simulator .sim-product-badge { display: inline-flex; align-items: center; min-height: 20px; padding: 2px 7px; border-radius: 999px; background: var(--sim-soft); color: var(--sim-secondary); font-size: .7rem; font-weight: 720; }
    .delivery-simulator .sim-product-badge.info { background: var(--sim-blue-soft); color: var(--sim-blue); }
    .delivery-simulator .sim-product-option-check { font-size: 1.35rem; color: var(--sim-muted); }
    .delivery-simulator .sim-product-option.is-selected .sim-product-option-check { color: var(--sim-green); }

    /* Etapa 3 — Limites, Resumo Sticky (sem blur) & Quantidades */
    .delivery-simulator .sim-limit-mode { padding: 13px; border: 1px solid var(--sim-border); border-radius: 14px; background: var(--sim-soft); }
    .delivery-simulator .sim-limit-mode-head { display: flex; align-items: baseline; justify-content: space-between; gap: 8px; flex-wrap: wrap; margin-bottom: 9px; }
    .delivery-simulator .sim-limit-mode-head strong { font-size: .88rem; color: var(--sim-text); }
    .delivery-simulator .sim-limit-mode-head > span { font-size: .76rem; color: var(--sim-muted); }
    .delivery-simulator .sim-limit-mode-grid { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 8px; }
    .delivery-simulator .sim-mode-button {
        display: grid;
        grid-template-columns: auto minmax(0, 1fr) auto;
        gap: 9px;
        align-items: center;
        min-height: 60px;
        padding: 10px 12px;
        border: 1.5px solid var(--sim-border);
        border-radius: 12px;
        background: var(--sim-surface);
        color: var(--sim-text);
        text-align: left;
        font: inherit;
        cursor: pointer;
    }
    .delivery-simulator .sim-mode-button.is-active { border-color: var(--sim-brand); background: var(--sim-brand-soft); }
    .delivery-simulator .sim-mode-button-icon { display: grid; place-items: center; width: 36px; height: 36px; border-radius: 10px; background: var(--sim-soft); color: var(--sim-brand); }
    .delivery-simulator .sim-mode-button strong { display: block; font-size: .84rem; font-weight: 780; }
    .delivery-simulator .sim-mode-button small { display: block; margin-top: 1px; font-size: .74rem; color: var(--sim-secondary); }
    .delivery-simulator .sim-mode-check { font-size: 1.25rem; color: var(--sim-muted); }
    .delivery-simulator .sim-mode-button.is-active .sim-mode-check { color: var(--sim-green); }

    .delivery-simulator .sim-summary {
        position: sticky;
        z-index: 4;
        top: calc(var(--app-header-rendered-height, 58px) + 6px);
        display: grid;
        grid-template-columns: repeat(3, minmax(0, 1fr));
        gap: 8px;
        padding: 12px;
        border: 1px solid var(--sim-border-strong);
        border-radius: 15px;
        background: var(--sim-surface);
        box-shadow: 0 8px 20px rgba(15, 35, 24, .09);
    }
    .delivery-simulator .sim-summary-item { min-width: 0; padding: 8px 10px; border-radius: 11px; background: var(--sim-soft); }
    .delivery-simulator .sim-summary-item span { display: block; color: var(--sim-muted); font-size: .74rem; font-weight: 680; }
    .delivery-simulator .sim-summary-item strong {
        display: block;
        margin-top: 2px;
        color: var(--sim-text);
        font-size: clamp(.92rem, 2.5vw, 1.12rem);
        font-weight: 840;
        font-variant-numeric: tabular-nums;
        overflow: hidden;
        text-overflow: ellipsis;
        white-space: nowrap;
    }
    .delivery-simulator .sim-summary-item.available strong { color: var(--sim-green); }
    .delivery-simulator .sim-progress { grid-column: 1 / -1; height: 8px; overflow: hidden; border-radius: 999px; background: var(--sim-soft); }
    .delivery-simulator .sim-progress > span { display: block; width: 0; height: 100%; border-radius: inherit; background: linear-gradient(90deg, var(--sim-brand), var(--sim-accent)); transition: width .2s ease; }
    .delivery-simulator .sim-budget-rule { grid-column: 1 / -1; display: flex; align-items: center; gap: 6px; color: var(--sim-secondary); font-size: .76rem; }
    .delivery-simulator .sim-budget-rule .ph { color: var(--sim-green); }

    /* Cards de Alocação */
    .delivery-simulator .sim-allocation-list { display: grid; gap: 11px; }
    .delivery-simulator .sim-allocation { overflow: hidden; border: 1px solid var(--sim-border); border-left: 4px solid var(--sim-brand); border-radius: 15px; background: var(--sim-surface); }
    .delivery-simulator .sim-allocation-head { display: grid; grid-template-columns: auto minmax(0, 1fr) auto; gap: 11px; align-items: center; padding: 12px 14px; border-bottom: 1px solid var(--sim-border); background: var(--sim-soft); }
    .delivery-simulator .sim-allocation-icon { display: grid; place-items: center; width: 42px; height: 42px; border-radius: 11px; background: var(--sim-surface); border: 1px solid var(--sim-border); overflow: hidden; }
    .delivery-simulator .sim-allocation-product { min-width: 0; }
    .delivery-simulator .sim-allocation-product strong { display: block; color: var(--sim-text); font-size: .92rem; font-weight: 800; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
    .delivery-simulator .sim-allocation-product span { display: block; margin-top: 2px; color: var(--sim-secondary); font-size: .78rem; }
    .delivery-simulator .sim-row-total { color: var(--sim-green); font-size: 1rem; font-weight: 850; font-variant-numeric: tabular-nums; white-space: nowrap; }
    .delivery-simulator .sim-allocation-body { display: grid; gap: 11px; padding: 13px 14px; }
    .delivery-simulator .sim-capacity { display: grid; grid-template-columns: auto minmax(0, 1fr) auto; gap: 10px; align-items: center; padding: 10px 12px; border: 1px solid var(--sim-blue-border); border-radius: 12px; background: var(--sim-blue-soft); }
    .delivery-simulator .sim-capacity-icon { display: grid; place-items: center; width: 36px; height: 36px; border-radius: 10px; background: var(--sim-surface); color: var(--sim-blue); }
    .delivery-simulator .sim-capacity-copy strong { display: block; color: var(--sim-blue); font-size: .84rem; font-weight: 780; }
    .delivery-simulator .sim-capacity-copy span { display: block; margin-top: 1px; color: var(--sim-secondary); font-size: .76rem; line-height: 1.35; }
    .delivery-simulator .sim-capacity-value { color: var(--sim-blue); font-size: 1rem; font-weight: 840; font-variant-numeric: tabular-nums; white-space: nowrap; }
    .delivery-simulator .sim-limit-info { display: flex; align-items: flex-start; gap: 7px; padding: 9px 11px; border: 1px solid var(--sim-border); border-radius: 10px; background: var(--sim-soft); color: var(--sim-secondary); font-size: .78rem; line-height: 1.38; }
    .delivery-simulator .sim-limit-info .ph { color: var(--sim-amber); margin-top: 2px; }
    .delivery-simulator .sim-allocation-grid { display: grid; grid-template-columns: minmax(190px, .85fr) minmax(0, 1.15fr); gap: 11px; align-items: end; }
    .delivery-simulator .sim-quantity-control { display: grid; grid-template-columns: minmax(0, 1fr) 118px; gap: 10px; align-items: center; }
    .delivery-simulator .sim-range { width: 100%; min-height: 38px; accent-color: var(--sim-brand); }
    .delivery-simulator .sim-allocation-actions { display: flex; flex-wrap: wrap; justify-content: flex-end; gap: 8px; }
    .delivery-simulator .sim-small-button { display: inline-flex; min-height: 40px; align-items: center; justify-content: center; gap: 6px; padding: 0 13px; border: 1px solid var(--sim-border-strong); border-radius: 10px; background: var(--sim-surface); color: var(--sim-text); font: inherit; font-size: .8rem; font-weight: 740; cursor: pointer; }
    .delivery-simulator .sim-small-button.primary-soft { border-color: var(--sim-green-border); background: var(--sim-green-soft); color: var(--sim-green); }
    .delivery-simulator .sim-small-button.danger { border-color: var(--sim-red-border); background: var(--sim-red-soft); color: var(--sim-red); }
    .delivery-simulator .sim-empty { padding: 26px 16px; border: 1px dashed var(--sim-border-strong); border-radius: 14px; background: var(--sim-soft); color: var(--sim-secondary); font-size: .88rem; text-align: center; }

    /* Barra Fixa de Ações (sólida, sem blur) */
    .sim-action-bar {
        position: fixed;
        z-index: calc(var(--app-layer-navigation, 40) + 1);
        right: 0;
        bottom: 0;
        left: 0;
        padding: 10px max(12px, env(safe-area-inset-right)) calc(10px + env(safe-area-inset-bottom)) max(12px, env(safe-area-inset-left));
        border-top: 1px solid var(--ui-color-border, #d9e0d7);
        background: var(--ui-color-surface, #fffefb);
        box-shadow: 0 -8px 24px rgba(15, 35, 24, .1);
    }
    .sim-action-inner { display: flex; width: min(100%, var(--app-workspace-max, 1760px)); gap: 9px; align-items: center; justify-content: flex-end; margin: 0 auto; }
    .sim-button {
        display: inline-flex;
        min-height: 46px;
        align-items: center;
        justify-content: center;
        gap: 7px;
        padding: 0 16px;
        border: 1px solid var(--ui-color-border-strong, #bcc8ba);
        border-radius: 12px;
        background: var(--ui-color-surface-soft, #f2f4ef);
        color: var(--ui-color-text, #1d2922);
        font: inherit;
        font-size: .88rem;
        font-weight: 760;
        cursor: pointer;
        white-space: nowrap;
        transition: filter .15s ease, transform .15s ease;
    }
    .sim-button:hover { filter: brightness(.97); }
    .sim-button.primary,
    .sim-button.success {
        border-color: transparent;
        background: var(--theme-gradient-brand, var(--ui-color-primary, #173c2e));
        color: var(--theme-on-emerald, #ffffff);
        box-shadow: var(--ui-shadow-primary, none);
    }
    .sim-button.share {
        border-color: var(--ui-color-success-border, #cde8d6);
        background: var(--ui-color-success-soft, #edf8f1);
        color: var(--ui-color-success-strong, #177c43);
    }
    .sim-button .ph, .sim-button .ph-duotone { font-size: 1.15rem; }

    /* Bottom Sheet de Compartilhamento (sem blur) */
    .sim-share-sheet {
        position: fixed;
        inset: 0;
        z-index: 2600;
        display: grid;
        align-items: end;
        justify-items: center;
        padding: 16px 0 0;
        background: rgba(11, 27, 21, .56);
    }
    .sim-share-dialog {
        display: grid;
        gap: 14px;
        width: min(100%, 520px);
        padding: 12px 16px calc(18px + env(safe-area-inset-bottom, 0px));
        border: 1px solid var(--ui-color-border, #d9e0d7);
        border-bottom: 0;
        border-radius: 22px 22px 0 0;
        background: var(--ui-color-surface, #fffefb);
        box-shadow: 0 -18px 48px rgba(0, 0, 0, .24);
        animation: sim-sheet-up 220ms cubic-bezier(.22, .72, .24, 1) both;
    }
    .sim-share-dialog::before {
        content: "";
        width: 42px;
        height: 4px;
        margin: 0 auto;
        border-radius: 999px;
        background: var(--ui-color-border-strong, #bcc8ba);
    }
    @keyframes sim-sheet-up {
        from { opacity: 0; transform: translate3d(0, 28px, 0); }
        to { opacity: 1; transform: translate3d(0, 0, 0); }
    }
    .sim-share-dialog-head { display: flex; align-items: flex-start; justify-content: space-between; gap: 12px; }
    .sim-share-dialog-head strong { display: block; color: var(--ui-color-text, #1d2922); font-size: 1.02rem; font-weight: 820; }
    .sim-share-dialog-head span { display: block; margin-top: 2px; color: var(--ui-color-text-secondary, #5a6a60); font-size: .82rem; }
    .sim-share-close {
        display: grid;
        place-items: center;
        width: 40px;
        height: 40px;
        flex: 0 0 auto;
        border: 1px solid var(--ui-color-border, #d9e0d7);
        border-radius: 999px;
        background: var(--ui-color-surface-soft, #f2f4ef);
        color: var(--ui-color-text-secondary, #5a6a60);
        cursor: pointer;
    }
    .sim-share-options { display: grid; gap: 9px; }
    .sim-share-option {
        display: flex;
        align-items: center;
        gap: 13px;
        width: 100%;
        min-height: 64px;
        padding: 12px 14px;
        border: 1px solid var(--ui-color-border, #d9e0d7);
        border-radius: 15px;
        background: var(--ui-color-surface-soft, #f2f4ef);
        color: var(--ui-color-text, #1d2922);
        text-align: left;
        font: inherit;
        cursor: pointer;
        transition: border-color .15s ease, background .15s ease;
    }
    .sim-share-option:hover { border-color: var(--ui-color-primary, #173c2e); background: var(--ui-color-primary-soft, #e7f0e7); }
    .sim-share-option > i {
        display: grid;
        place-items: center;
        width: 42px;
        height: 42px;
        flex: 0 0 auto;
        border-radius: 12px;
        background: var(--ui-color-surface, #fffefb);
        color: var(--ui-color-primary, #173c2e);
        font-size: 1.35rem;
    }
    .sim-share-option strong { display: block; font-size: .92rem; font-weight: 790; }
    .sim-share-option small { display: block; margin-top: 2px; color: var(--ui-color-text-secondary, #5a6a60); font-size: .78rem; }

    /* Toast */
    .sim-toast {
        position: fixed;
        left: 50%;
        bottom: calc(82px + env(safe-area-inset-bottom, 0px));
        z-index: 2700;
        transform: translateX(-50%);
        max-width: min(92vw, 440px);
        padding: 11px 16px;
        border-radius: 12px;
        background: #173c2e;
        color: #f6fbf7;
        font-size: .84rem;
        font-weight: 700;
        box-shadow: 0 10px 28px rgba(0, 0, 0, .28);
        text-align: center;
    }

    /* Dark Mode */
    html[data-theme="dark"] .delivery-simulator :is(.sim-input, .sim-select, .sim-search),
    [data-theme="dark"] .delivery-simulator :is(.sim-input, .sim-select, .sim-search) { color-scheme: dark; }
    html[data-theme="dark"] .delivery-simulator .sim-quota-overview-value,
    [data-theme="dark"] .delivery-simulator .sim-quota-overview-value,
    html[data-theme="dark"] .delivery-simulator .sim-row-total,
    [data-theme="dark"] .delivery-simulator .sim-row-total,
    html[data-theme="dark"] .delivery-simulator .sim-summary-item.available strong,
    [data-theme="dark"] .delivery-simulator .sim-summary-item.available strong { color: #6ee7b7; }
    html[data-theme="dark"] .sim-share-option > i,
    [data-theme="dark"] .sim-share-option > i { color: var(--theme-accent, #c7f464); }
    html[data-theme="dark"] .sim-share-sheet,
    [data-theme="dark"] .sim-share-sheet { background: rgba(2, 8, 6, .74); }
    html[data-theme="dark"] .sim-button.share,
    [data-theme="dark"] .sim-button.share { color: #6ee7b7; }

    /* Responsive */
    @media (min-width: 640px) {
        .sim-share-sheet { align-items: center; padding: 16px; }
        .sim-share-dialog { border-radius: 22px; border-bottom: 1px solid var(--ui-color-border, #d9e0d7); padding-bottom: 18px; }
        .sim-share-dialog::before { display: none; }
    }
    @media (max-width: 720px) {
        .delivery-simulator .sim-choice-grid,
        .delivery-simulator .sim-limit-mode-grid,
        .delivery-simulator .sim-allocation-grid,
        .delivery-simulator .sim-product-tools { grid-template-columns: 1fr; }
        .delivery-simulator .sim-segmented { width: 100%; }
    }
    @media (max-width: 520px) {
        .delivery-simulator .sim-summary { gap: 6px; padding: 10px; }
        .delivery-simulator .sim-summary-item { padding: 7px 8px; }
        .delivery-simulator .sim-summary-item span { font-size: .68rem; }
        .delivery-simulator .sim-summary-item strong { font-size: .88rem; }
        .delivery-simulator .sim-quantity-control { grid-template-columns: minmax(0, 1fr) 98px; }
        .sim-action-inner { flex-wrap: nowrap; }
        .sim-action-inner .sim-button { padding: 0 12px; font-size: .82rem; }
        .sim-action-inner .final-action { flex: 1 1 0; }
    }
    @media (prefers-reduced-motion: reduce) {
        .delivery-simulator *, .sim-share-dialog { animation-duration: .01ms !important; transition-duration: .01ms !important; }
    }
</style>
@endpush

@section('content')
<x-campo-product-images />
@if(request()->routeIs('associate.*'))
    @include('associate._campo')
@endif
<main
    @class(['delivery-simulator', 'member-page' => request()->routeIs('associate.*')])
    id="delivery-simulator"
    data-endpoint="{{ $simulatorEndpoint }}"
    data-history-key="sgc.simulations.{{ $historyScope }}.v2"
    data-legacy-history-key="sgc.simulations.{{ $historyScope }}.v1"
    data-auto-share="{{ request()->query('share') === 'real-quotas' ? 'real-quotas' : '' }}"
>
    <header class="sim-header">
        <a
            class="sim-back"
            href="{{ $simulatorBackUrl }}"
            aria-label="Voltar ao projeto"
        >
            <i class="ph ph-arrow-left"></i>
        </a>

        <div class="sim-header-copy">
            <h1>{{ $simulatorHeading }}</h1>
            <p>{{ $simulatorProjectLabel }}</p>
        </div>

        <button
            class="sim-icon-button"
            type="button"
            id="sim-restart"
            aria-label="Recomeçar simulação"
            title="Recomeçar"
        >
            <i class="ph ph-arrow-counter-clockwise"></i>
        </button>
    </header>

    <div class="sim-steps" aria-label="Etapas da simulação">
        <div class="sim-step" data-step-marker="0">
            <span class="sim-step-bar"><span></span></span>
            <span class="sim-step-label">1. Valor</span>
        </div>

        <div class="sim-step" data-step-marker="1">
            <span class="sim-step-bar"><span></span></span>
            <span class="sim-step-label">2. Produtos</span>
        </div>

        <div class="sim-step" data-step-marker="2">
            <span class="sim-step-bar"><span></span></span>
            <span class="sim-step-label">3. Quantidades</span>
        </div>
    </div>

    {{-- ETAPA 1 --}}
    <section class="sim-panel" data-step-panel="0">
        <header class="sim-panel-head">
            <span class="sim-panel-head-icon" aria-hidden="true">
                <i class="ph-duotone ph-wallet"></i>
            </span>

            <div class="sim-panel-head-copy">
                <span class="sim-eyebrow">Etapa 1 de 3</span>
                <h2>Escolha o valor</h2>
                <p>
                    Este será o valor total da simulação.
                </p>
            </div>
        </header>

        <div class="sim-panel-body">
            @if(request()->routeIs('associate.*'))
                <details class="member-details">
                    <summary>Como funciona a simulação?</summary>
            @endif
            <div class="sim-explainer">
                <span class="sim-explainer-icon" aria-hidden="true">
                    <i class="ph-duotone ph-info"></i>
                </span>

                <div>
                    <strong>Este valor é a cota financeira da simulação</strong>
                    <span>
                        Você pode usar o saldo real do projeto ou testar outro valor.
                        Depois escolherá um ou vários produtos para descobrir quanto poderia entregar.
                    </span>
                </div>
            </div>
            @if(request()->routeIs('associate.*'))
                </details>
            @endif

            <div class="sim-quota-overview">
                <div class="sim-quota-overview-copy">
                    <strong>Saldo disponível no projeto</strong>
                    <span>Referência real disponível neste momento.</span>
                </div>

                <strong class="sim-quota-overview-value" id="sim-real-remaining">
                    Carregando...
                </strong>
            </div>

            <div class="sim-choice-grid">
                <button class="sim-choice" type="button" data-quota-mode="remaining">
                    <span class="sim-choice-icon" aria-hidden="true">
                        <i class="ph-duotone ph-wallet"></i>
                    </span>

                    <span class="sim-choice-copy">
                        <strong>Usar o saldo disponível</strong>
                        <small id="sim-remaining-label">Carregando...</small>
                    </span>

                    <i class="sim-choice-check ph ph-circle" data-choice-check="remaining" aria-hidden="true"></i>
                </button>

                <button class="sim-choice" type="button" data-quota-mode="custom">
                    <span class="sim-choice-icon" aria-hidden="true">
                        <i class="ph-duotone ph-pencil-simple-line"></i>
                    </span>

                    <span class="sim-choice-copy">
                        <strong>Testar outro valor</strong>
                        <small>Útil para estudos e comparações.</small>
                    </span>

                    <i class="sim-choice-check ph ph-circle" data-choice-check="custom" aria-hidden="true"></i>
                </button>
            </div>

            <div class="sim-custom-card" id="sim-custom-quota-field" hidden>
                <div class="sim-field">
                    <label for="sim-custom-quota">Valor que deseja simular</label>
                    <input
                        class="sim-input sim-money-input"
                        id="sim-custom-quota"
                        type="number"
                        min="0.01"
                        step="0.01"
                        inputmode="decimal"
                        placeholder="0,00"
                    >
                </div>

                <div class="sim-custom-preview">
                    <span>Valor escolhido</span>
                    <strong id="sim-quota-preview">R$ 0,00</strong>
                </div>
            </div>

            <div class="sim-note" id="sim-custom-warning" hidden>
                <i class="ph-duotone ph-warning" aria-hidden="true"></i>
                <span>
                    O valor informado está acima do saldo real do projeto.
                    Isso é permitido porque o simulador também serve para estudos.
                </span>
            </div>

            <p class="sim-feedback" id="sim-quota-error" hidden></p>

            <details class="sim-history" id="sim-history" hidden>
                <summary>
                    <span class="sim-history-icon" aria-hidden="true">
                        <i class="ph-duotone ph-clock-counter-clockwise"></i>
                    </span>

                    <span class="sim-history-copy">
                        <strong>Simulações salvas neste aparelho</strong>
                        <span id="sim-history-count"></span>
                    </span>

                    <i class="sim-history-caret ph ph-caret-down" aria-hidden="true"></i>
                </summary>

                <div class="sim-history-body">
                    <div class="sim-history-toolbar">
                        <button class="sim-small-button danger" type="button" id="sim-clear-history">
                            <i class="ph ph-trash"></i>
                            Limpar histórico
                        </button>
                    </div>

                    <div class="sim-history-list" id="sim-history-list"></div>
                </div>
            </details>
        </div>
    </section>

    {{-- ETAPA 2 --}}
    <section class="sim-panel" data-step-panel="1" hidden>
        <header class="sim-panel-head">
            <span class="sim-panel-head-icon blue" aria-hidden="true">
                <i class="ph-duotone ph-package"></i>
            </span>

            <div class="sim-panel-head-copy">
                <span class="sim-eyebrow">Etapa 2 de 3</span>
                <h2>Escolha os produtos</h2>
                <p>
                    Selecione um ou mais produtos.
                </p>
            </div>
        </header>

        <div class="sim-panel-body">
            <div class="sim-product-tools">
                <div class="sim-search-wrap">
                    <i class="ph ph-magnifying-glass" aria-hidden="true"></i>
                    <input
                        class="sim-search"
                        id="sim-product-search"
                        type="search"
                        autocomplete="off"
                        placeholder="Buscar produto pelo nome..."
                    >
                </div>

                <div class="sim-segmented" aria-label="Filtrar produtos">
                    <button class="is-active" type="button" data-product-filter="enabled">Liberados</button>
                    <button type="button" data-product-filter="all">Todos</button>
                </div>
            </div>

            <div class="sim-selection-status">
                <span class="sim-selected-count">
                    <i class="ph ph-check-circle" aria-hidden="true"></i>
                    <strong id="sim-selected-count">0</strong>
                    selecionado(s)
                </span>
                <span id="sim-product-result-count"></span>
            </div>

            <div class="sim-selected-fallback">
                <div class="sim-selected-fallback-head">
                    <strong>Selecionados</strong>
                    <span></span>
                </div>
                <div class="sim-selected-chips" id="sim-selected-products-step2"></div>
            </div>

            <div class="sim-product-list" id="sim-product-list"></div>
            <p class="sim-feedback" id="sim-products-error" hidden></p>
        </div>
    </section>

    {{-- ETAPA 3 --}}
    <section class="sim-panel" data-step-panel="2" hidden>
        <header class="sim-panel-head">
            <span class="sim-panel-head-icon green" aria-hidden="true">
                <i class="ph-duotone ph-scales"></i>
            </span>

            <div class="sim-panel-head-copy">
                <span class="sim-eyebrow">Etapa 3 de 3</span>
                <h2>Defina as quantidades</h2>
                <p>
                    Ajuste as quantidades e veja o resultado.
                </p>
            </div>
        </header>

        <div class="sim-panel-body">
            <div class="sim-selected-fallback">
                <div class="sim-selected-fallback-head">
                    <strong>Selecionados</strong>
                    <span id="sim-selected-summary-label"></span>
                </div>
                <div class="sim-selected-chips" id="sim-selected-products-step3"></div>
            </div>

            <div class="sim-limit-mode">
                <div class="sim-limit-mode-head">
                    <strong>Limites dos produtos</strong>
                    <span>
                        Escolha como deseja simular.
                    </span>
                </div>

                <div class="sim-limit-mode-grid">
                    <button class="sim-mode-button is-active" type="button" data-limit-mode="free">
                        <span class="sim-mode-button-icon" aria-hidden="true">
                            <i class="ph-duotone ph-flask"></i>
                        </span>
                        <span>
                            <strong>Estudo livre</strong>
                            <small>Ignora os limites individuais.</small>
                        </span>
                        <i class="sim-mode-check ph ph-check-circle-fill" data-limit-check="free" aria-hidden="true"></i>
                    </button>

                    <button class="sim-mode-button" type="button" data-limit-mode="configured">
                        <span class="sim-mode-button-icon" aria-hidden="true">
                            <i class="ph-duotone ph-ruler"></i>
                        </span>
                        <span>
                            <strong>Usar limites atuais</strong>
                            <small>Respeita os limites configurados.</small>
                        </span>
                        <i class="sim-mode-check ph ph-circle" data-limit-check="configured" aria-hidden="true"></i>
                    </button>
                </div>
            </div>

            <div class="sim-summary" id="sim-summary">
                <div class="sim-summary-item">
                    <span>Cota escolhida</span>
                    <strong id="sim-budget">R$ 0,00</strong>
                </div>

                <div class="sim-summary-item">
                    <span>Total simulado</span>
                    <strong id="sim-total">R$ 0,00</strong>
                </div>

                <div class="sim-summary-item available">
                    <span>Ainda disponível</span>
                    <strong id="sim-balance">R$ 0,00</strong>
                </div>

                <div class="sim-progress"><span id="sim-progress"></span></div>

                <div class="sim-budget-rule">
                    <i class="ph ph-lock-simple" aria-hidden="true"></i>
                    Total limitado pela cota escolhida.
                </div>
            </div>

            <div class="sim-allocation-list" id="sim-allocation-list"></div>
        </div>
    </section>
</main>

<div class="sim-action-bar" aria-label="Ações da simulação">
    <div class="sim-action-inner">
        <button class="sim-button back" type="button" id="sim-previous" hidden>
            <i class="ph ph-arrow-left"></i>
            <span>Voltar</span>
        </button>

        <button class="sim-button primary" type="button" id="sim-next">
            Escolher produtos
            <i class="ph ph-arrow-right"></i>
        </button>

        <button class="sim-button success final-action" type="button" id="sim-save" hidden>
            <i class="ph-duotone ph-floppy-disk"></i>
            <span>Salvar simulação</span>
        </button>

        <button class="sim-button share final-action" type="button" id="sim-share" hidden>
            <i class="ph-duotone ph-share-network"></i>
            <span>Compartilhar</span>
        </button>
    </div>
</div>

<div class="sim-share-sheet" id="sim-share-sheet" role="presentation" hidden>
    <section
        class="sim-share-dialog"
        role="dialog"
        aria-modal="true"
        aria-labelledby="sim-share-title"
    >
        <header class="sim-share-dialog-head">
            <div>
                <strong id="sim-share-title">Compartilhar cotas de produtos</strong>
                <span>
                    Escolha o formato mais fácil para enviar pelo WhatsApp.
                </span>
            </div>

            <button class="sim-share-close" id="sim-share-close" type="button" aria-label="Fechar">
                <i class="ph ph-x"></i>
            </button>
        </header>

        <div class="sim-share-options">
            <button class="sim-share-option" id="sim-share-image" type="button">
                <i class="ph-duotone ph-image"></i>
                <span>
                    <strong>Enviar como imagem</strong>
                    <small>Tabela pronta, com associado, produtos e quantidades.</small>
                </span>
            </button>

            <button class="sim-share-option" id="sim-share-text" type="button">
                <i class="ph-duotone ph-whatsapp-logo"></i>
                <span>
                    <strong>Enviar como texto</strong>
                    <small>Mensagem curta e formatada para WhatsApp.</small>
                </span>
            </button>

            <button class="sim-share-option" id="sim-save-image" type="button">
                <i class="ph-duotone ph-download-simple"></i>
                <span>
                    <strong>Salvar imagem</strong>
                    <small>Guarda o retrato das cotas reais com data e hora.</small>
                </span>
            </button>
        </div>
    </section>
</div>

<div class="sim-toast" id="sim-toast" role="status" aria-live="polite" hidden></div>
@endsection

@push('scripts')
<script>
(() => {
    'use strict';

    const root = document.getElementById('delivery-simulator');
    if (!root) return;

    const PROJECT_TITLE = @json($project->title);
    const ASSOCIATE_NAME = @json($associate->display_name);
    const EPSILON = 0.0005;

    const state = {
        step:0,
        products:[],
        summary:{},
        capturedAt:null,
        quotaMode:'remaining',
        customQuota:0,
        productFilter:'enabled',
        search:'',
        useProductLimits:false,
        selected:new Map(),
        history:[],
        shareRecord:null,
    };

    const STEP_COUNT = 3;

    const historyKey = root.dataset.historyKey;
    const legacyHistoryKey = root.dataset.legacyHistoryKey;

    const panels = [...document.querySelectorAll('[data-step-panel]')];
    const markers = [...document.querySelectorAll('[data-step-marker]')];
    const previousButton = document.getElementById('sim-previous');
    const nextButton = document.getElementById('sim-next');
    const saveButton = document.getElementById('sim-save');
    const shareButton = document.getElementById('sim-share');
    const shareSheet = document.getElementById('sim-share-sheet');

    function setStep(step) {
        state.step = Math.max(0,Math.min(STEP_COUNT - 1,Number(step) || 0));
        renderStep();
    }

    const money = value => new Intl.NumberFormat('pt-BR', {
        style:'currency',
        currency:'BRL',
    }).format(Number(value || 0));

    const quantity = value => new Intl.NumberFormat('pt-BR', {
        minimumFractionDigits:0,
        maximumFractionDigits:3,
    }).format(Number(value || 0));

    const escapeHtml = value => String(value ?? '').replace(
        /[&<>'"]/g,
        character => ({
            '&':'&amp;',
            '<':'&lt;',
            '>':'&gt;',
            "'":'&#039;',
            '"':'&quot;',
        })[character]
    );

    const floorQuantity = value => Math.max(
        0,
        Math.floor((Number(value || 0) + 1e-9) * 1000) / 1000
    );

    function quotaValue() {
        return state.quotaMode === 'remaining'
            ? Math.max(0, Number(state.summary.financial_remaining || 0))
            : Math.max(0, Number(state.customQuota || 0));
    }

    function productFor(productId) {
        return state.products.find(
            product => Number(product.product_id) === Number(productId)
        );
    }

    function destinationFor(entry, product) {
        return (product?.destinations || []).find(
            destination => Number(destination.customer_id) === Number(entry.destinationId)
        ) || [...(product?.destinations || [])].sort(
            (left,right) => Number(right.price) - Number(left.price)
        )[0] || null;
    }

    function rowsForCalculation() {
        return [...state.selected.values()].map(entry => {
            const product = productFor(entry.productId);
            const destination = destinationFor(entry, product);
            const price = Number(destination?.price || 0);
            const amount = Math.max(0, Number(entry.quantity || 0));

            return {
                entry,
                product,
                destination,
                price,
                quantity:amount,
                total:amount * price,
            };
        }).filter(row => row.product && row.destination && row.price > 0);
    }

    function totals() {
        const rows = rowsForCalculation();
        return {
            rows,
            total:rows.reduce((sum,row) => sum + row.total,0),
        };
    }

    function configuredLimitFor(product) {
        if (
            product?.remaining_quantity === null
            || product?.remaining_quantity === undefined
        ) {
            return Infinity;
        }

        return Math.max(0,Number(product.remaining_quantity || 0));
    }

    function otherProductsTotal(productId) {
        return rowsForCalculation().reduce((sum,row) => {
            return Number(row.entry.productId) === Number(productId)
                ? sum
                : sum + row.total;
        },0);
    }

    function maxQuantityFor(productId) {
        const id = Number(productId);
        const product = productFor(id);
        const entry = state.selected.get(id);
        if (!product || !entry) return 0;

        const destination = destinationFor(entry,product);
        const price = Number(destination?.price || 0);
        if (!(price > 0)) return 0;

        const remainingBudget = Math.max(
            0,
            quotaValue() - otherProductsTotal(id)
        );

        let max = remainingBudget / price;

        if (state.useProductLimits) {
            max = Math.min(max,configuredLimitFor(product));
        }

        return floorQuantity(max);
    }

    function theoreticalFullQuotaQuantity(row) {
        if (!(row.price > 0)) return 0;
        return floorQuantity(quotaValue() / row.price);
    }

    function clampEntry(productId,{notify=false}={}) {
        const id = Number(productId);
        const entry = state.selected.get(id);
        if (!entry) return false;

        const max = maxQuantityFor(id);
        const before = Math.max(0,Number(entry.quantity || 0));
        const after = Math.min(before,max);

        if (before > after + EPSILON) {
            entry.quantity = after;

            if (notify) {
                showToast(
                    `A quantidade foi ajustada para ${quantity(after)} ${productFor(id)?.unit || 'un'}, o máximo permitido neste modo.`
                );
            }

            return true;
        }

        entry.quantity = floorQuantity(before);
        return false;
    }

    function clampAllEntries() {
        for (let pass = 0; pass < 2; pass += 1) {
            [...state.selected.keys()].forEach(id => clampEntry(id));
        }
    }

    function showToast(message) {
        const toast = document.getElementById('sim-toast');
        toast.textContent = message;
        toast.hidden = false;
        window.clearTimeout(showToast.timer);
        showToast.timer = window.setTimeout(() => {
            toast.hidden = true;
        },3200);
    }

    function renderStep() {
        panels.forEach(panel => {
            panel.hidden = Number(panel.dataset.stepPanel) !== state.step;
        });

        markers.forEach(marker => {
            const markerStep = Number(marker.dataset.stepMarker);
            marker.classList.toggle('is-complete',markerStep <= state.step);
            marker.classList.toggle('is-current',markerStep === state.step);
        });

        previousButton.hidden = state.step === 0;
        nextButton.hidden = state.step === 2;
        saveButton.hidden = state.step !== 2;
        shareButton.hidden = state.step !== 2;

        nextButton.innerHTML = state.step === 0
            ? 'Escolher produtos <i class="ph ph-arrow-right"></i>'
            : 'Ver quantidades <i class="ph ph-arrow-right"></i>';

        if (state.step === 0) renderQuota();
        if (state.step === 1) renderProducts();
        if (state.step === 2) {
            clampAllEntries();
            renderSimulation();
        }

        window.scrollTo({
            top:0,
            behavior:window.matchMedia('(prefers-reduced-motion: reduce)').matches
                ? 'auto'
                : 'smooth',
        });
    }

    function renderQuota() {
        const remaining = state.summary.financial_remaining;
        const remainingNumber = remaining === null || remaining === undefined
            ? null
            : Number(remaining);

        const remainingButton = document.querySelector('[data-quota-mode="remaining"]');
        const customButton = document.querySelector('[data-quota-mode="custom"]');
        const remainingAvailable = remainingNumber !== null && remainingNumber > 0;

        remainingButton.disabled = !remainingAvailable;

        if (!remainingAvailable && state.quotaMode === 'remaining') {
            state.quotaMode = 'custom';
        }

        remainingButton.classList.toggle('is-active',state.quotaMode === 'remaining');
        customButton.classList.toggle('is-active',state.quotaMode === 'custom');

        document.querySelectorAll('[data-choice-check]').forEach(icon => {
            const active = icon.dataset.choiceCheck === state.quotaMode;
            icon.className = `sim-choice-check ph ${active ? 'ph-check-circle-fill' : 'ph-circle'}`;
        });

        document.getElementById('sim-real-remaining').textContent = remainingNumber === null
            ? 'Não definido'
            : money(Math.max(0,remainingNumber));

        document.getElementById('sim-remaining-label').textContent = remainingNumber === null
            ? 'Este projeto não possui saldo financeiro definido.'
            : remainingNumber > 0
                ? `${money(remainingNumber)} disponíveis agora`
                : 'Não há saldo disponível agora.';

        document.getElementById('sim-custom-quota-field').hidden = state.quotaMode !== 'custom';

        const input = document.getElementById('sim-custom-quota');
        if (document.activeElement !== input) {
            input.value = state.customQuota > 0 ? state.customQuota : '';
        }

        document.getElementById('sim-quota-preview').textContent = money(quotaValue());

        document.getElementById('sim-custom-warning').hidden = !(
            state.quotaMode === 'custom'
            && remainingNumber !== null
            && state.customQuota > remainingNumber + .005
        );
    }

    function renderSelectedFallback() {
        const selectedProducts = [...state.selected.keys()]
            .map(productFor)
            .filter(Boolean);

        const html = selectedProducts.length
            ? selectedProducts.map(product => `
                <span class="sim-selected-chip">
                    ${campoProductImage(product,22)}
                    ${escapeHtml(product.product_name)}
                    <button
                        type="button"
                        data-remove-selected-chip="${Number(product.product_id)}"
                        aria-label="Remover ${escapeHtml(product.product_name)}"
                    >
                        <i class="ph ph-x"></i>
                    </button>
                </span>
            `).join('')
            : '<span class="sim-selected-empty">Nenhum produto selecionado.</span>';

        document.querySelectorAll('#sim-selected-products-step2, #sim-selected-products-step3').forEach(container => {
            container.innerHTML = html;
        });

        const summaryLabel = document.getElementById('sim-selected-summary-label');
        if (summaryLabel) {
            summaryLabel.textContent = `${selectedProducts.length} ${selectedProducts.length === 1 ? 'produto' : 'produtos'}`;
        }
    }

    function renderProducts() {
        const search = state.search.trim().toLocaleLowerCase('pt-BR');

        const filtered = state.products.filter(product => {
            const matchesFilter = search !== ''
                || state.productFilter === 'all'
                || product.delivery_enabled;

            const matchesSearch = !search
                || `${product.product_name} ${product.unit}`
                    .toLocaleLowerCase('pt-BR')
                    .includes(search);

            return matchesFilter && matchesSearch;
        });

        const visible = filtered.slice(0,48);

        document.getElementById('sim-selected-count').textContent = state.selected.size;
        document.getElementById('sim-product-result-count').textContent = visible.length < filtered.length
            ? `${visible.length} de ${filtered.length} produto(s)`
            : `${filtered.length} produto(s)`;

        document.querySelectorAll('[data-product-filter]').forEach(button => {
            button.classList.toggle('is-active',button.dataset.productFilter === state.productFilter);
        });

        renderSelectedFallback();

        document.getElementById('sim-product-list').innerHTML = visible.length
            ? visible.map(product => {
                const productId = Number(product.product_id);
                const selected = state.selected.has(productId);
                const configured = configuredLimitFor(product);
                const configuredBadge = Number.isFinite(configured)
                    ? `<span class="sim-product-badge info">Limite atual: ${quantity(configured)} ${escapeHtml(product.unit || '')}</span>`
                    : '';

                return `
                    <button
                        class="sim-product-option ${selected ? 'is-selected' : ''}"
                        type="button"
                        data-product-id="${productId}"
                        aria-pressed="${selected}"
                    >
                        <span class="sim-product-option-icon" aria-hidden="true">
                            ${campoProductImage(product)}
                        </span>

                        <span class="sim-product-option-copy">
                            <strong>${escapeHtml(product.product_name)}</strong>
                            <small>${escapeHtml(product.price_label)} · ${escapeHtml(product.unit || 'un')}</small>
                            <span class="sim-product-badges">
                                ${product.delivery_enabled ? '<span class="sim-product-badge">Liberado para entrega</span>' : ''}
                                ${configuredBadge}
                            </span>
                        </span>

                        <i class="ph ${selected ? 'ph-check-circle-fill' : 'ph-circle'} sim-product-option-check" aria-hidden="true"></i>
                    </button>
                `;
            }).join('')
            : '<div class="sim-empty">Nenhum produto encontrado. Tente outro nome ou altere o filtro.</div>';
    }

    function renderLimitMode() {
        document.querySelectorAll('[data-limit-mode]').forEach(button => {
            const active = button.dataset.limitMode === (state.useProductLimits ? 'configured' : 'free');
            button.classList.toggle('is-active',active);
        });

        document.querySelectorAll('[data-limit-check]').forEach(icon => {
            const active = icon.dataset.limitCheck === (state.useProductLimits ? 'configured' : 'free');
            icon.className = `sim-mode-check ph ${active ? 'ph-check-circle-fill' : 'ph-circle'}`;
        });
    }

    function limitInfoText(row) {
        const configured = configuredLimitFor(row.product);

        if (!Number.isFinite(configured)) {
            return 'Sem limite individual.';
        }

        if (state.useProductLimits) {
            return `Limite atual do projeto: ${quantity(configured)} ${row.product.unit || 'un'}. Limite em uso.`;
        }

        return `Limite atual do projeto: ${quantity(configured)} ${row.product.unit || 'un'}. Apenas informativo.`;
    }

    function capacityDescription(row,max) {
        if (state.selected.size === 1) {
            return state.useProductLimits
                ? 'Máximo disponível.'
                : 'Máximo pela cota.';
        }

        return state.useProductLimits
            ? 'Máximo disponível.'
            : 'Máximo após os outros produtos.';
    }

    function renderSimulation() {
        clampAllEntries();
        renderLimitMode();
        renderSelectedFallback();

        const result = totals();
        const budget = quotaValue();
        const available = Math.max(0,budget - result.total);

        document.getElementById('sim-budget').textContent = money(budget);
        document.getElementById('sim-total').textContent = money(result.total);
        document.getElementById('sim-balance').textContent = money(available);
        document.getElementById('sim-progress').style.width = `${budget > 0 ? Math.min(100,result.total / budget * 100) : 0}%`;

        document.getElementById('sim-allocation-list').innerHTML = result.rows.length
            ? result.rows.map(row => {
                const productId = Number(row.product.product_id);
                const max = maxQuantityFor(productId);
                const fullQuotaQty = theoreticalFullQuotaQuantity(row);
                const fullQuotaValue = fullQuotaQty * row.price;

                const options = (row.product.destinations || []).map(destination => `
                    <option
                        value="${Number(destination.customer_id)}"
                        ${Number(destination.customer_id) === Number(row.destination.customer_id) ? 'selected' : ''}
                    >
                        ${escapeHtml(destination.customer)} · ${money(destination.price)}
                    </option>
                `).join('');

                return `
                    <article class="sim-allocation" data-allocation="${productId}">
                        <header class="sim-allocation-head">
                            <span class="sim-allocation-icon" aria-hidden="true">
                                ${campoProductImage(row.product)}
                            </span>

                            <span class="sim-allocation-product">
                                <strong>${escapeHtml(row.product.product_name)}</strong>
                                <span>${money(row.price)} por ${escapeHtml(row.product.unit || 'un')}</span>
                            </span>

                            <strong class="sim-row-total" data-row-total="${productId}">${money(row.total)}</strong>
                        </header>

                        <div class="sim-allocation-body">
                            <div class="sim-capacity">
                                <span class="sim-capacity-icon" aria-hidden="true">
                                    <i class="ph-duotone ph-gauge"></i>
                                </span>

                                <span class="sim-capacity-copy">
                                    <strong>Você pode entregar até</strong>
                                    <span data-capacity-description="${productId}">${escapeHtml(capacityDescription(row,max))}</span>
                                </span>

                                <strong class="sim-capacity-value" data-capacity-value="${productId}">
                                    ${quantity(max)} ${escapeHtml(row.product.unit || 'un')}
                                </strong>
                            </div>

                            ${state.selected.size === 1 ? `
                                <div class="sim-limit-info">
                                    <i class="ph ph-lightbulb" aria-hidden="true"></i>
                                    <span>
                                        Se toda a cota fosse usada neste produto pelo preço atual,
                                        seriam aproximadamente <strong>${quantity(fullQuotaQty)} ${escapeHtml(row.product.unit || 'un')}</strong>,
                                        correspondendo a <strong>${money(fullQuotaValue)}</strong>.
                                    </span>
                                </div>
                            ` : ''}

                            <div class="sim-limit-info">
                                <i class="ph ph-ruler" aria-hidden="true"></i>
                                <span data-limit-info="${productId}">${escapeHtml(limitInfoText(row))}</span>
                            </div>

                            <div class="sim-allocation-grid">
                                <div class="sim-field">
                                    <label>Preço e destino</label>
                                    <select class="sim-select" data-destination-product="${productId}">
                                        ${options}
                                    </select>
                                </div>

                                <div class="sim-field">
                                    <label>
                                        <span>Quantidade (${escapeHtml(row.product.unit || 'un')})</span>
                                        <span data-current-max-label="${productId}">máx. ${quantity(max)}</span>
                                    </label>

                                    <div class="sim-quantity-control">
                                        <input
                                            class="sim-range"
                                            type="range"
                                            min="0"
                                            max="${Math.max(max,0.001)}"
                                            step="0.001"
                                            value="${Math.min(row.quantity,max)}"
                                            data-range-product="${productId}"
                                        >

                                        <input
                                            class="sim-input sim-quantity-input"
                                            type="number"
                                            min="0"
                                            max="${max}"
                                            step="0.001"
                                            inputmode="decimal"
                                            value="${row.quantity || ''}"
                                            data-quantity-product="${productId}"
                                        >
                                    </div>
                                </div>
                            </div>

                            <div class="sim-allocation-actions">
                                <button class="sim-small-button primary-soft" type="button" data-fill-product="${productId}">
                                    <i class="ph ph-arrow-line-up"></i>
                                    Usar máximo
                                </button>

                                <button class="sim-small-button danger" type="button" data-remove-product="${productId}">
                                    <i class="ph ph-trash"></i>
                                    Remover
                                </button>
                            </div>
                        </div>
                    </article>
                `;
            }).join('')
            : '<div class="sim-empty">Nenhum produto selecionado.</div>';
    }

    function refreshSimulationValues() {
        clampAllEntries();

        const result = totals();
        const budget = quotaValue();
        const available = Math.max(0,budget - result.total);

        document.getElementById('sim-total').textContent = money(result.total);
        document.getElementById('sim-balance').textContent = money(available);
        document.getElementById('sim-progress').style.width = `${budget > 0 ? Math.min(100,result.total / budget * 100) : 0}%`;

        result.rows.forEach(row => {
            const id = Number(row.product.product_id);
            const max = maxQuantityFor(id);

            const totalElement = document.querySelector(`[data-row-total="${id}"]`);
            if (totalElement) totalElement.textContent = money(row.total);

            const capacityValue = document.querySelector(`[data-capacity-value="${id}"]`);
            if (capacityValue) capacityValue.textContent = `${quantity(max)} ${row.product.unit || 'un'}`;

            const capacityDescriptionElement = document.querySelector(`[data-capacity-description="${id}"]`);
            if (capacityDescriptionElement) capacityDescriptionElement.textContent = capacityDescription(row,max);

            const limitInfo = document.querySelector(`[data-limit-info="${id}"]`);
            if (limitInfo) limitInfo.textContent = limitInfoText(row);

            const maxLabel = document.querySelector(`[data-current-max-label="${id}"]`);
            if (maxLabel) maxLabel.textContent = `máx. ${quantity(max)}`;

            const range = document.querySelector(`[data-range-product="${id}"]`);
            const input = document.querySelector(`[data-quantity-product="${id}"]`);

            if (range) {
                range.max = Math.max(max,0.001);
                if (document.activeElement !== range) range.value = Math.min(row.entry.quantity,max);
            }

            if (input) {
                input.max = max;
                if (document.activeElement !== input) input.value = row.entry.quantity || '';
            }
        });
    }

    function updateQuantity(productId,value) {
        const id = Number(productId);
        const entry = state.selected.get(id);
        if (!entry) return;

        const requested = value === ''
            ? 0
            : Math.max(0,Number(String(value).replace(',','.')) || 0);

        entry.quantity = requested;
        const max = maxQuantityFor(id);

        if (requested > max + EPSILON) {
            entry.quantity = max;
            showToast(`O máximo disponível para este produto é ${quantity(max)} ${productFor(id)?.unit || 'un'}.`);
        } else {
            entry.quantity = floorQuantity(requested);
        }

        const range = document.querySelector(`[data-range-product="${id}"]`);
        const input = document.querySelector(`[data-quantity-product="${id}"]`);

        if (range && document.activeElement !== range) range.value = entry.quantity;
        if (input && document.activeElement !== input) input.value = entry.quantity || '';

        refreshSimulationValues();
    }

    function validateCurrentStep() {
        document.getElementById('sim-quota-error').hidden = true;
        document.getElementById('sim-products-error').hidden = true;

        if (state.step === 0 && quotaValue() <= 0) {
            const error = document.getElementById('sim-quota-error');
            error.textContent = 'Informe um valor maior que zero para continuar.';
            error.hidden = false;
            return false;
        }

        if (state.step === 1 && state.selected.size === 0) {
            const error = document.getElementById('sim-products-error');
            error.textContent = 'Selecione pelo menos um produto para continuar.';
            error.hidden = false;
            return false;
        }

        return true;
    }

    /* ======================================================
       Histórico: SOMENTE JSON
       ====================================================== */

    function sanitizeHistoryItem(item) {
        if (!item || !Array.isArray(item.rows)) return null;

        const rows = item.rows.map(row => ({
            productId:Number(row.productId),
            destinationId:Number(row.destinationId),
            quantity:Math.max(0,Number(row.quantity || 0)),
        })).filter(row => Number.isFinite(row.productId) && Number.isFinite(row.destinationId));

        if (!rows.length) return null;

        return {
            id:/^[a-z0-9-]+$/i.test(String(item.id || ''))
                ? String(item.id)
                : `${Date.now()}-${Math.random().toString(36).slice(2,7)}`,
            createdAt:Number(item.createdAt || Date.now()),
            quotaMode:item.quotaMode === 'remaining' ? 'remaining' : 'custom',
            customQuota:Number(item.customQuota || 0),
            budget:Number(item.budget || item.customQuota || 0),
            total:Number(item.total || 0),
            useProductLimits:Boolean(item.useProductLimits),
            rows,
        };
    }

    function persistHistory() {
        try {
            localStorage.setItem(historyKey,JSON.stringify(state.history.slice(0,12)));
            return true;
        } catch (error) {
            showToast('Não foi possível salvar a simulação neste aparelho.');
            return false;
        }
    }

    function readHistory() {
        try {
            const cutoff = Date.now() - 60 * 24 * 60 * 60 * 1000;
            const current = JSON.parse(localStorage.getItem(historyKey) || '[]');
            const legacy = JSON.parse(localStorage.getItem(legacyHistoryKey) || '[]');

            const merged = [
                ...(Array.isArray(current) ? current : []),
                ...(Array.isArray(legacy) ? legacy : []),
            ];

            const seen = new Set();
            state.history = merged
                .map(sanitizeHistoryItem)
                .filter(Boolean)
                .filter(item => item.createdAt >= cutoff)
                .filter(item => {
                    if (seen.has(item.id)) return false;
                    seen.add(item.id);
                    return true;
                })
                .sort((a,b) => b.createdAt - a.createdAt)
                .slice(0,12);

            /*
             * Regrava imediatamente sem o antigo campo image/base64.
             * Se existia histórico v1 com imagens, ele é migrado para JSON
             * e a chave antiga é removida para liberar o espaço ocupado.
             */
            persistHistory();
            if (legacyHistoryKey && legacyHistoryKey !== historyKey) {
                localStorage.removeItem(legacyHistoryKey);
            }
        } catch (error) {
            state.history = [];
        }

        renderHistory();
    }

    function recordRows(record) {
        return (record.rows || []).map(saved => {
            const product = productFor(saved.productId);
            if (!product) return null;

            const entry = {
                productId:Number(saved.productId),
                destinationId:Number(saved.destinationId),
                quantity:Number(saved.quantity || 0),
            };

            const destination = destinationFor(entry,product);
            const price = Number(destination?.price || 0);
            if (!destination || !(price > 0)) return null;

            return {
                entry,
                product,
                destination,
                price,
                quantity:entry.quantity,
                total:entry.quantity * price,
            };
        }).filter(Boolean);
    }

    function currentRecord() {
        const result = totals();
        const positiveRows = result.rows.filter(row => row.quantity > EPSILON);
        if (!positiveRows.length) return null;

        return {
            id:`${Date.now()}-${Math.random().toString(36).slice(2,7)}`,
            createdAt:Date.now(),
            capturedAt:Date.now(),
            isRealQuotaSnapshot:false,
            quotaMode:state.quotaMode,
            customQuota:state.customQuota,
            budget:quotaValue(),
            total:positiveRows.reduce((sum,row) => sum + row.total,0),
            useProductLimits:state.useProductLimits,
            rows:positiveRows.map(row => ({
                productId:Number(row.product.product_id),
                destinationId:Number(row.destination.customer_id),
                quantity:row.quantity,
            })),
        };
    }

    function realQuotaRecord() {
        const capturedAt = state.capturedAt
            ? new Date(state.capturedAt).getTime()
            : Date.now();
        const rows = state.products
            .filter(product => product.delivery_enabled)
            .map(product => {
                const remaining = Number(product.remaining_quantity);
                const destination = [...(product.destinations || [])]
                    .filter(item => Number(item.price) > 0)
                    .sort((left,right) => Number(right.price) - Number(left.price))[0];

                if (!Number.isFinite(remaining) || remaining <= EPSILON || !destination) {
                    return null;
                }

                return {
                    productId:Number(product.product_id),
                    destinationId:Number(destination.customer_id),
                    quantity:remaining,
                };
            })
            .filter(Boolean);

        if (!rows.length) return null;

        return {
            id:`real-${Date.now()}`,
            createdAt:capturedAt,
            capturedAt,
            isRealQuotaSnapshot:true,
            quotaMode:'remaining',
            customQuota:0,
            budget:Number(state.summary.financial_remaining || 0),
            useProductLimits:true,
            rows,
        };
    }

    function renderHistory() {
        const section = document.getElementById('sim-history');
        section.hidden = state.history.length === 0;

        document.getElementById('sim-history-count').textContent = `${state.history.length} ${state.history.length === 1 ? 'simulação salva neste aparelho' : 'simulações salvas neste aparelho'}`;

        document.getElementById('sim-history-list').innerHTML = state.history.map(item => {
            const rows = recordRows(item);
            const total = rows.reduce((sum,row) => sum + row.total,0);

            return `
                <article class="sim-history-card">
                    <div class="sim-history-card-head">
                        <span class="sim-history-card-icon" aria-hidden="true">
                            <i class="ph-duotone ph-floppy-disk"></i>
                        </span>
                        <div>
                            <strong>${money(total || item.total)} · ${item.rows.length} produto(s)</strong>
                            <span>${new Date(item.createdAt).toLocaleString('pt-BR')} · ${item.useProductLimits ? 'com limites atuais' : 'estudo livre'}</span>
                        </div>
                    </div>

                    <div class="sim-history-actions">
                        <button class="sim-small-button" type="button" data-open-history="${item.id}">
                            <i class="ph ph-arrow-u-up-left"></i>
                            Abrir
                        </button>

                        <button class="sim-small-button primary-soft" type="button" data-share-history="${item.id}">
                            <i class="ph ph-share-network"></i>
                            Compartilhar
                        </button>

                        <button class="sim-small-button" type="button" data-download-history="${item.id}">
                            <i class="ph ph-download-simple"></i>
                            Baixar imagem
                        </button>

                        <button class="sim-small-button danger" type="button" data-delete-history="${item.id}">
                            <i class="ph ph-trash"></i>
                            Excluir
                        </button>
                    </div>
                </article>
            `;
        }).join('');
    }

    function saveCurrentSimulation() {
        const record = currentRecord();
        if (!record) {
            showToast('Defina pelo menos uma quantidade antes de salvar.');
            return;
        }

        state.history = [record,...state.history].slice(0,12);

        if (persistHistory()) {
            renderHistory();
            showToast('Simulação salva neste aparelho.');
        }
    }

    function restoreHistory(item) {
        state.quotaMode = item.quotaMode === 'remaining' ? 'remaining' : 'custom';
        state.customQuota = Number(item.customQuota || item.budget || 0);
        state.useProductLimits = Boolean(item.useProductLimits);
        state.selected.clear();

        item.rows.forEach(row => {
            if (productFor(row.productId)) {
                state.selected.set(Number(row.productId),{
                    productId:Number(row.productId),
                    destinationId:Number(row.destinationId),
                    quantity:Number(row.quantity || 0),
                });
            }
        });

        clampAllEntries();
        setStep(2);
    }

    /* ======================================================
       Imagem gerada somente sob demanda
       ====================================================== */

    function shareRows(record) {
        return recordRows(record).filter(row => row.quantity > EPSILON);
    }

    function drawRoundRect(c, x, y, w, h, r) {
        const radii = Array.isArray(r) ? r : [r, r, r, r];
        const [tl, tr, br, bl] = radii.map(v => Math.max(0, Math.min(v, Math.min(w, h) / 2)));
        c.beginPath();
        c.moveTo(x + tl, y);
        c.lineTo(x + w - tr, y);
        c.quadraticCurveTo(x + w, y, x + w, y + tr);
        c.lineTo(x + w, y + h - br);
        c.quadraticCurveTo(x + w, y + h, x + w - br, y + h);
        c.lineTo(x + bl, y + h);
        c.quadraticCurveTo(x, y + h, x, y + h - bl);
        c.lineTo(x, y + tl);
        c.quadraticCurveTo(x, y, x + tl, y);
        c.closePath();
    }

    function wrapCanvasLines(c, text, maxWidth, maxLines = 2) {
        const words = String(text || '').trim().split(/\s+/).filter(Boolean);
        if (!words.length) return [''];
        const lines = [];
        let current = '';
        for (const word of words) {
            const candidate = current ? `${current} ${word}` : word;
            if (c.measureText(candidate).width <= maxWidth || !current) {
                current = candidate;
            } else {
                lines.push(current);
                current = word;
                if (lines.length === maxLines - 1) break;
            }
        }
        if (current) {
            if (lines.length === maxLines - 1 && words.length > 0) {
                let tail = current;
                const used = lines.join(' ').split(/\s+/).length;
                const remaining = words.slice(used).join(' ');
                if (remaining && remaining !== current) tail = remaining;
                while (tail.length > 3 && c.measureText(tail).width > maxWidth) {
                    tail = tail.slice(0, -4) + '…';
                }
                lines.push(tail);
            } else {
                lines.push(current);
            }
        }
        return lines.slice(0, maxLines);
    }

    function canvasForRecord(record) {
        const allRows = shareRows(record);
        const rows = allRows.slice(0, 200);
        const total = allRows.reduce((sum, row) => sum + row.total, 0);
        const capturedAt = new Date(record.capturedAt || record.createdAt || Date.now());
        const realSnapshot = Boolean(record.isRealQuotaSnapshot);

        const scale = 2;
        const fontFamily = '"Plus Jakarta Sans", "Inter", system-ui, -apple-system, Arial, sans-serif';
        const logicalWidth = 960;
        const outerPad = 28;
        const cardX = outerPad;
        const cardY = outerPad;
        const cardW = logicalWidth - outerPad * 2;
        const heroH = 196;
        const kpiGap = 14;
        const kpiY = cardY + heroH + 22;
        const kpiH = 82;
        const tableX = cardX + 28;
        const tableW = cardW - 56;
        const tableHeaderH = 48;
        const tableY = kpiY + kpiH + 22;

        // Pre-measure wrapped product rows so long names never clip.
        const measureCanvas = document.createElement('canvas');
        const mc = measureCanvas.getContext('2d');
        mc.font = `700 17px ${fontFamily}`;
        const rowLayouts = rows.map(row => {
            const qtyLabel = `${quantity(row.quantity)} ${row.product.unit || 'un'}`;
            const pillW = Math.max(118, Math.ceil(mc.measureText(qtyLabel).width) + 34);
            const nameMaxW = tableW - pillW - 56;
            const lines = wrapCanvasLines(mc, row.product.product_name, nameMaxW, 2);
            const height = lines.length > 1 ? 76 : 62;
            return { row, qtyLabel, pillW, lines, height };
        });

        const tableBodyH = Math.max(64, rowLayouts.reduce((sum, item) => sum + item.height, 0));
        const footerH = 66;
        const cardH = heroH + 22 + kpiH + 22 + tableHeaderH + tableBodyH + footerH;
        const logicalHeight = outerPad * 2 + cardH;

        const canvas = document.createElement('canvas');
        canvas.width = logicalWidth * scale;
        canvas.height = logicalHeight * scale;

        const c = canvas.getContext('2d');
        c.scale(scale, scale);

        // Fundo alabastro suave Sinorb Campo
        c.fillStyle = '#eff3ee';
        c.fillRect(0, 0, logicalWidth, logicalHeight);

        // Sombra e container principal arredondado
        c.save();
        c.shadowColor = 'rgba(15, 42, 31, 0.10)';
        c.shadowBlur = 26;
        c.shadowOffsetY = 8;
        c.fillStyle = '#ffffff';
        drawRoundRect(c, cardX, cardY, cardW, cardH, 24);
        c.fill();
        c.restore();

        c.strokeStyle = '#d6e0d8';
        c.lineWidth = 1.25;
        drawRoundRect(c, cardX, cardY, cardW, cardH, 24);
        c.stroke();

        // Hero Esmeralda recortado no topo do card
        c.save();
        drawRoundRect(c, cardX, cardY, cardW, heroH, [24, 24, 0, 0]);
        c.clip();

        const heroGrad = c.createLinearGradient(cardX, cardY, cardX + cardW, cardY + heroH);
        heroGrad.addColorStop(0, '#173c2e');
        heroGrad.addColorStop(1, '#0f2a20');
        c.fillStyle = heroGrad;
        c.fillRect(cardX, cardY, cardW, heroH);

        // Barra superior lima Campo
        c.fillStyle = '#c7f464';
        c.fillRect(cardX, cardY, cardW, 5);

        // Anéis decorativos sutis iguais ao Hero do app
        c.strokeStyle = 'rgba(199, 244, 100, 0.12)';
        c.lineWidth = 1.2;
        [70, 108, 146, 184].forEach(radius => {
            c.beginPath();
            c.arc(cardX + cardW - 64, cardY + 56, radius, 0, Math.PI * 2);
            c.stroke();
        });

        // Eyebrow pill
        const badgeText = realSnapshot ? 'SINORB · COTAS REAIS' : 'SINORB · COTAS PARA ENTREGA';
        c.font = `800 11.5px ${fontFamily}`;
        const badgeW = c.measureText(badgeText).width + 26;
        c.fillStyle = 'rgba(199, 244, 100, 0.16)';
        drawRoundRect(c, cardX + 34, cardY + 26, badgeW, 26, 999);
        c.fill();
        c.strokeStyle = 'rgba(199, 244, 100, 0.36)';
        c.lineWidth = 1;
        c.stroke();
        c.fillStyle = '#c7f464';
        c.fillText(badgeText, cardX + 47, cardY + 43.5);

        // Título, Associado, Projeto e Data
        c.fillStyle = '#f6fbf7';
        c.font = `800 29px ${fontFamily}`;
        c.fillText(realSnapshot ? 'Cotas reais disponíveis' : 'Cotas de produtos para entrega', cardX + 34, cardY + 92);

        c.fillStyle = '#d9f99d';
        c.font = `700 21px ${fontFamily}`;
        c.fillText(String(ASSOCIATE_NAME || '').slice(0, 62), cardX + 34, cardY + 128);

        c.fillStyle = 'rgba(246, 251, 247, 0.80)';
        c.font = `500 14.5px ${fontFamily}`;
        const metaLine = `${String(PROJECT_TITLE || '').slice(0, 56)}  ·  Posição em ${capturedAt.toLocaleString('pt-BR')}`;
        c.fillText(metaLine, cardX + 34, cardY + 162);
        c.restore();

        // 3 Cards KPI arredondados
        const kpiW = (tableW - kpiGap * 2) / 3;
        const refLabel = realSnapshot ? 'Cotas reais' : (record.useProductLimits ? 'Cotas atuais' : 'Simulação');
        const kpis = [
            { label: 'PRODUTOS INFORMADOS', value: String(allRows.length), accent: '#1d2922', dot: null },
            { label: 'VALOR ESTIMADO', value: money(total), accent: '#173c2e', dot: null },
            { label: 'REFERÊNCIA USADA', value: refLabel, accent: '#173c2e', dot: realSnapshot || record.useProductLimits ? '#22864c' : '#c38418' },
        ];
        kpis.forEach((kpi, i) => {
            const x = tableX + i * (kpiW + kpiGap);
            c.fillStyle = '#f5f8f4';
            drawRoundRect(c, x, kpiY, kpiW, kpiH, 14);
            c.fill();
            c.strokeStyle = '#dce5dd';
            c.lineWidth = 1;
            c.stroke();

            c.fillStyle = '#607065';
            c.font = `700 11.5px ${fontFamily}`;
            c.fillText(kpi.label, x + 18, kpiY + 30);

            let textX = x + 18;
            if (kpi.dot) {
                c.fillStyle = kpi.dot;
                c.beginPath();
                c.arc(textX + 5, kpiY + 54, 5, 0, Math.PI * 2);
                c.fill();
                textX += 18;
            }
            c.fillStyle = kpi.accent;
            c.font = `800 22px ${fontFamily}`;
            c.fillText(kpi.value, textX, kpiY + 62);
        });

        // Container da tabela arredondado
        const totalTableH = tableHeaderH + tableBodyH;
        c.fillStyle = '#ffffff';
        drawRoundRect(c, tableX, tableY, tableW, totalTableH, 16);
        c.fill();

        // Cabeçalho Esmeralda da tabela
        c.save();
        drawRoundRect(c, tableX, tableY, tableW, tableHeaderH, [16, 16, 0, 0]);
        c.clip();
        c.fillStyle = '#173c2e';
        c.fillRect(tableX, tableY, tableW, tableHeaderH);
        c.fillStyle = '#d9f99d';
        c.font = `800 12.5px ${fontFamily}`;
        c.fillText('PRODUTO', tableX + 20, tableY + 29);
        c.textAlign = 'right';
        c.fillText('COTA PARA ENTREGA', tableX + tableW - 20, tableY + 29);
        c.textAlign = 'left';
        c.restore();

        // Linhas da tabela com zebra suave e pílula esmeralda na quantidade
        let cursorY = tableY + tableHeaderH;
        rowLayouts.forEach((item, index) => {
            const isLast = index === rowLayouts.length - 1;
            c.save();
            if (isLast) {
                drawRoundRect(c, tableX, cursorY, tableW, item.height, [0, 0, 16, 16]);
                c.clip();
            }
            c.fillStyle = index % 2 === 1 ? '#f8faf7' : '#ffffff';
            c.fillRect(tableX, cursorY, tableW, item.height);

            if (!isLast) {
                c.strokeStyle = '#e6ede7';
                c.lineWidth = 1;
                c.beginPath();
                c.moveTo(tableX + 18, cursorY + item.height);
                c.lineTo(tableX + tableW - 18, cursorY + item.height);
                c.stroke();
            }

            c.fillStyle = '#13261d';
            c.font = `700 17px ${fontFamily}`;
            if (item.lines.length === 1) {
                c.fillText(item.lines[0], tableX + 20, cursorY + item.height / 2 + 6);
            } else {
                c.fillText(item.lines[0], tableX + 20, cursorY + 30);
                c.fillText(item.lines[1], tableX + 20, cursorY + 54);
            }

            const pillH = 38;
            const pillX = tableX + tableW - item.pillW - 16;
            const pillY = cursorY + (item.height - pillH) / 2;
            c.fillStyle = '#e8f5ec';
            drawRoundRect(c, pillX, pillY, item.pillW, pillH, 10);
            c.fill();
            c.strokeStyle = '#c9e6d2';
            c.lineWidth = 1;
            c.stroke();

            c.fillStyle = '#173c2e';
            c.font = `800 17px ${fontFamily}`;
            c.textAlign = 'center';
            c.fillText(item.qtyLabel, pillX + item.pillW / 2, pillY + 25);
            c.textAlign = 'left';
            c.restore();

            cursorY += item.height;
        });

        c.strokeStyle = '#dce5dd';
        c.lineWidth = 1.2;
        drawRoundRect(c, tableX, tableY, tableW, totalTableH, 16);
        c.stroke();

        // Rodapé Sinorb Campo
        const footY = tableY + totalTableH + 14;
        c.strokeStyle = '#e6ede7';
        c.lineWidth = 1;
        c.beginPath();
        c.moveTo(tableX, footY);
        c.lineTo(tableX + tableW, footY);
        c.stroke();

        const noteText = allRows.length > 200
            ? `+ ${allRows.length - 200} produto(s) não exibido(s) nesta imagem`
            : (realSnapshot
                ? 'Retrato das cotas reais disponíveis na data e hora indicadas acima.'
                : (record.useProductLimits
                    ? 'Valores calculados considerando as cotas atuais do associado.'
                    : 'Simulação informativa: confirme as cotas atuais antes da entrega.'));

        c.fillStyle = realSnapshot || record.useProductLimits ? '#22864c' : '#c38418';
        c.beginPath();
        c.arc(tableX + 6, footY + 28, 4.5, 0, Math.PI * 2);
        c.fill();

        c.fillStyle = '#2d5a45';
        c.font = `600 13.5px ${fontFamily}`;
        c.fillText(noteText, tableX + 18, footY + 33);

        c.fillStyle = '#7a8a80';
        c.font = `700 12.5px ${fontFamily}`;
        c.textAlign = 'right';
        c.fillText('Sinorb Campo', tableX + tableW, footY + 33);
        c.textAlign = 'left';

        return canvas;
    }

    function canvasToBlob(canvas) {
        return new Promise((resolve,reject) => {
            canvas.toBlob(blob => {
                if (blob) resolve(blob);
                else reject(new Error('Não foi possível gerar a imagem.'));
            },'image/png');
        });
    }

    async function imageFileForRecord(record) {
        const blob = await canvasToBlob(canvasForRecord(record));
        const associateSlug = String(ASSOCIATE_NAME || 'associado')
            .normalize('NFD')
            .replace(/[\u0300-\u036f]/g,'')
            .replace(/[^a-zA-Z0-9]+/g,'-')
            .replace(/^-|-$/g,'')
            .toLowerCase();

        return new File(
            [blob],
            `${record.isRealQuotaSnapshot ? 'cotas-reais' : 'cotas'}-${associateSlug}-${new Date(record.capturedAt || record.createdAt || Date.now()).toISOString().slice(0,10)}.png`,
            {type:'image/png'}
        );
    }

    function textForRecord(record) {
        const rows = shareRows(record);
        const total = rows.reduce((sum,row) => sum + row.total,0);
        const capturedAt = new Date(record.capturedAt || record.createdAt || Date.now());
        const realSnapshot = Boolean(record.isRealQuotaSnapshot);
        const lines = [
            realSnapshot ? '*COTAS REAIS DISPONÍVEIS*' : '*COTAS DE PRODUTOS PARA ENTREGA*',
            `*Associado:* ${ASSOCIATE_NAME}`,
            `*Projeto:* ${PROJECT_TITLE}`,
            `*Posição em:* ${capturedAt.toLocaleString('pt-BR')}`,
            '',
            '*PRODUTO | COTA PARA ENTREGA*',
            ...rows.map(row => `• ${row.product.product_name} — *${quantity(row.quantity)} ${row.product.unit || 'un'}*`),
            '',
            `*Valor estimado:* ${money(total)}`,
            realSnapshot
                ? '_Retrato das cotas reais disponíveis nesta data e hora._'
                : (record.useProductLimits
                    ? '_Quantidades calculadas considerando as cotas atuais._'
                    : '_Simulação informativa. Confirme as cotas atuais antes da entrega._'),
        ];

        return lines.join('\n');
    }

    function closeShareSheet() {
        shareSheet.hidden = true;
        state.shareRecord = null;
    }

    function openShareSheet(record) {
        state.shareRecord = record;
        document.getElementById('sim-share-title').textContent = record.isRealQuotaSnapshot
            ? 'Compartilhar cotas reais'
            : 'Compartilhar cotas de produtos';
        shareSheet.hidden = false;
        document.getElementById('sim-share-image')?.focus();
    }

    async function shareImageRecord(record) {
        try {
            const file = await imageFileForRecord(record);
            const realSnapshot = Boolean(record.isRealQuotaSnapshot);
            const shareData = {
                file,
                title:`${realSnapshot ? 'Cotas reais' : 'Cotas de produtos'} - ${ASSOCIATE_NAME}`,
                text:`${realSnapshot ? 'Cotas reais disponíveis' : 'Cotas de produtos'} para ${ASSOCIATE_NAME} · ${PROJECT_TITLE}`,
            };

            await window.SgcShare.image(shareData);
            closeShareSheet();
        } catch (error) {
            if (error?.name === 'AbortError') return;

            window.SgcDiagnostics?.report({
                category:'javascript',
                code:error?.code || 'IMAGE_SHARE_FAILED',
                stage:'simulator.share_image',
                message:error?.message || 'Falha ao compartilhar imagem',
            });
            showToast('Não foi possível compartilhar a imagem. Você ainda pode salvá-la.');
        }
    }

    async function shareTextRecord(record) {
        const text = textForRecord(record);

        try {
            if (typeof navigator.share === 'function') {
                await navigator.share({
                    title:`${record.isRealQuotaSnapshot ? 'Cotas reais' : 'Cotas de produtos'} - ${ASSOCIATE_NAME}`,
                    text,
                });
                closeShareSheet();
                return;
            }

            const whatsappUrl = `https://wa.me/?text=${encodeURIComponent(text)}`;
            const opened = window.open(whatsappUrl,'_blank','noopener,noreferrer');
            if (opened) {
                closeShareSheet();
                return;
            }

            await navigator.clipboard.writeText(text);
            closeShareSheet();
            showToast('Texto copiado. Cole a mensagem no WhatsApp.');
        } catch (error) {
            if (error?.name !== 'AbortError') {
                showToast('Não foi possível compartilhar o texto.');
            }
        }
    }

    async function downloadRecord(record) {
        try {
            const file = await imageFileForRecord(record);
            const url = URL.createObjectURL(file);
            const link = document.createElement('a');
            link.href = url;
            link.download = file.name;
            document.body.appendChild(link);
            link.click();
            link.remove();
            window.setTimeout(() => URL.revokeObjectURL(url),1000);
            return true;
        } catch (error) {
            showToast('Não foi possível gerar a imagem.');
            return false;
        }
    }

    async function shareCurrentSimulation() {
        const record = currentRecord();
        if (!record) {
            showToast('Defina pelo menos uma quantidade antes de compartilhar.');
            return;
        }

        openShareSheet(record);
    }

    /* ======================================================
       Eventos
       ====================================================== */

    root.addEventListener('click',event => {
        const quotaButton = event.target.closest('[data-quota-mode]');
        if (quotaButton && !quotaButton.disabled) {
            state.quotaMode = quotaButton.dataset.quotaMode;
            clampAllEntries();
            renderQuota();
        }

        const filterButton = event.target.closest('[data-product-filter]');
        if (filterButton) {
            state.productFilter = filterButton.dataset.productFilter;
            renderProducts();
        }

        const productButton = event.target.closest('[data-product-id]');
        if (productButton) {
            const productId = Number(productButton.dataset.productId);

            if (state.selected.has(productId)) {
                state.selected.delete(productId);
            } else {
                const product = productFor(productId);
                const destination = [...(product?.destinations || [])].sort(
                    (left,right) => Number(right.price) - Number(left.price)
                )[0];

                if (destination) {
                    state.selected.set(productId,{
                        productId,
                        destinationId:Number(destination.customer_id),
                        quantity:0,
                    });
                }
            }

            renderProducts();
        }

        const chipRemove = event.target.closest('[data-remove-selected-chip]');
        if (chipRemove) {
            state.selected.delete(Number(chipRemove.dataset.removeSelectedChip));
            if (state.step === 1) renderProducts();
            if (state.step === 2) renderSimulation();
        }

        const modeButton = event.target.closest('[data-limit-mode]');
        if (modeButton) {
            state.useProductLimits = modeButton.dataset.limitMode === 'configured';
            clampAllEntries();
            renderSimulation();
        }

        const fillButton = event.target.closest('[data-fill-product]');
        if (fillButton) {
            const id = Number(fillButton.dataset.fillProduct);
            const entry = state.selected.get(id);
            if (entry) {
                entry.quantity = maxQuantityFor(id);
                renderSimulation();
            }
        }

        const removeButton = event.target.closest('[data-remove-product]');
        if (removeButton) {
            state.selected.delete(Number(removeButton.dataset.removeProduct));
            renderSimulation();
        }
    });

    root.addEventListener('input',event => {
        if (event.target.id === 'sim-custom-quota') {
            state.customQuota = Math.max(0,Number(String(event.target.value).replace(',','.')) || 0);
            clampAllEntries();
            renderQuota();
            if (state.step === 2) renderSimulation();
        }

        if (event.target.id === 'sim-product-search') {
            state.search = event.target.value || '';
            renderProducts();
        }

        if (event.target.matches('[data-range-product], [data-quantity-product]')) {
            updateQuantity(
                event.target.dataset.rangeProduct || event.target.dataset.quantityProduct,
                event.target.value
            );
        }
    });

    root.addEventListener('change',event => {
        if (event.target.matches('[data-destination-product]')) {
            const id = Number(event.target.dataset.destinationProduct);
            const entry = state.selected.get(id);

            if (entry) {
                entry.destinationId = Number(event.target.value);
                clampEntry(id,{notify:true});
                renderSimulation();
            }
        }
    });

    previousButton.addEventListener('click',() => {
        if (state.step > 0) {
            setStep(state.step - 1);
        }
    });

    nextButton.addEventListener('click',() => {
        if (validateCurrentStep() && state.step < 2) {
            setStep(state.step + 1);
        }
    });

    saveButton.addEventListener('click',saveCurrentSimulation);
    shareButton.addEventListener('click',shareCurrentSimulation);

    document.getElementById('sim-share-close').addEventListener('click',closeShareSheet);
    document.getElementById('sim-share-image').addEventListener('click',() => {
        if (state.shareRecord) shareImageRecord(state.shareRecord);
    });
    document.getElementById('sim-share-text').addEventListener('click',() => {
        if (state.shareRecord) shareTextRecord(state.shareRecord);
    });
    document.getElementById('sim-save-image').addEventListener('click',async () => {
        if (!state.shareRecord) return;
        if (await downloadRecord(state.shareRecord)) {
            closeShareSheet();
            showToast('Imagem salva com a data e hora das cotas.');
        }
    });
    shareSheet.addEventListener('click',event => {
        if (event.target === shareSheet) closeShareSheet();
    });
    document.addEventListener('keydown',event => {
        if (event.key === 'Escape' && !shareSheet.hidden) closeShareSheet();
    });

    document.getElementById('sim-restart').addEventListener('click',() => {
        state.selected.clear();
        state.search = '';
        state.productFilter = 'enabled';
        state.customQuota = 0;
        state.useProductLimits = state.products.some(product => product.delivery_enabled);
        state.quotaMode = state.summary.financial_remaining !== null
            && Number(state.summary.financial_remaining) > 0
                ? 'remaining'
                : 'custom';
        setStep(0);
    });

    document.getElementById('sim-clear-history').addEventListener('click',() => {
        state.history = [];
        localStorage.removeItem(historyKey);
        if (legacyHistoryKey) localStorage.removeItem(legacyHistoryKey);
        renderHistory();
    });

    document.getElementById('sim-history-list').addEventListener('click',event => {
        const open = event.target.closest('[data-open-history]');
        const share = event.target.closest('[data-share-history]');
        const download = event.target.closest('[data-download-history]');
        const remove = event.target.closest('[data-delete-history]');

        const id = open?.dataset.openHistory
            || share?.dataset.shareHistory
            || download?.dataset.downloadHistory
            || remove?.dataset.deleteHistory;

        const item = state.history.find(historyItem => historyItem.id === id);
        if (!item) return;

        if (open) restoreHistory(item);
        if (share) openShareSheet(item);
        if (download) downloadRecord(item);

        if (remove) {
            state.history = state.history.filter(historyItem => historyItem.id !== id);
            persistHistory();
            renderHistory();
        }
    });

    async function load() {
        nextButton.disabled = true;

        try {
            const response = await fetch(root.dataset.endpoint,{
                headers:{
                    Accept:'application/json',
                    'X-Requested-With':'XMLHttpRequest',
                },
                credentials:'same-origin',
                cache:'no-store',
            });

            if (!response.ok) {
                throw new Error('Não foi possível carregar os dados deste projeto.');
            }

            const data = await response.json();
            state.products = Array.isArray(data.products) ? data.products : [];
            state.summary = data.summary || {};
            state.capturedAt = data.captured_at || new Date().toISOString();
            state.useProductLimits = state.products.some(product => product.delivery_enabled);

            if (
                state.summary.financial_remaining === null
                || Number(state.summary.financial_remaining) <= 0
            ) {
                state.quotaMode = 'custom';
            }

            readHistory();
            setStep(0);

            if (root.dataset.autoShare === 'real-quotas') {
                const record = realQuotaRecord();

                if (record) {
                    openShareSheet(record);
                } else {
                    showToast('Não há cotas reais disponíveis para compartilhar nesta data.');
                }
            }
        } catch (error) {
            showToast(error.message || 'Não foi possível abrir o simulador.');
        } finally {
            nextButton.disabled = false;
        }
    }

    load();
})();
</script>
@endpush
