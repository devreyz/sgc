<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Services\Accounting\ConabPrecisionSimulation;
use App\Services\Accounting\ExternalFinancialReconciliation;
use App\Services\Services\ServiceCalculationRules;
use App\Support\Decimal;
use App\Support\FinancialPrecisionPolicy;
use Brick\Math\Exception\DivisionByZeroException;
use Brick\Math\RoundingMode;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;
use Random\Engine\Mt19937;
use Random\Randomizer;

final class FinancialPrecisionTest extends TestCase
{
    public function test_exact_arithmetic_preserves_fractional_quantities_and_percentages(): void
    {
        self::assertSame('0.3', (string) Decimal::sum(['0.1', '0.2']));
        self::assertSame('0.1', (string) Decimal::of('0.3')->minus('0.2'));
        self::assertSame('0.8', (string) Decimal::sum(['0.7', '0.1']));
        self::assertSame('0.000', (string) Decimal::sum(['100.005', '-100.005']));
        self::assertSame('0.000000', (string) Decimal::of('0.300000')->minus(Decimal::sum(['0.1', '0.2'])));
        self::assertTrue(Decimal::of('1.000001')->isGreaterThan('1.000000'));
        $quantity = Decimal::sum(['0.333333', '0.333333', '0.333334']);
        self::assertSame('1.000000', (string) $quantity);
        self::assertSame('27.930000000000', (string) $quantity->multipliedBy('27.930000'));

        $gross = Decimal::of('1000.05');
        $fee = Decimal::percentage($gross, '11.85');
        self::assertSame('118.505925', (string) $fee);
        self::assertSame('881.544075', (string) $gross->minus($fee));
        $roundedFee = $fee->toScale(2, RoundingMode::HalfUp);
        self::assertSame('1000.05', (string) $gross->minus($fee)->toScale(2, RoundingMode::HalfUp)->plus($roundedFee));

        self::assertSame('118.50', (string) Decimal::percentage('1000.00', '11.85')->toScale(2));
        $halfCent = Decimal::percentage('0.05', 50);
        self::assertSame('0.06', (string) $halfCent->toScale(2, RoundingMode::HalfUp)->multipliedBy(2));
        self::assertSame('0.04', (string) $halfCent->toScale(2, RoundingMode::HalfEven)->multipliedBy(2));
    }

    public function test_explicit_rounding_and_aggregation_boundaries(): void
    {
        $policy = FinancialPrecisionPolicy::analyticalDelivery();
        self::assertSame([
            'exact' => '45.012', 'sum_of_rounded_lines' => '45.00', 'rounded_total' => '45.01', 'difference' => '0.01',
        ], $policy->compareAggregation(['10.004', '15.004', '20.004']));
        self::assertSame('4.00', $policy->compareAggregation(array_fill(0, 1000, '0.004'))['difference']);
        self::assertSame('-4.00', $policy->compareAggregation(array_fill(0, 1000, '0.006'))['difference']);

        foreach ([
            ['0.005', '0.01', '0.00'], ['0.015', '0.02', '0.02'], ['0.025', '0.03', '0.02'],
            ['0.035', '0.04', '0.04'], ['1.005', '1.01', '1.00'], ['2.675', '2.68', '2.68'],
            ['10.995', '11.00', '11.00'], ['-0.005', '-0.01', '0.00'], ['-0.015', '-0.02', '-0.02'],
        ] as [$input, $halfUp, $halfEven]) {
            self::assertSame($halfUp, (string) Decimal::of($input)->toScale(2, RoundingMode::HalfUp));
            self::assertSame($halfEven, (string) Decimal::of($input)->toScale(2, RoundingMode::HalfEven));
        }
        $negative = Decimal::of('-10.005');
        foreach ([
            [RoundingMode::HalfDown, '-10.00'], [RoundingMode::Up, '-10.01'], [RoundingMode::Down, '-10.00'],
            [RoundingMode::Ceiling, '-10.00'], [RoundingMode::Floor, '-10.01'],
        ] as [$mode, $expected]) {
            self::assertSame($expected, (string) $negative->toScale(2, $mode));
        }
        $amount = Decimal::of('1.2349');
        self::assertSame('1.24', (string) $policy->round($amount->toScale(3, RoundingMode::HalfUp)));
        self::assertSame('1.23', (string) $policy->round($amount));
    }

    public function test_division_uses_explicit_scale_and_exposes_the_residual(): void
    {
        self::assertSame('0.3333333333333333', (string) Decimal::of(1)->dividedBy(3, 16, RoundingMode::HalfEven));
        self::assertSame('0.6666666666666667', (string) Decimal::of(2)->dividedBy(3, 16, RoundingMode::HalfEven));
        self::assertSame('1.6666666666666667', (string) Decimal::of(10)->dividedBy(6, 16, RoundingMode::HalfEven));
        $share = Decimal::of('100.00')->dividedBy(3, 2, RoundingMode::HalfUp);
        self::assertSame('0.01', (string) Decimal::of('100.00')->minus($share->multipliedBy(3)));
        $this->expectException(DivisionByZeroException::class);
        Decimal::of(1)->dividedBy(0, 16, RoundingMode::HalfEven);
    }

    public function test_services_and_serialization_keep_decimal_precision(): void
    {
        $rules = new ServiceCalculationRules();
        self::assertSame('48.00', $rules->amountDecimal('quantity_x_rate', '1.600000', '30.000000', 0, 0));
        self::assertSame('200.00', $rules->amountDecimal('quantity_x_rate', '1.333333', '150.000000', 0, 0));
        self::assertSame('45.00', $rules->amountDecimal('quantity_x_rate', '1.5', '30', 0, 0));
        self::assertSame('39.00', $rules->amountDecimal('quantity_x_rate', '1.30', '30', 0, 0));
        self::assertSame('1234.5678', (string) Decimal::fromBrazilian('1.234,5678'));
        self::assertSame('1234.567', (string) Decimal::fromUs('1,234.567'));
        self::assertSame('0.005', (string) Decimal::fromBrazilian('0,005'));
        self::assertSame('0.005', (string) Decimal::fromUs('0.005'));
        self::assertSame('1.234', (string) Decimal::of('1.234'));
        self::assertSame('-1.234.567.890.123,50', Decimal::format(Decimal::of('-1234567890123.5'), 2, RoundingMode::HalfUp));
        $value = '999999999999999999.000001';
        self::assertSame($value, json_decode(json_encode(Decimal::of($value), JSON_THROW_ON_ERROR), true, flags: JSON_THROW_ON_ERROR));
    }

    public function test_decimal_rejects_invalid_or_ambiguous_inputs(): void
    {
        foreach ([null, false, '', 'NaN', '1,234.56', '1e-3', 0.1] as $invalid) {
            try {
                Decimal::of($invalid);
                self::fail('Entrada inválida foi aceita.');
            } catch (InvalidArgumentException) {
                self::addToAssertionCount(1);
            }
        }
        $this->expectException(InvalidArgumentException::class);
        Decimal::fromBrazilian('12.34,56');
    }

    public function test_properties_hold_with_reproducible_inputs_and_different_partition_orders(): void
    {
        $random = new Randomizer(new Mt19937(815));
        $next = static fn () => Decimal::of($random->getInt(-9999999, 9999999))->dividedByExact(1000000);
        $values = [];
        for ($i = 0; $i < 150; $i++) {
            [$a, $b, $c] = [$next(), $next(), $next()];
            $values[] = $a;
            self::assertTrue($a->plus($b)->isEqualTo($b->plus($a)));
            self::assertTrue($a->plus($b)->plus($c)->isEqualTo($a->plus($b->plus($c))));
            self::assertTrue($a->multipliedBy($b)->isEqualTo($b->multipliedBy($a)));
            self::assertTrue($a->multipliedBy($b->plus($c))->isEqualTo($a->multipliedBy($b)->plus($a->multipliedBy($c))));
            self::assertTrue($a->plus($b)->minus($b)->isEqualTo($a));
            $rounded = $a->toScale(2, RoundingMode::HalfEven);
            self::assertTrue($rounded->isEqualTo($rounded->toScale(2, RoundingMode::HalfEven)));
        }
        self::assertTrue(Decimal::sum($values)->isEqualTo(Decimal::sum($random->shuffleArray($values))));
        self::assertTrue(Decimal::sum($values)->isEqualTo(Decimal::sum(array_map(Decimal::sum(...), array_chunk($values, 17)))));
    }

    public function test_reconciliation_preserves_history_and_detects_offsetting_differences(): void
    {
        $service = new ExternalFinancialReconciliation();
        $policy = new FinancialPrecisionPolicy('REFERENCE', 1, RoundingMode::HalfEven, 2, 'PRODUCT');
        $first = $service->compare(Decimal::of('4350.075'), $policy, '4350.07');
        $second = $service->compare(Decimal::of('150.51'), $policy, '150.52', '150.51', settled: '150.51');
        self::assertSame('UNEXPLAINED_EXTERNAL_DIFFERENCE', $first['status']);
        self::assertSame('-0.01', $first['difference']);
        self::assertSame('150.51', $second['settled_amount']);
        self::assertSame('150.51', $second['internal_reported_amount']);
        self::assertSame('0.00', $service->summarize([$first, $second])['net_difference']);
        self::assertSame('0.02', $service->summarize([$first, $second])['total_absolute_difference']);
        self::assertSame('MISSING_RECORD', $service->compare(Decimal::of('1'), $policy, null)['status']);

        $historical = $service->compare(Decimal::of('150.52'), $policy, null, '150.51', settled: '150.51');
        self::assertSame('150.52', $historical['internal_rounded_amount']);
        self::assertSame('150.51', $historical['settled_amount']);
        self::assertSame('0.01', $historical['recalculated_minus_internal_reported']);
    }

    public function test_private_conab_reference_reproduces_independent_reported_results(): void
    {
        $path = getenv('SGC_CONAB_PRECISION_REFERENCE');
        if ($path === false) {
            self::markTestSkipped('A fixture financeira privada deve ser fornecida localmente.');
        }
        $reference = json_decode(file_get_contents($path), true, flags: JSON_THROW_ON_ERROR);
        $result = (new ConabPrecisionSimulation(new ExternalFinancialReconciliation()))->run($reference);
        self::assertSame('14944.26589', $result['exact_grand_total']);
        self::assertSame('14944.27', $result['rounded_grand_total']);
        self::assertSame('14944.27', $result['internal_reported_row_sum']);
        self::assertSame(['supplier_product' => '14944.28', 'supplier' => '14944.26', 'product' => '14944.26'], $result['external_reported_sums']);
        self::assertSame('0.13', $result['absolute_supplier_reported_differences']);
        self::assertSame(11, $result['external_vs_internal_reported_rows']['status_counts']['UNEXPLAINED_EXTERNAL_DIFFERENCE']);
        self::assertSame(4, $result['external_vs_internal_reported_suppliers']['status_counts']['UNEXPLAINED_EXTERNAL_DIFFERENCE']);
        self::assertSame(['SGC_STANDARD', 'CONAB_H06', 'CONAB_H07'], array_keys($result['strategies']));
        $standard = $result['strategies']['SGC_STANDARD'];
        self::assertSame(['matched' => 25, 'total' => 25], $standard['levels']['supplier_product']);
        self::assertSame(['matched' => 8, 'total' => 8], $standard['levels']['supplier']);
        self::assertSame(['matched' => 11, 'total' => 12], $standard['levels']['product']);
        self::assertSame(['matched' => 36, 'total' => 37], $standard['levels']['accumulated']);
        self::assertSame(['P04'], array_keys($standard['unexplained_differences']['product']));
        self::assertSame('-0.01', $standard['unexplained_differences']['product']['P04']['difference']);
        foreach (['CONAB_H06', 'CONAB_H07'] as $strategy) {
            $candidate = $result['strategies'][$strategy];
            foreach (['supplier_product' => 25, 'supplier' => 8, 'product' => 12, 'accumulated' => 37, 'grand_total' => 1] as $level => $count) {
                self::assertSame(['matched' => $count, 'total' => $count], $candidate['levels'][$level]);
            }
        }
    }

    public function test_conab_candidate_compares_the_half_cent_cases_on_the_running_php(): void
    {
        $cases = [
            ['1', '1.075', '1.08', '1.08', '1.07'],
            ['0.75', '0.10', '0.08', '0.08', '0.08'],
            ['1', '1.125', '1.13', '1.12', '1.12'],
            ['1', '1.375', '1.38', '1.38', '1.38'],
            ['1', '1.625', '1.63', '1.62', '1.62'],
            ['1', '1.875', '1.88', '1.88', '1.88'],
            ['1', '2.675', '2.68', '2.68', '2.67'],
        ];
        $reference = ['rows' => [], 'supplier_totals' => [], 'product_totals' => [],
            'supplier_accumulated' => [], 'consumer_accumulated' => [], 'grand_total' => '9.82'];
        foreach ($cases as $i => [$quantity, $unitPrice, $halfUp, $halfEven, $binary]) {
            $exact = Decimal::of($quantity)->multipliedBy($unitPrice);
            self::assertSame($halfUp, (string) $exact->toScale(2, RoundingMode::HalfUp));
            self::assertSame($halfEven, (string) $exact->toScale(2, RoundingMode::HalfEven));
            $supplier = 'F'.$i;
            $product = 'P'.$i;
            $reference['rows'][] = ['supplier' => $supplier, 'product' => $product, 'quantity' => $quantity,
                'unit_price' => $unitPrice, 'sgc_reported' => $halfUp, 'conab_reported' => $binary];
            $reference['supplier_totals'][$supplier] = ['sgc_reported' => $halfUp, 'conab_reported' => $binary];
            $reference['product_totals'][$product] = $binary;
        }

        $result = (new ConabPrecisionSimulation(new ExternalFinancialReconciliation()))->run($reference);
        self::assertSame(['matched' => 7, 'total' => 7],
            $result['strategies']['CONAB_H06']['levels']['supplier_product']);
    }

    public function test_binary_adapters_can_disagree_for_the_same_exact_group(): void
    {
        $factors = array_fill(0, 3, ['0.024', '0.625', 'P01']);
        self::assertSame('0.04', (string) \App\Support\ConabAmount::calculate('CONAB_H06', $factors));
        self::assertSame('0.05', (string) \App\Support\ConabAmount::calculate('CONAB_H07', $factors));
    }
}
