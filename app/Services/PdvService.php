<?php

namespace App\Services;

use App\Enums\CashMovementType;
use App\Enums\PaymentMethod;
use App\Enums\StockMovementReason;
use App\Models\BankAccount;
use App\Support\PdvTotals;
use App\Models\CashMovement;
use App\Models\PdvCustomer;
use App\Models\PdvFiadoPayment;
use App\Models\PdvSale;
use App\Models\PdvSaleItem;
use App\Models\PdvSalePayment;
use App\Models\Product;
use App\Models\PriceTable;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

class PdvService
{
    public function __construct(
        private StockService $stockService
    ) {}

    /**
     * Finalizar uma venda PDV completa.
     */
    public function completeSale(array $data, ?int $tenantId = null): PdvSale
    {
        $tenantId = $tenantId ?? session('tenant_id');

        return DB::transaction(function () use ($data, $tenantId) {
            $priceTable = PriceTable::query()->where('tenant_id', $tenantId)->effectiveOn(today()->toDateString())->lockForUpdate()->find($data['price_table_id'] ?? null);
            if (! $priceTable) {
                throw new \InvalidArgumentException('Selecione uma tabela de preços ativa para concluir a venda.');
            }
            if (! PriceTable::query()->where('tenant_id', $tenantId)->effectiveOn(today()->toDateString())->where('is_pdv_default', true)->exists()) {
                throw new \InvalidArgumentException('Configure uma tabela de preços padrão do PDV antes de vender.');
            }

            // O preço é sempre recalculado no servidor, nunca aceito do navegador.
            $items = collect($data['items'])->map(function (array $item) use ($priceTable, $tenantId) {
                $product = Product::where('tenant_id', $tenantId)->where('status', true)->findOrFail($item['product_id']);
                $resolved = app(PricingService::class)->resolveTablePrice($product, $priceTable);
                $price = $resolved['source'] === 'unpriced' ? null : $resolved['sale_price'];
                if ($price === null || bccomp($price, '0', 4) <= 0) throw new \InvalidArgumentException("O produto {$product->name} não possui preço na tabela {$priceTable->name}.");
                $item['unit_price'] = (string) $price;
                return $item;
            })->all();

            $totals = PdvTotals::calculate($items, $data);
            $subtotal = $totals['subtotal'];
            $discountAmount = $totals['discount'];
            $discountPercent = $data['discount_percent'] ?? 0;
            $taxAmount = $totals['tax'];
            $total = $totals['total'];
            $amountPaid = $totals['paid'];
            $changeAmount = $totals['change'];
            $remaining = $totals['remaining'];
            $finalIsFiado = bccomp($remaining, '0', 2) > 0;
            if (!empty($data['pdv_customer_id']) && !PdvCustomer::where('tenant_id', $tenantId)->whereKey($data['pdv_customer_id'])->exists()) {
                throw new \InvalidArgumentException('Cliente inválido para esta organização.');
            }
            if ($finalIsFiado && empty($data['pdv_customer_id']) && empty($data['is_fiado'])) {
                throw new \InvalidArgumentException('Pagamento parcial requer marcar fiado ou selecionar um cliente para crédito.');
            }

            // Criar venda
            $sale = new PdvSale([
                'tenant_id' => $tenantId,
                'code' => PdvSale::generateCode($tenantId),
                'pdv_customer_id' => $data['pdv_customer_id'] ?? null,
                'price_table_id' => $priceTable->id,
                'customer_name' => $data['customer_name'] ?? null,
                'subtotal' => $subtotal,
                'discount_amount' => $discountAmount,
                'discount_percent' => $discountPercent,
                'tax_amount' => $taxAmount,
                'total' => $total,
                'amount_paid' => $amountPaid,
                'change_amount' => $changeAmount,
                'status' => 'completed',
                'is_fiado' => $finalIsFiado,
                'fiado_due_date' => $data['fiado_due_date'] ?? null,
                'interest_rate' => $data['interest_rate'] ?? 0,
                'notes' => $data['notes'] ?? null,
                'created_by' => Auth::id(),
            ]);

            $sale->tenant_id = $tenantId;
            $sale->save();

            // Criar itens e dar baixa no estoque
            foreach (array_values($items) as $index => $item) {
                $product = Product::where('tenant_id', $tenantId)->findOrFail($item['product_id']);
                $lineDiscount = $item['discount'] ?? 0;
                $lineTotal = $totals['lines'][$index];

                $stockMovement = null;

                // Tentar baixar estoque - se não tiver estoque, vende mesmo assim
                if ($product->current_stock > 0) {
                    $qty = min((float) $item['quantity'], (float) $product->current_stock);
                    try {
                        $stockMovement = $this->stockService->exit(
                            $product,
                            $qty,
                            StockMovementReason::VENDA,
                            $sale,
                            ['notes' => "Venda PDV {$sale->code}"]
                        );
                    } catch (\Exception $e) {
                        // Prossegue sem baixa de estoque
                    }
                }

                PdvSaleItem::create([
                    'pdv_sale_id' => $sale->id,
                    'product_id' => $product->id,
                    'quantity' => $item['quantity'],
                    'unit_price' => $item['unit_price'],
                    'discount' => $lineDiscount,
                    'total' => $lineTotal,
                    'stock_movement_id' => $stockMovement?->id,
                ]);
            }

            // Registrar pagamentos informados (podem ser parciais)
            if (!empty($data['payments'])) {
                $this->registerPayments($sale, $data['payments'], $tenantId);
            }

            // Atualizar saldo devedor do cliente (fiado) apenas para o saldo remanescente
            if ($finalIsFiado && $sale->pdv_customer_id && $remaining > 0) {
                PdvCustomer::where('id', $sale->pdv_customer_id)
                    ->increment('credit_balance', $remaining);
            }

            return $sale;
        });
    }

    /**
     * Registrar pagamentos de uma venda.
     */
    private function registerPayments(PdvSale $sale, array $payments, int $tenantId): void
    {
        $defaultAccount = BankAccount::where('tenant_id', $tenantId)
            ->where('is_default', true)
            ->first();

        $unallocated = (string) $sale->total;
        foreach ($payments as $p) {
            $method = $p['payment_method'];
            $amount = PdvTotals::money($p['amount']);
            if ($amount <= 0) continue;

            // Não registrar valor acima do total (troco não é receita)
            $effectiveAmount = bccomp($amount, $unallocated, 2) > 0 ? $unallocated : $amount;
            $unallocated = bcsub($unallocated, $effectiveAmount, 2);

            $cashMovement = null;
            if ($defaultAccount && bccomp($effectiveAmount, '0', 2) > 0) {
                $cashMovement = CashMovement::create([
                    'tenant_id' => $tenantId,
                    'type' => CashMovementType::INCOME,
                    'amount' => $effectiveAmount,
                    'description' => "Venda PDV {$sale->code}",
                    'movement_date' => now()->toDateString(),
                    'bank_account_id' => $defaultAccount->id,
                    'reference_type' => PdvSale::class,
                    'reference_id' => $sale->id,
                    'payment_method' => PaymentMethod::from($method),
                    'created_by' => Auth::id(),
                ]);
            }

            PdvSalePayment::create([
                'pdv_sale_id' => $sale->id,
                'payment_method' => $method,
                'amount' => $amount,
                'cash_movement_id' => $cashMovement?->id,
            ]);
        }
    }

    /**
     * Cancelar uma venda PDV.
     */
    public function cancelSale(PdvSale $sale, string $reason = ''): void
    {
        DB::transaction(function () use ($sale, $reason) {
            // Reverter estoque
            foreach ($sale->items()->with('stockMovement')->get() as $item) {
                if ($item->stockMovement) {
                    $this->stockService->reverse(
                        $item->stockMovement,
                        "Cancelamento venda {$sale->code}"
                    );
                }
            }

            // Cancelar movimentações de caixa (soft delete)
            foreach ($sale->payments()->with('cashMovement')->get() as $payment) {
                if ($payment->cashMovement) {
                    $payment->cashMovement->delete();
                }
            }

            // Reverter saldo fiado do cliente
            if ($sale->is_fiado && $sale->pdv_customer_id) {
                $remaining = $sale->fiado_remaining;
                if ($remaining > 0) {
                    PdvCustomer::where('id', $sale->pdv_customer_id)
                        ->decrement('credit_balance', $remaining);
                }
            }

            $sale->update([
                'status' => 'cancelled',
                'cancelled_by' => Auth::id(),
                'cancelled_at' => now(),
                'cancellation_reason' => $reason,
            ]);
        });
    }

    /**
     * Registrar um ou mais pagamentos de fiado em uma única transação.
     *
     * @param  array<array{method: string, amount: string|float}>  $payments
     */
    public function payFiadoMultiple(PdvSale $sale, array $payments, ?string $notes = null): array
    {
        $tenantId = session('tenant_id');

        return DB::transaction(function () use ($sale, $payments, $notes, $tenantId) {
            $defaultAccount = BankAccount::where('tenant_id', $tenantId)
                ->where('is_default', true)
                ->first();

            $sale = PdvSale::where('tenant_id', $tenantId)->where('status', 'completed')->lockForUpdate()->findOrFail($sale->id);
            $balance = $sale->fiado_remaining;
            $created = [];

            foreach ($payments as $p) {
                $amount = PdvTotals::money($p['amount']);
                if (bccomp($amount, '0', 2) <= 0 || bccomp($amount, $balance, 2) > 0) {
                    throw new \InvalidArgumentException('Pagamento inválido para o saldo em aberto.');
                }
                $balance = bcsub($balance, $amount, 2);
                $method = (string) $p['method'];

                $payment = new PdvFiadoPayment([
                    'pdv_sale_id' => $sale->id,
                    'tenant_id'   => $tenantId,
                    'amount'      => $amount,
                    'payment_method' => $method,
                    'interest_amount' => 0,
                    'notes'       => $notes,
                    'created_by'  => Auth::id(),
                ]);

                $payment->tenant_id = $tenantId;
                $payment->save();
                $created[] = $payment;

                // Atualizar saldo do cliente
                if ($sale->pdv_customer_id) {
                    PdvCustomer::where('id', $sale->pdv_customer_id)
                        ->decrement('credit_balance', $amount);
                }

                // Movimentação financeira por método
                if ($defaultAccount) {
                    CashMovement::create([
                        'tenant_id'      => $tenantId,
                        'type'           => CashMovementType::INCOME,
                        'amount'         => $amount,
                        'description'    => "Pagamento A Prazo - Venda {$sale->code}",
                        'movement_date'  => now()->toDateString(),
                        'bank_account_id' => $defaultAccount->id,
                        'reference_type' => PdvSale::class,
                        'reference_id'   => $sale->id,
                        'payment_method' => PaymentMethod::from($method),
                        'created_by'     => Auth::id(),
                    ]);
                }
            }

            return $created;
        });
    }

    /**
     * Registrar pagamento de fiado (legado — mantido para compatibilidade).
     */
    public function payFiado(PdvSale $sale, string|float $amount, string $method, ?string $notes = null): PdvFiadoPayment
    {
        return $this->payFiadoMultiple($sale, [['method' => $method, 'amount' => $amount]], $notes)[0];
    }

    /**
     * Buscar produtos para o PDV (otimizado).
     */
    public function searchProducts(string $query, int $tenantId, int $limit = 20): \Illuminate\Support\Collection
    {
        return $this->productsForPriceTable($tenantId, null, $query, $limit);
    }

    public function productsForPriceTable(int $tenantId, ?int $priceTableId, string $query = '', int $limit = 100): \Illuminate\Support\Collection
    {
        if (! $priceTableId) {
            $defaults = $this->pdvPriceTables($tenantId)->where('is_pdv_default', true);
            if ($defaults->count() !== 1) return collect();
            $priceTableId = $defaults->first()->id;
        }
        return app(PricingService::class)->productsForTable($tenantId, $priceTableId)
            ->where('price_table_items.sale_price', '>', 0)
            ->where(function ($q) use ($query) {
                $q->where('products.name', 'like', "%{$query}%")
                  ->orWhere('products.sku', 'like', "%{$query}%");
            })
            ->select('products.id', 'products.name', 'products.sku', 'products.current_stock', 'products.unit', 'products.icon_key', 'products.global_product_id', 'price_table_items.sale_price')
            ->with('globalProduct:id,icon_key')
            ->orderBy('products.name')
            ->limit($limit)
            ->get()->map(fn (Product $product) => $product->append('icon_url')->makeHidden(['globalProduct', 'global_product_id', 'icon_key']));
    }

    public function pdvPriceTables(int $tenantId): \Illuminate\Support\Collection
    {
        return PriceTable::query()->where('tenant_id', $tenantId)->effectiveOn(today()->toDateString())
            ->orderByDesc('is_pdv_default')->orderBy('name')->get(['id', 'name', 'code', 'is_pdv_default']);
    }

    /** Net receipts at checkout, allocated in the same order as registerPayments(). */
    public function paymentBreakdown(int $tenantId, \DateTimeInterface $from): array
    {
        $payments = DB::table('pdv_sale_payments as p')
            ->join('pdv_sales as s', 'p.pdv_sale_id', '=', 's.id')
            ->where('s.tenant_id', $tenantId)
            ->where('s.status', 'completed')
            ->whereNull('s.deleted_at')
            ->where('s.created_at', '>=', $from)
            ->select('p.payment_method', 'p.amount')
            ->selectRaw('s.amount_paid - COALESCE(SUM(p.amount) OVER (
                PARTITION BY p.pdv_sale_id ORDER BY p.id
                ROWS BETWEEN UNBOUNDED PRECEDING AND 1 PRECEDING
            ), 0) AS available');

        return DB::query()->fromSub($payments, 'payments')
            ->where('available', '>', 0)
            ->groupBy('payment_method')
            ->selectRaw('payment_method, SUM(CASE WHEN amount > available THEN available ELSE amount END) AS total')
            ->orderByDesc('total')
            ->get()->all();
    }

    /**
     * Estatísticas do PDV para o dashboard.
     */
    public function getStats(int $tenantId): array
    {
        $today = today();

        $todaySales = PdvSale::where('tenant_id', $tenantId)
            ->where('status', 'completed')
            ->whereDate('created_at', $today);

        $fiadoPending = PdvSale::where('tenant_id', $tenantId)
            ->where('status', 'completed')
            ->where('is_fiado', true);

        $paidLater = DB::table('pdv_fiado_payments')->selectRaw('pdv_sale_id, SUM(amount) as paid_later')
            ->where('tenant_id', $tenantId)->groupBy('pdv_sale_id');
        $fiadoPending->leftJoinSub($paidLater, 'payments', 'payments.pdv_sale_id', '=', 'pdv_sales.id')
            ->whereRaw('total > amount_paid + COALESCE(payments.paid_later, 0)');
        return [
            'total_today' => PdvTotals::money($todaySales->sum('total')),
            'sales_count' => $todaySales->count(),
            'fiado_pending' => PdvTotals::money($fiadoPending->sum(DB::raw('total - amount_paid - COALESCE(payments.paid_later, 0)'))),
            'fiado_count' => $fiadoPending->count(),
            'products_low_stock' => Product::where('tenant_id', $tenantId)
                ->where('status', true)
                ->whereColumn('current_stock', '<=', 'min_stock')
                ->count(),
        ];
    }
}
