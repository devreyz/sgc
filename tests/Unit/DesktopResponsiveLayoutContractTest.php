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

        $this->assertStringNotContainsString('width: min(100%, 1180px);', $buyerCampo);
        $this->assertStringContainsString('var(--app-workspace-max, 1760px)', $buyerCampo);
    }
}
