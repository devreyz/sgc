@extends('layouts.campo')
@section('title', 'Prévia de importação')
@include('product-prices.appearance')
@section('content')
@php
    $bentoNavigation = \App\Support\PortalNavigation::make('product-prices', 'tables', $tenant->slug);
@endphp
<div class="price-portal">
    <a class="ui-btn ui-btn--ghost justify-self-start" href="{{ route('product-prices.show', [$tenant, $record]) }}">Voltar à tabela</a>
    <header class="price-hero"><h1>Prévia da importação</h1><p>{{ $record->name }}</p></header>
    @include('product-prices.feedback')
    <section class="price-panel grid gap-2">
        @foreach($errors as $error)<p role="alert">{{ $error }}</p>@endforeach
        @foreach($rows as $row)<div class="price-tile flex flex-wrap gap-2"><strong><x-campo-product-icon :name="$row['name']" :size="28" /> {{ $row['name'] }} · {{ $row['unit'] }}</strong><span>{{ $row['before'] ?? 'Novo' }} → R$ {{ $row['after'] }}</span></div>@endforeach
        @if($rows && !$errors)<form method="post" action="{{ route('product-prices.import.apply', [$tenant, $record]) }}">@csrf<input type="hidden" name="token" value="{{ $token }}"><button class="ui-btn ui-btn--primary">Confirmar {{ count($rows) }} itens</button></form>@else<p>Nenhum dado foi alterado. Corrija as linhas indicadas e tente novamente.</p>@endif
    </section>
</div>
@endsection
