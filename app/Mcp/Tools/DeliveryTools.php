<?php

namespace App\Mcp\Tools;

use App\Enums\DeliveryStatus;
use App\Enums\ProjectStatus;
use App\Mcp\McpContext;
use App\Mcp\McpFriendlyFormatter;
use App\Mcp\StagedOperationService;
use App\Models\Associate;
use App\Models\McpStagedOperation;
use App\Models\Product;
use App\Models\ProductionDelivery;
use App\Models\SalesProject;
use App\Services\AssociateProjectLimitService;
use App\Services\DeliveryCommands;
use App\Services\PricingService;
use App\Services\ProjectDistributionCustomerService;
use App\Services\TenantIdentityService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

final class DeliveryTools implements McpToolProvider
{
    public function __construct(private readonly StagedOperationService $staging)
    {
        $this->staging->registerHandler('delivery.batch_create', fn (McpContext $ctx, McpStagedOperation $op) => $this->commitBatch($ctx, $op));
        $this->staging->registerHandler('delivery.batch_approve', fn (McpContext $ctx, McpStagedOperation $op) => $this->commitApprove($ctx, $op));
        $this->staging->registerHandler('delivery.batch_reject', fn (McpContext $ctx, McpStagedOperation $op) => $this->commitReject($ctx, $op));
    }

    public function definitions(McpContext $context): array
    {
        $tools = [
            [
                'name' => 'list_deliveries',
                'description' => 'Lista entregas da organização ativa com filtros de projeto, membro (nome ou apelido), produto, status, período e saldo físico disponível. Membros comuns veem apenas as próprias entregas.',
                'scope' => 'mcp:deliveries',
                'write' => false,
                'inputSchema' => [
                    'type' => 'object',
                    'properties' => (object) [
                        'sales_project_id' => ['type' => 'integer', 'minimum' => 1],
                        'associate_id' => ['type' => 'integer', 'minimum' => 1],
                        'member_query' => ['type' => 'string', 'maxLength' => 120],
                        'product_id' => ['type' => 'integer', 'minimum' => 1],
                        'status' => ['type' => 'string', 'enum' => ['pending', 'approved', 'rejected', 'cancelled']],
                        'date_from' => ['type' => 'string', 'pattern' => '^\d{4}-\d{2}-\d{2}$'],
                        'date_to' => ['type' => 'string', 'pattern' => '^\d{4}-\d{2}-\d{2}$'],
                        'only_with_balance' => ['type' => 'boolean'],
                        'limit' => ['type' => 'integer', 'minimum' => 1, 'maximum' => 100],
                    ],
                    'required' => [],
                    'additionalProperties' => false,
                ],
                'annotations' => ['readOnlyHint' => true, 'destructiveHint' => false, 'idempotentHint' => true, 'openWorldHint' => false],
            ],
            [
                'name' => 'get_member_delivery_summary',
                'description' => 'Resumo consolidado de entregas e distribuições de um membro (total entregue, distribuído, saldo pendente, valor bruto estimado e quebra por produto). Membros comuns veem apenas os próprios dados.',
                'scope' => 'mcp:deliveries',
                'write' => false,
                'inputSchema' => [
                    'type' => 'object',
                    'properties' => (object) [
                        'sales_project_id' => ['type' => 'integer', 'minimum' => 1],
                        'associate_id' => ['type' => 'integer', 'minimum' => 1],
                        'member_query' => ['type' => 'string', 'maxLength' => 120],
                    ],
                    'required' => [],
                    'additionalProperties' => false,
                ],
                'annotations' => ['readOnlyHint' => true, 'destructiveHint' => false, 'idempotentHint' => true, 'openWorldHint' => false],
            ],
            [
                'name' => 'check_member_quotas_and_substitutions',
                'description' => 'Verifica cotas financeiras e por produto de um membro em um projeto de venda. Quando um produto atingir ou exceder a cota, sugere automaticamente produtos substitutos elegíveis com saldo e quantidade equivalente.',
                'scope' => 'mcp:deliveries',
                'write' => false,
                'inputSchema' => [
                    'type' => 'object',
                    'properties' => (object) [
                        'sales_project_id' => ['type' => 'integer', 'minimum' => 1],
                        'associate_id' => ['type' => 'integer', 'minimum' => 1],
                        'member_query' => ['type' => 'string', 'maxLength' => 120],
                        'product_id' => ['type' => 'integer', 'minimum' => 1],
                        'product_query' => ['type' => 'string', 'maxLength' => 120],
                        'requested_quantity' => ['type' => 'number', 'minimum' => 0.001],
                    ],
                    'required' => ['sales_project_id'],
                    'additionalProperties' => false,
                ],
                'annotations' => ['readOnlyHint' => true, 'destructiveHint' => false, 'idempotentHint' => true, 'openWorldHint' => false],
            ],
        ];

        if ($context->hasRole('registrador_entregas')) {
            $tools[] = [
                'name' => 'prepare_delivery_batch',
                'description' => 'Estrutura e valida entregas em lote (1 a 100 itens) em um projeto específico ANTES de gravar. A data (delivery_date) é SEMPRE obrigatória e deve ser confirmada com o usuário. Por padrão (group_daily_deliveries=true), se o mesmo produtor já tiver entrega do mesmo produto na mesma data neste projeto, a entrega existente será EDITADA somando a nova quantidade (exceto se create_separate_delivery=true ou group_daily_deliveries=false). Se um cliente destino for informado (customer_query, customer_id ou distributions), a entrega é aprovada e distribuída automaticamente na mesma operação. Aceita apelido do membro e nome/apelido do produto, verifica cotas e sugere substituições. Exige expected_tenant_id e sales_project_id.',
                'scope' => 'mcp:deliveries',
                'write' => true,
                'inputSchema' => [
                    'type' => 'object',
                    'properties' => (object) [
                        'expected_tenant_id' => ['type' => 'integer', 'minimum' => 1],
                        'sales_project_id' => ['type' => 'integer', 'minimum' => 1],
                        'auto_approve' => ['type' => 'boolean'],
                        'group_daily_deliveries' => ['type' => 'boolean'],
                        'items' => [
                            'type' => 'array',
                            'minItems' => 1,
                            'maxItems' => 100,
                            'items' => [
                                'type' => 'object',
                                'properties' => (object) [
                                    'associate_id' => ['type' => 'integer', 'minimum' => 1],
                                    'member_query' => ['type' => 'string', 'maxLength' => 120],
                                    'product_id' => ['type' => 'integer', 'minimum' => 1],
                                    'product_query' => ['type' => 'string', 'maxLength' => 120],
                                    'quantity' => ['type' => 'number', 'minimum' => 0.001, 'maximum' => 1000000],
                                    'delivery_date' => ['type' => 'string', 'pattern' => '^\d{4}-\d{2}-\d{2}$'],
                                    'quality_grade' => ['type' => 'string', 'maxLength' => 50],
                                    'notes' => ['type' => 'string', 'maxLength' => 500],
                                    'project_demand_id' => ['type' => 'integer', 'minimum' => 1],
                                    'customer_id' => ['type' => 'integer', 'minimum' => 1],
                                    'customer_query' => ['type' => 'string', 'maxLength' => 120],
                                    'create_separate_delivery' => ['type' => 'boolean'],
                                    'distributions' => [
                                        'type' => 'array',
                                        'minItems' => 1,
                                        'maxItems' => 30,
                                        'items' => [
                                            'type' => 'object',
                                            'properties' => (object) [
                                                'customer_id' => ['type' => 'integer', 'minimum' => 1],
                                                'customer_query' => ['type' => 'string', 'maxLength' => 120],
                                                'quantity' => ['type' => 'number', 'minimum' => 0.001],
                                            ],
                                            'required' => ['quantity'],
                                            'additionalProperties' => false,
                                        ],
                                    ],
                                ],
                                'required' => ['quantity', 'delivery_date'],
                                'additionalProperties' => false,
                            ],
                        ],
                    ],
                    'required' => ['expected_tenant_id', 'sales_project_id', 'items'],
                    'additionalProperties' => false,
                ],
                'annotations' => ['readOnlyHint' => false, 'destructiveHint' => false, 'idempotentHint' => false, 'openWorldHint' => false],
            ];

            $tools[] = [
                'name' => 'prepare_approve_deliveries',
                'description' => 'Prepara a aprovação em lote de entregas pendentes de um projeto de venda específico para confirmação antes de gravar.',
                'scope' => 'mcp:deliveries',
                'write' => true,
                'inputSchema' => [
                    'type' => 'object',
                    'properties' => (object) [
                        'expected_tenant_id' => ['type' => 'integer', 'minimum' => 1],
                        'sales_project_id' => ['type' => 'integer', 'minimum' => 1],
                        'delivery_ids' => ['type' => 'array', 'minItems' => 1, 'maxItems' => 100, 'items' => ['type' => 'integer', 'minimum' => 1]],
                    ],
                    'required' => ['expected_tenant_id', 'sales_project_id', 'delivery_ids'],
                    'additionalProperties' => false,
                ],
                'annotations' => ['readOnlyHint' => false, 'destructiveHint' => false, 'idempotentHint' => false, 'openWorldHint' => false],
            ];
            $tools[] = [
                'name' => 'prepare_reject_deliveries',
                'description' => 'Prepara a rejeição em lote de entregas pendentes com justificativa obrigatória para confirmação antes de gravar.',
                'scope' => 'mcp:deliveries',
                'write' => true,
                'inputSchema' => [
                    'type' => 'object',
                    'properties' => (object) [
                        'expected_tenant_id' => ['type' => 'integer', 'minimum' => 1],
                        'sales_project_id' => ['type' => 'integer', 'minimum' => 1],
                        'delivery_ids' => ['type' => 'array', 'minItems' => 1, 'maxItems' => 100, 'items' => ['type' => 'integer', 'minimum' => 1]],
                        'reason' => ['type' => 'string', 'minLength' => 5, 'maxLength' => 255],
                    ],
                    'required' => ['expected_tenant_id', 'sales_project_id', 'delivery_ids', 'reason'],
                    'additionalProperties' => false,
                ],
                'annotations' => ['readOnlyHint' => false, 'destructiveHint' => false, 'idempotentHint' => false, 'openWorldHint' => false],
            ];
        }

        return $tools;
    }

    public function execute(McpContext $context, string $tool, array $arguments): array
    {
        return match ($tool) {
            'list_deliveries' => $this->listDeliveries($context, $arguments),
            'get_member_delivery_summary' => $this->memberSummary($context, $arguments),
            'check_member_quotas_and_substitutions' => $this->checkQuotas($context, $arguments),
            'prepare_delivery_batch' => $this->prepareBatch($context, $arguments),
            'prepare_approve_deliveries' => $this->prepareApprove($context, $arguments),
            'prepare_reject_deliveries' => $this->prepareReject($context, $arguments),
        };
    }

    private function canViewAllDeliveries(McpContext $context): bool
    {
        return $context->hasRole(['registrador_entregas', 'visualizador_entregas', 'financeiro', 'tesoureiro', 'contador']);
    }

    private function listDeliveries(McpContext $context, array $arguments): array
    {
        $project = isset($arguments['sales_project_id'])
            ? McpLookup::project($context, (int) $arguments['sales_project_id'])
            : null;

        $associateId = isset($arguments['associate_id']) ? (int) $arguments['associate_id'] : null;

        if (! $this->canViewAllDeliveries($context)) {
            if (! $context->associate) {
                return [
                    'organization' => ['id' => (int) $context->tenant->id, 'name' => (string) $context->tenant->name],
                    'count' => 0,
                    'deliveries' => [],
                ];
            }
            $associateId = (int) $context->associate->id;
        } elseif (! $associateId && filled($arguments['member_query'] ?? null)) {
            $res = McpLookup::resolveAssociate($context, null, (string) $arguments['member_query'], $project);
            if ($res['status'] !== 'resolved') {
                return [
                    'situacao' => 'Mais de um membro encontrado ou nenhum corresponde à busca',
                    'message' => 'Não foi possível identificar um único membro com esse nome ou apelido.',
                    'candidates' => $res['candidates'] ?? [],
                ];
            }
            $associateId = (int) $res['model']->id;
        }

        $query = ProductionDelivery::withoutGlobalScopes()
            ->where('tenant_id', $context->tenant->id)
            ->whereNull('parent_delivery_id')
            ->whereNull('deleted_at')
            ->when($project, fn ($q) => $q->where('sales_project_id', $project->id))
            ->when($associateId, fn ($q) => $q->where('associate_id', $associateId))
            ->when(isset($arguments['product_id']), fn ($q) => $q->where('product_id', (int) $arguments['product_id']))
            ->when(isset($arguments['status']), fn ($q) => $q->where('status', $arguments['status']))
            ->when(isset($arguments['date_from']), fn ($q) => $q->whereDate('delivery_date', '>=', $arguments['date_from']))
            ->when(isset($arguments['date_to']), fn ($q) => $q->whereDate('delivery_date', '<=', $arguments['date_to']))
            ->with([
                'product:id,name,unit',
                'associate:id,tenant_id,user_id,nickname,registration_number',
                'salesProject:id,title',
                'distributions' => fn ($q) => $q->where('tenant_id', $context->tenant->id)
                    ->whereNull('deleted_at')
                    ->whereNotIn('status', [DeliveryStatus::REJECTED->value, DeliveryStatus::CANCELLED->value])
                    ->select('id', 'parent_delivery_id', 'quantity', 'status'),
            ])
            ->orderByDesc('delivery_date')
            ->orderByDesc('id');

        $rows = $query->limit((int) ($arguments['limit'] ?? 30))->get();
        $names = app(TenantIdentityService::class)->namesForAssociates($rows->pluck('associate')->filter());

        $deliveries = $rows->map(function (ProductionDelivery $row) use ($names): array {
            $distributed = $row->distributions->reduce(fn (string $sum, $d) => bcadd($sum, (string) $d->quantity, 4), '0');
            $balance = bcsub((string) $row->quantity, $distributed, 4);

            return [
                'delivery_id' => (int) $row->id,
                'sales_project_id' => (int) $row->sales_project_id,
                'sales_project_title' => $row->salesProject?->title,
                'member_name' => $names[$row->associate?->user_id] ?? $row->associate?->nickname ?? 'Membro',
                'member_nickname' => $row->associate?->nickname,
                'product_id' => (int) $row->product_id,
                'product_name' => $row->product?->name,
                'unit' => $row->product?->unit ?: 'un',
                'delivery_date' => $row->delivery_date?->format('Y-m-d'),
                'situacao' => McpFriendlyFormatter::deliveryStatusLabel($row->status?->value),
                'quantity' => (float) $row->quantity,
                'distributed_quantity' => (float) $distributed,
                'available_balance' => max(0, (float) $balance),
                'quality_grade' => $row->quality_grade,
                'notes' => $row->notes,
            ];
        });

        if (! empty($arguments['only_with_balance'])) {
            $deliveries = $deliveries->filter(fn (array $row) => $row['available_balance'] > 0)->values();
        }

        return [
            'organization' => ['id' => (int) $context->tenant->id, 'name' => (string) $context->tenant->name],
            'sales_project_id' => $project?->id,
            'count' => $deliveries->count(),
            'deliveries' => $deliveries->values()->all(),
        ];
    }

    private function checkQuotas(McpContext $context, array $arguments): array
    {
        $project = McpLookup::project($context, (int) $arguments['sales_project_id']);

        if (! $this->canViewAllDeliveries($context)) {
            $associate = $context->associate;
            if (! $associate) {
                throw ValidationException::withMessages(['associate_id' => 'Seu usuário não possui vínculo de associado nesta organização.']);
            }
        } else {
            $resolved = McpLookup::resolveAssociate(
                $context,
                isset($arguments['associate_id']) ? (int) $arguments['associate_id'] : null,
                $arguments['member_query'] ?? null,
                $project,
            );
            if ($resolved['status'] !== 'resolved') {
                return [
                    'situacao' => 'Mais de um membro encontrado ou nenhum corresponde à busca',
                    'message' => 'Informe qual membro deseja consultar usando o nome ou apelido.',
                    'candidates' => $resolved['candidates'] ?? [],
                ];
            }
            $associate = $resolved['model'];
        }

        $limitService = app(AssociateProjectLimitService::class);
        $summary = $limitService->summary($project, $associate);
        $eligible = $limitService->eligibleProducts($project, $associate);
        $productLimits = $limitService->productLimits($project, $associate);

        $targetProduct = null;
        if (isset($arguments['product_id']) || filled($arguments['product_query'] ?? null)) {
            $resolvedProd = McpLookup::resolveProduct(
                $context,
                isset($arguments['product_id']) ? (int) $arguments['product_id'] : null,
                $arguments['product_query'] ?? null,
                $project,
            );
            if ($resolvedProd['status'] === 'resolved') {
                $targetProduct = $resolvedProd['model'];
            } else {
                return [
                    'situacao' => 'Mais de um produto encontrado ou nenhum corresponde à busca',
                    'message' => 'Não foi possível identificar um único produto.',
                    'candidates' => $resolvedProd['candidates'] ?? [],
                ];
            }
        }

        $requestedQty = isset($arguments['requested_quantity']) ? (float) $arguments['requested_quantity'] : null;
        $quotaExceeded = false;
        $deficit = null;
        $targetPrice = null;
        $targetEntry = null;
        $substitutes = [];

        if ($targetProduct !== null) {
            $targetEntry = $eligible->firstWhere('product_id', $targetProduct->id);
            $targetPrice = (float) ($targetEntry['unit_price'] ?? 0);
            $remaining = $targetEntry['remaining_quantity'] ?? null;

            if ($targetEntry === null) {
                $quotaExceeded = true;
            } elseif ($requestedQty !== null && $remaining !== null && $requestedQty > $remaining + 0.0005) {
                $quotaExceeded = true;
                $deficit = round($requestedQty - $remaining, 4);
            } elseif ($requestedQty !== null && $summary['financial_remaining'] !== null && $targetPrice > 0) {
                if (($requestedQty * $targetPrice) > $summary['financial_remaining'] + 0.005) {
                    $quotaExceeded = true;
                    $deficit = round($requestedQty - ($summary['financial_remaining'] / $targetPrice), 4);
                }
            }

            if ($quotaExceeded || $requestedQty !== null) {
                $desiredValue = ($requestedQty ?? 0) * $targetPrice;
                $substitutes = $eligible
                    ->filter(fn (array $item) => (int) $item['product_id'] !== (int) $targetProduct->id
                        && ($item['remaining_quantity'] === null || $item['remaining_quantity'] > 0))
                    ->map(function (array $item) use ($summary, $desiredValue): array {
                        $price = (float) ($item['unit_price'] ?? 0);
                        $maxByFinance = ($summary['financial_remaining'] !== null && $price > 0)
                            ? round($summary['financial_remaining'] / $price, 3)
                            : null;
                        $available = $item['remaining_quantity'];
                        if ($available !== null && $maxByFinance !== null) {
                            $effectiveMax = min((float) $available, $maxByFinance);
                        } else {
                            $effectiveMax = $available ?? $maxByFinance;
                        }

                        return [
                            'product_id' => (int) $item['product_id'],
                            'name' => (string) $item['product_name'],
                            'unit' => (string) $item['product_unit'],
                            'unit_price' => $price,
                            'available_quantity' => $available,
                            'max_quantity_within_financial_limit' => $maxByFinance,
                            'recommended_max_quantity' => $effectiveMax,
                            'equivalent_quantity_for_same_value' => ($desiredValue > 0 && $price > 0)
                                ? round($desiredValue / $price, 3)
                                : null,
                        ];
                    })
                    ->sortByDesc(fn (array $row) => $row['recommended_max_quantity'] ?? INF)
                    ->values()
                    ->take(15)
                    ->all();
            }
        }

        return [
            'organization' => ['id' => (int) $context->tenant->id, 'name' => (string) $context->tenant->name],
            'project' => ['sales_project_id' => (int) $project->id, 'title' => (string) $project->title],
            'member' => McpLookup::formatAssociate($associate),
            'financial_summary' => [
                'financial_limit' => $summary['financial_limit'],
                'financial_consumed' => $summary['financial_consumed'],
                'financial_remaining' => $summary['financial_remaining'],
            ],
            'product_check' => $targetProduct ? [
                'product' => McpLookup::formatProduct($targetProduct),
                'requested_quantity' => $requestedQty,
                'remaining_quantity' => $targetEntry['remaining_quantity'] ?? 0,
                'eligible' => $targetEntry !== null,
                'quota_exceeded' => $quotaExceeded,
                'deficit_quantity' => $deficit,
            ] : null,
            'substitute_suggestions' => $substitutes,
            'product_limits' => $productLimits->map(function (array $item): array {
                unset($item['id'], $item['status']);

                return $item;
            })->values()->all(),
            'eligible_products' => $eligible->map(fn (array $item) => [
                'product_id' => (int) $item['product_id'],
                'name' => (string) $item['product_name'],
                'unit' => (string) $item['product_unit'],
                'unit_price' => (float) $item['unit_price'],
                'remaining_quantity' => $item['remaining_quantity'],
                'associate_limit' => $item['associate_limit'],
                'associate_delivered' => $item['associate_delivered'],
            ])->all(),
        ];
    }

    private function findEligibleDailyDelivery(
        int $tenantId,
        int $projectId,
        int $associateId,
        int $productId,
        string $deliveryDate,
        bool $lock = false,
    ): ?ProductionDelivery {
        $candidates = ProductionDelivery::withoutGlobalScopes()
            ->where('tenant_id', $tenantId)
            ->where('sales_project_id', $projectId)
            ->where('associate_id', $associateId)
            ->where('product_id', $productId)
            ->whereNull('parent_delivery_id')
            ->whereNull('deleted_at')
            ->whereDate('delivery_date', $deliveryDate)
            ->whereIn('status', [DeliveryStatus::PENDING->value, DeliveryStatus::APPROVED->value])
            ->where('paid', false)
            ->whereNull('associate_receipt_id')
            ->orderBy('id')
            ->when($lock, fn ($q) => $q->lockForUpdate())
            ->get();

        $hasAdjustmentsTable = Schema::hasTable('production_delivery_quantity_adjustments');
        foreach ($candidates as $candidate) {
            if ($hasAdjustmentsTable && $candidate->quantityAdjustments()->exists()) {
                continue;
            }

            return $candidate;
        }

        return null;
    }

    private function prepareBatch(McpContext $context, array $arguments): array
    {
        McpLookup::assertTenant($context, (int) $arguments['expected_tenant_id']);
        $project = McpLookup::project($context, (int) $arguments['sales_project_id']);

        if ($project->status !== ProjectStatus::ACTIVE) {
            throw ValidationException::withMessages([
                'sales_project_id' => "O projeto \"{$project->title}\" não está em execução (status: {$project->status->getLabel()}).",
            ]);
        }

        $batchGroupDaily = (bool) ($arguments['group_daily_deliveries'] ?? true);
        $autoApprove = (bool) ($arguments['auto_approve'] ?? false);
        $limitService = app(AssociateProjectLimitService::class);
        $pricing = app(PricingService::class);
        $customerService = app(ProjectDistributionCustomerService::class);

        $issues = [];
        $accumulatedByAssocProd = [];
        $accumulatedGrossByAssoc = [];
        $totalsByProduct = [];
        $groupedEntries = [];
        $totalDistributionsCount = 0;
        $totalDistributionsGross = '0';

        foreach ($arguments['items'] as $idx => $item) {
            $memberRes = McpLookup::resolveAssociate(
                $context,
                isset($item['associate_id']) ? (int) $item['associate_id'] : null,
                $item['member_query'] ?? null,
                $project,
            );
            if ($memberRes['status'] !== 'resolved') {
                $issues[] = [
                    'item' => $idx + 1,
                    'campo' => 'membro',
                    'message' => match ($memberRes['status']) {
                        'not_participant' => 'Este membro não participa deste projeto.',
                        'ambiguous' => 'Mais de um membro corresponde a esse nome ou apelido. Confirme qual é a pessoa.',
                        default => 'Membro não encontrado nesta organização.',
                    },
                    'candidates' => $memberRes['candidates'] ?? [],
                ];

                continue;
            }
            $associate = $memberRes['model'];

            $prodRes = McpLookup::resolveProduct(
                $context,
                isset($item['product_id']) ? (int) $item['product_id'] : null,
                $item['product_query'] ?? null,
                $project,
            );
            if ($prodRes['status'] !== 'resolved') {
                $issues[] = [
                    'item' => $idx + 1,
                    'campo' => 'produto',
                    'message' => 'Produto não encontrado, sem preço no projeto ou com mais de uma opção correspondente.',
                    'candidates' => $prodRes['candidates'] ?? [],
                ];

                continue;
            }
            $product = $prodRes['model'];

            $qty = round((float) $item['quantity'], 4);
            $date = (string) $item['delivery_date'];
            $itemDistributions = [];
            $itemHasDistInput = ! empty($item['distributions']) || isset($item['customer_id']) || filled($item['customer_query'] ?? null);

            if ($itemHasDistInput) {
                if (! $context->hasScope('mcp:distributions')) {
                    throw ValidationException::withMessages([
                        'authorization' => 'Esta conexão não possui permissão para registrar distribuições automáticas.',
                    ]);
                }

                $rawDists = ! empty($item['distributions'])
                    ? $item['distributions']
                    : [[
                        'customer_id' => $item['customer_id'] ?? null,
                        'customer_query' => $item['customer_query'] ?? null,
                        'quantity' => $qty,
                    ]];

                $distSum = '0';
                $distFailed = false;
                foreach ($rawDists as $dist) {
                    $distQty = round((float) $dist['quantity'], 4);
                    $distSum = bcadd($distSum, number_format($distQty, 4, '.', ''), 4);

                    $custRes = McpLookup::resolveCustomer(
                        $context,
                        isset($dist['customer_id']) ? (int) $dist['customer_id'] : null,
                        $dist['customer_query'] ?? null,
                        $project,
                    );
                    if ($custRes['status'] !== 'resolved') {
                        $issues[] = [
                            'item' => $idx + 1,
                            'campo' => 'cliente',
                            'message' => $custRes['status'] === 'ambiguous'
                                ? 'Mais de um cliente corresponde a esse nome. Confirme o destino da distribuição.'
                                : 'Cliente não encontrado ou não habilitado para este projeto.',
                            'candidates' => $custRes['candidates'] ?? [],
                        ];
                        $distFailed = true;

                        continue;
                    }
                    $customer = $custRes['model'];
                    try {
                        $customerService->assertAllowed($project, [$customer->id]);
                    } catch (ValidationException $e) {
                        $issues[] = [
                            'item' => $idx + 1,
                            'campo' => 'cliente',
                            'message' => collect($e->errors())->flatten()->first() ?: 'Cliente não habilitado neste projeto.',
                        ];
                        $distFailed = true;

                        continue;
                    }

                    $price = $pricing->resolvePrice($product, $customer, $project);
                    if ($price['source'] === 'unpriced' || bccomp((string) $price['sale_price'], '0', 4) <= 0) {
                        $issues[] = [
                            'item' => $idx + 1,
                            'campo' => 'preco',
                            'message' => "O produto {$product->name} não tem preço configurado para {$customer->name} neste projeto.",
                        ];
                        $distFailed = true;

                        continue;
                    }

                    $unitPrice = (string) $price['sale_price'];
                    $lineGross = bcmul(number_format($distQty, 4, '.', ''), $unitPrice, 4);
                    $itemDistributions[] = [
                        'customer_id' => (int) $customer->id,
                        'customer_name' => (string) ($customer->trade_name ?: $customer->name),
                        'quantity' => $distQty,
                        'unit_price' => (float) $unitPrice,
                        'estimated_gross' => (float) $lineGross,
                    ];
                }

                if ($distFailed) {
                    continue;
                }

                if (bccomp($distSum, number_format($qty, 4, '.', ''), 4) > 0) {
                    $issues[] = [
                        'item' => $idx + 1,
                        'campo' => 'distribuicao',
                        'message' => "A soma das distribuições ({$distSum}) excede a quantidade entregue ({$qty}).",
                    ];

                    continue;
                }
            }

            $accumulatedByAssocProd[$associate->id][$product->id] = ($accumulatedByAssocProd[$associate->id][$product->id] ?? 0.0) + $qty;

            try {
                $limitService->assertContext($project, $associate);
                $limitService->validateDelivery($project, $associate, $product->id, $accumulatedByAssocProd[$associate->id][$product->id]);
            } catch (\Throwable $e) {
                $quotaInfo = $this->checkQuotas($context, [
                    'sales_project_id' => $project->id,
                    'associate_id' => $associate->id,
                    'product_id' => $product->id,
                    'requested_quantity' => $accumulatedByAssocProd[$associate->id][$product->id],
                ]);
                $issues[] = [
                    'item' => $idx + 1,
                    'campo' => 'cota',
                    'message' => $e->getMessage(),
                    'substitute_suggestions' => array_slice($quotaInfo['substitute_suggestions'] ?? [], 0, 5),
                ];

                continue;
            }

            if ($itemDistributions !== []) {
                $itemGross = array_reduce(
                    $itemDistributions,
                    fn (string $sum, array $d) => bcadd($sum, number_format((float) $d['estimated_gross'], 4, '.', ''), 4),
                    '0',
                );
                $accumulatedGrossByAssoc[$associate->id] = bcadd($accumulatedGrossByAssoc[$associate->id] ?? '0', $itemGross, 4);
                try {
                    $limitService->validateDistribution($project, $associate, (float) $accumulatedGrossByAssoc[$associate->id]);
                } catch (ValidationException $e) {
                    $issues[] = [
                        'item' => $idx + 1,
                        'campo' => 'limite_financeiro',
                        'message' => collect($e->errors())->flatten()->first() ?: 'Limite financeiro do produtor excedido.',
                    ];

                    continue;
                }
            }

            $totalsByProduct[$product->id] ??= [
                'product_id' => (int) $product->id,
                'name' => (string) $product->name,
                'unit' => (string) ($product->unit ?: 'un'),
                'total_quantity' => 0.0,
                'count' => 0,
            ];
            $totalsByProduct[$product->id]['total_quantity'] = round($totalsByProduct[$product->id]['total_quantity'] + $qty, 4);
            $totalsByProduct[$product->id]['count']++;

            $shouldGroup = $batchGroupDaily && ! (bool) ($item['create_separate_delivery'] ?? false);
            $groupKey = $shouldGroup
                ? "group:{$associate->id}:{$product->id}:{$date}"
                : "separate:{$idx}";

            if (! isset($groupedEntries[$groupKey])) {
                $existing = $shouldGroup
                    ? $this->findEligibleDailyDelivery((int) $context->tenant->id, (int) $project->id, (int) $associate->id, (int) $product->id, $date)
                    : null;

                $mode = $shouldGroup ? ($existing ? 'merge_existing' : 'create') : 'create_separate';
                $groupedEntries[$groupKey] = [
                    'mode' => $mode,
                    'existing_delivery_id' => $existing?->id ? (int) $existing->id : null,
                    'existing_quantity' => $existing ? (float) $existing->quantity : 0.0,
                    'associate_id' => (int) $associate->id,
                    'member_name' => (string) $associate->display_name,
                    'member_nickname' => $associate->nickname,
                    'product_id' => (int) $product->id,
                    'product_name' => (string) $product->name,
                    'unit' => (string) ($product->unit ?: 'un'),
                    'quantity' => 0.0,
                    'delivery_date' => $date,
                    'quality_grade' => $item['quality_grade'] ?? null,
                    'notes' => isset($item['notes']) ? trim((string) $item['notes']) : null,
                    'project_demand_id' => isset($item['project_demand_id']) ? (int) $item['project_demand_id'] : null,
                    'distributions' => [],
                ];
            } else {
                if (filled($item['notes'] ?? null)) {
                    $newNote = trim((string) $item['notes']);
                    $curNote = trim((string) ($groupedEntries[$groupKey]['notes'] ?? ''));
                    if ($curNote === '') {
                        $groupedEntries[$groupKey]['notes'] = $newNote;
                    } elseif (! str_contains($curNote, $newNote)) {
                        $groupedEntries[$groupKey]['notes'] = $curNote.' | '.$newNote;
                    }
                }
                if (empty($groupedEntries[$groupKey]['quality_grade']) && filled($item['quality_grade'] ?? null)) {
                    $groupedEntries[$groupKey]['quality_grade'] = $item['quality_grade'];
                }
            }

            $groupedEntries[$groupKey]['quantity'] = round($groupedEntries[$groupKey]['quantity'] + $qty, 4);
            foreach ($itemDistributions as $d) {
                $groupedEntries[$groupKey]['distributions'][] = $d;
                $totalDistributionsCount++;
                $totalDistributionsGross = bcadd($totalDistributionsGross, number_format((float) $d['estimated_gross'], 4, '.', ''), 4);
            }
        }

        $entries = array_values($groupedEntries);

        if ($issues !== []) {
            return [
                'situacao' => 'Ajustes necessários antes de salvar',
                'organization' => ['id' => (int) $context->tenant->id, 'name' => (string) $context->tenant->name],
                'project' => ['sales_project_id' => (int) $project->id, 'title' => (string) $project->title],
                'valid_items_count' => count($entries),
                'issues' => $issues,
                'message' => 'Corrija os itens sinalizados (ou escolha produtos substitutos sugeridos) antes de confirmar o lote.',
            ];
        }

        $hasAnyDistribution = $totalDistributionsCount > 0;
        $effectiveAutoApprove = $autoApprove || $hasAnyDistribution;

        $payload = [
            'sales_project_id' => (int) $project->id,
            'auto_approve' => $effectiveAutoApprove,
            'group_daily_deliveries' => $batchGroupDaily,
            'entries' => array_map(fn (array $row) => [
                'mode' => $row['mode'],
                'existing_delivery_id' => $row['existing_delivery_id'],
                'associate_id' => $row['associate_id'],
                'product_id' => $row['product_id'],
                'quantity' => $row['quantity'],
                'delivery_date' => $row['delivery_date'],
                'quality_grade' => $row['quality_grade'],
                'notes' => $row['notes'],
                'project_demand_id' => $row['project_demand_id'],
                'distributions' => array_map(fn (array $d) => [
                    'customer_id' => (int) $d['customer_id'],
                    'quantity' => (float) $d['quantity'],
                ], $row['distributions']),
            ], $entries),
        ];

        $previewItems = array_map(function (array $row): array {
            $resultingQty = round($row['existing_quantity'] + $row['quantity'], 4);
            $acao = match ($row['mode']) {
                'merge_existing' => "Somar à entrega existente do dia (de {$row['existing_quantity']} para {$resultingQty} {$row['unit']})",
                'create_separate' => 'Criar nova entrega separada neste dia (solicitado)',
                default => 'Criar nova entrega',
            };

            return array_filter([
                'member_name' => $row['member_name'],
                'member_nickname' => $row['member_nickname'],
                'product_name' => $row['product_name'],
                'unit' => $row['unit'],
                'delivery_date' => $row['delivery_date'],
                'acao_entrega' => $acao,
                'quantidade_adicionada' => $row['quantity'],
                'quantidade_anterior' => $row['mode'] === 'merge_existing' ? $row['existing_quantity'] : null,
                'quantidade_total_no_dia' => $resultingQty,
                'quality_grade' => $row['quality_grade'],
                'notes' => $row['notes'],
                'distribuicoes' => $row['distributions'] !== []
                    ? array_map(fn (array $d) => [
                        'cliente' => $d['customer_name'],
                        'quantidade' => $d['quantity'],
                        'preco_unitario' => $d['unit_price'],
                        'valor_bruto_estimado' => $d['estimated_gross'],
                    ], $row['distributions'])
                    : null,
            ], fn (mixed $v): bool => $v !== null);
        }, $entries);

        $preview = array_filter([
            'project_title' => (string) $project->title,
            'agrupamento_diario' => $batchGroupDaily ? 'Ativo (padrão)' : 'Desativado (entregas separadas)',
            'aprovacao_automatica' => $effectiveAutoApprove ? 'Sim' : 'Não',
            'item_count' => count($previewItems),
            'total_distribuicoes' => $totalDistributionsCount > 0 ? $totalDistributionsCount : null,
            'valor_bruto_estimado_distribuicoes' => $totalDistributionsCount > 0 ? round((float) $totalDistributionsGross, 2) : null,
            'totals_by_product' => array_values($totalsByProduct),
            'items' => $previewItems,
        ], fn (mixed $v): bool => $v !== null);

        return $this->staging->stage($context, 'delivery.batch_create', $payload, $preview, (int) $project->id);
    }

    private function prepareApprove(McpContext $context, array $arguments): array
    {
        McpLookup::assertTenant($context, (int) $arguments['expected_tenant_id']);
        $project = McpLookup::project($context, (int) $arguments['sales_project_id']);
        $ids = array_values(array_unique(array_map('intval', $arguments['delivery_ids'])));

        $deliveries = ProductionDelivery::withoutGlobalScopes()
            ->where('tenant_id', $context->tenant->id)
            ->where('sales_project_id', $project->id)
            ->whereNull('parent_delivery_id')
            ->where('status', DeliveryStatus::PENDING->value)
            ->whereIn('id', $ids)
            ->with(['product:id,name,unit', 'associate:id,tenant_id,user_id,nickname'])
            ->get();

        if ($deliveries->isEmpty()) {
            throw ValidationException::withMessages(['delivery_ids' => 'Nenhuma entrega pendente encontrada para este projeto.']);
        }

        $foundIds = $deliveries->pluck('id')->map(fn ($id) => (int) $id)->all();
        $missing = array_values(array_diff($ids, $foundIds));
        $names = app(TenantIdentityService::class)->namesForAssociates($deliveries->pluck('associate')->filter());

        $payload = ['sales_project_id' => (int) $project->id, 'delivery_ids' => $foundIds];
        $preview = [
            'project_title' => (string) $project->title,
            'count' => count($foundIds),
            'ignored_ids' => $missing,
            'deliveries' => $deliveries->map(fn (ProductionDelivery $d) => [
                'delivery_id' => (int) $d->id,
                'member_name' => $names[$d->associate?->user_id] ?? $d->associate?->nickname ?? 'Membro',
                'member_nickname' => $d->associate?->nickname,
                'product_name' => $d->product?->name,
                'quantity' => (float) $d->quantity,
                'unit' => $d->product?->unit ?: 'un',
                'delivery_date' => $d->delivery_date?->format('Y-m-d'),
            ])->all(),
        ];

        return $this->staging->stage($context, 'delivery.batch_approve', $payload, $preview, (int) $project->id);
    }

    private function commitBatch(McpContext $context, McpStagedOperation $op): array
    {
        $payload = (array) $op->payload;
        $projectId = (int) $payload['sales_project_id'];
        $autoApprove = (bool) ($payload['auto_approve'] ?? false);
        $groupDaily = (bool) ($payload['group_daily_deliveries'] ?? false);
        $entries = (array) ($payload['entries'] ?? $payload['items'] ?? []);
        $commands = app(DeliveryCommands::class);
        $limitService = app(AssociateProjectLimitService::class);
        $project = McpLookup::project($context, $projectId);

        $results = [];
        $createdDeliveryIds = [];
        $updatedDeliveries = [];
        $createdDistributionIds = [];

        $previewItems = collect((array) ($op->preview['items'] ?? []));

        DB::transaction(function () use (
            $context,
            $project,
            $projectId,
            $autoApprove,
            $groupDaily,
            $entries,
            $commands,
            $limitService,
            $previewItems,
            &$results,
            &$createdDeliveryIds,
            &$updatedDeliveries,
            &$createdDistributionIds,
        ): void {
            foreach ($entries as $idx => $entry) {
                $mode = (string) ($entry['mode'] ?? 'create');
                $associateId = (int) $entry['associate_id'];
                $productId = (int) $entry['product_id'];
                $addedQty = number_format((float) $entry['quantity'], 4, '.', '');
                $deliveryDate = (string) $entry['delivery_date'];
                $entryDists = (array) ($entry['distributions'] ?? []);
                $mustApprove = $autoApprove || $entryDists !== [];

                $existing = null;
                if ($mode === 'merge_existing' && ! empty($entry['existing_delivery_id'])) {
                    $existing = ProductionDelivery::withoutGlobalScopes()
                        ->where('tenant_id', $context->tenant->id)
                        ->where('sales_project_id', $projectId)
                        ->whereNull('parent_delivery_id')
                        ->whereNull('deleted_at')
                        ->whereIn('status', [DeliveryStatus::PENDING->value, DeliveryStatus::APPROVED->value])
                        ->where('paid', false)
                        ->whereNull('associate_receipt_id')
                        ->lockForUpdate()
                        ->find((int) $entry['existing_delivery_id']);
                }

                // Re-check live in case another delivery for the same producer/product/day appeared between prepare and commit.
                if (! $existing && $groupDaily && $mode !== 'create_separate') {
                    $existing = $this->findEligibleDailyDelivery(
                        (int) $context->tenant->id,
                        $projectId,
                        $associateId,
                        $productId,
                        $deliveryDate,
                        lock: true,
                    );
                }

                $actionTaken = 'created';
                $wasAutoApproved = false;
                $finalQty = (float) $addedQty;

                if ($existing) {
                    $previousQty = (string) $existing->quantity;
                    $newTotalQty = bcadd($previousQty, $addedQty, 4);
                    $finalQty = (float) $newTotalQty;

                    $associate = Associate::withoutGlobalScopes()
                        ->where('tenant_id', $context->tenant->id)
                        ->findOrFail($associateId);
                    $limitService->validateDelivery($project, $associate, $productId, (float) $newTotalQty, (int) $existing->id);

                    $mergedNotes = trim((string) $existing->notes);
                    $newNote = trim((string) ($entry['notes'] ?? ''));
                    if ($newNote !== '' && ! str_contains($mergedNotes, $newNote)) {
                        $mergedNotes = $mergedNotes === '' ? $newNote : $mergedNotes.' | '.$newNote;
                    }

                    $updateReq = Request::create('/mcp/update-delivery', 'POST', array_filter([
                        'delivery_date' => $deliveryDate,
                        'quantity' => $newTotalQty,
                        'quality_grade' => $entry['quality_grade'] ?? $existing->quality_grade,
                        'notes' => $mergedNotes !== '' ? $mergedNotes : null,
                    ], fn ($v) => $v !== null));
                    $updateReq->setUserResolver(fn () => $context->user);
                    if (request()->hasSession()) {
                        $updateReq->setLaravelSession(request()->session());
                    }

                    $updResp = $commands->updateDelivery($updateReq, (int) $existing->id);
                    $updBody = $updResp->getData(true);
                    if (! $updResp->isSuccessful() || empty($updBody['success'])) {
                        throw ValidationException::withMessages([
                            'items' => $updBody['message'] ?? 'Falha ao atualizar a entrega existente do dia.',
                        ]);
                    }

                    $deliveryId = (int) $existing->id;
                    $status = $existing->status->value;
                    if ($mustApprove && $existing->status === DeliveryStatus::PENDING) {
                        $approveResp = $commands->approveDelivery($deliveryId);
                        $approveBody = $approveResp->getData(true);
                        if (! $approveResp->isSuccessful() || empty($approveBody['success'])) {
                            throw ValidationException::withMessages([
                                'items' => $approveBody['message'] ?? 'Falha ao aprovar entrega atualizada.',
                            ]);
                        }
                        $status = 'approved';
                        $wasAutoApproved = true;
                    }

                    $updatedDeliveries[] = [
                        'delivery_id' => $deliveryId,
                        'previous_quantity' => (float) $previousQty,
                        'added_quantity' => (float) $addedQty,
                        'new_quantity' => (float) $newTotalQty,
                        'was_auto_approved' => $wasAutoApproved,
                    ];
                    $actionTaken = 'merged_existing';
                } else {
                    $req = Request::create('/mcp/commit-delivery', 'POST', array_filter([
                        'sales_project_id' => $projectId,
                        'associate_id' => $associateId,
                        'product_id' => $productId,
                        'quantity' => $addedQty,
                        'delivery_date' => $deliveryDate,
                        'quality_grade' => $entry['quality_grade'] ?? null,
                        'notes' => $entry['notes'] ?? null,
                        'project_demand_id' => $entry['project_demand_id'] ?? null,
                        'allow_separate_same_day' => $mode === 'create_separate' ? true : null,
                    ], fn ($v) => $v !== null));
                    $req->setUserResolver(fn () => $context->user);
                    if (request()->hasSession()) {
                        $req->setLaravelSession(request()->session());
                    }

                    $response = $commands->store($req, $projectId);
                    $body = $response->getData(true);
                    if (! $response->isSuccessful() || empty($body['success'])) {
                        throw ValidationException::withMessages([
                            'items' => $body['message'] ?? 'Falha ao registrar entrega no lote.',
                        ]);
                    }

                    $deliveryId = (int) $body['delivery']['id'];
                    $status = 'pending';
                    if ($mustApprove) {
                        $approveResp = $commands->approveDelivery($deliveryId);
                        $approveBody = $approveResp->getData(true);
                        if (! $approveResp->isSuccessful() || empty($approveBody['success'])) {
                            throw ValidationException::withMessages([
                                'items' => $approveBody['message'] ?? 'Falha ao aprovar entrega do lote.',
                            ]);
                        }
                        $status = 'approved';
                    }

                    $createdDeliveryIds[] = $deliveryId;
                }

                $entryDistIds = [];
                if ($entryDists !== []) {
                    $distPayload = array_map(fn (array $d) => [
                        'customer_id' => (int) $d['customer_id'],
                        'quantity' => number_format((float) $d['quantity'], 4, '.', ''),
                    ], $entryDists);

                    $distReq = Request::create('/mcp/commit-distribution', 'POST', ['distributions' => $distPayload]);
                    $distReq->setUserResolver(fn () => $context->user);
                    $distReq->headers->set('Idempotency-Key', (string) Str::uuid());
                    if (request()->hasSession()) {
                        $distReq->setLaravelSession(request()->session());
                    }

                    $distResp = $commands->distribute($distReq, $deliveryId);
                    $distBody = $distResp->getData(true);
                    if (! $distResp->isSuccessful() || empty($distBody['success'])) {
                        throw ValidationException::withMessages([
                            'distributions' => $distBody['message'] ?? 'Falha ao distribuir automaticamente a entrega.',
                        ]);
                    }

                    foreach ($distBody['created_ids'] ?? [] as $cid) {
                        $entryDistIds[] = (int) $cid;
                        $createdDistributionIds[] = (int) $cid;
                    }
                }

                $meta = (array) ($previewItems->get($idx) ?? []);
                $results[] = array_filter([
                    'delivery_id' => $deliveryId,
                    'acao' => $actionTaken === 'merged_existing'
                        ? 'Somada à entrega existente do dia'
                        : ($mode === 'create_separate' ? 'Criada como entrega separada' : 'Criada nova entrega'),
                    'member_name' => $meta['member_name'] ?? null,
                    'member_nickname' => $meta['member_nickname'] ?? null,
                    'product_name' => $meta['product_name'] ?? null,
                    'quantidade_adicionada' => (float) $addedQty,
                    'quantity' => $finalQty,
                    'unit' => $meta['unit'] ?? null,
                    'delivery_date' => $deliveryDate,
                    'situacao' => McpFriendlyFormatter::deliveryStatusLabel($status),
                    'distribuicoes_criadas' => count($entryDistIds) > 0 ? count($entryDistIds) : null,
                ], fn (mixed $v): bool => $v !== null);
            }
        }, 3);

        return [
            'sales_project_id' => $projectId,
            'created_count' => count($createdDeliveryIds),
            'updated_count' => count($updatedDeliveries),
            'created_delivery_ids' => $createdDeliveryIds,
            'updated_deliveries' => $updatedDeliveries,
            'created_distribution_ids' => $createdDistributionIds,
            'deliveries' => $results,
        ];
    }

    private function commitApprove(McpContext $context, McpStagedOperation $op): array
    {
        $payload = (array) $op->payload;
        $commands = app(DeliveryCommands::class);
        $approved = [];

        DB::transaction(function () use ($payload, $commands, &$approved): void {
            foreach ($payload['delivery_ids'] as $id) {
                $response = $commands->approveDelivery((int) $id);
                $body = $response->getData(true);
                if (! $response->isSuccessful() || empty($body['success'])) {
                    throw ValidationException::withMessages([
                        'delivery_ids' => $body['message'] ?? "Falha ao aprovar entrega #{$id}.",
                    ]);
                }
                $approved[] = (int) $id;
            }
        }, 3);

        return [
            'sales_project_id' => (int) $payload['sales_project_id'],
            'approved_count' => count($approved),
            'approved_delivery_ids' => $approved,
        ];
    }

    private function memberSummary(McpContext $context, array $arguments): array
    {
        $project = isset($arguments['sales_project_id'])
            ? McpLookup::project($context, (int) $arguments['sales_project_id'])
            : null;

        if (! $this->canViewAllDeliveries($context)) {
            $associate = $context->associate;
            if (! $associate) {
                throw ValidationException::withMessages(['associate_id' => 'Seu usuário não possui vínculo de associado nesta organização.']);
            }
        } else {
            $resolved = McpLookup::resolveAssociate(
                $context,
                isset($arguments['associate_id']) ? (int) $arguments['associate_id'] : null,
                $arguments['member_query'] ?? null,
                $project,
            );
            if ($resolved['status'] !== 'resolved') {
                return [
                    'situacao' => 'Mais de um membro encontrado ou nenhum corresponde à busca',
                    'message' => 'Não foi possível identificar um único membro com esse nome ou apelido.',
                    'candidates' => $resolved['candidates'] ?? [],
                ];
            }
            $associate = $resolved['model'];
        }

        $parents = ProductionDelivery::withoutGlobalScopes()
            ->where('tenant_id', $context->tenant->id)
            ->where('associate_id', $associate->id)
            ->whereNull('parent_delivery_id')
            ->whereNull('deleted_at')
            ->whereNotIn('status', [DeliveryStatus::REJECTED->value, DeliveryStatus::CANCELLED->value])
            ->when($project, fn ($q) => $q->where('sales_project_id', $project->id))
            ->with(['product:id,name,unit', 'distributions' => fn ($q) => $q->where('tenant_id', $context->tenant->id)->whereNull('deleted_at')->whereNotIn('status', [DeliveryStatus::REJECTED->value, DeliveryStatus::CANCELLED->value])])
            ->get();

        $totalDelivered = '0';
        $totalDistributed = '0';
        $totalGross = '0';
        $byProduct = [];

        foreach ($parents as $parent) {
            $deliveredQty = (string) $parent->quantity;
            $distributedQty = $parent->distributions->reduce(fn (string $sum, $d) => bcadd($sum, (string) $d->quantity, 4), '0');
            $gross = $parent->distributions->reduce(fn (string $sum, $d) => bcadd($sum, bcmul((string) $d->quantity, (string) $d->unit_price, 4), 4), '0');

            $totalDelivered = bcadd($totalDelivered, $deliveredQty, 4);
            $totalDistributed = bcadd($totalDistributed, $distributedQty, 4);
            $totalGross = bcadd($totalGross, $gross, 4);

            $pid = (int) $parent->product_id;
            $byProduct[$pid] ??= [
                'product_id' => $pid,
                'product_name' => (string) ($parent->product?->name ?? 'Produto'),
                'unit' => (string) ($parent->product?->unit ?: 'un'),
                'delivered_quantity' => 0.0,
                'distributed_quantity' => 0.0,
                'undistributed_quantity' => 0.0,
                'estimated_gross' => 0.0,
            ];
            $byProduct[$pid]['delivered_quantity'] += (float) $deliveredQty;
            $byProduct[$pid]['distributed_quantity'] += (float) $distributedQty;
            $byProduct[$pid]['undistributed_quantity'] += max(0, (float) bcsub($deliveredQty, $distributedQty, 4));
            $byProduct[$pid]['estimated_gross'] += (float) $gross;
        }

        return [
            'organization' => ['id' => (int) $context->tenant->id, 'name' => (string) $context->tenant->name],
            'sales_project_id' => $project?->id,
            'member' => McpLookup::formatAssociate($associate),
            'totals' => [
                'deliveries_count' => $parents->count(),
                'delivered_quantity' => (float) $totalDelivered,
                'distributed_quantity' => (float) $totalDistributed,
                'undistributed_quantity' => max(0, (float) bcsub($totalDelivered, $totalDistributed, 4)),
                'estimated_gross' => round((float) $totalGross, 2),
            ],
            'by_product' => array_values($byProduct),
        ];
    }

    private function prepareReject(McpContext $context, array $arguments): array
    {
        McpLookup::assertTenant($context, (int) $arguments['expected_tenant_id']);
        $project = McpLookup::project($context, (int) $arguments['sales_project_id']);
        $ids = array_values(array_unique(array_map('intval', $arguments['delivery_ids'])));
        $reason = trim((string) $arguments['reason']);

        $deliveries = ProductionDelivery::withoutGlobalScopes()
            ->where('tenant_id', $context->tenant->id)
            ->where('sales_project_id', $project->id)
            ->whereNull('parent_delivery_id')
            ->whereNull('deleted_at')
            ->where('status', DeliveryStatus::PENDING->value)
            ->whereIn('id', $ids)
            ->with(['product:id,name,unit', 'associate:id,tenant_id,user_id,nickname'])
            ->get();

        if ($deliveries->isEmpty()) {
            throw ValidationException::withMessages(['delivery_ids' => 'Nenhuma entrega pendente encontrada para rejeição neste projeto.']);
        }

        $foundIds = $deliveries->pluck('id')->map(fn ($id) => (int) $id)->all();
        $names = app(TenantIdentityService::class)->namesForAssociates($deliveries->pluck('associate')->filter());

        return $this->staging->stage(
            $context,
            'delivery.batch_reject',
            ['sales_project_id' => (int) $project->id, 'delivery_ids' => $foundIds, 'reason' => $reason],
            [
                'project_title' => (string) $project->title,
                'count' => count($foundIds),
                'reason' => $reason,
                'deliveries' => $deliveries->map(fn (ProductionDelivery $d) => array_filter([
                    'member_name' => $names[$d->associate?->user_id] ?? $d->associate?->nickname ?? 'Membro',
                    'member_nickname' => $d->associate?->nickname,
                    'product_name' => $d->product?->name,
                    'quantity' => (float) $d->quantity,
                    'unit' => $d->product?->unit ?: 'un',
                    'delivery_date' => $d->delivery_date?->format('Y-m-d'),
                ], fn (mixed $v): bool => $v !== null))->all(),
            ],
            (int) $project->id,
        );
    }

    private function commitReject(McpContext $context, McpStagedOperation $op): array
    {
        $payload = (array) $op->payload;
        $ids = array_map('intval', (array) $payload['delivery_ids']);
        $reason = (string) ($payload['reason'] ?? 'Rejeitada via agente MCP.');

        $updated = DB::transaction(function () use ($context, $payload, $ids, $reason): int {
            $rows = ProductionDelivery::withoutGlobalScopes()
                ->where('tenant_id', $context->tenant->id)
                ->where('sales_project_id', (int) $payload['sales_project_id'])
                ->whereNull('parent_delivery_id')
                ->whereNull('deleted_at')
                ->where('status', DeliveryStatus::PENDING->value)
                ->whereIn('id', $ids)
                ->lockForUpdate()
                ->get();

            foreach ($rows as $row) {
                $note = trim((string) $row->notes);
                $row->forceFill([
                    'status' => DeliveryStatus::REJECTED,
                    'notes' => trim($note."\n[Rejeição MCP] ".$reason),
                ])->save();
            }

            return $rows->count();
        }, 3);

        return [
            'sales_project_id' => (int) $payload['sales_project_id'],
            'rejected_count' => $updated,
            'rejected_delivery_ids' => $ids,
        ];
    }
}
