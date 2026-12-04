<?php

namespace App\Services;

use App\Enums\CustomerReceiptStatus;
use App\Models\Associate;
use App\Models\AssociateReceiptPayment;
use App\Models\CustomerBillingReceipt;
use App\Models\CustomerReceiptPayment;
use App\Models\ProductionDelivery;
use App\Models\ServiceOrder;
use App\Models\ServiceObligation;
use App\Models\ServiceProvider;
use App\Models\Tenant;
use App\Models\User;
use App\Services\Accounting\AccountingAccessService;
use App\Support\FinancialAmount;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

final class HubActivity
{
    public const PROVIDER_ROLES = ['service_provider', 'tratorista', 'motorista', 'diarista', 'tecnico'];
    public const FINANCE_ROLES = ['super_admin', 'admin', 'financeiro', 'tesoureiro'];

    public function canViewBillingTotals(User $user, int $tenantId): bool
    {
        return $user->hasRoleInTenant(self::FINANCE_ROLES, $tenantId)
            && $user->can('view_accounting_processes')
            && ! app(AccountingAccessService::class)->isRestricted($user, $tenantId);
    }

    public function finances(User $user, Tenant $tenant, bool $member, bool $provider, bool $organization): array
    {
        $groups = [];
        if ($member) {
            $associate = Associate::query()->where('tenant_id', $tenant->id)->where('user_id', $user->id)->first();
            if ($associate) {
                $summary = app(AssociateFinancialSummaryService::class)->summary($tenant->id, $associate->id);
                $groups['Entregas'] = [
                    'Recebido' => $summary['paid'], 'A receber' => $summary['receivable'],
                    'Aguardando emissão' => $summary['unbilled'], 'Taxas registradas' => $summary['total_fees'],
                ];
            }
        }
        if ($provider) {
            $providerIds = ServiceProvider::query()->where('tenant_id', $tenant->id)->where('user_id', $user->id)
                ->where('status', true)->pluck('id');
            if ($providerIds->isNotEmpty()) {
                $amounts = ServiceObligation::query()->where('tenant_id', $tenant->id)
                    ->whereIn('service_provider_id', $providerIds)->where('direction', 'payable')->where('status', '!=', 'cancelled')
                    ->withSum(['allocations as settled_amount' => fn ($query) => $query
                        ->whereHas('paymentEvent', fn ($query) => $query->whereIn('status', ['confirmed', 'reversed']))], 'amount')
                    ->cursor()->reduce(function (array $totals, ServiceObligation $obligation): array {
                        $obligation->setAttribute('settled_amount', $obligation->settled_amount ?? 0);

                        return [$totals[0] + $obligation->paidCents(), $totals[1] + $obligation->balanceCents()];
                    }, [0, 0]);
                $groups['Serviços'] = ['Recebido' => $amounts[0] / 100, 'A receber' => $amounts[1] / 100];
            }
        }
        if ($organization) {
            [$paid, $receivable] = CustomerBillingReceipt::query()->where('tenant_id', $tenant->id)
                ->whereIn('status', [CustomerReceiptStatus::PENDING_PAYMENT->value, CustomerReceiptStatus::PARTIALLY_PAID->value, CustomerReceiptStatus::PAID->value])
                ->select(['id', 'status', 'amount_paid', 'total_net'])->cursor()
                ->reduce(function (array $totals, CustomerBillingReceipt $receipt): array {
                    $remaining = $receipt->status === CustomerReceiptStatus::PAID ? '0.00'
                        : FinancialAmount::remaining($receipt->total_net, $receipt->amount_paid);

                    return [
                        bcadd($totals[0], $receipt->amount_paid ?? '0.00', 2),
                        bcadd($totals[1], $remaining, 2),
                    ];
                }, ['0.00', '0.00']);
            $groups['Faturamentos da organização'] = ['Recebido' => $paid, 'A receber' => $receivable];
        }

        return $groups;
    }
    public function agenda(User $user, Tenant $tenant, ?CarbonImmutable $start = null): array
    {
        $today = CarbonImmutable::today('America/Sao_Paulo');
        $start ??= $today;
        $end = $start->addDays(6);
        $date = 'DATE(COALESCE(scheduled_at, scheduled_date))';
        $query = ServiceOrder::query()->where('tenant_id', $tenant->id)
            ->whereIn('service_provider_id', ServiceProvider::query()->select('id')
                ->where('tenant_id', $tenant->id)->where('user_id', $user->id)->where('status', true))
            ->where('status', '!=', 'cancelled')
            ->where(fn ($query) => $query->whereNull('operational_status')->orWhereNotIn('operational_status', ['cancelled', 'draft'])
                ->orWhere(fn ($legacy) => $legacy->where('operational_status', 'draft')->whereNull('service_version_id')));
        $counts = $query->whereRaw("$date BETWEEN ? AND ?", [$start->toDateString(), $end->toDateString()])
            ->selectRaw("$date AS day, COUNT(*) AS total")->groupByRaw($date)->pluck('total', 'day');
        $days = collect(range(0, 6))->map(function (int $offset) use ($start, $counts, $today): array {
            $day = $start->addDays($offset);

            return ['label' => $day->format('d/m'), 'weekday' => $day->locale('pt_BR')->translatedFormat('D'),
                'date' => $day->toDateString(), 'today' => $day->equalTo($today),
                'count' => (int) $counts->get($day->toDateString(), 0)];
        });

        $total = $days->sum('count');

        return [
            'title' => 'Minha agenda',
            'unit' => $total === 1 ? 'ordem agendada' : 'ordens agendadas',
            'url' => route('provider.dashboard', ['tenant' => $tenant->slug]),
            'days' => $days,
            'total' => $total,
            'period' => $start->format('d/m').' - '.$end->format('d/m'),
            'previous' => $start->subWeek()->toDateString() >= '1000-01-01' ? $start->subWeek()->toDateString() : null,
            'next' => $start->addWeek()->toDateString() <= '9998-12-25' ? $start->addWeek()->toDateString() : null,
        ];
    }

    public function financeMonth(User $user, Tenant $tenant, bool $member, bool $provider, bool $organization, CarbonImmutable $month): array
    {
        $start = $month->startOfMonth();
        $end = $start->addMonth();
        $queries = [];
        if ($member) {
            $queries['Entregas'] = AssociateReceiptPayment::query()->where('tenant_id', $tenant->id)
                ->whereHas('receipt', fn ($query) => $query->where('tenant_id', $tenant->id)
                    ->whereIn('associate_id', Associate::query()->where('tenant_id', $tenant->id)->where('user_id', $user->id)->select('id')));
        }
        if ($provider) {
            $queries['Serviços'] = DB::table('service_payment_allocations as allocation')
                ->join('service_payment_events as event', 'event.id', '=', 'allocation.service_payment_event_id')
                ->join('service_obligations as obligation', 'obligation.id', '=', 'allocation.service_obligation_id')
                ->where('allocation.tenant_id', $tenant->id)->where('event.tenant_id', $tenant->id)
                ->where('obligation.tenant_id', $tenant->id)->where('obligation.direction', 'payable')
                ->whereIn('event.status', ['confirmed', 'reversed'])
                ->whereIn('obligation.service_provider_id', ServiceProvider::query()->where('tenant_id', $tenant->id)
                    ->where('user_id', $user->id)->where('status', true)->select('id'));
        }
        if ($organization) {
            $queries['Faturamentos da organização'] = CustomerReceiptPayment::query()->where('tenant_id', $tenant->id)
                ->whereHas('receipt', fn ($query) => $query->where('tenant_id', $tenant->id)->where('status', '!=', 'draft'));
        }

        $series = [];
        foreach ($queries as $label => $query) {
            [$date, $amount] = $label === 'Serviços' ? ['event.payment_date', 'allocation.amount'] : ['payment_date', 'amount'];
            $values = $query->where($date, '>=', $start->toDateString())->where($date, '<', $end->toDateString())
                ->selectRaw("DATE($date) as day, SUM($amount) as total")->groupByRaw("DATE($date)")->pluck('total', 'day');
            $days = collect(range(0, $start->daysInMonth - 1))->map(function (int $index) use ($start, $values): array {
                $date = $start->addDays($index);

                return ['date' => $date, 'amount' => (float) $values->get($date->toDateString(), 0)];
            });
            $series[$label] = ['days' => $days, 'max' => max(.01, $days->max(fn ($day) => abs($day['amount']))),
                'total' => $days->sum('amount'), 'hasActivity' => $days->contains(fn ($day) => $day['amount'] != 0)];
        }

        return ['label' => ucfirst($start->locale('pt_BR')->translatedFormat('F \d\e Y')),
            'previous' => $start->format('Y-m') === '1000-01' ? null : $start->subMonth()->format('Y-m'),
            'next' => $start->format('Y-m') === '9998-12' ? null : $end->format('Y-m'), 'series' => $series];
    }

    public function deliveries(User $user, Tenant $tenant, bool $personal, CarbonImmutable $month): array
    {
        $start = $month->startOfMonth();
        $end = $start->addMonth();
        $today = CarbonImmutable::today('America/Sao_Paulo')->toDateString();
        $query = ProductionDelivery::query()->where('tenant_id', $tenant->id)->whereNull('parent_delivery_id');
        if ($personal) {
            $query->whereIn('associate_id', Associate::query()->select('id')
                ->where('tenant_id', $tenant->id)->where('user_id', $user->id));
        }
        $counts = $query->where('delivery_date', '>=', $start->toDateString())
            ->where('delivery_date', '<', $end->toDateString())
            ->selectRaw('DATE(delivery_date) AS day, COUNT(*) AS total')->groupByRaw('DATE(delivery_date)')->pluck('total', 'day');
        $days = collect(range(0, $start->daysInMonth - 1))->map(function (int $offset) use ($start, $counts, $today): array {
            $day = $start->addDays($offset);
            $date = $day->toDateString();

            return ['date' => $date, 'day' => $day->day, 'count' => (int) $counts->get($date, 0), 'today' => $date === $today];
        });
        $total = $days->sum('count');

        return [
            'month' => $start->format('Y-m'),
            'label' => ucfirst($start->locale('pt_BR')->translatedFormat('F \d\e Y')),
            'previous' => $start->format('Y-m') === '1000-01' ? null : $start->subMonth()->format('Y-m'),
            'next' => $start->format('Y-m') === '9998-12' ? null : $end->format('Y-m'),
            'days' => $days,
            'total' => $total,
            'max' => max(1, $days->max('count')),
            'title' => $personal ? 'Minhas entregas' : 'Entregas registradas',
            'url' => route($personal ? 'associate.deliveries' : 'delivery.projects-list', ['tenant' => $tenant->slug]),
        ];
    }
}
