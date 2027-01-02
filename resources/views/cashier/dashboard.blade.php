@extends('layouts.campo')

@section('title', 'Caixa - Vendas Rápidas')
@section('page-title', 'Caixa')
@section('user-role', 'Operador de Caixa')

@php
    $routeTenant = request()->route('tenant');
    $routeSlug = is_string($routeTenant) ? $routeTenant : (is_object($routeTenant) ? ($routeTenant->slug ?? null) : null);
    $tenantSlug = $currentTenant?->slug ?? session('tenant_slug') ?? $routeSlug ?? null;
@endphp

@php $bentoNavigation = \App\Support\PortalNavigation::make('cashier', 'dashboard', $tenantSlug); @endphp

@section('content')
<div class="bento-grid cashier-page">

    @if(session('error'))
    <div class="bento-card col-span-full cashier-error">
        <p class="font-medium">❌ {{ session('error') }}</p>
    </div>
    @endif

    <!-- Stats -->
    <div class="bento-card col-span-3">
        <div class="stat-card">
            <div class="stat-icon primary">💰</div>
            <div class="stat-label">Total Hoje</div>
            <div class="stat-value">R$ {{ number_format($stats['total_today'], 2, ',', '.') }}</div>
        </div>
    </div>

    <div class="bento-card col-span-3">
        <div class="stat-card">
            <div class="stat-icon secondary">🛒</div>
            <div class="stat-label">Vendas Hoje</div>
            <div class="stat-value">{{ $stats['sales_count'] }}</div>
        </div>
    </div>

    <div class="bento-card col-span-3">
        <div class="stat-card">
            <div class="stat-icon warning">⏳</div>
            <div class="stat-label">Pendentes</div>
            <div class="stat-value">{{ $stats['pending_count'] }}</div>
        </div>
    </div>

    <div class="bento-card col-span-3">
        <div class="stat-card">
            <div class="stat-icon danger">📦</div>
            <div class="stat-label">Estoque Baixo</div>
            <div class="stat-value">{{ $stats['products_low_stock'] }}</div>
        </div>
    </div>

    <!-- Ação Principal -->
    <div class="bento-card col-span-full lg:col-span-4">
        <h2 class="font-bold mb-4 text-xl">⚡ Ação Rápida</h2>
        <a href="{{ $tenantSlug ? route('cashier.create', ['tenant' => $tenantSlug]) : url('/') }}" class="ui-btn ui-btn--primary w-full justify-center ui-btn--lg">
            � Nova Venda
        </a>

        <div class="mt-6 pt-6 border-t border-ui-border">
            <a href="{{ $tenantSlug ? route('cashier.history', ['tenant' => $tenantSlug]) : url('/') }}" class="ui-btn ui-btn--ghost w-full justify-center">
                📋 Ver Histórico Completo
            </a>
        </div>
    </div>

    <!-- Vendas Pendentes -->
    <div class="bento-card col-span-full lg:col-span-8">
        <h2 class="font-bold mb-4 text-xl">
            ⏳ Vendas Pendentes
        </h2>

        @if($pendingSales->count() > 0)
        <div class="table-container">
            <table class="table">
                <thead>
                    <tr>
                        <th>#</th>
                        <th>Produto</th>
                        <th>Qtd</th>
                        <th>Total</th>
                        <th>Pagamento</th>
                        <th>Ações</th>
                    </tr>
                </thead>
                <tbody>
                @foreach($pendingSales as $sale)
                    <tr>
                        <td class="font-semibold">{{ $sale->id }}</td>
                        <td><x-campo-product-icon :name="$sale->product->name ?? null" :size="26" /> {{ $sale->product->name ?? '-' }}</td>
                        <td>{{ number_format($sale->quantity, 3, ',', '.') }} {{ $sale->product->unit ?? '' }}</td>
                        <td class="font-bold">R$ {{ number_format($sale->quantity * $sale->unit_price, 2, ',', '.') }}</td>
                        <td>
                            <span class="badge badge-info">
                                {{ match($sale->payment_method) {
                                    'dinheiro' => '💵 Dinheiro',
                                    'pix' => '📱 PIX',
                                    'cartao_debito' => '💳 Débito',
                                    'cartao_credito' => '💳 Crédito',
                                    'boleto' => '📄 Boleto',
                                    default => '🔹 Outro',
                                } }}
                            </span>
                        </td>
                        <td class="flex gap-2 flex-wrap">
                            <a href="{{ $tenantSlug ? route('cashier.confirm', ['tenant' => $tenantSlug, 'sale' => $sale->id]) : url('/') }}" class="ui-btn ui-btn--primary ui-btn--sm">
                                ✅ Confirmar
                            </a>
                            <form action="{{ $tenantSlug ? route('cashier.cancel', ['tenant' => $tenantSlug, 'sale' => $sale->id]) : url('/') }}" method="POST" data-campo-confirm="Tem certeza que deseja cancelar?" onsubmit="return !!window.campoConfirm || confirm(this.dataset.campoConfirm)">
                                @csrf
                                <button type="submit" class="ui-btn ui-btn--sm ui-btn--danger">
                                    ❌ Cancelar
                                </button>
                            </form>
                        </td>
                    </tr>
                @endforeach
                </tbody>
            </table>
        </div>
        @else
            <div class="text-center p-8">
                <p class="text-ui-secondary">Nenhuma venda pendente</p>
            </div>
        @endif
    </div>

    <!-- Vendas Confirmadas Hoje -->
    @if($todaySales->count() > 0)
    <div class="bento-card col-span-full">
        <h2 class="font-bold mb-4 text-xl">
            ✅ Vendas Confirmadas Hoje ({{ $todaySales->count() }})
        </h2>
        <div class="table-container">
            <table class="table">
                <thead>
                    <tr>
                        <th>#</th>
                        <th>Produto</th>
                        <th>Qtd</th>
                        <th>Preço/Un</th>
                        <th>Total</th>
                        <th>Pagamento</th>
                    </tr>
                </thead>
                <tbody>
                @foreach($todaySales as $sale)
                    <tr>
                        <td>{{ $sale->id }}</td>
                        <td><x-campo-product-icon :name="$sale->product->name ?? null" :size="26" /> {{ $sale->product->name ?? '-' }}</td>
                        <td>{{ number_format($sale->quantity, 3, ',', '.') }} {{ $sale->product->unit ?? '' }}</td>
                        <td>R$ {{ number_format($sale->unit_price, 2, ',', '.') }}</td>
                        <td class="font-bold cx-text-success">R$ {{ number_format($sale->quantity * $sale->unit_price, 2, ',', '.') }}</td>
                        <td>
                            {{ match($sale->payment_method) {
                                'dinheiro' => '💵 Dinheiro',
                                'pix' => '📱 PIX',
                                'cartao_debito' => '💳 Débito',
                                'cartao_credito' => '💳 Crédito',
                                'boleto' => '📄 Boleto',
                                default => '🔹 Outro',
                            } }}
                        </td>
                    </tr>
                @endforeach
                </tbody>
                <tfoot>
                    <tr class="font-bold bg-ui-soft">
                        <td colspan="4" class="text-right">Total do Dia:</td>
                        <td class="cx-text-success">R$ {{ number_format($stats['total_today'], 2, ',', '.') }}</td>
                        <td></td>
                    </tr>
                </tfoot>
            </table>
        </div>
    </div>
    @endif

    <!-- Produtos Disponíveis (Referência Rápida) -->
    <div class="bento-card col-span-full">
        <h2 class="font-bold mb-4 text-xl">📦 Produtos com Estoque</h2>
        <div class="cashier-stock">
            @foreach($products->take(12) as $product)
            <div class="cashier-box">
                <div class="font-semibold mb-1"><x-campo-product-icon :name="$product->name" :size="26" /> {{ $product->name }}</div>
                <div class="text-xs text-muted">Estoque: {{ number_format($product->current_stock, 3, ',', '.') }} {{ $product->unit }}</div>
                <div class="mt-2 flex justify-between items-center gap-2">
                    <span class="font-bold cx-text-success">R$ {{ number_format($product->sale_price, 2, ',', '.') }}</span>
                    @if($product->isLowStock())
                        <span class="badge badge-danger">Baixo</span>
                    @endif
                </div>
            </div>
            @endforeach
        </div>
    </div>
</div>
@endsection

