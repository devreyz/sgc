<?php

namespace App\Http\Controllers\Delivery;

use App\Enums\DeliveryStatus;
use App\Http\Controllers\Controller;
use App\Models\Associate;
use App\Models\BuyerProjectLimitRequest;
use App\Models\BuyerRequest;
use App\Models\BuyerRequestAllocation;
use App\Models\Customer;
use App\Models\Organization;
use App\Models\OrganizationAuthorizedEmail;
use App\Models\Product;
use App\Models\ProductionDelivery;
use App\Models\ProjectAssociate;
use App\Models\SalesProject;
use App\Models\Tenant;
use App\Models\TenantUser;
use App\Models\User;
use App\Services\AssociateProjectLimitService;
use App\Services\BuyerRequestFulfillmentService;
use App\Services\PricingService;
use App\Services\ProjectFinancialCalculator;
use App\Services\TenantNotificationDispatcher;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;

class BuyerRequestManagementController extends Controller
{
    public function index(Request $request, Tenant $tenant, BuyerRequestFulfillmentService $fulfillment)
    {
        $hasWorkflowColumn = Schema::hasColumn('buyer_requests', 'workflow_status');
        $workflowFilter = trim($request->string('workflow')->toString());
        $projectFilter = $request->integer('project_id');
        $organizationFilter = $request->integer('organization_id');
        $search = trim($request->string('q')->toString());

        $baseQuery = BuyerRequest::withoutGlobalScopes()
            ->where('tenant_id', $tenant->id)
            ->whereNull('deleted_at');

        $stats = [
            'total' => (clone $baseQuery)->count(),
            'pending' => $hasWorkflowColumn
                ? (clone $baseQuery)->where(fn ($q) => $q->whereNull('workflow_status')->orWhere('workflow_status', BuyerRequest::WORKFLOW_PENDING))->count()
                : (clone $baseQuery)->where('status', BuyerRequest::STATUS_OPEN)->count(),
            'forwarded' => $hasWorkflowColumn
                ? (clone $baseQuery)->where('workflow_status', BuyerRequest::WORKFLOW_FORWARDED)->count()
                : 0,
            'in_progress' => $hasWorkflowColumn
                ? (clone $baseQuery)->where('workflow_status', BuyerRequest::WORKFLOW_IN_PROGRESS)->count()
                : (clone $baseQuery)->whereIn('status', [BuyerRequest::STATUS_PARTIALLY_FULFILLED, BuyerRequest::STATUS_EXCEEDED])->count(),
            'completed' => $hasWorkflowColumn
                ? (clone $baseQuery)->where('workflow_status', BuyerRequest::WORKFLOW_COMPLETED)->count()
                : (clone $baseQuery)->where('status', BuyerRequest::STATUS_FULFILLED)->count(),
        ];

        $pendingLimitsCount = Schema::hasTable('buyer_project_limit_requests')
            ? BuyerProjectLimitRequest::withoutGlobalScopes()
                ->where('tenant_id', $tenant->id)
                ->where('status', BuyerProjectLimitRequest::STATUS_PENDING)
                ->count()
            : 0;

        $requests = (clone $baseQuery)
            ->when($workflowFilter !== '' && $workflowFilter !== 'all', function ($query) use ($workflowFilter, $hasWorkflowColumn) {
                if ($hasWorkflowColumn) {
                    if ($workflowFilter === BuyerRequest::WORKFLOW_PENDING) {
                        $query->where(fn ($sub) => $sub->whereNull('workflow_status')->orWhere('workflow_status', BuyerRequest::WORKFLOW_PENDING));
                    } else {
                        $query->where('workflow_status', $workflowFilter);
                    }
                } else {
                    match ($workflowFilter) {
                        BuyerRequest::WORKFLOW_PENDING => $query->where('status', BuyerRequest::STATUS_OPEN),
                        BuyerRequest::WORKFLOW_IN_PROGRESS => $query->whereIn('status', [BuyerRequest::STATUS_PARTIALLY_FULFILLED, BuyerRequest::STATUS_EXCEEDED]),
                        BuyerRequest::WORKFLOW_COMPLETED => $query->where('status', BuyerRequest::STATUS_FULFILLED),
                        BuyerRequest::WORKFLOW_CANCELLED => $query->where('status', BuyerRequest::STATUS_CANCELLED),
                        default => null,
                    };
                }
            })
            ->when($projectFilter > 0, fn ($q) => $q->where('sales_project_id', $projectFilter))
            ->when($organizationFilter > 0, fn ($q) => $q->where('organization_id', $organizationFilter))
            ->when($search !== '', function ($q) use ($search) {
                $q->where(function ($sub) use ($search) {
                    if (ctype_digit($search)) {
                        $sub->orWhere('id', (int) $search);
                    }
                    $sub->orWhere('notes', 'like', '%'.$search.'%')
                        ->orWhereHas('organization', fn ($o) => $o->where('name', 'like', '%'.$search.'%')->orWhere('short_name', 'like', '%'.$search.'%'))
                        ->orWhereHas('salesProject', fn ($p) => $p->where('title', 'like', '%'.$search.'%'))
                        ->orWhereHas('customer', fn ($c) => $c->where('name', 'like', '%'.$search.'%')->orWhere('trade_name', 'like', '%'.$search.'%'));
                });
            })
            ->with([
                'salesProject:id,tenant_id,title,code,status',
                'organization:id,tenant_id,name,short_name',
                'customer:id,tenant_id,name,trade_name',
                'creator:id,name',
                'items.product:id,name,unit',
                'items.customer:id,name,trade_name',
            ] + ($hasWorkflowColumn ? ['assignee:id,name', 'forwarder:id,name'] : []))
            ->when($hasWorkflowColumn, fn ($q) => $q->orderByRaw("case when workflow_status = 'pending' or workflow_status is null then 0 when workflow_status = 'forwarded' then 1 when workflow_status = 'in_progress' then 2 when workflow_status = 'completed' then 3 else 4 end"))
            ->latest('id')
            ->paginate(18)
            ->withQueryString();

        $requests->getCollection()->transform(function (BuyerRequest $buyerRequest) use ($fulfillment) {
            $summary = $fulfillment->summaryForRequest($buyerRequest);
            $buyerRequest->setAttribute('fulfillment_summary', $summary);

            return $buyerRequest;
        });

        $projects = SalesProject::query()
            ->where('tenant_id', $tenant->id)
            ->orderByDesc('start_date')
            ->get(['id', 'title']);

        $organizations = Organization::query()
            ->where('tenant_id', $tenant->id)
            ->orderBy('name')
            ->get(['id', 'name', 'short_name']);

        $registrars = $this->deliveryRegistrars($tenant);

        return view('delivery.buyer-requests-index', compact(
            'tenant',
            'requests',
            'stats',
            'pendingLimitsCount',
            'projects',
            'organizations',
            'registrars',
            'workflowFilter',
            'projectFilter',
            'organizationFilter',
            'search',
            'hasWorkflowColumn'
        ));
    }

    public function show(Request $request, Tenant $tenant, int $buyerRequest, BuyerRequestFulfillmentService $fulfillment)
    {
        $hasWorkflowColumn = Schema::hasColumn('buyer_requests', 'workflow_status');
        $hasAllocationsTable = Schema::hasTable('buyer_request_allocations');
        $record = BuyerRequest::withoutGlobalScopes()
            ->where('tenant_id', $tenant->id)
            ->whereNull('deleted_at')
            ->with([
                'salesProject:id,tenant_id,title,code,status,restrict_participants,admin_fee_percentage',
                'organization:id,tenant_id,name,short_name',
                'customer:id,tenant_id,name,trade_name',
                'creator:id,name,email',
                'items.product:id,name,unit',
                'items.customer:id,name,trade_name',
            ]
                + ($hasWorkflowColumn ? ['assignee:id,name', 'forwarder:id,name'] : [])
                + ($hasAllocationsTable ? ['items.allocations.associate.user:id,name'] : []))
            ->findOrFail($buyerRequest);

        $record = $fulfillment->updateStatus($record);
        $record->load([
            'salesProject:id,tenant_id,title,code,status,restrict_participants,admin_fee_percentage',
            'organization:id,tenant_id,name,short_name',
            'customer:id,tenant_id,name,trade_name',
            'creator:id,name,email',
            'items.product:id,name,unit',
            'items.customer:id,name,trade_name',
        ]
            + ($hasWorkflowColumn ? ['assignee:id,name', 'forwarder:id,name'] : [])
            + ($hasAllocationsTable ? ['items.allocations.associate.user:id,name'] : []));
        $summary = $fulfillment->summaryForRequest($record);
        $registrars = $this->deliveryRegistrars($tenant);
        $eligibleAssociates = $record->salesProject
            ? $this->eligibleProjectAssociates($tenant, $record->salesProject)
            : collect();
        $organizationCustomers = Customer::withoutGlobalScopes()
            ->where('tenant_id', $tenant->id)
            ->where('organization_id', $record->organization_id)
            ->where('status', true)
            ->orderBy('name')
            ->get(['id', 'name', 'trade_name']);

        $cutoffAt = $record->submitted_at ?: $record->created_at;
        $productIds = $record->items->pluck('product_id')->unique()->filter()->values()->all();
        $recentDistributions = ProductionDelivery::withoutGlobalScopes()
            ->where('tenant_id', $tenant->id)
            ->where('sales_project_id', $record->sales_project_id)
            ->whereNotNull('parent_delivery_id')
            ->where('status', 'approved')
            ->whereNull('deleted_at')
            ->when(! empty($productIds), fn ($q) => $q->whereIn('product_id', $productIds))
            ->whereHas('customer', fn ($q) => $q->where('organization_id', $record->organization_id))
            ->when($cutoffAt, fn ($q) => $q->where('created_at', '>=', $cutoffAt))
            ->with(['product:id,name,unit', 'customer:id,name,trade_name', 'associate:id,user_id,nickname'])
            ->latest('delivery_date')
            ->latest('id')
            ->limit(25)
            ->get();

        return view('delivery.buyer-requests-show', compact(
            'tenant',
            'record',
            'summary',
            'registrars',
            'eligibleAssociates',
            'organizationCustomers',
            'recentDistributions',
            'hasWorkflowColumn',
            'hasAllocationsTable'
        ));
    }

    public function forward(Request $request, Tenant $tenant, int $buyerRequest, TenantNotificationDispatcher $dispatcher): RedirectResponse
    {
        $record = BuyerRequest::withoutGlobalScopes()
            ->where('tenant_id', $tenant->id)
            ->whereNull('deleted_at')
            ->with(['salesProject:id,title', 'organization:id,name,short_name'])
            ->findOrFail($buyerRequest);

        $data = $request->validate([
            'assigned_to' => ['nullable', 'integer'],
            'handled_notes' => ['nullable', 'string', 'max:2000'],
        ]);

        $assignee = null;
        if (! empty($data['assigned_to'])) {
            $membership = TenantUser::query()
                ->forTenant($tenant->id)
                ->active()
                ->where('user_id', (int) $data['assigned_to'])
                ->with('user:id,name,status')
                ->first();

            if (! $membership || ! $membership->user?->status) {
                throw ValidationException::withMessages([
                    'assigned_to' => 'O responsável selecionado não pertence a esta organização ou está inativo.',
                ]);
            }

            $assignee = $membership->user;
        }

        $notes = trim((string) ($data['handled_notes'] ?? ''));

        $updates = [];
        if (Schema::hasColumn('buyer_requests', 'workflow_status')) {
            $updates['workflow_status'] = BuyerRequest::WORKFLOW_FORWARDED;
        }
        if (Schema::hasColumn('buyer_requests', 'assigned_to')) {
            $updates['assigned_to'] = $assignee?->id;
        }
        if (Schema::hasColumn('buyer_requests', 'forwarded_by')) {
            $updates['forwarded_by'] = Auth::id();
        }
        if (Schema::hasColumn('buyer_requests', 'forwarded_at')) {
            $updates['forwarded_at'] = now();
        }
        if (Schema::hasColumn('buyer_requests', 'handled_notes') && $notes !== '') {
            $updates['handled_notes'] = $notes;
        }

        if ($updates !== []) {
            $record->forceFill($updates)->save();
        }

        activity('buyer_request')
            ->performedOn($record)
            ->causedBy(Auth::user())
            ->withProperties([
                'tenant_id' => $tenant->id,
                'assigned_to' => $assignee?->id,
                'action' => 'forwarded',
            ])
            ->log('Solicitação de compra encaminhada ao registrador de entregas');

        $manageUrl = route('delivery.buyer-requests.show', [
            'tenant' => $tenant->slug,
            'buyerRequest' => $record->id,
        ], false);
        $registerUrl = route('delivery.register', [
            'tenant' => $tenant->slug,
            'project' => $record->sales_project_id,
            'buyer_request' => $record->id,
        ], false);

        try {
            $message = [
                'title' => 'Solicitação #'.$record->id.' encaminhada',
                'body' => ($assignee ? "Encaminhada para {$assignee->name}: " : 'Encaminhada à equipe de entregas: ')
                    ."{$record->organization?->name} no projeto {$record->salesProject?->title}."
                    .($notes !== '' ? ' '.$notes : ''),
                'url' => $manageUrl,
                'role_urls' => [
                    'registrador_entregas' => $manageUrl,
                    'admin' => $manageUrl,
                ],
                'icon' => 'paper-plane-tilt',
                'action_label' => 'Abrir solicitação',
                'action_icon' => 'arrow-right',
                'actions' => [
                    ['label' => 'Registrar entrega', 'url' => $registerUrl],
                ],
                'entity_type' => 'buyer_request',
                'entity_id' => $record->id,
            ];

            if ($assignee) {
                $dispatcher->dispatch('buyer_request.forwarded', (int) $tenant->id, [$assignee], $message);
            } else {
                $dispatcher->dispatchToConfiguredRoles('buyer_request.forwarded', (int) $tenant->id, $message);
            }
        } catch (\Throwable $e) {
            Log::warning('Failed to dispatch buyer request forward notification', ['error' => $e->getMessage()]);
        }

        $this->notifyBuyerOrganization(
            $tenant,
            $record,
            $dispatcher,
            'Solicitação #'.$record->id.' encaminhada',
            'Sua solicitação foi encaminhada para a equipe de entregas'.($assignee ? " ({$assignee->name})" : '').'.'.($notes !== '' ? ' '.$notes : ''),
        );

        return back()->with('success', $assignee
            ? "Solicitação encaminhada para {$assignee->name} e notificações enviadas."
            : 'Solicitação encaminhada para os registradores de entregas e notificações enviadas.');
    }

    public function updateWorkflow(Request $request, Tenant $tenant, int $buyerRequest, TenantNotificationDispatcher $dispatcher): RedirectResponse
    {
        $record = BuyerRequest::withoutGlobalScopes()
            ->where('tenant_id', $tenant->id)
            ->whereNull('deleted_at')
            ->with(['salesProject:id,title', 'organization:id,name,short_name'])
            ->findOrFail($buyerRequest);

        $data = $request->validate([
            'workflow_status' => ['required', 'in:pending,forwarded,in_progress,completed,cancelled'],
            'handled_notes' => ['nullable', 'string', 'max:2000'],
        ]);

        $notes = trim((string) ($data['handled_notes'] ?? ''));
        $updates = [];

        if (Schema::hasColumn('buyer_requests', 'workflow_status')) {
            $updates['workflow_status'] = $data['workflow_status'];
        }
        if (Schema::hasColumn('buyer_requests', 'handled_notes')) {
            $updates['handled_notes'] = $notes !== '' ? $notes : null;
        }
        if ($data['workflow_status'] === BuyerRequest::WORKFLOW_CANCELLED) {
            $updates['status'] = BuyerRequest::STATUS_CANCELLED;
        } elseif ($record->status === BuyerRequest::STATUS_CANCELLED && $data['workflow_status'] !== BuyerRequest::WORKFLOW_CANCELLED) {
            $updates['status'] = BuyerRequest::STATUS_OPEN;
        }

        if ($updates !== []) {
            $record->forceFill($updates)->save();
        }

        activity('buyer_request')
            ->performedOn($record)
            ->causedBy(Auth::user())
            ->withProperties([
                'tenant_id' => $tenant->id,
                'workflow_status' => $data['workflow_status'],
            ])
            ->log('Etapa da solicitação de compra atualizada');

        $record->refresh();
        $this->notifyBuyerOrganization(
            $tenant,
            $record,
            $dispatcher,
            'Solicitação #'.$record->id.': '.$record->workflowLabel(),
            $notes !== '' ? $notes : 'A organização atualizou o andamento da sua solicitação no projeto '.$record->salesProject?->title.'.',
        );

        return back()->with('success', 'Andamento atualizado para: '.$record->workflowLabel().'.');
    }

    public function toggleOpenForMembers(Request $request, Tenant $tenant, int $buyerRequest, TenantNotificationDispatcher $dispatcher): RedirectResponse
    {
        abort_unless(Schema::hasColumn('buyer_requests', 'open_for_members'), 503, 'Execute as migrations pendentes.');

        $record = BuyerRequest::withoutGlobalScopes()
            ->where('tenant_id', $tenant->id)
            ->whereNull('deleted_at')
            ->with(['salesProject', 'organization:id,name,short_name', 'items.product:id,name,unit'])
            ->findOrFail($buyerRequest);

        $open = ! $record->open_for_members;
        $record->forceFill([
            'open_for_members' => $open,
            'opened_for_members_at' => $open ? now() : $record->opened_for_members_at,
        ])->save();

        if ($open && $record->salesProject) {
            try {
                $associates = $this->eligibleProjectAssociates($tenant, $record->salesProject);
                $userIds = $associates->pluck('user_id')->filter()->unique()->all();
                $recipients = ! empty($userIds)
                    ? User::query()->whereIn('id', $userIds)->where('status', true)->get()
                    : collect();

                if ($recipients->isNotEmpty()) {
                    $productSummary = $record->items
                        ->take(3)
                        ->map(fn ($i) => ($i->product?->name ?: 'Produto').' ('.number_format((float) $i->requested_quantity, 1, ',', '.').' '.($i->product?->unit ?: '').')')
                        ->implode(', ');
                    $oppUrl = route('associate.opportunities.index', ['tenant' => $tenant->slug], false);

                    $dispatcher->dispatch('buyer_request.opened_for_members', (int) $tenant->id, $recipients, [
                        'title' => 'Pedido #'.$record->id.' aberto para entrega',
                        'body' => ($record->organization?->short_name ?: $record->organization?->name).' solicitou: '.$productSummary.'. Reserve sua parte no Portal do Membro.',
                        'url' => $oppUrl,
                        'role_urls' => ['associado' => $oppUrl],
                        'icon' => 'handshake',
                        'action_label' => 'Reservar parte',
                        'action_icon' => 'arrow-right',
                        'entity_type' => 'buyer_request',
                        'entity_id' => $record->id,
                    ]);
                }
            } catch (\Throwable $e) {
                Log::warning('Failed to notify members about open buyer request', ['error' => $e->getMessage()]);
            }
        }

        return back()->with('success', $open
            ? 'Solicitação aberta para reservas voluntárias dos produtores (notificações enviadas).'
            : 'Reservas voluntárias dos produtores pausadas para esta solicitação.');
    }

    public function storeAllocation(Request $request, Tenant $tenant, int $buyerRequest, TenantNotificationDispatcher $dispatcher): RedirectResponse
    {
        abort_unless(Schema::hasTable('buyer_request_allocations'), 503, 'Execute as migrations pendentes.');

        $record = BuyerRequest::withoutGlobalScopes()
            ->where('tenant_id', $tenant->id)
            ->whereNull('deleted_at')
            ->with(['salesProject:id,title', 'organization:id,name,short_name'])
            ->findOrFail($buyerRequest);

        $data = $request->validate([
            'buyer_request_item_id' => ['required', 'integer'],
            'associate_id' => ['required', 'integer'],
            'quantity' => ['required', 'numeric', 'min:0.001'],
            'notes' => ['nullable', 'string', 'max:500'],
        ]);

        $item = $record->items()->with('product:id,name,unit')->findOrFail((int) $data['buyer_request_item_id']);
        $associate = Associate::withoutGlobalScopes()
            ->where('tenant_id', $tenant->id)
            ->with('user:id,name,status')
            ->findOrFail((int) $data['associate_id']);

        $allocation = BuyerRequestAllocation::create([
            'tenant_id' => $tenant->id,
            'buyer_request_id' => $record->id,
            'buyer_request_item_id' => $item->id,
            'associate_id' => $associate->id,
            'user_id' => $associate->user_id,
            'origin' => BuyerRequestAllocation::ORIGIN_REGISTRAR,
            'quantity' => $data['quantity'],
            'status' => BuyerRequestAllocation::STATUS_APPROVED,
            'notes' => trim((string) ($data['notes'] ?? '')) ?: null,
            'reviewed_by' => Auth::id(),
            'reviewed_at' => now(),
        ]);

        if ($associate->user?->status) {
            try {
                $oppUrl = route('associate.opportunities.index', ['tenant' => $tenant->slug], false);
                $dispatcher->dispatch('buyer_request.allocation_assigned', (int) $tenant->id, [$associate->user], [
                    'title' => 'Cota atribuída no pedido #'.$record->id,
                    'body' => 'Foi destinada a quantidade de '.number_format((float) $allocation->quantity, 3, ',', '.').' '.($item->product?->unit ?: '').' de '.($item->product?->name ?: 'produto').' para você.',
                    'url' => $oppUrl,
                    'role_urls' => ['associado' => $oppUrl],
                    'icon' => 'package',
                    'action_label' => 'Ver pedidos',
                    'action_icon' => 'arrow-right',
                ]);
            } catch (\Throwable $e) {
                Log::warning('Failed to notify associate allocation assigned', ['error' => $e->getMessage()]);
            }
        }

        return back()->with('success', 'Quantidade repartida para '.$associate->display_name.' com sucesso.');
    }

    public function reviewAllocation(Request $request, Tenant $tenant, int $buyerRequest, int $allocation, TenantNotificationDispatcher $dispatcher): RedirectResponse
    {
        abort_unless(Schema::hasTable('buyer_request_allocations'), 503, 'Execute as migrations pendentes.');

        $record = BuyerRequest::withoutGlobalScopes()
            ->where('tenant_id', $tenant->id)
            ->findOrFail($buyerRequest);

        $alloc = BuyerRequestAllocation::withoutGlobalScopes()
            ->where('tenant_id', $tenant->id)
            ->where('buyer_request_id', $record->id)
            ->with(['item.product:id,name,unit', 'associate.user:id,name,status'])
            ->findOrFail($allocation);

        $data = $request->validate([
            'decision' => ['required', 'in:approved,rejected,cancelled'],
            'quantity' => ['nullable', 'numeric', 'min:0.001'],
        ]);

        $alloc->forceFill([
            'status' => $data['decision'],
            'quantity' => isset($data['quantity']) ? $data['quantity'] : $alloc->quantity,
            'reviewed_by' => Auth::id(),
            'reviewed_at' => now(),
        ])->save();

        if ($alloc->associate?->user?->status) {
            try {
                $oppUrl = route('associate.opportunities.index', ['tenant' => $tenant->slug], false);
                $dispatcher->dispatch('buyer_request.allocation_reviewed', (int) $tenant->id, [$alloc->associate->user], [
                    'title' => 'Reserva '.$alloc->statusLabel().' · Pedido #'.$record->id,
                    'body' => ($alloc->item?->product?->name ?: 'Produto').': '.number_format((float) $alloc->quantity, 3, ',', '.').' '.($alloc->item?->product?->unit ?: '').'.',
                    'url' => $oppUrl,
                    'role_urls' => ['associado' => $oppUrl],
                    'icon' => 'check-circle',
                ]);
            } catch (\Throwable $e) {
                Log::warning('Failed to notify associate allocation review', ['error' => $e->getMessage()]);
            }
        }

        return back()->with('success', 'Reserva atualizada para: '.$alloc->statusLabel().'.');
    }

    public function confirmDelivery(
        Request $request,
        Tenant $tenant,
        int $buyerRequest,
        PricingService $pricingService,
        ProjectFinancialCalculator $calculator,
        BuyerRequestFulfillmentService $fulfillment,
    ): RedirectResponse {
        $record = BuyerRequest::withoutGlobalScopes()
            ->where('tenant_id', $tenant->id)
            ->whereNull('deleted_at')
            ->with('salesProject')
            ->findOrFail($buyerRequest);

        $data = $request->validate([
            'buyer_request_item_id' => ['required', 'integer'],
            'allocation_id' => ['nullable', 'integer'],
            'associate_id' => ['required', 'integer'],
            'customer_id' => ['required', 'integer'],
            'quantity' => ['required', 'numeric', 'min:0.001'],
            'delivery_date' => ['nullable', 'date'],
        ]);

        $item = $record->items()->with('product')->findOrFail((int) $data['buyer_request_item_id']);
        $project = $record->salesProject;
        $associate = Associate::withoutGlobalScopes()->where('tenant_id', $tenant->id)->findOrFail((int) $data['associate_id']);
        $customer = Customer::withoutGlobalScopes()
            ->where('tenant_id', $tenant->id)
            ->where('organization_id', $record->organization_id)
            ->findOrFail((int) $data['customer_id']);
        $product = $item->product ?: Product::withoutGlobalScopes()->where('tenant_id', $tenant->id)->findOrFail($item->product_id);

        $deliveryDate = $data['delivery_date'] ?? now()->toDateString();
        $qty = (string) $data['quantity'];

        $priceResult = $pricingService->resolvePrice($product, $customer, $project);
        $unitPrice = ($priceResult['source'] !== 'unpriced' && bccomp((string) $priceResult['sale_price'], '0', 4) > 0)
            ? (string) $priceResult['sale_price']
            : (string) ($item->unit_price_snapshot ?? '0');

        if (bccomp($unitPrice, '0', 4) <= 0) {
            return back()->with('error', 'Este produto não possui preço configurado para a unidade selecionada.');
        }

        $gross = bcmul($qty, $unitPrice, 8);
        $financial = $project ? $calculator->calculate($project, $gross) : [
            'total_fee' => '0',
            'net' => $gross,
            'admin_fee_percentage_eff' => '0',
        ];

        DB::transaction(function () use ($tenant, $record, $item, $project, $associate, $customer, $product, $qty, $unitPrice, $gross, $financial, $priceResult, $deliveryDate, $data) {
            if ($project) {
                app(AssociateProjectLimitService::class)->validateDistribution($project, $associate, (float) $gross);
            }

            $reception = ProductionDelivery::create([
                'tenant_id' => $tenant->id,
                'sales_project_id' => $record->sales_project_id,
                'associate_id' => $associate->id,
                'product_id' => $product->id,
                'buyer_request_id' => $record->id,
                'delivery_date' => $deliveryDate,
                'quantity' => $qty,
                'original_quantity' => $qty,
                'unit_price' => $unitPrice,
                'cost_price_used' => $priceResult['cost_price'] ?? 0,
                'admin_fee_percentage' => $financial['admin_fee_percentage_eff'],
                'admin_fee_amount' => $financial['total_fee'],
                'net_value' => $financial['net'],
                'status' => DeliveryStatus::APPROVED,
                'received_by' => Auth::id(),
                'approved_by' => Auth::id(),
                'approved_at' => now(),
                'notes' => 'Registrada diretamente pela Solicitação #'.$record->id,
                'paid' => false,
            ]);

            $distribution = ProductionDelivery::create([
                'tenant_id' => $tenant->id,
                'sales_project_id' => $record->sales_project_id,
                'parent_delivery_id' => $reception->id,
                'associate_id' => $associate->id,
                'customer_id' => $customer->id,
                'product_id' => $product->id,
                'buyer_request_id' => $record->id,
                'delivery_date' => $deliveryDate,
                'quantity' => $qty,
                'unit_price' => $unitPrice,
                'cost_price_used' => $priceResult['cost_price'] ?? 0,
                'admin_fee_percentage' => $financial['admin_fee_percentage_eff'],
                'admin_fee_amount' => $financial['total_fee'],
                'net_value' => $financial['net'],
                'price_table_id' => $priceResult['price_table_id'] ?? $item->price_table_id,
                'price_source' => $priceResult['source'] !== 'unpriced' ? $priceResult['source'] : ($item->price_source ?? 'snapshot'),
                'status' => DeliveryStatus::APPROVED,
                'received_by' => Auth::id(),
                'approved_by' => Auth::id(),
                'approved_at' => now(),
                'notes' => 'Distribuída pela Solicitação #'.$record->id,
                'paid' => false,
            ]);

            if (! empty($data['allocation_id']) && Schema::hasTable('buyer_request_allocations')) {
                BuyerRequestAllocation::withoutGlobalScopes()
                    ->where('tenant_id', $tenant->id)
                    ->where('id', (int) $data['allocation_id'])
                    ->update([
                        'status' => BuyerRequestAllocation::STATUS_DELIVERED,
                        'production_delivery_id' => $distribution->id,
                        'reviewed_by' => Auth::id(),
                        'reviewed_at' => now(),
                    ]);
            }
        });

        $fulfillment->updateStatus($record);

        return back()->with('success', 'Entrega registrada e distribuída para '.($customer->trade_name ?: $customer->name).' com sucesso.');
    }

    private function eligibleProjectAssociates(Tenant $tenant, SalesProject $project)
    {
        return Associate::withoutGlobalScopes()
            ->where('tenant_id', $tenant->id)
            ->when($project->restrict_participants, fn ($query) => $query->whereIn(
                'id',
                ProjectAssociate::query()
                    ->where('tenant_id', $tenant->id)
                    ->where('sales_project_id', $project->id)
                    ->where('status', 'active')
                    ->select('associate_id')
            ))
            ->with('user:id,name,status')
            ->whereHas('user', fn ($q) => $q->where('status', true))
            ->orderBy('id')
            ->get();
    }

    private function deliveryRegistrars(Tenant $tenant)
    {
        return TenantUser::query()
            ->forTenant($tenant->id)
            ->active()
            ->with(['user:id,name,email,status'])
            ->get(['id', 'tenant_id', 'user_id', 'is_admin', 'roles'])
            ->filter(function (TenantUser $membership): bool {
                if (! $membership->user?->status) {
                    return false;
                }

                $roles = is_array($membership->roles) ? $membership->roles : [];

                return $membership->is_admin || in_array('registrador_entregas', $roles, true);
            })
            ->map(fn (TenantUser $membership): array => [
                'id' => (int) $membership->user_id,
                'name' => $membership->user->name,
                'role_label' => in_array('registrador_entregas', (array) ($membership->roles ?? []), true)
                    ? 'Registrador de entregas'
                    : 'Administrador',
            ])
            ->unique('id')
            ->sortBy('name')
            ->values();
    }

    private function notifyBuyerOrganization(
        Tenant $tenant,
        BuyerRequest $record,
        TenantNotificationDispatcher $dispatcher,
        string $title,
        string $body,
    ): void {
        try {
            $emails = OrganizationAuthorizedEmail::withoutGlobalScopes()
                ->where('tenant_id', $tenant->id)
                ->where('organization_id', $record->organization_id)
                ->where('active', true)
                ->pluck('email')
                ->map(fn ($email) => mb_strtolower(trim((string) $email)))
                ->filter()
                ->all();

            $users = ! empty($emails)
                ? User::query()->whereIn(DB::raw('LOWER(email)'), $emails)->where('status', true)->get()
                : collect();

            if ($record->created_by) {
                $creator = User::query()->whereKey($record->created_by)->where('status', true)->first();
                if ($creator) {
                    $users->push($creator);
                }
            }

            $users = $users->unique('id')->values();
            if ($users->isEmpty()) {
                return;
            }

            $dispatcher->dispatch('buyer_request.updated', (int) $tenant->id, $users, [
                'title' => $title,
                'body' => $body,
                'url' => route('buyer.requests.show', ['tenant' => $tenant->slug, 'buyerRequest' => $record->id], false),
                'icon' => 'clipboard-text',
                'action_label' => 'Acompanhar pedido',
                'action_icon' => 'arrow-right',
                'entity_type' => 'buyer_request',
                'entity_id' => $record->id,
            ]);
        } catch (\Throwable $e) {
            Log::warning('Failed to dispatch buyer request update notification', ['error' => $e->getMessage()]);
        }
    }
}
