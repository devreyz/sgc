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
<main class="cx-page buyer-page">
    <x-campo.hero
        eyebrow="Organização compradora"
        eyebrow-icon="buildings"
        :title="$organization->name"
        subtitle="Acompanhe projetos ativos, solicitações, faturamentos emitidos, autorizações e notificações."
    >
        <x-slot:actions>
            <a class="cx-hero-pill" href="{{ route('buyer.notifications.index', ['tenant' => $tenantSlug]) }}">
                <i class="ph-duotone ph-bell-ringing" aria-hidden="true"></i>
                <span>Avisos @if(($unreadNotificationsCount ?? 0) > 0)({{ $unreadNotificationsCount }})@endif</span>
            </a>
            <a class="cx-hero-pill" href="{{ route('buyer.billings.index', ['tenant' => $tenantSlug]) }}">
                <i class="ph-duotone ph-receipt" aria-hidden="true"></i>
                <span>Faturamentos</span>
            </a>
            <a class="cx-hero-pill cx-hero-pill--accent" href="{{ route('buyer.projects', ['tenant' => $tenantSlug]) }}">
                <i class="ph ph-folder-open" aria-hidden="true"></i>
                <span>Ver projetos</span>
            </a>
        </x-slot:actions>

        @if($totalNet > 0)
            <div class="cx-hero-progress">
                <div class="cx-hero-progress-meta">
                    <span>Financeiro: R$ {{ number_format($totalPaid, 2, ',', '.') }} de R$ {{ number_format($totalNet, 2, ',', '.') }}</span>
                    <strong>{{ $paidPct }}% pago</strong>
                </div>
                <div class="cx-hero-progress-track">
                    <span class="cx-hero-progress-fill" style="width:{{ $paidPct }}%"></span>
                </div>
            </div>
        @endif
    </x-campo.hero>

    <x-campo.stat-strip aria-label="Resumo da organização">
        <x-campo.stat label="Projetos ativos" :value="$projects->count()" icon="folder-open" tone="emerald" :href="route('buyer.projects', ['tenant' => $tenantSlug])" />
        <x-campo.stat label="Pedidos em aberto" :value="$projects->sum('open_count')" icon="clipboard-text" tone="info" />
        <x-campo.stat label="Faturamentos" :value="$billingStats['count'] ?? 0" icon="receipt" tone="success" :href="route('buyer.billings.index', ['tenant' => $tenantSlug])" />
        <x-campo.stat label="Autorizações pend." :value="$pendingAuthorizationsCount ?? 0" icon="seal-check" tone="{{ ($pendingAuthorizationsCount ?? 0) > 0 ? 'warning' : 'neutral' }}" :href="route('buyer.authorizations.index', ['tenant' => $tenantSlug])" />
    </x-campo.stat-strip>

    @if(($pendingAuthorizationsCount ?? 0) > 0)
        <x-campo.callout
            icon="seal-warning"
            tone="warning"
            :title="$pendingAuthorizationsCount . ' ' . ($pendingAuthorizationsCount === 1 ? 'cobrança aguarda' : 'cobranças aguardam') . ' sua análise'"
            text="Revise os itens, valores e notas fiscais recebidas para autorizar o faturamento ou solicitar correção."
        >
            <x-slot:actions>
                <a class="cx-btn cx-btn--primary cx-btn--pill" href="{{ route('buyer.authorizations.index', ['tenant' => $tenantSlug]) }}">
                    <i class="ph ph-seal-check" aria-hidden="true"></i> Analisar agora
                </a>
            </x-slot:actions>
        </x-campo.callout>
    @endif

    <div class="cx-workspace">
        <div class="cx-workspace-main">
            <x-campo.card title="Projetos em andamento" subtitle="Acesso rápido aos projetos liberados para sua organização." icon="folder-open" tone="emerald">
                <x-slot:actions>
                    <a class="cx-btn cx-btn--sm" href="{{ route('buyer.projects', ['tenant' => $tenantSlug]) }}">Ver todos</a>
                </x-slot:actions>
                <div class="cx-list">
                    @forelse($projects as $entry)
                        <x-campo.row
                            :href="route('buyer.projects.show', ['tenant' => $tenantSlug, 'project' => $entry['project']])"
                            icon="folder-open"
                            tone="emerald"
                            :title="$entry['project']->title"
                            :meta="($entry['project']->start_date?->format('d/m/Y') ?: '—') . ' a ' . ($entry['project']->end_date?->format('d/m/Y') ?: '—')"
                        >
                            <x-campo.pill tone="info">{{ $entry['requests_count'] }} pedido(s)</x-campo.pill>
                        </x-campo.row>
                    @empty
                        <x-campo.empty icon="folder-dashed" title="Nenhum projeto ativo liberado" text="Assim que a fornecedora liberar projetos para esta organização, eles aparecerão aqui." />
                    @endforelse
                </div>
            </x-campo.card>

            <x-campo.card title="Últimos faturamentos" subtitle="Cobranças emitidas pela fornecedora com notas e relação de entregas." icon="receipt" tone="success">
                <x-slot:actions>
                    <a class="cx-btn cx-btn--sm" href="{{ route('buyer.billings.index', ['tenant' => $tenantSlug]) }}">Ver todos</a>
                </x-slot:actions>
                <div class="cx-list">
                    @forelse($recentBillings as $billing)
                        @php $bAuth = $billing->latestAuthorizationRound; @endphp
                        <x-campo.row
                            :href="route('buyer.billings.show', ['tenant' => $tenantSlug, 'receipt' => $billing->id])"
                            icon="receipt"
                            tone="success"
                            :title="$billing->formatted_number ?? ('Fatura #'.$billing->id)"
                            :meta="collect([$billing->project?->title, $billing->issued_at?->format('d/m/Y'), $bAuth?->status->label()])->filter()->implode(' · ')"
                        >
                            <span class="cx-row-value">R$ {{ number_format((float) $billing->total_net, 2, ',', '.') }}</span>
                        </x-campo.row>
                    @empty
                        <x-campo.empty icon="receipt" title="Nenhum faturamento emitido" text="Os faturamentos enviados pela fornecedora serão exibidos aqui." />
                    @endforelse
                </div>
            </x-campo.card>
        </div>

        <aside class="cx-workspace-side">
            <x-campo.card title="Acesso rápido" subtitle="Navegue pelas áreas da organização compradora." icon="squares-four" tone="emerald">
                <div class="cx-tiles">
                    <x-campo.tile title="Projetos" subtitle="Pedidos e relatórios" icon="folder-open" :href="route('buyer.projects', ['tenant' => $tenantSlug])" />
                    <x-campo.tile title="Faturamentos" subtitle="Notas e entregas" icon="receipt" tone="success" :href="route('buyer.billings.index', ['tenant' => $tenantSlug])" />
                    <x-campo.tile title="Autorizações" :subtitle="($pendingAuthorizationsCount ?? 0).' pendente(s)'" icon="seal-check" tone="warning" :href="route('buyer.authorizations.index', ['tenant' => $tenantSlug])" />
                    <x-campo.tile title="Avisos" :subtitle="($unreadNotificationsCount ?? 0).' não lido(s)'" icon="bell-ringing" tone="info" :href="route('buyer.notifications.index', ['tenant' => $tenantSlug])" />
                </div>
            </x-campo.card>

            <x-campo.card title="Últimas solicitações" icon="clipboard-text" tone="info">
                <div class="cx-list">
                    @forelse($recentRequests as $req)
                        <x-campo.row
                            :href="route('buyer.requests.show', ['tenant' => $tenantSlug, 'buyerRequest' => $req])"
                            icon="clipboard-text"
                            tone="info"
                            :title="'Pedido #'.$req->id"
                            :meta="collect([$req->salesProject?->title, $req->customer?->trade_name ?: ($req->customer?->name ?: 'Várias unidades')])->filter()->implode(' · ')"
                        >
                            <x-campo.pill tone="info">{{ $req->statusLabel() }}</x-campo.pill>
                        </x-campo.row>
                    @empty
                        <x-campo.empty icon="clipboard-text" title="Nenhuma solicitação enviada" />
                    @endforelse
                </div>
            </x-campo.card>

            <x-campo.card title="Notificações recentes" icon="bell-ringing" tone="warning">
                <x-slot:actions>
                    <a class="cx-btn cx-btn--sm" href="{{ route('buyer.notifications.index', ['tenant' => $tenantSlug]) }}">Central</a>
                </x-slot:actions>
                <div class="cx-list">
                    @forelse($recentNotifications as $notif)
                        <x-campo.row
                            icon="bell"
                            :tone="!$notif->read_at ? 'warning' : 'neutral'"
                            :unread="!$notif->read_at"
                            :title="data_get($notif->data, 'title', 'Atualização')"
                            :meta="data_get($notif->data, 'body', '')"
                        >
                            @if(!$notif->read_at)
                                <x-campo.pill tone="warning" dot>Nova</x-campo.pill>
                            @endif
                        </x-campo.row>
                    @empty
                        <x-campo.empty icon="bell" title="Sem notificações no momento" />
                    @endforelse
                </div>
            </x-campo.card>
        </aside>
    </div>
</main>
@endsection
