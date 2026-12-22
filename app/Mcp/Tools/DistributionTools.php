<?php

namespace App\Mcp\Tools;

use App\Enums\DeliveryStatus;
use App\Mcp\McpContext;
use App\Mcp\McpFriendlyFormatter;
use App\Mcp\StagedOperationService;
use App\Models\McpStagedOperation;
use App\Models\ProductionDelivery;
use App\Services\DeliveryCommands;
use App\Services\DotAssistant\LotPlanner;
use App\Services\Planning\QuantityMassConverter;
use App\Services\PricingService;
use App\Services\ProjectDistributionCustomerService;
use App\Services\TenantIdentityService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

final class DistributionTools implements McpToolProvider
{
    public function __construct(private readonly StagedOperationService $staging)
    {
        $this->staging->registerHandler('distribution.batch_create', fn (McpContext $ctx, McpStagedOperation $op) => $this->commitBatch($ctx, $op));
    }

    public function definitions(McpContext $context): array
    {
        $tools = [
            [
                'name' => 'list_distributions',
                'description' => 'Lista distribuições registradas com filtros por projeto, cliente, membro (nome ou apelido), produto, status de faturamento e período, retornando totais de quantidade, peso em kg/toneladas e valor bruto.',
                'scope' => 'mcp:distributions',
                'write' => false,
                'inputSchema' => [
                    'type' => 'object',
                    'properties' => (object) [
                        'sales_project_id' => ['type' => 'integer', 'minimum' => 1],
                        'customer_id' => ['type' => 'integer', 'minimum' => 1],
                        'associate_id' => ['type' => 'integer', 'minimum' => 1],
                        'member_query' => ['type' => 'string', 'maxLength' => 120],
                        'product_id' => ['type' => 'integer', 'minimum' => 1],
                        'billing_status' => ['type' => 'string', 'enum' => ['unbilled', 'billed']],
                        'date_from' => ['type' => 'string', 'pattern' => '^\d{4}-\d{2}-\d{2}$'],
                        'date_to' => ['type' => 'string', 'pattern' => '^\d{4}-\d{2}-\d{2}$'],
                        'limit' => ['type' => 'integer', 'minimum' => 1, 'maximum' => 100],
                    ],
                    'required' => [],
                    'additionalProperties' => false,
                ],
                'annotations' => ['readOnlyHint' => true, 'destructiveHint' => false, 'idempotentHint' => true, 'openWorldHint' => false],
            ],
        ];

        if ($context->hasRole(['registrador_entregas', 'visualizador_entregas', 'financeiro', 'tesoureiro', 'contador'])) {
            $tools[] = [
                'name' => 'list_available_delivery_balances',
                'description' => 'Mostra em uma única consulta os saldos disponíveis para distribuir em um projeto (agrupados por produto e produtor usando nome/apelido) junto aos clientes habilitados no projeto.',
                'scope' => 'mcp:distributions',
                'write' => false,
                'inputSchema' => [
                    'type' => 'object',
                    'properties' => (object) [
                        'sales_project_id' => ['type' => 'integer', 'minimum' => 1],
                        'product_query' => ['type' => 'string', 'maxLength' => 120],
                        'member_query' => ['type' => 'string', 'maxLength' => 120],
                        'include_pending' => ['type' => 'boolean'],
                    ],
                    'required' => ['sales_project_id'],
                    'additionalProperties' => false,
                ],
                'annotations' => ['readOnlyHint' => true, 'destructiveHint' => false, 'idempotentHint' => true, 'openWorldHint' => false],
            ];
        }

        if (! $context->hasRole('registrador_entregas')) {
            return $tools;
        }

        $tools[] = [
                'name' => 'prepare_distribution_batch',
                'description' => 'Planeja e valida distribuições em lote para um projeto de venda específico. Suporta modo explícito (allocations por delivery_id) ou automático por produto/membro/prioridade (destinations com LotPlanner). Omitir quantity em destinations distribui todo o saldo restante. Exige expected_tenant_id e sales_project_id.',
                'scope' => 'mcp:distributions',
                'write' => true,
                'inputSchema' => [
                    'type' => 'object',
                    'properties' => (object) [
                        'expected_tenant_id' => ['type' => 'integer', 'minimum' => 1],
                        'sales_project_id' => ['type' => 'integer', 'minimum' => 1],
                        'approve_pending' => ['type' => 'boolean'],
                        'auto_approve' => ['type' => 'boolean'],
                        'member_priority_queries' => [
                            'type' => 'array',
                            'maxItems' => 30,
                            'items' => ['type' => 'string', 'maxLength' => 120],
                        ],
                        'allocations' => [
                            'type' => 'array',
                            'minItems' => 1,
                            'maxItems' => 100,
                            'items' => [
                                'type' => 'object',
                                'properties' => (object) [
                                    'delivery_id' => ['type' => 'integer', 'minimum' => 1],
                                    'customer_id' => ['type' => 'integer', 'minimum' => 1],
                                    'customer_query' => ['type' => 'string', 'maxLength' => 120],
                                    'quantity' => ['type' => 'number', 'minimum' => 0.001],
                                ],
                                'required' => ['delivery_id', 'quantity'],
                                'additionalProperties' => false,
                            ],
                        ],
                        'product_id' => ['type' => 'integer', 'minimum' => 1],
                        'product_query' => ['type' => 'string', 'maxLength' => 120],
                        'associate_id' => ['type' => 'integer', 'minimum' => 1],
                        'member_query' => ['type' => 'string', 'maxLength' => 120],
                        'destinations' => [
                            'type' => 'array',
                            'minItems' => 1,
                            'maxItems' => 50,
                            'items' => [
                                'type' => 'object',
                                'properties' => (object) [
                                    'customer_id' => ['type' => 'integer', 'minimum' => 1],
                                    'customer_query' => ['type' => 'string', 'maxLength' => 120],
                                    'quantity' => ['type' => 'number', 'minimum' => 0.001],
                                ],
                                'required' => [],
                                'additionalProperties' => false,
                            ],
                        ],
                    ],
                    'required' => ['expected_tenant_id', 'sales_project_id'],
                    'additionalProperties' => false,
                ],
                'annotations' => ['readOnlyHint' => false, 'destructiveHint' => false, 'idempotentHint' => false, 'openWorldHint' => false],
            ];

        return $tools;
    }

    public function execute(McpContext $context, string $tool, array $arguments): array
    {
        return match ($tool) {
            'list_distributions' => $this->listDistributions($context, $arguments),
            'list_available_delivery_balances' => $this->listAvailableBalances($context, $arguments),
            'prepare_distribution_batch' => $this->prepareBatch($context, $arguments),
        };
    }

    private function listAvailableBalances(McpContext $context, array $arguments): array
    {
        if (! $context->hasRole(['registrador_entregas', 'visualizador_entregas', 'financeiro', 'tesoureiro', 'contador'])) {
            throw ValidationException::withMessages(['authorization' => 'Seu perfil não permite consultar saldos gerais para distribuição.']);
        }

        $tenantId = (int) $context->tenant->id;
        $project = McpLookup::project($context, (int) $arguments['sales_project_id']);
        $includePending = (bool) ($arguments['include_pending'] ?? true);
        $statuses = $includePending
            ? [DeliveryStatus::APPROVED->value, DeliveryStatus::PENDING->value]
            : [DeliveryStatus::APPROVED->value];

        $productId = null;
        if (filled($arguments['product_query'] ?? null)) {
            $prodRes = McpLookup::resolveProduct($context, null, (string) $arguments['product_query'], $project);
            if ($prodRes['status'] !== 'resolved') {
                return [
                    'situacao' => 'Mais de um produto encontrado ou nenhum corresponde à busca',
                    'campo' => 'produto',
                    'candidates' => $prodRes['candidates'] ?? [],
                ];
            }
            $productId = (int) $prodRes['model']->id;
        }

        $associateId = null;
        if (filled($arguments['member_query'] ?? null)) {
            $memRes = McpLookup::resolveAssociate($context, null, (string) $arguments['member_query'], $project);
            if ($memRes['status'] !== 'resolved') {
                return [
                    'situacao' => 'Mais de um membro encontrado ou nenhum corresponde à busca',
                    'campo' => 'membro',
                    'candidates' => $memRes['candidates'] ?? [],
                ];
            }
            $associateId = (int) $memRes['model']->id;
        }

        $deliveries = ProductionDelivery::withoutGlobalScopes()
            ->where('tenant_id', $tenantId)
            ->where('sales_project_id', $project->id)
            ->whereNull('parent_delivery_id')
            ->whereNull('deleted_at')
            ->whereIn('status', $statuses)
            ->when($productId, fn ($q) => $q->where('product_id', $productId))
            ->when($associateId, fn ($q) => $q->where('associate_id', $associateId))
            ->with([
                'product:id,name,unit',
                'associate:id,tenant_id,user_id,nickname',
                'distributions' => fn ($q) => $q->where('tenant_id', $tenantId)
                    ->whereNull('deleted_at')
                    ->whereNotIn('status', [DeliveryStatus::REJECTED->value, DeliveryStatus::CANCELLED->value]),
            ])
            ->orderBy('delivery_date')
            ->orderBy('id')
            ->get();

        $names = app(TenantIdentityService::class)->namesForUsers($tenantId, $deliveries->pluck('associate.user_id')->filter());
        $converter = app(QuantityMassConverter::class);

        $byProduct = [];
        foreach ($deliveries as $delivery) {
            $distributed = $delivery->distributions->reduce(fn (string $sum, $d) => bcadd($sum, (string) $d->quantity, 4), '0');
            $bal = bcsub((string) $delivery->quantity, $distributed, 4);
            if (bccomp($bal, '0', 4) <= 0) {
                continue;
            }

            $pid = (int) $delivery->product_id;
            $unit = (string) ($delivery->product?->unit ?: 'un');
            $factor = $converter->factor($unit);
            $weightKg = $factor !== null ? round(((float) $bal * (float) $factor) / 1000.0, 4) : null;
            $rawStatus = $delivery->status instanceof \BackedEnum ? $delivery->status->value : (string) $delivery->status;

            if (! isset($byProduct[$pid])) {
                $byProduct[$pid] = [
                    'produto' => (string) ($delivery->product?->name ?? 'Produto'),
                    'unidade' => $unit,
                    'saldo_total' => 0.0,
                    'peso_total_kg' => 0.0,
                    'entregas_com_saldo' => 0,
                    'tem_pendentes_aprovacao' => false,
                    'produtores' => [],
                ];
            }

            $byProduct[$pid]['saldo_total'] = round($byProduct[$pid]['saldo_total'] + (float) $bal, 4);
            $byProduct[$pid]['peso_total_kg'] = round($byProduct[$pid]['peso_total_kg'] + ($weightKg ?? 0.0), 4);
            $byProduct[$pid]['entregas_com_saldo']++;
            if ($rawStatus === DeliveryStatus::PENDING->value) {
                $byProduct[$pid]['tem_pendentes_aprovacao'] = true;
            }

            $producerName = $names[$delivery->associate?->user_id] ?? $delivery->associate?->nickname ?? 'Produtor';
            $nickname = $delivery->associate?->nickname;
            $label = McpFriendlyFormatter::memberLabel($producerName, $nickname);

            if (! isset($byProduct[$pid]['produtores'][$label])) {
                $byProduct[$pid]['produtores'][$label] = [
                    'produtor' => $label,
                    'saldo' => 0.0,
                    'pendente_aprovacao' => false,
                ];
            }
            $byProduct[$pid]['produtores'][$label]['saldo'] = round($byProduct[$pid]['produtores'][$label]['saldo'] + (float) $bal, 4);
            if ($rawStatus === DeliveryStatus::PENDING->value) {
                $byProduct[$pid]['produtores'][$label]['pendente_aprovacao'] = true;
            }
        }

        $productsOut = array_values(array_map(function (array $group): array {
            $group['produtores'] = array_values($group['produtores']);

            return $group;
        }, $byProduct));

        $customers = app(ProjectDistributionCustomerService::class)->customers($project)
            ->map(fn ($c) => array_filter([
                'nome' => (string) $c->name,
                'nome_fantasia' => $c->trade_name ?: null,
            ], fn (mixed $v): bool => $v !== null))
            ->values()
            ->all();

        return [
            'organizacao' => (string) $context->tenant->name,
            'projeto' => (string) $project->title,
            'clientes_habilitados' => $customers,
            'saldos_por_produto' => $productsOut,
            'mensagem' => $productsOut === []
                ? 'Não há saldo disponível para distribuir neste projeto agora.'
                : 'Use estes saldos para montar a distribuição indicando produto, cliente destino e quantidade (ou omita a quantidade para distribuir tudo).',
        ];
    }

    private function listDistributions(McpContext $context, array $arguments): array
    {
        $tenantId = (int) $context->tenant->id;
        $project = isset($arguments['sales_project_id'])
            ? McpLookup::project($context, (int) $arguments['sales_project_id'])
            : null;

        $canAll = $context->hasRole(['registrador_entregas', 'visualizador_entregas', 'financeiro', 'tesoureiro', 'contador']);
        $associateId = isset($arguments['associate_id']) ? (int) $arguments['associate_id'] : null;

        if (! $canAll) {
            $associateId = $context->associate?->id ?? -1;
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

        $rows = ProductionDelivery::withoutGlobalScopes()
            ->where('tenant_id', $tenantId)
            ->whereNotNull('parent_delivery_id')
            ->whereNull('deleted_at')
            ->when($project, fn ($q) => $q->where('sales_project_id', $project->id))
            ->when(isset($arguments['customer_id']), fn ($q) => $q->where('customer_id', (int) $arguments['customer_id']))
            ->when($associateId, fn ($q) => $q->where('associate_id', $associateId))
            ->when(isset($arguments['product_id']), fn ($q) => $q->where('product_id', (int) $arguments['product_id']))
            ->when(isset($arguments['billing_status']), fn ($q) => $q->where('billing_status', $arguments['billing_status']))
            ->when(isset($arguments['date_from']), fn ($q) => $q->whereDate('delivery_date', '>=', $arguments['date_from']))
            ->when(isset($arguments['date_to']), fn ($q) => $q->whereDate('delivery_date', '<=', $arguments['date_to']))
            ->with(['product:id,name,unit', 'customer:id,name,trade_name', 'associate:id,tenant_id,user_id,nickname'])
            ->orderByDesc('delivery_date')
            ->orderByDesc('id')
            ->limit((int) ($arguments['limit'] ?? 50))
            ->get();

        $converter = app(QuantityMassConverter::class);
        $names = app(TenantIdentityService::class)->namesForUsers($tenantId, $rows->pluck('associate.user_id')->filter());

        $totalQty = 0.0;
        $totalWeightKg = 0.0;
        $totalGross = 0.0;
        $items = [];
        foreach ($rows as $row) {
            $qty = (float) $row->quantity;
            $gross = round($qty * (float) $row->unit_price, 2);
            $factor = $converter->factor($row->product?->unit);
            $weightKg = $factor !== null ? round(($qty * (float) $factor) / 1000.0, 4) : null;
            $totalQty += $qty;
            $totalWeightKg += $weightKg ?? 0.0;
            $totalGross += $gross;

            $rawStatus = $row->status instanceof \BackedEnum ? $row->status->value : (string) $row->status;
            $rawBillingStatus = $row->billing_status instanceof \BackedEnum ? $row->billing_status->value : (string) $row->billing_status;

            $items[] = array_filter([
                'distribution_id' => (int) $row->id,
                'parent_delivery_id' => (int) $row->parent_delivery_id,
                'sales_project_id' => (int) $row->sales_project_id,
                'delivery_date' => $row->delivery_date?->format('Y-m-d'),
                'product' => $row->product?->name,
                'unit' => $row->product?->unit ?: 'un',
                'quantity' => $qty,
                'weight_kg' => $weightKg,
                'unit_price' => (float) $row->unit_price,
                'gross_value' => $gross,
                'producer' => $names[$row->associate?->user_id] ?? $row->associate?->nickname ?? 'Produtor',
                'producer_nickname' => $row->associate?->nickname,
                'recipient' => $row->customer?->trade_name ?: $row->customer?->name,
                'situacao' => McpFriendlyFormatter::deliveryStatusLabel($rawStatus),
                'situacao_faturamento' => McpFriendlyFormatter::billingStatusLabel($rawBillingStatus),
                'billing_receipt_id' => $row->billing_receipt_id ? (int) $row->billing_receipt_id : null,
            ], fn (mixed $v): bool => $v !== null);
        }

        return [
            'organization' => ['id' => $tenantId, 'name' => (string) $context->tenant->name],
            'count' => count($items),
            'totals' => [
                'total_quantity' => round($totalQty, 4),
                'total_weight_kg' => round($totalWeightKg, 4),
                'total_weight_tons' => round($totalWeightKg / 1000.0, 4),
                'total_gross' => round($totalGross, 2),
            ],
            'distributions' => $items,
        ];
    }

    private function prepareBatch(McpContext $context, array $arguments): array
    {
        McpLookup::assertTenant($context, (int) $arguments['expected_tenant_id']);
        $project = McpLookup::project($context, (int) $arguments['sales_project_id']);
        $approvePending = (bool) ($arguments['approve_pending'] ?? $arguments['auto_approve'] ?? false);
        $pricing = app(PricingService::class);
        $customerService = app(ProjectDistributionCustomerService::class);

        $planByDelivery = [];
        $toApprove = [];
        $previewLines = [];
        $totalGross = '0';

        if (! empty($arguments['allocations'])) {
            foreach ($arguments['allocations'] as $idx => $alloc) {
                $delivery = ProductionDelivery::withoutGlobalScopes()
                    ->where('tenant_id', $context->tenant->id)
                    ->where('sales_project_id', $project->id)
                    ->whereNull('parent_delivery_id')
                    ->whereNull('deleted_at')
                    ->with(['product:id,name,unit,tenant_id', 'distributions' => fn ($q) => $q->where('tenant_id', $context->tenant->id)
                        ->whereNull('deleted_at')
                        ->whereNotIn('status', [DeliveryStatus::REJECTED->value, DeliveryStatus::CANCELLED->value])])
                    ->findOrFail((int) $alloc['delivery_id']);

                if ($delivery->status === DeliveryStatus::PENDING && ! $approvePending) {
                    throw ValidationException::withMessages(["allocations.{$idx}" => "Entrega #{$delivery->id} está pendente. Ative approve_pending ou aprove-a antes."]);
                }
                if (! in_array($delivery->status, [DeliveryStatus::APPROVED, DeliveryStatus::PENDING], true)) {
                    throw ValidationException::withMessages(["allocations.{$idx}" => "Entrega #{$delivery->id} não aceita distribuição."]);
                }

                $custRes = McpLookup::resolveCustomer(
                    $context,
                    isset($alloc['customer_id']) ? (int) $alloc['customer_id'] : null,
                    $alloc['customer_query'] ?? null,
                    $project,
                );
                if ($custRes['status'] !== 'resolved') {
                    return [
                        'situacao' => 'Mais de um cliente encontrado ou nenhum corresponde à busca',
                        'campo' => 'cliente',
                        'message' => 'Confirme qual cliente deseja selecionar.',
                        'candidates' => $custRes['candidates'] ?? [],
                    ];
                }
                $customer = $custRes['model'];
                $customerService->assertAllowed($project, [$customer->id]);

                $price = $pricing->resolvePrice($delivery->product, $customer, $project);
                if ($price['source'] === 'unpriced' || bccomp((string) $price['sale_price'], '0', 4) <= 0) {
                    throw ValidationException::withMessages(["allocations.{$idx}" => "Produto {$delivery->product->name} sem preço para {$customer->name}."]);
                }

                $qty = number_format((float) $alloc['quantity'], 4, '.', '');
                $distributed = $delivery->distributions->reduce(fn (string $sum, $d) => bcadd($sum, (string) $d->quantity, 4), '0');
                $alreadyPlanned = array_reduce($planByDelivery[$delivery->id] ?? [], fn (string $sum, array $r) => bcadd($sum, (string) $r['quantity'], 4), '0');
                $balance = bcsub(bcsub((string) $delivery->quantity, $distributed, 4), $alreadyPlanned, 4);
                if (bccomp($qty, $balance, 4) > 0) {
                    throw ValidationException::withMessages(["allocations.{$idx}" => "Quantidade excede o saldo disponível da entrega #{$delivery->id} ({$balance})."]);
                }

                if ($delivery->status === DeliveryStatus::PENDING) {
                    $toApprove[$delivery->id] = (int) $delivery->id;
                }

                $lineGross = bcmul($qty, (string) $price['sale_price'], 4);
                $totalGross = bcadd($totalGross, $lineGross, 4);

                $planByDelivery[$delivery->id][] = [
                    'customer_id' => (int) $customer->id,
                    'quantity' => $qty,
                ];
                $previewLines[] = [
                    'delivery_id' => (int) $delivery->id,
                    'product_name' => (string) $delivery->product->name,
                    'unit' => (string) ($delivery->product->unit ?: 'un'),
                    'customer_id' => (int) $customer->id,
                    'customer_name' => $customer->trade_name ?: $customer->name,
                    'quantity' => (float) $qty,
                    'unit_price' => (float) $price['sale_price'],
                    'estimated_gross' => (float) $lineGross,
                ];
            }
        } else {
            if (empty($arguments['destinations'])) {
                throw ValidationException::withMessages(['destinations' => 'Informe allocations (explícito) ou destinations (automático).']);
            }
            $prodRes = McpLookup::resolveProduct(
                $context,
                isset($arguments['product_id']) ? (int) $arguments['product_id'] : null,
                $arguments['product_query'] ?? null,
                $project,
            );
            if ($prodRes['status'] !== 'resolved') {
                return [
                    'situacao' => 'Mais de um produto encontrado ou nenhum corresponde à busca',
                    'campo' => 'produto',
                    'message' => 'Confirme qual produto deseja distribuir.',
                    'candidates' => $prodRes['candidates'] ?? [],
                ];
            }
            $product = $prodRes['model'];

            $associateId = null;
            if (isset($arguments['associate_id']) || filled($arguments['member_query'] ?? null)) {
                $memRes = McpLookup::resolveAssociate(
                    $context,
                    isset($arguments['associate_id']) ? (int) $arguments['associate_id'] : null,
                    $arguments['member_query'] ?? null,
                    $project,
                );
                if ($memRes['status'] !== 'resolved') {
                    return [
                        'situacao' => 'Mais de um membro encontrado ou nenhum corresponde à busca',
                        'campo' => 'membro',
                        'message' => 'Confirme qual membro pelo nome ou apelido.',
                        'candidates' => $memRes['candidates'] ?? [],
                    ];
                }
                $associateId = (int) $memRes['model']->id;
            }

            $priorityAssociateIds = [];
            if (! empty($arguments['member_priority_queries'])) {
                foreach ($arguments['member_priority_queries'] as $priorityQuery) {
                    $pRes = McpLookup::resolveAssociate($context, null, (string) $priorityQuery, $project);
                    if ($pRes['status'] !== 'resolved') {
                        return [
                            'situacao' => 'Mais de um membro encontrado ou nenhum corresponde à busca',
                            'campo' => 'prioridade de produtores',
                            'busca' => (string) $priorityQuery,
                            'message' => 'Confirme qual produtor deve ter prioridade pelo nome ou apelido.',
                            'candidates' => $pRes['candidates'] ?? [],
                        ];
                    }
                    $priorityAssociateIds[] = (int) $pRes['model']->id;
                }
                $priorityAssociateIds = array_values(array_unique($priorityAssociateIds));
            }

            $statuses = $approvePending ? [DeliveryStatus::APPROVED->value, DeliveryStatus::PENDING->value] : [DeliveryStatus::APPROVED->value];
            $deliveries = ProductionDelivery::withoutGlobalScopes()
                ->where('tenant_id', $context->tenant->id)
                ->where('sales_project_id', $project->id)
                ->where('product_id', $product->id)
                ->whereNull('parent_delivery_id')
                ->whereNull('deleted_at')
                ->whereIn('status', $statuses)
                ->when($associateId, fn ($q) => $q->where('associate_id', $associateId))
                ->with([
                    'associate:id,tenant_id,user_id,nickname',
                    'distributions' => fn ($q) => $q->where('tenant_id', $context->tenant->id)
                        ->whereNull('deleted_at')
                        ->whereNotIn('status', [DeliveryStatus::REJECTED->value, DeliveryStatus::CANCELLED->value]),
                ])
                ->orderBy('delivery_date')
                ->orderBy('id')
                ->get();

            if ($priorityAssociateIds !== []) {
                $rankMap = array_flip($priorityAssociateIds);
                $deliveries = $deliveries->sortBy(function (ProductionDelivery $d) use ($rankMap): array {
                    $rank = $rankMap[(int) $d->associate_id] ?? (count($rankMap) + 1);

                    return [$rank, $d->delivery_date?->format('Y-m-d') ?? '9999-12-31', (int) $d->id];
                })->values();
            }

            $producerNames = app(TenantIdentityService::class)->namesForUsers(
                (int) $context->tenant->id,
                $deliveries->pluck('associate.user_id')->filter(),
            );

            $balances = [];
            foreach ($deliveries as $delivery) {
                $distributed = $delivery->distributions->reduce(fn (string $sum, $d) => bcadd($sum, (string) $d->quantity, 4), '0');
                $bal = bcsub((string) $delivery->quantity, $distributed, 4);
                if (bccomp($bal, '0', 4) > 0) {
                    $balances[$delivery->id] = $bal;
                }
            }
            if ($balances === []) {
                throw ValidationException::withMessages(['product_id' => 'Não há saldo físico disponível para distribuir este produto neste projeto.']);
            }

            $resolvedDestinations = [];
            $customerMap = [];
            foreach ($arguments['destinations'] as $dest) {
                $custRes = McpLookup::resolveCustomer(
                    $context,
                    isset($dest['customer_id']) ? (int) $dest['customer_id'] : null,
                    $dest['customer_query'] ?? null,
                    $project,
                );
                if ($custRes['status'] !== 'resolved') {
                    return [
                        'situacao' => 'Mais de um cliente encontrado ou nenhum corresponde à busca',
                        'campo' => 'cliente',
                        'message' => 'Confirme qual cliente deseja selecionar.',
                        'candidates' => $custRes['candidates'] ?? [],
                    ];
                }
                $customer = $custRes['model'];
                $customerService->assertAllowed($project, [$customer->id]);
                $price = $pricing->resolvePrice($product, $customer, $project);
                if ($price['source'] === 'unpriced' || bccomp((string) $price['sale_price'], '0', 4) <= 0) {
                    throw ValidationException::withMessages(['customer_id' => "Produto {$product->name} sem preço para {$customer->name}."]);
                }
                $customerMap[$customer->id] = ['customer' => $customer, 'price' => (string) $price['sale_price']];
                $resolvedDestinations[] = [
                    'customer_id' => (int) $customer->id,
                    'quantity' => isset($dest['quantity']) ? number_format((float) $dest['quantity'], 4, '.', '') : null,
                ];
            }

            // When priority producers are specified, allocate sequentially honoring exact producer priority.
            if ($priorityAssociateIds !== []) {
                $stock = array_map(fn ($value) => (int) bcmul((string) $value, '10000', 0), $balances);
                $plan = [];
                foreach ($resolvedDestinations as $dest) {
                    $need = $dest['quantity'] !== null
                        ? (int) bcmul((string) $dest['quantity'], '10000', 0)
                        : array_sum($stock);
                    if ($need < 10 || $need > array_sum($stock)) {
                        throw ValidationException::withMessages(['destinations' => 'Quantidade inválida ou saldo insuficiente para a distribuição.']);
                    }
                    foreach ($stock as $dId => $avail) {
                        if ($avail <= 0 || $need <= 0) {
                            continue;
                        }
                        $take = min($need, $avail);
                        $stock[$dId] -= $take;
                        $need -= $take;
                        $plan[$dId][] = [
                            'customer_id' => $dest['customer_id'],
                            'quantity' => bcdiv((string) $take, '10000', 4),
                        ];
                    }
                }
            } else {
                $plan = LotPlanner::plan($balances, $resolvedDestinations);
            }

            foreach ($plan as $deliveryId => $lines) {
                $delivery = $deliveries->firstWhere('id', (int) $deliveryId);
                if ($delivery && $delivery->status === DeliveryStatus::PENDING) {
                    $toApprove[$delivery->id] = (int) $delivery->id;
                }
                $producerLabel = $delivery
                    ? McpFriendlyFormatter::memberLabel(
                        $producerNames[$delivery->associate?->user_id] ?? $delivery->associate?->nickname ?? 'Produtor',
                        $delivery->associate?->nickname,
                    )
                    : 'Produtor';
                foreach ($lines as $line) {
                    $cid = (int) $line['customer_id'];
                    $qty = (string) $line['quantity'];
                    $unitPrice = $customerMap[$cid]['price'];
                    $lineGross = bcmul($qty, $unitPrice, 4);
                    $totalGross = bcadd($totalGross, $lineGross, 4);
                    $planByDelivery[$deliveryId][] = ['customer_id' => $cid, 'quantity' => $qty];
                    $previewLines[] = [
                        'delivery_id' => (int) $deliveryId,
                        'producer' => $producerLabel,
                        'product_name' => (string) $product->name,
                        'unit' => (string) ($product->unit ?: 'un'),
                        'customer_id' => $cid,
                        'customer_name' => $customerMap[$cid]['customer']->trade_name ?: $customerMap[$cid]['customer']->name,
                        'quantity' => (float) $qty,
                        'unit_price' => (float) $unitPrice,
                        'estimated_gross' => (float) $lineGross,
                    ];
                }
            }
        }

        $payload = [
            'sales_project_id' => (int) $project->id,
            'approve_delivery_ids' => array_values($toApprove),
            'plan' => $planByDelivery,
        ];

        $preview = [
            'project_title' => (string) $project->title,
            'pending_approvals_count' => count($toApprove),
            'distribution_lines_count' => count($previewLines),
            'estimated_total_gross' => (float) $totalGross,
            'lines' => $previewLines,
        ];

        return $this->staging->stage($context, 'distribution.batch_create', $payload, $preview, (int) $project->id);
    }

    private function commitBatch(McpContext $context, McpStagedOperation $op): array
    {
        $payload = (array) $op->payload;
        $commands = app(DeliveryCommands::class);
        $createdIds = [];

        DB::transaction(function () use ($context, $payload, $commands, &$createdIds): void {
            foreach ($payload['approve_delivery_ids'] ?? [] as $deliveryId) {
                $resp = $commands->approveDelivery((int) $deliveryId);
                $body = $resp->getData(true);
                if (! $resp->isSuccessful() || empty($body['success'])) {
                    throw ValidationException::withMessages(['approve' => $body['message'] ?? "Falha ao aprovar entrega #{$deliveryId}."]);
                }
            }

            foreach ($payload['plan'] as $deliveryId => $distributions) {
                $req = Request::create('/mcp/commit-distribution', 'POST', ['distributions' => $distributions]);
                $req->setUserResolver(fn () => $context->user);
                $req->headers->set('Idempotency-Key', (string) Str::uuid());
                if (request()->hasSession()) {
                    $req->setLaravelSession(request()->session());
                }

                $resp = $commands->distribute($req, (int) $deliveryId);
                $body = $resp->getData(true);
                if (! $resp->isSuccessful() || empty($body['success'])) {
                    throw ValidationException::withMessages(['distributions' => $body['message'] ?? "Falha ao distribuir entrega #{$deliveryId}."]);
                }
                foreach ($body['created_ids'] ?? [] as $id) {
                    $createdIds[] = (int) $id;
                }
            }
        }, 3);

        return [
            'sales_project_id' => (int) $payload['sales_project_id'],
            'created_count' => count($createdIds),
            'created_distribution_ids' => $createdIds,
        ];
    }
}
