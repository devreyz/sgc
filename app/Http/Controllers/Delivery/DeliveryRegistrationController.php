<?php

namespace App\Http\Controllers\Delivery;

use App\Enums\BillingStatus;
use App\Enums\DeliveryStatus;
use App\Enums\ProjectStatus;
use App\Enums\ReceiptStatus;
use App\Http\Controllers\Associate\AssociateProjectPortalController;
use App\Http\Controllers\Controller;
use App\Jobs\SyncAssociateReceiptToDrive;
use App\Models\Associate;
use App\Models\AssociateReceipt;
use App\Models\Customer;
use App\Models\CustomerBillingReceipt;
use App\Models\Organization;
use App\Models\PriceTable;
use App\Models\PriceTableItem;
use App\Models\Product;
use App\Models\ProductionDelivery;
use App\Models\ProjectAssociate;
use App\Models\ProjectAssociateProductLimit;
use App\Models\ProjectDemand;
use App\Models\SalesProject;
use App\Models\Tenant;
use App\Services\AssociateProjectLimitService;
use App\Services\AssociateReceiptDriveState;
use App\Services\AssociateReceiptPresentation;
use App\Services\AssociateReceiptService;
use App\Services\BuyerRequestFulfillmentService;
use App\Services\DeliveryDistributionOperation;
use App\Services\DeliveryParentRecoveryService;
use App\Services\DeliveryProjectIntegrityService;
use App\Services\DeliveryQuantityAdjustmentService;
use App\Services\DeletedDistributionService;
use App\Services\DestructiveActionConfirmationService;
use App\Services\CustomerBillingProjectContextService;
use App\Services\CustomerBillingReceiptService;
use App\Services\FinancialDocumentIdentityService;
use App\Services\NotificationService;
use App\Services\PricingService;
use App\Services\ProjectDistributionCustomerService;
use App\Services\ProjectFinancialCalculator;
use App\Services\ReceiptDataBuilder;
use App\Services\ReceiptFeeColumnService;
use App\Services\TemplatedPdfService;
use App\Services\TenantGoogleDriveService;
use App\Support\Decimal;
use App\Support\DocumentMask;
use App\Support\PortalNavigation;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpException;

class DeliveryRegistrationController extends Controller
{
    public function __construct()
    {
        $this->middleware(['auth', 'any.role:registrador_entregas']);
        $this->middleware(\App\Http\Middleware\AuditPreDistributionFailures::class)->only('distribute');
    }

    private function currentTenant(): ?Tenant
    {
        $tenant = request()->route('tenant');
        if ($tenant instanceof Tenant) {
            return $tenant;
        }
        $tenantId = session('tenant_id');

        return $tenantId ? Tenant::find($tenantId) : null;
    }

    private function memberTerm(bool $plural = false): string
    {
        return $this->currentTenant()?->associateTerm(plural: $plural) ?: ($plural ? 'Membros' : 'Membro');
    }

    private function deliveryAdjustmentRelations(): array
    {
        return Schema::hasTable('production_delivery_quantity_adjustments')
            ? ['quantityAdjustments.creator:id,name']
            : [];
    }

    /**
     * Opens the same read-only simulator used by the member portal, scoped to
     * a member explicitly selected by an authorized delivery recorder.
     */
    public function simulateAssociate(Request $request)
    {
        [$project, $associate, $tenant] = $this->simulatorContext($request);
        $historyScope = substr(hash_hmac(
            'sha256',
            implode(':', [$project->tenant_id, $project->id, $associate->id, $request->user()->id]),
            (string) config('app.key'),
        ), 0, 32);

        return view('associate.project-simulator', [
            'project' => $project,
            'associate' => $associate,
            'historyScope' => $historyScope,
            'simulatorTitle' => 'Simular entrega',
            'simulatorSubtitle' => $associate->display_name,
            'simulatorHeading' => 'Simular para '.$associate->display_name,
            'simulatorProjectLabel' => $project->title,
            'simulatorRole' => 'Registrador de Entregas',
            'simulatorNavigation' => PortalNavigation::make('delivery', 'register', $tenant->slug),
            'simulatorBackUrl' => route('delivery.projects.associates.show', [
                'tenant' => $tenant->slug,
                'project' => $project->id,
                'associate' => $associate->id,
            ]),
            'simulatorEndpoint' => route('delivery.projects.associates.simulator.data', [
                'tenant' => $tenant->slug,
                'project' => $project->id,
                'associate' => $associate->id,
            ]),
        ]);
    }

    public function simulateAssociateData(Request $request)
    {
        [$project, $associate] = $this->simulatorContext($request);

        return response()->json(
            app(AssociateProjectPortalController::class)->simulatorData($project, $associate)
        );
    }

    private function simulatorContext(Request $request): array
    {
        $tenant = $this->currentTenant();
        abort_unless($tenant && (int) $tenant->id === (int) session('tenant_id'), 403);

        $project = SalesProject::query()
            ->where('tenant_id', $tenant->id)
            ->with(['customer.priceTable', 'customers.priceTable'])
            ->findOrFail((int) $request->route('project'));
        $associate = Associate::query()
            ->where('tenant_id', $tenant->id)
            ->findOrFail((int) $request->route('associate'));

        app(AssociateProjectLimitService::class)->assertContext($project, $associate);

        return [$project, $associate, $tenant];
    }

    private function associateReceiptColumns(
        mixed $requested,
        SalesProject $project,
        ?array $feeSnapshot = null,
    ): array {
        $defaults = is_array($project->associate_receipt_columns)
            ? $project->associate_receipt_columns
            : ReceiptFeeColumnService::DEFAULT_COLUMNS;
        $requested = is_array($requested) ? $requested : $defaults;
        $service = app(ReceiptFeeColumnService::class);
        $fees = $service->definitions($project, 'associate', $feeSnapshot);

        return $service->sanitize(
            $requested,
            $fees,
            ReceiptFeeColumnService::STATIC_COLUMNS,
        );
    }

    private function receiptTableScale(mixed $scale, SalesProject $project): int
    {
        $allowed = [70, 80, 90, 100];
        $scale = is_numeric($scale)
            ? (int) $scale
            : (int) ($project->associate_receipt_table_scale ?: 100);

        return in_array($scale, $allowed, true) ? $scale : 100;
    }

    private function rememberReceiptPreferences(SalesProject $project, array $columns, int $scale): void
    {
        $project->forceFill([
            'associate_receipt_columns' => array_values($columns),
            'associate_receipt_table_scale' => $scale,
        ])->save();
    }

    private function deliveryLimitContext(Collection $deliveries, SalesProject $project): array
    {
        $associateIds = $deliveries->pluck('associate_id')->filter()->unique();
        $productIds = $deliveries->pluck('product_id')->filter()->unique();
        if ($associateIds->isEmpty() || $productIds->isEmpty()) {
            return [];
        }

        $limits = ProjectAssociateProductLimit::query()
            ->where('tenant_id', $project->tenant_id)
            ->where('sales_project_id', $project->id)
            ->whereIn('associate_id', $associateIds)
            ->whereIn('product_id', $productIds)
            ->where('status', 'active')
            ->get()
            ->keyBy(fn ($limit) => $limit->associate_id.':'.$limit->product_id);
        $associateDelivered = ProductionDelivery::query()
            ->where('tenant_id', $project->tenant_id)
            ->where('sales_project_id', $project->id)
            ->whereIn('associate_id', $associateIds)
            ->whereIn('product_id', $productIds)
            ->whereNull('parent_delivery_id')
            ->whereNotIn('status', [DeliveryStatus::CANCELLED->value, DeliveryStatus::REJECTED->value])
            ->selectRaw('associate_id, product_id, SUM(quantity) as total')
            ->groupBy('associate_id', 'product_id')
            ->get()
            ->keyBy(fn ($row) => $row->associate_id.':'.$row->product_id);
        $projectDelivered = ProductionDelivery::query()
            ->where('tenant_id', $project->tenant_id)
            ->where('sales_project_id', $project->id)
            ->whereIn('product_id', $productIds)
            ->whereNull('parent_delivery_id')
            ->whereNotIn('status', [DeliveryStatus::CANCELLED->value, DeliveryStatus::REJECTED->value])
            ->selectRaw('product_id, SUM(quantity) as total')
            ->groupBy('product_id')
            ->pluck('total', 'product_id');
        $projectLimits = ProjectDemand::query()
            ->where('tenant_id', $project->tenant_id)
            ->where('sales_project_id', $project->id)
            ->whereIn('product_id', $productIds)
            ->selectRaw('product_id, SUM(target_quantity) as total')
            ->groupBy('product_id')
            ->pluck('total', 'product_id');

        return $deliveries->mapWithKeys(function (ProductionDelivery $delivery) use ($limits, $associateDelivered, $projectDelivered, $projectLimits) {
            $key = $delivery->associate_id.':'.$delivery->product_id;
            $limit = $limits->get($key);
            $maximum = $limit ? (float) $limit->max_quantity : null;
            $used = (float) ($associateDelivered->get($key)?->total ?? 0);
            $projectMaximum = isset($projectLimits[$delivery->product_id]) ? (float) $projectLimits[$delivery->product_id] : null;
            $projectUsed = (float) ($projectDelivered[$delivery->product_id] ?? 0);

            return [$delivery->id => [
                'associate_limit' => $maximum,
                'associate_delivered' => $used,
                'associate_remaining' => $maximum === null ? null : max(0, $maximum - $used),
                'associate_percent' => $maximum && $maximum > 0 ? min(100, ($used / $maximum) * 100) : null,
                'project_limit' => $projectMaximum,
                'project_remaining' => $projectMaximum === null ? null : max(0, $projectMaximum - $projectUsed),
            ]];
        })->all();
    }

    private function deliveryViewData(
        ProductionDelivery $delivery,
        array $limitData = [],
        ?int $defaultCustomerId = null,
    ): array {
        $productName = $delivery->projectDemand?->product?->name
            ?? $delivery->product?->name
            ?? '-';
        $unit = $delivery->projectDemand?->product?->unit
            ?? $delivery->product?->unit
            ?? 'un';

        $distributions = $delivery->distributions->map(fn ($d) => [
            'id' => $d->id,
            'customer_id' => $d->customer_id,
            'customer' => optional($d->customer)->trade_name ?? optional($d->customer)->name ?? '?',
            'qty' => (float) $d->quantity,
            'unit_price' => $this->effectiveDistributionUnitPrice($d),
            'price_inconsistent' => (float) ($d->unit_price ?? 0) <= 0,
            'net' => (float) $d->net_value,
            'billed' => $d->billing_status instanceof BillingStatus && $d->billing_status !== BillingStatus::UNBILLED,
            'paid' => (bool) $d->paid || $d->billing_status === BillingStatus::PAID,
            'billing_status' => $d->billing_status?->value,
            'in_receipt' => $this->hasCurrentAssociateReceiptLink($d),
            'receipt_id' => $this->hasCurrentAssociateReceiptLink($d) ? $d->associate_receipt_id : null,
            'receipt_number' => $this->hasCurrentAssociateReceiptLink($d) ? $d->associateReceipt?->formatted_number : null,
            'billing_receipt_id' => $d->billing_receipt_id,
            'billing_receipt_number' => $d->billingReceipt?->formatted_number,
            'locked' => (bool) $d->paid
                || $d->billing_status !== BillingStatus::UNBILLED
                || (bool) $d->billing_receipt_id
                || ($this->hasCurrentAssociateReceiptLink($d) && ($d->associateReceipt?->isLocked() ?? false)),
        ]);

        $exactDistributed = Decimal::sum($delivery->distributions->pluck('quantity'));
        $distributedQty = (float) (string) $exactDistributed;
        $adjustments = ($delivery->relationLoaded('quantityAdjustments') ? $delivery->quantityAdjustments : collect())->map(fn ($adjustment) => [
            'id' => (int) $adjustment->id,
            'kind' => $adjustment->kind,
            'quantity' => (float) $adjustment->quantity,
            'reason' => $adjustment->reason,
            'created_at' => $adjustment->created_at?->format('d/m/Y H:i'),
            'created_by' => $adjustment->creator?->name,
        ])->values();
        $adjustedQty = (float) $adjustments->sum('quantity');
        $originalQty = (float) ($delivery->original_quantity ?: ((float) $delivery->quantity + $adjustedQty));
        $issueCount = 0;
        $issueSeverity = null;

        if ($delivery->status === DeliveryStatus::APPROVED) {
            if ($exactDistributed->isZero() || $exactDistributed->isLessThan($delivery->quantity)) {
                $issueCount++;
                $issueSeverity = 'warning';
            }

            if ($exactDistributed->isGreaterThan($delivery->quantity)) {
                $issueCount++;
                $issueSeverity = 'critical';
            }
        }

        foreach ($delivery->distributions as $distribution) {
            if (! $distribution->customer_id || (float) ($distribution->unit_price ?? 0) <= 0 || (float) ($distribution->gross_value ?? 0) <= 0) {
                $issueCount++;
                $issueSeverity = 'critical';
            }

            if ($distribution->associate_receipt_id && ! $distribution->associateReceipt) {
                $issueCount++;
                $issueSeverity = 'critical';
            }
        }

        return [
            'id' => $delivery->id,
            'associate_id' => $delivery->associate_id,
            'sales_project_id' => $delivery->sales_project_id,
            'associate_name' => $delivery->associate?->display_name ?? 'Associado #'.$delivery->associate_id,
            'product_name' => $productName,
            'icon_url' => ($delivery->projectDemand?->product ?? $delivery->product)?->icon_url,
            'delivery_date' => $delivery->delivery_date?->format('d/m/Y') ?? '-',
            'delivery_date_raw' => $delivery->delivery_date?->format('Y-m-d') ?? '',
            'quantity' => (float) $delivery->quantity,
            'original_quantity' => $originalQty,
            'adjusted_quantity' => $adjustedQty,
            'returnable_quantity' => max(0, (float) $delivery->quantity - $distributedQty),
            'quantity_adjustments' => $adjustments->all(),
            'unit' => $unit,
            'unit_price' => (float) $delivery->unit_price,
            'net_value' => (float) $delivery->net_value,
            'dist_net_value' => (float) $distributions->sum('net'),
            'quality_grade' => $delivery->quality_grade ?? '',
            'notes' => $delivery->notes ?? '',
            'default_customer_id' => $defaultCustomerId,
            'status' => $delivery->status->getLabel(),
            'status_value' => $delivery->status->value,
            'distributions' => $distributions->toArray(),
            'distributed_qty' => $distributedQty,
            'has_billed' => $distributions->contains('billed', true),
            'issue_count' => $issueCount,
            'issue_severity' => $issueSeverity,
            'limit' => $limitData,
        ];
    }

    private function effectiveDistributionUnitPrice(ProductionDelivery $distribution): float
    {
        $stored = (float) ($distribution->unit_price ?? 0);
        $quantity = (float) ($distribution->quantity ?? 0);
        if ($stored > 0 || $quantity <= 0) {
            return $stored;
        }

        $gross = (float) ($distribution->gross_value ?? 0);
        if ($gross <= 0) {
            $gross = (float) ($distribution->net_value ?? 0)
                + (float) ($distribution->admin_fee_amount ?? 0);
        }

        return $gross > 0 ? $gross / $quantity : 0.0;
    }

    private function receiptDistributionIntegrityMessage(
        $distributions,
        int $tenantId,
        int $projectId,
        ?int $associateId = null,
        ?int $receiptId = null,
        bool $requireUnbilled = true,
    ): ?string {
        $distributions = collect($distributions)->values();

        if ($distributions->isEmpty()) {
            return 'Nenhuma distribuicao valida encontrada para gerar o comprovante.';
        }

        $ids = $distributions->pluck('id')->map(fn ($id) => (int) $id)->all();

        foreach ($distributions as $distribution) {
            if ((int) $distribution->tenant_id !== $tenantId || (int) $distribution->sales_project_id !== $projectId) {
                return "A distribuicao #{$distribution->id} pertence a outro tenant ou projeto.";
            }

            if ($associateId && (int) $distribution->associate_id !== $associateId) {
                return "A distribuicao #{$distribution->id} pertence a outro associado.";
            }

            if (is_null($distribution->parent_delivery_id)) {
                return "A entrega #{$distribution->id} e uma recepcao-pai e nao pode entrar em comprovante financeiro.";
            }

            if (empty($distribution->customer_id)) {
                return "A distribuicao #{$distribution->id} esta sem cliente/destino.";
            }

            if ((float) ($distribution->quantity ?? 0) <= 0) {
                return "A distribuicao #{$distribution->id} esta com quantidade invalida.";
            }

            if ((float) ($distribution->unit_price ?? 0) <= 0) {
                return "A distribuicao #{$distribution->id} esta sem preco valido.";
            }

            if ((float) ($distribution->gross_value ?? 0) <= 0) {
                return "A distribuicao #{$distribution->id} esta com valor bruto zerado.";
            }

            if ($requireUnbilled && (
                $distribution->paid
                || $distribution->billing_status !== BillingStatus::UNBILLED
                || ! is_null($distribution->billing_receipt_id)
            )) {
                return "A distribuicao #{$distribution->id} ja foi faturada, paga ou vinculada a cobranca.";
            }

            if (! is_null($distribution->associate_receipt_id) && (int) $distribution->associate_receipt_id !== (int) $receiptId) {
                return "A distribuicao #{$distribution->id} ja esta vinculada ao comprovante #{$distribution->associate_receipt_id}.";
            }
        }

        $parentIds = $distributions->pluck('parent_delivery_id')->filter()->unique()->map(fn ($id) => (int) $id)->all();
        $parents = ProductionDelivery::where('tenant_id', $tenantId)
            ->whereIn('id', $parentIds)
            ->get()
            ->keyBy('id');

        foreach ($distributions as $distribution) {
            $parent = $parents->get((int) $distribution->parent_delivery_id);

            if (! $parent) {
                return "A distribuicao #{$distribution->id} esta sem entrega-pai valida.";
            }

            if ((int) $parent->sales_project_id !== $projectId || (int) $parent->associate_id !== (int) $distribution->associate_id) {
                return "A distribuicao #{$distribution->id} tem tenant, projeto ou associado incompatível com a entrega-pai.";
            }
        }

        foreach ($parents as $parent) {
            $distributed = Decimal::sum(ProductionDelivery::where('tenant_id', $tenantId)
                ->where('parent_delivery_id', $parent->id)
                ->whereNotIn('status', [DeliveryStatus::REJECTED->value, DeliveryStatus::CANCELLED->value])
                ->pluck('quantity'));

            if ($distributed->isGreaterThan($parent->quantity)) {
                return sprintf(
                    'A entrega #%d possui %.4f distribuidos para apenas %.4f recebidos.',
                    $parent->id,
                    (string) $distributed,
                    (float) $parent->quantity
                );
            }
        }

        $legacyReceipt = AssociateReceipt::where('tenant_id', $tenantId)
            ->where('sales_project_id', $projectId)
            ->where('status', '!=', ReceiptStatus::CANCELLED->value)
            ->when($associateId, fn ($query) => $query->where('associate_id', $associateId))
            ->when($receiptId, fn ($query) => $query->where('id', '!=', $receiptId))
            ->get()
            ->first(function (AssociateReceipt $receipt) use ($ids) {
                $receiptIds = collect($receipt->delivery_ids ?? [])->map(fn ($id) => (int) $id)->all();

                return ! empty(array_intersect($ids, $receiptIds));
            });

        if ($legacyReceipt) {
            return "Uma ou mais distribuicoes selecionadas ja constam no comprovante {$legacyReceipt->formatted_number}.";
        }

        return null;
    }

    /**
     * Show delivery dashboard with all active/draft projects
     */
    public function index()
    {
        $tenantId = session('tenant_id');
        if (! $tenantId) {
            return redirect()->route('home')->with('error', 'Selecione uma organização primeiro.');
        }

        $projects = SalesProject::where('tenant_id', $tenantId)
            ->whereIn('status', [ProjectStatus::DRAFT->value, ProjectStatus::ACTIVE->value, ProjectStatus::DELIVERIES_CLOSED->value])
            ->with(['customer', 'demands.product', 'deliveries' => fn ($query) => $query->whereNull('parent_delivery_id')])
            ->withSum('approvedDistributions as project_distributed_quantity', 'quantity')
            ->withSum('demands as project_target_quantity', 'target_quantity')
            ->orderByRaw("FIELD(status, 'active', 'deliveries_closed', 'draft')")
            ->orderBy('title')
            ->get()
            ->map(function ($project) {
                $totalTarget = (float) $project->project_target_quantity;
                $totalDelivered = (float) $project->project_distributed_quantity;
                $approvedDeliveries = $project->deliveries->where('status', DeliveryStatus::APPROVED->value)->count();
                $pendingDeliveries = $project->deliveries->where('status', DeliveryStatus::PENDING->value)->count();
                $rejectedDeliveries = $project->deliveries->where('status', DeliveryStatus::REJECTED->value)->count();
                $progress = $project->progress_percentage;

                return [
                    'id' => $project->id,
                    'title' => $project->title,
                    'customer_name' => $project->customer->name ?? '-',
                    'status' => $project->status->getLabel(),
                    'status_value' => $project->status->value,
                    'allow_any_product' => (bool) $project->allow_any_product,
                    'start_date' => $project->start_date?->format('d/m/Y'),
                    'end_date' => $project->end_date?->format('d/m/Y'),
                    'total_target' => $totalTarget,
                    'total_delivered' => $totalDelivered,
                    'remaining' => max(0, $totalTarget - $totalDelivered),
                    'progress' => $progress,
                    'approved_deliveries' => $approvedDeliveries,
                    'pending_deliveries' => $pendingDeliveries,
                    'rejected_deliveries' => $rejectedDeliveries,
                    'total_deliveries' => $project->deliveries->count(),
                    'products_count' => $project->allow_any_product ? '∞' : $project->demands->count(),
                    'days_remaining' => $project->end_date ? (int) ceil(now()->diffInDays($project->end_date, false)) : null,
                ];
            });

        $stats = [
            'active_projects' => $projects->where('status_value', ProjectStatus::ACTIVE->value)->count(),
            'draft_projects' => $projects->where('status_value', ProjectStatus::DRAFT->value)->count(),
            'total_deliveries_today' => ProductionDelivery::where('tenant_id', $tenantId)
                ->whereNull('parent_delivery_id')
                ->whereDate('delivery_date', today())->count(),
            // backward-compatibility: some views expect 'deliveries_today'
            'deliveries_today' => ProductionDelivery::where('tenant_id', $tenantId)
                ->whereNull('parent_delivery_id')
                ->whereDate('delivery_date', today())->count(),
            'pending_approvals' => ProductionDelivery::where('tenant_id', $tenantId)
                ->whereNull('parent_delivery_id')
                ->where('status', DeliveryStatus::PENDING)->count(),
            'total_delivered_this_week' => ProductionDelivery::where('tenant_id', $tenantId)
                ->whereNotNull('parent_delivery_id')->where('status', DeliveryStatus::APPROVED)
                ->whereBetween('delivery_date', [now()->startOfWeek(), now()->endOfWeek()])->sum('quantity'),
        ];

        $currentTenant = $this->currentTenant();

        $customers = Customer::where('tenant_id', $tenantId)
            ->where('status', true)
            ->orderBy('name')
            ->with('organization:id,name,short_name')
            ->get(['id', 'name', 'trade_name', 'organization_id']);

        return view('delivery.dashboard', compact('projects', 'stats', 'currentTenant', 'customers'));
    }

    /**
     * Show delivery registration page for specific project
     */
    public function register(Request $request)
    {
        $tenantId = session('tenant_id');
        if (! $tenantId) {
            return redirect()->route('home')->with('error', 'Selecione uma organização primeiro.');
        }

        $project = SalesProject::query()
            ->where('tenant_id', $tenantId)
            ->where('status', ProjectStatus::ACTIVE->value)
            ->with(['customer', 'customers', 'organizations'])
            ->findOrFail((int) $request->route('project'));

        $customers = app(ProjectDistributionCustomerService::class)->customers($project);
        $singleCustomer = $customers->count() === 1 ? $customers->first() : null;
        $selectedProject = [
            'id' => $project->id,
            'title' => $project->title,
            'customer_name' => $singleCustomer?->name,
            'default_customer_id' => $project->customer_id ? (int) $project->customer_id : null,
            'allow_any_product' => (bool) $project->allow_any_product,
            'admin_fee_percentage' => (float) ($project->admin_fee_percentage ?? 10),
            'customer_ids' => $customers->pluck('id')->map(fn ($id) => (int) $id)->values()->all(),
        ];
        $projects = collect([$selectedProject]);

        $associates = Associate::where('tenant_id', $tenantId)
            ->when($project->restrict_participants, fn ($query) => $query->whereIn(
                'id',
                ProjectAssociate::query()
                    ->where('tenant_id', $tenantId)
                    ->where('sales_project_id', $project->id)
                    ->where('status', 'active')
                    ->select('associate_id')
            ))
            ->with('user')
            ->whereHas('user', fn ($q) => $q->where('status', true))
            ->orderBy('id')
            ->get()
            ->map(fn ($a) => [
                'id' => $a->id,
                'name' => $a->display_name ?? "Associado #{$a->id}",
                'nickname' => $a->nickname ?? null,
                'registration_number' => $a->registration_number,
            ]);

        $customers = Customer::where('tenant_id', $tenantId)
            ->where('status', true)
            ->orderBy('name')
            ->with([
                'organization:id,name,short_name',
                'priceTable:id,tenant_id,name,code,active',
            ])
            ->get(['id', 'name', 'trade_name', 'organization_id', 'price_table_id']);

        $customerPriceReferences = $customers->map(fn (Customer $customer): array => [
            'id' => (int) $customer->id,
            'name' => $customer->trade_name ?: $customer->name,
            'price_table_id' => $customer->price_table_id ? (int) $customer->price_table_id : null,
            'price_table_name' => $customer->priceTable?->active ? $customer->priceTable->name : null,
        ])->values();

        $currentTenant = $this->currentTenant();

        return view('delivery.register', compact(
            'projects', 'associates', 'currentTenant', 'selectedProject', 'customers', 'customerPriceReferences'
        ));
    }

    /**
     * Return active customers list (JSON) for distribution selectors
     */
    public function getCustomers()
    {
        $tenantId = session('tenant_id');
        if (! $tenantId) {
            return response()->json(['error' => 'Tenant não encontrado'], 403);
        }

        $projectId = request()->integer('project_id');
        $customers = $projectId > 0
            ? app(ProjectDistributionCustomerService::class)->customers(
                SalesProject::query()->where('tenant_id', $tenantId)->findOrFail($projectId)
            )
            : Customer::where('tenant_id', $tenantId)
                ->where('status', true)
                ->with('organization:id,name,short_name')
                ->orderBy('name')
                ->get(['id', 'name', 'trade_name', 'organization_id', 'price_table_id']);

        $customers = $customers
            ->map(fn ($c) => [
                'id' => $c->id,
                'name' => $c->name,
                'trade_name' => $c->trade_name,
                'organization_id' => $c->organization_id,
                'organization_name' => $c->organization?->short_name ?? $c->organization?->name,
                'price_table_id' => $c->price_table_id,
            ]);

        return response()->json($customers);
    }

    public function distributionPrice(Request $request)
    {
        [$reception, $customer] = $this->distributionPriceContext(
            (int) session('tenant_id'),
            (int) $request->route('delivery'),
            (int) $request->route('customer')
        );

        $pricing = app(PricingService::class)->resolvePrice(
            $reception->product,
            $customer,
            $reception->salesProject
        );

        return response()->json([
            'success' => true,
            ...$this->distributionPricePayload($customer, $reception->product, $pricing),
        ]);
    }

    public function updateDistributionPrice(Request $request)
    {
        $validated = $request->validate([
            'sale_price' => ['required', 'numeric', 'gt:0', 'max:999999.9999'],
        ]);

        [$reception, $customer] = $this->distributionPriceContext(
            (int) session('tenant_id'),
            (int) $request->route('delivery'),
            (int) $request->route('customer')
        );

        $context = app(PricingService::class)->contextTable((int) $reception->tenant_id, $customer, $reception->salesProject);
        if ($context && $context[1] !== 'customer') {
            throw ValidationException::withMessages(['sale_price' => 'Altere a tabela vigente no portal de produtos e preços.']);
        }
        $priceTable = $customer->priceTable;
        if ($priceTable && (int) $priceTable->tenant_id !== (int) $reception->tenant_id) {
            abort(404);
        }

        if ($priceTable && $priceTable->active) {
            $this->authorize('update', $priceTable);
            $priceTable->assertEditable();
        } else {
            $this->authorize('create', PriceTable::class);
        }

        [$priceTable, $item] = DB::transaction(function () use ($priceTable, $reception, $customer, $validated) {
            \App\Models\Tenant::query()->lockForUpdate()->findOrFail($reception->tenant_id);
            $lockedCustomer = Customer::query()
                ->where('tenant_id', $reception->tenant_id)
                ->lockForUpdate()
                ->findOrFail($customer->id);

            $currentPriceTable = $lockedCustomer->price_table_id
                ? PriceTable::query()
                    ->where('tenant_id', $reception->tenant_id)
                    ->find($lockedCustomer->price_table_id)
                : null;

            if ($currentPriceTable?->active) {
                $this->authorize('update', $currentPriceTable);
                $currentPriceTable->assertEditable();
                $priceTable = $currentPriceTable;
            }

            $context = app(PricingService::class)->contextTable((int) $reception->tenant_id, $lockedCustomer, $reception->salesProject()->first());
            if ($context && $context[1] !== 'customer') {
                throw ValidationException::withMessages(['sale_price' => 'A tabela vigente mudou. Consulte o portal de produtos.']);
            }
            $newTable = ! $priceTable || ! $priceTable->active;
            if ($newTable) {
                $priceTable = PriceTable::create([
                    'tenant_id' => $reception->tenant_id,
                    'name' => 'Preços - '.($customer->trade_name ?: $customer->name),
                    'year' => now()->year,
                    'active' => false,
                    'created_by' => Auth::id(),
                ]);
                $lockedCustomer->update(['price_table_id' => $priceTable->id]);
                $customer->setRelation('priceTable', $priceTable);
                $customer->price_table_id = $priceTable->id;
            }

            $item = PriceTableItem::withTrashed()
                ->where('price_table_id', $priceTable->id)
                ->where('product_id', $reception->product_id)
                ->lockForUpdate()
                ->first();

            if ($item) {
                if ($item->trashed()) {
                    $item->restore();
                }
                $item->update(['sale_price' => $validated['sale_price']]);
            } else {
                $item = PriceTableItem::create([
                    'price_table_id' => $priceTable->id,
                    'product_id' => $reception->product_id,
                    'sale_price' => $validated['sale_price'],
                ]);
            }

            if ($newTable) {
                $priceTable = app(\App\Services\PriceTablePublication::class)->publish($priceTable);
            }

            activity('price_tables')
                ->performedOn($priceTable)
                ->causedBy(Auth::user())
                ->withProperties([
                    'tenant_id' => $reception->tenant_id,
                    'customer_id' => $customer->id,
                    'product_id' => $reception->product_id,
                    'sale_price' => (string) $item->sale_price,
                    'source' => 'delivery_distribution_drawer',
                ])
                ->log('Preco de distribuicao atualizado');

            return [$priceTable, $item];
        }, 5);

        $customer->setRelation('priceTable', $priceTable);

        return response()->json([
            'success' => true,
            'message' => 'Preco atualizado.',
            ...$this->distributionPricePayload($customer, $reception->product, [
                'sale_price' => (string) $item->sale_price,
                'cost_price' => $item->cost_price !== null ? (string) $item->cost_price : null,
                'source' => 'price_table',
                'price_table_id' => $priceTable->id,
            ]),
        ]);
    }

    private function distributionPriceContext(int $tenantId, int $deliveryId, int $customerId): array
    {
        abort_unless($tenantId > 0, 403);

        $reception = ProductionDelivery::query()
            ->where('tenant_id', $tenantId)
            ->whereNull('parent_delivery_id')
            ->with(['salesProject', 'product'])
            ->findOrFail($deliveryId);
        abort_unless($reception->salesProject && $reception->product, 404);
        abort_unless(
            (int) $reception->salesProject->tenant_id === $tenantId
            && (int) $reception->product->tenant_id === $tenantId,
            404
        );

        $customer = Customer::query()
            ->where('tenant_id', $tenantId)
            ->where('status', true)
            ->with('priceTable')
            ->findOrFail($customerId);

        app(ProjectDistributionCustomerService::class)
            ->assertAllowed($reception->salesProject, [$customer->id]);

        return [$reception, $customer];
    }

    private function distributionPricePayload(Customer $customer, Product $product, array $pricing): array
    {
        $priceTable = $customer->priceTable;
        $canConfigure = $priceTable && $priceTable->active
            ? (int) $priceTable->tenant_id === (int) $customer->tenant_id
                && ! $priceTable->published_at
                && Auth::user()?->can('update', $priceTable)
            : Auth::user()?->can('create', PriceTable::class);

        if (in_array($pricing['scope'] ?? null, ['project', 'contract', 'default'], true)) $canConfigure = false;

        return [
            'code' => $pricing['source'] === 'unpriced' ? 'missing_price' : 'price_available',
            'customer_id' => $customer->id,
            'customer_name' => $customer->trade_name ?: $customer->name,
            'product_id' => $product->id,
            'product_name' => $product->name,
            'unit_price' => $pricing['source'] === 'unpriced' ? null : (float) $pricing['sale_price'],
            'price_source' => $pricing['source'],
            'price_table_name' => isset($pricing['price_table_id']) ? PriceTable::where('tenant_id', $customer->tenant_id)->whereKey($pricing['price_table_id'])->value('name') : $priceTable?->name,
            'has_price_table' => (bool) ($priceTable && $priceTable->active),
            'can_configure_price' => (bool) $canConfigure,
        ];
    }

    /**
     * Distribute an approved reception delivery to one or more customers.
     * Creates child ProductionDelivery records (distribution records).
     */
    public function distribute(Request $request)
    {
        $deliveryId = (int) $request->route('delivery');
        $tenantId = session('tenant_id');

        if (! $tenantId) {
            return response()->json(['success' => false, 'message' => 'Sessão expirada.'], 403);
        }

        $validated = $request->validate([
            'distributions' => 'required|array|min:1|max:50',
            'distributions.*.customer_id' => 'required|integer|exists:customers,id',
            'distributions.*.quantity' => 'required|numeric|min:0.001|decimal:0,4',
            'distributions.*.consumption' => 'sometimes|array',
            'distributions.*.pre_distribution_item_id' => 'sometimes|nullable|integer|min:1',
            'distributions.*.pre_distribution_version' => 'required_with:distributions.*.pre_distribution_item_id|integer|min:1',
        ]);

        $hasSnippets = collect($validated['distributions'])->contains(fn ($row) => ! empty($row['pre_distribution_item_id']));
        $reconciliation = $hasSnippets ? app(\App\Services\PreDistributions\PreDistributionReconciliationService::class) : null;
        $operationKey = $request->header('Idempotency-Key') ?: $request->input('operation_key', '');
        abort_unless(is_string($operationKey), 422, 'Chave de operação inválida.');
        if ($reconciliation && ($replay = $reconciliation->replay((int) $tenantId, $request->user(), $operationKey, $deliveryId, $validated['distributions'])) !== null) {
            return response()->json($replay);
        }
        $operation = ! $hasSnippets && $operationKey !== '' ? new DeliveryDistributionOperation(
            (int) $tenantId, $deliveryId, (int) $request->user()->id, $operationKey, $validated['distributions'],
        ) : null;
        if (($replay = $operation?->replay()) !== null) {
            return response()->json($replay);
        }

        $reception = ProductionDelivery::where('tenant_id', $tenantId)
            ->whereNull('parent_delivery_id')
            ->findOrFail($deliveryId);

        if (! $reception->sales_project_id || ! $reception->salesProject) {
            return response()->json([
                'success' => false,
                'message' => 'Esta entrega não pertence a um projeto de venda e não pode ser distribuída.',
            ], 422);
        }

        if ($reception->status !== DeliveryStatus::APPROVED) {
            return response()->json(['success' => false, 'message' => 'Somente entregas aprovadas podem ser distribuídas.'], 422);
        }

        $newTotal = collect($validated['distributions'])->reduce(
            fn (string $total, array $row) => bcadd($total, (string) $row['quantity'], 4),
            '0',
        );

        // Validate customers belong to this tenant
        $customerIds = collect($validated['distributions'])->pluck('customer_id')->unique();
        $validCount = Customer::where('tenant_id', $tenantId)->whereIn('id', $customerIds)->count();
        if ($validCount !== $customerIds->count()) {
            return response()->json(['success' => false, 'message' => 'Cliente inválido.'], 422);
        }

        $project = $reception->salesProject;
        try {
            app(ProjectDistributionCustomerService::class)->assertAllowed($project, $customerIds);
        } catch (ValidationException $exception) {
            return response()->json([
                'success' => false,
                'message' => collect($exception->errors())->flatten()->first(),
                'errors' => $exception->errors(),
            ], 422);
        }

        try {
            DB::beginTransaction();

            $preContext = $reconciliation?->begin((int) $tenantId, $request->user(), $operationKey, $deliveryId, $validated['distributions']);
            if (isset($preContext['replay'])) {
                DB::commit();
                return response()->json($preContext['replay']);
            }

            $reception = ProductionDelivery::where('tenant_id', $tenantId)
                ->whereNull('parent_delivery_id')
                ->lockForUpdate()
                ->findOrFail($deliveryId);
            if (($replay = $operation?->replay()) !== null) {
                DB::commit();
                return response()->json($replay);
            }
            if ($reception->status !== DeliveryStatus::APPROVED || ! $reception->sales_project_id) {
                throw ValidationException::withMessages(['distributions' => 'A entrega oficial deixou de estar aprovada. Atualize os dados antes de continuar.']);
            }
            $lockedDistributed = $this->lockedDistributionQuantity((int) $tenantId, $reception->id);
            if (bccomp(bcadd($lockedDistributed, $newTotal, 4), (string) $reception->quantity, 4) > 0) {
                throw ValidationException::withMessages([
                    'distributions' => 'Os dados desta entrega foram atualizados por outro usuario. Revise o saldo disponivel antes de continuar.',
                ]);
            }

            $pricingService = app(PricingService::class);
            $calculator = app(ProjectFinancialCalculator::class);
            $requestFulfillment = app(BuyerRequestFulfillmentService::class);
            $product = $reception->product;

            $created = [];
            $affectedOrganizations = collect();
            foreach ($validated['distributions'] as $dist) {
                $customer = Customer::where('tenant_id', $tenantId)
                    ->with('organization')
                    ->findOrFail((int) $dist['customer_id']);

                if ($project && $customer->organization && $requestFulfillment->limitIsEnabled($project, $customer->organization)) {
                    $remaining = $requestFulfillment->remainingQuantity(
                        (int) $tenantId,
                        (int) $project->id,
                        (int) $customer->organization_id,
                        (int) $reception->product_id,
                        (int) $customer->id
                    );
                    if ((float) $dist['quantity'] > $remaining + 0.00005) {
                        DB::rollBack();

                        return response()->json([
                            'success' => false,
                            'message' => 'Esta organizacao limita a distribuicao ao solicitado. Saldo disponivel para '
                                .($customer->trade_name ?: $customer->name).': '
                                .number_format($remaining, 3, ',', '.').'.',
                        ], 422);
                    }

                }

                // 1. Resolve o preço de venda pelo motor de preços
                $priceResult = $pricingService->resolvePrice($product, $customer, $project);

                // Bloquear distribuição se o produto não tem preço configurado
                if ($priceResult['source'] === 'unpriced' || bccomp((string) $priceResult['sale_price'], '0', 4) === 0) {
                    DB::rollBack();

                    return response()->json([
                        'success' => false,
                        'message' => 'O produto "'.$product->name.'" não tem preço configurado para o cliente "'.($customer->trade_name ?: $customer->name).'". Configure a tabela de preços antes de distribuir.',
                        ...$this->distributionPricePayload($customer, $product, $priceResult),
                    ], 422);
                }

                $unitPrice = $priceResult['sale_price'];
                $qty = (string) $dist['quantity'];
                $gross = bcmul($qty, $unitPrice, 8);

                if ($project) {
                    $associate = Associate::where('tenant_id', $tenantId)->findOrFail($reception->associate_id);
                    app(AssociateProjectLimitService::class)->validateDistribution(
                        $project,
                        $associate,
                        (float) $gross
                    );
                }

                // 2. Aplica taxas pelo motor financeiro central
                $financial = $project ? $calculator->calculate($project, $gross) : [
                    'total_fee' => '0',
                    'net' => $gross,
                    'admin_fee_percentage_eff' => '0',
                ];

                $child = ProductionDelivery::create([
                    'tenant_id' => $tenantId,
                    'sales_project_id' => $reception->sales_project_id,
                    'project_demand_id' => $reception->project_demand_id,
                    'associate_id' => $reception->associate_id,
                    'product_id' => $reception->product_id,
                    'customer_id' => (int) $dist['customer_id'],
                    'parent_delivery_id' => $reception->id,
                    'delivery_date' => $reception->delivery_date,
                    'quantity' => $qty,
                    'unit_price' => $unitPrice,
                    'cost_price_used' => $priceResult['cost_price'],
                    'admin_fee_percentage' => $financial['admin_fee_percentage_eff'],
                    'admin_fee_amount' => $financial['total_fee'],
                    'net_value' => $financial['net'],
                    'price_table_id' => $priceResult['price_table_id'],
                    'price_source' => $priceResult['source'],
                    // Distributions are auto-approved: the parent was already approved
                    // and distribution = the act of validating the sale.
                    'status' => DeliveryStatus::APPROVED,
                    'quality_grade' => $reception->quality_grade,
                    'received_by' => Auth::id(),
                    'approved_by' => Auth::id(),
                    'approved_at' => now(),
                    'paid' => false,
                ]);
                $created[] = $child->id;
                if ($reconciliation) $reconciliation->attach($preContext, $dist, $child, $request->user());
                if (! empty($dist['consumption'])) {
                    app(\App\Services\Planning\ProjectPlanningService::class)->saveConsumption($project, (int) $child->id, $dist['consumption']);
                }
                if ($customer->organization_id) {
                    $affectedOrganizations->push((int) $customer->organization_id);
                }
            }

            $result = ['success' => true, 'message' => count($created).' distribuição(ões) criada(s).',
                'delivery_id' => $reception->id, 'created_ids' => $created];
            if ($reconciliation) $reconciliation->finish($preContext, $request->user(), $result);
            $operation?->record($result);
            DB::commit();

            rescue(fn () => app(NotificationService::class)->notifyDistributionCompleted($reception, count($created)));

            $affectedOrganizations->unique()->each(function (int $organizationId) use ($requestFulfillment, $tenantId, $project) {
                if ($project) {
                    rescue(fn () => $requestFulfillment->updateProjectOrganizationStatuses((int) $tenantId, (int) $project->id, $organizationId));
                }
            });

            return response()->json($result);
        } catch (\Symfony\Component\HttpKernel\Exception\HttpExceptionInterface $e) {
            DB::rollBack();
            return response()->json(['success' => false, 'message' => $e->getMessage()], $e->getStatusCode());
        } catch (ValidationException $e) {
            DB::rollBack();

            return response()->json(['success' => false, 'message' => collect($e->errors())->flatten()->first(), 'errors' => $e->errors()], 422);
        } catch (\Throwable $e) {
            DB::rollBack();

            if ($reconciliation) {
                Log::error('Falha na confirmação de distribuições com pré-distribuições.', [
                    'tenant_id' => $tenantId, 'delivery_id' => $deliveryId, 'operation_key' => $operationKey,
                    'exception' => get_class($e), 'code' => $e->getCode(),
                ]);
                return response()->json(['success' => false, 'message' => 'Não foi possível retornar a confirmação. Tente novamente; a chave da operação impede duplicação.'], 500);
            }
            return response()->json(['success' => false, 'message' => 'Erro: '.$e->getMessage()], 500);
        }
    }

    /**
     * Delete an individual distribution (child delivery — parent_delivery_id NOT NULL)
     * Only if project is not yet finalized/delivered.
     */
    public function deleteDistribution(Request $request)
    {
        $distributionId = (int) $request->route('distribution');
        $tenantId = session('tenant_id');

        if (! $tenantId) {
            return response()->json(['success' => false, 'message' => 'Sessão expirada.'], 403);
        }

        $distribution = ProductionDelivery::where('tenant_id', $tenantId)
            ->whereNotNull('parent_delivery_id')
            ->findOrFail($distributionId);

        // Block if the parent project is completed or cancelled
        if ($distribution->salesProject && ! $distribution->salesProject->status?->allowsFinancial()) {
            return response()->json(['success' => false, 'message' => 'Não é possível remover distribuições de um projeto que não está em fase financeira ativa.'], 400);
        }

        if ($distribution->paid || $distribution->billing_status !== BillingStatus::UNBILLED) {
            return response()->json([
                'success' => false,
                'message' => 'Esta distribuicao nao pode ser excluida porque ja foi faturada ou paga.',
            ], 422);
        }

        if ($distribution->billing_receipt_id) {
            return response()->json([
                'success' => false,
                'message' => 'Esta distribuicao ja esta vinculada a um comprovante de cobranca e nao pode ser excluida diretamente.',
            ], 422);
        }

        $customerDrafts = CustomerBillingReceipt::withoutGlobalScopes()
            ->where('tenant_id', $tenantId)
            ->where(function ($query) use ($distribution): void {
                $query->whereJsonContains('delivery_ids', (int) $distribution->id)
                    ->orWhereJsonContains('delivery_ids', (string) $distribution->id);
            })
            ->get();
        if ($customerDrafts->contains(fn (CustomerBillingReceipt $customerReceipt): bool => ! $customerReceipt->isEditable())) {
            return response()->json([
                'success' => false,
                'message' => 'Esta distribuição pertence a um faturamento já emitido. Use o fluxo formal de cancelamento ou correção do documento.',
            ], 422);
        }

        $projectId = $distribution->sales_project_id;
        $organizationId = $distribution->customer?->organization_id;
        $receipt = $distribution->associateReceipt;

        if ($receipt?->isLocked()) {
            return response()->json([
                'success' => false,
                'message' => 'Esta distribuicao nao pode ser excluida porque esta em um comprovante pago.',
            ], 422);
        }

        $confirmation = app(DestructiveActionConfirmationService::class);
        if (! $confirmation->verifyAndConsume(
            $request,
            'delete_distribution',
            (int) $distribution->id,
            $request->string('confirmation_id')->toString() ?: null,
            $request->string('confirmation_code')->toString() ?: null,
        )) {
            return response()->json([
                'success' => false,
                'requires_strong_confirmation' => true,
                'message' => $receipt || $customerDrafts->isNotEmpty()
                    ? 'A distribuição está em um comprovante ou faturamento em rascunho. Confirme sua identidade para removê-la e recalcular os documentos.'
                    : 'Confirme sua identidade ou o código de segurança para excluir esta distribuição.',
                'confirmation_url' => route('delivery.distributions.confirmation', [
                    'tenant' => $this->currentTenant()?->slug,
                    'distribution' => $distribution->id,
                ]),
            ], 409);
        }

        DB::transaction(function () use ($distribution, $receipt, $customerDrafts) {
            foreach ($customerDrafts as $customerDraft) {
                $lockedDraft = CustomerBillingReceipt::withoutGlobalScopes()
                    ->where('tenant_id', $distribution->tenant_id)
                    ->lockForUpdate()
                    ->findOrFail($customerDraft->id);
                if (! $lockedDraft->isEditable()) {
                    throw ValidationException::withMessages([
                        'distribution' => 'O faturamento deixou de ser rascunho durante a operação. Atualize a página.',
                    ]);
                }

                $nextIds = collect($lockedDraft->delivery_ids ?? [])
                    ->map(fn ($id): int => (int) $id)
                    ->reject(fn (int $id): bool => $id === (int) $distribution->id)
                    ->unique()->values();
                $activeIds = ProductionDelivery::withoutGlobalScopes()
                    ->where('tenant_id', $lockedDraft->tenant_id)
                    ->whereNull('deleted_at')
                    ->whereIn('id', $nextIds)
                    ->pluck('id')->map(fn ($id): int => (int) $id)->values()->all();
                $projects = app(CustomerBillingProjectContextService::class)->projectsForReceipt($lockedDraft);
                $snapshot = app(CustomerBillingReceiptService::class)->computeDraftSnapshotForIds(
                    (int) $lockedDraft->tenant_id,
                    $activeIds,
                    $projects,
                );
                $lockedDraft->update([
                    'delivery_ids' => $activeIds,
                    'total_gross' => $snapshot['total_gross'],
                    'total_fees' => $snapshot['total_fees'],
                    'total_net' => $snapshot['total_net'],
                    'fee_snapshot' => array_merge($snapshot['fee_snapshot'], ['draft_preview' => true]),
                ]);
            }

            if ($receipt) {
                $nextIds = collect($receipt->delivery_ids ?? [])
                    ->map(fn ($id) => (int) $id)
                    ->reject(fn ($id) => $id === (int) $distribution->id)
                    ->values()
                    ->all();

                $remaining = ProductionDelivery::where('tenant_id', $receipt->tenant_id)
                    ->where('sales_project_id', $receipt->sales_project_id)
                    ->where('associate_id', $receipt->associate_id)
                    ->where('associate_receipt_id', $receipt->id)
                    ->where('id', '!=', $distribution->id)
                    ->whereNotNull('parent_delivery_id')
                    ->get();

                if ($remaining->isNotEmpty() && $receipt->project) {
                    $snapshot = app(AssociateReceiptService::class)
                        ->computeSnapshot($remaining, $receipt->project);
                    $receipt->update([
                        'delivery_ids' => $nextIds,
                        'total_gross' => $snapshot['total_gross'],
                        'total_fees' => $snapshot['total_fees'],
                        'total_net' => $snapshot['total_net'],
                        'fee_snapshot' => $snapshot['fee_snapshot'],
                        'status' => ReceiptStatus::OBSOLETE->value,
                        'obsolete_at' => now(),
                        'obsolete_by' => Auth::id(),
                        'obsolete_reason' => 'Distribuicao removida do comprovante.',
                    ]);
                } else {
                    $receipt->update([
                        'delivery_ids' => [],
                        'total_gross' => 0,
                        'total_fees' => 0,
                        'total_net' => 0,
                        'fee_snapshot' => null,
                        'status' => ReceiptStatus::OBSOLETE->value,
                        'obsolete_at' => now(),
                        'obsolete_by' => Auth::id(),
                        'obsolete_reason' => 'Distribuicao removida do comprovante.',
                    ]);
                }
            }

            $distribution->associate_receipt_id = null;
            $distribution->billing_receipt_id = null;
            $distribution->saveQuietly();
            $distribution->delete();
        });

        if ($projectId && $organizationId) {
            app(BuyerRequestFulfillmentService::class)
                ->updateProjectOrganizationStatuses((int) $tenantId, (int) $projectId, (int) $organizationId);
        }

        // Return updated totals for the parent reception
        $parentId = $distribution->parent_delivery_id;
        $distTotal = ProductionDelivery::where('tenant_id', $tenantId)
            ->where('parent_delivery_id', $parentId)
            ->sum('quantity');
        $distNetTotal = ProductionDelivery::where('tenant_id', $tenantId)
            ->where('parent_delivery_id', $parentId)
            ->sum('net_value');

        return response()->json([
            'success' => true,
            'message' => 'Distribuição removida.',
            'parent_delivery_id' => $parentId,
            'deleted_id' => $distributionId,
            'dist_total_qty' => (float) $distTotal,
            'dist_total_net' => (float) $distNetTotal,
        ]);
    }

    public function issueDistributionDeleteConfirmation(Request $request)
    {
        $tenantId = (int) session('tenant_id');
        abort_unless($tenantId > 0, 403);
        $distribution = ProductionDelivery::withoutGlobalScopes()
            ->where('tenant_id', $tenantId)
            ->whereNull('deleted_at')
            ->whereNotNull('parent_delivery_id')
            ->findOrFail((int) $request->route('distribution'));
        $challenge = app(DestructiveActionConfirmationService::class)
            ->issue($request, 'delete_distribution', (int) $distribution->id);

        return response()->json([
            'success' => true,
            'confirmation' => $challenge,
            'passkey_routes' => [
                'options' => route('security.reauth.passkey.options'),
                'submit' => route('security.reauth.passkey.store'),
            ],
        ])->header('Cache-Control', 'no-store, private');
    }

    public function updateDistribution(Request $request)
    {
        $distributionId = (int) $request->route('distribution');
        $tenantId = session('tenant_id');

        if (! $tenantId) {
            return response()->json(['success' => false, 'message' => 'Sessao expirada.'], 403);
        }

        $validated = $request->validate([
            'customer_id' => 'required|integer|exists:customers,id',
            'quantity' => 'required|numeric|min:0.001|decimal:0,4',
        ]);

        $distribution = ProductionDelivery::where('tenant_id', $tenantId)
            ->whereNotNull('parent_delivery_id')
            ->with(['parentDelivery', 'salesProject', 'customer.organization', 'associateReceipt'])
            ->findOrFail($distributionId);

        if ($distribution->paid || $distribution->billing_status !== BillingStatus::UNBILLED || $distribution->billing_receipt_id) {
            return response()->json([
                'success' => false,
                'message' => 'Esta distribuicao nao pode ser editada porque ja foi faturada ou paga.',
            ], 422);
        }

        $receipt = $distribution->associateReceipt;
        if ($receipt?->isLocked()) {
            return response()->json([
                'success' => false,
                'message' => 'Esta distribuicao ja esta em um comprovante pago e nao pode ser editada.',
            ], 422);
        }

        $parent = $distribution->parentDelivery;
        if (! $parent) {
            return response()->json(['success' => false, 'message' => 'Distribuicao sem entrega-pai valida.'], 422);
        }

        $customer = Customer::where('tenant_id', $tenantId)
            ->with('organization')
            ->findOrFail((int) $validated['customer_id']);

        $project = $parent->salesProject;
        if ($project) {
            try {
                app(ProjectDistributionCustomerService::class)->assertAllowed($project, [$customer->id]);
            } catch (ValidationException $exception) {
                return response()->json([
                    'success' => false,
                    'message' => collect($exception->errors())->flatten()->first(),
                    'errors' => $exception->errors(),
                ], 422);
            }
        }

        $newQuantity = (float) $validated['quantity'];

        $requestFulfillment = app(BuyerRequestFulfillmentService::class);
        if ($project && $customer->organization && $requestFulfillment->limitIsEnabled($project, $customer->organization)) {
            $remaining = $requestFulfillment->remainingQuantity(
                (int) $tenantId,
                (int) $project->id,
                (int) $customer->organization_id,
                (int) $parent->product_id,
                (int) $customer->id
            );

            if ((int) $customer->id === (int) $distribution->customer_id) {
                $remaining += (float) $distribution->quantity;
            }

            if ($newQuantity > $remaining + 0.0005) {
                return response()->json([
                    'success' => false,
                    'message' => 'Esta organizacao limita a distribuicao ao solicitado. Saldo disponivel: '
                        .number_format(max(0, $remaining), 3, ',', '.').'.',
                ], 422);
            }
        }

        $pricingService = app(PricingService::class);
        $calculator = app(ProjectFinancialCalculator::class);
        $product = $parent->product;
        $sameCustomer = (int) $distribution->customer_id === (int) $customer->id;
        $previousPrice = (string) $distribution->unit_price;
        $priceResult = $sameCustomer && bccomp($previousPrice, '0', 4) > 0 ? [
            'sale_price' => $previousPrice, 'cost_price' => $distribution->cost_price_used,
            'price_table_id' => $distribution->price_table_id, 'source' => $distribution->price_source ?? 'price_table',
        ] : $pricingService->resolvePrice($product, $customer, $project);

        if ($priceResult['source'] === 'unpriced' || bccomp((string) $priceResult['sale_price'], '0', 4) === 0) {
            return response()->json([
                'success' => false,
                'message' => 'O produto "'.$product->name.'" nao tem preco configurado para o cliente "'.($customer->trade_name ?: $customer->name).'".',
                ...$this->distributionPricePayload($customer, $product, $priceResult),
            ], 422);
        }

        $qty = (string) $validated['quantity'];
        $unitPrice = $priceResult['sale_price'];
        $gross = bcmul($qty, $unitPrice, 8);
        $financial = $project ? $calculator->calculate($project, $gross) : [
            'total_fee' => '0',
            'net' => $gross,
            'admin_fee_percentage_eff' => '0',
        ];

        $oldOrganizationId = $distribution->customer?->organization_id;

        DB::transaction(function () use ($project, $parent, $distribution, $customer, $qty, $gross, $unitPrice, $priceResult, $financial, $tenantId, $sameCustomer, $previousPrice) {
            $lockedParent = ProductionDelivery::where('tenant_id', $tenantId)
                ->whereNull('parent_delivery_id')
                ->lockForUpdate()
                ->findOrFail($parent->id);
            $distribution->refresh();
            if ($sameCustomer && ((int) $distribution->customer_id !== (int) $customer->id || (string) $distribution->unit_price !== $previousPrice)) {
                throw ValidationException::withMessages(['quantity' => 'O preço ou cliente da distribuição mudou. Atualize o registro.']);
            }
            if ($lockedParent->status !== DeliveryStatus::APPROVED
                || $distribution->status !== DeliveryStatus::APPROVED
                || $distribution->paid || $distribution->billing_status !== BillingStatus::UNBILLED
                || $distribution->billing_receipt_id || $distribution->associateReceipt?->isLocked()) {
                throw ValidationException::withMessages(['quantity' => 'A distribuição foi alterada, faturada ou bloqueada. Atualize o registro antes de continuar.']);
            }

            $lockedSiblingTotal = $this->lockedDistributionQuantity((int) $tenantId, $lockedParent->id, $distribution->id);
            if (bccomp(bcadd($lockedSiblingTotal, $qty, 4), (string) $lockedParent->quantity, 4) > 0) {
                throw ValidationException::withMessages([
                    'quantity' => 'Os dados desta entrega foram atualizados por outro usuario. Revise o saldo disponivel antes de continuar.',
                ]);
            }

            if ($project) {
                $associate = Associate::where('tenant_id', $tenantId)->findOrFail($parent->associate_id);
                app(AssociateProjectLimitService::class)->validateDistribution(
                    $project,
                    $associate,
                    (float) $gross,
                    $distribution->id
                );
            }

            $distribution->update([
                'customer_id' => (int) $customer->id,
                'quantity' => $qty,
                'unit_price' => $unitPrice,
                'cost_price_used' => $priceResult['cost_price'],
                'admin_fee_percentage' => $financial['admin_fee_percentage_eff'],
                'admin_fee_amount' => $financial['total_fee'],
                'net_value' => $financial['net'],
                'price_table_id' => $priceResult['price_table_id'],
                'price_source' => $priceResult['source'],
            ]);
        });

        if ($receipt && ! $receipt->isLocked()) {
            $receiptDistributions = ProductionDelivery::where('tenant_id', $tenantId)
                ->where('associate_receipt_id', $receipt->id)
                ->whereNotNull('parent_delivery_id')
                ->get();

            if ($receiptDistributions->isNotEmpty() && $project) {
                $snapshot = app(AssociateReceiptService::class)
                    ->computeSnapshot($receiptDistributions, $project);

                $receipt->update([
                    'total_gross' => $snapshot['total_gross'],
                    'total_fees' => $snapshot['total_fees'],
                    'total_net' => $snapshot['total_net'],
                    'fee_snapshot' => $snapshot['fee_snapshot'],
                    'status' => ReceiptStatus::OBSOLETE->value,
                    'obsolete_at' => now(),
                    'obsolete_by' => Auth::id(),
                    'obsolete_reason' => 'Distribuicao editada depois da geracao do comprovante.',
                ]);
            } else {
                $receipt->update([
                    'status' => ReceiptStatus::OBSOLETE->value,
                    'obsolete_at' => now(),
                    'obsolete_by' => Auth::id(),
                    'obsolete_reason' => 'Distribuicao editada depois da geracao do comprovante.',
                ]);
            }
        }

        collect([$oldOrganizationId, $customer->organization_id])
            ->filter()
            ->unique()
            ->each(function (int $organizationId) use ($requestFulfillment, $tenantId, $project) {
                if ($project) {
                    $requestFulfillment->updateProjectOrganizationStatuses((int) $tenantId, (int) $project->id, $organizationId);
                }
            });

        $distTotal = ProductionDelivery::where('tenant_id', $tenantId)
            ->where('parent_delivery_id', $parent->id)
            ->sum('quantity');
        $distNetTotal = ProductionDelivery::where('tenant_id', $tenantId)
            ->where('parent_delivery_id', $parent->id)
            ->sum('net_value');

        return response()->json([
            'success' => true,
            'message' => 'Distribuicao atualizada.',
            'delivery_id' => $parent->id,
            'parent_delivery_id' => $parent->id,
            'distribution' => [
                'id' => $distribution->id,
                'customer_id' => $customer->id,
                'customer' => $customer->trade_name ?: $customer->name,
                'qty' => (float) $distribution->quantity,
                'unit_price' => (float) $distribution->unit_price,
                'net' => (float) $distribution->net_value,
                'billed' => false,
                'paid' => false,
                'in_receipt' => $this->hasCurrentAssociateReceiptLink($distribution),
                'receipt_id' => $this->hasCurrentAssociateReceiptLink($distribution) ? $distribution->associate_receipt_id : null,
                'receipt_number' => $this->hasCurrentAssociateReceiptLink($distribution) ? $receipt?->formatted_number : null,
                'billing_receipt_id' => $distribution->billing_receipt_id,
                'billing_status' => $distribution->billing_status?->value,
                'locked' => false,
            ],
            'dist_total_qty' => (float) $distTotal,
            'dist_total_net' => (float) $distNetTotal,
        ]);
    }

    /**
     * Delete a pending delivery (only PENDING, only same session owner)
     */
    public function deleteDelivery(Request $request)
    {
        $deliveryId = (int) $request->route('delivery');
        $tenantId = session('tenant_id');

        if (! $tenantId) {
            return response()->json(['success' => false, 'message' => 'Sessão expirada.'], 403);
        }

        $delivery = ProductionDelivery::where('tenant_id', $tenantId)
            ->where('received_by', Auth::id())
            ->with('distributions')
            ->findOrFail($deliveryId);

        if ($delivery->parent_delivery_id) {
            return response()->json([
                'success' => false,
                'message' => 'Use a acao de remover distribuicao para excluir um destino especifico.',
            ], 422);
        }

        // Only operational statuses can be deleted. Every deletion still requires
        // the server-bound confirmation checked below.
        $allowedStatuses = [DeliveryStatus::PENDING, DeliveryStatus::REJECTED, DeliveryStatus::APPROVED];
        if (! in_array($delivery->status, $allowedStatuses)) {
            return response()->json(['success' => false, 'message' => 'Esta entrega não pode ser excluída.'], 400);
        }

        $blockedDistribution = $delivery->distributions->first(function (ProductionDelivery $distribution) {
            return $distribution->paid
                || $distribution->billing_status !== BillingStatus::UNBILLED
                || $distribution->associate_receipt_id
                || $distribution->billing_receipt_id;
        });

        if ($blockedDistribution) {
            return response()->json([
                'success' => false,
                'message' => 'Esta entrega nao pode ser excluida porque possui distribuicoes vinculadas a comprovantes, faturamento ou pagamento.',
            ], 422);
        }

        if (! app(DestructiveActionConfirmationService::class)->verifyAndConsume(
            $request,
            'delete_delivery',
            (int) $delivery->id,
            $request->string('confirmation_id')->toString() ?: null,
            $request->string('confirmation_code')->toString() ?: null,
        )) {
            return response()->json([
                'success' => false,
                'requires_strong_confirmation' => true,
                'message' => 'Confirme sua identidade para excluir esta entrega e suas distribuições.',
                'confirmation_url' => route('delivery.deliveries.confirmation', [
                    'tenant' => $this->currentTenant()?->slug,
                    'delivery' => $delivery->id,
                ]),
            ], 409);
        }

        // Also delete child distributions
        ProductionDelivery::where('tenant_id', $tenantId)
            ->where('parent_delivery_id', $deliveryId)
            ->delete();

        $delivery->delete();

        return response()->json(['success' => true, 'message' => 'Entrega excluída.']);
    }

    public function issueDeliveryDeleteConfirmation(Request $request)
    {
        $tenantId = (int) session('tenant_id');
        abort_unless($tenantId > 0, 403);

        $delivery = ProductionDelivery::query()
            ->where('tenant_id', $tenantId)
            ->where('received_by', $request->user()->id)
            ->whereNull('parent_delivery_id')
            ->findOrFail((int) $request->route('delivery'));

        $challenge = app(DestructiveActionConfirmationService::class)
            ->issue($request, 'delete_delivery', (int) $delivery->id);

        return response()->json([
            'success' => true,
            'confirmation' => $challenge,
            'passkey_routes' => [
                'options' => route('security.reauth.passkey.options'),
                'submit' => route('security.reauth.passkey.store'),
            ],
        ])->header('Cache-Control', 'no-store, private');
    }

    /**
     * Get project demands (or all products for allow_any_product projects) via AJAX
     */
    public function getProjectDemands()
    {
        $projectId = (int) request()->route('project');
        $tenantId = session('tenant_id');
        if (! $tenantId) {
            return response()->json(['error' => 'Tenant não encontrado'], 403);
        }

        $project = SalesProject::where('tenant_id', $tenantId)->find($projectId);
        if (! $project) {
            return response()->json(['error' => 'Projeto não encontrado'], 404);
        }

        $associateId = request()->integer('associate_id');
        if ($associateId > 0) {
            $associate = Associate::query()
                ->where('tenant_id', $tenantId)
                ->findOrFail($associateId);

            try {
                return response()->json(
                    app(AssociateProjectLimitService::class)
                        ->eligibleProducts($project, $associate)
                        ->values()
                );
            } catch (HttpException $exception) {
                return response()->json([
                    'message' => $exception->getMessage() ?: 'Este associado nao esta autorizado neste projeto.',
                ], $exception->getStatusCode());
            }
        }

        // Projeto livre: retorna todos os produtos cadastrados
        if ($project->allow_any_product) {
            $pricedProductIds = app(ProjectDistributionCustomerService::class)->pricedProductIds($project);
            $products = Product::where('tenant_id', $tenantId)
                ->where('status', true)
                ->whereIn('id', $pricedProductIds)
                ->with('globalProduct')
                ->orderBy('name')
                ->get()
                ->map(function ($product) use ($tenantId, $projectId) {
                    $delivered = ProductionDelivery::where('tenant_id', $tenantId)
                        ->where('sales_project_id', $projectId)
                        ->where('product_id', $product->id)
                        ->whereNull('parent_delivery_id')   // apenas recepções, não distribuições
                        ->where('status', '!=', DeliveryStatus::CANCELLED->value)
                        ->sum('quantity');

                    return [
                        'id' => null,                         // sem demanda específica
                        'product_id' => $product->id,
                        'product_name' => $product->name,
                        'icon_url' => $product->icon_url,
                        'product_unit' => $product->unit ?? 'un',
                        'target_quantity' => null,            // sem meta, projeto livre
                        'delivered_quantity' => (float) $delivered,
                        'remaining_quantity' => null,         // ilimitado
                        // Preço depende do cliente; será resolvido por PricingService na distribuição
                        'unit_price' => 0.0,
                        'admin_fee_percentage' => (float) ($project->admin_fee_percentage ?? 10),
                        'is_free' => true,
                    ];
                });

            return response()->json($products);
        }

        // Projeto com demandas específicas
        $demands = ProjectDemand::where('tenant_id', $tenantId)
            ->where('sales_project_id', $projectId)
            ->whereIn('product_id', app(ProjectDistributionCustomerService::class)->pricedProductIds($project))
            ->with('product.globalProduct')
            ->get()
            ->map(function ($demand) {
                $distributed = (float) $demand->delivered_quantity;

                return [
                    'id' => $demand->id,
                    'product_id' => $demand->product_id,
                    'product_name' => $demand->product->name ?? '-',
                    'icon_url' => $demand->product?->icon_url,
                    'product_unit' => $demand->product->unit ?? 'un',
                    'target_quantity' => (float) $demand->target_quantity,
                    'delivered_quantity' => $distributed,
                    'remaining_quantity' => max(0, (float) $demand->target_quantity - $distributed),
                    'is_free' => false,
                ];
            });

        return response()->json($demands);
    }

    /**
     * Get all reception deliveries (parent_delivery_id IS NULL) for a project — used by
     * the register page to show full persistent history instead of localStorage-only.
     */
    public function getProjectDeliveries()
    {
        $projectId = (int) request()->route('project');
        $tenantId = session('tenant_id');
        if (! $tenantId) {
            return response()->json(['error' => 'Tenant não encontrado'], 403);
        }

        $project = SalesProject::where('tenant_id', $tenantId)->find($projectId);
        if (! $project) {
            return response()->json(['error' => 'Projeto não encontrado'], 404);
        }

        $projectCustomerIds = app(ProjectDistributionCustomerService::class)->ids($project)->all();

        $deliveryModels = ProductionDelivery::where('tenant_id', $tenantId)
            ->where('sales_project_id', $projectId)
            ->whereNull('parent_delivery_id')
            ->with(array_merge(
                ['associate.user', 'projectDemand.product.globalProduct', 'product.globalProduct', 'distributions.customer.organization', 'distributions.associateReceipt', 'distributions.billingReceipt.project'],
                $this->deliveryAdjustmentRelations(),
            ))
            ->orderBy('delivery_date', 'desc')
            ->orderBy('created_at', 'desc')
            ->get();
        $limitContext = $this->deliveryLimitContext($deliveryModels, $project);
        $defaultCustomerId = $project->customer_id ? (int) $project->customer_id : null;
        $deliveries = $deliveryModels
            ->map(function ($d) use ($projectCustomerIds, $limitContext, $defaultCustomerId) {
                $productName = $d->projectDemand?->product?->name ?? $d->product?->name ?? '-';
                $productUnit = $d->projectDemand?->product?->unit ?? $d->product?->unit ?? 'un';
                $associateName = $d->associate?->display_name ?? 'Associado nao identificado';
                $associateId = $d->associate_id;

                $distributions = $d->distributions->map(fn ($dist) => [
                    'id' => $dist->id,
                    'customer_id' => $dist->customer_id,
                    'customer' => optional($dist->customer)->trade_name ?? optional($dist->customer)->name ?? '?',
                    'organization' => optional($dist->customer?->organization)->short_name
                                        ?? optional($dist->customer?->organization)->name,
                    'qty' => (float) $dist->quantity,
                    'unit_price' => $this->effectiveDistributionUnitPrice($dist),
                    'price_inconsistent' => (float) ($dist->unit_price ?? 0) <= 0,
                    'net' => (float) $dist->net_value,
                    'price_source' => $dist->price_source,
                    'billed' => $dist->billing_status instanceof BillingStatus
                                         && $dist->billing_status !== BillingStatus::UNBILLED,
                    'paid' => (bool) $dist->paid || $dist->billing_status === BillingStatus::PAID,
                    'billing_status' => $dist->billing_status?->value,
                    'in_receipt' => $this->hasCurrentAssociateReceiptLink($dist),
                    'receipt_id' => $this->hasCurrentAssociateReceiptLink($dist) ? $dist->associate_receipt_id : null,
                    'receipt_number' => $this->hasCurrentAssociateReceiptLink($dist) ? $dist->associateReceipt?->formatted_number : null,
                    'billing_receipt_id' => $dist->billing_receipt_id,
                    'billing_receipt_number' => $dist->billingReceipt?->formatted_number,
                    'locked' => (bool) $dist->paid
                        || $dist->billing_status !== BillingStatus::UNBILLED
                        || (bool) $dist->billing_receipt_id
                        || ($this->hasCurrentAssociateReceiptLink($dist) && ($dist->associateReceipt?->isLocked() ?? false)),
                ]);

                $hasBilled = $distributions->contains('billed', true);
                $adjustments = ($d->relationLoaded('quantityAdjustments') ? $d->quantityAdjustments : collect())->map(fn ($adjustment) => [
                    'id' => (int) $adjustment->id,
                    'kind' => $adjustment->kind,
                    'quantity' => (float) $adjustment->quantity,
                    'reason' => $adjustment->reason,
                    'created_at' => $adjustment->created_at?->format('d/m/Y H:i'),
                    'created_by' => $adjustment->creator?->name,
                ])->values();
                $adjustedQty = (float) $adjustments->sum('quantity');
                $issueCount = 0;
                $issueSeverity = null;

                if ($d->status === DeliveryStatus::APPROVED) {
                    $exactDistributed = Decimal::sum($d->distributions->pluck('quantity'));
                    if ($exactDistributed->isZero() || $exactDistributed->isLessThan($d->quantity)) {
                        $issueCount++;
                        $issueSeverity = 'warning';
                    }

                    if ($exactDistributed->isGreaterThan($d->quantity)) {
                        $issueCount++;
                        $issueSeverity = 'critical';
                    }
                }

                foreach ($d->distributions as $dist) {
                    if (! $dist->customer_id || (float) ($dist->unit_price ?? 0) <= 0 || (float) ($dist->gross_value ?? 0) <= 0) {
                        $issueCount++;
                        $issueSeverity = 'critical';
                    }

                    if ($dist->associate_receipt_id && ! $dist->associateReceipt) {
                        $issueCount++;
                        $issueSeverity = 'critical';
                    }
                }

                return [
                    'id' => $d->id,
                    'projectId' => $d->sales_project_id,
                    'associateId' => $associateId,
                    'productName' => $productName,
                    'productUnit' => $productUnit,
                    'associateName' => $associateName,
                    'qty' => (float) $d->quantity,
                    'originalQty' => (float) ($d->original_quantity ?: ((float) $d->quantity + $adjustedQty)),
                    'adjustedQty' => $adjustedQty,
                    'returnableQty' => max(0, (float) $d->quantity - (float) $distributions->sum('qty')),
                    'quantityAdjustments' => $adjustments->all(),
                    'date' => $d->delivery_date?->format('Y-m-d') ?? '',
                    'quality' => $d->quality_grade ?? '',
                    'notes' => $d->notes ?? '',
                    'status' => $d->status?->value ?? 'pending',
                    'distributedQty' => (float) $distributions->sum('qty'),
                    'distributions' => $distributions->values()->all(),
                    'has_billed' => $hasBilled,
                    'issue_count' => $issueCount,
                    'issue_severity' => $issueSeverity,
                    'limit' => $limitContext[$d->id] ?? [],
                    'customerIds' => $projectCustomerIds,
                    'defaultCustomerId' => $defaultCustomerId,
                ];
            });

        return response()->json($deliveries)
            ->header('Cache-Control', 'no-store, no-cache, must-revalidate, private')
            ->header('Pragma', 'no-cache');
    }

    public function getProjectIntegrity()
    {
        $projectId = (int) request()->route('project');
        $tenantId = session('tenant_id');

        if (! $tenantId) {
            return response()->json(['success' => false, 'message' => 'Sessao expirada.'], 403);
        }

        $project = SalesProject::where('tenant_id', $tenantId)->findOrFail($projectId);

        return response()->json([
            'success' => true,
            'integrity' => app(\App\Services\Planning\PlanningIntegrityService::class)->append(
                $project, app(DeliveryProjectIntegrityService::class)->inspect((int) $tenantId, $project)
            ),
        ]);
    }

    public function deletedDistributions(Request $request)
    {
        $tenantId = (int) session('tenant_id');
        abort_unless($tenantId > 0, 403);
        $project = SalesProject::where('tenant_id', $tenantId)
            ->findOrFail((int) $request->route('project'));
        $service = app(DeletedDistributionService::class);

        $rows = ProductionDelivery::withoutGlobalScopes()->onlyTrashed()
            ->where('tenant_id', $tenantId)
            ->where('sales_project_id', $project->id)
            ->whereNotNull('parent_delivery_id')
            ->with([
                'product:id,name,unit',
                'customer:id,name,trade_name',
                'associate.user:id,name',
                'parentDelivery' => fn ($query) => $query->withTrashed()->select('id', 'quantity', 'deleted_at'),
            ])
            ->latest('deleted_at')
            ->limit(100)
            ->get()
            ->map(function (ProductionDelivery $distribution) use ($service): array {
                $status = $service->restorationStatus($distribution);

                return [
                    'id' => (int) $distribution->id,
                    'parent_delivery_id' => (int) $distribution->parent_delivery_id,
                    'product' => $distribution->product?->name ?? 'Produto',
                    'unit' => $distribution->product?->unit ?? 'un',
                    'associate' => $distribution->associate?->display_name ?? 'Membro',
                    'customer' => $distribution->customer?->trade_name ?: ($distribution->customer?->name ?? 'Destino não informado'),
                    'quantity' => (float) $distribution->quantity,
                    'deleted_at' => $distribution->deleted_at?->format('d/m/Y H:i'),
                    'can_restore' => $status['allowed'],
                    'restore_reason' => $status['reason'],
                ];
            });

        return response()->json(['success' => true, 'distributions' => $rows]);
    }

    public function restoreDeletedDistribution(Request $request)
    {
        $tenantId = (int) session('tenant_id');
        abort_unless($tenantId > 0, 403);
        $project = SalesProject::where('tenant_id', $tenantId)
            ->findOrFail((int) $request->route('project'));
        $distribution = ProductionDelivery::withoutGlobalScopes()->onlyTrashed()
            ->where('tenant_id', $tenantId)
            ->where('sales_project_id', $project->id)
            ->whereNotNull('parent_delivery_id')
            ->findOrFail((int) $request->route('distribution'));

        try {
            $restored = app(DeletedDistributionService::class)
                ->restore($distribution, $request->user());

            return response()->json([
                'success' => true,
                'message' => 'Distribuição restaurada após revalidar o saldo físico e os limites financeiros.',
                'parent_delivery_id' => (int) $restored->parent_delivery_id,
                'integrity' => app(DeliveryProjectIntegrityService::class)->inspect($tenantId, $project),
            ]);
        } catch (ValidationException $exception) {
            return response()->json([
                'success' => false,
                'message' => collect($exception->errors())->flatten()->first(),
                'errors' => $exception->errors(),
            ], 422);
        }
    }

    public function resolveIntegrityIssue(Request $request)
    {
        $projectId = (int) $request->route('project');
        $tenantId = session('tenant_id');

        if (! $tenantId) {
            return response()->json(['success' => false, 'message' => 'Sessao expirada.'], 403);
        }

        $validated = $request->validate([
            'action' => 'required|in:detach_missing_associate_receipt,delete_orphan_distribution,restore_parent_delivery',
            'distribution_id' => 'required|integer',
        ]);

        $distribution = ProductionDelivery::where('tenant_id', $tenantId)
            ->where('sales_project_id', $projectId)
            ->whereNotNull('parent_delivery_id')
            ->with('associateReceipt')
            ->findOrFail((int) $validated['distribution_id']);

        if ($validated['action'] === 'restore_parent_delivery') {
            app(DeliveryParentRecoveryService::class)
                ->restoreForDistribution($distribution, Auth::user());

            $project = SalesProject::where('tenant_id', $tenantId)->findOrFail($projectId);

            return response()->json([
                'success' => true,
                'message' => 'Entrega-pai restaurada. O historico e os comprovantes voltaram a ficar consistentes.',
                'integrity' => app(DeliveryProjectIntegrityService::class)->inspect((int) $tenantId, $project),
            ]);
        }

        if ($distribution->paid || $distribution->billing_status !== BillingStatus::UNBILLED || $distribution->billing_receipt_id) {
            return response()->json([
                'success' => false,
                'message' => 'Esta distribuicao esta faturada ou paga e precisa seguir a rotina formal de cancelamento/estorno.',
            ], 422);
        }

        if ($validated['action'] === 'detach_missing_associate_receipt') {
            if (! $distribution->associate_receipt_id || $this->hasCurrentAssociateReceiptLink($distribution)) {
                return response()->json([
                    'success' => false,
                    'message' => 'O vínculo com o comprovante não está mais inconsistente. Atualize a lista de pendências.',
                ], 422);
            }

            $oldReceiptId = $distribution->associate_receipt_id;
            $distribution->update(['associate_receipt_id' => null]);

            activity('delivery_integrity')
                ->performedOn($distribution)
                ->causedBy(Auth::user())
                ->withProperties(['action' => 'detach_missing_associate_receipt', 'old_receipt_id' => $oldReceiptId])
                ->log('Vinculo com comprovante inexistente removido');

            $message = 'Vinculo com o comprovante inexistente removido. A distribuicao voltou a ficar disponivel.';
        } else {
            $parentExists = ProductionDelivery::where('tenant_id', $tenantId)
                ->where('id', $distribution->parent_delivery_id)
                ->exists();

            if ($parentExists || $distribution->associate_receipt_id) {
                return response()->json([
                    'success' => false,
                    'message' => 'Esta distribuicao nao pode ser removida por esta rotina de correcao.',
                ], 422);
            }

            if (! app(DestructiveActionConfirmationService::class)->verifyAndConsume(
                $request,
                'delete_distribution',
                (int) $distribution->id,
                $request->string('confirmation_id')->toString() ?: null,
                $request->string('confirmation_code')->toString() ?: null,
            )) {
                return response()->json([
                    'success' => false,
                    'requires_strong_confirmation' => true,
                    'message' => 'Confirme sua identidade para remover definitivamente esta distribuição órfã.',
                    'confirmation_url' => route('delivery.distributions.confirmation', [
                        'tenant' => $this->currentTenant()?->slug,
                        'distribution' => $distribution->id,
                    ]),
                ], 409);
            }

            $distribution->delete();

            activity('delivery_integrity')
                ->performedOn($distribution)
                ->causedBy(Auth::user())
                ->withProperties(['action' => 'delete_orphan_distribution'])
                ->log('Distribuicao orfa removida pela central de pendencias');

            $message = 'Distribuicao orfa removida.';
        }

        $project = SalesProject::where('tenant_id', $tenantId)->findOrFail($projectId);

        return response()->json([
            'success' => true,
            'message' => $message,
            'integrity' => app(DeliveryProjectIntegrityService::class)->inspect((int) $tenantId, $project),
        ]);
    }

    private function hasCurrentAssociateReceiptLink(ProductionDelivery $distribution): bool
    {
        $receipt = $distribution->associateReceipt;
        if (! $receipt || ! $distribution->associate_receipt_id) {
            return false;
        }

        return in_array(
            (int) $distribution->id,
            array_map('intval', (array) ($receipt->delivery_ids ?? [])),
            true,
        );
    }

    /**
     * Get associate deliveries for a project
     */
    public function getAssociateDeliveries()
    {
        $projectId = (int) request()->route('project');
        $associateId = (int) request()->route('associate');
        $tenantId = session('tenant_id');
        if (! $tenantId) {
            return response()->json(['error' => 'Tenant não encontrado'], 403);
        }

        $fromDate = request()->query('from_date');
        $toDate = request()->query('to_date');
        $approvedOnly = (bool) request()->query('approved_only', false);
        $receiptId = (int) request()->query('receipt_id', 0);
        $inspect = request()->boolean('inspect');

        $projectExists = SalesProject::query()
            ->where('tenant_id', $tenantId)
            ->whereKey($projectId)
            ->exists();
        $associateExists = Associate::query()
            ->where('tenant_id', $tenantId)
            ->whereKey($associateId)
            ->exists();

        if (! $projectExists || ! $associateExists) {
            return response()->json(['message' => $this->memberTerm().' ou projeto não encontrado.'], 404);
        }

        if (! $inspect) {
            app(AssociateReceiptService::class)->releaseCancelledDistributionLinks(
                (int) $tenantId,
                $projectId,
                $associateId,
            );
        }

        if ($receiptId > 0 && ! AssociateReceipt::query()
            ->where('tenant_id', $tenantId)
            ->where('sales_project_id', $projectId)
            ->where('associate_id', $associateId)
            ->whereKey($receiptId)
            ->exists()) {
            return response()->json(['message' => 'Comprovante nao encontrado neste projeto.'], 404);
        }

        // SOMENTE distribuições (parent_delivery_id NOT NULL) — verdade financeira
        $query = ProductionDelivery::where('tenant_id', $tenantId)
            ->where('sales_project_id', $projectId)
            ->where('associate_id', $associateId)
            ->whereNotNull('parent_delivery_id')
            ->with(['product', 'customer', 'parentDelivery.projectDemand.product', 'billingReceipt.project', 'associateReceipt.project'])
            ->orderBy('delivery_date', 'asc');

        if ($inspect) {
            $query->withTrashed();
            if ($receiptId > 0) {
                $inspectedReceipt = AssociateReceipt::where('tenant_id', $tenantId)
                    ->where('sales_project_id', $projectId)->where('associate_id', $associateId)->findOrFail($receiptId);
                if ($inspectedReceipt->status === ReceiptStatus::CANCELLED) {
                    $query->whereIn('id', $inspectedReceipt->delivery_ids ?? []);
                } else {
                    $query->where('associate_receipt_id', $receiptId);
                }
            }
        } elseif ($approvedOnly) {
            $query->where('status', DeliveryStatus::APPROVED);

            // O recebimento do cliente não liquida o membro. Distribuições já
            // faturadas continuam disponíveis para criar o comprovante dele.
            $query->where('paid', false)
                ->where(function ($query) use ($receiptId) {
                    $query->whereNull('associate_receipt_id');

                    if ($receiptId > 0) {
                        $query->orWhere('associate_receipt_id', $receiptId);
                    }
                });
        }
        if ($fromDate) {
            $query->whereDate('delivery_date', '>=', $fromDate);
        }
        if ($toDate) {
            $query->whereDate('delivery_date', '<=', $toDate);
        }

        $deliveryRows = $query->get();
        $billingReferences = app(\App\Services\DistributionBillingReferenceService::class)
            ->forDistributions((int) $tenantId, $deliveryRows);
        $deliveries = $deliveryRows->map(function ($delivery) use ($receiptId, $billingReferences) {
            // Nome do produto: via demanda da recepção pai, ou diretamente
            $productName = $delivery->parentDelivery?->projectDemand?->product?->name
                ?? $delivery->product?->name
                ?? '-';
            $unit = $delivery->parentDelivery?->projectDemand?->product?->unit
                ?? $delivery->product?->unit
                ?? 'un';
            $customerName = optional($delivery->customer)->trade_name
                ?? optional($delivery->customer)->name
                ?? '—';

            return [
                'id' => $delivery->id,
                'product_name' => $productName,
                'customer_name' => $customerName,
                'delivery_date' => $delivery->delivery_date?->format('d/m/Y') ?? '-',
                'delivery_date_raw' => $delivery->delivery_date?->format('Y-m-d') ?? '',
                'quantity' => (float) $delivery->quantity,
                'unit' => $unit,
                'gross_value' => (float) $delivery->gross_value,
                'net_value' => (float) $delivery->net_value,
                'unit_price' => (float) $delivery->unit_price,
                'billing_receipt_id' => $delivery->billing_receipt_id,
                'billing_receipt_number' => $delivery->billingReceipt?->formatted_number,
                'billing_receipt_status' => $delivery->billingReceipt?->status?->getLabel(),
                'billing_references' => $billingReferences[(int) $delivery->id] ?? [],
                'associate_receipt_id' => $delivery->associate_receipt_id,
                'associate_receipt_number' => $delivery->associateReceipt?->formatted_number,
                'associate_receipt_status' => $delivery->associateReceipt?->status?->getLabel(),
                'paid' => (bool) $delivery->paid,
                'removed' => $delivery->trashed(),
                'available_for_receipt' => ! $delivery->trashed() && ! $delivery->paid
                    && ! $delivery->associate_receipt_id && ! $delivery->distribution_billing_id && ! $delivery->project_payment_id
                    && $delivery->status === DeliveryStatus::APPROVED && (bool) $delivery->customer_id
                    && (float) $delivery->quantity > 0 && (float) $delivery->unit_price > 0,
                'parent_delivery_id' => (int) $delivery->parent_delivery_id,
                'notes' => $delivery->parentDelivery?->notes ?? '',
                'status' => $delivery->status->getLabel(),
                'status_value' => $delivery->status->value,
                'selectable' => (bool) $delivery->customer_id
                    && (float) $delivery->quantity > 0
                    && (float) $delivery->unit_price > 0
                    && ($receiptId === 0 || (! $delivery->billing_receipt_id && $delivery->billing_status === BillingStatus::UNBILLED)),
                'in_current_receipt' => $receiptId > 0
                    && (int) $delivery->associate_receipt_id === $receiptId,
            ];
        });

        return response()->json($deliveries, 200, ['Cache-Control' => 'no-store, private']);
    }

    /**
     * Editar entrega aprovada que ainda não foi entregue ao cliente final.
     */
    public function updateDelivery(Request $request)
    {
        $deliveryId = (int) $request->route('delivery');
        $tenantId = session('tenant_id');

        if (! $tenantId) {
            return response()->json(['success' => false, 'message' => 'Sessão expirada.'], 403);
        }

        $validated = $request->validate([
            'delivery_date' => 'required|date',
            'quantity' => 'required|numeric|min:0.001|decimal:0,4',
            'quality_grade' => 'nullable|string|max:50',
            'notes' => 'nullable|string|max:1000',
        ]);

        return DB::transaction(function () use ($deliveryId, $tenantId, $validated) {
            $delivery = ProductionDelivery::where('tenant_id', $tenantId)
                ->whereNull('parent_delivery_id')
                ->with('salesProject')
                ->lockForUpdate()
                ->findOrFail($deliveryId);

            if (! in_array($delivery->status, [DeliveryStatus::PENDING, DeliveryStatus::APPROVED], true)) {
                return response()->json(['success' => false, 'message' => 'Apenas entregas pendentes ou aprovadas podem ser editadas.'], 400);
            }

            if ($delivery->salesProject && ! $delivery->salesProject->status?->allowsFinancial()) {
                return response()->json(['success' => false, 'message' => 'Não é possível editar entregas de um projeto que não está em fase financeira ativa.'], 400);
            }

            if (Schema::hasTable('production_delivery_quantity_adjustments')
                && $delivery->quantityAdjustments()->exists()
                && bccomp((string) $validated['quantity'], (string) $delivery->quantity, 4) !== 0) {
                return response()->json([
                    'success' => false,
                    'message' => 'A quantidade desta entrega possui histórico de rejeição ou devolução. Use a ação de devolução para preservar a auditoria.',
                ], 422);
            }

            $distributedQuantity = $this->lockedDistributionQuantity((int) $tenantId, $delivery->id);

            if (bccomp((string) $validated['quantity'], $distributedQuantity, 4) < 0) {
                return response()->json([
                    'success' => false,
                    'message' => sprintf(
                        'Nao e possivel reduzir esta entrega para %.4f, pois ja existem %.4f distribuidos. Ajuste as distribuicoes antes de alterar a entrega.',
                        (float) $validated['quantity'],
                        $distributedQuantity
                    ),
                ], 422);
            }
            $delivery->update([
                'delivery_date' => $validated['delivery_date'],
                'quantity' => $validated['quantity'],
                'quality_grade' => $validated['quality_grade'] ?? null,
                'notes' => array_key_exists('notes', $validated)
                    ? $validated['notes']
                    : $delivery->notes,
            ]);
            return response()->json([
                'success' => true,
                'message' => 'Entrega atualizada com sucesso.',
                'delivery' => [
                    'id' => $delivery->id,
                    'delivery_date' => $delivery->delivery_date->format('d/m/Y'),
                    'quantity' => (float) $delivery->quantity,
                    'net_value' => (float) $delivery->net_value,
                    'quality_grade' => $delivery->quality_grade,
                ],
            ]);
        });
    }

    private function lockedDistributionQuantity(int $tenantId, int $receptionId, ?int $exceptId = null): string
    {
        // Use a current read even if a reconciliation already opened a read snapshot.
        return ProductionDelivery::where('tenant_id', $tenantId)
            ->where('parent_delivery_id', $receptionId)
            ->when($exceptId, fn (Builder $query) => $query->whereKeyNot($exceptId))
            ->whereNotIn('status', [DeliveryStatus::REJECTED->value, DeliveryStatus::CANCELLED->value])
            ->orderBy('id')
            ->lockForUpdate()
            ->pluck('quantity')
            ->reduce(fn (string $total, mixed $quantity) => bcadd($total, (string) $quantity, 4), '0');
    }

    /**
     * Store new delivery
     */
    public function store(Request $request)
    {
        $tenantId = session('tenant_id');
        if (! $tenantId) {
            return response()->json(['success' => false, 'message' => 'Selecione uma organização primeiro.'], 403);
        }

        $validated = $request->validate([
            'sales_project_id' => 'nullable|integer',
            'project_demand_id' => 'nullable|exists:project_demands,id',
            'product_id' => 'nullable|exists:products,id',
            'associate_id' => 'required|exists:associates,id',
            'delivery_date' => 'required|date',
            'quantity' => 'required|numeric|min:0.001',
            'quality_grade' => 'nullable|string|max:50',
            'quality_notes' => 'nullable|string|max:500',
            'notes' => 'nullable|string|max:1000',
        ]);

        $projectId = (int) $request->route('project');
        $project = SalesProject::where('tenant_id', $tenantId)->find($projectId);

        if (! $project) {
            return response()->json(['success' => false, 'message' => 'Projeto não encontrado.'], 404);
        }

        if (isset($validated['sales_project_id']) && (int) $validated['sales_project_id'] !== $projectId) {
            return response()->json(['success' => false, 'message' => 'O projeto informado não corresponde à rota acessada.'], 422);
        }

        if ($project->status !== ProjectStatus::ACTIVE) {
            return response()->json([
                'success' => false,
                'message' => 'Não é possível registrar entregas para este projeto. Status atual: '.$project->status->getLabel().'. O projeto precisa estar "Em Execução".',
            ], 422);
        }

        if (empty($validated['project_demand_id']) && empty($validated['product_id'])) {
            return response()->json(['success' => false, 'message' => 'Selecione o produto a ser entregue.'], 422);
        }

        $associate = Associate::query()
            ->where('tenant_id', $tenantId)
            ->findOrFail($validated['associate_id']);
        if (! $project->isAssociateAllowed($associate->id)) {
            return response()->json([
                'success' => false,
                'message' => 'Este associado nao esta na lista de participantes ativos deste projeto.',
            ], 422);
        }

        try {
            DB::beginTransaction();

            $quantity = (float) $validated['quantity'];
            $unitPrice = 0;
            $productId = null;
            $demandId = null;

            if (! empty($validated['project_demand_id'])) {
                $demand = ProjectDemand::where('tenant_id', $tenantId)
                    ->where('sales_project_id', $project->id)
                    ->findOrFail($validated['project_demand_id']);
                $unitPrice = 0.0;
                $productId = $demand->product_id;
                $demandId = $demand->id;

                // Prevenir duplicatas
                $duplicate = ProductionDelivery::where('tenant_id', $tenantId)
                    ->where('sales_project_id', $projectId)
                    ->where('project_demand_id', $demandId)
                    ->where('associate_id', $validated['associate_id'])
                    ->where('delivery_date', $validated['delivery_date'])
                    ->where('created_at', '>=', now()->subSeconds(30))
                    ->first();
            } else {
                $product = Product::where('tenant_id', $tenantId)
                    ->where('status', true)
                    ->findOrFail($validated['product_id']);
                $unitPrice = 0.0;
                $productId = $product->id;
                $demandId = null;

                $duplicate = ProductionDelivery::where('tenant_id', $tenantId)
                    ->where('sales_project_id', $projectId)
                    ->where('product_id', $productId)
                    ->where('associate_id', $validated['associate_id'])
                    ->where('delivery_date', $validated['delivery_date'])
                    ->where('created_at', '>=', now()->subSeconds(30))
                    ->first();
            }

            if (isset($duplicate) && $duplicate) {
                DB::rollBack();

                return response()->json([
                    'success' => false,
                    'message' => 'Entrega já registrada recentemente para este produto/associado/data.',
                    'existing' => ['id' => $duplicate->id],
                ], 409);
            }

            // Validação: limite de quantidade por produto/associado no projeto
            if ($productId) {
                $limitService = app(AssociateProjectLimitService::class);
                $limitService->assertContext($project, $associate);
                $limitService->validateDelivery($project, $associate, $productId, $quantity);

            }

            $grossValue = bcmul((string) $quantity, (string) $unitPrice, 8);

            $calculator = app(ProjectFinancialCalculator::class);
            $financial = $calculator->calculate($project, $grossValue);
            $adminFeeAmount = $financial['total_fee'];
            $netValue = $financial['net'];

            $delivery = ProductionDelivery::create([
                'tenant_id' => $tenantId,
                'sales_project_id' => $projectId,
                'project_demand_id' => $demandId,
                'associate_id' => $validated['associate_id'],
                'product_id' => $productId,
                'delivery_date' => $validated['delivery_date'],
                'quantity' => $quantity,
                'unit_price' => $unitPrice,
                'admin_fee_amount' => $adminFeeAmount,
                'net_value' => $netValue,
                'status' => DeliveryStatus::PENDING,
                'quality_grade' => $validated['quality_grade'] ?? null,
                'quality_notes' => $validated['quality_notes'] ?? null,
                'notes' => $validated['notes'] ?? null,
                'received_by' => Auth::id(),
                'paid' => false,
            ]);

            DB::commit();

            return response()->json([
                'success' => true,
                'message' => 'Entrega registrada com sucesso!',
                'delivery' => [
                    'id' => $delivery->id,
                    'quantity' => (float) $delivery->quantity,
                    'net_value' => (float) $delivery->net_value,
                    'status' => $delivery->status->getLabel(),
                ],
            ]);
        } catch (ValidationException $e) {
            DB::rollBack();

            return response()->json(['success' => false, 'message' => collect($e->errors())->flatten()->first(), 'errors' => $e->errors()], 422);
        } catch (\Exception $e) {
            DB::rollBack();

            $correlationId = (string) Str::uuid();
            Log::error('Falha ao registrar entrega.', [
                'correlation_id' => $correlationId,
                'tenant_id' => $tenantId,
                'sales_project_id' => $projectId,
                'associate_id' => $validated['associate_id'] ?? null,
                'exception' => $e,
            ]);

            return response()->json([
                'success' => false,
                'message' => 'Nao foi possivel registrar a entrega. Tente novamente.',
                'correlation_id' => $correlationId,
            ], 500);
        }
    }

    /**
     * Iniciar projeto (DRAFT → ACTIVE) via painel público
     */
    public function startProject()
    {
        $projectId = (int) request()->route('project');
        $tenantId = session('tenant_id');
        if (! $tenantId) {
            return response()->json(['success' => false, 'message' => 'Tenant não encontrado'], 403);
        }

        $project = SalesProject::where('tenant_id', $tenantId)->find($projectId);
        if (! $project) {
            return response()->json(['success' => false, 'message' => 'Projeto não encontrado.'], 404);
        }

        if ($project->status !== ProjectStatus::DRAFT) {
            return response()->json([
                'success' => false,
                'message' => 'Apenas projetos em rascunho podem ser iniciados. Status atual: '.$project->status->getLabel(),
            ], 400);
        }

        $project->update(['status' => ProjectStatus::ACTIVE]);

        return response()->json([
            'success' => true,
            'message' => 'Projeto iniciado com sucesso! Agora é possível registrar entregas.',
        ]);
    }

    /**
     * Get project deliveries history
     */
    public function projectDeliveries()
    {
        $projectId = (int) request()->route('project');
        $tenantId = session('tenant_id');
        if (! $tenantId) {
            return redirect()->route('home')->with('error', 'Selecione uma organização primeiro.');
        }

        $project = SalesProject::where('tenant_id', $tenantId)
            ->with('customer')
            ->findOrFail($projectId);

        $customers = app(ProjectDistributionCustomerService::class)->customers($project);
        $currentTenant = $this->currentTenant();

        return view('delivery.project-deliveries', compact('project', 'currentTenant', 'customers'));
    }

    public function projectDeliveriesData(Request $request)
    {
        $tenantId = (int) session('tenant_id');
        $projectId = (int) $request->route('project');
        abort_unless($tenantId > 0, 403);

        $project = SalesProject::where('tenant_id', $tenantId)->findOrFail($projectId);
        $validated = $request->validate([
            'page' => 'nullable|integer|min:1',
            'per_page' => 'nullable|integer|in:12,24,48',
            'search' => 'nullable|string|max:80',
            'status' => 'nullable|in:pending,approved,rejected,cancelled',
            'associate_id' => 'nullable|integer|min:1',
            'product_id' => 'nullable|integer|min:1',
            'delivery_id' => 'nullable|integer|min:1',
            'include_filters' => 'nullable|boolean',
            'date_from' => 'nullable|date_format:Y-m-d',
            'date_to' => 'nullable|date_format:Y-m-d|after_or_equal:date_from',
        ]);

        $base = ProductionDelivery::query()
            ->where('tenant_id', $tenantId)
            ->where('sales_project_id', $projectId)
            ->whereNull('parent_delivery_id');
        $query = clone $base;
        $search = trim((string) ($validated['search'] ?? ''));
        if ($search !== '') {
            $likeSearch = addcslashes($search, '\\%_');
            $associateIds = DB::table('associates')
                ->join('tenant_user', function ($join) use ($tenantId): void {
                    $join->on('tenant_user.user_id', '=', 'associates.user_id')
                        ->where('tenant_user.tenant_id', '=', $tenantId);
                })
                ->where('associates.tenant_id', $tenantId)
                ->where(function ($nested) use ($likeSearch): void {
                    $nested->where('tenant_user.tenant_name', 'like', "%{$likeSearch}%")
                        ->orWhere('associates.nickname', 'like', "%{$likeSearch}%")
                        ->orWhere('associates.registration_number', 'like', "%{$likeSearch}%");
                })->pluck('associates.id');
            $query->where(function (Builder $nested) use ($likeSearch, $associateIds): void {
                $nested->whereIn('associate_id', $associateIds)
                    ->orWhereHas('product', fn (Builder $product) => $product->where('name', 'like', "%{$likeSearch}%"))
                    ->orWhereHas('projectDemand.product', fn (Builder $product) => $product->where('name', 'like', "%{$likeSearch}%"));
            });
        }
        $query
            ->when($validated['delivery_id'] ?? null, fn (Builder $q, int $id) => $q->whereKey($id))
            ->when($validated['status'] ?? null, fn (Builder $q, string $status) => $q->where('status', $status))
            ->when($validated['associate_id'] ?? null, fn (Builder $q, int $id) => $q->where('associate_id', $id))
            ->when($validated['product_id'] ?? null, fn (Builder $q, int $id) => $q->where(function (Builder $productQuery) use ($id): void {
                $productQuery->where('product_id', $id)
                    ->orWhereHas('projectDemand', fn (Builder $demand) => $demand->where('product_id', $id));
            }))
            ->when($validated['date_from'] ?? null, fn (Builder $q, string $date) => $q->whereDate('delivery_date', '>=', $date))
            ->when($validated['date_to'] ?? null, fn (Builder $q, string $date) => $q->whereDate('delivery_date', '<=', $date));

        $paginator = $query
            ->with(array_merge(
                ['associate.user', 'projectDemand.product.globalProduct', 'product.globalProduct', 'distributions.customer', 'distributions.associateReceipt', 'distributions.billingReceipt.project'],
                $this->deliveryAdjustmentRelations(),
            ))
            ->orderByDesc('delivery_date')->orderByDesc('id')
            ->paginate((int) ($validated['per_page'] ?? 24));
        $models = collect($paginator->items());
        $limits = $this->deliveryLimitContext($models, $project);
        $defaultCustomerId = $project->customer_id ? (int) $project->customer_id : null;
        $items = $models->map(fn (ProductionDelivery $delivery) => $this->deliveryViewData(
            $delivery,
            $limits[$delivery->id] ?? [],
            $defaultCustomerId,
        ));

        $counts = (clone $base)->selectRaw('status, COUNT(*) as total')->groupBy('status')->pluck('total', 'status');
        $filters = null;
        if ($request->boolean('include_filters')) {
            $associateIds = (clone $base)->distinct()->pluck('associate_id')->filter();
            $productIds = (clone $base)->distinct()->pluck('product_id')->filter()
                ->merge(ProjectDemand::where('tenant_id', $tenantId)->where('sales_project_id', $projectId)
                    ->whereIn('id', (clone $base)->whereNotNull('project_demand_id')->distinct()->pluck('project_demand_id'))
                    ->pluck('product_id'))
                ->unique();
            $associates = Associate::where('tenant_id', $tenantId)->whereIn('id', $associateIds)
                ->with('user')->get()->map(fn (Associate $associate) => [
                    'id' => (int) $associate->id,
                    'name' => $associate->display_name,
                ])->sortBy('name')->values();
            $products = Product::where('tenant_id', $tenantId)->whereIn('id', $productIds)
                ->orderBy('name')->get(['id', 'name'])->map(fn (Product $product) => [
                    'id' => (int) $product->id,
                    'name' => $product->name,
                ]);
            $filters = ['associates' => $associates, 'products' => $products];
        }
        $totalNet = ProductionDelivery::query()->where('tenant_id', $tenantId)
            ->where('sales_project_id', $projectId)->whereNotNull('parent_delivery_id')
            ->where('status', DeliveryStatus::APPROVED)->sum('net_value');

        return response()->json([
            'success' => true,
            'data' => $items,
            'meta' => [
                'current_page' => $paginator->currentPage(),
                'last_page' => $paginator->lastPage(),
                'per_page' => $paginator->perPage(),
                'total' => $paginator->total(),
                'from' => $paginator->firstItem(),
                'to' => $paginator->lastItem(),
            ],
            'summary' => [
                'all' => (int) $counts->sum(),
                'pending' => (int) ($counts[DeliveryStatus::PENDING->value] ?? 0),
                'approved' => (int) ($counts[DeliveryStatus::APPROVED->value] ?? 0),
                'rejected' => (int) ($counts[DeliveryStatus::REJECTED->value] ?? 0),
                'cancelled' => (int) ($counts[DeliveryStatus::CANCELLED->value] ?? 0),
                'net' => (float) $totalNet,
            ],
            'filters' => $filters,
        ])->header('Cache-Control', 'no-store, private');
    }

    /**
     * Approve delivery
     */
    public function approveDelivery()
    {
        $deliveryId = (int) request()->route('delivery');
        $tenantId = session('tenant_id');
        if (! $tenantId) {
            return response()->json(['success' => false, 'message' => 'Tenant não encontrado'], 403);
        }

        try {
            $delivery = ProductionDelivery::where('tenant_id', $tenantId)->findOrFail($deliveryId);

            if ($delivery->status !== DeliveryStatus::PENDING) {
                return response()->json(['success' => false, 'message' => 'Esta entrega já foi processada.'], 400);
            }

            $delivery->update([
                'status' => DeliveryStatus::APPROVED,
                'approved_by' => Auth::id(),
                'approved_at' => now(),
            ]);

            return response()->json(['success' => true, 'message' => 'Entrega aprovada com sucesso!']);
        } catch (\Exception $e) {
            return response()->json(['success' => false, 'message' => 'Erro ao aprovar: '.$e->getMessage()], 500);
        }
    }

    /**
     * Reject delivery
     */
    public function rejectDelivery(Request $request)
    {
        $deliveryId = (int) request()->route('delivery');
        $tenantId = session('tenant_id');
        if (! $tenantId) {
            return response()->json(['success' => false, 'message' => 'Tenant não encontrado'], 403);
        }

        return $this->adjustDeliveryQuantity($request, $deliveryId, $tenantId, 'rejeitada');
    }

    public function returnDelivery(Request $request)
    {
        $deliveryId = (int) $request->route('delivery');
        $tenantId = (int) session('tenant_id');
        if ($tenantId <= 0) {
            return response()->json(['success' => false, 'message' => 'Tenant não encontrado'], 403);
        }

        return $this->adjustDeliveryQuantity($request, $deliveryId, $tenantId, 'devolvida');
    }

    private function adjustDeliveryQuantity(Request $request, int $deliveryId, int $tenantId, string $actionLabel)
    {
        $delivery = ProductionDelivery::query()
            ->where('tenant_id', $tenantId)
            ->whereNull('parent_delivery_id')
            ->findOrFail($deliveryId);
        $validated = $request->validate([
            'quantity' => 'nullable|numeric|min:0.0001|decimal:0,4',
            'reason' => 'nullable|string|max:1000',
        ]);
        $adjustment = app(DeliveryQuantityAdjustmentService::class)->adjust(
            $delivery,
            $validated['quantity'] ?? null,
            $validated['reason'] ?? null,
            $request->user(),
        );
        $delivery->refresh();

        return response()->json([
            'success' => true,
            'message' => 'Quantidade '.$actionLabel.' com sucesso.',
            'delivery_id' => $delivery->id,
            'status' => $delivery->status->value,
            'quantity' => (float) $delivery->quantity,
            'adjustment' => [
                'id' => $adjustment->id,
                'kind' => $adjustment->kind,
                'quantity' => (float) $adjustment->quantity,
                'reason' => $adjustment->reason,
            ],
        ]);
    }

    public function finalizeProject()
    {
        $projectId = (int) request()->route('project');
        $tenantId = session('tenant_id');
        if (! $tenantId) {
            return response()->json(['success' => false, 'message' => 'Tenant não encontrado'], 403);
        }

        $project = SalesProject::where('tenant_id', $tenantId)->find($projectId);
        if (! $project) {
            return response()->json(['success' => false, 'message' => 'Projeto não encontrado.'], 404);
        }

        if ($project->status !== ProjectStatus::ACTIVE) {
            return response()->json([
                'success' => false,
                'message' => 'Apenas projetos ativos podem ter suas entregas finalizadas. Status atual: '.$project->status->getLabel(),
            ], 400);
        }

        $pendingCount = $project->deliveries()->where('status', DeliveryStatus::PENDING)->count();
        if ($pendingCount > 0) {
            return response()->json([
                'success' => false,
                'message' => "Existem {$pendingCount} entrega(s) ainda pendentes de aprovação. Aprove ou rejeite-as antes de finalizar.",
            ], 400);
        }

        $project->update(['status' => ProjectStatus::DELIVERIES_CLOSED]);

        return response()->json([
            'success' => true,
            'message' => 'Entregas encerradas! O projeto não aceita mais novas recepções de associados.',
        ]);
    }

    public function deliverToClient(Request $request)
    {
        $projectId = (int) request()->route('project');
        $tenantId = session('tenant_id');
        if (! $tenantId) {
            return response()->json(['success' => false, 'message' => 'Tenant não encontrado'], 403);
        }

        $project = SalesProject::where('tenant_id', $tenantId)->find($projectId);
        if (! $project) {
            return response()->json(['success' => false, 'message' => 'Projeto não encontrado.'], 404);
        }

        // deliverToClient foi removido do fluxo operacional.
        // Saídas de estoque devem ser registradas diretamente pelo módulo de estoque.
        return response()->json([
            'success' => false,
            'message' => 'Esta ação foi desativada. Utilize o módulo de Comprovantes de Clientes para faturar distribuições.',
        ], 410);
    }

    /**
     * Retorna o resumo de estoque disponível por produto para um projeto (aprovado)
     */
    public function getProjectStockSummary()
    {
        $projectId = (int) request()->route('project');
        $tenantId = session('tenant_id');
        if (! $tenantId) {
            return response()->json(['error' => 'Tenant não encontrado'], 403);
        }

        $project = SalesProject::where('tenant_id', $tenantId)->find($projectId);
        if (! $project) {
            return response()->json(['error' => 'Projeto não encontrado'], 404);
        }

        // Agrupa apenas RECEPÇÕES aprovadas por produto (parent_delivery_id IS NULL)
        // para evitar duplicidade com as distribuições que derivam das mesmas recepções
        $approvedByProduct = ProductionDelivery::where('tenant_id', $tenantId)
            ->where('sales_project_id', $projectId)
            ->where('status', DeliveryStatus::APPROVED)
            ->whereNull('parent_delivery_id')
            ->with('product')
            ->selectRaw('product_id, SUM(quantity) as total_qty')
            ->groupBy('product_id')
            ->get();

        $result = $approvedByProduct->map(function ($item) {
            $product = $item->product;

            return [
                'product_id' => $item->product_id,
                'product_name' => $product?->name ?? 'Produto #'.$item->product_id,
                'product_unit' => $product?->unit ?? 'un',
                'approved_qty' => (float) $item->total_qty,
                'current_stock' => (float) ($product?->current_stock ?? 0),
                'max_deliverable' => min((float) $item->total_qty, (float) ($product?->current_stock ?? 0)),
            ];
        })->values();

        return response()->json($result);
    }

    /**
     * Lista todos os projetos do tenant (qualquer status), incluindo finalizados.
     * Apenas visualização — não permite editar projetos finalizados.
     */
    public function projectsList()
    {
        $tenantId = session('tenant_id');
        if (! $tenantId) {
            return redirect()->route('home')->with('error', 'Selecione uma organização primeiro.');
        }

        $tenant = $this->currentTenant();

        $query = SalesProject::where('tenant_id', $tenantId)
            ->with('customer')
            ->withCount('approvedDistributions as deliveries_approved_count')
            ->withSum('approvedDistributions as net_total', 'net_value')
            ->withSum('approvedDistributions as project_distributed_quantity', 'quantity')
            ->withSum('demands as project_target_quantity', 'target_quantity')
            ->orderByDesc('created_at');

        if ($statusFilter = request('status')) {
            $query->where('status', $statusFilter);
        }

        if ($search = request('search')) {
            $query->where(function ($q) use ($search) {
                $q->where('title', 'like', "%{$search}%")
                    ->orWhere('contract_number', 'like', "%{$search}%")
                    ->orWhereHas('customer', fn ($cq) => $cq->where('name', 'like', "%{$search}%"));
            });
        }

        $projects = $query->paginate(20)->appends(request()->query());

        return view('delivery.projects-list', compact('projects', 'tenant'));
    }

    public function allDeliveries()
    {
        $tenantId = session('tenant_id');
        if (! $tenantId) {
            return redirect()->route('home')->with('error', 'Selecione uma organização primeiro.');
        }

        $currentTenant = $this->currentTenant();

        $query = ProductionDelivery::where('tenant_id', $tenantId)
            ->whereNull('parent_delivery_id')  // exclude distribution children
            ->with(['salesProject', 'associate.user', 'product', 'receiver', 'approver', 'distributions.customer']);

        // Permanecer com filtros via query string
        $statusFilter = request('status');
        $projectFilter = request('project_id');
        $dateFrom = request('date_from');
        $dateTo = request('date_to');
        $search = request('search');

        if ($statusFilter) {
            $query->where('status', $statusFilter);
        }
        if ($projectFilter) {
            $query->where('sales_project_id', $projectFilter);
        }
        if ($dateFrom) {
            $query->whereDate('delivery_date', '>=', $dateFrom);
        }
        if ($dateTo) {
            $query->whereDate('delivery_date', '<=', $dateTo);
        }
        if ($search) {
            $query->where(function ($q) use ($search) {
                $q->whereHas('product', fn ($pq) => $pq->where('name', 'like', "%{$search}%"))
                    ->orWhereHas('associate.user', fn ($aq) => $aq->where('name', 'like', "%{$search}%"));
            });
        }

        $deliveries = $query->orderByDesc('delivery_date')->orderByDesc('id')->paginate(25)->appends(request()->query());

        $projects = SalesProject::where('tenant_id', $tenantId)
            ->orderBy('title')
            ->pluck('title', 'id');

        // Resumo de estoque por produto (recepções aprovadas — parent_delivery_id IS NULL)
        $stockSummary = ProductionDelivery::where('tenant_id', $tenantId)
            ->where('status', DeliveryStatus::APPROVED)
            ->whereNull('parent_delivery_id')
            ->with('product')
            ->select('product_id', DB::raw('SUM(quantity) as total_quantity'), DB::raw('COUNT(*) as total_deliveries'))
            ->groupBy('product_id')
            ->get()
            ->map(fn ($item) => [
                'product_name' => optional($item->product)->name ?? 'Desconhecido',
                'total_quantity' => $item->total_quantity,
                'total_deliveries' => $item->total_deliveries,
            ]);

        $stats = [
            'total' => ProductionDelivery::where('tenant_id', $tenantId)->whereNull('parent_delivery_id')->count(),
            'pending' => ProductionDelivery::where('tenant_id', $tenantId)->whereNull('parent_delivery_id')->where('status', DeliveryStatus::PENDING)->count(),
            'approved' => ProductionDelivery::where('tenant_id', $tenantId)->whereNull('parent_delivery_id')->where('status', DeliveryStatus::APPROVED)->count(),
            'rejected' => ProductionDelivery::where('tenant_id', $tenantId)->whereNull('parent_delivery_id')->where('status', DeliveryStatus::REJECTED)->count(),
        ];

        $associates = Associate::where('tenant_id', $tenantId)
            ->with('user')
            ->whereHas('user', fn ($q) => $q->where('status', true))
            ->get()
            ->mapWithKeys(fn ($a) => [$a->id => $a->display_name ?? "#{$a->id}"]);

        $customers = Customer::where('tenant_id', $tenantId)
            ->where('status', true)
            ->orderBy('name')
            ->with('organization:id,name,short_name')
            ->get(['id', 'name', 'trade_name', 'organization_id']);

        $organizations = Organization::where('tenant_id', $tenantId)
            ->where('active', true)
            ->orderBy('name')
            ->pluck('name', 'id');

        return view('delivery.all-deliveries', compact('deliveries', 'projects', 'stockSummary', 'stats', 'currentTenant', 'statusFilter', 'projectFilter', 'dateFrom', 'dateTo', 'search', 'associates', 'customers', 'organizations'));
    }

    // ────────────────────────────────────────────────────────
    //  RELATÓRIOS PDF
    // ────────────────────────────────────────────────────────

    /**
     * Build a filtered query reusing the same filters from allDeliveries.
     */
    private function buildFilteredDeliveriesQuery(int $tenantId): Builder
    {
        // Reports use DISTRIBUTIONS only: financial truth lives on child records (parent_delivery_id NOT NULL).
        // Receptions (parent_delivery_id IS NULL) have unit_price=0 and no customer — they are
        // the physical intake records, not the sales/financial records.
        $query = ProductionDelivery::where('tenant_id', $tenantId)
            ->whereNotNull('parent_delivery_id')
            ->with(['salesProject', 'associate.user', 'product', 'customer.organization']);

        // Relatórios nunca exibem entregas rejeitadas ou canceladas
        $query->whereNotIn('status', [DeliveryStatus::REJECTED->value, DeliveryStatus::CANCELLED->value]);

        if ($status = request('status')) {
            if (! in_array($status, [DeliveryStatus::REJECTED->value, DeliveryStatus::CANCELLED->value])) {
                $query->where('status', $status);
            }
        }
        if ($projectId = request('project_id')) {
            $query->where('sales_project_id', $projectId);
        }
        if ($organizationId = request('organization_id')) {
            $query->whereHas('customer', fn ($q) => $q->where('organization_id', (int) $organizationId));
        }
        if ($dateFrom = request('date_from')) {
            $query->whereDate('delivery_date', '>=', $dateFrom);
        }
        if ($dateTo = request('date_to')) {
            $query->whereDate('delivery_date', '<=', $dateTo);
        }
        if ($search = request('search')) {
            $query->where(function ($q) use ($search) {
                $q->whereHas('product', fn ($pq) => $pq->where('name', 'like', "%{$search}%"))
                    ->orWhereHas('associate.user', fn ($aq) => $aq->where('name', 'like', "%{$search}%"))
                    ->orWhereHas('customer', fn ($cq) => $cq->where('name', 'like', "%{$search}%")->orWhere('trade_name', 'like', "%{$search}%"));
            });
        }

        return $query->orderByDesc('delivery_date')->orderByDesc('id');
    }

    /**
     * Resolve human-readable filter labels for the PDF header.
     */
    private function resolveFilterLabels(int $tenantId): array
    {
        $filters = [];
        if ($pid = request('project_id')) {
            $filters['project'] = SalesProject::where('tenant_id', $tenantId)->find($pid)?->title ?? '';
        }
        if ($oid = request('organization_id')) {
            $filters['organization'] = Organization::where('tenant_id', $tenantId)->find($oid)?->name ?? '';
        }
        if ($s = request('status')) {
            $filters['status'] = match ($s) {
                'pending' => 'Pendente', 'approved' => 'Aprovada',
                'rejected' => 'Rejeitada', 'cancelled' => 'Cancelada',
                default => $s,
            };
        }
        $filters['date_from'] = request('date_from') ? Carbon::parse(request('date_from'))->format('d/m/Y') : null;
        $filters['date_to'] = request('date_to') ? Carbon::parse(request('date_to'))->format('d/m/Y') : null;

        return $filters;
    }

    /**
     * Map a delivery model to a flat array for report views.
     */
    private function mapDeliveryRow(ProductionDelivery $d): array
    {
        return [
            'delivery_date' => $d->delivery_date?->format('d/m/Y') ?? '—',
            'project' => $d->salesProject->title ?? 'Avulsa',
            'associate' => $d->associate?->display_name ?? 'Associado nao identificado',
            'product' => $d->product?->name ?? '—',
            'unit' => $d->product?->unit ?? 'un',
            'customer' => $d->customer?->report_name ?? '—',
            'organization' => $d->customer?->organization?->short_name ?? $d->customer?->organization?->name ?? '—',
            'quantity' => (float) $d->quantity,
            'unit_price' => (float) $d->unit_price,
            'gross_value' => (float) $d->gross_value,
            'admin_fee' => (float) ($d->admin_fee_amount ?? 0),
            'net_value' => (float) ($d->net_value ?? 0),
            'status' => $d->status->getLabel(),
            'status_value' => $d->status->value,
            'quality_grade' => $d->quality_grade,
        ];
    }

    /**
     * PDF: Relatório agrupado por associado
     */
    public function reportByAssociate()
    {
        $tenantId = session('tenant_id');
        if (! $tenantId) {
            abort(403);
        }

        $tenant = $this->currentTenant();
        $deliveries = $this->buildFilteredDeliveriesQuery($tenantId)->get();
        $filters = $this->resolveFilterLabels($tenantId);

        $grouped = $deliveries->groupBy('associate_id');
        $groups = [];

        foreach ($grouped as $associateId => $items) {
            $assoc = $items->first()->associate;
            $groups[] = [
                'associate_name' => $assoc?->display_name ?? 'Associado nao identificado',
                'cpf' => DocumentMask::forDisplay($assoc?->cpf_cnpj),
                'deliveries_count' => $items->count(),
                'total_quantity' => $items->sum('quantity'),
                'gross_value' => $items->sum('gross_value'),
                'admin_fee' => $items->sum('admin_fee_amount'),
                'net_value' => $items->sum('net_value'),
                'deliveries' => $items->map(fn ($d) => $this->mapDeliveryRow($d))->values()->all(),
            ];
        }

        usort($groups, fn ($a, $b) => strcasecmp($a['associate_name'], $b['associate_name']));

        $totals = [
            'associates_count' => count($groups),
            'deliveries_count' => $deliveries->count(),
            'total_quantity' => $deliveries->sum('quantity'),
            'total_gross' => $deliveries->sum('gross_value'),
            'total_admin_fee' => $deliveries->sum('admin_fee_amount'),
            'total_net' => $deliveries->sum('net_value'),
        ];

        $svc = app(TemplatedPdfService::class);
        $pdf = $svc->generateSystemPdf('pdf.deliveries-by-associate', [
            'tenant' => $tenant,
            'title' => 'Relatório de Entregas por Associado',
            'subtitle' => request('project_id') ? ($filters['project'] ?? '') : null,
            'generated_at' => now()->format('d/m/Y H:i'),
            'filters' => $filters,
            'groups' => $groups,
            'totals' => $totals,
        ], array_merge(
            $svc->systemPdfOptions('pdf.deliveries-by-associate', 'Relatório de Entregas por Associado'),
            ['paper' => 'a4', 'orientation' => 'landscape']
        ));

        return response()->streamDownload(
            fn () => print ($pdf->output()),
            'entregas-por-associado-'.now()->format('Y-m-d').'.pdf',
            ['Content-Type' => 'application/pdf']
        );
    }

    /**
     * PDF: Relatório agrupado por produto/item
     */
    public function reportByProduct()
    {
        $tenantId = session('tenant_id');
        if (! $tenantId) {
            abort(403);
        }

        $tenant = $this->currentTenant();
        $deliveries = $this->buildFilteredDeliveriesQuery($tenantId)->get();
        $filters = $this->resolveFilterLabels($tenantId);

        $grouped = $deliveries->groupBy('product_id');
        $groups = [];

        foreach ($grouped as $productId => $items) {
            $product = $items->first()->product;
            $groups[] = [
                'product_name' => $product?->name ?? 'Desconhecido',
                'unit' => $product?->unit ?? 'un',
                'deliveries_count' => $items->count(),
                'total_quantity' => $items->sum('quantity'),
                'gross_value' => $items->sum('gross_value'),
                'admin_fee' => $items->sum('admin_fee_amount'),
                'net_value' => $items->sum('net_value'),
                'deliveries' => $items->map(fn ($d) => $this->mapDeliveryRow($d))->values()->all(),
            ];
        }

        usort($groups, fn ($a, $b) => strcasecmp($a['product_name'], $b['product_name']));

        $totals = [
            'products_count' => count($groups),
            'deliveries_count' => $deliveries->count(),
            'total_quantity' => $deliveries->sum('quantity'),
            'total_gross' => $deliveries->sum('gross_value'),
            'total_admin_fee' => $deliveries->sum('admin_fee_amount'),
            'total_net' => $deliveries->sum('net_value'),
        ];

        $svc = app(TemplatedPdfService::class);
        $pdf = $svc->generateSystemPdf('pdf.deliveries-by-product', [
            'tenant' => $tenant,
            'title' => 'Relatório de Entregas por Produto',
            'subtitle' => request('project_id') ? ($filters['project'] ?? '') : null,
            'generated_at' => now()->format('d/m/Y H:i'),
            'filters' => $filters,
            'groups' => $groups,
            'totals' => $totals,
        ], array_merge(
            $svc->systemPdfOptions('pdf.deliveries-by-product', 'Relatório de Entregas por Produto'),
            ['paper' => 'a4', 'orientation' => 'landscape']
        ));

        return response()->streamDownload(
            fn () => print ($pdf->output()),
            'entregas-por-produto-'.now()->format('Y-m-d').'.pdf',
            ['Content-Type' => 'application/pdf']
        );
    }

    /**
     * PDF: Relatório completo de distribuições por cliente (uso interno).
     * Agrupa por cliente → produto, exibindo associado, quantidade e valor bruto.
     */
    public function reportDistributionsByCustomer()
    {
        $tenantId = session('tenant_id');
        if (! $tenantId) {
            abort(403);
        }

        $tenant = $this->currentTenant();
        $filters = $this->resolveFilterLabels($tenantId);

        // Apenas distribuições (parent_delivery_id NOT NULL), sem REJECTED/CANCELLED
        $query = ProductionDelivery::where('tenant_id', $tenantId)
            ->whereNotNull('parent_delivery_id')
            ->whereNotIn('status', [DeliveryStatus::REJECTED->value, DeliveryStatus::CANCELLED->value])
            ->with(['salesProject', 'associate.user', 'product', 'customer.organization']);

        if ($pid = request('project_id')) {
            $query->where('sales_project_id', $pid);
        }
        if ($dateFrom = request('date_from')) {
            $query->whereDate('delivery_date', '>=', $dateFrom);
        }
        if ($dateTo = request('date_to')) {
            $query->whereDate('delivery_date', '<=', $dateTo);
        }
        if ($cid = request('customer_id')) {
            $query->where('customer_id', (int) $cid);
        }

        $distributions = $query->orderBy('delivery_date')->orderByDesc('id')->get();

        // Agrupar por organização → cliente → produto
        $groups = [];
        foreach ($distributions as $d) {
            $customerId = $d->customer_id ?? 0;
            $customerName = $d->customer?->report_name ?? 'Sem cliente';
            $organizationId = $d->customer?->organization_id ?? 0;
            $organizationName = $d->customer?->organization?->name ?? 'Sem organização';
            $productId = $d->product_id ?? 0;
            $productName = $d->product?->name ?? 'Desconhecido';
            $unit = $d->product?->unit ?? 'un';

            if (! isset($groups[$organizationId])) {
                $groups[$organizationId] = [
                    'organization_name' => $organizationName,
                    'customers' => [],
                    'total_qty' => 0.0,
                    'total_gross' => 0.0,
                ];
            }
            if (! isset($groups[$organizationId]['customers'][$customerId])) {
                $groups[$organizationId]['customers'][$customerId] = [
                    'customer_name' => $customerName,
                    'products' => [],
                    'total_qty' => 0.0,
                    'total_gross' => 0.0,
                ];
            }
            if (! isset($groups[$organizationId]['customers'][$customerId]['products'][$productId])) {
                $groups[$organizationId]['customers'][$customerId]['products'][$productId] = [
                    'product_name' => $productName,
                    'unit' => $unit,
                    'rows' => [],
                    'total_qty' => 0.0,
                    'total_gross' => 0.0,
                ];
            }

            $qty = (float) $d->quantity;
            $gross = (float) $d->gross_value;
            $groups[$organizationId]['customers'][$customerId]['products'][$productId]['rows'][] = [
                'delivery_date' => $d->delivery_date?->format('d/m/Y') ?? '—',
                'associate' => $d->associate?->display_name ?? 'Associado nao identificado',
                'quantity' => $qty,
                'unit_price' => (float) $d->unit_price,
                'gross' => $gross,
                'unit' => $unit,
            ];
            $groups[$organizationId]['customers'][$customerId]['products'][$productId]['total_qty'] += $qty;
            $groups[$organizationId]['customers'][$customerId]['products'][$productId]['total_gross'] += $gross;
            $groups[$organizationId]['customers'][$customerId]['total_qty'] += $qty;
            $groups[$organizationId]['customers'][$customerId]['total_gross'] += $gross;
            $groups[$organizationId]['total_qty'] += $qty;
            $groups[$organizationId]['total_gross'] += $gross;
        }

        // Reindexar e ordenar: organização → clientes → produtos
        $groups = collect($groups)
            ->sortBy('organization_name')
            ->map(fn ($org) => array_merge($org, [
                'customers' => collect($org['customers'])
                    ->sortBy('customer_name')
                    ->map(fn ($c) => array_merge($c, [
                        'products' => collect($c['products'])->sortBy('product_name')->values()->all(),
                    ]))
                    ->values()->all(),
            ]))
            ->values()
            ->all();

        $totals = [
            'distributions_count' => $distributions->count(),
            'organizations_count' => count($groups),
            'customers_count' => $distributions->pluck('customer_id')->unique()->count(),
            'total_qty' => $distributions->sum('quantity'),
            'total_gross' => $distributions->sum('gross_value'),
        ];

        $singleCustomer = ($totals['customers_count'] === 1)
            ? ($groups[0]['customers'][0]['customer_name'] ?? null)
            : null;
        $title = $singleCustomer
            ? 'Distribuições — '.$singleCustomer
            : 'Relatório de Distribuições por Cliente';

        $svc = app(TemplatedPdfService::class);
        $pdf = $svc->generateSystemPdf('pdf.distributions-by-customer', [
            'tenant' => $tenant,
            'title' => $title,
            'subtitle' => isset($filters['project']) ? $filters['project'] : null,
            'generated_at' => now()->format('d/m/Y H:i'),
            'filters' => $filters,
            'groups' => $groups,
            'totals' => $totals,
        ], array_merge(
            $svc->systemPdfOptions('pdf.distributions-by-customer', $title),
            ['paper' => 'a4', 'orientation' => 'portrait']
        ));

        return response()->streamDownload(
            fn () => print ($pdf->output()),
            'distribuicoes-por-cliente-'.now()->format('Y-m-d').'.pdf',
            ['Content-Type' => 'application/pdf']
        );
    }

    /**
     * PDF: Relatório compacto de distribuições por cliente (uso para cobrança).
     * Exibe produto, quantidade total e valor total — sem detalhes de associado.
     */
    public function reportDistributionsByCustomerCompact()
    {
        abort(404);
    }

    /**
     * JSON: Retorna clientes disponíveis e datas de entrega sugeridas para o modal de seleção.
     */
    public function customerDeliveryOptions()
    {
        $tenantId = session('tenant_id');
        if (! $tenantId) {
            return response()->json(['error' => 'Não autenticado'], 403);
        }

        $query = ProductionDelivery::where('tenant_id', $tenantId)
            ->whereNotNull('parent_delivery_id')
            ->whereNotIn('status', [DeliveryStatus::REJECTED->value, DeliveryStatus::CANCELLED->value])
            ->with(['customer', 'salesProject'])
            ->select(['id', 'customer_id', 'sales_project_id', 'delivery_date']);

        if ($pid = request('project_id')) {
            $query->where('sales_project_id', (int) $pid);
        }

        $distributions = $query->orderBy('delivery_date')->get();

        // Clientes únicos
        $customers = $distributions
            ->filter(fn ($d) => $d->customer_id)
            ->groupBy('customer_id')
            ->map(fn ($items) => [
                'id' => $items->first()->customer_id,
                'name' => $items->first()->customer?->trade_name ?? $items->first()->customer?->name ?? 'Sem nome',
            ])
            ->values()
            ->sortBy('name')
            ->values()
            ->all();

        // Agrupar datas únicas por proximidade (gap ≤ 2 dias = mesmo grupo)
        $sortedDates = $distributions
            ->filter(fn ($d) => $d->delivery_date)
            ->pluck('delivery_date')
            ->map(fn ($d) => $d->format('Y-m-d'))
            ->unique()->sort()->values()->all();

        $dateGroups = [];
        $curr = null;
        foreach ($sortedDates as $ds) {
            if ($curr === null) {
                $curr = ['from' => $ds, 'to' => $ds, 'count' => 1];
            } else {
                $gap = (int) Carbon::parse($curr['to'])->diffInDays(Carbon::parse($ds));
                if ($gap <= 2) {
                    $curr['to'] = $ds;
                    $curr['count']++;
                } else {
                    $dateGroups[] = $curr;
                    $curr = ['from' => $ds, 'to' => $ds, 'count' => 1];
                }
            }
        }
        if ($curr !== null) {
            $dateGroups[] = $curr;
        }

        $dateGroups = array_map(function ($g) {
            $from = Carbon::parse($g['from']);
            $to = Carbon::parse($g['to']);
            if ($g['from'] === $g['to']) {
                $label = $from->format('d/m/Y');
            } elseif ($from->format('m/Y') === $to->format('m/Y')) {
                $label = $from->format('d').' a '.$to->format('d/m/Y');
            } else {
                $label = $from->format('d/m').' a '.$to->format('d/m/Y');
            }

            return [
                'label' => $label,
                'date_from' => $g['from'],
                'date_to' => $g['to'],
                'count' => $g['count'],
            ];
        }, $dateGroups);

        // Também meses (agrupamento secundário)
        $datesByMonth = $distributions
            ->filter(fn ($d) => $d->delivery_date)
            ->groupBy(fn ($d) => $d->delivery_date->format('Y-m'))
            ->map(fn ($items, $ym) => [
                'label' => Carbon::parse($ym.'-01')->translatedFormat('F \d\e Y'),
                'date_from' => $items->min('delivery_date')->format('Y-m-d'),
                'date_to' => $items->max('delivery_date')->format('Y-m-d'),
                'count' => $items->count(),
            ])
            ->sortKeys()->values()->all();

        return response()->json([
            'customers' => $customers,
            'date_groups' => $dateGroups,
            'dates_by_month' => $datesByMonth,
            'all_dates' => $sortedDates,
        ]);
    }

    /**
     * PDF: Relatório de entregas individual por cliente (Declaração/Extrato).
     * Um cliente por relatório, período selecionável. Layout B&W limpo.
     */
    public function reportCustomerDeliveryStatement()
    {
        $tenantId = session('tenant_id');
        if (! $tenantId) {
            abort(403);
        }

        $customerId = (int) request('customer_id');
        if (! $customerId) {
            abort(422, 'customer_id é obrigatório.');
        }

        $tenant = $this->currentTenant();
        $dateFrom = request('date_from');
        $dateTo = request('date_to');
        $showUnitPrice = request('col_unit_price', '1') !== '0';
        $showTotal = request('col_total', '1') !== '0';
        $projectId = request('project_id');
        $layout = request('layout', 'grouped'); // 'grouped', 'ungrouped', 'matrix'

        $query = ProductionDelivery::where('tenant_id', $tenantId)
            ->whereNotNull('parent_delivery_id')
            ->where('customer_id', $customerId)
            ->whereNotIn('status', [DeliveryStatus::REJECTED->value, DeliveryStatus::CANCELLED->value])
            ->with(['product', 'associate.user', 'salesProject', 'customer.organization'])
            ->orderBy('delivery_date')
            ->orderBy('id');

        if ($dateFrom) {
            $query->whereDate('delivery_date', '>=', $dateFrom);
        }
        if ($dateTo) {
            $query->whereDate('delivery_date', '<=', $dateTo);
        }
        if ($projectId) {
            $query->where('sales_project_id', $projectId);
        }

        $distributions = $query->get();

        if ($distributions->isEmpty()) {
            abort(404, 'Nenhuma distribuição encontrada.');
        }

        $customer = $distributions->first()->customer;
        $organization = $customer?->organization;

        // Período formatado (igual ao original)
        $periodLabel = null;
        if ($dateFrom && $dateTo) {
            $periodLabel = Carbon::parse($dateFrom)->format('d/m/Y').' a '.Carbon::parse($dateTo)->format('d/m/Y');
        } elseif ($dateFrom) {
            $periodLabel = 'A partir de '.Carbon::parse($dateFrom)->format('d/m/Y');
        } elseif ($dateTo) {
            $periodLabel = 'Até '.Carbon::parse($dateTo)->format('d/m/Y');
        } else {
            $minDate = $distributions->min('delivery_date');
            $maxDate = $distributions->max('delivery_date');
            $periodLabel = $minDate && $maxDate ? $minDate->format('d/m/Y').' a '.$maxDate->format('d/m/Y') : 'Todas as datas';
        }

        $totals = [
            'total_qty' => $distributions->sum('quantity'),
            'total_gross' => $distributions->sum('gross_value'),
            'items_count' => $distributions->count(),
        ];

        // Projeto(s)
        $projectNames = $distributions->pluck('salesProject.title')->filter()->unique()->values()->all();
        $projectLabel = count($projectNames) === 1 ? $projectNames[0] : (count($projectNames) > 1 ? implode(', ', $projectNames) : null);

        $data = [
            'tenant' => $tenant,
            'customer' => $customer,
            'organization' => $organization,
            'period_label' => $periodLabel,
            'project_label' => $projectLabel,
            'totals' => $totals,
            'generated_at' => now()->format('d/m/Y H:i'),
            'show_unit_price' => $showUnitPrice,
            'show_total' => $showTotal,
            'layout' => $layout,
        ];

        // Prepara dados conforme layout
        if ($layout === 'ungrouped') {
            $rows = [];
            foreach ($distributions as $d) {
                $rows[] = [
                    'date' => $d->delivery_date?->format('d/m/Y') ?? '—',
                    'product_name' => $d->product?->name ?? 'Desconhecido',
                    'quantity' => (float) $d->quantity,
                    'unit_price' => (float) $d->unit_price,
                    'total' => (float) $d->gross_value,
                    'unit' => $d->product?->unit ?? 'un',
                ];
            }
            $data['rows'] = $rows;
        } elseif ($layout === 'matrix') {
            // Matrix: produto x data (colunas dinâmicas)
            // Estrutura: $matrix[$productId]['product_name'] = ... , 'unit' => ... , 'dates' => [ 'data1' => qty, ... ]
            $matrix = [];
            $allDates = [];
            foreach ($distributions as $d) {
                $dateKey = $d->delivery_date?->format('Y-m-d');
                if (! $dateKey) {
                    continue;
                }
                $allDates[$dateKey] = $d->delivery_date->format('d/m/Y'); // label

                $prodId = $d->product_id ?? 0;
                if (! isset($matrix[$prodId])) {
                    $matrix[$prodId] = [
                        'product_name' => $d->product?->name ?? 'Desconhecido',
                        'unit' => $d->product?->unit ?? 'un',
                        'dates' => [],
                        'total_qty' => 0.0,
                        'unit_price' => (float) $d->unit_price, // assume mesmo preço por produto
                    ];
                }
                $qty = (float) $d->quantity;
                $matrix[$prodId]['dates'][$dateKey] = ($matrix[$prodId]['dates'][$dateKey] ?? 0) + $qty;
                $matrix[$prodId]['total_qty'] += $qty;
            }
            // Ordenar datas
            ksort($allDates);
            $data['matrix'] = [
                'dates' => $allDates,
                'products' => $matrix,
            ];
        } else { // grouped padrão
            $productGroups = [];
            foreach ($distributions as $d) {
                $productId = $d->product_id ?? 0;
                $productName = $d->product?->name ?? 'Desconhecido';
                $unit = $d->product?->unit ?? 'un';
                if (! isset($productGroups[$productId])) {
                    $productGroups[$productId] = [
                        'product_name' => $productName,
                        'unit' => $unit,
                        'total_qty' => 0.0,
                        'total_gross' => 0.0,
                        'unit_price' => (float) $d->unit_price,
                    ];
                }
                $productGroups[$productId]['total_qty'] += (float) $d->quantity;
                $productGroups[$productId]['total_gross'] += (float) $d->gross_value;
            }
            $data['product_groups'] = collect($productGroups)->values()->all();
        }

        $pdfService = app(TemplatedPdfService::class);
        $options = $pdfService->systemPdfOptions(
            'pdf.customer-delivery-statement',
            'Extrato de Distribuicoes do Cliente',
            null,
            (int) $tenantId,
        );
        $options['orientation'] = $layout === 'matrix' ? 'landscape' : ($options['orientation'] ?? 'portrait');
        $pdf = $pdfService->generateSystemPdf('pdf.customer-delivery-statement', $data, $options);

        $filename = 'extrato-'
            .Str::slug($customer->trade_name ?? $customer->name ?? 'cliente')
            .'-'.now()->format('Y-m-d').'.pdf';

        return response()->streamDownload(fn () => print $pdf->output(), $filename, ['Content-Type' => 'application/pdf']);
    }

    /**
     * Lista pública (autenticada) dos produtores que entregaram em um projeto.
     * Requer auth + role registrador_entregas ou acima.
     */
    public function projectProducers()
    {
        $projectId = (int) request()->route('project');
        $tenantId = session('tenant_id');

        if (! $tenantId) {
            return redirect()->route('home')->with('error', 'Selecione uma organização primeiro.');
        }

        $project = SalesProject::where('tenant_id', $tenantId)->findOrFail($projectId);

        $tenant = $this->currentTenant();

        // SOMENTE distribuições (parent_delivery_id NOT NULL) — verdade financeira
        return view('delivery.project-producers', compact('project', 'tenant'));

        $producers = ProductionDelivery::where('tenant_id', $tenantId)
            ->where('sales_project_id', $project->id)
            ->where('status', DeliveryStatus::APPROVED)
            ->whereNotNull('parent_delivery_id')
            ->with('associate.user')
            ->get()
            ->groupBy('associate_id')
            ->map(function ($items) {
                $assoc = $items->first()->associate;

                return [
                    'associate' => $assoc,
                    'name' => $assoc?->display_name ?? 'Associado nao identificado',
                    'cpf' => DocumentMask::forDisplay($assoc?->cpf_cnpj),
                    'registration' => $assoc?->registration_number ?? '—',
                    'deliveries' => $items->count(),
                    'quantity' => $items->sum('quantity'),
                    'gross_value' => $items->sum('gross_value'),
                    'admin_fee' => $items->sum('admin_fee_amount'),
                    'net_value' => $items->sum('net_value'),
                ];
            })
            ->sortBy('name')
            ->values();

        return view('delivery.project-producers', compact('project', 'tenant', 'producers'));
    }

    /**
     * Verifica se já existem comprovantes de um associado num projeto e retorna JSON.
     * Usado pelo modal de geração de comprovante no portal externo.
     */
    public function projectProducersData(Request $request)
    {
        $projectId = (int) $request->route('project');
        $tenantId = session('tenant_id');

        if (! $tenantId) {
            return response()->json(['success' => false, 'message' => 'Sessao expirada.'], 403);
        }

        $project = SalesProject::where('tenant_id', $tenantId)->findOrFail($projectId);
        app(AssociateReceiptService::class)->releaseCancelledDistributionLinks((int) $tenantId, $projectId);
        $tenantSlug = $this->currentTenant()?->slug ?? '';
        $search = trim((string) $request->query('search', ''));
        $filter = (string) $request->query('filter', 'all');
        $perPage = min(50, max(10, (int) $request->query('per_page', 15)));

        $base = ProductionDelivery::query()
            ->from('production_deliveries')
            ->where('production_deliveries.tenant_id', $tenantId)
            ->where('production_deliveries.sales_project_id', $project->id)
            ->where('production_deliveries.status', DeliveryStatus::APPROVED->value)
            ->whereNotNull('production_deliveries.parent_delivery_id');
        $available = fn ($query) => $query
            ->whereNull('associate_receipt_id')
            ->where('paid', false);

        $receiptBase = AssociateReceipt::where('tenant_id', $tenantId)
            ->where('sales_project_id', $project->id);

        $summary = [
            'producers' => (clone $base)->distinct('associate_id')->count('associate_id'),
            'pending_distributions' => $available(clone $base)->count(),
            'valid_receipts' => (clone $receiptBase)->where('status', ReceiptStatus::PENDING_PAYMENT->value)->count(),
            'obsolete_receipts' => (clone $receiptBase)->whereIn('status', [ReceiptStatus::OBSOLETE->value, ReceiptStatus::CANCELLED->value])->count(),
            'paid_receipts' => (clone $receiptBase)->whereIn('status', [ReceiptStatus::PARTIALLY_PAID->value, ReceiptStatus::PAID->value])->count(),
            'billed_receipts' => (clone $receiptBase)->whereHas('distributions', function ($query) {
                $query->where('paid', true)
                    ->orWhere('billing_status', '!=', BillingStatus::UNBILLED->value)
                    ->orWhereNotNull('billing_receipt_id');
            })->count(),
            'needs_complement' => $available(clone $base)
                ->whereExists(function ($query) use ($tenantId, $project) {
                    $query->selectRaw('1')
                        ->from('associate_receipts')
                        ->whereColumn('associate_receipts.associate_id', 'production_deliveries.associate_id')
                        ->where('associate_receipts.tenant_id', $tenantId)
                        ->where('associate_receipts.sales_project_id', $project->id);
                })
                ->distinct('associate_id')
                ->count('associate_id'),
        ];

        $query = (clone $base)
            ->leftJoin('associates', 'associates.id', '=', 'production_deliveries.associate_id')
            ->leftJoin('tenant_user as associate_members', function ($join) use ($tenantId) {
                $join->on('associate_members.user_id', '=', 'associates.user_id')
                    ->where('associate_members.tenant_id', '=', $tenantId);
            })
            ->selectRaw('
                production_deliveries.associate_id,
                CASE
                    WHEN associate_members.user_id IS NULL THEN CONCAT(\'Membro nao identificado #\', production_deliveries.associate_id)
                    WHEN TRIM(COALESCE(associate_members.tenant_name, \'\')) = \'\' THEN \'Membro sem nome cadastrado\'
                    ELSE associate_members.tenant_name
                END as associate_name,
                associates.cpf_cnpj,
                associates.registration_number,
                COUNT(*) as deliveries_count,
                SUM(production_deliveries.quantity) as total_quantity,
                SUM(production_deliveries.quantity * production_deliveries.unit_price) as total_gross,
                SUM(production_deliveries.admin_fee_amount) as total_fee,
                SUM(production_deliveries.net_value) as total_net,
                SUM(CASE
                    WHEN production_deliveries.associate_receipt_id IS NULL
                        AND production_deliveries.paid = 0
                    THEN 1 ELSE 0
                END) as pending_distributions
            ')
            ->groupBy('production_deliveries.associate_id', 'associate_members.user_id', 'associate_members.tenant_name', 'associates.cpf_cnpj', 'associates.registration_number');

        if ($search !== '') {
            $like = '%'.str_replace(['%', '_'], ['\%', '\_'], $search).'%';
            $query->where(function ($q) use ($like) {
                $q->where('associate_members.tenant_name', 'like', $like)
                    ->orWhere('associates.cpf_cnpj', 'like', $like)
                    ->orWhere('associates.registration_number', 'like', $like);
            });
        }

        match ($filter) {
            'pending', 'no_receipt' => $query->havingRaw('pending_distributions > 0'),
            'complement' => $query->havingRaw('pending_distributions > 0')
                ->whereExists(function ($exists) use ($tenantId, $project) {
                    $exists->selectRaw('1')
                        ->from('associate_receipts')
                        ->whereColumn('associate_receipts.associate_id', 'production_deliveries.associate_id')
                        ->where('associate_receipts.tenant_id', $tenantId)
                        ->where('associate_receipts.sales_project_id', $project->id);
                }),
            'obsolete' => $query->whereExists(function ($exists) use ($tenantId, $project) {
                $exists->selectRaw('1')
                    ->from('associate_receipts')
                    ->whereColumn('associate_receipts.associate_id', 'production_deliveries.associate_id')
                    ->where('associate_receipts.tenant_id', $tenantId)
                    ->where('associate_receipts.sales_project_id', $project->id)
                    ->whereIn('associate_receipts.status', [ReceiptStatus::OBSOLETE->value, ReceiptStatus::CANCELLED->value]);
            }),
            'paid' => $query->whereExists(function ($exists) use ($tenantId, $project) {
                $exists->selectRaw('1')
                    ->from('associate_receipts')
                    ->whereColumn('associate_receipts.associate_id', 'production_deliveries.associate_id')
                    ->where('associate_receipts.tenant_id', $tenantId)
                    ->where('associate_receipts.sales_project_id', $project->id)
                    ->whereIn('associate_receipts.status', [ReceiptStatus::PARTIALLY_PAID->value, ReceiptStatus::PAID->value]);
            }),
            'billed' => $query->whereExists(function ($exists) use ($tenantId, $project) {
                $exists->selectRaw('1')
                    ->from('production_deliveries as locked_distributions')
                    ->whereColumn('locked_distributions.associate_id', 'production_deliveries.associate_id')
                    ->where('locked_distributions.tenant_id', $tenantId)
                    ->where('locked_distributions.sales_project_id', $project->id)
                    ->whereNotNull('locked_distributions.associate_receipt_id')
                    ->where(function ($q) {
                        $q->where('locked_distributions.paid', true)
                            ->orWhere('locked_distributions.billing_status', '!=', BillingStatus::UNBILLED->value)
                            ->orWhereNotNull('locked_distributions.billing_receipt_id');
                    });
            }),
            default => $query,
        };

        $paginator = $query
            ->orderBy('associate_name')
            ->paginate($perPage)
            ->withQueryString();

        $associateIds = collect($paginator->items())
            ->pluck('associate_id')
            ->map(fn ($id) => (int) $id)
            ->values()
            ->all();

        $receipts = AssociateReceipt::where('tenant_id', $tenantId)
            ->where('sales_project_id', $project->id)
            ->whereIn('associate_id', $associateIds ?: [0])
            ->with('project')
            ->orderByDesc('receipt_year')
            ->orderByDesc('receipt_number')
            ->orderByDesc('issued_at')
            ->orderByDesc('id')
            ->get()
            ->groupBy('associate_id');

        $receiptIds = $receipts->flatten(1)->pluck('id')->map(fn ($id) => (int) $id)->all();
        $lockedReceiptIds = ProductionDelivery::where('tenant_id', $tenantId)
            ->whereIn('associate_receipt_id', $receiptIds ?: [0])
            ->where(function ($query) {
                $query->where('paid', true)
                    ->orWhere('billing_status', '!=', BillingStatus::UNBILLED->value)
                    ->orWhereNotNull('billing_receipt_id');
            })
            ->pluck('associate_receipt_id')
            ->map(fn ($id) => (int) $id)
            ->unique()
            ->all();

        $rows = collect($paginator->items())->map(function ($row) use ($receipts, $lockedReceiptIds, $tenantSlug, $project) {
            $associateReceipts = $receipts->get((int) $row->associate_id, collect());
            $latestReceipt = $associateReceipts->first();
            $hasLockedReceipt = $associateReceipts->contains(fn (AssociateReceipt $receipt) => in_array((int) $receipt->id, $lockedReceiptIds, true));

            return [
                'associate_id' => (int) $row->associate_id,
                'name' => $row->associate_name ?: 'Associado #'.$row->associate_id,
                'cpf' => DocumentMask::forDisplay($row->cpf_cnpj),
                'registration' => $row->registration_number ?: '-',
                'deliveries' => (int) $row->deliveries_count,
                'quantity' => (float) $row->total_quantity,
                'gross_value' => (float) $row->total_gross,
                'admin_fee' => (float) $row->total_fee,
                'net_value' => (float) $row->total_net,
                'pending_distributions' => (int) $row->pending_distributions,
                'receipt_count' => $associateReceipts->count(),
                'has_locked_receipt' => $hasLockedReceipt,
                'latest_receipt' => $latestReceipt ? [
                    'id' => $latestReceipt->id,
                    'number' => $latestReceipt->formatted_number,
                    'issued_at' => $latestReceipt->issued_at?->format('d/m/Y') ?? '-',
                    'status' => $latestReceipt->status?->value ?? 'draft',
                    'status_label' => $latestReceipt->status?->getLabel() ?? 'Rascunho',
                    'obsolete_reason' => $latestReceipt->obsolete_reason,
                    'obsolete_at' => $latestReceipt->obsolete_at?->format('d/m/Y H:i'),
                    'is_locked' => in_array((int) $latestReceipt->id, $lockedReceiptIds, true) || $latestReceipt->isLocked(),
                    'reprint_url' => route('delivery.projects.receipt-reprint', [
                        'tenant' => $tenantSlug,
                        'project' => $project->id,
                        'receipt' => $latestReceipt->id,
                    ]),
                ] : null,
            ];
        })->values();

        return response()->json([
            'success' => true,
            'summary' => $summary,
            'rows' => $rows,
            'pagination' => [
                'current_page' => $paginator->currentPage(),
                'last_page' => $paginator->lastPage(),
                'per_page' => $paginator->perPage(),
                'total' => $paginator->total(),
            ],
        ]);
    }

    public function checkAssociateReceipt(Request $request)
    {
        $projectId = (int) $request->route('project');
        $associateId = (int) $request->route('associate');
        $tenantId = session('tenant_id');

        if (! $tenantId) {
            return response()->json(['success' => false, 'message' => 'Sessão expirada.'], 403);
        }

        $project = SalesProject::query()
            ->where('tenant_id', $tenantId)
            ->find($projectId);
        $associateExists = Associate::query()
            ->where('tenant_id', $tenantId)
            ->whereKey($associateId)
            ->exists();
        if (! $project || ! $associateExists) {
            return response()->json(['success' => false, 'message' => $this->memberTerm().' ou projeto não encontrado.'], 404);
        }
        app(AssociateReceiptService::class)->releaseCancelledDistributionLinks((int) $tenantId, $projectId, $associateId);

        $receipts = AssociateReceipt::where('tenant_id', $tenantId)
            ->where('sales_project_id', $projectId)
            ->where('associate_id', $associateId)
            ->with(['project', 'distributions.billingReceipt.project'])
            ->withCount('distributions')
            ->orderByDesc('receipt_year')
            ->orderByDesc('receipt_number')
            ->orderByDesc('issued_at')
            ->orderByDesc('id')
            ->get();
        $receiptIds = $receipts->pluck('id')->map(fn ($id) => (int) $id)->all();
        $lockedReceiptIds = ProductionDelivery::query()
            ->where('tenant_id', $tenantId)
            ->whereIn('associate_receipt_id', $receiptIds ?: [0])
            ->where(function ($query) {
                $query->where('paid', true)
                    ->orWhere('billing_status', '!=', BillingStatus::UNBILLED->value)
                    ->orWhereNotNull('billing_receipt_id');
            })
            ->pluck('associate_receipt_id')
            ->map(fn ($id) => (int) $id)
            ->unique()
            ->all();

        $tenantSlug = $this->currentTenant()?->slug ?? '';

        $billingReferences = app(\App\Services\DistributionBillingReferenceService::class)
            ->forDistributions((int) $tenantId, $receipts->flatMap(fn ($receipt) => $receipt->distributions));
        $receiptData = $receipts->map(fn ($r) => [
            'id' => $r->id,
            'number' => $r->formatted_number,
            'issued_at' => $r->issued_at?->format('d/m/Y') ?? '—',
            'status' => $r->status?->value ?? 'draft',
            'status_label' => $r->status?->getLabel() ?? 'Rascunho',
            'obsolete_at' => $r->obsolete_at?->format('d/m/Y H:i'),
            'obsolete_reason' => $r->obsolete_reason,
            'total_net' => $r->total_net ? number_format((float) $r->total_net, 2, ',', '.') : null,
            'total_net_value' => (float) ($r->total_net ?? 0),
            'billing_receipts' => $r->distributions->flatMap(fn ($row) => $billingReferences[(int) $row->id] ?? [])
                ->unique('id')->values()->all(),
            'distribution_count' => $r->status === ReceiptStatus::CANCELLED
                ? count($r->delivery_ids ?? [])
                : (int) $r->distributions_count,
            'is_paid' => $r->status === ReceiptStatus::PAID,
            'can_update' => $r->canBeOperationallyUpdated()
                && ! in_array((int) $r->id, $lockedReceiptIds, true),
            'can_regenerate' => $r->status === ReceiptStatus::OBSOLETE && $r->canBeOperationallyUpdated(),
            'refresh_url' => route('delivery.projects.receipt-document.refresh', [
                'tenant' => $tenantSlug,
                'project' => $projectId,
                'receipt' => $r->id,
            ]),
            'reprint_url' => route('delivery.projects.receipt-reprint', [
                'tenant' => $tenantSlug,
                'project' => $projectId,
                'receipt' => $r->id,
            ]),
        ]);

        // Total de distribuições aprovadas NÃO pagas deste associado neste projeto
        $availableCount = ProductionDelivery::where('tenant_id', $tenantId)
            ->where('sales_project_id', $projectId)
            ->where('associate_id', $associateId)
            ->where('status', DeliveryStatus::APPROVED)
            ->whereNotNull('parent_delivery_id')
            ->where('paid', false)
            ->whereNull('associate_receipt_id')
            ->count();

        // Verificar distribuições não cobertas (só relevante quando múltiplos comprovantes)
        $issues = [];
        $criticalIssues = 0;
        $inspection = app(DeliveryProjectIntegrityService::class)
            ->inspect((int) $tenantId, $project, $associateId);
        $criticalIssues = (int) ($inspection['counts']['critical'] ?? 0);
        foreach (['critical', 'warning', 'info'] as $severity) {
            foreach (($inspection[$severity] ?? []) as $issue) {
                $issues[] = array_merge($issue, ['severity' => $severity]);
            }
        }
        $feeDefinitions = $this->associateReceiptFeeDefinitions($project, $receipts);
        $storedColumns = is_array($project->associate_receipt_columns)
            ? $project->associate_receipt_columns
            : ReceiptFeeColumnService::DEFAULT_COLUMNS;
        $projectColumns = app(ReceiptFeeColumnService::class)->sanitize(
            $storedColumns,
            $feeDefinitions,
            ReceiptFeeColumnService::STATIC_COLUMNS,
        );

        // Este endpoint tambem aparece em links antigos. Uma navegacao normal do
        // navegador deve abrir o documento, nunca despejar a resposta tecnica JSON.
        // As telas atuais enviam Accept: application/json e continuam usando a API.
        if (! $request->expectsJson()) {
            $latestPrintable = $receipts->first(
                fn (AssociateReceipt $receipt): bool => ! in_array($receipt->status, [ReceiptStatus::OBSOLETE, ReceiptStatus::CANCELLED], true)
            );

            if ($latestPrintable) {
                return redirect()->route('delivery.projects.receipt-reprint', [
                    'tenant' => $tenantSlug,
                    'project' => $projectId,
                    'receipt' => $latestPrintable->id,
                    'preview' => 1,
                ]);
            }

            return redirect()->back()->with('error', 'Nenhum comprovante válido foi encontrado para visualizar.');
        }

        return response()->json([
            'success' => true,
            'has_receipts' => $receipts->count() > 0,
            'receipt_count' => $receipts->count(),
            'receipts' => $receiptData->all(),
            'total_dist' => $availableCount,
            'uncovered_count' => $availableCount,
            'critical_issues' => $criticalIssues,
            'issues' => $issues,
            'fee_columns' => app(ReceiptFeeColumnService::class)->options($feeDefinitions),
            'print_preferences' => [
                'columns' => $projectColumns,
                'table_scale' => $this->receiptTableScale(null, $project),
                'presentation' => AssociateReceiptPresentation::settings($project),
            ],
        ]);
    }

    public function updateAssociateReceiptPrintPreferences(Request $request)
    {
        $tenantId = (int) session('tenant_id');
        abort_unless($tenantId > 0, 403);

        $validated = $request->validate([
            'visible_columns' => ['present', 'array'],
            'visible_columns.*' => ['string', 'max:100'],
            'table_scale' => ['required', 'integer', 'in:70,80,90,100'],
            'presentation' => ['sometimes', 'array:delivery_date_mode,delivery_date,issued_date,hide_verification_qr,hide_issued_date,hide_generation_timestamp,table_mode'],
            'presentation.table_mode' => ['nullable', \Illuminate\Validation\Rule::in(array_keys(AssociateReceiptPresentation::TABLE_MODES))],
            'presentation.delivery_date_mode' => ['required_with:presentation', 'in:original,blank,custom'],
            'presentation.delivery_date' => ['required_if:presentation.delivery_date_mode,custom', 'nullable', 'date_format:Y-m-d'],
            'presentation.issued_date' => ['nullable', 'date_format:Y-m-d'],
            'presentation.hide_verification_qr' => ['required_with:presentation', 'boolean'],
            'presentation.hide_issued_date' => ['sometimes', 'boolean'],
            'presentation.hide_generation_timestamp' => ['sometimes', 'boolean'],
        ]);
        $project = SalesProject::query()
            ->where('tenant_id', $tenantId)
            ->findOrFail((int) $request->route('project'));
        $receipts = AssociateReceipt::query()
            ->where('tenant_id', $tenantId)
            ->where('sales_project_id', $project->id)
            ->get(['id', 'fee_snapshot']);
        $feeService = app(ReceiptFeeColumnService::class);
        $columns = $feeService->sanitize(
            $validated['visible_columns'],
            $this->associateReceiptFeeDefinitions($project, $receipts),
            ReceiptFeeColumnService::STATIC_COLUMNS,
        );
        $scale = $this->receiptTableScale($validated['table_scale'], $project);
        if (isset($validated['presentation'])) {
            $project->associate_receipt_presentation = AssociateReceiptPresentation::normalize(
                array_replace(AssociateReceiptPresentation::settings($project), $validated['presentation'])
            );
        }
        $this->rememberReceiptPreferences($project, $columns, $scale);

        return response()->json([
            'success' => true,
            'message' => 'Configuração dos comprovantes salva para este projeto.',
            'print_preferences' => [
                'columns' => $columns,
                'table_scale' => $scale,
                'presentation' => AssociateReceiptPresentation::settings($project),
            ],
        ]);
    }

    private function associateReceiptFeeOptions(SalesProject $project, Collection $receipts): array
    {
        $service = app(ReceiptFeeColumnService::class);

        return $service->options($this->associateReceiptFeeDefinitions($project, $receipts));
    }

    private function associateReceiptFeeDefinitions(SalesProject $project, Collection $receipts): array
    {
        $service = app(ReceiptFeeColumnService::class);
        $definitions = collect($service->definitions($project, 'associate'));

        foreach ($receipts as $receipt) {
            $definitions = $definitions->concat(
                $service->definitions($project, 'associate', $receipt->fee_snapshot),
            );
        }

        return $definitions->unique('key')->values()->all();
    }

    /**
     * Gera e faz download do comprovante PDF de um produtor em um projeto (portal externo).
     */
    public function generateAssociateReceiptPdf(Request $request)
    {
        $projectId = (int) request()->route('project');
        $associateId = (int) request()->route('associate');
        $tenantId = session('tenant_id');

        if (! $tenantId) {
            return redirect()->route('home')->with('error', 'Selecione uma organização primeiro.');
        }

        $project = SalesProject::where('tenant_id', $tenantId)->findOrFail($projectId);
        $associate = Associate::where('tenant_id', $tenantId)->with('user')->findOrFail($associateId);
        $tenant = $this->currentTenant();
        $preview = $request->isMethod('GET') || $request->boolean('preview');
        $receiptService = app(AssociateReceiptService::class);
        if (! $preview) {
            $receiptService->releaseCancelledDistributionLinks((int) $tenantId, $projectId, $associateId);
        }

        // Comprovante usa DISTRIBUIÇÕES: verdade financeira (customer, price, net_value)
        $distributions = ProductionDelivery::where('tenant_id', $tenantId)
            ->where('sales_project_id', $projectId)
            ->where('associate_id', $associateId)
            ->where('status', DeliveryStatus::APPROVED)
            ->whereNotNull('parent_delivery_id')
            ->where(function (Builder $query) use ($preview, $tenantId, $projectId, $associateId): void {
                $query->whereNull('associate_receipt_id');
                if ($preview) {
                    $query->orWhereIn('associate_receipt_id', AssociateReceipt::query()
                        ->where('tenant_id', $tenantId)->where('sales_project_id', $projectId)
                        ->where('associate_id', $associateId)->where('status', ReceiptStatus::CANCELLED)
                        ->select('id'));
                }
            })
            ->with(['product', 'customer', 'parentDelivery'])
            ->orderBy('delivery_date')
            ->orderBy('id')
            ->get();

        if ($preview) {
            $distributions->each(fn (ProductionDelivery $distribution) => $distribution->associate_receipt_id = null);
        }

        if ($distributions->isEmpty()) {
            return redirect()->back()->with('error', 'Nenhuma distribuição aprovada encontrada para este membro. Distribua as recepções antes de gerar o comprovante.');
        }

        if ($message = $this->receiptDistributionIntegrityMessage($distributions, (int) $tenantId, $projectId, $associateId)) {
            return redirect()->back()->with('error', $message);
        }

        // Criar novo comprovante apenas com distribuicoes pendentes.
        $receipt = $preview ? null : DB::transaction(function () use (
            $tenantId,
            $projectId,
            $associateId,
            $distributions,
            $project
        ) {
            $receipt = AssociateReceipt::create([
                'tenant_id' => $tenantId,
                'sales_project_id' => $projectId,
                'associate_id' => $associateId,
                ...AssociateReceipt::numberingFor($project, today()),
                'issued_at' => today(),
                'delivery_ids' => $distributions->pluck('id')->all(),
            ]);

            app(AssociateReceiptService::class)->replaceDistributions(
                $receipt,
                $distributions->pluck('id')->all(),
                $project
            );

            return $receipt->refresh();
        });

        $previewFinancialTotals = $preview ? $receiptService->computeSnapshot($distributions, $project) : null;
        $feeSnapshot = $preview ? $previewFinancialTotals['fee_snapshot'] : $receipt->fee_snapshot;
        $receiptData = ReceiptDataBuilder::fromDeliveries($distributions, null, $project, $feeSnapshot);
        $visibleColumns = $this->associateReceiptColumns(null, $project, $feeSnapshot);
        $tableScale = $this->receiptTableScale(null, $project);

        $pdfService = app(TemplatedPdfService::class);
        $pdf = $pdfService->generateSystemPdf('pdf.project-associate-receipt', [
            'tenant' => $tenant,
            'project' => $project,
            'associate' => $associate,
            'receipt' => $receipt,
            'is_preview' => $preview,
            'previewFinancialTotals' => $previewFinancialTotals,
            'summary' => $receiptData['summary'],
            'productsSummary' => $receiptData['productsSummary'],
            'productsByDate' => $receiptData['productsByDate'],
            'productTotals' => $receiptData['productTotals'],
            'hasRoundingDivergence' => $receiptData['hasRoundingDivergence'],
            'feeBreakdown' => $receiptData['feeBreakdown'],
            'feeColumns' => $receiptData['feeColumns'],
            'visible_columns' => $visibleColumns,
            'table_scale' => $tableScale,
        ], $pdfService->systemPdfOptions(
            'pdf.project-associate-receipt',
            $preview ? 'Prévia do comprovante de entrega' : 'Comprovante de Entrega',
            $project->type,
            (int) $tenant->id,
        ));

        $safeName = Str::slug($associate->display_name ?? 'associado');
        if ($preview) {
            return response($pdf->output(), 200, [
                'Content-Type' => 'application/pdf',
                'Content-Disposition' => 'inline; filename="previa-comprovante-'.$safeName.'.pdf"',
                'Cache-Control' => 'no-store, private',
            ]);
        }

        $receiptLabel = str_replace('/', '-', $receipt->formatted_number);
        $filename = "comprovante-{$receiptLabel}-{$safeName}.pdf";

        return response()->streamDownload(function () use ($pdf) {
            echo $pdf->output();
        }, $filename, ['Content-Type' => 'application/pdf', 'Cache-Control' => 'no-store, private']);
    }

    /**
     * Gera comprovante PDF a partir de entregas selecionadas manualmente.
     * Aceita POST com array de IDs de entregas aprovadas (de um mesmo associado).
     */
    public function generateSelectedDeliveriesReceipt(Request $request)
    {
        $projectId = (int) $request->route('project');
        $tenantId = session('tenant_id');

        if (! $tenantId) {
            return response()->json(['success' => false, 'message' => 'Sessão expirada.'], 403);
        }

        $deliveryIds = $request->input('delivery_ids', []);
        if (empty($deliveryIds) || ! is_array($deliveryIds)) {
            return response()->json(['success' => false, 'message' => 'Selecione ao menos uma entrega.'], 422);
        }

        // Sanitizar IDs
        $deliveryIds = array_values(array_unique(array_map('intval', $deliveryIds)));

        $project = SalesProject::where('tenant_id', $tenantId)->findOrFail($projectId);
        $tenant = $this->currentTenant();
        app(AssociateReceiptService::class)->releaseCancelledDistributionLinks((int) $tenantId, $projectId);

        // Aceitar IDs de DISTRIBUIÇÕES diretamente (parent_delivery_id NOT NULL)
        $distributions = ProductionDelivery::where('tenant_id', $tenantId)
            ->where('sales_project_id', $projectId)
            ->whereNotNull('parent_delivery_id')
            ->where('status', DeliveryStatus::APPROVED)
            ->whereIn('id', $deliveryIds)
            ->with(['product', 'customer', 'associate.user', 'parentDelivery'])
            ->orderBy('delivery_date')
            ->orderBy('id')
            ->get();

        if ($distributions->count() !== count($deliveryIds)) {
            return response()->json(['success' => false, 'message' => 'Nenhuma distribuição aprovada encontrada para os IDs selecionados.'], 422);
        }

        // Verificar que todas as distribuições pertencem ao mesmo associado
        $associateIds = $distributions->pluck('associate_id')->unique();
        if ($associateIds->count() > 1) {
            return response()->json(['success' => false, 'message' => 'Selecione distribuições de um mesmo '.mb_strtolower($this->memberTerm()).' para gerar o comprovante.'], 422);
        }

        if ($message = $this->receiptDistributionIntegrityMessage($distributions, (int) $tenantId, $projectId, (int) $associateIds->first(), null, false)) {
            return response()->json(['success' => false, 'message' => $message], 422);
        }

        $associate = Associate::where('tenant_id', $tenantId)
            ->with('user')
            ->findOrFail($associateIds->first());

        // Criar novo comprovante armazenando os IDs das recepções originais selecionadas
        $receipt = DB::transaction(function () use (
            $tenantId,
            $projectId,
            $associate,
            $distributions,
            $project
        ) {
            $receipt = AssociateReceipt::create([
                'tenant_id' => $tenantId,
                'sales_project_id' => $projectId,
                'associate_id' => $associate->id,
                ...AssociateReceipt::numberingFor($project, today()),
                'issued_at' => today(),
                'delivery_ids' => $distributions->pluck('id')->all(),
            ]);

            app(AssociateReceiptService::class)->replaceDistributions(
                $receipt,
                $distributions->pluck('id')->all(),
                $project
            );

            return $receipt->refresh();
        });

        // Verificar distribuições não cobertas pelos comprovantes deste associado/projeto
        $allReceipts = AssociateReceipt::where('tenant_id', $tenantId)
            ->where('sales_project_id', $projectId)
            ->where('associate_id', $associate->id)
            ->get();

        $coveredIds = $allReceipts
            ->flatMap(fn ($r) => $r->delivery_ids ?? [])
            ->unique()
            ->map('intval')
            ->all();

        $uncoveredCount = ProductionDelivery::where('tenant_id', $tenantId)
            ->where('sales_project_id', $projectId)
            ->where('associate_id', $associate->id)
            ->where('status', DeliveryStatus::APPROVED)
            ->whereNotNull('parent_delivery_id')
            ->whereNotIn('id', empty($coveredIds) ? [0] : $coveredIds)
            ->count();

        $receiptData = ReceiptDataBuilder::fromDeliveries($distributions, null, $project, $receipt->fee_snapshot);
        $visibleColumns = $this->associateReceiptColumns(
            $request->input('visible_columns'),
            $project,
            $receipt->fee_snapshot,
        );
        $tableScale = $this->receiptTableScale($request->input('table_scale'), $project);
        $this->rememberReceiptPreferences($project, $visibleColumns, $tableScale);

        $pdfService = app(TemplatedPdfService::class);
        $pdf = $pdfService->generateSystemPdf('pdf.project-associate-receipt', [
            'tenant' => $tenant,
            'project' => $project,
            'associate' => $associate,
            'receipt' => $receipt,
            'summary' => $receiptData['summary'],
            'productsSummary' => $receiptData['productsSummary'],
            'productsByDate' => $receiptData['productsByDate'],
            'productTotals' => $receiptData['productTotals'],
            'hasRoundingDivergence' => $receiptData['hasRoundingDivergence'],
            'feeBreakdown' => $receiptData['feeBreakdown'],
            'feeColumns' => $receiptData['feeColumns'],
            'visible_columns' => $visibleColumns,
            'table_scale' => $tableScale,
        ], $pdfService->systemPdfOptions(
            'pdf.project-associate-receipt',
            'Comprovante de Entrega',
            $project->type,
            (int) $tenant->id,
        ));

        $safeName = Str::slug($associate->display_name ?? 'associado');
        $receiptLabel = str_replace('/', '-', $receipt->formatted_number);
        $filename = "comprovante-{$receiptLabel}-{$safeName}-parcial.pdf";

        // Retornar Base64 para download via JS (POST não permite download direto)
        $base64 = base64_encode($pdf->output());

        $tenantSlug = $this->currentTenant()?->slug ?? '';

        return response()->json([
            'success' => true,
            'filename' => $filename,
            'pdf' => $base64,
            'receipt_id' => $receipt->id,
            'receipt_number' => $receipt->formatted_number,
            'uncovered_count' => $uncoveredCount,
            'reprint_url' => route('delivery.projects.receipt-reprint', [
                'tenant' => $tenantSlug,
                'project' => $projectId,
                'receipt' => $receipt->id,
            ]),
        ]);
    }

    /**
     * Adds pending distributions to an existing producer receipt and regenerates
     * its financial snapshot. The receipt number is preserved; paid or billed
     * distributions are never moved by this operation.
     */
    public function updateReceiptDistributions(Request $request)
    {
        $projectId = (int) $request->route('project');
        $receiptId = (int) $request->route('receipt');
        $tenantId = session('tenant_id');

        if (! $tenantId) {
            return response()->json(['success' => false, 'message' => 'Sessao expirada.'], 403);
        }

        $validated = $request->validate([
            'delivery_ids' => 'required|array|min:1',
            'delivery_ids.*' => 'integer',
            'visible_columns' => 'nullable|array',
            'table_scale' => 'nullable|integer|in:70,80,90,100',
        ]);
        $selectedIds = collect($validated['delivery_ids'])->map(fn ($id) => (int) $id)->unique()->values();
        $project = SalesProject::where('tenant_id', $tenantId)->findOrFail($projectId);

        try {
            $result = DB::transaction(function () use ($tenantId, $projectId, $receiptId, $selectedIds, $project) {
                $receipt = AssociateReceipt::where('tenant_id', $tenantId)
                    ->where('sales_project_id', $projectId)
                    ->lockForUpdate()
                    ->findOrFail($receiptId);

                if (! $receipt->canBeOperationallyUpdated() || $receipt->status === ReceiptStatus::PARTIALLY_PAID || $receipt->status === ReceiptStatus::PAID || (float) ($receipt->amount_paid ?? 0) > 0) {
                    throw new \RuntimeException('Este comprovante ja possui pagamento ou esta bloqueado e nao pode ser atualizado.');
                }

                $currentIds = ProductionDelivery::where('tenant_id', $tenantId)
                    ->where('associate_receipt_id', $receipt->id)
                    ->pluck('id')
                    ->map(fn ($id) => (int) $id)
                    ->unique()
                    ->values();

                $distributions = ProductionDelivery::where('tenant_id', $tenantId)
                    ->where('sales_project_id', $projectId)
                    ->where('associate_id', $receipt->associate_id)
                    ->whereNotNull('parent_delivery_id')
                    ->where('status', DeliveryStatus::APPROVED)
                    ->whereIn('id', $selectedIds)
                    ->with(['product', 'customer', 'parentDelivery'])
                    ->lockForUpdate()
                    ->get();

                if ($distributions->count() !== $selectedIds->count()) {
                    throw new \RuntimeException('Uma ou mais distribuições não pertencem a este '.mb_strtolower($this->memberTerm()).'/projeto ou não estão mais aprovadas.');
                }

                $locked = $distributions->first(fn (ProductionDelivery $distribution) => $distribution->paid
                    || $distribution->billing_status !== BillingStatus::UNBILLED
                    || $distribution->billing_receipt_id
                );
                if ($locked) {
                    throw new \RuntimeException("A distribuicao #{$locked->id} ja foi faturada, paga ou vinculada a cobranca e nao pode alterar este comprovante.");
                }

                if ($message = $this->receiptDistributionIntegrityMessage($distributions, (int) $tenantId, $projectId, (int) $receipt->associate_id, $receipt->id)) {
                    throw new \RuntimeException($message);
                }

                $beforeIds = $currentIds->map(fn ($id) => (int) $id)->values()->all();
                $sync = app(AssociateReceiptService::class)->replaceDistributions(
                    $receipt,
                    $selectedIds->all(),
                    $project
                );

                activity('associate_receipt')
                    ->performedOn($receipt)
                    ->causedBy(Auth::user())
                    ->withProperties([
                        'action' => 'add_pending_distributions',
                        'previous_delivery_ids' => $beforeIds,
                        'delivery_ids' => $selectedIds->all(),
                        'added_delivery_ids' => $sync['added'],
                        'removed_delivery_ids' => $sync['removed'],
                    ])
                    ->log('Distribuicoes do comprovante atualizadas');

                return [$receipt->fresh(), $distributions, count($sync['added']), count($sync['removed'])];
            });
        } catch (\RuntimeException $exception) {
            return response()->json(['success' => false, 'message' => $exception->getMessage()], 422);
        }

        [$receipt, $distributions, $addedCount, $removedCount] = $result;
        $associate = Associate::where('tenant_id', $tenantId)->with('user')->findOrFail($receipt->associate_id);
        $tenant = $this->currentTenant();
        $receiptData = ReceiptDataBuilder::fromDeliveries($distributions, null, $project, $receipt->fee_snapshot);
        $visibleColumns = $this->associateReceiptColumns(
            $validated['visible_columns'] ?? null,
            $project,
            $receipt->fee_snapshot,
        );
        $tableScale = $this->receiptTableScale($validated['table_scale'] ?? null, $project);
        $this->rememberReceiptPreferences($project, $visibleColumns, $tableScale);

        $pdfService = app(TemplatedPdfService::class);
        $pdf = $pdfService->generateSystemPdf('pdf.project-associate-receipt', [
            'tenant' => $tenant,
            'project' => $project,
            'associate' => $associate,
            'receipt' => $receipt,
            'summary' => $receiptData['summary'],
            'productsSummary' => $receiptData['productsSummary'],
            'productsByDate' => $receiptData['productsByDate'],
            'productTotals' => $receiptData['productTotals'],
            'hasRoundingDivergence' => $receiptData['hasRoundingDivergence'],
            'feeBreakdown' => $receiptData['feeBreakdown'],
            'feeColumns' => $receiptData['feeColumns'],
            'visible_columns' => $visibleColumns,
            'table_scale' => $tableScale,
        ], $pdfService->systemPdfOptions(
            'pdf.project-associate-receipt',
            'Comprovante de Entrega',
            $project->type,
            (int) $tenant->id,
        ));

        $safeName = Str::slug($associate->display_name ?? 'associado');
        $receiptLabel = str_replace('/', '-', $receipt->formatted_number);

        return response()->json([
            'success' => true,
            'updated' => true,
            'message' => "Comprovante {$receipt->formatted_number} atualizado: {$addedCount} adicionada(s) e {$removedCount} removida(s).",
            'receipt_id' => $receipt->id,
            'receipt_number' => $receipt->formatted_number,
            'receipt_status' => $receipt->status?->value,
            'filename' => "comprovante-{$receiptLabel}-{$safeName}-atualizado.pdf",
            'pdf' => base64_encode($pdf->output()),
        ]);
    }

    /**
     * PDF: Comprovante de entrega de um projeto filtrado por associado — com assinatura
     */
    public function regenerateReceipt(Request $request)
    {
        $projectId = (int) $request->route('project');
        $receiptId = (int) $request->route('receipt');
        $tenantId = session('tenant_id');

        if (! $tenantId) {
            return response()->json(['success' => false, 'message' => 'Sessao expirada.'], 403);
        }

        $project = SalesProject::where('tenant_id', $tenantId)->findOrFail($projectId);
        $tenant = $this->currentTenant();

        try {
            $result = DB::transaction(function () use ($tenantId, $projectId, $receiptId, $project) {
                $receipt = AssociateReceipt::where('tenant_id', $tenantId)
                    ->where('sales_project_id', $projectId)
                    ->lockForUpdate()
                    ->findOrFail($receiptId);

                if ($receipt->status !== ReceiptStatus::OBSOLETE) {
                    throw new \RuntimeException('Este comprovante nao esta obsoleto.');
                }

                if (! $receipt->canBeOperationallyUpdated()) {
                    throw new \RuntimeException('Este comprovante ja foi faturado, pago ou possui bloqueio financeiro e nao pode ser regenerado.');
                }

                $currentIds = ProductionDelivery::where('tenant_id', $tenantId)
                    ->where('associate_receipt_id', $receipt->id)
                    ->pluck('id')
                    ->merge($receipt->delivery_ids ?? [])
                    ->map(fn ($id) => (int) $id)
                    ->unique()
                    ->values();

                if ($currentIds->isEmpty()) {
                    throw new \RuntimeException('Este comprovante nao possui distribuicoes vinculadas para regenerar.');
                }

                $distributions = ProductionDelivery::where('tenant_id', $tenantId)
                    ->where('sales_project_id', $projectId)
                    ->where('associate_id', $receipt->associate_id)
                    ->whereNotNull('parent_delivery_id')
                    ->where('status', DeliveryStatus::APPROVED)
                    ->whereIn('id', $currentIds)
                    ->with(['product', 'customer', 'parentDelivery'])
                    ->lockForUpdate()
                    ->get();

                if ($distributions->count() !== $currentIds->count()) {
                    throw new \RuntimeException('Uma ou mais distribuicoes do comprovante nao estao mais validas.');
                }

                $locked = $distributions->first(fn (ProductionDelivery $distribution) => $distribution->paid
                    || $distribution->billing_status !== BillingStatus::UNBILLED
                    || $distribution->billing_receipt_id
                );
                if ($locked) {
                    throw new \RuntimeException("A distribuicao #{$locked->id} ja foi faturada ou paga. O comprovante nao pode ser regenerado.");
                }

                if ($message = $this->receiptDistributionIntegrityMessage($distributions, (int) $tenantId, $projectId, (int) $receipt->associate_id, $receipt->id)) {
                    throw new \RuntimeException($message);
                }

                app(AssociateReceiptService::class)->freezeReceipt($receipt, $distributions, $project);
                $receipt->update(['delivery_ids' => $currentIds->all()]);

                activity('associate_receipt')
                    ->performedOn($receipt)
                    ->causedBy(Auth::user())
                    ->withProperties([
                        'action' => 'regenerate_obsolete_receipt',
                        'delivery_ids' => $currentIds->all(),
                    ])
                    ->log('Comprovante obsoleto regenerado');

                return [$receipt->fresh(), $distributions];
            });
        } catch (\RuntimeException $exception) {
            return response()->json(['success' => false, 'message' => $exception->getMessage()], 422);
        }

        [$receipt, $distributions] = $result;
        $associate = Associate::where('tenant_id', $tenantId)->with('user')->findOrFail($receipt->associate_id);
        $receiptData = ReceiptDataBuilder::fromDeliveries($distributions, null, $project, $receipt->fee_snapshot);
        $visibleColumns = $this->associateReceiptColumns(
            $request->input('visible_columns'),
            $project,
            $receipt->fee_snapshot,
        );
        $tableScale = $this->receiptTableScale($request->input('table_scale'), $project);
        $this->rememberReceiptPreferences($project, $visibleColumns, $tableScale);

        $pdfService = app(TemplatedPdfService::class);
        $pdf = $pdfService->generateSystemPdf('pdf.project-associate-receipt', [
            'tenant' => $tenant,
            'project' => $project,
            'associate' => $associate,
            'receipt' => $receipt,
            'summary' => $receiptData['summary'],
            'productsSummary' => $receiptData['productsSummary'],
            'productsByDate' => $receiptData['productsByDate'],
            'productTotals' => $receiptData['productTotals'],
            'hasRoundingDivergence' => $receiptData['hasRoundingDivergence'],
            'feeBreakdown' => $receiptData['feeBreakdown'],
            'feeColumns' => $receiptData['feeColumns'],
            'visible_columns' => $visibleColumns,
            'table_scale' => $tableScale,
        ], $pdfService->systemPdfOptions(
            'pdf.project-associate-receipt',
            'Comprovante de Entrega',
            $project->type,
            (int) $tenant->id,
        ));

        $safeName = Str::slug($associate->display_name ?? 'associado');
        $receiptLabel = str_replace('/', '-', $receipt->formatted_number);

        return response()->json([
            'success' => true,
            'updated' => true,
            'message' => "Comprovante {$receipt->formatted_number} regenerado e valido novamente.",
            'receipt_id' => $receipt->id,
            'receipt_number' => $receipt->formatted_number,
            'receipt_status' => $receipt->status?->value,
            'filename' => "comprovante-{$receiptLabel}-{$safeName}-regenerado.pdf",
            'pdf' => base64_encode($pdf->output()),
        ]);
    }

    /**
     * Atualiza apenas a representação visual, sem trocar o QR, recalcular,
     * alterar pagamentos ou modificar as distribuições congeladas.
     */
    public function refreshReceiptDocument(Request $request)
    {
        $projectId = (int) $request->route('project');
        $tenantId = (int) session('tenant_id');

        abort_unless($tenantId > 0, 403);

        $receipt = AssociateReceipt::query()
            ->where('tenant_id', $tenantId)
            ->where('sales_project_id', $projectId)
            ->findOrFail((int) $request->route('receipt'));

        if (in_array($receipt->status, [ReceiptStatus::OBSOLETE, ReceiptStatus::CANCELLED], true)) {
            return response()->json([
                'success' => false,
                'message' => 'Este comprovante possui dados operacionais obsoletos. Use “Regenerar” para recalcular uma versão válida.',
            ], 422);
        }

        $identity = app(FinancialDocumentIdentityService::class)
            ->ensure($receipt, $request->user());
        app(AssociateReceiptDriveState::class)->requestVisualRefresh(
            $receipt,
            'Atualização visual solicitada manualmente pelo usuário.',
        );

        activity('associate_receipt')
            ->performedOn($receipt)
            ->causedBy($request->user())
            ->withProperties([
                'action' => 'refresh_document_version',
                'identity_id' => $identity?->id,
                'revision' => $identity?->revision,
                'verification_preserved' => true,
            ])
            ->log('Atualização visual do comprovante solicitada');

        SyncAssociateReceiptToDrive::dispatch($receipt->id)->afterCommit();

        return response()->json([
            'success' => true,
            'message' => 'A aparência foi atualizada e o código de validação foi preservado.',
            'revision' => (int) ($identity?->revision ?: 1),
            'reprint_url' => route('delivery.projects.receipt-reprint', [
                'tenant' => $request->route('tenant'),
                'project' => $projectId,
                'receipt' => $receipt->id,
                'preview' => 1,
            ]),
        ]);
    }

    public function reportProjectAssociate()
    {
        $tenantId = session('tenant_id');
        if (! $tenantId) {
            abort(403);
        }

        $tenant = $this->currentTenant();
        $projectId = request('project_id');
        $associateId = request('associate_id');

        if (! $projectId || ! $associateId) {
            return back()->with('error', 'Selecione o projeto e o associado para gerar o comprovante.');
        }

        $project = SalesProject::where('tenant_id', $tenantId)
            ->with('customer')
            ->findOrFail($projectId);

        $associate = Associate::where('tenant_id', $tenantId)
            ->with('user')
            ->findOrFail($associateId);

        $deliveries = ProductionDelivery::where('tenant_id', $tenantId)
            ->where('sales_project_id', $projectId)
            ->where('associate_id', $associateId)
            ->where('status', DeliveryStatus::APPROVED)
            ->whereNotNull('parent_delivery_id')
            ->whereNotNull('customer_id')
            ->with(['product', 'customer', 'parentDelivery'])
            ->orderBy('delivery_date')
            ->get();

        if ($deliveries->isEmpty()) {
            return back()->with('error', 'Nenhuma entrega aprovada encontrada para este associado neste projeto.');
        }

        if ($message = $this->receiptDistributionIntegrityMessage($deliveries, (int) $tenantId, (int) $projectId, (int) $associate->id)) {
            return back()->with('error', $message);
        }

        $receiptData = ReceiptDataBuilder::fromDeliveries($deliveries, null, $project);
        $visibleColumns = $this->associateReceiptColumns(null, $project);
        $tableScale = $this->receiptTableScale(null, $project);

        $svc = app(TemplatedPdfService::class);
        $pdf = $svc->generateSystemPdf('pdf.project-associate-receipt', [
            'tenant' => $tenant,
            'title' => 'Comprovante de Entrega',
            'subtitle' => $project->title,
            'generated_at' => now()->format('d/m/Y H:i'),
            'project' => $project,
            'associate' => $associate,
            'deliveries' => $deliveries,
            'summary' => $receiptData['summary'],
            'productsSummary' => $receiptData['productsSummary'],
            'productsByDate' => $receiptData['productsByDate'],
            'productTotals' => $receiptData['productTotals'],
            'hasRoundingDivergence' => $receiptData['hasRoundingDivergence'],
            'feeBreakdown' => $receiptData['feeBreakdown'],
            'feeColumns' => $receiptData['feeColumns'],
            'visible_columns' => $visibleColumns,
            'table_scale' => $tableScale,
        ], array_merge(
            $svc->systemPdfOptions('pdf.project-associate-receipt', 'Comprovante de Entrega'),
            ['paper' => 'a4', 'orientation' => 'portrait']
        ));

        $safeName = str_replace(' ', '-', mb_strtolower($associate->display_name ?? 'associado'));

        return response()->streamDownload(
            fn () => print ($pdf->output()),
            "comprovante-entrega-{$safeName}-projeto-{$project->id}.pdf",
            ['Content-Type' => 'application/pdf']
        );
    }

    /**
     * Store multiple delivery entries (batch) for the same product/associate
     */
    public function storeBatch(Request $request)
    {
        $tenantId = session('tenant_id');
        if (! $tenantId) {
            return response()->json(['success' => false, 'message' => 'Selecione uma organização primeiro.'], 403);
        }

        $validated = $request->validate([
            'sales_project_id' => 'nullable|integer',
            'project_demand_id' => 'nullable|exists:project_demands,id',
            'product_id' => 'nullable|exists:products,id',
            'associate_id' => 'required|exists:associates,id',
            'entries' => 'required|array|min:1|max:50',
            'entries.*.delivery_date' => 'required|date',
            'entries.*.quantity' => 'required|numeric|min:0.001',
            'entries.*.quality_grade' => 'nullable|string|max:50',
            'entries.*.notes' => 'nullable|string|max:1000',
        ]);

        $projectId = (int) $request->route('project');
        $project = SalesProject::where('tenant_id', $tenantId)->find($projectId);
        if (! $project) {
            return response()->json(['success' => false, 'message' => 'Projeto não encontrado.'], 404);
        }
        if (isset($validated['sales_project_id']) && (int) $validated['sales_project_id'] !== $projectId) {
            return response()->json(['success' => false, 'message' => 'O projeto informado não corresponde à rota acessada.'], 422);
        }
        if ($project->status !== ProjectStatus::ACTIVE) {
            return response()->json([
                'success' => false,
                'message' => 'O projeto precisa estar "Em Execução". Status atual: '.$project->status->getLabel(),
            ], 422);
        }
        if (empty($validated['project_demand_id']) && empty($validated['product_id'])) {
            return response()->json(['success' => false, 'message' => 'Selecione o produto a ser entregue.'], 422);
        }

        $associate = Associate::query()
            ->where('tenant_id', $tenantId)
            ->findOrFail($validated['associate_id']);
        if (! $project->isAssociateAllowed($associate->id)) {
            return response()->json([
                'success' => false,
                'message' => 'Este associado nao esta na lista de participantes ativos deste projeto.',
            ], 422);
        }

        try {
            DB::beginTransaction();

            $unitPrice = 0.0;
            $productId = null;
            $demandId = null;
            $adminFeePercent = 0.0;

            if (! empty($validated['project_demand_id'])) {
                $demand = ProjectDemand::where('tenant_id', $tenantId)
                    ->where('sales_project_id', $project->id)
                    ->findOrFail($validated['project_demand_id']);
                $unitPrice = 0.0;
                $productId = $demand->product_id;
                $demandId = $demand->id;
                $adminFeePercent = (float) ($project->admin_fee_percentage ?? 10);
            } else {
                $product = Product::where('tenant_id', $tenantId)
                    ->where('status', true)
                    ->findOrFail($validated['product_id']);
                $unitPrice = 0.0; // Preço ao associado não rastreado; preço ao cliente via PricingService
                $productId = $product->id;
                $adminFeePercent = (float) ($project->admin_fee_percentage ?? 10);
            }

            $created = [];

            if ($productId) {
                $limitService = app(AssociateProjectLimitService::class);
                $limitService->assertContext($project, $associate);
                $limitService->validateDelivery(
                    $project,
                    $associate,
                    $productId,
                    (float) collect($validated['entries'])->sum('quantity')
                );
            }

            foreach ($validated['entries'] as $entry) {
                $quantity = (float) $entry['quantity'];

                $grossValueEntry = bcmul((string) $quantity, (string) $unitPrice, 8);

                if (! isset($calculatorBatch)) {
                    $calculatorBatch = app(ProjectFinancialCalculator::class);
                }
                $finEntry = $calculatorBatch->calculate($project, $grossValueEntry);
                $adminFeeAmountEntry = $finEntry['total_fee'];
                $netValueEntry = $finEntry['net'];

                $delivery = ProductionDelivery::create([
                    'tenant_id' => $tenantId,
                    'sales_project_id' => $projectId,
                    'project_demand_id' => $demandId,
                    'associate_id' => $validated['associate_id'],
                    'product_id' => $productId,
                    'delivery_date' => $entry['delivery_date'],
                    'quantity' => $quantity,
                    'unit_price' => $unitPrice,
                    'admin_fee_amount' => $adminFeeAmountEntry,
                    'net_value' => $netValueEntry,
                    'status' => DeliveryStatus::PENDING,
                    'quality_grade' => $entry['quality_grade'] ?? null,
                    'notes' => $entry['notes'] ?? null,
                    'received_by' => Auth::id(),
                    'paid' => false,
                ]);

                $created[] = [
                    'id' => $delivery->id,
                    'date' => $entry['delivery_date'],
                    'quantity' => $quantity,
                    'net_value' => (float) $netValueEntry,
                ];
            }

            DB::commit();

            $count = count($created);

            return response()->json([
                'success' => true,
                'message' => $count.' entrega'.($count > 1 ? 's registradas' : ' registrada').' com sucesso!',
                'count' => $count,
                'deliveries' => $created,
            ]);
        } catch (ValidationException $e) {
            DB::rollBack();

            return response()->json(['success' => false, 'message' => collect($e->errors())->flatten()->first(), 'errors' => $e->errors()], 422);
        } catch (\Exception $e) {
            DB::rollBack();

            return response()->json([
                'success' => false,
                'message' => 'Erro ao registrar: '.$e->getMessage(),
            ], 500);
        }
    }

    /**
     * Reimprime o PDF de um comprovante já salvo, utilizando os delivery_ids armazenados.
     */
    public function reprintReceipt(Request $request)
    {
        $projectId = (int) $request->route('project');
        $receiptId = (int) $request->route('receipt');
        $tenantId = session('tenant_id');

        if (! $tenantId) {
            return redirect()->route('home')->with('error', 'Sessão expirada.');
        }

        $receipt = AssociateReceipt::where('tenant_id', $tenantId)
            ->where('sales_project_id', $projectId)
            ->findOrFail($receiptId);

        if (in_array($receipt->status, [ReceiptStatus::OBSOLETE, ReceiptStatus::CANCELLED], true)) {
            return redirect()->route('delivery.projects.producers', ['tenant' => $request->route('tenant'), 'project' => $projectId])
                ->with('error', 'Este comprovante esta obsoleto. Regenere o comprovante antes de imprimir uma versao valida.');
        }

        app(FinancialDocumentIdentityService::class)->ensure($receipt, $request->user());
        $receipt->unsetRelation('verificationIdentity');

        $driveState = app(AssociateReceiptDriveState::class);
        $documentRefreshed = $driveState->needsVisualRefresh(
            $receipt,
            $request->boolean('refresh_document'),
        );
        if ($documentRefreshed) {
            $driveState->requestVisualRefresh(
                $receipt,
                $request->boolean('refresh_document')
                    ? 'Atualização visual solicitada manualmente pelo usuário.'
                    : 'Atualização visual automática ao abrir o comprovante.',
            );
        }

        $project = SalesProject::where('tenant_id', $tenantId)->findOrFail($projectId);
        $associate = Associate::where('tenant_id', $tenantId)->with('user')->findOrFail($receipt->associate_id);
        $receipt->setRelation('project', $project);
        $tenant = $this->currentTenant();
        $safeName = Str::slug($associate->display_name ?? 'associado');
        $receiptLabel = str_replace('/', '-', $receipt->formatted_number);
        $filename = "comprovante-{$receiptLabel}-{$safeName}.pdf";

        if ($archivedResponse = $this->currentReceiptFromDrive($request, $receipt, $project, $filename)) {
            return $archivedResponse;
        }

        // Reimpressao deve reproduzir somente as distribuicoes vinculadas a este comprovante.
        $storedIds = collect($receipt->delivery_ids ?? [])
            ->map(fn ($id) => (int) $id)
            ->filter()
            ->unique()
            ->values()
            ->all();

        $query = ProductionDelivery::where('tenant_id', $tenantId)
            ->where('sales_project_id', $projectId)
            ->where('associate_id', $associate->id)
            ->where('status', DeliveryStatus::APPROVED)
            ->whereNotNull('parent_delivery_id')
            ->with(['product', 'customer', 'parentDelivery'])
            ->orderBy('delivery_date');

        if (! empty($storedIds)) {
            $query->whereIn('id', $storedIds);
        } else {
            $query->where('associate_receipt_id', $receipt->id);
        }

        $deliveries = $query->get();

        if ($deliveries->isEmpty()) {
            return redirect()->route('delivery.projects.producers', ['tenant' => $request->route('tenant'), 'project' => $projectId])
                ->with('error', 'Não há entregas disponíveis para reimprimir este comprovante.');
        }

        // Reimpressão é leitura de um documento já emitido. Uma distribuição já
        // faturada ou paga é válida aqui e nunca deve reutilizar regras de criação.
        if ($message = $this->receiptDistributionIntegrityMessage(
            $deliveries,
            (int) $tenantId,
            $projectId,
            (int) $associate->id,
            $receipt->id,
            false,
        )) {
            return redirect()->route('delivery.projects.producers', ['tenant' => $request->route('tenant'), 'project' => $projectId])
                ->with('error', $message);
        }

        $receiptData = ReceiptDataBuilder::fromDeliveries($deliveries, null, $project, $receipt->fee_snapshot);
        $visibleColumns = $this->associateReceiptColumns(null, $project, $receipt->fee_snapshot);
        $tableScale = $this->receiptTableScale(null, $project);

        SyncAssociateReceiptToDrive::dispatch($receipt->id)->afterCommit();

        $pdfService = app(TemplatedPdfService::class);
        $pdf = $pdfService->generateSystemPdf('pdf.project-associate-receipt', [
            'tenant' => $tenant,
            'project' => $project,
            'associate' => $associate,
            'receipt' => $receipt,
            'summary' => $receiptData['summary'],
            'productsSummary' => $receiptData['productsSummary'],
            'productsByDate' => $receiptData['productsByDate'],
            'productTotals' => $receiptData['productTotals'],
            'hasRoundingDivergence' => $receiptData['hasRoundingDivergence'],
            'feeBreakdown' => $receiptData['feeBreakdown'],
            'feeColumns' => $receiptData['feeColumns'],
            'visible_columns' => $visibleColumns,
            'table_scale' => $tableScale,
        ], $pdfService->systemPdfOptions(
            'pdf.project-associate-receipt',
            'Comprovante de Entrega',
            $project->type,
            (int) $tenant->id,
        ));

        if ($request->boolean('preview')) {
            return response($pdf->output(), 200, [
                'Content-Type' => 'application/pdf',
                'Content-Disposition' => 'inline; filename="'.$filename.'"',
                'Cache-Control' => 'no-store, private',
                'X-Content-Type-Options' => 'nosniff',
                'X-SGC-Document-Path' => $this->receiptDocumentPath($receipt, $project),
                'X-SGC-Document-Origin' => 'generated',
                'X-SGC-Document-Title' => $this->receiptDocumentTitle($receipt, $project),
                'X-SGC-Document-Refreshed' => $documentRefreshed ? '1' : '0',
            ]);
        }

        return response()->streamDownload(function () use ($pdf) {
            echo $pdf->output();
        }, $filename, [
            'Content-Type' => 'application/pdf',
            'Cache-Control' => 'no-store, private',
            'X-Content-Type-Options' => 'nosniff',
            'X-SGC-Document-Path' => $this->receiptDocumentPath($receipt, $project),
            'X-SGC-Document-Origin' => 'generated',
            'X-SGC-Document-Title' => $this->receiptDocumentTitle($receipt, $project),
            'X-SGC-Document-Refreshed' => $documentRefreshed ? '1' : '0',
        ]);
    }

    private function currentReceiptFromDrive(
        Request $request,
        AssociateReceipt $receipt,
        SalesProject $project,
        string $filename,
    ): ?Response {
        $driveState = app(AssociateReceiptDriveState::class);
        $fingerprint = $driveState->fingerprint($receipt);
        if (! $driveState->alreadyHandled($receipt, $fingerprint)) {
            return null;
        }

        $document = $driveState->document($receipt);
        $contents = $document ? app(TenantGoogleDriveService::class)->contents($document) : null;
        if (! is_string($contents) || $contents === '') {
            return null;
        }

        return response($contents, 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => ($request->boolean('preview') ? 'inline' : 'attachment').'; filename="'.$filename.'"',
            'Cache-Control' => 'no-store, private',
            'X-Content-Type-Options' => 'nosniff',
            'X-SGC-Document-Path' => $this->receiptDocumentPath($receipt, $project),
            'X-SGC-Document-Origin' => 'google_drive',
            'X-SGC-Document-Title' => $this->receiptDocumentTitle($receipt, $project),
        ]);
    }

    private function receiptDocumentPath(AssociateReceipt $receipt, SalesProject $project): string
    {
        $date = $receipt->issued_at ?: now();

        return 'Comprovantes/'.$date->format('Y/m').'/'.Str::slug($project->title ?: 'projeto-'.$project->id);
    }

    private function receiptDocumentTitle(AssociateReceipt $receipt, SalesProject $project): string
    {
        return 'Comprovante Nº '.$receipt->formatted_number.' · '.($project->title ?: 'Projeto');
    }

    /**
     * Retorna JSON com a lista de comprovantes salvos para um projeto.
     */
    public function projectReceiptsList(Request $request)
    {
        $projectId = (int) $request->route('project');
        $tenantId = session('tenant_id');

        if (! $tenantId) {
            return response()->json(['success' => false], 403);
        }

        $memberTerm = $this->memberTerm();
        $receipts = AssociateReceipt::where('tenant_id', $tenantId)
            ->where('sales_project_id', $projectId)
            ->with(['associate.user', 'project'])
            ->orderByDesc('receipt_year')
            ->orderByDesc('receipt_number')
            ->orderByDesc('issued_at')
            ->orderByDesc('id')
            ->get()
            ->map(function ($r) use ($projectId, $memberTerm) {
                $tenantSlug = request()->route('tenant') instanceof Tenant
                    ? request()->route('tenant')->slug
                    : (Tenant::find(session('tenant_id'))?->slug ?? '');

                return [
                    'id' => $r->id,
                    'number' => $r->formatted_number,
                    'associate_name' => $r->associate?->display_name ?? $memberTerm.' não identificado',
                    'issued_at' => $r->issued_at?->format('d/m/Y') ?? '—',
                    'delivery_count' => is_array($r->delivery_ids) ? count($r->delivery_ids) : '—',
                    'status' => $r->status?->value ?? 'draft',
                    'status_label' => $r->status?->getLabel() ?? 'Rascunho',
                    'refresh_url' => route('delivery.projects.receipt-document.refresh', [
                        'tenant' => $tenantSlug,
                        'project' => $projectId,
                        'receipt' => $r->id,
                    ]),
                    'reprint_url' => route('delivery.projects.receipt-reprint', [
                        'tenant' => $tenantSlug,
                        'project' => $projectId,
                        'receipt' => $r->id,
                    ]),
                ];
            });

        return response()->json(['success' => true, 'receipts' => $receipts]);
    }
}
