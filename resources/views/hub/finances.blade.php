<div class="home-finance-groups" data-hub-finances>
    <div data-finance-history>
        @include('hub.finance-month', $month)
    </div>
    @if($groups)
        <x-hub-disclosure panel="home-finance-balances" label="Saldos acumulados" icon="ph-wallet">
            @foreach($groups as $label => $metrics)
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
            @endforeach
        </x-hub-disclosure>
    @else
        <p class="home-muted">Nenhum cadastro financeiro vinculado à sua conta nesta organização.</p>
    @endif
</div>
