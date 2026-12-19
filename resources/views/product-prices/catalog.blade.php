@extends('layouts.campo')
@section('title', 'Catálogo do Sinorb')
@section('page-title', 'Catálogo do Sinorb')
@include('product-prices.appearance')
@section('content')
<div class="price-portal">
    <a class="ui-btn ui-btn--ghost justify-self-start" href="{{ route('product-prices.index', $tenant) }}">Voltar a produtos e preços</a>
    <header class="price-hero">
        <h1>Catálogo do Sinorb</h1>
        <div class="flex flex-wrap gap-2">
            @if($proposals->total())
                <a class="ui-btn ui-btn--soft" href="#requests">Solicitações ({{ $proposals->total() }})</a>
            @endif
            @if($reviewer)
                <a class="ui-btn ui-btn--primary" href="#new-global">Novo produto global</a>
            @else
                @can('create', \App\Models\Product::class)
                    <button class="ui-btn ui-btn--primary" type="button" data-price-dialog="request-product">Solicitar inclusão</button>
                @endcan
            @endif
        </div>
    </header>
    @if($linkProduct)<p>Selecionar referência global para <strong>{{ $linkProduct->name }}</strong></p>@endif
    @include('product-prices.feedback')
    <section class="price-panel grid gap-3">
        <form class="catalog-search" method="get">
            @if($linkProduct)<input type="hidden" name="link_product" value="{{ $linkProduct->id }}">@endif
            <input type="search" class="ui-input" name="q" maxlength="120" value="{{ $query }}" aria-label="Nome, código ou nome regional" placeholder="Nome ou código">
            <button class="ui-btn ui-btn--primary">Buscar</button>
        </form>
        @forelse($entries as $entry)
            <div class="price-tile catalog-entry">
                <span class="flex items-center gap-3"><x-campo-product-icon :icon="$entry->icon_key" /><span><strong>{{ $entry->name }}</strong><small>{{ $entry->category }}</small></span></span>
                <div class="catalog-actions flex flex-wrap items-center justify-end gap-1">
                @if($linkProduct)
                    <form method="post" action="{{ route('product-prices.product.catalog', [$tenant, $linkProduct]) }}">@csrf<input type="hidden" name="global_product_id" value="{{ $entry->id }}"><button class="ui-btn ui-btn--soft">Vincular</button></form>
                @else
                @can('create', \App\Models\Product::class)
                    <a class="ui-btn ui-btn--soft" href="{{ route('product-prices.index', [$tenant, 'catalog_product' => $entry->id]) }}">Adicionar</a>
                @endcan
                @endif
                @if($reviewer)
                    @if(Route::has(['product-prices.fiscal', 'product-prices.fiscal.store', 'product-prices.fiscal.close']))
                        <a class="ui-btn ui-btn--ghost" href="{{ route('product-prices.fiscal', [$tenant, $entry->id]) }}">Fiscal</a>
                    @endif
                    <button type="button" class="ui-btn ui-btn--ghost" data-price-dialog="icon-{{ $entry->id }}" aria-label="Editar ícone de {{ $entry->name }}">Ícone</button>
                @endif
                </div>
            </div>
            @if($reviewer)
                <dialog class="price-dialog" id="icon-{{ $entry->id }}" aria-label="Ícone de {{ $entry->name }}">
                <div class="flex items-center justify-between mb-3"><strong>{{ $entry->name }}</strong><button type="button" class="ui-btn ui-btn--ghost" data-price-close>Fechar</button></div>
                <form method="post" action="{{ route('product-prices.catalog.icon', [$tenant, $entry]) }}" class="grid gap-2">
                    @csrf
                    <x-campo-icon-picker :value="$entry->icon_key" :suggestion="$entry->name" />
                    <button class="ui-btn ui-btn--soft justify-self-start">Salvar ícone</button>
                </form>
                </dialog>
            @endif
        @empty
            <p>Nenhum produto encontrado no catálogo.</p>
        @endforelse
        {{ $entries->links() }}
    </section>
    @if(!$reviewer)
    @can('create', \App\Models\Product::class)
        <dialog class="price-dialog" id="request-product" aria-label="Solicitar inclusão no catálogo">
        <form method="post" class="catalog-form grid gap-3" action="{{ route('product-prices.catalog.request', $tenant) }}">
            @csrf
            <div class="flex justify-between items-center gap-2"><h2 class="font-bold">Solicitar inclusão no catálogo</h2><button type="button" data-price-close class="ui-btn ui-btn--ghost">Fechar</button></div>
            <input type="hidden" name="price_editor" value="request-product">
            <label>Nome do produto<input class="ui-input w-full" name="name" required maxlength="255" value="{{ old('name', $query) }}"></label>
            <label>Categoria sugerida<input class="ui-input w-full" name="category" maxlength="255" value="{{ old('category') }}"></label>
            <button class="ui-btn ui-btn--primary justify-self-start">Enviar solicitação</button>
        </form>
        </dialog>
    @endcan
    @endif
    @if($proposals->isNotEmpty())
        <section class="price-panel grid gap-3" id="requests">
            <h2 class="font-bold">{{ $reviewer ? 'Analisar solicitações' : 'Solicitações da organização' }}</h2>
            @foreach($proposals as $proposal)
                <article class="grid gap-2 border-t pt-3 break-words">
                    <div class="flex flex-wrap justify-between gap-2">
                        <strong>{{ $proposal->name }}</strong>
                        <span>{{ ['pending'=>'Em análise', 'approved'=>'Aprovada', 'rejected'=>'Recusada'][$proposal->status] }}</span>
                    </div>
                    <small>{{ $proposal->category }} @if($reviewer) · Organização #{{ $proposal->tenant_id }} @endif</small>
                    @if($proposal->reason)<p>{{ $proposal->reason }}</p>@endif
                    @if($reviewer && $proposal->status === 'pending')
                        <form method="post" class="catalog-form grid gap-2" action="{{ route('product-prices.catalog.review', [$tenant, $proposal->id]) }}">
                            @csrf
                            <x-campo-icon-picker :suggestion="$proposal->name" />
                            <label>Motivo em caso de recusa<input class="ui-input w-full" name="reason" maxlength="500"></label>
                            <div class="flex flex-wrap gap-2">
                                <button class="ui-btn ui-btn--primary" name="decision" value="approved">Aprovar</button>
                                <button class="ui-btn ui-btn--ghost" name="decision" value="rejected">Recusar</button>
                            </div>
                        </form>
                    @endif
                </article>
            @endforeach
            {{ $proposals->links() }}
        </section>
    @endif
    @if($reviewer)
        <form id="new-global" class="catalog-form price-panel grid gap-3" method="post" action="{{ route('product-prices.catalog.store', $tenant) }}">
            @csrf
            <h2 class="font-bold">Cadastrar produto global</h2>
            <label>Nome<input class="ui-input w-full" name="name" maxlength="255" required></label>
            <label>Código<input class="ui-input w-full" name="code" maxlength="255"></label>
            <label>Categoria<input class="ui-input w-full" name="category" maxlength="255"></label>
            <label>Família<input class="ui-input w-full" name="family" maxlength="255"></label>
            <x-campo-icon-picker :value="old('icon_key')" />
            <label>Nomes regionais separados por vírgula<input class="ui-input w-full" name="aliases" maxlength="1000"></label>
            <button class="ui-btn ui-btn--primary justify-self-start">Cadastrar</button>
        </form>
    @endif
</div>
@endsection
