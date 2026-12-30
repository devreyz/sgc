@extends('layouts.campo')

@section('title', 'Portal Comprador')
@section('page-title', 'Portal Comprador')
@section('user-role', $organization->short_name ?: $organization->name)

@php
    $routeTenant = request()->route('tenant');
    $tenantSlug = is_object($routeTenant) ? $routeTenant->slug : $routeTenant;
    $bentoNavigation = \App\Support\PortalNavigation::make('buyer', 'dashboard', $tenantSlug);
@endphp

@include('buyer._campo')

@section('content')
<main class="buyer-page">
    <header class="bp-hero">
        <div class="bp-hero-row">
            <div>
                <span class="bp-eyebrow"><i class="ph-fill ph-buildings" aria-hidden="true"></i> Organização compradora</span>
                <h1>{{ $organization->name }}</h1>
                <p>Acompanhe projetos ativos, pedidos, faturamentos emitidos, autorizações e notificações.</p>
            </div>
            <div class="bp-hero-actions">
                <a class="bp-btn bp-btn--ghost-hero" href="{{ route('buyer.notifications.index', ['tenant' => $tenantSlug]) }}">
                    <i class="ph ph-bell" aria-hidden="true"></i> Avisos @if(($unreadNotificationsCount ?? 0) > 0)({{ $unreadNotificationsCount }})@endif
                </a>
                <a class="bp-btn bp-btn--accent" href="{{ route('buyer.projects', ['tenant' => $tenantSlug]) }}">
                    <i class="ph ph-folder-open" aria-hidden="true"></i> Ver projetos
                </a>
            </div>
        </div>
        <div class="bp-hero-kpis">
            <div class="bp-hero-kpi"><span>Projetos ativos</span><strong>{{ $projects->count() }}</strong></div>
            <div class="bp-hero-kpi"><span>Pedidos em aberto</span><strong>{{ $projects->sum('open_count') }}</strong></div>
            <div class="bp-hero-kpi"><span>Faturamentos</span><strong>{{ $billingStats['count'] ?? 0 }}</strong></div>
            <div class="bp-hero-kpi"><span>Autorizações pend.</span><strong>{{ $pendingAuthorizationsCount ?? 0 }}</strong></div>
        </div>
    </header>

    <div class="bp-grid-2">
        <section class="bp-panel">
            <div class="bp-panel-head">
                <div><h2><i class="ph-fill ph-folder-open" aria-hidden="true"></i> Projetos em andamento</h2></div>
                <a class="bp-btn" style="min-height:34px;padding:0 10px;font-size:.78rem" href="{{ route('buyer.projects', ['tenant' => $tenantSlug]) }}">Todos</a>
            </div>
            @forelse($projects as $entry)
                <a class="bp-item" href="{{ route('buyer.projects.show', ['tenant' => $tenantSlug, 'project' => $entry['project']]) }}">
                    <div class="min-w-0">
                        <strong>{{ $entry['project']->title }}</strong>
                        <small>{{ $entry['project']->start_date?->format('d/m/Y') ?: '—' }} a {{ $entry['project']->end_date?->format('d/m/Y') ?: '—' }}</small>
                    </div>
                    <span class="bp-badge is-info">{{ $entry['requests_count'] }} pedido(s)</span>
                </a>
            @empty
                <p style="color:var(--bp-muted);font-size:.86rem">Nenhum projeto ativo liberado para esta organização.</p>
            @endforelse
        </section>

        <section class="bp-panel">
            <div class="bp-panel-head">
                <div><h2><i class="ph-fill ph-receipt" aria-hidden="true"></i> Últimos faturamentos</h2></div>
                <a class="bp-btn" style="min-height:34px;padding:0 10px;font-size:.78rem" href="{{ route('buyer.billings.index', ['tenant' => $tenantSlug]) }}">Ver todos</a>
            </div>
            @forelse($recentBillings as $billing)
                <a class="bp-item" href="{{ route('buyer.billings.show', ['tenant' => $tenantSlug, 'receipt' => $billing->id]) }}">
                    <div class="min-w-0">
                        <strong>{{ $billing->formatted_number ?? ('Fatura #'.$billing->id) }}</strong>
                        <small>{{ $billing->project?->title }} · {{ $billing->issued_at?->format('d/m/Y') }}</small>
                    </div>
                    <strong style="font-variant-numeric:tabular-nums;white-space:nowrap">R$ {{ number_format((float) $billing->total_net, 2, ',', '.') }}</strong>
                </a>
            @empty
                <p style="color:var(--bp-muted);font-size:.86rem">Nenhum faturamento emitido até o momento.</p>
            @endforelse
        </section>
    </div>

    <div class="bp-grid-2">
        <section class="bp-panel">
            <div class="bp-panel-head">
                <div><h2><i class="ph-fill ph-clipboard-text" aria-hidden="true"></i> Últimas solicitações</h2></div>
            </div>
            @forelse($recentRequests as $req)
                <a class="bp-item" href="{{ route('buyer.requests.show', ['tenant' => $tenantSlug, 'buyerRequest' => $req]) }}">
                    <div class="min-w-0">
                        <strong>Pedido #{{ $req->id }}</strong>
                        <small>{{ $req->salesProject?->title }} · {{ $req->customer?->trade_name ?: ($req->customer?->name ?: 'Várias unidades') }}</small>
                    </div>
                    <span class="bp-badge is-info">{{ $req->statusLabel() }}</span>
                </a>
            @empty
                <p style="color:var(--bp-muted);font-size:.86rem">Ainda não há solicitações enviadas.</p>
            @endforelse
        </section>

        <section class="bp-panel">
            <div class="bp-panel-head">
                <div><h2><i class="ph-fill ph-bell" aria-hidden="true"></i> Notificações recentes</h2></div>
                <a class="bp-btn" style="min-height:34px;padding:0 10px;font-size:.78rem" href="{{ route('buyer.notifications.index', ['tenant' => $tenantSlug]) }}">Central</a>
            </div>
            @forelse($recentNotifications as $notif)
                <div class="bp-item">
                    <div class="min-w-0">
                        <strong>{{ data_get($notif->data, 'title', 'Atualização') }}</strong>
                        <small>{{ data_get($notif->data, 'body', '') }}</small>
                    </div>
                    @if(!$notif->read_at)<span class="bp-badge is-warning">Nova</span>@endif
                </div>
            @empty
                <p style="color:var(--bp-muted);font-size:.86rem">Sem notificações no momento.</p>
            @endforelse
        </section>
    </div>
</main>
@endsection
