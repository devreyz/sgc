<?php

namespace App\Mcp\Tools;

use App\Enums\CustomerReceiptStatus;
use App\Mcp\McpContext;
use App\Mcp\McpFriendlyFormatter;
use App\Mcp\StagedOperationService;
use App\Models\CustomerBillingReceipt;
use App\Models\McpStagedOperation;
use App\Models\ProductionDelivery;
use App\Services\Accounting\AccountingAccessService;
use App\Services\Accounting\AccountingBillingService;
use App\Services\Accounting\AccountingProcessIntegrityService;
use App\Services\CustomerBillingReceiptService;
use App\Services\CustomerBillingSelectionService;
use App\Services\Planning\QuantityMassConverter;
use App\Services\TenantIdentityService;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

final class AccountingTools implements McpToolProvider
{
    public function __construct(private readonly StagedOperationService $staging)
    {
        $this->staging->registerHandler('accounting.billing_create', fn (McpContext $ctx, McpStagedOperation $op) => $this->commitBilling($ctx, $op));
        $this->staging->registerHandler('accounting.billing_discard', fn (McpContext $ctx, McpStagedOperation $op) => $this->commitDiscardDraft($ctx, $op));
    }

    public function definitions(McpContext $context): array
    {
        $tools = [
            [
                'name' => 'list_accounting_billings',
                'description' => 'Lista faturamentos/cobranças de compradores no Portal Contábil respeitando o escopo do usuário na organização (incluindo contadores restritos).',
                'scope' => 'mcp:accounting',
                'write' => false,
                'inputSchema' => [
                    'type' => 'object',
                    'properties' => (object) [
                        'sales_project_id' => ['type' => 'integer', 'minimum' => 1],
                        'status' => ['type' => 'string', 'enum' => array_map(fn (CustomerReceiptStatus $s) => $s->value, CustomerReceiptStatus::cases())],
                        'customer_id' => ['type' => 'integer', 'minimum' => 1],
                        'organization_id' => ['type' => 'integer', 'minimum' => 1],
                        'from_date' => ['type' => 'string', 'pattern' => '^\d{4}-\d{2}-\d{2}$'],
                        'to_date' => ['type' => 'string', 'pattern' => '^\d{4}-\d{2}-\d{2}$'],
                        'limit' => ['type' => 'integer', 'minimum' => 1, 'maximum' => 50],
                    ],
                    'required' => [],
                    'additionalProperties' => false,
                ],
                'annotations' => ['readOnlyHint' => true, 'destructiveHint' => false, 'idempotentHint' => true, 'openWorldHint' => false],
            ],
            [
                'name' => 'select_distributions_for_billing',
                'description' => 'Seleciona automaticamente distribuições aprovadas e ainda NÃO faturadas com filtros flexíveis (ordem: oldest_first ou newest_first) até atingir um peso alvo (target_weight_kg, ex.: 2000 para 2 toneladas), quantidade alvo ou valor alvo, minimizando a diferença.',
                'scope' => 'mcp:accounting',
                'write' => false,
                'inputSchema' => [
                    'type' => 'object',
                    'properties' => (object) [
                        'project_ids' => ['type' => 'array', 'minItems' => 1, 'maxItems' => 20, 'items' => ['type' => 'integer', 'minimum' => 1]],
                        'customer_id' => ['type' => 'integer', 'minimum' => 1],
                        'organization_id' => ['type' => 'integer', 'minimum' => 1],
                        'from_date' => ['type' => 'string', 'pattern' => '^\d{4}-\d{2}-\d{2}$'],
                        'to_date' => ['type' => 'string', 'pattern' => '^\d{4}-\d{2}-\d{2}$'],
                        'product_ids' => ['type' => 'array', 'maxItems' => 50, 'items' => ['type' => 'integer', 'minimum' => 1]],
                        'associate_ids' => ['type' => 'array', 'maxItems' => 50, 'items' => ['type' => 'integer', 'minimum' => 1]],
                        'member_queries' => ['type' => 'array', 'maxItems' => 50, 'items' => ['type' => 'string', 'maxLength' => 120]],
                        'order' => ['type' => 'string', 'enum' => ['oldest_first', 'newest_first']],
                        'target_weight_kg' => ['type' => 'number', 'minimum' => 0.1],
                        'target_quantity' => ['type' => 'number', 'minimum' => 0.001],
                        'target_value' => ['type' => 'number', 'minimum' => 0.01],
                        'tolerance_mode' => ['type' => 'string', 'enum' => ['closest', 'at_most', 'at_least']],
                        'max_items' => ['type' => 'integer', 'minimum' => 1, 'maximum' => 1000],
                    ],
                    'required' => ['project_ids'],
                    'additionalProperties' => false,
                ],
                'annotations' => ['readOnlyHint' => true, 'destructiveHint' => false, 'idempotentHint' => true, 'openWorldHint' => false],
            ],
            [
                'name' => 'review_accounting_billing',
                'description' => 'Executa auditoria de integridade em um faturamento existente (verifica snapshot, distribuições removidas/adicionadas, itens sem preço ou valor inválido) e retorna linhas consolidadas.',
                'scope' => 'mcp:accounting',
                'write' => false,
                'inputSchema' => [
                    'type' => 'object',
                    'properties' => (object) [
                        'receipt_id' => ['type' => 'integer', 'minimum' => 1],
                    ],
                    'required' => ['receipt_id'],
                    'additionalProperties' => false,
                ],
                'annotations' => ['readOnlyHint' => true, 'destructiveHint' => false, 'idempotentHint' => true, 'openWorldHint' => false],
            ],
            [
                'name' => 'prepare_accounting_billing',
                'description' => 'Prepara um faturamento contábil (por padrão em rascunho; opcionalmente emitido se finalize=true) usando as distribuições selecionadas. Calcula totais, taxas e snapshot oficial antes de confirmar. Exige expected_tenant_id.',
                'scope' => 'mcp:accounting',
                'write' => true,
                'inputSchema' => [
                    'type' => 'object',
                    'properties' => (object) [
                        'expected_tenant_id' => ['type' => 'integer', 'minimum' => 1],
                        'project_ids' => ['type' => 'array', 'minItems' => 1, 'maxItems' => 20, 'items' => ['type' => 'integer', 'minimum' => 1]],
                        'customer_id' => ['type' => 'integer', 'minimum' => 1],
                        'organization_id' => ['type' => 'integer', 'minimum' => 1],
                        'distribution_ids' => ['type' => 'array', 'minItems' => 1, 'maxItems' => 1000, 'items' => ['type' => 'integer', 'minimum' => 1]],
                        'issued_at' => ['type' => 'string', 'pattern' => '^\d{4}-\d{2}-\d{2}$'],
                        'from_date' => ['type' => 'string', 'pattern' => '^\d{4}-\d{2}-\d{2}$'],
                        'to_date' => ['type' => 'string', 'pattern' => '^\d{4}-\d{2}-\d{2}$'],
                        'notes' => ['type' => 'string', 'maxLength' => 1000],
                        'finalize' => ['type' => 'boolean'],
                    ],
                    'required' => ['expected_tenant_id', 'project_ids', 'distribution_ids'],
                    'additionalProperties' => false,
                ],
                'annotations' => ['readOnlyHint' => false, 'destructiveHint' => false, 'idempotentHint' => false, 'openWorldHint' => false],
            ],
            [
                'name' => 'prepare_discard_billing_draft',
                'description' => 'Prepara o descarte seguro de um faturamento ainda em rascunho (sem pagamentos), liberando suas distribuições para nova seleção.',
                'scope' => 'mcp:accounting',
                'write' => true,
                'inputSchema' => [
                    'type' => 'object',
                    'properties' => (object) [
                        'expected_tenant_id' => ['type' => 'integer', 'minimum' => 1],
                        'receipt_id' => ['type' => 'integer', 'minimum' => 1],
                        'reason' => ['type' => 'string', 'minLength' => 5, 'maxLength' => 255],
                    ],
                    'required' => ['expected_tenant_id', 'receipt_id', 'reason'],
                    'additionalProperties' => false,
                ],
                'annotations' => ['readOnlyHint' => false, 'destructiveHint' => false, 'idempotentHint' => false, 'openWorldHint' => false],
            ],
        ];

        return $tools;
    }

    public function execute(McpContext $context, string $tool, array $arguments): array
    {
        return match ($tool) {
            'list_accounting_billings' => $this->listBillings($context, $arguments),
            'select_distributions_for_billing' => $this->selectForBilling($context, $arguments),
            'review_accounting_billing' => $this->reviewBilling($context, (int) $arguments['receipt_id']),
            'prepare_accounting_billing' => $this->prepareBilling($context, $arguments),
            'prepare_discard_billing_draft' => $this->prepareDiscardDraft($context, $arguments),
        };
    }

    private function assertProjectsInScope(McpContext $context, array $projectIds): array
    {
        $ids = array_values(array_unique(array_map('intval', $projectIds)));
        $access = app(AccountingAccessService::class);
        $allowed = $access->projectIds($context->user, (int) $context->tenant->id)->all();

        foreach ($ids as $id) {
            if (! in_array($id, $allowed, true)) {
                throw ValidationException::withMessages([
                    'project_ids' => "Projeto #{$id} não pertence à organização ou está fora do seu escopo contábil.",
                ]);
            }
        }

        return $ids;
    }

    private function listBillings(McpContext $context, array $arguments): array
    {
        $query = CustomerBillingReceipt::withoutGlobalScopes()
            ->where('tenant_id', $context->tenant->id)
            ->when(isset($arguments['sales_project_id']), fn ($q) => $q->where('sales_project_id', (int) $arguments['sales_project_id']))
            ->when(isset($arguments['status']), fn ($q) => $q->where('status', $arguments['status']))
            ->when(isset($arguments['customer_id']), fn ($q) => $q->where('customer_id', (int) $arguments['customer_id']))
            ->when(isset($arguments['organization_id']), fn ($q) => $q->where('organization_id', (int) $arguments['organization_id']))
            ->when(isset($arguments['from_date']), fn ($q) => $q->whereDate('issued_at', '>=', $arguments['from_date']))
            ->when(isset($arguments['to_date']), fn ($q) => $q->whereDate('issued_at', '<=', $arguments['to_date']));

        app(AccountingAccessService::class)->scopeBillings($query, $context->user, (int) $context->tenant->id);

        $rows = $query->with(['project:id,title', 'customer:id,name,trade_name', 'organization:id,name,short_name'])
            ->orderByDesc('id')
            ->limit((int) ($arguments['limit'] ?? 25))
            ->get();

        return [
            'organization' => ['id' => (int) $context->tenant->id, 'name' => (string) $context->tenant->name],
            'count' => $rows->count(),
            'billings' => $rows->map(fn (CustomerBillingReceipt $r): array => [
                'receipt_id' => (int) $r->id,
                'number' => $r->formatted_number,
                'sales_project_id' => (int) $r->sales_project_id,
                'sales_project_title' => $r->project?->title,
                'recipient' => $r->organization?->short_name ?: $r->organization?->name ?: $r->customer?->trade_name ?: $r->customer?->name,
                'situacao' => McpFriendlyFormatter::receiptStatusLabel($r->status?->value),
                'issued_at' => $r->issued_at?->format('Y-m-d'),
                'from_date' => $r->from_date?->format('Y-m-d'),
                'to_date' => $r->to_date?->format('Y-m-d'),
                'distribution_count' => count((array) $r->delivery_ids),
                'total_gross' => (float) ($r->total_gross ?? 0),
                'total_fees' => (float) ($r->total_fees ?? 0),
                'total_net' => (float) ($r->total_net ?? 0),
                'amount_paid' => (float) ($r->amount_paid ?? 0),
            ])->all(),
        ];
    }

    private function selectForBilling(McpContext $context, array $arguments): array
    {
        $tenantId = (int) $context->tenant->id;
        $projectIds = $this->assertProjectsInScope($context, $arguments['project_ids']);
        $customerId = isset($arguments['customer_id']) ? (int) $arguments['customer_id'] : null;
        $orgId = isset($arguments['organization_id']) ? (int) $arguments['organization_id'] : null;

        if (($customerId ? 1 : 0) + ($orgId ? 1 : 0) !== 1) {
            throw ValidationException::withMessages(['customer_id' => 'Informe exatamente um customer_id ou um organization_id.']);
        }

        $order = (string) ($arguments['order'] ?? 'oldest_first');
        $toleranceMode = (string) ($arguments['tolerance_mode'] ?? 'closest');
        $maxItems = (int) ($arguments['max_items'] ?? 500);

        $targetWeightKg = isset($arguments['target_weight_kg']) ? (float) $arguments['target_weight_kg'] : null;
        $targetQuantity = isset($arguments['target_quantity']) ? (float) $arguments['target_quantity'] : null;
        $targetValue = isset($arguments['target_value']) ? (float) $arguments['target_value'] : null;

        $metric = match (true) {
            $targetWeightKg !== null => 'weight_kg',
            $targetQuantity !== null => 'quantity',
            $targetValue !== null => 'value',
            default => null,
        };
        $target = match ($metric) {
            'weight_kg' => $targetWeightKg,
            'quantity' => $targetQuantity,
            'value' => $targetValue,
            default => null,
        };

        $associateIds = array_map('intval', $arguments['associate_ids'] ?? []);
        foreach ($arguments['member_queries'] ?? [] as $memberQuery) {
            $res = McpLookup::resolveAssociate($context, null, (string) $memberQuery);
            if ($res['status'] !== 'resolved') {
                return [
                    'situacao' => 'Mais de um membro encontrado ou nenhum corresponde à busca',
                    'message' => "Não foi possível identificar um único membro para \"{$memberQuery}\". Confirme pelo nome ou apelido.",
                    'candidates' => $res['candidates'] ?? [],
                ];
            }
            $associateIds[] = (int) $res['model']->id;
        }
        $associateIds = array_values(array_unique($associateIds));

        $selectionService = app(CustomerBillingSelectionService::class);
        $query = $selectionService->eligibleQuery(
            $tenantId,
            $projectIds,
            $customerId,
            $orgId,
            $arguments['from_date'] ?? null,
            $arguments['to_date'] ?? null,
        )
            ->when(! empty($arguments['product_ids']), fn ($q) => $q->whereIn('product_id', array_map('intval', $arguments['product_ids'])))
            ->when($associateIds !== [], fn ($q) => $q->whereIn('associate_id', $associateIds))
            ->with(['product:id,name,unit', 'customer:id,name,trade_name', 'associate:id,tenant_id,user_id,nickname']);

        if ($order === 'newest_first') {
            $query->orderByDesc('delivery_date')->orderByDesc('id');
        } else {
            $query->orderBy('delivery_date')->orderBy('id');
        }

        $candidates = $query->limit(2500)->get();
        $converter = app(QuantityMassConverter::class);
        $skippedNonMass = 0;

        $scoredItems = [];
        foreach ($candidates as $row) {
            $unit = mb_strtolower(trim((string) ($row->product?->unit ?? '')));
            $weightKg = null;
            if (in_array($unit, ['t', 'ton', 'tonelada', 'toneladas'], true)) {
                $weightKg = (float) $row->quantity * 1000.0;
            } else {
                $factor = $converter->factor($row->product?->unit);
                if ($factor !== null) {
                    $weightKg = ((float) $row->quantity * (float) $factor) / 1000.0;
                }
            }

            if ($metric === 'weight_kg' && $weightKg === null) {
                $skippedNonMass++;

                continue;
            }

            $value = (float) $row->quantity * (float) $row->unit_price;
            $metricValue = match ($metric) {
                'weight_kg' => $weightKg,
                'quantity' => (float) $row->quantity,
                'value' => $value,
                default => (float) $row->quantity,
            };

            $scoredItems[] = [
                'row' => $row,
                'metric' => $metricValue,
                'weight_kg' => $weightKg,
                'value' => $value,
            ];
        }

        $chosen = [];
        if ($metric === null || $target === null) {
            $chosen = array_slice($scoredItems, 0, $maxItems);
        } else {
            $running = 0.0;
            $boundaryIndex = count($scoredItems);
            foreach ($scoredItems as $index => $entry) {
                if (count($chosen) >= $maxItems) {
                    break;
                }
                if ($running + $entry['metric'] <= $target) {
                    $chosen[] = $entry;
                    $running += $entry['metric'];
                } else {
                    $boundaryIndex = $index;
                    break;
                }
            }

            if ($running < $target && $boundaryIndex < count($scoredItems) && count($chosen) < $maxItems) {
                $window = array_slice($scoredItems, $boundaryIndex, 40);
                if ($toleranceMode === 'at_most') {
                    // Pick the largest single candidate in the window that fits under the target.
                    $best = null;
                    foreach ($window as $cand) {
                        if ($running + $cand['metric'] <= $target && ($best === null || $cand['metric'] > $best['metric'])) {
                            $best = $cand;
                        }
                    }
                    if ($best !== null) {
                        $chosen[] = $best;
                    }
                } elseif ($toleranceMode === 'at_least') {
                    // Add chronologically until target is met or exceeded.
                    foreach ($window as $cand) {
                        if (count($chosen) >= $maxItems || $running >= $target) {
                            break;
                        }
                        $chosen[] = $cand;
                        $running += $cand['metric'];
                    }
                } else {
                    // 'closest': pick whether stopping now or adding the closest candidate from the window minimizes |sum - target|.
                    $bestEntry = null;
                    $bestDiff = abs($target - $running);
                    foreach ($window as $cand) {
                        $diff = abs(($running + $cand['metric']) - $target);
                        if ($diff < $bestDiff) {
                            $bestDiff = $diff;
                            $bestEntry = $cand;
                        }
                    }
                    if ($bestEntry !== null) {
                        $chosen[] = $bestEntry;
                    }
                }
            }
        }

        $selectedIds = array_map(fn (array $e) => (int) $e['row']->id, $chosen);
        $achievedWeightKg = array_reduce($chosen, fn (float $sum, array $e) => $sum + (float) ($e['weight_kg'] ?? 0), 0.0);
        $achievedQuantity = array_reduce($chosen, fn (float $sum, array $e) => $sum + (float) $e['row']->quantity, 0.0);
        $achievedValue = array_reduce($chosen, fn (float $sum, array $e) => $sum + (float) $e['value'], 0.0);

        $preview = null;
        if ($selectedIds !== []) {
            $preview = app(AccountingBillingService::class)->preview($tenantId, [
                'project_ids' => $projectIds,
                'customer_id' => $customerId,
                'organization_id' => $orgId,
                'from_date' => $arguments['from_date'] ?? null,
                'to_date' => $arguments['to_date'] ?? null,
                'distribution_ids' => $selectedIds,
            ]);
        }

        $byProduct = [];
        foreach ($chosen as $entry) {
            /** @var ProductionDelivery $r */
            $r = $entry['row'];
            $pid = (int) $r->product_id;
            $byProduct[$pid] ??= [
                'product_id' => $pid,
                'product_name' => $r->product?->name ?? 'Produto',
                'unit' => $r->product?->unit ?: 'un',
                'quantity' => 0.0,
                'weight_kg' => 0.0,
                'gross_value' => 0.0,
                'count' => 0,
            ];
            $byProduct[$pid]['quantity'] += (float) $r->quantity;
            $byProduct[$pid]['weight_kg'] += (float) ($entry['weight_kg'] ?? 0);
            $byProduct[$pid]['gross_value'] += (float) $entry['value'];
            $byProduct[$pid]['count']++;
        }

        $names = app(TenantIdentityService::class)->namesForUsers(
            $tenantId,
            collect($chosen)->pluck('row.associate.user_id')->filter()
        );

        $orderLabel = $order === 'newest_first' ? 'Mais recentes primeiro' : 'Mais antigas primeiro';
        $toleranceLabel = match ($toleranceMode) {
            'at_most' => 'Até o limite informado',
            'at_least' => 'Pelo menos o valor informado',
            default => 'Mais próximo do alvo',
        };
        $metricLabel = match ($metric) {
            'weight_kg' => 'Peso (kg)',
            'quantity' => 'Quantidade',
            'value' => 'Valor financeiro',
            default => 'Sem meta definida',
        };

        return [
            'organization' => ['id' => $tenantId, 'name' => (string) $context->tenant->name],
            'project_ids' => $projectIds,
            'ordem' => $orderLabel,
            'criterio' => $toleranceLabel,
            'meta' => $metricLabel,
            'target_value' => $target,
            'selected_count' => count($selectedIds),
            'selected_distribution_ids' => $selectedIds,
            'achieved_weight_kg' => round($achievedWeightKg, 4),
            'achieved_weight_tons' => round($achievedWeightKg / 1000.0, 4),
            'target_delta_kg' => $targetWeightKg !== null ? round($achievedWeightKg - $targetWeightKg, 4) : null,
            'achieved_quantity' => round($achievedQuantity, 4),
            'achieved_estimated_gross' => round($achievedValue, 2),
            'skipped_non_mass_count' => $skippedNonMass,
            'totals' => $preview['totals'] ?? ['gross' => '0', 'fees' => '0', 'net' => '0'],
            'by_product' => array_values($byProduct),
            'distributions' => array_map(fn (array $e) => array_filter([
                'distribution_id' => (int) $e['row']->id,
                'date' => $e['row']->delivery_date?->format('Y-m-d'),
                'product' => $e['row']->product?->name,
                'unit' => $e['row']->product?->unit ?: 'un',
                'quantity' => (float) $e['row']->quantity,
                'weight_kg' => $e['weight_kg'] !== null ? round($e['weight_kg'], 4) : null,
                'unit_price' => (float) $e['row']->unit_price,
                'gross_value' => round($e['value'], 2),
                'producer' => $names[$e['row']->associate?->user_id] ?? $e['row']->associate?->nickname ?? 'Produtor',
                'producer_nickname' => $e['row']->associate?->nickname,
                'recipient' => $e['row']->customer?->trade_name ?: $e['row']->customer?->name,
            ], fn (mixed $v): bool => $v !== null), array_slice($chosen, 0, 100)),
            'next_step' => $selectedIds !== []
                ? 'Confirme com o usuário o peso, o valor e os itens selecionados de forma amigável antes de preparar o faturamento.'
                : 'Nenhuma distribuição disponível foi encontrada com os filtros informados.',
        ];
    }

    private function reviewBilling(McpContext $context, int $receiptId): array
    {
        $query = CustomerBillingReceipt::withoutGlobalScopes()
            ->where('tenant_id', $context->tenant->id)
            ->whereKey($receiptId);
        app(AccountingAccessService::class)->scopeBillings($query, $context->user, (int) $context->tenant->id);
        $receipt = $query->with(['project:id,title', 'customer:id,name,trade_name', 'organization:id,name,short_name'])->firstOrFail();

        $integrity = app(AccountingProcessIntegrityService::class)->inspect($receipt);
        $integrity['issues'] = array_map(fn (array $issue): array => [
            'gravidade' => ($issue['severity'] ?? '') === 'critical' ? 'Crítico' : 'Em preparação',
            'mensagem' => (string) ($issue['message'] ?? ''),
        ], $integrity['issues'] ?? []);

        return [
            'organization' => ['id' => (int) $context->tenant->id, 'name' => (string) $context->tenant->name],
            'billing' => [
                'receipt_id' => (int) $receipt->id,
                'number' => $receipt->formatted_number,
                'sales_project_id' => (int) $receipt->sales_project_id,
                'sales_project_title' => $receipt->project?->title,
                'recipient' => $receipt->organization?->short_name ?: $receipt->organization?->name ?: $receipt->customer?->trade_name ?: $receipt->customer?->name,
                'situacao' => McpFriendlyFormatter::receiptStatusLabel($receipt->status?->value),
                'total_gross' => (float) ($receipt->total_gross ?? 0),
                'total_fees' => (float) ($receipt->total_fees ?? 0),
                'total_net' => (float) ($receipt->total_net ?? 0),
                'amount_paid' => (float) ($receipt->amount_paid ?? 0),
                'distribution_count' => count((array) $receipt->delivery_ids),
            ],
            'integrity' => $integrity,
            'document_lines' => array_values((array) data_get($receipt->fee_snapshot, 'document_lines', [])),
        ];
    }

    private function prepareBilling(McpContext $context, array $arguments): array
    {
        McpLookup::assertTenant($context, (int) $arguments['expected_tenant_id']);
        $projectIds = $this->assertProjectsInScope($context, $arguments['project_ids']);

        if (! $context->isAdmin() && ! Gate::forUser($context->user)->allows('create', CustomerBillingReceipt::class)) {
            throw ValidationException::withMessages(['authorization' => 'Sem permissão para criar faturamentos.']);
        }

        $finalize = (bool) ($arguments['finalize'] ?? false);
        if ($finalize && ! $context->isAdmin() && ! $context->user->checkPermissionTo('update_customer::billing::receipt')) {
            throw ValidationException::withMessages(['finalize' => 'Sem permissão para emitir o faturamento diretamente; crie como rascunho.']);
        }

        $customerId = isset($arguments['customer_id']) ? (int) $arguments['customer_id'] : null;
        $orgId = isset($arguments['organization_id']) ? (int) $arguments['organization_id'] : null;
        if (($customerId ? 1 : 0) + ($orgId ? 1 : 0) !== 1) {
            throw ValidationException::withMessages(['customer_id' => 'Informe exatamente um customer_id ou um organization_id.']);
        }

        $service = app(AccountingBillingService::class);
        $data = [
            'project_ids' => $projectIds,
            'customer_id' => $customerId,
            'organization_id' => $orgId,
            'distribution_ids' => array_values(array_unique(array_map('intval', $arguments['distribution_ids']))),
            'issued_at' => $arguments['issued_at'] ?? $context->today,
            'from_date' => $arguments['from_date'] ?? null,
            'to_date' => $arguments['to_date'] ?? null,
            'notes' => $arguments['notes'] ?? null,
            'operation_key' => (string) Str::uuid(),
            'finalize' => $finalize,
        ];

        $preview = $service->preview((int) $context->tenant->id, $data);
        if ($preview['selected_ids'] === []) {
            throw ValidationException::withMessages(['distribution_ids' => 'Nenhuma distribuição elegível encontrada para o faturamento.']);
        }
        if ($preview['excluded_count'] > 0) {
            throw ValidationException::withMessages([
                'distribution_ids' => "A seleção contém {$preview['excluded_count']} distribuição(ões) incompatível(is). Revise antes de faturar.",
            ]);
        }

        return $this->staging->stage(
            $context,
            'accounting.billing_create',
            $data,
            [
                'finalize' => $finalize,
                'project_ids' => $projectIds,
                'summary' => $preview['summary'],
                'totals' => $preview['totals'],
                'lines' => $preview['lines'],
            ],
            $projectIds[0] ?? null,
        );
    }

    private function commitBilling(McpContext $context, McpStagedOperation $op): array
    {
        $payload = (array) $op->payload;
        $service = app(AccountingBillingService::class);
        $receipt = $service->saveDraft((int) $context->tenant->id, $payload, $context->user);

        if (! empty($payload['finalize'])) {
            $receipt = $service->freeze($receipt, $context->user);
        }

        return [
            'receipt_id' => (int) $receipt->id,
            'number' => $receipt->formatted_number,
            'situacao' => McpFriendlyFormatter::receiptStatusLabel($receipt->status?->value),
            'total_gross' => (float) ($receipt->total_gross ?? 0),
            'total_fees' => (float) ($receipt->total_fees ?? 0),
            'total_net' => (float) ($receipt->total_net ?? 0),
        ];
    }

    private function prepareDiscardDraft(McpContext $context, array $arguments): array
    {
        McpLookup::assertTenant($context, (int) $arguments['expected_tenant_id']);
        $receiptId = (int) $arguments['receipt_id'];
        $reason = trim((string) $arguments['reason']);

        $query = CustomerBillingReceipt::withoutGlobalScopes()
            ->where('tenant_id', $context->tenant->id)
            ->whereKey($receiptId);
        app(AccountingAccessService::class)->scopeBillings($query, $context->user, (int) $context->tenant->id);
        $receipt = $query->firstOrFail();

        if (! $receipt->isEditable()) {
            throw ValidationException::withMessages(['receipt_id' => 'Apenas faturamentos em rascunho podem ser descartados.']);
        }
        if ((float) ($receipt->amount_paid ?? 0) > 0) {
            throw ValidationException::withMessages(['receipt_id' => 'Este faturamento já possui pagamentos registrados.']);
        }

        return $this->staging->stage(
            $context,
            'accounting.billing_discard',
            ['receipt_id' => $receiptId, 'reason' => $reason],
            [
                'receipt_id' => $receiptId,
                'number' => $receipt->formatted_number,
                'distribution_count' => count((array) $receipt->delivery_ids),
                'reason' => $reason,
            ],
            (int) $receipt->sales_project_id,
        );
    }

    private function commitDiscardDraft(McpContext $context, McpStagedOperation $op): array
    {
        $payload = (array) $op->payload;
        $receiptId = (int) $payload['receipt_id'];

        $query = CustomerBillingReceipt::withoutGlobalScopes()
            ->where('tenant_id', $context->tenant->id)
            ->whereKey($receiptId);
        app(AccountingAccessService::class)->scopeBillings($query, $context->user, (int) $context->tenant->id);
        $receipt = $query->firstOrFail();

        app(CustomerBillingReceiptService::class)->discardDraftReceipt($receipt);

        return ['discarded_receipt_id' => $receiptId];
    }
}
