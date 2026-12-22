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
use App\Services\TenantIdentityService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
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
                'description' => 'Estrutura e valida um lote de entregas (1 a 100 itens) em um projeto específico ANTES de gravar. Aceita apelido do membro e nome/apelido do produto, verifica cotas acumuladas e sugere substituições se houver excesso. Exige expected_tenant_id e sales_project_id.',
                'scope' => 'mcp:deliveries',
                'write' => true,
                'inputSchema' => [
                    'type' => 'object',
                    'properties' => (object) [
                        'expected_tenant_id' => ['type' => 'integer', 'minimum' => 1],
                        'sales_project_id' => ['type' => 'integer', 'minimum' => 1],
                        'auto_approve' => ['type' => 'boolean'],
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

    private function prepareBatch(McpContext $context, array $arguments): array
    {
        McpLookup::assertTenant($context, (int) $arguments['expected_tenant_id']);
        $project = McpLookup::project($context, (int) $arguments['sales_project_id']);

        if ($project->status !== ProjectStatus::ACTIVE) {
            throw ValidationException::withMessages([
                'sales_project_id' => "O projeto \"{$project->title}\" não está em execução (status: {$project->status->getLabel()}).",
            ]);
        }

        $limitService = app(AssociateProjectLimitService::class);
        $resolvedItems = [];
        $issues = [];
        $accumulatedByAssocProd = [];
        $totalsByProduct = [];
        $seenBatchKeys = [];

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
            $dupKey = "{$associate->id}:{$product->id}:{$date}";
            if (isset($seenBatchKeys[$dupKey])) {
                $issues[] = [
                    'item' => $idx + 1,
                    'campo' => 'duplicidade',
                    'message' => "Item duplicado no mesmo lote para {$associate->display_name}, {$product->name} em {$date}. Consolide em uma única linha.",
                ];

                continue;
            }
            $seenBatchKeys[$dupKey] = true;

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

            $totalsByProduct[$product->id] ??= [
                'product_id' => (int) $product->id,
                'name' => (string) $product->name,
                'unit' => (string) ($product->unit ?: 'un'),
                'total_quantity' => 0.0,
                'count' => 0,
            ];
            $totalsByProduct[$product->id]['total_quantity'] += $qty;
            $totalsByProduct[$product->id]['count']++;

            $resolvedItems[] = [
                'associate_id' => (int) $associate->id,
                'member_name' => (string) $associate->display_name,
                'member_nickname' => $associate->nickname,
                'product_id' => (int) $product->id,
                'product_name' => (string) $product->name,
                'unit' => (string) ($product->unit ?: 'un'),
                'quantity' => $qty,
                'delivery_date' => $date,
                'quality_grade' => $item['quality_grade'] ?? null,
                'notes' => $item['notes'] ?? null,
                'project_demand_id' => isset($item['project_demand_id']) ? (int) $item['project_demand_id'] : null,
            ];
        }

        if ($issues !== []) {
            return [
                'situacao' => 'Ajustes necessários antes de salvar',
                'organization' => ['id' => (int) $context->tenant->id, 'name' => (string) $context->tenant->name],
                'project' => ['sales_project_id' => (int) $project->id, 'title' => (string) $project->title],
                'valid_items_count' => count($resolvedItems),
                'issues' => $issues,
                'message' => 'Corrija os itens sinalizados (ou escolha produtos substitutos sugeridos) antes de confirmar o lote.',
            ];
        }

        $payload = [
            'sales_project_id' => (int) $project->id,
            'auto_approve' => (bool) ($arguments['auto_approve'] ?? false),
            'items' => array_map(fn (array $row) => [
                'associate_id' => $row['associate_id'],
                'product_id' => $row['product_id'],
                'quantity' => $row['quantity'],
                'delivery_date' => $row['delivery_date'],
                'quality_grade' => $row['quality_grade'],
                'notes' => $row['notes'],
                'project_demand_id' => $row['project_demand_id'],
            ], $resolvedItems),
        ];

        $preview = [
            'project_title' => (string) $project->title,
            'auto_approve' => $payload['auto_approve'],
            'item_count' => count($resolvedItems),
            'totals_by_product' => array_values($totalsByProduct),
            'items' => array_map(function (array $row): array {
                unset($row['associate_id']);

                return $row;
            }, $resolvedItems),
        ];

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
        $commands = app(DeliveryCommands::class);
        $created = [];

        $previewItems = collect((array) ($op->preview['items'] ?? []));

        DB::transaction(function () use ($context, $payload, $projectId, $autoApprove, $commands, $previewItems, &$created): void {
            foreach ($payload['items'] as $idx => $item) {
                $req = Request::create('/mcp/commit-delivery', 'POST', array_filter([
                    'sales_project_id' => $projectId,
                    'associate_id' => (int) $item['associate_id'],
                    'product_id' => (int) $item['product_id'],
                    'quantity' => $item['quantity'],
                    'delivery_date' => $item['delivery_date'],
                    'quality_grade' => $item['quality_grade'] ?? null,
                    'notes' => $item['notes'] ?? null,
                    'project_demand_id' => $item['project_demand_id'] ?? null,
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
                if ($autoApprove) {
                    $approveResp = $commands->approveDelivery($deliveryId);
                    $approveBody = $approveResp->getData(true);
                    if (! $approveResp->isSuccessful() || empty($approveBody['success'])) {
                        throw ValidationException::withMessages([
                            'items' => $approveBody['message'] ?? 'Falha ao aprovar entrega do lote.',
                        ]);
                    }
                    $status = 'approved';
                }

                $meta = (array) ($previewItems->get($idx) ?? []);
                $created[] = array_filter([
                    'delivery_id' => $deliveryId,
                    'member_name' => $meta['member_name'] ?? null,
                    'member_nickname' => $meta['member_nickname'] ?? null,
                    'product_name' => $meta['product_name'] ?? null,
                    'quantity' => $item['quantity'],
                    'unit' => $meta['unit'] ?? null,
                    'delivery_date' => $item['delivery_date'],
                    'situacao' => McpFriendlyFormatter::deliveryStatusLabel($status),
                ], fn (mixed $v): bool => $v !== null);
            }
        }, 3);

        return [
            'sales_project_id' => $projectId,
            'created_count' => count($created),
            'deliveries' => $created,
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
