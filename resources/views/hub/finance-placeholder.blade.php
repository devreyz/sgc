<div class="home-finance-history" data-finance-placeholder aria-hidden="true">
    <header class="home-block-head"><div><h3>Recebimentos por dia</h3><p class="home-muted">{{ ucfirst(now('America/Sao_Paulo')->locale('pt_BR')->translatedFormat('F \d\e Y')) }}</p></div></header>
    <div class="home-finance-series">
        <div class="home-finance-series-head"><span class="home-placeholder-text"></span></div>
        <ol class="home-finance-days home-period-scroll">
            @foreach([34, 67, 42, 85, 52, 71, 45, 64] as $height)
                <li><span class="home-chart-bar">
                    <span class="home-placeholder-text"></span>
                    <span class="home-activity-track"><span style="--bar-level: {{ $height }}%"></span></span>
                    <span>{{ $loop->iteration }}</span>
                </span></li>
            @endforeach
        </ol>
        <p class="home-chart-caption"></p>
    </div>
</div>
