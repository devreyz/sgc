@extends('layouts.campo')

@section('title', 'Relatório de Distribuição')
@section('page-title', 'Relatório de Distribuição')
@section('user-role', $organization->short_name ?: $organization->name)

@php
    $routeTenant = request()->route('tenant');
    $tenantSlug = is_object($routeTenant) ? $routeTenant->slug : $routeTenant;
    $bentoNavigation = \App\Support\PortalNavigation::make('buyer', 'projects', $tenantSlug);
    $maxProductVal = max(1, (float) $byProduct->max('total_value'));
    $maxCustomerVal = max(1, (float) $byCustomer->max('total_value'));
@endphp

@include('buyer._campo')

@section('content')
<main class="cx-page buyer-page">
    <x-campo.hero
        :back-url="route('buyer.projects.show', ['tenant' => $tenantSlug, 'project' => $project])"
        :back-label="$project->title"
        title="Relatório de distribuição"
        subtitle="Acompanhe quantidades solicitadas, entregues, saldos e valores consolidados."
    >
        <x-slot:actions>
            <button type="button" class="cx-hero-pill" onclick="window.print()">
                <i class="ph-duotone ph-printer" aria-hidden="true"></i>
                <span>Imprimir</span>
            </button>
            <a class="cx-hero-pill cx-hero-pill--accent" data-sgc-export href="{{ route('buyer.reports.export', ['tenant' => $tenantSlug, 'project' => $project, 'customer_id' => $customerId ?: null, 'q' => $search ?: null]) }}">
                <i class="ph ph-download-simple" aria-hidden="true"></i>
                <span>Exportar CSV</span>
            </a>
        </x-slot:actions>
    </x-campo.hero>

    <x-campo.stat-strip>
        <x-campo.stat label="Total distribuído" :value="'R$ '.number_format($total, 2, ',', '.')" icon="currency-circle-dollar" tone="emerald" />
        <x-campo.stat label="Qtd. solicitada" :value="number_format($totalRequested, 3, ',', '.')" icon="clipboard-text" tone="info" />
        <x-campo.stat label="Qtd. distribuída" :value="number_format($totalDistributed, 3, ',', '.')" icon="truck" tone="success" />
        <x-campo.stat label="Saldo pendente" :value="number_format($totalPending, 3, ',', '.')" icon="clock" tone="warning" />
    </x-campo.stat-strip>

    <x-campo.card title="Filtros" icon="funnel" tone="emerald">
        <form method="get" class="cx-filter-bar">
            <label class="cx-field cx-field--grow">
                <span>Unidade</span>
                <select class="cx-input" name="customer_id" data-campo-select data-campo-label="Unidade">
                    <option value="">Todas as unidades</option>
                    @foreach($customers as $customer)
                        <option value="{{ $customer->id }}" @selected($customerId === (int) $customer->id)>{{ $customer->trade_name ?: $customer->name }}</option>
                    @endforeach
                </select>
            </label>
            <label class="cx-field cx-field--grow">
                <span>Buscar produto</span>
                <input class="cx-input" type="search" name="q" value="{{ $search }}" placeholder="Nome do produto...">
            </label>
            <button type="submit" class="cx-btn cx-btn--primary">
                <i class="ph ph-funnel" aria-hidden="true"></i> Filtrar
            </button>
            @if($customerId || filled($search))
                <a class="cx-btn" href="{{ route('buyer.reports.distribution', ['tenant' => $tenantSlug, 'project' => $project]) }}">Limpar</a>
            @endif
        </form>
    </x-campo.card>

    <div class="cx-grid-2">
        <x-campo.card title="Por produto" icon="package" tone="success">
            @if($byProduct->isNotEmpty())
                <div class="bp-bar-list">
                    @foreach($byProduct->take(10) as $p)
                        <div class="bp-bar-row">
                            <div class="bp-bar-meta"><span>{{ $p['name'] }} ({{ number_format($p['distributed'], 2, ',', '.') }} {{ $p['unit'] }})</span><strong>R$ {{ number_format($p['total_value'], 2, ',', '.') }}</strong></div>
                            <div class="bp-bar-track"><span class="bp-bar-fill" style="width:{{ max(4, round(($p['total_value'] / $maxProductVal) * 100, 1)) }}%"></span></div>
                        </div>
                    @endforeach
                </div>
            @else
                <x-campo.empty icon="package" title="Sem dados para o filtro atual" />
            @endif
        </x-campo.card>

        <x-campo.card title="Por unidade" icon="buildings" tone="info">
            @if($byCustomer->isNotEmpty())
                <div class="bp-bar-list">
                    @foreach($byCustomer->take(10) as $c)
                        <div class="bp-bar-row">
                            <div class="bp-bar-meta"><span>{{ $c['name'] }}</span><strong>R$ {{ number_format($c['total_value'], 2, ',', '.') }}</strong></div>
                            <div class="bp-bar-track"><span class="bp-bar-fill" style="width:{{ max(4, round(($c['total_value'] / $maxCustomerVal) * 100, 1)) }}%;background:var(--ui-color-info)"></span></div>
                        </div>
                    @endforeach
                </div>
            @else
                <x-campo.empty icon="buildings" title="Sem dados para o filtro atual" />
            @endif
        </x-campo.card>
    </div>

    <x-campo.card :title="'Detalhamento ('.$rows->count().' linha(s))'" icon="table" tone="emerald">
        <div class="cx-desktop-table">
            <div class="bp-table-wrap">
                <table class="bp-table">
                    <thead>
                        <tr><th>Unidade</th><th>Produto</th><th class="bp-num">Solicitado</th><th class="bp-num">Distribuído</th><th class="bp-num">Saldo</th><th class="bp-num">Excedente</th><th class="bp-num">Unitário</th><th class="bp-num">Total</th></tr>
                    </thead>
                    <tbody>
                    @forelse($rows as $row)
                        <tr>
                            <td>{{ $row['customer']?->report_name ?? $row['customer']?->name }}</td>
                            <td><span class="bp-inline-product"><x-campo-product-icon :name="$row['product']?->name" :size="22" /> {{ $row['product']?->name }}</span></td>
                            <td class="bp-num">{{ number_format($row['requested_quantity'], 3, ',', '.') }}</td>
                            <td class="bp-num">{{ number_format($row['distributed_quantity'], 3, ',', '.') }}</td>
                            <td class="bp-num">{{ number_format($row['pending_quantity'], 3, ',', '.') }}</td>
                            <td class="bp-num">{{ number_format($row['exceeded_quantity'], 3, ',', '.') }}</td>
                            <td class="bp-num">R$ {{ number_format($row['unit_price'], 2, ',', '.') }}</td>
                            <td class="bp-num"><strong>R$ {{ number_format($row['total_value'], 2, ',', '.') }}</strong></td>
                        </tr>
                    @empty
                        <tr><td colspan="8" style="color:var(--bp-muted)">Nenhuma distribuição aprovada para este filtro.</td></tr>
                    @endforelse
                    </tbody>
                    <tfoot>
                        <tr><th colspan="7" class="bp-num">Total geral</th><th class="bp-num">R$ {{ number_format($total, 2, ',', '.') }}</th></tr>
                    </tfoot>
                </table>
            </div>
        </div>
        <div class="cx-mobile-cards">
            @forelse($rows as $row)
                <article class="cx-mcard">
                    <div class="cx-mcard-head">
                        <div class="bp-inline-product min-w-0">
                            <x-campo-product-icon :name="$row['product']?->name" :size="28" />
                            <div class="min-w-0">
                                <strong>{{ $row['product']?->name }}</strong>
                                <small>{{ $row['customer']?->report_name ?? $row['customer']?->name }}</small>
                            </div>
                        </div>
                        <span class="cx-row-value">R$ {{ number_format($row['total_value'], 2, ',', '.') }}</span>
                    </div>
                    <div class="cx-mcard-meta">
                        <span>Solic.: {{ number_format($row['requested_quantity'], 3, ',', '.') }}</span>
                        <span>Dist.: <strong>{{ number_format($row['distributed_quantity'], 3, ',', '.') }}</strong></span>
                        <span>Saldo: {{ number_format($row['pending_quantity'], 3, ',', '.') }}</span>
                        <span>Unit.: R$ {{ number_format($row['unit_price'], 2, ',', '.') }}</span>
                    </div>
                </article>
            @empty
                <x-campo.empty icon="table" title="Nenhuma distribuição aprovada para este filtro" />
            @endforelse
            @if($rows->isNotEmpty())
                <div class="bp-summary-box">
                    <div class="bp-summary-line"><span>Total geral</span><strong>R$ {{ number_format($total, 2, ',', '.') }}</strong></div>
                </div>
            @endif
        </div>
    </x-campo.card>
</main>
@endsection
