@extends('layouts.campo')
@section('title', $record->name)
@section('page-title', 'Tabela de preços')
@include('product-prices.appearance')
@section('content')
@php
    $bentoNavigation = \App\Support\PortalNavigation::make('product-prices', 'tables', $tenant->slug);
    $statusLabel = $record->superseded_at ? 'Substituída' : ($record->published_at ? 'Publicada' : 'Rascunho');
    $vigenciaLabel = ($record->valid_from || $record->valid_until)
        ? ($record->valid_from?->format('d/m/y') ?? '—').' → '.($record->valid_until?->format('d/m/y') ?? 'indet.')
        : 'Sem prazo final';
    $usoLabel = $tableStats['is_default'] ? 'Padrão da org.' : ($record->published_at ? 'Específica' : 'Em rascunho');
    $canEditTable = $record->isEditable() && Gate::allows('update', $record);
@endphp
<x-campo-product-images />
<div class="price-portal">
    <header class="price-hero">
        <div class="price-hero-row">
            <div class="min-w-0">
                <a class="ui-btn ui-btn--soft" style="min-height:32px;padding:0 11px;font-size:.78rem;margin-bottom:.5rem" href="{{ route('product-prices.index', [$tenant, 'tab' => 'tables']) }}"><i class="ph ph-arrow-left" aria-hidden="true"></i> Tabelas</a>
                <h1>{{ $record->name }}</h1>
                <p>{{ $tenant->name }} · {{ $statusLabel }}</p>
            </div>
            <div class="price-hero-actions">
                <a class="ui-btn ui-btn--primary" data-sgc-pdf title="Lista de preços — {{ $record->name }}" href="{{ route('product-prices.export', [$tenant, $record, 'pdf']) }}"><i class="ph ph-file-pdf" aria-hidden="true"></i> Abrir PDF</a>
                <a class="ui-btn ui-btn--soft" href="{{ route('product-prices.research', [$tenant, $record]) }}"><i class="ph ph-sliders-horizontal" aria-hidden="true"></i> Personalizar PDF</a>
                <a class="ui-btn ui-btn--soft" href="{{ route('product-prices.export', [$tenant, $record, 'xlsx']) }}" download><i class="ph ph-file-xls" aria-hidden="true"></i> Excel</a>
                <a class="ui-btn ui-btn--soft" href="{{ route('product-prices.export', [$tenant, $record, 'csv']) }}" download>CSV</a>
                <a class="ui-btn ui-btn--soft" href="{{ route('product-prices.compare', [$tenant, $record]) }}"><i class="ph ph-scales" aria-hidden="true"></i> Comparar</a>
                @can('create', \App\Models\PriceTable::class)
                    <form method="post" action="{{ route('product-prices.duplicate', [$tenant, $record]) }}">
                        @csrf
                        <button class="ui-btn ui-btn--soft"><i class="ph ph-copy" aria-hidden="true"></i> Duplicar</button>
                    </form>
                @endcan
                @can('update', $record)
                    @if(!$record->published_at)
                        <form method="post" action="{{ route('product-prices.publish', [$tenant, $record]) }}" data-campo-confirm="Publicar esta tabela para uso nas operações? Apenas produtos ativos serão disponibilizados." onsubmit="return !!window.campoConfirm || confirm(this.dataset.campoConfirm)">@csrf<button class="ui-btn ui-btn--primary"><i class="ph ph-check-circle" aria-hidden="true"></i> Publicar</button></form>
                    @elseif(!$record->superseded_at)
                        @can('create', \App\Models\PriceTable::class)
                            <form method="post" action="{{ route('product-prices.revise', [$tenant, $record]) }}">@csrf<button class="ui-btn ui-btn--soft"><i class="ph ph-note-pencil" aria-hidden="true"></i> Criar revisão</button></form>
                        @endcan
                        @if($record->isEffectiveOn(today()->toDateString()) && ! $tableStats['is_default'])
                            <form method="post" action="{{ route('product-prices.default', [$tenant, $record]) }}" data-campo-confirm="Definir esta tabela como padrão comercial da organização? Ela será usada automaticamente quando um cliente ou projeto não tiver tabela própria." onsubmit="return !!window.campoConfirm || confirm(this.dataset.campoConfirm)">
                                @csrf
                                <button class="ui-btn ui-btn--soft"><i class="ph ph-star" aria-hidden="true"></i> Definir como padrão da organização</button>
                            </form>
                        @endif
                    @endif
                @endcan
            </div>
        </div>

        @if($tableStats['is_default'])
            <div class="pp-default-banner">
                <i class="ph-fill ph-star" aria-hidden="true"></i>
                <span><strong>Tabela padrão da organização.</strong> Usada automaticamente em entregas e pedidos quando o cliente ou projeto não possui uma tabela própria vinculada.</span>
            </div>
        @endif

        <div class="price-hero-kpis">
            <div class="price-hero-kpi"><span>Ativos na tabela</span><strong data-stat-active>{{ $tableStats['active'] }} / {{ $tableStats['total'] }}</strong></div>
            <div class="price-hero-kpi"><span>Desativados</span><strong data-stat-inactive>{{ $tableStats['inactive'] }}</strong></div>
            <div class="price-hero-kpi"><span>Vigência</span><strong>{{ $vigenciaLabel }}</strong></div>
            <div class="price-hero-kpi"><span>Uso comercial</span><strong>{{ $usoLabel }}</strong></div>
        </div>
    </header>

    @include('product-prices.feedback')
    @if($record->active && auth()->user()?->can('viewAny', \App\Models\Product::class))
        @include('dot.shortcuts', ['commands' => ['Consultar nesta tabela' => 'Consultar preço']])
    @endif
    @if($sourceResearch)
        @can('viewAny', \App\Models\PriceTable::class)
            <a class="ui-btn ui-btn--ghost justify-self-start" href="{{ route('price-studies.show', [$tenant, $sourceResearch->id]) }}"><i class="ph ph-link" aria-hidden="true"></i> Pesquisa de origem: {{ $sourceResearch->name }}</a>
        @endcan
    @endif

    <section class="price-panel">
        <div class="pp-panel-head">
            <div>
                <h2><i class="ph-fill ph-tag" aria-hidden="true"></i> Preços por produto</h2>
                <p>Edite o valor unitário ou desative itens temporariamente sem removê-los da tabela.</p>
            </div>
            @if($canEditTable)
                <button type="button" class="ui-btn ui-btn--ghost" data-price-dialog="edit-price-table"><i class="ph ph-pencil-simple" aria-hidden="true"></i> Editar dados da tabela</button>
                <dialog class="price-dialog" id="edit-price-table" aria-labelledby="edit-price-title">
                    <div class="flex items-center justify-between gap-2"><h3 class="font-bold text-base" id="edit-price-title">Editar tabela</h3><button type="button" class="ui-btn ui-btn--ghost" data-price-close>Fechar</button></div>
                    <form method="post" action="{{ route('product-prices.table', [$tenant, $record]) }}" class="mt-3 grid gap-3">
                        @csrf
                        <label class="grid gap-1 text-sm font-semibold">Nome<input class="ui-input" name="name" value="{{ $record->name }}" required maxlength="255"></label>
                        <label class="grid gap-1 text-sm font-semibold">Anotações internas<textarea class="ui-input" name="notes" maxlength="3000">{{ $record->notes }}</textarea></label>
                        <div class="pp-form-grid-2">
                            <label class="grid gap-1 text-sm font-semibold">Vigência inicial<input class="ui-input" type="date" name="valid_from" value="{{ $record->valid_from?->toDateString() }}"></label>
                            <label class="grid gap-1 text-sm font-semibold">Vigência final<input class="ui-input" type="date" name="valid_until" value="{{ $record->valid_until?->toDateString() }}"></label>
                        </div>
                        <button class="ui-btn ui-btn--primary justify-self-end">Salvar dados</button>
                    </form>
                </dialog>
            @endif
        </div>

        @if($canEditTable)
            <div class="pp-form-section">
                <form data-quick-once method="post" action="{{ route('product-prices.price', [$tenant, $record]) }}" class="grid gap-2 sm:grid-cols-[minmax(0,1fr)_10rem_auto] sm:items-end">
                    @csrf
                    <label class="grid min-w-0 gap-1 text-sm font-semibold">Adicionar produto à tabela
                        <select data-campo-select data-campo-label="Produto" class="ui-input w-full" name="product_id" required>
                            <option value="">Selecione um produto</option>
                            @foreach($options as $option)
                                <option value="{{ $option->id }}" data-product-name="{{ $option->name }}" data-icon-url="{{ $option->icon_url }}">{{ $option->name }} · {{ $option->unit }}</option>
                            @endforeach
                        </select>
                    </label>
                    <label class="grid gap-1 text-sm font-semibold">Preço unitário (R$)
                        <input class="ui-input w-full" name="price" inputmode="decimal" placeholder="0,0000" required>
                    </label>
                    <button class="ui-btn ui-btn--primary"><i class="ph ph-plus" aria-hidden="true"></i> Adicionar</button>
                </form>

                <details class="pp-tools-accordion">
                    <summary>
                        <span><i class="ph ph-wrench" aria-hidden="true"></i> Ferramentas em lote: reajuste % e importar CSV</span>
                        <i class="ph ph-caret-down" aria-hidden="true"></i>
                    </summary>
                    <div class="flex flex-wrap gap-3">
                        <form method="post" action="{{ route('product-prices.adjustment', [$tenant, $record]) }}" class="flex items-end flex-wrap gap-2">
                            @csrf
                            <label class="grid gap-1 text-xs font-bold" style="color:var(--pp-muted)">Reajuste em lote (%)
                                <input class="ui-input" style="width:7.5rem" name="percentage" type="number" step="0.0001" min="-99.9999" max="999" placeholder="Ex.: 5" required>
                            </label>
                            <button class="ui-btn ui-btn--soft">Gerar prévia</button>
                        </form>
                        <form method="post" enctype="multipart/form-data" action="{{ route('product-prices.import.preview', [$tenant, $record]) }}" class="flex items-end flex-wrap gap-2">
                            @csrf
                            <label class="grid gap-1 text-xs font-bold" style="color:var(--pp-muted)">Importar CSV (Produto;Unidade;Preço)
                                <input class="ui-input" type="file" name="file" accept=".csv,text/csv" required>
                            </label>
                            <button class="ui-btn ui-btn--soft">Conferir CSV</button>
                        </form>
                    </div>
                </details>
            </div>
        @endif

        <div class="flex flex-wrap items-center justify-between gap-2">
            <div class="pp-status-pills" role="tablist" aria-label="Filtrar itens por situação">
                <button type="button" class="pp-status-pill is-active" data-item-filter="all">Todos ({{ $tableStats['total'] }})</button>
                <button type="button" class="pp-status-pill" data-item-filter="active">Ativos ({{ $tableStats['active'] }})</button>
                <button type="button" class="pp-status-pill" data-item-filter="inactive">Desativados ({{ $tableStats['inactive'] }})</button>
            </div>
        </div>

        <x-quick-filter target="quick-prices" label="Buscar produto nesta página" />

        <ul id="quick-prices" class="pp-price-list">
            @forelse($items as $item)
                @php
                    $isActiveItem = ($tableStats['has_active_toggle'] ?? false) ? ($item->active !== false) : true;
                    $unitText = $item->unit_snapshot ?? $item->product?->unit;
                @endphp
                <li class="pp-item-card {{ $isActiveItem ? '' : 'is-inactive' }}" data-item-state="{{ $isActiveItem ? 'active' : 'inactive' }}">
                    <div class="pp-item-card-head">
                        <span class="pp-item-card-title">
                            <x-campo-product-icon :product="$item->product" :size="40" />
                            <span class="min-w-0">
                                <strong class="block truncate">{{ $item->product?->name ?? 'Produto indisponível' }}</strong>
                                <span class="pp-item-card-meta">
                                    @if($unitText)<span class="pp-unit-pill">{{ $unitText }}</span>@endif
                                    @if($item->product?->ncm)<small style="color:var(--pp-muted)">NCM {{ $item->product->ncm }}</small>@endif
                                    @if(!$isActiveItem)<span class="pp-badge is-off">Desativado na tabela</span>@endif
                                </span>
                            </span>
                        </span>

                        @if($canEditTable && ($tableStats['has_active_toggle'] ?? false))
                            <form method="post" action="{{ route('product-prices.toggle-item', [$tenant, $record, $item]) }}" data-toggle-item-form>
                                @csrf
                                <button type="submit" class="pp-toggle-btn {{ $isActiveItem ? '' : 'is-off' }}" aria-pressed="{{ $isActiveItem ? 'true' : 'false' }}" title="{{ $isActiveItem ? 'Desativar este produto nesta tabela' : 'Ativar este produto nesta tabela' }}">
                                    <i class="ph {{ $isActiveItem ? 'ph-check-circle' : 'ph-pause-circle' }}" aria-hidden="true"></i>
                                    <span>{{ $isActiveItem ? 'Ativo' : 'Desativado' }}</span>
                                </button>
                            </form>
                        @endif
                    </div>

                    <div class="pp-item-card-foot">
                        @if($canEditTable)
                            @if($item->product && ! $item->product->trashed())
                                <form method="post" action="{{ route('product-prices.price', [$tenant, $record]) }}" class="flex items-center gap-2 flex-1 min-w-0" data-inline-price-form>
                                    @csrf
                                    <input type="hidden" name="product_id" value="{{ $item->product_id }}">
                                    <div class="pp-price-field">
                                        <span class="pp-price-prefix" aria-hidden="true">R$</span>
                                        <input class="ui-input pp-price-input" name="price" inputmode="decimal" data-quick-price aria-label="Preço unitário de {{ $item->product->name }}" value="{{ number_format((float) $item->sale_price, 4, ',', '') }}" required>
                                    </div>
                                    <button class="ui-btn ui-btn--primary" style="min-height:42px;padding:0 14px;flex-shrink:0"><i class="ph ph-check" aria-hidden="true"></i> Salvar</button>
                                </form>
                            @else
                                <strong style="font-variant-numeric:tabular-nums;flex:1">R$ {{ number_format((float) $item->sale_price, 4, ',', '.') }}</strong>
                            @endif
                            <form method="post" action="{{ route('product-prices.remove', [$tenant, $record, $item]) }}" data-campo-confirm="Remover {{ $item->product?->name ?? 'este item' }} desta tabela?" onsubmit="return !!window.campoConfirm || confirm(this.dataset.campoConfirm)">
                                @csrf
                                @method('DELETE')
                                <button class="ui-btn ui-btn--danger" style="min-height:42px;padding:0 11px" aria-label="Retirar {{ $item->product?->name }}"><i class="ph ph-trash" aria-hidden="true"></i></button>
                            </form>
                        @else
                            <strong style="font-size:1.05rem;font-variant-numeric:tabular-nums">R$ {{ number_format((float) $item->sale_price, 4, ',', '.') }}</strong>
                        @endif
                    </div>
                </li>
            @empty
                <li class="py-4 text-sm" style="color:var(--pp-muted)">Adicione produtos e preços para montar esta tabela.</li>
            @endforelse
        </ul>
        {{ $items->links('vendor.pagination.bento') }}
    </section>
</div>
@push('scripts')
<script>
(() => {
    const pills = document.querySelectorAll('[data-item-filter]');
    const list = document.getElementById('quick-prices');
    let currentFilter = 'all';

    const applyFilter = () => {
        if (!list) return;
        list.querySelectorAll('[data-item-state]').forEach((card) => {
            const match = currentFilter === 'all' || card.dataset.itemState === currentFilter;
            card.hidden = !match;
        });
    };

    pills.forEach((pill) => {
        pill.addEventListener('click', () => {
            currentFilter = pill.dataset.itemFilter || 'all';
            pills.forEach((p) => p.classList.toggle('is-active', p === pill));
            applyFilter();
        });
    });

    document.addEventListener('submit', async (event) => {
        const toggleForm = event.target.closest?.('[data-toggle-item-form]');
        if (!toggleForm) return;
        event.preventDefault();
        const btn = toggleForm.querySelector('button');
        const card = toggleForm.closest('.pp-item-card');
        if (btn) btn.disabled = true;
        try {
            const res = await fetch(toggleForm.action, {
                method: 'POST',
                headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
                body: new FormData(toggleForm),
                credentials: 'same-origin',
            });
            if (!res.ok) throw new Error();
            const data = await res.json();
            const active = Boolean(data.active);
            if (card) {
                card.dataset.itemState = active ? 'active' : 'inactive';
                card.classList.toggle('is-inactive', !active);
                let badge = card.querySelector('.pp-badge.is-off');
                if (!active && !badge) {
                    const meta = card.querySelector('.pp-item-card-meta');
                    if (meta) {
                        badge = document.createElement('span');
                        badge.className = 'pp-badge is-off';
                        badge.textContent = 'Desativado na tabela';
                        meta.appendChild(badge);
                    }
                } else if (active && badge) {
                    badge.remove();
                }
            }
            if (btn) {
                btn.classList.toggle('is-off', !active);
                btn.setAttribute('aria-pressed', active ? 'true' : 'false');
                btn.title = active ? 'Desativar este produto nesta tabela' : 'Ativar este produto nesta tabela';
                btn.innerHTML = active
                    ? '<i class="ph ph-check-circle" aria-hidden="true"></i><span>Ativo</span>'
                    : '<i class="ph ph-pause-circle" aria-hidden="true"></i><span>Desativado</span>';
            }
            applyFilter();
            window.appToast?.(data.message || (active ? 'Produto ativado.' : 'Produto desativado.'), 'success');
        } catch {
            toggleForm.submit();
        } finally {
            if (btn) btn.disabled = false;
        }
    });

    document.addEventListener('submit', async (event) => {
        const priceForm = event.target.closest?.('[data-inline-price-form]');
        if (!priceForm) return;
        event.preventDefault();
        const btn = priceForm.querySelector('button[type="submit"], button:not([type])');
        const input = priceForm.querySelector('input[name="price"]');
        if (btn) btn.disabled = true;
        try {
            const res = await fetch(priceForm.action, {
                method: 'POST',
                headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
                body: new FormData(priceForm),
                credentials: 'same-origin',
            });
            if (!res.ok) throw new Error();
            const data = await res.json();
            if (input && data.sale_price) input.value = data.sale_price;
            window.appToast?.(data.message || 'Preço salvo.', 'success');
        } catch {
            priceForm.submit();
        } finally {
            if (btn) btn.disabled = false;
        }
    });
})();
</script>
@endpush
@endsection
