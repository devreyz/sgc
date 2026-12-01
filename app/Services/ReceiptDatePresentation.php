<?php

namespace App\Services;

use DateTimeImmutable;
use DateTimeInterface;

final class ReceiptDatePresentation
{
    public const MODES = [
        'original' => 'Usar a data original',
        'blank' => 'Deixar em branco',
        'custom' => 'Usar uma data personalizada',
        'hidden' => 'Ocultar o campo ou a coluna',
    ];

    public static function transaction(mixed $date, array $settings, string $format = 'd/m/Y'): string
    {
        return match ($settings['transaction_mode'] ?? 'original') {
            'hidden', 'blank' => '',
            'custom' => self::date($settings['transaction_date'] ?? null)?->format('d/m/Y') ?? '',
            default => self::date($date)?->format($format) ?? '—',
        };
    }

    public static function issue(mixed $date, array $settings, string $format = 'd/m/Y'): string
    {
        return self::date($settings['issued_date'] ?? null)?->format('d/m/Y')
            ?? self::date($date)?->format($format)
            ?? '—';
    }

    private static function date(mixed $value): ?DateTimeInterface
    {
        if ($value instanceof DateTimeInterface) {
            return $value;
        }
        if (! is_string($value) || ! preg_match('/^(\d{4})-(\d{2})-(\d{2})$/D', $value, $parts)
            || ! checkdate((int) $parts[2], (int) $parts[3], (int) $parts[1])) {
            return null;
        }

        return DateTimeImmutable::createFromFormat('!Y-m-d', $value) ?: null;
    }
}
