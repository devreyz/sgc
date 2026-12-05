<?php

declare(strict_types=1);

namespace App\Services\Accounting;

use App\Models\SalesProject;
use App\Services\ProjectFinancialPolicyResolver;
use App\Support\ConabAmount;
use App\Support\Decimal;
use App\Support\FinancialPrecisionPolicy;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;

/** Read-only comparison of candidate strategies against a pseudonymized demonstrative. */
final class ConabPrecisionSimulation
{
    public function __construct(private readonly ExternalFinancialReconciliation $reconciliation) {}

    public function compareProject(int $tenantId, int $projectId, string $from, string $to, ?int $customerId = null): array
    {
        $project = SalesProject::query()->withoutGlobalScopes()->where('tenant_id', $tenantId)
            ->whereNull('deleted_at')->find($projectId);
        $policies = app(ProjectFinancialPolicyResolver::class);
        $profile = $project ? $policies->comparisonProfile($project, $tenantId) : null;
        if ($profile === null) {
            throw ValidationException::withMessages(['project' => 'Projeto indisponível para comparação CONAB nesta organização.']);
        }

        $policy = FinancialPrecisionPolicy::analyticalDelivery();
        $rows = app(AnalyticalDeliveryReport::class)->distributions($tenantId, [$projectId])
            ->whereBetween('distribution.delivery_date', [$from, $to])
            ->when($customerId !== null, fn ($query) => $query->where('distribution.customer_id', $customerId))
            ->orderBy('distribution.id')->limit(10001)
            ->get(['distribution.id', 'distribution.associate_id', 'distribution.product_id', 'distribution.quantity', 'distribution.unit_price']);
        if ($rows->isEmpty() || $rows->count() > 10000) {
            throw ValidationException::withMessages(['date_from' => 'Selecione um período com 1 a 10.000 distribuições elegíveis.']);
        }
        $factors = $products = $suppliers = [];
        foreach ($rows as $row) {
            $key = $row->id.'/'.$row->product_id;
            $quantity = Decimal::of($row->quantity);
            if ($row->unit_price === null || ! ($price = Decimal::of($row->unit_price))->isPositive()) {
                throw ValidationException::withMessages(['project' => 'Há distribuições sem preço válido no período selecionado.']);
            }
            $factors[$key] = $products[$row->product_id][$key] = $suppliers[$row->associate_id][$key] = [$quantity, $price, (string) $row->product_id];
        }
        $compare = function (array $pairs) use ($policy, $profile): array {
            $exact = $this->exact($pairs);
            $standard = $policy->round($exact);
            $candidates = [];
            foreach ($profile['profiles'] as $strategy) {
                $candidate = ConabAmount::calculate($strategy, $pairs);
                $candidates[$strategy] = ['amount' => (string) $candidate, 'difference' => (string) $candidate->minus($standard)];
            }

            return [
                'exact' => (string) $exact,
                'standard' => (string) $standard,
                'candidates' => $candidates,
            ];
        };
        $byProduct = array_map($compare, $products);
        $total = $compare($factors);

        $residue = ['standard' => (string) Decimal::of($total['standard'])->minus(Decimal::sum(array_column($byProduct, 'standard')))];
        foreach ($profile['profiles'] as $strategy) {
            $presented = Decimal::sum(array_map(fn (array $product) => $product['candidates'][$strategy]['amount'], $byProduct));
            $residue[$strategy] = (string) Decimal::of($total['candidates'][$strategy]['amount'])->minus($presented);
        }

        return [
            'scope' => ['tenant_id' => $tenantId, 'project_id' => $projectId, 'from' => $from, 'to' => $to, 'customer_id' => $customerId, 'distribution_count' => $rows->count()],
            'standard_policy' => $policy->metadata() + ['profile' => FinancialPrecisionPolicy::STANDARD],
            'comparison_profile' => $profile,
            'total' => $total,
            'products' => $byProduct,
            'suppliers' => array_map($compare, $suppliers),
            'product_presentation_residue' => $residue,
        ];
    }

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
            $inputs[$key] = [$quantity, $price, (string) $product];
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

        $strategies = [FinancialPrecisionPolicy::STANDARD, ...FinancialPrecisionPolicy::CONAB_PROFILES];

        $results = [];
        foreach ($strategies as $strategy) {
            $all = $levels = $unexplained = [];
            foreach ($comparisons as $level => $rows) {
                $policy = new FinancialPrecisionPolicy($strategy, 1, RoundingMode::HalfUp, 2, strtoupper($level), $strategy);
                $matches = 0;
                foreach ($rows as $key => [$factors, $reported, $internalReported]) {
                    $exact = $this->exact($factors);
                    $calculated = $policy->gross($exact, $factors);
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
                'confidence' => $strategy === FinancialPrecisionPolicy::STANDARD ? 'STANDARD_REFERENCE' : 'EXPERIMENTAL_SINGLE_REFERENCE',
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
            'rounded_grand_total' => (string) $exactGrandTotal->toScale(2, RoundingMode::HalfUp),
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

}
