<?php

declare(strict_types=1);

namespace App\Support;

use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use InvalidArgumentException;

final class Decimal
{
    public static function of(mixed $value): BigDecimal
    {
        if ($value instanceof BigDecimal) {
            return $value;
        }

        if (is_int($value)) {
            return BigDecimal::of($value);
        }

        if (! is_string($value) || ! preg_match('/^[+-]?\d+(?:\.\d+)?$/D', trim($value))) {
            throw new InvalidArgumentException('Informe um valor decimal em formato canônico.');
        }

        return BigDecimal::of(trim($value));
    }

    public static function fromBrazilian(string $value): BigDecimal
    {
        $value = trim($value);
        if (! preg_match('/^[+-]?(?:\d+|\d{1,3}(?:\.\d{3})+)(?:,\d+)?$/D', $value)) {
            throw new InvalidArgumentException('Informe um valor decimal em formato brasileiro.');
        }

        return self::of(str_replace(['.', ','], ['', '.'], $value));
    }

    public static function fromUs(string $value): BigDecimal
    {
        $value = trim($value);
        if (! preg_match('/^[+-]?(?:\d+|\d{1,3}(?:,\d{3})+)(?:\.\d+)?$/D', $value)) {
            throw new InvalidArgumentException('Informe um valor decimal em formato americano.');
        }

        return self::of(str_replace(',', '', $value));
    }

    public static function sum(iterable $values): BigDecimal
    {
        $total = BigDecimal::zero();
        foreach ($values as $value) {
            $total = $total->plus(self::of($value));
        }

        return $total;
    }

    public static function percentage(mixed $base, mixed $rate): BigDecimal
    {
        return self::of($base)->multipliedBy(self::of($rate))->dividedByExact(100);
    }

    public static function format(BigDecimal $value, int $scale, RoundingMode $rounding): string
    {
        [$integer, $fraction] = array_pad(explode('.', (string) $value->toScale($scale, $rounding)), 2, null);
        $integer = preg_replace('/\B(?=(?:\d{3})+(?!\d))/', '.', $integer);

        return $fraction === null ? $integer : $integer.','.$fraction;
    }
}
