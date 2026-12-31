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
<main class="cx-page buyer-page">
    <x-campo.hero
        :back-url="route('buyer.projects.show', ['tenant' => $tenantSlug, 'project' => $project])"
        back-label="Voltar ao projeto"
        title="Nova solicitação de entrega"
        :subtitle="$project->title.' · Selecione a unidade, adicione produtos e confira o total estimado.'"
    />

    <x-campo.stat-strip>
        <x-campo.stat label="Itens no pedido" icon="list-plus" tone="info" value="1">
            <span id="buyer-req-items-count" hidden>1</span>
        </x-campo.stat>
        <x-campo.stat label="Total estimado" icon="currency-circle-dollar" tone="success" value="R$ 0,00" />
    </x-campo.stat-strip>

    <form method="POST" action="{{ route('buyer.requests.store', ['tenant' => $tenantSlug, 'project' => $project]) }}" id="buyer-request-form" class="cx-workspace">
        @csrf

        <div class="cx-workspace-main">
            <x-campo.card title="Dados da solicitação" subtitle="Escolha a unidade recebedora, a data e os produtos desejados." icon="clipboard-text" tone="emerald">
                @if($errors->any())
                    <div class="cx-alert cx-tone-danger" role="alert"><i class="ph-duotone ph-warning-circle" aria-hidden="true"></i> {{ $errors->first() }}</div>
                @endif

                @if($customers->isEmpty())
                    <x-campo.callout
                        icon="warning-circle"
                        tone="warning"
                        title="Nenhuma unidade recebedora ativa encontrada"
                        text="Verifique se existem unidades (clientes/escolas) ativas vinculadas a esta organização compradora e ao projeto."
                    />
                @endif

                <div class="cx-grid-2">
                    <label class="cx-field">
                        <span>Unidade de destino</span>
                        <select class="cx-input" id="customer_id" name="customer_id" data-campo-select data-campo-label="Unidade de destino" required>
                            <option value="">Selecione a unidade</option>
                            @foreach($customers as $customer)
                                <option value="{{ $customer->id }}" @selected((string) old('customer_id', $customers->count() === 1 ? $customer->id : '') === (string) $customer->id)>{{ $customer->trade_name ?: $customer->name }}</option>
                            @endforeach
                        </select>
                    </label>
                    <label class="cx-field">
                        <span>Data de referência</span>
                        <input class="cx-input" id="reference_date" type="date" name="reference_date" value="{{ old('reference_date', now()->toDateString()) }}">
                    </label>
                </div>

                <div id="items" style="display:grid;gap:.7rem"></div>

                <div>
                    <button type="button" class="cx-btn cx-btn--soft" id="add-item">
                        <i class="ph ph-plus-circle" aria-hidden="true"></i> Adicionar produto
                    </button>
                </div>

                <label class="cx-field">
                    <span>Observações do pedido</span>
                    <textarea class="cx-input" id="notes" name="notes" placeholder="Horário preferencial, local de entrega ou orientações...">{{ old('notes') }}</textarea>
                </label>
            </x-campo.card>
        </div>

        <aside class="cx-workspace-side cx-sticky">
            <x-campo.card title="Resumo do pedido" icon="receipt" tone="success">
                <div class="bp-summary-box">
                    <div class="bp-summary-line">
                        <span>Itens</span>
                        <strong id="buyer-req-summary-count">1</strong>
                    </div>
                    <div class="bp-summary-line">
                        <span>Total estimado</span>
                        <strong id="buyer-req-subtotal-inline">R$ 0,00</strong>
                    </div>
                </div>
                <p style="font-size:.78rem;color:var(--cx-secondary);line-height:1.45">
                    Os preços unitários são carregados conforme a tabela vigente da unidade selecionada. O valor final é confirmado após a conferência das entregas.
                </p>
                <div style="display:grid;gap:.5rem">
                    <button class="cx-btn cx-btn--primary cx-btn--block" type="submit">
                        <i class="ph ph-paper-plane-tilt" aria-hidden="true"></i> Enviar solicitação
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
    const customerSelect = document.getElementById('customer_id');
    const itemsHost = document.getElementById('items');
    const addButton = document.getElementById('add-item');
    const statValues = document.querySelectorAll('.cx-stat-value');
    const countStat = statValues[0] || null;
    const totalStat = statValues[1] || null;
    const summaryCountEl = document.getElementById('buyer-req-summary-count');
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
        if (countStat) countStat.textContent = String(rows.length);
        if (totalStat) totalStat.textContent = money(total);
        if (summaryCountEl) summaryCountEl.textContent = String(rows.length);
        if (inlineTotalEl) inlineTotalEl.textContent = money(total);
    }

    function createRow() {
        const idx = nextIndex++;
        const row = document.createElement('div');
        row.className = 'request-item cx-mcard';
        row.innerHTML = `
            <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(min(100%,180px),1fr));gap:.65rem;align-items:end">
                <label class="cx-field"><span>Produto</span>
                    <select class="cx-input product-select" name="items[${idx}][product_id]" data-campo-select data-campo-label="Produto" required></select>
                </label>
                <label class="cx-field"><span>Quantidade</span>
                    <input class="cx-input qty-input" type="number" step="0.001" min="0.001" inputmode="decimal" name="items[${idx}][quantity]" placeholder="0,000" required>
                </label>
            </div>
            <div class="cx-mcard-meta" style="align-items:center;justify-content:space-between">
                <span data-line-meta>Selecione um produto para ver o preço</span>
                <div style="display:flex;align-items:center;gap:.65rem">
                    <strong data-line-total style="color:var(--cx-text);font-variant-numeric:tabular-nums">R$ 0,00</strong>
                    <button type="button" class="cx-btn cx-btn--danger cx-btn--sm" data-remove-item><i class="ph ph-trash" aria-hidden="true"></i> Remover</button>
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
