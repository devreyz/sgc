<?php

namespace App\Services;

use App\Enums\ReceiptStatus;
use App\Models\AssociateReceipt;
use App\Models\SalesProject;
use App\Support\FinancialAmount;

class AssociateReceiptPresentation
{
    public static function applyFinancialTotals(array $viewData): array
    {
        $receipt = $viewData['receipt'] ?? null;
        $totals = $viewData['previewFinancialTotals'] ?? null;
        if ($receipt instanceof AssociateReceipt
            && in_array($receipt->status, [ReceiptStatus::PENDING_PAYMENT, ReceiptStatus::PARTIALLY_PAID, ReceiptStatus::PAID, ReceiptStatus::CANCELLED], true)
            && $receipt->total_net !== null && $receipt->total_gross !== null && bccomp($receipt->total_gross, '0', 4) > 0) {
            $totals = ['total_gross' => $receipt->total_gross, 'total_fees' => $receipt->total_fees, 'total_net' => $receipt->total_net];
        }
        if ($totals === null || ! isset($viewData['summary'])) {
            return $viewData;
        }

        foreach (['gross_value' => 'total_gross', 'admin_fee' => 'total_fees', 'net_value' => 'total_net'] as $summaryKey => $totalKey) {
            if (! isset($totals[$totalKey])) {
                continue;
            }
            $amount = FinancialAmount::cents($totals[$totalKey]);
            if ($amount !== FinancialAmount::cents($viewData['summary'][$summaryKey] ?? null)) {
                $viewData['hasRoundingDivergence'] = true;
                $viewData['showsDocumentAmountDifference'] = true;
            }
            $viewData['summary'][$summaryKey] = $amount;
        }

        return $viewData;
    }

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
