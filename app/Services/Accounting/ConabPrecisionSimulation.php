<?php

declare(strict_types=1);

namespace App\Services\Accounting;

use App\Support\Decimal;
use App\Support\FinancialPrecisionPolicy;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use InvalidArgumentException;

/** Read-only comparison of candidate strategies against a pseudonymized demonstrative. */
final class ConabPrecisionSimulation
{
    public function __construct(private readonly ExternalFinancialReconciliation $reconciliation) {}

    public function run(array $reference): array
    {
        $comparisons = $inputs = $supplierGroups = $productGroups = [];
        $supplierTotals = $reference['supplier_totals'];
        $productTotals = $reference['product_totals'];
        foreach ($reference['rows'] as $row) {
            $supplier = $row['supplier'];
            $product = $row['product'];
            $key = "$supplier/$product";
            if (isset($inputs[$key]) || ! isset($supplierTotals[$supplier], $productTotals[$product])) {
                throw new InvalidArgumentException('Linha duplicada ou sem referência de fornecedor/produto.');
            }

            $quantity = Decimal::of($row['quantity']);
            $price = Decimal::of($row['unit_price']);
            if (! $quantity->isPositive() || ! $price->isPositive()) {
                throw new InvalidArgumentException('Quantidade e preço devem ser positivos na referência.');
            }
            $inputs[$key] = [$quantity, $price];
            $supplierGroups[$supplier][$key] = $quantity->multipliedBy($price);
            $productGroups[$product][$key] = $supplierGroups[$supplier][$key];
            $comparisons['supplier_product'][$key] = [[$key => $inputs[$key]], Decimal::of($row['conab_reported']), Decimal::of($row['sgc_reported'])];
        }
        if ($inputs === [] || count($supplierGroups) !== count($supplierTotals) || count($productGroups) !== count($productTotals)) {
            throw new InvalidArgumentException('A referência precisa conter todas as linhas dos fornecedores e produtos informados.');
        }
        foreach ($supplierGroups as $supplier => $group) {
            $conab = Decimal::of($supplierTotals[$supplier]['conab_reported']);
            $sgc = Decimal::of($supplierTotals[$supplier]['sgc_reported']);
            $comparisons['supplier'][$supplier] = [array_intersect_key($inputs, $group), $conab, $sgc];
        }
        foreach ($productGroups as $product => $group) {
            $comparisons['product'][$product] = [array_intersect_key($inputs, $group), Decimal::of($productTotals[$product]), null];
        }

        foreach ($reference['supplier_accumulated'] as $supplier => $sequence) {
            $prefix = [];
            foreach ($sequence as $product => $reported) {
                $key = "$supplier/$product";
                $prefix[$key] = $inputs[$key] ?? throw new InvalidArgumentException('Linha acumulada sem referência.');
                $comparisons['accumulated'][$key] = [$prefix, Decimal::of($reported), null];
            }
        }
        $prefix = [];
        foreach ($reference['consumer_accumulated'] as $product => $reported) {
            $prefix += array_intersect_key($inputs, $productGroups[$product] ?? throw new InvalidArgumentException('Produto acumulado sem referência.'));
            $comparisons['accumulated']["consumer/$product"] = [$prefix, Decimal::of($reported), null];
        }
        $comparisons['grand_total']['total'] = [$inputs, Decimal::of($reference['grand_total']), null];

        $strategies = [
            'H01_DECIMAL_HALF_UP' => RoundingMode::HalfUp,
            'H02_DECIMAL_HALF_EVEN' => RoundingMode::HalfEven,
            'H03_DECIMAL_HALF_DOWN' => RoundingMode::HalfDown,
            'H04_DECIMAL_TRUNCATION' => RoundingMode::Down,
            'H05_BINARY64_MULTIPLICATION' => RoundingMode::HalfEven,
            'H06_H10_BINARY64_ACCUMULATION_AND_PRINTF' => RoundingMode::HalfEven,
            'H07_BINARY64_GROUP_QUANTITY_FIRST' => RoundingMode::HalfEven,
            'H08_SUM_OF_ROUNDED_ROWS' => RoundingMode::HalfEven,
            'H11_BINARY64_ACCUMULATION_REVERSED' => RoundingMode::HalfEven,
            'H14_NORMALIZE_QUANTITY_TO_THREE_PLACES' => RoundingMode::HalfEven,
        ];

        $results = [];
        foreach ($strategies as $strategy => $mode) {
            $all = $levels = $unexplained = [];
            foreach ($comparisons as $level => $rows) {
                $policy = new FinancialPrecisionPolicy($strategy, 1, $mode, 2, strtoupper($level));
                $matches = 0;
                foreach ($rows as $key => [$factors, $reported, $internalReported]) {
                    $exact = $this->exact($factors);
                    $calculated = $this->candidate($strategy, $factors, $policy, $exact);
                    $comparison = $this->reconciliation->compare($calculated, $policy, $reported, $internalReported);
                    $comparison['exact_amount'] = (string) $exact;
                    if ($comparison['status'] === 'MATCHED') {
                        $matches++;
                    } else {
                        $unexplained[$level][$key] = $comparison;
                    }
                    $all[] = $comparison;
                }
                $levels[$level] = ['matched' => $matches, 'total' => count($rows)];
            }
            $results[$strategy] = [
                'levels' => $levels,
                'summary' => $this->reconciliation->summarize($all),
                'unexplained_differences' => $unexplained,
                'confidence' => 'EXPERIMENTAL_SINGLE_REFERENCE',
            ];
        }

        $reportedSums = [];
        foreach (['supplier_product', 'supplier', 'product'] as $level) {
            $reportedSums[$level] = (string) Decimal::sum(array_column($comparisons[$level], 1));
        }
        $exactGrandTotal = $this->exact($inputs);
        $supplierDifferences = $this->reportedDifferences($comparisons['supplier']);

        return [
            'exact_grand_total' => (string) $exactGrandTotal->strippedOfTrailingZeros(),
            'rounded_grand_total' => (string) $exactGrandTotal->toScale(2, RoundingMode::HalfEven),
            'external_reported_sums' => $reportedSums,
            'internal_reported_row_sum' => (string) Decimal::sum(array_column($comparisons['supplier_product'], 2)),
            'external_vs_internal_reported_rows' => $this->reportedDifferences($comparisons['supplier_product']),
            'external_vs_internal_reported_suppliers' => $supplierDifferences,
            'absolute_supplier_reported_differences' => $supplierDifferences['total_absolute_difference'],
            'strategies' => $results,
            'unverified_hypotheses' => [
                'H09' => 'Requer quantidades e preços de origem.',
                'H12' => 'Requer evidência sobre os limites entre cálculo e formatação externa.',
                'H13' => 'Requer distribuições elementares.',
            ],
        ];
    }

    private function reportedDifferences(array $rows): array
    {
        $policy = new FinancialPrecisionPolicy('REPORTED_AMOUNT_COMPARISON', 1, RoundingMode::Unnecessary, 2);
        $comparisons = [];
        foreach ($rows as [, $external, $internal]) {
            $comparisons[] = $this->reconciliation->compare($internal, $policy, $external, $internal);
        }

        return $this->reconciliation->summarize($comparisons);
    }

    private function exact(array $factors): BigDecimal
    {
        return Decimal::sum(array_map(fn (array $pair) => $pair[0]->multipliedBy($pair[1]), $factors));
    }

    private function candidate(string $strategy, array $factors, FinancialPrecisionPolicy $policy, BigDecimal $exact): BigDecimal
    {
        return match ($strategy) {
            'H05_BINARY64_MULTIPLICATION' => Decimal::sum(array_map(
                fn (array $pair) => Decimal::of(sprintf('%.30F', $this->binaryProduct($pair))),
                $factors,
            )),
            'H06_H10_BINARY64_ACCUMULATION_AND_PRINTF' => $this->binaryAccumulation($factors),
            'H07_BINARY64_GROUP_QUANTITY_FIRST' => $this->binaryGroupQuantityFirst($factors),
            'H08_SUM_OF_ROUNDED_ROWS' => Decimal::sum(array_map(
                fn (array $pair) => $policy->round($pair[0]->multipliedBy($pair[1])),
                $factors,
            )),
            'H11_BINARY64_ACCUMULATION_REVERSED' => $this->binaryAccumulation(array_reverse($factors)),
            'H14_NORMALIZE_QUANTITY_TO_THREE_PLACES' => Decimal::sum(array_map(
                fn (array $pair) => $pair[0]->toScale(3, RoundingMode::HalfUp)->multipliedBy($pair[1]),
                $factors,
            )),
            default => $exact,
        };
    }

    // Binary64 is used exclusively for experimental comparisons with external output.
    private function binaryProduct(array $pair): float
    {
        return (float) (string) $pair[0] * (float) (string) $pair[1];
    }

    private function binaryAccumulation(array $factors): BigDecimal
    {
        $total = 0.0;
        foreach ($factors as $pair) {
            $total += $this->binaryProduct($pair);
        }

        return Decimal::of(sprintf('%.2F', $total));
    }

    private function binaryGroupQuantityFirst(array $factors): BigDecimal
    {
        $quantities = [];
        foreach ($factors as $id => [$quantity, $price]) {
            $key = explode('/', $id, 2)[1].'/'.$price->strippedOfTrailingZeros();
            $quantities[$key] = ($quantities[$key] ?? 0.0) + (float) (string) $quantity;
        }
        $total = 0.0;
        foreach ($quantities as $key => $quantity) {
            $total += $quantity * (float) explode('/', $key, 2)[1];
        }

        return Decimal::of(sprintf('%.2F', $total));
    }
}
