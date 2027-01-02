@extends('layouts.campo')

@section('title', 'Nova Venda')
@section('page-title', 'Nova Venda')
@section('user-role', 'Operador de Caixa')

@php
    $routeTenant = request()->route('tenant');
    $routeSlug = is_string($routeTenant) ? $routeTenant : (is_object($routeTenant) ? ($routeTenant->slug ?? null) : null);
    $tenantSlug = $currentTenant?->slug ?? session('tenant_slug') ?? $routeSlug ?? null;
@endphp

@php $bentoNavigation = \App\Support\PortalNavigation::make('cashier', 'create', $tenantSlug); @endphp

@section('content')
<div class="bento-grid cashier-page">

    @if(session('error'))
    <div class="bento-card col-span-full cashier-error">
        <p class="font-medium">{{ session('error') }}</p>
    </div>
    @endif

    @if($errors->any())
    <div class="bento-card col-span-full cashier-error">
        <ul class="text-sm list-disc pl-6">
            @foreach($errors->all() as $error)
                <li>{{ $error }}</li>
            @endforeach
        </ul>
    </div>
    @endif

    <!-- Carrinho de Vendas -->
    <div class="bento-card col-span-full lg:col-span-8">
        <h2 class="font-bold mb-4 text-xl">🛒 Carrinho de Vendas</h2>

        <form action="{{ $tenantSlug ? route('cashier.store', ['tenant' => $tenantSlug]) : url('/') }}" method="POST" id="sale-form">
            @csrf

            <!-- Adicionar Produto -->
            <div class="cashier-box mb-4">
                <div class="cashier-entry">
                    <div class="ui-field cashier-product">
                        <label class="ui-label" for="add-product-select">Produto</label>
                        <x-campo-product-select /><select data-campo-select id="add-product-select" class="ui-select">
                            <option value="">Selecione...</option>
                            @foreach($products as $product)
                                <option value="{{ $product->id }}" data-product-name="{{ $product->name }}"
                                        data-name="{{ $product->name }}"
                                        data-price="{{ $product->sale_price }}"
                                        data-stock="{{ $product->current_stock }}"
                                        data-unit="{{ $product->unit }}">
                                    {{ $product->name }} — R$ {{ number_format($product->sale_price, 2, ',', '.') }}
                                </option>
                            @endforeach
                        </select>
                    </div>
                    <div class="ui-field">
                        <label class="ui-label" for="add-quantity">Qtd</label>
                        <input type="number" id="add-quantity" class="ui-input" step="0.001" min="0.001" value="1">
                    </div>
                    <div class="ui-field">
                        <label class="ui-label" for="add-price">Preço (R$)</label>
                        <input type="number" id="add-price" class="ui-input" step="0.01" min="0.01">
                    </div>
                    <button type="button" onclick="addToCart()" class="ui-btn ui-btn--primary cashier-add">
                        + Adicionar
                    </button>
                </div>
            </div>

            <!-- Lista de Itens no Carrinho -->
            <div id="cart-items" class="min-h-15">
                <div id="cart-empty" class="text-center p-8 text-ui-secondary text-sm">
                    Nenhum produto adicionado. Selecione um produto acima ou clique na lista ao lado.
                </div>
            </div>

            <!-- Pagamento e Finalização -->
            <div class="cashier-box mt-4">
                <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                    <div class="ui-field">
                        <label class="ui-label" for="payment_method">Forma de Pagamento *</label>
                        <select id="payment_method" name="payment_method" class="ui-select" required>
                            <option value="dinheiro">💵 Dinheiro</option>
                            <option value="pix">📱 PIX</option>
                            <option value="cartao_debito">💳 Cartão Débito</option>
                            <option value="cartao_credito">💳 Cartão Crédito</option>
                            <option value="boleto">📄 Boleto</option>
                            <option value="outro">🔹 Outro</option>
                        </select>
                    </div>
                    <div class="ui-field">
                        <label class="ui-label" for="customer_name">Cliente (opcional)</label>
                        <input type="text" id="customer_name" name="customer_name" class="ui-input" placeholder="Nome do cliente">
                    </div>
                </div>
                <div class="ui-field mt-3">
                    <label class="ui-label" for="sale-notes">Observações</label>
                    <textarea id="sale-notes" name="notes" class="ui-textarea" rows="1" placeholder="Observações..."></textarea>
                </div>
            </div>

            <!-- Total e Botão -->
            <div class="cashier-box cashier-total mt-4">
                <div class="flex justify-between items-center flex-wrap gap-4">
                    <div>
                        <div class="text-sm text-muted">Total (<span id="cart-count">0</span> produto(s))</div>
                        <div id="cart-total" class="text-2xl font-bold cx-text-success tabular-nums">R$ 0,00</div>
                    </div>
                    <button type="submit" id="btn-submit" class="ui-btn ui-btn--primary ui-btn--lg" disabled>
                        ✅ Confirmar Venda
                    </button>
                </div>
            </div>
        </form>
    </div>

    <!-- Produtos - Seleção Rápida -->
    <div class="bento-card col-span-full lg:col-span-4">
        <h2 class="font-bold mb-2 text-lg">📋 Produtos</h2>
        <input type="text" id="product-search" class="ui-input mb-3" aria-label="Buscar produto" placeholder="Buscar produto..." oninput="filterProducts()">
        <div class="max-h-[500px] overflow-y-auto" id="product-list">
            @foreach($products as $product)
            <div class="product-item" data-name="{{ strtolower($product->name) }}"
                 onclick="quickAdd({{ $product->id }}, '{{ addslashes($product->name) }}', {{ $product->sale_price }}, {{ $product->current_stock }}, '{{ $product->unit }}')">
                <div class="flex justify-between items-center gap-2">
                    <div>
                        <div class="font-semibold text-sm"><x-campo-product-icon :name="$product->name" :size="26" /> {{ $product->name }}</div>
                        <div class="text-xs text-muted">{{ number_format($product->current_stock, 3, ',', '.') }} {{ $product->unit }}</div>
                    </div>
                    <div class="font-bold text-sm cx-text-success">
                        R$ {{ number_format($product->sale_price, 2, ',', '.') }}
                    </div>
                </div>
            </div>
            @endforeach
        </div>
    </div>
</div>

<script>
let cart = [];
let itemCounter = 0;

document.getElementById('add-product-select').addEventListener('change', function() {
    const opt = this.options[this.selectedIndex];
    if (opt.value) {
        document.getElementById('add-price').value = opt.dataset.price;
        document.getElementById('add-quantity').value = 1;
        document.getElementById('add-quantity').focus();
    }
});

function addToCart() {
    const select = document.getElementById('add-product-select');
    const productId = select.value;
    if (!productId) { alert('Selecione um produto.'); return; }

    const opt = select.options[select.selectedIndex];
    const qty = parseFloat(document.getElementById('add-quantity').value) || 0;
    const price = parseFloat(document.getElementById('add-price').value) || 0;

    if (qty <= 0) { alert('Quantidade deve ser maior que zero.'); return; }
    if (price <= 0) { alert('Preço deve ser maior que zero.'); return; }

    itemCounter++;
    cart.push({
        idx: itemCounter,
        productId: productId,
        name: opt.dataset.name,
        unit: opt.dataset.unit,
        quantity: qty,
        unitPrice: price,
        total: qty * price
    });

    select.value = '';
    document.getElementById('add-quantity').value = 1;
    document.getElementById('add-price').value = '';
    renderCart();
    select.focus();
}

function quickAdd(productId, name, price, stock, unit) {
    if (price <= 0) { alert('Este produto não tem preço de venda definido.'); return; }
    itemCounter++;
    cart.push({ idx: itemCounter, productId: productId, name: name, unit: unit, quantity: 1, unitPrice: price, total: price });
    renderCart();
}

function removeFromCart(idx) {
    cart = cart.filter(i => i.idx !== idx);
    renderCart();
}

function updateCartItem(idx, field, value) {
    const item = cart.find(i => i.idx === idx);
    if (!item) return;
    if (field === 'quantity') item.quantity = parseFloat(value) || 0;
    if (field === 'unitPrice') item.unitPrice = parseFloat(value) || 0;
    item.total = item.quantity * item.unitPrice;
    renderCart();
}

function renderCart() {
    const container = document.getElementById('cart-items');
    const emptyMsg = document.getElementById('cart-empty');

    container.querySelectorAll('.cart-row, input[name^="items"]').forEach(el => el.remove());

    if (cart.length === 0) {
        emptyMsg.style.display = 'block';
        updateTotals();
        return;
    }
    emptyMsg.style.display = 'none';

    cart.forEach((item, i) => {
        // Hidden form inputs
        ['product_id', 'quantity', 'unit_price'].forEach(field => {
            const h = document.createElement('input');
            h.type = 'hidden';
            h.name = 'items[' + i + '][' + field + ']';
            h.value = field === 'product_id' ? item.productId : (field === 'quantity' ? item.quantity : item.unitPrice);
            h.className = 'cart-row';
            container.appendChild(h);
        });

        const row = document.createElement('div');
        row.className = 'cart-row';
        row.innerHTML = '<div><div class="font-semibold text-sm">' + escapeHtml(item.name) + '</div><div class="text-xs text-muted">' + escapeHtml(item.unit) + '</div></div>'
            + '<input type="number" value="' + item.quantity + '" step="0.001" min="0.001" class="ui-input text-center" aria-label="Quantidade" onchange="updateCartItem(' + item.idx + ',\'quantity\',this.value)">'
            + '<input type="number" value="' + item.unitPrice.toFixed(2) + '" step="0.01" min="0.01" class="ui-input text-right" aria-label="Preço unitário" onchange="updateCartItem(' + item.idx + ',\'unitPrice\',this.value)">'
            + '<div class="font-bold text-sm text-right cx-text-success">R$ ' + item.total.toLocaleString('pt-BR',{minimumFractionDigits:2,maximumFractionDigits:2}) + '</div>'
            + '<button type="button" onclick="removeFromCart(' + item.idx + ')" class="ui-btn ui-btn--danger ui-btn--sm" aria-label="Remover produto" title="Remover">✕</button>';
        container.appendChild(row);
    });
    updateTotals();
}

function updateTotals() {
    const total = cart.reduce((s, i) => s + i.total, 0);
    document.getElementById('cart-total').textContent = 'R$ ' + total.toLocaleString('pt-BR',{minimumFractionDigits:2,maximumFractionDigits:2});
    document.getElementById('cart-count').textContent = cart.length;
    const btn = document.getElementById('btn-submit');
    btn.disabled = cart.length === 0;

}

function filterProducts() {
    const q = document.getElementById('product-search').value.toLowerCase();
    document.querySelectorAll('.product-item').forEach(el => {
        el.style.display = el.dataset.name.includes(q) ? '' : 'none';
    });
}

function escapeHtml(t) { const d = document.createElement('div'); d.textContent = t; return d.innerHTML; }

document.addEventListener('DOMContentLoaded', renderCart);
</script>
@endsection

