<?php

namespace App\Http\Controllers\Delivery;

use App\Http\Controllers\Controller;
use App\Models\BuyerProjectLimitRequest;
use App\Models\BuyerRequest;
use App\Models\Organization;
use App\Models\OrganizationAuthorizedEmail;
use App\Models\ProductionDelivery;
use App\Models\SalesProject;
use App\Models\Tenant;
use App\Models\TenantUser;
use App\Models\User;
use App\Services\BuyerRequestFulfillmentService;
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
        $record = BuyerRequest::withoutGlobalScopes()
            ->where('tenant_id', $tenant->id)
            ->whereNull('deleted_at')
            ->with([
                'salesProject:id,tenant_id,title,code,status',
                'organization:id,tenant_id,name,short_name',
                'customer:id,tenant_id,name,trade_name',
                'creator:id,name,email',
                'items.product:id,name,unit',
                'items.customer:id,name,trade_name',
            ] + ($hasWorkflowColumn ? ['assignee:id,name', 'forwarder:id,name'] : []))
            ->findOrFail($buyerRequest);

        $record = $fulfillment->updateStatus($record);
        $record->load([
            'salesProject:id,tenant_id,title,code,status',
            'organization:id,tenant_id,name,short_name',
            'customer:id,tenant_id,name,trade_name',
            'creator:id,name,email',
            'items.product:id,name,unit',
            'items.customer:id,name,trade_name',
        ] + ($hasWorkflowColumn ? ['assignee:id,name', 'forwarder:id,name'] : []));
        $summary = $fulfillment->summaryForRequest($record);
        $registrars = $this->deliveryRegistrars($tenant);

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
            'recentDistributions',
            'hasWorkflowColumn'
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
