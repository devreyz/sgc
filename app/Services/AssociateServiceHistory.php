<?php

namespace App\Services;

use App\Enums\ServiceOrderPaymentStatus;
use App\Enums\ServiceOrderStatus;
use App\Models\Associate;
use App\Models\ServiceOrder;
use App\Services\Services\ServiceMoney;
use Illuminate\Contracts\Pagination\Paginator;

final class AssociateServiceHistory
{
    public function paginate(Associate $associate): Paginator
    {
        $tenantId = $associate->tenant_id;

        return $associate->serviceOrders()->forTenant($tenantId)
            ->with([
                'service' => fn ($services) => $services->forTenant($tenantId)->select('id', 'name'),
                'serviceProvider' => fn ($providers) => $providers->forTenant($tenantId)->select('id', 'name'),
                'execution' => fn ($executions) => $executions->where('tenant_id', $tenantId),
                'execution.obligations' => fn ($debts) => $debts->where('tenant_id', $tenantId)
                    ->where('associate_id', $associate->id)->where('direction', 'receivable')
                    ->withSum(['allocations as settled_amount' => fn ($allocations) => $allocations
                        ->where('tenant_id', $tenantId)
                        ->whereHas('paymentEvent', fn ($events) => $events->where('tenant_id', $tenantId)
                            ->whereIn('status', ['confirmed', 'reversed']))], 'amount'),
            ])
            ->withSum(['clientPayments as legacy_paid' => fn ($payments) => $payments
                ->where('tenant_id', $tenantId)->whereIn('status', [ServiceOrderPaymentStatus::BILLED, ServiceOrderPaymentStatus::PAID])], 'amount')
            ->orderByRaw(ServiceOrder::FIELDWORK_DATE.' DESC')->orderByDesc('id')
            ->simplePaginate(15)->through(fn (ServiceOrder $order) => $this->present($order));
    }

    private function present(ServiceOrder $order): array
    {
        $execution = $order->execution;
        $state = $order->operational_status ?? $execution?->status;
        if (! $execution && in_array($state, [null, 'draft'], true)) {
            $state = $order->status?->value;
        }
        $finished = in_array($state, ['validated', 'completed', 'awaiting_payment', 'paid', 'billed'], true);
        $cancelled = $state === 'cancelled';
        $debts = $execution?->obligations->where('status', '!=', 'cancelled');
        $chargeCancelled = $execution
            ? $finished && $debts->isEmpty() && $execution->obligations->isNotEmpty()
            : $order->associate_payment_status === ServiceOrderPaymentStatus::CANCELLED;
        $hasFinancials = $finished && ! $chargeCancelled;

        $total = $paid = $due = 0;
        if ($hasFinancials && $execution) {
            foreach ($debts as $debt) {
                $debt->settled_amount ??= 0;
                $total += $debt->totalCents();
                $paid += $debt->paidCents();
                $due += $debt->balanceCents();
            }
        } elseif ($hasFinancials) {
            $total = ServiceMoney::cents($order->final_price ?? 0);
            $paid = ServiceMoney::cents($order->legacy_paid ?? 0);
            if ($order->legacy_paid === null && in_array($order->associate_payment_status, [ServiceOrderPaymentStatus::PAID, ServiceOrderPaymentStatus::BILLED], true)) {
                $paid = $total;
            }
            $due = max(0, $total - $paid);
        }

        $serviceDate = $order->execution_date ?? $order->scheduled_date ?? $order->scheduled_at;
        return [
            'number' => $order->number,
            'name' => data_get($execution?->catalog_snapshot, 'service.name') ?: ($order->service?->name ?? 'Serviço'),
            'provider' => data_get($order->provider_snapshot, 'name') ?? $order->serviceProvider?->name,
            'date' => $serviceDate?->format('d/m/Y'),
            'date_label' => $order->execution_date ? 'Realizado em' : 'Agendado para',
            'quantity' => $order->actual_quantity ?? ($finished ? ($execution?->quantity ?? $order->quantity) : null),
            'unit' => $execution?->unit ?? $order->unit,
            'state' => match ($state) {
                'validated', 'completed', 'awaiting_payment', 'paid', 'billed' => 'Concluído',
                'submitted', 'rejected' => 'Em conferência',
                'in_progress' => 'Em execução',
                'cancelled' => 'Cancelado',
                'scheduled' => 'Agendado',
                default => 'Em preparação',
            },
            'payment' => match (true) {
                $cancelled => 'Ordem cancelada',
                $chargeCancelled => 'Cobrança cancelada',
                ! $hasFinancials => 'Aguardando conclusão',
                $total <= 0 && $paid <= 0 => 'Sem cobrança',
                $due === 0 => 'Pago',
                $paid > 0 => 'Pago parcialmente',
                default => 'Em aberto',
            },
            'amounts' => $hasFinancials && ($total > 0 || $paid > 0) ? compact('total', 'paid', 'due') : null,
            'is_due' => $due > 0,
        ];
    }
}
