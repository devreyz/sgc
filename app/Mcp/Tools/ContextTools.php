<?php

namespace App\Mcp\Tools;

use App\Enums\BillingStatus;
use App\Enums\DeliveryStatus;
use App\Enums\ProjectStatus;
use App\Mcp\McpContext;
use App\Mcp\Security\McpServerAllowlist;
use App\Models\Associate;
use App\Models\Customer;
use App\Models\Organization;
use App\Models\Product;
use App\Models\ProductionDelivery;
use App\Models\SalesProject;
use App\Models\ServiceOrder;
use Illuminate\Support\Facades\Schema;

final class ContextTools implements McpToolProvider
{
    public function definitions(McpContext $context): array
    {
        return [
            [
                'name' => 'get_session_context',
                'description' => 'Retorna a organização conectada, membro autenticado, papéis ativos, escopos liberados e projetos de venda em execução. Chame no início da conversa e anuncie o nome da organização ao usuário.',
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
            [
                'name' => 'get_organization_overview',
                'description' => 'Retorna visão executiva rápida da organização conectada: contagem de projetos ativos, membros, produtos, clientes, entregas do mês, ordens de serviço abertas e resumo de segurança/allowlist.',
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
            [
                'name' => 'search_members',
                'description' => 'Localiza membros/associados da organização ativa usando nome, apelido (nickname), matrícula ou código de associado. Nunca retorna CPF, telefone, e-mail ou dados bancários.',
                'scope' => 'mcp:read',
                'write' => false,
                'inputSchema' => [
                    'type' => 'object',
                    'properties' => (object) [
                        'query' => ['type' => 'string', 'maxLength' => 120],
                        'sales_project_id' => ['type' => 'integer', 'minimum' => 1],
                        'only_active' => ['type' => 'boolean'],
                        'limit' => ['type' => 'integer', 'minimum' => 1, 'maximum' => 50],
                    ],
                    'required' => [],
                    'additionalProperties' => false,
                ],
                'annotations' => ['readOnlyHint' => true, 'destructiveHint' => false, 'idempotentHint' => true, 'openWorldHint' => false],
            ],
            [
                'name' => 'search_products',
                'description' => 'Busca produtos ativos da organização por nome, produto global ou apelidos/sinônimos do catálogo global. Opcionalmente filtra pelos produtos precificados de um projeto de venda.',
                'scope' => 'mcp:read',
                'write' => false,
                'inputSchema' => [
                    'type' => 'object',
                    'properties' => (object) [
                        'query' => ['type' => 'string', 'maxLength' => 120],
                        'sales_project_id' => ['type' => 'integer', 'minimum' => 1],
                        'unit' => ['type' => 'string', 'maxLength' => 20],
                        'limit' => ['type' => 'integer', 'minimum' => 1, 'maximum' => 50],
                    ],
                    'required' => [],
                    'additionalProperties' => false,
                ],
                'annotations' => ['readOnlyHint' => true, 'destructiveHint' => false, 'idempotentHint' => true, 'openWorldHint' => false],
            ],
            [
                'name' => 'search_customers',
                'description' => 'Busca clientes e organizações compradoras ativos da organização (ou habilitados para um projeto de venda específico), sem dados pessoais ou fiscais sensíveis.',
                'scope' => 'mcp:read',
                'write' => false,
                'inputSchema' => [
                    'type' => 'object',
                    'properties' => (object) [
                        'query' => ['type' => 'string', 'maxLength' => 120],
                        'sales_project_id' => ['type' => 'integer', 'minimum' => 1],
                        'limit' => ['type' => 'integer', 'minimum' => 1, 'maximum' => 50],
                    ],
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
            'get_session_context' => $this->sessionContext($context),
            'get_organization_overview' => $this->organizationOverview($context),
            'search_members' => $this->searchMembers($context, $arguments),
            'search_products' => $this->searchProducts($context, $arguments),
            'search_customers' => $this->searchCustomers($context, $arguments),
        };
    }

    private function sessionContext(McpContext $context): array
    {
        $activeProjects = SalesProject::withoutGlobalScopes()
            ->where('tenant_id', $context->tenant->id)
            ->whereNull('deleted_at')
            ->where('status', ProjectStatus::ACTIVE->value)
            ->orderByDesc('id')
            ->limit(25)
            ->get(['id', 'title', 'code', 'type', 'reference_year', 'status'])
            ->map(fn (SalesProject $p): array => [
                'sales_project_id' => (int) $p->id,
                'title' => (string) $p->title,
                'code' => $p->code,
                'type' => $p->type,
                'reference_year' => $p->reference_year,
                'status' => $p->status?->value,
                'status_label' => $p->status?->getLabel(),
            ])
            ->all();

        return [
            'organization' => [
                'id' => (int) $context->tenant->id,
                'name' => (string) $context->tenant->name,
                'slug' => (string) $context->tenant->slug,
                'today' => $context->today,
            ],
            'member' => [
                'display_name' => $context->memberDisplayName,
                'roles' => $context->roles,
                'can_write' => $context->canWrite,
                'associate_id' => $context->associate?->id,
                'service_provider_id' => $context->provider?->id,
            ],
            'agent' => [
                'key' => $context->client->agent_key,
                'label' => $context->agentLabel(),
                'scopes' => $context->scopes,
            ],
            'active_sales_projects' => $activeProjects,
            'privacy_notice' => 'Dados sensíveis (CPF, CNPJ, RG, e-mail, telefone, endereço, banco, PIX) são bloqueados automaticamente.',
        ];
    }

    private function organizationOverview(McpContext $context): array
    {
        $tenantId = (int) $context->tenant->id;
        $monthStart = now()->startOfMonth()->toDateString();

        return [
            'organization' => [
                'id' => $tenantId,
                'name' => (string) $context->tenant->name,
                'slug' => (string) $context->tenant->slug,
                'today' => $context->today,
            ],
            'counts' => [
                'active_sales_projects' => SalesProject::withoutGlobalScopes()->where('tenant_id', $tenantId)->whereNull('deleted_at')->where('status', ProjectStatus::ACTIVE->value)->count(),
                'active_members' => Schema::hasTable('associates') ? Associate::withoutGlobalScopes()->where('tenant_id', $tenantId)->whereNull('deleted_at')->count() : 0,
                'active_products' => Schema::hasTable('products') ? Product::withoutGlobalScopes()->where('tenant_id', $tenantId)->where('status', true)->whereNull('deleted_at')->count() : 0,
                'active_customers' => Schema::hasTable('customers') ? Customer::withoutGlobalScopes()->where('tenant_id', $tenantId)->where('status', true)->whereNull('deleted_at')->count() : 0,
                'deliveries_this_month' => Schema::hasTable('production_deliveries') ? ProductionDelivery::withoutGlobalScopes()->where('tenant_id', $tenantId)->whereNull('parent_delivery_id')->whereNull('deleted_at')->whereNotIn('status', [DeliveryStatus::REJECTED->value, DeliveryStatus::CANCELLED->value])->whereDate('delivery_date', '>=', $monthStart)->count() : 0,
                'unbilled_distributions' => Schema::hasTable('production_deliveries') ? ProductionDelivery::withoutGlobalScopes()->where('tenant_id', $tenantId)->whereNotNull('parent_delivery_id')->whereNull('deleted_at')->where('status', DeliveryStatus::APPROVED->value)->where('billing_status', BillingStatus::UNBILLED->value)->whereNull('billing_receipt_id')->count() : 0,
                'open_service_orders' => Schema::hasTable('service_orders') ? ServiceOrder::withoutGlobalScopes()->where('tenant_id', $tenantId)->whereIn('operational_status', ['scheduled', 'in_progress', 'submitted'])->count() : 0,
            ],
            'security' => app(McpServerAllowlist::class)->summary(),
        ];
    }

    private function searchMembers(McpContext $context, array $arguments): array
    {
        $project = isset($arguments['sales_project_id'])
            ? McpLookup::project($context, (int) $arguments['sales_project_id'])
            : null;

        $members = McpLookup::findAssociates(
            $context,
            (string) ($arguments['query'] ?? ''),
            $project,
            (bool) ($arguments['only_active'] ?? true),
            (int) ($arguments['limit'] ?? 20),
        );

        return [
            'organization' => ['id' => (int) $context->tenant->id, 'name' => (string) $context->tenant->name],
            'sales_project_id' => $project?->id,
            'count' => $members->count(),
            'members' => $members->map(fn ($a) => McpLookup::formatAssociate($a))->all(),
        ];
    }

    private function searchProducts(McpContext $context, array $arguments): array
    {
        $project = isset($arguments['sales_project_id'])
            ? McpLookup::project($context, (int) $arguments['sales_project_id'])
            : null;

        $products = McpLookup::findProducts(
            $context,
            (string) ($arguments['query'] ?? ''),
            $project,
            $arguments['unit'] ?? null,
            (int) ($arguments['limit'] ?? 20),
        );

        return [
            'organization' => ['id' => (int) $context->tenant->id, 'name' => (string) $context->tenant->name],
            'sales_project_id' => $project?->id,
            'count' => $products->count(),
            'products' => $products->map(fn ($p) => McpLookup::formatProduct($p))->all(),
        ];
    }

    private function searchCustomers(McpContext $context, array $arguments): array
    {
        $project = isset($arguments['sales_project_id'])
            ? McpLookup::project($context, (int) $arguments['sales_project_id'])
            : null;

        $customers = McpLookup::findCustomers(
            $context,
            (string) ($arguments['query'] ?? ''),
            $project,
            (int) ($arguments['limit'] ?? 20),
        );

        $organizations = Organization::withoutGlobalScopes()
            ->where('tenant_id', $context->tenant->id)
            ->where('active', true)
            ->when(
                filled($arguments['query'] ?? null),
                function ($q) use ($arguments): void {
                    $term = '%'.trim((string) $arguments['query']).'%';
                    $q->where(fn ($sub) => $sub->where('name', 'like', $term)->orWhere('short_name', 'like', $term));
                }
            )
            ->orderBy('name')
            ->limit(20)
            ->get(['id', 'name', 'short_name']);

        return [
            'organization' => ['id' => (int) $context->tenant->id, 'name' => (string) $context->tenant->name],
            'sales_project_id' => $project?->id,
            'customers' => $customers->map(fn ($c) => McpLookup::formatCustomer($c))->all(),
            'buyer_organizations' => $organizations->map(fn ($o) => McpLookup::formatOrganization($o))->all(),
        ];
    }
}
