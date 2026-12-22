<?php

namespace Tests\Feature;

use App\Filament\Pages\McpIntegrationsPage;
use App\Mcp\Security\McpAccessPolicy;
use App\Models\McpClient;
use App\Models\McpGrant;
use App\Models\McpMemberAuthorization;
use App\Models\McpTenantSetting;
use App\Models\Tenant;
use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

final class McpOAuthAndIsolationTest extends TestCase
{
    private Tenant $tenantA;

    private Tenant $tenantB;

    private User $sharedUser;

    private User $operatorUser;

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'mcp.enabled' => true,
            'app.url' => 'https://sgc.example',
            'security.audit_pepper' => 'test-pepper',
        ]);

        foreach ([
            'mcp_staged_operations', 'mcp_tokens', 'mcp_grants',
            'mcp_oauth_authorization_codes', 'mcp_member_authorizations',
            'mcp_clients', 'mcp_tenant_settings', 'security_events',
            'activity_log', 'service_providers', 'production_deliveries',
            'project_associates', 'project_demands', 'sales_project_customers',
            'sales_project_organizations', 'sales_projects', 'associates',
            'products', 'customers', 'organizations', 'price_tables',
            'model_has_permissions', 'model_has_roles', 'role_has_permissions',
            'permissions', 'roles', 'tenant_user', 'tenants', 'users',
        ] as $table) {
            Schema::dropIfExists($table);
        }

        $this->createBaseSchema();
        (require database_path('migrations/2026_12_22_000001_create_mcp_server_tables.php'))->up();
        (require database_path('migrations/2026_12_22_000002_enhance_mcp_server_production_features.php'))->up();

        $this->seedScenario();
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function test_oauth_discovery_and_dcr_allowlist_supported_ai_agents(): void
    {
        $this->getJson('/.well-known/oauth-protected-resource')
            ->assertOk()
            ->assertJsonPath('authorization_servers.0', url(''))
            ->assertJsonPath('resource', url('/mcp'))
            ->assertJsonPath('resource_name', 'SGC')
            ->assertJsonPath('bearer_methods_supported.0', 'header');

        $this->getJson('/.well-known/oauth-authorization-server')
            ->assertOk()
            ->assertJsonPath('code_challenge_methods_supported.0', 'S256')
            ->assertJsonPath('registration_endpoint', url('/mcp/oauth/register'));

        // Gemini, ChatGPT, Meta Muse, Claude are allowed.
        $this->postJson('/mcp/oauth/register', [
            'client_name' => 'Google Gemini',
            'redirect_uris' => ['https://gemini.google.com/callback'],
        ])->assertCreated()->assertJsonPath('agent_key', 'gemini');

        $this->postJson('/mcp/oauth/register', [
            'client_name' => 'ChatGPT',
            'redirect_uris' => ['https://chatgpt.com/connector_platform_oauth_redirect'],
        ])->assertCreated()->assertJsonPath('agent_key', 'chatgpt');

        $this->postJson('/mcp/oauth/register', [
            'client_name' => 'Meta Muse',
            'redirect_uris' => ['https://muse.meta.ai/oauth/callback'],
        ])->assertCreated()->assertJsonPath('agent_key', 'meta_muse');

        $this->postJson('/mcp/oauth/register', [
            'client_name' => 'Claude',
            'redirect_uris' => ['https://claude.ai/api/mcp/auth_callback'],
        ])->assertCreated()->assertJsonPath('agent_key', 'claude');

        // Untrusted domain and insecure HTTP are rejected.
        $this->postJson('/mcp/oauth/register', [
            'client_name' => 'Evil Agent',
            'redirect_uris' => ['https://evil.example/callback'],
        ])->assertStatus(400)->assertJsonPath('error', 'invalid_redirect_uri');

        $this->postJson('/mcp/oauth/register', [
            'client_name' => 'Insecure',
            'redirect_uris' => ['http://chatgpt.com/callback'],
        ])->assertStatus(400);
    }

    public function test_unauthenticated_mcp_request_returns_rfc_9728_challenge(): void
    {
        $response = $this->postJson('/mcp', ['jsonrpc' => '2.0', 'id' => 1, 'method' => 'ping']);
        $response->assertUnauthorized();
        $header = (string) $response->headers->get('WWW-Authenticate');
        $this->assertStringContainsString('realm="SGC"', $header);
        $this->assertStringContainsString('resource_metadata=', $header);
    }

    public function test_full_oauth_pkce_flow_rotation_and_reuse_detection(): void
    {
        $reg = $this->postJson('/mcp/oauth/register', [
            'client_name' => 'Meta Muse',
            'redirect_uris' => ['https://muse.meta.ai/oauth/callback'],
        ])->assertCreated()->json();

        $verifier = str_repeat('a', 64);
        $challenge = rtrim(strtr(base64_encode(hash('sha256', $verifier, true)), '+/', '-_'), '=');

        $this->actingAs($this->sharedUser)
            ->withSession([
                'tenant_id' => $this->tenantA->id,
                'identity.confirmation' => ['user' => $this->sharedUser->id, 'at' => now()->timestamp, 'activity' => now()->timestamp],
            ])
            ->get('/mcp/oauth/authorize?'.http_build_query([
                'client_id' => $reg['client_id'],
                'redirect_uri' => 'https://muse.meta.ai/oauth/callback',
                'response_type' => 'code',
                'code_challenge' => $challenge,
                'code_challenge_method' => 'S256',
                'state' => 'xyz123',
            ]))
            ->assertOk()
            ->assertSee('Meta Muse')
            ->assertSee('Coop Horizonte');

        $approve = $this->actingAs($this->sharedUser)
            ->withSession([
                'tenant_id' => $this->tenantA->id,
                'identity.confirmation' => ['user' => $this->sharedUser->id, 'at' => now()->timestamp, 'activity' => now()->timestamp],
            ])
            ->post('/mcp/oauth/authorize', [
                'client_id' => $reg['client_id'],
                'redirect_uri' => 'https://muse.meta.ai/oauth/callback',
                'response_type' => 'code',
                'code_challenge' => $challenge,
                'code_challenge_method' => 'S256',
                'state' => 'xyz123',
                'tenant_id' => $this->tenantA->id,
                'scopes' => ['mcp:read', 'mcp:deliveries'],
                'decision' => 'approve',
            ]);

        $approve->assertRedirect();
        parse_str((string) parse_url((string) $approve->headers->get('Location'), PHP_URL_QUERY), $query);
        $this->assertSame('xyz123', $query['state']);
        $this->assertNotEmpty($query['code']);

        // Wrong PKCE verifier must fail.
        $this->post('/mcp/oauth/token', [
            'grant_type' => 'authorization_code',
            'client_id' => $reg['client_id'],
            'code' => $query['code'],
            'redirect_uri' => 'https://muse.meta.ai/oauth/callback',
            'code_verifier' => str_repeat('b', 64),
        ])->assertStatus(400)->assertJsonPath('error', 'invalid_grant');

        // Correct PKCE verifier succeeds.
        $tokens = $this->post('/mcp/oauth/token', [
            'grant_type' => 'authorization_code',
            'client_id' => $reg['client_id'],
            'code' => $query['code'],
            'redirect_uri' => 'https://muse.meta.ai/oauth/callback',
            'code_verifier' => $verifier,
        ])->assertOk()->json();

        $this->assertStringStartsWith('mcpa_', $tokens['access_token']);
        $this->assertStringStartsWith('mcpr_', $tokens['refresh_token']);

        // Code replay fails.
        $this->post('/mcp/oauth/token', [
            'grant_type' => 'authorization_code',
            'client_id' => $reg['client_id'],
            'code' => $query['code'],
            'redirect_uri' => 'https://muse.meta.ai/oauth/callback',
            'code_verifier' => $verifier,
        ])->assertStatus(400);

        // Refresh rotates tokens.
        $rotated = $this->post('/mcp/oauth/token', [
            'grant_type' => 'refresh_token',
            'client_id' => $reg['client_id'],
            'refresh_token' => $tokens['refresh_token'],
        ])->assertOk()->json();

        $this->assertNotSame($tokens['refresh_token'], $rotated['refresh_token']);

        // Reusing the old refresh token revokes the entire grant family!
        $this->post('/mcp/oauth/token', [
            'grant_type' => 'refresh_token',
            'client_id' => $reg['client_id'],
            'refresh_token' => $tokens['refresh_token'],
        ])->assertStatus(400);

        $this->postJson('/mcp', ['jsonrpc' => '2.0', 'id' => 1, 'method' => 'ping'], [
            'Authorization' => 'Bearer '.$rotated['access_token'],
        ])->assertUnauthorized();
    }

    public function test_same_user_is_isolated_by_tenant_and_role_and_pii_is_redacted(): void
    {
        $tokenA = $this->issueDirectToken($this->sharedUser, $this->tenantA, 'gemini', ['mcp:read', 'mcp:deliveries', 'mcp:projects']);
        $tokenB = $this->issueDirectToken($this->sharedUser, $this->tenantB, 'gemini', ['mcp:read', 'mcp:deliveries', 'mcp:projects']);

        // Tenant A (admin) sees only Tenant A projects and can prepare batches/projects.
        $toolsA = collect($this->mcpRpc($tokenA, 'tools/list')->assertOk()->json('result.tools'))->pluck('name');
        $this->assertTrue($toolsA->contains('prepare_delivery_batch'));
        $this->assertTrue($toolsA->contains('prepare_sales_project'));

        $this->mcpRpc($tokenA, 'initialize', ['protocolVersion' => '2025-11-25'])
            ->assertOk()
            ->assertJsonPath('result.serverInfo.name', 'sgc')
            ->assertJsonPath('result.serverInfo.title', 'SGC')
            ->assertJsonPath('result.instructions', fn (string $text) => str_contains($text, 'Coop Horizonte') && str_contains($text, 'SGC'));

        $projectsA = $this->mcpRpc($tokenA, 'tools/call', ['name' => 'list_sales_projects'])->assertOk()->json('result.structuredContent.projects');
        $this->assertCount(1, $projectsA);
        $this->assertSame('PAA Horizonte', $projectsA[0]['title']);

        // Tenant B (associado only) cannot see Tenant A data and has NO write tools.
        $toolsB = collect($this->mcpRpc($tokenB, 'tools/list')->assertOk()->json('result.tools'))->pluck('name');
        $this->assertFalse($toolsB->contains('prepare_delivery_batch'));
        $this->assertFalse($toolsB->contains('prepare_sales_project'));

        $projectsB = $this->mcpRpc($tokenB, 'tools/call', ['name' => 'list_sales_projects'])->assertOk()->json('result.structuredContent.projects');
        $this->assertCount(1, $projectsB);
        $this->assertSame('PNAE Serra', $projectsB[0]['title']);

        // Calling a write tool with Tenant B token is denied.
        $this->mcpRpc($tokenB, 'tools/call', [
            'name' => 'prepare_delivery_batch',
            'arguments' => ['expected_tenant_id' => $this->tenantB->id, 'sales_project_id' => 2, 'items' => []],
        ])->assertOk()->assertJsonPath('result.isError', true);

        // PII never leaks from search_members or list_deliveries (even inside free-text notes).
        $membersResp = $this->mcpRpc($tokenA, 'tools/call', ['name' => 'search_members', 'arguments' => ['query' => 'Zeca']]);
        $membersResp->assertOk()
            ->assertJsonPath('result.structuredContent.members.0.nickname', 'Zeca')
            ->assertDontSee('123.456.789-01')
            ->assertDontSee('12345678901')
            ->assertDontSee('produtor@segredo.test')
            ->assertDontSee('99999-0000')
            ->assertDontSee('pix-secreto')
            ->assertDontSee('DAP12345');

        $deliveriesResp = $this->mcpRpc($tokenA, 'tools/call', ['name' => 'list_deliveries']);
        $deliveriesResp->assertOk()
            ->assertDontSee('123.456.789-01')
            ->assertDontSee('obs@email.test')
            ->assertSee('[DADO PROTEGIDO]')
            ->assertSee('[E-MAIL PROTEGIDO]');

        // Disabling the agent on Tenant A immediately blocks existing tokens.
        McpTenantSetting::query()->where('tenant_id', $this->tenantA->id)->update(['allowed_agents' => ['chatgpt']]);
        $this->mcpRpc($tokenA, 'ping')->assertUnauthorized();
    }

    public function test_only_tenant_admin_can_access_mcp_integrations_page(): void
    {
        session(['tenant_id' => $this->tenantA->id]);
        $this->actingAs($this->sharedUser);
        $this->assertTrue(McpIntegrationsPage::canAccess());

        // Same user is NOT admin in Tenant B.
        session(['tenant_id' => $this->tenantB->id]);
        $this->assertFalse(McpIntegrationsPage::canAccess());

        // Non-admin operator in Tenant A is blocked.
        session(['tenant_id' => $this->tenantA->id]);
        $this->actingAs($this->operatorUser);
        $this->assertFalse(McpIntegrationsPage::canAccess());
    }

    public function test_oauth_authorize_preserves_redirect_after_google_or_yahoo_login_and_blocks_open_redirect(): void
    {
        $reg = $this->postJson('/mcp/oauth/register', [
            'client_name' => 'Meta Muse',
            'redirect_uris' => ['https://muse.meta.ai/oauth/callback'],
        ])->assertCreated()->json();

        $challenge = rtrim(strtr(base64_encode(hash('sha256', str_repeat('z', 64), true)), '+/', '-_'), '=');
        $authorizePath = '/mcp/oauth/authorize?'.http_build_query([
            'client_id' => $reg['client_id'],
            'redirect_uri' => 'https://muse.meta.ai/oauth/callback',
            'response_type' => 'code',
            'code_challenge' => $challenge,
            'code_challenge_method' => 'S256',
            'state' => 'muse123',
        ]);

        // Guest hitting authorize is redirected to /login with intended URL saved.
        $this->get($authorizePath)->assertRedirect(route('login'));

        // Visiting /login persists the MCP pending authorize URL and displays SGC notice.
        $this->get('/login')
            ->assertOk()
            ->assertSee('Conectando ao SGC')
            ->assertDontSee('Entrar com carteirinha');

        $pending = session('mcp.oauth.pending_authorize_url');
        $this->assertIsString($pending);
        $this->assertStringStartsWith('/mcp/oauth/authorize?', $pending);
        $this->assertStringContainsString('state=muse123', $pending);

        // Simulate Google/Yahoo callback: Auth::login($user) happens before pathAfterLogin($user).
        $this->actingAs($this->sharedUser);
        $afterLogin = app(\App\Services\AuthenticationRedirector::class)->pathAfterLogin($this->sharedUser);
        $this->assertSame($pending, $afterLogin);
        $this->assertTrue(\App\Services\IdentityConfirmation::current(request()));

        // Following the returned URL goes straight to consent screen without Passkey interruption.
        $this->get($afterLogin)
            ->assertOk()
            ->assertSee('Conectar Meta Muse ao SGC')
            ->assertSee('Coop Horizonte');

        // Forged external intended URL must be rejected.
        session()->forget(['mcp.oauth.pending_authorize_url']);
        session(['url.intended' => 'https://evil.example/mcp/oauth/authorize?client_id=x&redirect_uri=https://evil.example&response_type=code&code_challenge=abc']);
        $this->assertNull(app(\App\Services\AuthenticationRedirector::class)->safeMcpAuthorizeTarget());
    }

    public function test_consent_screen_shows_only_authorized_organizations_with_per_org_rules(): void
    {
        $tenantC = Tenant::query()->create(['name' => 'Coop Bloqueada', 'slug' => 'bloqueada', 'active' => true]);
        DB::table('tenant_user')->insert([
            ['tenant_id' => $tenantC->id, 'user_id' => $this->sharedUser->id, 'is_admin' => false, 'roles' => json_encode(['associado']), 'status' => true, 'tenant_name' => 'José C'],
        ]);
        // Tenant C allows ONLY gemini (NOT meta_muse).
        McpTenantSetting::query()->create([
            'tenant_id' => $tenantC->id,
            'enabled' => true,
            'allowed_agents' => ['gemini'],
            'allowed_scopes' => array_keys((array) config('mcp.scopes', [])),
            'allow_member_self_connect' => true,
            'allowed_roles' => ['associado'],
        ]);

        // Even if the user has global super_admin role, each org's own MCP rules must apply strictly.
        $superRole = \App\Models\Role::findOrCreate('super_admin', 'web');
        $this->sharedUser->assignRole($superRole);

        $reg = $this->postJson('/mcp/oauth/register', [
            'client_name' => 'Meta Muse',
            'redirect_uris' => ['https://muse.meta.ai/oauth/callback'],
        ])->assertCreated()->json();

        $challenge = rtrim(strtr(base64_encode(hash('sha256', str_repeat('m', 64), true)), '+/', '-_'), '=');
        $this->actingAs($this->sharedUser)
            ->withSession([
                'identity.confirmation' => ['user' => $this->sharedUser->id, 'at' => now()->timestamp, 'activity' => now()->timestamp],
            ])
            ->get('/mcp/oauth/authorize?'.http_build_query([
                'client_id' => $reg['client_id'],
                'redirect_uri' => 'https://muse.meta.ai/oauth/callback',
                'response_type' => 'code',
                'code_challenge' => $challenge,
                'code_challenge_method' => 'S256',
                'state' => 'orgcheck',
            ]))
            ->assertOk()
            ->assertSee('Coop Horizonte (leitura e gravação)')
            ->assertSee('Associação Serra (somente leitura)')
            ->assertDontSee('Coop Bloqueada');
    }

    public function test_mcp_responses_and_instructions_are_friendly_and_hide_member_ids_and_english_flags(): void
    {
        $tokenA = $this->issueDirectToken($this->sharedUser, $this->tenantA, 'meta_muse', ['mcp:read', 'mcp:deliveries', 'mcp:projects']);

        $instructions = (string) $this->mcpRpc($tokenA, 'initialize', ['protocolVersion' => '2025-11-25'])
            ->assertOk()
            ->json('result.instructions');

        $this->assertStringContainsString('NUNCA EXIBA', $instructions);
        $this->assertStringContainsString('ID de membro', $instructions);
        $this->assertStringContainsString('can_write: true', $instructions);
        $this->assertStringContainsString('attention', $instructions);
        $this->assertStringContainsString('Administrador', $instructions);
        $this->assertStringNotContainsString('(ID:', $instructions);
        $this->assertStringNotContainsString('slug:', $instructions);

        $ctxResp = $this->mcpRpc($tokenA, 'tools/call', ['name' => 'get_session_context'])
            ->assertOk();
        $ctx = $ctxResp->json('result.structuredContent');

        $this->assertSame('José Admin Horizonte', $ctx['member']['nome']);
        $this->assertSame(['Administrador'], $ctx['member']['perfis']);
        $this->assertStringContainsString('Consulta e registro', $ctx['member']['acesso']);
        $this->assertContains('Leitura e contexto', $ctx['agent']['areas_liberadas']);
        $this->assertArrayNotHasKey('can_write', $ctx['member']);
        $this->assertArrayNotHasKey('associate_id', $ctx['member']);
        $this->assertArrayNotHasKey('service_provider_id', $ctx['member']);
        $this->assertArrayNotHasKey('user_id', $ctx['member']);
        $this->assertArrayNotHasKey('scopes', $ctx['agent']);
        $this->assertArrayNotHasKey('slug', $ctx['organization']);
        $this->assertSame('Em Execução', $ctx['active_sales_projects'][0]['situacao']);
        $this->assertStringNotContainsString('mcp:read', json_encode($ctx));
        $this->assertNotEmpty($ctx['resumo']);

        $memberResp = $this->mcpRpc($tokenA, 'tools/call', ['name' => 'search_members', 'arguments' => ['query' => 'Zeca']])
            ->assertOk();
        $memberJson = json_encode($memberResp->json('result.structuredContent'));
        $this->assertStringContainsString('Zeca', $memberJson);
        $this->assertStringNotContainsString('associate_id', $memberJson);
        $this->assertStringNotContainsString('member_id', $memberJson);
        $this->assertStringNotContainsString('user_id', $memberJson);

        $deliveryResp = $this->mcpRpc($tokenA, 'tools/call', ['name' => 'list_deliveries'])
            ->assertOk();
        $delivery = $deliveryResp->json('result.structuredContent.deliveries.0');
        $this->assertArrayNotHasKey('associate_id', $delivery);
        $this->assertSame('Aprovada', $delivery['situacao']);
        $this->assertArrayNotHasKey('status', $delivery);

        $summaryResp = $this->mcpRpc($tokenA, 'tools/call', ['name' => 'get_member_delivery_summary', 'arguments' => ['member_query' => 'Zeca']])
            ->assertOk();
        $summary = $summaryResp->json('result.structuredContent');
        $this->assertArrayNotHasKey('associate_id', $summary['member']);
        $this->assertSame('Zeca', $summary['member']['nickname']);
    }

    private function issueDirectToken(User $user, Tenant $tenant, string $agentKey, array $scopes): string
    {
        $client = McpClient::query()->create([
            'client_id' => 'mcp_'.bin2hex(random_bytes(8)),
            'name' => $agentKey,
            'agent_key' => $agentKey,
            'tenant_id' => null,
            'redirect_uris' => ['https://gemini.google.com/callback'],
            'is_dynamic' => true,
            'is_active' => true,
        ]);

        $grant = McpGrant::query()->create([
            'tenant_id' => $tenant->id,
            'user_id' => $user->id,
            'mcp_client_id' => $client->id,
            'agent_key' => $agentKey,
            'scopes' => $scopes,
            'token_family' => (string) \Illuminate\Support\Str::uuid(),
        ]);

        $plain = 'mcpa_'.bin2hex(random_bytes(32));
        DB::table('mcp_tokens')->insert([
            'mcp_grant_id' => $grant->id,
            'tenant_id' => $tenant->id,
            'user_id' => $user->id,
            'token_type' => 'access',
            'token_hash' => hash('sha256', $plain),
            'scopes' => json_encode($scopes),
            'expires_at' => now()->addHour(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return $plain;
    }

    private function mcpRpc(string $token, string $method, array $params = [])
    {
        return $this->postJson('/mcp', [
            'jsonrpc' => '2.0',
            'id' => 1,
            'method' => $method,
            'params' => (object) $params,
        ], ['Authorization' => 'Bearer '.$token]);
    }

    private function createBaseSchema(): void
    {
        Schema::create('users', function (Blueprint $t): void {
            $t->id();
            $t->string('name');
            $t->string('email')->unique();
            $t->string('password')->nullable();
            $t->boolean('status')->default(true);
            $t->string('webauthn_user_handle')->nullable();
            $t->softDeletes();
            $t->timestamps();
        });
        Schema::create('tenants', function (Blueprint $t): void {
            $t->id();
            $t->string('name');
            $t->string('slug')->unique();
            $t->string('timezone')->nullable();
            $t->boolean('active')->default(true);
            $t->softDeletes();
            $t->timestamps();
        });
        Schema::create('tenant_user', function (Blueprint $t): void {
            $t->id();
            $t->foreignId('tenant_id');
            $t->foreignId('user_id');
            $t->boolean('is_admin')->default(false);
            $t->json('roles')->nullable();
            $t->boolean('status')->default(true);
            $t->string('tenant_name')->nullable();
            $t->string('tenant_password')->nullable();
            $t->timestamps();
        });
        Schema::create('roles', function (Blueprint $t): void {
            $t->id();
            $t->string('name');
            $t->string('guard_name');
            $t->timestamps();
        });
        Schema::create('permissions', function (Blueprint $t): void {
            $t->id();
            $t->string('name');
            $t->string('guard_name');
            $t->timestamps();
        });
        Schema::create('role_has_permissions', function (Blueprint $t): void {
            $t->foreignId('permission_id');
            $t->foreignId('role_id');
        });
        Schema::create('model_has_roles', function (Blueprint $t): void {
            $t->foreignId('role_id');
            $t->string('model_type');
            $t->unsignedBigInteger('model_id');
        });
        Schema::create('model_has_permissions', function (Blueprint $t): void {
            $t->foreignId('permission_id');
            $t->string('model_type');
            $t->unsignedBigInteger('model_id');
        });
        Schema::create('security_events', function (Blueprint $t): void {
            $t->ulid('id')->primary();
            $t->string('event_type');
            $t->foreignId('tenant_id')->nullable();
            $t->foreignId('actor_user_id')->nullable();
            $t->foreignId('target_user_id')->nullable();
            $t->foreignId('associate_id')->nullable();
            $t->foreignId('invitation_id')->nullable();
            $t->string('result');
            $t->string('ip_hash')->nullable();
            $t->string('user_agent')->nullable();
            $t->string('correlation_id')->nullable();
            $t->json('context')->nullable();
            $t->timestamp('created_at')->nullable();
        });
        Schema::create('activity_log', function (Blueprint $t): void {
            $t->id();
            $t->string('log_name')->nullable();
            $t->text('description');
            $t->nullableMorphs('subject');
            $t->string('event')->nullable();
            $t->nullableMorphs('causer');
            $t->json('properties')->nullable();
            $t->uuid('batch_uuid')->nullable();
            $t->foreignId('tenant_id')->nullable();
            $t->timestamps();
        });
        Schema::create('associates', function (Blueprint $t): void {
            $t->id();
            $t->foreignId('tenant_id');
            $t->foreignId('user_id')->nullable();
            $t->string('nickname')->nullable();
            $t->string('cpf_cnpj')->nullable();
            $t->string('rg')->nullable();
            $t->string('dap_caf')->nullable();
            $t->date('dap_caf_expiry')->nullable();
            $t->string('phone')->nullable();
            $t->string('pix_key')->nullable();
            $t->string('registration_number')->nullable();
            $t->string('member_code')->nullable();
            $t->softDeletes();
            $t->timestamps();
        });
        Schema::create('service_providers', function (Blueprint $t): void {
            $t->id();
            $t->foreignId('tenant_id');
            $t->foreignId('user_id')->nullable();
            $t->string('name');
            $t->string('cpf')->nullable();
            $t->boolean('status')->default(true);
            $t->timestamps();
        });
        Schema::create('products', function (Blueprint $t): void {
            $t->id();
            $t->foreignId('tenant_id');
            $t->foreignId('global_product_id')->nullable();
            $t->string('name');
            $t->string('unit')->default('kg');
            $t->boolean('status')->default(true);
            $t->softDeletes();
            $t->timestamps();
        });
        Schema::create('sales_projects', function (Blueprint $t): void {
            $t->id();
            $t->foreignId('tenant_id');
            $t->string('title');
            $t->string('code')->nullable();
            $t->string('type')->default('paa');
            $t->string('status')->default('active');
            $t->integer('reference_year')->default(2026);
            $t->date('start_date')->nullable();
            $t->date('end_date')->nullable();
            $t->decimal('total_value', 12, 2)->default(0);
            $t->decimal('admin_fee_percentage', 5, 2)->default(0);
            $t->boolean('allow_any_product')->default(true);
            $t->boolean('restrict_participants')->default(false);
            $t->softDeletes();
            $t->timestamps();
        });
        Schema::create('production_deliveries', function (Blueprint $t): void {
            $t->id();
            $t->foreignId('tenant_id');
            $t->foreignId('sales_project_id');
            $t->foreignId('associate_id');
            $t->foreignId('product_id');
            $t->foreignId('customer_id')->nullable();
            $t->foreignId('parent_delivery_id')->nullable();
            $t->date('delivery_date');
            $t->decimal('quantity', 12, 4);
            $t->decimal('unit_price', 12, 4)->default(0);
            $t->string('status')->default('approved');
            $t->string('quality_grade')->nullable();
            $t->text('notes')->nullable();
            $t->softDeletes();
            $t->timestamps();
        });
        Schema::create('project_associates', function (Blueprint $t): void {
            $t->id();
            $t->foreignId('tenant_id');
            $t->foreignId('sales_project_id');
            $t->foreignId('associate_id');
            $t->string('status')->default('active');
            $t->timestamps();
        });
    }

    private function seedScenario(): void
    {
        $this->tenantA = Tenant::query()->create(['name' => 'Coop Horizonte', 'slug' => 'horizonte', 'active' => true]);
        $this->tenantB = Tenant::query()->create(['name' => 'Associação Serra', 'slug' => 'serra', 'active' => true]);

        $this->sharedUser = User::query()->create(['name' => 'José Compartilhado', 'email' => 'jose@example.test', 'status' => true]);
        $this->operatorUser = User::query()->create(['name' => 'Operador Comum', 'email' => 'op@example.test', 'status' => true]);
        $producerUser = User::query()->create(['name' => 'Produtor Secreto', 'email' => 'produtor@segredo.test', 'status' => true]);

        DB::table('tenant_user')->insert([
            ['tenant_id' => $this->tenantA->id, 'user_id' => $this->sharedUser->id, 'is_admin' => true, 'roles' => json_encode(['admin']), 'status' => true, 'tenant_name' => 'José Admin Horizonte'],
            ['tenant_id' => $this->tenantB->id, 'user_id' => $this->sharedUser->id, 'is_admin' => false, 'roles' => json_encode(['associado']), 'status' => true, 'tenant_name' => 'José Produtor Serra'],
            ['tenant_id' => $this->tenantA->id, 'user_id' => $this->operatorUser->id, 'is_admin' => false, 'roles' => json_encode(['registrador_entregas']), 'status' => true, 'tenant_name' => 'Operador'],
            ['tenant_id' => $this->tenantA->id, 'user_id' => $producerUser->id, 'is_admin' => false, 'roles' => json_encode(['associado']), 'status' => true, 'tenant_name' => 'Produtor Zeca'],
        ]);

        foreach ([$this->tenantA, $this->tenantB] as $tenant) {
            McpTenantSetting::query()->create([
                'tenant_id' => $tenant->id,
                'enabled' => true,
                'allowed_agents' => ['gemini', 'chatgpt', 'meta_muse', 'claude'],
                'allowed_scopes' => array_keys((array) config('mcp.scopes', [])),
                'allow_member_self_connect' => false,
                'allowed_roles' => ['admin', 'associado'],
            ]);
        }

        // Explicitly authorize sharedUser in Tenant B as well (only associado role there).
        McpMemberAuthorization::query()->create([
            'tenant_id' => $this->tenantB->id,
            'user_id' => $this->sharedUser->id,
            'enabled' => true,
            'allow_writes' => false,
        ]);

        $assocId = DB::table('associates')->insertGetId([
            'tenant_id' => $this->tenantA->id,
            'user_id' => $producerUser->id,
            'nickname' => 'Zeca',
            'cpf_cnpj' => '123.456.789-01',
            'rg' => '1234567',
            'dap_caf' => 'DAP12345',
            'phone' => '99999-0000',
            'pix_key' => 'pix-secreto',
            'registration_number' => 'MAT-001',
        ]);

        $prodId = DB::table('products')->insertGetId([
            'tenant_id' => $this->tenantA->id, 'name' => 'Banana Prata', 'unit' => 'kg', 'status' => true,
        ]);

        DB::table('sales_projects')->insert([
            ['id' => 1, 'tenant_id' => $this->tenantA->id, 'title' => 'PAA Horizonte', 'status' => 'active'],
            ['id' => 2, 'tenant_id' => $this->tenantB->id, 'title' => 'PNAE Serra', 'status' => 'active'],
        ]);

        DB::table('production_deliveries')->insert([
            'tenant_id' => $this->tenantA->id,
            'sales_project_id' => 1,
            'associate_id' => $assocId,
            'product_id' => $prodId,
            'delivery_date' => '2026-12-01',
            'quantity' => 50,
            'unit_price' => 5,
            'status' => 'approved',
            'notes' => 'Contato CPF 123.456.789-01 email obs@email.test',
        ]);
    }
}
