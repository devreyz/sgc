@extends('layouts.campo')
@section('title', 'Tabela de preços')
@section('page-title', 'Tabela de preços')
@include('product-prices.appearance')
@section('content')
<div class="price-portal">
    <a class="ui-btn ui-btn--ghost justify-self-start" href="{{ route('product-prices.index', $tenant) }}">Voltar para produtos e preços</a>
    @include('product-prices.feedback')
    @if($record->active && auth()->user()?->can('viewAny', \App\Models\Product::class))
        @include('dot.shortcuts', ['commands' => ['Consultar nesta tabela' => 'Consultar preço']])
    @endif
    <header class="price-hero">
        <div><p>{{ $tenant->name }}</p><h1>{{ $record->name }}</h1><p>{{ $items->total() }} itens · {{ $record->superseded_at ? 'Substituída' : ($record->published_at ? 'Publicada' : 'Rascunho') }}</p></div>
        <div class="flex flex-wrap items-center gap-2">
            <a class="ui-btn ui-btn--primary" href="{{ route('product-prices.research', [$tenant, $record]) }}"><i class="ph ph-file-pdf" aria-hidden="true"></i> Personalizar PDF</a>
            <a class="ui-btn ui-btn--soft" href="{{ route('product-prices.export', [$tenant, $record, 'xlsx']) }}" download>Baixar Excel</a>
            <a class="ui-btn ui-btn--soft" href="{{ route('product-prices.export', [$tenant, $record, 'csv']) }}" download>CSV</a>
            <a class="ui-btn ui-btn--soft" href="{{ route('product-prices.compare', [$tenant, $record]) }}">Comparar</a>
            @can('create', \App\Models\PriceTable::class)
                <form method="post" action="{{ route('product-prices.duplicate', [$tenant, $record]) }}">
                    @csrf
                    <button class="ui-btn ui-btn--soft"><i class="ph ph-copy" aria-hidden="true"></i> Duplicar tabela</button>
                </form>
            @endcan
            @can('update', $record)
                @if(!$record->published_at)
                    <form method="post" action="{{ route('product-prices.publish', [$tenant, $record]) }}" data-campo-confirm="Publicar e bloquear alterações nesta versão?" onsubmit="return !!window.campoConfirm || confirm(this.dataset.campoConfirm)">@csrf<button class="ui-btn ui-btn--primary">Publicar</button></form>
                @elseif(!$record->superseded_at)
                    @can('create', \App\Models\PriceTable::class)
                        <form method="post" action="{{ route('product-prices.revise', [$tenant, $record]) }}">@csrf<button class="ui-btn ui-btn--soft">Criar revisão</button></form>
                    @endcan
                    @if($record->isEffectiveOn(today()->toDateString()) && (int) $tenant->default_price_table_id !== (int) $record->id)
                        <form method="post" action="{{ route('product-prices.default', [$tenant, $record]) }}">@csrf<button class="ui-btn ui-btn--ghost">Definir padrão comercial</button></form>
                    @endif
                @endif
            @endcan
        </div>
    </header>
    @if($sourceResearch)
        @can('viewAny', \App\Models\PriceTable::class)
            <a class="ui-btn ui-btn--ghost justify-self-start" href="{{ route('price-studies.show', [$tenant, $sourceResearch->id]) }}">Pesquisa de origem: {{ $sourceResearch->name }}</a>
        @endcan
    @endif
    <section class="price-panel grid min-w-0 gap-4">
        <div class="flex flex-wrap items-center justify-between gap-2">
            <h2 class="text-lg font-bold">Preços por produto</h2>
        @if(!$record->published_at && Gate::allows('update', $record))
            <form method="post" action="{{ route('product-prices.adjustment', [$tenant, $record]) }}" class="flex items-end flex-wrap gap-2">@csrf<label class="grid gap-1 text-sm">Reajuste (%)<input class="ui-input" name="percentage" type="number" step="0.0001" min="-99.9999" max="999" required></label><button class="ui-btn ui-btn--soft">Prévia do reajuste</button></form>
            <form method="post" enctype="multipart/form-data" action="{{ route('product-prices.import.preview', [$tenant, $record]) }}" class="flex items-end flex-wrap gap-2">@csrf<label class="grid gap-1 text-sm">Importar CSV<input class="ui-input" type="file" name="file" accept=".csv,text/csv" required></label><button class="ui-btn ui-btn--soft">Conferir arquivo</button></form>
            <button type="button" class="ui-btn ui-btn--ghost" data-price-dialog="edit-price-table">Editar tabela</button>
            <dialog class="price-dialog" id="edit-price-table" aria-labelledby="edit-price-title">
                <div class="flex items-center justify-between gap-2"><h3 class="font-bold" id="edit-price-title">Editar tabela</h3><button type="button" class="ui-btn ui-btn--ghost" data-price-close>Fechar</button></div>
                <form method="post" action="{{ route('product-prices.table', [$tenant, $record]) }}" class="mt-3 grid gap-2">
                    @csrf
                    <label class="grid gap-1 text-sm">Nome<input class="ui-input" name="name" value="{{ $record->name }}" required maxlength="255"></label>
                    <label class="grid gap-1 text-sm">Anotações internas<textarea class="ui-input" name="notes" maxlength="3000">{{ $record->notes }}</textarea></label>
                    <label class="grid gap-1 text-sm">Vigência inicial<input class="ui-input" type="date" name="valid_from" value="{{ $record->valid_from?->toDateString() }}"></label>
                    <label class="grid gap-1 text-sm">Vigência final<input class="ui-input" type="date" name="valid_until" value="{{ $record->valid_until?->toDateString() }}"></label>
                    <button class="ui-btn ui-btn--primary justify-self-start">Salvar dados</button>
                </form>
            </dialog>
        @endif
        </div>
        @if(!$record->published_at && Gate::allows('update', $record))
            <form data-quick-once method="post" action="{{ route('product-prices.price', [$tenant, $record]) }}" class="grid gap-2 sm:grid-cols-[minmax(0,1fr)_9rem_auto] sm:items-end">
                @csrf
                <label class="grid min-w-0 gap-1 text-sm">Produto
                    <x-campo-product-select /><select data-campo-select class="ui-input w-full" name="product_id" required>
                        <option value="">Selecione</option>
                        @foreach($options as $option)
                            <option value="{{ $option->id }}" data-product-name="{{ $option->name }}">{{ $option->name }} · {{ $option->unit }}</option>
                        @endforeach
                    </select>
                </label>
                <label class="grid gap-1 text-sm">Preço unitário (R$)<input class="ui-input w-full" name="price" inputmode="decimal" placeholder="0,00" required></label>
                <button class="ui-btn ui-btn--primary">Adicionar preço</button>
            </form>
        @endif
        <x-quick-filter target="quick-prices" label="Buscar produto nesta página" />
        <ul id="quick-prices" class="grid divide-y divide-[var(--ui-color-border)]">
            @forelse($items as $item)
                <li class="flex flex-wrap items-center justify-between gap-2 py-3">
                    <span class="flex items-center gap-2 min-w-0 break-words"><x-campo-product-icon :product="$item->product" /><span><strong>{{ $item->product?->name ?? 'Produto indisponível' }}</strong> {{ $item->product?->unit }}</span></span>
                    <div class="flex flex-wrap items-center gap-2">
                        @if(!$record->published_at && Gate::allows('update', $record))
                            @if($item->product && ! $item->product->trashed())
                                <form method="post" action="{{ route('product-prices.price', [$tenant, $record]) }}" class="flex flex-wrap items-center gap-2">
                                    @csrf
                                    <input type="hidden" name="product_id" value="{{ $item->product_id }}">
                                    <input class="ui-input w-28" name="price" inputmode="decimal" data-quick-price aria-label="Preço unitário de {{ $item->product->name }}" value="{{ number_format((float) $item->sale_price, 4, ',', '') }}" required>
                                    <button class="ui-btn ui-btn--soft">Salvar</button>
                                </form>
                            @else
                                <span>R$ {{ number_format((float) $item->sale_price, 4, ',', '.') }}</span>
                            @endif
                            <form method="post" action="{{ route('product-prices.remove', [$tenant, $record, $item]) }}">
                                @csrf
                                @method('DELETE')
                                <button class="ui-btn ui-btn--ghost">Retirar</button>
                            </form>
                        @else
                            <span>R$ {{ number_format((float) $item->sale_price, 4, ',', '.') }}</span>
                        @endif
                    </div>
                </li>
            @empty
                <li class="py-3 text-sm">Adicione produtos e preços para montar a pesquisa.</li>
            @endforelse
        </ul>
        {{ $items->links() }}
    </section>
</div>
@endsection

