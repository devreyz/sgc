@extends('layouts.campo')
@section('title', 'Catálogo do Sinorb')
@section('page-title', 'Catálogo do Sinorb')
@include('product-prices.appearance')
@section('content')
@php
    $bentoNavigation = \App\Support\PortalNavigation::make('product-prices', 'catalog', $tenant->slug);
@endphp
<div class="price-portal">
    <a class="ui-btn ui-btn--ghost justify-self-start" href="{{ route('product-prices.index', $tenant) }}">Voltar a produtos e preços</a>
    <header class="price-hero">
        <h1>Catálogo do Sinorb</h1>
        <div class="flex flex-wrap gap-2">
            @if($proposals->total())
                <a class="ui-btn ui-btn--soft" href="#requests">Solicitações ({{ $proposals->total() }})</a>
            @endif
            @if($reviewer)
                <a class="ui-btn ui-btn--primary" href="#new-global">Novo produto global</a>
            @else
                @can('create', \App\Models\Product::class)
                    <button class="ui-btn ui-btn--primary" type="button" data-price-dialog="request-product">Solicitar inclusão</button>
                @endcan
            @endif
        </div>
    </header>
    @if($linkProduct)<p>Selecionar referência global para <strong>{{ $linkProduct->name }}</strong></p>@endif
    @include('product-prices.feedback')
    <section class="price-panel grid gap-3">
        <form class="catalog-search" method="get">
            @if($linkProduct)<input type="hidden" name="link_product" value="{{ $linkProduct->id }}">@endif
            <input type="search" class="ui-input" name="q" maxlength="120" value="{{ $query }}" aria-label="Nome, código ou nome regional" placeholder="Nome ou código">
            <button class="ui-btn ui-btn--primary">Buscar</button>
        </form>
        @php
            $catalogUnitPresets = \App\Support\BrazilianProductReference::units();
            $catalogCfopPresets = \App\Support\BrazilianProductReference::commonCfops();
            $catalogOriginPresets = \App\Support\BrazilianProductReference::fiscalOrigins();
            $catalogNcmPresets = \App\Support\BrazilianProductReference::ncmPresets();
        @endphp
        @forelse($entries as $entry)
            @php
                $entryFiscal = $entry->resolvedFiscalDefaults(null, $catalogClassifications[$entry->id] ?? []);
                $isGlobalFiscal = in_array($entryFiscal['source'], ['classification', 'global'], true);
            @endphp
            <div class="price-tile catalog-entry">
                <span class="flex items-center gap-3 min-w-0">
                    <x-campo-product-icon :icon="$entry->icon_key" :size="36" />
                    <span class="min-w-0">
                        <strong class="block truncate">{{ $entry->name }}</strong>
                        <small>{{ $entry->category }}@if($entry->code) · Cód. {{ $entry->code }}@endif</small>
                        @if($entryFiscal['ncm'] || $entryFiscal['cest'] || $entryFiscal['cfop'] || ($entry->default_unit ?? null))
                            <div class="pp-badges">
                                @if($entryFiscal['ncm'])
                                    <span class="pp-badge">{{ $isGlobalFiscal ? 'NCM global' : 'NCM sug.' }} {{ $entryFiscal['ncm'] }}</span>
                                @endif
                                @if($entryFiscal['cest'])
                                    <span class="pp-badge">CEST {{ $entryFiscal['cest'] }}</span>
                                @endif
                                @if($entryFiscal['cfop'])
                                    <span class="pp-badge">CFOP {{ $entryFiscal['cfop'] }}</span>
                                @endif
                                @if(!empty($entry->default_unit))
                                    <span class="pp-badge">Un. {{ $entry->default_unit }}</span>
                                @endif
                            </div>
                        @endif
                    </span>
                </span>
                <div class="catalog-actions flex flex-wrap items-center justify-end gap-1">
                @if($linkProduct)
                    <form method="post" action="{{ route('product-prices.product.catalog', [$tenant, $linkProduct]) }}">@csrf<input type="hidden" name="global_product_id" value="{{ $entry->id }}"><button class="ui-btn ui-btn--soft">Vincular</button></form>
                @else
                @can('create', \App\Models\Product::class)
                    <a class="ui-btn ui-btn--soft" href="{{ route('product-prices.index', [$tenant, 'catalog_product' => $entry->id]) }}">Adicionar</a>
                @endcan
                @endif
                @if($reviewer)
                    @if(Route::has(['product-prices.fiscal', 'product-prices.fiscal.store', 'product-prices.fiscal.close']))
                        <a class="ui-btn ui-btn--ghost" href="{{ route('product-prices.fiscal', [$tenant, $entry->id]) }}">Fiscal</a>
                    @endif
                    <button type="button" class="ui-btn ui-btn--ghost" data-price-dialog="defaults-{{ $entry->id }}" aria-label="Editar padrões fiscais de {{ $entry->name }}">Padrões</button>
                    <button type="button" class="ui-btn ui-btn--ghost" data-price-dialog="icon-{{ $entry->id }}" aria-label="Editar ícone de {{ $entry->name }}">Ícone</button>
                @endif
                </div>
            </div>
            @if($reviewer)
                <dialog class="price-dialog" id="defaults-{{ $entry->id }}" aria-label="Padrões fiscais de {{ $entry->name }}">
                    <div class="flex items-center justify-between mb-3"><strong>Padrões · {{ $entry->name }}</strong><button type="button" class="ui-btn ui-btn--ghost" data-price-close>Fechar</button></div>
                    <form method="post" action="{{ route('product-prices.catalog.defaults', [$tenant, $entry]) }}" class="grid gap-3 sm:grid-cols-2">
                        @csrf
                        <label class="grid gap-1 text-sm font-semibold">NCM padrão (8 dígitos)
                            <input class="ui-input w-full" name="default_ncm" inputmode="numeric" maxlength="10" value="{{ $entry->default_ncm }}" placeholder="{{ $entryFiscal['ncm'] ?? 'Opcional' }}" list="catalog-br-ncm-presets">
                        </label>
                        <label class="grid gap-1 text-sm font-semibold">CEST padrão (7 dígitos)
                            <input class="ui-input w-full" name="default_cest" inputmode="numeric" maxlength="9" value="{{ $entry->default_cest }}" placeholder="{{ $entryFiscal['cest'] ?? 'Opcional' }}">
                        </label>
                        <label class="grid gap-1 text-sm font-semibold">CFOP padrão
                            <select class="ui-input w-full" name="default_cfop">
                                <option value="">Usar referência</option>
                                @foreach($catalogCfopPresets as $cfopCode => $cfopLabel)
                                    <option value="{{ $cfopCode }}" @selected(($entry->default_cfop ?? null) === $cfopCode)>{{ $cfopLabel }}</option>
                                @endforeach
                            </select>
                        </label>
                        <label class="grid gap-1 text-sm font-semibold">Origem padrão
                            <select class="ui-input w-full" name="default_fiscal_origin">
                                <option value="">Padrão (0 — Nacional)</option>
                                @foreach($catalogOriginPresets as $originCode => $originLabel)
                                    <option value="{{ $originCode }}" @selected($entry->default_fiscal_origin !== null && (string) $entry->default_fiscal_origin === (string) $originCode)>{{ $originLabel }}</option>
                                @endforeach
                            </select>
                        </label>
                        <label class="grid gap-1 text-sm font-semibold sm:col-span-2">Unidade padrão
                            <select class="ui-input w-full" name="default_unit">
                                <option value="">Sem unidade padrão</option>
                                @foreach($catalogUnitPresets as $unitCode => $unitLabel)
                                    <option value="{{ $unitCode }}" @selected(($entry->default_unit ?? null) === $unitCode)>{{ $unitLabel }}</option>
                                @endforeach
                            </select>
                        </label>
                        <small class="sm:col-span-2" style="color:var(--ui-color-text-secondary)">Estes valores servem apenas como sugestão na criação de novos produtos. Cada organização pode editar livremente os códigos no produto local.</small>
                        <div class="sm:col-span-2 flex justify-end">
                            <button class="ui-btn ui-btn--primary">Salvar padrões</button>
                        </div>
                    </form>
                </dialog>
                <dialog class="price-dialog" id="icon-{{ $entry->id }}" aria-label="Ícone de {{ $entry->name }}">
                <div class="flex items-center justify-between mb-3"><strong>{{ $entry->name }}</strong><button type="button" class="ui-btn ui-btn--ghost" data-price-close>Fechar</button></div>
                <form method="post" action="{{ route('product-prices.catalog.icon', [$tenant, $entry]) }}" class="grid gap-2">
                    @csrf
                    <x-campo-icon-picker :value="$entry->icon_key" :suggestion="$entry->name" />
                    <button class="ui-btn ui-btn--soft justify-self-start">Salvar ícone</button>
                </form>
                </dialog>
            @endif
        @empty
            <p>Nenhum produto encontrado no catálogo.</p>
        @endforelse
        @if($reviewer)
            <datalist id="catalog-br-ncm-presets">
                @foreach($catalogNcmPresets as $preset)
                    <option value="{{ $preset['ncm'] }}">{{ $preset['label'] }}</option>
                @endforeach
            </datalist>
        @endif
        {{ $entries->links('vendor.pagination.bento') }}
    </section>
    @if(!$reviewer)
    @can('create', \App\Models\Product::class)
        <dialog class="price-dialog" id="request-product" aria-label="Solicitar inclusão no catálogo">
        <form method="post" class="catalog-form grid gap-3" action="{{ route('product-prices.catalog.request', $tenant) }}">
            @csrf
            <div class="flex justify-between items-center gap-2"><h2 class="font-bold">Solicitar inclusão no catálogo</h2><button type="button" data-price-close class="ui-btn ui-btn--ghost">Fechar</button></div>
            <input type="hidden" name="price_editor" value="request-product">
            <label>Nome do produto<input class="ui-input w-full" name="name" required maxlength="255" value="{{ old('name', $query) }}"></label>
            <label>Categoria sugerida<input class="ui-input w-full" name="category" maxlength="255" value="{{ old('category') }}"></label>
            <button class="ui-btn ui-btn--primary justify-self-start">Enviar solicitação</button>
        </form>
        </dialog>
    @endcan
    @endif
    @if($proposals->isNotEmpty())
        <section class="price-panel grid gap-3" id="requests">
            <h2 class="font-bold">{{ $reviewer ? 'Analisar solicitações' : 'Solicitações da organização' }}</h2>
            @foreach($proposals as $proposal)
                <article class="grid gap-2 border-t pt-3 break-words">
                    <div class="flex flex-wrap justify-between gap-2">
                        <strong>{{ $proposal->name }}</strong>
                        <span>{{ ['pending'=>'Em análise', 'approved'=>'Aprovada', 'rejected'=>'Recusada'][$proposal->status] }}</span>
                    </div>
                    <small>{{ $proposal->category }} @if($reviewer) · Organização #{{ $proposal->tenant_id }} @endif</small>
                    @if($proposal->reason)<p>{{ $proposal->reason }}</p>@endif
                    @if($reviewer && $proposal->status === 'pending')
                        <form method="post" class="catalog-form grid gap-2" action="{{ route('product-prices.catalog.review', [$tenant, $proposal->id]) }}">
                            @csrf
                            <x-campo-icon-picker :suggestion="$proposal->name" />
                            <label>Motivo em caso de recusa<input class="ui-input w-full" name="reason" maxlength="500"></label>
                            <div class="flex flex-wrap gap-2">
                                <button class="ui-btn ui-btn--primary" name="decision" value="approved">Aprovar</button>
                                <button class="ui-btn ui-btn--ghost" name="decision" value="rejected">Recusar</button>
                            </div>
                        </form>
                    @endif
                </article>
            @endforeach
            {{ $proposals->links('vendor.pagination.bento') }}
        </section>
    @endif
    @if($reviewer)
        <form id="new-global" class="catalog-form price-panel grid gap-3" method="post" action="{{ route('product-prices.catalog.store', $tenant) }}">
            @csrf
            <h2 class="font-bold">Cadastrar produto global</h2>
            <label>Nome<input class="ui-input w-full" name="name" maxlength="255" required></label>
            <label>Código<input class="ui-input w-full" name="code" maxlength="255"></label>
            <label>Categoria<input class="ui-input w-full" name="category" maxlength="255"></label>
            <label>Família<input class="ui-input w-full" name="family" maxlength="255"></label>
            <x-campo-icon-picker :value="old('icon_key')" />
            <label>Nomes regionais separados por vírgula<input class="ui-input w-full" name="aliases" maxlength="1000"></label>
            <div class="pp-form-section">
                <div class="pp-form-section-title">
                    <span><i class="ph ph-file-text" aria-hidden="true"></i> Sugestões fiscais e unidade padrão (opcional)</span>
                </div>
                <div class="pp-form-grid-2">
                    <label class="grid gap-1 text-sm font-semibold">NCM padrão (8 dígitos)
                        <input class="ui-input w-full" name="default_ncm" inputmode="numeric" maxlength="10" value="{{ old('default_ncm') }}" placeholder="Ex.: 07051100" list="catalog-br-ncm-presets">
                    </label>
                    <label class="grid gap-1 text-sm font-semibold">CEST padrão (7 dígitos)
                        <input class="ui-input w-full" name="default_cest" inputmode="numeric" maxlength="9" value="{{ old('default_cest') }}" placeholder="Opcional">
                    </label>
                    <label class="grid gap-1 text-sm font-semibold">CFOP padrão
                        <select class="ui-input w-full" name="default_cfop">
                            <option value="">Usar referência</option>
                            @foreach($catalogCfopPresets as $cfopCode => $cfopLabel)
                                <option value="{{ $cfopCode }}" @selected(old('default_cfop') === $cfopCode)>{{ $cfopLabel }}</option>
                            @endforeach
                        </select>
                    </label>
                    <label class="grid gap-1 text-sm font-semibold">Origem padrão
                        <select class="ui-input w-full" name="default_fiscal_origin">
                            <option value="">Padrão (0 — Nacional)</option>
                            @foreach($catalogOriginPresets as $originCode => $originLabel)
                                <option value="{{ $originCode }}" @selected(old('default_fiscal_origin') !== null && old('default_fiscal_origin') !== '' && (string) old('default_fiscal_origin') === (string) $originCode)>{{ $originLabel }}</option>
                            @endforeach
                        </select>
                    </label>
                    <label class="grid gap-1 text-sm font-semibold">Unidade padrão
                        <select class="ui-input w-full" name="default_unit">
                            <option value="">Sem unidade padrão</option>
                            @foreach($catalogUnitPresets as $unitCode => $unitLabel)
                                <option value="{{ $unitCode }}" @selected(old('default_unit') === $unitCode)>{{ $unitLabel }}</option>
                            @endforeach
                        </select>
                    </label>
                </div>
            </div>
            <button class="ui-btn ui-btn--primary justify-self-start">Cadastrar</button>
        </form>
    @endif
</div>
@endsection
