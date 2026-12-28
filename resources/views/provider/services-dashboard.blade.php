@extends('layouts.campo')

@section('title', 'Serviços')
@section('page-title', ($operator ?? false) ? 'Operação de serviços' : 'Meus serviços')
@section('user-role', ($operator ?? false) ? 'Operação de serviços' : 'Prestador')

@php
    $routeTenant = request()->route('tenant');
    $tenantSlug = is_object($routeTenant) ? ($routeTenant->slug ?? null) : $routeTenant;

    // Contrato de navegação existente: o layout Campo renderiza o menu global.
    $bentoNavigation = \App\Support\PortalNavigation::make('provider', 'dashboard', $tenantSlug);
    $isOperator = (bool) ($operator ?? false);

@endphp

@section('content')
@once
    {{-- Mantido para compatibilidade com páginas que ainda usam o conjunto fill. --}}
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/@phosphor-icons/web@2.1.2/src/fill/style.css">
@endonce


<div class="svc-dashboard">
    <header class="svc-dashboard-head">
        <div class="svc-dashboard-head-main">
            <span class="svc-dashboard-head-icon" aria-hidden="true"><i class="ph-fill ph-wrench"></i></span>
            <div class="svc-dashboard-head-copy">
                <small>{{ $isOperator ? 'Gestão operacional' : 'Área do prestador' }}</small>
                <h1>{{ $isOperator ? 'Operação de serviços' : 'Meus serviços' }}</h1>
                <p>{{ $isOperator ? 'Acompanhe execução, pagamentos e próximas ordens.' : 'Acompanhe sua agenda, execuções e valores.' }}</p>
            </div>
        </div>
        <div class="svc-head-actions">
            <a class="svc-head-action" href="{{ route('provider.orders.create', $tenantSlug) }}">
                <i class="ph-fill ph-plus" aria-hidden="true"></i>
                Nova ordem
            </a>
            @if($provider || $operator)
                <a class="svc-head-action svc-head-action-secondary" href="{{ url('/provider-offline.html').'?'.http_build_query(['tenant' => $tenantSlug, 'screen' => 'inicio']) }}" data-provider-offline-link>
                    <i class="ph-fill ph-cloud-slash" aria-hidden="true"></i>
                    <span>Modo offline</span>
                </a>
            @endif
        </div>
    </header>

    <div class="svc-agenda-layout">
        @include('provider._dashboard-agenda')
        <aside class="svc-agenda-sidebar" aria-label="Detalhes da agenda">
            <section class="svc-section svc-day-sidebar" aria-label="Ordens do dia" data-agenda-side></section>
    @if($pending->isNotEmpty())
        <section class="svc-section pending" aria-labelledby="svc-pending-title">
            <header class="svc-section-head">
                <div class="svc-section-title">
                    <span class="svc-section-icon" aria-hidden="true"><i class="ph-fill ph-clock-countdown"></i></span>
                    <div class="svc-section-copy"><h2 id="svc-pending-title">Pendências</h2></div>
                </div>
            </header>
            @include('provider._dashboard-order-list', ['items' => $pending, 'agendaMode' => false])
        </section>
    @endif


        </aside>
    </div>

    <section class="svc-overview" aria-label="Resumo financeiro">
        <div class="svc-financial-strip" aria-label="Resumo financeiro">
            <div class="svc-financial-item due">
                <span class="svc-financial-label"><i class="ph-fill ph-hand-coins" aria-hidden="true"></i>{{ $isOperator ? 'Devido aos prestadores' : 'A receber' }}</span>
                <strong>R$ {{ number_format($due, 2, ',', '.') }}</strong>
            </div>
            <div class="svc-financial-item paid">
                <span class="svc-financial-label"><i class="ph-fill ph-check-circle" aria-hidden="true"></i>Pago</span>
                <strong>R$ {{ number_format($paid, 2, ',', '.') }}</strong>
            </div>
            <div class="svc-financial-item balance">
                <span class="svc-financial-label"><i class="ph-fill ph-scales" aria-hidden="true"></i>Saldo</span>
                <strong>R$ {{ number_format($balance, 2, ',', '.') }}</strong>
            </div>
        </div>
    </section>

    <nav class="svc-toolbar" aria-label="Atalhos de serviços">
        <a class="svc-tool orders" href="{{ route('provider.orders', $tenantSlug) }}">
            <i class="ph-fill ph-list-checks" aria-hidden="true"></i><span>Ver todas as ordens</span>
        </a>
        <a class="svc-tool financial" href="{{ route('provider.financial', $tenantSlug) }}">
            <i class="ph-fill ph-coins" aria-hidden="true"></i><span>Financeiro</span>
        </a>
        @if($provider || (($operator ?? false) && auth()->user()->checkPermissionTo('manage_service_expenses')))
            <a class="svc-tool expense" href="{{ route('provider.expenses', $tenantSlug) }}">
                <i class="ph-fill ph-money-wavy" aria-hidden="true"></i><span>Registrar despesa</span>
            </a>
        @endif
    </nav>

</div>
@endsection
