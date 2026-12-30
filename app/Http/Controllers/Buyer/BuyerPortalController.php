<?php

namespace App\Http\Controllers\Buyer;

use App\Enums\BillingAuthorizationStatus;
use App\Enums\ProjectStatus;
use App\Http\Controllers\Controller;
use App\Models\BillingAuthorization;
use App\Models\BuyerProjectLimitRequest;
use App\Models\BuyerRequest;
use App\Models\BuyerRequestItem;
use App\Models\Customer;
use App\Models\CustomerBillingReceipt;
use App\Models\Document;
use App\Models\Organization;
use App\Models\OrganizationAuthorizedEmail;
use App\Models\Product;
use App\Models\ProjectDemand;
use App\Models\SalesProject;
use App\Services\BuyerRequestFulfillmentService;
use App\Services\DocumentUploadService;
use App\Services\PricingService;
use App\Services\TenantNotificationDispatcher;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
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
            ->with(['project:id,title,code,receipt_numbering_scope,receipt_number_format,receipt_project_reference', 'customer:id,name,trade_name'])
            ->orderByDesc('issued_at')
            ->orderByDesc('id')
            ->limit(5)
            ->get();

        $billingStats = [
            'count' => (clone $billingsQuery)->count(),
            'total_net' => (float) (clone $billingsQuery)->sum('total_net'),
            'total_paid' => (float) (clone $billingsQuery)->sum('amount_paid'),
        ];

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
            'projectDemands'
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
            ->with(['project:id,title,code,receipt_numbering_scope,receipt_number_format,receipt_project_reference', 'customer:id,name,trade_name'])
            ->orderByDesc('issued_at')
            ->orderByDesc('id')
            ->paginate(15)
            ->withQueryString();

        $projects = $this->projectsQuery($organization)->get(['id', 'title']);

        return view('buyer.billings.index', compact('organization', 'billings', 'stats', 'projects', 'statusFilter', 'projectFilter'));
    }

    public function showBilling(Request $request)
    {
        $organization = $this->organization($request);
        $receipt = $this->billingsQuery($organization)
            ->with([
                'project:id,title,code,receipt_numbering_scope,receipt_number_format,receipt_project_reference',
                'customer:id,name,trade_name',
                'billingDistributions' => fn ($q) => $q->with(['product:id,name,unit', 'customer:id,name,trade_name'])->orderBy('delivery_date'),
                'payments',
                'documents',
            ])
            ->findOrFail((int) $request->route('receipt'));

        $authorizations = Schema::hasTable('billing_authorizations')
            ? BillingAuthorization::withoutGlobalScopes()
                ->where('tenant_id', $organization->tenant_id)
                ->where('organization_id', $organization->id)
                ->where('customer_billing_receipt_id', $receipt->id)
                ->latest('sequence')
                ->get()
            : collect();

        return view('buyer.billings.show', compact('organization', 'receipt', 'authorizations'));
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
        $projectCustomerIds = $project->customers()->pluck('customers.id');

        return Customer::where('tenant_id', $organization->tenant_id)
            ->where('organization_id', $organization->id)
            ->where('status', true)
            ->when($projectCustomerIds->isNotEmpty(), fn ($query) => $query->whereIn('id', $projectCustomerIds))
            ->orderBy('name')
            ->get();
    }

    private function availableProductsForCustomer(SalesProject $project, Customer $customer)
    {
        $query = Product::where('tenant_id', $project->tenant_id)->active()->with('globalProduct')->orderBy('name');

        if (! $project->allow_any_product) {
            $productIds = $project->demands()
                ->where(function ($query) use ($customer) {
                    $query->whereNull('customer_id')->orWhere('customer_id', $customer->id);
                })
                ->pluck('product_id')
                ->unique();

            $query->whereIn('id', $productIds);
        }

        return $query->get()->filter(function (Product $product) use ($project, $customer) {
            return $this->productIsAvailableForCustomer($project, $customer, $product);
        })->values();
    }

    private function productIsAvailableForCustomer(SalesProject $project, Customer $customer, Product $product): bool
    {
        if ((int) $product->tenant_id !== (int) $project->tenant_id || (int) $customer->tenant_id !== (int) $project->tenant_id) {
            return false;
        }

        if (! $project->allow_any_product) {
            $hasDemand = $project->demands()
                ->where('product_id', $product->id)
                ->where(function ($query) use ($customer) {
                    $query->whereNull('customer_id')->orWhere('customer_id', $customer->id);
                })
                ->exists();

            if (! $hasDemand) {
                return false;
            }
        }

        $price = app(PricingService::class)->resolvePrice($product, $customer, $project);

        return $price['source'] !== 'unpriced' && bccomp((string) $price['sale_price'], '0', 4) > 0;
    }
}
