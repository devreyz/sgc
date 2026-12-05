<?php

declare(strict_types=1);

namespace App\Support;

use Brick\Math\BigDecimal;
use InvalidArgumentException;

final class ConabAmount
{
    /** @param iterable<array{0: BigDecimal|string, 1: BigDecimal|string, 2?: string}> $factors */
    public static function calculate(string $profile, iterable $factors): BigDecimal
    {
        $total = 0.0;
        $groups = [];
        if ($profile === FinancialPrecisionPolicy::CONAB_H06) {
            foreach ($factors as [$quantity, $price]) {
                $total += (float) (string) $quantity * (float) (string) $price;
            }
        } elseif ($profile === FinancialPrecisionPolicy::CONAB_H07) {
            foreach ($factors as $factor) {
                [$quantity, $price] = $factor;
                $price = (string) Decimal::of($price)->strippedOfTrailingZeros();
                $key = ($factor[2] ?? '').'|'.$price;
                $groups[$key] ??= [0.0, (float) $price];
                $groups[$key][0] += (float) (string) $quantity;
            }
            foreach ($groups as [$quantity, $price]) {
                $total += $quantity * $price;
            }
        } else {
            throw new InvalidArgumentException('Perfil CONAB desconhecido.');
        }

        return Decimal::of(sprintf('%.2F', $total));
    }
}
