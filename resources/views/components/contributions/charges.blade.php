@props(['charges'])
<x-quick-filter target="quick-charges" label="Filtrar por descrição, vencimento ou situação nesta página" />
<div id="quick-charges" class="grid gap-3">
    @forelse($charges as $charge)
        <article class="rounded-xl border border-[var(--ui-color-border)] p-4">
            <div class="flex flex-wrap justify-between gap-2"><h2 class="font-bold">{{ $charge->description }}</h2><span class="text-sm">{{ $charge->status_label }}</span></div>
            <p class="my-2 text-sm">Vencimento {{ $charge->due_on->format('d/m/Y') }}</p>
            <dl class="grid grid-cols-3 gap-2 text-sm">
                @foreach(['Valor' => $charge->amount_cents, 'Pago' => $charge->paidCents(), 'Em aberto' => $charge->balanceCents()] as $label => $cents)
                    <div><dt>{{ $label }}</dt><dd class="font-bold">R$ {{ number_format($cents / 100, 2, ',', '.') }}</dd></div>
                @endforeach
            </dl>
            @if($charge->waived_at)<p class="mt-2 text-sm">Dispensa {{ $charge->waiver_reason }}</p>@endif
            @foreach($charge->payments as $payment)
                <p class="mt-2 text-sm">{{ $payment->receipt->formatted_number }} · {{ $payment->receipt->received_on->format('d/m/Y') }} · R$ {{ number_format((float) $payment->receipt->total_amount, 2, ',', '.') }} · {{ $payment->receipt->isIssued() ? 'Confirmado' : 'Estornado' }}</p>
            @endforeach
        </article>
    @empty
        <p class="rounded-xl border border-[var(--ui-color-border)] p-4">Nenhuma contribuição registrada.</p>
    @endforelse
</div>
{{ $charges->links() }}
