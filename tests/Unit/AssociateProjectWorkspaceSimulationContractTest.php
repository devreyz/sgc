<?php

namespace Tests\Unit;

use Tests\TestCase;

class AssociateProjectWorkspaceSimulationContractTest extends TestCase
{
    public function test_workspace_links_to_the_dedicated_simulator_page(): void
    {
        $view = file_get_contents(resource_path('views/associate/project-workspace.blade.php'));
        $recorderView = file_get_contents(resource_path('views/delivery/associate-project.blade.php'));
        $simulator = file_get_contents(resource_path('views/associate/project-simulator.blade.php'));

        self::assertStringContainsString('data-section="prices"', $view);
        self::assertStringContainsString('<span>Simular</span>', $view);
        self::assertStringContainsString("route('associate.projects.simulator'", $view);
        self::assertStringContainsString("route('delivery.projects.associates.simulator'", $recorderView);
        self::assertStringContainsString('Simular entregas', $recorderView);
        self::assertStringContainsString("'share' => 'real-quotas'", $view);
        self::assertStringContainsString("'share' => 'real-quotas'", $recorderView);
        self::assertStringContainsString('Compartilhar cotas reais', $view);
        self::assertStringContainsString('Compartilhar cotas reais', $recorderView);
        self::assertStringContainsString('function renderPrices(data)', $view);
        self::assertStringContainsString('data-step-panel="0"', $simulator);
        self::assertStringContainsString('data-step-panel="2"', $simulator);
        self::assertStringContainsString("productFilter:'enabled'", $simulator);
        self::assertStringContainsString("cache:'no-store'", $simulator);
        self::assertStringContainsString('localStorage.setItem(historyKey', $simulator);
        self::assertStringNotContainsString('window.history.pushState', $simulator);
        self::assertStringNotContainsString("window.addEventListener('popstate'", $simulator);
        self::assertStringContainsString('const scale = 2;', $simulator);
        self::assertStringContainsString("},'image/png');", $simulator);
        self::assertStringContainsString('const ASSOCIATE_NAME = @json($associate->display_name);', $simulator);
        self::assertStringContainsString('COTAS DE PRODUTOS PARA ENTREGA', $simulator);
        self::assertStringContainsString('PRODUTO | COTA PARA ENTREGA', $simulator);
        self::assertStringContainsString('Enviar como imagem', $simulator);
        self::assertStringContainsString('window.SgcShare.image', $simulator);
        self::assertStringContainsString('Enviar como texto', $simulator);
        self::assertStringContainsString('Salvar imagem', $simulator);
        self::assertStringContainsString('function realQuotaRecord()', $simulator);
        self::assertStringContainsString("root.dataset.autoShare === 'real-quotas'", $simulator);
        self::assertStringContainsString('https://wa.me/?text=', $simulator);
        self::assertStringNotContainsString('state.selected.set(productId', strstr($simulator, 'async function load()'));
    }

    public function test_workspace_financial_summary_explains_net_delivery_value_without_percentage_copy(): void
    {
        $view = file_get_contents(resource_path('views/associate/project-workspace.blade.php'));

        self::assertStringContainsString('Valor líquido das entregas', $view);
        self::assertStringContainsString('Cota comprometida', $view);
        self::assertStringContainsString('Saldo da cota', $view);
        self::assertStringContainsString('Entregas por destino', $view);
        self::assertStringContainsString('fee_breakdown', $view);
        self::assertStringContainsString('Taxas e descontos', $view);
        self::assertStringContainsString("f.name||f.label||'Taxa ou desconto'", $view);
        self::assertStringContainsString('class="record-grid"', $view);
        self::assertStringContainsString('class="record-card distribution"', $view);
        self::assertStringNotContainsString('Valor disponível para entregar', $view);
        self::assertStringNotContainsString('% de ${limit} já foi utilizado.', $view);
    }

    public function test_member_receipt_is_generated_from_the_portal_template_without_reusing_the_signed_archive(): void
    {
        $controller = file_get_contents(app_path('Http/Controllers/Associate/AssociateProjectPortalController.php'));
        $portalReceipt = file_get_contents(resource_path('views/pdf/associate-portal-receipt.blade.php'));

        self::assertStringContainsString("generateSystemPdf('pdf.associate-portal-receipt'", $controller);
        self::assertStringNotContainsString('AssociateReceiptDriveState', $controller);
        self::assertStringNotContainsString('TenantGoogleDriveService', $controller);
        self::assertStringContainsString("@include('pdf.partials.financial-document-qr', ['show_verification_qr'", $portalReceipt);
        self::assertStringNotContainsString('Assinatura', $portalReceipt);
    }

    public function test_workspace_endpoints_are_read_only_and_catalog_is_bounded(): void
    {
        $controller = file_get_contents(app_path('Http/Controllers/Associate/AssociateProjectPortalController.php'));
        $route = app('router')->getRoutes()->getByName('associate.projects.data');
        $pageRoute = app('router')->getRoutes()->getByName('associate.projects.simulator');
        $recorderRoute = app('router')->getRoutes()->getByName('delivery.projects.associates.simulator');
        $recorderDataRoute = app('router')->getRoutes()->getByName('delivery.projects.associates.simulator.data');

        self::assertNotNull($route);
        self::assertNotNull($pageRoute);
        self::assertNotNull($recorderRoute);
        self::assertNotNull($recorderDataRoute);
        self::assertSame(['GET', 'HEAD'], $route->methods());
        self::assertSame(['GET', 'HEAD'], $pageRoute->methods());
        self::assertSame(['GET', 'HEAD'], $recorderRoute->methods());
        self::assertSame(['GET', 'HEAD'], $recorderDataRoute->methods());
        self::assertStringContainsString("'prices' => response()->json", $controller);
        self::assertStringContainsString("'simulator' => response()->json", $controller);
        self::assertStringContainsString("'captured_at' => now()->toIso8601String()", $controller);
        self::assertStringContainsString('->take(250)', $controller);
        self::assertStringContainsString("->where('tenant_id', \$project->tenant_id)", $controller);
        self::assertStringContainsString("'delivery_enabled' => \$deliveryEnabled", $controller);
        self::assertStringContainsString("'delivery_enabled_total'", $controller);
        self::assertStringContainsString('$configuredProductIds = $eligible->keys()', $controller);
        self::assertStringContainsString('[$project, $associate] = $this->context($request);', $controller);
    }

    public function test_delivery_and_distribution_notes_are_available_on_both_portals(): void
    {
        $memberController = file_get_contents(app_path('Http/Controllers/Associate/AssociateProjectPortalController.php'));
        $recorderController = file_get_contents(app_path('Http/Controllers/Delivery/AssociateProjectController.php'));
        $memberView = file_get_contents(resource_path('views/associate/project-workspace.blade.php'));
        $recorderView = file_get_contents(resource_path('views/delivery/associate-project.blade.php'));

        self::assertGreaterThanOrEqual(2, substr_count($memberController, "'notes' => \$item->notes"));
        self::assertStringContainsString("'notes' => \$item->notes", $recorderController);
        self::assertStringContainsString('data-aw-note=', $memberView);
        self::assertStringContainsString('Observações</button>', $memberView);
        self::assertStringContainsString('dialogBody.textContent', $memberView);
        self::assertStringContainsString('data-delivery-notes-title="Observações da distribuição"', $recorderView);
    }

    public function test_mobile_bottom_navigation_requires_an_active_item(): void
    {
        $layout = file_get_contents(resource_path('views/layouts/campo.blade.php'));

        self::assertStringContainsString('$hasActiveBentoNavigation', $layout);
        self::assertStringContainsString('.app-nav-layer.has-no-active-item', $layout);
        self::assertStringContainsString('body.has-active-app-nav .bento-container', $layout);
    }

    public function test_workspace_campo_redesign_includes_hero_stats_and_interactive_charts(): void
    {
        $view = file_get_contents(resource_path('views/associate/project-workspace.blade.php'));
        $controller = file_get_contents(app_path('Http/Controllers/Associate/AssociateProjectPortalController.php'));
        $projectsView = file_get_contents(resource_path('views/associate/projects.blade.php'));

        self::assertStringContainsString('pw-hero-highlights', $view);
        self::assertStringContainsString('pw-chart-stage', $view);
        self::assertStringContainsString("awSetChartMode('monthly')", $view);
        self::assertStringContainsString("awSetChartMode('products')", $view);
        self::assertStringContainsString("awSetChartMode('destinations')", $view);
        self::assertStringContainsString('pw-donut-svg', $view);
        self::assertStringContainsString('awLimitsFilter', $view);
        self::assertStringContainsString('awSetDeliveryView', $view);
        self::assertStringContainsString('awSetFinanceView', $view);
        self::assertStringContainsString('bento:navigation-action', $view);
        self::assertStringContainsString('ensureSearchShell', $view);
        self::assertStringNotContainsString('data-section="simulator"', $view);
        self::assertStringNotContainsString('backdrop-filter: blur', $view);
        self::assertStringContainsString("'associate-project'", $controller);
        self::assertStringContainsString('hasConfiguredLimits(', $controller);
        self::assertStringContainsString('summaryAnalytics(', $controller);
        self::assertStringContainsString("'by_month'", $controller);
        self::assertStringContainsString("'by_product'", $controller);
        self::assertStringContainsString("'by_destination'", $controller);
        self::assertStringContainsString('ledger-hero', $projectsView);
    }

    public function test_member_dashboard_widgets_weather_and_campo_simulator_redesign(): void
    {
        $dashboard = file_get_contents(resource_path('views/associate/dashboard.blade.php'));
        $workspace = file_get_contents(resource_path('views/associate/project-workspace.blade.php'));
        $simulator = file_get_contents(resource_path('views/associate/project-simulator.blade.php'));
        $servicesHistory = file_get_contents(app_path('Services/AssociateServiceHistory.php'));
        $weatherRoute = app('router')->getRoutes()->getByName('associate.weather');

        self::assertNotNull($weatherRoute);
        self::assertSame(['GET', 'HEAD'], $weatherRoute->methods());
        self::assertStringContainsString('public function recent(Associate $associate', $servicesHistory);

        self::assertStringContainsString('data-member-weather', $dashboard);
        self::assertStringContainsString('member-weather-dialog', $dashboard);
        self::assertStringContainsString('Todas as mensalidades estão em dia', $dashboard);
        self::assertStringContainsString('Serviços utilizados', $dashboard);
        self::assertStringContainsString('Minha carteirinha', $dashboard);
        self::assertStringNotContainsString('backdrop-filter', $dashboard);

        self::assertStringContainsString('pw-tab-progress', $workspace);
        self::assertStringContainsString('pw-panel-enter', $workspace);
        self::assertStringContainsString('animatePanelEnter(', $workspace);

        self::assertStringContainsString('--theme-gradient-hero', $simulator);
        self::assertStringContainsString('#173c2e', $simulator);
        self::assertStringContainsString('#c7f464', $simulator);
        self::assertStringContainsString('drawRoundRect(', $simulator);
        self::assertStringNotContainsString('backdrop-filter', $simulator);

        $projects = file_get_contents(resource_path('views/associate/projects.blade.php'));
        self::assertStringContainsString('projects-filter-card', $projects);
        self::assertStringContainsString('data-project-status-chip', $projects);

        $campo = file_get_contents(resource_path('views/associate/_campo.blade.php'));
        $ledger = file_get_contents(resource_path('views/associate/ledger.blade.php'));
        self::assertStringContainsString('.portal-tab-toolbar > button[type="submit"]', $campo);
        self::assertStringContainsString('ledger-panel-enter', $campo);
        self::assertStringContainsString('<span>Mensalidades</span>', $ledger);
        self::assertStringContainsString('<span>Carteirinha</span>', $ledger);
    }

    public function test_associate_portal_exposes_delivery_calendar_and_finance_endpoints(): void
    {
        foreach ([
            'associate.activity.deliveries.month',
            'associate.activity.deliveries.analytics',
            'associate.activity.deliveries.day',
            'associate.activity.finances',
        ] as $routeName) {
            $route = app('router')->getRoutes()->getByName($routeName);
            self::assertNotNull($route, "Missing route {$routeName}");
            self::assertSame(['GET', 'HEAD'], $route->methods());
        }

        $dashboard = file_get_contents(resource_path('views/associate/dashboard.blade.php'));
        self::assertStringContainsString('data-hub-delivery-chart', $dashboard);
        self::assertStringContainsString('home-delivery-day-dialog', $dashboard);
        self::assertStringContainsString('data-home-finance-url', $dashboard);
        self::assertStringContainsString('hub-deliveries.js', $dashboard);
        self::assertStringNotContainsString('home-activity-stack home-activity home-rings', $dashboard);
        self::assertStringNotContainsString('data-member-notice-summary', $dashboard);
    }
}
