<?php

namespace App\Services;

use App\Enums\ProjectStatus;
use App\Enums\ReceiptStatus;
use App\Enums\ServiceOrderPaymentStatus;
use App\Enums\ServiceOrderStatus;
use App\Models\Associate;
use App\Models\AssociateLedger;
use App\Models\ProductionDelivery;
use App\Models\SalesProject;
use App\Models\ServiceObligation;
use App\Models\ServiceOrder;
use App\Models\ServiceProvider;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Schema;

final class AssociatePortalActivity
{
    public function __construct(
        private readonly AssociateFinancialSummaryService $financial,
        private readonly AssociativeContributions $contributions,
    ) {}

    /** @return array{projects: bool, deliveries: bool, sales: bool, ledger: bool, contributions: bool} */
    public function visibility(Associate $associate): array
    {
        $tenantId = $associate->tenant_id;
        $hasDeliveries = Schema::hasTable('production_deliveries');
        $projects = Schema::hasTable('sales_projects') && $this->projects($associate)->exists();
        $deliveries = $hasDeliveries && $this->deliveries($associate)->exists();
        $sales = ($hasDeliveries && $this->financial->distributionQuery($tenantId, $associate->id)->exists())
            || (Schema::hasTable('associate_receipts') && $this->financial->receiptQuery($tenantId, $associate->id)
                ->whereIn('status', [ReceiptStatus::PENDING_PAYMENT, ReceiptStatus::PARTIALLY_PAID, ReceiptStatus::PAID])->exists());

        return [
            'projects' => $projects,
            'deliveries' => $hasDeliveries && ($projects || $deliveries),
            'sales' => $sales,
            'ledger' => $sales || (Schema::hasTable('associate_ledgers') && AssociateLedger::query()
                ->where('tenant_id', $tenantId)->where('associate_id', $associate->id)->exists()),
            'contributions' => $this->contributions->visibleToMember($tenantId, $associate->id),
        ];
    }

    public function projects(Associate $associate): Builder
    {
        $hasParticipants = Schema::hasTable('project_associates');
        $hasDeliveries = Schema::hasTable('production_deliveries');

        return SalesProject::query()->where('tenant_id', $associate->tenant_id)
            ->where('status', '!=', ProjectStatus::DRAFT)
            ->where(function (Builder $query) use ($associate, $hasParticipants, $hasDeliveries) {
                if ($hasParticipants) {
                    $query->whereHas('projectAssociates', fn (Builder $participants) => $participants
                        ->where('tenant_id', $associate->tenant_id)->where('associate_id', $associate->id)->where('status', 'active'));
                }
                if ($hasDeliveries) {
                    $query->orWhere(fn (Builder $open) => $open->where('restrict_participants', false)
                        ->whereHas('deliveries', fn (Builder $deliveries) => $deliveries
                            ->where('tenant_id', $associate->tenant_id)->where('associate_id', $associate->id)));
                }
                if (! $hasParticipants && ! $hasDeliveries) {
                    $query->whereRaw('1 = 0');
                }
            });
    }

    public function deliveries(Associate $associate): Builder
    {
        return ProductionDelivery::query()->where('tenant_id', $associate->tenant_id)
            ->where('associate_id', $associate->id)->whereNull('parent_delivery_id');
    }

    /** @return array{paid: int, due: int}|null Amounts in cents. */
    public function serviceIncome(Associate $associate): ?array
    {
        if (! $associate->user_id || ! Schema::hasTable('service_providers')) {
            return null;
        }

        $tenantId = $associate->tenant_id;
        $providerIds = ServiceProvider::withTrashed()->where('tenant_id', $tenantId)->where('user_id', $associate->user_id)->pluck('id');
        if ($providerIds->isEmpty()) {
            return null;
        }

        $paid = $due = 0;
        if (Schema::hasTable('service_obligations')) {
            $obligations = ServiceObligation::query()->where('tenant_id', $tenantId)->whereIn('service_provider_id', $providerIds)
                ->where('direction', 'payable')->where('status', '!=', 'cancelled')
                ->select(['id', 'principal_amount', 'adjustment_amount', 'status'])
                ->withSum(['allocations as settled_amount' => fn ($allocations) => $allocations->where('tenant_id', $tenantId)
                    ->whereHas('paymentEvent', fn ($events) => $events->where('tenant_id', $tenantId)->whereIn('status', ['confirmed', 'reversed']))], 'amount')
                ->get();
            foreach ($obligations as $obligation) {
                $obligation->settled_amount ??= 0;
                $paid += $obligation->paidCents();
                $due += $obligation->balanceCents();
            }
        }

        if (Schema::hasTable('service_orders') && Schema::hasTable('service_order_payments')) {
            $legacy = ServiceOrder::query()->where('tenant_id', $tenantId)->whereIn('service_provider_id', $providerIds)
                ->whereIn('status', [ServiceOrderStatus::COMPLETED, ServiceOrderStatus::AWAITING_PAYMENT, ServiceOrderStatus::BILLED, ServiceOrderStatus::PAID])
                ->where('provider_payment', '>', 0)
                ->where(fn (Builder $query) => $query->whereNull('provider_payment_status')->orWhere('provider_payment_status', '!=', ServiceOrderPaymentStatus::CANCELLED))
                ->when(Schema::hasTable('service_executions'), fn (Builder $query) => $query->whereDoesntHave('execution'))
                ->withSum(['providerPayments as settled_amount' => fn ($payments) => $payments->where('tenant_id', $tenantId)
                    ->whereIn('status', [ServiceOrderPaymentStatus::PAID, ServiceOrderPaymentStatus::BILLED])], 'amount')->get();
            foreach ($legacy as $order) {
                $total = Services\ServiceMoney::cents($order->provider_payment);
                $received = $order->settled_amount === null
                    && in_array($order->provider_payment_status, [ServiceOrderPaymentStatus::PAID, ServiceOrderPaymentStatus::BILLED], true)
                    ? $total : Services\ServiceMoney::cents($order->settled_amount ?? 0);
                $paid += $received;
                $due += max(0, $total - $received);
            }
        }

        return $paid > 0 || $due > 0 ? compact('paid', 'due') : null;
    }
}
