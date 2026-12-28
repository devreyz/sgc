<section class="home-delivery-month" data-delivery-month="{{ $month['month'] }}" data-previous="{{ $month['previous'] }}" data-next="{{ $month['next'] }}" aria-label="{{ $month['label'] }}">
    <div class="home-delivery-month-label">
        <strong>{{ $month['label'] }}</strong>
        <span>{{ $month['total'] }} {{ $month['total'] === 1 ? 'entrega' : 'entregas' }} · {{ $month['active_days'] ?? 0 }} {{ ($month['active_days'] ?? 0) === 1 ? 'dia ativo' : 'dias ativos' }}</span>
    </div>
    <div class="home-cal-weekdays" aria-hidden="true">
        <span>Dom</span><span>Seg</span><span>Ter</span><span>Qua</span><span>Qui</span><span>Sex</span><span>Sáb</span>
    </div>
    <div class="home-cal-grid" role="grid" aria-label="Calendário de entregas de {{ $month['label'] }}">
        @php
            $cells = $month['calendar_cells'] ?? null;
            if (! $cells) {
                $start = \Carbon\CarbonImmutable::createFromFormat('!Y-m', $month['month'], 'America/Sao_Paulo')->startOfMonth();
                $gridStart = $start->subDays($start->dayOfWeek);
                $byDate = collect($month['days'] ?? [])->keyBy('date');
                $cells = collect(range(0, 41))->map(function (int $offset) use ($gridStart, $start, $byDate): array {
                    $day = $gridStart->addDays($offset);
                    $date = $day->toDateString();
                    $inMonth = $day->month === $start->month && $day->year === $start->year;
                    $row = $inMonth ? $byDate->get($date) : null;
                    return [
                        'date' => $date,
                        'day' => $day->day,
                        'in_month' => $inMonth,
                        'count' => (int) ($row['count'] ?? 0),
                        'quantity' => (float) ($row['quantity'] ?? 0),
                        'today' => (bool) ($row['today'] ?? false),
                    ];
                })->all();
            }
        @endphp
        @foreach($cells as $cell)
            @php
                $level = $cell['count'] > 0 ? round(100 * $cell['count'] / max(1, $month['max'])) : 0;
                $heat = !$cell['in_month'] ? 0 : ($cell['count'] === 0 ? 0 : ($level >= 75 ? 3 : ($level >= 40 ? 2 : 1)));
                $detail = substr($cell['date'], 8, 2).'/'.substr($cell['date'], 5, 2).'/'.substr($cell['date'], 0, 4)
                    .' · '.$cell['count'].' '.($cell['count'] === 1 ? 'entrega' : 'entregas')
                    .($cell['quantity'] > 0 ? ' ('.number_format($cell['quantity'], 2, ',', '.').')' : '');
            @endphp
            <button
                type="button"
                @class([
                    'home-cal-cell',
                    'is-outside' => !$cell['in_month'],
                    'is-today' => $cell['today'],
                    'has-delivery' => $cell['count'] > 0,
                    'heat-1' => $heat === 1,
                    'heat-2' => $heat === 2,
                    'heat-3' => $heat === 3,
                ])
                style="--bar-level: {{ $level }}%"
                data-delivery-date="{{ $cell['date'] }}"
                data-in-month="{{ $cell['in_month'] ? '1' : '0' }}"
                data-delivery-count="{{ $cell['count'] }}"
                data-chart-bar="{{ $detail }}"
                aria-label="{{ $detail }}{{ $cell['in_month'] && $cell['count'] > 0 ? ' — toque para abrir os detalhes' : '' }}"
                aria-pressed="false"
                @if($cell['today']) data-delivery-today aria-current="date" @endif
                @if(!$cell['in_month']) tabindex="-1" @endif
            >
                <time datetime="{{ $cell['date'] }}">{{ $cell['day'] }}</time>
                @if($cell['count'] > 0)
                    <span class="home-cal-badge">{{ $cell['count'] }}</span>
                @endif
            </button>
        @endforeach
    </div>
</section>
