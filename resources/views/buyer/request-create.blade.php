@extends('layouts.campo')

@section('title', 'Nova Solicitação')
@section('page-title', 'Nova Solicitação')
@section('user-role', $organization->short_name ?: $organization->name)

@php
    $routeTenant = request()->route('tenant');
    $tenantSlug = is_object($routeTenant) ? $routeTenant->slug : $routeTenant;
    $bentoNavigation = \App\Support\PortalNavigation::make('buyer', 'projects', $tenantSlug);
    $customersPayload = $customers->map(fn ($c) => [
        'id' => (int) $c->id,
        'name' => $c->trade_name ?: $c->name,
        'subtitle' => ($c->trade_name && $c->name && $c->trade_name !== $c->name) ? $c->name : ($c->city ?: 'Unidade recebedora'),
    ])->values();
@endphp

@include('buyer._campo')

@push('styles')
<style>
.br-mode-switch {
    display: grid;
    grid-template-columns: repeat(2, minmax(0, 1fr));
    gap: .55rem;
}
.br-mode-option {
    position: relative;
    display: flex;
    align-items: flex-start;
    gap: .65rem;
    padding: .85rem .95rem;
    border: 1.5px solid var(--cx-border);
    border-radius: 15px;
    background: var(--cx-surface);
    color: var(--cx-text);
    cursor: pointer;
    transition: border-color .15s ease, background-color .15s ease;
}
.br-mode-option:hover {
    border-color: var(--cx-primary-border);
    background: var(--cx-soft);
}
.br-mode-option input[type="radio"] {
    position: absolute;
    opacity: 0;
    pointer-events: none;
}
.br-mode-option.is-active {
    border-color: var(--ui-color-primary, #173c2e);
    background: color-mix(in srgb, var(--theme-emerald-soft, #e7f0e7) 68%, var(--cx-surface));
    box-shadow: 0 0 0 2px color-mix(in srgb, var(--ui-color-primary, #173c2e) 14%, transparent);
}
.br-mode-icon {
    display: grid;
    place-items: center;
    width: 38px;
    height: 38px;
    flex: 0 0 38px;
    border-radius: 11px;
    background: var(--cx-soft);
    color: var(--cx-primary);
    font-size: 1.18rem;
}
.br-mode-option.is-active .br-mode-icon {
    background: var(--ui-color-primary, #173c2e);
    color: #fff;
}
.br-mode-copy strong {
    display: block;
    font-size: .88rem;
    font-weight: 800;
    color: var(--cx-text);
}
.br-mode-copy small {
    display: block;
    font-size: .75rem;
    line-height: 1.35;
    color: var(--cx-secondary);
    margin-top: .14rem;
}
.br-unit-grid {
    display: grid;
    grid-template-columns: repeat(auto-fill, minmax(min(100%, 220px), 1fr));
    gap: .55rem;
    max-height: 290px;
    overflow-y: auto;
    padding: 2px;
}
.br-unit-card {
    position: relative;
    display: flex;
    align-items: center;
    gap: .6rem;
    padding: .72rem .82rem;
    border: 1.5px solid var(--cx-border);
    border-radius: 13px;
    background: var(--cx-surface);
    color: var(--cx-text);
    cursor: pointer;
    transition: border-color .14s ease, background-color .14s ease;
    min-width: 0;
}
.br-unit-card:hover {
    border-color: var(--cx-primary-border);
}
.br-unit-card.is-selected {
    border-color: var(--ui-color-primary, #173c2e);
    background: color-mix(in srgb, var(--theme-emerald-soft, #e7f0e7) 65%, var(--cx-surface));
}
.br-unit-card input[type="checkbox"] {
    width: 17px;
    height: 17px;
    flex: 0 0 17px;
    accent-color: var(--ui-color-primary, #173c2e);
    margin: 0;
}
.br-unit-card-copy {
    min-width: 0;
    flex: 1 1 auto;
}
.br-unit-card-copy strong {
    display: block;
    font-size: .83rem;
    font-weight: 760;
    overflow: hidden;
    text-overflow: ellipsis;
    white-space: nowrap;
}
.br-unit-card-copy small {
    display: block;
    font-size: .72rem;
    color: var(--cx-secondary);
    overflow: hidden;
    text-overflow: ellipsis;
    white-space: nowrap;
}
.br-unit-block {
    display: grid;
    gap: .7rem;
    padding: .95rem;
    border: 1px solid var(--cx-border);
    border-radius: 16px;
    background: var(--cx-soft);
}
.br-unit-block-head {
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    justify-content: space-between;
    gap: .55rem;
}
.br-unit-block-head strong {
    display: inline-flex;
    align-items: center;
    gap: .4rem;
    font-size: .92rem;
    font-weight: 800;
    color: var(--cx-text);
}
@media (max-width: 640px) {
    .br-mode-switch {
        grid-template-columns: 1fr;
    }
}
</style>
@endpush

@section('content')
<x-campo-product-images />
<main class="cx-page buyer-page">
    <x-campo.hero
        :back-url="route('buyer.projects.show', ['tenant' => $tenantSlug, 'project' => $project])"
        back-label="Voltar ao projeto"
        eyebrow="Solicitação de compras"
        eyebrow-icon="clipboard-text"
        title="Nova solicitação de entrega"
        :subtitle="$project->title.' · Selecione uma ou várias unidades e escolha entre pedido agrupado ou individual por unidade.'"
    />

    <form method="POST" action="{{ route('buyer.requests.store', ['tenant' => $tenantSlug, 'project' => $project]) }}" id="buyer-request-form" class="cx-workspace">
        @csrf
        <input type="hidden" name="request_mode" id="request_mode_input" value="{{ old('request_mode', 'grouped') }}">

        <div class="cx-workspace-main">
            @if($errors->any())
                <div class="cx-alert cx-tone-danger" role="alert">
                    <i class="ph-duotone ph-warning-circle" aria-hidden="true"></i>
                    <span>{{ $errors->first() }}</span>
                </div>
            @endif

            @if($customers->isEmpty())
                <x-campo.callout
                    icon="warning-circle"
                    tone="warning"
                    title="Nenhuma unidade recebedora ativa encontrada"
                    text="Verifique se existem unidades (clientes/escolas) ativas vinculadas a esta organização compradora e ao projeto."
                />
            @endif

            {{-- PASSO 1: SELEÇÃO DE UNIDADES --}}
            <x-campo.card
                title="1. Selecione as unidades"
                subtitle="Marque uma ou mais escolas/unidades que receberão os produtos desta solicitação."
                icon="buildings"
                tone="emerald"
            >
                <x-slot:actions>
                    <div style="display:flex;gap:.4rem;flex-wrap:wrap">
                        <button type="button" class="cx-btn cx-btn--sm" id="br-select-all">Selecionar todas</button>
                        <button type="button" class="cx-btn cx-btn--sm" id="br-clear-all">Limpar</button>
                    </div>
                </x-slot:actions>

                @if($customers->count() > 4)
                    <label class="cx-field">
                        <span class="sr-only">Buscar unidade</span>
                        <input class="cx-input" type="search" id="br-unit-search" placeholder="Filtrar unidades pelo nome...">
                    </label>
                @endif

                <div class="br-unit-grid" id="br-unit-grid">
                    @foreach($customersPayload as $u)
                        @php
                            $oldCustomerIds = collect((array) old('customer_ids', $customers->count() === 1 ? [$u['id']] : []))->map('intval');
                            $isChecked = $customers->count() === 1 || $oldCustomerIds->contains($u['id']);
                        @endphp
                        <label class="br-unit-card {{ $isChecked ? 'is-selected' : '' }}" data-unit-card data-unit-name="{{ mb_strtolower($u['name'].' '.$u['subtitle']) }}">
                            <input
                                type="checkbox"
                                name="customer_ids[]"
                                value="{{ $u['id'] }}"
                                data-unit-checkbox
                                @checked($isChecked)
                            >
                            <div class="br-unit-card-copy">
                                <strong>{{ $u['name'] }}</strong>
                                <small>{{ $u['subtitle'] }}</small>
                            </div>
                        </label>
                    @endforeach
                </div>
            </x-campo.card>

            {{-- PASSO 2: MODALIDADE DO PEDIDO --}}
            <x-campo.card
                title="2. Como deseja montar o pedido?"
                subtitle="Escolha somar tudo em um pedido consolidado ou detalhar as quantidades para cada unidade."
                icon="squares-four"
                tone="info"
            >
                <div class="br-mode-switch" role="radiogroup" aria-label="Modalidade do pedido">
                    <label class="br-mode-option is-active" data-mode-option="grouped">
                        <input type="radio" name="_mode_ui" value="grouped" checked>
                        <span class="br-mode-icon" aria-hidden="true"><i class="ph-duotone ph-stack"></i></span>
                        <span class="br-mode-copy">
                            <strong>Pedido agrupado</strong>
                            <small>Informe o total somado de cada produto para todas as unidades selecionadas.</small>
                        </span>
                    </label>
                    <label class="br-mode-option" data-mode-option="individual">
                        <input type="radio" name="_mode_ui" value="individual">
                        <span class="br-mode-icon" aria-hidden="true"><i class="ph-duotone ph-list-bullets"></i></span>
                        <span class="br-mode-copy">
                            <strong>Individual por unidade</strong>
                            <small>Defina produtos e quantidades separados para cada unidade em uma única solicitação.</small>
                        </span>
                    </label>
                </div>

                <div class="cx-grid-2">
                    <label class="cx-field">
                        <span>Data de referência</span>
                        <input class="cx-input" id="reference_date" type="date" name="reference_date" value="{{ old('reference_date', now()->toDateString()) }}">
                    </label>
                    <label class="cx-field">
                        <span>Observações gerais (opcional)</span>
                        <input class="cx-input" id="notes" type="text" name="notes" maxlength="2000" value="{{ old('notes') }}" placeholder="Horário preferencial, orientações de entrega...">
                    </label>
                </div>
            </x-campo.card>

            {{-- PASSO 3: ITENS --}}
            <x-campo.card
                title="3. Produtos e quantidades"
                subtitle="Adicione os itens desejados. Os preços seguem a tabela vigente do projeto."
                icon="package"
                tone="success"
            >
                <div id="br-items-workspace" style="display:grid;gap:.85rem"></div>
            </x-campo.card>
        </div>

        <aside class="cx-workspace-side cx-sticky">
            <x-campo.card title="Resumo da solicitação" icon="receipt" tone="emerald">
                <div class="bp-summary-box">
                    <div class="bp-summary-line">
                        <span>Modalidade</span>
                        <strong id="br-sum-mode" style="font-size:.86rem">Agrupado</strong>
                    </div>
                    <div class="bp-summary-line">
                        <span>Unidades selecionadas</span>
                        <strong id="br-sum-units">0</strong>
                    </div>
                    <div class="bp-summary-line">
                        <span>Total de itens</span>
                        <strong id="br-sum-items">0</strong>
                    </div>
                    <div class="bp-summary-line" style="padding-top:.45rem;border-top:1px solid var(--cx-border)">
                        <span>Total estimado</span>
                        <strong id="br-sum-total">R$ 0,00</strong>
                    </div>
                </div>

                <p style="font-size:.77rem;color:var(--cx-secondary);line-height:1.45">
                    Os valores são estimados com base na tabela de preços vigente. O faturamento final é emitido após a conferência das entregas.
                </p>

                <div style="display:grid;gap:.5rem">
                    <button class="cx-btn cx-btn--primary cx-btn--block" type="submit" id="br-submit-btn">
                        <i class="ph ph-paper-plane-tilt" aria-hidden="true"></i>
                        <span>Enviar solicitação</span>
                    </button>
                    <a class="cx-btn cx-btn--block" href="{{ route('buyer.projects.show', ['tenant' => $tenantSlug, 'project' => $project]) }}">Cancelar</a>
                </div>
            </x-campo.card>
        </aside>
    </form>
</main>
@endsection

@push('scripts')
<script>
(() => {
    const productsByCustomer = @json($productsByCustomer);
    const customersMeta = @json($customersPayload);
    const customerMap = Object.fromEntries(customersMeta.map((c) => [String(c.id), c]));

    const form = document.getElementById('buyer-request-form');
    const modeInput = document.getElementById('request_mode_input');
    const workspace = document.getElementById('br-items-workspace');
    const unitSearch = document.getElementById('br-unit-search');
    const sumMode = document.getElementById('br-sum-mode');
    const sumUnits = document.getElementById('br-sum-units');
    const sumItems = document.getElementById('br-sum-items');
    const sumTotal = document.getElementById('br-sum-total');
    const submitBtn = document.getElementById('br-submit-btn');

    const money = (v) => Number(v || 0).toLocaleString('pt-BR', { style: 'currency', currency: 'BRL' });

    let mode = modeInput.value === 'individual' ? 'individual' : 'grouped';
    let nextRowIndex = 0;

    const getSelectedUnitIds = () =>
        [...document.querySelectorAll('[data-unit-checkbox]:checked')].map((cb) => String(cb.value));

    const getMergedProducts = (unitIds) => {
        const seen = new Map();
        for (const cid of unitIds) {
            const list = productsByCustomer[cid] || [];
            for (const p of list) {
                const key = String(p.id);
                if (!seen.has(key) || (Number(seen.get(key).unit_price || 0) <= 0 && Number(p.unit_price || 0) > 0)) {
                    seen.set(key, p);
                }
            }
        }
        return [...seen.values()].sort((a, b) => String(a.name).localeCompare(String(b.name), 'pt-BR'));
    };

    const fillSelect = (select, products, preserve = '') => {
        select.replaceChildren(new Option(products.length ? 'Selecione o produto' : 'Sem produtos disponíveis', ''));
        for (const p of products) {
            const opt = new Option(`${p.name} · ${p.unit || 'un'} (${money(p.unit_price)})`, p.id);
            opt.dataset.productName = p.name;
            if (p.icon_url) opt.dataset.iconUrl = p.icon_url;
            opt.dataset.unitPrice = String(p.unit_price || 0);
            opt.dataset.unit = p.unit || 'un';
            select.add(opt);
        }
        if (preserve) select.value = preserve;
        window.SgcCustomControls?.sync?.(select);
    };

    const recalc = () => {
        const unitIds = getSelectedUnitIds();
        const rows = [...workspace.querySelectorAll('[data-req-row]')];
        let total = 0;
        rows.forEach((row) => {
            const sel = row.querySelector('.product-select');
            const qtyInput = row.querySelector('.qty-input');
            const meta = row.querySelector('[data-line-meta]');
            const lineTotalEl = row.querySelector('[data-line-total]');
            const opt = sel?.selectedOptions?.[0];
            const price = Number(opt?.dataset?.unitPrice || 0);
            const qty = Math.max(0, Number(String(qtyInput?.value || '').replace(',', '.')) || 0);
            const sub = price * qty;
            total += sub;
            if (lineTotalEl) lineTotalEl.textContent = money(sub);
            if (meta) {
                meta.textContent = opt && opt.value
                    ? `Unit.: ${money(price)} / ${opt.dataset.unit || 'un'}`
                    : 'Selecione um produto para ver o preço';
            }
        });
        sumMode.textContent = mode === 'grouped' ? 'Agrupado' : 'Individual';
        sumUnits.textContent = String(unitIds.length);
        sumItems.textContent = String(rows.length);
        sumTotal.textContent = money(total);
        submitBtn.disabled = unitIds.length === 0 || rows.length === 0;
    };

    const makeItemRow = (container, customerIdValue, products, initialProductId = '', initialQty = '') => {
        const idx = nextRowIndex++;
        const row = document.createElement('div');
        row.className = 'cx-mcard';
        row.dataset.reqRow = '1';
        row.innerHTML = `
            <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(min(100%,185px),1fr));gap:.65rem;align-items:end">
                <label class="cx-field"><span>Produto</span>
                    <select class="cx-input product-select" name="items[${idx}][product_id]" data-campo-select data-campo-label="Produto" required></select>
                </label>
                <label class="cx-field"><span>Quantidade</span>
                    <input class="cx-input qty-input" type="number" step="0.001" min="0.001" inputmode="decimal" name="items[${idx}][quantity]" value="${initialQty}" placeholder="0,000" required>
                </label>
            </div>
            <div class="cx-mcard-meta" style="align-items:center;justify-content:space-between">
                <span data-line-meta>Selecione um produto para ver o preço</span>
                <div style="display:flex;align-items:center;gap:.65rem">
                    <strong data-line-total style="color:var(--cx-text);font-variant-numeric:tabular-nums">R$ 0,00</strong>
                    <button type="button" class="cx-btn cx-btn--danger cx-btn--sm" data-remove-row><i class="ph ph-trash" aria-hidden="true"></i> Remover</button>
                </div>
            </div>
            <input type="hidden" name="items[${idx}][customer_id]" value="${customerIdValue}">
        `;
        const sel = row.querySelector('.product-select');
        fillSelect(sel, products, initialProductId);
        sel.addEventListener('change', recalc);
        row.querySelector('.qty-input').addEventListener('input', recalc);
        row.querySelector('[data-remove-row]').addEventListener('click', () => {
            if (container.querySelectorAll('[data-req-row]').length <= 1) return;
            row.remove();
            recalc();
        });
        container.appendChild(row);
        recalc();
    };

    const captureSnapshot = () => {
        const snapshot = { grouped: [], byUnit: {} };
        if (mode === 'grouped') {
            snapshot.grouped = [...workspace.querySelectorAll('[data-req-row]')].map((r) => ({
                productId: r.querySelector('.product-select')?.value || '',
                qty: r.querySelector('.qty-input')?.value || '',
            }));
        } else {
            workspace.querySelectorAll('[data-unit-block]').forEach((block) => {
                const cid = block.dataset.unitBlock;
                snapshot.byUnit[cid] = [...block.querySelectorAll('[data-req-row]')].map((r) => ({
                    productId: r.querySelector('.product-select')?.value || '',
                    qty: r.querySelector('.qty-input')?.value || '',
                }));
            });
        }
        return snapshot;
    };

    const renderWorkspace = (preserve = null) => {
        const unitIds = getSelectedUnitIds();
        workspace.replaceChildren();

        if (!unitIds.length) {
            workspace.innerHTML = `<div class="cx-empty"><span class="cx-empty-icon"><i class="ph-duotone ph-buildings"></i></span><strong>Selecione ao menos uma unidade acima</strong><span>Depois de marcar as unidades, os produtos disponíveis aparecerão aqui.</span></div>`;
            recalc();
            return;
        }

        if (mode === 'grouped') {
            const products = getMergedProducts(unitIds);
            const block = document.createElement('div');
            block.className = 'br-unit-block';
            const unitLabels = unitIds.map((id) => customerMap[id]?.name || '').filter(Boolean);
            block.innerHTML = `
                <div class="br-unit-block-head">
                    <strong><i class="ph-duotone ph-stack" aria-hidden="true"></i> Total agrupado (${unitIds.length} unidade${unitIds.length > 1 ? 's' : ''})</strong>
                    <span class="cx-pill cx-tone-emerald">${unitLabels.slice(0, 2).join(', ')}${unitLabels.length > 2 ? ' +' + (unitLabels.length - 2) : ''}</span>
                </div>
                <div data-rows style="display:grid;gap:.65rem"></div>
                <div>
                    <button type="button" class="cx-btn cx-btn--soft cx-btn--sm" data-add-row>
                        <i class="ph ph-plus-circle" aria-hidden="true"></i> Adicionar produto
                    </button>
                </div>
            `;
            const rowsHost = block.querySelector('[data-rows]');
            const saved = preserve?.grouped?.length ? preserve.grouped : [{ productId: '', qty: '' }];
            saved.forEach((item) => makeItemRow(rowsHost, unitIds.length === 1 ? unitIds[0] : '', products, item.productId, item.qty));
            block.querySelector('[data-add-row]').addEventListener('click', () => makeItemRow(rowsHost, unitIds.length === 1 ? unitIds[0] : '', products));
            workspace.appendChild(block);
        } else {
            unitIds.forEach((cid, blockIdx) => {
                const u = customerMap[cid] || { name: `Unidade #${cid}` };
                const products = productsByCustomer[cid] || [];
                const block = document.createElement('div');
                block.className = 'br-unit-block';
                block.dataset.unitBlock = cid;
                block.innerHTML = `
                    <div class="br-unit-block-head">
                        <strong><i class="ph-duotone ph-building-office" aria-hidden="true"></i> ${u.name}</strong>
                        <div style="display:flex;flex-wrap:wrap;gap:.35rem">
                            ${unitIds.length > 1 && blockIdx === 0 ? `<button type="button" class="cx-btn cx-btn--sm" data-copy-to-others><i class="ph ph-copy" aria-hidden="true"></i> Copiar itens para outras unidades</button>` : ''}
                            <button type="button" class="cx-btn cx-btn--soft cx-btn--sm" data-add-row><i class="ph ph-plus-circle" aria-hidden="true"></i> Produto</button>
                        </div>
                    </div>
                    <div data-rows style="display:grid;gap:.65rem"></div>
                `;
                const rowsHost = block.querySelector('[data-rows]');
                const saved = preserve?.byUnit?.[cid]?.length ? preserve.byUnit[cid] : [{ productId: '', qty: '' }];
                saved.forEach((item) => makeItemRow(rowsHost, cid, products, item.productId, item.qty));
                block.querySelector('[data-add-row]').addEventListener('click', () => makeItemRow(rowsHost, cid, products));
                block.querySelector('[data-copy-to-others]')?.addEventListener('click', () => {
                    const sourceItems = [...rowsHost.querySelectorAll('[data-req-row]')].map((r) => ({
                        productId: r.querySelector('.product-select')?.value || '',
                        qty: r.querySelector('.qty-input')?.value || '',
                    })).filter((it) => it.productId);
                    if (!sourceItems.length) return;
                    workspace.querySelectorAll('[data-unit-block]').forEach((otherBlock) => {
                        const otherCid = otherBlock.dataset.unitBlock;
                        if (otherCid === cid) return;
                        const otherHost = otherBlock.querySelector('[data-rows]');
                        const otherProducts = productsByCustomer[otherCid] || [];
                        otherHost.replaceChildren();
                        sourceItems.forEach((it) => makeItemRow(otherHost, otherCid, otherProducts, it.productId, it.qty));
                    });
                    recalc();
                });
                workspace.appendChild(block);
            });
        }
        recalc();
    };

    // Alternar modo agrupado / individual
    document.querySelectorAll('[data-mode-option]').forEach((label) => {
        label.addEventListener('click', () => {
            const nextMode = label.dataset.modeOption;
            if (nextMode === mode) return;
            mode = nextMode;
            modeInput.value = mode;
            document.querySelectorAll('[data-mode-option]').forEach((el) => {
                el.classList.toggle('is-active', el.dataset.modeOption === mode);
                const radio = el.querySelector('input[type="radio"]');
                if (radio) radio.checked = el.dataset.modeOption === mode;
            });
            renderWorkspace();
        });
    });

    // Seleção de unidades
    const syncUnitCards = () => {
        document.querySelectorAll('[data-unit-card]').forEach((card) => {
            const cb = card.querySelector('[data-unit-checkbox]');
            card.classList.toggle('is-selected', !!cb?.checked);
        });
    };

    document.querySelectorAll('[data-unit-checkbox]').forEach((cb) => {
        cb.addEventListener('change', () => {
            const snap = captureSnapshot();
            syncUnitCards();
            renderWorkspace(snap);
        });
    });

    document.getElementById('br-select-all')?.addEventListener('click', () => {
        const snap = captureSnapshot();
        document.querySelectorAll('[data-unit-card]').forEach((card) => {
            if (card.style.display === 'none') return;
            const cb = card.querySelector('[data-unit-checkbox]');
            if (cb) cb.checked = true;
        });
        syncUnitCards();
        renderWorkspace(snap);
    });

    document.getElementById('br-clear-all')?.addEventListener('click', () => {
        document.querySelectorAll('[data-unit-checkbox]').forEach((cb) => { cb.checked = false; });
        syncUnitCards();
        renderWorkspace();
    });

    unitSearch?.addEventListener('input', () => {
        const q = unitSearch.value.trim().toLowerCase();
        document.querySelectorAll('[data-unit-card]').forEach((card) => {
            const name = card.dataset.unitName || '';
            card.style.display = !q || name.includes(q) ? '' : 'none';
        });
    });

    renderWorkspace();
})();
</script>
@endpush
