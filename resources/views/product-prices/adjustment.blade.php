@extends('layouts.campo')
@section('title', 'Prévia do reajuste')
@include('product-prices.appearance')
@section('content')
@php
    $bentoNavigation = \App\Support\PortalNavigation::make('product-prices', 'tables', $tenant->slug);
@endphp
<div class="price-portal">
    <a class="ui-btn ui-btn--ghost justify-self-start" href="{{ route('product-prices.show', [$tenant, $record]) }}">Voltar à tabela</a>
    <header class="price-hero"><h1>Reajuste de {{ $percentage }}%</h1><p>{{ $record->name }}</p></header>
    @include('product-prices.feedback')
    <section class="price-panel grid gap-2">
        @foreach($rows as $row)
            <div class="price-tile flex flex-wrap gap-2"><strong><x-campo-product-icon :name="$row['name']" :size="28" /> {{ $row['name'] }}</strong><span>R$ {{ $row['before'] }} → R$ {{ $row['after'] }}</span></div>
        @endforeach
        <form method="post" action="{{ route('product-prices.adjustment', [$tenant, $record]) }}">@csrf<input type="hidden" name="percentage" value="{{ $percentage }}"><input type="hidden" name="fingerprint" value="{{ $fingerprint }}"><button class="ui-btn ui-btn--primary">Aplicar reajuste</button></form>
    </section>
</div>
@endsection
