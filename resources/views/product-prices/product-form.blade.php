@php
    $editor = $product ? 'edit-product-'.$product->id : 'new-product';
    $value = fn ($key, $default) => old('price_editor') === $editor ? old($key, $default) : $default;
    $unitPresets = \App\Support\BrazilianProductReference::units();
    $linkedGlobal = $product?->globalProduct ?? ($catalogEntry ?? null);
    $catalogFiscal = $linkedGlobal?->resolvedFiscalDefaults();
    $hasCatalogFiscal = is_array($catalogFiscal) && (
        filled($catalogFiscal['ncm'] ?? null)
        || filled($catalogFiscal['cest'] ?? null)
        || filled($catalogFiscal['cfop'] ?? null)
        || filled($catalogFiscal['unit'] ?? null)
    );
    $defaultUnit = $product?->unit ?? ($catalogFiscal['unit'] ?? 'kg');
    $defaultNcm = $product?->ncm ?? (! $product ? ($catalogFiscal['ncm'] ?? null) : null);
    $defaultCest = $product?->cest ?? (! $product ? ($catalogFiscal['cest'] ?? null) : null);
    $defaultCfop = $product?->cfop ?? (! $product ? ($catalogFiscal['cfop'] ?? null) : null);
    $defaultOrigin = $product?->fiscal_origin ?? (! $product ? ($catalogFiscal['fiscal_origin'] ?? 0) : 0);
    $currentUnit = (string) $value('unit', $defaultUnit);
    $isCustomUnit = $currentUnit !== '' && ! array_key_exists($currentUnit, $unitPresets);
    $cfopPresets = \App\Support\BrazilianProductReference::commonCfops();
    $originPresets = \App\Support\BrazilianProductReference::fiscalOrigins();
    $ncmPresets = \App\Support\BrazilianProductReference::ncmPresets();
    $suggestedFiscal = $hasCatalogFiscal
        ? $catalogFiscal
        : \App\Support\BrazilianProductReference::suggestFiscalByName((string) ($product?->name ?? ($catalogEntry->name ?? '')));
    $globalFiscalPayload = $hasCatalogFiscal ? json_encode([
        'ncm' => $catalogFiscal['ncm'] ?? null,
        'cest' => $catalogFiscal['cest'] ?? null,
        'cfop' => $catalogFiscal['cfop'] ?? null,
        'fiscal_origin' => $catalogFiscal['fiscal_origin'] ?? 0,
        'unit' => $catalogFiscal['unit'] ?? null,
        'source' => $catalogFiscal['source'] ?? null,
        'label' => ($catalogFiscal['label'] ?? null) ?: ($linkedGlobal?->name ?? null),
    ], JSON_UNESCAPED_UNICODE) : null;
@endphp
<form method="post" action="{{ route('product-prices.product', $product ? [$tenant, $product] : [$tenant]) }}" class="mt-3 grid gap-3 sm:grid-cols-2" data-product-form @if($globalFiscalPayload) data-global-fiscal="{{ $globalFiscalPayload }}" @endif>
    @csrf
    <input type="hidden" name="price_editor" value="{{ $editor }}">
    @if(!$product)
        @php
            $searchRoute = Route::has('product-prices.catalog.search')
                ? 'product-prices.catalog.search'
                : 'product-prices.catalog';
        @endphp
        <div class="grid gap-2 sm:col-span-2" data-catalog-lookup data-search="{{ route($searchRoute, $tenant) }}" data-request="{{ route('product-prices.catalog.request', $tenant) }}">
            <label class="grid gap-1 text-sm font-semibold">Nome do produto
                <input class="ui-input w-full" autocomplete="off" name="name" maxlength="255" value="{{ $value('name', $catalogEntry->name ?? '') }}" placeholder="Busque no catálogo Sinorb (nome, código ou apelido regional)" aria-controls="catalog-matches" required>
            </label>
            <input type="hidden" name="global_product_id" value="{{ $catalogEntry->id ?? '' }}">
            <small role="status" data-lookup-status style="color:var(--ui-color-text-secondary)"></small>
            <div id="catalog-matches" class="grid gap-1" style="max-height:14rem;overflow:auto"></div>
            <button hidden type="button" class="ui-btn ui-btn--soft" data-request-entry><i class="ph ph-plus-circle" aria-hidden="true"></i> Solicitar inclusão no catálogo</button>
        </div>
        @once
            <script defer src="{{ asset('assets/campo-icons/lookup.js') }}"></script>
        @endonce
    @else
        <label class="grid gap-1 text-sm font-semibold sm:col-span-2">Nome do produto
            <input class="ui-input" name="name" maxlength="255" value="{{ $value('name', $product?->name ?? ($catalogEntry->name ?? null)) }}" required>
        </label>
    @endif

    <div class="sm:col-span-2">
        <x-campo-icon-picker :value="$value('icon_key', $product?->icon_key)" :inherited="$product?->globalProduct?->icon_key ?? ($catalogEntry->icon_key ?? null)" :suggestion="$product?->name ?? ($catalogEntry->name ?? null)" empty-label="Usar ícone do catálogo" />
    </div>

    @if($product)
        <div class="sm:col-span-2 text-sm flex flex-wrap items-center justify-between gap-2 p-2.5 rounded-xl" style="background:var(--ui-color-surface-soft);border:1px solid var(--ui-color-border)">
            <span><i class="ph ph-link" aria-hidden="true"></i> Catálogo Sinorb: <strong>{{ $product->globalProduct?->name ?? 'Não vinculado' }}</strong></span>
            <a class="ui-btn ui-btn--ghost" style="min-height:34px;padding:0 10px;font-size:.78rem" href="{{ route('product-prices.catalog', [$tenant, 'link_product' => $product->id]) }}">Escolher referência</a>
        </div>
        @if($product->global_product_id)
            <label class="flex items-center gap-2 text-sm sm:col-span-2"><input type="checkbox" name="global_product_id" value=""> Desvincular do catálogo global</label>
        @endif
    @endif

    @if(old('price_editor') === $editor && $errors->any())
        <ul role="alert" class="text-sm sm:col-span-2 p-3 rounded-xl" style="background:var(--ui-color-danger-soft);color:var(--ui-color-danger);border:1px solid color-mix(in srgb,var(--ui-color-danger) 30%,transparent)">
            @foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach
        </ul>
    @endif

    <label class="grid gap-1 text-sm font-semibold">Unidade de medida
        <select class="ui-input" name="unit" data-campo-select data-campo-label="Unidade de medida" data-unit-select required>
            @foreach($unitPresets as $code => $label)
                <option value="{{ $code }}" @selected(!$isCustomUnit && $currentUnit === $code)>{{ $label }}</option>
            @endforeach
            <option value="__custom__" @selected($isCustomUnit)>Outra unidade personalizada...</option>
        </select>
    </label>

    <label class="grid gap-1 text-sm font-semibold" data-unit-custom-wrap @if(!$isCustomUnit) hidden @endif>Unidade personalizada
        <input class="ui-input" name="unit_custom" maxlength="10" value="{{ $isCustomUnit ? $currentUnit : old('unit_custom') }}" placeholder="Ex.: saco 25kg">
    </label>

    <label class="grid gap-1 text-sm font-semibold">Código interno (SKU)
        <input class="ui-input" name="sku" maxlength="60" value="{{ $value('sku', $product?->sku) }}" placeholder="Ex.: 001 ou HORT-01">
    </label>

    <label class="grid gap-1 text-sm font-semibold">Tipo
        <select class="ui-input" name="type" data-campo-select data-campo-label="Tipo de produto">
            @foreach(\App\Enums\ProductType::cases() as $type)
                <option value="{{ $type->value }}" @selected($value('type', $product?->type?->value ?? 'producao') === $type->value)>{{ $type->label() }}</option>
            @endforeach
        </select>
    </label>

    <div class="pp-form-section">
        <div class="pp-form-section-title">
            <span><i class="ph ph-file-text" aria-hidden="true"></i> Códigos fiscais Brasil (NF-e / NFC-e)</span>
            <button type="button" class="ui-btn ui-btn--soft" style="min-height:32px;padding:0 10px;font-size:.76rem" data-suggest-fiscal>
                <i class="ph ph-sparkle" aria-hidden="true"></i> Sugerir NCM
            </button>
        </div>
        <div class="pp-form-grid-2">
            <label class="grid gap-1 text-sm font-semibold">NCM (8 dígitos)
                <input class="ui-input" name="ncm" inputmode="numeric" maxlength="10" value="{{ $value('ncm', $defaultNcm) }}" placeholder="{{ $suggestedFiscal['ncm'] ?? 'Ex.: 07051100' }}" list="br-ncm-presets">
            </label>
            <label class="grid gap-1 text-sm font-semibold">CEST (7 dígitos, opcional)
                <input class="ui-input" name="cest" inputmode="numeric" maxlength="9" value="{{ $value('cest', $defaultCest) }}" placeholder="{{ $suggestedFiscal['cest'] ?? 'Opcional' }}">
            </label>
            <label class="grid gap-1 text-sm font-semibold">CFOP padrão
                <select class="ui-input" name="cfop" data-campo-select data-campo-label="CFOP padrão">
                    <option value="">Definir na emissão</option>
                    @foreach($cfopPresets as $code => $label)
                        <option value="{{ $code }}" @selected($value('cfop', $defaultCfop) === $code)>{{ $label }}</option>
                    @endforeach
                </select>
            </label>
            <label class="grid gap-1 text-sm font-semibold">Origem da mercadoria
                <select class="ui-input" name="fiscal_origin" data-campo-select data-campo-label="Origem fiscal">
                    @foreach($originPresets as $code => $label)
                        <option value="{{ $code }}" @selected((string) $value('fiscal_origin', $defaultOrigin) === (string) $code)>{{ $label }}</option>
                    @endforeach
                </select>
            </label>
            <label class="grid gap-1 text-sm font-semibold">GTIN / EAN (código de barras)
                <input class="ui-input" name="gtin" maxlength="14" value="{{ $value('gtin', $product?->gtin ?? null) }}" placeholder="SEM GTIN">
            </label>
            <label class="grid gap-1 text-sm font-semibold">Unidade tributável (uTrib)
                <input class="ui-input" name="unit_taxable" maxlength="6" value="{{ $value('unit_taxable', $product?->unit_taxable ?? null) }}" placeholder="Até 6 car. (ex: KG)">
            </label>
        </div>
        <small style="color:var(--ui-color-text-secondary);font-size:.73rem" data-fiscal-hint>
            @if(!empty($suggestedFiscal['ncm']))
                @if(in_array($suggestedFiscal['source'] ?? null, ['classification', 'global'], true))
                    Sugestão do catálogo Sinorb: NCM <strong>{{ $suggestedFiscal['ncm'] }}</strong>@if(!empty($suggestedFiscal['label'])) ({{ $suggestedFiscal['label'] }})@endif. Você pode editar qualquer código individualmente neste produto.
                @else
                    Sugestão de referência: NCM <strong>{{ $suggestedFiscal['ncm'] }}</strong>@if(!empty($suggestedFiscal['label'])) ({{ $suggestedFiscal['label'] }})@endif. Você pode editar individualmente e confirmar com a contabilidade antes de emitir nota.
                @endif
            @else
                Opcional. Preencha para agilizar conferências de notas fiscais (NF-e / NFC-e) e relatórios.
            @endif
        </small>
    </div>

    <label class="flex items-center gap-2 text-sm font-semibold sm:col-span-2">
        <input type="hidden" name="status" value="0">
        <input type="checkbox" name="status" value="1" @checked($value('status', $product?->status ?? true))> Produto ativo para vendas e entregas
    </label>

    <div class="sm:col-span-2 flex justify-end gap-2">
        <button class="ui-btn ui-btn--primary"><i class="ph ph-check" aria-hidden="true"></i> Salvar produto</button>
    </div>
</form>

@once
@php
    $fiscalPresetsJson = collect($ncmPresets)
        ->map(static function (array $preset): array {
            return [
                'keys' => $preset['keys'],
                'ncm' => $preset['ncm'],
                'cest' => $preset['cest'],
                'cfop' => $preset['cfop'],
                'unit' => $preset['unit'],
                'label' => $preset['label'],
                'priority' => (int) ($preset['priority'] ?? 1),
            ];
        })
        ->values()
        ->all();
@endphp
<datalist id="br-ncm-presets">
    @foreach($ncmPresets as $preset)
        <option value="{{ $preset['ncm'] }}">{{ $preset['label'] }}</option>
    @endforeach
</datalist>
@push('scripts')
<script>
(() => {
    const fiscalPresets = @json($fiscalPresetsJson);
    const normalize = (v) => String(v || '').normalize('NFD').replace(/\p{Diacritic}/gu, '').toLowerCase().trim();
    const findFiscal = (name) => {
        const q = normalize(name);
        if (!q) return null;
        let best = null, bestPriority = 0, len = 0;
        for (const p of fiscalPresets) {
            const priority = Number(p.priority || 1);
            for (const k of p.keys) {
                const n = normalize(k);
                if (q.includes(n) && (priority > bestPriority || (priority === bestPriority && n.length > len))) {
                    best = p;
                    bestPriority = priority;
                    len = n.length;
                }
            }
        }
        return best;
    };

    document.addEventListener('change', (event) => {
        const sel = event.target;
        if (!sel?.matches?.('[data-unit-select]')) return;
        const form = sel.closest('[data-product-form]');
        const wrap = form?.querySelector('[data-unit-custom-wrap]');
        if (wrap) wrap.hidden = sel.value !== '__custom__';
    });

    document.addEventListener('click', (event) => {
        const btn = event.target.closest('[data-suggest-fiscal]');
        if (!btn) return;
        const form = btn.closest('[data-product-form]');
        if (!form) return;
        const nameInput = form.querySelector('input[name="name"]');
        let globalMatch = null;
        if (form.dataset.globalFiscal) {
            try {
                const parsed = JSON.parse(form.dataset.globalFiscal);
                if (parsed && parsed.ncm) globalMatch = parsed;
            } catch {
                globalMatch = null;
            }
        }
        const match = globalMatch || findFiscal(nameInput?.value || '');
        const hint = form.querySelector('[data-fiscal-hint]');
        if (!match || !match.ncm) {
            if (hint) hint.textContent = 'Não encontramos sugestão automática para este nome. Você pode digitar o NCM manualmente ou escolher na lista.';
            return;
        }
        const ncmInput = form.querySelector('input[name="ncm"]');
        const cestInput = form.querySelector('input[name="cest"]');
        const cfopSelect = form.querySelector('select[name="cfop"]');
        const originSelect = form.querySelector('select[name="fiscal_origin"]');
        if (ncmInput) ncmInput.value = match.ncm;
        if (cestInput && match.cest) cestInput.value = match.cest;
        if (cfopSelect && match.cfop) {
            cfopSelect.value = match.cfop;
            cfopSelect.dispatchEvent(new Event('change', { bubbles: true }));
        }
        if (originSelect && match.fiscal_origin !== undefined && match.fiscal_origin !== null) {
            originSelect.value = String(match.fiscal_origin);
            originSelect.dispatchEvent(new Event('change', { bubbles: true }));
        }
        if (hint) {
            const originLabel = globalMatch && (globalMatch.source === 'classification' || globalMatch.source === 'global')
                ? 'Sugestão do catálogo Sinorb aplicada: NCM '
                : 'Sugestão aplicada: NCM ';
            const strong = document.createElement('strong');
            strong.textContent = match.ncm;
            const desc = match.label ? ' (' + match.label + ')' : '';
            hint.replaceChildren(
                document.createTextNode(originLabel),
                strong,
                document.createTextNode(desc + '. Você pode editar qualquer código individualmente e confirmar com a contabilidade antes de emitir nota.')
            );
        }
    });
})();
</script>
@endpush
@endonce
