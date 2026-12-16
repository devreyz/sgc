<?php

namespace Tests\Unit;

use App\Support\PdvTotals;
use PHPUnit\Framework\TestCase;

class PdvTotalsTest extends TestCase
{
    public function test_checkout_preserves_four_places_and_rounds_after_summing(): void
    {
        $item = ['quantity' => '0.500', 'unit_price' => '2.0099'];
        $result = PdvTotals::calculate([$item, $item], [
            'discount_percent' => '10.00', 'tax_amount' => '0.30',
            'payments' => [['amount' => '1.10'], ['amount' => '1.10']],
        ]);
        self::assertSame('2.01', $result['subtotal']);
        self::assertSame(['1.00', '1.01'], $result['lines']);
        self::assertSame('0.20', $result['discount']);
        self::assertSame('2.11', $result['total']);
        self::assertSame('2.11', $result['paid']);
        self::assertSame('0.09', $result['change']);
        self::assertSame('0.00', $result['remaining']);
    }

    public function test_fractional_sale_partial_payment(): void
    {
        $result = PdvTotals::calculate([['quantity' => '0.125', 'unit_price' => '8.0400']], ['payments' => [['amount' => '1']]]);
        self::assertSame('1.01', $result['total']);
        self::assertSame('0.01', $result['remaining']);
    }

    public function test_excess_discount_is_rejected(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        PdvTotals::calculate([['quantity' => '1', 'unit_price' => '0.10']], ['discount_amount' => '0.11']);
    }
}
