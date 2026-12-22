<?php

namespace App\Mcp\Tools;

use App\Mcp\McpContext;
use App\Mcp\McpFriendlyFormatter;
use App\Mcp\StagedOperationService;
use App\Models\McpStagedOperation;
use App\Models\Service;
use App\Models\ServiceOrder;
use App\Models\ServiceProvider;
use App\Models\ServiceProviderService;
use App\Models\ServiceVersion;
use App\Services\Services\CreateServiceOrder;
use App\Services\Services\ServiceExecutionWorkflow;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

final class ServiceTools implements McpToolProvider
{
    public function __construct(private readonly StagedOperationService $staging)
    {
        $this->staging->registerHandler('service_order.action', fn (McpContext $ctx, McpStagedOperation $op) => $this->commitOrderAction($ctx, $op));
    }

    public function definitions(McpContext $context): array
    {
        $tools = [
            [
                'name' => 'list_service_catalog',
                'description' => 'Lista o catálogo de serviços ativos com a versão publicada atual (unidade, tarifa, campos exigidos) e prestadores habilitados (sem CPF ou telefone).',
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
                'description' => 'Lista ordens de serviço da organização com filtros de status, serviço, prestador, membro (apelido/nome) e período. Prestadores sem permissão global veem apenas suas próprias ordens.',
                'scope' => 'mcp:services',
                'write' => false,
                'inputSchema' => [
                    'type' => 'object',
                    'properties' => (object) [
                        'operational_status' => ['type' => 'string', 'enum' => ['scheduled', 'in_progress', 'submitted', 'completed', 'cancelled']],
                        'service_id' => ['type' => 'integer', 'minimum' => 1],
                        'service_provider_id' => ['type' => 'integer', 'minimum' => 1],
                        'associate_id' => ['type' => 'integer', 'minimum' => 1],
                        'member_query' => ['type' => 'string', 'maxLength' => 120],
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
                'name' => 'prepare_service_order',
                'description' => 'Prepara criação de nova ordem de serviço (create) ou transição de execução (start, submit, approve) para confirmação explícita antes de gravar. Exige expected_tenant_id.',
                'scope' => 'mcp:services',
                'write' => true,
                'inputSchema' => [
                    'type' => 'object',
                    'properties' => (object) [
                        'expected_tenant_id' => ['type' => 'integer', 'minimum' => 1],
                        'action' => ['type' => 'string', 'enum' => ['create', 'start', 'submit', 'approve']],
                        'service_order_id' => ['type' => 'integer', 'minimum' => 1],
                        'service_version_id' => ['type' => 'integer', 'minimum' => 1],
                        'service_provider_id' => ['type' => 'integer', 'minimum' => 1],
                        'associate_id' => ['type' => 'integer', 'minimum' => 1],
                        'member_query' => ['type' => 'string', 'maxLength' => 120],
                        'beneficiary_name' => ['type' => 'string', 'maxLength' => 191],
                        'scheduled_at' => ['type' => 'string', 'maxLength' => 32],
                        'execution_date' => ['type' => 'string', 'pattern' => '^\d{4}-\d{2}-\d{2}$'],
                        'location' => ['type' => 'string', 'maxLength' => 255],
                        'notes' => ['type' => 'string', 'maxLength' => 1000],
                        'values' => ['type' => 'object'],
                    ],
                    'required' => ['expected_tenant_id', 'action'],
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
            'list_service_catalog' => $this->listCatalog($context, $arguments),
            'list_service_orders' => $this->listOrders($context, $arguments),
            'prepare_service_order' => $this->prepareOrderAction($context, $arguments),
        };
    }

    private function canManageAllOrders(McpContext $context): bool
    {
        return $context->isAdmin()
            || $context->user->checkPermissionTo('operate_all_service_orders_portal')
            || $context->user->checkPermissionTo('view_service_management');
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

        return [
            'organization' => ['id' => $tenantId, 'name' => (string) $context->tenant->name],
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
                    'fields' => $version?->fields->map(fn ($f) => [
                        'key' => $f->key,
                        'label' => $f->label,
                        'etapa' => McpFriendlyFormatter::serviceFieldPhaseLabel($f->phase),
                        'type' => $f->type,
                        'required' => (bool) $f->required,
                    ])->values()->all() ?? [],
                ];
            })->all(),
            'providers' => $providers->map(fn (ServiceProvider $p) => [
                'service_provider_id' => (int) $p->id,
                'name' => (string) $p->name,
                'service_ids' => $providerServices->get($p->id, collect())->pluck('service_id')->map(fn ($id) => (int) $id)->values()->all(),
            ])->all(),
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

        $query = ServiceOrder::withoutGlobalScopes()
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
            ->when(isset($arguments['service_id']), fn ($q) => $q->where('service_id', (int) $arguments['service_id']))
            ->when(isset($arguments['service_provider_id']), fn ($q) => $q->where('service_provider_id', (int) $arguments['service_provider_id']))
            ->when($associateId, fn ($q) => $q->where('associate_id', $associateId))
            ->when(isset($arguments['date_from']), fn ($q) => $q->whereDate('scheduled_date', '>=', $arguments['date_from']))
            ->when(isset($arguments['date_to']), fn ($q) => $q->whereDate('scheduled_date', '<=', $arguments['date_to']))
            ->with(['service:id,name', 'execution:id,service_order_id,status,quantity,lock_version'])
            ->orderByDesc('id')
            ->limit((int) ($arguments['limit'] ?? 25))
            ->get();

        return [
            'organization' => ['id' => $tenantId, 'name' => (string) $context->tenant->name],
            'count' => $query->count(),
            'orders' => $query->map(fn (ServiceOrder $o): array => [
                'service_order_id' => (int) $o->id,
                'number' => $o->number,
                'service_id' => (int) $o->service_id,
                'service_name' => $o->service?->name,
                'beneficiary_name' => data_get($o->beneficiary_snapshot, 'name'),
                'provider_name' => data_get($o->provider_snapshot, 'name'),
                'situacao_ordem' => McpFriendlyFormatter::serviceStatusLabel($o->operational_status),
                'situacao_execucao' => $o->execution?->status ? McpFriendlyFormatter::serviceStatusLabel($o->execution->status) : null,
                'execution_quantity' => $o->execution?->quantity !== null ? (float) $o->execution->quantity : null,
                'scheduled_date' => $o->scheduled_date?->format('Y-m-d'),
                'execution_date' => $o->execution_date?->format('Y-m-d'),
                'location' => $o->location,
                'unit' => $o->unit,
            ])->all(),
        ];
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
            $version = ServiceVersion::withoutGlobalScopes()
                ->where('tenant_id', $tenantId)
                ->where('status', 'published')
                ->with('service:id,name')
                ->findOrFail((int) ($arguments['service_version_id'] ?? 0));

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

            $providerName = null;
            if (isset($arguments['service_provider_id'])) {
                $providerName = ServiceProvider::withoutGlobalScopes()
                    ->where('tenant_id', $tenantId)
                    ->whereKey((int) $arguments['service_provider_id'])
                    ->value('name');
            }

            $payload = [
                'action' => 'create',
                'service_version_id' => (int) $version->id,
                'service_provider_id' => isset($arguments['service_provider_id']) ? (int) $arguments['service_provider_id'] : null,
                'associate_id' => $associateId,
                'beneficiary_name' => $arguments['beneficiary_name'] ?? null,
                'scheduled_at' => $arguments['scheduled_at'] ?? null,
                'execution_date' => $arguments['execution_date'] ?? null,
                'location' => $arguments['location'] ?? null,
                'notes' => $arguments['notes'] ?? null,
            ];

            return $this->staging->stage($context, 'service_order.action', $payload, array_filter([
                'acao' => McpFriendlyFormatter::serviceOrderActionLabel('create'),
                'service_name' => $version->service?->name,
                'provider_name' => $providerName,
                'member_name' => $memberDisplay,
                'member_nickname' => $memberNickname,
                'beneficiary_name' => $payload['beneficiary_name'],
                'scheduled_at' => $payload['scheduled_at'],
                'location' => $payload['location'],
            ], fn (mixed $v): bool => $v !== null));
        }

        $order = ServiceOrder::withoutGlobalScopes()
            ->where('tenant_id', $tenantId)
            ->with(['execution', 'service:id,name'])
            ->findOrFail((int) ($arguments['service_order_id'] ?? 0));

        if (! $order->execution) {
            throw ValidationException::withMessages(['service_order_id' => 'Ordem sem registro de execução associado.']);
        }

        if ($action === 'approve' && ! $this->canManageAllOrders($context)) {
            throw ValidationException::withMessages(['authorization' => 'Sem permissão para aprovar execuções de serviço.']);
        }

        if (in_array($action, ['start', 'submit'], true) && ! $this->canManageAllOrders($context)) {
            if (! $context->provider || (int) $order->service_provider_id !== (int) $context->provider->id) {
                throw ValidationException::withMessages(['authorization' => 'Você só pode atualizar suas próprias ordens de serviço.']);
            }
        }

        $payload = [
            'action' => $action,
            'service_order_id' => (int) $order->id,
            'values' => (array) ($arguments['values'] ?? []),
            'expected_lock_version' => (int) $order->execution->lock_version,
            'operation_key' => (string) Str::uuid(),
        ];

        return $this->staging->stage($context, 'service_order.action', $payload, [
            'acao' => McpFriendlyFormatter::serviceOrderActionLabel($action),
            'service_name' => $order->service?->name,
            'number' => $order->number,
            'situacao_atual' => McpFriendlyFormatter::serviceStatusLabel($order->execution->status),
            'values' => $payload['values'],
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
            'start' => $workflow->start($order->execution, (array) ($payload['values'] ?? []), (string) $payload['operation_key'], $context->user),
            'submit' => $workflow->submit($order->execution, (array) ($payload['values'] ?? []), (string) $payload['operation_key'], $context->user),
            'approve' => $workflow->approve($order->execution, (string) $payload['operation_key'], $context->user, (int) $payload['expected_lock_version']),
        };

        return [
            'service_order_id' => (int) $order->id,
            'number' => $order->number,
            'situacao_execucao' => McpFriendlyFormatter::serviceStatusLabel($execution->status),
        ];
    }
}
