@extends('layouts.campo')

@section('title', 'Faturamentos')
@section('page-title', 'Faturamentos')
@section('user-role', $organization->short_name ?: $organization->name)

@php
    $routeTenant = request()->route('tenant');
    $tenantSlug = is_object($routeTenant) ? $routeTenant->slug : $routeTenant;
    $bentoNavigation = \App\Support\PortalNavigation::make('buyer', 'billings', $tenantSlug);
@endphp

@include('buyer._campo')

@section('content')
<main class="cx-page buyer-page">
    <x-campo.hero
        eyebrow="Financeiro da compradora"
        eyebrow-icon="receipt"
        title="Faturamentos emitidos"
        subtitle="Consulte faturamentos emitidos, confira a relação de entregas, visualize notas fiscais recebidas, autorize cobranças e acompanhe pagamentos."
    >
        <x-slot:actions>
            <a class="cx-hero-pill" href="{{ route('buyer.authorizations.index', ['tenant' => $tenantSlug]) }}">
                <i class="ph-duotone ph-seal-check" aria-hidden="true"></i>
                <span>Autorizações</span>
            </a>
            <a class="cx-hero-pill" href="{{ route('buyer.projects', ['tenant' => $tenantSlug]) }}">
                <i class="ph-duotone ph-folder-open" aria-hidden="true"></i>
                <span>Projetos</span>
            </a>
        </x-slot:actions>
    </x-campo.hero>

    <x-campo.stat-strip>
        <x-campo.stat label="Documentos" :value="$stats['count']" icon="files" tone="info" />
        <x-campo.stat label="Total líquido" :value="'R$ '.number_format($stats['total_net'], 2, ',', '.')" icon="receipt" tone="emerald" />
        <x-campo.stat label="Pago" :value="'R$ '.number_format($stats['total_paid'], 2, ',', '.')" icon="check-circle" tone="success" />
        <x-campo.stat label="Em aberto" :value="'R$ '.number_format($stats['total_open'], 2, ',', '.')" icon="clock" tone="warning" />
    </x-campo.stat-strip>

    <x-campo.card title="Consultar faturamentos" icon="receipt" tone="emerald">
        <form method="get" class="cx-filter-bar">
            <label class="cx-field cx-field--grow">
                <span>Buscar</span>
                <input class="cx-input" type="search" name="q" value="{{ $search ?? '' }}" placeholder="Número ou projeto...">
            </label>
            <label class="cx-field cx-field--grow">
                <span>Projeto</span>
                <select class="cx-input" name="project_id" data-campo-select data-campo-label="Projeto">
                    <option value="">Todos os projetos</option>
                    @foreach($projects as $p)
                        <option value="{{ $p->id }}" @selected($projectFilter === (int) $p->id)>{{ $p->title }}</option>
                    @endforeach
                </select>
            </label>
            <label class="cx-field cx-field--grow">
                <span>Status</span>
                <select class="cx-input" name="status" data-campo-select data-campo-label="Status">
                    <option value="">Todos</option>
                    <option value="pending_payment" @selected($statusFilter === 'pending_payment')>Aguardando pagamento</option>
                    <option value="partially_paid" @selected($statusFilter === 'partially_paid')>Parcialmente pago</option>
                    <option value="paid" @selected($statusFilter === 'paid')>Pago</option>
                </select>
            </label>
            <button type="submit" class="cx-btn cx-btn--primary">
                <i class="ph ph-funnel" aria-hidden="true"></i> Filtrar
            </button>
            @if(filled($search ?? null) || $projectFilter || filled($statusFilter ?? null))
                <a class="cx-btn" href="{{ route('buyer.billings.index', ['tenant' => $tenantSlug]) }}">Limpar</a>
            @endif
        </form>

        <div class="cx-grid-cards">
            @forelse($billings as $billing)
                @php
                    $statusVal = is_object($billing->status) ? $billing->status->value : (string) $billing->status;
                    $statusLabel = is_object($billing->status) && method_exists($billing->status, 'getLabel') ? $billing->status->getLabel() : ucfirst($statusVal);
                    $tone = match ($statusVal) {
                        'paid' => 'success',
                        'partially_paid', 'draft' => 'warning',
                        default => 'info',
                    };
                    $net = (float) $billing->total_net;
                    $paid = (float) $billing->amount_paid;
                    $pct = $net > 0 ? min(100, (int) round(($paid / $net) * 100)) : 0;
                    $distCount = (int) ($billing->billing_distributions_count ?: count($billing->delivery_ids ?? []));
                    $docCount = (int) ($billing->documents_count ?? 0);
                    $authRound = $billing->latestAuthorizationRound;
                @endphp
                <a class="cx-card-item" href="{{ route('buyer.billings.show', ['tenant' => $tenantSlug, 'receipt' => $billing->id]) }}">
                    <div class="cx-card-item-head">
                        <div class="min-w-0">
                            <strong>{{ $billing->formatted_number ?? ('Fatura #'.$billing->id) }}</strong>
                            <small>{{ $billing->project?->title }} · {{ $billing->issued_at?->format('d/m/Y') }}</small>
                        </div>
                        <x-campo.pill :tone="$tone" dot>{{ $statusLabel }}</x-campo.pill>
                    </div>

                    <div class="bp-meta-strip">
                        <span class="bp-meta-chip"><i class="ph ph-package" aria-hidden="true"></i> {{ $distCount }} dist.</span>
                        <span class="bp-meta-chip"><i class="ph ph-paperclip" aria-hidden="true"></i> {{ $docCount }} doc.</span>
                        @if(filled($billing->auto_period_label))
                            <span class="bp-meta-chip"><i class="ph ph-calendar-blank" aria-hidden="true"></i> {{ $billing->auto_period_label }}</span>
                        @endif
                        @if($authRound)
                            <x-campo.pill :tone="$authRound->status->value === 'authorized' ? 'success' : ($authRound->status->value === 'sent' ? 'warning' : 'danger')">{{ $authRound->status->label() }}</x-campo.pill>
                        @endif
                    </div>

                    @if($net > 0 && $statusVal !== 'draft')
                        <div class="cx-progress">
                            <div class="cx-progress-meta"><span>Pago: R$ {{ number_format($paid, 2, ',', '.') }}</span><strong>{{ $pct }}%</strong></div>
                            <div class="cx-progress-track"><span class="cx-progress-fill" style="width:{{ $pct }}%"></span></div>
                        </div>
                    @endif

                    <div class="cx-card-item-foot">
                        <span>{{ $billing->customer?->trade_name ?: ($billing->customer?->name ?: 'Consolidado') }}</span>
                        <span class="cx-row-value">R$ {{ number_format($net, 2, ',', '.') }}</span>
                    </div>
                </a>
            @empty
                <x-campo.empty icon="receipt" title="Nenhum faturamento encontrado" text="Ajuste os filtros ou aguarde o envio de novos faturamentos pela fornecedora." />
            @endforelse
        </div>
        {{ $billings->links('vendor.pagination.bento') }}
    </x-campo.card>
</main>
@endsection
