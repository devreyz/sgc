<x-filament-panels::page>
    @php
        $sale = $this->record;
        $statusClass = match($sale->status) {
            'completed' => 'admin-icon-success',
            'cancelled' => 'admin-icon-danger',
            default => 'admin-icon-warning',
        };
        $statusLabel = match($sale->status) {
            'completed' => 'Concluída',
            'cancelled' => 'Cancelada',
            default => 'Aberta',
        };
    @endphp

    <style>
        .pdv-view-grid { display: grid; grid-template-columns: minmax(0, 2fr) minmax(0, 1fr); gap: 1.5rem; }
        @media (max-width: 900px) { .pdv-view-grid { grid-template-columns: 1fr; } }
        .pdv-card {
            background: var(--ui-color-surface, var(--fi-bg, white));
            border: 1px solid var(--ui-color-border, rgb(var(--gray-200)));
            border-radius: 0.75rem;
            padding: 1.5rem;
        }
        .pdv-card-title {
            font-size: 0.875rem;
            font-weight: 600;
            text-transform: uppercase;
            letter-spacing: 0.05em;
            color: var(--ui-color-text-secondary, rgb(var(--gray-500)));
            margin-bottom: 1rem;
            padding-bottom: 0.5rem;
            border-bottom: 1px solid var(--ui-color-border, rgb(var(--gray-100)));
        }
        .pdv-meta-grid { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 0.75rem; }
        .pdv-meta-item label { font-size: 0.75rem; color: var(--ui-color-text-secondary, rgb(var(--gray-500))); }
        .pdv-meta-item span { font-size: 0.95rem; font-weight: 500; display: block; }
        .pdv-status-badge {
            display: inline-flex;
            align-items: center;
            gap: 0.25rem;
            padding: 0.25rem 0.75rem;
            border-radius: 9999px;
            font-size: 0.8rem;
            font-weight: 600;
            }
        .pdv-card { min-width: 0; overflow-wrap: anywhere; }
        .pdv-items-table { width: 100%; border-collapse: collapse; }
        .pdv-items-table th {
            text-align: left;
            font-size: 0.75rem;
            font-weight: 600;
            color: var(--ui-color-text-secondary, rgb(var(--gray-500)));
            padding: 0.5rem 0.75rem;
            border-bottom: 1px solid var(--ui-color-border, rgb(var(--gray-200)));
        }
        .pdv-items-table td {
            padding: 0.625rem 0.75rem;
            border-bottom: 1px solid var(--ui-color-border, rgb(var(--gray-100)));
            font-size: 0.875rem;
        }
        .pdv-items-table tr:last-child td { border-bottom: none; }
        .pdv-totals { margin-top: 1rem; }
        .pdv-total-row { display: flex; justify-content: space-between; padding: 0.375rem 0; font-size: 0.875rem; }
        .pdv-total-row.grand { font-weight: 700; font-size: 1.1rem; border-top: 2px solid var(--ui-color-border, rgb(var(--gray-200))); margin-top: 0.5rem; padding-top: 0.75rem; }
        .pdv-total-row.discount { color: var(--ui-color-success-strong, #177c43); }
        .pdv-payment-row {
            display: flex;
            align-items: center;
            justify-content: space-between;
            padding: 0.625rem 0.75rem;
            border-radius: 0.5rem;
            background: var(--ui-color-surface-soft, rgb(var(--gray-50)));
            margin-bottom: 0.5rem;
        }
        .pdv-fiado-box {
            background: var(--ui-color-warning-soft, #fffbeb);
            border: 1px solid #fde68a;
            border-radius: 0.75rem;
            padding: 1.25rem;
            margin-top: 1rem;
        }
        .dark .pdv-fiado-box { background: rgba(251,191,36,0.05); border-color: rgba(251,191,36,0.2); }
        .pdv-fiado-title { color: #92400e; font-weight: 600; font-size: 0.875rem; margin-bottom: 0.5rem; }
        .dark .pdv-fiado-title { color: #fcd34d; }
        .pdv-fiado-hist-row {
            display: flex;
            justify-content: space-between;
            font-size: 0.8rem;
            padding: 0.4rem 0;
            border-bottom: 1px dashed #fde68a;
        }
        .pdv-fiado-hist-row:last-child { border-bottom: none; }
        .pdv-cancel-box {
            background: var(--ui-color-danger-soft, #fef2f2);
            border: 1px solid #fecaca;
            border-radius: 0.75rem;
            padding: 1.25rem;
            margin-top: 1rem;
        }
        .dark .pdv-cancel-box { background: rgba(239,68,68,0.05); border-color: rgba(239,68,68,0.2); }
    </style>
    @include('filament.pages.partials.pdv-theme')

    <div class="pdv-view-grid">
        {{-- Coluna esquerda: principais informações --}}
        <div>
            {{-- Cabeçalho da venda --}}
            <div class="pdv-card mb-6">
                <div class="flex items-center justify-between flex-wrap gap-2">
                    <div>
                        <div class="text-xl font-bold">{{ $sale->code }}</div>
                        <div class="text-sm admin-muted">{{ $sale->created_at->format('d/m/Y \à\s H:i') }}</div>
                    </div>
                    <span class="pdv-status-badge {{ $statusClass }}">{{ $statusLabel }}</span>
                </div>

                <div class="pdv-meta-grid mt-4">
                    <div class="pdv-meta-item">
                        <label>Cliente</label>
                        <span>{{ $sale->display_name }}</span>
                    </div>
                    <div class="pdv-meta-item">
                        <label>Operador</label>
                        <span>{{ $sale->creator?->name ?? '—' }}</span>
                    </div>
                    @if($sale->customer?->phone)
                    <div class="pdv-meta-item">
                        <label>Telefone</label>
                        <span>{{ $sale->customer->phone }}</span>
                    </div>
                    @endif
                    @if($sale->notes)
                    <div class="pdv-meta-item col-span-full">
                        <label>Observações</label>
                        <span>{{ $sale->notes }}</span>
                    </div>
                    @endif
                </div>
            </div>

            {{-- Itens da venda --}}
            <div class="pdv-card mb-6">
                <div class="pdv-card-title">Itens da Venda</div>
                <div class="overflow-x-auto">
                <table class="pdv-items-table">
                    <thead>
                        <tr>
                            <th>Produto</th>
                            <th class="text-right">Qtd</th>
                            <th class="text-right">Preço</th>
                            <th class="text-right">Desconto</th>
                            <th class="text-right">Total</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach($sale->items as $item)
                        <tr>
                            <td>
                                <div class="font-medium">{{ $item->product?->name ?? 'Produto removido' }}</div>
                                @if($item->product?->sku)
                                <div class="text-xs admin-muted">{{ $item->product->sku }}</div>
                                @endif
                            </td>
                            <td class="text-right">{{ rtrim(rtrim(number_format($item->quantity, 3, ',', '.'), '0'), ',') }} {{ $item->product?->unit }}</td>
                            <td class="text-right">R$ {{ number_format($item->unit_price, 4, ',', '.') }}</td>
                            <td class="text-right">{{ $item->discount > 0 ? '- R$ '.number_format($item->discount, 2, ',', '.') : '—' }}</td>
                            <td class="text-right font-semibold">R$ {{ number_format($item->total, 2, ',', '.') }}</td>
                        </tr>
                        @endforeach
                    </tbody>
                </table>
                </div>

                <div class="pdv-totals">
                    <div class="pdv-total-row">
                        <span>Subtotal</span>
                        <span>R$ {{ number_format($sale->subtotal, 2, ',', '.') }}</span>
                    </div>
                    @if($sale->discount_amount > 0)
                    <div class="pdv-total-row discount">
                        <span>Desconto {{ $sale->discount_percent > 0 ? '('.$sale->discount_percent.'%)' : '' }}</span>
                        <span>- R$ {{ number_format($sale->discount_amount, 2, ',', '.') }}</span>
                    </div>
                    @endif
                    @if($sale->tax_amount > 0)
                    <div class="pdv-total-row">
                        <span>Acréscimo</span>
                        <span>+ R$ {{ number_format($sale->tax_amount, 2, ',', '.') }}</span>
                    </div>
                    @endif
                    <div class="pdv-total-row grand">
                        <span>Total</span>
                        <span class="admin-success">R$ {{ number_format($sale->total, 2, ',', '.') }}</span>
                    </div>
                    @if($sale->change_amount > 0)
                    <div class="pdv-total-row admin-muted">
                        <span>Troco</span>
                        <span>R$ {{ number_format($sale->change_amount, 2, ',', '.') }}</span>
                    </div>
                    @endif
                </div>
            </div>

            {{-- Fiado pendente --}}
            @if($sale->is_fiado)
            <div class="pdv-fiado-box">
                <div class="pdv-fiado-title">⏰ Venda no Fiado</div>
                <div class="flex justify-between text-sm mb-3 flex-wrap gap-2">
                    <span>Vencimento: <strong>{{ $sale->fiado_due_date?->format('d/m/Y') ?? 'Não definido' }}</strong></span>
                    <span>Restante: <strong class="admin-danger">R$ {{ number_format($sale->fiado_remaining, 2, ',', '.') }}</strong></span>
                </div>
                @if($sale->fiadoPayments->count() > 0)
                <div class="mt-2">
                    <div class="text-xs font-semibold admin-muted mb-2">HISTÓRICO DE PAGAMENTOS</div>
                    @foreach($sale->fiadoPayments as $fp)
                    <div class="pdv-fiado-hist-row">
                        <span>{{ $fp->created_at->format('d/m/Y H:i') }} — {{ ucfirst($fp->payment_method) }}</span>
                        <span>+ R$ {{ number_format($fp->amount, 2, ',', '.') }}</span>
                    </div>
                    @endforeach
                </div>
                @endif
            </div>
            @endif

            {{-- Cancelamento --}}
            @if($sale->status === 'cancelled')
            <div class="pdv-cancel-box">
                <div class="font-semibold admin-danger mb-2">❌ Venda Cancelada</div>
                <div class="text-sm">
                    <div>Cancelado em: {{ $sale->cancelled_at?->format('d/m/Y H:i') }}</div>
                    <div>Por: {{ $sale->cancelledByUser?->name ?? '—' }}</div>
                    @if($sale->cancellation_reason)
                    <div class="mt-2">Motivo: {{ $sale->cancellation_reason }}</div>
                    @endif
                </div>
            </div>
            @endif
        </div>

        {{-- Coluna direita: pagamentos + resumo --}}
        <div>
            {{-- Resumo financeiro --}}
            <div class="pdv-card mb-6">
                <div class="pdv-card-title">Resumo Financeiro</div>
                <div class="text-center py-4">
                    <div class="text-3xl font-extrabold admin-success">
                        R$ {{ number_format($sale->total, 2, ',', '.') }}
                    </div>
                    <div class="text-sm admin-muted">Total da venda</div>
                </div>
                <div class="border-t border-gray-200 dark:border-gray-700 mt-3 pt-3">
                    <div class="pdv-total-row">
                        <span class="admin-muted">Pago</span>
                        <span class="admin-success font-semibold">R$ {{ number_format($sale->amount_paid, 2, ',', '.') }}</span>
                    </div>
                    @if($sale->is_fiado && $sale->fiado_remaining > 0)
                    <div class="pdv-total-row">
                        <span class="admin-muted">Pendente (fiado)</span>
                        <span class="admin-warning font-semibold">R$ {{ number_format($sale->fiado_remaining, 2, ',', '.') }}</span>
                    </div>
                    @endif
                </div>
            </div>

            {{-- Formas de pagamento --}}
            @if($sale->payments->count() > 0)
            <div class="pdv-card mb-6">
                <div class="pdv-card-title">Pagamentos</div>
                @foreach($sale->payments as $payment)
                <div class="pdv-payment-row">
                    <div class="flex items-center gap-2">
                        <x-heroicon-o-banknotes class="w-4 h-4 text-gray-400"/>
                        <span class="text-sm">{{ ucfirst($payment->payment_method) }}</span>
                    </div>
                    <span class="font-semibold text-sm">R$ {{ number_format($payment->amount, 2, ',', '.') }}</span>
                </div>
                @endforeach
                @if($sale->change_amount > 0)
                <div class="text-sm admin-muted text-right mt-1">
                    Troco: R$ {{ number_format($sale->change_amount, 2, ',', '.') }}
                </div>
                @endif
            </div>
            @endif

            {{-- Itens count summary --}}
            <div class="pdv-card">
                <div class="pdv-card-title">Resumo</div>
                <div class="pdv-total-row">
                    <span class="admin-muted">Total de itens</span>
                    <span class="font-semibold">{{ $sale->items->count() }}</span>
                </div>
                <div class="pdv-total-row">
                    <span class="admin-muted">Qtd total</span>
                    <span class="font-semibold">{{ number_format($sale->items->sum('quantity'), 3, ',', '.') }}</span>
                </div>
                <div class="pdv-total-row">
                    <span class="admin-muted">Formas de pgto</span>
                    <span class="font-semibold">{{ $sale->payments->count() }}</span>
                </div>
            </div>
        </div>
    </div>
</x-filament-panels::page>
