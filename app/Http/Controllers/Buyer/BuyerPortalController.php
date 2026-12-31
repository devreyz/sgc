<?php

namespace App\Http\Controllers\Buyer;

use App\Enums\BillingAuthorizationStatus;
use App\Enums\CustomerReceiptStatus;
use App\Enums\DocumentCategory;
use App\Enums\ProjectStatus;
use App\Http\Controllers\Controller;
use App\Models\BillingAuthorization;
use App\Models\BuyerDeliveryConference;
use App\Models\BuyerProjectLimitRequest;
use App\Models\BuyerRequest;
use App\Models\BuyerRequestItem;
use App\Models\BuyerUnitAuthorization;
use App\Models\Customer;
use App\Models\CustomerBillingReceipt;
use App\Models\Document;
use App\Models\Organization;
use App\Models\OrganizationAuthorizedEmail;
use App\Models\Product;
use App\Models\ProductionDelivery;
use App\Models\ProjectDemand;
use App\Models\SalesProject;
use App\Services\BuyerRequestFulfillmentService;
use App\Services\DocumentUploadService;
use App\Services\PricingService;
use App\Services\TenantGoogleDriveService;
use App\Services\TenantNotificationDispatcher;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\StreamedResponse;

class BuyerPortalController extends Controller
{
    public function dashboard(Request $request, BuyerRequestFulfillmentService $fulfillment)
    {
        $organization = $this->organization($request);
        $projects = $this->projectsQuery($organization)
            ->with(['buyerRequests' => fn ($query) => $query->where('organization_id', $organization->id)])
            ->get()
            ->map(function (SalesProject $project) use ($organization) {
                $requests = $project->buyerRequests->where('organization_id', $organization->id);

                return [
                    'project' => $project,
                    'requests_count' => $requests->count(),
                    'open_count' => $requests->whereIn('status', [
                        BuyerRequest::STATUS_OPEN,
                        BuyerRequest::STATUS_PARTIALLY_FULFILLED,
                    ])->count(),
                ];
            });

        $recentRequests = BuyerRequest::where('organization_id', $organization->id)
            ->where('tenant_id', $organization->tenant_id)
            ->with(['salesProject', 'customer', 'items.product'])
            ->latest()
            ->limit(6)
            ->get();

        $billingsQuery = $this->billingsQuery($organization);
        $recentBillings = (clone $billingsQuery)
            ->with([
                'project:id,title,code,receipt_numbering_scope,receipt_number_format,receipt_project_reference',
                'customer:id,name,trade_name',
                'latestAuthorizationRound',
            ])
            ->orderByDesc('issued_at')
            ->orderByDesc('id')
            ->limit(5)
            ->get();

        $billingStats = [
            'count' => (clone $billingsQuery)->count(),
            'total_net' => (float) (clone $billingsQuery)->sum('total_net'),
            'total_paid' => (float) (clone $billingsQuery)->sum('amount_paid'),
        ];

        $pendingAuthorizations = Schema::hasTable('billing_authorizations')
            ? BillingAuthorization::withoutGlobalScopes()
                ->where('tenant_id', $organization->tenant_id)
                ->where('organization_id', $organization->id)
                ->where('status', BillingAuthorizationStatus::SENT->value)
                ->with(['receipt:id,tenant_id,sales_project_id,receipt_year,receipt_number,receipt_label,tenant_receipt_year,tenant_receipt_number,project_receipt_year,project_receipt_number,total_net',
                    'receipt.project:id,tenant_id,title,code,receipt_numbering_scope,receipt_number_format,receipt_project_reference'])
                ->latest('sent_at')
                ->limit(3)
                ->get()
            : collect();

        $pendingAuthorizationsCount = Schema::hasTable('billing_authorizations')
            ? BillingAuthorization::withoutGlobalScopes()
                ->where('tenant_id', $organization->tenant_id)
                ->where('organization_id', $organization->id)
                ->where('status', BillingAuthorizationStatus::SENT->value)
                ->count()
            : 0;

        $pendingLimitRequestsCount = Schema::hasTable('buyer_project_limit_requests')
            ? BuyerProjectLimitRequest::withoutGlobalScopes()
                ->where('tenant_id', $organization->tenant_id)
                ->where('organization_id', $organization->id)
                ->where('status', BuyerProjectLimitRequest::STATUS_PENDING)
                ->count()
            : 0;

        $unreadNotificationsCount = $this->notificationsQuery($request, $organization)
            ->whereNull('read_at')
            ->count();

        $recentNotifications = $this->notificationsQuery($request, $organization)
            ->latest()
            ->limit(4)
            ->get();

        return view('buyer.dashboard', compact(
            'organization',
            'projects',
            'recentRequests',
            'recentBillings',
            'billingStats',
            'pendingAuthorizations',
            'pendingAuthorizationsCount',
            'pendingLimitRequestsCount',
            'unreadNotificationsCount',
            'recentNotifications'
        ));
    }

    public function projects(Request $request)
    {
        $organization = $this->organization($request);
        $search = trim($request->string('q')->toString());

        $projects = $this->projectsQuery($organization)
            ->when($search !== '', fn ($q) => $q->where(fn ($sub) => $sub
                ->where('title', 'like', '%'.$search.'%')
                ->orWhere('code', 'like', '%'.$search.'%')))
            ->withCount(['buyerRequests' => fn ($query) => $query->where('organization_id', $organization->id)])
            ->paginate(12)
            ->withQueryString();

        return view('buyer.projects', compact('organization', 'projects', 'search'));
    }

    public function showProject(Request $request, BuyerRequestFulfillmentService $fulfillment)
    {
        $project = $this->resolveProject($request, $request->route('project'));
        $organization = $this->authorizeProject($request, $project);
        $customers = $this->projectCustomers($project, $organization);

        $buyerRequests = BuyerRequest::where('sales_project_id', $project->id)
            ->where('organization_id', $organization->id)
            ->with(['customer', 'items.product'])
            ->latest()
            ->get()
            ->each(fn (BuyerRequest $buyerRequest) => $fulfillment->updateStatus($buyerRequest));

        $reportRows = $fulfillment->organizationReport($project, $organization);
        $limitEnabled = $fulfillment->limitIsEnabled($project, $organization);

        $projectBillings = $this->billingsQuery($organization)
            ->where(function ($query) use ($project) {
                $query->where('sales_project_id', $project->id);
                if (Schema::hasTable('customer_billing_receipt_projects')) {
                    $query->orWhereHas('projects', fn ($sub) => $sub->where('sales_projects.id', $project->id));
                }
            })
            ->with('customer:id,name,trade_name')
            ->orderByDesc('issued_at')
            ->orderByDesc('id')
            ->limit(10)
            ->get();

        $pivot = DB::table('sales_project_organizations')
            ->where('sales_project_id', $project->id)
            ->where('organization_id', $organization->id)
            ->first();

        $canProposeLimits = Schema::hasColumn('sales_project_organizations', 'allow_buyer_limit_config')
            && (bool) ($pivot?->allow_buyer_limit_config ?? false)
            && ($request->attributes->get('buyer_access') instanceof OrganizationAuthorizedEmail);

        $limitRequests = Schema::hasTable('buyer_project_limit_requests')
            ? BuyerProjectLimitRequest::withoutGlobalScopes()
                ->where('tenant_id', $organization->tenant_id)
                ->where('sales_project_id', $project->id)
                ->where('organization_id', $organization->id)
                ->with(['requester:id,name', 'reviewer:id,name'])
                ->latest()
                ->limit(10)
                ->get()
            : collect();

        $customerIds = $customers->pluck('id')->all();
        $projectDemands = ProjectDemand::where('sales_project_id', $project->id)
            ->where(function ($q) use ($customerIds) {
                $q->whereNull('customer_id');
                if (! empty($customerIds)) {
                    $q->orWhereIn('customer_id', $customerIds);
                }
            })
            ->with(['product:id,name,unit', 'customer:id,name,trade_name'])
            ->get();

        $canManageUnits = ($request->attributes->get('buyer_access') instanceof OrganizationAuthorizedEmail)
            || ($request->user()?->isTenantAdmin((int) $organization->tenant_id) ?? false);

        $unitAuthorizations = Schema::hasTable('buyer_unit_authorizations')
            ? BuyerUnitAuthorization::withoutGlobalScopes()
                ->where('tenant_id', $organization->tenant_id)
                ->where('organization_id', $organization->id)
                ->where(function ($q) use ($project): void {
                    $q->whereNull('sales_project_id')->orWhere('sales_project_id', $project->id);
                })
                ->where('active', true)
                ->with('customer:id,name,trade_name')
                ->latest()
                ->get()
            : collect();

        $deliveryConferences = Schema::hasTable('buyer_delivery_conferences')
            ? BuyerDeliveryConference::withoutGlobalScopes()
                ->where('tenant_id', $organization->tenant_id)
                ->where('organization_id', $organization->id)
                ->where('sales_project_id', $project->id)
                ->with(['customer:id,name,trade_name', 'reviewer:id,name'])
                ->latest()
                ->limit(15)
                ->get()
            : collect();

        return view('buyer.project-show', compact(
            'organization',
            'project',
            'customers',
            'buyerRequests',
            'reportRows',
            'limitEnabled',
            'projectBillings',
            'canProposeLimits',
            'limitRequests',
            'projectDemands',
            'canManageUnits',
            'unitAuthorizations',
            'deliveryConferences'
        ));
    }

    public function storeLimitRequest(Request $request, TenantNotificationDispatcher $dispatcher)
    {
        $project = $this->resolveProject($request, $request->route('project'));
        $organization = $this->authorizeProject($request, $project);

        $access = $request->attributes->get('buyer_access');
        abort_unless($access instanceof OrganizationAuthorizedEmail, 403, 'Apenas representantes autorizados da organização compradora podem enviar propostas.');

        $pivot = DB::table('sales_project_organizations')
            ->where('sales_project_id', $project->id)
            ->where('organization_id', $organization->id)
            ->first();

        abort_unless(
            Schema::hasColumn('sales_project_organizations', 'allow_buyer_limit_config') && (bool) ($pivot?->allow_buyer_limit_config ?? false),
            403,
            'A organização ainda não autorizou a configuração de limites para este projeto.'
        );

        $validated = $request->validate([
            'proposed_enforce_request_limits' => ['nullable', 'boolean'],
            'proposed_financial_limit' => ['nullable', 'numeric', 'min:0', 'max:999999999.99'],
            'justification' => ['required', 'string', 'min:5', 'max:1500'],
            'items' => ['nullable', 'array', 'max:100'],
            'items.*.demand_id' => ['required_with:items.*.quantity', 'integer'],
            'items.*.quantity' => ['nullable', 'numeric', 'min:0', 'max:9999999.999'],
        ]);

        $customerIds = $this->projectCustomers($project, $organization)->pluck('id')->all();
        $proposedItems = collect($validated['items'] ?? [])
            ->filter(fn (array $item) => isset($item['quantity']) && $item['quantity'] !== '' && $item['quantity'] !== null)
            ->map(function (array $item) use ($project, $customerIds) {
                $demand = ProjectDemand::where('sales_project_id', $project->id)
                    ->where(function ($q) use ($customerIds) {
                        $q->whereNull('customer_id');
                        if (! empty($customerIds)) {
                            $q->orWhereIn('customer_id', $customerIds);
                        }
                    })
                    ->with(['product:id,name,unit', 'customer:id,name,trade_name'])
                    ->find($item['demand_id']);

                if (! $demand) {
                    return null;
                }

                return [
                    'demand_id' => (int) $demand->id,
                    'product_id' => (int) $demand->product_id,
                    'product_name' => $demand->product?->name ?? 'Produto',
                    'unit' => $demand->product?->unit ?? 'un',
                    'customer_id' => $demand->customer_id ? (int) $demand->customer_id : null,
                    'customer_name' => $demand->customer?->trade_name ?: ($demand->customer?->name ?: 'Todas as unidades'),
                    'current_quantity' => (float) $demand->target_quantity,
                    'proposed_quantity' => round((float) $item['quantity'], 3),
                ];
            })
            ->filter()
            ->values()
            ->all();

        $limitRequest = BuyerProjectLimitRequest::create([
            'tenant_id' => (int) $project->tenant_id,
            'sales_project_id' => (int) $project->id,
            'organization_id' => (int) $organization->id,
            'requested_by' => Auth::id(),
            'status' => BuyerProjectLimitRequest::STATUS_PENDING,
            'proposed_enforce_request_limits' => array_key_exists('proposed_enforce_request_limits', $validated)
                ? (bool) $validated['proposed_enforce_request_limits']
                : null,
            'proposed_financial_limit' => $validated['proposed_financial_limit'] ?? null,
            'proposed_items' => $proposedItems,
            'current_snapshot' => [
                'enforce_request_limits' => (bool) ($pivot?->enforce_request_limits ?? false),
                'project_total_value' => $project->total_value !== null ? (float) $project->total_value : null,
            ],
            'justification' => $validated['justification'],
        ]);

        try {
            $dispatcher->dispatchToConfiguredRoles('buyer.limit_request.created', (int) $project->tenant_id, [
                'title' => 'Nova proposta de limites',
                'body' => "{$organization->name} propôs ajuste de limites no projeto {$project->title}.",
                'url' => route('delivery.buyer-limit-requests.index', ['tenant' => $request->route('tenant')], false),
                'entity_type' => 'buyer_project_limit_request',
                'entity_id' => $limitRequest->id,
            ]);
        } catch (\Throwable $e) {
            Log::warning('Failed to dispatch buyer limit request notification', ['error' => $e->getMessage()]);
        }

        activity()
            ->performedOn($limitRequest)
            ->causedBy(Auth::user())
            ->withProperties(['tenant_id' => $project->tenant_id, 'organization_id' => $organization->id])
            ->log('Proposta de ajuste de limites enviada pela organização compradora');

        return back()->with('success', 'Proposta de limites enviada para aprovação da organização.');
    }

    public function createRequest(Request $request, PricingService $pricingService, BuyerRequestFulfillmentService $fulfillment)
    {
        $project = $this->resolveProject($request, $request->route('project'));
        $organization = $this->authorizeProject($request, $project);
        $customers = $this->projectCustomers($project, $organization);

        $productsByCustomer = $customers->mapWithKeys(function (Customer $customer) use ($project, $organization, $pricingService, $fulfillment) {
            $products = $this->availableProductsForCustomer($project, $customer)
                ->map(function (Product $product) use ($project, $customer, $organization, $pricingService, $fulfillment) {
                    $price = $pricingService->resolvePrice($product, $customer, $project);
                    $requested = $fulfillment->requestedQuantity((int) $project->tenant_id, (int) $project->id, (int) $organization->id, (int) $product->id, (int) $customer->id);
                    $distributed = $fulfillment->distributedQuantity((int) $project->tenant_id, (int) $project->id, (int) $organization->id, (int) $product->id, (int) $customer->id);

                    return [
                        'id' => $product->id,
                        'name' => $product->name,
                        'unit' => $product->unit,
                        'ncm' => $product->ncm,
                        'icon_url' => $product->icon_url,
                        'unit_price' => (float) ($price['sale_price'] ?? 0),
                        'requested_so_far' => $requested,
                        'distributed_so_far' => $distributed,
                    ];
                })
                ->values();

            return [$customer->id => $products];
        });

        return view('buyer.request-create', compact('organization', 'project', 'customers', 'productsByCustomer'));
    }

    public function storeRequest(Request $request, PricingService $pricingService, TenantNotificationDispatcher $dispatcher)
    {
        $project = $this->resolveProject($request, $request->route('project'));
        $organization = $this->authorizeProject($request, $project);
        $customers = $this->projectCustomers($project, $organization);
        $customerIds = $customers->pluck('id')->all();

        $validated = $request->validate([
            'customer_id' => ['nullable', 'integer', 'in:'.implode(',', $customerIds)],
            'reference_date' => ['nullable', 'date'],
            'notes' => ['nullable', 'string', 'max:2000'],
            'items' => ['required', 'array', 'min:1', 'max:40'],
            'items.*.customer_id' => ['nullable', 'integer', 'in:'.implode(',', $customerIds)],
            'items.*.product_id' => ['required', 'integer'],
            'items.*.quantity' => ['required', 'numeric', 'min:0.001'],
            'items.*.notes' => ['nullable', 'string', 'max:500'],
        ]);

        $tenantId = (int) $project->tenant_id;

        $buyerRequest = DB::transaction(function () use ($validated, $project, $organization, $pricingService, $tenantId) {
            $buyerRequest = BuyerRequest::create([
                'tenant_id' => $tenantId,
                'sales_project_id' => $project->id,
                'organization_id' => $organization->id,
                'customer_id' => $validated['customer_id'] ?? null,
                'created_by' => Auth::id(),
                'reference_date' => $validated['reference_date'] ?? null,
                'notes' => $validated['notes'] ?? null,
                'submitted_at' => now(),
            ]);

            foreach ($validated['items'] as $line) {
                $customerId = $line['customer_id'] ?? $buyerRequest->customer_id;
                $customer = Customer::where('tenant_id', $tenantId)
                    ->where('organization_id', $organization->id)
                    ->findOrFail($customerId);
                $product = Product::where('tenant_id', $tenantId)->active()->findOrFail($line['product_id']);

                if (! $this->productIsAvailableForCustomer($project, $customer, $product)) {
                    throw ValidationException::withMessages([
                        'items' => 'O produto "'.$product->name.'" não está disponível para '.$customer->name.' neste projeto.',
                    ]);
                }

                $price = $pricingService->resolvePrice($product, $customer, $project);
                if ($price['source'] === 'unpriced' || bccomp((string) $price['sale_price'], '0', 4) === 0) {
                    throw ValidationException::withMessages([
                        'items' => 'O produto "'.$product->name.'" não tem preço configurado para '.$customer->name.'.',
                    ]);
                }

                BuyerRequestItem::create([
                    'tenant_id' => $tenantId,
                    'buyer_request_id' => $buyerRequest->id,
                    'customer_id' => $customer->id,
                    'product_id' => $product->id,
                    'requested_quantity' => $line['quantity'],
                    'unit_price_snapshot' => $price['sale_price'],
                    'price_table_id' => $price['price_table_id'],
                    'price_source' => $price['source'],
                    'notes' => $line['notes'] ?? null,
                ]);
            }

            activity()
                ->performedOn($buyerRequest)
                ->causedBy(Auth::user())
                ->withProperties(['tenant_id' => $tenantId, 'organization_id' => $organization->id])
                ->log('Solicitação criada no portal da organização compradora');

            return $buyerRequest;
        });

        try {
            $dispatcher->dispatchToConfiguredRoles('buyer_request.created', $tenantId, [
                'title' => 'Novo pedido recebido',
                'body' => "{$organization->name} enviou o pedido #{$buyerRequest->id} no projeto {$project->title}.",
                'url' => route('delivery.projects.show', ['tenant' => $request->route('tenant'), 'project' => $project->id], false),
                'entity_type' => 'buyer_request',
                'entity_id' => $buyerRequest->id,
            ]);
        } catch (\Throwable $e) {
            Log::warning('Failed to dispatch buyer request notification', ['error' => $e->getMessage()]);
        }

        return redirect()
            ->route('buyer.requests.show', ['tenant' => $request->route('tenant'), 'buyerRequest' => $buyerRequest])
            ->with('success', 'Solicitação enviada com sucesso.');
    }

    public function showRequest(Request $request, BuyerRequestFulfillmentService $fulfillment)
    {
        $buyerRequest = $this->resolveBuyerRequest($request, $request->route('buyerRequest'));
        $organization = $this->organization($request);

        if ((int) $buyerRequest->tenant_id !== (int) $organization->tenant_id || (int) $buyerRequest->organization_id !== (int) $organization->id) {
            abort(404);
        }

        $this->authorizeProject($request, $buyerRequest->salesProject);
        $buyerRequest->load(['salesProject', 'customer', 'items.product', 'items.customer']);
        $buyerRequest = $fulfillment->updateStatus($buyerRequest);
        $summary = $fulfillment->summaryForRequest($buyerRequest);

        return view('buyer.request-show', compact('organization', 'buyerRequest', 'summary'));
    }

    public function billings(Request $request)
    {
        $organization = $this->organization($request);
        $statusFilter = trim($request->string('status')->toString());
        $projectFilter = $request->integer('project_id');
        $search = trim($request->string('q')->toString());

        $baseQuery = $this->billingsQuery($organization);
        $stats = [
            'count' => (clone $baseQuery)->count(),
            'total_net' => (float) (clone $baseQuery)->sum('total_net'),
            'total_paid' => (float) (clone $baseQuery)->sum('amount_paid'),
            'total_open' => max(0, (float) (clone $baseQuery)->sum('total_net') - (float) (clone $baseQuery)->sum('amount_paid')),
        ];

        $billings = (clone $baseQuery)
            ->when($statusFilter !== '', fn ($q) => $q->where('status', $statusFilter))
            ->when($projectFilter > 0, fn ($q) => $q->where('sales_project_id', $projectFilter))
            ->when($search !== '', function ($q) use ($search) {
                $q->where(function ($sub) use ($search) {
                    $sub->where('receipt_label', 'like', '%'.$search.'%')
                        ->orWhere('receipt_number', 'like', '%'.$search.'%')
                        ->orWhereHas('project', fn ($p) => $p->where('title', 'like', '%'.$search.'%'));
                });
            })
            ->with([
                'project:id,title,code,receipt_numbering_scope,receipt_number_format,receipt_project_reference',
                'customer:id,name,trade_name',
                'latestAuthorizationRound',
            ])
            ->withCount(['billingDistributions', 'documents'])
            ->orderByDesc('issued_at')
            ->orderByDesc('id')
            ->paginate(15)
            ->withQueryString();

        $projects = $this->projectsQuery($organization)->get(['id', 'title']);

        return view('buyer.billings.index', compact('organization', 'billings', 'stats', 'projects', 'statusFilter', 'projectFilter', 'search'));
    }

    public function showBilling(Request $request)
    {
        $organization = $this->organization($request);
        $receipt = $this->billingsQuery($organization)
            ->with([
                'project:id,title,code,receipt_numbering_scope,receipt_number_format,receipt_project_reference',
                'customer:id,name,trade_name',
                'organization:id,name,short_name',
                'payments',
                'verificationIdentity',
            ])
            ->findOrFail((int) $request->route('receipt'));

        $deliveryIds = collect($receipt->delivery_ids ?? [])
            ->map(fn ($id): int => (int) $id)
            ->filter()
            ->unique()
            ->values();

        $distributionBaseQuery = fn () => ProductionDelivery::withoutGlobalScopes()
            ->where('tenant_id', $organization->tenant_id)
            ->whereNull('deleted_at')
            ->with([
                'product' => fn ($q) => $q->withoutGlobalScopes()->select(['id', 'tenant_id', 'name', 'unit', 'ncm']),
                'customer' => fn ($q) => $q->withoutGlobalScopes()->select(['id', 'tenant_id', 'name', 'trade_name']),
            ])
            ->orderBy('delivery_date')
            ->orderBy('id');

        if ($receipt->status === CustomerReceiptStatus::DRAFT && $deliveryIds->isNotEmpty()) {
            $distributions = $distributionBaseQuery()->whereIn('id', $deliveryIds->all())->get();
        } else {
            $distributions = $distributionBaseQuery()->where('billing_receipt_id', $receipt->id)->get();
            if ($distributions->isEmpty() && $deliveryIds->isNotEmpty()) {
                $distributions = $distributionBaseQuery()->whereIn('id', $deliveryIds->all())->get();
            }
        }

        $frozenLines = collect($receipt->documentLines());
        $consolidatedLines = $frozenLines->isNotEmpty()
            ? $frozenLines->map(fn (array $line): array => [
                'product' => (string) ($line['product'] ?? 'Produto não identificado'),
                'unit' => (string) ($line['unit'] ?? 'un'),
                'quantity' => (float) ($line['quantity'] ?? 0),
                'unit_price' => (float) ($line['unit_price'] ?? 0),
                'document_gross' => (float) ($line['document_gross'] ?? ((float) ($line['quantity'] ?? 0) * (float) ($line['unit_price'] ?? 0))),
                'document_amount' => (float) ($line['document_amount'] ?? ($line['document_gross'] ?? 0)),
                'count' => count($line['distribution_ids'] ?? []),
            ])->values()
            : $distributions->groupBy(fn (ProductionDelivery $d): string => $d->product_id.'|'.number_format((float) $d->unit_price, 4, '.', ''))
                ->map(function ($group): array {
                    $first = $group->first();
                    $qty = (float) $group->sum('quantity');
                    $price = (float) $first->unit_price;
                    $gross = (float) $group->sum(fn (ProductionDelivery $d): float => (float) ($d->gross_value ?: ((float) $d->quantity * (float) $d->unit_price)));

                    return [
                        'product' => (string) ($first->product?->name ?? 'Produto não identificado'),
                        'unit' => (string) ($first->product?->unit ?? 'un'),
                        'quantity' => $qty,
                        'unit_price' => $price,
                        'document_gross' => $gross,
                        'document_amount' => $gross,
                        'count' => $group->count(),
                    ];
                })->values();

        $fees = collect(data_get($receipt->fee_snapshot, 'fees', []));

        $documents = Document::withoutGlobalScopes()
            ->where('tenant_id', $organization->tenant_id)
            ->where('documentable_type', CustomerBillingReceipt::class)
            ->where('documentable_id', $receipt->id)
            ->with('uploader:id,name')
            ->latest('document_date')
            ->latest('id')
            ->get();

        $authorizations = Schema::hasTable('billing_authorizations')
            ? BillingAuthorization::withoutGlobalScopes()
                ->where('tenant_id', $organization->tenant_id)
                ->where('organization_id', $organization->id)
                ->where('customer_billing_receipt_id', $receipt->id)
                ->latest('sequence')
                ->get()
            : collect();

        $latestAuthorization = $authorizations->first();
        $pendingAuthorization = $authorizations->firstWhere('status', BillingAuthorizationStatus::SENT);

        $canUploadDocuments = ($request->attributes->get('buyer_access') instanceof OrganizationAuthorizedEmail)
            || ($request->user()?->isTenantAdmin((int) $organization->tenant_id) ?? false)
            || (bool) $request->user()?->can('view_accounting_processes');
        $canManageAccounting = (bool) $request->user()?->can('view_accounting_processes');
        $canManageUnits = ($request->attributes->get('buyer_access') instanceof OrganizationAuthorizedEmail)
            || ($request->user()?->isTenantAdmin((int) $organization->tenant_id) ?? false);

        $totalsByUnit = $consolidatedLines
            ->groupBy(fn (array $line): string => mb_strtolower(trim($line['unit'] ?: 'un')))
            ->map(fn ($group, string $unit): array => [
                'unit' => $unit,
                'quantity' => round((float) $group->sum('quantity'), 3),
            ])
            ->values();

        $byCustomer = $distributions
            ->groupBy(fn (ProductionDelivery $d): int => (int) ($d->customer_id ?: 0))
            ->map(function ($group): array {
                $first = $group->first();
                $customerName = $first->customer?->trade_name ?: ($first->customer?->name ?: 'Unidade não informada');
                $products = $group->groupBy(fn (ProductionDelivery $d): string => $d->product_id.'|'.number_format((float) $d->unit_price, 4, '.', ''))
                    ->map(function ($pg): array {
                        $pf = $pg->first();
                        $gross = (float) $pg->sum(fn (ProductionDelivery $d): float => (float) ($d->gross_value ?: ((float) $d->quantity * (float) $d->unit_price)));

                        return [
                            'product_id' => (int) $pf->product_id,
                            'product' => (string) ($pf->product?->name ?? 'Produto não identificado'),
                            'unit' => (string) ($pf->product?->unit ?? 'un'),
                            'quantity' => round((float) $pg->sum('quantity'), 3),
                            'unit_price' => (float) $pf->unit_price,
                            'gross' => $gross,
                            'count' => $pg->count(),
                        ];
                    })->sortBy('product')->values();

                return [
                    'customer_id' => (int) ($first->customer_id ?: 0),
                    'customer_name' => $customerName,
                    'deliveries_count' => $group->count(),
                    'products_count' => $products->count(),
                    'total_gross' => (float) $products->sum('gross'),
                    'products' => $products,
                    'deliveries' => $group->values(),
                ];
            })
            ->sortBy('customer_name')
            ->values();

        $orgCustomers = Customer::withoutGlobalScopes()
            ->where('tenant_id', $organization->tenant_id)
            ->where('organization_id', $organization->id)
            ->where('status', true)
            ->orderBy('name')
            ->get(['id', 'name', 'trade_name']);

        $unitAuthorizations = Schema::hasTable('buyer_unit_authorizations')
            ? BuyerUnitAuthorization::withoutGlobalScopes()
                ->where('tenant_id', $organization->tenant_id)
                ->where('organization_id', $organization->id)
                ->where(function ($q) use ($receipt): void {
                    $q->whereNull('sales_project_id');
                    if ($receipt->sales_project_id) {
                        $q->orWhere('sales_project_id', $receipt->sales_project_id);
                    }
                })
                ->where('active', true)
                ->with('customer:id,name,trade_name')
                ->latest()
                ->get()
            : collect();

        $deliveryConferences = Schema::hasTable('buyer_delivery_conferences')
            ? BuyerDeliveryConference::withoutGlobalScopes()
                ->where('tenant_id', $organization->tenant_id)
                ->where('organization_id', $organization->id)
                ->where('customer_billing_receipt_id', $receipt->id)
                ->with(['customer:id,name,trade_name', 'reviewer:id,name'])
                ->latest()
                ->get()
            : collect();

        $verificationUrl = $receipt->status !== CustomerReceiptStatus::DRAFT && $receipt->verificationIdentity
            ? route('financial-documents.show', $receipt->verificationIdentity->public_id)
            : null;

        return view('buyer.billings.show', compact(
            'organization',
            'receipt',
            'distributions',
            'consolidatedLines',
            'totalsByUnit',
            'byCustomer',
            'orgCustomers',
            'unitAuthorizations',
            'deliveryConferences',
            'fees',
            'documents',
            'authorizations',
            'latestAuthorization',
            'pendingAuthorization',
            'canUploadDocuments',
            'canManageUnits',
            'canManageAccounting',
            'verificationUrl'
        ));
    }

    public function storeUnitAuthorization(Request $request)
    {
        $organization = $this->organization($request);
        $canManage = ($request->attributes->get('buyer_access') instanceof OrganizationAuthorizedEmail)
            || ($request->user()?->isTenantAdmin((int) $organization->tenant_id) ?? false);
        abort_unless($canManage, 403, 'Sem permissão para autorizar unidades recebedoras.');
        abort_unless(Schema::hasTable('buyer_unit_authorizations'), 503, 'Atualize as migrations do banco.');

        $validated = $request->validate([
            'customer_id' => ['required', 'integer'],
            'sales_project_id' => ['nullable', 'integer'],
            'authorized_name' => ['required', 'string', 'max:160'],
            'authorized_email' => ['nullable', 'email:rfc', 'max:190'],
            'can_record_deliveries' => ['nullable', 'boolean'],
            'can_request_conference' => ['nullable', 'boolean'],
        ]);

        $customer = Customer::withoutGlobalScopes()
            ->where('tenant_id', $organization->tenant_id)
            ->where('organization_id', $organization->id)
            ->findOrFail((int) $validated['customer_id']);

        $projectId = null;
        if (! empty($validated['sales_project_id'])) {
            $projectId = SalesProject::withoutGlobalScopes()
                ->where('tenant_id', $organization->tenant_id)
                ->whereKey((int) $validated['sales_project_id'])
                ->value('id');
        }

        $authorization = BuyerUnitAuthorization::create([
            'tenant_id' => $organization->tenant_id,
            'organization_id' => $organization->id,
            'sales_project_id' => $projectId,
            'customer_id' => $customer->id,
            'authorized_name' => trim($validated['authorized_name']),
            'authorized_email' => filled($validated['authorized_email'] ?? null) ? mb_strtolower(trim($validated['authorized_email'])) : null,
            'token' => bin2hex(random_bytes(24)),
            'can_record_deliveries' => $request->boolean('can_record_deliveries', true),
            'can_request_conference' => $request->boolean('can_request_conference', true),
            'active' => true,
            'authorized_by' => Auth::id(),
        ]);

        activity()
            ->performedOn($authorization)
            ->causedBy(Auth::user())
            ->withProperties(['tenant_id' => $organization->tenant_id, 'customer_id' => $customer->id])
            ->log('Unidade recebedora autorizada a registrar e conferir entregas');

        $url = route('buyer.unit-checkin.show', [
            'tenant' => $request->route('tenant'),
            'token' => $authorization->token,
        ]);

        return back()
            ->with('success', 'Unidade recebedora autorizada! Copie e compartilhe o link gerado.')
            ->with('unit_checkin_url', $url);
    }

    public function revokeUnitAuthorization(Request $request)
    {
        $organization = $this->organization($request);
        $canManage = ($request->attributes->get('buyer_access') instanceof OrganizationAuthorizedEmail)
            || ($request->user()?->isTenantAdmin((int) $organization->tenant_id) ?? false);
        abort_unless($canManage, 403, 'Sem permissão para revogar autorizações.');
        abort_unless(Schema::hasTable('buyer_unit_authorizations'), 503);

        $authorization = BuyerUnitAuthorization::withoutGlobalScopes()
            ->where('tenant_id', $organization->tenant_id)
            ->where('organization_id', $organization->id)
            ->findOrFail((int) $request->route('unitAuthorization'));

        $authorization->forceFill([
            'active' => false,
            'revoked_at' => now(),
        ])->save();

        activity()
            ->performedOn($authorization)
            ->causedBy(Auth::user())
            ->withProperties(['tenant_id' => $organization->tenant_id])
            ->log('Autorização de unidade recebedora revogada');

        return back()->with('success', 'Acesso da unidade recebedora revogado.');
    }

    public function storeDeliveryConference(Request $request, TenantNotificationDispatcher $dispatcher)
    {
        $organization = $this->organization($request);
        $canSubmit = ($request->attributes->get('buyer_access') instanceof OrganizationAuthorizedEmail)
            || ($request->user()?->isTenantAdmin((int) $organization->tenant_id) ?? false)
            || (bool) $request->user()?->can('view_accounting_processes');
        abort_unless($canSubmit, 403, 'Sem permissão para enviar conferências de entrega.');
        abort_unless(Schema::hasTable('buyer_delivery_conferences'), 503, 'Atualize as migrations do banco.');

        $validated = $request->validate([
            'customer_id' => ['required', 'integer'],
            'sales_project_id' => ['nullable', 'integer'],
            'customer_billing_receipt_id' => ['nullable', 'integer'],
            'kind' => ['required', 'in:delivery_report,conference_request,correction_request'],
            'delivery_date' => ['nullable', 'date'],
            'notes' => ['nullable', 'string', 'max:2000'],
            'items' => ['nullable', 'array', 'max:120'],
            'items.*.product_id' => ['nullable', 'integer'],
            'items.*.product_name' => ['required_with:items.*.received_quantity', 'string', 'max:180'],
            'items.*.unit' => ['nullable', 'string', 'max:30'],
            'items.*.expected_quantity' => ['nullable', 'numeric', 'min:0', 'max:9999999.999'],
            'items.*.received_quantity' => ['nullable', 'numeric', 'min:0', 'max:9999999.999'],
            'items.*.note' => ['nullable', 'string', 'max:300'],
        ]);

        $customer = Customer::withoutGlobalScopes()
            ->where('tenant_id', $organization->tenant_id)
            ->where('organization_id', $organization->id)
            ->findOrFail((int) $validated['customer_id']);

        $receipt = null;
        if (! empty($validated['customer_billing_receipt_id'])) {
            $receipt = $this->billingsQuery($organization)->find((int) $validated['customer_billing_receipt_id']);
        }

        $items = collect($validated['items'] ?? [])
            ->filter(fn (array $item): bool => isset($item['received_quantity']) && $item['received_quantity'] !== '' && $item['received_quantity'] !== null)
            ->map(function (array $item): array {
                $expected = round((float) ($item['expected_quantity'] ?? 0), 3);
                $received = round((float) $item['received_quantity'], 3);

                return [
                    'product_id' => ! empty($item['product_id']) ? (int) $item['product_id'] : null,
                    'product_name' => trim((string) ($item['product_name'] ?? 'Produto')),
                    'unit' => trim((string) ($item['unit'] ?? 'un')) ?: 'un',
                    'expected_quantity' => $expected,
                    'received_quantity' => $received,
                    'difference' => round($received - $expected, 3),
                    'note' => trim((string) ($item['note'] ?? '')),
                ];
            })
            ->values()
            ->all();

        if ($items === [] && trim((string) ($validated['notes'] ?? '')) === '') {
            return back()->withErrors([
                'conference' => 'Informe a quantidade recebida de ao menos um produto ou escreva uma observação.',
            ]);
        }

        $conference = BuyerDeliveryConference::create([
            'tenant_id' => $organization->tenant_id,
            'organization_id' => $organization->id,
            'sales_project_id' => $receipt?->sales_project_id ?: (! empty($validated['sales_project_id']) ? (int) $validated['sales_project_id'] : null),
            'customer_id' => $customer->id,
            'customer_billing_receipt_id' => $receipt?->id,
            'kind' => $validated['kind'],
            'status' => BuyerDeliveryConference::STATUS_PENDING,
            'delivery_date' => $validated['delivery_date'] ?? now()->toDateString(),
            'submitted_by_user_id' => Auth::id(),
            'submitted_by_name' => (string) (Auth::user()?->name ?: $organization->name),
            'items' => $items,
            'notes' => trim((string) ($validated['notes'] ?? '')) ?: null,
        ]);

        activity()
            ->performedOn($conference)
            ->causedBy(Auth::user())
            ->withProperties(['tenant_id' => $organization->tenant_id, 'receipt_id' => $receipt?->id, 'customer_id' => $customer->id])
            ->log('Conferência de entrega enviada no portal da organização compradora');

        try {
            $dispatcher->dispatchToConfiguredRoles('buyer.delivery_conference.submitted', (int) $organization->tenant_id, [
                'title' => $conference->kindLabel(),
                'body' => ($customer->trade_name ?: $customer->name).' — '.($receipt ? 'Faturamento '.$receipt->formatted_number : $organization->name).'.',
                'url' => route('delivery.buyer-limit-requests.index', ['tenant' => $request->route('tenant')], false),
                'entity_type' => 'buyer_delivery_conference',
                'entity_id' => $conference->id,
            ]);
        } catch (\Throwable $e) {
            Log::warning('Failed to dispatch delivery conference notification', ['error' => $e->getMessage()]);
        }

        return back()->with('success', $conference->kindLabel().' registrada e enviada para análise.');
    }

    public function storeBillingDocument(Request $request, TenantNotificationDispatcher $dispatcher)
    {
        $organization = $this->organization($request);
        $receipt = $this->billingsQuery($organization)
            ->with(['tenant', 'project'])
            ->findOrFail((int) $request->route('receipt'));

        $canUpload = ($request->attributes->get('buyer_access') instanceof OrganizationAuthorizedEmail)
            || ($request->user()?->isTenantAdmin((int) $organization->tenant_id) ?? false)
            || (bool) $request->user()?->can('view_accounting_processes');
        abort_unless($canUpload, 403, 'Sem permissão para enviar documentos neste faturamento.');

        $validated = $request->validate([
            'file' => ['required', 'file', 'max:10240', 'mimes:pdf,xml,jpg,jpeg,png,webp'],
            'category' => ['required', 'string', 'in:nota_fiscal,comprovante,contrato,relatorio,outro'],
            'name' => ['nullable', 'string', 'max:160'],
            'notes' => ['nullable', 'string', 'max:500'],
        ]);

        $file = $request->file('file');
        $checksum = hash_file('sha256', $file->getRealPath());
        $alreadyExists = Document::withoutGlobalScopes()
            ->where('tenant_id', $receipt->tenant_id)
            ->where('documentable_type', CustomerBillingReceipt::class)
            ->where('documentable_id', $receipt->id)
            ->where('notes', 'like', '%sha256:'.$checksum.'%')
            ->exists();

        if ($alreadyExists) {
            return back()->with('success', 'Este mesmo arquivo já está anexado a este faturamento.');
        }

        $path = $file->store('buyer-billing-documents/'.$receipt->tenant_id.'/'.$receipt->id, 'local');
        $userNotes = trim((string) ($validated['notes'] ?? ''));
        $storedNotes = $userNotes !== '' ? $userNotes."\nsha256:".$checksum : 'sha256:'.$checksum;
        $category = DocumentCategory::tryFrom($validated['category']) ?? DocumentCategory::OUTRO;
        $title = trim((string) ($validated['name'] ?? '')) ?: pathinfo($file->getClientOriginalName(), PATHINFO_FILENAME);

        try {
            $document = Document::withoutGlobalScopes()->create([
                'tenant_id' => $receipt->tenant_id,
                'name' => $title,
                'original_name' => $file->getClientOriginalName(),
                'path' => $path,
                'disk' => 'local',
                'mime_type' => $file->getMimeType(),
                'size' => $file->getSize(),
                'extension' => strtolower($file->getClientOriginalExtension()),
                'category' => $category,
                'documentable_type' => CustomerBillingReceipt::class,
                'documentable_id' => $receipt->id,
                'document_date' => now(),
                'uploaded_by' => Auth::id(),
                'notes' => $storedNotes,
            ]);
        } catch (\Throwable $exception) {
            Storage::disk('local')->delete($path);

            throw $exception;
        }

        try {
            if ($receipt->tenant && $receipt->project) {
                app(TenantGoogleDriveService::class)->putDocument(
                    $receipt->tenant,
                    $document,
                    'buyer_billing_document',
                    ['Faturamentos', $receipt->project->driveFolderName(), str_replace('/', '-', $receipt->formatted_number), 'Documentos'],
                    $document->original_name,
                    Storage::disk('local')->get($path),
                    $document->mime_type,
                );
            }
        } catch (\Throwable $e) {
            Log::warning('Best-effort Google Drive backup failed for buyer billing document', ['error' => $e->getMessage(), 'document_id' => $document->id]);
        }

        activity()
            ->performedOn($receipt)
            ->causedBy(Auth::user())
            ->withProperties([
                'tenant_id' => $receipt->tenant_id,
                'organization_id' => $organization->id,
                'document_id' => $document->id,
                'category' => $category->value,
                'checksum' => $checksum,
            ])
            ->log('Documento enviado para revisão no portal da organização compradora');

        try {
            $dispatcher->dispatchToConfiguredRoles('buyer.billing_document.uploaded', (int) $receipt->tenant_id, [
                'title' => 'Documento enviado para revisão',
                'body' => "{$organization->name} anexou \"{$document->name}\" ({$category->label()}) no faturamento {$receipt->formatted_number}.",
                'url' => route('accounting.processes.show', ['tenant' => $request->route('tenant'), 'receipt' => $receipt->id], false),
                'entity_type' => 'customer_billing_receipt',
                'entity_id' => $receipt->id,
            ]);
        } catch (\Throwable $e) {
            Log::warning('Failed to dispatch buyer billing document notification', ['error' => $e->getMessage()]);
        }

        return back()->with('success', 'Documento enviado para revisão e anexado ao faturamento.');
    }

    public function downloadBillingDocument(Request $request, DocumentUploadService $documents)
    {
        $organization = $this->organization($request);
        $receipt = $this->billingsQuery($organization)->findOrFail((int) $request->route('receipt'));
        $document = Document::withoutGlobalScopes()
            ->where('tenant_id', $organization->tenant_id)
            ->where('documentable_type', CustomerBillingReceipt::class)
            ->where('documentable_id', $receipt->id)
            ->findOrFail((int) $request->route('document'));

        abort_unless(filled($document->path) && filled($document->disk), 404);

        if ($request->boolean('preview') && Storage::disk($document->disk)->exists($document->path)) {
            $contents = Storage::disk($document->disk)->get($document->path);
            $mime = $document->mime_type ?: 'application/octet-stream';
            if (str_contains($mime, 'pdf') || str_starts_with($mime, 'image/')) {
                return response($contents, 200, [
                    'Content-Type' => $mime,
                    'Content-Disposition' => 'inline; filename="'.($document->original_name ?: 'documento').'"',
                    'Cache-Control' => 'no-store, private',
                    'X-Content-Type-Options' => 'nosniff',
                ]);
            }
        }

        return $documents->download($document);
    }

    public function notifications(Request $request)
    {
        $organization = $this->organization($request);
        $notifications = $this->notificationsQuery($request, $organization)
            ->latest()
            ->paginate(20);
        $unreadCount = $this->notificationsQuery($request, $organization)->whereNull('read_at')->count();

        return view('buyer.notifications', compact('organization', 'notifications', 'unreadCount'));
    }

    public function markNotificationRead(Request $request)
    {
        $organization = $this->organization($request);
        $notification = $this->notificationsQuery($request, $organization)
            ->where('id', (string) $request->route('id'))
            ->firstOrFail();

        $notification->markAsRead();

        return back()->with('success', 'Notificação marcada como lida.');
    }

    public function markAllNotificationsRead(Request $request)
    {
        $organization = $this->organization($request);
        $this->notificationsQuery($request, $organization)->whereNull('read_at')->update(['read_at' => now()]);

        return back()->with('success', 'Todas as notificações foram marcadas como lidas.');
    }

    public function reports(Request $request, BuyerRequestFulfillmentService $fulfillment)
    {
        $project = $this->resolveProject($request, $request->route('project'));
        $organization = $this->authorizeProject($request, $project);
        $customers = $this->projectCustomers($project, $organization);
        $customerId = $request->integer('customer_id');
        $search = trim($request->string('q')->toString());

        $rows = $this->filteredReportRows($fulfillment, $project, $organization, $customerId, $search);
        $total = (float) $rows->sum('total_value');
        $totalRequested = (float) $rows->sum('requested_quantity');
        $totalDistributed = (float) $rows->sum('distributed_quantity');
        $totalPending = (float) $rows->sum('pending_quantity');

        $byProduct = $rows->groupBy(fn ($r) => $r['product']?->id ?? 0)->map(function ($group) {
            $first = $group->first();

            return [
                'name' => $first['product']?->name ?? 'Produto',
                'unit' => $first['product']?->unit ?? 'un',
                'requested' => (float) $group->sum('requested_quantity'),
                'distributed' => (float) $group->sum('distributed_quantity'),
                'total_value' => (float) $group->sum('total_value'),
            ];
        })->sortByDesc('total_value')->values();

        $byCustomer = $rows->groupBy(fn ($r) => $r['customer']?->id ?? 0)->map(function ($group) {
            $first = $group->first();

            return [
                'name' => $first['customer']?->trade_name ?: ($first['customer']?->name ?? 'Unidade'),
                'total_value' => (float) $group->sum('total_value'),
                'distributed' => (float) $group->sum('distributed_quantity'),
            ];
        })->sortByDesc('total_value')->values();

        return view('buyer.report', compact(
            'organization',
            'project',
            'customers',
            'customerId',
            'search',
            'rows',
            'total',
            'totalRequested',
            'totalDistributed',
            'totalPending',
            'byProduct',
            'byCustomer'
        ));
    }

    public function exportReport(Request $request, BuyerRequestFulfillmentService $fulfillment): StreamedResponse
    {
        $project = $this->resolveProject($request, $request->route('project'));
        $organization = $this->authorizeProject($request, $project);
        $rows = $this->filteredReportRows(
            $fulfillment,
            $project,
            $organization,
            $request->integer('customer_id'),
            trim($request->string('q')->toString())
        );

        $filename = 'relatorio-distribuicao-'.$project->id.'-'.now()->format('Y-m-d').'.csv';

        return response()->streamDownload(function () use ($rows) {
            $handle = fopen('php://output', 'w');
            fwrite($handle, "\xEF\xBB\xBF");
            fputcsv($handle, ['Unidade', 'Produto', 'Unidade Med.', 'Solicitado', 'Distribuido', 'Saldo', 'Excedente', 'Valor Unit.', 'Total'], ';');
            foreach ($rows as $row) {
                fputcsv($handle, [
                    $row['customer']?->report_name ?? $row['customer']?->name,
                    $row['product']?->name,
                    $row['product']?->unit,
                    number_format((float) $row['requested_quantity'], 3, ',', ''),
                    number_format((float) $row['distributed_quantity'], 3, ',', ''),
                    number_format((float) $row['pending_quantity'], 3, ',', ''),
                    number_format((float) $row['exceeded_quantity'], 3, ',', ''),
                    number_format((float) $row['unit_price'], 4, ',', ''),
                    number_format((float) $row['total_value'], 2, ',', ''),
                ], ';');
            }
            fclose($handle);
        }, $filename, ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    private function filteredReportRows(BuyerRequestFulfillmentService $fulfillment, SalesProject $project, Organization $organization, int $customerId, string $search)
    {
        return $fulfillment->organizationReport($project, $organization)
            ->when($customerId > 0, fn ($rows) => $rows->filter(fn ($r) => (int) ($r['customer']?->id ?? 0) === $customerId))
            ->when($search !== '', fn ($rows) => $rows->filter(function ($r) use ($search) {
                $haystack = mb_strtolower(($r['product']?->name ?? '').' '.($r['customer']?->name ?? ''));

                return str_contains($haystack, mb_strtolower($search));
            }))
            ->values();
    }

    private function billingsQuery(Organization $organization)
    {
        $customerIds = Customer::where('tenant_id', $organization->tenant_id)
            ->where('organization_id', $organization->id)
            ->pluck('id');

        return CustomerBillingReceipt::withoutGlobalScopes()
            ->where('tenant_id', $organization->tenant_id)
            ->where(function ($query) use ($organization, $customerIds) {
                $query->where('organization_id', $organization->id);
                if ($customerIds->isNotEmpty()) {
                    $query->orWhereIn('customer_id', $customerIds);
                }
            });
    }

    private function notificationsQuery(Request $request, Organization $organization)
    {
        return $request->user()
            ->notifications()
            ->where('data->tenant_id', (int) $organization->tenant_id);
    }

    private function organization(Request $request): Organization
    {
        return $request->attributes->get('buyer_organization');
    }

    private function authorizeProject(Request $request, SalesProject $project): Organization
    {
        $organization = $this->organization($request);

        if ((int) $project->tenant_id !== (int) $organization->tenant_id) {
            abort(404);
        }

        $participates = DB::table('sales_project_organizations')
            ->join('organizations', 'organizations.id', '=', 'sales_project_organizations.organization_id')
            ->where('sales_project_organizations.sales_project_id', $project->id)
            ->where('sales_project_organizations.organization_id', $organization->id)
            ->where('organizations.tenant_id', $organization->tenant_id)
            ->where('organizations.active', true)
            ->exists();

        if (! $participates) {
            abort(404);
        }

        return $organization;
    }

    private function resolveProject(Request $request, SalesProject|string|int $project): SalesProject
    {
        if ($project instanceof SalesProject) {
            return $project;
        }

        $organization = $this->organization($request);

        return SalesProject::withoutGlobalScope('tenant')
            ->where('tenant_id', $organization->tenant_id)
            ->findOrFail((int) $project);
    }

    private function resolveBuyerRequest(Request $request, BuyerRequest|string|int $buyerRequest): BuyerRequest
    {
        if ($buyerRequest instanceof BuyerRequest) {
            return $buyerRequest;
        }

        $organization = $this->organization($request);

        return BuyerRequest::withoutGlobalScope('tenant')
            ->where('tenant_id', $organization->tenant_id)
            ->where('organization_id', $organization->id)
            ->findOrFail((int) $buyerRequest);
    }

    private function projectsQuery(Organization $organization)
    {
        return SalesProject::where('tenant_id', $organization->tenant_id)
            ->where('status', ProjectStatus::ACTIVE->value)
            ->whereHas('organizations', fn ($query) => $query->where('organizations.id', $organization->id))
            ->orderByDesc('start_date')
            ->orderBy('title');
    }

    private function projectCustomers(SalesProject $project, Organization $organization)
    {
        $orgCustomers = Customer::withoutGlobalScopes()
            ->where('tenant_id', $organization->tenant_id)
            ->where('organization_id', $organization->id)
            ->where('status', true)
            ->orderBy('name')
            ->get();

        $projectCustomerIds = DB::table('sales_project_customers')
            ->where('sales_project_id', $project->id)
            ->pluck('customer_id')
            ->map(fn ($id): int => (int) $id)
            ->filter();
        if ($project->customer_id) {
            $projectCustomerIds->push((int) $project->customer_id);
        }
        $projectCustomerIds = $projectCustomerIds->unique()->values()->all();

        if (! empty($projectCustomerIds)) {
            $filtered = $orgCustomers->whereIn('id', $projectCustomerIds)->values();
            if ($filtered->isNotEmpty()) {
                return $filtered;
            }
        }

        return $orgCustomers;
    }

    private function availableProductsForCustomer(SalesProject $project, Customer $customer)
    {
        $query = Product::withoutGlobalScopes()
            ->where('tenant_id', $project->tenant_id)
            ->active()
            ->with('globalProduct')
            ->orderBy('name');

        $projectHasDemands = ProjectDemand::withoutGlobalScopes()
            ->where('sales_project_id', $project->id)
            ->exists();

        if (! $project->allow_any_product && $projectHasDemands) {
            $productIds = ProjectDemand::withoutGlobalScopes()
                ->where('sales_project_id', $project->id)
                ->where(function ($query) use ($customer) {
                    $query->whereNull('customer_id')->orWhere('customer_id', $customer->id);
                })
                ->pluck('product_id')
                ->unique();

            if ($productIds->isEmpty()) {
                $productIds = ProjectDemand::withoutGlobalScopes()
                    ->where('sales_project_id', $project->id)
                    ->pluck('product_id')
                    ->unique();
            }

            $query->whereIn('id', $productIds);
        }

        return $query->get()->filter(function (Product $product) use ($project, $customer, $projectHasDemands) {
            return $this->productIsAvailableForCustomer($project, $customer, $product, $projectHasDemands);
        })->values();
    }

    private function productIsAvailableForCustomer(SalesProject $project, Customer $customer, Product $product, ?bool $projectHasDemands = null): bool
    {
        if ((int) $product->tenant_id !== (int) $project->tenant_id || (int) $customer->tenant_id !== (int) $project->tenant_id) {
            return false;
        }

        $hasAnyDemand = $projectHasDemands ?? ProjectDemand::withoutGlobalScopes()
            ->where('sales_project_id', $project->id)
            ->exists();

        if (! $project->allow_any_product && $hasAnyDemand) {
            $hasDemand = ProjectDemand::withoutGlobalScopes()
                ->where('sales_project_id', $project->id)
                ->where('product_id', $product->id)
                ->where(function ($query) use ($customer) {
                    $query->whereNull('customer_id')->orWhere('customer_id', $customer->id);
                })
                ->exists();

            if (! $hasDemand) {
                $hasDemand = ProjectDemand::withoutGlobalScopes()
                    ->where('sales_project_id', $project->id)
                    ->where('product_id', $product->id)
                    ->exists();
            }

            if (! $hasDemand) {
                return false;
            }
        }

        $price = app(PricingService::class)->resolvePrice($product, $customer, $project);

        return $price['source'] !== 'unpriced' && bccomp((string) $price['sale_price'], '0', 4) > 0;
    }
}
