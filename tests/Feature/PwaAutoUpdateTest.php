<?php

namespace Tests\Feature;

use App\Models\User;
use App\Support\AppBuildVersion;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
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

    public function test_unconfirmed_administrator_can_reach_app_version_without_423_lock(): void
    {
        foreach (['activity_log', 'model_has_roles', 'model_has_permissions', 'role_has_permissions', 'permissions', 'roles', 'tenant_user', 'tenants', 'users'] as $table) {
            Schema::dropIfExists($table);
        }

        Schema::create('activity_log', function (Blueprint $t) {
            $t->id();
            $t->string('log_name')->nullable();
            $t->text('description');
            $t->nullableMorphs('subject', 'subject');
            $t->string('event')->nullable();
            $t->nullableMorphs('causer', 'causer');
            $t->json('properties')->nullable();
            $t->uuid('batch_uuid')->nullable();
            $t->timestamps();
        });

        Schema::create('users', function (Blueprint $t) {
            $t->id();
            $t->string('name')->nullable();
            $t->string('email')->nullable()->unique();
            $t->string('password')->nullable();
            $t->boolean('status')->default(true);
            $t->string('webauthn_user_handle', 43)->nullable()->unique();
            $t->rememberToken();
            $t->timestamps();
            $t->softDeletes();
        });

        Schema::create('tenants', function (Blueprint $t) {
            $t->id();
            $t->string('name');
            $t->string('slug')->unique();
            $t->boolean('active')->default(true);
            $t->timestamps();
            $t->softDeletes();
        });

        Schema::create('tenant_user', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('tenant_id');
            $t->unsignedBigInteger('user_id');
            $t->boolean('is_admin')->default(false);
            $t->json('roles')->nullable();
            $t->boolean('status')->default(true);
            $t->timestamps();
        });

        Schema::create('roles', function (Blueprint $t) {
            $t->id();
            $t->string('name');
            $t->string('guard_name');
            $t->timestamps();
        });

        Schema::create('permissions', function (Blueprint $t) {
            $t->id();
            $t->string('name');
            $t->string('guard_name');
            $t->timestamps();
        });

        Schema::create('model_has_roles', function (Blueprint $t) {
            $t->unsignedBigInteger('role_id');
            $t->string('model_type');
            $t->unsignedBigInteger('model_id');
        });

        Schema::create('model_has_permissions', function (Blueprint $t) {
            $t->unsignedBigInteger('permission_id');
            $t->string('model_type');
            $t->unsignedBigInteger('model_id');
        });

        Schema::create('role_has_permissions', function (Blueprint $t) {
            $t->unsignedBigInteger('permission_id');
            $t->unsignedBigInteger('role_id');
        });

        $tenantId = DB::table('tenants')->insertGetId([
            'name' => 'Tenant Test',
            'slug' => 'tenant-'.Str::random(6),
            'active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $admin = User::query()->create([
            'name' => 'Admin Teste',
            'email' => 'admin-pwa@example.test',
            'password' => bcrypt('secret'),
            'status' => true,
        ]);

        DB::table('tenant_user')->insert([
            'tenant_id' => $tenantId,
            'user_id' => $admin->id,
            'is_admin' => true,
            'roles' => json_encode(['admin']),
            'status' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $response = $this->actingAs($admin)
            ->withSession(['tenant_id' => $tenantId])
            ->getJson(route('app.version'));

        $response->assertOk()
            ->assertHeaderMissing('X-SGC-Identity-Required')
            ->assertJsonStructure(['version', 'build', 'manifest_hash', 'sw_hash', 'timestamp']);

        $middleware = file_get_contents(app_path('Http/Middleware/ConfirmAppIdentity.php'));
        $appJs = file_get_contents(resource_path('js/app.js'));
        $identityJs = file_get_contents(public_path('assets/identity-passkey.js'));

        $this->assertStringContainsString("'app.version'", $middleware);
        $this->assertStringContainsString("'diagnostics.client'", $middleware);
        $this->assertStringContainsString('isAuthFlowLocation', $appJs);
        $this->assertStringContainsString('identityReloadTriggered', $appJs);
        $this->assertStringContainsString('AUTO_START_COOLDOWN_KEY', $identityJs);
        $this->assertStringContainsString('RATE_LIMIT_UNTIL_KEY', $identityJs);
        $this->assertStringContainsString('TOO_MANY_ATTEMPTS', $identityJs);
    }
}
