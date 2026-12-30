<?php

namespace Tests\Unit;

use App\Models\Tenant;
use App\Models\User;
use App\Support\PortalNavigation;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

class PortalNavigationTest extends TestCase
{
    public function test_hub_links_to_real_pages_for_the_current_workspace(): void
    {
        $tenant = 'organizacao-principal';
        $provider = collect(PortalNavigation::hub($tenant, ['key' => 'provider', 'url' => '/provider'])['items'])->keyBy('key');
        $member = collect(PortalNavigation::hub($tenant, ['key' => 'member', 'url' => '/member'])['items'])->keyBy('key');

        $keys = ['home', 'workspace', 'tools', 'profile'];
        $this->assertSame($keys, $provider->keys()->all());
        $this->assertSame($keys, $member->keys()->all());
        $this->assertSame(route('wallet.show', ['tenant' => $tenant]), $member['tools']['url']);
        $this->assertSame(route('provider.financial', ['tenant' => $tenant]), $provider['tools']['url']);
        $this->assertSame(route('provider.orders', ['tenant' => $tenant]), $provider['workspace']['url']);
        $this->assertSame(route('associate.deliveries', ['tenant' => $tenant]), $member['workspace']['url']);
        $this->assertSame(route('profile.show', ['tenant' => $tenant]), $member['profile']['url']);
        $delivery = collect(PortalNavigation::hub($tenant, ['key' => 'delivery', 'url' => '/delivery'])['items'])->keyBy('key');
        $this->assertSame(route('delivery.projects-list', ['tenant' => $tenant]), $delivery['tools']['url']);
        foreach ([PortalNavigation::hub(null, null), PortalNavigation::hub($tenant, null)] as $navigation) {
            $this->assertSame($keys, array_column($navigation['items'], 'key'));
            $this->assertCount(4, array_unique(array_column($navigation['items'], 'url')));
        }
    }

    public function test_hub_renders_only_the_available_workspace_in_its_navigation(): void
    {
        $this->withoutVite();
        $tenant = new Tenant(['name' => 'Organização Teste', 'slug' => 'organizacao-principal']);
        $tenant->id = 1;
        $parameters = ['tenant' => $tenant->slug];
        $user = new class(['name' => 'Pessoa Teste']) extends User
        {
            public function getTenantName(?int $tenantId = null): string
            {
                return 'Pessoa Teste';
            }
        };

        $hub = $this->view('hub', [
            'user' => $user->setRelation('roles', collect()),
            'currentTenant' => $tenant,
            'roles' => [[
                'key' => 'member',
                'name' => 'Membro',
                'description' => 'Projetos e entregas',
                'icon' => 'users',
                'url' => route('associate.dashboard', $parameters),
            ]],
            'deliveries' => [
                'title' => 'Minhas entregas', 'month' => '2026-12', 'label' => 'Dezembro de 2026',
                'previous' => '2026-11', 'next' => '2027-01', 'url' => route('associate.deliveries', $parameters),
                'total' => 2, 'max' => 2, 'days' => [['date' => '2026-12-01', 'day' => 1, 'count' => 2, 'today' => false]],
            ],
        ]);

        $hub->assertSee('data-portal-nav="hub"', false);
        // Header clássico restaurado
        $hub->assertSee('<header class="app-header">', false);
        $hub->assertSee('class="campo-home-icon"', false);
        $hub->assertSee('id="userMenuToggle"', false)->assertSee('notification-header-link', false);
        $hub->assertDontSee('app-header--home', false);
        $hub->assertDontSee('campo-night__field', false);
        $hub->assertDontSee('id="dotVoice"', false);
        // Hero útil com clima e central de avisos, sem botão "Pergunte ao Lume"
        $hub->assertDontSee('Pergunte ao Lume');
        $hub->assertSee('data-hub-weather', false);
        $hub->assertSee('home-hero-hubbar', false);
        // Acesso rápido com 2 linhas + botão "Mais" abrindo bottom sheet agrupado sem footer de página completa
        $hub->assertSee('class="home-quickgrid"', false);
        $hub->assertSee('data-open-tools-sheet', false);
        $hub->assertSee('id="home-tools-sheet"', false);
        $hub->assertDontSee('Abrir página completa');
        $hub->assertDontSee('class="ca-dialog"', false);
        $hub->assertDontSee('Deslize para ver mais');
        $hub->assertSee('data-home-quick-portal data-portal-key="member"', false);
        $hub->assertSee('data-home-portal-group data-home-area="work"', false);
        $hub->assertDontSee('data-home-portal-group data-home-area="delivery"', false);
        $hub->assertDontSee('data-home-portal-group data-home-area="money"', false);
        // Painel operacional com calendário, gráfico de linhas e prefetch sem tablist aninhada
        $hub->assertSee('data-home-activity', false);
        $hub->assertSee('home-delivery-month-bar', false);
        $hub->assertSee('data-delivery-month-summary', false);
        $hub->assertSee('class="home-view-toggle" data-active-mode="calendar" role="group"', false);
        $hub->assertSee('data-chart-type="line"', false)->assertSee('data-chart-type="bars"', false);
        $hub->assertSee('data-home-finance-url="'.route('hub.finances', $tenant->id).'"', false)
            ->assertSee('id="home-tab-finance"', false)->assertDontSee('data-hub-finances>', false)
            ->assertDontSee('data-nav-key="security"', false)->assertDontSee('data-nav-key="notices"', false);
        $hub->assertSee('href="'.route('associate.deliveries', $parameters).'"', false);
        $hub->assertDontSee('href="'.route('provider.orders', $parameters).'"', false);
        $hub->assertDontSee('href="#hub-screen-', false);
        $hub->assertSee('Gráfico mensal de entregas')->assertSee('--bar-level: 100%', false)
            ->assertSee('data-delivery-month="2026-12"', false)->assertSee('data-next="2027-01"', false)
            ->assertSee('hub-deliveries.js?v=7', false)->assertSee('data-delivery-forward', false)
            ->assertDontSee('id="home-notifications-title"', false);
        $hub->assertSee('data-finance-placeholder', false)->assertDontSee('data-month-skeleton', false);
        $hub->assertDontSee('data-home-quick-description', false);
    }

    public function test_portal_navigation_uses_contextual_labels_instead_of_generic_home(): void
    {
        $tenant = 'organizacao-principal';
        $homeUrl = route('home');

        foreach (['associate', 'delivery', 'provider', 'accounting', 'buyer'] as $portal) {
            $items = PortalNavigation::make($portal, null, $tenant)['items'];
            foreach ($items as $item) {
                if ($item['url'] !== $homeUrl) {
                    $this->assertNotSame(
                        'Início',
                        $item['label'],
                        "O item {$portal}.{$item['key']} não aponta para o Hub global e não deve se chamar 'Início'."
                    );
                    $this->assertNotSame(
                        'house',
                        $item['icon'],
                        "O item {$portal}.{$item['key']} não aponta para o Hub global e não deve usar ícone 'house'."
                    );
                }
            }
        }
    }

    public function test_weather_service_describes_wmo_codes(): void
    {
        $this->assertSame('Céu limpo', \App\Services\WeatherService::describeWmoCode(0, true)['label']);
        $this->assertSame('Noite limpa', \App\Services\WeatherService::describeWmoCode(0, false)['label']);
        $this->assertSame('ph-cloud-rain', \App\Services\WeatherService::describeWmoCode(51)['icon']);
        $this->assertSame('Chuva', \App\Services\WeatherService::describeWmoCode(61)['label']);
        $this->assertSame('Tempestade', \App\Services\WeatherService::describeWmoCode(95)['label']);
    }

    public function test_hub_tools_view_renders_full_directory_and_search(): void
    {
        $this->withoutVite();
        $tenant = new Tenant(['name' => 'Organização Teste', 'slug' => 'organizacao-principal']);
        $tenant->id = 1;
        $parameters = ['tenant' => $tenant->slug];
        $user = new class(['name' => 'Pessoa Teste']) extends User
        {
            public function getTenantName(?int $tenantId = null): string
            {
                return 'Pessoa Teste';
            }
        };

        $view = $this->view('hub-tools', [
            'user' => $user->setRelation('roles', collect()),
            'currentTenant' => $tenant,
            'roles' => [[
                'key' => 'member',
                'name' => 'Membro',
                'description' => 'Projetos e entregas',
                'icon' => 'users',
                'url' => route('associate.dashboard', $parameters),
            ]],
        ]);

        $view->assertSee('data-portal-nav="hub"', false);
        $view->assertSee('id="home-tool-search"', false);
        $view->assertSee('data-home-area-filter="all"', false);
        $view->assertSee('data-home-portal-group data-home-area="work"', false);
        $view->assertDontSee('data-home-portal-group data-home-area="delivery"', false);
        $view->assertSee('data-sgc-native-files', false);
    }

    public function test_profile_view_renders_dark_mode_toggle(): void
    {
        $this->withoutVite();
        $tenant = new Tenant(['name' => 'Organização Teste', 'slug' => 'organizacao-principal']);
        $tenant->id = 1;
        $user = new class(['name' => 'Pessoa Teste', 'email' => 'pessoa@example.test']) extends User
        {
            public function getTenantName(?int $tenantId = null): string
            {
                return 'Pessoa Teste';
            }
        };

        $view = $this->view('profile.show', [
            'user' => $user,
            'tenant' => $tenant,
            'tenants' => collect([$tenant]),
        ]);

        $view->assertSee('Preferências do aplicativo');
        $view->assertSee('Modo escuro');
        $view->assertSee('data-sgc-theme-toggle', false);
        $view->assertSee('role="switch"', false);
        $view->assertSee('data-sgc-theme-state', false);
    }

    public function test_it_builds_tenant_aware_delivery_navigation(): void
    {
        $navigation = PortalNavigation::make('delivery', 'projects', 'organizacao-principal');
        $items = collect($navigation['items'])->keyBy('key');

        $this->assertSame('projects', $navigation['active']);
        $this->assertArrayNotHasKey('register', $items);
        $this->assertArrayNotHasKey('deliveries', $items);
        $this->assertSame('link', $items['projects']['type']);
        $this->assertStringEndsWith(
            '/organizacao-principal/delivery/projects',
            $items['projects']['url'],
        );
        $this->assertArrayNotHasKey('conference', $items);
        $this->assertArrayNotHasKey('printables', $items);
        $this->assertArrayHasKey('notices', $items);
        $this->assertArrayHasKey('hub', $items);

        $contextual = PortalNavigation::make('delivery', 'producers', 'organizacao-principal', [
            'project_id' => 42,
            'project_active' => true,
        ]);
        $contextualItems = collect($contextual['items'])->keyBy('key');
        $this->assertSame('producers', $contextual['active']);
        $this->assertArrayHasKey('register', $contextualItems);
        $this->assertArrayHasKey('deliveries', $contextualItems);
        $this->assertArrayHasKey('producers', $contextualItems);
        $this->assertArrayHasKey('associates', $contextualItems);
        $this->assertArrayHasKey('planning', $contextualItems);
        $this->assertStringEndsWith('/organizacao-principal/delivery/projects/42/register', $contextualItems['register']['url']);
        $this->assertStringEndsWith('/organizacao-principal/delivery/projects/42/producers', $contextualItems['producers']['url']);
    }

    public function test_delivery_creation_routes_are_project_scoped(): void
    {
        $this->assertFalse(Route::has('delivery.all-deliveries'));
        $this->assertSame(
            '{tenant}/delivery/projects/{project}/register',
            Route::getRoutes()->getByName('delivery.store')->uri(),
        );
    }

    public function test_delivery_viewer_navigation_and_routes_are_read_only_except_notes(): void
    {
        $navigation = PortalNavigation::make('delivery-viewer', 'projects', 'organizacao-principal');
        $items = collect($navigation['items'])->keyBy('key');

        $this->assertSame('projects', $navigation['active']);
        $this->assertStringEndsWith(
            '/organizacao-principal/delivery-viewer',
            $items['projects']['url'],
        );
        $this->assertSame(url('/'), $items['home']['url']);
        $this->assertArrayNotHasKey('notifications', $items);

        $viewerRoutes = collect(Route::getRoutes()->getRoutes())
            ->filter(fn ($route) => str_starts_with((string) $route->getName(), 'delivery-viewer.'));
        $this->assertCount(13, $viewerRoutes);
        $this->assertSame(
            ['DELETE', 'GET', 'HEAD', 'POST'],
            $viewerRoutes->flatMap->methods()->unique()->sort()->values()->all(),
        );
        $this->assertTrue($viewerRoutes->every(
            fn ($route) => in_array('any.role:visualizador_entregas', $route->gatherMiddleware(), true)
        ));
        $this->assertFalse($viewerRoutes->contains(
            fn ($route) => str_contains($route->uri(), '/register')
                || str_contains($route->uri(), '/distribute')
                || str_contains($route->uri(), '/approve')
        ));
    }

    public function test_layout_navigation_component_accepts_link_and_action_arrays(): void
    {
        $view = $this->view('components.portal.nav', [
            'portal' => 'custom',
            'active' => 'home',
            'items' => [
                ['key' => 'home', 'label' => 'Inicio', 'type' => 'link', 'url' => '/inicio'],
                ['key' => 'filter', 'label' => 'Filtrar', 'type' => 'button', 'action' => 'open-filters'],
            ],
        ]);

        $view->assertSee('href="/inicio"', false);
        $view->assertSee('aria-current="page"', false);
        $view->assertSee('data-nav-event="open-filters"', false);
    }

    public function test_every_visible_portal_navigation_item_defines_a_phosphor_icon(): void
    {
        foreach (['associate', 'delivery', 'delivery-viewer', 'provider', 'cashier', 'finance', 'accounting', 'secretary', 'buyer'] as $portal) {
            $items = PortalNavigation::make($portal, null, 'organizacao-principal')['items'];

            $this->assertNotEmpty($items, "O portal {$portal} deve possuir navegação.");
            foreach ($items as $item) {
                $this->assertNotEmpty($item['icon'] ?? null, "O item {$portal}.{$item['key']} está sem ícone.");
            }
        }
    }

    public function test_accounting_navigation_keeps_reads_separate_from_protected_authorization_commands(): void
    {
        $navigation = PortalNavigation::make('accounting', 'processes', 'organizacao-principal');
        $items = collect($navigation['items'])->keyBy('key');

        $this->assertSame('processes', $navigation['active']);
        $this->assertStringEndsWith('/organizacao-principal/accounting', $items['queue']['url']);
        $this->assertStringEndsWith('/organizacao-principal/accounting/processes', $items['processes']['url']);
        $this->assertStringEndsWith('/organizacao-principal/accounting/reports/analytical-deliveries', $items['reports']['url']);
        $this->assertStringEndsWith('/organizacao-principal/accounting/program-documents', $items['program-documents']['url']);
        $this->assertStringEndsWith('/organizacao-principal/accounting/source-receipts', $items['source-receipts']['url']);
        $this->assertArrayNotHasKey('document-verification', $items);
        $this->assertStringEndsWith('/organizacao-principal/accounting/fiscal', $items['fiscal']['url']);
        $this->assertStringEndsWith('/organizacao-principal/accounting/fiscal/settings', $items['settings']['url']);
        $this->assertArrayNotHasKey('finance', $items);

        $routes = collect(Route::getRoutes()->getRoutes())
            ->filter(fn ($route) => str_starts_with((string) $route->getName(), 'accounting.'));

        $readRoutes = $routes->filter(fn ($route) => in_array('GET', $route->methods(), true));
        $writeRoutes = $routes->filter(fn ($route) => collect($route->methods())->intersect(['POST', 'PUT', 'PATCH', 'DELETE'])->isNotEmpty());

        $this->assertGreaterThanOrEqual(19, $readRoutes->count());
        $this->assertEqualsCanonicalizing([
            'accounting.reports.analytical-deliveries.export',
            'accounting.program-documents.generate',
            'accounting.program-documents.import',
            'accounting.program-documents.invoice',
            'accounting.program-documents.dossier',
            'accounting.program-documents.approve',
            'accounting.program-documents.cancel',
            'accounting.program-documents.map-product',
            'accounting.source-receipts.document.refresh',
            'accounting.processes.document.refresh',
            'accounting.billings.member-receipts.store',
            'accounting.access.store',
            'accounting.access.destroy',
            'accounting.billings.store',
            'accounting.billings.preview',
            'accounting.billings.select',
            'accounting.billings.update',
            'accounting.billings.freeze',
            'accounting.billings.payments.store',
            'accounting.billings.preview.edit',
            'accounting.billings.reopen',
            'accounting.billings.select.edit',
            'accounting.data.processes.authorization.send',
            'accounting.data.processes.authorization.access',
            'accounting.data.processes.authorization.cancel',
            'accounting.data.processes.integrity.repair',
            'accounting.fiscal.settings.store',
            'accounting.fiscal.prepare',
            'accounting.documents.verify.run',
        ], $writeRoutes->pluck('action.as')->all());
        $this->assertTrue($writeRoutes->every(fn ($route) => collect($route->gatherMiddleware())
            ->contains(fn (string $middleware) => str_starts_with($middleware, 'throttle.operations:'))));
    }

    public function test_hub_activity_org_capabilities_and_agenda_month_view(): void
    {
        $activity = app(\App\Services\HubActivity::class);
        $admin = new class(['name' => 'Admin Teste']) extends User
        {
            public function hasRoleInTenant(string|array $roles, ?int $tenantId = null): bool
            {
                $roles = (array) $roles;

                return in_array('admin', $roles, true);
            }

            public function checkPermissionTo($permission, $guardName = null): bool
            {
                return false;
            }

            public function getTenantName(?int $tenantId = null): string
            {
                return 'Admin Teste';
            }
        };
        $member = new class(['name' => 'Membro Teste']) extends User
        {
            public function hasRoleInTenant(string|array $roles, ?int $tenantId = null): bool
            {
                return in_array('associado', (array) $roles, true);
            }

            public function checkPermissionTo($permission, $guardName = null): bool
            {
                return false;
            }

            public function getTenantName(?int $tenantId = null): string
            {
                return 'Admin Teste';
            }
        };
        $manager = new class(['name' => 'Gestor Serviços']) extends User
        {
            public function hasRoleInTenant(string|array $roles, ?int $tenantId = null): bool
            {
                return false;
            }

            public function checkPermissionTo($permission, $guardName = null): bool
            {
                return $permission === 'view_service_management';
            }
        };

        $this->assertTrue($activity->canViewOrgServices($admin, 1));
        $this->assertTrue($activity->canViewOrgDeliveries($admin, 1));
        $this->assertTrue($activity->canViewAgenda($admin, 1));
        $this->assertTrue($activity->canViewOrgServices($manager, 1));
        $this->assertTrue($activity->canViewAgenda($manager, 1));
        $this->assertFalse($activity->canViewOrgServices($member, 1));
        $this->assertFalse($activity->canViewOrgDeliveries($member, 1));

        $this->withoutVite();
        $tenant = new Tenant(['name' => 'Associação Teste', 'slug' => 'associacao-teste']);
        $tenant->id = 1;
        $hub = $this->view('hub', [
            'user' => $admin->setRelation('roles', collect()),
            'currentTenant' => $tenant,
            'roles' => [[
                'key' => 'service-management',
                'name' => 'Gestão de Serviços',
                'description' => 'Ordens e catálogo',
                'icon' => 'briefcase',
                'url' => route('services.management.index', ['tenant' => $tenant->slug]),
            ]],
            'orgOverview' => [
                ['key' => 'orders_today', 'label' => 'Ordens hoje', 'value' => 3, 'icon' => 'ph-calendar-check', 'url' => route('services.management.index', ['tenant' => $tenant->slug])],
                ['key' => 'active_providers', 'label' => 'Prestadores', 'value' => 5, 'icon' => 'ph-users-three', 'url' => null],
            ],
            'agendaMonth' => [
                'month' => '2026-12', 'label' => 'Dezembro de 2026', 'previous' => '2026-11', 'next' => '2027-01',
                'total' => 4, 'active_days' => 2, 'distinct_providers' => 2, 'max' => 3, 'organization' => true,
                'title' => 'Agenda dos prestadores', 'unit' => 'ordens',
                'url' => route('services.management.index', ['tenant' => $tenant->slug]),
                'days' => [['date' => '2026-12-10', 'day' => 10, 'count' => 3, 'providers' => 2, 'today' => false]],
            ],
            'agendaScope' => ['allowed' => true, 'organization' => true, 'can_org' => true, 'can_personal' => true, 'scope' => 'org'],
        ]);

        $hub->assertSee('data-home-org-overview', false)
            ->assertSee('Ordens hoje')
            ->assertSee('Agenda dos prestadores')
            ->assertSee('data-hub-agenda-chart', false)
            ->assertSee('id="home-agenda-day-dialog"', false)
            ->assertSee('data-agenda-scope="org"', false)
            ->assertSee('data-agenda-scope="personal"', false)
            ->assertSee('2 prestadores');
    }
}
