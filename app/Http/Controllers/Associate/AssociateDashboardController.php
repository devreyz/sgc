<?php

namespace App\Http\Controllers\Associate;

use App\Enums\DeliveryStatus;
use App\Http\Controllers\Controller;
use App\Models\Associate;
use App\Models\AssociateReceipt;
use App\Models\ProductionDelivery;
use App\Models\ProjectAssociate;
use App\Models\ProjectAssociateProductLimit;
use App\Models\SalesProject;
use App\Models\Tenant;
use App\Services\AssociateFinancialSummaryService;
use App\Services\AssociatePortalActivity;
use App\Services\AssociateServiceHistory;
use App\Services\AssociativeContributions;
use App\Services\HubActivity;
use App\Services\WeatherService;
use App\Support\PortalNavigation;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Schema;

class AssociateDashboardController extends Controller
{
    private function financial(): AssociateFinancialSummaryService
    {
        return app(AssociateFinancialSummaryService::class);
    }

    /**
     * Compute financial breakdown from approved distributions and receipts.
     */
    private function computeFinancialStates(int $tenantId, int $projectId, int $associateId): array
    {
        return $this->financial()->summary($tenantId, $associateId, $projectId);
    }

    /**
     * Compute financial limit data for a project/associate pair.
     */
    private function computeFinancialLimit(int $tenantId, int $projectId, int $associateId, ?float $maxValue): array
    {
        $accumulated = (float) ProductionDelivery::where('tenant_id', $tenantId)
            ->where('sales_project_id', $projectId)
            ->where('associate_id', $associateId)
            ->whereNotNull('parent_delivery_id')
            ->where('status', DeliveryStatus::APPROVED->value)
            ->selectRaw('COALESCE(SUM(gross_value), 0) as total')
            ->value('total');

        $remaining = $maxValue !== null ? max(0.0, $maxValue - $accumulated) : null;
        $percent = ($maxValue && $maxValue > 0) ? min(100.0, ($accumulated / $maxValue) * 100) : null;

        return [
            'accumulated' => $accumulated,
            'max' => $maxValue,
            'remaining' => $remaining,
            'percent' => $percent,
            'is_near' => $percent !== null && $percent >= 80 && $percent < 100,
            'is_full' => $percent !== null && $percent >= 100,
        ];
    }

    /**
     * Compute product limits for a project/associate pair.
     */
    private function computeProductLimits(int $tenantId, int $projectId, int $associateId): Collection
    {
        return ProjectAssociateProductLimit::where('tenant_id', $tenantId)
            ->where('sales_project_id', $projectId)
            ->where('associate_id', $associateId)
            ->with('product')
            ->get()
            ->map(function ($limit) use ($tenantId, $projectId, $associateId) {
                $deliveredQty = (float) ProductionDelivery::where('tenant_id', $tenantId)
                    ->where('sales_project_id', $projectId)
                    ->where('associate_id', $associateId)
                    ->where('product_id', $limit->product_id)
                    ->whereNull('parent_delivery_id')
                    ->whereNotIn('status', ['cancelled', 'rejected'])
                    ->sum('quantity');

                $max = (float) $limit->max_quantity;
                $percent = $max > 0 ? min(100.0, ($deliveredQty / $max) * 100) : 0.0;

                $limit->delivered_qty = $deliveredQty;
                $limit->remaining_qty = max(0.0, $max - $deliveredQty);
                $limit->percent_used = $percent;
                $limit->is_near = $percent >= 80 && $percent < 100;
                $limit->is_full = $percent >= 100;

                return $limit;
            });
    }

    /**
     * Build the project query respecting restrict_participants.
     */
    private function allowedProjectsQuery(int $tenantId, int $associateId)
    {
        return SalesProject::where('tenant_id', $tenantId)
            ->where(function ($q) use ($associateId) {
                $q->where('restrict_participants', false)
                    ->orWhereHas('projectAssociates', fn ($pa) => $pa
                        ->where('associate_id', $associateId)
                        ->where('status', 'active'));
            });
    }

    /**
     * Show associate dashboard
     */
    public function index()
    {
        $associate = $this->currentAssociate();

        if (! $associate) {
            return view('associate.no-profile', ['user' => Auth::user()]);
        }

        $contributions = app(AssociativeContributions::class);
        $contributionDue = $contributions->upcomingForMember($associate->tenant_id, $associate->id);
        $monthlyStatus = $contributions->monthlyStatusForMember($associate->tenant_id, $associate->id);
        $cardLogin = request()->attributes->has('member_identity');
        $account = $cardLogin ? $associate->user : null;
        $hasFullAccess = $account?->status && ($account->isSuperAdmin()
            || array_diff($account->getRolesForTenant($associate->tenant_id), ['associado']) !== []);
        $serviceIncome = app(AssociatePortalActivity::class)->serviceIncome($associate);
        $recentServices = app(AssociateServiceHistory::class)->recent($associate, 4);
        $contributionsVisible = $contributions->visibleToMember($associate->tenant_id, $associate->id);
        $contributionSummary = [
            'visible' => $contributionsVisible,
            'pending' => 0,
            'overdue' => 0,
            'open_balance_cents' => 0,
            'paid_count' => 0,
            'recent_paid' => collect(),
        ];
        if ($contributionsVisible && Schema::hasTable('contribution_charges')) {
            $allCharges = $contributions->memberCharges($associate->tenant_id, $associate->id);
            $openCharges = (clone $allCharges)->withPaymentStatus('open')->get();
            $paidQuery = (clone $allCharges)->withPaymentStatus('paid');
            $contributionSummary = [
                'visible' => true,
                'pending' => $monthlyStatus['pending'] ?? $openCharges->count(),
                'overdue' => $monthlyStatus['overdue'] ?? $openCharges->filter(fn ($charge) => $charge->due_on?->lt(today('America/Sao_Paulo')))->count(),
                'open_balance_cents' => (int) $openCharges->sum(fn ($charge) => $charge->balanceCents()),
                'paid_count' => (int) (clone $paidQuery)->count(),
                'recent_paid' => $paidQuery->limit(2)->get(),
            ];
        }
        $portalTenant = $this->resolvePortalTenant(request(), $associate);
        $organizationName = $portalTenant?->name;
        $organizationTimezone = $portalTenant?->timezone ?: config('app.timezone');
        $weatherUrl = route('associate.weather', ['tenant' => $this->portalTenantSlug()]);
        $portalViewData = $this->portalViewData('dashboard', $associate);
        $memberActivity = $portalViewData['memberActivity'];
        $activityDeliveries = ($portalTenant && ($memberActivity['deliveries'] || $memberActivity['sales']))
            ? app(HubActivity::class)->deliveriesForAssociate($associate, $portalTenant, CarbonImmutable::today('America/Sao_Paulo'))
            : null;
        $hasActivityFinance = $portalTenant !== null && ($memberActivity['sales'] || $memberActivity['ledger']);
        $canSwitchOrganization = ! $cardLogin
            && Auth::check()
            && Auth::user()->tenants()->where('tenants.active', true)->wherePivot('status', true)->count() > 1;
        $unreadNotifications = 0;
        if (! $cardLogin && Auth::check() && Schema::hasTable('notifications')) {
            $unreadNotifications = (int) Auth::user()->unreadNotifications()
                ->where(function ($query) use ($associate) {
                    $query->where('data->tenant_id', $associate->tenant_id)
                        ->orWhereNull('data->tenant_id');
                })
                ->count();
        }

        $openOpportunitiesCount = 0;
        if (Schema::hasTable('buyer_requests') && Schema::hasColumn('buyer_requests', 'open_for_members')) {
            $eligibleProjectIds = ProjectAssociate::query()
                ->where('tenant_id', $associate->tenant_id)
                ->where('associate_id', $associate->id)
                ->where('status', 'active')
                ->pluck('sales_project_id')
                ->all();

            $openOpportunitiesCount += \App\Models\BuyerRequest::withoutGlobalScopes()
                ->where('tenant_id', $associate->tenant_id)
                ->whereNull('deleted_at')
                ->where('open_for_members', true)
                ->where('status', '!=', \App\Models\BuyerRequest::STATUS_CANCELLED)
                ->where(function ($query) use ($eligibleProjectIds) {
                    $query->whereHas('salesProject', fn ($p) => $p->where('restrict_participants', false));
                    if (! empty($eligibleProjectIds)) {
                        $query->orWhereIn('sales_project_id', $eligibleProjectIds);
                    }
                })
                ->count();
        }
        if (Schema::hasTable('buyer_request_negotiations')) {
            $openOpportunitiesCount += \App\Models\BuyerRequestNegotiation::withoutGlobalScopes()
                ->where('tenant_id', $associate->tenant_id)
                ->where('to_associate_id', $associate->id)
                ->where('status', \App\Models\BuyerRequestNegotiation::STATUS_PENDING)
                ->count();
        }

        return view('associate.dashboard', $portalViewData + compact(
            'associate',
            'contributionDue',
            'monthlyStatus',
            'contributionSummary',
            'cardLogin',
            'account',
            'hasFullAccess',
            'serviceIncome',
            'recentServices',
            'organizationName',
            'organizationTimezone',
            'weatherUrl',
            'unreadNotifications',
            'activityDeliveries',
            'hasActivityFinance',
            'canSwitchOrganization',
            'openOpportunitiesCount'
        ));
    }

    public function weather(Request $request, WeatherService $weather): JsonResponse
    {
        $associate = $this->currentAssociate();
        $tenant = $this->resolvePortalTenant($request, $associate);
        abort_unless($tenant instanceof Tenant && $tenant->active, 403);
        abort_unless($associate && (int) $associate->tenant_id === (int) $tenant->id, 403);

        $coords = $request->validate([
            'lat' => ['nullable', 'numeric', 'between:-90,90'],
            'lon' => ['nullable', 'numeric', 'between:-180,180'],
        ]);

        $lat = isset($coords['lat']) ? (float) $coords['lat'] : null;
        $lon = isset($coords['lon']) ? (float) $coords['lon'] : null;

        return response()
            ->json($weather->forecastForTenant($tenant, $lat, $lon))
            ->header('Cache-Control', 'private, max-age=900');
    }

    public function deliveryMonth(Request $request, HubActivity $activity): Response
    {
        $associate = $this->currentAssociate();
        $tenant = $this->resolvePortalTenant($request, $associate);
        abort_unless($tenant instanceof Tenant && $tenant->active && $associate && (int) $associate->tenant_id === (int) $tenant->id, 403);

        $input = $request->validate(['month' => ['required', 'string', 'regex:/\A(?!9999)[1-9]\d{3}-(?:0[1-9]|1[0-2])\z/']]);
        $month = CarbonImmutable::createFromFormat('!Y-m', $input['month'], 'America/Sao_Paulo');

        return response()
            ->view('hub.delivery-month', ['month' => $activity->deliveriesForAssociate($associate, $tenant, $month)])
            ->header('Cache-Control', 'private, no-store');
    }

    public function deliveryAnalytics(Request $request, HubActivity $activity): JsonResponse
    {
        $associate = $this->currentAssociate();
        $tenant = $this->resolvePortalTenant($request, $associate);
        abort_unless($tenant instanceof Tenant && $tenant->active && $associate && (int) $associate->tenant_id === (int) $tenant->id, 403);

        $input = $request->validate([
            'period' => ['nullable', 'string', 'in:30d,90d,6m,year,all'],
        ]);

        return response()
            ->json($activity->deliveryAnalyticsForAssociate($associate, $tenant, $input['period'] ?? '90d'))
            ->header('Cache-Control', 'private, no-store');
    }

    public function deliveryDay(Request $request, HubActivity $activity): JsonResponse
    {
        $associate = $this->currentAssociate();
        $tenant = $this->resolvePortalTenant($request, $associate);
        abort_unless($tenant instanceof Tenant && $tenant->active && $associate && (int) $associate->tenant_id === (int) $tenant->id, 403);

        $input = $request->validate([
            'date' => ['required', 'string', 'date_format:Y-m-d', 'after_or_equal:1000-01-01', 'before_or_equal:9998-12-31'],
        ]);

        return response()
            ->json($activity->deliveryDayForAssociate($associate, $tenant, $input['date']))
            ->header('Cache-Control', 'private, no-store');
    }

    public function activityFinances(Request $request, HubActivity $activity): Response
    {
        $associate = $this->currentAssociate();
        $tenant = $this->resolvePortalTenant($request, $associate);
        abort_unless($tenant instanceof Tenant && $tenant->active && $associate && (int) $associate->tenant_id === (int) $tenant->id, 403);

        if ($request->has('month')) {
            $input = $request->validate(['month' => ['required', 'string', 'regex:/\A(?!9999)[1-9]\d{3}-(?:0[1-9]|1[0-2])\z/']]);
            $month = CarbonImmutable::createFromFormat('!Y-m', $input['month'], 'America/Sao_Paulo');

            return response()
                ->view('hub.finance-month', $activity->financeMonthForAssociate($associate, $tenant, $month))
                ->header('Cache-Control', 'private, no-store');
        }

        return response()->view('hub.finances', [
            'groups' => $activity->financesForAssociate($associate, $tenant),
            'month' => $activity->financeMonthForAssociate($associate, $tenant, CarbonImmutable::today('America/Sao_Paulo')),
        ])->header('Cache-Control', 'private, no-store');
    }

    private function resolvePortalTenant(Request $request, ?Associate $associate = null): ?Tenant
    {
        $tenant = $request->route('tenant');
        if ($tenant instanceof Tenant) {
            return $tenant;
        }
        $tenantId = $associate?->tenant_id ?? (int) session('tenant_id');

        return $tenantId > 0 ? Tenant::query()->find($tenantId) : null;
    }

    /**
     * Show all projects
     */
    public function projects()
    {
        $associate = $this->currentAssociate();

        if (! $associate) {
            return redirect()->route('associate.dashboard', ['tenant' => $this->portalTenantSlug()]);
        }
        return view('associate.projects', $this->portalViewData('projects', $associate));
    }

    /**
     * Show project details
     */
    public function showProject(Request $request)
    {
        $projectId = (int) request()->route('project');
        $user = Auth::user();
        $tenantId = session('tenant_id');

        if (! $tenantId) {
            return redirect()->route('home')->with('error', 'Selecione uma organização primeiro.');
        }

        $associate = Associate::where('user_id', $user->id)
            ->where('tenant_id', $tenantId)
            ->first();

        if (! $associate) {
            abort(403);
        }

        $project = SalesProject::where('id', $projectId)
            ->where('tenant_id', $tenantId)
            ->with(['customer', 'demands.product'])
            ->firstOrFail();

        // Respect restrict_participants
        if ($project->restrict_participants) {
            $allowed = ProjectAssociate::where('sales_project_id', $project->id)
                ->where('tenant_id', $tenantId)
                ->where('associate_id', $associate->id)
                ->where('status', 'active')
                ->exists();
            if (! $allowed) {
                abort(403, 'Você não faz parte deste projeto.');
            }
        }

        // Financial limit
        $maxValue = $project->max_total_value_per_associate
            ? (float) $project->max_total_value_per_associate
            : null;
        $financialLimit = $this->computeFinancialLimit($tenantId, $project->id, $associate->id, $maxValue);
        $financialStates = $this->computeFinancialStates($tenantId, $project->id, $associate->id);

        // Product limits
        $productLimits = $this->computeProductLimits($tenantId, $project->id, $associate->id);

        // My deliveries (paginated)
        $deliveryQuery = ProductionDelivery::where('tenant_id', $tenantId)
            ->where('sales_project_id', $project->id)
            ->where('associate_id', $associate->id)
            ->whereNull('parent_delivery_id')
            ->with([
                'product',
                'projectDemand.product',
                'distributions' => fn ($query) => $query
                    ->whereNotNull('parent_delivery_id')
                    ->where('status', DeliveryStatus::APPROVED->value),
            ]);

        if ($request->product_id) {
            $deliveryQuery->where('product_id', $request->product_id);
        }
        if ($request->start_date) {
            $deliveryQuery->where('delivery_date', '>=', $request->start_date);
        }
        if ($request->end_date) {
            $deliveryQuery->where('delivery_date', '<=', $request->end_date);
        }
        if ($request->status) {
            $deliveryQuery->where('status', $request->status);
        }

        $myDeliveries = $deliveryQuery->orderBy('delivery_date', 'desc')->paginate(15);
        $this->attachDistributionFinancials($myDeliveries->getCollection());

        // My delivery summary
        $myTotalQty = ProductionDelivery::where('tenant_id', $tenantId)
            ->where('sales_project_id', $project->id)
            ->where('associate_id', $associate->id)
            ->whereNull('parent_delivery_id')
            ->whereNotIn('status', ['cancelled', 'rejected'])
            ->sum('quantity');

        // Recibos de pagamento deste associado neste projeto
        $receipts = AssociateReceipt::where('tenant_id', $tenantId)
            ->where('sales_project_id', $project->id)
            ->where('associate_id', $associate->id)
            ->orderByDesc('issued_at')
            ->get();

        // Distribuições agrupadas por organização/cliente para exibição resumida
        $distributionsByOrg = ProductionDelivery::where('tenant_id', $tenantId)
            ->where('sales_project_id', $project->id)
            ->where('associate_id', $associate->id)
            ->whereNotNull('parent_delivery_id')
            ->where('status', 'approved')
            ->with('customer.organization')
            ->get()
            ->groupBy(fn ($d) => $d->customer?->organization_id ?? 0)
            ->map(function ($items, $orgId) {
                $org = $items->first()?->customer?->organization;

                return [
                    'organization_name' => $org?->name ?? 'Sem organização',
                    'organization_id' => $orgId,
                    'total_gross' => $items->sum('gross_value'),
                    'total_net' => $items->sum('net_value'),
                    'count' => $items->count(),
                    'customers' => $items->groupBy('customer_id')
                        ->map(fn ($cItems) => [
                            'customer_name' => $cItems->first()?->customer?->trade_name
                                ?? $cItems->first()?->customer?->name ?? '?',
                            'total_gross' => $cItems->sum('gross_value'),
                            'total_net' => $cItems->sum('net_value'),
                            'count' => $cItems->count(),
                        ])->values()->all(),
                ];
            })
            ->sortBy('organization_name')
            ->values();

        return view('associate.project-details', compact(
            'associate', 'project', 'financialLimit', 'financialStates', 'productLimits',
            'myDeliveries', 'myTotalQty', 'receipts', 'distributionsByOrg'
        ));
    }

    /**
     * Show deliveries
     */
    public function deliveries()
    {
        $associate = $this->currentAssociate();

        if (! $associate) {
            abort(403);
        }
        return view('associate.deliveries', $this->portalViewData('deliveries', $associate));
    }

    /**
     * Show ledger/transactions
     */
    public function ledger()
    {
        $associate = $this->currentAssociate();

        if (! $associate) {
            abort(403);
        }
        return view('associate.ledger', $this->portalViewData('ledger', $associate));
    }

    public function services(Request $request, AssociateServiceHistory $history)
    {
        $tenant = $request->route('tenant');
        abort_unless($tenant instanceof Tenant && $tenant->active, 403);

        $associate = $this->currentAssociate();
        abort_unless($associate && (int) $associate->tenant_id === (int) $tenant->id, 403);

        return response()->view('associate.services', $this->portalViewData('services', $associate) + [
            'services' => $history->paginate($associate),
        ])->header('Cache-Control', 'private, no-store');
    }

    private function currentAssociate(): ?Associate
    {
        if ($associate = request()->attributes->get('member_associate')) {
            return $associate;
        }

        $tenantId = (int) session('tenant_id');
        if ($tenantId <= 0) {
            return null;
        }

        return Associate::query()
            ->where('tenant_id', $tenantId)
            ->where('user_id', Auth::id())
            ->first();
    }

    private function portalViewData(string $memberPage, Associate $associate): array
    {
        $tenantSlug = $this->portalTenantSlug();
        $memberActivity = app(AssociatePortalActivity::class)->visibility($associate);

        return [
            'memberPage' => $memberPage,
            'portalRoute' => ['tenant' => $tenantSlug],
            'memberActivity' => $memberActivity,
            'bentoNavigation' => PortalNavigation::make('associate', $memberPage, $tenantSlug, $memberActivity),
        ];
    }

    private function portalTenantSlug(): string
    {
        $tenant = request()->route('tenant');

        return is_object($tenant) ? $tenant->slug : (string) $tenant;
    }

    private function attachDistributionFinancials($deliveries): void
    {
        foreach ($deliveries as $delivery) {
            $distributions = $delivery->distributions;
            $gross = (float) $distributions->sum(fn (ProductionDelivery $item) => (float) $item->gross_value);
            $fees = (float) $distributions->sum(fn (ProductionDelivery $item) => (float) ($item->admin_fee_amount ?? 0));
            $net = (float) $distributions->sum(function (ProductionDelivery $item): float {
                if ($item->net_value !== null) {
                    return (float) $item->net_value;
                }

                return max(0.0, (float) $item->gross_value - (float) ($item->admin_fee_amount ?? 0));
            });

            $delivery->setAttribute('portal_distribution_count', $distributions->count());
            $delivery->setAttribute('portal_distributed_quantity', (float) $distributions->sum('quantity'));
            $delivery->setAttribute('portal_gross_value', $gross);
            $delivery->setAttribute('portal_fee_value', $fees);
            $delivery->setAttribute('portal_net_value', $net);
        }
    }
}
