@extends('layouts.campo')
@section('title', 'Tabela de preços')
@section('page-title', 'Tabela de preços')
@include('product-prices.appearance')
@section('content')
<x-campo-product-images />
<div class="price-portal">
    <header class="price-hero">
        <div class="price-hero-row">
            <div>
                <a class="ui-btn ui-btn--soft" style="min-height:32px;padding:0 11px;font-size:.78rem;margin-bottom:.5rem" href="{{ route('product-prices.index', [$tenant, 'tab' => 'tables']) }}"><i class="ph ph-arrow-left" aria-hidden="true"></i> Tabelas</a>
                <h1>{{ $record->name }}</h1>
                <p>{{ $tenant->name }} · {{ $record->superseded_at ? 'Substituída' : ($record->published_at ? 'Publicada' : 'Rascunho') }}</p>
            </div>
            <div class="price-hero-actions">
                <a class="ui-btn ui-btn--primary" href="{{ route('product-prices.research', [$tenant, $record]) }}"><i class="ph ph-file-pdf" aria-hidden="true"></i> PDF</a>
                <a class="ui-btn ui-btn--soft" href="{{ route('product-prices.export', [$tenant, $record, 'xlsx']) }}" download><i class="ph ph-file-xls" aria-hidden="true"></i> Excel</a>
                <a class="ui-btn ui-btn--soft" href="{{ route('product-prices.export', [$tenant, $record, 'csv']) }}" download>CSV</a>
                <a class="ui-btn ui-btn--soft" href="{{ route('product-prices.compare', [$tenant, $record]) }}"><i class="ph ph-scales" aria-hidden="true"></i> Comparar</a>
                @can('create', \App\Models\PriceTable::class)
                    <form method="post" action="{{ route('product-prices.duplicate', [$tenant, $record]) }}">
                        @csrf
                        <button class="ui-btn ui-btn--soft"><i class="ph ph-copy" aria-hidden="true"></i> Duplicar</button>
                    </form>
                @endcan
                @can('update', $record)
                    @if(!$record->published_at)
                        <form method="post" action="{{ route('product-prices.publish', [$tenant, $record]) }}" data-campo-confirm="Publicar esta tabela para uso nas operações?" onsubmit="return !!window.campoConfirm || confirm(this.dataset.campoConfirm)">@csrf<button class="ui-btn ui-btn--primary"><i class="ph ph-check-circle" aria-hidden="true"></i> Publicar</button></form>
                    @elseif(!$record->superseded_at)
                        @can('create', \App\Models\PriceTable::class)
                            <form method="post" action="{{ route('product-prices.revise', [$tenant, $record]) }}">@csrf<button class="ui-btn ui-btn--soft">Criar revisão</button></form>
                        @endcan
                        @if($record->isEffectiveOn(today()->toDateString()) && (int) $tenant->default_price_table_id !== (int) $record->id)
                            <form method="post" action="{{ route('product-prices.default', [$tenant, $record]) }}">@csrf<button class="ui-btn ui-btn--soft">Definir padrão</button></form>
                        @endif
                    @endif
                @endcan
            </div>
        </div>
        <div class="price-hero-kpis">
            <div class="price-hero-kpi"><span>Itens</span><strong>{{ $tableStats['count'] ?? $items->total() }}</strong></div>
            <div class="price-hero-kpi"><span>Preço médio</span><strong>R$ {{ number_format($tableStats['avg'] ?? 0, 2, ',', '.') }}</strong></div>
            <div class="price-hero-kpi"><span>Menor preço</span><strong>R$ {{ number_format($tableStats['min'] ?? 0, 2, ',', '.') }}</strong></div>
            <div class="price-hero-kpi"><span>Maior preço</span><strong>R$ {{ number_format($tableStats['max'] ?? 0, 2, ',', '.') }}</strong></div>
        </div>
    </header>

    @include('product-prices.feedback')
    @if($record->active && auth()->user()?->can('viewAny', \App\Models\Product::class))
        @include('dot.shortcuts', ['commands' => ['Consultar nesta tabela' => 'Consultar preço']])
    @endif
    @if($sourceResearch)
        @can('viewAny', \App\Models\PriceTable::class)
            <a class="ui-btn ui-btn--ghost justify-self-start" href="{{ route('price-studies.show', [$tenant, $sourceResearch->id]) }}"><i class="ph ph-link" aria-hidden="true"></i> Pesquisa de origem: {{ $sourceResearch->name }}</a>
        @endcan
    @endif

    <section class="price-panel">
        <div class="pp-panel-head">
            <div>
                <h2><i class="ph-fill ph-tag" aria-hidden="true"></i> Preços por produto</h2>
                <p>Edite os valores e salve rapidamente cada item.</p>
            </div>
            @if($record->isEditable() && Gate::allows('update', $record))
                <button type="button" class="ui-btn ui-btn--ghost" data-price-dialog="edit-price-table"><i class="ph ph-pencil-simple" aria-hidden="true"></i> Editar dados da tabela</button>
                <dialog class="price-dialog" id="edit-price-table" aria-labelledby="edit-price-title">
                    <div class="flex items-center justify-between gap-2"><h3 class="font-bold text-base" id="edit-price-title">Editar tabela</h3><button type="button" class="ui-btn ui-btn--ghost" data-price-close>Fechar</button></div>
                    <form method="post" action="{{ route('product-prices.table', [$tenant, $record]) }}" class="mt-3 grid gap-3">
                        @csrf
                        <label class="grid gap-1 text-sm font-semibold">Nome<input class="ui-input" name="name" value="{{ $record->name }}" required maxlength="255"></label>
                        <label class="grid gap-1 text-sm font-semibold">Anotações internas<textarea class="ui-input" name="notes" maxlength="3000">{{ $record->notes }}</textarea></label>
                        <div class="pp-form-grid-2">
                            <label class="grid gap-1 text-sm font-semibold">Vigência inicial<input class="ui-input" type="date" name="valid_from" value="{{ $record->valid_from?->toDateString() }}"></label>
                            <label class="grid gap-1 text-sm font-semibold">Vigência final<input class="ui-input" type="date" name="valid_until" value="{{ $record->valid_until?->toDateString() }}"></label>
                        </div>
                        <button class="ui-btn ui-btn--primary justify-self-end">Salvar dados</button>
                    </form>
                </dialog>
            @endif
        </div>

        @if($record->isEditable() && Gate::allows('update', $record))
            <div class="pp-form-section">
                <form data-quick-once method="post" action="{{ route('product-prices.price', [$tenant, $record]) }}" class="grid gap-2 sm:grid-cols-[minmax(0,1fr)_10rem_auto] sm:items-end">
                    @csrf
                    <label class="grid min-w-0 gap-1 text-sm font-semibold">Produto
                        <select data-campo-select data-campo-label="Produto" class="ui-input w-full" name="product_id" required>
                            <option value="">Selecione um produto</option>
                            @foreach($options as $option)
                                <option value="{{ $option->id }}" data-product-name="{{ $option->name }}" data-icon-url="{{ $option->icon_url }}">{{ $option->name }} · {{ $option->unit }}</option>
                            @endforeach
                        </select>
                    </label>
                    <label class="grid gap-1 text-sm font-semibold">Preço unitário (R$)
                        <input class="ui-input w-full" name="price" inputmode="decimal" placeholder="0,00" required>
                    </label>
                    <button class="ui-btn ui-btn--primary"><i class="ph ph-plus" aria-hidden="true"></i> Adicionar</button>
                </form>

                <div class="flex flex-wrap gap-3 pt-2" style="border-top:1px solid var(--pp-line)">
                    <form method="post" action="{{ route('product-prices.adjustment', [$tenant, $record]) }}" class="flex items-end flex-wrap gap-2">
                        @csrf
                        <label class="grid gap-1 text-xs font-bold" style="color:var(--pp-muted)">Reajuste em lote (%)
                            <input class="ui-input" style="width:7.5rem" name="percentage" type="number" step="0.0001" min="-99.9999" max="999" placeholder="Ex.: 5" required>
                        </label>
                        <button class="ui-btn ui-btn--soft">Prévia</button>
                    </form>
                    <form method="post" enctype="multipart/form-data" action="{{ route('product-prices.import.preview', [$tenant, $record]) }}" class="flex items-end flex-wrap gap-2">
                        @csrf
                        <label class="grid gap-1 text-xs font-bold" style="color:var(--pp-muted)">Importar CSV
                            <input class="ui-input" type="file" name="file" accept=".csv,text/csv" required>
                        </label>
                        <button class="ui-btn ui-btn--soft">Conferir CSV</button>
                    </form>
                </div>
            </div>
        @endif

        <x-quick-filter target="quick-prices" label="Buscar produto nesta página" />

        <ul id="quick-prices" class="pp-price-list">
            @forelse($items as $item)
                <li class="pp-price-row">
                    <span class="pp-price-row-main">
                        <x-campo-product-icon :product="$item->product" :size="36" />
                        <span class="min-w-0">
                            <strong class="block truncate">{{ $item->product?->name ?? 'Produto indisponível' }}</strong>
                            <small style="color:var(--pp-muted)">{{ $item->product?->unit }}@if($item->product?->ncm) · NCM {{ $item->product->ncm }}@endif</small>
                        </span>
                    </span>
                    <div class="pp-price-row-actions">
                        @if($record->isEditable() && Gate::allows('update', $record))
                            @if($item->product && ! $item->product->trashed())
                                <form method="post" action="{{ route('product-prices.price', [$tenant, $record]) }}" class="flex items-center gap-2">
                                    @csrf
                                    <input type="hidden" name="product_id" value="{{ $item->product_id }}">
                                    <input class="ui-input pp-price-input" name="price" inputmode="decimal" data-quick-price aria-label="Preço unitário de {{ $item->product->name }}" value="{{ number_format((float) $item->sale_price, 4, ',', '') }}" required>
                                    <button class="ui-btn ui-btn--primary" style="min-height:40px;padding:0 13px">Salvar</button>
                                </form>
                            @else
                                <strong style="font-variant-numeric:tabular-nums">R$ {{ number_format((float) $item->sale_price, 4, ',', '.') }}</strong>
                            @endif
                            <form method="post" action="{{ route('product-prices.remove', [$tenant, $record, $item]) }}">
                                @csrf
                                @method('DELETE')
                                <button class="ui-btn ui-btn--danger" style="min-height:40px;padding:0 11px" aria-label="Retirar {{ $item->product?->name }}"><i class="ph ph-trash" aria-hidden="true"></i></button>
                            </form>
                        @else
                            <strong style="font-size:1rem;font-variant-numeric:tabular-nums">R$ {{ number_format((float) $item->sale_price, 4, ',', '.') }}</strong>
                        @endif
                    </div>
                </li>
            @empty
                <li class="py-4 text-sm" style="color:var(--pp-muted)">Adicione produtos e preços para montar esta tabela.</li>
            @endforelse
        </ul>
        {{ $items->links('vendor.pagination.bento') }}
    </section>
</div>
@endsection
