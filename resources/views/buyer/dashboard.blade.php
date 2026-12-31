@extends('layouts.campo')

@section('title', 'Portal Comprador')
@section('page-title', 'Portal Comprador')
@section('user-role', $organization->short_name ?: $organization->name)

@php
    $routeTenant = request()->route('tenant');
    $tenantSlug = is_object($routeTenant) ? $routeTenant->slug : $routeTenant;
    $bentoNavigation = \App\Support\PortalNavigation::make('buyer', 'dashboard', $tenantSlug);
    $totalNet = (float) ($billingStats['total_net'] ?? 0);
    $totalPaid = (float) ($billingStats['total_paid'] ?? 0);
    $paidPct = $totalNet > 0 ? min(100, (int) round(($totalPaid / $totalNet) * 100)) : 0;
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
        @if($totalNet > 0)
            <div class="bp-progress">
                <div class="bp-progress-meta"><span>Financeiro: R$ {{ number_format($totalPaid, 2, ',', '.') }} de R$ {{ number_format($totalNet, 2, ',', '.') }}</span><strong>{{ $paidPct }}% pago</strong></div>
                <div class="bp-progress-track"><span class="bp-progress-fill" style="width:{{ $paidPct }}%"></span></div>
            </div>
        @endif
    </header>

    @if(($pendingAuthorizationsCount ?? 0) > 0)
        <div class="bp-callout is-warning">
            <div class="bp-callout-body">
                <i class="ph-fill ph-seal-warning" aria-hidden="true"></i>
                <div>
                    <strong>{{ $pendingAuthorizationsCount }} {{ $pendingAuthorizationsCount === 1 ? 'cobrança aguarda' : 'cobranças aguardam' }} sua análise</strong>
                    <span>Revise os itens, valores e anexos para autorizar o faturamento ou solicitar correção.</span>
                </div>
            </div>
            <a class="bp-btn bp-btn--primary" href="{{ route('buyer.authorizations.index', ['tenant' => $tenantSlug]) }}">
                <i class="ph ph-seal-check" aria-hidden="true"></i> Analisar agora
            </a>
        </div>
    @endif

    <div class="bp-workspace-grid">
        <div class="bp-workspace-main">
            <nav class="bp-quick-grid" aria-label="Atalhos rápidos">
                <a class="bp-quick-tile" href="{{ route('buyer.projects', ['tenant' => $tenantSlug]) }}">
                    <span class="bp-quick-icon"><i class="ph-fill ph-folder-open" aria-hidden="true"></i></span>
                    <strong>Projetos</strong>
                    <small>Pedidos e relatórios</small>
                </a>
                <a class="bp-quick-tile" href="{{ route('buyer.billings.index', ['tenant' => $tenantSlug]) }}">
                    <span class="bp-quick-icon"><i class="ph-fill ph-receipt" aria-hidden="true"></i></span>
                    <strong>Faturamentos</strong>
                    <small>Notas e entregas</small>
                </a>
                <a class="bp-quick-tile" href="{{ route('buyer.authorizations.index', ['tenant' => $tenantSlug]) }}">
                    <span class="bp-quick-icon"><i class="ph-fill ph-seal-check" aria-hidden="true"></i></span>
                    <strong>Autorizações</strong>
                    <small>{{ $pendingAuthorizationsCount ?? 0 }} pendente(s)</small>
                </a>
                <a class="bp-quick-tile" href="{{ route('buyer.notifications.index', ['tenant' => $tenantSlug]) }}">
                    <span class="bp-quick-icon"><i class="ph-fill ph-bell" aria-hidden="true"></i></span>
                    <strong>Avisos</strong>
                    <small>{{ $unreadNotificationsCount ?? 0 }} não lido(s)</small>
                </a>
            </nav>

            <section class="bp-panel">
                <div class="bp-panel-head">
                    <div><h2><i class="ph-fill ph-folder-open" aria-hidden="true"></i> Projetos em andamento</h2></div>
                    <a class="bp-btn bp-btn--sm" href="{{ route('buyer.projects', ['tenant' => $tenantSlug]) }}">Todos</a>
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
                    <div class="bp-empty">
                        <i class="ph-duotone ph-folder-dashed" aria-hidden="true"></i>
                        <strong>Nenhum projeto ativo liberado</strong>
                        <span>Assim que a fornecedora liberar projetos para esta organização, eles aparecerão aqui.</span>
                    </div>
                @endforelse
            </section>

            <section class="bp-panel">
                <div class="bp-panel-head">
                    <div><h2><i class="ph-fill ph-receipt" aria-hidden="true"></i> Últimos faturamentos</h2></div>
                    <a class="bp-btn bp-btn--sm" href="{{ route('buyer.billings.index', ['tenant' => $tenantSlug]) }}">Ver todos</a>
                </div>
                @forelse($recentBillings as $billing)
                    @php
                        $bAuth = $billing->latestAuthorizationRound;
                    @endphp
                    <a class="bp-item" href="{{ route('buyer.billings.show', ['tenant' => $tenantSlug, 'receipt' => $billing->id]) }}">
                        <div class="min-w-0">
                            <strong>{{ $billing->formatted_number ?? ('Fatura #'.$billing->id) }}</strong>
                            <small>{{ $billing->project?->title }} · {{ $billing->issued_at?->format('d/m/Y') }}@if($bAuth) · {{ $bAuth->status->label() }}@endif</small>
                        </div>
                        <span class="bp-item-amount">R$ {{ number_format((float) $billing->total_net, 2, ',', '.') }}</span>
                    </a>
                @empty
                    <div class="bp-empty">
                        <i class="ph-duotone ph-receipt" aria-hidden="true"></i>
                        <strong>Nenhum faturamento emitido</strong>
                        <span>Os faturamentos enviados pela fornecedora serão exibidos aqui.</span>
                    </div>
                @endforelse
            </section>
        </div>

        <aside class="bp-workspace-side">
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
                    <div class="bp-empty">
                        <i class="ph-duotone ph-clipboard-text" aria-hidden="true"></i>
                        <strong>Nenhuma solicitação enviada</strong>
                    </div>
                @endforelse
            </section>

            <section class="bp-panel">
                <div class="bp-panel-head">
                    <div><h2><i class="ph-fill ph-bell" aria-hidden="true"></i> Notificações recentes</h2></div>
                    <a class="bp-btn bp-btn--sm" href="{{ route('buyer.notifications.index', ['tenant' => $tenantSlug]) }}">Central</a>
                </div>
                @forelse($recentNotifications as $notif)
                    <div class="bp-item {{ !$notif->read_at ? 'bp-unread-item' : '' }}">
                        <div class="min-w-0">
                            <strong>{{ data_get($notif->data, 'title', 'Atualização') }}</strong>
                            <small>{{ data_get($notif->data, 'body', '') }}</small>
                        </div>
                        @if(!$notif->read_at)<span class="bp-badge is-warning">Nova</span>@endif
                    </div>
                @empty
                    <div class="bp-empty">
                        <i class="ph-duotone ph-bell" aria-hidden="true"></i>
                        <strong>Sem notificações no momento</strong>
                    </div>
                @endforelse
            </section>
        </aside>
    </div>
</main>
@endsection
