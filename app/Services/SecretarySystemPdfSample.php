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
use App\Services\Accounting\AnalyticalDeliveryReport;
use App\Services\Documents\ProgramDeliveryReport;

class SecretarySystemPdfSample
{
    public const SUPPORTED = [
        AnalyticalDeliveryReport::KEY,
        ProgramDeliveryReport::KEY,
        ProgramDeliveryReport::PNAE_KEY,
        'deliveries_associate', 'deliveries_product', 'financial_receipt',
        'project_associate_receipt', 'associate_portal_receipt', 'customer_billing_receipt', 'customer_organization_receipt',
        'associate_receipt_payments', 'service_payment_receipt', 'pdv_receipt',
    ];

    public function data(string $key): array
    {
        $date = now();
        if (in_array($key, [ProgramDeliveryReport::KEY, ProgramDeliveryReport::PNAE_KEY], true)) {
            return ['report' => [
                'project' => 'Projeto de exemplo', 'contract' => null,
                'date_from' => $date->toDateString(), 'date_to' => $date->toDateString(), 'total' => '60.00',
                'members' => [['name' => 'Fornecedor de exemplo', 'cpf' => '00000000000', 'total' => '60.00', 'rows' => [[
                    'product' => 'Milho verde', 'unit' => 'kg', 'quantity' => '20.0000', 'price' => '3.0000', 'gross' => '60.00',
                ]]]],
            ]];
        }
        if ($key === AnalyticalDeliveryReport::KEY) {
            $period = $date->toDateString();
            $rows = collect([[
                'associate_id' => 1, 'associate' => 'Produtor de exemplo',
                'customer_id' => 1, 'customer' => 'Cliente de exemplo', 'organization' => 'Organização de exemplo',
                'product_id' => 1, 'product' => 'Milho verde', 'unit' => 'kg',
                'quantity' => '20.0000', 'unit_price' => '3.0000', 'gross' => '60.00', 'fees' => '3.00', 'net' => '57.00',
                'count' => 2, 'projects' => ['Projeto de exemplo'], 'date_from' => $period, 'date_to' => $period,
            ]]);

            return ['report' => AnalyticalDeliveryReport::presentation($rows, 'customer') + ['context' => [
                'Período das distribuições' => $date->copy()->startOfYear()->format('d/m/Y').' a '.$date->format('d/m/Y'),
                'Projetos com distribuições' => 'Projeto de exemplo',
            ]]];
        }
        if ($key === 'associate_receipt_payments') {
            return $this->deliveryReceipt('project_associate_receipt') + [
                'payments' => collect([(object) ['payment_date' => $date, 'payment_method' => 'Pix', 'document_number' => 'EXEMPLO', 'amount' => 57]]),
            ];
        }
        if ($key === 'service_payment_receipt') {
            return [
                'event' => (object) [
                    'status' => 'recorded', 'payment_method' => PaymentMethod::PIX->value,
                    'payment_date' => $date, 'created_at' => $date, 'amount' => 60, 'registrar' => null,
                    'metadata' => ['payer_name' => 'Pagador de exemplo', 'registered_by_name' => 'Operador de exemplo'],
                    'allocations' => collect([(object) ['obligation' => (object) ['number' => 'OS-EXEMPLO'], 'amount' => 60]]),
                ],
                'agreement' => null,
                'installments' => collect(),
                'title' => 'Recibo de pagamento',
                'subtitle' => 'EXEMPLO',
            ];
        }
        if ($key === 'pdv_receipt') {
            return ['sale' => (object) [
                'code' => 'EXEMPLO', 'created_at' => $date, 'status' => 'completed', 'priceTable' => null,
                'display_name' => 'Cliente de exemplo', 'creator' => (object) ['name' => 'Operador de exemplo'],
                'is_fiado' => false, 'subtotal' => 60, 'total' => 60, 'discount_amount' => 0, 'tax_amount' => 0,
                'change_amount' => 0, 'notes' => 'Venda de exemplo.',
                'items' => collect([(object) ['product' => (object) ['name' => 'Produto de exemplo', 'unit' => 'un'],
                    'quantity' => 2, 'unit_price' => 30, 'discount' => 0, 'total' => 60]]),
                'payments' => collect([(object) ['payment_method' => 'pix', 'amount' => 60]]),
            ]];
        }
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
            $receipt = (new AssociateReceipt())->forceFill($dates + ['total_net' => 57, 'amount_paid' => 57])->setRelation('project', $project);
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
