@extends('layouts.campo')

@section('title', 'Portal do associado')
@section('page-title', 'Portal do associado')
@section('user-role', 'Associado')
@section('notification-permission-entry', 'true')

@include('associate._campo')

@push('styles')
<style>
    /* CampoDot visual language, scoped to the member dashboard. */
    .member-home {
        --home-green: #17392c;
        --home-lime: var(--sgc-accent);
        --home-paper: var(--ui-color-surface, #fafbf6);
        --home-soft: var(--ui-color-surface-soft, #f0f3ec);
        --home-line: var(--ui-color-border, #dce4d8);
        --home-ink: var(--ui-color-text, #20382c);
        --home-muted: var(--ui-color-text-secondary, #68796c);
        --home-positive: var(--ui-color-success, #315844);
        --home-positive-soft: var(--ui-color-success-soft, #e8eee1);
        --home-radius: 18px;
        width: min(100%, 1100px);
        gap: 18px;
        color: var(--home-ink);
    }
    .member-home *, .member-home *::before, .member-home *::after { box-sizing: border-box; }
    .member-home a { text-decoration: none; }
    .member-home .home-hero {
        position: relative;
        isolation: isolate;
        overflow: hidden;
        min-width: 0;
        min-height: 224px;
        padding: clamp(16px, 3vw, 24px);
        display: grid;
        align-content: space-between;
        gap: 24px;
        border-radius: 22px;
        background: var(--home-green);
        color: #f5f8ef;
    }
    .member-home .home-rings {
        position: absolute;
        z-index: -1;
        right: -67px;
        top: -89px;
        width: 280px;
        height: 280px;
        pointer-events: none;
        color: #a9c696;
        opacity: .29;
    }
    .member-home .home-greeting { display: flex; gap: 11px; align-items: center; min-width: 0; }
    .member-home .home-avatar {
        display: grid; flex: 0 0 44px; width: 44px; height: 44px; place-items: center;
        background: #ffffff0d; border: 1px solid #ffffff2e; border-radius: 13px;
        color: var(--home-lime); font-size: 25px;
    }
    .member-home .home-greeting > div { min-width: 0; }
    .member-home .home-greeting h1 { font-size: clamp(1.18rem, 4vw, 1.48rem); font-weight: 750; line-height: 1.2; letter-spacing: -.035em; }
    .member-home .home-greeting p { color: #b9cdbc; font-size: .75rem; margin: 3px 0 0; line-height: 1.3; }
    .member-home .home-balance-row { display: flex; align-items: flex-end; justify-content: space-between; gap: 12px; min-width: 0; }
    .member-home .home-balance { display: grid; gap: 6px; min-width: 0; }
    .member-home .home-balance-label { color: #c8d9c7; font-size: .8rem; font-weight: 500; }
    .member-home .home-balance strong {
        color: #fff; font-size: clamp(1.6rem, 5.6vw, 2.5rem); line-height: 1.06;
        letter-spacing: -.045em; font-weight: 760; font-variant-numeric: tabular-nums; overflow-wrap: anywhere;
    }
    .member-home .home-statement {
        display: inline-flex; min-height: 42px; flex: 0 0 auto; align-items: center; justify-content: center;
        gap: 6px; border-radius: 12px; padding: 9px 12px; background: var(--home-lime); color: #17392c;
        font-size: .78rem; font-weight: 730; white-space: nowrap;
    }
    .member-home .home-statement i { font-size: 15px; }
    .member-home .home-caption { display: flex; align-items: center; gap: 6px; color: #b9cdbc; font-size: .7rem; line-height: 1.3; }
    .member-home .home-caption i { font-size: 13px; color: var(--home-lime); }
    .member-home .home-top { display: grid; gap: 12px; min-width: 0; }
    .member-home .home-metrics {
        display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 8px; min-width: 0;
    }
    .member-home .home-metric {
        min-width: 0; display: flex; align-items: flex-start; flex-direction: column; gap: 10px;
        padding: 13px; border: 1px solid var(--home-line); border-radius: 15px;
        background: var(--home-paper); color: var(--home-ink);
    }
    .member-home .home-metric-top { width: 100%; display: flex; justify-content: space-between; align-items: center; }
    .member-home .home-metric-icon {
        display: grid; width: 34px; height: 34px; place-items: center; border-radius: 10px;
        background: var(--home-positive-soft); color: var(--home-positive); font-size: 19px;
    }
    .member-home .home-metric-icon.is-pending { background: var(--ui-color-warning-soft, #f6efdc); color: var(--ui-color-warning, #95691e); }
    .member-home .home-metric-top > i { color: var(--home-muted); font-size: 14px; }
    .member-home .home-metric-copy { display: grid; gap: 4px; min-width: 0; width: 100%; }
    .member-home .home-metric-copy span { font-size: .73rem; color: var(--home-muted); line-height: 1.3; }
    .member-home .home-metric-copy strong { font-size: clamp(1.05rem, 4.2vw, 1.48rem); font-weight: 750; letter-spacing: -.025em; line-height: 1.15; overflow-wrap: anywhere; font-variant-numeric: tabular-nums; }
    .member-home .home-panel { border: 1px solid var(--home-line); border-radius: var(--home-radius); background: var(--home-paper); padding: 16px; min-width: 0; }
    .member-home .home-section-title { font-size: .95rem; font-weight: 750; letter-spacing: -.025em; }
    .member-home .home-section-heading { display: flex; justify-content: space-between; align-items: center; gap: 8px; margin-bottom: 13px; flex-wrap: wrap; }
    .member-home .home-section-heading h2 { display: flex; align-items: center; gap: 7px; min-width: 0; }
    .member-home .home-link { display: inline-flex; align-items: center; gap: 5px; min-height: 32px; color: var(--home-positive); font-size: .76rem; font-weight: 700; }
    .member-home .home-link i { font-size: 14px; }
    .member-home .home-shortcuts { display: grid; grid-template-columns: repeat(auto-fit, minmax(4.9rem, 1fr)); gap: 8px; }
    .member-home .home-hero.home-hero--identity { min-height: 0; }
    .member-home .home-top > :only-child { grid-column: 1 / -1; }
    .member-home .home-shortcut { display: flex; flex-direction: column; align-items: center; justify-content: flex-start; min-width: 0; min-height: 83px; gap: 8px; padding: 6px 2px; color: var(--home-ink); text-align: center; border-radius: 14px; }
    .member-home .home-shortcut-icon { display: grid; place-items: center; width: 49px; height: 49px; border: 1px solid color-mix(in srgb, var(--sc-tone, var(--home-positive)) 24%, var(--home-line)); border-radius: 16px; background: var(--sc-soft, var(--home-soft)); color: var(--sc-tone, var(--home-positive)); font-size: 24px; transition: background 150ms ease, transform 150ms ease; }
    .member-home .home-shortcut > span:last-child { font-size: .71rem; font-weight: 680; line-height: 1.22; overflow-wrap: normal; word-break: keep-all; hyphens: none; }
    .member-home .home-shortcut[data-sc="projects"] { --sc-tone: #167956; --sc-soft: color-mix(in srgb, #167956 12%, var(--home-paper)); }
    .member-home .home-shortcut[data-sc="deliveries"] { --sc-tone: #b7791f; --sc-soft: color-mix(in srgb, #d97706 13%, var(--home-paper)); }
    .member-home .home-shortcut[data-sc="services"] { --sc-tone: #2563eb; --sc-soft: color-mix(in srgb, #2563eb 11%, var(--home-paper)); }
    .member-home .home-shortcut[data-sc="contributions"] { --sc-tone: #7c3aed; --sc-soft: color-mix(in srgb, #7c3aed 11%, var(--home-paper)); }
    .member-home .home-shortcut[data-sc="ledger"] { --sc-tone: #0f766e; --sc-soft: color-mix(in srgb, #0f766e 12%, var(--home-paper)); }
    .member-home .home-panel-accent { border-top: 3px solid var(--panel-tone, var(--home-positive)); }
    .member-home .home-section-badge { display: inline-grid; place-items: center; width: 28px; height: 28px; border-radius: 9px; background: var(--panel-soft, var(--home-positive-soft)); color: var(--panel-tone, var(--home-positive)); font-size: 16px; flex: 0 0 auto; }
    .member-home .home-identity { padding: 5px 16px; }
    .member-home .home-identity-row { display: flex; align-items: center; min-height: 72px; gap: 12px; color: var(--home-ink); width: 100%; padding: 12px 0; text-align: left; background: transparent; border: 0; }
    .member-home .home-identity-row + .home-identity-row, .member-home .home-identity form { border-top: 1px solid var(--home-line); }
    .member-home .home-identity form { margin: 0; }
    .member-home .home-identity form:first-child { border-top: 0; }
    .member-home .home-identity-icon { display: grid; width: 43px; height: 43px; flex: 0 0 43px; place-items: center; border-radius: 13px; background: var(--home-positive-soft); color: var(--home-positive); font-size: 22px; }
    .member-home .home-identity-copy { display: grid; flex: 1; min-width: 0; gap: 4px; }
    .member-home .home-identity-copy strong { font-size: .85rem; font-weight: 720; line-height: 1.25; overflow-wrap: anywhere; }
    .member-home .home-identity-copy small { font-size: .72rem; color: var(--home-muted); line-height: 1.4; }
    .member-home .home-identity-row > i { margin-left: auto; color: var(--home-muted); font-size: 16px; }
    .member-home .home-identity-row.is-logout { min-height: 58px; }
    .member-home .home-identity-row.is-logout .home-identity-icon { width: 32px; height: 32px; flex-basis: 32px; font-size: 18px; background: transparent; color: var(--home-muted); }
    .member-home .home-body { display: grid; gap: 12px; min-width: 0; }
    .member-home .home-contributions:empty { display: none; }
    .member-home .home-activity-grid { display: grid; gap: 12px; min-width: 0; }
    .member-home .home-feed { min-width: 0; }
    .member-home .home-feed .member-record { padding: 13px 0; }
    .member-home .home-feed .member-record:last-child { padding-bottom: 0; }
    .member-home .home-feed .member-record-copy > strong { font-size: .86rem; }
    .member-home .home-feed .member-record-copy > span { font-size: .74rem; }
    .member-home .home-feed .member-icon { width: 38px; height: 38px; border-radius: 12px; }
    .member-home .home-feed .member-chip { font-size: .69rem; }
    .member-home .home-skeleton-list { display: grid; gap: 10px; }
    .member-home .home-skeleton-row { display: flex; align-items: center; gap: 10px; min-height: 48px; }
    .member-home .home-skeleton-row + .home-skeleton-row { border-top: 1px solid var(--home-line); padding-top: 10px; }
    .member-home .home-skeleton-row .portal-skeleton { margin: 0; min-height: 0; animation: member-loading 1.2s ease-in-out infinite alternate; }
    .member-home .home-skeleton-avatar { width: 37px; height: 37px; flex: 0 0 37px; border-radius: 11px !important; }
    .member-home .home-skeleton-copy { display: grid; gap: 7px; flex: 1; }
    .member-home .home-skeleton-title { width: 65%; height: 10px; }
    .member-home .home-skeleton-sub { width: 42%; height: 8px; }
    .member-home .home-skeleton-value { width: 46px; height: 12px; }
    .member-home .home-financial { padding: 4px 16px; }
    .member-home .home-financial summary { display: flex; align-items: center; gap: 11px; min-height: 62px; color: var(--home-ink); }
    .member-home .home-financial summary .home-identity-copy { flex: 1; }
    .member-home .home-financial summary::after { margin-left: 4px; }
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
        display: flex;
        justify-content: space-between;
        align-items: center;
        gap: 10px;
        padding: 12px 0;
        border: 0;
        border-radius: 0;
        background: transparent;
    }
    .member-home .home-financial .member-details-body .member-metric + .member-metric {
        border-top: 1px solid var(--home-line);
    }
    .member-home .home-financial dt { font-size: .8rem; color: var(--home-muted); font-weight: 600; }
    .member-home .home-financial dd { font-size: .9rem; color: var(--home-ink); font-weight: 800; text-align: right; font-variant-numeric: tabular-nums; }
    .member-home [data-member-dashboard-error]:not([hidden]) { border-radius: 12px; }
    .member-home .home-metric:hover, .member-home .home-identity-row:hover { color: var(--home-ink); }
    @media (hover: hover) {
        .member-home .home-shortcut:hover .home-shortcut-icon { transform: translateY(-2px); background: var(--home-positive-soft); }
        .member-home .home-statement:hover { filter: brightness(1.06); }
        .member-home .home-metric:hover { background: var(--home-soft); }
        .member-home .home-link:hover { text-decoration: underline; }
    }
    .member-home :is(a,button,summary):active { opacity: .83; }
    @media (min-width: 760px) {
        .member-home { gap: 16px; }
        .member-home .home-top { grid-template-columns: minmax(0, 1.15fr) minmax(0, 1fr); align-items: stretch; }
        .member-home .home-metrics { gap: 12px; }
        .member-home .home-metric { justify-content: space-between; padding: 20px; }
        .member-home .home-metric-icon { width: 45px; height: 45px; border-radius: 14px; font-size: 24px; }
        .member-home .home-metric-copy strong { font-size: clamp(1.15rem, 2.35vw, 1.9rem); }
        .member-home .home-metric-copy span { font-size: .82rem; }
        .member-home .home-shortcuts { gap: 10px; }
        .member-home .home-shortcut { min-height: 91px; }
        .member-home .home-shortcut-icon { width: 54px; height: 54px; }
        .member-home .home-shortcut > span:last-child { font-size: .79rem; }
        .member-home .home-body { grid-template-columns: minmax(0, 1.65fr) minmax(0, 1fr); gap: 16px; align-items: start; }
        .member-home .home-main-column, .member-home .home-side-column { display: grid; gap: 14px; min-width: 0; }
        .member-home .home-panel { padding: 18px; }
        .member-home .home-identity, .member-home .home-financial { padding: 4px 16px; }
    }
    @media (max-width: 759px) {
        .member-home .home-main-column, .member-home .home-side-column { display: contents; }

    }
    @media (max-width: 360px) {
        .member-home .home-hero { padding: 15px; min-height: 210px; }
        .member-home .home-panel { padding: 12px; }
        .member-home .home-identity, .member-home .home-financial { padding: 4px 12px; }
        .member-home .home-shortcut-icon { width: 43px; height: 43px; font-size: 22px; }
        .member-home .home-shortcut > span:last-child { font-size: .66rem; }
        .member-home .home-balance-row { flex-wrap: wrap; }
        .member-home .home-statement { min-height: 38px; }
    }
    @media (prefers-reduced-motion: reduce) {
        .member-home *, .member-home *::before, .member-home *::after { animation-duration: .01ms !important; transition-duration: .01ms !important; }
    }
</style>
@endpush

@section('content')
@php
    $firstName = \Illuminate\Support\Str::of($associate->display_name ?: 'Associado')->trim()->before(' ');
    $shortcuts = [
        ...($memberActivity['projects'] ? [['key' => 'projects', 'label' => 'Projetos', 'icon' => 'ph-folder-open', 'url' => route('associate.projects', $portalRoute)]] : []),
        ...($memberActivity['deliveries'] ? [['key' => 'deliveries', 'label' => 'Entregas', 'icon' => 'ph-package', 'url' => route('associate.deliveries', $portalRoute)]] : []),
        ['key' => 'services', 'label' => 'Serviços', 'icon' => 'ph-briefcase', 'url' => route('associate.services', $portalRoute)],
        ...($memberActivity['contributions'] ? [['key' => 'contributions', 'label' => 'Mensalidades', 'icon' => 'ph-calendar-check', 'url' => route('contributions.member', $portalRoute)]] : []),
        ...($memberActivity['ledger'] ? [['key' => 'ledger', 'label' => 'Extrato', 'icon' => 'ph-wallet', 'url' => route('associate.ledger', $portalRoute)]] : []),
    ];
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
            <div class="home-greeting">
                <span class="home-avatar"><i class="ph-duotone ph-user-circle" aria-hidden="true"></i></span>
                <div>
                    <h1 id="member-greeting">Olá, {{ $firstName }}</h1>
                    <p>Seu portal de associado</p>
                </div>
            </div>
            @if($memberActivity['sales'])
            <div class="home-balance-row">
                <div class="home-balance">
                    <span class="home-balance-label">A receber</span>
                    <strong data-member-summary="receivable">—</strong>
                </div>
                <a class="home-statement" href="{{ route('associate.ledger', $portalRoute) }}">
                    Ver extrato <i class="ph ph-arrow-up-right" aria-hidden="true"></i>
                </a>
            </div>
            <div class="home-caption"><i class="ph ph-wallet" aria-hidden="true"></i> Recebimentos de vendas</div>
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
                            <span>{{ $shortcut['label'] }}</span>
                        </a>
                    @endforeach
                </nav>
            </section>

            @if($memberActivity['contributions'])
            <div class="home-contributions">
                <x-contributions.upcoming :charges="$contributionDue" :monthly-status="$monthlyStatus" :url="route('contributions.member', $portalRoute)" />
            </div>
            @endif

            @if($memberActivity['projects'] || $memberActivity['deliveries'])
            <div class="home-activity-grid">
                @if($memberActivity['projects'])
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
                @endif

                @if($memberActivity['deliveries'])
                <section class="home-panel home-panel-accent home-feed dash-section ui-section" style="--panel-tone:#d97706;--panel-soft:color-mix(in srgb,#d97706 13%,var(--home-paper))" aria-labelledby="member-deliveries-title">
                    <header class="home-section-heading">
                        <h2 class="home-section-title" id="member-deliveries-title">
                            <span class="home-section-badge"><i class="ph-duotone ph-package" aria-hidden="true"></i></span>
                            Entregas recentes
                        </h2>
                        <a class="home-link" href="{{ route('associate.deliveries', $portalRoute) }}">Ver todas <i class="ph ph-arrow-right" aria-hidden="true"></i></a>
                    </header>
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
                </section>
                @endif
            </div>
            @endif
        </div>

        <aside class="home-side-column" aria-label="Informações do associado">
            <section class="home-panel home-identity" aria-label="Minha conta">
                @if($cardLogin)
                    @if($account?->status)
                        <a class="home-identity-row" href="{{ route('member-card.confirm-own') }}">
                            <span class="home-identity-icon"><i class="ph-duotone ph-identification-card" aria-hidden="true"></i></span>
                            <span class="home-identity-copy"><strong>Minha carteirinha</strong><small>Confirme sua identidade para acessar</small></span>
                            <i class="ph ph-caret-right" aria-hidden="true"></i>
                        </a>
                        @if($hasFullAccess)
                            <a class="home-identity-row" href="{{ route('login', ['account' => 1]) }}">
                                <span class="home-identity-icon"><i class="ph-duotone ph-shield-check" aria-hidden="true"></i></span>
                                <span class="home-identity-copy"><strong>Acessar sistema completo</strong><small>Entre com sua conta</small></span>
                                <i class="ph ph-caret-right" aria-hidden="true"></i>
                            </a>
                        @endif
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
                    <a class="home-identity-row" href="{{ route('wallet.show', $portalRoute) }}">
                        <span class="home-identity-icon"><i class="ph-duotone ph-identification-card" aria-hidden="true"></i></span>
                        <span class="home-identity-copy"><strong>Minha carteirinha</strong><small>Identificação e impressão</small></span>
                        <i class="ph ph-caret-right" aria-hidden="true"></i>
                    </a>
                @endif
            </section>

            @if($serviceIncome)
                <section class="home-panel" aria-labelledby="member-service-income">
                    <header class="home-section-heading">
                        <h2 class="home-section-title" id="member-service-income"><i class="ph-duotone ph-wrench" aria-hidden="true"></i> Serviços prestados</h2>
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
</main>
@if($memberActivity['projects'] || $memberActivity['deliveries'] || $memberActivity['sales'])
    @include('associate._ajax', ['dataUrl' => route('associate.data.dashboard', $portalRoute)])
@endif
@endsection
