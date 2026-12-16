<?php

namespace App\Support;

use Brick\Math\RoundingMode;
use InvalidArgumentException;

final class PdvTotals
{
    public static function money(mixed $value): string
    {
        return (string) Decimal::of((string) $value)->toScale(2, RoundingMode::HALF_UP);
    }

    public static function calculate(array $items, array $data): array
    {
        $subtotal = Decimal::of(0);
        $lines = [];
        foreach ($items as $item) {
            $line = Decimal::of((string) $item['quantity'])->multipliedBy((string) $item['unit_price'])
                ->minus((string) ($item['discount'] ?? 0));
            if ($line->isNegative()) throw new InvalidArgumentException('Desconto maior que o valor do item.');
            // Allocate cents cumulatively so the receipt adds up to the rounded cart.
            $before = self::money($subtotal);
            $subtotal = $subtotal->plus($line);
            $lines[] = bcsub(self::money($subtotal), $before, 2);
        }
        $percent = (string) ($data['discount_percent'] ?? 0);
        $discount = self::money(bccomp($percent, '0', 2) > 0
            ? Decimal::percentage($subtotal, $percent) : ($data['discount_amount'] ?? 0));
        if (bccomp($discount, self::money($subtotal), 2) > 0) throw new InvalidArgumentException('Desconto maior que o subtotal.');
        $tax = self::money($data['tax_amount'] ?? 0);
        $total = self::money($subtotal->minus($discount)->plus($tax));
        $paid = '0.00';
        foreach ($data['payments'] ?? [] as $payment) {
            $paid = bcadd($paid, self::money($payment['amount']), 2);
        }
        $balance = bcsub($total, $paid, 2);
        return [
            'subtotal' => self::money($subtotal), 'lines' => $lines, 'total' => $total,
            'discount' => $discount, 'tax' => $tax,
            'paid' => bccomp($balance, '0', 2) < 0 ? $total : $paid,
            'remaining' => bccomp($balance, '0', 2) > 0 ? $balance : '0.00',
            'change' => bccomp($balance, '0', 2) < 0 ? bcsub($paid, $total, 2) : '0.00',
        ];
    }
}
