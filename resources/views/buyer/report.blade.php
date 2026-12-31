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
<main class="buyer-page">
    <header class="bp-hero">
        <div class="bp-hero-row">
            <div>
                <a class="bp-btn bp-btn--ghost-hero" style="min-height:30px;padding:0 10px;font-size:.76rem;margin-bottom:.45rem" href="{{ route('buyer.projects.show', ['tenant' => $tenantSlug, 'project' => $project]) }}"><i class="ph ph-arrow-left" aria-hidden="true"></i> {{ $project->title }}</a>
                <h1>Relatório de distribuição</h1>
                <p>Acompanhe quantidades solicitadas, entregues, saldos e valores consolidados.</p>
            </div>
            <div class="bp-hero-actions">
                <a class="bp-btn bp-btn--accent" data-sgc-export href="{{ route('buyer.reports.export', ['tenant' => $tenantSlug, 'project' => $project, 'customer_id' => $customerId ?: null, 'q' => $search ?: null]) }}">
                    <i class="ph ph-download-simple" aria-hidden="true"></i> Exportar CSV
                </a>
                <button type="button" class="bp-btn bp-btn--ghost-hero" onclick="window.print()">
                    <i class="ph ph-printer" aria-hidden="true"></i> Imprimir
                </button>
            </div>
        </div>
        <div class="bp-hero-kpis">
            <div class="bp-hero-kpi"><span>Total distribuído</span><strong>R$ {{ number_format($total, 2, ',', '.') }}</strong></div>
            <div class="bp-hero-kpi"><span>Qtd. solicitada</span><strong>{{ number_format($totalRequested, 3, ',', '.') }}</strong></div>
            <div class="bp-hero-kpi"><span>Qtd. distribuída</span><strong>{{ number_format($totalDistributed, 3, ',', '.') }}</strong></div>
            <div class="bp-hero-kpi"><span>Saldo pendente</span><strong>{{ number_format($totalPending, 3, ',', '.') }}</strong></div>
        </div>
    </header>

    <section class="bp-panel">
        <form method="get" class="flex flex-wrap gap-2 items-end">
            <label class="grid gap-1 text-xs font-bold flex-1 min-w-[180px]" style="color:var(--bp-muted)">Unidade
                <select class="bp-input" name="customer_id" data-campo-select data-campo-label="Unidade">
                    <option value="">Todas as unidades</option>
                    @foreach($customers as $customer)
                        <option value="{{ $customer->id }}" @selected($customerId === (int) $customer->id)>{{ $customer->trade_name ?: $customer->name }}</option>
                    @endforeach
                </select>
            </label>
            <label class="grid gap-1 text-xs font-bold flex-1 min-w-[180px]" style="color:var(--bp-muted)">Buscar produto
                <input class="bp-input" type="search" name="q" value="{{ $search }}" placeholder="Nome do produto...">
            </label>
            <button type="submit" class="bp-btn bp-btn--primary"><i class="ph ph-funnel" aria-hidden="true"></i> Filtrar</button>
        </form>
    </section>

    <div class="bp-grid-2">
        <section class="bp-panel">
            <div class="bp-panel-head"><h2><i class="ph-fill ph-package" aria-hidden="true"></i> Por produto</h2></div>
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
                <p style="color:var(--bp-muted);font-size:.86rem">Sem dados para o filtro atual.</p>
            @endif
        </section>

        <section class="bp-panel">
            <div class="bp-panel-head"><h2><i class="ph-fill ph-buildings" aria-hidden="true"></i> Por unidade</h2></div>
            @if($byCustomer->isNotEmpty())
                <div class="bp-bar-list">
                    @foreach($byCustomer->take(10) as $c)
                        <div class="bp-bar-row">
                            <div class="bp-bar-meta"><span>{{ $c['name'] }}</span><strong>R$ {{ number_format($c['total_value'], 2, ',', '.') }}</strong></div>
                            <div class="bp-bar-track"><span class="bp-bar-fill" style="width:{{ max(4, round(($c['total_value'] / $maxCustomerVal) * 100, 1)) }}%;background:var(--bp-info)"></span></div>
                        </div>
                    @endforeach
                </div>
            @else
                <p style="color:var(--bp-muted);font-size:.86rem">Sem dados para o filtro atual.</p>
            @endif
        </section>
    </div>

    <section class="bp-panel">
        <div class="bp-panel-head"><h2><i class="ph-fill ph-table" aria-hidden="true"></i> Detalhamento ({{ $rows->count() }} linha(s))</h2></div>
        <div class="bp-table-wrap">
            <table class="bp-table">
                <thead>
                    <tr><th>Unidade</th><th>Produto</th><th class="bp-num">Solicitado</th><th class="bp-num">Distribuído</th><th class="bp-num">Saldo</th><th class="bp-num">Excedente</th><th class="bp-num">Unitário</th><th class="bp-num">Total</th></tr>
                </thead>
                <tbody>
                @forelse($rows as $row)
                    <tr>
                        <td>{{ $row['customer']?->report_name ?? $row['customer']?->name }}</td>
                        <td><span style="display:inline-flex;align-items:center;gap:.4rem"><x-campo-product-icon :name="$row['product']?->name" :size="22" /> {{ $row['product']?->name }}</span></td>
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
    </section>
</main>
@endsection
