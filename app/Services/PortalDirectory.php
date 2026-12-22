<?php

namespace App\Services;

use App\Models\OrganizationAuthorizedEmail;
use App\Models\Tenant;
use App\Models\User;

final class PortalDirectory
{
    public function forUser(User $user, Tenant $currentTenant): array
    {
        $roles = [];

        $hasAdministration = $user->hasRoleInTenant(['super_admin', 'admin'], $currentTenant->id);

        if ($hasAdministration) {
            $roles[] = [
                'name' => 'Administração',
                'description' => 'Gerenciar sistema completo',
                'icon' => 'shield',
                'key' => 'administration',
                'url' => '/admin',
                'color' => 'primary',
                'shortcut' => [
                    'label' => 'Integrações MCP (IA)',
                    'icon' => 'ph-cpu',
                    'url' => \Illuminate\Support\Facades\Route::has('filament.admin.pages.mcp-integrations-page')
                        ? route('filament.admin.pages.mcp-integrations-page')
                        : url('/admin/mcp-integrations-page'),
                ],
            ];
        }

        if ($hasAdministration || $user->hasRoleInTenant(['financeiro', 'tesoureiro'], $currentTenant->id)) {
            $roles[] = [
                'name' => 'Gestão Financeira',
                'description' => 'Recebimentos, pagamentos, contas, caixa e comprovantes',
                'icon' => 'currency',
                'key' => 'finance',
                'url' => route('finance.index', ['tenant' => $currentTenant->slug]),
                'color' => 'primary',
                'shortcut' => $user->can('viewAny', \App\Models\FinancialReceipt::class)
                    ? ['label' => 'Recibos financeiros', 'icon' => 'ph-receipt', 'url' => route('finance.receipts.index', ['tenant' => $currentTenant->slug])]
                    : null,
            ];
        }

        $tenantAccess = app(TenantSecurityAuthorization::class);
        if ($user->can('viewAny', \App\Models\PriceTable::class) || $user->can('viewAny', \App\Models\Product::class)) {
            $roles[] = ['name' => 'Produtos e preços', 'description' => 'Cadastro, pesquisas de preço e exportações',
                'icon' => 'tag', 'key' => 'product-prices', 'url' => route('product-prices.index', ['tenant' => $currentTenant->slug])];
        }
        if ($user->status && $tenantAccess->allows($user, $currentTenant->id, 'access-links.create')) {
            $roles[] = ['name' => 'Carteirinhas', 'description' => 'Sócios, emissão e reimpressão',
                'icon' => 'identification-card', 'key' => 'member-cards', 'url' => route('member-card.index', ['tenant' => $currentTenant->slug])];
        }

        if ($user->status && $tenantAccess->allows($user, $currentTenant->id, 'manage_associative_contributions')) {
            $roles[] = ['name' => 'Contribuições da organização', 'description' => 'Mensalidades, adesões e contribuições temporárias',
                'icon' => 'currency', 'key' => 'contributions', 'url' => route('contributions.index', ['tenant' => $currentTenant->slug])];
        }

        if ($user->checkPermissionTo('view_service_management')) {
            $roles[] = [
                'name' => 'Gestão de Serviços',
                'description' => 'Ordens, catálogo, prestação de contas e simulações',
                'icon' => 'briefcase',
                'key' => 'service-management',
                'url' => route('services.management.index', ['tenant' => $currentTenant->slug]),
                'color' => 'success',
                'shortcut' => $user->checkPermissionTo('view_service_reports')
                    ? ['label' => 'Prestação de contas', 'icon' => 'ph-chart-bar', 'url' => route('services.management.reports', ['tenant' => $currentTenant->slug])]
                    : null,
            ];
        }

        if ($user->can('view_accounting_portal')) {
            $roles[] = [
                'name' => 'Contabilidade',
                'description' => 'Fila de trabalho e dossiês financeiros dos projetos',
                'icon' => 'calculator',
                'key' => 'accounting',
                'url' => route('accounting.index', ['tenant' => $currentTenant->slug]),
                'color' => 'info',
            ];
        }

        if (app(DrivePortalAccess::class)->level($user, $currentTenant)) {
            $roles[] = [
                'name' => 'Drive',
                'description' => 'Arquivos e pastas da organização',
                'icon' => 'folder-open',
                'key' => 'drive',
                'url' => route('drive.index', ['tenant' => $currentTenant->slug]),
                'color' => 'primary',
            ];
        }

        if (app(\App\Services\SecretaryAccess::class)->allows($user, $currentTenant)) {
            $roles[] = [
                'name' => 'Secretaria',
                'description' => 'Atas, modelos e documentos da organização',
                'icon' => 'file-text',
                'key' => 'secretary',
                'url' => route('secretary.index', ['tenant' => $currentTenant->slug]),
                'color' => 'info',
            ];
        }

        if ($user->hasRoleInTenant(HubActivity::PROVIDER_ROLES, $currentTenant->id)) {
            $roles[] = [
                'name' => 'Prestador de Serviço',
                'description' => 'Gerenciar ordens e recebimentos',
                'icon' => 'briefcase',
                'key' => 'provider',
                'url' => route('provider.dashboard', ['tenant' => $currentTenant->slug]),
                'color' => 'success',
                'shortcut' => ['label' => 'Minhas ordens de serviço', 'icon' => 'ph-clipboard-text', 'url' => route('provider.orders', ['tenant' => $currentTenant->slug])],
            ];
        }

        if ($user->hasRoleInTenant('associado', $currentTenant->id)) {
            $roles[] = [
                'name' => 'Membro',
                'description' => 'Projetos e entregas',
                'icon' => 'users',
                'key' => 'member',
                'url' => route('associate.dashboard', ['tenant' => $currentTenant->slug]),
                'color' => 'info',
                'shortcut' => ['label' => 'Extrato do membro', 'icon' => 'ph-wallet', 'url' => route('associate.ledger', ['tenant' => $currentTenant->slug])],
            ];
        }

        if ($user->hasRoleInTenant('registrador_entregas', $currentTenant->id)) {
            $roles[] = [
                'name' => 'Registrador de Entregas',
                'description' => 'Registrar entregas de produção',
                'icon' => 'package',
                'key' => 'delivery',
                'url' => route('delivery.dashboard', ['tenant' => $currentTenant->slug]),
                'color' => 'warning',
                'shortcut' => ['label' => 'Projetos de entrega', 'icon' => 'ph-package', 'url' => route('delivery.projects-list', ['tenant' => $currentTenant->slug])],
            ];
        }

        if (config('pre_distributions.enabled') && $user->checkPermissionTo('view_pre_distributions')) {
            $roles[] = [
                'name' => 'Planejamento e Pré-distribuições',
                'description' => 'Planilhas operacionais e rotas dos entregadores',
                'icon' => 'package',
                'key' => 'pre-distributions',
                'url' => route('pre-distributions.index', ['tenant' => $currentTenant->slug]),
                'color' => 'info',
            ];
        }

        if ($user->hasRoleInTenant('visualizador_entregas', $currentTenant->id)) {
            $roles[] = [
                'name' => 'Acompanhamento de Entregas',
                'description' => 'Consultar entregas, limites e distribuicoes',
                'icon' => 'eye',
                'key' => 'delivery-viewer',
                'url' => route('delivery-viewer.index', ['tenant' => $currentTenant->slug]),
                'color' => 'info',
            ];
        }

        if ($user->hasRoleInTenant(['operador_caixa', 'financeiro'], $currentTenant->id)) {
            $roles[] = [
                'name' => 'PDV - Ponto de Venda',
                'description' => 'Sistema de vendas e controle de caixa',
                'icon' => 'monitor',
                'key' => 'cashier',
                'url' => route('pdv.index', ['tenant' => $currentTenant->slug]),
                'color' => 'success',
            ];
        }

        $buyerAccess = OrganizationAuthorizedEmail::withoutGlobalScope('tenant')
            ->where('tenant_id', $currentTenant->id)
            ->whereRaw('LOWER(email) = ?', [mb_strtolower($user->email)])
            ->where('active', true)
            ->with('organization')
            ->first();

        if ($buyerAccess && $buyerAccess->organization?->active) {
            $roles[] = [
                'name' => 'Organizacao Compradora',
                'description' => 'Solicitacoes e distribuicoes',
                'icon' => 'building',
                'key' => 'buyer',
                'url' => route('buyer.dashboard', ['tenant' => $currentTenant->slug]),
                'color' => 'info',
            ];
        }

        return $roles;
    }
}
