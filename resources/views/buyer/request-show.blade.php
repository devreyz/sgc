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
<main class="cx-page buyer-page">
    @if(session('success'))
        <div class="cx-alert cx-tone-success" role="status"><i class="ph-duotone ph-check-circle" aria-hidden="true"></i> {{ session('success') }}</div>
    @endif

    <x-campo.hero
        :back-url="route('buyer.projects.show', ['tenant' => $tenantSlug, 'project' => $buyerRequest->salesProject])"
        :back-label="$buyerRequest->salesProject?->title ?: 'Projeto'"
        :title="'Solicitação #'.$buyerRequest->id"
        :subtitle="($buyerRequest->customer?->trade_name ?: ($buyerRequest->customer?->name ?: 'Várias unidades')).' · Criada em '.$buyerRequest->created_at?->format('d/m/Y H:i')"
    >
        <x-slot:side>
            <x-campo.pill tone="info" dot lg>{{ $buyerRequest->statusLabel() }}</x-campo.pill>
        </x-slot:side>
        @if($reqQty > 0)
            <div class="cx-hero-progress">
                <div class="cx-hero-progress-meta">
                    <span>Atendimento das quantidades solicitadas</span>
                    <strong>{{ $fulfilledPct }}% atendido</strong>
                </div>
                <div class="cx-hero-progress-track">
                    <span class="cx-hero-progress-fill" style="width:{{ $fulfilledPct }}%"></span>
                </div>
            </div>
        @endif
    </x-campo.hero>

    <x-campo.stat-strip>
        <x-campo.stat label="Solicitado" :value="number_format($summary['requested'], 3, ',', '.')" icon="clipboard-text" tone="info" />
        <x-campo.stat label="Distribuído" :value="number_format($summary['distributed'], 3, ',', '.')" icon="truck" tone="success" />
        <x-campo.stat label="Pendente" :value="number_format($summary['pending'], 3, ',', '.')" icon="clock" tone="warning" />
        <x-campo.stat label="Valor atendido" :value="'R$ '.number_format((float) $summary['total_value'], 2, ',', '.')" icon="currency-circle-dollar" tone="emerald" />
    </x-campo.stat-strip>

    <x-campo.card :title="'Itens solicitados ('.count($summary['items']).')'" subtitle="Acompanhe o atendimento por produto e unidade." icon="package" tone="emerald">
        <div class="cx-desktop-table">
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
        <div class="cx-mobile-cards">
            @foreach($summary['items'] as $row)
                <article class="cx-mcard">
                    <div class="cx-mcard-head">
                        <div class="bp-inline-product min-w-0">
                            <x-campo-product-icon :name="$row['product']?->name" :size="28" />
                            <div class="min-w-0">
                                <strong>{{ $row['product']?->name }}</strong>
                                <small>{{ $row['customer']?->trade_name ?: ($row['customer']?->name ?: '—') }}</small>
                            </div>
                        </div>
                        <span class="cx-row-value">R$ {{ number_format((float) $row['unit_price'], 2, ',', '.') }}</span>
                    </div>
                    <div class="cx-mcard-meta">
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
    </x-campo.card>
</main>
@endsection
