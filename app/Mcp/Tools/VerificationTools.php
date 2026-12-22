<?php

namespace App\Mcp\Tools;

use App\Enums\BillingStatus;
use App\Enums\CustomerReceiptStatus;
use App\Enums\DeliveryConferenceStatus;
use App\Enums\DeliveryStatus;
use App\Enums\ProjectStatus;
use App\Mcp\McpContext;
use App\Mcp\McpFriendlyFormatter;
use App\Models\Associate;
use App\Models\CustomerBillingReceipt;
use App\Models\DeliveryConferenceSheet;
use App\Models\McpStagedOperation;
use App\Models\Product;
use App\Models\ProductionDelivery;
use App\Models\ProjectAssociateProductLimit;
use App\Models\SalesProject;
use App\Models\ServiceOrder;
use App\Services\DeliveryConferenceSheetService;
use App\Services\DeliveryProjectIntegrityService;
use App\Services\Planning\QuantityMassConverter;
use App\Services\TenantIdentityService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

final class VerificationTools implements McpToolProvider
{
    public function definitions(McpContext $context): array
    {
        return [
            [
                'name' => 'verify_project_data',
                'description' => 'Verifica em linguagem simples a situação e as pendências de um projeto de venda: inconsistências urgentes e alertas, possíveis duplicidades, sobre-distribuições, distribuições sem preço, divergências de faturamento, folhas de conferência desatualizadas, limites ultrapassados, entregas pendentes, saldo a distribuir, peso pronto para faturar e contagem de DAP/CAF vencidas ou a vencer (sem expor documentos ou IDs de membros).',
                'scope' => 'mcp:read',
                'write' => false,
                'inputSchema' => [
                    'type' => 'object',
                    'properties' => (object) [
                        'sales_project_id' => ['type' => 'integer', 'minimum' => 1],
                        'associate_id' => ['type' => 'integer', 'minimum' => 1],
                        'member_query' => ['type' => 'string', 'maxLength' => 120],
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
        } elseif (! $associateId && filled($arguments['member_query'] ?? null)) {
            $resolved = McpLookup::resolveAssociate($context, null, (string) $arguments['member_query'], $project);
            if ($resolved['status'] !== 'resolved') {
                return [
                    'situacao' => 'Mais de um membro encontrado ou nenhum corresponde à busca',
                    'mensagem' => 'Não foi possível identificar um único membro com esse nome ou apelido. Peça para o usuário confirmar pelo nome ou apelido.',
                    'candidates' => $resolved['candidates'] ?? [],
                ];
            }
            $associateId = (int) $resolved['model']->id;
        }

        $inspection = app(DeliveryProjectIntegrityService::class)->inspect($tenantId, $project, $associateId);

        $formatIssue = fn (array $item): array => array_filter([
            'titulo' => (string) ($item['title'] ?? ''),
            'mensagem' => (string) ($item['message'] ?? ''),
            'acao_sugerida' => (string) ($item['action'] ?? ''),
            'membro' => $item['associate_name'] ?? null,
        ], fn (mixed $v): bool => $v !== null && $v !== '');

        $filteredIssues = [
            'urgentes' => $severity === 'warning' ? [] : array_map($formatIssue, $inspection['critical']),
            'alertas' => $severity === 'critical' ? [] : array_map($formatIssue, $inspection['warning']),
            'informativos' => $severity === 'all' ? array_map($formatIssue, $inspection['info']) : [],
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
        $duplicateRows = DB::table('production_deliveries')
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
            ->get();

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
                $billingMismatches[] = [
                    'distribution_id' => (int) $child->id,
                    'motivo' => McpFriendlyFormatter::billingMismatchLabel('billed_without_receipt_id'),
                ];
            } elseif ($rid !== null && ! in_array($rid, $existingReceipts, true)) {
                $billingMismatches[] = [
                    'distribution_id' => (int) $child->id,
                    'motivo' => McpFriendlyFormatter::billingMismatchLabel('receipt_not_found'),
                ];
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
                    $staleConferenceSheets[] = [
                        'numero' => $sheet->number,
                        'situacao' => McpFriendlyFormatter::conferenceStatusLabel($sheet->status?->value),
                    ];
                }
            }
        }

        $quotaBreachRows = [];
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
                    $quotaBreachRows[] = [
                        'associate_id' => (int) $limit->associate_id,
                        'product_id' => (int) $limit->product_id,
                        'max_quantity' => (float) $limit->max_quantity,
                        'delivered_quantity' => round($delivered, 4),
                        'excess' => round($delivered - (float) $limit->max_quantity, 4),
                    ];
                }
            }
        }

        $refAssociateIds = collect($duplicateRows)->pluck('associate_id')
            ->merge(collect($quotaBreachRows)->pluck('associate_id'))
            ->filter()->unique()->values()->all();
        $refProductIds = collect($duplicateRows)->pluck('product_id')
            ->merge(collect($quotaBreachRows)->pluck('product_id'))
            ->filter()->unique()->values()->all();

        $associatesById = $refAssociateIds === []
            ? collect()
            : Associate::withoutGlobalScopes()
                ->where('tenant_id', $tenantId)
                ->whereIn('id', $refAssociateIds)
                ->get(['id', 'tenant_id', 'user_id', 'nickname'])
                ->keyBy('id');

        if ($associatesById->isNotEmpty()) {
            app(TenantIdentityService::class)->namesForAssociates($associatesById->values());
        }

        $productsById = $refProductIds === []
            ? collect()
            : Product::withoutGlobalScopes()
                ->where('tenant_id', $tenantId)
                ->whereIn('id', $refProductIds)
                ->get(['id', 'name', 'unit'])
                ->keyBy('id');

        $duplicates = $duplicateRows->map(function ($row) use ($associatesById, $productsById): array {
            $assoc = $associatesById->get((int) $row->associate_id);
            $prod = $productsById->get((int) $row->product_id);

            return array_filter([
                'membro' => $assoc?->display_name ?? $assoc?->nickname ?? 'Membro',
                'apelido' => $assoc?->nickname ?: null,
                'produto' => $prod?->name ?? 'Produto',
                'unidade' => $prod?->unit ?: 'un',
                'data_entrega' => (string) $row->delivery_date,
                'quantidade' => (float) $row->quantity,
                'ocorrencias' => (int) $row->total,
            ], fn (mixed $v): bool => $v !== null);
        })->values()->all();

        $quotaBreaches = array_map(function (array $row) use ($associatesById, $productsById): array {
            $assoc = $associatesById->get($row['associate_id']);
            $prod = $productsById->get($row['product_id']);

            return array_filter([
                'membro' => $assoc?->display_name ?? $assoc?->nickname ?? 'Membro',
                'apelido' => $assoc?->nickname ?: null,
                'produto' => $prod?->name ?? 'Produto',
                'unidade' => $prod?->unit ?: 'un',
                'limite_maximo' => $row['max_quantity'],
                'quantidade_entregue' => $row['delivered_quantity'],
                'excedente' => $row['excess'],
            ], fn (mixed $v): bool => $v !== null);
        }, $quotaBreachRows);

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

        $healthLabel = McpFriendlyFormatter::healthStatusLabel($healthStatus);
        $resumoProjeto = match ($healthStatus) {
            'critical' => "O projeto \"{$project->title}\" exige ação urgente: há {$criticalTotal} ponto(s) urgente(s) e {$warningTotal} alerta(s) para revisar.",
            'attention' => "O projeto \"{$project->title}\" requer atenção: há {$warningTotal} alerta(s) e {$dapExpired} cadastro(s) com DAP/CAF vencida.",
            default => "O projeto \"{$project->title}\" está com tudo em ordem no momento.",
        };

        return [
            'organization' => ['id' => $tenantId, 'name' => (string) $context->tenant->name],
            'project' => [
                'sales_project_id' => (int) $project->id,
                'title' => (string) $project->title,
                'situacao' => McpFriendlyFormatter::projectStatusLabel($project->status?->value),
            ],
            'situacao_geral' => $healthLabel,
            'resumo' => $resumoProjeto,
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
            ->map->count();

        $activeProjectsCount = (int) ($projectsByStatus[ProjectStatus::ACTIVE->value] ?? 0);
        $projectsByStatusFriendly = [];
        foreach ($projectsByStatus as $statusKey => $total) {
            $label = McpFriendlyFormatter::projectStatusLabel((string) $statusKey);
            $projectsByStatusFriendly[$label] = ($projectsByStatusFriendly[$label] ?? 0) + (int) $total;
        }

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

        $healthLabel = McpFriendlyFormatter::healthStatusLabel($healthStatus);
        $resumoOrg = match ($healthStatus) {
            'critical' => "A organização {$context->tenant->name} exige ação urgente: há {$zeroPriceCount} distribuição(ões) sem preço aguardando faturamento.",
            'attention' => "A organização {$context->tenant->name} requer atenção: há {$pendingDeliveries} entrega(s) aguardando aprovação, {$openConferences} folha(s) de conferência em aberto e {$dapExpired} cadastro(s) com DAP/CAF vencida.",
            default => "A organização {$context->tenant->name} está com tudo em ordem no momento.",
        };

        return [
            'organization' => ['id' => $tenantId, 'name' => (string) $context->tenant->name],
            'situacao_geral' => $healthLabel,
            'resumo' => $resumoOrg,
            'projetos_por_situacao' => $projectsByStatusFriendly,
            'active_projects_count' => $activeProjectsCount,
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
