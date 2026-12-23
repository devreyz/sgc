@props(['values' => []])
<label class="acc-field">
    <span>CFOP da saída</span>
    <input class="acc-input" name="cfop" value="{{ $values['cfop'] ?? '' }}" inputmode="numeric" maxlength="4" pattern="[56][0-9]{3}" required>
</label>
<label class="acc-field">
    <span>Regime do emitente</span>
    <select class="acc-select" name="crt" required>
        <option value="">Selecione o CRT</option>
        @foreach([1=>'Simples Nacional',2=>'Simples · excesso de sublimite',3=>'Regime normal',4=>'MEI'] as $code=>$label)
            <option value="{{ $code }}" @selected(($values['crt'] ?? '') == $code)>{{ $code }} · {{ $label }}</option>
        @endforeach
    </select>
</label>
@foreach(['origin_uf'=>'UF de origem','destination_uf'=>'UF de destino'] as $key=>$label)
    <label class="acc-field">
        <span>{{ $label }}</span>
        <select class="acc-select" name="{{ $key }}" required>
            <option value="">Selecione</option>
            @foreach(explode(',', \App\Services\Accounting\ProductFiscalGuide::STATES) as $state)
                <option @selected(($values[$key] ?? '') === $state)>{{ $state }}</option>
            @endforeach
        </select>
    </label>
@endforeach
