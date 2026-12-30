<?php

namespace App\Services;

use App\Models\Customer;
use App\Models\Product;
use App\Models\SalesProject;

/**
 * Resolve a tabela por contrato, projeto, cliente e padrão da organização, nessa ordem.
 * O PDV escolhe a tabela explicitamente. Uma referência inválida encerra a resolução.
 * Preços unitários têm quatro casas e os cálculos internos usam escala oito.
 */
class PricingService
{
    /** Escala interna para cálculos BCMath. */
    private const SCALE = 8;

    /**
     * Resolve o preço correto de um produto com base na prioridade.
     *
     * @return array{sale_price: string, cost_price: string|null, source: string, price_table_id: int|null, unit: string|null, valid_from: string|null, valid_until: string|null}
     */
    public function resolvePrice(
        Product $product,
        ?Customer $customer = null,
        ?SalesProject $project = null,
        ?string $date = null
    ): array {
        $date ??= today()->toDateString();
        $tenantId = (int) $product->tenant_id;
        if (($customer && (int) $customer->tenant_id !== $tenantId)
            || ($project && (int) $project->tenant_id !== $tenantId)) {
            return $this->missing($product, 'tenant_mismatch');
        }

        $context = $this->contextTable($tenantId, $customer, $project);
        if (! $context) {
            return $this->missing($product, 'no_table');
        }

        [$tableId, $scope] = $context;
        $table = \App\Models\PriceTable::where('tenant_id', $tenantId)->find($tableId);
        if (! $table) {
            return array_replace($this->missing($product, 'invalid_table'), ['scope' => $scope]);
        }

        return array_replace($this->resolveTablePrice($product, $table, $date, $scope), ['scope' => $scope]);
    }

    /** The first explicitly configured context wins; an invalid/missing item never silently switches price lists. */
    public function contextTable(int $tenantId, ?Customer $customer = null, ?SalesProject $project = null): ?array
    {
        if (($customer && (int) $customer->tenant_id !== $tenantId) || ($project && (int) $project->tenant_id !== $tenantId)) {
            return null;
        }
        if ($project?->contract_price_table_id) return [(int) $project->contract_price_table_id, 'contract'];
        if ($project?->price_table_id) return [(int) $project->price_table_id, 'project'];
        if ($customer?->price_table_id) return [(int) $customer->price_table_id, 'customer'];
        $default = \App\Models\Tenant::whereKey($tenantId)->value('default_price_table_id');
        return $default ? [(int) $default, 'default'] : null;
    }

    public function resolveTablePrice(Product $product, \App\Models\PriceTable $table, ?string $date = null, string $scope = 'explicit'): array
    {
        $date ??= today()->toDateString();
        if ((int) $table->tenant_id !== (int) $product->tenant_id || ! $table->isEffectiveOn($date)) {
            return $this->missing($product, 'invalid_or_expired_table');
        }
        $item = $table->items()->where('product_id', $product->id)->first();
        if (! $item) return $this->missing($product, 'missing_item');
        if (\Illuminate\Support\Facades\Schema::hasColumn('price_table_items', 'active') && $item->active === false) {
            return $this->missing($product, 'inactive_item');
        }
        if ($item->unit_snapshot !== null && $item->unit_snapshot !== $product->unit) return $this->missing($product, 'unit_mismatch');

        return [
            'sale_price' => (string) $item->sale_price,
            'cost_price' => $item->cost_price !== null ? (string) $item->cost_price : null,
            'source' => 'price_table', 'scope' => $scope, 'price_table_id' => $table->id,
            'price_table_item_id' => $item->id, 'unit' => $product->unit,
            'valid_from' => $table->valid_from?->toDateString(), 'valid_until' => $table->valid_until?->toDateString(),
            'reason' => null,
        ];
    }

    public function productsForTable(int $tenantId, int $tableId, ?string $date = null): \Illuminate\Database\Eloquent\Builder
    {
        $hasActive = \Illuminate\Support\Facades\Schema::hasColumn('price_table_items', 'active');

        return Product::query()->join('price_table_items', function ($join) use ($tableId, $hasActive) {
            $join->on('price_table_items.product_id', '=', 'products.id')
                ->where('price_table_items.price_table_id', $tableId)->whereNull('price_table_items.deleted_at');
            if ($hasActive) {
                $join->where('price_table_items.active', true);
            }
        })->where('products.tenant_id', $tenantId)->where('products.status', true)
            ->where(fn ($query) => $query->whereNull('price_table_items.unit_snapshot')->orWhereColumn('price_table_items.unit_snapshot', 'products.unit'))
            ->whereExists(function ($query) use ($tenantId, $date) {
                $query->selectRaw('1')->from('price_tables')->whereColumn('price_tables.id', 'price_table_items.price_table_id')
                    ->where('price_tables.tenant_id', $tenantId)->where('price_tables.active', true)->whereNull('price_tables.deleted_at')
                    ->where(fn ($q) => $q->whereNull('valid_from')->orWhere('valid_from', '<=', $date ?? today()->toDateString()))
                    ->where(fn ($q) => $q->whereNull('valid_until')->orWhere('valid_until', '>=', $date ?? today()->toDateString()));
            });
    }

    private function missing(Product $product, string $reason): array
    {
        return ['sale_price' => '0', 'cost_price' => null, 'source' => 'unpriced', 'scope' => null,
            'price_table_id' => null, 'price_table_item_id' => null, 'unit' => $product->unit,
            'valid_from' => null, 'valid_until' => null, 'reason' => $reason];
    }

    /**
     * Calcula todos os valores de uma entrega usando BCMath.
     *
     * Todos os valores retornados são strings com precisão completa.
     * Arredondamento para exibição deve ser feito apenas na camada de apresentação.
     *
     * @return array{
     *   unit_price: string,
     *   cost_price_used: string,
     *   admin_fee_percentage: string,
     *   gross_value: string,
     *   admin_fee_amount: string,
     *   net_value: string,
     * }
     */
    public function calculateDeliveryValues(
        string $quantity,
        string $salePrice,
        string $adminFeePercentage,
        ?string $costPriceFallback = null
    ): array {
        $grossValue = bcmul($quantity, $salePrice, self::SCALE);
        $feeAmount  = bcmul($grossValue, bcdiv($adminFeePercentage, '100', self::SCALE), self::SCALE);
        $netValue   = bcsub($grossValue, $feeAmount, self::SCALE);

        if (bccomp($adminFeePercentage, '0', self::SCALE) > 0) {
            // Com taxa: cost = sale - (sale * taxa/100)
            $taxPerUnit     = bcmul($salePrice, bcdiv($adminFeePercentage, '100', self::SCALE), self::SCALE);
            $costPriceUsed  = bcsub($salePrice, $taxPerUnit, self::SCALE);
        } else {
            // Sem taxa: usa cost_price de fallback ou sale_price
            $costPriceUsed = $costPriceFallback ?? $salePrice;
        }

        return [
            'unit_price'           => $salePrice,
            'cost_price_used'      => $costPriceUsed,
            'admin_fee_percentage' => $adminFeePercentage,
            'gross_value'          => $grossValue,
            'admin_fee_amount'     => $feeAmount,
            'net_value'            => $netValue,
        ];
    }

    /**
     * Resolve preço e calcula valores de entrega em uma única chamada.
     * Retorna também price_source e price_table_id para rastreabilidade.
     */
    public function resolveAndCalculate(
        Product $product,
        string $quantity,
        string $adminFeePercentage,
        ?Customer $customer = null,
        ?SalesProject $project = null
    ): array {
        $pricing = $this->resolvePrice($product, $customer, $project);

        $values = $this->calculateDeliveryValues(
            $quantity,
            $pricing['sale_price'],
            $adminFeePercentage,
            $pricing['cost_price']
        );

        $values['price_source']   = $pricing['source'];
        $values['price_table_id'] = $pricing['price_table_id'];

        return $values;
    }

    // ──────────────────────────────────────────────────────────────
    // Helpers de exibição
    // ──────────────────────────────────────────────────────────────

    /**
     * Label legível da fonte de preço.
     */
    public static function priceSourceLabel(string $source): string
    {
        return match ($source) {
            'price_table' => 'Tabela de preços',
            'unpriced'    => 'Sem preço configurado',
            default       => $source,
        };
    }

    /**
     * Arredonda para exibição (2 casas) — usar APENAS em views/PDFs.
     */
    public static function display(string|float|null $value, int $decimals = 2): string
    {
        if ($value === null) {
            return '0.00';
        }

        return number_format((float) $value, $decimals, '.', '');
    }

    /**
     * Formata para exibição em Real brasileiro.
     */
    public static function brl(string|float|null $value): string
    {
        return 'R$ ' . number_format((float) ($value ?? 0), 2, ',', '.');
    }

    /**
     * Verifica se a soma visual dos itens difere do total exato
     * após arredondamento individual.
     *
     * @param array $items  Array de arrays com chaves: gross, admin_fee, net
     * @param array $totals Array com chaves: gross_value, admin_fee, net_value (totais exatos)
     * @return bool true se há divergência de arredondamento
     */
    public static function hasRoundingDivergence(array $items, array $totals): bool
    {
        $visualGross = '0';
        $visualFee   = '0';
        $visualNet   = '0';

        foreach ($items as $item) {
            $visualGross = bcadd($visualGross, number_format((float) ($item['gross'] ?? 0), 2, '.', ''), 4);
            $visualFee   = bcadd($visualFee, number_format((float) ($item['admin_fee'] ?? 0), 2, '.', ''), 4);
            $visualNet   = bcadd($visualNet, number_format((float) ($item['net'] ?? 0), 2, '.', ''), 4);
        }

        $totalGross = number_format((float) ($totals['gross_value'] ?? 0), 2, '.', '');
        $totalFee   = number_format((float) ($totals['admin_fee'] ?? 0), 2, '.', '');
        $totalNet   = number_format((float) ($totals['net_value'] ?? 0), 2, '.', '');

        return bccomp($visualGross, $totalGross, 2) !== 0
            || bccomp($visualFee, $totalFee, 2) !== 0
            || bccomp($visualNet, $totalNet, 2) !== 0;
    }

    /**
     * Mensagem padrão de aviso de arredondamento.
     */
    public static function roundingDisclaimer(): string
    {
        return 'A soma visual dos itens pode apresentar diferença de alguns centavos devido ao arredondamento individual. O total geral é calculado com base nos valores exatos.';
    }
}
