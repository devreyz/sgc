@extends('layouts.campo')
@section('title', 'Produtos e preços')
@section('page-title', 'Produtos e preços')
@include('product-prices.appearance')
@section('content')
@php
    $bentoNavigation = \App\Support\PortalNavigation::make('product-prices', $activeTab, $tenant->slug);
    $months = \App\Support\BrazilianProductReference::months();
    $currentMonth = (int) now()->month;
    $typeTotal = max(1, (int) $stats['total_products']);
@endphp
<div class="price-portal">
    <header class="price-hero">
        <div class="price-hero-row">
            <div>
                <span class="price-hero-eyebrow"><i class="ph-fill ph-leaf" aria-hidden="true"></i> Gestão comercial</span>
                <h1>Produtos e preços</h1>
                <p>{{ $tenant->name }} · Catálogo, códigos fiscais (NF-e), tabelas e sazonalidade.</p>
            </div>
            <div class="price-hero-actions">
                @if($products)
                    <a class="ui-btn ui-btn--soft" href="{{ route('product-prices.catalog', $tenant) }}"><i class="ph ph-globe" aria-hidden="true"></i> Catálogo Sinorb</a>
                    @can('create', \App\Models\Product::class)
                        <button type="button" class="ui-btn ui-btn--primary" data-price-dialog="new-product"><i class="ph ph-plus" aria-hidden="true"></i> Novo produto</button>
                    @endcan
                @endif
            </div>
        </div>
        <div class="price-hero-kpis">
            <div class="price-hero-kpi"><span>Produtos ativos</span><strong>{{ $stats['active_products'] }} / {{ $stats['total_products'] }}</strong></div>
            <div class="price-hero-kpi"><span>Cobertura NCM</span><strong>{{ number_format($stats['ncm_coverage'], 1, ',', '.') }}%</strong></div>
            <div class="price-hero-kpi"><span>Tabelas de preço</span><strong>{{ $stats['tables_count'] }}</strong></div>
            <div class="price-hero-kpi"><span>Em safra ({{ $regions[$region] }})</span><strong>{{ $stats['in_season_now'] }}</strong></div>
        </div>
    </header>

    @include('product-prices.feedback')

    <nav class="pp-tabs" aria-label="Seções de produtos e preços">
        @if($products)
            <a class="pp-tab {{ $activeTab === 'products' ? 'is-active' : '' }}" href="{{ route('product-prices.index', [$tenant, 'tab' => 'products', 'region' => $region]) }}"><i class="ph-fill ph-package" aria-hidden="true"></i> Produtos ({{ $stats['total_products'] }})</a>
        @endif
        @if($tables)
            <a class="pp-tab {{ $activeTab === 'tables' ? 'is-active' : '' }}" href="{{ route('product-prices.index', [$tenant, 'tab' => 'tables', 'region' => $region]) }}"><i class="ph-fill ph-tag" aria-hidden="true"></i> Tabelas ({{ $stats['tables_count'] }})</a>
        @endif
        <a class="pp-tab {{ $activeTab === 'analytics' ? 'is-active' : '' }}" href="{{ route('product-prices.index', [$tenant, 'tab' => 'analytics', 'region' => $region]) }}"><i class="ph-fill ph-chart-bar" aria-hidden="true"></i> Análises &amp; Sazonalidade</a>
    </nav>

    @if($products && $activeTab === 'products')
        @include('dot.shortcuts', ['commands' => ['Buscar no catálogo' => 'Buscar produto']])
        <section class="price-panel">
            <div class="pp-panel-head">
                <div>
                    <h2><i class="ph-fill ph-package" aria-hidden="true"></i> Catálogo da organização</h2>
                    <p>Toque em um produto para ver preços comparativos, códigos fiscais e sazonalidade.</p>
                </div>
            </div>

            <form method="get" action="{{ route('product-prices.index', $tenant) }}" class="pp-filters">
                <input type="hidden" name="tab" value="products">
                <input type="hidden" name="region" value="{{ $region }}">
                <label class="grid gap-1 text-xs font-bold pp-filter-search" style="color:var(--pp-muted)">Buscar por nome, código ou NCM
                    <input class="ui-input" type="search" name="q" value="{{ $search }}" placeholder="Ex.: alface, 07051100...">
                </label>
                <label class="grid gap-1 text-xs font-bold" style="color:var(--pp-muted)">Tipo
                    <select class="ui-input" name="type" data-campo-select data-campo-label="Tipo">
                        <option value="">Todos</option>
                        @foreach(\App\Enums\ProductType::cases() as $t)
                            <option value="{{ $t->value }}" @selected($typeFilter === $t->value)>{{ $t->label() }}</option>
                        @endforeach
                    </select>
                </label>
                <label class="grid gap-1 text-xs font-bold" style="color:var(--pp-muted)">Situação
                    <select class="ui-input" name="status" data-campo-select data-campo-label="Situação">
                        <option value="">Todas</option>
                        <option value="active" @selected($statusFilter === 'active')>Ativos</option>
                        <option value="inactive" @selected($statusFilter === 'inactive')>Inativos</option>
                    </select>
                </label>
                <label class="grid gap-1 text-xs font-bold" style="color:var(--pp-muted)">Fiscal (NCM)
                    <select class="ui-input" name="fiscal" data-campo-select data-campo-label="Fiscal (NCM)">
                        <option value="">Todos</option>
                        <option value="with_ncm" @selected($fiscalFilter === 'with_ncm')>Com NCM</option>
                        <option value="missing_ncm" @selected($fiscalFilter === 'missing_ncm')>Sem NCM</option>
                    </select>
                </label>
                <button class="ui-btn ui-btn--primary" type="submit"><i class="ph ph-funnel" aria-hidden="true"></i> Filtrar</button>
            </form>

            @can('create', \App\Models\Product::class)
                <dialog class="price-dialog" id="new-product" aria-labelledby="new-product-title">
                    <div class="flex items-center justify-between gap-2"><h3 class="font-bold text-base" id="new-product-title">Novo produto</h3><button type="button" class="ui-btn ui-btn--ghost" data-price-close><i class="ph ph-x" aria-hidden="true"></i> Fechar</button></div>
                    @include('product-prices.product-form', ['product' => null, 'catalogEntry' => $selectedProduct])
                </dialog>
            @endcan

            <ul class="pp-grid">
                @forelse($products as $product)
                    @php
                        $pSeason = \App\Support\BrazilianProductReference::seasonalityForProduct($product->name, $region);
                    @endphp
                    <li class="price-tile">
                        <a class="flex items-center gap-3 min-w-0 flex-1" href="{{ route('product-prices.product.show', [$tenant, $product]) }}" style="text-decoration:none;color:inherit">
                            <x-campo-product-icon :product="$product" :size="40" />
                            <div class="min-w-0">
                                <strong class="block truncate">{{ $product->name }}</strong>
                                <small>{{ $product->unit }} · {{ $product->type?->label() ?? 'Produto' }}</small>
                                <div class="pp-badges">
                                    @if(!$product->status)<span class="pp-badge is-off">Inativo</span>@endif
                                    @if($product->ncm)
                                        <span class="pp-badge">NCM {{ $product->ncm }}</span>
                                    @else
                                        <span class="pp-badge is-low">Sem NCM</span>
                                    @endif
                                    @if($pSeason)
                                        <span class="pp-badge is-{{ $pSeason['current_status'] }}">{{ $pSeason['current_label'] }}</span>
                                    @endif
                                </div>
                            </div>
                        </a>
                        @can('update', $product)
                            <button type="button" class="ui-btn ui-btn--ghost" style="min-height:36px;padding:0 11px;font-size:.8rem" data-price-dialog="edit-product-{{ $product->id }}" aria-label="Editar {{ $product->name }}"><i class="ph ph-pencil-simple" aria-hidden="true"></i> Editar</button>
                            <dialog class="price-dialog" id="edit-product-{{ $product->id }}" aria-labelledby="product-title-{{ $product->id }}">
                                <div class="flex items-center justify-between gap-2"><h3 class="font-bold text-base" id="product-title-{{ $product->id }}">Editar produto</h3><button type="button" class="ui-btn ui-btn--ghost" data-price-close><i class="ph ph-x" aria-hidden="true"></i> Fechar</button></div>
                                @include('product-prices.product-form')
                            </dialog>
                        @endcan
                    </li>
                @empty
                    <li class="py-4 text-sm" style="color:var(--pp-muted)">Nenhum produto encontrado para estes filtros.</li>
                @endforelse
            </ul>
            {{ $products->links('vendor.pagination.bento') }}
        </section>
    @endif

    @if($tables && $activeTab === 'tables')
        <section class="price-panel">
            <div class="pp-panel-head">
                <div>
                    <h2><i class="ph-fill ph-tag" aria-hidden="true"></i> Tabelas e pesquisas de preço</h2>
                    <p>Compare versões, publique tabelas vigentes e gere PDFs personalizados.</p>
                </div>
                <a class="ui-btn ui-btn--soft" href="{{ route('price-studies.index', $tenant) }}"><i class="ph ph-chart-line-up" aria-hidden="true"></i> Pesquisas com cotações</a>
            </div>
            @can('create', \App\Models\PriceTable::class)
                <form method="post" action="{{ route('product-prices.table', $tenant) }}" class="flex flex-wrap items-end gap-2">
                    @csrf
                    <label class="grid min-w-0 flex-1 gap-1 text-xs font-bold" style="color:var(--pp-muted)">Nome da nova tabela
                        <input class="ui-input" name="name" maxlength="255" placeholder="Ex.: Pesquisa PNAE — Janeiro 2027" required>
                    </label>
                    <button class="ui-btn ui-btn--primary"><i class="ph ph-plus" aria-hidden="true"></i> Criar tabela</button>
                </form>
            @endcan
            <ul class="pp-grid">
                @forelse($tables as $table)
                    @php
                        $tTotal = (int) ($table->items_count ?? 0);
                        $tActive = isset($table->active_items_count) ? (int) $table->active_items_count : $tTotal;
                        $tInactive = max(0, $tTotal - $tActive);
                        $tDefault = (int) $tenant->default_price_table_id === (int) $table->id;
                        $tVigencia = ($table->valid_from || $table->valid_until)
                            ? ($table->valid_from?->format('d/m/y') ?? '—').' até '.($table->valid_until?->format('d/m/y') ?? 'indet.')
                            : 'Sem prazo final';
                    @endphp
                    <li>
                        @can('view', $table)
                            <a class="price-tile" href="{{ route('product-prices.show', [$tenant, $table]) }}" style="text-decoration:none">
                                <div class="min-w-0">
                                    <strong class="block truncate">{{ $table->name }}</strong>
                                    <small>{{ $tActive }} {{ $tActive === 1 ? 'item ativo' : 'itens ativos' }}@if($tInactive > 0) · {{ $tInactive }} {{ $tInactive === 1 ? 'desativado' : 'desativados' }}@endif · {{ $tVigencia }}</small>
                                    <div class="pp-badges">
                                        <span class="pp-badge {{ $table->active ? 'is-high' : 'is-medium' }}">{{ $table->superseded_at ? 'Substituída' : ($table->published_at ? 'Publicada' : 'Rascunho') }}</span>
                                        @if($tDefault)<span class="pp-badge is-high"><i class="ph-fill ph-star" aria-hidden="true"></i> Padrão da organização</span>@endif
                                    </div>
                                </div>
                                <i class="ph ph-arrow-right" aria-hidden="true"></i>
                            </a>
                        @else
                            <div class="price-tile"><span>{{ $table->name }}</span></div>
                        @endcan
                    </li>
                @empty
                    <li class="py-4 text-sm" style="color:var(--pp-muted)">Nenhuma tabela cadastrada ainda.</li>
                @endforelse
            </ul>
            {{ $tables->links('vendor.pagination.bento') }}
        </section>
    @endif

    @if($activeTab === 'analytics')
        <div class="pp-chart-grid">
            <section class="price-panel">
                <div class="pp-panel-head">
                    <div>
                        <h2><i class="ph-fill ph-chart-bar" aria-hidden="true"></i> Cobertura de itens ativos por tabela</h2>
                        <p>Quantos produtos ativos da organização possuem preço ativo em cada tabela.</p>
                    </div>
                </div>
                @if($tableComparison->isNotEmpty())
                    <div class="pp-bar-list">
                        @foreach($tableComparison->take(8) as $t)
                            <div class="pp-bar-row">
                                <div class="pp-bar-meta">
                                    <span>{{ $t['name'] }}@if($t['is_default']) · Padrão da org.@endif</span>
                                    <strong>{{ $t['active_items_count'] }} / {{ $stats['active_products'] }} ({{ number_format($t['coverage_pct'], 0, ',', '.') }}%)</strong>
                                </div>
                                <div class="pp-bar-track">
                                    <span class="pp-bar-fill" style="width:{{ max(4, $t['coverage_pct']) }}%;background:{{ $t['is_default'] ? 'var(--pp-success)' : ($t['active'] ? 'var(--pp-info)' : 'var(--pp-warning)') }}"></span>
                                </div>
                            </div>
                        @endforeach
                    </div>
                @else
                    <p class="text-sm" style="color:var(--pp-muted)">Cadastre tabelas com preços para acompanhar a cobertura.</p>
                @endif
            </section>

            <section class="price-panel">
                <div class="pp-panel-head">
                    <div>
                        <h2><i class="ph-fill ph-shield-check" aria-hidden="true"></i> Qualidade cadastral e fiscal</h2>
                        <p>Progresso de preenchimento para emissão de notas e catálogos.</p>
                    </div>
                </div>
                <div class="pp-bar-list">
                    <div class="pp-bar-row">
                        <div class="pp-bar-meta"><span>Produtos com NCM informado</span><strong>{{ $stats['with_ncm'] }} / {{ $stats['total_products'] }} ({{ number_format($stats['ncm_coverage'], 1, ',', '.') }}%)</strong></div>
                        <div class="pp-bar-track"><span class="pp-bar-fill" style="width:{{ max(2, $stats['ncm_coverage']) }}%;background:var(--pp-success)"></span></div>
                    </div>
                    <div class="pp-bar-row">
                        @php $catPct = $stats['total_products'] > 0 ? round(($stats['linked_catalog'] / $stats['total_products']) * 100, 1) : 0; @endphp
                        <div class="pp-bar-meta"><span>Vinculados ao catálogo Sinorb</span><strong>{{ $stats['linked_catalog'] }} / {{ $stats['total_products'] }} ({{ number_format($catPct, 1, ',', '.') }}%)</strong></div>
                        <div class="pp-bar-track"><span class="pp-bar-fill" style="width:{{ max(2, $catPct) }}%;background:var(--pp-info)"></span></div>
                    </div>
                    @foreach($typeBreakdown as $tb)
                        <div class="pp-bar-row">
                            <div class="pp-bar-meta"><span>{{ $tb['label'] }}</span><strong>{{ $tb['count'] }}</strong></div>
                            <div class="pp-bar-track"><span class="pp-bar-fill" style="width:{{ max(4, round(($tb['count'] / $typeTotal) * 100, 1)) }}%;background:var(--pp-warning)"></span></div>
                        </div>
                    @endforeach
                </div>
            </section>
        </div>

        <section class="price-panel">
            <div class="pp-panel-head">
                <div>
                    <h2><i class="ph-fill ph-calendar-dots" aria-hidden="true"></i> Sazonalidade por região — {{ $regions[$region] }}</h2>
                    <p>Referência de safra (oferta alta), regular e entressafra (tendência de alta de preço) para os seus produtos ativos.</p>
                </div>
                <div class="pp-region-pills" role="navigation" aria-label="Região do Brasil">
                    @foreach($regions as $code => $label)
                        <a class="pp-region-pill {{ $region === $code ? 'is-active' : '' }}" href="{{ route('product-prices.index', [$tenant, 'tab' => 'analytics', 'region' => $code]) }}">{{ $label }}</a>
                    @endforeach
                </div>
            </div>

            <div class="pp-badges">
                <span class="pp-badge is-high">S = Safra (alta oferta)</span>
                <span class="pp-badge is-medium">R = Regular</span>
                <span class="pp-badge is-low">E = Entressafra</span>
            </div>

            @if($seasonalityRows->isNotEmpty())
                <div class="pp-season-scroll">
                    <table class="pp-season-table">
                        <thead>
                            <tr>
                                <th>Produto</th>
                                @foreach($months as $mNum => $mLabel)
                                    <th class="{{ $mNum === $currentMonth ? 'is-current' : '' }}">{{ $mLabel }}</th>
                                @endforeach
                            </tr>
                        </thead>
                        <tbody>
                            @foreach($seasonalityRows->take(30) as $row)
                                <tr>
                                    <td>
                                        <a href="{{ route('product-prices.product.show', [$tenant, $row['product'], 'region' => $region]) }}" style="display:flex;align-items:center;gap:.45rem;color:var(--pp-text);text-decoration:none;font-weight:700">
                                            <x-campo-product-icon :product="$row['product']" :size="24" />
                                            <span>{{ $row['product']->name }}</span>
                                        </a>
                                    </td>
                                    @foreach($months as $mNum => $mLabel)
                                        @php
                                            $st = $row['season']['months'][$mNum] ?? 'medium';
                                            $short = $st === 'high' ? 'S' : ($st === 'low' ? 'E' : 'R');
                                        @endphp
                                        <td class="pp-season-cell">
                                            <span class="pp-season-dot is-{{ $st }} {{ $mNum === $currentMonth ? 'is-now' : '' }}" title="{{ $mLabel }}: {{ $st === 'high' ? 'Safra' : ($st === 'low' ? 'Entressafra' : 'Regular') }}">{{ $short }}</span>
                                        </td>
                                    @endforeach
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
                <small style="color:var(--pp-faint);font-size:.73rem">Indicativo baseado no calendário agrícola brasileiro (padrões CONAB/CEAGESP). Cultivo protegido e irrigado pode manter oferta mesmo na entressafra.</small>
            @else
                <p class="text-sm" style="color:var(--pp-muted)">Cadastre produtos hortifruti/agrícolas ativos para acompanhar o calendário sazonal da região {{ $regions[$region] }}.</p>
            @endif
        </section>
    @endif
</div>
@if($selectedProduct)
    @push('scripts')
        <script>document.getElementById('new-product')?.showModal();</script>
    @endpush
@endif
@endsection
