<?php

namespace Tests\Unit;

use Tests\TestCase;

class AssociateDashboardAjaxMarkupContractTest extends TestCase
{
    public function test_ajax_refresh_reuses_the_dashboard_styled_markup(): void
    {
        $script = file_get_contents(public_path('js/associate-portal-ajax.js'));

        $view = file_get_contents(resource_path('views/associate/dashboard.blade.php'));
        foreach (['data-member-dashboard-projects', 'data-member-dashboard-deliveries', 'data-member-summary'] as $hook) {
            self::assertStringContainsString($hook, $view);
            self::assertStringContainsString($hook, $script);
        }
        self::assertStringContainsString('class="member-record"', $script);
        self::assertStringContainsString('class="member-record-head"', $script);
    }
}
