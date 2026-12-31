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
        $this->assertStringContainsString('--app-sidebar-width: 244px;', $layout);
        $this->assertStringContainsString('--app-sidebar-compact-width: 66px;', $layout);
        $this->assertStringContainsString('app-nav-top', $layout);
        $this->assertStringContainsString('app-sidebar-tooltip', $layout);
        $this->assertStringContainsString('data-sidebar-tablet-open', $layout);
        $this->assertStringContainsString('app-nav-collapse-btn', $layout);
        $this->assertStringContainsString('flex-direction: row;', $layout);
        $this->assertStringContainsString('app-sidebar-backdrop', $layout);
        $this->assertStringNotContainsString('id="app-sidebar-toggle"', $layout);
        $this->assertStringContainsString('app-nav-top', $nav);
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
        $appCss = file_get_contents(resource_path('css/app.css'));
        $campoV2 = file_get_contents(resource_path('css/campo-v2.css'));
        $accCss = file_get_contents(resource_path('css/accounting-portal.css'));
        $accIndex = file_get_contents(resource_path('views/accounting/index.blade.php'));
        $accProcesses = file_get_contents(resource_path('views/accounting/processes/index.blade.php'));
        $accShow = file_get_contents(resource_path('views/accounting/processes/show.blade.php'));
        $accAccess = file_get_contents(resource_path('views/accounting/access/index.blade.php'));
        $accFiscalShow = file_get_contents(resource_path('views/accounting/fiscal/show.blade.php'));
        $accReview = file_get_contents(resource_path('views/accounting/program-document-review.blade.php'));
        $accJs = file_get_contents(resource_path('js/accounting-portal.js'));

        $this->assertStringContainsString("@import './campo-v2.css';", $appCss);
        $this->assertStringContainsString('.cx-hero', $campoV2);
        $this->assertStringContainsString('.cx-stats', $campoV2);
        $this->assertStringContainsString('.cx-card', $campoV2);
        $this->assertStringContainsString('.cx-row', $campoV2);
        $this->assertStringContainsString('.cx-tile', $campoV2);
        $this->assertStringNotContainsString('backdrop-filter: blur(', $campoV2);

        foreach (['hero', 'stat-strip', 'stat', 'card', 'row', 'tile', 'callout', 'pill', 'empty'] as $component) {
            $this->assertFileExists(resource_path("views/components/campo/{$component}.blade.php"));
        }

        $this->assertStringContainsString('background: var(--theme-gradient-hero);', $accCss);
        $this->assertStringContainsString('.acc-dashboard-grid', $accCss);
        $this->assertStringContainsString('.acc-mobile-cards', $accCss);
        $this->assertStringNotContainsString('backdrop-filter: blur(', $accCss);
        $this->assertStringNotContainsString('color: var(--acc-muted)', $accCss);
        $this->assertStringContainsString('not(.cx-hero-pill--accent)', $accCss);

        $overlaysCss = file_get_contents(resource_path('css/campo-overlays.css'));
        $this->assertStringContainsString('.campo-modal-btn', $overlaysCss);
        $this->assertStringContainsString('.campo-modal-btn.is-primary', $overlaysCss);
        $this->assertStringContainsString('.campo-modal-summary', $overlaysCss);
        $this->assertStringContainsString('.campo-modal-input', $overlaysCss);
        $this->assertStringContainsString('padding-inline: 0 !important;', $overlaysCss);
        $this->assertStringContainsString('color: var(--theme-on-accent, #102a1f) !important;', $campoV2);

        $this->assertStringContainsString('<x-campo.hero', $accIndex);
        $this->assertStringContainsString('<x-campo.card', $accIndex);
        $this->assertStringContainsString('<x-campo.tile', $accIndex);
        $this->assertStringContainsString('acc-dashboard-grid', $accIndex);
        $this->assertStringNotContainsString('unpkg.com/@phosphor-icons', $accIndex);
        $this->assertStringNotContainsString('unpkg.com/@phosphor-icons', $accJs);
        $this->assertStringNotContainsString('cdn.jsdelivr.net/npm/@phosphor-icons', $accProcesses);
        $this->assertStringNotContainsString('cdn.jsdelivr.net/npm/@phosphor-icons', $accShow);
        $this->assertStringContainsString('<x-campo.hero', $accProcesses);
        $this->assertStringContainsString('<x-campo.hero', $accShow);
        $this->assertStringContainsString('acc-mobile-cards', $accAccess);
        $this->assertStringContainsString('acc-mobile-cards', $accFiscalShow);
        $this->assertStringContainsString('acc-mobile-cards', $accReview);

        $buyerDashboard = file_get_contents(resource_path('views/buyer/dashboard.blade.php'));
        $buyerProjects = file_get_contents(resource_path('views/buyer/projects.blade.php'));
        $buyerProject = file_get_contents(resource_path('views/buyer/project-show.blade.php'));
        $buyerReqCreate = file_get_contents(resource_path('views/buyer/request-create.blade.php'));
        $buyerReqShow = file_get_contents(resource_path('views/buyer/request-show.blade.php'));
        $buyerReport = file_get_contents(resource_path('views/buyer/report.blade.php'));
        $buyerCheckin = file_get_contents(resource_path('views/buyer/unit-checkin.blade.php'));

        $this->assertStringContainsString('<x-campo.hero', $buyerDashboard);
        $this->assertStringContainsString('<x-campo.stat-strip', $buyerDashboard);
        $this->assertStringContainsString('cx-workspace', $buyerDashboard);
        $this->assertStringContainsString('<x-campo.hero', $buyerProjects);
        $this->assertStringContainsString('cx-workspace', $buyerReqCreate);
        $this->assertStringContainsString('cx-mobile-cards', $buyerProject);
        $this->assertStringContainsString('cx-mobile-cards', $buyerReqShow);
        $this->assertStringContainsString('cx-mobile-cards', $buyerReport);
        $this->assertStringContainsString('bp-checkin-hero', $buyerCheckin);

        $producers = file_get_contents(resource_path('views/delivery/project-producers.blade.php'));
        $sheetGestures = file_get_contents(resource_path('js/campo-sheet-gestures.js'));
        $this->assertStringContainsString('<x-campo.hero', $producers);
        $this->assertStringContainsString('campo-overlay is-sheet', $producers);
        $this->assertStringContainsString('SgcOverlayManager', $producers);
        $this->assertStringContainsString('pr-sheet-tabs', $producers);
        $this->assertStringContainsString('pr-card-receipts', $producers);
        $this->assertStringContainsString('pr-mini-table', $producers);
        $this->assertStringContainsString('data-quick-reprint', $producers);
        $this->assertStringContainsString('data-open-tab', $producers);
        $this->assertStringNotContainsString('unpkg.com/@phosphor-icons', $producers);
        $this->assertStringNotContainsString('overlay.style.opacity', $sheetGestures);
    }
}
