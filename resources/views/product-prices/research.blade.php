@extends('layouts.campo')
@section('title', 'Personalizar pesquisa de preço')
@section('page-title', 'Personalizar pesquisa de preço')
@include('product-prices.appearance')
@section('content')
@php
    $bentoNavigation = \App\Support\PortalNavigation::make('product-prices', 'tables', $tenant->slug);
@endphp
<div class="price-portal">
    <a class="ui-btn ui-btn--ghost justify-self-start" href="{{ route('product-prices.show', [$tenant, $record]) }}"><i class="ph ph-arrow-left" aria-hidden="true"></i> Voltar à tabela</a>
    <header class="price-hero">
        <div><p>{{ $record->name }}</p><h1>Personalizar PDF</h1><p>As alterações desta tela valem apenas para o PDF. Somente itens ativos na tabela são incluídos.</p></div>
    </header>
    @include('product-prices.feedback')
    <form class="grid min-w-0 gap-4" method="post" target="_blank" action="{{ route('product-prices.research.download', [$tenant, $record]) }}" data-sgc-pdf-form="Lista de preços — {{ $record->name }}" data-sgc-no-navigation-loading>
        @csrf
        <section class="price-panel grid gap-3">
            <h2 class="text-lg font-bold">Cabeçalho do documento</h2>
            <label class="grid gap-1 text-sm">Título<input class="ui-input" name="title" maxlength="255" value="{{ old('title', $record->name) }}" required></label>
            <label class="grid gap-1 text-sm">Subtítulo<input class="ui-input" name="subtitle" maxlength="180" value="{{ old('subtitle') }}" placeholder="Ex. Consulta de mercado para o PNAE"></label>
            <label class="grid gap-1 text-sm">Texto de apresentação<textarea class="ui-input" name="introduction" maxlength="1500" rows="3">{{ old('introduction') }}</textarea></label>
            <div class="grid gap-2 sm:grid-cols-3">
                <label class="grid gap-1 text-sm">Coluna de produtos<input class="ui-input w-full" name="product_label" maxlength="45" value="{{ old('product_label', 'Produto') }}" required></label>
                <label class="grid gap-1 text-sm">Coluna de unidades<input class="ui-input w-full" name="unit_label" maxlength="45" value="{{ old('unit_label', 'Unidade') }}" required></label>
                <label class="grid gap-1 text-sm">Coluna de preços<input class="ui-input w-full" name="price_label" maxlength="45" value="{{ old('price_label', 'Preço unitário') }}" required></label>
            </div>
        </section>
        <section class="price-panel">
            <h2 class="text-lg font-bold">Preços no PDF</h2>
            @forelse($items as $item)
                <label class="price-paper-row text-sm">
                    <span class="min-w-0 break-words flex items-center gap-2"><x-campo-product-icon :product="$item->product" :size="28" /><span><strong>{{ $item->product->name }}</strong><br><small style="color:var(--pp-muted)">{{ $item->product->unit }} · R$</small></span></span>
                    <input class="ui-input w-full" name="prices[{{ $item->id }}]" inputmode="decimal" value="{{ old('prices.'.$item->id, number_format((float) $item->sale_price, 4, ',', '')) }}" required>
                </label>
            @empty
                <p class="mt-2 text-sm">A tabela ainda não tem produtos.</p>
            @endforelse
        </section>
        <button class="ui-btn ui-btn--primary justify-self-start"><i class="ph ph-download-simple" aria-hidden="true"></i> Baixar PDF personalizado</button>
    </form>
</div>
@endsection

