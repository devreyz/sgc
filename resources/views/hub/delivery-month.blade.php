<section class="home-delivery-month" data-delivery-month="{{ $month['month'] }}" data-previous="{{ $month['previous'] }}" data-next="{{ $month['next'] }}" aria-label="{{ $month['label'] }}">
    <div class="home-delivery-month-label">
        <strong>{{ $month['label'] }}</strong>
        <span>{{ $month['total'] }} {{ $month['total'] === 1 ? 'entrega' : 'entregas' }}</span>
    </div>
    <ol class="home-delivery-days" aria-label="Entregas por dia">
        @foreach($month['days'] as $day)
            <li @class(['home-delivery-today' => $day['today']]) data-delivery-count="{{ $day['count'] }}" @if($day['today']) data-delivery-today @endif>
                <span class="home-activity-count">{{ $day['count'] }}</span>
                <span class="home-activity-track" aria-hidden="true"><span style="height: {{ 100 * $day['count'] / $month['max'] }}%"></span></span>
                <time datetime="{{ $day['date'] }}" @if($day['today']) aria-current="date" @endif>{{ str_pad((string) $day['day'], 2, '0', STR_PAD_LEFT) }}</time>
            </li>
        @endforeach
    </ol>
</section>
