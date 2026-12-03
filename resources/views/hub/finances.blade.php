<div class="home-finance-groups" data-hub-finances>
    @if($groups)
        <p class="home-muted">Valores acumulados nesta organização</p>
    @endif
    @forelse($groups as $label => $metrics)
        @php($max = max(1, max(array_map(fn ($value) => abs((float) $value), $metrics))))
        <section class="home-finance-group" data-chart-series aria-label="{{ $label }}">
            <h3>{{ $label }}</h3>
            <dl>
                @foreach($metrics as $metric => $value)
                    <div @class(['home-finance-highlight' => $metric === 'A receber'])>
                        @php($formatted = 'R$ '.number_format((float) $value, 2, ',', '.'))
                        <dt>{{ $metric }}</dt><dd>
                            <button class="home-finance-value" type="button" data-chart-bar="{{ $metric }} em {{ $label }} · {{ $formatted }}" aria-label="{{ $metric }} · {{ $formatted }}" aria-pressed="false">
                                {{ $formatted }}
                            </button>
                        </dd>
                        <span class="home-finance-track" aria-hidden="true"><span style="width:{{ 100 * abs((float) $value) / $max }}%"></span></span>
                    </div>
                @endforeach
            </dl>
            <p class="home-muted home-chart-caption" data-chart-caption aria-live="polite"></p>
        </section>
    @empty
        <p class="home-muted">Nenhum cadastro financeiro vinculado à sua conta nesta organização.</p>
    @endforelse
    @if($groups)
        <button class="home-link home-finance-month-button" type="button" data-finance-month="{{ now('America/Sao_Paulo')->format('Y-m') }}">Ver recebimentos por dia</button>
        @include('hub.month-skeleton')
        <div data-finance-history></div>
        <p class="home-muted" role="status" data-finance-history-status></p>
    @endif
</div>
