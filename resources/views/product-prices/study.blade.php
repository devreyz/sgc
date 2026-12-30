@extends('layouts.campo')
@section('title', $research->name)
@include('product-prices.appearance')
@section('content')
@php
    $bentoNavigation = \App\Support\PortalNavigation::make('product-prices', 'studies', $tenant->slug);
    $approved = json_decode($research->approved_prices ?? '{}', true);
@endphp
<div class="price-portal">
    <a class="ui-btn ui-btn--ghost justify-self-start" href="{{ route('price-studies.index', $tenant) }}">Voltar às pesquisas</a>
    <header class="price-hero"><h1>{{ $research->name }}</h1><p>{{ $research->approved_at ? 'Aprovada' : 'Em andamento' }}</p></header>
    @include('product-prices.feedback')
    <div class="flex flex-wrap gap-2">
        @foreach(['pdf' => 'PDF', 'xlsx' => 'Excel', 'csv' => 'CSV'] as $format => $label)
            <a class="ui-btn ui-btn--soft" @if($format === 'pdf') data-sgc-pdf title="Pesquisa — {{ $research->name }}" @else download @endif href="{{ route('price-studies.export', [$tenant, $research->id, $format]) }}"><i class="ph ph-download-simple"></i> {{ $label }}</a>
        @endforeach
    </div>
    @if($research->price_table_id && auth()->user()->can('view_price::table'))
        <a class="ui-btn ui-btn--soft justify-self-start" href="{{ route('product-prices.show', [$tenant, $research->price_table_id]) }}">Abrir tabela gerada</a>
    @endif
    @can('create', \App\Models\PriceTable::class)
        @if(!$research->approved_at)
            <section class="price-panel grid gap-3">
                <h2 class="font-bold">Registrar cotação</h2>
                <form method="get" class="flex flex-wrap gap-2">
                    <input class="ui-input" name="q" maxlength="100" aria-label="Buscar produto" placeholder="Filtrar produtos" value="{{ request('q') }}">
                    <button class="ui-btn ui-btn--soft">Buscar</button>
                </form>
                <form method="post" action="{{ route('price-studies.quote', [$tenant, $research->id]) }}" class="grid gap-3 sm:grid-cols-2">
                    @csrf
                    <label class="grid gap-1">Produto<x-campo-product-select /><select data-campo-select class="ui-input" name="product_id" required>
                        <option value="">Selecione</option>
                        @foreach($products as $product)<option value="{{ $product->id }}" data-product-name="{{ $product->name }}" @selected(old('product_id') == $product->id)>{{ $product->name }} · {{ $product->unit }}</option>@endforeach
                    </select></label>
                    <label class="grid gap-1">Fonte<input class="ui-input" name="source" maxlength="160" value="{{ old('source') }}" required></label>
                    <label class="grid gap-1">Data<input class="ui-input" name="quoted_on" type="date" value="{{ old('quoted_on', today()->toDateString()) }}" required></label>
                    <label class="grid gap-1">Preço (R$)<input class="ui-input" name="price" value="{{ old('price') }}" inputmode="decimal" required></label>
                    <button class="ui-btn ui-btn--primary justify-self-start">Registrar cotação</button>
                </form>
            </section>
        @endif
    @endcan
    <section class="price-panel grid gap-3">
        <h2 class="font-bold">Cotações por produto</h2>
        @forelse($quotes as $id => $group)
            <article class="price-panel">
                <div class="flex items-center gap-2"><x-campo-product-icon :product="$quotedProducts->get($id)" /><strong>{{ $group->first()->product_name }} · {{ $group->first()->unit }}</strong></div>
                <ul class="mt-2 grid gap-1">
                    @foreach($group as $quote)
                        <li class="flex flex-wrap justify-between gap-2 text-sm">
                            <span>{{ $quote->source }} · {{ \Illuminate\Support\Carbon::parse($quote->quoted_on)->format('d/m/Y') }}</span><span>R$ {{ number_format($quote->price, 4, ',', '.') }}</span>
                        </li>
                    @endforeach
                </ul>
                <p class="mt-2 text-sm">{{ $group->count() }} cotações · Menor {{ number_format($statistics[$id]['minimum'], 4, ',', '.') }} · Maior {{ number_format($statistics[$id]['maximum'], 4, ',', '.') }} · Média {{ number_format($statistics[$id]['mean'], 4, ',', '.') }} · Mediana {{ number_format($statistics[$id]['median'], 4, ',', '.') }}</p>
                @if(isset($approved[$id]))<p class="mt-2 font-bold">Adotado na aprovação: R$ {{ number_format($approved[$id], 4, ',', '.') }}</p>@endif
            </article>
        @empty
            <p>Nenhuma cotação registrada.</p>
        @endforelse
        @if($research->methodology)<p class="text-sm">{{ $research->methodology }}</p>@endif
    </section>
    @can('create', \App\Models\PriceTable::class)
        @if(!$research->approved_at && $quotes->isNotEmpty())
            <form data-quick-once data-campo-confirm="Aprovar os valores adotados e criar uma tabela inativa? Confira os preços e a justificativa antes de confirmar." class="price-panel grid gap-3" method="post" action="{{ route('price-studies.approve', [$tenant, $research->id]) }}">
                @csrf
                <h2 class="font-bold">Aprovar e criar tabela inativa</h2>
                @foreach($quotes as $id => $group)
                    <label class="price-paper-row"><span><x-campo-product-icon :name="$group->first()->product_name" :size="26" /> {{ $group->first()->product_name }}<small class="block text-sm">Média R$ {{ number_format($statistics[$id]['mean'], 4, ',', '.') }} · Mediana R$ {{ number_format($statistics[$id]['median'], 4, ',', '.') }}</small>Preço adotado (R$)</span><input class="ui-input w-full" aria-label="Preço adotado de {{ $group->first()->product_name }} em reais" name="adopted[{{ $id }}]" value="{{ old('adopted.'.$id) }}" inputmode="decimal" required></label>
                @endforeach
                <label class="grid gap-1">Metodologia e justificativa<textarea class="ui-input" name="methodology" maxlength="3000" required>{{ old('methodology') }}</textarea></label>
                <button class="ui-btn ui-btn--primary justify-self-start">Aprovar pesquisa</button>
            </form>
        @endif
    @endcan
</div>
@endsection
