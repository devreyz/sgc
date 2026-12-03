<div class="home-finance-groups" data-hub-finances>
    <div data-finance-history>
        @include('hub.finance-month', $month)
    </div>
    @forelse($groups as $label => $metrics)
        @if($loop->first)<details class="home-finance-totals"><summary>Saldos acumulados</summary>@endif
        <section class="home-finance-group" aria-label="{{ $label }}">
            <h4>{{ $label }}</h4>
            <dl>
                @foreach($metrics as $metric => $value)
                    <div @class(['home-finance-highlight' => $metric === 'A receber'])>
                        <dt>{{ $metric }}</dt><dd>R$ {{ number_format((float) $value, 2, ',', '.') }}</dd>
                    </div>
                @endforeach
            </dl>
        </section>
        @if($loop->last)</details>@endif
    @empty
        <p class="home-muted">Nenhum cadastro financeiro vinculado à sua conta nesta organização.</p>
    @endforelse
</div>
