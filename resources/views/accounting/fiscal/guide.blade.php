<section class="acc-panel">
    <h2>Conferência de produtos para NF-e</h2>
    <p>Referências em {{ \Carbon\Carbon::parse($guide['date'])->format('d/m/Y') }}. Confira com a contabilidade o enquadramento, os benefícios e a tributação de cada item. O Sinorb não calcula impostos nem transmite a nota.</p>
    @if($errors->any())<p class="acc-alert" role="alert">{{ $errors->first() }}</p>@endif
    <form method="get" class="acc-filters grid gap-3 sm:grid-cols-2">
        <label>Data prevista<input type="date" class="ui-input w-full" name="date" value="{{ $guide['date'] }}" required></label>
        <x-fiscal-context :values="$guide['context']" />
        <button class="acc-button acc-button-primary">Consultar regras de saída</button>
    </form>
    <p>Para copiar um código, toque nele. O contexto consultado vale para a lista inteira. Se houver CFOPs distintos, consulte cada operação separadamente.</p>
    @foreach($guide['items'] as $item)
        <article class="grid gap-2 border-t py-3">
            <strong><x-campo-product-icon :name="$item['xProd']" :size="32" /> {{ $item['xProd'] }} · {{ $item['uCom'] }}</strong>
            <div class="acc-inline-actions">
                @foreach(['cProd'=>'Código local','catalog_code'=>'Catálogo','NCM'=>'NCM','CEST'=>'CEST','CST_IBS_CBS'=>'CST IBS/CBS','cClassTrib'=>'cClassTrib'] as $key=>$label)
                    @if(filled($item[$key]))
                        <button type="button" class="acc-button" data-copy="{{ $item[$key] }}" aria-label="Copiar {{ $label }} {{ $item[$key] }}">{{ $label }} · {{ $item[$key] }}</button>
                    @endif
                @endforeach
            </div>
            @foreach($item['review'] as $issue)<small>{{ $issue }}</small>@endforeach
            @foreach($item['sources'] as $type=>$source)<small>{{ $type }} · {{ $source }}</small>@endforeach
        </article>
    @endforeach
    <a class="acc-button" download href="{{ request()->url().'?'.http_build_query($guide['context'] + ['date'=>$guide['date'], 'download'=>'json']) }}">Baixar conferência em JSON</a>
    <small>Dados auxiliares, inclusive pendências. Sem validade fiscal.</small>
</section>
