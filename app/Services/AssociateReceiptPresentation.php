<?php

namespace App\Services;

use App\Models\SalesProject;
use DateTimeInterface;

class AssociateReceiptPresentation
{
    public const DEFAULTS = [
        'delivery_date_mode' => 'original',
        'delivery_date' => null,
        'issued_date' => null,
        'hide_verification_qr' => false,
    ];

    public static function settings(?SalesProject $project): array
    {
        return array_replace(self::DEFAULTS, $project?->associate_receipt_presentation ?? []);
    }

    public static function normalize(array $input): array
    {
        $settings = array_replace(self::DEFAULTS, $input);
        if ($settings['delivery_date_mode'] !== 'custom') {
            $settings['delivery_date'] = null;
        }
        $settings['hide_verification_qr'] = (bool) $settings['hide_verification_qr'];

        return $settings;
    }

    public static function deliveryDate(mixed $actual, array $settings): string
    {
        return match ($settings['delivery_date_mode']) {
            'blank' => '',
            'custom' => self::formatDate($settings['delivery_date']) ?? '',
            default => self::formatDate($actual) ?? '—',
        };
    }

    public static function issueDate(?DateTimeInterface $actual, array $settings): string
    {
        return self::formatDate($settings['issued_date'])
            ?? self::formatDate($actual)
            ?? today()->format('d/m/Y');
    }

    private static function formatDate(mixed $date): ?string
    {
        if ($date instanceof DateTimeInterface) {
            return $date->format('d/m/Y');
        }
        if (! is_string($date) || ! preg_match('/^\d{4}-\d{2}-\d{2}$/D', $date)) {
            return null;
        }

        [$year, $month, $day] = explode('-', $date);

        return checkdate((int) $month, (int) $day, (int) $year) ? "$day/$month/$year" : null;
    }
}
