<?php

namespace App\Services;

use App\Models\CustomerProjectFee;
use App\Models\ProductionDelivery;
use App\Models\SalesProject;
use App\Support\Decimal;
use Illuminate\Support\Collection;

/**
 * Consolida distribuicoes em linhas documentais deterministicas.
 *
 * Quantidade e preco permanecem decimais (BCMath). O arredondamento HALF_UP
 * acontece uma unica vez por linha consolidada, quando o valor passa a fazer
 * parte do documento. Nenhum total financeiro e calculado com float.
 */
final class CustomerBillingLineConsolidator
{
    public function __construct(
        private readonly ProjectFinancialCalculator $calculator,
        private readonly ProjectFinancialPolicyResolver $policies,
    ) {}

    /**
     * @param  Collection<int, ProductionDelivery>  $distributions
     * @return array{lines: list<array<string, mixed>>, fees: list<array<string, mixed>>, total_gross: string, total_fees: string, total_net: string, total_discounts: string, total_accruals: string, precision_policy: array}
     */
    public function consolidate(Collection $distributions, SalesProject $project): array
    {
        $tenantId = (int) $project->tenant_id;
        $policy = $this->policies->resolve($project, $tenantId, 'customer_billing');
        $this->policies->assertDistributions($distributions, $tenantId, [(int) $project->id]);
        $usesConab = $policy->usesConab();
        if ($usesConab) {
            $distributions = $distributions->sortBy('id');
        }
        $customerFees = CustomerProjectFee::query()
            ->where('tenant_id', $project->tenant_id)
            ->where('sales_project_id', $project->id)
            ->where('active', true)
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get();

        $groups = [];
        $factors = [];
        foreach ($distributions as $distribution) {
            $unit = $this->unit($distribution);
            $price = Decimal::of($distribution->unit_price);
            $quantity = Decimal::of($distribution->quantity);
            $ncm = $distribution->relationLoaded('product') ? trim((string) ($distribution->product?->ncm ?? '')) : '';
            $key = implode('|', [
                (int) $distribution->sales_project_id,
                (int) $distribution->product_id,
                mb_strtolower($unit),
                (string) $price->strippedOfTrailingZeros(),
                $ncm,
            ]);

            if (! isset($groups[$key])) {
                $groups[$key] = [
                    'project_id' => (int) $distribution->sales_project_id,
                    'project' => (string) ($project->title ?? ''),
                    'product_id' => (int) $distribution->product_id,
                    'product' => $this->productName($distribution),
                    'unit' => $unit,
                    'ncm' => $ncm !== '' ? $ncm : null,
                    'unit_price' => (string) $price,
                    'quantity' => '0',
                    'distribution_ids' => [],
                ];
            }

            $groups[$key]['quantity'] = (string) $quantity->plus($groups[$key]['quantity']);
            $groups[$key]['distribution_ids'][] = (int) $distribution->id;
            if ($usesConab) {
                $factors[$key][] = [$quantity, $price];
            }
        }

        $lines = [];
        $feeTotals = [];
        $totalGross = '0.00';
        $totalDiscounts = '0.00';
        $totalAccruals = '0.00';
        $totalNet = '0.00';

        foreach ($groups as $key => $group) {
            $exactGross = Decimal::of($group['quantity'])->multipliedBy($group['unit_price']);
            $rawGross = (string) $exactGross->toScale(max(8, $exactGross->getScale()));
            $documentGross = (string) $policy->round($policy->gross($exactGross, $factors[$key] ?? []));
            $calculation = $this->calculator->calculateWithFees($project, $usesConab ? $documentGross : $rawGross, $customerFees);
            $lineDiscounts = '0.00';
            $lineAccruals = '0.00';
            $lineFees = [];

            foreach ($calculation['fees'] as $fee) {
                $amount = (string) $policy->round(Decimal::of($fee['amount']));
                $fee['raw_amount'] = $fee['amount'];
                $fee['amount'] = $amount;
                $lineFees[] = $fee;

                $feeKey = implode('|', [
                    $fee['id'] ?? 'custom', $fee['name'] ?? '', $fee['type'] ?? '',
                    $fee['nature'] ?? '', $fee['rate'] ?? '',
                ]);
                if (! isset($feeTotals[$feeKey])) {
                    $feeTotals[$feeKey] = array_merge($fee, ['amount' => '0.00']);
                }
                $feeTotals[$feeKey]['amount'] = bcadd($feeTotals[$feeKey]['amount'], $amount, 2);

                if (($fee['nature'] ?? 'discount') === 'accrual') {
                    $lineAccruals = bcadd($lineAccruals, $amount, 2);
                } else {
                    $lineDiscounts = bcadd($lineDiscounts, $amount, 2);
                }
            }

            $lineFee = bcsub($lineDiscounts, $lineAccruals, 2);
            $documentAmount = bcsub(bcadd($documentGross, $lineAccruals, 2), $lineDiscounts, 2);
            $lines[] = array_merge($group, [
                'quantity' => (string) Decimal::of($group['quantity'])->strippedOfTrailingZeros(),
                'raw_amount' => $rawGross,
                'document_gross' => $documentGross,
                'document_fees' => $lineFee,
                'document_amount' => $documentAmount,
                'fee_values' => collect($lineFees)->mapWithKeys(
                    fn (array $fee): array => [ReceiptFeeColumnService::PREFIX.'customer:'.($fee['id'] ?? 'admin') => $fee['amount']]
                )->all(),
                'fees' => $lineFees,
            ]);

            $totalGross = bcadd($totalGross, $documentGross, 2);
            $totalDiscounts = bcadd($totalDiscounts, $lineDiscounts, 2);
            $totalAccruals = bcadd($totalAccruals, $lineAccruals, 2);
            $totalNet = bcadd($totalNet, $documentAmount, 2);
        }

        return [
            'lines' => array_values($lines),
            'precision_policy' => $policy->metadata(),
            'fees' => array_values($feeTotals),
            'total_gross' => $totalGross,
            'total_discounts' => $totalDiscounts,
            'total_accruals' => $totalAccruals,
            'total_fees' => bcsub($totalDiscounts, $totalAccruals, 2),
            'total_net' => $totalNet,
        ];
    }

    private function unit(ProductionDelivery $distribution): string
    {
        $unit = $distribution->relationLoaded('product') ? $distribution->product?->unit : null;

        return trim((string) ($unit ?: 'un'));
    }

    private function productName(ProductionDelivery $distribution): string
    {
        $name = $distribution->relationLoaded('product') ? $distribution->product?->name : null;

        return trim((string) ($name ?: 'Produto #'.$distribution->product_id));
    }
}
