@extends('layouts.campo')

@section('title', 'Histórico de Vendas PDV')
@section('page-title', 'Histórico de Vendas')
@section('user-role', 'PDV')

@php $bentoNavigation = \App\Support\PortalNavigation::make('cashier', 'history', request()->route('tenant')); @endphp

@section('content')
<style>
    .pdv-history-shell {
        display: grid;
        grid-column: 1 / -1;
        gap: .9rem;
        width: 100%;
    }
    .pdv-filter-card {
        position: relative;
        overflow: hidden;
        padding: 1rem;
        border: 1px solid var(--ui-color-border);
        border-radius: var(--ui-radius-card, 18px);
        background: var(--ui-color-surface);
        box-shadow: var(--ui-shadow-sm);
    }
    .pdv-filter-card::before {
        content: "";
        position: absolute;
        inset: 0 0 auto;
        height: 3px;
        background: var(--theme-gradient-accent-bar, var(--ui-color-primary));
    }
    .filters-bar {
        display: flex;
        flex-wrap: wrap;
        gap: 0.7rem;
        align-items: center;
    }
    .filters-bar > * {
        min-width: 0;
    }
    .pdv-filters-head {
        display: none;
    }
    .pdv-filters-body {
        display: contents;
    }
    .filter-input {
        min-height: 44px;
        padding: 0.5rem 0.75rem;
        border: 1px solid var(--ui-color-border-strong, var(--ui-color-border));
        border-radius: var(--ui-radius-control, 12px);
        font-size: 0.85rem;
        background: var(--ui-color-surface);
        color: var(--ui-color-text);
    }
    .filter-input:focus {
        outline: none;
        border-color: var(--ui-color-primary);
    }
    .sale-card {
        background: var(--ui-color-surface);
        border: 1px solid var(--ui-color-border);
        border-radius: var(--ui-radius-card, 18px);
        padding: 1rem 1.1rem;
        margin-bottom: 0.75rem;
        box-shadow: var(--ui-shadow-xs, none);
    }
    .sale-card-header {
        display: flex;
        justify-content: space-between;
        align-items: center;
        gap: .6rem;
        margin-bottom: 0.5rem;
    }
    .sale-code {
        font-weight: 800;
        font-size: 0.95rem;
        color: var(--ui-color-text);
    }
    .sale-items-list {
        font-size: 0.83rem;
        color: var(--ui-color-text-secondary);
        margin-bottom: 0.55rem;
        line-height: 1.5;
    }
    .sale-footer {
        display: flex;
        flex-wrap: wrap;
        justify-content: space-between;
        align-items: center;
        gap: .5rem;
        font-size: 0.82rem;
    }
    .sale-total {
        font-weight: 820;
        font-size: 1.12rem;
        font-variant-numeric: tabular-nums;
        color: var(--ui-color-primary);
    }
    .badge-completed {
        background: var(--ui-color-success-soft);
        color: var(--ui-color-success-strong, var(--ui-color-success));
        border: 1px solid var(--ui-color-success-border, transparent);
    }
    .badge-cancelled {
        background: var(--ui-color-danger-soft);
        color: var(--ui-color-danger-strong, var(--ui-color-danger));
        border: 1px solid var(--ui-color-danger-border, transparent);
    }
    .badge-fiado {
        background: var(--ui-color-warning-soft);
        color: var(--ui-color-warning-strong, var(--ui-color-warning));
        border: 1px solid var(--ui-color-warning-border, transparent);
    }
    @media (max-width: 767px) {
        .pdv-history-shell { padding-bottom: calc(6.5rem + env(safe-area-inset-bottom)); }
        .pdv-filters-head { display: flex; align-items: center; justify-content: space-between; gap: .6rem; width: 100%; }
        .pdv-filters-head strong { font-size: .92rem; color: var(--ui-color-text); }
        .pdv-filter-card.is-filters-open .pdv-filters-body {
            display: grid;
            grid-template-columns: 1fr;
            gap: .65rem;
            padding-top: .75rem;
            border-top: 1px solid var(--ui-color-border);
        }
    }
</style>

<div class="pdv-history-shell">
<!-- Filters -->
<div class="pdv-filter-card" data-mobile-filters>
    <div class="pdv-filters-head">
        <strong>Filtrar vendas</strong>
        <button type="button" class="sgc-filter-toggle-btn sgc-filter-toggle-only-mobile" data-mobile-filters-toggle aria-expanded="false">
            <i class="ph ph-sliders-horizontal" aria-hidden="true"></i>
            <span>Filtros</span>
            <span class="sgc-filter-count" data-mobile-filters-count hidden>0</span>
            <i class="ph ph-caret-down" aria-hidden="true"></i>
        </button>
    </div>
    <form method="GET" class="filters-bar">
        <div class="pdv-filters-body" data-mobile-filters-body>
            <input type="date" name="date" class="filter-input" value="{{ request('date') }}" placeholder="Data">
            <select name="status" class="filter-input">
                <option value="">Todos Status</option>
                <option value="completed" {{ request('status') === 'completed' ? 'selected' : '' }}>Concluída</option>
                <option value="cancelled" {{ request('status') === 'cancelled' ? 'selected' : '' }}>Cancelada</option>
            </select>
            <label style="display:flex;align-items:center;gap:0.4rem;font-size:0.84rem;cursor:pointer;color:var(--ui-color-text-secondary);">
                <input type="checkbox" name="is_fiado" value="1" {{ request('is_fiado') ? 'checked' : '' }}>
                Apenas Fiado
            </label>
            <button type="submit" class="btn btn-primary" style="min-height:42px;padding:0.5rem 1.05rem;font-size:0.84rem;">Filtrar</button>
            <a href="{{ route('pdv.history', ['tenant' => request()->route('tenant')]) }}" class="btn btn-outline" style="min-height:42px;padding:0.5rem 1rem;font-size:0.84rem;">Limpar</a>
        </div>
    </form>
</div>

<!-- Sales List -->
<div>
    @forelse($sales as $sale)
        <div class="sale-card">
            <div class="sale-card-header">
                <div>
                    <span class="sale-code">{{ $sale->code }}</span>
                    @if($sale->is_fiado)
                        <span class="badge badge-fiado" style="margin-left:0.5rem;">Fiado</span>
                    @endif
                </div>
                <span class="badge {{ $sale->status === 'completed' ? 'badge-completed' : 'badge-cancelled' }}">
                    {{ $sale->status === 'completed' ? 'Concluída' : ($sale->status === 'cancelled' ? 'Cancelada' : 'Aberta') }}
                </span>
            </div>

            <div class="sale-items-list">
                @foreach($sale->items as $item)
                    <x-campo-product-icon :product="$item->product" :size="24" /> {{ $item->product->name ?? 'Produto' }} ({{ rtrim(rtrim(number_format($item->quantity, 3, ',', '.'), '0'), ',') }}x R$ {{ number_format($item->unit_price, 4, ',', '.') }}){{ !$loop->last ? ' · ' : '' }}
                @endforeach
            </div>

            <div class="sale-footer">
                <div>
                    <span style="color:var(--color-text-muted);">
                        {{ $sale->display_name }} · {{ $sale->created_at->format('d/m/Y H:i') }}
                        @if($sale->payments->count())
                            · {{ $sale->payments->pluck('payment_method')->map(fn($m) => ucfirst($m))->join(', ') }}
                        @endif
                    </span>
                </div>
                <span class="sale-total">R$ {{ number_format($sale->total, 2, ',', '.') }}</span>
            </div>

            @if($sale->is_fiado && $sale->status === 'completed')
                @php $remaining = $sale->fiado_remaining; @endphp
                @if($remaining > 0)
                    <div style="margin-top:0.5rem;padding-top:0.5rem;border-top:1px solid var(--color-border);font-size:0.8125rem;color:var(--color-warning);">
                        Saldo devedor: R$ {{ number_format($remaining, 2, ',', '.') }}
                    </div>
                @else
                    <div style="margin-top:0.5rem;padding-top:0.5rem;border-top:1px solid var(--color-border);font-size:0.8125rem;color:var(--color-success);">
                        Fiado quitado
                    </div>
                @endif
            @endif
        </div>
    @empty
        <div style="text-align:center;padding:3rem;color:var(--color-text-muted);">
            Nenhuma venda encontrada.
        </div>
    @endforelse

    <div style="margin-top:1rem;">
        {{ $sales->withQueryString()->links() }}
    </div>
</div>
</div>
@endsection
