<?php

namespace App\Support;

use Brick\Math\RoundingMode;
use InvalidArgumentException;

/**
 * Normalizes monetary values at the point where they become payable.
 * Document calculations may retain four decimal places, but payments and
 * cash movements are always settled in cents.
 */
final class FinancialAmount
{
    public static function cents(string|int|float|null $amount): string
    {
        try {
            return self::paymentCents(str_replace([' ', "\xC2\xA0"], '', (string) $amount));
        } catch (InvalidArgumentException) {
            // Compatibility for nullable figures in older documents and summaries.
            return '0.00';
        }
    }

    public static function paymentCents(mixed $amount): string
    {
        if (! is_string($amount) && ! is_int($amount) && ! is_float($amount)) {
            throw new InvalidArgumentException('Informe o valor do pagamento.');
        }
        $value = trim((string) $amount);
        $decimal = str_contains($value, ',') ? Decimal::fromBrazilian($value) : Decimal::of($value);

        return (string) $decimal->toScale(2, RoundingMode::HalfUp);
    }

    public static function remaining(string|int|float|null $total, string|int|float|null $paid): string
    {
        $remaining = bcsub(self::cents($total), self::cents($paid), 2);

        return bccomp($remaining, '0.00', 2) <= 0 ? '0.00' : $remaining;
    }
}
