<div class="home-finance-groups" data-hub-finances>
    @if($groups)
        <p class="home-muted">Valores acumulados nesta organização</p>
    @endif
    @forelse($groups as $label => $metrics)
        <section class="home-finance-group" aria-label="{{ $label }}">
            <h3>{{ $label }}</h3>
            <dl>
                @foreach($metrics as $metric => $value)
                    <div @class(['home-finance-highlight' => $metric === 'A receber'])>
                        <dt>{{ $metric }}</dt><dd>R$ {{ number_format((float) $value, 2, ',', '.') }}</dd>
                    </div>
                @endforeach
            </dl>
        </section>
    @empty
        <p class="home-muted">Nenhum cadastro financeiro vinculado à sua conta nesta organização.</p>
    @endforelse
</div>
