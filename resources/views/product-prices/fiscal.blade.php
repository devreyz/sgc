@extends('layouts.campo')
@section('title', 'Referências fiscais')
@section('page-title', 'Catálogo fiscal')
@include('product-prices.appearance')
@section('content')
@php
    $bentoNavigation = \App\Support\PortalNavigation::make('product-prices', 'catalog', $tenant->slug);
@endphp
<div class="price-portal">
    <a class="ui-btn ui-btn--ghost justify-self-start" href="{{ route('product-prices.catalog', [$tenant,'q'=>$product->name]) }}">Voltar ao catálogo</a>
    <header class="price-hero">
        <div class="flex items-center gap-3"><x-campo-product-icon :icon="$product->icon_key" :name="$product->name" :size="56" />
            <div><small>Referências globais · {{ $product->code }}</small><h1>{{ $product->name }}</h1></div>
        </div>
    </header>
    @include('product-prices.feedback')
    <section class="price-panel grid gap-3">
        <h2 class="font-bold">Histórico de classificação</h2>
        @forelse($rules as $rule)
            <article class="grid gap-2 border-t pt-3">
                <strong>{{ $rule->scheme === 'IBS_CBS' ? 'cClassTrib' : $rule->scheme }} · {{ $rule->code }}</strong>
                @if($rule->scheme === 'IBS_CBS')
                    <span>NCM {{ $rule->reference_ncm }} · CST {{ $rule->ibs_cbs_cst }} · CFOP {{ $rule->cfop }} · CRT {{ $rule->crt }} · {{ $rule->origin_uf }} → {{ $rule->destination_uf }}</span>
                @endif
                <small>{{ $rule->valid_from }} até {{ $rule->valid_until ?? 'prazo aberto' }} · {{ $rule->source_reference }}</small>
                @if($rule->status === 'verified')
                    <button class="ui-btn ui-btn--ghost justify-self-start" data-price-dialog="end-{{ $rule->id }}">Encerrar vigência</button>
                    <dialog class="price-dialog" id="end-{{ $rule->id }}">
                        <form class="grid gap-3" method="post" action="{{ route('product-prices.fiscal.close', [$tenant,$product->id,$rule->id]) }}">
                            @csrf
                            <strong>Encerrar {{ $rule->code }} em todas as organizações</strong>
                            <label>Último dia válido<input class="ui-input w-full" type="date" name="end" required></label>
                            <small>Uma data anterior ao início retira a referência de todas as consultas.</small>
                            <button class="ui-btn ui-btn--primary">Confirmar encerramento</button>
                            <button class="ui-btn ui-btn--ghost" type="button" data-price-close>Cancelar</button>
                        </form>
                    </dialog>
                @else
                    <small>Fora de uso</small>
                @endif
            </article>
        @empty
            <p>Nenhuma referência registrada para este produto.</p>
        @endforelse
    </section>
    <form class="fiscal-entry price-panel grid gap-3 sm:grid-cols-2" method="post" action="{{ route('product-prices.fiscal.store', [$tenant,$product->id]) }}">
        @csrf
        <h2 class="font-bold sm:col-span-2">Nova referência global</h2>
        <label>Classificação<select class="ui-input w-full" name="scheme" id="fiscal-scheme">
            @foreach(['NCM'=>'NCM · 8 dígitos','CEST'=>'CEST · 7 dígitos','IBS_CBS'=>'cClassTrib · 6 dígitos'] as $key=>$label)
                <option value="{{ $key }}" @selected(old('scheme') === $key)>{{ $label }}</option>
            @endforeach
        </select></label>
        <label>Código sem pontuação<input class="ui-input w-full" name="code" value="{{ old('code') }}" inputmode="numeric" maxlength="8" required></label>
        <fieldset id="fiscal-context" class="sm:col-span-2" hidden disabled>
            <div class="grid gap-3 sm:grid-cols-2">
                <label>NCM da regra<input class="ui-input w-full" name="reference_ncm" value="{{ old('reference_ncm') }}" inputmode="numeric" maxlength="8" required></label>
                <label>CST IBS/CBS<input class="ui-input w-full" name="ibs_cbs_cst" value="{{ old('ibs_cbs_cst') }}" inputmode="numeric" maxlength="3" required></label>
                <x-fiscal-context :values="session()->getOldInput()" />
            </div>
            <small>A sugestão exige NCM global vigente e o mesmo contexto de saída nacional.</small>
        </fieldset>
        <label>Início da vigência<input class="ui-input w-full" type="date" name="valid_from" value="{{ old('valid_from') }}" required></label>
        <label>Fim da vigência (opcional)<input class="ui-input w-full" type="date" name="valid_until" value="{{ old('valid_until') }}"></label>
        <label class="sm:col-span-2">Fonte e versão<input class="ui-input w-full" name="source_reference" maxlength="255" placeholder="Documento oficial, versão e item" value="{{ old('source_reference') }}" required></label>
        <label class="sm:col-span-2"><input type="checkbox" name="confirmed" value="1" required> Conferi a classificação e sua vigência. Esta referência será usada por todas as organizações.</label>
        <button class="ui-btn ui-btn--primary">Registrar referência</button>
    </form>
</div>
<script>
(() => {
    const scheme = document.querySelector('#fiscal-scheme');
    const fields = document.querySelector('#fiscal-context');
    const update = () => { fields.hidden = fields.disabled = scheme.value !== 'IBS_CBS'; };
    scheme.addEventListener('change', update);
    update();
})();
</script>
@endsection
