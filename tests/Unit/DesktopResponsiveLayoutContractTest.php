<?php

namespace Tests\Unit;

use Tests\TestCase;

class DesktopResponsiveLayoutContractTest extends TestCase
{
    public function test_campo_layout_and_nav_implement_fluid_desktop_width_and_compact_sidebar_rail(): void
    {
        $layout = file_get_contents(resource_path('views/layouts/campo.blade.php'));
        $nav = file_get_contents(resource_path('views/components/portal/nav.blade.php'));
        $theme = file_get_contents(resource_path('css/theme.css'));

        $this->assertStringContainsString('--app-workspace-max: 1760px;', $layout);
        $this->assertStringContainsString('--app-sidebar-width: 248px;', $layout);
        $this->assertStringContainsString('--app-sidebar-compact-width: 72px;', $layout);
        $this->assertStringContainsString('app-sidebar-tooltip', $layout);
        $this->assertStringContainsString('data-sidebar-tablet-open', $layout);
        $this->assertStringContainsString('app-nav-collapse-btn', $layout);
        $this->assertStringContainsString('data-nav-label', $nav);
        $this->assertStringContainsString('data-sidebar-toggle', $nav);
        $this->assertStringContainsString('--ui-content: 110rem;', $theme);
        $this->assertStringContainsString('--ui-content-wide: 120rem;', $theme);
    }

    public function test_portals_remove_narrow_desktop_caps_and_use_responsive_grids(): void
    {
        $portalsTheme = file_get_contents(resource_path('css/portals-theme.css'));
        $uiKit = file_get_contents(resource_path('css/ui-kit.css'));
        $hub = file_get_contents(resource_path('views/hub.blade.php'));
        $associate = file_get_contents(resource_path('views/associate/dashboard.blade.php'));
        $buyerCampo = file_get_contents(resource_path('views/buyer/_campo.blade.php'));

        $this->assertStringContainsString('var(--app-workspace-max, 1760px)', $portalsTheme);
        $this->assertStringNotContainsString('max-width: 1320px;', $portalsTheme);
        $this->assertStringNotContainsString('max-width: 1160px;', $portalsTheme);
        $this->assertStringNotContainsString('max-width: 1060px;', $portalsTheme);

        $this->assertStringContainsString('home-dashboard-grid', $hub);
        $this->assertStringContainsString('home-dashboard-main', $hub);
        $this->assertStringContainsString('home-dashboard-side', $hub);

        $this->assertStringNotContainsString('max-width: 1180px;', $uiKit);
        $this->assertStringNotContainsString('width: min(100%, 1220px);', $uiKit);
        $this->assertStringContainsString('home-dashboard-grid', $uiKit);

        $this->assertStringNotContainsString('width: min(100%, 1140px);', $associate);
        $this->assertStringContainsString('var(--app-workspace-max, 1760px)', $associate);
        $this->assertStringContainsString('repeat(auto-fill, minmax(min(100%, 210px), 1fr))', $associate);
        $this->assertStringNotContainsString('home-statement', $associate);
        $this->assertStringNotContainsString('Ver extrato', $associate);
        $this->assertStringNotContainsString('max-width: 152px;', $associate);
        $this->assertStringContainsString('home-hero-bottom', $associate);
        $this->assertStringContainsString('home-weather-chip--spacious', $associate);

        $this->assertStringNotContainsString('width: min(100%, 1180px);', $buyerCampo);
        $this->assertStringContainsString('var(--app-workspace-max, 1760px)', $buyerCampo);
    }

    public function test_accounting_and_buyer_portals_share_campo_emerald_hero_and_responsive_cards(): void
    {
        $accCss = file_get_contents(resource_path('css/accounting-portal.css'));
        $accIndex = file_get_contents(resource_path('views/accounting/index.blade.php'));
        $accProcesses = file_get_contents(resource_path('views/accounting/processes/index.blade.php'));
        $accShow = file_get_contents(resource_path('views/accounting/processes/show.blade.php'));
        $accAccess = file_get_contents(resource_path('views/accounting/access/index.blade.php'));
        $accFiscalShow = file_get_contents(resource_path('views/accounting/fiscal/show.blade.php'));
        $accReview = file_get_contents(resource_path('views/accounting/program-document-review.blade.php'));
        $accJs = file_get_contents(resource_path('js/accounting-portal.js'));

        $this->assertStringContainsString('background: var(--theme-gradient-hero);', $accCss);
        $this->assertStringContainsString('.acc-dashboard-grid', $accCss);
        $this->assertStringContainsString('.acc-mobile-cards', $accCss);
        $this->assertStringNotContainsString('backdrop-filter: blur(', $accCss);

        $this->assertStringContainsString('acc-dashboard-grid', $accIndex);
        $this->assertStringNotContainsString('unpkg.com/@phosphor-icons', $accIndex);
        $this->assertStringNotContainsString('unpkg.com/@phosphor-icons', $accJs);
        $this->assertStringNotContainsString('cdn.jsdelivr.net/npm/@phosphor-icons', $accProcesses);
        $this->assertStringNotContainsString('cdn.jsdelivr.net/npm/@phosphor-icons', $accShow);
        $this->assertStringContainsString('acc-mobile-cards', $accAccess);
        $this->assertStringContainsString('acc-mobile-cards', $accFiscalShow);
        $this->assertStringContainsString('acc-mobile-cards', $accReview);

        $buyerCampo = file_get_contents(resource_path('views/buyer/_campo.blade.php'));
        $buyerDashboard = file_get_contents(resource_path('views/buyer/dashboard.blade.php'));
        $buyerProject = file_get_contents(resource_path('views/buyer/project-show.blade.php'));
        $buyerReqCreate = file_get_contents(resource_path('views/buyer/request-create.blade.php'));
        $buyerReqShow = file_get_contents(resource_path('views/buyer/request-show.blade.php'));
        $buyerReport = file_get_contents(resource_path('views/buyer/report.blade.php'));
        $buyerCheckin = file_get_contents(resource_path('views/buyer/unit-checkin.blade.php'));

        $this->assertStringContainsString('.bp-workspace-grid', $buyerCampo);
        $this->assertStringContainsString('bp-workspace-grid', $buyerDashboard);
        $this->assertStringContainsString('bp-workspace-grid', $buyerReqCreate);
        $this->assertStringContainsString('bp-dist-cards', $buyerProject);
        $this->assertStringContainsString('bp-dist-cards', $buyerReqShow);
        $this->assertStringContainsString('bp-dist-cards', $buyerReport);
        $this->assertStringContainsString('bp-checkin-hero', $buyerCheckin);
    }
}
