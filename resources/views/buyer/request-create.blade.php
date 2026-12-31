@extends('layouts.campo')

@section('title', 'Nova Solicitação')
@section('page-title', 'Nova Solicitação')
@section('user-role', $organization->short_name ?: $organization->name)

@php
    $routeTenant = request()->route('tenant');
    $tenantSlug = is_object($routeTenant) ? $routeTenant->slug : $routeTenant;
    $bentoNavigation = \App\Support\PortalNavigation::make('buyer', 'projects', $tenantSlug);
@endphp

@include('buyer._campo')

@section('content')
<x-campo-product-images />
<main class="buyer-page">
    <header class="bp-hero">
        <div class="bp-hero-row">
            <div>
                <a class="bp-btn bp-btn--ghost-hero bp-hero-back" href="{{ route('buyer.projects.show', ['tenant' => $tenantSlug, 'project' => $project]) }}"><i class="ph ph-arrow-left" aria-hidden="true"></i> Voltar ao projeto</a>
                <h1>Nova solicitação de entrega</h1>
                <p>{{ $project->title }} · Selecione a unidade, adicione produtos e confira o total estimado.</p>
            </div>
        </div>
        <div class="bp-hero-kpis">
            <div class="bp-hero-kpi"><span>Itens no pedido</span><strong id="buyer-req-items-count">1</strong></div>
            <div class="bp-hero-kpi"><span>Total estimado</span><strong id="buyer-req-grand-total">R$ 0,00</strong></div>
        </div>
    </header>

    <form method="POST" action="{{ route('buyer.requests.store', ['tenant' => $tenantSlug, 'project' => $project]) }}" id="buyer-request-form" class="bp-workspace-grid">
        @csrf

        <div class="bp-workspace-main">
            <section class="bp-panel">
                @if($errors->any())
                    <div class="bp-alert is-danger">{{ $errors->first() }}</div>
                @endif

                @if($customers->isEmpty())
                    <div class="bp-callout is-warning">
                        <div class="bp-callout-body">
                            <i class="ph-fill ph-warning-circle" aria-hidden="true"></i>
                            <div>
                                <strong>Nenhuma unidade recebedora ativa encontrada</strong>
                                <span>Verifique se existem unidades (clientes/escolas) ativas vinculadas a esta organização compradora e ao projeto.</span>
                            </div>
                        </div>
                    </div>
                @endif

                <div class="bp-grid-2">
                    <label class="bp-field">
                        <span>Unidade de destino</span>
                        <select class="bp-input" id="customer_id" name="customer_id" data-campo-select data-campo-label="Unidade de destino" required>
                            <option value="">Selecione a unidade</option>
                            @foreach($customers as $customer)
                                <option value="{{ $customer->id }}" @selected((string) old('customer_id', $customers->count() === 1 ? $customer->id : '') === (string) $customer->id)>{{ $customer->trade_name ?: $customer->name }}</option>
                            @endforeach
                        </select>
                    </label>
                    <label class="bp-field">
                        <span>Data de referência</span>
                        <input class="bp-input" id="reference_date" type="date" name="reference_date" value="{{ old('reference_date', now()->toDateString()) }}">
                    </label>
                </div>

                <div id="items" class="bp-form-grid"></div>

                <div>
                    <button type="button" class="bp-btn" id="add-item"><i class="ph ph-plus-circle" aria-hidden="true"></i> Adicionar produto</button>
                </div>

                <label class="bp-field">
                    <span>Observações do pedido</span>
                    <textarea class="bp-input" id="notes" name="notes" placeholder="Horário preferencial, local de entrega ou orientações...">{{ old('notes') }}</textarea>
                </label>
            </section>
        </div>

        <aside class="bp-workspace-side bp-sticky-side">
            <section class="bp-panel">
                <div class="bp-panel-head">
                    <h2><i class="ph-fill ph-receipt" aria-hidden="true"></i> Resumo do pedido</h2>
                </div>
                <div class="bp-summary-box">
                    <div class="bp-summary-line">
                        <span>Total estimado</span>
                        <strong id="buyer-req-subtotal-inline">R$ 0,00</strong>
                    </div>
                    <small style="color:var(--bp-muted);font-size:.76rem;line-height:1.4">
                        Os preços unitários são carregados conforme a tabela vigente da unidade selecionada. O valor final é confirmado após a análise das entregas.
                    </small>
                </div>
                <div class="bp-form-grid">
                    <button class="bp-btn bp-btn--primary" type="submit"><i class="ph ph-paper-plane-tilt" aria-hidden="true"></i> Enviar solicitação</button>
                    <a class="bp-btn" href="{{ route('buyer.projects.show', ['tenant' => $tenantSlug, 'project' => $project]) }}">Cancelar</a>
                </div>
            </section>
        </aside>
    </form>
</main>
@endsection

@push('scripts')
<script>
(() => {
    const productsByCustomer = @json($productsByCustomer);
    const customerSelect = document.getElementById('customer_id');
    const itemsHost = document.getElementById('items');
    const addButton = document.getElementById('add-item');
    const countEl = document.getElementById('buyer-req-items-count');
    const grandTotalEl = document.getElementById('buyer-req-grand-total');
    const inlineTotalEl = document.getElementById('buyer-req-subtotal-inline');
    const money = (v) => Number(v || 0).toLocaleString('pt-BR', { style: 'currency', currency: 'BRL' });

    let nextIndex = 0;

    function getProducts() {
        return productsByCustomer[customerSelect.value] || [];
    }

    function fillProductSelect(select, preserveValue = '') {
        const products = getProducts();
        select.replaceChildren(new Option(customerSelect.value ? 'Selecione o produto' : 'Escolha a unidade primeiro', ''));
        for (const p of products) {
            const opt = new Option(`${p.name} · ${p.unit || 'un'} (${money(p.unit_price)})`, p.id);
            opt.dataset.productName = p.name;
            if (p.icon_url) opt.dataset.iconUrl = p.icon_url;
            opt.dataset.unitPrice = String(p.unit_price || 0);
            opt.dataset.unit = p.unit || 'un';
            select.add(opt);
        }
        if (preserveValue) select.value = preserveValue;
        window.SgcCustomControls?.sync?.(select);
    }

    function recalc() {
        let total = 0;
        const rows = [...itemsHost.querySelectorAll('.request-item')];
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
        if (countEl) countEl.textContent = String(rows.length);
        if (grandTotalEl) grandTotalEl.textContent = money(total);
        if (inlineTotalEl) inlineTotalEl.textContent = money(total);
    }

    function createRow() {
        const idx = nextIndex++;
        const row = document.createElement('div');
        row.className = 'request-item bp-req-row';
        row.innerHTML = `
            <div class="bp-req-row-fields">
                <label class="bp-field"><span>Produto</span>
                    <select class="bp-input product-select" name="items[${idx}][product_id]" data-campo-select data-campo-label="Produto" required></select>
                </label>
                <label class="bp-field"><span>Quantidade</span>
                    <input class="bp-input qty-input" type="number" step="0.001" min="0.001" inputmode="decimal" name="items[${idx}][quantity]" placeholder="0,000" required>
                </label>
            </div>
            <div class="bp-req-row-foot">
                <span data-line-meta>Selecione um produto para ver o preço</span>
                <div style="display:flex;align-items:center;gap:.65rem">
                    <strong data-line-total style="color:var(--bp-text);font-variant-numeric:tabular-nums">R$ 0,00</strong>
                    <button type="button" class="bp-btn bp-btn--danger bp-btn--sm" data-remove-item><i class="ph ph-trash" aria-hidden="true"></i> Remover</button>
                </div>
            </div>
            <input type="hidden" class="item-customer" name="items[${idx}][customer_id]" value="${customerSelect.value}">
        `;
        const sel = row.querySelector('.product-select');
        fillProductSelect(sel);
        sel.addEventListener('change', recalc);
        row.querySelector('.qty-input').addEventListener('input', recalc);
        row.querySelector('[data-remove-item]').addEventListener('click', () => {
            if (itemsHost.querySelectorAll('.request-item').length <= 1) return;
            row.remove();
            recalc();
        });
        itemsHost.appendChild(row);
        recalc();
    }

    customerSelect.addEventListener('change', () => {
        itemsHost.querySelectorAll('.item-customer').forEach((input) => input.value = customerSelect.value);
        itemsHost.querySelectorAll('.product-select').forEach((sel) => fillProductSelect(sel, ''));
        recalc();
    });
    addButton.addEventListener('click', createRow);
    createRow();
    if (customerSelect.value) {
        window.SgcCustomControls?.sync?.(customerSelect);
        itemsHost.querySelectorAll('.product-select').forEach((sel) => window.SgcCustomControls?.sync?.(sel));
    }
})();
</script>
@endpush
