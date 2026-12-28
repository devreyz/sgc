@php
    $activeSeries = collect($series)->search(fn ($data) => $data['hasActivity']);
    $activeSeries = $activeSeries === false ? array_key_first($series) : $activeSeries;
@endphp
<section class="home-finance-history" data-finance-month-result aria-label="Recebimentos por dia">
    <header class="home-block-head">
        <div><h3>Recebimentos por dia</h3><p class="home-muted">{{ $label }}</p></div>
        <div class="home-delivery-controls">
            <button type="button" data-chart-period="{{ $previous }}" data-period-direction="-1" @disabled(!$previous) aria-label="Mês anterior"><i class="ph ph-caret-left" aria-hidden="true"></i></button>
            <button type="button" data-chart-period="{{ $next }}" data-period-direction="1" @disabled(!$next) aria-label="Próximo mês"><i class="ph ph-caret-right" aria-hidden="true"></i></button>
        </div>
    </header>
    @foreach($series as $name => $data)
        <div class="home-finance-series" data-chart-series data-finance-series="{{ $name }}" @if($name !== $activeSeries) hidden @endif>
            <div class="home-finance-series-head">
                @if(count($series) > 1)
                    <select class="home-finance-filter" data-finance-select aria-label="Origem dos recebimentos">
                        @foreach($series as $option => $totals)
                            <option value="{{ $option }}" @selected($name === $option)>{{ $option }}</option>
                        @endforeach
                    </select>
                @else
                    <h4>{{ $name }}</h4>
                @endif
                <strong aria-label="Total líquido do mês, R$ {{ number_format($data['total'], 2, ',', '.') }}">R$ {{ number_format($data['total'], 2, ',', '.') }}</strong>
            </div>
            <ol class="home-finance-days home-period-scroll" data-period-scroll tabindex="0" aria-label="{{ $name }} - {{ $label }}">
                @foreach($data['days'] as $day)
                    @php $amount = 'R$ '.number_format($day['amount'], 2, ',', '.'); @endphp
                    <li @class(['is-reversal' => $day['amount'] < 0])>
                        <button class="home-chart-bar" type="button" data-chart-bar="{{ $day['date']->format('d/m/Y') }} · {{ $amount }}" @if($day['amount'] != 0) data-finance-movement @endif aria-label="{{ $day['date']->format('d/m/Y') }} · {{ $amount }}" aria-pressed="false">
                        <span class="home-finance-day-value">@if($day['amount'] != 0){{ $amount }}@endif</span>
                        <span class="home-activity-track" aria-hidden="true"><span style="--bar-level:{{ 100 * abs($day['amount']) / $data['max'] }}%"></span></span>
                        <time datetime="{{ $day['date']->toDateString() }}">{{ $day['date']->format('d') }}</time>
                        </button>
                    </li>
                @endforeach
            </ol>
            <p class="home-muted home-chart-caption" data-chart-caption aria-live="polite">{{ $data['hasActivity'] ? 'Toque em uma barra para ver o valor do dia.' : 'Nenhum valor líquido neste mês.' }}</p>
        </div>
    @endforeach
</section>
