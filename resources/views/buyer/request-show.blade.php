@extends('layouts.campo')

@section('title', 'Solicitação #'.$buyerRequest->id)
@section('page-title', 'Solicitação #'.$buyerRequest->id)
@section('user-role', $organization->short_name ?: $organization->name)

@php
    $routeTenant = request()->route('tenant');
    $tenantSlug = is_object($routeTenant) ? $routeTenant->slug : $routeTenant;
    $bentoNavigation = \App\Support\PortalNavigation::make('buyer', 'projects', $tenantSlug);
    $reqQty = (float) ($summary['requested'] ?? 0);
    $distQty = (float) ($summary['distributed'] ?? 0);
    $fulfilledPct = $reqQty > 0 ? min(100, (int) round(($distQty / $reqQty) * 100)) : 0;
@endphp

@include('buyer._campo')

@section('content')
<main class="buyer-page">
    @if(session('success'))<div class="bp-alert is-success">{{ session('success') }}</div>@endif

    <header class="bp-hero">
        <div class="bp-hero-row">
            <div>
                <a class="bp-btn bp-btn--ghost-hero bp-hero-back" href="{{ route('buyer.projects.show', ['tenant' => $tenantSlug, 'project' => $buyerRequest->salesProject]) }}"><i class="ph ph-arrow-left" aria-hidden="true"></i> {{ $buyerRequest->salesProject?->title }}</a>
                <h1>Solicitação #{{ $buyerRequest->id }}</h1>
                <p>{{ $buyerRequest->customer?->trade_name ?: ($buyerRequest->customer?->name ?: 'Várias unidades') }} · Criada em {{ $buyerRequest->created_at?->format('d/m/Y H:i') }}</p>
            </div>
            <span class="bp-badge is-info bp-badge--lg">{{ $buyerRequest->statusLabel() }}</span>
        </div>
        <div class="bp-hero-kpis">
            <div class="bp-hero-kpi"><span>Solicitado</span><strong>{{ number_format($summary['requested'], 3, ',', '.') }}</strong></div>
            <div class="bp-hero-kpi"><span>Distribuído</span><strong>{{ number_format($summary['distributed'], 3, ',', '.') }}</strong></div>
            <div class="bp-hero-kpi"><span>Pendente</span><strong>{{ number_format($summary['pending'], 3, ',', '.') }}</strong></div>
            <div class="bp-hero-kpi"><span>Valor atendido</span><strong>R$ {{ number_format((float) $summary['total_value'], 2, ',', '.') }}</strong></div>
        </div>
        @if($reqQty > 0)
            <div class="bp-progress">
                <div class="bp-progress-meta"><span>Atendimento das quantidades solicitadas</span><strong>{{ $fulfilledPct }}% atendido</strong></div>
                <div class="bp-progress-track"><span class="bp-progress-fill" style="width:{{ $fulfilledPct }}%"></span></div>
            </div>
        @endif
    </header>

    <section class="bp-panel">
        <div class="bp-panel-head"><h2><i class="ph-fill ph-package" aria-hidden="true"></i> Itens solicitados ({{ count($summary['items']) }})</h2></div>
        <div class="bp-desktop-table">
            <div class="bp-table-wrap">
                <table class="bp-table">
                    <thead><tr><th>Unidade</th><th>Produto</th><th class="bp-num">Solicitado</th><th class="bp-num">Distribuído</th><th class="bp-num">Pendente</th><th class="bp-num">Excedente</th><th class="bp-num">Unitário</th></tr></thead>
                    <tbody>
                    @foreach($summary['items'] as $row)
                        <tr>
                            <td>{{ $row['customer']?->trade_name ?: ($row['customer']?->name ?: '—') }}</td>
                            <td><span class="bp-inline-product"><x-campo-product-icon :name="$row['product']?->name" :size="24" /> {{ $row['product']?->name }}</span></td>
                            <td class="bp-num">{{ number_format($row['requested_quantity'], 3, ',', '.') }}</td>
                            <td class="bp-num">{{ number_format($row['distributed_quantity'], 3, ',', '.') }}</td>
                            <td class="bp-num">{{ number_format($row['pending_quantity'], 3, ',', '.') }}</td>
                            <td class="bp-num">{{ number_format($row['exceeded_quantity'], 3, ',', '.') }}</td>
                            <td class="bp-num">R$ {{ number_format((float) $row['unit_price'], 2, ',', '.') }}</td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
            </div>
        </div>
        <div class="bp-dist-cards">
            @foreach($summary['items'] as $row)
                <article class="bp-dist-card">
                    <div class="bp-dist-card-top">
                        <div class="bp-dist-product">
                            <x-campo-product-icon :name="$row['product']?->name" :size="28" />
                            <div class="min-w-0">
                                <strong>{{ $row['product']?->name }}</strong>
                                <small>{{ $row['customer']?->trade_name ?: ($row['customer']?->name ?: '—') }}</small>
                            </div>
                        </div>
                        <div class="bp-dist-value">R$ {{ number_format((float) $row['unit_price'], 2, ',', '.') }}</div>
                    </div>
                    <div class="bp-dist-meta">
                        <span>Solic.: {{ number_format($row['requested_quantity'], 3, ',', '.') }}</span>
                        <span>Dist.: <strong>{{ number_format($row['distributed_quantity'], 3, ',', '.') }}</strong></span>
                        <span>Pend.: {{ number_format($row['pending_quantity'], 3, ',', '.') }}</span>
                        @if((float) $row['exceeded_quantity'] > 0)
                            <span>Exc.: {{ number_format($row['exceeded_quantity'], 3, ',', '.') }}</span>
                        @endif
                    </div>
                </article>
            @endforeach
        </div>
        @if($buyerRequest->notes)
            <div class="bp-note-box">
                <strong>Observações:</strong> {{ $buyerRequest->notes }}
            </div>
        @endif
    </section>
</main>
@endsection
