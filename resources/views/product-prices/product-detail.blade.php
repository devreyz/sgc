@extends('layouts.campo')
@section('title', $record->name)
@include('product-prices.appearance')
@section('content')
<div class="price-portal">
    <a class="ui-btn ui-btn--ghost justify-self-start" href="{{ route('product-prices.index', $tenant) }}">Produtos e preços</a>
    <header class="price-hero flex items-center gap-3"><x-campo-product-icon :product="$record" :size="72" /><div><h1>{{ $record->name }}</h1><p>{{ $record->unit }} · {{ $record->status ? 'Ativo' : 'Inativo' }}</p></div></header>
    @include('product-prices.feedback')
    @can('update', $record)
        <section class="price-panel"><h2 class="font-bold">Cadastro</h2>@include('product-prices.product-form', ['product' => $record])</section>
    @endcan
    @can('viewAny', \App\Models\PriceTable::class)
        <section class="price-panel grid gap-2"><h2 class="font-bold">Preços e versões</h2>
            @forelse($prices as $item)
                @can('view', $item->priceTable)
                    <a class="price-tile" href="{{ route('product-prices.show', [$tenant, $item->priceTable]) }}"><span><strong>{{ $item->priceTable->name }}</strong><small>{{ $item->priceTable->superseded_at ? 'Substituída' : ($item->priceTable->published_at ? 'Publicada' : 'Rascunho') }} · {{ $item->unit_snapshot ?? $record->unit }}</small></span><span>R$ {{ number_format($item->sale_price, 4, ',', '.') }}</span></a>
                @endcan
            @empty<p>Nenhuma tabela com este produto.</p>@endforelse
            {{ $prices->links() }}
        </section>
    @endcan
    @can('viewAny', \App\Models\SalesProject::class)
        <section class="price-panel grid gap-2"><h2 class="font-bold">Projetos com meta deste produto</h2>@forelse($projects as $project) @can('view', $project)<div class="price-tile"><strong>{{ $project->title }}</strong><span>{{ $project->start_date?->format('d/m/Y') }}</span></div>@endcan @empty<p>Nenhum projeto encontrado.</p>@endforelse{{ $projects->links() }}</section>
    @endcan
</div>
@endsection
