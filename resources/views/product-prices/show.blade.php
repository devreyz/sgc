@extends('layouts.campo')
@section('title', 'Tabela de preços')
@section('page-title', 'Tabela de preços')
@include('product-prices.appearance')
@section('content')
<div class="price-portal">
    <a class="ui-btn ui-btn--ghost justify-self-start" href="{{ route('product-prices.index', $tenant) }}">Voltar para produtos e preços</a>
    @include('product-prices.feedback')
    <header class="price-hero">
        <div><p>{{ $tenant->name }}</p><h1>{{ $record->name }}</h1><p>{{ $items->total() }} itens · {{ $record->active ? 'Ativa' : 'Inativa' }}</p></div>
        <div class="flex flex-wrap items-center gap-2">
            <a class="ui-btn ui-btn--primary" href="{{ route('product-prices.research', [$tenant, $record]) }}"><i class="ph ph-file-pdf" aria-hidden="true"></i> Personalizar PDF</a>
            <a class="ui-btn ui-btn--soft" href="{{ route('product-prices.export', [$tenant, $record, 'xlsx']) }}" download>Baixar Excel</a>
            @can('create', \App\Models\PriceTable::class)
                <form method="post" action="{{ route('product-prices.duplicate', [$tenant, $record]) }}">
                    @csrf
                    <button class="ui-btn ui-btn--soft"><i class="ph ph-copy" aria-hidden="true"></i> Duplicar tabela</button>
                </form>
            @endcan
        </div>
    </header>
    <section class="price-panel grid min-w-0 gap-4">
        <div class="flex flex-wrap items-center justify-between gap-2">
            <h2 class="text-lg font-bold">Preços por produto</h2>
        @can('update', $record)
            <button type="button" class="ui-btn ui-btn--ghost" data-price-dialog="edit-price-table">Editar tabela</button>
            <dialog class="price-dialog" id="edit-price-table" aria-labelledby="edit-price-title">
                <div class="flex items-center justify-between gap-2"><h3 class="font-bold" id="edit-price-title">Editar tabela</h3><button type="button" class="ui-btn ui-btn--ghost" data-price-close>Fechar</button></div>
                <form method="post" action="{{ route('product-prices.table', [$tenant, $record]) }}" class="mt-3 grid gap-2">
                    @csrf
                    <label class="grid gap-1 text-sm">Nome<input class="ui-input" name="name" value="{{ $record->name }}" required maxlength="255"></label>
                    <label class="grid gap-1 text-sm">Anotações internas<textarea class="ui-input" name="notes" maxlength="3000">{{ $record->notes }}</textarea></label>
                    <button class="ui-btn ui-btn--primary justify-self-start">Salvar dados</button>
                </form>
            </dialog>
        @endcan
        </div>
        @can('update', $record)
            <form method="post" action="{{ route('product-prices.price', [$tenant, $record]) }}" class="grid gap-2 sm:grid-cols-[minmax(0,1fr)_9rem_auto] sm:items-end">
                @csrf
                <label class="grid min-w-0 gap-1 text-sm">Produto
                    <select class="ui-input w-full" name="product_id" required>
                        <option value="">Selecione</option>
                        @foreach($options as $option)
                            <option value="{{ $option->id }}">{{ $option->name }} · {{ $option->unit }}</option>
                        @endforeach
                    </select>
                </label>
                <label class="grid gap-1 text-sm">Preço unitário (R$)<input class="ui-input w-full" name="price" inputmode="decimal" placeholder="0,00" required></label>
                <button class="ui-btn ui-btn--primary">Adicionar preço</button>
            </form>
        @endcan
        <ul class="grid divide-y divide-[var(--ui-color-border)]">
            @forelse($items as $item)
                <li class="flex flex-wrap items-center justify-between gap-2 py-3">
                    <span class="min-w-0 break-words"><strong>{{ $item->product?->name ?? 'Produto indisponível' }}</strong> {{ $item->product?->unit }}</span>
                    <div class="flex flex-wrap items-center gap-2">
                        @can('update', $record)
                            @if($item->product && ! $item->product->trashed())
                                <form method="post" action="{{ route('product-prices.price', [$tenant, $record]) }}" class="flex flex-wrap items-center gap-2">
                                    @csrf
                                    <input type="hidden" name="product_id" value="{{ $item->product_id }}">
                                    <input class="ui-input w-28" name="price" inputmode="decimal" aria-label="Preço unitário de {{ $item->product->name }}" value="{{ number_format((float) $item->sale_price, 4, ',', '') }}" required>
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
                        @endcan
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

