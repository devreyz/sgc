<?php

namespace App\Services;

use App\Models\SalesProject;

class AssociateReceiptPresentation
{
    public const TABLE_MODES = [
        'detailed' => 'Entregas detalhadas',
        'grouped' => 'Entregas do período agrupadas por produto',
        'both' => 'Entregas detalhadas e agrupadas',
    ];

    public const DEFAULTS = [
        'table_mode' => null,
        'delivery_date_mode' => 'original',
        'delivery_date' => null,
        'issued_date' => null,
        'hide_issued_date' => false,
        'hide_generation_timestamp' => false,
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
        $settings['hide_issued_date'] = (bool) $settings['hide_issued_date'];
        $settings['hide_generation_timestamp'] = (bool) $settings['hide_generation_timestamp'];

        return $settings;
    }

    public static function dateSettings(array $template, array $project): array
    {
        if (($template['transaction_mode'] ?? null) !== 'hidden' && $project['delivery_date_mode'] !== 'original') {
            $template['transaction_mode'] = $project['delivery_date_mode'];
            $template['transaction_date'] = $project['delivery_date'];
        }
        $template['issued_date'] = $project['issued_date'] ?? $template['issued_date'] ?? null;

        return $template;
    }

    public static function tableSections(array $sections, string $detailSection, ?string $mode): array
    {
        $tables = match ($mode) {
            'detailed' => [$detailSection],
            'grouped' => ['product_totals'],
            'both' => [$detailSection, 'product_totals'],
            default => null,
        };

        return $tables === null
            ? $sections
            : [...array_diff($sections, [$detailSection, 'product_totals']), ...$tables];
    }
}
