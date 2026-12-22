<?php

namespace App\Mcp\Tools;

use App\Enums\DeliveryStatus;
use App\Enums\ProjectStatus;
use App\Mcp\McpContext;
use App\Mcp\McpFriendlyFormatter;
use App\Mcp\StagedOperationService;
use App\Models\Associate;
use App\Models\Customer;
use App\Models\McpStagedOperation;
use App\Models\Organization;
use App\Models\PriceTable;
use App\Models\Product;
use App\Models\ProductionDelivery;
use App\Models\ProjectAssociate;
use App\Models\ProjectDemand;
use App\Models\SalesProject;
use App\Services\AssociateProjectLimitService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

final class ProjectTools implements McpToolProvider
{
    public function __construct(private readonly StagedOperationService $staging)
    {
        $this->staging->registerHandler('sales_project.upsert', fn (McpContext $ctx, McpStagedOperation $op) => $this->commitUpsert($ctx, $op));
    }

    public function definitions(McpContext $context): array
    {
        return [
            [
                'name' => 'list_sales_projects',
                'description' => 'Lista projetos de venda da organização ativa com filtros de status, tipo, ano de referência e busca por título/código.',
                'scope' => 'mcp:read',
                'write' => false,
                'inputSchema' => [
                    'type' => 'object',
                    'properties' => (object) [
                        'status' => ['type' => 'string', 'enum' => array_map(fn (ProjectStatus $s) => $s->value, ProjectStatus::cases())],
                        'type' => ['type' => 'string', 'maxLength' => 50],
                        'reference_year' => ['type' => 'integer', 'minimum' => 2000, 'maximum' => 2100],
                        'search' => ['type' => 'string', 'maxLength' => 120],
                        'limit' => ['type' => 'integer', 'minimum' => 1, 'maximum' => 50],
                    ],
                    'required' => [],
                    'additionalProperties' => false,
                ],
                'annotations' => ['readOnlyHint' => true, 'destructiveHint' => false, 'idempotentHint' => true, 'openWorldHint' => false],
            ],
            [
                'name' => 'get_sales_project_details',
                'description' => 'Retorna detalhes completos de um projeto de venda: configuração, clientes/organizações habilitados, demandas (metas e saldo) e totais entregues/distribuídos por produto.',
                'scope' => 'mcp:read',
                'write' => false,
                'inputSchema' => [
                    'type' => 'object',
                    'properties' => (object) [
                        'sales_project_id' => ['type' => 'integer', 'minimum' => 1],
                    ],
                    'required' => ['sales_project_id'],
                    'additionalProperties' => false,
                ],
                'annotations' => ['readOnlyHint' => true, 'destructiveHint' => false, 'idempotentHint' => true, 'openWorldHint' => false],
            ],
            [
                'name' => 'prepare_sales_project',
                'description' => 'Prepara criação ou configuração de um projeto de venda (status, taxas, tabelas de preço, clientes, organizações, demandas e limites de participantes) para confirmação antes de gravar.',
                'scope' => 'mcp:projects',
                'write' => true,
                'inputSchema' => [
                    'type' => 'object',
                    'properties' => (object) [
                        'expected_tenant_id' => ['type' => 'integer', 'minimum' => 1],
                        'sales_project_id' => ['type' => 'integer', 'minimum' => 1],
                        'title' => ['type' => 'string', 'minLength' => 2, 'maxLength' => 190],
                        'code' => ['type' => 'string', 'maxLength' => 60],
                        'type' => ['type' => 'string', 'maxLength' => 50],
                        'status' => ['type' => 'string', 'enum' => ['draft', 'active', 'suspended', 'deliveries_closed']],
                        'start_date' => ['type' => 'string', 'pattern' => '^\d{4}-\d{2}-\d{2}$'],
                        'end_date' => ['type' => 'string', 'pattern' => '^\d{4}-\d{2}-\d{2}$'],
                        'reference_year' => ['type' => 'integer', 'minimum' => 2000, 'maximum' => 2100],
                        'total_value' => ['type' => 'number', 'minimum' => 0],
                        'admin_fee_percentage' => ['type' => 'number', 'minimum' => 0, 'maximum' => 100],
                        'allow_any_product' => ['type' => 'boolean'],
                        'restrict_participants' => ['type' => 'boolean'],
                        'max_total_value_per_associate' => ['type' => 'number', 'minimum' => 0],
                        'price_table_id' => ['type' => 'integer', 'minimum' => 1],
                        'customer_ids' => ['type' => 'array', 'maxItems' => 50, 'items' => ['type' => 'integer', 'minimum' => 1]],
                        'organization_ids' => ['type' => 'array', 'maxItems' => 20, 'items' => ['type' => 'integer', 'minimum' => 1]],
                        'demands' => [
                            'type' => 'array',
                            'maxItems' => 100,
                            'items' => [
                                'type' => 'object',
                                'properties' => (object) [
                                    'product_id' => ['type' => 'integer', 'minimum' => 1],
                                    'target_quantity' => ['type' => 'number', 'minimum' => 0.001],
                                    'customer_id' => ['type' => 'integer', 'minimum' => 1],
                                ],
                                'required' => ['product_id', 'target_quantity'],
                                'additionalProperties' => false,
                            ],
                        ],
                        'associate_limits' => [
                            'type' => 'array',
                            'maxItems' => 100,
                            'items' => [
                                'type' => 'object',
                                'properties' => (object) [
                                    'associate_id' => ['type' => 'integer', 'minimum' => 1],
                                    'member_query' => ['type' => 'string', 'maxLength' => 120],
                                    'financial_limit' => ['type' => 'number', 'minimum' => 0],
                                    'product_limits' => [
                                        'type' => 'array',
                                        'maxItems' => 50,
                                        'items' => [
                                            'type' => 'object',
                                            'properties' => (object) [
                                                'product_id' => ['type' => 'integer', 'minimum' => 1],
                                                'max_quantity' => ['type' => 'number', 'minimum' => 0.001],
                                            ],
                                            'required' => ['product_id', 'max_quantity'],
                                            'additionalProperties' => false,
                                        ],
                                    ],
                                ],
                                'required' => [],
                                'additionalProperties' => false,
                            ],
                        ],
                        'notes' => ['type' => 'string', 'maxLength' => 1000],
                    ],
                    'required' => ['expected_tenant_id'],
                    'additionalProperties' => false,
                ],
                'annotations' => ['readOnlyHint' => false, 'destructiveHint' => false, 'idempotentHint' => false, 'openWorldHint' => false],
            ],
        ];
    }

    public function execute(McpContext $context, string $tool, array $arguments): array
    {
        return match ($tool) {
            'list_sales_projects' => $this->listProjects($context, $arguments),
            'get_sales_project_details' => $this->projectDetails($context, (int) $arguments['sales_project_id']),
            'prepare_sales_project' => $this->prepareUpsert($context, $arguments),
        };
    }

    private function listProjects(McpContext $context, array $arguments): array
    {
        $projects = SalesProject::withoutGlobalScopes()
            ->where('tenant_id', $context->tenant->id)
            ->whereNull('deleted_at')
            ->when(isset($arguments['status']), fn ($q) => $q->where('status', $arguments['status']))
            ->when(isset($arguments['type']), fn ($q) => $q->where('type', $arguments['type']))
            ->when(isset($arguments['reference_year']), fn ($q) => $q->where('reference_year', (int) $arguments['reference_year']))
            ->when(filled($arguments['search'] ?? null), function ($q) use ($arguments): void {
                $term = '%'.trim((string) $arguments['search']).'%';
                $q->where(fn ($sub) => $sub->where('title', 'like', $term)->orWhere('code', 'like', $term));
            })
            ->orderByDesc('id')
            ->limit((int) ($arguments['limit'] ?? 25))
            ->get();

        return [
            'organization' => ['id' => (int) $context->tenant->id, 'name' => (string) $context->tenant->name],
            'count' => $projects->count(),
            'projects' => $projects->map(fn (SalesProject $p): array => [
                'sales_project_id' => (int) $p->id,
                'title' => (string) $p->title,
                'code' => $p->code,
                'type' => $p->type,
                'situacao' => McpFriendlyFormatter::projectStatusLabel($p->status?->value),
                'reference_year' => $p->reference_year,
                'start_date' => $p->start_date?->format('Y-m-d'),
                'end_date' => $p->end_date?->format('Y-m-d'),
                'total_value' => (float) ($p->total_value ?? 0),
                'admin_fee_percentage' => (float) ($p->admin_fee_percentage ?? 0),
                'allow_any_product' => (bool) $p->allow_any_product,
                'restrict_participants' => (bool) $p->restrict_participants,
            ])->all(),
        ];
    }

    private function projectDetails(McpContext $context, int $projectId): array
    {
        $project = McpLookup::project($context, $projectId);
        $project->load(['customers.organization:id,name,short_name', 'customer.organization:id,name,short_name', 'organizations:id,name,short_name', 'demands.product:id,name,unit']);

        $deliveredByProduct = ProductionDelivery::withoutGlobalScopes()
            ->where('tenant_id', $context->tenant->id)
            ->where('sales_project_id', $project->id)
            ->whereNull('parent_delivery_id')
            ->whereNotIn('status', [DeliveryStatus::CANCELLED->value, DeliveryStatus::REJECTED->value])
            ->groupBy('product_id')
            ->selectRaw('product_id, SUM(quantity) as total_qty')
            ->pluck('total_qty', 'product_id');

        $distributedByProduct = ProductionDelivery::withoutGlobalScopes()
            ->where('tenant_id', $context->tenant->id)
            ->where('sales_project_id', $project->id)
            ->whereNotNull('parent_delivery_id')
            ->where('status', DeliveryStatus::APPROVED->value)
            ->groupBy('product_id')
            ->selectRaw('product_id, SUM(quantity) as total_qty')
            ->pluck('total_qty', 'product_id');

        $customers = $project->customers->when($project->customer, fn ($c) => $c->push($project->customer))
            ->unique('id')->values();

        return [
            'organization' => ['id' => (int) $context->tenant->id, 'name' => (string) $context->tenant->name],
            'project' => [
                'sales_project_id' => (int) $project->id,
                'title' => (string) $project->title,
                'code' => $project->code,
                'type' => $project->type,
                'situacao' => McpFriendlyFormatter::projectStatusLabel($project->status?->value),
                'reference_year' => $project->reference_year,
                'start_date' => $project->start_date?->format('Y-m-d'),
                'end_date' => $project->end_date?->format('Y-m-d'),
                'total_value' => (float) ($project->total_value ?? 0),
                'admin_fee_percentage' => (float) ($project->admin_fee_percentage ?? 0),
                'max_total_value_per_associate' => $project->max_total_value_per_associate !== null ? (float) $project->max_total_value_per_associate : null,
                'allow_any_product' => (bool) $project->allow_any_product,
                'restrict_participants' => (bool) $project->restrict_participants,
                'price_table_id' => $project->price_table_id,
            ],
            'customers' => $customers->map(fn (Customer $c) => McpLookup::formatCustomer($c))->all(),
            'organizations' => $project->organizations->map(fn (Organization $o) => McpLookup::formatOrganization($o))->all(),
            'participants_count' => ProjectAssociate::withoutGlobalScopes()
                ->where('tenant_id', $context->tenant->id)
                ->where('sales_project_id', $project->id)
                ->where('status', 'active')
                ->count(),
            'demands' => $project->demands->map(function (ProjectDemand $d) use ($deliveredByProduct, $distributedByProduct): array {
                $received = (float) ($deliveredByProduct[$d->product_id] ?? 0);
                $distributed = (float) ($distributedByProduct[$d->product_id] ?? 0);

                return [
                    'demand_id' => (int) $d->id,
                    'product_id' => (int) $d->product_id,
                    'product_name' => (string) ($d->product?->name ?? 'Produto'),
                    'unit' => (string) ($d->product?->unit ?? 'un'),
                    'customer_id' => $d->customer_id,
                    'target_quantity' => (float) $d->target_quantity,
                    'unit_price' => (float) $d->unit_price,
                    'received_quantity' => $received,
                    'distributed_quantity' => $distributed,
                    'remaining_target_quantity' => max(0, (float) $d->target_quantity - $received),
                ];
            })->all(),
        ];
    }

    private function prepareUpsert(McpContext $context, array $arguments): array
    {
        McpLookup::assertTenant($context, (int) $arguments['expected_tenant_id']);

        $existing = isset($arguments['sales_project_id'])
            ? McpLookup::project($context, (int) $arguments['sales_project_id'])
            : null;

        if ($existing) {
            if (! $context->isAdmin() && ! Gate::forUser($context->user)->allows('update', $existing)) {
                throw ValidationException::withMessages(['authorization' => 'Sem permissão para editar este projeto de venda.']);
            }
        } else {
            if (! $context->isAdmin() && ! Gate::forUser($context->user)->allows('create', SalesProject::class)) {
                throw ValidationException::withMessages(['authorization' => 'Sem permissão para criar projetos de venda.']);
            }
            if (! filled($arguments['title'] ?? null)) {
                throw ValidationException::withMessages(['title' => 'Informe o título do novo projeto de venda.']);
            }
        }

        if (isset($arguments['price_table_id'])) {
            $exists = PriceTable::withoutGlobalScopes()
                ->where('tenant_id', $context->tenant->id)
                ->whereKey((int) $arguments['price_table_id'])
                ->exists();
            if (! $exists) {
                throw ValidationException::withMessages(['price_table_id' => 'Tabela de preços não encontrada nesta organização.']);
            }
        }

        $customerIds = array_values(array_unique(array_map('intval', $arguments['customer_ids'] ?? [])));
        if ($customerIds !== []) {
            $found = Customer::withoutGlobalScopes()->where('tenant_id', $context->tenant->id)->whereIn('id', $customerIds)->pluck('id')->all();
            if (count($found) !== count($customerIds)) {
                throw ValidationException::withMessages(['customer_ids' => 'Um ou mais clientes não pertencem a esta organização.']);
            }
        }

        $organizationIds = array_values(array_unique(array_map('intval', $arguments['organization_ids'] ?? [])));
        if ($organizationIds !== []) {
            $found = Organization::withoutGlobalScopes()->where('tenant_id', $context->tenant->id)->whereIn('id', $organizationIds)->pluck('id')->all();
            if (count($found) !== count($organizationIds)) {
                throw ValidationException::withMessages(['organization_ids' => 'Uma ou mais organizações compradoras não pertencem a este tenant.']);
            }
        }

        foreach ($arguments['demands'] ?? [] as $idx => $demand) {
            $valid = Product::withoutGlobalScopes()->where('tenant_id', $context->tenant->id)->whereKey((int) $demand['product_id'])->exists();
            if (! $valid) {
                throw ValidationException::withMessages(["demands.{$idx}.product_id" => 'Produto não encontrado nesta organização.']);
            }
        }

        $resolvedLimits = [];
        $previewLimits = [];
        foreach ($arguments['associate_limits'] ?? [] as $idx => $limit) {
            $memberRes = McpLookup::resolveAssociate(
                $context,
                isset($limit['associate_id']) ? (int) $limit['associate_id'] : null,
                $limit['member_query'] ?? null,
            );
            if ($memberRes['status'] !== 'resolved') {
                return [
                    'situacao' => 'Mais de um membro encontrado ou nenhum corresponde à busca',
                    'campo' => 'limites_por_membro',
                    'message' => 'Não foi possível identificar um único membro com esse nome ou apelido.',
                    'candidates' => $memberRes['candidates'] ?? [],
                ];
            }
            $assoc = $memberRes['model'];
            $entry = [
                'associate_id' => (int) $assoc->id,
                'product_limits' => $limit['product_limits'] ?? [],
            ];
            if (array_key_exists('financial_limit', $limit)) {
                $entry['financial_limit'] = $limit['financial_limit'];
            }
            $resolvedLimits[] = $entry;
            $previewLimits[] = array_filter([
                'membro' => McpFriendlyFormatter::memberLabel($assoc->display_name, $assoc->nickname),
                'limite_financeiro' => array_key_exists('financial_limit', $limit) ? (float) $limit['financial_limit'] : null,
                'qtd_limites_produto' => count($limit['product_limits'] ?? []),
            ], fn (mixed $v): bool => $v !== null);
        }

        $payload = array_diff_key($arguments, array_flip(['expected_tenant_id']));
        if ($resolvedLimits !== []) {
            $payload['associate_limits'] = $resolvedLimits;
        }
        $targetStatus = $arguments['status'] ?? $existing?->status?->value ?? 'draft';
        $preview = array_filter([
            'acao' => $existing ? 'Atualizar projeto de venda' : 'Criar projeto de venda',
            'titulo' => $arguments['title'] ?? $existing?->title,
            'tipo' => $arguments['type'] ?? $existing?->type ?? 'paa',
            'situacao' => McpFriendlyFormatter::projectStatusLabel($targetStatus),
            'clientes_vinculados' => count($customerIds),
            'organizacoes_compradoras' => count($organizationIds),
            'demandas_configuradas' => count($arguments['demands'] ?? []),
            'limites_por_membro' => $previewLimits !== [] ? $previewLimits : null,
            'valor_total' => array_key_exists('total_value', $arguments) ? (float) $arguments['total_value'] : null,
            'taxa_administrativa_percentual' => array_key_exists('admin_fee_percentage', $arguments) ? (float) $arguments['admin_fee_percentage'] : null,
            'ano_referencia' => $arguments['reference_year'] ?? $existing?->reference_year,
            'data_inicio' => $arguments['start_date'] ?? null,
            'data_fim' => $arguments['end_date'] ?? null,
            'observacoes' => $arguments['notes'] ?? null,
        ], fn (mixed $v): bool => $v !== null);

        return $this->staging->stage($context, 'sales_project.upsert', $payload, $preview, $existing?->id);
    }

    private function commitUpsert(McpContext $context, McpStagedOperation $op): array
    {
        $data = (array) $op->payload;
        $tenantId = (int) $context->tenant->id;

        return DB::transaction(function () use ($context, $data, $tenantId): array {
            $project = isset($data['sales_project_id'])
                ? McpLookup::project($context, (int) $data['sales_project_id'], true)
                : new SalesProject(['created_by' => $context->user->id]);

            $wasExisting = $project->exists;
            $previousState = null;
            if ($wasExisting) {
                $previousState = [];
                foreach ([
                    'title', 'code', 'type', 'status', 'start_date', 'end_date',
                    'reference_year', 'total_value', 'admin_fee_percentage',
                    'allow_any_product', 'restrict_participants',
                    'max_total_value_per_associate', 'price_table_id', 'notes',
                ] as $attr) {
                    $val = $project->getAttribute($attr);
                    if ($val instanceof \BackedEnum) {
                        $val = $val->value;
                    } elseif ($val instanceof \DateTimeInterface) {
                        $val = $val->format('Y-m-d');
                    }
                    $previousState[$attr] = $val;
                }
            }

            $fields = array_intersect_key($data, array_flip([
                'title', 'code', 'type', 'status', 'start_date', 'end_date',
                'reference_year', 'total_value', 'admin_fee_percentage',
                'allow_any_product', 'restrict_participants',
                'max_total_value_per_associate', 'price_table_id', 'notes',
            ]));

            if (! $project->exists) {
                $fields += [
                    'type' => $data['type'] ?? 'paa',
                    'status' => $data['status'] ?? ProjectStatus::DRAFT->value,
                    'reference_year' => $data['reference_year'] ?? now()->year,
                ];
            }

            if (isset($data['customer_ids']) && count($data['customer_ids']) === 1) {
                $fields['customer_id'] = (int) $data['customer_ids'][0];
            }

            $project->tenant_id = $tenantId;
            $project->fill($fields);
            $project->save();

            if (isset($data['customer_ids'])) {
                $sync = [];
                foreach ($data['customer_ids'] as $cid) {
                    $sync[(int) $cid] = [];
                }
                $project->customers()->sync($sync);
            }

            if (isset($data['organization_ids'])) {
                $sync = [];
                foreach ($data['organization_ids'] as $oid) {
                    $sync[(int) $oid] = [];
                }
                $project->organizations()->sync($sync);
            }

            $demandsSaved = 0;
            foreach ($data['demands'] ?? [] as $demandData) {
                $demand = ProjectDemand::withoutGlobalScopes()
                    ->where('tenant_id', $tenantId)
                    ->where('sales_project_id', $project->id)
                    ->where('product_id', (int) $demandData['product_id'])
                    ->when(
                        isset($demandData['customer_id']),
                        fn ($q) => $q->where('customer_id', (int) $demandData['customer_id']),
                        fn ($q) => $q->whereNull('customer_id')
                    )
                    ->first() ?? new ProjectDemand([
                        'sales_project_id' => $project->id,
                        'product_id' => (int) $demandData['product_id'],
                        'customer_id' => isset($demandData['customer_id']) ? (int) $demandData['customer_id'] : null,
                    ]);
                $demand->tenant_id = $tenantId;
                $demand->target_quantity = $demandData['target_quantity'];
                $demand->save();
                $demandsSaved++;
            }

            $limitsService = app(AssociateProjectLimitService::class);
            $limitsSaved = 0;
            foreach ($data['associate_limits'] ?? [] as $limitData) {
                $associate = Associate::withoutGlobalScopes()->where('tenant_id', $tenantId)->findOrFail((int) $limitData['associate_id']);
                $limitsService->association($project, $associate, true);
                if (array_key_exists('financial_limit', $limitData)) {
                    $limitsService->setFinancialLimit($project, $associate, (float) $limitData['financial_limit']);
                }
                foreach ($limitData['product_limits'] ?? [] as $prodLimit) {
                    $limitsService->setProductLimit($project, $associate, (int) $prodLimit['product_id'], (float) $prodLimit['max_quantity']);
                }
                $limitsSaved++;
            }

            return [
                'mode' => $wasExisting ? 'update' : 'create',
                'sales_project_id' => (int) $project->id,
                'title' => (string) $project->title,
                'situacao' => McpFriendlyFormatter::projectStatusLabel($project->status?->value),
                'demands_saved' => $demandsSaved,
                'associate_limits_saved' => $limitsSaved,
                'previous_state' => $previousState,
            ];
        }, 3);
    }
}
