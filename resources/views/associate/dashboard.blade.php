@extends('layouts.campo')

@section('title', 'Portal do associado')
@section('page-title', 'Portal do associado')
@section('user-role', 'Associado')

@include('associate._campo')

@section('content')
<main class="associate-dashboard ui-page member-page" data-associate-page="dashboard">
    <div class="member-dashboard-top">
        <section class="member-hero" aria-labelledby="member-greeting">
            <div class="member-hero-profile">
                <span class="member-icon"><i class="ph-duotone ph-user-circle" aria-hidden="true"></i></span>
                <h1 id="member-greeting">Olá, {{ \Illuminate\Support\Str::of($associate->display_name ?: 'Associado')->trim()->before(' ') }}</h1>
            </div>
            <div class="member-hero-balance">
                <span>A receber</span>
                <strong data-member-summary="receivable">—</strong>
            </div>
            <a class="member-button member-hero-action" href="{{ route('associate.ledger', $portalRoute) }}">
                Ver extrato <i class="ph ph-arrow-up-right" aria-hidden="true"></i>
            </a>
        </section>
        <div class="member-dashboard-tools">
            <nav class="member-shortcuts" aria-label="Atalhos do associado">
                <a href="{{ route('associate.projects', $portalRoute) }}"><span class="member-icon"><i class="ph-duotone ph-folder-open" aria-hidden="true"></i></span> Projetos</a>
                <a href="{{ route('associate.deliveries', $portalRoute) }}"><span class="member-icon"><i class="ph-duotone ph-package" aria-hidden="true"></i></span> Entregas</a>
                <a href="{{ route('associate.ledger', $portalRoute + ['section' => 'receipts']) }}"><span class="member-icon"><i class="ph-duotone ph-receipt" aria-hidden="true"></i></span> Comprovantes</a>
            </nav>
            <div class="member-metrics">
                <a class="member-metric member-panel" href="{{ route('associate.deliveries', $portalRoute + ['status' => 'pending']) }}"><span><i class="ph ph-clock" aria-hidden="true"></i> Entregas pendentes</span><strong data-member-summary="pending_deliveries">—</strong></a>
                <a class="member-metric member-panel" href="{{ route('associate.ledger', $portalRoute + ['section' => 'payments']) }}"><span><i class="ph ph-hand-coins" aria-hidden="true"></i> Pago neste mês</span><strong data-member-summary="paid_this_month">—</strong></a>
            </div>
        </div>
    </div>
    <div class="member-actions">
        @if($cardLogin)
            @if($account?->status)
                <a class="member-button member-button--quiet" href="{{ route('member-card.confirm-own') }}">Minha carteirinha com acesso</a>
                @if($hasFullAccess)
                    <a class="member-button member-button--quiet" href="{{ route('login') }}">Acessar sistema completo</a>
                @endif
            @endif
            <form method="post" action="{{ route('member-card.logout') }}">@csrf<button type="submit" class="member-button member-button--quiet">Sair</button></form>
        @else
            <a class="member-button member-button--quiet" href="{{ route('wallet.credential', $portalRoute) }}">Minha carteirinha com acesso</a>
        @endif
    </div>
    <x-contributions.upcoming :charges="$contributionDue" :monthly-status="$monthlyStatus" :url="route('contributions.member', $portalRoute)" />
    <div data-member-dashboard-error hidden></div>
    <div class="member-dashboard-grid">
        <section class="dash-section ui-section member-panel">
            <header class="member-panel-heading">
                <h2>Projetos em andamento <span class="member-chip member-count" data-member-summary="active_projects">—</span></h2>
                <a class="member-text-link" href="{{ route('associate.projects', $portalRoute) }}">Ver todos <i class="ph ph-arrow-right" aria-hidden="true"></i></a>
            </header>
            <div data-member-dashboard-projects aria-live="polite"><div class="portal-skeleton"></div></div>
        </section>
        <section class="dash-section ui-section member-panel">
            <header class="member-panel-heading">
                <h2>Entregas recentes</h2>
                <a class="member-text-link" href="{{ route('associate.deliveries', $portalRoute) }}">Ver todas <i class="ph ph-arrow-right" aria-hidden="true"></i></a>
            </header>
            <div data-member-dashboard-deliveries aria-live="polite"><div class="portal-skeleton"></div></div>
        </section>
    </div>
    <section class="member-panel" aria-labelledby="member-services-title">
        <header class="member-panel-heading">
            <h2 id="member-services-title"><i class="ph-duotone ph-briefcase" aria-hidden="true"></i> Serviços recebidos</h2>
            <a class="member-text-link" href="{{ route('associate.services', $portalRoute) }}">Ver meus serviços <i class="ph ph-arrow-right" aria-hidden="true"></i></a>
        </header>
        <p class="text-sm">Consulte os atendimentos, os valores pagos e o que está em aberto.</p>
    </section>
    <details class="member-details member-panel">
        <summary>Detalhes financeiros</summary>
        <dl class="member-metrics member-details-body">
            <div class="member-metric"><dt>Aguardando emissão</dt><dd data-member-summary="unbilled">—</dd></div>
            <div class="member-metric"><dt>Emitido neste mês</dt><dd data-member-summary="issued_this_month">—</dd></div>
            <div class="member-metric"><dt>Total líquido</dt><dd data-member-summary="total_net">—</dd></div>
        </dl>
    </details>
</main>
@include('associate._ajax', ['dataUrl' => route('associate.data.dashboard', $portalRoute)])
@endsection
