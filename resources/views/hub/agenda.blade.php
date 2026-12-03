<div data-agenda-result data-chart-series>
    <header class="home-block-head">
        <div>
            <h2 id="home-activity-title">{{ $activity['title'] }}</h2>
            <p class="home-muted">{{ $activity['period'] }}</p>
        </div>
        <div class="home-delivery-controls">
            <button type="button" data-chart-period="{{ $activity['previous'] }}" @disabled(!$activity['previous']) aria-label="Semana anterior"><i class="ph ph-caret-left" aria-hidden="true"></i></button>
            <button type="button" data-chart-period="{{ $activity['next'] }}" @disabled(!$activity['next']) aria-label="Próxima semana"><i class="ph ph-caret-right" aria-hidden="true"></i></button>
        </div>
    </header>
    <p class="home-activity-total"><strong>{{ $activity['total'] }}</strong> {{ $activity['unit'] }}</p>
    <ol class="home-activity-chart" aria-label="Ordens agendadas por dia">
        @foreach($activity['days'] as $day)
            @php($detail = $day['label'].' · '.$day['count'].' '.($day['count'] === 1 ? 'ordem agendada' : 'ordens agendadas'))
            <li @class(['home-delivery-today' => $day['today']])>
                <button type="button" class="home-chart-bar" data-chart-bar="{{ $detail }}" aria-label="{{ $detail }}" aria-pressed="false">
                    <span class="home-activity-count">{{ $day['count'] }}</span>
                    <span class="home-activity-track" aria-hidden="true"><span style="--bar-level: {{ 100 * $day['count'] / $activity['max'] }}%"></span></span>
                    <time datetime="{{ $day['date'] }}" @if($day['today']) aria-current="date" @endif>{{ $day['label'] }}</time>
                </button>
            </li>
        @endforeach
    </ol>
    <p class="home-muted home-chart-caption" data-chart-caption aria-live="polite"></p>
</div>
