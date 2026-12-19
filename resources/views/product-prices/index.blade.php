@extends('layouts.campo')
@section('title', 'Produtos e preços')
@section('page-title', 'Produtos e preços')
@include('product-prices.appearance')
@section('content')
<div class="price-portal">
    <header class="price-hero">
        <div><p>{{ $tenant->name }}</p><h1>Produtos e preços</h1><p>Gerencie o catálogo e prepare pesquisas para envio.</p></div>
        @if($products)
            <a class="ui-btn ui-btn--soft" href="{{ route('product-prices.catalog', $tenant) }}">Catálogo do Sinorb</a>
            @can('create', \App\Models\Product::class)
                <button type="button" class="ui-btn ui-btn--primary" data-price-dialog="new-product"><i class="ph ph-plus" aria-hidden="true"></i> Novo produto</button>
            @endcan
        @endif
    </header>
    @include('product-prices.feedback')
    @if($products)
        @include('dot.shortcuts', ['commands' => ['Buscar no catálogo' => 'Buscar produto']])
    @endif
    @if($tables)
        <section class="price-panel grid gap-4">
            <a class="ui-btn ui-btn--soft justify-self-start" href="{{ route('price-studies.index', $tenant) }}">Pesquisas com cotações</a>
            <h1 class="text-xl font-bold">Pesquisas de preço</h1>
            @can('create', \App\Models\PriceTable::class)
                <form method="post" action="{{ route('product-prices.table', $tenant) }}" class="flex flex-wrap items-end gap-2">
                    @csrf
                    <label class="grid min-w-0 flex-1 gap-1 text-sm">Nome da nova tabela
                        <input class="ui-input" name="name" maxlength="255" placeholder="Ex. Pesquisa PNAE — dezembro" required>
                    </label>
                    <button class="ui-btn ui-btn--primary">Criar tabela</button>
                </form>
            @endcan
            <ul class="grid gap-2 sm:grid-cols-2">
                @forelse($tables as $table)
                    <li>
                        @can('view', $table)
                            <a class="price-tile" href="{{ route('product-prices.show', [$tenant, $table]) }}">
                                <span><strong>{{ $table->name }}</strong><small>{{ $table->items_count }} itens · {{ $table->active ? 'Ativa' : 'Inativa' }}</small></span>
                                <i class="ph ph-arrow-right" aria-hidden="true"></i>
                            </a>
                        @else
                            <div class="py-2">{{ $table->name }}</div>
                        @endcan
                    </li>
                @empty
                    <li class="py-2 text-sm">Nenhuma tabela cadastrada.</li>
                @endforelse
            </ul>
            {{ $tables->links() }}
        </section>
    @endif
    @if($products)
        <section class="price-panel grid gap-4">
            <h2 class="text-xl font-bold">Produtos</h2>
            <form method="get" action="{{ route('product-prices.index', $tenant) }}" class="flex flex-wrap items-end gap-2">
                <label class="grid min-w-0 flex-1 gap-1 text-sm">Buscar por nome
                    <input class="ui-input" name="q" value="{{ $search }}">
                </label>
                <button class="ui-btn ui-btn--soft">Buscar</button>
            </form>
            @can('create', \App\Models\Product::class)
                <dialog class="price-dialog" id="new-product" aria-labelledby="new-product-title">
                    <div class="flex items-center justify-between gap-2"><h3 class="font-bold" id="new-product-title">Novo produto</h3><button type="button" class="ui-btn ui-btn--ghost" data-price-close>Fechar</button></div>
                    @include('product-prices.product-form', ['product' => null, 'catalogEntry' => $selectedProduct])
                </dialog>
            @endcan
            <ul class="grid gap-2 sm:grid-cols-2">
                @forelse($products as $product)
                    <li class="price-tile">
                        <a class="flex items-center gap-3" href="{{ route('product-prices.product.show', [$tenant, $product]) }}"><x-campo-product-icon :product="$product" /><span><strong>{{ $product->name }}</strong><small>{{ $product->unit }} · {{ $product->status ? 'Ativo' : 'Inativo' }}</small></span></a>
                        @can('update', $product)
                            <button type="button" class="ui-btn ui-btn--ghost" data-price-dialog="edit-product-{{ $product->id }}" aria-label="Editar {{ $product->name }}">Editar</button>
                            <dialog class="price-dialog" id="edit-product-{{ $product->id }}" aria-labelledby="product-title-{{ $product->id }}">
                                <div class="flex items-center justify-between gap-2"><h3 class="font-bold" id="product-title-{{ $product->id }}">Editar produto</h3><button type="button" class="ui-btn ui-btn--ghost" data-price-close>Fechar</button></div>
                                @include('product-prices.product-form')
                            </dialog>
                        @endcan
                    </li>
                @empty
                    <li class="py-2 text-sm">Nenhum produto encontrado.</li>
                @endforelse
            </ul>
            {{ $products->links() }}
        </section>
    @endif
</div>
@if($selectedProduct)
    @push('scripts')
        <script>document.getElementById('new-product')?.showModal();</script>
    @endpush
@endif
@endsection

