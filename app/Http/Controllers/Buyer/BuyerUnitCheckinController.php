<?php

namespace App\Http\Controllers\Buyer;

use App\Http\Controllers\Controller;
use App\Models\BuyerDeliveryConference;
use App\Models\BuyerUnitAuthorization;
use App\Models\CustomerBillingReceipt;
use App\Models\ProductionDelivery;
use App\Models\ProjectDemand;
use App\Models\Tenant;
use App\Services\TenantNotificationDispatcher;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Illuminate\View\View;

class BuyerUnitCheckinController extends Controller
{
    public function show(Request $request, Tenant $tenant, string $token): View
    {
        $authorization = $this->resolveAuthorization($tenant, $token);
        $authorization->forceFill(['last_used_at' => now()])->saveQuietly();

        $customer = $authorization->customer;
        $organization = $authorization->organization;
        $project = $authorization->project;

        $billingsQuery = CustomerBillingReceipt::withoutGlobalScopes()
            ->where('tenant_id', $tenant->id)
            ->where(function ($q) use ($organization, $customer): void {
                $q->where('customer_id', $customer->id);
                if ($organization) {
                    $q->orWhere('organization_id', $organization->id);
                }
            })
            ->when($project, fn ($q) => $q->where('sales_project_id', $project->id))
            ->with('project:id,title,code,receipt_numbering_scope,receipt_number_format,receipt_project_reference')
            ->orderByDesc('issued_at')
            ->orderByDesc('id')
            ->limit(20)
            ->get();

        $selectedReceiptId = $request->integer('receipt_id');
        $selectedReceipt = $selectedReceiptId > 0
            ? $billingsQuery->firstWhere('id', $selectedReceiptId)
            : $billingsQuery->first();

        $expectedItems = $this->expectedItems($tenant, $authorization, $selectedReceipt);

        $recentSubmissions = Schema::hasTable('buyer_delivery_conferences')
            ? BuyerDeliveryConference::withoutGlobalScopes()
                ->where('tenant_id', $tenant->id)
                ->where('customer_id', $customer->id)
                ->when($project, fn ($q) => $q->where('sales_project_id', $project->id))
                ->with(['receipt:id,tenant_id,sales_project_id,receipt_year,receipt_number,receipt_label,tenant_receipt_year,tenant_receipt_number,project_receipt_year,project_receipt_number'])
                ->latest()
                ->limit(12)
                ->get()
            : collect();

        return view('buyer.unit-checkin', [
            'tenant' => $tenant,
            'authorization' => $authorization,
            'organization' => $organization,
            'customer' => $customer,
            'project' => $project,
            'billings' => $billingsQuery,
            'selectedReceipt' => $selectedReceipt,
            'expectedItems' => $expectedItems,
            'recentSubmissions' => $recentSubmissions,
        ]);
    }

    public function store(Request $request, Tenant $tenant, string $token, TenantNotificationDispatcher $dispatcher): RedirectResponse
    {
        $authorization = $this->resolveAuthorization($tenant, $token);
        abort_unless(Schema::hasTable('buyer_delivery_conferences'), 503, 'Atualize as migrations do banco.');

        $validated = $request->validate([
            'kind' => ['required', 'in:delivery_report,conference_request,correction_request'],
            'customer_billing_receipt_id' => ['nullable', 'integer'],
            'delivery_date' => ['nullable', 'date'],
            'submitted_by_name' => ['nullable', 'string', 'max:160'],
            'notes' => ['nullable', 'string', 'max:2000'],
            'items' => ['nullable', 'array', 'max:120'],
            'items.*.product_id' => ['nullable', 'integer'],
            'items.*.product_name' => ['required_with:items.*.received_quantity', 'string', 'max:180'],
            'items.*.unit' => ['nullable', 'string', 'max:30'],
            'items.*.expected_quantity' => ['nullable', 'numeric', 'min:0', 'max:9999999.999'],
            'items.*.received_quantity' => ['nullable', 'numeric', 'min:0', 'max:9999999.999'],
            'items.*.note' => ['nullable', 'string', 'max:300'],
        ]);

        $kind = $validated['kind'];
        if ($kind === BuyerDeliveryConference::KIND_DELIVERY_REPORT) {
            abort_unless($authorization->can_record_deliveries, 403, 'Esta unidade não está autorizada a preencher entregas.');
        } else {
            abort_unless($authorization->can_request_conference, 403, 'Esta unidade não está autorizada a solicitar conferência ou correção.');
        }

        $receiptId = ! empty($validated['customer_billing_receipt_id'])
            ? (int) $validated['customer_billing_receipt_id']
            : null;
        $receipt = null;
        if ($receiptId) {
            $receipt = CustomerBillingReceipt::withoutGlobalScopes()
                ->where('tenant_id', $tenant->id)
                ->where(function ($q) use ($authorization): void {
                    $q->where('customer_id', $authorization->customer_id)
                        ->orWhere('organization_id', $authorization->organization_id);
                })
                ->find($receiptId);
            if (! $receipt) {
                $receiptId = null;
            }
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
            return back()->withInput()->withErrors([
                'items' => 'Informe a quantidade recebida de pelo menos um produto ou escreva uma observação.',
            ]);
        }

        $submittedName = trim((string) ($validated['submitted_by_name'] ?? '')) ?: $authorization->authorized_name;

        $conference = BuyerDeliveryConference::create([
            'tenant_id' => $tenant->id,
            'organization_id' => $authorization->organization_id,
            'sales_project_id' => $receipt?->sales_project_id ?: $authorization->sales_project_id,
            'customer_id' => $authorization->customer_id,
            'customer_billing_receipt_id' => $receiptId,
            'unit_authorization_id' => $authorization->id,
            'kind' => $kind,
            'status' => BuyerDeliveryConference::STATUS_PENDING,
            'delivery_date' => $validated['delivery_date'] ?? now()->toDateString(),
            'submitted_by_name' => $submittedName,
            'items' => $items,
            'notes' => trim((string) ($validated['notes'] ?? '')) ?: null,
        ]);

        $authorization->forceFill(['last_used_at' => now()])->saveQuietly();

        try {
            $dispatcher->dispatchToConfiguredRoles('buyer.delivery_conference.submitted', (int) $tenant->id, [
                'title' => $conference->kindLabel().' recebida',
                'body' => ($authorization->customer?->trade_name ?: $authorization->customer?->name).' enviou: '.$conference->kindLabel().'.',
                'url' => route('delivery.buyer-limit-requests.index', ['tenant' => $tenant->slug], false),
                'entity_type' => 'buyer_delivery_conference',
                'entity_id' => $conference->id,
            ]);
        } catch (\Throwable $e) {
            Log::warning('Failed to dispatch delivery conference notification', ['error' => $e->getMessage()]);
        }

        return back()->with('success', 'Registro enviado com sucesso! A organização e a cooperativa foram notificadas.');
    }

    private function resolveAuthorization(Tenant $tenant, string $token): BuyerUnitAuthorization
    {
        abort_unless(Schema::hasTable('buyer_unit_authorizations'), 404);

        return BuyerUnitAuthorization::withoutGlobalScopes()
            ->where('tenant_id', $tenant->id)
            ->where('token', $token)
            ->where('active', true)
            ->whereNull('revoked_at')
            ->with([
                'organization:id,tenant_id,name,short_name',
                'customer:id,tenant_id,name,trade_name,organization_id',
                'project:id,tenant_id,title,code',
            ])
            ->firstOrFail();
    }

    private function expectedItems(Tenant $tenant, BuyerUnitAuthorization $authorization, ?CustomerBillingReceipt $selectedReceipt)
    {
        if ($selectedReceipt) {
            $deliveryIds = collect($selectedReceipt->delivery_ids ?? [])->map(fn ($id): int => (int) $id)->filter()->unique()->values();
            $rows = ProductionDelivery::withoutGlobalScopes()
                ->where('tenant_id', $tenant->id)
                ->whereNull('deleted_at')
                ->where('customer_id', $authorization->customer_id)
                ->where(function ($q) use ($selectedReceipt, $deliveryIds): void {
                    $q->where('billing_receipt_id', $selectedReceipt->id);
                    if ($deliveryIds->isNotEmpty()) {
                        $q->orWhereIn('id', $deliveryIds->all());
                    }
                })
                ->with(['product' => fn ($q) => $q->withoutGlobalScopes()->select(['id', 'tenant_id', 'name', 'unit'])])
                ->get();

            if ($rows->isNotEmpty()) {
                return $rows->groupBy('product_id')->map(function ($group): array {
                    $first = $group->first();

                    return [
                        'product_id' => (int) $first->product_id,
                        'product_name' => (string) ($first->product?->name ?? 'Produto'),
                        'unit' => (string) ($first->product?->unit ?? 'un'),
                        'expected_quantity' => round((float) $group->sum('quantity'), 3),
                    ];
                })->values();
            }

            $lines = collect($selectedReceipt->documentLines());
            if ($lines->isNotEmpty()) {
                return $lines->map(fn (array $line): array => [
                    'product_id' => isset($line['product_id']) ? (int) $line['product_id'] : null,
                    'product_name' => (string) ($line['product'] ?? 'Produto'),
                    'unit' => (string) ($line['unit'] ?? 'un'),
                    'expected_quantity' => round((float) ($line['quantity'] ?? 0), 3),
                ])->values();
            }
        }

        if ($authorization->sales_project_id) {
            return ProjectDemand::withoutGlobalScopes()
                ->where('sales_project_id', $authorization->sales_project_id)
                ->where(function ($q) use ($authorization): void {
                    $q->whereNull('customer_id')->orWhere('customer_id', $authorization->customer_id);
                })
                ->with(['product' => fn ($q) => $q->withoutGlobalScopes()->select(['id', 'tenant_id', 'name', 'unit'])])
                ->get()
                ->map(fn (ProjectDemand $demand): array => [
                    'product_id' => (int) $demand->product_id,
                    'product_name' => (string) ($demand->product?->name ?? 'Produto'),
                    'unit' => (string) ($demand->product?->unit ?? 'un'),
                    'expected_quantity' => round((float) $demand->target_quantity, 3),
                ])->values();
        }

        return collect();
    }
}
