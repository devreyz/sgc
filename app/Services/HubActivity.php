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
                    return [
                        bcadd($totals[0], $receipt->amount_paid ?? '0.00', 2),
                        bcadd($totals[1], $receipt->remainingAmountDecimal(), 2),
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
        $rows = $query->where('delivery_date', '>=', $start->toDateString())
            ->where('delivery_date', '<', $end->toDateString())
            ->selectRaw('DATE(delivery_date) AS day, COUNT(*) AS total, COALESCE(SUM(quantity), 0) AS qty')
            ->groupByRaw('DATE(delivery_date)')
            ->get()
            ->keyBy('day');

        $days = collect(range(0, $start->daysInMonth - 1))->map(function (int $offset) use ($start, $rows, $today): array {
            $day = $start->addDays($offset);
            $date = $day->toDateString();
            $row = $rows->get($date);

            return [
                'date' => $date,
                'day' => $day->day,
                'count' => (int) ($row->total ?? 0),
                'quantity' => round((float) ($row->qty ?? 0), 3),
                'today' => $date === $today,
            ];
        });
        $total = $days->sum('count');
        $max = max(1, (int) $days->max('count'));

        // Grade fixa de 42 células (6 semanas, Dom–Sáb) para evitar flicker ao trocar de mês
        $gridStart = $start->subDays($start->dayOfWeek);
        $calendarCells = collect(range(0, 41))->map(function (int $offset) use ($gridStart, $start, $rows, $today): array {
            $day = $gridStart->addDays($offset);
            $date = $day->toDateString();
            $inMonth = $day->month === $start->month && $day->year === $start->year;
            $row = $inMonth ? $rows->get($date) : null;

            return [
                'date' => $date,
                'day' => $day->day,
                'in_month' => $inMonth,
                'count' => (int) ($row->total ?? 0),
                'quantity' => round((float) ($row->qty ?? 0), 3),
                'today' => $date === $today,
            ];
        })->all();

        return [
            'month' => $start->format('Y-m'),
            'label' => ucfirst($start->locale('pt_BR')->translatedFormat('F \d\e Y')),
            'previous' => $start->format('Y-m') === '1000-01' ? null : $start->subMonth()->format('Y-m'),
            'next' => $start->format('Y-m') === '9998-12' ? null : $end->format('Y-m'),
            'days' => $days,
            'calendar_cells' => $calendarCells,
            'active_days' => $days->filter(fn (array $d): bool => $d['count'] > 0)->count(),
            'total_quantity' => round((float) $days->sum('quantity'), 3),
            'total' => $total,
            'max' => $max,
            'title' => $personal ? 'Minhas entregas' : 'Entregas registradas',
            'url' => route($personal ? 'associate.deliveries' : 'delivery.projects-list', ['tenant' => $tenant->slug]),
        ];
    }

    public function deliveryAnalytics(User $user, Tenant $tenant, bool $personal, string $period = '90d'): array
    {
        $today = CarbonImmutable::today('America/Sao_Paulo');
        $start = match ($period) {
            '30d' => $today->subDays(29),
            '90d' => $today->subDays(89),
            '6m' => $today->subMonths(5)->startOfMonth(),
            'year' => $today->startOfYear(),
            default => null,
        };

        $base = ProductionDelivery::query()
            ->where('tenant_id', $tenant->id)
            ->whereNull('parent_delivery_id');

        if ($personal) {
            $base->whereIn('associate_id', Associate::query()->select('id')
                ->where('tenant_id', $tenant->id)->where('user_id', $user->id));
        }

        if ($start !== null) {
            $base->whereDate('delivery_date', '>=', $start->toDateString())
                ->whereDate('delivery_date', '<=', $today->toDateString());
        }

        $records = (clone $base)
            ->with('product:id,name,unit')
            ->get(['id', 'product_id', 'delivery_date', 'quantity', 'status']);

        $totalDeliveries = $records->count();
        $totalQuantity = round((float) $records->sum('quantity'), 3);
        $distinctProducts = $records->pluck('product_id')->filter()->unique()->count();

        // Linha do tempo agrupada por semana (30d) ou mês (demais períodos)
        $timeline = [];
        if ($period === '30d') {
            $buckets = [];
            for ($i = 4; $i >= 0; $i--) {
                $bucketEnd = $today->subDays($i * 6);
                $bucketStart = $bucketEnd->subDays(5);
                $key = $bucketStart->toDateString().'|'.$bucketEnd->toDateString();
                $buckets[$key] = [
                    'label' => $bucketStart->format('d/m'),
                    'start' => $bucketStart->toDateString(),
                    'end' => $bucketEnd->toDateString(),
                    'count' => 0,
                    'quantity' => 0.0,
                ];
            }
            foreach ($records as $rec) {
                $d = $rec->delivery_date?->toDateString();
                if (! $d) {
                    continue;
                }
                foreach ($buckets as &$bucket) {
                    if ($d >= $bucket['start'] && $d <= $bucket['end']) {
                        $bucket['count']++;
                        $bucket['quantity'] += (float) $rec->quantity;
                        break;
                    }
                }
                unset($bucket);
            }
            foreach ($buckets as $bucket) {
                $timeline[] = [
                    'label' => $bucket['label'],
                    'count' => $bucket['count'],
                    'quantity' => round($bucket['quantity'], 3),
                ];
            }
        } else {
            $grouped = $records->groupBy(fn (ProductionDelivery $r) => $r->delivery_date?->format('Y-m') ?: '');
            if ($period === '90d' || $period === '6m' || $period === 'year') {
                $cursor = ($start ?? $today->subMonths(5))->startOfMonth();
                $endMonth = $today->startOfMonth();
                while ($cursor->lessThanOrEqualTo($endMonth)) {
                    $key = $cursor->format('Y-m');
                    $items = $grouped->get($key, collect());
                    $timeline[] = [
                        'label' => ucfirst(rtrim($cursor->locale('pt_BR')->translatedFormat('M'), '.')),
                        'count' => $items->count(),
                        'quantity' => round((float) $items->sum('quantity'), 3),
                    ];
                    $cursor = $cursor->addMonth();
                }
            } else {
                $sortedKeys = $grouped->keys()->filter()->sort()->values()->take(-12);
                foreach ($sortedKeys as $key) {
                    $items = $grouped->get($key, collect());
                    $date = CarbonImmutable::createFromFormat('!Y-m', $key, 'America/Sao_Paulo');
                    $timeline[] = [
                        'label' => ucfirst(rtrim($date->locale('pt_BR')->translatedFormat('M/y'), '.')),
                        'count' => $items->count(),
                        'quantity' => round((float) $items->sum('quantity'), 3),
                    ];
                }
            }
        }

        $byProduct = $records
            ->groupBy(fn (ProductionDelivery $r) => (string) ($r->product?->name ?: 'Produto'))
            ->map(fn ($items, string $name): array => [
                'name' => $name,
                'count' => $items->count(),
                'quantity' => round((float) $items->sum('quantity'), 3),
                'unit' => (string) ($items->first()?->product?->unit ?: 'un'),
            ])
            ->sortByDesc('quantity')
            ->values()
            ->take(6)
            ->all();

        $statusLabels = [
            'approved' => 'Aprovadas',
            'pending' => 'Pendentes',
            'rejected' => 'Recusadas',
            'cancelled' => 'Canceladas',
        ];
        $byStatus = $records
            ->groupBy(fn (ProductionDelivery $r) => $r->status instanceof \BackedEnum ? $r->status->value : (string) $r->status)
            ->map(fn ($items, string $status): array => [
                'status' => $status,
                'label' => $statusLabels[$status] ?? ucfirst($status),
                'count' => $items->count(),
            ])
            ->values()
            ->all();

        return [
            'period' => $period,
            'total_deliveries' => $totalDeliveries,
            'total_quantity' => $totalQuantity,
            'distinct_products' => $distinctProducts,
            'timeline' => $timeline,
            'by_product' => $byProduct,
            'by_status' => $byStatus,
        ];
    }

    public function deliveryDay(User $user, Tenant $tenant, bool $personal, string $date): array
    {
        $day = CarbonImmutable::createFromFormat('!Y-m-d', $date, 'America/Sao_Paulo');
        $query = ProductionDelivery::query()
            ->where('tenant_id', $tenant->id)
            ->whereNull('parent_delivery_id')
            ->whereDate('delivery_date', $date);

        if ($personal) {
            $query->whereIn('associate_id', Associate::query()->select('id')
                ->where('tenant_id', $tenant->id)->where('user_id', $user->id));
        }

        $deliveries = $query
            ->with([
                'product:id,name,unit,icon_key,global_product_id',
                'product.globalProduct:id,icon_key',
                'salesProject:id,title',
                'associate:id,tenant_id,user_id,nickname',
                'associate.user:id,name',
                'distributions:id,parent_delivery_id,quantity',
            ])
            ->orderBy('id')
            ->get();

        $statusLabels = [
            'approved' => 'Aprovada',
            'pending' => 'Pendente',
            'rejected' => 'Recusada',
            'cancelled' => 'Cancelada',
            'draft' => 'Rascunho',
        ];

        $items = $deliveries->map(function (ProductionDelivery $delivery) use ($tenant, $personal, $statusLabels): array {
            $status = $delivery->status instanceof \BackedEnum ? $delivery->status->value : (string) $delivery->status;
            $unit = (string) ($delivery->product?->unit ?: 'un');
            $distributed = round((float) $delivery->distributions->sum('quantity'), 3);
            $producer = null;
            if (! $personal && $delivery->associate) {
                $name = trim((string) $delivery->associate->display_name);
                $nick = trim((string) ($delivery->associate->nickname ?? ''));
                if ($name && $nick && mb_strtolower($nick) !== mb_strtolower($name)) {
                    $producer = "{$name} ({$nick})";
                } else {
                    $producer = $name ?: ($nick ?: 'Produtor');
                }
            }

            $projectUrl = null;
            if ($delivery->sales_project_id) {
                $routeName = $personal ? 'associate.projects.show' : 'delivery.project-deliveries';
                if (\Illuminate\Support\Facades\Route::has($routeName)) {
                    $projectUrl = route($routeName, [
                        'tenant' => $tenant->slug,
                        'project' => $delivery->sales_project_id,
                    ]);
                }
            }

            return [
                'product' => (string) ($delivery->product?->name ?: 'Produto'),
                'unit' => $unit,
                'product_icon_url' => $delivery->product?->icon_url ?: null,
                'quantity' => round((float) $delivery->quantity, 3),
                'distributed_quantity' => $distributed,
                'project' => (string) ($delivery->salesProject?->title ?: ''),
                'producer' => $producer,
                'status' => $status,
                'status_label' => $statusLabels[$status] ?? ucfirst($status),
                'notes' => $delivery->notes ? \Illuminate\Support\Str::limit(trim((string) $delivery->notes), 160) : null,
                'project_url' => $projectUrl,
            ];
        })->values();

        $byStatus = $items
            ->groupBy('status')
            ->map(fn ($group, string $status): array => [
                'status' => $status,
                'label' => $statusLabels[$status] ?? ucfirst($status),
                'count' => $group->count(),
            ])
            ->values()
            ->all();

        return [
            'date' => $date,
            'short_date' => $day->format('d/m/Y'),
            'label' => ucfirst($day->locale('pt_BR')->translatedFormat('l, d \d\e F \d\e Y')),
            'personal' => $personal,
            'total_deliveries' => $items->count(),
            'total_quantity' => round((float) $items->sum('quantity'), 3),
            'distinct_products' => $items->pluck('product')->unique()->count(),
            'portal_url' => route($personal ? 'associate.deliveries' : 'delivery.projects-list', ['tenant' => $tenant->slug]),
            'by_status' => $byStatus,
            'items' => $items->all(),
        ];
    }
}
