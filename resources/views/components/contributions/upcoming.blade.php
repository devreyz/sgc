@props(['charges', 'url'])
@if($charges->isNotEmpty())
<section class="rounded-xl border border-green-900/20 bg-white p-4 text-green-950">
    <div class="flex flex-wrap justify-between gap-2"><h2 class="font-bold">Contribuições a pagar</h2><a class="underline" href="{{ $url }}">Ver mensalidades</a></div>
    @foreach($charges as $charge)
        <article class="mt-3 border-t border-green-900/10 pt-3"><strong>{{ $charge->description }}</strong><p>Vencimento: <time datetime="{{ $charge->due_on->toDateString() }}">{{ $charge->due_on->format('d/m/Y') }}</time> · {{ $charge->status_label }}</p><p>Em aberto: R$ {{ number_format($charge->balanceCents()/100, 2, ',', '.') }}</p></article>
    @endforeach
</section>
@endif
