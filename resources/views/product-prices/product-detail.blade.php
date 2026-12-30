@extends('layouts.campo')
@section('title', $record->name)
@section('page-title', $record->name)
@include('product-prices.appearance')
@section('content')
@php
    $bentoNavigation = \App\Support\PortalNavigation::make('product-prices', 'products', $tenant->slug);
    $months = \App\Support\BrazilianProductReference::months();
    $currentMonth = (int) now()->month;
    $maxPrice = max(1, (float) $priceComparison->max('price'));
@endphp
<div class="price-portal">
    <header class="price-hero">
        <div class="price-hero-row">
            <div class="flex items-center gap-3 min-w-0">
                <span style="display:grid;place-items:center;width:64px;height:64px;flex:0 0 64px;border-radius:18px;background:rgba(255,255,255,.12);border:1px solid rgba(255,255,255,.2)">
                    <x-campo-product-icon :product="$record" :size="48" />
                </span>
                <div class="min-w-0">
                    <a class="ui-btn ui-btn--soft" style="min-height:28px;padding:0 10px;font-size:.74rem;margin-bottom:.35rem" href="{{ route('product-prices.index', $tenant) }}"><i class="ph ph-arrow-left" aria-hidden="true"></i> Produtos e preços</a>
                    <h1>{{ $record->name }}</h1>
                    <p>{{ $record->unit }} · {{ $record->type?->label() ?? 'Produto' }} · {{ $record->status ? 'Ativo' : 'Inativo' }}</p>
                </div>
            </div>
        </div>
        <div class="price-hero-kpis">
            <div class="price-hero-kpi">
                <span>NCM</span>
                <strong>@if($record->ncm){{ $record->ncm }}@elseif(!empty($globalFiscalDefaults['ncm'])){{ $globalFiscalDefaults['ncm'] }} <small style="font-weight:500;opacity:.85">(sug. catálogo)</small>@else Não informado @endif</strong>
            </div>
            <div class="price-hero-kpi">
                <span>CFOP padrão</span>
                <strong>@if($record->cfop){{ $record->cfop }}@elseif(!empty($globalFiscalDefaults['cfop'])){{ $globalFiscalDefaults['cfop'] }} <small style="font-weight:500;opacity:.85">(sug. catálogo)</small>@else Padrão @endif</strong>
            </div>
            <div class="price-hero-kpi">
                <span>CEST</span>
                <strong>@if($record->cest){{ $record->cest }}@elseif(!empty($globalFiscalDefaults['cest'])){{ $globalFiscalDefaults['cest'] }} <small style="font-weight:500;opacity:.85">(sug. catálogo)</small>@else — @endif</strong>
            </div>
            @if($seasonality)
                <div class="price-hero-kpi"><span>Sazonalidade ({{ $regions[$region] }})</span><strong>{{ $seasonality['current_label'] }}</strong></div>
            @endif
        </div>
    </header>

    @include('product-prices.feedback')

    @if($seasonality)
        <section class="price-panel">
            <div class="pp-panel-head">
                <div>
                    <h2><i class="ph-fill ph-calendar-dots" aria-hidden="true"></i> Sazonalidade por região — {{ $regions[$region] }}</h2>
                    <p>{{ $seasonality['tip'] }}</p>
                </div>
                <div class="pp-region-pills">
                    @foreach($regions as $code => $label)
                        <a class="pp-region-pill {{ $region === $code ? 'is-active' : '' }}" href="{{ route('product-prices.product.show', [$tenant, $record, 'region' => $code]) }}">{{ $label }}</a>
                    @endforeach
                </div>
            </div>
            <div class="pp-season-scroll">
                <table class="pp-season-table">
                    <thead>
                        <tr>
                            <th>Mês</th>
                            @foreach($months as $mNum => $mLabel)
                                <th class="{{ $mNum === $currentMonth ? 'is-current' : '' }}">{{ $mLabel }}</th>
                            @endforeach
                        </tr>
                    </thead>
                    <tbody>
                        <tr>
                            <td style="font-weight:700;padding-left:.5rem">Oferta estimada</td>
                            @foreach($months as $mNum => $mLabel)
                                @php
                                    $st = $seasonality['months'][$mNum] ?? 'medium';
                                    $short = $st === 'high' ? 'S' : ($st === 'low' ? 'E' : 'R');
                                @endphp
                                <td class="pp-season-cell">
                                    <span class="pp-season-dot is-{{ $st }} {{ $mNum === $currentMonth ? 'is-now' : '' }}" title="{{ $mLabel }}: {{ $st === 'high' ? 'Safra' : ($st === 'low' ? 'Entressafra' : 'Regular') }}">{{ $short }}</span>
                                </td>
                            @endforeach
                        </tr>
                    </tbody>
                </table>
            </div>
        </section>
    @endif

    @can('viewAny', \App\Models\PriceTable::class)
        <section class="price-panel">
            <div class="pp-panel-head">
                <div>
                    <h2><i class="ph-fill ph-chart-bar" aria-hidden="true"></i> Comparativo de preços nas tabelas</h2>
                    <p>Veja a evolução e variação deste produto entre tabelas cadastradas.</p>
                </div>
            </div>
            @if($priceComparison->isNotEmpty())
                <div class="pp-bar-list">
                    @foreach($priceComparison as $pc)
                        <div class="pp-bar-row">
                            <div class="pp-bar-meta">
                                <span>{{ $pc['table'] }}</span>
                                <strong>R$ {{ number_format($pc['price'], 4, ',', '.') }}</strong>
                            </div>
                            <div class="pp-bar-track">
                                <span class="pp-bar-fill" style="width:{{ max(4, round(($pc['price'] / $maxPrice) * 100, 1)) }}%;background:{{ $pc['active'] ? 'var(--pp-success)' : 'var(--pp-info)' }}"></span>
                            </div>
                        </div>
                    @endforeach
                </div>
            @endif
            <div class="pp-grid">
                @forelse($prices as $item)
                    @can('view', $item->priceTable)
                        <a class="price-tile" href="{{ route('product-prices.show', [$tenant, $item->priceTable]) }}" style="text-decoration:none">
                            <div><strong>{{ $item->priceTable->name }}</strong><small>{{ $item->priceTable->superseded_at ? 'Substituída' : ($item->priceTable->published_at ? 'Publicada' : 'Rascunho') }} · {{ $item->unit_snapshot ?? $record->unit }}</small></div>
                            <strong style="font-variant-numeric:tabular-nums">R$ {{ number_format($item->sale_price, 4, ',', '.') }}</strong>
                        </a>
                    @endcan
                @empty
                    <p class="text-sm" style="color:var(--pp-muted)">Nenhuma tabela com este produto.</p>
                @endforelse
            </div>
            {{ $prices->links('vendor.pagination.bento') }}
        </section>
    @endcan

    @can('update', $record)
        <section class="price-panel">
            <div class="pp-panel-head">
                <div><h2><i class="ph-fill ph-pencil-simple" aria-hidden="true"></i> Editar cadastro e códigos fiscais</h2></div>
            </div>
            @include('product-prices.product-form', ['product' => $record])
        </section>
    @endcan

    @can('viewAny', \App\Models\SalesProject::class)
        <section class="price-panel">
            <div class="pp-panel-head"><h2><i class="ph-fill ph-folder-open" aria-hidden="true"></i> Projetos com meta deste produto</h2></div>
            <div class="pp-grid">
                @forelse($projects as $project)
                    @can('view', $project)
                        <div class="price-tile"><strong>{{ $project->title }}</strong><small>{{ $project->start_date?->format('d/m/Y') }}</small></div>
                    @endcan
                @empty
                    <p class="text-sm" style="color:var(--pp-muted)">Nenhum projeto encontrado.</p>
                @endforelse
            </div>
            @if(method_exists($projects, 'links')){{ $projects->links('vendor.pagination.bento') }}@endif
        </section>
    @endcan
</div>
@endsection
