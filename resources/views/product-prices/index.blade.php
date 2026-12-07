@extends('layouts.campo')
@section('title', 'Produtos e preços')
@section('page-title', 'Produtos e preços')
@section('content')
<div class="col-span-full mx-auto grid w-full max-w-5xl gap-5">
    @include('product-prices.feedback')
    @if($tables)
        <section class="ui-card grid min-w-0 gap-4 p-4 sm:p-6">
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
            <ul class="grid divide-y divide-[var(--ui-color-border)]">
                @forelse($tables as $table)
                    <li>
                        @can('view', $table)
                            <a class="flex min-h-11 flex-wrap items-center justify-between gap-2 py-2" href="{{ route('product-prices.show', [$tenant, $table]) }}">
                                <strong class="break-words">{{ $table->name }}</strong>
                                <span class="text-sm">{{ $table->items_count }} itens · {{ $table->active ? 'Ativa' : 'Inativa' }}</span>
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
        <section class="ui-card grid min-w-0 gap-4 p-4 sm:p-6">
            <h2 class="text-xl font-bold">Produtos</h2>
            <form method="get" action="{{ route('product-prices.index', $tenant) }}" class="flex flex-wrap items-end gap-2">
                <label class="grid min-w-0 flex-1 gap-1 text-sm">Buscar por nome
                    <input class="ui-input" name="q" value="{{ $search }}">
                </label>
                <button class="ui-btn ui-btn--soft">Buscar</button>
            </form>
            @can('create', \App\Models\Product::class)
                <details class="rounded-lg border border-[var(--ui-color-border)] p-3">
                    <summary class="cursor-pointer font-semibold">Adicionar produto</summary>
                    @include('product-prices.product-form', ['product' => null])
                </details>
            @endcan
            <ul class="grid divide-y divide-[var(--ui-color-border)]">
                @forelse($products as $product)
                    <li class="min-w-0 py-3">
                        @can('update', $product)
                            <details>
                                <summary class="cursor-pointer break-words font-semibold">{{ $product->name }} · {{ $product->unit }}{{ $product->status ? '' : ' · Inativo' }}</summary>
                                @include('product-prices.product-form')
                            </details>
                        @else
                            {{ $product->name }} · {{ $product->unit }}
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
@endsection

