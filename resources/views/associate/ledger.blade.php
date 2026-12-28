@extends('layouts.campo')

@section('title', 'Meu extrato')
@section('page-title', 'Meu extrato')
@section('user-role', 'Associado')

@include('associate._campo')

@section('content')
<main class="member-page ui-page ledger-page" data-associate-page="ledger" data-has-sales="{{ $memberActivity['sales'] ? '1' : '0' }}">
    <header class="ledger-hero">
        <div class="ledger-hero-main">
            <span class="ledger-hero-icon" aria-hidden="true">
                <i class="ph-duotone ph-wallet"></i>
            </span>
            <div class="ledger-hero-copy">
                <span class="ledger-hero-eyebrow">Financeiro</span>
                <h1>Meu extrato</h1>
                <p>{{ $memberActivity['sales'] ? 'Acompanhe seus recebimentos de vendas, gráficos, comprovantes e movimentações.' : 'Acompanhe suas movimentações na organização.' }}</p>
            </div>
        </div>
        <div class="ledger-hero-actions">
            @if($memberActivity['contributions'])
                <a class="ledger-hero-btn" href="{{ route('contributions.member', $portalRoute) }}">
                    <i class="ph ph-hand-coins" aria-hidden="true"></i>
                    Mensalidades e contribuições
                </a>
            @endif
            @auth
                @if(!empty($portalRoute['tenant']))
                    <a class="ledger-hero-btn" href="{{ route('wallet.show', $portalRoute) }}">
                        <i class="ph ph-identification-card" aria-hidden="true"></i>
                        Minha carteirinha
                    </a>
                @endif
            @endauth
        </div>
    </header>

    @if($memberActivity['sales'])
        <section class="member-panel ledger-panel" aria-label="Resumo financeiro">
            <div class="ledger-kpi-grid">
                <article class="ledger-kpi-card" data-tone="primary">
                    <span class="ledger-kpi-icon" aria-hidden="true"><i class="ph-duotone ph-chart-line-up"></i></span>
                    <div class="ledger-summary-copy"><span>Total líquido</span><strong>-</strong></div>
                </article>
                <article class="ledger-kpi-card" data-tone="info">
                    <span class="ledger-kpi-icon" aria-hidden="true"><i class="ph-duotone ph-clock-countdown"></i></span>
                    <div class="ledger-summary-copy"><span>A receber</span><strong>-</strong></div>
                </article>
                <article class="ledger-kpi-card" data-tone="success">
                    <span class="ledger-kpi-icon" aria-hidden="true"><i class="ph-duotone ph-check-circle"></i></span>
                    <div class="ledger-summary-copy"><span>Recebido</span><strong>-</strong></div>
                </article>
                <article class="ledger-kpi-card" data-tone="violet">
                    <span class="ledger-kpi-icon" aria-hidden="true"><i class="ph-duotone ph-percent"></i></span>
                    <div class="ledger-summary-copy"><span>Taxas</span><strong>-</strong></div>
                </article>
            </div>
            <div class="ledger-progress-wrap" id="ledger-progress-wrap" hidden>
                <div class="ledger-progress-meta">
                    <span>Progresso de recebimento</span>
                    <strong id="ledger-progress-label">0%</strong>
                </div>
                <div class="ledger-progress-track" role="progressbar" aria-valuemin="0" aria-valuemax="100" aria-valuenow="0" id="ledger-progress-track">
                    <span class="ledger-progress-fill" id="ledger-progress-fill" style="width: 0%"></span>
                </div>
            </div>
        </section>
    @endif

    @if($memberActivity['sales'] || $memberActivity['ledger'])
        <section class="member-panel ledger-charts-panel" id="ledger-charts-panel" aria-label="Análise gráfica do extrato">
            <div class="ledger-charts-head">
                <div class="ledger-charts-title">
                    <span class="member-icon" aria-hidden="true"><i class="ph-duotone ph-chart-bar"></i></span>
                    <div>
                        <h2>Visão gráfica</h2>
                        <p>Compare sua evolução por período, composição e projetos.</p>
                    </div>
                </div>
                <div class="ledger-period-chips" role="group" aria-label="Período do gráfico">
                    <button type="button" class="ledger-chip-btn" data-ledger-period="3m" aria-pressed="false">3 meses</button>
                    <button type="button" class="ledger-chip-btn is-active" data-ledger-period="6m" aria-pressed="true">6 meses</button>
                    <button type="button" class="ledger-chip-btn" data-ledger-period="12m" aria-pressed="false">12 meses</button>
                    <button type="button" class="ledger-chip-btn" data-ledger-period="all" aria-pressed="false">Tudo</button>
                </div>
            </div>

            <div class="ledger-chart-tabs" role="tablist" aria-label="Tipo de gráfico">
                <button type="button" class="ledger-chart-tab is-active" data-ledger-chart="flow" role="tab" aria-selected="true">
                    <i class="ph ph-chart-bar" aria-hidden="true"></i> Fluxo mensal
                </button>
                @if($memberActivity['sales'])
                    <button type="button" class="ledger-chart-tab" data-ledger-chart="composition" role="tab" aria-selected="false">
                        <i class="ph ph-chart-donut" aria-hidden="true"></i> Composição
                    </button>
                    <button type="button" class="ledger-chart-tab" data-ledger-chart="projects" role="tab" aria-selected="false">
                        <i class="ph ph-folders" aria-hidden="true"></i> Por projeto
                    </button>
                @endif
            </div>

            <div id="ledger-chart-stage" class="ledger-chart-stage" aria-live="polite">
                <div class="portal-skeleton" style="min-height: 210px;"></div>
            </div>
            <div id="ledger-chart-detail" class="ledger-chart-detail" hidden></div>
        </section>
    @endif

    @if($memberActivity['ledger'])
        @php
            $ledgerTabs = $memberActivity['sales'] ? ['receipts' => ['ph-receipt', 'Comprovantes'], 'payments' => ['ph-hand-coins', 'Recebimentos']] : [];
            $ledgerTabs['transactions'] = ['ph-clock-counter-clockwise', 'Movimentações'];
        @endphp
        <section class="member-panel" id="ledger-async-panel">
            <nav class="portal-tabs" aria-label="Seções do extrato">
                @foreach($ledgerTabs as $section => [$icon, $label])
                    <button class="portal-tab" type="button" data-ledger-tab="{{ $section }}" aria-controls="ledger-tab-content" aria-pressed="false"><i class="ph-duotone {{ $icon }}" aria-hidden="true"></i> {{ $label }}</button>
                @endforeach
            </nav>
            <div id="ledger-tab-content" aria-live="polite"><div class="portal-skeleton"></div></div>
        </section>
    @else
        <section class="member-panel">
            <p>Nenhuma movimentação registrada nesta organização.</p>
        </section>
    @endif
</main>
@if($memberActivity['ledger'])
    @include('associate._ajax', ['dataUrl' => str_replace('SECTION_TOKEN', '__SECTION__', route('associate.data.ledger', $portalRoute + ['section' => 'SECTION_TOKEN']))])
@endif
@endsection
