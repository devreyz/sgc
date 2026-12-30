@extends('layouts.campo')
@section('title', 'Pesquisas com cotações')
@include('product-prices.appearance')
@section('content')
@php
    $bentoNavigation = \App\Support\PortalNavigation::make('product-prices', 'studies', $tenant->slug);
@endphp
<div class="price-portal">
    <a class="ui-btn ui-btn--ghost justify-self-start" href="{{ route('product-prices.index', $tenant) }}">Produtos e preços</a>
    <header class="price-hero"><h1>Pesquisas com cotações</h1></header>
    @include('product-prices.feedback')
    <section class="price-panel grid gap-3">
        @can('create', \App\Models\PriceTable::class)
            <form method="post" action="{{ route('price-studies.store', $tenant) }}" class="flex flex-wrap items-end gap-2">
                @csrf
                <label class="grid flex-1 gap-1">Nome da pesquisa<input class="ui-input" name="name" maxlength="255" value="{{ old('name') }}" required></label>
                <button class="ui-btn ui-btn--primary">Criar pesquisa</button>
            </form>
        @endcan
        @forelse($studies as $study)
            <a class="price-tile" href="{{ route('price-studies.show', [$tenant, $study->id]) }}">
                <strong>{{ $study->name }}</strong><span>{{ $study->approved_at ? 'Aprovada' : 'Em andamento' }}</span>
            </a>
        @empty
            <p>Nenhuma pesquisa cadastrada.</p>
        @endforelse
        {{ $studies->links() }}
    </section>
</div>
@endsection
