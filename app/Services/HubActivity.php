<?php

namespace App\Services;

use App\Enums\CustomerReceiptStatus;
use App\Models\Associate;
use App\Models\AssociateReceiptPayment;
use App\Models\CustomerBillingReceipt;
use App\Models\CustomerReceiptPayment;
use App\Models\ProductionDelivery;
use App\Models\SalesProject;
use App\Models\ServiceOrder;
use App\Models\ServiceObligation;
use App\Models\ServiceProvider;
use App\Models\Tenant;
use App\Models\User;
use App\Services\Accounting\AccountingAccessService;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

final class HubActivity
{
    public const PROVIDER_ROLES = ['service_provider', 'tratorista', 'motorista', 'diarista', 'tecnico'];
    public const FINANCE_ROLES = ['super_admin', 'admin', 'financeiro', 'tesoureiro'];

    public function canViewOrgServices(User $user, int $tenantId): bool
    {
        return $user->hasRoleInTenant(['super_admin', 'admin'], $tenantId)
            || $user->checkPermissionTo('view_service_management');
    }

    public function canViewOrgDeliveries(User $user, int $tenantId): bool
    {
        return $user->hasRoleInTenant(['super_admin', 'admin', 'registrador_entregas', 'visualizador_entregas'], $tenantId);
    }

    public function canViewAgenda(User $user, int $tenantId): bool
    {
        return $user->hasRoleInTenant(self::PROVIDER_ROLES, $tenantId)
            || $this->canViewOrgServices($user, $tenantId);
    }

    public function organizationOverview(User $user, Tenant $tenant): ?array
    {
        $isAdmin = $user->hasRoleInTenant(['super_admin', 'admin'], $tenant->id);
        $canServices = $this->canViewOrgServices($user, $tenant->id);
        $canDeliveries = $this->canViewOrgDeliveries($user, $tenant->id);

        if (! $canServices && ! $isAdmin && ! $canDeliveries) {
            return null;
        }

        $today = CarbonImmutable::today('America/Sao_Paulo');
        $monthStart = $today->startOfMonth();
        $monthEnd = $monthStart->addMonth();

        $metrics = [];

        if ($canServices && Schema::hasTable('service_orders')) {
            $base = $this->serviceOrdersBaseQuery($user, $tenant, true);
            $dateExpr = 'DATE(COALESCE(scheduled_at, scheduled_date, execution_date))';

            $ordersToday = (clone $base)
                ->whereRaw("$dateExpr = ?", [$today->toDateString()])
                ->count();

            $ordersOpen = (clone $base)
                ->where(fn (Builder $q) => $q
                    ->whereIn('operational_status', ['scheduled', 'in_progress'])
                    ->orWhere(fn (Builder $legacy) => $legacy->whereNull('operational_status')->whereIn('status', ['scheduled', 'in_progress', 'pending'])))
                ->count();

            $metrics[] = [
                'key' => 'orders_today',
                'label' => 'Ordens hoje',
                'value' => $ordersToday,
                'icon' => 'ph-calendar-check',
                'url' => \Illuminate\Support\Facades\Route::has('services.management.index')
                    ? route('services.management.index', ['tenant' => $tenant->slug])
                    : null,
            ];
            $metrics[] = [
                'key' => 'orders_open',
                'label' => 'Em aberto',
                'value' => $ordersOpen,
                'icon' => 'ph-clipboard-text',
                'url' => \Illuminate\Support\Facades\Route::has('services.management.index')
                    ? route('services.management.index', ['tenant' => $tenant->slug])
                    : null,
            ];
        }

        if ($canServices && Schema::hasTable('service_providers')) {
            $activeProviders = ServiceProvider::query()
                ->where('tenant_id', $tenant->id)
                ->where('status', true)
                ->count();

            $metrics[] = [
                'key' => 'active_providers',
                'label' => 'Prestadores',
                'value' => $activeProviders,
                'icon' => 'ph-users-three',
                'url' => \Illuminate\Support\Facades\Route::has('services.providers.index')
                    ? route('services.providers.index', ['tenant' => $tenant->slug])
                    : null,
            ];
        }

        if ($canDeliveries && Schema::hasTable('production_deliveries')) {
            $deliveriesMonth = ProductionDelivery::query()
                ->where('tenant_id', $tenant->id)
                ->whereNull('parent_delivery_id')
                ->where('delivery_date', '>=', $monthStart->toDateString())
                ->where('delivery_date', '<', $monthEnd->toDateString())
                ->count();

            $metrics[] = [
                'key' => 'deliveries_month',
                'label' => 'Entregas no mês',
                'value' => $deliveriesMonth,
                'icon' => 'ph-package',
                'url' => $this->deliveryPortalUrl($user, $tenant, false),
            ];
        } elseif ($isAdmin && Schema::hasTable('sales_projects')) {
            $activeProjects = SalesProject::query()
                ->where('tenant_id', $tenant->id)
                ->whereIn('status', ['active', 'in_progress', 'open'])
                ->count();

            $metrics[] = [
                'key' => 'active_projects',
                'label' => 'Projetos ativos',
                'value' => $activeProjects,
                'icon' => 'ph-folder-open',
                'url' => url('/admin'),
            ];
        }

        return $metrics ?: null;
    }

    public function operationalAlerts(User $user, Tenant $tenant): array
    {
        $isAdmin = $user->hasRoleInTenant(['super_admin', 'admin'], $tenant->id);
        $isRegistrar = $user->hasRoleInTenant('registrador_entregas', $tenant->id);
        $isFinance = $user->hasRoleInTenant(['tesoureiro', 'financeiro'], $tenant->id);

        if (! $isAdmin && ! $isRegistrar && ! $isFinance) {
            return ['allowed' => false, 'total' => 0];
        }

        $buyerRequestsCount = 0;
        $pendingTriageCount = 0;
        $assignedToMeCount = 0;
        $recentRequests = [];

        if (($isAdmin || $isRegistrar) && Schema::hasTable('buyer_requests')) {
            $hasWorkflow = Schema::hasColumn('buyer_requests', 'workflow_status');
            $hasAssigned = Schema::hasColumn('buyer_requests', 'assigned_to');

            $openRequests = \App\Models\BuyerRequest::withoutGlobalScopes()
                ->where('tenant_id', $tenant->id)
                ->whereNull('deleted_at')
                ->where('status', '!=', \App\Models\BuyerRequest::STATUS_CANCELLED)
                ->when($hasWorkflow, fn ($q) => $q->where(fn ($sub) => $sub->whereNull('workflow_status')->orWhereIn('workflow_status', [
                    \App\Models\BuyerRequest::WORKFLOW_PENDING,
                    \App\Models\BuyerRequest::WORKFLOW_FORWARDED,
                    \App\Models\BuyerRequest::WORKFLOW_IN_PROGRESS,
                ])))
                ->when(! $hasWorkflow, fn ($q) => $q->whereIn('status', [
                    \App\Models\BuyerRequest::STATUS_OPEN,
                    \App\Models\BuyerRequest::STATUS_PARTIALLY_FULFILLED,
                    \App\Models\BuyerRequest::STATUS_EXCEEDED,
                ]));

            $buyerRequestsCount = (clone $openRequests)->count();
            $pendingTriageCount = $hasWorkflow
                ? (clone $openRequests)->where(fn ($sub) => $sub->whereNull('workflow_status')->orWhere('workflow_status', \App\Models\BuyerRequest::WORKFLOW_PENDING))->count()
                : $buyerRequestsCount;
            $assignedToMeCount = ($hasAssigned)
                ? (clone $openRequests)->where('assigned_to', $user->id)->count()
                : 0;

            $recentRequests = (clone $openRequests)
                ->with(['organization:id,name,short_name', 'salesProject:id,title'])
                ->latest('id')
                ->limit(3)
                ->get()
                ->map(fn (\App\Models\BuyerRequest $req): array => [
                    'id' => $req->id,
                    'organization_name' => $req->organization?->short_name ?: ($req->organization?->name ?: 'Organização'),
                    'project_title' => $req->salesProject?->title ?: 'Projeto',
                    'workflow_label' => $hasWorkflow ? $req->workflowLabel() : $req->statusLabel(),
                    'workflow_tone' => $hasWorkflow ? $req->workflowTone() : $req->statusTone(),
                    'created_human' => $req->created_at?->diffForHumans() ?? '',
                    'url' => \Illuminate\Support\Facades\Route::has('delivery.buyer-requests.show')
                        ? route('delivery.buyer-requests.show', ['tenant' => $tenant->slug, 'buyerRequest' => $req->id])
                        : '#',
                ])
                ->all();
        }

        $limitRequestsCount = Schema::hasTable('buyer_project_limit_requests')
            ? \App\Models\BuyerProjectLimitRequest::withoutGlobalScopes()
                ->where('tenant_id', $tenant->id)
                ->where('status', \App\Models\BuyerProjectLimitRequest::STATUS_PENDING)
                ->count()
            : 0;

        $conferencesCount = ($isAdmin || $isRegistrar) && Schema::hasTable('buyer_delivery_conferences')
            ? \App\Models\BuyerDeliveryConference::withoutGlobalScopes()
                ->where('tenant_id', $tenant->id)
                ->whereIn('status', ['pending', 'in_review'])
                ->count()
            : 0;

        return [
            'allowed' => true,
            'total' => $buyerRequestsCount + $limitRequestsCount + $conferencesCount,
            'buyer_requests_count' => $buyerRequestsCount,
            'pending_triage_count' => $pendingTriageCount,
            'assigned_to_me_count' => $assignedToMeCount,
            'limit_requests_count' => $limitRequestsCount,
            'conferences_count' => $conferencesCount,
            'recent_requests' => $recentRequests,
            'manage_requests_url' => \Illuminate\Support\Facades\Route::has('delivery.buyer-requests.index')
                ? route('delivery.buyer-requests.index', ['tenant' => $tenant->slug])
                : null,
            'limit_requests_url' => \Illuminate\Support\Facades\Route::has('delivery.buyer-limit-requests.index')
                ? route('delivery.buyer-limit-requests.index', ['tenant' => $tenant->slug])
                : null,
        ];
    }

    private function deliveryPortalUrl(User $user, Tenant $tenant, bool $personal): string
    {
        if ($personal) {
            return route('associate.deliveries', ['tenant' => $tenant->slug]);
        }

        if ($user->hasRoleInTenant('registrador_entregas', $tenant->id) && \Illuminate\Support\Facades\Route::has('delivery.projects-list')) {
            return route('delivery.projects-list', ['tenant' => $tenant->slug]);
        }

        if ($user->hasRoleInTenant('visualizador_entregas', $tenant->id) && \Illuminate\Support\Facades\Route::has('delivery-viewer.index')) {
            return route('delivery-viewer.index', ['tenant' => $tenant->slug]);
        }

        return url('/admin');
    }

    private function serviceOrdersBaseQuery(User $user, Tenant $tenant, bool $organization): Builder
    {
        $query = ServiceOrder::query()
            ->where('tenant_id', $tenant->id)
            ->where('status', '!=', 'cancelled')
            ->where(fn ($query) => $query
                ->whereNull('operational_status')
                ->orWhereNotIn('operational_status', ['cancelled', 'draft'])
                ->orWhere(fn ($legacy) => $legacy->where('operational_status', 'draft')->whereNull('service_version_id')));

        if (! $organization) {
            $query->whereIn('service_provider_id', ServiceProvider::query()->select('id')
                ->where('tenant_id', $tenant->id)->where('user_id', $user->id)->where('status', true));
        }

        return $query;
    }

    public function canViewBillingTotals(User $user, int $tenantId): bool
    {
        return $user->hasRoleInTenant(self::FINANCE_ROLES, $tenantId)
            && $user->can('view_accounting_processes')
            && ! app(AccountingAccessService::class)->isRestricted($user, $tenantId);
    }

    public function finances(User $user, Tenant $tenant, bool $member, bool $provider, bool $organization): array
    {
        return $this->computeFinances($user, $tenant, $member, $provider, $organization, null);
    }

    public function financesForAssociate(Associate $associate, Tenant $tenant): array
    {
        return $this->computeFinances(null, $tenant, true, false, false, (int) $associate->id);
    }

    private function computeFinances(?User $user, Tenant $tenant, bool $member, bool $provider, bool $organization, ?int $associateId): array
    {
        $groups = [];
        if ($member) {
            $associate = $associateId !== null
                ? Associate::query()->where('tenant_id', $tenant->id)->whereKey($associateId)->first()
                : Associate::query()->where('tenant_id', $tenant->id)->where('user_id', $user?->id)->first();
            if ($associate) {
                $summary = app(AssociateFinancialSummaryService::class)->summary($tenant->id, $associate->id);
                $groups['Entregas'] = [
                    'Recebido' => $summary['paid'], 'A receber' => $summary['receivable'],
                    'Aguardando emissão' => $summary['unbilled'], 'Taxas registradas' => $summary['total_fees'],
                ];
            }
        }
        if ($provider && $user) {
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
        $query = $this->serviceOrdersBaseQuery($user, $tenant, false);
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

    public function agendaMonth(User $user, Tenant $tenant, bool $organization, CarbonImmutable $month): array
    {
        $start = $month->startOfMonth();
        $end = $start->addMonth();
        $today = CarbonImmutable::today('America/Sao_Paulo')->toDateString();
        $dateExpr = 'DATE(COALESCE(scheduled_at, scheduled_date, execution_date))';

        $rows = $this->serviceOrdersBaseQuery($user, $tenant, $organization)
            ->whereRaw("$dateExpr >= ?", [$start->toDateString()])
            ->whereRaw("$dateExpr < ?", [$end->toDateString()])
            ->selectRaw("$dateExpr AS day, COUNT(*) AS total, COUNT(DISTINCT service_provider_id) AS providers")
            ->groupByRaw($dateExpr)
            ->get()
            ->keyBy('day');

        $distinctProviders = $organization
            ? (int) $this->serviceOrdersBaseQuery($user, $tenant, true)
                ->whereRaw("$dateExpr >= ?", [$start->toDateString()])
                ->whereRaw("$dateExpr < ?", [$end->toDateString()])
                ->whereNotNull('service_provider_id')
                ->distinct('service_provider_id')
                ->count('service_provider_id')
            : 0;

        $days = collect(range(0, $start->daysInMonth - 1))->map(function (int $offset) use ($start, $rows, $today): array {
            $day = $start->addDays($offset);
            $date = $day->toDateString();
            $row = $rows->get($date);

            return [
                'date' => $date,
                'day' => $day->day,
                'count' => (int) ($row->total ?? 0),
                'providers' => (int) ($row->providers ?? 0),
                'today' => $date === $today,
            ];
        });

        $total = $days->sum('count');
        $max = max(1, (int) $days->max('count'));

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
                'providers' => (int) ($row->providers ?? 0),
                'today' => $date === $today,
            ];
        })->all();

        $portalUrl = $organization && \Illuminate\Support\Facades\Route::has('services.management.index')
            ? route('services.management.index', ['tenant' => $tenant->slug])
            : route('provider.dashboard', ['tenant' => $tenant->slug]);

        return [
            'month' => $start->format('Y-m'),
            'label' => ucfirst($start->locale('pt_BR')->translatedFormat('F \d\e Y')),
            'previous' => $start->format('Y-m') === '1000-01' ? null : $start->subMonth()->format('Y-m'),
            'next' => $start->format('Y-m') === '9998-12' ? null : $end->format('Y-m'),
            'days' => $days,
            'calendar_cells' => $calendarCells,
            'active_days' => $days->filter(fn (array $d): bool => $d['count'] > 0)->count(),
            'distinct_providers' => $distinctProviders,
            'total' => $total,
            'max' => $max,
            'organization' => $organization,
            'title' => $organization ? 'Agenda dos prestadores' : 'Minha agenda',
            'unit' => $total === 1 ? 'ordem' : 'ordens',
            'url' => $portalUrl,
        ];
    }

    public function agendaDay(User $user, Tenant $tenant, bool $organization, string $date): array
    {
        $day = CarbonImmutable::createFromFormat('!Y-m-d', $date, 'America/Sao_Paulo');
        $dateExpr = 'DATE(COALESCE(scheduled_at, scheduled_date, execution_date))';

        $orders = $this->serviceOrdersBaseQuery($user, $tenant, $organization)
            ->whereRaw("$dateExpr = ?", [$date])
            ->with([
                'service:id,name',
                'serviceProvider:id,name,type',
                'associate:id,tenant_id,user_id,nickname',
                'associate.user:id,name',
            ])
            ->orderByRaw('COALESCE(start_time, TIME(scheduled_at))')
            ->orderBy('id')
            ->get();

        $statusLabels = [
            'scheduled' => 'Agendada',
            'in_progress' => 'Em execução',
            'completed' => 'Concluída',
            'submitted' => 'Enviada',
            'pending' => 'Pendente',
            'approved' => 'Aprovada',
            'billed' => 'Faturada',
            'correction_requested' => 'Correção',
            'draft' => 'Rascunho',
            'cancelled' => 'Cancelada',
        ];

        $items = $orders->map(function (ServiceOrder $order) use ($tenant, $organization, $statusLabels): array {
            $rawStatus = $order->operational_status
                ?: ($order->status instanceof \BackedEnum ? $order->status->value : (string) $order->status);

            $providerName = $order->serviceProvider?->name
                ?: data_get($order->provider_snapshot, 'name');

            $beneficiaryName = $order->associate?->display_name
                ?: ($order->associate?->nickname ?: data_get($order->beneficiary_snapshot, 'name'));

            $time = null;
            if (filled($order->start_time)) {
                $time = substr((string) $order->start_time, 0, 5);
            } elseif ($order->scheduled_at) {
                $formatted = $order->scheduled_at->timezone('America/Sao_Paulo')->format('H:i');
                if ($formatted !== '00:00') {
                    $time = $formatted;
                }
            }

            $routeName = $organization ? 'services.management.show' : 'provider.orders.show';
            $orderUrl = \Illuminate\Support\Facades\Route::has($routeName)
                ? route($routeName, ['tenant' => $tenant->slug, 'order' => $order->id])
                : null;

            return [
                'id' => $order->id,
                'number' => $order->number ?: ('#'.$order->id),
                'service' => (string) ($order->service?->name ?: 'Serviço'),
                'provider' => $providerName ? trim((string) $providerName) : null,
                'beneficiary' => $beneficiaryName ? trim((string) $beneficiaryName) : null,
                'time' => $time,
                'location' => $order->location ? \Illuminate\Support\Str::limit(trim((string) $order->location), 90) : null,
                'status' => $rawStatus,
                'status_label' => $statusLabels[$rawStatus] ?? ucfirst((string) $rawStatus),
                'url' => $orderUrl,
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

        $distinctProviders = $items->pluck('provider')->filter()->unique()->count();
        $portalUrl = $organization && \Illuminate\Support\Facades\Route::has('services.management.index')
            ? route('services.management.index', ['tenant' => $tenant->slug])
            : route('provider.orders', ['tenant' => $tenant->slug]);

        return [
            'date' => $date,
            'short_date' => $day->format('d/m/Y'),
            'label' => ucfirst($day->locale('pt_BR')->translatedFormat('l, d \d\e F \d\e Y')),
            'organization' => $organization,
            'total_orders' => $items->count(),
            'distinct_providers' => $distinctProviders,
            'portal_url' => $portalUrl,
            'by_status' => $byStatus,
            'items' => $items->all(),
        ];
    }

    public function agendaAnalytics(User $user, Tenant $tenant, bool $organization, string $period = '90d'): array
    {
        $today = CarbonImmutable::today('America/Sao_Paulo');
        $start = match ($period) {
            '30d' => $today->subDays(29),
            '90d' => $today->subDays(89),
            '6m' => $today->subMonths(5)->startOfMonth(),
            'year' => $today->startOfYear(),
            default => null,
        };

        $dateExpr = 'DATE(COALESCE(scheduled_at, scheduled_date, execution_date))';
        $query = $this->serviceOrdersBaseQuery($user, $tenant, $organization);

        if ($start !== null) {
            $query->whereRaw("$dateExpr >= ?", [$start->toDateString()])
                ->whereRaw("$dateExpr <= ?", [$today->toDateString()]);
        }

        $records = $query
            ->with(['service:id,name', 'serviceProvider:id,name'])
            ->get(['id', 'service_id', 'service_provider_id', 'scheduled_at', 'scheduled_date', 'execution_date', 'status', 'operational_status', 'provider_snapshot']);

        $resolveStatus = static fn (ServiceOrder $o): string => $o->operational_status
            ?: ($o->status instanceof \BackedEnum ? $o->status->value : (string) $o->status);
        $resolveDate = static function (ServiceOrder $o): ?CarbonImmutable {
            $raw = $o->scheduled_at ?? $o->scheduled_date ?? $o->execution_date;

            return $raw ? CarbonImmutable::parse($raw)->timezone('America/Sao_Paulo') : null;
        };

        $completedStatuses = ['completed', 'approved', 'billed', 'settled'];
        $totalOrders = $records->count();
        $completedOrders = $records->filter(fn (ServiceOrder $o) => in_array($resolveStatus($o), $completedStatuses, true))->count();
        $openOrders = max(0, $totalOrders - $completedOrders);
        $distinctProviders = $records->pluck('service_provider_id')->filter()->unique()->count();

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
                    'completed' => 0,
                ];
            }
            foreach ($records as $rec) {
                $d = $resolveDate($rec)?->toDateString();
                if (! $d) {
                    continue;
                }
                foreach ($buckets as &$bucket) {
                    if ($d >= $bucket['start'] && $d <= $bucket['end']) {
                        $bucket['count']++;
                        if (in_array($resolveStatus($rec), $completedStatuses, true)) {
                            $bucket['completed']++;
                        }
                        break;
                    }
                }
                unset($bucket);
            }
            foreach ($buckets as $bucket) {
                $timeline[] = [
                    'label' => $bucket['label'],
                    'count' => $bucket['count'],
                    'completed' => $bucket['completed'],
                ];
            }
        } else {
            $grouped = $records->groupBy(fn (ServiceOrder $o) => $resolveDate($o)?->format('Y-m') ?: '');
            if ($period === '90d' || $period === '6m' || $period === 'year') {
                $cursor = ($start ?? $today->subMonths(5))->startOfMonth();
                $endMonth = $today->startOfMonth();
                while ($cursor->lessThanOrEqualTo($endMonth)) {
                    $key = $cursor->format('Y-m');
                    $items = $grouped->get($key, collect());
                    $timeline[] = [
                        'label' => ucfirst(rtrim($cursor->locale('pt_BR')->translatedFormat('M'), '.')),
                        'count' => $items->count(),
                        'completed' => $items->filter(fn (ServiceOrder $o) => in_array($resolveStatus($o), $completedStatuses, true))->count(),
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
                        'completed' => $items->filter(fn (ServiceOrder $o) => in_array($resolveStatus($o), $completedStatuses, true))->count(),
                    ];
                }
            }
        }

        $byService = $records
            ->groupBy(fn (ServiceOrder $o) => (string) ($o->service?->name ?: 'Serviço'))
            ->map(fn ($items, string $name): array => [
                'name' => $name,
                'count' => $items->count(),
            ])
            ->sortByDesc('count')
            ->values()
            ->take(6)
            ->all();

        $byProvider = $organization
            ? $records
                ->groupBy(fn (ServiceOrder $o) => (string) ($o->serviceProvider?->name ?: data_get($o->provider_snapshot, 'name') ?: 'Sem prestador'))
                ->map(fn ($items, string $name): array => [
                    'name' => $name,
                    'count' => $items->count(),
                ])
                ->sortByDesc('count')
                ->values()
                ->take(6)
                ->all()
            : [];

        $statusLabels = [
            'scheduled' => 'Agendadas',
            'in_progress' => 'Em execução',
            'completed' => 'Concluídas',
            'submitted' => 'Enviadas',
            'pending' => 'Pendentes',
            'approved' => 'Aprovadas',
            'billed' => 'Faturadas',
            'correction_requested' => 'Correção',
        ];
        $byStatus = $records
            ->groupBy($resolveStatus)
            ->map(fn ($items, string $status): array => [
                'status' => $status,
                'label' => $statusLabels[$status] ?? ucfirst($status),
                'count' => $items->count(),
            ])
            ->values()
            ->all();

        return [
            'period' => $period,
            'organization' => $organization,
            'total_orders' => $totalOrders,
            'completed_orders' => $completedOrders,
            'open_orders' => $openOrders,
            'distinct_providers' => $distinctProviders,
            'timeline' => $timeline,
            'by_service' => $byService,
            'by_provider' => $byProvider,
            'by_status' => $byStatus,
        ];
    }

    public function financeMonth(User $user, Tenant $tenant, bool $member, bool $provider, bool $organization, CarbonImmutable $month): array
    {
        return $this->computeFinanceMonth($user, $tenant, $member, $provider, $organization, $month, null);
    }

    public function financeMonthForAssociate(Associate $associate, Tenant $tenant, CarbonImmutable $month): array
    {
        return $this->computeFinanceMonth(null, $tenant, true, false, false, $month, (int) $associate->id);
    }

    private function computeFinanceMonth(?User $user, Tenant $tenant, bool $member, bool $provider, bool $organization, CarbonImmutable $month, ?int $associateId): array
    {
        $start = $month->startOfMonth();
        $end = $start->addMonth();
        $queries = [];
        if ($member) {
            $queries['Entregas'] = AssociateReceiptPayment::query()->where('tenant_id', $tenant->id)
                ->whereHas('receipt', fn ($query) => $query->where('tenant_id', $tenant->id)
                    ->when(
                        $associateId !== null,
                        fn ($q) => $q->where('associate_id', $associateId),
                        fn ($q) => $q->whereIn('associate_id', Associate::query()->where('tenant_id', $tenant->id)->where('user_id', $user?->id)->select('id'))
                    ));
        }
        if ($provider && $user) {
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
        return $this->computeDeliveries($user, $tenant, $personal, $month, null);
    }

    public function deliveriesForAssociate(Associate $associate, Tenant $tenant, CarbonImmutable $month): array
    {
        return $this->computeDeliveries(null, $tenant, true, $month, (int) $associate->id);
    }

    private function computeDeliveries(?User $user, Tenant $tenant, bool $personal, CarbonImmutable $month, ?int $associateId): array
    {
        $start = $month->startOfMonth();
        $end = $start->addMonth();
        $today = CarbonImmutable::today('America/Sao_Paulo')->toDateString();
        $query = ProductionDelivery::query()->where('tenant_id', $tenant->id)->whereNull('parent_delivery_id');
        if ($associateId !== null) {
            $query->where('associate_id', $associateId);
        } elseif ($personal && $user) {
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
            'url' => $user ? $this->deliveryPortalUrl($user, $tenant, $personal) : route('associate.deliveries', ['tenant' => $tenant->slug]),
        ];
    }

    public function deliveryAnalytics(User $user, Tenant $tenant, bool $personal, string $period = '90d'): array
    {
        return $this->computeDeliveryAnalytics($user, $tenant, $personal, $period, null);
    }

    public function deliveryAnalyticsForAssociate(Associate $associate, Tenant $tenant, string $period = '90d'): array
    {
        return $this->computeDeliveryAnalytics(null, $tenant, true, $period, (int) $associate->id);
    }

    private function computeDeliveryAnalytics(?User $user, Tenant $tenant, bool $personal, string $period, ?int $associateId): array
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

        if ($associateId !== null) {
            $base->where('associate_id', $associateId);
        } elseif ($personal && $user) {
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
        return $this->computeDeliveryDay($user, $tenant, $personal, $date, null);
    }

    public function deliveryDayForAssociate(Associate $associate, Tenant $tenant, string $date): array
    {
        return $this->computeDeliveryDay(null, $tenant, true, $date, (int) $associate->id);
    }

    private function computeDeliveryDay(?User $user, Tenant $tenant, bool $personal, string $date, ?int $associateId): array
    {
        $day = CarbonImmutable::createFromFormat('!Y-m-d', $date, 'America/Sao_Paulo');
        $query = ProductionDelivery::query()
            ->where('tenant_id', $tenant->id)
            ->whereNull('parent_delivery_id')
            ->whereDate('delivery_date', $date);

        if ($associateId !== null) {
            $query->where('associate_id', $associateId);
        } elseif ($personal && $user) {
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
            'portal_url' => $user ? $this->deliveryPortalUrl($user, $tenant, $personal) : route('associate.deliveries', ['tenant' => $tenant->slug]),
            'by_status' => $byStatus,
            'items' => $items->all(),
        ];
    }
}
