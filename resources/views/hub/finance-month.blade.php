<section class="home-finance-history" data-finance-month-result aria-label="Recebimentos por dia">
    <header class="home-block-head">
        <h3>{{ $label }}</h3>
        <div class="home-delivery-controls">
            <button type="button" data-finance-month="{{ $previous }}" @disabled(!$previous) aria-label="Mês anterior">‹</button>
            <button type="button" data-finance-month="{{ $next }}" @disabled(!$next) aria-label="Próximo mês">›</button>
        </div>
    </header>
    <p class="home-muted">Pagamentos registrados por dia. Estornos aparecem em vermelho.</p>
    @foreach($series as $name => $data)
        <div class="home-finance-series" data-chart-series>
            <h4>{{ $name }} <small>R$ {{ number_format($data['total'], 2, ',', '.') }}</small></h4>
            <ol class="home-finance-days" tabindex="0" aria-label="{{ $name }} — {{ $label }}">
                @foreach($data['days'] as $day)
                    @php($amount = 'R$ '.number_format($day['amount'], 2, ',', '.'))
                    <li @class(['is-reversal' => $day['amount'] < 0])>
                        <button class="home-chart-bar" type="button" data-chart-bar="{{ $day['date']->format('d/m/Y') }} · {{ $amount }}" aria-label="{{ $day['date']->format('d/m/Y') }} · {{ $amount }}" aria-pressed="false">
                        <span class="home-finance-day-value">{{ $amount }}</span>
                        <span class="home-activity-track" aria-hidden="true"><span style="height:{{ 100 * abs($day['amount']) / $data['max'] }}%"></span></span>
                        <time datetime="{{ $day['date']->toDateString() }}">{{ $day['date']->format('d') }}</time>
                        </button>
                    </li>
                @endforeach
            </ol>
            <p class="home-muted home-chart-caption" data-chart-caption aria-live="polite"></p>
        </div>
    @endforeach
</section>
