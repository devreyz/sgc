<?php

namespace App\Http\Controllers\Associate;

use App\Http\Controllers\Controller;
use App\Models\Associate;
use App\Models\BuyerRequest;
use App\Models\BuyerRequestAllocation;
use App\Models\BuyerRequestItem;
use App\Models\BuyerRequestNegotiation;
use App\Models\ProjectAssociate;
use App\Models\Tenant;
use App\Services\BuyerRequestFulfillmentService;
use App\Services\TenantNotificationDispatcher;
use App\Support\PortalNavigation;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;

class AssociateOpportunitiesController extends Controller
{
    public function index(Request $request, BuyerRequestFulfillmentService $fulfillment)
    {
        $associate = $this->currentAssociate();
        $tenant = $this->resolveTenant($request, $associate);

        if (! $associate || ! $tenant) {
            return redirect()->route('associate.dashboard', ['tenant' => $this->tenantSlug($request)]);
        }

        $hasOpenCol = Schema::hasColumn('buyer_requests', 'open_for_members');
        $hasAllocTable = Schema::hasTable('buyer_request_allocations');
        $hasNegTable = Schema::hasTable('buyer_request_negotiations');

        $opportunities = collect();
        $incomingNegotiations = collect();

        if ($hasOpenCol && $hasAllocTable) {
            $eligibleProjectIds = ProjectAssociate::query()
                ->where('tenant_id', $tenant->id)
                ->where('associate_id', $associate->id)
                ->where('status', 'active')
                ->pluck('sales_project_id')
                ->all();

            $requests = BuyerRequest::withoutGlobalScopes()
                ->where('tenant_id', $tenant->id)
                ->whereNull('deleted_at')
                ->where('status', '!=', BuyerRequest::STATUS_CANCELLED)
                ->where(function ($query) use ($eligibleProjectIds) {
                    $query->whereHas('salesProject', fn ($p) => $p->where('restrict_participants', false));
                    if (! empty($eligibleProjectIds)) {
                        $query->orWhereIn('sales_project_id', $eligibleProjectIds);
                    }
                })
                ->where(function ($query) use ($associate) {
                    $query->where('open_for_members', true)
                        ->orWhereHas('allocations', fn ($a) => $a->where('associate_id', $associate->id));
                })
                ->with([
                    'salesProject:id,title,code,restrict_participants',
                    'organization:id,name,short_name',
                    'customer:id,name,trade_name',
                    'items.product:id,name,unit',
                    'items.customer:id,name,trade_name',
                    'items.allocations.associate.user:id,name',
                ])
                ->latest('id')
                ->get();

            $opportunities = $requests->map(function (BuyerRequest $req) use ($fulfillment, $associate) {
                $summary = $fulfillment->summaryForRequest($req);
                $items = collect($summary['items'])->map(function (array $row) use ($associate) {
                    $item = $row['item'];
                    $activeAllocs = $item->allocations->whereNotIn('status', ['cancelled', 'rejected']);
                    $reserved = (float) $activeAllocs->whereIn('status', ['pending', 'approved'])->sum('quantity');
                    $myAlloc = $activeAllocs->firstWhere('associate_id', $associate->id);
                    $others = $activeAllocs->where('associate_id', '!=', $associate->id)->values();

                    return $row + [
                        'reserved_quantity' => $reserved,
                        'available_to_claim' => max(0, (float) $row['pending_quantity'] - $reserved),
                        'my_allocation' => $myAlloc,
                        'other_allocations' => $others,
                    ];
                });

                return [
                    'request' => $req,
                    'items' => $items,
                    'summary' => $summary,
                ];
            });
        }

        if ($hasNegTable) {
            $incomingNegotiations = BuyerRequestNegotiation::withoutGlobalScopes()
                ->where('tenant_id', $tenant->id)
                ->where('to_associate_id', $associate->id)
                ->where('status', BuyerRequestNegotiation::STATUS_PENDING)
                ->with([
                    'item.product:id,name,unit',
                    'item.buyerRequest.organization:id,name,short_name',
                    'fromAssociate.user:id,name',
                ])
                ->latest('id')
                ->get();
        }

        $bentoNavigation = PortalNavigation::make('associate', 'projects', $tenant->slug);

        return view('associate.opportunities', compact(
            'tenant',
            'associate',
            'opportunities',
            'incomingNegotiations',
            'bentoNavigation',
            'hasOpenCol',
            'hasAllocTable',
            'hasNegTable'
        ));
    }

    public function claim(Request $request, Tenant $tenant, int $item, BuyerRequestFulfillmentService $fulfillment, TenantNotificationDispatcher $dispatcher): RedirectResponse
    {
        abort_unless(Schema::hasTable('buyer_request_allocations'), 503, 'Execute as migrations pendentes.');

        $associate = $this->currentAssociate();
        abort_unless($associate && (int) $associate->tenant_id === (int) $tenant->id, 403);

        $reqItem = BuyerRequestItem::withoutGlobalScopes()
            ->where('tenant_id', $tenant->id)
            ->with(['buyerRequest.salesProject', 'product:id,name,unit'])
            ->findOrFail($item);

        $buyerRequest = $reqItem->buyerRequest;
        abort_unless($buyerRequest && $buyerRequest->open_for_members && $buyerRequest->status !== BuyerRequest::STATUS_CANCELLED, 422, 'Este pedido não está aberto para reservas.');

        $data = $request->validate([
            'quantity' => ['required', 'numeric', 'min:0.001'],
            'notes' => ['nullable', 'string', 'max:500'],
        ]);

        $existing = BuyerRequestAllocation::withoutGlobalScopes()
            ->where('tenant_id', $tenant->id)
            ->where('buyer_request_item_id', $reqItem->id)
            ->where('associate_id', $associate->id)
            ->whereIn('status', [BuyerRequestAllocation::STATUS_PENDING, BuyerRequestAllocation::STATUS_APPROVED])
            ->first();

        if ($existing) {
            return back()->with('error', 'Você já possui uma reserva ativa para este produto. Ajuste ou aguarde a aprovação.');
        }

        $itemSummary = $fulfillment->summaryForItem($reqItem);
        $reserved = (float) BuyerRequestAllocation::withoutGlobalScopes()
            ->where('buyer_request_item_id', $reqItem->id)
            ->whereIn('status', [BuyerRequestAllocation::STATUS_PENDING, BuyerRequestAllocation::STATUS_APPROVED])
            ->sum('quantity');
        $available = max(0, (float) $itemSummary['pending_quantity'] - $reserved);

        $requestedClaim = (float) $data['quantity'];
        if ($available > 0 && $requestedClaim > $available + 0.001) {
            return back()->with('error', 'Quantidade acima do saldo livre atual ('.number_format($available, 3, ',', '.').' '.($reqItem->product?->unit ?: '').').');
        }

        $allocation = BuyerRequestAllocation::create([
            'tenant_id' => $tenant->id,
            'buyer_request_id' => $buyerRequest->id,
            'buyer_request_item_id' => $reqItem->id,
            'associate_id' => $associate->id,
            'user_id' => Auth::id(),
            'origin' => BuyerRequestAllocation::ORIGIN_MEMBER_CLAIM,
            'quantity' => $requestedClaim,
            'status' => BuyerRequestAllocation::STATUS_PENDING,
            'notes' => trim((string) ($data['notes'] ?? '')) ?: null,
        ]);

        try {
            $manageUrl = route('delivery.buyer-requests.show', [
                'tenant' => $tenant->slug,
                'buyerRequest' => $buyerRequest->id,
            ], false);

            $dispatcher->dispatchToConfiguredRoles('buyer_request.member_claimed', (int) $tenant->id, [
                'title' => 'Reserva solicitada no pedido #'.$buyerRequest->id,
                'body' => ($associate->display_name ?: 'Produtor').' solicitou reservar '.number_format((float) $allocation->quantity, 3, ',', '.').' '.($reqItem->product?->unit ?: '').' de '.($reqItem->product?->name ?: 'produto').'.',
                'url' => $manageUrl,
                'role_urls' => [
                    'registrador_entregas' => $manageUrl,
                    'admin' => $manageUrl,
                ],
                'icon' => 'hand-raising',
                'action_label' => 'Aprovar reserva',
                'action_icon' => 'check',
            ]);
        } catch (\Throwable $e) {
            Log::warning('Failed to notify member claim', ['error' => $e->getMessage()]);
        }

        return back()->with('success', 'Reserva enviada! Aguarde a aprovação do registrador de entregas.');
    }

    public function updateAllocation(Request $request, Tenant $tenant, int $allocation): RedirectResponse
    {
        $associate = $this->currentAssociate();
        abort_unless($associate && (int) $associate->tenant_id === (int) $tenant->id, 403);

        $alloc = BuyerRequestAllocation::withoutGlobalScopes()
            ->where('tenant_id', $tenant->id)
            ->where('associate_id', $associate->id)
            ->findOrFail($allocation);

        if ($alloc->status !== BuyerRequestAllocation::STATUS_PENDING) {
            return back()->with('error', 'Somente reservas pendentes podem ser alteradas ou canceladas aqui.');
        }

        $action = $request->input('action', 'update');
        if ($action === 'cancel') {
            $alloc->forceFill(['status' => BuyerRequestAllocation::STATUS_CANCELLED])->save();

            return back()->with('success', 'Reserva cancelada.');
        }

        $data = $request->validate(['quantity' => ['required', 'numeric', 'min:0.001']]);
        $alloc->forceFill(['quantity' => $data['quantity']])->save();

        return back()->with('success', 'Quantidade da reserva atualizada.');
    }

    public function proposeNegotiation(Request $request, Tenant $tenant, int $item, TenantNotificationDispatcher $dispatcher): RedirectResponse
    {
        abort_unless(Schema::hasTable('buyer_request_negotiations'), 503, 'Execute as migrations pendentes.');

        $associate = $this->currentAssociate();
        abort_unless($associate && (int) $associate->tenant_id === (int) $tenant->id, 403);

        $reqItem = BuyerRequestItem::withoutGlobalScopes()
            ->where('tenant_id', $tenant->id)
            ->with(['product:id,name,unit', 'buyerRequest'])
            ->findOrFail($item);

        $data = $request->validate([
            'to_associate_id' => ['required', 'integer'],
            'proposed_from_quantity' => ['required', 'numeric', 'min:0.001'],
            'proposed_to_quantity' => ['required', 'numeric', 'min:0.001'],
            'message' => ['nullable', 'string', 'max:500'],
        ]);

        $target = Associate::withoutGlobalScopes()
            ->where('tenant_id', $tenant->id)
            ->with('user:id,name,status')
            ->findOrFail((int) $data['to_associate_id']);

        if ((int) $target->id === (int) $associate->id) {
            return back()->with('error', 'Selecione outro produtor para propor a divisão.');
        }

        BuyerRequestNegotiation::create([
            'tenant_id' => $tenant->id,
            'buyer_request_item_id' => $reqItem->id,
            'from_associate_id' => $associate->id,
            'to_associate_id' => $target->id,
            'proposed_from_quantity' => $data['proposed_from_quantity'],
            'proposed_to_quantity' => $data['proposed_to_quantity'],
            'message' => trim((string) ($data['message'] ?? '')) ?: null,
            'status' => BuyerRequestNegotiation::STATUS_PENDING,
        ]);

        if ($target->user?->status) {
            try {
                $oppUrl = route('associate.opportunities.index', ['tenant' => $tenant->slug], false);
                $dispatcher->dispatch('buyer_request.negotiation_sent', (int) $tenant->id, [$target->user], [
                    'title' => 'Proposta de divisão · '.($reqItem->product?->name ?: 'Produto'),
                    'body' => ($associate->display_name ?: 'Outro produtor').' propôs dividir: '.number_format((float) $data['proposed_from_quantity'], 2, ',', '.').' / '.number_format((float) $data['proposed_to_quantity'], 2, ',', '.').' '.($reqItem->product?->unit ?: '').'.',
                    'url' => $oppUrl,
                    'role_urls' => ['associado' => $oppUrl],
                    'icon' => 'handshake',
                ]);
            } catch (\Throwable $e) {
                Log::warning('Failed to notify negotiation', ['error' => $e->getMessage()]);
            }
        }

        return back()->with('success', 'Proposta de divisão enviada para '.$target->display_name.'.');
    }

    public function respondNegotiation(Request $request, Tenant $tenant, int $negotiation): RedirectResponse
    {
        $associate = $this->currentAssociate();
        abort_unless($associate && (int) $associate->tenant_id === (int) $tenant->id, 403);

        $neg = BuyerRequestNegotiation::withoutGlobalScopes()
            ->where('tenant_id', $tenant->id)
            ->where('to_associate_id', $associate->id)
            ->where('status', BuyerRequestNegotiation::STATUS_PENDING)
            ->with('item')
            ->findOrFail($negotiation);

        $decision = $request->validate(['decision' => ['required', 'in:accepted,rejected']])['decision'];

        DB::transaction(function () use ($neg, $decision, $tenant) {
            $neg->forceFill([
                'status' => $decision,
                'responded_at' => now(),
            ])->save();

            if ($decision === BuyerRequestNegotiation::STATUS_ACCEPTED && $neg->item) {
                foreach ([
                    [$neg->from_associate_id, $neg->proposed_from_quantity],
                    [$neg->to_associate_id, $neg->proposed_to_quantity],
                ] as [$assocId, $qty]) {
                    BuyerRequestAllocation::updateOrCreate(
                        [
                            'tenant_id' => $tenant->id,
                            'buyer_request_id' => $neg->item->buyer_request_id,
                            'buyer_request_item_id' => $neg->item->id,
                            'associate_id' => $assocId,
                        ],
                        [
                            'origin' => BuyerRequestAllocation::ORIGIN_MEMBER_CLAIM,
                            'quantity' => $qty,
                            'status' => BuyerRequestAllocation::STATUS_PENDING,
                            'notes' => 'Acordo entre produtores (aguardando aprovação do registrador).',
                        ]
                    );
                }
            }
        });

        return back()->with('success', $decision === 'accepted'
            ? 'Acordo aceito! As quantidades foram atualizadas e aguardam aprovação do registrador.'
            : 'Proposta recusada.');
    }

    private function currentAssociate(): ?Associate
    {
        $tenantId = (int) session('tenant_id');
        if ($tenantId > 0 && Auth::check()) {
            return Associate::withoutGlobalScopes()
                ->where('tenant_id', $tenantId)
                ->where('user_id', Auth::id())
                ->first();
        }

        return null;
    }

    private function resolveTenant(Request $request, ?Associate $associate): ?Tenant
    {
        $routeTenant = $request->route('tenant');
        if ($routeTenant instanceof Tenant) {
            return $routeTenant;
        }
        $tenantId = $associate?->tenant_id ?? (int) session('tenant_id');

        return $tenantId > 0 ? Tenant::query()->find($tenantId) : null;
    }

    private function tenantSlug(Request $request): string
    {
        $routeTenant = $request->route('tenant');

        return $routeTenant instanceof Tenant ? $routeTenant->slug : (string) $routeTenant;
    }
}
