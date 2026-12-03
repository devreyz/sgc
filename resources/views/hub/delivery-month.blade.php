<section class="home-delivery-month" data-delivery-month="{{ $month['month'] }}" data-previous="{{ $month['previous'] }}" data-next="{{ $month['next'] }}" aria-label="{{ $month['label'] }}">
    <div class="home-delivery-month-label">
        <strong>{{ $month['label'] }}</strong>
        <span>{{ $month['total'] }} {{ $month['total'] === 1 ? 'entrega' : 'entregas' }}</span>
    </div>
    <ol class="home-delivery-days" aria-label="Entregas por dia">
        @foreach($month['days'] as $day)
            <li @class(['home-delivery-today' => $day['today']]) data-delivery-count="{{ $day['count'] }}" @if($day['today']) data-delivery-today @endif>
                @php($detail = substr($day['date'], 8, 2).'/'.substr($day['date'], 5, 2).'/'.substr($day['date'], 0, 4).' · '.$day['count'].' '.($day['count'] === 1 ? 'entrega' : 'entregas'))
                <button class="home-chart-bar" type="button" data-chart-bar="{{ $detail }}" aria-label="{{ $detail }}" aria-pressed="false">
                <span class="home-activity-count">{{ $day['count'] }}</span>
                <span class="home-activity-track" aria-hidden="true"><span style="--bar-level: {{ 100 * $day['count'] / $month['max'] }}%"></span></span>
                <time datetime="{{ $day['date'] }}" @if($day['today']) aria-current="date" @endif>{{ str_pad((string) $day['day'], 2, '0', STR_PAD_LEFT) }}</time>
                </button>
            </li>
        @endforeach
    </ol>
</section>
