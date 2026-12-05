@props(['charges', 'monthlyStatus' => null, 'url'])

@if($monthlyStatus !== null || $charges->isNotEmpty())
    <section class="member-panel" aria-labelledby="member-contributions-title">
        <header class="member-panel-heading">
            <h2 id="member-contributions-title"><i class="ph-duotone ph-calendar-check" aria-hidden="true"></i> Mensalidades e contribuições</h2>
            <a class="member-text-link" href="{{ $url }}">Ver histórico <i class="ph ph-arrow-right" aria-hidden="true"></i></a>
        </header>

        @if($monthlyStatus !== null)
            <dl class="member-metrics member-metrics--wide">
                <div class="member-metric"><dt>Mensalidades pendentes</dt><dd>{{ $monthlyStatus['pending'] }}</dd></div>
                <div class="member-metric"><dt>Mensalidades vencidas</dt><dd>{{ $monthlyStatus['overdue'] }}</dd></div>
            </dl>
        @endif

        @if($charges->isNotEmpty())
            <h3 class="mt-3 mb-2 text-sm font-semibold">Cobranças em aberto</h3>
            @foreach($charges as $charge)
                <article class="member-record">
                    <div class="member-record-head">
                        <div class="member-record-copy">
                            <strong>{{ $charge->description }}</strong>
                            <span>Vencimento <time datetime="{{ $charge->due_on->toDateString() }}">{{ $charge->due_on->format('d/m/Y') }}</time></span>
                        </div>
                        <span class="member-chip pending">{{ $charge->status_label }}</span>
                        <span class="member-record-value">R$ {{ number_format($charge->balanceCents() / 100, 2, ',', '.') }}</span>
                    </div>
                </article>
            @endforeach
        @else
            <p class="text-sm">Nenhuma cobrança em aberto.</p>
        @endif
    </section>
@endif
