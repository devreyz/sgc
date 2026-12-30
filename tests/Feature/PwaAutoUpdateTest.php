<?php

namespace Tests\Feature;

use App\Support\AppBuildVersion;
use Tests\TestCase;

class PwaAutoUpdateTest extends TestCase
{
    public function test_version_endpoint_returns_build_fingerprint_with_no_store_headers(): void
    {
        AppBuildVersion::flushMemo();

        $response = $this->getJson(route('app.version'));

        $response->assertOk()
            ->assertJsonStructure([
                'version',
                'build',
                'manifest_hash',
                'sw_hash',
                'timestamp',
            ]);

        $payload = $response->json();
        $this->assertNotEmpty($payload['build']);
        $this->assertSame(AppBuildVersion::current(), $payload['build']);
        $this->assertStringContainsString($payload['version'], $payload['build']);

        $cacheControl = (string) $response->headers->get('Cache-Control');
        $this->assertStringContainsString('no-store', $cacheControl);
        $this->assertStringContainsString('no-cache', $cacheControl);
        $this->assertSame('nosniff', $response->headers->get('X-Content-Type-Options'));
    }

    public function test_service_worker_supports_immediate_update_and_bypasses_version_cache(): void
    {
        $sw = file_get_contents(public_path('sw.js'));

        $this->assertStringContainsString("url.pathname === '/app/version'", $sw);
        $this->assertStringContainsString("cache: 'no-store'", $sw);
        $this->assertStringContainsString('SGC_SKIP_WAITING', $sw);
        $this->assertStringContainsString('SGC_PURGE_STATIC_CACHES', $sw);
        $this->assertStringContainsString('SGC_SW_ACTIVATED', $sw);
        $this->assertStringContainsString('purgeStaticCaches', $sw);
    }

    public function test_layouts_and_app_entry_expose_build_fingerprint_and_auto_updater(): void
    {
        $campoLayout = file_get_contents(resource_path('views/layouts/campo.blade.php'));
        $securityLayout = file_get_contents(resource_path('views/layouts/security-public.blade.php'));
        $appJs = file_get_contents(resource_path('js/app.js'));
        $updaterJs = file_get_contents(resource_path('js/pwa-auto-update.js'));

        $this->assertStringContainsString('<meta name="app-build"', $campoLayout);
        $this->assertStringContainsString("'versionUrl' => route('app.version')", $campoLayout);
        $this->assertStringContainsString("'buildId' => \$sgcBuildId", $campoLayout);
        $this->assertStringContainsString('<meta name="app-build"', $securityLayout);
        $this->assertStringContainsString('import "./pwa-auto-update";', $appJs);
        $this->assertStringContainsString('import "../css/pwa-auto-update.css";', $appJs);
        $this->assertStringContainsString('vite:preloadError', $updaterJs);
        $this->assertStringContainsString('BroadcastChannel', $updaterJs);
        $this->assertStringContainsString('data-sgc-dirty', $updaterJs);
    }
}
