<?php

namespace App\Support;

use App\Models\ServiceProvider;
use Illuminate\Support\Facades\Route;

class PortalNavigation
{
    /** The primary portal must already have passed the hub's access checks. */
    public static function hub(mixed $tenant, ?array $primaryPortal, ?array $otherPortal = null, string $active = 'home'): array
    {
        $tenantSlug = is_object($tenant) ? ($tenant->slug ?? null) : $tenant;
        $parameters = ['tenant' => $tenantSlug];
        $key = $primaryPortal['key'] ?? '';
        $portalLabels = [
            'provider' => ['Ordens', 'clipboard-text'], 'member' => ['Entregas', 'package'],
            'delivery' => ['Entregas', 'package'], 'delivery-viewer' => ['Consultar', 'eye'],
            'pre-distributions' => ['Planilhas', 'clipboard-text'], 'service-management' => ['Serviços', 'briefcase'],
            'finance' => ['Financeiro', 'wallet'], 'accounting' => ['Contábil', 'calculator'],
            'secretary' => ['Secretaria', 'files'], 'drive' => ['Arquivos', 'folder-open'],
            'cashier' => ['Caixa', 'cash-register'], 'buyer' => ['Compras', 'buildings'],
            'administration' => ['Gestão', 'shield-check'], 'system' => ['Super Admin', 'crown-simple'],
        ];
        [$label, $icon] = $portalLabels[$key] ?? ($tenantSlug ? ['Carteira', 'wallet'] : ['Organizações', 'buildings']);

        $destination = match ($key) {
            'provider' => route('provider.orders', $parameters),
            'member' => route('associate.deliveries', $parameters),
            default => $primaryPortal['url'] ?? ($tenantSlug ? route('wallet.show', $parameters) : route('tenant.select')),
        };

        [$secondaryLabel, $secondaryIcon, $secondaryRoute] = match ($key) {
            'member' => ['Carteira', 'wallet', 'wallet.show'],
            'provider' => ['Financeiro', 'wallet', 'provider.financial'],
            'delivery' => (config('pre_distributions.enabled') && (auth()->user()?->checkPermissionTo('manage_pre_distributions') ?? false))
                ? ['Pré-dist.', 'clipboard-text', 'pre-distributions.index']
                : ['Projetos', 'folder-open', 'delivery.projects-list'],
            default => $tenantSlug || $primaryPortal ? ['Organizações', 'buildings', 'tenant.select'] : ['Privacidade', 'lock-key', null],
        };
        $secondaryUrl = match ($secondaryRoute) {
            null => url('/legal/privacidade.html'),
            'tenant.select' => route($secondaryRoute),
            default => route($secondaryRoute, $parameters),
        };
        $shortcut = $primaryPortal['shortcut'] ?? null;
        if ($secondaryRoute === 'tenant.select' && $shortcut && $shortcut['url'] !== $destination) {
            $secondaryLabel = match ($key) {
                'finance' => 'Recibos',
                'service-management' => 'Relatórios',
                default => $shortcut['label'],
            };
            [$secondaryIcon, $secondaryUrl] = [str_replace('ph-', '', $shortcut['icon']), $shortcut['url']];
        }
        $otherLabel = $portalLabels[$otherPortal['key'] ?? ''] ?? null;
        if ($secondaryRoute === 'tenant.select' && $secondaryUrl === route('tenant.select') && $otherLabel && $otherPortal['url'] !== $destination) {
            [$secondaryLabel, $secondaryIcon] = $otherLabel;
            $secondaryUrl = $otherPortal['url'];
        }

        return ['portal' => 'hub', 'active' => $active, 'aria_label' => 'Navegação principal do portal', 'items' => [
            ['key' => 'home', 'label' => 'Início', 'icon' => 'house', 'url' => route('home')],
            ['key' => 'workspace', 'label' => $label, 'icon' => $icon, 'url' => $destination],
            ['key' => 'tools', 'label' => $secondaryLabel, 'icon' => $secondaryIcon, 'url' => $secondaryUrl],
            ['key' => 'profile', 'label' => $tenantSlug ? 'Perfil' : 'Sobre', 'icon' => $tenantSlug ? 'user-circle' : 'info',
                'url' => $tenantSlug ? route('profile.show', $parameters) : url('/legal/')],
        ]];
    }

    public static function make(string $portal, ?string $active = null, mixed $tenant = null, ?array $memberActivity = null): array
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
            'associate' => self::associateItems($active, $memberActivity),
            'product-prices' => [
                ['key' => 'products', 'label' => 'Produtos', 'route' => 'product-prices.index', 'parameters' => ['tab' => 'products'], 'icon' => 'package'],
                ['key' => 'tables', 'label' => 'Tabelas', 'route' => 'product-prices.index', 'parameters' => ['tab' => 'tables'], 'icon' => 'tag'],
                ['key' => 'analytics', 'label' => 'Análises e safra', 'mobile_label' => 'Safra', 'route' => 'product-prices.index', 'parameters' => ['tab' => 'analytics'], 'icon' => 'chart-bar'],
                ['key' => 'catalog', 'label' => 'Catálogo Sinorb', 'mobile_label' => 'Catálogo', 'route' => 'product-prices.catalog', 'icon' => 'globe'],
                ['key' => 'studies', 'label' => 'Pesquisas', 'route' => 'price-studies.index', 'icon' => 'chart-line-up', 'mobile' => false],
            ],
            'delivery' => isset($memberActivity['project_id'])
                ? [
                    ['key' => 'dashboard', 'label' => 'Resumo entregas', 'mobile_label' => 'Resumo', 'route' => 'delivery.dashboard', 'icon' => 'chart-pie-slice', 'mobile' => !($memberActivity['project_active'] ?? true)],
                    ['key' => 'projects', 'label' => 'Projetos', 'route' => 'delivery.projects-list', 'icon' => 'folder-open'],
                    ...(($memberActivity['project_active'] ?? true)
                        ? [['key' => 'register', 'label' => 'Registrar', 'route' => 'delivery.register', 'parameters' => ['project' => $memberActivity['project_id']], 'icon' => 'package']]
                        : []),
                    ['key' => 'deliveries', 'label' => 'Entregas', 'route' => 'delivery.projects.deliveries', 'parameters' => ['project' => $memberActivity['project_id']], 'icon' => 'list-checks'],
                    ['key' => 'producers', 'label' => 'Comprovantes', 'mobile_label' => 'Comprov.', 'route' => 'delivery.projects.producers', 'parameters' => ['project' => $memberActivity['project_id']], 'icon' => 'receipt'],
                    ['key' => 'associates', 'label' => 'Membros e cotas', 'mobile_label' => 'Cotas', 'route' => 'delivery.projects.associates.index', 'parameters' => ['project' => $memberActivity['project_id']], 'icon' => 'sliders-horizontal'],
                    ['key' => 'planning', 'label' => 'Planejamento', 'route' => 'delivery.projects.planning', 'parameters' => ['project' => $memberActivity['project_id']], 'icon' => 'calendar-check', 'mobile' => false],
                    ...((config('pre_distributions.enabled') && (auth()->user()?->checkPermissionTo('manage_pre_distributions') ?? false))
                        ? [['key' => 'pre-distributions', 'label' => 'Pré-distribuições', 'mobile_label' => 'Pré-dist.', 'route' => 'pre-distributions.index', 'icon' => 'clipboard-text', 'mobile' => false]] : []),
                ]
                : [
                    ['key' => 'dashboard', 'label' => 'Resumo entregas', 'mobile_label' => 'Resumo', 'route' => 'delivery.dashboard', 'icon' => 'chart-pie-slice'],
                    ['key' => 'projects', 'label' => 'Projetos', 'route' => 'delivery.projects-list', 'icon' => 'folder-open'],
                    ['key' => 'requests', 'label' => 'Solicitações', 'mobile_label' => 'Pedidos', 'route' => 'delivery.buyer-requests.index', 'icon' => 'clipboard-text'],
                    ...((config('pre_distributions.enabled') && (auth()->user()?->checkPermissionTo('manage_pre_distributions') ?? false))
                        ? [['key' => 'pre-distributions', 'label' => 'Pré-distribuições', 'mobile_label' => 'Pré-dist.', 'route' => 'pre-distributions.index', 'icon' => 'list-checks', 'mobile' => false]] : []),
                    ...($tenantSlug ? [['key' => 'notices', 'label' => 'Avisos', 'route' => 'notifications.index', 'icon' => 'bell']] : []),
                    ['key' => 'hub', 'label' => 'Hub de ferramentas', 'mobile_label' => 'Mais', 'route' => 'home', 'icon' => 'squares-four'],
                ],
            'pre-distributions' => (auth()->user()?->hasAnyRole(['admin', 'super_admin', 'registrador_entregas']) ?? false)
                ? [
                    ['key' => 'dashboard', 'label' => 'Resumo entregas', 'mobile_label' => 'Resumo', 'route' => 'delivery.dashboard', 'icon' => 'chart-pie-slice'],
                    ['key' => 'projects', 'label' => 'Projetos', 'route' => 'delivery.projects-list', 'icon' => 'folder-open'],
                    ['key' => 'sheets', 'label' => 'Pré-distribuições', 'mobile_label' => 'Pré-dist.', 'route' => 'pre-distributions.index', 'icon' => 'clipboard-text'],
                    ...($tenantSlug ? [['key' => 'notices', 'label' => 'Avisos', 'route' => 'notifications.index', 'icon' => 'bell']] : []),
                    ['key' => 'hub', 'label' => 'Hub de ferramentas', 'mobile_label' => 'Mais', 'route' => 'home', 'icon' => 'squares-four'],
                ]
                : [
                    ['key' => 'sheets', 'label' => 'Planilhas', 'route' => 'pre-distributions.index', 'icon' => 'clipboard-text'],
                    ['key' => 'home', 'label' => 'Início', 'route' => 'home', 'icon' => 'house'],
                ],
            'delivery-viewer' => [
                ['key' => 'home', 'label' => 'Início', 'route' => 'home', 'icon' => 'house'],
                ['key' => 'projects', 'label' => 'Projetos', 'route' => 'delivery-viewer.index', 'icon' => 'folder-open'],
            ],
            'provider' => [
                ['key' => 'dashboard', 'label' => 'Painel prestador', 'mobile_label' => 'Painel', 'route' => 'provider.dashboard', 'icon' => 'briefcase'],
                ['key' => 'orders', 'label' => 'Ordens', 'route' => 'provider.orders', 'icon' => 'clipboard-text'],
                ['key' => 'financial', 'label' => 'Financeiro', 'route' => 'provider.financial', 'icon' => 'wallet'],
                ...(self::canAccessProviderExpenses($tenantSlug) ? [['key' => 'expenses', 'label' => 'Despesas', 'route' => 'provider.expenses', 'icon' => 'receipt']] : []),
            ],
            'services' => [
                ...((auth()->user()?->checkPermissionTo('view_service_management') ?? false) ? [['key' => 'queue', 'label' => 'Ordens', 'route' => 'services.management.index', 'icon' => 'list-checks']] : []),
                ...((auth()->user()?->checkPermissionTo('view_service_reports') ?? false) ? [['key' => 'reports', 'label' => 'Prestação de contas', 'mobile_label' => 'Contas', 'route' => 'services.management.reports', 'icon' => 'chart-bar']] : []),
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
                ...((auth()->user()?->checkPermissionTo('manage_associative_contributions') ?? false)
                    ? [['key' => 'contributions', 'label' => 'Contribuições', 'route' => 'contributions.index', 'icon' => 'hand-coins', 'mobile' => false]] : []),
                ['key' => 'dashboard', 'label' => 'Visão geral', 'route' => 'finance.index', 'icon' => 'chart-pie-slice'],
                ...((auth()->user()?->checkPermissionTo('manage_service_agreements') ?? false) ? [['key' => 'service-agreements', 'label' => 'Acordos de serviços', 'route' => 'services.management.agreements', 'icon' => 'handshake', 'mobile' => false]] : []),
                ['key' => 'document-verification', 'label' => 'Verificar documento', 'route' => 'finance.documents.verify', 'icon' => 'qr-code'],
                ['key' => 'receipts', 'label' => 'Recebimentos', 'route' => 'finance.receipts.index', 'icon' => 'receipt'],
                ['key' => 'management', 'label' => 'Cadastros', 'route' => 'finance.management.index', 'parameters' => ['module' => 'accounts'], 'icon' => 'sliders-horizontal'],
                ['key' => 'new-receipt', 'label' => 'Novo recibo', 'route' => 'finance.receipts.create', 'icon' => 'plus-circle'],
            ],
            'accounting' => [
                ['key' => 'queue', 'label' => 'Visão geral', 'mobile_label' => 'Painel', 'route' => 'accounting.index', 'icon' => 'calculator'],
                ['key' => 'processes', 'label' => 'Faturamentos', 'mobile_label' => 'Faturas', 'route' => 'accounting.processes.index', 'icon' => 'receipt'],
                ['key' => 'reports', 'label' => 'Relatórios', 'mobile_label' => 'Relatórios', 'route' => 'accounting.reports.analytical-deliveries', 'icon' => 'chart-bar'],
                ['key' => 'fiscal', 'label' => 'Documentos fiscais', 'mobile_label' => 'Fiscais', 'route' => 'accounting.fiscal.index', 'icon' => 'file-text'],
                ['key' => 'source-receipts', 'label' => 'Documentos de origem', 'mobile_label' => 'Origem', 'route' => 'accounting.source-receipts.index', 'icon' => 'qr-code'],
                ['key' => 'program-documents', 'label' => 'PAA / PNAE', 'route' => 'accounting.program-documents.index', 'icon' => 'files', 'mobile' => false],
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
                ['key' => 'dashboard', 'label' => 'Painel compras', 'mobile_label' => 'Painel', 'route' => 'buyer.dashboard', 'icon' => 'shopping-bag'],
                ['key' => 'projects', 'label' => 'Projetos', 'route' => 'buyer.projects', 'icon' => 'folder-open'],
                ['key' => 'billings', 'label' => 'Faturamentos', 'mobile_label' => 'Faturas', 'route' => 'buyer.billings.index', 'icon' => 'receipt'],
                ['key' => 'authorizations', 'label' => 'Autorizações', 'mobile_label' => 'Autoriz.', 'route' => 'buyer.authorizations.index', 'icon' => 'seal-check'],
                ['key' => 'notifications', 'label' => 'Avisos', 'route' => 'buyer.notifications.index', 'icon' => 'bell', 'mobile' => $active === 'notifications'],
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

    private static function associateItems(?string $active, ?array $memberActivity): array
    {
        $items = [
            ['key' => 'dashboard', 'label' => 'Meu painel', 'mobile_label' => 'Painel', 'route' => 'associate.dashboard', 'icon' => 'identification-badge'],
            ...(($memberActivity['projects'] ?? true) || $active === 'projects' ? [['key' => 'projects', 'label' => 'Projetos', 'route' => 'associate.projects', 'icon' => 'folder-open']] : []),
            ...(($memberActivity['deliveries'] ?? true) || $active === 'deliveries' ? [['key' => 'deliveries', 'label' => 'Entregas', 'route' => 'associate.deliveries', 'icon' => 'package']] : []),
            ['key' => 'services', 'label' => 'Serviços', 'route' => 'associate.services', 'icon' => 'briefcase'],
            ...(($memberActivity['contributions'] ?? false) || $active === 'contributions' ? [['key' => 'contributions', 'label' => 'Mensalidades', 'route' => 'contributions.member', 'icon' => 'calendar-check']] : []),
            ...(($memberActivity['ledger'] ?? true) || $active === 'ledger' ? [['key' => 'ledger', 'label' => 'Extrato', 'route' => 'associate.ledger', 'icon' => 'wallet']] : []),
        ];

        // Mantém serviços/mensalidades visíveis no mobile quando o associado não é produtor
        // (evita barra inferior com apenas 1 botão esticado).
        if (count($items) > 4) {
            $items = array_map(static function (array $item) use ($active): array {
                if (in_array($item['key'], ['services', 'contributions'], true)) {
                    $item['mobile'] = ($active === $item['key']);
                }

                return $item;
            }, $items);
        }

        $mobileCount = count(array_filter($items, static fn (array $item): bool => ($item['mobile'] ?? true) !== false));
        if ($mobileCount < 3) {
            $items[] = ['key' => 'profile', 'label' => 'Perfil', 'route' => 'profile.show', 'icon' => 'user-circle'];
        }

        return $items;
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
