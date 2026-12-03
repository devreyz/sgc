<?php

namespace App\Support;

use App\Models\ServiceProvider;
use Illuminate\Support\Facades\Route;

class PortalNavigation
{
    /** The primary portal must already have passed the hub's access checks. */
    public static function hub(mixed $tenant, ?array $primaryPortal): array
    {
        $navigation = self::make('account', 'home', $tenant);
        $navigation['portal'] = 'hub';
        $navigation['items'] = array_values(array_filter($navigation['items'], fn ($item) => $item['key'] === 'home'));
        if (! $primaryPortal) {
            return $navigation;
        }

        $tenantSlug = is_object($tenant) ? ($tenant->slug ?? null) : $tenant;
        $key = $primaryPortal['key'] ?? '';
        [$label, $icon] = match ($key) {
            'provider' => ['Ordens', 'clipboard-text'],
            'member', 'delivery', 'delivery-viewer' => ['Entregas', 'package'],
            'pre-distributions' => ['Planilhas', 'clipboard-text'],
            'service-management' => ['Serviços', 'briefcase'],
            'finance' => ['Financeiro', 'wallet'],
            'accounting' => ['Contabilidade', 'calculator'],
            'secretary' => ['Secretaria', 'files'],
            'drive' => ['Arquivos', 'folder-open'],
            'cashier' => ['Caixa', 'cash-register'],
            'buyer' => ['Compras', 'buildings'],
            default => ['Gestão', 'shield-check'],
        };

        $destination = match ($key) {
            'provider' => route('provider.orders', ['tenant' => $tenantSlug]),
            'member' => route('associate.deliveries', ['tenant' => $tenantSlug]),
            default => $primaryPortal['url'],
        };

        array_splice($navigation['items'], 1, 0, [[
            'key' => 'workspace', 'label' => $label, 'icon' => $icon, 'url' => $destination,
        ]]);
        [$secondaryLabel, $secondaryIcon, $secondaryRoute] = match ($key) {
            'member' => ['Carteira', 'wallet', 'wallet.show'],
            'provider' => ['Financeiro', 'wallet', 'provider.financial'],
            'delivery' => ['Conferência', 'checks', 'delivery.conference-sheets.index'],
            default => ['Ferramentas', 'squares-four', null],
        };
        $navigation['items'][] = [
            'key' => 'tools', 'label' => $secondaryLabel, 'icon' => $secondaryIcon,
            'url' => $secondaryRoute ? route($secondaryRoute, ['tenant' => $tenantSlug]) : '#home-tools',
        ];

        return $navigation;
    }

    public static function make(string $portal, ?string $active = null, mixed $tenant = null): array
    {
        $tenantSlug = is_object($tenant) ? ($tenant->slug ?? null) : $tenant;
        $items = match ($portal) {
            'account' => [
                ['key' => 'home', 'label' => 'Início', 'route' => 'home', 'icon' => 'house'],
                ...($tenantSlug ? [
                    ['key' => 'notices', 'label' => 'Avisos', 'route' => 'notifications.index', 'icon' => 'bell'],
                    ['key' => 'profile', 'label' => 'Perfil', 'route' => 'profile.show', 'icon' => 'user-circle'],
                ] : []),
                ['key' => 'security', 'label' => 'Segurança', 'route' => 'security.index', 'icon' => 'shield-check'],
            ],
            'associate' => [
                ['key' => 'dashboard', 'label' => 'Início', 'route' => 'associate.dashboard', 'icon' => 'house'],
                ['key' => 'projects', 'label' => 'Projetos', 'route' => 'associate.projects', 'icon' => 'folder-open'],
                ['key' => 'deliveries', 'label' => 'Entregas', 'route' => 'associate.deliveries', 'icon' => 'package'],
                ['key' => 'services', 'label' => 'Serviços', 'route' => 'associate.services', 'icon' => 'briefcase'],
                ['key' => 'ledger', 'label' => 'Extrato', 'route' => 'associate.ledger', 'icon' => 'wallet'],
            ],
            'delivery' => [
                ...((config('pre_distributions.enabled') && (auth()->user()?->checkPermissionTo('manage_pre_distributions') ?? false))
                    ? [['key' => 'pre-distributions', 'label' => 'Pré-distribuições', 'route' => 'pre-distributions.index', 'icon' => 'clipboard-text', 'mobile' => false]] : []),
                ['key' => 'dashboard', 'label' => 'Inicio', 'route' => 'delivery.dashboard', 'icon' => 'house'],
                ['key' => 'projects', 'label' => 'Projetos', 'route' => 'delivery.projects-list', 'icon' => 'folder-open'],
                ['key' => 'conference', 'label' => 'Conferência', 'route' => 'delivery.conference-sheets.index', 'icon' => 'checks'],
                ['key' => 'printables', 'label' => 'Imprimíveis', 'route' => 'delivery.sheet.index', 'icon' => 'printer'],
            ],
            'pre-distributions' => [
                ['key' => 'sheets', 'label' => 'Planilhas', 'route' => 'pre-distributions.index', 'icon' => 'clipboard-text'],
                ['key' => 'home', 'label' => 'Painéis', 'route' => 'home', 'icon' => 'house'],
            ],
            'delivery-viewer' => [
                ['key' => 'home', 'label' => 'Inicio', 'route' => 'home', 'icon' => 'house'],
                ['key' => 'projects', 'label' => 'Projetos', 'route' => 'delivery-viewer.index', 'icon' => 'folder-open'],
            ],
            'provider' => [
                ['key' => 'dashboard', 'label' => 'Inicio', 'route' => 'provider.dashboard', 'icon' => 'house'],
                ['key' => 'orders', 'label' => 'Ordens', 'route' => 'provider.orders', 'icon' => 'clipboard-text'],
                ['key' => 'financial', 'label' => 'Financeiro', 'route' => 'provider.financial', 'icon' => 'wallet'],
                ...(self::canAccessProviderExpenses($tenantSlug) ? [['key' => 'expenses', 'label' => 'Despesas', 'route' => 'provider.expenses', 'icon' => 'receipt']] : []),
            ],
            'services' => [
                ...((auth()->user()?->checkPermissionTo('view_service_management') ?? false) ? [['key' => 'queue', 'label' => 'Ordens', 'route' => 'services.management.index', 'icon' => 'list-checks']] : []),
                ...((auth()->user()?->checkPermissionTo('view_service_reports') ?? false) ? [['key' => 'reports', 'label' => 'Prestação de contas', 'route' => 'services.management.reports', 'icon' => 'chart-bar']] : []),
                ...((auth()->user()?->checkPermissionTo('manage_service_expenses') && auth()->user()?->checkPermissionTo('view_service_management')) ? [['key' => 'expenses', 'label' => 'Despesas', 'route' => 'services.management.expenses', 'icon' => 'receipt']] : []),
                ...((auth()->user()?->checkPermissionTo('create_service_order') ?? false) ? [['key' => 'new', 'label' => 'Nova ordem', 'route' => 'services.management.create', 'icon' => 'plus-circle', 'mobile' => false]] : []),
                ...((auth()->user()?->checkPermissionTo('manage_service_catalog') ?? false) ? [['key' => 'catalog', 'label' => 'Catálogo', 'route' => 'services.catalog.index', 'icon' => 'wrench']] : []),
                ...((auth()->user()?->checkPermissionTo('manage_service_providers') ?? false) ? [['key' => 'providers', 'label' => 'Prestadores', 'route' => 'services.providers.index', 'icon' => 'users-three', 'mobile' => false]] : []),
                ...((auth()->user()?->checkPermissionTo('manage_service_agreements') ?? false) ? [['key' => 'agreements', 'label' => 'Acordos', 'route' => 'services.management.agreements', 'icon' => 'handshake']] : []),
            ],
            'cashier' => [
                ['key' => 'dashboard', 'label' => 'Caixa', 'route' => 'pdv.index', 'icon' => 'cash-register'],
                ['key' => 'create', 'label' => 'Nova venda', 'route' => 'pdv.index', 'icon' => 'plus-circle'],
                ['key' => 'history', 'label' => 'Historico', 'route' => 'pdv.history', 'icon' => 'clock-counter-clockwise'],
            ],
            'finance' => [
                ['key' => 'dashboard', 'label' => 'Visão geral', 'route' => 'finance.index', 'icon' => 'chart-pie-slice'],
                ...((auth()->user()?->checkPermissionTo('manage_service_agreements') ?? false) ? [['key' => 'service-agreements', 'label' => 'Acordos de serviços', 'route' => 'services.management.agreements', 'icon' => 'handshake', 'mobile' => false]] : []),
                ['key' => 'document-verification', 'label' => 'Verificar documento', 'route' => 'finance.documents.verify', 'icon' => 'qr-code'],
                ['key' => 'receipts', 'label' => 'Recebimentos', 'route' => 'finance.receipts.index', 'icon' => 'receipt'],
                ['key' => 'management', 'label' => 'Cadastros', 'route' => 'finance.management.index', 'parameters' => ['module' => 'accounts'], 'icon' => 'sliders-horizontal'],
                ['key' => 'new-receipt', 'label' => 'Novo recibo', 'route' => 'finance.receipts.create', 'icon' => 'plus-circle'],
            ],
            'accounting' => [
                ['key' => 'queue', 'label' => 'Visão geral', 'route' => 'accounting.index', 'icon' => 'list-checks'],
                ['key' => 'processes', 'label' => 'Faturamentos', 'route' => 'accounting.processes.index', 'icon' => 'flow-arrow'],
                ['key' => 'source-receipts', 'label' => 'Documentos de origem', 'route' => 'accounting.source-receipts.index', 'icon' => 'qr-code'],
                ['key' => 'fiscal', 'label' => 'Documentos fiscais', 'route' => 'accounting.fiscal.index', 'icon' => 'file-text'],
                ['key' => 'settings', 'label' => 'Configuração', 'route' => 'accounting.fiscal.settings', 'icon' => 'gear', 'mobile' => false],
                ...((auth()->user() && app(\App\Services\Accounting\AccountingAccessService::class)->canManage(auth()->user(), (int) session('tenant_id')))
                    ? [['key' => 'access', 'label' => 'Acessos', 'route' => 'accounting.access.index', 'icon' => 'shield-check', 'mobile' => false]]
                    : []),
            ],
            'secretary' => [
                ['key' => 'documents', 'label' => 'Organização', 'route' => 'secretary.index', 'icon' => 'files'],
                ['key' => 'templates', 'label' => 'Modelos', 'route' => 'secretary.index', 'parameters' => ['section' => 'templates'], 'icon' => 'file-text'],
                ['key' => 'layouts', 'label' => 'Layouts', 'route' => 'secretary.index', 'parameters' => ['section' => 'layouts'], 'icon' => 'layout'],
                ['key' => 'system', 'label' => 'Sistema', 'route' => 'secretary.system.index', 'icon' => 'file-pdf'],
            ],
            'buyer' => [
                ['key' => 'dashboard', 'label' => 'Inicio', 'route' => 'buyer.dashboard', 'icon' => 'house'],
                ['key' => 'projects', 'label' => 'Projetos', 'route' => 'buyer.projects', 'icon' => 'folder-open'],
                ['key' => 'authorizations', 'label' => 'Autorizações', 'route' => 'buyer.authorizations.index', 'icon' => 'seal-check'],
            ],
            default => [],
        };

        return [
            'portal' => $portal,
            'active' => $active,
            'aria_label' => 'Navegacao principal do portal',
            'items' => collect($items)->map(function (array $item) use ($tenantSlug) {
                $route = Route::getRoutes()->getByName($item['route']);
                $parameters = $tenantSlug && in_array('tenant', $route?->parameterNames() ?? [], true)
                    ? ['tenant' => $tenantSlug]
                    : [];
                $parameters = array_merge($parameters, $item['parameters'] ?? []);
                $item['type'] = 'link';
                $item['url'] = Route::has($item['route'])
                    ? route($item['route'], $parameters)
                    : url('/');
                unset($item['route'], $item['parameters']);

                return $item;
            })->all(),
        ];
    }

    private static function canAccessProviderExpenses(?string $tenantSlug): bool
    {
        $user = auth()->user();
        if (! $user || ! $tenantSlug) {
            return false;
        }

        return ($user->checkPermissionTo('operate_all_service_orders_portal') && $user->checkPermissionTo('manage_service_expenses'))
            || ServiceProvider::query()->where('user_id', $user->id)->where('status', true)
                ->whereRelation('tenant', 'slug', $tenantSlug)->exists();
    }
}
