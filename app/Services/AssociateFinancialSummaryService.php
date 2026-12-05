<?php

namespace App\Services;

use App\Enums\BillingStatus;
use App\Enums\DeliveryStatus;
use App\Enums\ReceiptStatus;
use App\Models\Associate;
use App\Models\AssociateLedger;
use App\Models\AssociateReceipt;
use App\Models\AssociateReceiptPayment;
use App\Models\ProductionDelivery;
use App\Models\SalesProject;
use App\Support\Decimal;
use App\Support\FinancialAmount;
use Brick\Math\BigDecimal;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

class AssociateFinancialSummaryService
{
    public function distributionQuery(int $tenantId, int $associateId, ?int $projectId = null): Builder
    {
        return ProductionDelivery::query()
            ->where('production_deliveries.tenant_id', $tenantId)
            ->where('production_deliveries.associate_id', $associateId)
            ->whereNotNull('production_deliveries.parent_delivery_id')
            ->where('production_deliveries.status', DeliveryStatus::APPROVED->value)
            ->when($projectId, fn (Builder $query) => $query->where('production_deliveries.sales_project_id', $projectId));
    }

    public function receiptQuery(int $tenantId, int $associateId, ?int $projectId = null): Builder
    {
        return AssociateReceipt::query()
            ->where('tenant_id', $tenantId)
            ->where('associate_id', $associateId)
            ->when($projectId, fn (Builder $query) => $query->where('sales_project_id', $projectId));
    }

    public function summary(int $tenantId, int $associateId, ?int $projectId = null): array
    {
        $distributions = $this->distributionQuery($tenantId, $associateId, $projectId)
            ->with([
                'salesProject:id,tenant_id,admin_fee_percentage',
                'salesProject.fees',
                'associateReceipt',
            ])
            ->get([
                'id', 'tenant_id', 'sales_project_id', 'associate_id', 'parent_delivery_id',
                'quantity', 'unit_price', 'gross_value', 'admin_fee_amount', 'net_value', 'billing_status', 'paid',
                'associate_receipt_id',
            ]);
        $resolved = $this->resolveDistributions($distributions);
        $gross = $resolved['gross'];
        $fees = $resolved['fees'];
        $net = $resolved['net'];
        $activeReceiptStatuses = [
            ReceiptStatus::PENDING_PAYMENT->value,
            ReceiptStatus::PARTIALLY_PAID->value,
            ReceiptStatus::PAID->value,
        ];
        $receiptGroups = $distributions
            ->filter(fn (ProductionDelivery $distribution) => $distribution->associateReceipt
                && in_array($distribution->associateReceipt->status?->value, $activeReceiptStatuses, true))
            ->groupBy('associate_receipt_id');
        $issuedReceipts = $this->receiptQuery($tenantId, $associateId, $projectId)
            ->whereIn('status', $activeReceiptStatuses)->get(['id', 'status', 'total_net', 'amount_paid', 'issued_at']);

        $paymentTotals = AssociateReceiptPayment::query()
            ->where('tenant_id', $tenantId)
            ->whereIntegerInRaw('associate_receipt_id', $issuedReceipts->modelKeys())
            ->selectRaw('associate_receipt_id, COALESCE(SUM(amount), 0) as paid_total')
            ->groupBy('associate_receipt_id')
            ->pluck('paid_total', 'associate_receipt_id');

        $unbilled = 0.0;
        $legacyBilled = 0.0;
        $legacyPaid = 0.0;
        $receiptIssued = $receiptPaid = $receiptIssuedThisMonth = Decimal::of('0.00');
        $currentMonth = now()->format('Y-m');

        foreach ($issuedReceipts as $receipt) {
            $items = $receiptGroups->get($receipt->id, collect());
            $receiptNet = $this->approvedPayable($receipt) ?? Decimal::of(FinancialAmount::cents(
                $items->sum(fn (ProductionDelivery $distribution) => $resolved['items'][$distribution->id]['net'] ?? 0),
            ));
            $paidAmount = Decimal::of(FinancialAmount::cents($paymentTotals[$receipt->id] ?? $receipt->amount_paid));
            if ($receipt->status === ReceiptStatus::PAID && ! $paidAmount->isPositive()) {
                $paidAmount = $receiptNet;
            }

            $receiptIssued = $receiptIssued->plus($receiptNet);
            $receiptPaid = $receiptPaid->plus(BigDecimal::min($receiptNet, $paidAmount));
            if ($receipt->issued_at?->format('Y-m') === $currentMonth) {
                $receiptIssuedThisMonth = $receiptIssuedThisMonth->plus($receiptNet);
            }
        }

        foreach ($distributions as $distribution) {
            $receipt = $distribution->associateReceipt;
            if ($receipt && in_array($receipt->status?->value, $activeReceiptStatuses, true)) {
                continue;
            }

            $resolvedNet = (float) ($resolved['items'][$distribution->id]['net'] ?? 0);
            if ($distribution->paid || $distribution->billing_status === BillingStatus::PAID) {
                $legacyPaid += $resolvedNet;
            } elseif ($distribution->billing_status === BillingStatus::BILLED && ! $receipt) {
                $legacyBilled += $resolvedNet;
            } else {
                $unbilled += $resolvedNet;
            }
        }

        $receivable = BigDecimal::max(0, $receiptIssued->minus($receiptPaid)->plus((string) $legacyBilled));
        $paid = $receiptPaid->plus((string) $legacyPaid);

        $paymentsThisMonth = (float) AssociateReceiptPayment::query()
            ->where('tenant_id', $tenantId)
            ->whereHas('receipt', function (Builder $query) use ($associateId, $projectId) {
                $query->where('associate_id', $associateId)
                    ->when($projectId, fn (Builder $query) => $query->where('sales_project_id', $projectId));
            })
            ->whereMonth('payment_date', now()->month)
            ->whereYear('payment_date', now()->year)
            ->sum('amount');

        return [
            'distribution_count' => $distributions->count(),
            'total_gross' => $gross,
            'total_fees' => $fees,
            'fee_breakdown' => $resolved['fee_breakdown'],
            'total_net' => $net,
            'unbilled' => $unbilled,
            'billed' => (float) (string) $receivable,
            'paid' => (float) (string) $paid,
            'receipt_issued' => (float) (string) $receiptIssued,
            'receipt_paid' => (float) (string) $receiptPaid,
            'receivable' => (float) (string) $receivable,
            // Saldo econômico do membro: toda distribuição aprovada ainda não
            // paga, mesmo antes de ser incluída em um comprovante.
            'outstanding' => (float) (string) $receivable->plus((string) $unbilled),
            'issued_this_month' => (float) (string) $receiptIssuedThisMonth,
            'paid_this_month' => $paymentsThisMonth,
            'legacy_billed' => $legacyBilled,
            'legacy_paid' => $legacyPaid,
            'balance' => (float) (string) $receivable,
            'total' => (float) (string) $receivable->plus($paid)->plus((string) $unbilled),
        ];
    }

    /**
     * Resolve valores pelo mesmo motor usado nos comprovantes. Grupos já
     * vinculados usam o snapshot congelado; os demais usam as taxas atuais.
     *
     * @return array{gross: float, fees: float, net: float, items: array<int, array{gross: float, fees: float, net: float}>}
     */
    public function resolveDistributions(Collection $distributions, ?SalesProject $project = null, ?AssociateReceipt $receipt = null): array
    {
        if ($distributions->isEmpty()) {
            return ['gross' => 0.0, 'fees' => 0.0, 'net' => 0.0, 'items' => [], 'fee_breakdown' => []];
        }

        $relations = ['associateReceipt'];
        if ($project) {
            $project->loadMissing('fees');
        } else {
            $relations[] = 'salesProject:id,tenant_id,admin_fee_percentage';
            $relations[] = 'salesProject.fees';
        }
        if ($receipt) {
            $relations = array_values(array_diff($relations, ['associateReceipt']));
        }
        if ($relations !== []) {
            $distributions->loadMissing($relations);
        }
        $groups = $distributions->groupBy(function (ProductionDelivery $distribution) use ($project, $receipt): string {
            $projectId = $project?->id ?? $distribution->sales_project_id;
            $receiptId = $receipt?->id ?? $distribution->associate_receipt_id ?? 'live';

            return $projectId.':'.$receiptId;
        });
        $items = [];
        $feeBreakdown = [];

        foreach ($groups as $group) {
            $first = $group->first();
            $groupProject = $project ?? $first->salesProject;
            $groupReceipt = $receipt ?? $first->associateReceipt;
            $data = ReceiptDataBuilder::fromDeliveries(
                $group,
                null,
                $groupProject,
                $groupReceipt?->fee_snapshot,
                true,
            );
            $items += $data['distributionFinancials'];

            foreach (($data['feeBreakdown']['fees'] ?? []) as $fee) {
                $key = implode('|', [
                    (string) ($fee['name'] ?? 'Taxa'),
                    (string) ($fee['nature'] ?? 'discount'),
                    (string) ($fee['label'] ?? ''),
                ]);
                $feeBreakdown[$key] ??= [
                    'name' => (string) ($fee['name'] ?? 'Taxa'),
                    'nature' => (string) ($fee['nature'] ?? 'discount'),
                    'label' => (string) ($fee['label'] ?? ''),
                    'amount' => 0.0,
                ];
                $feeBreakdown[$key]['amount'] += (float) ($fee['amount'] ?? 0);
            }
        }

        return [
            'gross' => (float) collect($items)->sum('gross'),
            'fees' => (float) collect($items)->sum('fees'),
            'net' => (float) collect($items)->sum('net'),
            'items' => $items,
            'fee_breakdown' => array_values($feeBreakdown),
        ];
    }

    public function receipts(int $tenantId, int $associateId, ?int $projectId = null, int $limit = 8): Collection
    {
        return $this->receiptQuery($tenantId, $associateId, $projectId)
            ->with([
                'project',
                'payments',
                'distributions' => fn ($query) => $query
                    ->whereNotNull('parent_delivery_id')
                    ->where('status', DeliveryStatus::APPROVED->value),
            ])
            ->orderByDesc('issued_at')
            ->orderByDesc('id')
            ->limit($limit)
            ->get();
    }

    /**
     * Show the approved receipt amounts. Legacy receipts without a valid
     * total can still show a reference from their current distributions.
     *
     * @return array{gross: float, fees: float, net: float, paid: float, remaining: float, distribution_count: int}
     */
    public function receiptTotals(AssociateReceipt $receipt): array
    {
        $receipt->loadMissing([
            'distributions' => fn ($query) => $query
                ->whereNotNull('parent_delivery_id')
                ->where('status', DeliveryStatus::APPROVED->value),
            'payments',
        ]);

        $distributions = $receipt->distributions;
        $approved = $this->approvedPayable($receipt);
        $resolved = $approved === null || $receipt->total_gross === null || $receipt->total_fees === null
            ? $this->resolveDistributions($distributions, $receipt->project, $receipt) : null;
        $gross = $approved !== null && $receipt->total_gross !== null ? (float) $receipt->total_gross : $resolved['gross'];
        $fees = $approved !== null && $receipt->total_fees !== null ? (float) $receipt->total_fees : $resolved['fees'];
        $net = $approved ?? Decimal::of(FinancialAmount::cents($resolved['net']));
        $paymentSum = Decimal::sum($receipt->payments->pluck('amount'));
        $paid = $paymentSum->isPositive() ? $paymentSum : Decimal::of(FinancialAmount::cents($receipt->amount_paid));
        if ($receipt->status === ReceiptStatus::PAID && ! $paid->isPositive()) {
            $paid = $net;
        }

        return [
            'gross' => $gross,
            'fees' => $fees,
            'net' => (float) (string) $net,
            'paid' => (float) (string) BigDecimal::min($net, $paid),
            'remaining' => (float) (string) BigDecimal::max(0, $net->minus($paid)),
            'distribution_count' => $distributions->count(),
        ];
    }

    private function approvedPayable(AssociateReceipt $receipt): ?BigDecimal
    {
        if (! in_array($receipt->status, [ReceiptStatus::PENDING_PAYMENT, ReceiptStatus::PARTIALLY_PAID, ReceiptStatus::PAID], true)
            || $receipt->total_net === null || ! Decimal::of($receipt->total_net)->isPositive()) {
            return null;
        }

        return Decimal::of(FinancialAmount::cents($receipt->total_net));
    }

    public function payments(int $tenantId, int $associateId, ?int $projectId = null, int $limit = 10): Collection
    {
        return AssociateReceiptPayment::query()
            ->where('tenant_id', $tenantId)
            ->whereHas('receipt', function (Builder $query) use ($associateId, $projectId) {
                $query->where('associate_id', $associateId)
                    ->when($projectId, fn (Builder $query) => $query->where('sales_project_id', $projectId));
            })
            ->with('receipt.project')
            ->orderByDesc('payment_date')
            ->orderByDesc('id')
            ->limit($limit)
            ->get();
    }

    public function ledgerBalance(Associate $associate): float
    {
        return (float) (AssociateLedger::query()
            ->where('tenant_id', $associate->tenant_id)
            ->where('associate_id', $associate->id)
            ->latest('id')
            ->value('balance_after') ?? 0);
    }
}
