<?php

namespace App\Mcp\Tools;

use App\Enums\ExpenseStatus;
use App\Mcp\McpArtifactService;
use App\Mcp\McpContext;
use App\Mcp\McpFileUploadService;
use App\Mcp\McpFriendlyFormatter;
use App\Mcp\StagedOperationService;
use App\Models\Asset;
use App\Models\Expense;
use App\Models\McpStagedOperation;
use App\Models\Service;
use App\Models\ServiceExecution;
use App\Models\ServiceExecutionResource;
use App\Models\ServiceObligation;
use App\Models\ServiceOrder;
use App\Models\ServiceProvider;
use App\Models\ServiceProviderService;
use App\Models\ServiceVersion;
use App\Services\SecurityAuditService;
use App\Services\Services\CreateServiceOrder;
use App\Services\Services\ServiceEvidenceService;
use App\Services\Services\ServiceExecutionWorkflow;
use App\Services\Services\ServiceExpenseAttachmentService;
use App\Services\Services\ServiceExpenseService;
use App\Services\Services\ServiceObligationAdjustmentService;
use App\Services\Services\ServiceResourceService;
use Illuminate\Support\Arr;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

final class ServiceTools implements McpToolProvider
{
    public function __construct(
        private readonly StagedOperationService $staging,
        private readonly ?McpArtifactService $artifacts = null,
        private readonly ?McpFileUploadService $uploads = null,
    ) {
        $this->staging->registerHandler('service_order.action', fn (McpContext $ctx, McpStagedOperation $op) => $this->commitOrderAction($ctx, $op));
        $this->staging->registerHandler('service_resource.add', fn (McpContext $ctx, McpStagedOperation $op) => $this->commitServiceResource($ctx, $op));
        $this->staging->registerHandler('service_expense.create', fn (McpContext $ctx, McpStagedOperation $op) => $this->commitServiceExpenseCreate($ctx, $op));
        $this->staging->registerHandler('service_expense.action', fn (McpContext $ctx, McpStagedOperation $op) => $this->commitServiceExpenseAction($ctx, $op));
        $this->staging->registerHandler('service_obligation.adjust', fn (McpContext $ctx, McpStagedOperation $op) => $this->commitObligationAdjustment($ctx, $op));
    }

    private function artifacts(): McpArtifactService
    {
        return $this->artifacts ?? app(McpArtifactService::class);
    }

    private function uploads(): McpFileUploadService
    {
        return $this->uploads ?? app(McpFileUploadService::class);
    }

    public function definitions(McpContext $context): array
    {
        return [
            [
                'name' => 'list_service_catalog',
                'description' => 'Lista o catálogo de serviços ativos (unidade, tarifa, campos e fotos exigidos), prestadores habilitados e equipamentos/ativos disponíveis (sem CPF ou telefone).',
                'scope' => 'mcp:services',
                'write' => false,
                'inputSchema' => [
                    'type' => 'object',
                    'properties' => (object) [
                        'search' => ['type' => 'string', 'maxLength' => 120],
                    ],
                    'required' => [],
                    'additionalProperties' => false,
                ],
                'annotations' => ['readOnlyHint' => true, 'destructiveHint' => false, 'idempotentHint' => true, 'openWorldHint' => false],
            ],
            [
                'name' => 'list_service_orders',
                'description' => 'Lista ordens de serviço da organização com filtros por número, serviço, prestador, membro (apelido/nome), status, período ou apenas ordens em aberto.',
                'scope' => 'mcp:services',
                'write' => false,
                'inputSchema' => [
                    'type' => 'object',
                    'properties' => (object) [
                        'operational_status' => ['type' => 'string', 'enum' => ['scheduled', 'in_progress', 'submitted', 'validated', 'completed', 'rejected', 'cancelled']],
                        'order_number' => ['type' => 'string', 'maxLength' => 64],
                        'service_id' => ['type' => 'integer', 'minimum' => 1],
                        'service_query' => ['type' => 'string', 'maxLength' => 120],
                        'service_provider_id' => ['type' => 'integer', 'minimum' => 1],
                        'provider_query' => ['type' => 'string', 'maxLength' => 120],
                        'associate_id' => ['type' => 'integer', 'minimum' => 1],
                        'member_query' => ['type' => 'string', 'maxLength' => 120],
                        'only_open' => ['type' => 'boolean'],
                        'date_from' => ['type' => 'string', 'pattern' => '^\d{4}-\d{2}-\d{2}$'],
                        'date_to' => ['type' => 'string', 'pattern' => '^\d{4}-\d{2}-\d{2}$'],
                        'limit' => ['type' => 'integer', 'minimum' => 1, 'maximum' => 50],
                    ],
                    'required' => [],
                    'additionalProperties' => false,
                ],
                'annotations' => ['readOnlyHint' => true, 'destructiveHint' => false, 'idempotentHint' => true, 'openWorldHint' => false],
            ],
            [
                'name' => 'get_service_order_details',
                'description' => 'Consulta detalhes completos de uma ordem de serviço (campos preenchidos e pendentes, fotos/evidências exigidas como horímetro, insumos/descontos, despesas vinculadas e resumo financeiro quando autorizado).',
                'scope' => 'mcp:services',
                'write' => false,
                'inputSchema' => [
                    'type' => 'object',
                    'properties' => (object) [
                        'service_order_id' => ['type' => 'integer', 'minimum' => 1],
                        'order_number' => ['type' => 'string', 'maxLength' => 64],
                    ],
                    'required' => [],
                    'additionalProperties' => false,
                ],
                'annotations' => ['readOnlyHint' => true, 'destructiveHint' => false, 'idempotentHint' => true, 'openWorldHint' => false],
            ],
            [
                'name' => 'prepare_service_order',
                'description' => 'Prepara criação de nova ordem de serviço (aceitando nomes de serviço, prestador, equipamento e membro) ou ações na execução (save_draft, start, submit, approve, request_correction) para confirmação explícita.',
                'scope' => 'mcp:services',
                'write' => true,
                'inputSchema' => [
                    'type' => 'object',
                    'properties' => (object) [
                        'expected_tenant_id' => ['type' => 'integer', 'minimum' => 1],
                        'action' => ['type' => 'string', 'enum' => ['create', 'save_draft', 'start', 'submit', 'approve', 'request_correction']],
                        'service_order_id' => ['type' => 'integer', 'minimum' => 1],
                        'order_number' => ['type' => 'string', 'maxLength' => 64],
                        'service_version_id' => ['type' => 'integer', 'minimum' => 1],
                        'service_id' => ['type' => 'integer', 'minimum' => 1],
                        'service_query' => ['type' => 'string', 'maxLength' => 120],
                        'service_provider_id' => ['type' => 'integer', 'minimum' => 1],
                        'provider_query' => ['type' => 'string', 'maxLength' => 120],
                        'asset_id' => ['type' => 'integer', 'minimum' => 1],
                        'asset_query' => ['type' => 'string', 'maxLength' => 120],
                        'associate_id' => ['type' => 'integer', 'minimum' => 1],
                        'member_query' => ['type' => 'string', 'maxLength' => 120],
                        'beneficiary_name' => ['type' => 'string', 'maxLength' => 191],
                        'scheduled_at' => ['type' => 'string', 'maxLength' => 32],
                        'execution_date' => ['type' => 'string', 'pattern' => '^\d{4}-\d{2}-\d{2}$'],
                        'location' => ['type' => 'string', 'maxLength' => 255],
                        'notes' => ['type' => 'string', 'maxLength' => 1000],
                        'customer_rate' => ['type' => 'number', 'minimum' => 0],
                        'provider_rate' => ['type' => 'number', 'minimum' => 0],
                        'order_data' => ['type' => 'object'],
                        'values' => ['type' => 'object'],
                        'reason' => ['type' => 'string', 'maxLength' => 500],
                    ],
                    'required' => ['expected_tenant_id', 'action'],
                    'additionalProperties' => false,
                ],
                'annotations' => ['readOnlyHint' => false, 'destructiveHint' => false, 'idempotentHint' => false, 'openWorldHint' => false],
            ],
            [
                'name' => 'upload_service_evidence',
                'description' => 'Anexa diretamente uma foto (JPG/PNG/WebP) ou PDF (quando o campo aceitar arquivo) em base64 como comprovante de um campo da execução (ex.: foto de horímetro) ou de um insumo/recurso da ordem de serviço.',
                'scope' => 'mcp:services',
                'write' => true,
                'inputSchema' => [
                    'type' => 'object',
                    'properties' => (object) [
                        'expected_tenant_id' => ['type' => 'integer', 'minimum' => 1],
                        'service_order_id' => ['type' => 'integer', 'minimum' => 1],
                        'order_number' => ['type' => 'string', 'maxLength' => 64],
                        'field_key' => ['type' => 'string', 'maxLength' => 100],
                        'service_resource_id' => ['type' => 'integer', 'minimum' => 1],
                        'file_base64' => ['type' => 'string', 'minLength' => 16],
                        'filename' => ['type' => 'string', 'maxLength' => 120],
                    ],
                    'required' => ['expected_tenant_id', 'file_base64'],
                    'additionalProperties' => false,
                ],
                'annotations' => ['readOnlyHint' => false, 'destructiveHint' => false, 'idempotentHint' => false, 'openWorldHint' => false],
            ],
            [
                'name' => 'create_service_upload_link',
                'description' => 'Gera um link temporário seguro de uso único para a pessoa enviar foto ou PDF (ex.: foto de horímetro ou nota fiscal) direto pelo celular ou computador quando o chat não repassar o arquivo ao agente.',
                'scope' => 'mcp:services',
                'write' => true,
                'inputSchema' => [
                    'type' => 'object',
                    'properties' => (object) [
                        'expected_tenant_id' => ['type' => 'integer', 'minimum' => 1],
                        'target_type' => ['type' => 'string', 'enum' => ['evidence', 'resource', 'expense']],
                        'service_order_id' => ['type' => 'integer', 'minimum' => 1],
                        'order_number' => ['type' => 'string', 'maxLength' => 64],
                        'field_key' => ['type' => 'string', 'maxLength' => 100],
                        'service_resource_id' => ['type' => 'integer', 'minimum' => 1],
                        'service_expense_id' => ['type' => 'integer', 'minimum' => 1],
                    ],
                    'required' => ['expected_tenant_id', 'target_type'],
                    'additionalProperties' => false,
                ],
                'annotations' => ['readOnlyHint' => false, 'destructiveHint' => false, 'idempotentHint' => false, 'openWorldHint' => false],
            ],
            [
                'name' => 'prepare_service_resource',
                'description' => 'Prepara o lançamento de um insumo, material ou desconto em uma ordem de serviço — ex.: "Manoel forneceu 500 reais de óleo" (provided_by=customer, effect=deduct_from_receivable) com foto opcional da nota em base64 (JPG/PNG/WebP). Resolve automaticamente a ordem pelo nome/apelido do cliente quando houver apenas uma aberta.',
                'scope' => 'mcp:services',
                'write' => true,
                'inputSchema' => [
                    'type' => 'object',
                    'properties' => (object) [
                        'expected_tenant_id' => ['type' => 'integer', 'minimum' => 1],
                        'service_order_id' => ['type' => 'integer', 'minimum' => 1],
                        'order_number' => ['type' => 'string', 'maxLength' => 64],
                        'member_query' => ['type' => 'string', 'maxLength' => 120],
                        'provided_by' => ['type' => 'string', 'enum' => ['organization', 'provider', 'customer', 'third_party']],
                        'effect' => ['type' => 'string', 'enum' => ['information_only', 'deduct_from_receivable', 'add_to_receivable', 'reimburse_provider', 'create_association_expense']],
                        'description' => ['type' => 'string', 'minLength' => 2, 'maxLength' => 191],
                        'quantity' => ['type' => 'number', 'minimum' => 0],
                        'unit' => ['type' => 'string', 'maxLength' => 30],
                        'unit_price' => ['type' => 'number', 'minimum' => 0],
                        'amount' => ['type' => 'number', 'minimum' => 0.01],
                        'proof_base64' => ['type' => 'string', 'minLength' => 16],
                        'proof_filename' => ['type' => 'string', 'maxLength' => 120],
                    ],
                    'required' => ['expected_tenant_id', 'provided_by', 'effect', 'description', 'amount'],
                    'additionalProperties' => false,
                ],
                'annotations' => ['readOnlyHint' => false, 'destructiveHint' => false, 'idempotentHint' => false, 'openWorldHint' => false],
            ],
            [
                'name' => 'list_service_expenses',
                'description' => 'Lista despesas do módulo de serviços (vinculadas a ordens ou avulsas), com filtros por ordem, prestador, situação, período ou somente sem vínculo.',
                'scope' => 'mcp:services',
                'write' => false,
                'inputSchema' => [
                    'type' => 'object',
                    'properties' => (object) [
                        'service_order_id' => ['type' => 'integer', 'minimum' => 1],
                        'order_number' => ['type' => 'string', 'maxLength' => 64],
                        'service_provider_id' => ['type' => 'integer', 'minimum' => 1],
                        'unlinked_only' => ['type' => 'boolean'],
                        'date_from' => ['type' => 'string', 'pattern' => '^\d{4}-\d{2}-\d{2}$'],
                        'date_to' => ['type' => 'string', 'pattern' => '^\d{4}-\d{2}-\d{2}$'],
                        'limit' => ['type' => 'integer', 'minimum' => 1, 'maximum' => 50],
                    ],
                    'required' => [],
                    'additionalProperties' => false,
                ],
                'annotations' => ['readOnlyHint' => true, 'destructiveHint' => false, 'idempotentHint' => true, 'openWorldHint' => false],
            ],
            [
                'name' => 'prepare_service_expense',
                'description' => 'Prepara o lançamento de uma despesa de serviço (vinculada a uma ordem de serviço ou avulsa), com foto ou PDF opcional do comprovante/nota fiscal em base64.',
                'scope' => 'mcp:services',
                'write' => true,
                'inputSchema' => [
                    'type' => 'object',
                    'properties' => (object) [
                        'expected_tenant_id' => ['type' => 'integer', 'minimum' => 1],
                        'description' => ['type' => 'string', 'minLength' => 2, 'maxLength' => 191],
                        'amount' => ['type' => 'number', 'minimum' => 0.01],
                        'date' => ['type' => 'string', 'pattern' => '^\d{4}-\d{2}-\d{2}$'],
                        'due_date' => ['type' => 'string', 'pattern' => '^\d{4}-\d{2}-\d{2}$'],
                        'document_number' => ['type' => 'string', 'maxLength' => 80],
                        'notes' => ['type' => 'string', 'maxLength' => 1000],
                        'service_order_id' => ['type' => 'integer', 'minimum' => 1],
                        'order_number' => ['type' => 'string', 'maxLength' => 64],
                        'member_query' => ['type' => 'string', 'maxLength' => 120],
                        'service_provider_id' => ['type' => 'integer', 'minimum' => 1],
                        'provider_query' => ['type' => 'string', 'maxLength' => 120],
                        'proof_base64' => ['type' => 'string', 'minLength' => 16],
                        'proof_filename' => ['type' => 'string', 'maxLength' => 120],
                    ],
                    'required' => ['expected_tenant_id', 'description', 'amount'],
                    'additionalProperties' => false,
                ],
                'annotations' => ['readOnlyHint' => false, 'destructiveHint' => false, 'idempotentHint' => false, 'openWorldHint' => false],
            ],
            [
                'name' => 'prepare_service_expense_action',
                'description' => 'Prepara vínculo (link), desvínculo (unlink) ou conversão (convert) de uma despesa de serviço em desconto no valor a receber de uma ordem de serviço.',
                'scope' => 'mcp:services',
                'write' => true,
                'inputSchema' => [
                    'type' => 'object',
                    'properties' => (object) [
                        'expected_tenant_id' => ['type' => 'integer', 'minimum' => 1],
                        'action' => ['type' => 'string', 'enum' => ['link', 'unlink', 'convert']],
                        'service_expense_id' => ['type' => 'integer', 'minimum' => 1],
                        'service_order_id' => ['type' => 'integer', 'minimum' => 1],
                        'order_number' => ['type' => 'string', 'maxLength' => 64],
                    ],
                    'required' => ['expected_tenant_id', 'action', 'service_expense_id'],
                    'additionalProperties' => false,
                ],
                'annotations' => ['readOnlyHint' => false, 'destructiveHint' => false, 'idempotentHint' => false, 'openWorldHint' => false],
            ],
            [
                'name' => 'upload_service_expense_attachment',
                'description' => 'Anexa diretamente uma imagem (JPG/PNG/WebP) ou documento PDF em base64 como comprovante de uma despesa de serviço já registrada.',
                'scope' => 'mcp:services',
                'write' => true,
                'inputSchema' => [
                    'type' => 'object',
                    'properties' => (object) [
                        'expected_tenant_id' => ['type' => 'integer', 'minimum' => 1],
                        'service_expense_id' => ['type' => 'integer', 'minimum' => 1],
                        'file_base64' => ['type' => 'string', 'minLength' => 16],
                        'filename' => ['type' => 'string', 'maxLength' => 120],
                    ],
                    'required' => ['expected_tenant_id', 'service_expense_id', 'file_base64'],
                    'additionalProperties' => false,
                ],
                'annotations' => ['readOnlyHint' => false, 'destructiveHint' => false, 'idempotentHint' => false, 'openWorldHint' => false],
            ],
            [
                'name' => 'prepare_service_adjustment',
                'description' => 'Prepara desconto (decrease) ou acréscimo (increase) no valor a receber ou a pagar de uma ordem de serviço validada, com justificativa obrigatória.',
                'scope' => 'mcp:services',
                'write' => true,
                'inputSchema' => [
                    'type' => 'object',
                    'properties' => (object) [
                        'expected_tenant_id' => ['type' => 'integer', 'minimum' => 1],
                        'service_order_id' => ['type' => 'integer', 'minimum' => 1],
                        'order_number' => ['type' => 'string', 'maxLength' => 64],
                        'obligation_kind' => ['type' => 'string', 'enum' => ['receivable', 'payable']],
                        'type' => ['type' => 'string', 'enum' => ['decrease', 'increase']],
                        'amount' => ['type' => 'number', 'minimum' => 0.01],
                        'reason' => ['type' => 'string', 'minLength' => 5, 'maxLength' => 500],
                    ],
                    'required' => ['expected_tenant_id', 'obligation_kind', 'type', 'amount', 'reason'],
                    'additionalProperties' => false,
                ],
                'annotations' => ['readOnlyHint' => false, 'destructiveHint' => false, 'idempotentHint' => false, 'openWorldHint' => false],
            ],
        ];
    }

    public function execute(McpContext $context, string $tool, array $arguments): array
    {
        return match ($tool) {
            'list_service_catalog' => $this->listCatalog($context, $arguments),
            'list_service_orders' => $this->listOrders($context, $arguments),
            'get_service_order_details' => $this->getOrderDetails($context, $arguments),
            'prepare_service_order' => $this->prepareOrderAction($context, $arguments),
            'upload_service_evidence' => $this->uploadEvidence($context, $arguments),
            'create_service_upload_link' => $this->createUploadLink($context, $arguments),
            'prepare_service_resource' => $this->prepareResource($context, $arguments),
            'list_service_expenses' => $this->listExpenses($context, $arguments),
            'prepare_service_expense' => $this->prepareExpense($context, $arguments),
            'prepare_service_expense_action' => $this->prepareExpenseAction($context, $arguments),
            'upload_service_expense_attachment' => $this->uploadExpenseAttachment($context, $arguments),
            'prepare_service_adjustment' => $this->prepareAdjustment($context, $arguments),
        };
    }

    private function canManageAllOrders(McpContext $context): bool
    {
        return $context->isAdmin()
            || $context->user->checkPermissionTo('operate_all_service_orders_portal')
            || $context->user->checkPermissionTo('view_service_management');
    }

    private function canManageExpenses(McpContext $context): bool
    {
        return $context->isAdmin()
            || $context->user->checkPermissionTo('manage_service_expenses')
            || $context->user->checkPermissionTo('view_service_management');
    }

    private function canSeeFinancials(McpContext $context): bool
    {
        return $this->canManageAllOrders($context)
            || $context->user->checkPermissionTo('view_service_receivables')
            || $context->user->checkPermissionTo('manage_service_receivables')
            || $context->user->checkPermissionTo('manage_service_payables');
    }

    private function assertOrderAccess(McpContext $context, ServiceOrder $order, bool $requireWrite = false): void
    {
        if ($this->canManageAllOrders($context)) {
            return;
        }

        $isOwnProvider = $context->provider && (int) $order->service_provider_id === (int) $context->provider->id;
        $isOwnAssociate = $context->associate && (int) $order->associate_id === (int) $context->associate->id;

        if ($requireWrite ? ! $isOwnProvider : (! $isOwnProvider && ! $isOwnAssociate)) {
            throw ValidationException::withMessages([
                'authorization' => $requireWrite
                    ? 'Você só pode atualizar ou enviar comprovantes para suas próprias ordens de serviço.'
                    : 'Você só pode consultar suas próprias ordens de serviço.',
            ]);
        }
    }

    /**
     * @return array{status: string, order?: ServiceOrder, candidates?: list<array<string, mixed>>}
     */
    private function resolveOrder(
        McpContext $context,
        ?int $orderId,
        ?string $orderNumber,
        ?string $memberQuery = null,
        bool $onlyOpen = false,
    ): array {
        $tenantId = (int) $context->tenant->id;
        $base = ServiceOrder::withoutGlobalScopes()
            ->where('tenant_id', $tenantId)
            ->with(['execution', 'service:id,name', 'asset:id,name,identifier']);

        if ($orderId) {
            return ['status' => 'resolved', 'order' => $base->findOrFail($orderId)];
        }

        if (filled($orderNumber)) {
            $term = trim((string) $orderNumber);
            $matches = (clone $base)->where('number', 'like', "%{$term}%")->limit(10)->get();
            if ($matches->count() === 1) {
                return ['status' => 'resolved', 'order' => $matches->first()];
            }
            $exact = $matches->first(fn (ServiceOrder $o) => mb_strtolower((string) $o->number) === mb_strtolower($term));
            if ($exact) {
                return ['status' => 'resolved', 'order' => $exact];
            }

            return [
                'status' => $matches->isEmpty() ? 'not_found' : 'ambiguous',
                'candidates' => $matches->map(fn (ServiceOrder $o) => $this->orderSummary($o))->all(),
            ];
        }

        if (filled($memberQuery)) {
            $res = McpLookup::resolveAssociate($context, null, $memberQuery);
            if ($res['status'] !== 'resolved') {
                return ['status' => 'member_ambiguous', 'candidates' => $res['candidates'] ?? []];
            }

            $orders = (clone $base)
                ->where('associate_id', (int) $res['model']->id)
                ->when(! $this->canManageAllOrders($context) && $context->provider, fn ($q) => $q->where('service_provider_id', $context->provider->id))
                ->when($onlyOpen, fn ($q) => $q->whereNotIn('operational_status', ['cancelled', 'completed']))
                ->orderByDesc('id')
                ->limit(10)
                ->get();

            if ($orders->count() === 1) {
                return ['status' => 'resolved', 'order' => $orders->first()];
            }

            return [
                'status' => $orders->isEmpty() ? 'not_found' : 'ambiguous',
                'candidates' => $orders->map(fn (ServiceOrder $o) => $this->orderSummary($o))->all(),
            ];
        }

        return ['status' => 'missing', 'candidates' => []];
    }

    /** @return array<string, mixed> */
    private function orderSummary(ServiceOrder $o): array
    {
        return array_filter([
            'service_order_id' => (int) $o->id,
            'number' => (string) $o->number,
            'service_name' => $o->service?->name,
            'equipamento' => $o->asset?->name,
            'beneficiary_name' => data_get($o->beneficiary_snapshot, 'name'),
            'provider_name' => data_get($o->provider_snapshot, 'name'),
            'situacao_ordem' => McpFriendlyFormatter::serviceStatusLabel($o->operational_status),
            'situacao_execucao' => $o->execution?->status ? McpFriendlyFormatter::serviceStatusLabel($o->execution->status) : null,
            'execution_quantity' => $o->execution?->quantity !== null ? (float) $o->execution->quantity : null,
            'scheduled_date' => $o->scheduled_date?->format('Y-m-d'),
            'execution_date' => $o->execution_date?->format('Y-m-d'),
            'location' => $o->location,
            'unit' => $o->unit,
        ], fn (mixed $v): bool => $v !== null);
    }

    private function listCatalog(McpContext $context, array $arguments): array
    {
        $tenantId = (int) $context->tenant->id;
        $services = Service::withoutGlobalScopes()
            ->where('tenant_id', $tenantId)
            ->where('status', true)
            ->when(filled($arguments['search'] ?? null), fn ($q) => $q->where('name', 'like', '%'.trim((string) $arguments['search']).'%'))
            ->orderBy('name')
            ->get();

        $versionIds = $services->pluck('current_version_id')->filter()->all();
        $versions = $versionIds === []
            ? collect()
            : ServiceVersion::withoutGlobalScopes()
                ->where('tenant_id', $tenantId)
                ->whereIn('id', $versionIds)
                ->with('fields')
                ->get()
                ->keyBy('id');

        $providers = ServiceProvider::withoutGlobalScopes()
            ->where('tenant_id', $tenantId)
            ->where('status', true)
            ->orderBy('name')
            ->get(['id', 'name']);

        $providerServices = ServiceProviderService::withoutGlobalScopes()
            ->where('tenant_id', $tenantId)
            ->where('status', true)
            ->get(['service_provider_id', 'service_id'])
            ->groupBy('service_provider_id');

        $assets = Asset::withoutGlobalScopes()
            ->where('tenant_id', $tenantId)
            ->whereNull('deleted_at')
            ->orderBy('name')
            ->get(['id', 'name', 'identifier', 'brand', 'model']);

        return [
            'organizacao' => (string) $context->tenant->name,
            'services' => $services->map(function (Service $s) use ($versions): array {
                $version = $versions->get($s->current_version_id);

                return [
                    'service_id' => (int) $s->id,
                    'name' => (string) $s->name,
                    'current_version_id' => $version?->id,
                    'unit' => $version?->unit,
                    'members_only' => (bool) ($version?->members_only ?? false),
                    'receivable_enabled' => (bool) ($version?->receivable_enabled ?? false),
                    'payable_enabled' => (bool) ($version?->payable_enabled ?? false),
                    'customer_rate' => $version?->customer_rate !== null ? (float) $version->customer_rate : null,
                    'fields' => $version?->fields->map(fn ($f) => array_filter([
                        'key' => $f->key,
                        'label' => $f->label,
                        'etapa' => McpFriendlyFormatter::serviceFieldPhaseLabel($f->phase),
                        'type' => $f->type,
                        'obrigatorio' => (bool) $f->required,
                        'aceita_arquivo' => in_array($f->type, ['image', 'file', 'signature'], true),
                        'unit' => $f->unit ?: null,
                        'options' => $f->options ?: null,
                    ], fn (mixed $v): bool => $v !== null))->values()->all() ?? [],
                ];
            })->all(),
            'providers' => $providers->map(fn (ServiceProvider $p) => [
                'service_provider_id' => (int) $p->id,
                'name' => (string) $p->name,
                'service_ids' => $providerServices->get($p->id, collect())->pluck('service_id')->map(fn ($id) => (int) $id)->values()->all(),
            ])->all(),
            'equipamentos' => $assets->map(fn (Asset $a) => array_filter([
                'asset_id' => (int) $a->id,
                'nome' => (string) $a->name,
                'identificador' => $a->identifier ?: null,
                'modelo' => trim(($a->brand ?? '').' '.($a->model ?? '')) ?: null,
            ], fn (mixed $v): bool => $v !== null))->all(),
        ];
    }

    private function listOrders(McpContext $context, array $arguments): array
    {
        $tenantId = (int) $context->tenant->id;
        $canAll = $this->canManageAllOrders($context);

        $associateId = isset($arguments['associate_id']) ? (int) $arguments['associate_id'] : null;
        if (! $associateId && filled($arguments['member_query'] ?? null)) {
            $res = McpLookup::resolveAssociate($context, null, (string) $arguments['member_query']);
            if ($res['status'] !== 'resolved') {
                return [
                    'situacao' => 'Mais de um membro encontrado ou nenhum corresponde à busca',
                    'message' => 'Não foi possível identificar um único membro com esse nome ou apelido.',
                    'candidates' => $res['candidates'] ?? [],
                ];
            }
            $associateId = (int) $res['model']->id;
        }

        $serviceId = isset($arguments['service_id']) ? (int) $arguments['service_id'] : null;
        if (! $serviceId && filled($arguments['service_query'] ?? null)) {
            $serviceId = Service::withoutGlobalScopes()
                ->where('tenant_id', $tenantId)
                ->where('name', 'like', '%'.trim((string) $arguments['service_query']).'%')
                ->value('id');
            if (! $serviceId) {
                return ['organizacao' => (string) $context->tenant->name, 'count' => 0, 'orders' => []];
            }
        }

        $providerId = isset($arguments['service_provider_id']) ? (int) $arguments['service_provider_id'] : null;
        if (! $providerId && filled($arguments['provider_query'] ?? null)) {
            $providerId = ServiceProvider::withoutGlobalScopes()
                ->where('tenant_id', $tenantId)
                ->where('name', 'like', '%'.trim((string) $arguments['provider_query']).'%')
                ->value('id');
            if (! $providerId) {
                return ['organizacao' => (string) $context->tenant->name, 'count' => 0, 'orders' => []];
            }
        }

        $orders = ServiceOrder::withoutGlobalScopes()
            ->where('tenant_id', $tenantId)
            ->when(! $canAll, function ($q) use ($context): void {
                $q->where(function ($sub) use ($context): void {
                    if ($context->provider) {
                        $sub->orWhere('service_provider_id', $context->provider->id);
                    }
                    if ($context->associate) {
                        $sub->orWhere('associate_id', $context->associate->id);
                    }
                    if (! $context->provider && ! $context->associate) {
                        $sub->whereRaw('1 = 0');
                    }
                });
            })
            ->when(isset($arguments['operational_status']), fn ($q) => $q->where('operational_status', $arguments['operational_status']))
            ->when(! empty($arguments['only_open']), fn ($q) => $q->whereIn('operational_status', ['scheduled', 'in_progress', 'submitted', 'rejected']))
            ->when(filled($arguments['order_number'] ?? null), fn ($q) => $q->where('number', 'like', '%'.trim((string) $arguments['order_number']).'%'))
            ->when($serviceId, fn ($q) => $q->where('service_id', $serviceId))
            ->when($providerId, fn ($q) => $q->where('service_provider_id', $providerId))
            ->when($associateId, fn ($q) => $q->where('associate_id', $associateId))
            ->when(isset($arguments['date_from']), fn ($q) => $q->whereDate('scheduled_date', '>=', $arguments['date_from']))
            ->when(isset($arguments['date_to']), fn ($q) => $q->whereDate('scheduled_date', '<=', $arguments['date_to']))
            ->with(['service:id,name', 'asset:id,name,identifier', 'execution:id,service_order_id,status,quantity,lock_version'])
            ->orderByDesc('id')
            ->limit((int) ($arguments['limit'] ?? 25))
            ->get();

        return [
            'organizacao' => (string) $context->tenant->name,
            'count' => $orders->count(),
            'orders' => $orders->map(fn (ServiceOrder $o): array => $this->orderSummary($o))->all(),
        ];
    }

    private function getOrderDetails(McpContext $context, array $arguments): array
    {
        $resolved = $this->resolveOrder(
            $context,
            isset($arguments['service_order_id']) ? (int) $arguments['service_order_id'] : null,
            $arguments['order_number'] ?? null,
        );

        if ($resolved['status'] !== 'resolved') {
            return [
                'situacao' => 'Ordem de serviço não identificada de forma única',
                'message' => 'Informe o número da ordem de serviço para consultar os detalhes.',
                'candidates' => $resolved['candidates'] ?? [],
            ];
        }

        $order = $resolved['order']->load([
            'service:id,name',
            'asset:id,name,identifier',
            'execution.evidences.document:id,original_name,mime_type,size',
            'execution.resources',
            'execution.obligations.adjustments',
        ]);

        $this->assertOrderAccess($context, $order, requireWrite: false);
        $execution = $order->execution;

        $evidencesByKey = $execution
            ? $execution->evidences->groupBy('field_key')
            : collect();

        $fieldsInfo = [];
        $pendingRequired = [];
        if ($execution) {
            $values = (array) ($execution->values ?? []);
            foreach ((array) data_get($execution->catalog_snapshot, 'fields', []) as $field) {
                $key = (string) ($field['key'] ?? '');
                if ($key === '') {
                    continue;
                }
                $type = (string) ($field['type'] ?? 'text');
                $isFileField = in_array($type, ['image', 'file', 'signature'], true);
                $required = (bool) ($field['required'] ?? false);
                $fieldEvidences = $evidencesByKey->get($key, collect());
                $currentVal = Arr::get($values, $key);
                $isPending = $isFileField ? $fieldEvidences->isEmpty() : ($currentVal === null || $currentVal === '');

                if ($required && $isPending) {
                    $pendingRequired[] = [
                        'campo' => (string) ($field['label'] ?? $key),
                        'key' => $key,
                        'etapa' => McpFriendlyFormatter::serviceFieldPhaseLabel($field['phase'] ?? null),
                        'tipo_pendencia' => $isFileField ? 'Envio de foto ou comprovante' : 'Preenchimento de informação',
                    ];
                }

                $fieldsInfo[] = array_filter([
                    'key' => $key,
                    'label' => (string) ($field['label'] ?? $key),
                    'etapa' => McpFriendlyFormatter::serviceFieldPhaseLabel($field['phase'] ?? null),
                    'tipo' => $type,
                    'obrigatorio' => $required,
                    'aceita_arquivo' => $isFileField,
                    'valor_atual' => $isFileField ? null : $currentVal,
                    'evidencias_anexadas' => $isFileField ? $fieldEvidences->count() : null,
                    'arquivos' => $isFileField && $fieldEvidences->isNotEmpty()
                        ? $fieldEvidences->map(fn ($ev) => $ev->document?->original_name ?? 'anexo')->values()->all()
                        : null,
                    'pendente' => $isPending,
                ], fn (mixed $v): bool => $v !== null);
            }
        }

        $resources = $execution
            ? $execution->resources->map(function (ServiceExecutionResource $r) use ($evidencesByKey): array {
                $photos = $evidencesByKey->get($r->evidenceKey(), collect());

                return [
                    'service_resource_id' => (int) $r->id,
                    'descricao' => (string) $r->description,
                    'fornecido_por' => McpFriendlyFormatter::serviceResourceProviderLabel($r->provided_by),
                    'efeito_financeiro' => McpFriendlyFormatter::serviceResourceEffectLabel($r->effect),
                    'valor' => (float) $r->amount,
                    'comprovantes_anexados' => $photos->count(),
                ];
            })->all()
            : [];

        $expenses = Expense::withoutGlobalScopes()
            ->where('tenant_id', $context->tenant->id)
            ->where('origin_module', 'services')
            ->where(function ($q) use ($order, $execution): void {
                $q->where(function ($sub) use ($order): void {
                    $sub->where('expenseable_type', ServiceOrder::class)->where('expenseable_id', $order->id);
                });
                if ($execution) {
                    $q->orWhere(function ($sub) use ($execution): void {
                        $sub->where('expenseable_type', ServiceExecution::class)->where('expenseable_id', $execution->id);
                    });
                }
            })
            ->withCount('documents')
            ->get()
            ->map(fn (Expense $e): array => [
                'service_expense_id' => (int) $e->id,
                'descricao' => (string) $e->description,
                'valor' => (float) $e->total_amount,
                'data' => $e->date?->format('Y-m-d'),
                'situacao' => McpFriendlyFormatter::serviceExpenseStatusLabel($e->status?->value),
                'comprovantes_anexados' => (int) $e->documents_count,
            ])->all();

        $financial = null;
        if ($execution && $this->canSeeFinancials($context)) {
            $obligations = $execution->obligations->map(fn (ServiceObligation $ob): array => [
                'tipo' => $ob->direction === 'receivable' ? 'A receber do cliente' : 'A pagar ao prestador',
                'valor_original' => (float) $ob->principal_amount,
                'ajustes_e_descontos' => (float) $ob->adjustment_amount,
                'valor_atual' => (float) $ob->total_amount,
                'valor_pago' => (float) $ob->paid_amount,
                'situacao' => McpFriendlyFormatter::serviceStatusLabel($ob->status),
                'ajustes' => $ob->adjustments->map(fn ($adj) => [
                    'tipo' => $adj->type === 'decrease' ? 'Desconto' : 'Acréscimo',
                    'valor' => abs((float) $adj->amount),
                    'motivo' => (string) $adj->reason,
                ])->all(),
            ])->all();

            $preview = null;
            if (! $execution->isFrozen()) {
                try {
                    $preview = app(ServiceExecutionWorkflow::class)->preview($execution, []);
                } catch (\Throwable) {
                    $preview = null;
                }
            }

            $financial = array_filter([
                'previa_calculo' => $preview ? [
                    'quantidade_calculada' => $preview['primary_quantity'] ?? null,
                    'total_a_receber' => $preview['receivable_total'] ?? null,
                    'total_a_pagar' => $preview['payable_total'] ?? null,
                ] : null,
                'obrigacoes' => $obligations,
            ], fn (mixed $v): bool => $v !== null);
        }

        return array_filter([
            'organizacao' => (string) $context->tenant->name,
            'ordem' => $this->orderSummary($order),
            'observacoes' => data_get($order->order_data, 'notes'),
            'campos_execucao' => $fieldsInfo,
            'pendencias_obrigatorias' => $pendingRequired,
            'recursos_e_insumos' => $resources,
            'despesas_vinculadas' => $expenses,
            'resumo_financeiro' => $financial,
        ], fn (mixed $v): bool => $v !== null);
    }

    private function prepareOrderAction(McpContext $context, array $arguments): array
    {
        McpLookup::assertTenant($context, (int) $arguments['expected_tenant_id']);
        $tenantId = (int) $context->tenant->id;
        $action = (string) $arguments['action'];

        if ($action === 'create') {
            if (! $this->canManageAllOrders($context)) {
                throw ValidationException::withMessages(['authorization' => 'Sem permissão para criar ordens de serviço.']);
            }

            $version = $this->resolveServiceVersion($tenantId, $arguments);
            if (is_array($version)) {
                return $version;
            }

            $associateId = isset($arguments['associate_id']) ? (int) $arguments['associate_id'] : null;
            $memberDisplay = null;
            $memberNickname = null;
            if (! $associateId && filled($arguments['member_query'] ?? null)) {
                $res = McpLookup::resolveAssociate($context, null, (string) $arguments['member_query']);
                if ($res['status'] !== 'resolved') {
                    return [
                        'situacao' => 'Mais de um membro encontrado ou nenhum corresponde à busca',
                        'campo' => 'membro',
                        'message' => 'Confirme qual membro pelo nome ou apelido.',
                        'candidates' => $res['candidates'] ?? [],
                    ];
                }
                $associateId = (int) $res['model']->id;
                $memberDisplay = (string) $res['model']->display_name;
                $memberNickname = $res['model']->nickname ? (string) $res['model']->nickname : null;
            } elseif ($associateId) {
                $res = McpLookup::resolveAssociate($context, $associateId, null);
                if ($res['status'] === 'resolved') {
                    $memberDisplay = (string) $res['model']->display_name;
                    $memberNickname = $res['model']->nickname ? (string) $res['model']->nickname : null;
                }
            }

            $provider = $this->resolveProvider($tenantId, $arguments['service_provider_id'] ?? null, $arguments['provider_query'] ?? null);
            if (is_array($provider)) {
                return $provider;
            }

            $asset = $this->resolveAsset($tenantId, $arguments['asset_id'] ?? null, $arguments['asset_query'] ?? null);
            if (is_array($asset)) {
                return $asset;
            }

            $payload = array_filter([
                'action' => 'create',
                'service_version_id' => (int) $version->id,
                'service_provider_id' => $provider?->id ? (int) $provider->id : null,
                'asset_id' => $asset?->id ? (int) $asset->id : null,
                'associate_id' => $associateId,
                'beneficiary_name' => $arguments['beneficiary_name'] ?? null,
                'scheduled_at' => $arguments['scheduled_at'] ?? null,
                'execution_date' => $arguments['execution_date'] ?? null,
                'location' => $arguments['location'] ?? null,
                'notes' => $arguments['notes'] ?? null,
                'customer_rate' => isset($arguments['customer_rate']) ? (float) $arguments['customer_rate'] : null,
                'provider_rate' => isset($arguments['provider_rate']) ? (float) $arguments['provider_rate'] : null,
                'order_data' => isset($arguments['order_data']) ? (array) $arguments['order_data'] : null,
            ], fn (mixed $v): bool => $v !== null);

            return $this->staging->stage($context, 'service_order.action', $payload, array_filter([
                'acao' => McpFriendlyFormatter::serviceOrderActionLabel('create'),
                'servico' => $version->service?->name,
                'prestador' => $provider?->name,
                'equipamento' => $asset?->name,
                'membro' => McpFriendlyFormatter::memberLabel($memberDisplay, $memberNickname),
                'beneficiario' => $payload['beneficiary_name'] ?? null,
                'agendado_para' => $payload['scheduled_at'] ?? null,
                'local' => $payload['location'] ?? null,
            ], fn (mixed $v): bool => $v !== null && $v !== 'Membro'));
        }

        $resolved = $this->resolveOrder(
            $context,
            isset($arguments['service_order_id']) ? (int) $arguments['service_order_id'] : null,
            $arguments['order_number'] ?? null,
            $arguments['member_query'] ?? null,
            onlyOpen: true,
        );

        if ($resolved['status'] !== 'resolved') {
            return [
                'situacao' => 'Ordem de serviço não identificada de forma única',
                'message' => 'Informe qual ordem de serviço deseja atualizar.',
                'candidates' => $resolved['candidates'] ?? [],
            ];
        }

        $order = $resolved['order'];
        if (! $order->execution) {
            throw ValidationException::withMessages(['service_order_id' => 'Ordem sem registro de execução associado.']);
        }

        if (in_array($action, ['approve', 'request_correction'], true) && ! $this->canManageAllOrders($context)) {
            throw ValidationException::withMessages(['authorization' => 'Sem permissão para aprovar ou devolver execuções de serviço.']);
        }

        if (in_array($action, ['save_draft', 'start', 'submit'], true)) {
            $this->assertOrderAccess($context, $order, requireWrite: true);
        }

        $reason = trim((string) ($arguments['reason'] ?? ''));
        if ($action === 'request_correction' && mb_strlen($reason) < 3) {
            throw ValidationException::withMessages(['reason' => 'Informe o motivo da solicitação de correção.']);
        }

        $values = (array) ($arguments['values'] ?? []);
        $missingAlerts = [];
        if ($action === 'submit') {
            $merged = array_replace($order->execution->values ?? [], $values);
            foreach ((array) data_get($order->execution->catalog_snapshot, 'fields', []) as $field) {
                if (! ($field['required'] ?? false)) {
                    continue;
                }
                $key = (string) ($field['key'] ?? '');
                $type = (string) ($field['type'] ?? 'text');
                if (in_array($type, ['image', 'file', 'signature'], true)) {
                    if (! $order->execution->evidences()->where('field_key', $key)->exists()) {
                        $missingAlerts[] = "Foto/comprovante obrigatório pendente: {$field['label']}";
                    }
                } elseif (! array_key_exists($key, $merged) || $merged[$key] === null || $merged[$key] === '') {
                    $missingAlerts[] = "Campo obrigatório pendente: {$field['label']}";
                }
            }
        }

        $payload = [
            'action' => $action,
            'service_order_id' => (int) $order->id,
            'values' => $values,
            'reason' => $reason !== '' ? $reason : null,
            'expected_lock_version' => (int) $order->execution->lock_version,
            'operation_key' => (string) Str::uuid(),
        ];

        return $this->staging->stage($context, 'service_order.action', $payload, array_filter([
            'acao' => McpFriendlyFormatter::serviceOrderActionLabel($action),
            'servico' => $order->service?->name,
            'numero_ordem' => $order->number,
            'situacao_atual' => McpFriendlyFormatter::serviceStatusLabel($order->execution->status),
            'campos_informados' => $values !== [] ? $values : null,
            'motivo' => $payload['reason'],
            'pendencias_detectadas' => $missingAlerts !== [] ? $missingAlerts : null,
        ], fn (mixed $v): bool => $v !== null));
    }

    private function uploadEvidence(McpContext $context, array $arguments): array
    {
        McpLookup::assertTenant($context, (int) $arguments['expected_tenant_id']);
        $this->uploads()->enforceUploadRateLimit($context);

        $resolved = $this->resolveOrder(
            $context,
            isset($arguments['service_order_id']) ? (int) $arguments['service_order_id'] : null,
            $arguments['order_number'] ?? null,
        );
        if ($resolved['status'] !== 'resolved') {
            return [
                'situacao' => 'Ordem de serviço não identificada',
                'message' => 'Informe o número da ordem de serviço para anexar o comprovante.',
                'candidates' => $resolved['candidates'] ?? [],
            ];
        }

        $order = $resolved['order'];
        $this->assertOrderAccess($context, $order, requireWrite: true);
        if (! $order->execution) {
            throw ValidationException::withMessages(['service_order_id' => 'Ordem sem registro de execução.']);
        }

        $resource = null;
        $allowPdf = false;
        $fieldKey = (string) ($arguments['field_key'] ?? '');
        $fieldLabel = 'Comprovante';

        if (isset($arguments['service_resource_id'])) {
            $resource = ServiceExecutionResource::withoutGlobalScopes()
                ->where('tenant_id', $context->tenant->id)
                ->where('service_execution_id', $order->execution->id)
                ->findOrFail((int) $arguments['service_resource_id']);
            $fieldKey = $resource->evidenceKey();
            $fieldLabel = "Comprovante do insumo: {$resource->description}";
            $allowPdf = false; // ServiceEvidenceService accepts images only for resource proofs.
        } else {
            if ($fieldKey === '') {
                throw ValidationException::withMessages(['field_key' => 'Informe qual campo de foto/arquivo receberá este comprovante.']);
            }
            $field = collect((array) data_get($order->execution->catalog_snapshot, 'fields', []))
                ->firstWhere('key', $fieldKey);
            if (! $field || ! in_array($field['type'] ?? null, ['image', 'file', 'signature'], true)) {
                throw ValidationException::withMessages(['field_key' => 'Este campo não aceita envio de foto ou arquivo.']);
            }
            $fieldLabel = (string) ($field['label'] ?? $fieldKey);
            $allowPdf = ($field['type'] ?? null) === 'file';
        }

        $decoded = $this->uploads()->decodeAndValidateBase64(
            (string) $arguments['file_base64'],
            $arguments['filename'] ?? null,
            $allowPdf,
        );

        $evidence = $this->uploads()->withUploadedFileFromBytes(
            $decoded['bytes'],
            $decoded['filename'],
            $decoded['mime'],
            fn ($uploaded) => app(ServiceEvidenceService::class)->upload(
                $order->execution,
                $fieldKey,
                $uploaded,
                $context->user,
                null,
                $resource,
            ),
        );

        app(SecurityAuditService::class)->record('mcp_service_evidence_uploaded', 'success', [
            'tenant_id' => $context->tenant->id,
            'actor_user_id' => $context->user->id,
            'context' => [
                'agent_key' => $context->client->agent_key,
                'order_number' => $order->number,
                'field_key' => $fieldKey,
                'evidence_id' => $evidence->id,
                'mime_type' => $decoded['mime'],
            ],
        ]);

        return [
            'situacao' => 'Comprovante anexado com sucesso',
            'organizacao' => (string) $context->tenant->name,
            'numero_ordem' => (string) $order->number,
            'destino' => $fieldLabel,
            'arquivo' => $decoded['filename'],
            'tamanho_kb' => round($decoded['size_bytes'] / 1024, 1),
        ];
    }

    private function createUploadLink(McpContext $context, array $arguments): array
    {
        McpLookup::assertTenant($context, (int) $arguments['expected_tenant_id']);
        $targetType = (string) $arguments['target_type'];
        $tenantId = (int) $context->tenant->id;

        if ($targetType === 'expense') {
            $expense = Expense::withoutGlobalScopes()
                ->where('tenant_id', $tenantId)
                ->where('origin_module', 'services')
                ->findOrFail((int) ($arguments['service_expense_id'] ?? 0));

            if (! $this->canManageExpenses($context) && (! $context->provider || (int) $expense->service_provider_id !== (int) $context->provider->id)) {
                throw ValidationException::withMessages(['authorization' => 'Você só pode enviar comprovante para suas próprias despesas.']);
            }

            return $this->artifacts()->issueUploadLink(
                context: $context,
                purpose: 'upload.service_expense_attachment',
                title: "Comprovante da despesa: {$expense->description}",
                metadata: [
                    'service_expense_id' => (int) $expense->id,
                    'field_label' => 'Nota fiscal ou comprovante (imagem ou PDF)',
                ],
                allowPdf: true,
            );
        }

        $resolved = $this->resolveOrder(
            $context,
            isset($arguments['service_order_id']) ? (int) $arguments['service_order_id'] : null,
            $arguments['order_number'] ?? null,
        );
        if ($resolved['status'] !== 'resolved') {
            return [
                'situacao' => 'Ordem de serviço não identificada',
                'message' => 'Informe qual ordem de serviço receberá o comprovante.',
                'candidates' => $resolved['candidates'] ?? [],
            ];
        }

        $order = $resolved['order'];
        $this->assertOrderAccess($context, $order, requireWrite: true);
        if (! $order->execution) {
            throw ValidationException::withMessages(['service_order_id' => 'Ordem sem registro de execução.']);
        }

        if ($targetType === 'resource') {
            $resource = ServiceExecutionResource::withoutGlobalScopes()
                ->where('tenant_id', $tenantId)
                ->where('service_execution_id', $order->execution->id)
                ->findOrFail((int) ($arguments['service_resource_id'] ?? 0));

            return $this->artifacts()->issueUploadLink(
                context: $context,
                purpose: 'upload.service_resource_evidence',
                title: "Comprovante do insumo: {$resource->description}",
                metadata: [
                    'service_order_id' => (int) $order->id,
                    'service_resource_id' => (int) $resource->id,
                    'order_number' => (string) $order->number,
                    'field_label' => "Foto da nota/comprovante ({$resource->description})",
                ],
                allowPdf: false,
            );
        }

        $fieldKey = (string) ($arguments['field_key'] ?? '');
        $field = collect((array) data_get($order->execution->catalog_snapshot, 'fields', []))
            ->firstWhere('key', $fieldKey);
        if (! $field || ! in_array($field['type'] ?? null, ['image', 'file', 'signature'], true)) {
            throw ValidationException::withMessages(['field_key' => 'Informe um campo válido que aceite foto ou arquivo nesta ordem.']);
        }

        return $this->artifacts()->issueUploadLink(
            context: $context,
            purpose: 'upload.service_evidence',
            title: "Evidência da ordem {$order->number}",
            metadata: [
                'service_order_id' => (int) $order->id,
                'field_key' => $fieldKey,
                'order_number' => (string) $order->number,
                'field_label' => (string) ($field['label'] ?? $fieldKey),
            ],
            allowPdf: ($field['type'] ?? null) === 'file',
        );
    }

    private function prepareResource(McpContext $context, array $arguments): array
    {
        McpLookup::assertTenant($context, (int) $arguments['expected_tenant_id']);

        $resolved = $this->resolveOrder(
            $context,
            isset($arguments['service_order_id']) ? (int) $arguments['service_order_id'] : null,
            $arguments['order_number'] ?? null,
            $arguments['member_query'] ?? null,
            onlyOpen: true,
        );
        if ($resolved['status'] !== 'resolved') {
            return [
                'situacao' => 'Ordem de serviço não identificada de forma única',
                'message' => 'Encontrei mais de uma ordem ou nenhuma para vincular este insumo. Confirme qual ordem de serviço.',
                'candidates' => $resolved['candidates'] ?? [],
            ];
        }

        $order = $resolved['order'];
        if (! $order->execution) {
            throw ValidationException::withMessages(['service_order_id' => 'Ordem sem registro de execução.']);
        }
        $this->assertOrderAccess($context, $order, requireWrite: true);

        $providedBy = (string) $arguments['provided_by'];
        $effect = (string) $arguments['effect'];

        if (! $this->canManageAllOrders($context)) {
            if ($providedBy !== 'provider' || $effect !== 'information_only') {
                throw ValidationException::withMessages([
                    'authorization' => 'Prestadores sem permissão de gestão só podem registrar insumos próprios como informativo.',
                ]);
            }
        }

        if (in_array($effect, ['deduct_from_receivable', 'add_to_receivable'], true)
            && ! $context->isAdmin()
            && ! $context->user->checkPermissionTo('manage_service_receivables')) {
            throw ValidationException::withMessages(['authorization' => 'Sem permissão para aplicar desconto ou acréscimo no valor a receber.']);
        }

        if ($effect === 'reimburse_provider'
            && ! $context->isAdmin()
            && ! $context->user->checkPermissionTo('manage_service_payables')) {
            throw ValidationException::withMessages(['authorization' => 'Sem permissão para registrar reembolso ao prestador.']);
        }

        if ($effect === 'create_association_expense' && ! $this->canManageExpenses($context)) {
            throw ValidationException::withMessages(['authorization' => 'Sem permissão para gerar despesa da organização.']);
        }

        $stagedProof = null;
        if (filled($arguments['proof_base64'] ?? null)) {
            // Resource evidences in ServiceEvidenceService accept images only (JPG/PNG/WebP).
            $stagedProof = $this->uploads()->stageBase64(
                $context,
                (string) $arguments['proof_base64'],
                $arguments['proof_filename'] ?? 'nota-insumo.jpg',
                allowPdf: false,
            );
        }

        $payload = array_filter([
            'service_order_id' => (int) $order->id,
            'description' => trim((string) $arguments['description']),
            'provided_by' => $providedBy,
            'effect' => $effect,
            'quantity' => isset($arguments['quantity']) ? (float) $arguments['quantity'] : null,
            'unit' => isset($arguments['unit']) ? (string) $arguments['unit'] : null,
            'unit_price' => isset($arguments['unit_price']) ? (float) $arguments['unit_price'] : null,
            'amount' => round((float) $arguments['amount'], 2),
            'operation_key' => (string) Str::uuid(),
            'staged_proof' => $stagedProof,
        ], fn (mixed $v): bool => $v !== null);

        return $this->staging->stage($context, 'service_resource.add', $payload, array_filter([
            'acao' => 'Lançar insumo ou desconto em ordem de serviço',
            'numero_ordem' => $order->number,
            'servico' => $order->service?->name,
            'beneficiario' => data_get($order->beneficiary_snapshot, 'name'),
            'descricao' => $payload['description'],
            'fornecido_por' => McpFriendlyFormatter::serviceResourceProviderLabel($providedBy),
            'efeito_financeiro' => McpFriendlyFormatter::serviceResourceEffectLabel($effect),
            'valor' => $payload['amount'],
            'comprovante_anexado' => $stagedProof !== null ? 'Sim (imagem validada)' : 'Ainda não anexado',
        ], fn (mixed $v): bool => $v !== null));
    }

    private function listExpenses(McpContext $context, array $arguments): array
    {
        $tenantId = (int) $context->tenant->id;
        $canAll = $this->canManageExpenses($context) || $this->canManageAllOrders($context);

        $orderId = isset($arguments['service_order_id']) ? (int) $arguments['service_order_id'] : null;
        if (! $orderId && filled($arguments['order_number'] ?? null)) {
            $orderId = ServiceOrder::withoutGlobalScopes()
                ->where('tenant_id', $tenantId)
                ->where('number', 'like', '%'.trim((string) $arguments['order_number']).'%')
                ->value('id');
        }

        $expenses = Expense::withoutGlobalScopes()
            ->where('tenant_id', $tenantId)
            ->where('origin_module', 'services')
            ->when(! $canAll, function ($q) use ($context): void {
                if ($context->provider) {
                    $q->where('service_provider_id', $context->provider->id);
                } else {
                    $q->whereRaw('1 = 0');
                }
            })
            ->when($orderId, fn ($q) => $q->where('expenseable_type', ServiceOrder::class)->where('expenseable_id', $orderId))
            ->when(! empty($arguments['unlinked_only']), fn ($q) => $q->whereNull('expenseable_id'))
            ->when(isset($arguments['service_provider_id']), fn ($q) => $q->where('service_provider_id', (int) $arguments['service_provider_id']))
            ->when(isset($arguments['date_from']), fn ($q) => $q->whereDate('date', '>=', $arguments['date_from']))
            ->when(isset($arguments['date_to']), fn ($q) => $q->whereDate('date', '<=', $arguments['date_to']))
            ->with(['expenseable'])
            ->withCount('documents')
            ->orderByDesc('date')
            ->orderByDesc('id')
            ->limit((int) ($arguments['limit'] ?? 25))
            ->get();

        return [
            'organizacao' => (string) $context->tenant->name,
            'count' => $expenses->count(),
            'despesas' => $expenses->map(function (Expense $e): array {
                $linked = $e->linkedServiceOrder();

                return array_filter([
                    'service_expense_id' => (int) $e->id,
                    'descricao' => (string) $e->description,
                    'valor' => (float) $e->total_amount,
                    'data' => $e->date?->format('Y-m-d'),
                    'vencimento' => $e->due_date?->format('Y-m-d'),
                    'numero_documento' => $e->document_number ?: null,
                    'ordem_vinculada' => $linked?->number,
                    'situacao' => McpFriendlyFormatter::serviceExpenseStatusLabel($e->status?->value),
                    'comprovantes_anexados' => (int) $e->documents_count,
                ], fn (mixed $v): bool => $v !== null);
            })->all(),
        ];
    }

    private function prepareExpense(McpContext $context, array $arguments): array
    {
        McpLookup::assertTenant($context, (int) $arguments['expected_tenant_id']);
        $tenantId = (int) $context->tenant->id;

        if (! $this->canManageExpenses($context) && ! $context->provider) {
            throw ValidationException::withMessages(['authorization' => 'Sem permissão para registrar despesas de serviço.']);
        }

        $order = null;
        if (isset($arguments['service_order_id']) || filled($arguments['order_number'] ?? null) || filled($arguments['member_query'] ?? null)) {
            $resolved = $this->resolveOrder(
                $context,
                isset($arguments['service_order_id']) ? (int) $arguments['service_order_id'] : null,
                $arguments['order_number'] ?? null,
                $arguments['member_query'] ?? null,
                onlyOpen: true,
            );
            if ($resolved['status'] !== 'resolved') {
                return [
                    'situacao' => 'Ordem de serviço não identificada de forma única',
                    'message' => 'Confirme em qual ordem deseja vincular esta despesa (ou omita para lançar como despesa geral de serviço).',
                    'candidates' => $resolved['candidates'] ?? [],
                ];
            }
            $order = $resolved['order'];
            $this->assertOrderAccess($context, $order, requireWrite: true);
        }

        $provider = null;
        if (! $this->canManageExpenses($context) && $context->provider) {
            $provider = $context->provider;
        } elseif (isset($arguments['service_provider_id']) || filled($arguments['provider_query'] ?? null)) {
            $res = $this->resolveProvider($tenantId, $arguments['service_provider_id'] ?? null, $arguments['provider_query'] ?? null);
            if (is_array($res)) {
                return $res;
            }
            $provider = $res;
        }

        $stagedProof = null;
        if (filled($arguments['proof_base64'] ?? null)) {
            $stagedProof = $this->uploads()->stageBase64(
                $context,
                (string) $arguments['proof_base64'],
                $arguments['proof_filename'] ?? 'comprovante-despesa.jpg',
                allowPdf: true,
            );
        }

        $date = (string) ($arguments['date'] ?? $context->today);
        $dueDate = (string) ($arguments['due_date'] ?? $date);
        $payload = array_filter([
            'description' => trim((string) $arguments['description']),
            'amount' => round((float) $arguments['amount'], 2),
            'date' => $date,
            'due_date' => $dueDate,
            'document_number' => $arguments['document_number'] ?? null,
            'notes' => $arguments['notes'] ?? null,
            'service_order_id' => $order?->id ? (int) $order->id : null,
            'service_provider_id' => $provider?->id ? (int) $provider->id : null,
            'staged_proof' => $stagedProof,
        ], fn (mixed $v): bool => $v !== null);

        return $this->staging->stage($context, 'service_expense.create', $payload, array_filter([
            'acao' => 'Registrar despesa de serviço',
            'descricao' => $payload['description'],
            'valor' => $payload['amount'],
            'data' => $date,
            'ordem_vinculada' => $order?->number,
            'prestador' => $provider?->name,
            'comprovante_anexado' => $stagedProof !== null ? 'Sim (arquivo validado)' : 'Ainda não anexado',
        ], fn (mixed $v): bool => $v !== null));
    }

    private function prepareExpenseAction(McpContext $context, array $arguments): array
    {
        McpLookup::assertTenant($context, (int) $arguments['expected_tenant_id']);
        $tenantId = (int) $context->tenant->id;
        $action = (string) $arguments['action'];

        $expense = Expense::withoutGlobalScopes()
            ->where('tenant_id', $tenantId)
            ->where('origin_module', 'services')
            ->findOrFail((int) $arguments['service_expense_id']);

        if ($action === 'convert') {
            if (! $context->isAdmin()
                && (! $context->user->checkPermissionTo('manage_service_resources') || ! $context->user->checkPermissionTo('manage_service_receivables'))) {
                throw ValidationException::withMessages(['authorization' => 'Sem permissão para converter despesa em desconto no valor a receber.']);
            }
        } elseif (! $this->canManageExpenses($context) && (! $context->provider || (int) $expense->service_provider_id !== (int) $context->provider->id)) {
            throw ValidationException::withMessages(['authorization' => 'Sem permissão para alterar esta despesa.']);
        }

        $order = null;
        if (in_array($action, ['link', 'convert'], true)) {
            $resolved = $this->resolveOrder(
                $context,
                isset($arguments['service_order_id']) ? (int) $arguments['service_order_id'] : null,
                $arguments['order_number'] ?? null,
            );
            if ($resolved['status'] !== 'resolved') {
                return [
                    'situacao' => 'Ordem de serviço não identificada',
                    'message' => 'Informe qual ordem de serviço deseja vincular ou aplicar o desconto.',
                    'candidates' => $resolved['candidates'] ?? [],
                ];
            }
            $order = $resolved['order'];
        }

        $payload = array_filter([
            'action' => $action,
            'service_expense_id' => (int) $expense->id,
            'service_order_id' => $order?->id ? (int) $order->id : null,
        ], fn (mixed $v): bool => $v !== null);

        $actionLabel = match ($action) {
            'link' => 'Vincular despesa à ordem de serviço',
            'unlink' => 'Desvincular despesa da ordem de serviço',
            'convert' => 'Converter despesa em desconto no valor a receber da ordem',
        };

        return $this->staging->stage($context, 'service_expense.action', $payload, array_filter([
            'acao' => $actionLabel,
            'despesa' => (string) $expense->description,
            'valor' => (float) $expense->total_amount,
            'ordem_destino' => $order?->number,
        ], fn (mixed $v): bool => $v !== null));
    }

    private function uploadExpenseAttachment(McpContext $context, array $arguments): array
    {
        McpLookup::assertTenant($context, (int) $arguments['expected_tenant_id']);
        $this->uploads()->enforceUploadRateLimit($context);

        $expense = Expense::withoutGlobalScopes()
            ->where('tenant_id', $context->tenant->id)
            ->where('origin_module', 'services')
            ->findOrFail((int) $arguments['service_expense_id']);

        if (! $this->canManageExpenses($context) && (! $context->provider || (int) $expense->service_provider_id !== (int) $context->provider->id)) {
            throw ValidationException::withMessages(['authorization' => 'Você só pode anexar comprovante às suas próprias despesas.']);
        }

        $decoded = $this->uploads()->decodeAndValidateBase64(
            (string) $arguments['file_base64'],
            $arguments['filename'] ?? 'comprovante-despesa.jpg',
            allowPdf: true,
        );

        $this->uploads()->withUploadedFileFromBytes(
            $decoded['bytes'],
            $decoded['filename'],
            $decoded['mime'],
            fn ($uploaded) => app(ServiceExpenseAttachmentService::class)->upload(
                $context->tenant,
                $expense,
                $uploaded,
                $context->user,
            ),
        );

        app(SecurityAuditService::class)->record('mcp_service_expense_attachment_uploaded', 'success', [
            'tenant_id' => $context->tenant->id,
            'actor_user_id' => $context->user->id,
            'context' => [
                'agent_key' => $context->client->agent_key,
                'expense_id' => $expense->id,
                'mime_type' => $decoded['mime'],
            ],
        ]);

        return [
            'situacao' => 'Comprovante da despesa anexado com sucesso',
            'organizacao' => (string) $context->tenant->name,
            'despesa' => (string) $expense->description,
            'arquivo' => $decoded['filename'],
            'tamanho_kb' => round($decoded['size_bytes'] / 1024, 1),
        ];
    }

    private function prepareAdjustment(McpContext $context, array $arguments): array
    {
        McpLookup::assertTenant($context, (int) $arguments['expected_tenant_id']);
        $kind = (string) $arguments['obligation_kind'];
        $requiredPerm = $kind === 'payable' ? 'manage_service_payables' : 'manage_service_receivables';

        if (! $context->isAdmin() && ! $context->user->checkPermissionTo($requiredPerm)) {
            throw ValidationException::withMessages(['authorization' => 'Sem permissão para aplicar ajustes financeiros nesta ordem.']);
        }

        $resolved = $this->resolveOrder(
            $context,
            isset($arguments['service_order_id']) ? (int) $arguments['service_order_id'] : null,
            $arguments['order_number'] ?? null,
        );
        if ($resolved['status'] !== 'resolved') {
            return [
                'situacao' => 'Ordem de serviço não identificada',
                'message' => 'Informe qual ordem de serviço receberá o ajuste.',
                'candidates' => $resolved['candidates'] ?? [],
            ];
        }

        $order = $resolved['order'];
        $obligation = $order->execution?->obligations()
            ->where('tenant_id', $context->tenant->id)
            ->where('direction', $kind)
            ->where('status', '!=', 'cancelled')
            ->first();

        if (! $obligation) {
            throw ValidationException::withMessages([
                'obligation_kind' => 'Esta ordem ainda não possui obrigação financeira ativa desse tipo. Aprove a execução primeiro ou lance como insumo/desconto.',
            ]);
        }

        $type = (string) $arguments['type'];
        $amount = round((float) $arguments['amount'], 2);
        $reason = trim((string) $arguments['reason']);

        $payload = [
            'service_order_id' => (int) $order->id,
            'service_obligation_id' => (int) $obligation->id,
            'direction' => $kind,
            'type' => $type,
            'amount' => $amount,
            'reason' => $reason,
            'operation_key' => (string) Str::uuid(),
        ];

        return $this->staging->stage($context, 'service_obligation.adjust', $payload, [
            'acao' => $type === 'decrease' ? 'Aplicar desconto na ordem de serviço' : 'Aplicar acréscimo na ordem de serviço',
            'numero_ordem' => $order->number,
            'conta' => $kind === 'receivable' ? 'Valor a receber do cliente' : 'Valor a pagar ao prestador',
            'valor_ajuste' => $amount,
            'motivo' => $reason,
            'valor_atual' => (float) $obligation->total_amount,
        ]);
    }

    private function commitOrderAction(McpContext $context, McpStagedOperation $op): array
    {
        $payload = (array) $op->payload;
        $tenantId = (int) $context->tenant->id;
        $action = (string) $payload['action'];

        if ($action === 'create') {
            $version = ServiceVersion::withoutGlobalScopes()
                ->where('tenant_id', $tenantId)
                ->findOrFail((int) $payload['service_version_id']);

            $order = app(CreateServiceOrder::class)->handle($tenantId, $version, array_filter($payload, fn ($v) => $v !== null), $context->user);

            return [
                'service_order_id' => (int) $order->id,
                'number' => $order->number,
                'situacao_ordem' => McpFriendlyFormatter::serviceStatusLabel($order->operational_status),
            ];
        }

        $order = ServiceOrder::withoutGlobalScopes()
            ->where('tenant_id', $tenantId)
            ->with('execution')
            ->findOrFail((int) $payload['service_order_id']);

        $workflow = app(ServiceExecutionWorkflow::class);
        $execution = match ($action) {
            'save_draft' => $workflow->saveDraft($order->execution, (array) ($payload['values'] ?? []), $context->user),
            'start' => $workflow->start($order->execution, (array) ($payload['values'] ?? []), (string) $payload['operation_key'], $context->user),
            'submit' => $workflow->submit($order->execution, (array) ($payload['values'] ?? []), (string) $payload['operation_key'], $context->user),
            'approve' => $workflow->approve($order->execution, (string) $payload['operation_key'], $context->user, (int) $payload['expected_lock_version']),
            'request_correction' => $workflow->requestCorrection($order->execution, (string) ($payload['reason'] ?? ''), (string) $payload['operation_key'], $context->user),
        };

        return [
            'service_order_id' => (int) $order->id,
            'number' => $order->number,
            'situacao_execucao' => McpFriendlyFormatter::serviceStatusLabel($execution->status),
        ];
    }

    private function commitServiceResource(McpContext $context, McpStagedOperation $op): array
    {
        $payload = (array) $op->payload;
        $tenantId = (int) $context->tenant->id;
        $order = ServiceOrder::withoutGlobalScopes()
            ->where('tenant_id', $tenantId)
            ->with('execution')
            ->findOrFail((int) $payload['service_order_id']);

        $stagedProof = $payload['staged_proof'] ?? null;
        $resourceData = Arr::only($payload, ['description', 'provided_by', 'effect', 'quantity', 'unit', 'unit_price', 'amount']);

        try {
            $resource = app(ServiceResourceService::class)->add(
                $order->execution,
                $resourceData,
                (string) $payload['operation_key'],
                $context->user,
            );

            $proofAttached = false;
            if (is_array($stagedProof) && isset($stagedProof['staged_path'])) {
                $this->uploads()->withUploadedFileFromStaged(
                    $stagedProof,
                    fn ($uploaded) => app(ServiceEvidenceService::class)->upload(
                        $order->execution,
                        $resource->evidenceKey(),
                        $uploaded,
                        $context->user,
                        null,
                        $resource,
                    ),
                );
                $proofAttached = true;
            }

            return [
                'numero_ordem' => (string) $order->number,
                'service_resource_id' => (int) $resource->id,
                'descricao' => (string) $resource->description,
                'efeito_financeiro' => McpFriendlyFormatter::serviceResourceEffectLabel($resource->effect),
                'valor' => (float) $resource->amount,
                'comprovante_anexado' => $proofAttached ? 'Sim' : 'Não enviado',
            ];
        } finally {
            if (is_array($stagedProof) && isset($stagedProof['staged_path'])) {
                $this->uploads()->deleteStagedFile((string) $stagedProof['staged_path']);
            }
        }
    }

    private function commitServiceExpenseCreate(McpContext $context, McpStagedOperation $op): array
    {
        $payload = (array) $op->payload;
        $stagedProof = $payload['staged_proof'] ?? null;
        $reportingProvider = ! $this->canManageExpenses($context) ? $context->provider : null;

        try {
            $expense = app(ServiceExpenseService::class)->create(
                $context->tenant,
                Arr::except($payload, ['staged_proof']),
                $context->user,
                $reportingProvider,
            );

            $proofAttached = false;
            if (is_array($stagedProof) && isset($stagedProof['staged_path'])) {
                $this->uploads()->withUploadedFileFromStaged(
                    $stagedProof,
                    fn ($uploaded) => app(ServiceExpenseAttachmentService::class)->upload(
                        $context->tenant,
                        $expense,
                        $uploaded,
                        $context->user,
                    ),
                );
                $proofAttached = true;
            }

            return [
                'service_expense_id' => (int) $expense->id,
                'descricao' => (string) $expense->description,
                'valor' => (float) $expense->total_amount,
                'situacao' => McpFriendlyFormatter::serviceExpenseStatusLabel($expense->status?->value ?? ExpenseStatus::PENDING->value),
                'comprovante_anexado' => $proofAttached ? 'Sim' : 'Não enviado',
            ];
        } finally {
            if (is_array($stagedProof) && isset($stagedProof['staged_path'])) {
                $this->uploads()->deleteStagedFile((string) $stagedProof['staged_path']);
            }
        }
    }

    private function commitServiceExpenseAction(McpContext $context, McpStagedOperation $op): array
    {
        $payload = (array) $op->payload;
        $provider = $payload['action'] === 'convert' ? null : (! $this->canManageExpenses($context) ? $context->provider : null);

        app(ServiceExpenseService::class)->manage(
            $context->tenant,
            (int) $payload['service_expense_id'],
            [
                'action' => (string) $payload['action'],
                'service_order_id' => $payload['service_order_id'] ?? null,
            ],
            $context->user,
            $provider,
            app(ServiceResourceService::class),
        );

        return [
            'service_expense_id' => (int) $payload['service_expense_id'],
            'acao_concluida' => (string) $payload['action'],
        ];
    }

    private function commitObligationAdjustment(McpContext $context, McpStagedOperation $op): array
    {
        $payload = (array) $op->payload;
        $obligation = ServiceObligation::withoutGlobalScopes()
            ->where('tenant_id', $context->tenant->id)
            ->findOrFail((int) $payload['service_obligation_id']);

        $adj = app(ServiceObligationAdjustmentService::class)->add(
            $obligation,
            (string) $payload['type'],
            (float) $payload['amount'],
            (string) $payload['reason'],
            (string) $payload['operation_key'],
            $context->user,
        );

        return [
            'adjustment_id' => (int) $adj->id,
            'tipo' => $payload['type'] === 'decrease' ? 'Desconto' : 'Acréscimo',
            'valor' => abs((float) $adj->amount),
            'novo_total' => (float) $obligation->fresh()->total_amount,
        ];
    }

    /**
     * @return ServiceVersion|array<string, mixed>
     */
    private function resolveServiceVersion(int $tenantId, array $arguments): ServiceVersion|array
    {
        if (isset($arguments['service_version_id'])) {
            return ServiceVersion::withoutGlobalScopes()
                ->where('tenant_id', $tenantId)
                ->where('status', 'published')
                ->with('service:id,name')
                ->findOrFail((int) $arguments['service_version_id']);
        }

        if (isset($arguments['service_id'])) {
            $service = Service::withoutGlobalScopes()
                ->where('tenant_id', $tenantId)
                ->where('status', true)
                ->findOrFail((int) $arguments['service_id']);
            if (! $service->current_version_id) {
                throw ValidationException::withMessages(['service_id' => 'Este serviço ainda não possui versão publicada.']);
            }

            return ServiceVersion::withoutGlobalScopes()
                ->where('tenant_id', $tenantId)
                ->where('status', 'published')
                ->with('service:id,name')
                ->findOrFail((int) $service->current_version_id);
        }

        if (filled($arguments['service_query'] ?? null)) {
            $term = trim((string) $arguments['service_query']);
            $matches = Service::withoutGlobalScopes()
                ->where('tenant_id', $tenantId)
                ->where('status', true)
                ->whereNotNull('current_version_id')
                ->where('name', 'like', "%{$term}%")
                ->get(['id', 'name', 'current_version_id']);

            if ($matches->count() === 1) {
                return ServiceVersion::withoutGlobalScopes()
                    ->where('tenant_id', $tenantId)
                    ->where('status', 'published')
                    ->with('service:id,name')
                    ->findOrFail((int) $matches->first()->current_version_id);
            }

            return [
                'situacao' => 'Serviço não identificado de forma única',
                'message' => 'Confirme qual serviço deseja abrir.',
                'candidates' => $matches->map(fn (Service $s) => ['service_id' => (int) $s->id, 'name' => (string) $s->name])->all(),
            ];
        }

        throw ValidationException::withMessages(['service_query' => 'Informe o serviço desejado (nome ou código do catálogo).']);
    }

    /**
     * @return ServiceProvider|array<string, mixed>|null
     */
    private function resolveProvider(int $tenantId, ?int $providerId, ?string $providerQuery): ServiceProvider|array|null
    {
        if ($providerId) {
            return ServiceProvider::withoutGlobalScopes()
                ->where('tenant_id', $tenantId)
                ->where('status', true)
                ->findOrFail($providerId);
        }

        if (! filled($providerQuery)) {
            return null;
        }

        $term = trim((string) $providerQuery);
        $matches = ServiceProvider::withoutGlobalScopes()
            ->where('tenant_id', $tenantId)
            ->where('status', true)
            ->where('name', 'like', "%{$term}%")
            ->get(['id', 'name']);

        if ($matches->count() === 1) {
            return $matches->first();
        }

        return [
            'situacao' => 'Prestador não identificado de forma única',
            'message' => 'Confirme qual prestador de serviço.',
            'candidates' => $matches->map(fn (ServiceProvider $p) => ['service_provider_id' => (int) $p->id, 'name' => (string) $p->name])->all(),
        ];
    }

    /**
     * @return Asset|array<string, mixed>|null
     */
    private function resolveAsset(int $tenantId, ?int $assetId, ?string $assetQuery): Asset|array|null
    {
        if ($assetId) {
            return Asset::withoutGlobalScopes()
                ->where('tenant_id', $tenantId)
                ->whereNull('deleted_at')
                ->findOrFail($assetId);
        }

        if (! filled($assetQuery)) {
            return null;
        }

        $term = trim((string) $assetQuery);
        $matches = Asset::withoutGlobalScopes()
            ->where('tenant_id', $tenantId)
            ->whereNull('deleted_at')
            ->where(function ($q) use ($term): void {
                $q->where('name', 'like', "%{$term}%")
                    ->orWhere('identifier', 'like', "%{$term}%");
            })
            ->get(['id', 'name', 'identifier']);

        if ($matches->count() === 1) {
            return $matches->first();
        }

        return [
            'situacao' => 'Equipamento não identificado de forma única',
            'message' => 'Confirme qual equipamento/ativo.',
            'candidates' => $matches->map(fn (Asset $a) => ['asset_id' => (int) $a->id, 'name' => (string) $a->name, 'identificador' => $a->identifier])->all(),
        ];
    }
}
