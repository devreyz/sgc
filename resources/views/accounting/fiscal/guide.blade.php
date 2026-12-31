<section class="acc-panel">
    <header class="acc-panel-head">
        <div>
            <h2>Conferência de produtos para NF-e</h2>
            <p>Referências em {{ \Carbon\Carbon::parse($guide['date'])->format('d/m/Y') }}. Confira com a contabilidade o enquadramento, os benefícios e a tributação de cada item. O Sinorb não calcula impostos nem transmite a nota.</p>
        </div>
    </header>
    @if($errors->any())
        <div class="acc-panel-body">
            <p class="acc-alert acc-alert-warning" role="alert">{{ $errors->first() }}</p>
        </div>
    @endif
    <form method="get" class="acc-filters">
        <label class="acc-field">
            <span>Data prevista</span>
            <input type="date" class="acc-input" name="date" value="{{ $guide['date'] }}" required>
        </label>
        <x-fiscal-context :values="$guide['context']" />
        <div class="acc-filter-actions">
            <button class="acc-button acc-button-primary" type="submit">Consultar regras de saída</button>
        </div>
    </form>
    <div class="acc-panel-body acc-fiscal-guide">
        <p class="acc-help">Para copiar um código, toque nele. O contexto consultado vale para a lista inteira. Se houver CFOPs distintos, consulte cada operação separadamente.</p>
        @foreach($guide['items'] as $item)
            <article class="acc-fiscal-item">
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
        <div class="acc-inline-actions">
            <a class="acc-button" download href="{{ request()->url().'?'.http_build_query($guide['context'] + ['date'=>$guide['date'], 'download'=>'json']) }}">
                <i class="ph ph-download-simple" aria-hidden="true"></i> Baixar conferência em JSON
            </a>
        </div>
        <small class="acc-help">Dados auxiliares, inclusive pendências. Sem validade fiscal.</small>
    </div>
</section>
