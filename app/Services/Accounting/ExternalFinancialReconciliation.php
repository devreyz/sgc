<?php

declare(strict_types=1);

namespace App\Services\Accounting;

use App\Support\Decimal;
use App\Support\FinancialPrecisionPolicy;
use Brick\Math\BigDecimal;

final class ExternalFinancialReconciliation
{
    /**
     * Each input represents an independent observation. A missing observation
     * remains null. A proven alternative is supplied by the calling domain.
     */
    public function compare(
        BigDecimal $exact,
        FinancialPrecisionPolicy $policy,
        mixed $externalReported,
        mixed $internalReported = null,
        mixed $externalCalculated = null,
        mixed $settled = null,
        ?string $provenRoundingPolicyResult = null,
    ): array {
        $internal = $policy->round($exact);
        $external = $externalReported === null ? null : Decimal::of($externalReported);
        $historical = $internalReported === null ? null : Decimal::of($internalReported);
        $difference = $external?->minus($internal);
        $roundingExplainsDifference = $difference !== null && $provenRoundingPolicyResult !== null
            && $external->isEqualTo(Decimal::of($provenRoundingPolicyResult));

        return [
            'exact_amount' => (string) $exact,
            'internal_rounded_amount' => (string) $internal,
            'internal_reported_amount' => $historical === null ? null : (string) $historical,
            'recalculated_minus_internal_reported' => $historical === null ? null : (string) $internal->minus($historical),
            'external_calculated_amount' => $externalCalculated === null ? null : (string) Decimal::of($externalCalculated),
            'external_reported_amount' => $external === null ? null : (string) $external,
            'settled_amount' => $settled === null ? null : (string) Decimal::of($settled),
            'difference' => $difference === null ? null : (string) $difference,
            'policy' => $policy->metadata(),
            'status' => match (true) {
                $difference === null => 'MISSING_RECORD',
                $difference->isZero() => 'MATCHED',
                $roundingExplainsDifference => 'ROUNDING_DIFFERENCE',
                default => 'UNEXPLAINED_EXTERNAL_DIFFERENCE',
            },
        ];
    }

    public function summarize(iterable $comparisons): array
    {
        $net = $absolute = $maximum = Decimal::of('0.00');
        $statusCounts = [];
        foreach ($comparisons as $row) {
            $status = $row['status'];
            $statusCounts[$status] = ($statusCounts[$status] ?? 0) + 1;
            if ($row['difference'] === null) {
                continue;
            }

            $difference = Decimal::of($row['difference']);
            $net = $net->plus($difference);
            $absolute = $absolute->plus($difference->abs());
            $maximum = BigDecimal::max($maximum, $difference->abs());
        }

        return [
            'net_difference' => (string) $net,
            'total_absolute_difference' => (string) $absolute,
            'maximum_individual_difference' => (string) $maximum,
            'status_counts' => $statusCounts,
        ];
    }
}
