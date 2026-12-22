<?php

namespace App\Mcp\Tools;

use App\Enums\BillingStatus;
use App\Enums\CustomerReceiptStatus;
use App\Enums\DeliveryConferenceStatus;
use App\Enums\DeliveryStatus;
use App\Enums\ProjectStatus;
use App\Mcp\McpContext;
use App\Models\Associate;
use App\Models\CustomerBillingReceipt;
use App\Models\DeliveryConferenceSheet;
use App\Models\McpStagedOperation;
use App\Models\ProductionDelivery;
use App\Models\ProjectAssociateProductLimit;
use App\Models\SalesProject;
use App\Models\ServiceOrder;
use App\Services\DeliveryConferenceSheetService;
use App\Services\DeliveryProjectIntegrityService;
use App\Services\Planning\QuantityMassConverter;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

final class VerificationTools implements McpToolProvider
{
    public function definitions(McpContext $context): array
    {
        return [
            [
                'name' => 'verify_project_data',
                'description' => 'Audita dados de um projeto de venda: inconsistências críticas/alertas (DeliveryProjectIntegrityService), duplicidades potenciais, sobre-distribuições, distribuições sem preço, divergências de faturamento, folhas de conferência desatualizadas, estouro de cotas, entregas pendentes, saldo não distribuído, peso pronto para faturar e contagem de DAP/CAF vencidas ou a vencer (sem expor documentos).',
                'scope' => 'mcp:read',
                'write' => false,
                'inputSchema' => [
                    'type' => 'object',
                    'properties' => (object) [
                        'sales_project_id' => ['type' => 'integer', 'minimum' => 1],
                        'associate_id' => ['type' => 'integer', 'minimum' => 1],
                        'severity' => ['type' => 'string', 'enum' => ['all', 'critical', 'warning']],
                    ],
                    'required' => ['sales_project_id'],
                    'additionalProperties' => false,
                ],
                'annotations' => ['readOnlyHint' => true, 'destructiveHint' => false, 'idempotentHint' => true, 'openWorldHint' => false],
            ],
            [
                'name' => 'verify_tenant_health',
                'description' => 'Executa verificação completa de saúde e integridade de TODA a organização conectada: projetos por status, pendências de aprovação, saldos a distribuir, distribuições não faturadas (peso em kg/toneladas), faturamentos e folhas em aberto, ordens de serviço abertas, alertas de DAP/CAF e ações MCP recentes.',
                'scope' => 'mcp:read',
                'write' => false,
                'inputSchema' => [
                    'type' => 'object',
                    'properties' => (object) [],
                    'required' => [],
                    'additionalProperties' => false,
                ],
                'annotations' => ['readOnlyHint' => true, 'destructiveHint' => false, 'idempotentHint' => true, 'openWorldHint' => false],
            ],
        ];
    }

    public function execute(McpContext $context, string $tool, array $arguments): array
    {
        return match ($tool) {
            'verify_project_data' => $this->verifyProject($context, $arguments),
            'verify_tenant_health' => $this->verifyTenantHealth($context),
        };
    }

    private function verifyProject(McpContext $context, array $arguments): array
    {
        $tenantId = (int) $context->tenant->id;
        $project = McpLookup::project($context, (int) $arguments['sales_project_id']);
        $severity = (string) ($arguments['severity'] ?? 'all');
        $associateId = isset($arguments['associate_id']) ? (int) $arguments['associate_id'] : null;

        $isOperator = $context->hasRole(['registrador_entregas', 'visualizador_entregas', 'financeiro', 'tesoureiro', 'contador']);
        if (! $isOperator) {
            $associateId = $context->associate?->id ?? -1;
        }

        $inspection = app(DeliveryProjectIntegrityService::class)->inspect($tenantId, $project, $associateId);

        $filteredIssues = [
            'critical' => $severity === 'warning' ? [] : $inspection['critical'],
            'warning' => $severity === 'critical' ? [] : $inspection['warning'],
            'info' => $severity === 'all' ? $inspection['info'] : [],
        ];

        $pendingDeliveries = ProductionDelivery::withoutGlobalScopes()
            ->where('tenant_id', $tenantId)
            ->where('sales_project_id', $project->id)
            ->whereNull('parent_delivery_id')
            ->whereNull('deleted_at')
            ->where('status', DeliveryStatus::PENDING->value)
            ->when($associateId, fn ($q) => $q->where('associate_id', $associateId))
            ->count();

        $approvedParents = ProductionDelivery::withoutGlobalScopes()
            ->where('tenant_id', $tenantId)
            ->where('sales_project_id', $project->id)
            ->whereNull('parent_delivery_id')
            ->whereNull('deleted_at')
            ->where('status', DeliveryStatus::APPROVED->value)
            ->when($associateId, fn ($q) => $q->where('associate_id', $associateId))
            ->with(['distributions' => fn ($q) => $q->where('tenant_id', $tenantId)
                ->whereNull('deleted_at')
                ->whereNotIn('status', [DeliveryStatus::REJECTED->value, DeliveryStatus::CANCELLED->value])])
            ->get(['id', 'quantity']);

        $undistributedCount = 0;
        $overDistributed = [];
        foreach ($approvedParents as $parent) {
            $dist = $parent->distributions->reduce(fn (string $sum, $d) => bcadd($sum, (string) $d->quantity, 4), '0');
            if (bccomp((string) $parent->quantity, $dist, 4) > 0) {
                $undistributedCount++;
            } elseif (bccomp($dist, bcadd((string) $parent->quantity, '0.0005', 4), 4) > 0) {
                $overDistributed[] = [
                    'parent_delivery_id' => (int) $parent->id,
                    'parent_quantity' => (float) $parent->quantity,
                    'distributed_quantity' => (float) $dist,
                ];
            }
        }

        $unbilledDistributions = ProductionDelivery::withoutGlobalScopes()
            ->where('tenant_id', $tenantId)
            ->where('sales_project_id', $project->id)
            ->whereNotNull('parent_delivery_id')
            ->whereNull('deleted_at')
            ->where('status', DeliveryStatus::APPROVED->value)
            ->where('billing_status', BillingStatus::UNBILLED->value)
            ->whereNull('billing_receipt_id')
            ->when($associateId, fn ($q) => $q->where('associate_id', $associateId))
            ->with('product:id,unit')
            ->get(['id', 'product_id', 'quantity', 'unit_price']);

        $converter = app(QuantityMassConverter::class);
        $readyWeightKg = '0';
        $readyGross = '0';
        foreach ($unbilledDistributions as $dist) {
            $readyGross = bcadd($readyGross, bcmul((string) $dist->quantity, (string) $dist->unit_price, 4), 4);
            $factor = $converter->factor($dist->product?->unit);
            if ($factor !== null) {
                $kg = bcdiv(bcmul((string) $dist->quantity, $factor, 6), '1000', 4);
                $readyWeightKg = bcadd($readyWeightKg, $kg, 4);
            }
        }

        $openConferences = DeliveryConferenceSheet::withoutGlobalScopes()
            ->where('tenant_id', $tenantId)
            ->where('sales_project_id', $project->id)
            ->whereIn('status', [DeliveryConferenceStatus::DRAFT->value, DeliveryConferenceStatus::ISSUED->value, DeliveryConferenceStatus::CORRECTION_REQUESTED->value])
            ->count();

        $openBillings = CustomerBillingReceipt::withoutGlobalScopes()
            ->where('tenant_id', $tenantId)
            ->where('sales_project_id', $project->id)
            ->whereIn('status', [CustomerReceiptStatus::DRAFT->value, CustomerReceiptStatus::PENDING_PAYMENT->value])
            ->count();

        // Extended integrity checks
        $duplicates = DB::table('production_deliveries')
            ->select('associate_id', 'product_id', 'delivery_date', 'quantity', DB::raw('COUNT(*) as total'))
            ->where('tenant_id', $tenantId)
            ->where('sales_project_id', $project->id)
            ->whereNull('parent_delivery_id')
            ->whereNull('deleted_at')
            ->whereNotIn('status', [DeliveryStatus::REJECTED->value, DeliveryStatus::CANCELLED->value])
            ->when($associateId, fn ($q) => $q->where('associate_id', $associateId))
            ->groupBy('associate_id', 'product_id', 'delivery_date', 'quantity')
            ->havingRaw('COUNT(*) > 1')
            ->limit(25)
            ->get()
            ->map(function ($row) use ($tenantId, $project): array {
                $ids = DB::table('production_deliveries')
                    ->where('tenant_id', $tenantId)
                    ->where('sales_project_id', $project->id)
                    ->whereNull('parent_delivery_id')
                    ->whereNull('deleted_at')
                    ->whereNotIn('status', [DeliveryStatus::REJECTED->value, DeliveryStatus::CANCELLED->value])
                    ->where('associate_id', $row->associate_id)
                    ->where('product_id', $row->product_id)
                    ->where('delivery_date', $row->delivery_date)
                    ->where('quantity', $row->quantity)
                    ->pluck('id')
                    ->map(fn ($id) => (int) $id)
                    ->all();

                return [
                    'associate_id' => (int) $row->associate_id,
                    'product_id' => (int) $row->product_id,
                    'delivery_date' => (string) $row->delivery_date,
                    'quantity' => (float) $row->quantity,
                    'count' => (int) $row->total,
                    'delivery_ids' => $ids,
                ];
            })
            ->all();

        $zeroPricedIds = ProductionDelivery::withoutGlobalScopes()
            ->where('tenant_id', $tenantId)
            ->where('sales_project_id', $project->id)
            ->whereNotNull('parent_delivery_id')
            ->whereNull('deleted_at')
            ->where('status', DeliveryStatus::APPROVED->value)
            ->when($associateId, fn ($q) => $q->where('associate_id', $associateId))
            ->where(function ($q): void {
                $q->where('unit_price', '<=', 0)->orWhere('quantity', '<=', 0);
            })
            ->limit(50)
            ->pluck('id')
            ->map(fn ($id) => (int) $id)
            ->all();

        $billingMismatches = [];
        $childRows = ProductionDelivery::withoutGlobalScopes()
            ->where('tenant_id', $tenantId)
            ->where('sales_project_id', $project->id)
            ->whereNotNull('parent_delivery_id')
            ->whereNull('deleted_at')
            ->when($associateId, fn ($q) => $q->where('associate_id', $associateId))
            ->get(['id', 'billing_status', 'billing_receipt_id']);

        $receiptIds = $childRows->pluck('billing_receipt_id')->filter()->unique()->values()->all();
        $existingReceipts = ($receiptIds !== [] && Schema::hasTable('customer_billing_receipts'))
            ? CustomerBillingReceipt::withoutGlobalScopes()->where('tenant_id', $tenantId)->whereIn('id', $receiptIds)->pluck('id')->map(fn ($id) => (int) $id)->all()
            : [];

        foreach ($childRows as $child) {
            $status = $child->billing_status instanceof \BackedEnum ? $child->billing_status->value : (string) $child->billing_status;
            $rid = $child->billing_receipt_id ? (int) $child->billing_receipt_id : null;
            if ($status === BillingStatus::BILLED->value && $rid === null) {
                $billingMismatches[] = ['distribution_id' => (int) $child->id, 'reason' => 'billed_without_receipt_id'];
            } elseif ($rid !== null && ! in_array($rid, $existingReceipts, true)) {
                $billingMismatches[] = ['distribution_id' => (int) $child->id, 'reason' => 'receipt_not_found', 'billing_receipt_id' => $rid];
            }
        }

        $staleConferenceSheets = [];
        if (Schema::hasTable('delivery_conference_sheets')) {
            $sheetService = app(DeliveryConferenceSheetService::class);
            $activeSheets = DeliveryConferenceSheet::withoutGlobalScopes()
                ->where('tenant_id', $tenantId)
                ->where('sales_project_id', $project->id)
                ->whereIn('status', [DeliveryConferenceStatus::ISSUED->value, DeliveryConferenceStatus::APPROVED->value])
                ->get();
            foreach ($activeSheets as $sheet) {
                if (! $sheetService->isCurrentlyValid($sheet)) {
                    $staleConferenceSheets[] = ['sheet_id' => (int) $sheet->id, 'number' => $sheet->number, 'status' => $sheet->status?->value];
                }
            }
        }

        $quotaBreaches = [];
        if (Schema::hasTable('project_associate_product_limits')) {
            $limits = ProjectAssociateProductLimit::withoutGlobalScopes()
                ->where('tenant_id', $tenantId)
                ->where('sales_project_id', $project->id)
                ->where('status', 'active')
                ->when($associateId, fn ($q) => $q->where('associate_id', $associateId))
                ->get(['associate_id', 'product_id', 'max_quantity']);

            foreach ($limits as $limit) {
                $delivered = (float) ProductionDelivery::withoutGlobalScopes()
                    ->where('tenant_id', $tenantId)
                    ->where('sales_project_id', $project->id)
                    ->where('associate_id', $limit->associate_id)
                    ->where('product_id', $limit->product_id)
                    ->whereNull('parent_delivery_id')
                    ->whereNull('deleted_at')
                    ->whereNotIn('status', [DeliveryStatus::REJECTED->value, DeliveryStatus::CANCELLED->value])
                    ->sum('quantity');

                if ($delivered > (float) $limit->max_quantity + 0.0005) {
                    $quotaBreaches[] = [
                        'associate_id' => (int) $limit->associate_id,
                        'product_id' => (int) $limit->product_id,
                        'max_quantity' => (float) $limit->max_quantity,
                        'delivered_quantity' => round($delivered, 4),
                        'excess' => round($delivered - (float) $limit->max_quantity, 4),
                    ];
                }
            }
        }

        $dapExpired = 0;
        $dapExpiringSoon = 0;
        if (! $associateId || $context->hasRole(['registrador_entregas', 'financeiro', 'tesoureiro'])) {
            $dapQuery = Associate::withoutGlobalScopes()
                ->where('tenant_id', $tenantId)
                ->whereNull('deleted_at')
                ->whereNotNull('dap_caf_expiry')
                ->when($associateId, fn ($q) => $q->whereKey($associateId));

            $dapExpired = (clone $dapQuery)->whereDate('dap_caf_expiry', '<', now()->toDateString())->count();
            $dapExpiringSoon = (clone $dapQuery)
                ->whereDate('dap_caf_expiry', '>=', now()->toDateString())
                ->whereDate('dap_caf_expiry', '<=', now()->addDays(30)->toDateString())
                ->count();
        }

        $criticalTotal = (int) ($inspection['counts']['critical'] ?? 0)
            + count($overDistributed)
            + count($billingMismatches);
        $warningTotal = (int) ($inspection['counts']['warning'] ?? 0)
            + count($duplicates)
            + count($zeroPricedIds)
            + count($staleConferenceSheets)
            + count($quotaBreaches);

        $healthStatus = match (true) {
            $criticalTotal > 0 => 'critical',
            $warningTotal > 0 || $dapExpired > 0 => 'attention',
            default => 'healthy',
        };

        return [
            'organization' => ['id' => $tenantId, 'name' => (string) $context->tenant->name],
            'project' => ['sales_project_id' => (int) $project->id, 'title' => (string) $project->title, 'status' => $project->status?->value],
            'health_status' => $healthStatus,
            'counts' => $inspection['counts'],
            'operational_summary' => [
                'pending_deliveries_to_approve' => $pendingDeliveries,
                'approved_deliveries_with_balance' => $undistributedCount,
                'unbilled_distributions_count' => $unbilledDistributions->count(),
                'unbilled_weight_kg' => (float) $readyWeightKg,
                'unbilled_estimated_gross' => (float) $readyGross,
                'open_conference_sheets' => $openConferences,
                'open_customer_billings' => $openBillings,
                'members_with_expired_dap_caf' => $dapExpired,
                'members_with_dap_caf_expiring_30d' => $dapExpiringSoon,
            ],
            'extended_integrity' => [
                'counts' => [
                    'possible_duplicate_groups' => count($duplicates),
                    'over_distributed_parents' => count($overDistributed),
                    'zero_or_invalid_priced_distributions' => count($zeroPricedIds),
                    'billing_status_mismatches' => count($billingMismatches),
                    'stale_conference_sheets' => count($staleConferenceSheets),
                    'quota_breaches' => count($quotaBreaches),
                ],
                'possible_duplicate_deliveries' => $duplicates,
                'over_distributed_parents' => array_slice($overDistributed, 0, 25),
                'zero_or_invalid_priced_distribution_ids' => $zeroPricedIds,
                'billing_status_mismatches' => array_slice($billingMismatches, 0, 25),
                'stale_conference_sheets' => array_slice($staleConferenceSheets, 0, 25),
                'quota_breaches' => array_slice($quotaBreaches, 0, 25),
            ],
            'issues' => $filteredIssues,
        ];
    }

    private function verifyTenantHealth(McpContext $context): array
    {
        $tenantId = (int) $context->tenant->id;

        $projectsByStatus = SalesProject::withoutGlobalScopes()
            ->where('tenant_id', $tenantId)
            ->whereNull('deleted_at')
            ->get(['id', 'status'])
            ->groupBy(fn (SalesProject $p) => $p->status?->value ?? 'unknown')
            ->map->count()
            ->all();

        $pendingDeliveries = ProductionDelivery::withoutGlobalScopes()
            ->where('tenant_id', $tenantId)
            ->whereNull('parent_delivery_id')
            ->whereNull('deleted_at')
            ->where('status', DeliveryStatus::PENDING->value)
            ->count();

        $unbilledDistributions = ProductionDelivery::withoutGlobalScopes()
            ->where('tenant_id', $tenantId)
            ->whereNotNull('parent_delivery_id')
            ->whereNull('deleted_at')
            ->where('status', DeliveryStatus::APPROVED->value)
            ->where('billing_status', BillingStatus::UNBILLED->value)
            ->whereNull('billing_receipt_id')
            ->with('product:id,unit')
            ->get(['id', 'product_id', 'quantity', 'unit_price']);

        $converter = app(QuantityMassConverter::class);
        $readyWeightKg = '0';
        $readyGross = '0';
        $zeroPriceCount = 0;
        foreach ($unbilledDistributions as $dist) {
            if ((float) $dist->unit_price <= 0) {
                $zeroPriceCount++;
            }
            $readyGross = bcadd($readyGross, bcmul((string) $dist->quantity, (string) $dist->unit_price, 4), 4);
            $factor = $converter->factor($dist->product?->unit);
            if ($factor !== null) {
                $kg = bcdiv(bcmul((string) $dist->quantity, $factor, 6), '1000', 4);
                $readyWeightKg = bcadd($readyWeightKg, $kg, 4);
            }
        }

        $openBillings = Schema::hasTable('customer_billing_receipts')
            ? CustomerBillingReceipt::withoutGlobalScopes()
                ->where('tenant_id', $tenantId)
                ->whereIn('status', [CustomerReceiptStatus::DRAFT->value, CustomerReceiptStatus::PENDING_PAYMENT->value])
                ->count()
            : 0;

        $openConferences = Schema::hasTable('delivery_conference_sheets')
            ? DeliveryConferenceSheet::withoutGlobalScopes()
                ->where('tenant_id', $tenantId)
                ->whereIn('status', [DeliveryConferenceStatus::DRAFT->value, DeliveryConferenceStatus::ISSUED->value, DeliveryConferenceStatus::CORRECTION_REQUESTED->value])
                ->count()
            : 0;

        $openServiceOrders = Schema::hasTable('service_orders')
            ? ServiceOrder::withoutGlobalScopes()
                ->where('tenant_id', $tenantId)
                ->whereIn('operational_status', ['scheduled', 'in_progress', 'submitted'])
                ->count()
            : 0;

        $dapExpired = 0;
        $dapExpiringSoon = 0;
        if (Schema::hasTable('associates')) {
            $dapQuery = Associate::withoutGlobalScopes()
                ->where('tenant_id', $tenantId)
                ->whereNull('deleted_at')
                ->whereNotNull('dap_caf_expiry');
            $dapExpired = (clone $dapQuery)->whereDate('dap_caf_expiry', '<', now()->toDateString())->count();
            $dapExpiringSoon = (clone $dapQuery)
                ->whereDate('dap_caf_expiry', '>=', now()->toDateString())
                ->whereDate('dap_caf_expiry', '<=', now()->addDays(30)->toDateString())
                ->count();
        }

        $recentCommittedOps = McpStagedOperation::query()
            ->where('tenant_id', $tenantId)
            ->where('status', 'committed')
            ->where('committed_at', '>=', now()->subDays(7))
            ->count();

        $healthStatus = match (true) {
            $zeroPriceCount > 0 => 'critical',
            $pendingDeliveries > 0 || $dapExpired > 0 || $openConferences > 0 => 'attention',
            default => 'healthy',
        };

        return [
            'organization' => ['id' => $tenantId, 'name' => (string) $context->tenant->name],
            'health_status' => $healthStatus,
            'projects_by_status' => $projectsByStatus,
            'active_projects_count' => (int) ($projectsByStatus[ProjectStatus::ACTIVE->value] ?? 0),
            'metrics' => [
                'pending_deliveries_to_approve' => $pendingDeliveries,
                'unbilled_distributions_count' => $unbilledDistributions->count(),
                'unbilled_weight_kg' => (float) $readyWeightKg,
                'unbilled_weight_tons' => round((float) $readyWeightKg / 1000.0, 4),
                'unbilled_estimated_gross' => (float) $readyGross,
                'zero_priced_unbilled_distributions' => $zeroPriceCount,
                'open_customer_billings' => $openBillings,
                'open_conference_sheets' => $openConferences,
                'open_service_orders' => $openServiceOrders,
                'members_with_expired_dap_caf' => $dapExpired,
                'members_with_dap_caf_expiring_30d' => $dapExpiringSoon,
                'mcp_committed_operations_last_7d' => $recentCommittedOps,
            ],
        ];
    }
}
