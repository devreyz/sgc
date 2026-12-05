<?php

declare(strict_types=1);

namespace App\Support;

use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;

final readonly class FinancialPrecisionPolicy
{
    public const STANDARD = 'SGC_STANDARD';
    public const CONAB_H06 = 'CONAB_H06';
    public const CONAB_H07 = 'CONAB_H07';
    public const CONAB_PROFILES = [self::CONAB_H06, self::CONAB_H07];

    public function __construct(
        public string $id,
        public int $version,
        public RoundingMode $rounding,
        public int $scale = 2,
        public string $aggregation = 'DOCUMENT',
        public ?string $profile = null,
        public ?string $projectType = null,
        public ?string $approvalReference = null,
    ) {}

    public static function customerBilling(): self
    {
        return new self('SGC_CUSTOMER_BILLING', 1, RoundingMode::HalfUp, 2, 'CONSOLIDATED_LINE');
    }

    public static function analyticalDelivery(): self
    {
        return new self('SGC_ANALYTICAL_DELIVERY', 1, RoundingMode::HalfUp, 2, 'EACH_GROUP');
    }

    public static function programDelivery(): self
    {
        return new self('SGC_PROGRAM_DELIVERY', 1, RoundingMode::HalfUp, 2, 'SUPPLIER_CUSTOMER_PRODUCT');
    }

    public static function associateReceipt(): self
    {
        return new self('SGC_ASSOCIATE_RECEIPT', 1, RoundingMode::HalfUp, 4, 'DOCUMENT_STORAGE');
    }

    public function round(BigDecimal $value): BigDecimal
    {
        return $value->toScale($this->scale, $this->rounding);
    }

    public function usesConab(): bool
    {
        return in_array($this->profile, self::CONAB_PROFILES, true);
    }

    public function gross(BigDecimal $exact, iterable $factors): BigDecimal
    {
        return $this->usesConab() ? ConabAmount::calculate($this->profile, $factors) : $exact;
    }

    public function metadata(): array
    {
        $metadata = [
            'id' => $this->id,
            'version' => $this->version,
            'rounding_mode' => strtoupper(preg_replace('/(?<!^)[A-Z]/', '_$0', $this->rounding->name)),
            'scale' => $this->scale,
            'aggregation_level' => $this->aggregation,
        ];

        if ($this->approvalReference !== null) {
            $metadata += [
                'approval_reference' => $this->approvalReference,
                'compatibility_boundary_scale' => 2,
                'compatibility_formatter' => 'BINARY64_PRINTF',
            ];
        }

        return $this->profile === null ? $metadata : $metadata + [
            'profile' => $this->profile,
            'project_type' => $this->projectType,
        ];
    }

    public function compareAggregation(iterable $amounts): array
    {
        $exact = BigDecimal::zero();
        $lines = BigDecimal::zero()->toScale($this->scale);
        foreach ($amounts as $amount) {
            $amount = Decimal::of($amount);
            $exact = $exact->plus($amount);
            $lines = $lines->plus($this->round($amount));
        }

        $rounded = $this->round($exact);

        return [
            'exact' => (string) $exact,
            'sum_of_rounded_lines' => (string) $lines,
            'rounded_total' => (string) $rounded,
            'difference' => (string) $rounded->minus($lines),
        ];
    }
}
