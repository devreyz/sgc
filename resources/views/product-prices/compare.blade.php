@extends('layouts.campo')
@section('title', 'Comparar tabelas')
@include('product-prices.appearance')
@section('content')
<div class="price-portal">
    <a class="ui-btn ui-btn--ghost justify-self-start" href="{{ route('product-prices.show', [$tenant, $record]) }}">Voltar à tabela</a>
    <header class="price-hero"><h1>Comparar tabelas</h1><p>{{ $record->name }}</p></header>
    <form method="get" class="price-panel flex flex-wrap gap-2"><select name="other" class="ui-input" aria-label="Tabela de comparação" required><option value="">Selecione a tabela</option>@foreach($alternatives as $option)<option value="{{ $option->id }}" @selected($other?->id === $option->id)>{{ $option->name }}</option>@endforeach</select><button class="ui-btn ui-btn--primary">Comparar</button></form>
    @if($other)
        <section class="price-panel overflow-x-auto"><table class="w-full text-sm"><thead><tr><th class="text-left p-2">Produto</th><th class="p-2">{{ $record->name }}</th><th class="p-2">{{ $other->name }}</th><th class="p-2">Diferença</th></tr></thead><tbody>@foreach($rows as $row)<tr class="border-t"><td class="p-2"><x-campo-product-icon :name="$row['name']" :size="28" /> {{ $row['name'] }} · {{ $row['unit'] }}</td><td class="p-2 text-right">{{ $row['a'] ?? '—' }}</td><td class="p-2 text-right">{{ $row['b'] ?? '—' }}</td><td class="p-2 text-right">{{ $row['difference'] ?? '—' }}</td></tr>@endforeach</tbody></table></section>
    @endif
</div>
@endsection
