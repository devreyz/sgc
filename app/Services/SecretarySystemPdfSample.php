<?php

namespace App\Services;

use App\Enums\FinancialReceiptStatus;
use App\Enums\PaymentMethod;
use App\Models\Associate;
use App\Models\AssociateReceipt;
use App\Models\Customer;
use App\Models\CustomerBillingReceipt;
use App\Models\Organization;
use App\Models\SalesProject;

class SecretarySystemPdfSample
{
    public const SUPPORTED = [
        'deliveries_associate', 'deliveries_product', 'financial_receipt',
        'project_associate_receipt', 'associate_portal_receipt', 'customer_billing_receipt', 'customer_organization_receipt',
    ];

    public function data(string $key): array
    {
        $date = now();
        if ($key === 'financial_receipt') {
            return [
                'receipt' => (object) [
                    'id' => 0, 'status' => FinancialReceiptStatus::ISSUED, 'formatted_number' => 'EXEMPLO',
                    'received_on' => $date, 'issued_at' => $date, 'total_amount' => 60,
                    'payer_name' => 'Pagador de exemplo', 'payer_document' => null,
                    'payment_method' => PaymentMethod::PIX,
                    'payment_reference' => null, 'purpose' => 'Pagamento ilustrativo',
                    'bankAccount' => null, 'chartAccount' => null, 'notes' => 'Amostra sem valor financeiro.',
                    'items' => collect([(object) ['description' => 'Item de exemplo', 'reference' => '01',
                        'quantity' => 2, 'unit' => 'un', 'unit_price' => 30, 'total_amount' => 60]]),
                ],
                'receiverName' => 'Responsável de exemplo', 'amountInWords' => 'sessenta reais',
            ];
        }
        if (in_array($key, ['project_associate_receipt', 'associate_portal_receipt', 'customer_billing_receipt', 'customer_organization_receipt'], true)) {
            return $this->deliveryReceipt($key);
        }

        $row = [
            'delivery_date' => $date->format('d/m/Y'), 'project' => 'Projeto de exemplo', 'customer' => 'Cliente de exemplo',
            'associate' => 'Associado de exemplo', 'product' => 'Produto de exemplo', 'quantity' => 20,
            'unit_price' => 3, 'gross_value' => 60, 'admin_fee' => 3, 'net_value' => 57,
            'status_value' => 'approved', 'status' => 'Aprovada',
        ];

        return [
            'filters' => ['project' => $row['project']],
            'groups' => [[
                'associate_name' => $row['associate'], 'product_name' => $row['product'], 'unit' => 'kg',
                'deliveries_count' => 1, 'total_quantity' => 20, 'gross_value' => 60, 'admin_fee' => 3,
                'net_value' => 57, 'deliveries' => [$row],
            ]],
            'totals' => ['associates_count' => 1, 'products_count' => 1, 'deliveries_count' => 1,
                'total_quantity' => 20, 'total_gross' => 60, 'total_admin_fee' => 3, 'total_net' => 57],
        ];
    }

    private function deliveryReceipt(string $key): array
    {
        $date = now('America/Sao_Paulo');
        $project = (new SalesProject())->forceFill(['title' => 'Projeto de exemplo']);
        $customer = (new Customer())->forceFill(['id' => 1, 'name' => 'Cliente de exemplo']);
        $row = [
            'product' => 'Produto de exemplo', 'product_name' => 'Produto de exemplo', 'unit' => 'kg',
            'delivery_date' => $date->toDateString(), 'quantity' => 20, 'unit_price' => 3,
            'gross' => 60, 'admin_fee' => 3, 'net' => 57, 'customer_name' => $customer->name, 'customer_id' => 1,
        ];
        $dates = ['issued_at' => $date, 'from_date' => $date, 'to_date' => $date, 'year' => $date->year, 'number' => 1];
        $productTotals = [$row + ['total_quantity' => 20, 'total_gross' => 60, 'total_net' => 57, 'adjustments' => -3]];
        if (in_array($key, ['project_associate_receipt', 'associate_portal_receipt'], true)) {
            $receipt = (new AssociateReceipt())->forceFill($dates)->setRelation('project', $project);
            $associate = (new Associate())->forceFill(['name' => 'Associado de exemplo'])->setRelation('user', null);
            $product = $row + ['distributions' => [$row]];

            return compact('receipt', 'project', 'associate') + [
                'summary' => ['gross_value' => 60, 'admin_fee' => 3, 'net_value' => 57, 'deliveries_count' => 1, 'total_quantity' => 20],
                'productsSummary' => [$product], 'productsByDate' => [$product], 'productTotals' => $productTotals, 'is_preview' => true,
            ];
        }

        $receipt = (new CustomerBillingReceipt())->forceFill($dates + ['status' => 'pending_payment'])->setRelation('project', $project);
        $organization = (new Organization())->forceFill(['name' => 'Organização compradora de exemplo']);
        $customers = collect([$customer->forceFill(['report_name' => $customer->name])]);

        return compact('receipt', 'project', 'customer', 'customers', 'organization', 'productTotals') + [
            'totalGross' => 60, 'totalFees' => 3, 'totalNet' => 57, 'feeBreakdown' => [],
            'periodLabel' => $date->format('d/m/Y'), 'productRows' => [$row], 'is_draft_preview' => true,
            'multiplePriceTables' => false,
            'priceGroups' => [[
                'customers' => $customers,
                'table' => [$row + ['by_customer' => [1 => 20], 'total_qty' => 20, 'total_gross' => 60]],
                'subtotal_gross' => 60, 'subtotal_net' => 57,
            ]],
        ];
    }
}
