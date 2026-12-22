<?php

namespace Tests\Feature;

use App\Enums\DeliveryStatus;
use App\Models\McpClient;
use App\Models\McpGrant;
use App\Models\McpTenantSetting;
use App\Models\McpToken;
use App\Models\ProductionDelivery;
use App\Models\Tenant;
use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

final class McpDailyDeliveryGroupingTest extends TestCase
{
    private Tenant $tenant;

    private User $admin;

    private string $token;

    private int $project1Id;

    private int $project2Id;

    private int $joseId;

    private int $bananaId;

    private int $crecheId;

    private int $escolaId;

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'mcp.enabled' => true,
            'mcp.require_https' => false,
            'mcp.dcr_enabled' => true,
            'mcp.allowed_server_hosts' => [],
            'mcp.allowed_client_hosts' => [],
            'mcp.allowed_origins' => [],
            'mcp.allowed_ips' => [],
            'app.url' => 'https://sgc.example',
            'security.audit_pepper' => 'test-pepper',
        ]);

        foreach ([
            'mcp_ephemeral_links', 'mcp_staged_operations', 'mcp_tokens', 'mcp_grants',
            'mcp_oauth_authorization_codes', 'mcp_member_authorizations',
            'mcp_clients', 'mcp_tenant_settings', 'security_events',
            'activity_log', 'accounting_access_scopes',
            'delivery_distribution_operations', 'production_deliveries',
            'customer_project_fees', 'project_fees',
            'project_associate_product_limits', 'project_associates',
            'project_demands', 'sales_project_customers', 'sales_project_organizations',
            'price_table_items', 'price_tables',
            'global_product_aliases', 'global_products',
            'products', 'associates', 'customers', 'organizations', 'sales_projects',
            'model_has_permissions', 'model_has_roles', 'role_has_permissions',
            'permissions', 'roles', 'tenant_user', 'tenants', 'users',
        ] as $table) {
            Schema::dropIfExists($table);
        }

        $this->createSchema();
        (require database_path('migrations/2026_12_22_000001_create_mcp_server_tables.php'))->up();
        (require database_path('migrations/2026_12_22_000002_enhance_mcp_server_production_features.php'))->up();
        (require database_path('migrations/2026_12_22_000004_create_mcp_ephemeral_links_table.php'))->up();

        $this->seedData();
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function test_auto_create_distribute_daily_grouping_across_calls_and_undo(): void
    {
        // 1. "José entregou 20 kg de banana na Creche" em 2026-12-22
        $resp1 = $this->callTool('prepare_delivery_batch', [
            'expected_tenant_id' => $this->tenant->id,
            'sales_project_id' => $this->project1Id,
            'items' => [[
                'member_query' => 'José',
                'product_query' => 'Banana',
                'quantity' => 20,
                'delivery_date' => '2026-12-22',
                'customer_query' => 'Creche',
            ]],
        ]);
        $this->assertSame('staged_for_confirmation', $resp1->json('result.structuredContent.status'), 'STATUS='.$resp1->getStatusCode().' BODY='.$resp1->getContent());
        $staged1 = $resp1->json('result.structuredContent');

        $this->assertSame('Ativo (padrão)', $staged1['preview']['agrupamento_diario']);
        $this->assertSame('Sim', $staged1['preview']['aprovacao_automatica']);
        $this->assertSame('Criar nova entrega', $staged1['preview']['items'][0]['acao_entrega']);
        $this->assertSame('Creche Mundo Feliz', $staged1['preview']['items'][0]['distribuicoes'][0]['cliente']);

        $commit1 = $this->commit($staged1, $this->project1Id);
        $this->assertSame(1, $commit1['result']['created_count']);
        $this->assertSame(0, $commit1['result']['updated_count']);
        $this->assertCount(1, $commit1['result']['created_distribution_ids']);

        $parentId = $commit1['result']['created_delivery_ids'][0];
        $crecheDistId = $commit1['result']['created_distribution_ids'][0];

        $this->assertDatabaseHas('production_deliveries', [
            'id' => $parentId,
            'parent_delivery_id' => null,
            'quantity' => 20,
            'status' => DeliveryStatus::APPROVED->value,
        ]);
        $this->assertDatabaseHas('production_deliveries', [
            'id' => $crecheDistId,
            'parent_delivery_id' => $parentId,
            'customer_id' => $this->crecheId,
            'quantity' => 20,
        ]);

        // 2. "José entregou 10 kg de banana para a Escola Estadual Carlos da Mota" na MESMA data e projeto
        $staged2 = $this->callTool('prepare_delivery_batch', [
            'expected_tenant_id' => $this->tenant->id,
            'sales_project_id' => $this->project1Id,
            'items' => [[
                'member_query' => 'José',
                'product_query' => 'Banana',
                'quantity' => 10,
                'delivery_date' => '2026-12-22',
                'customer_query' => 'Carlos da Mota',
            ]],
        ])->assertJsonPath('result.structuredContent.status', 'staged_for_confirmation')
            ->json('result.structuredContent');

        $this->assertStringContainsString('de 20 para 30 kg', $staged2['preview']['items'][0]['acao_entrega']);
        $this->assertEquals(30.0, (float) $staged2['preview']['items'][0]['quantidade_total_no_dia']);

        $commit2 = $this->commit($staged2, $this->project1Id);
        $this->assertSame(0, $commit2['result']['created_count']);
        $this->assertSame(1, $commit2['result']['updated_count']);
        $this->assertSame($parentId, $commit2['result']['updated_deliveries'][0]['delivery_id']);
        $this->assertEquals(30.0, (float) $commit2['result']['deliveries'][0]['quantity']);

        $escolaDistId = $commit2['result']['created_distribution_ids'][0];

        // Exactly ONE parent delivery (30 kg) and TWO distributions (20 kg Creche + 10 kg Carlos da Mota)
        $this->assertSame(1, ProductionDelivery::withoutGlobalScopes()
            ->where('tenant_id', $this->tenant->id)
            ->where('sales_project_id', $this->project1Id)
            ->whereNull('parent_delivery_id')
            ->count());
        $this->assertDatabaseHas('production_deliveries', [
            'id' => $parentId,
            'quantity' => 30,
        ]);
        $this->assertDatabaseHas('production_deliveries', [
            'id' => $escolaDistId,
            'parent_delivery_id' => $parentId,
            'customer_id' => $this->escolaId,
            'quantity' => 10,
        ]);

        // 3. Undo the SECOND operation -> cancels 10 kg Escola distribution & restores parent from 30 kg -> 20 kg!
        $undoStaged = $this->callTool('prepare_undo_agent_action', [
            'expected_tenant_id' => $this->tenant->id,
            'target_operation_id' => $commit2['operation_id'],
            'reason' => 'Escola nao recebeu esta entrega hoje',
        ])->assertJsonPath('result.structuredContent.status', 'staged_for_confirmation')
            ->json('result.structuredContent');

        $this->commit($undoStaged, $this->project1Id);

        $this->assertSoftDeleted('production_deliveries', ['id' => $escolaDistId]);
        $this->assertDatabaseHas('production_deliveries', [
            'id' => $parentId,
            'quantity' => 20,
            'status' => DeliveryStatus::APPROVED->value,
        ]);
        $this->assertDatabaseHas('production_deliveries', [
            'id' => $crecheDistId,
            'deleted_at' => null,
            'quantity' => 20,
        ]);
    }

    public function test_same_batch_consolidation_project_isolation_opt_out_and_required_date(): void
    {
        // 1. Missing delivery_date MUST be rejected by schema.
        $this->callTool('prepare_delivery_batch', [
            'expected_tenant_id' => $this->tenant->id,
            'sales_project_id' => $this->project1Id,
            'items' => [[
                'member_query' => 'José',
                'product_query' => 'Banana',
                'quantity' => 15,
                'customer_query' => 'Creche',
            ]],
        ])->assertJsonPath('error.code', -32602);

        // 2. Two items for the SAME producer/product/date inside ONE batch consolidate into 1 delivery + 2 distributions.
        $batchStaged = $this->callTool('prepare_delivery_batch', [
            'expected_tenant_id' => $this->tenant->id,
            'sales_project_id' => $this->project1Id,
            'items' => [
                [
                    'member_query' => 'José',
                    'product_query' => 'Banana',
                    'quantity' => 20,
                    'delivery_date' => '2026-12-23',
                    'customer_query' => 'Creche',
                ],
                [
                    'member_query' => 'José',
                    'product_query' => 'Banana',
                    'quantity' => 10,
                    'delivery_date' => '2026-12-23',
                    'customer_query' => 'Carlos da Mota',
                ],
            ],
        ])->assertJsonPath('result.structuredContent.status', 'staged_for_confirmation')
            ->json('result.structuredContent');

        $this->assertSame(1, $batchStaged['preview']['item_count']);
        $this->assertSame(2, $batchStaged['preview']['total_distribuicoes']);
        $this->assertEquals(30.0, (float) $batchStaged['preview']['items'][0]['quantidade_total_no_dia']);

        $batchCommit = $this->commit($batchStaged, $this->project1Id);
        $this->assertSame(1, $batchCommit['result']['created_count']);
        $this->assertCount(2, $batchCommit['result']['created_distribution_ids']);

        // 3. Explicit opt-out (create_separate_delivery=true) creates a SECOND delivery on the SAME day even within 30s.
        $sepStaged = $this->callTool('prepare_delivery_batch', [
            'expected_tenant_id' => $this->tenant->id,
            'sales_project_id' => $this->project1Id,
            'items' => [[
                'member_query' => 'José',
                'product_query' => 'Banana',
                'quantity' => 5,
                'delivery_date' => '2026-12-23',
                'customer_query' => 'Creche',
                'create_separate_delivery' => true,
            ]],
        ])->assertJsonPath('result.structuredContent.status', 'staged_for_confirmation')
            ->json('result.structuredContent');

        $this->assertStringContainsString('separada', $sepStaged['preview']['items'][0]['acao_entrega']);
        $sepCommit = $this->commit($sepStaged, $this->project1Id);
        $this->assertSame(1, $sepCommit['result']['created_count']);
        $this->assertSame(0, $sepCommit['result']['updated_count']);

        $this->assertSame(2, ProductionDelivery::withoutGlobalScopes()
            ->where('tenant_id', $this->tenant->id)
            ->where('sales_project_id', $this->project1Id)
            ->whereDate('delivery_date', '2026-12-23')
            ->whereNull('parent_delivery_id')
            ->count());

        // 4. Same producer/product/date in ANOTHER project MUST NOT merge with project 1.
        $p2Staged = $this->callTool('prepare_delivery_batch', [
            'expected_tenant_id' => $this->tenant->id,
            'sales_project_id' => $this->project2Id,
            'items' => [[
                'member_query' => 'José',
                'product_query' => 'Banana',
                'quantity' => 12,
                'delivery_date' => '2026-12-23',
                'customer_query' => 'Creche',
            ]],
        ])->assertJsonPath('result.structuredContent.status', 'staged_for_confirmation')
            ->json('result.structuredContent');

        $this->assertSame('Criar nova entrega', $p2Staged['preview']['items'][0]['acao_entrega']);
        $p2Commit = $this->commit($p2Staged, $this->project2Id);
        $this->assertSame(1, $p2Commit['result']['created_count']);
        $this->assertSame(0, $p2Commit['result']['updated_count']);

        $this->assertSame(1, ProductionDelivery::withoutGlobalScopes()
            ->where('tenant_id', $this->tenant->id)
            ->where('sales_project_id', $this->project2Id)
            ->whereNull('parent_delivery_id')
            ->count());
    }

    private function callTool(string $name, array $arguments)
    {
        return $this->postJson('/mcp', [
            'jsonrpc' => '2.0',
            'id' => 1,
            'method' => 'tools/call',
            'params' => ['name' => $name, 'arguments' => $arguments],
        ], ['Authorization' => "Bearer {$this->token}"]);
    }

    private function commit(array $staged, int $projectId): array
    {
        $res = $this->callTool('commit_staged_operation', [
            'expected_tenant_id' => $this->tenant->id,
            'expected_project_id' => $projectId,
            'operation_id' => $staged['operation_id'],
            'confirmation_digest' => $staged['confirmation_digest'],
        ]);
        $this->assertSame('committed', $res->json('result.structuredContent.status'), $res->getContent());

        return $res->json('result.structuredContent');
    }

    private function createSchema(): void
    {
        Schema::create('users', function (Blueprint $t): void {
            $t->id(); $t->string('name'); $t->string('email')->unique(); $t->string('password')->nullable();
            $t->boolean('status')->default(true); $t->string('webauthn_user_handle')->nullable();
            $t->rememberToken(); $t->softDeletes(); $t->timestamps();
        });
        Schema::create('tenants', function (Blueprint $t): void {
            $t->id(); $t->string('name'); $t->string('slug')->unique(); $t->string('timezone')->nullable();
            $t->boolean('active')->default(true); $t->softDeletes(); $t->timestamps();
        });
        Schema::create('tenant_user', function (Blueprint $t): void {
            $t->id(); $t->foreignId('tenant_id'); $t->foreignId('user_id'); $t->boolean('is_admin')->default(false);
            $t->json('roles')->nullable(); $t->boolean('status')->default(true); $t->string('tenant_name')->nullable();
            $t->string('tenant_password')->nullable(); $t->timestamps();
        });
        foreach (['roles', 'permissions'] as $table) {
            Schema::create($table, function (Blueprint $t): void {
                $t->id(); $t->string('name'); $t->string('guard_name'); $t->timestamps();
            });
        }
        Schema::create('role_has_permissions', function (Blueprint $t): void { $t->foreignId('permission_id'); $t->foreignId('role_id'); });
        Schema::create('model_has_roles', function (Blueprint $t): void { $t->foreignId('role_id'); $t->string('model_type'); $t->unsignedBigInteger('model_id'); });
        Schema::create('model_has_permissions', function (Blueprint $t): void { $t->foreignId('permission_id'); $t->string('model_type'); $t->unsignedBigInteger('model_id'); });
        Schema::create('security_events', function (Blueprint $t): void {
            $t->ulid('id')->primary(); $t->string('event_type'); $t->foreignId('tenant_id')->nullable(); $t->foreignId('actor_user_id')->nullable();
            $t->foreignId('target_user_id')->nullable(); $t->foreignId('associate_id')->nullable(); $t->foreignId('invitation_id')->nullable();
            $t->string('result'); $t->string('ip_hash')->nullable(); $t->string('user_agent')->nullable();
            $t->string('correlation_id')->nullable(); $t->json('context')->nullable(); $t->timestamp('created_at')->nullable();
        });
        Schema::create('activity_log', function (Blueprint $t): void {
            $t->id(); $t->string('log_name')->nullable(); $t->text('description'); $t->nullableMorphs('subject');
            $t->string('event')->nullable(); $t->nullableMorphs('causer'); $t->json('properties')->nullable();
            $t->uuid('batch_uuid')->nullable(); $t->foreignId('tenant_id')->nullable(); $t->timestamps();
        });
        Schema::create('organizations', function (Blueprint $t): void {
            $t->id(); $t->foreignId('tenant_id'); $t->string('name'); $t->string('short_name')->nullable();
            $t->boolean('active')->default(true); $t->softDeletes(); $t->timestamps();
        });
        Schema::create('price_tables', function (Blueprint $t): void {
            $t->id(); $t->foreignId('tenant_id'); $t->string('name'); $t->boolean('active')->default(true);
            $t->boolean('is_default')->default(false); $t->date('valid_from')->nullable(); $t->date('valid_until')->nullable();
            $t->timestamp('published_at')->nullable(); $t->softDeletes(); $t->timestamps();
        });
        Schema::create('price_table_items', function (Blueprint $t): void {
            $t->id(); $t->foreignId('tenant_id'); $t->foreignId('price_table_id'); $t->foreignId('product_id');
            $t->decimal('sale_price', 12, 4); $t->decimal('cost_price', 12, 4)->nullable();
            $t->string('unit_snapshot')->nullable(); $t->boolean('active')->default(true); $t->softDeletes(); $t->timestamps();
        });
        Schema::create('customers', function (Blueprint $t): void {
            $t->id(); $t->foreignId('tenant_id'); $t->foreignId('organization_id')->nullable(); $t->foreignId('price_table_id')->nullable();
            $t->string('name'); $t->string('trade_name')->nullable(); $t->boolean('status')->default(true);
            $t->softDeletes(); $t->timestamps();
        });
        Schema::create('associates', function (Blueprint $t): void {
            $t->id(); $t->foreignId('tenant_id'); $t->foreignId('user_id')->nullable(); $t->string('nickname')->nullable();
            $t->string('cpf_cnpj')->nullable(); $t->date('dap_caf_expiry')->nullable(); $t->string('registration_number')->nullable();
            $t->string('member_code')->nullable(); $t->softDeletes(); $t->timestamps();
        });
        Schema::create('global_products', function (Blueprint $t): void {
            $t->id(); $t->string('name'); $t->boolean('active')->default(true); $t->timestamps();
        });
        Schema::create('global_product_aliases', function (Blueprint $t): void {
            $t->id(); $t->foreignId('global_product_id'); $t->string('name'); $t->timestamps();
        });
        Schema::create('products', function (Blueprint $t): void {
            $t->id(); $t->foreignId('tenant_id'); $t->foreignId('global_product_id')->nullable();
            $t->string('name'); $t->string('unit')->default('kg'); $t->decimal('sale_price', 12, 4)->nullable();
            $t->boolean('status')->default(true); $t->softDeletes(); $t->timestamps();
        });
        Schema::create('sales_projects', function (Blueprint $t): void {
            $t->id(); $t->foreignId('tenant_id'); $t->foreignId('customer_id')->nullable(); $t->foreignId('price_table_id')->nullable();
            $t->string('title'); $t->string('type')->default('pnae'); $t->string('status')->default('active');
            $t->integer('reference_year')->default(2026); $t->decimal('total_value', 12, 2)->default(50000);
            $t->decimal('admin_fee_percentage', 5, 2)->default(0); $t->boolean('allow_any_product')->default(false);
            $t->boolean('restrict_participants')->default(false); $t->decimal('max_total_value_per_associate', 12, 2)->nullable();
            $t->softDeletes(); $t->timestamps();
        });
        Schema::create('sales_project_customers', function (Blueprint $t): void {
            $t->id(); $t->foreignId('sales_project_id'); $t->foreignId('customer_id'); $t->text('notes')->nullable(); $t->timestamps();
        });
        Schema::create('sales_project_organizations', function (Blueprint $t): void {
            $t->id(); $t->foreignId('sales_project_id'); $t->foreignId('organization_id');
            $t->boolean('enforce_request_limits')->default(false); $t->text('notes')->nullable(); $t->timestamps();
        });
        Schema::create('project_demands', function (Blueprint $t): void {
            $t->id(); $t->foreignId('tenant_id'); $t->foreignId('sales_project_id'); $t->foreignId('product_id');
            $t->foreignId('customer_id')->nullable(); $t->decimal('target_quantity', 12, 3); $t->decimal('delivered_quantity', 12, 3)->default(0);
            $t->decimal('unit_price', 12, 2)->default(0); $t->softDeletes(); $t->timestamps();
        });
        Schema::create('project_associates', function (Blueprint $t): void {
            $t->id(); $t->foreignId('tenant_id'); $t->foreignId('sales_project_id'); $t->foreignId('associate_id');
            $t->string('status')->default('active'); $t->decimal('financial_limit', 12, 2)->nullable();
            $t->foreignId('created_by')->nullable(); $t->foreignId('updated_by')->nullable(); $t->timestamps();
        });
        Schema::create('project_associate_product_limits', function (Blueprint $t): void {
            $t->id(); $t->foreignId('tenant_id'); $t->foreignId('sales_project_id'); $t->foreignId('associate_id');
            $t->foreignId('product_id'); $t->decimal('max_quantity', 12, 3); $t->decimal('reference_unit_price', 12, 4)->nullable();
            $t->string('status')->default('active'); $t->text('notes')->nullable();
            $t->foreignId('created_by')->nullable(); $t->foreignId('updated_by')->nullable(); $t->timestamps();
        });
        Schema::create('project_fees', function (Blueprint $t): void {
            $t->id(); $t->foreignId('tenant_id'); $t->foreignId('sales_project_id'); $t->string('name');
            $t->string('type')->default('percentage'); $t->string('nature')->default('discount');
            $t->decimal('value', 12, 4)->default(0); $t->boolean('active')->default(true); $t->softDeletes(); $t->timestamps();
        });
        Schema::create('customer_project_fees', function (Blueprint $t): void {
            $t->id(); $t->foreignId('tenant_id'); $t->foreignId('sales_project_id'); $t->string('name');
            $t->string('type')->default('percentage'); $t->string('nature')->default('discount');
            $t->decimal('value', 12, 4)->default(0); $t->boolean('active')->default(true); $t->softDeletes(); $t->timestamps();
        });
        Schema::create('production_deliveries', function (Blueprint $t): void {
            $t->id(); $t->foreignId('tenant_id'); $t->foreignId('sales_project_id'); $t->foreignId('project_demand_id')->nullable();
            $t->foreignId('associate_id'); $t->foreignId('product_id'); $t->foreignId('customer_id')->nullable();
            $t->foreignId('parent_delivery_id')->nullable(); $t->foreignId('billing_receipt_id')->nullable();
            $t->foreignId('associate_receipt_id')->nullable(); $t->date('delivery_date');
            $t->decimal('quantity', 12, 4); $t->decimal('unit_price', 12, 4)->default(0);
            $t->decimal('cost_price_used', 12, 4)->nullable(); $t->decimal('admin_fee_percentage', 8, 4)->default(0);
            $t->decimal('admin_fee_amount', 12, 4)->default(0); $t->decimal('net_value', 12, 4)->default(0);
            $t->foreignId('price_table_id')->nullable(); $t->string('price_source')->nullable();
            $t->string('status')->default('pending'); $t->string('billing_status')->default('unbilled');
            $t->string('quality_grade')->nullable(); $t->text('quality_notes')->nullable(); $t->text('notes')->nullable();
            $t->foreignId('received_by')->nullable(); $t->foreignId('approved_by')->nullable(); $t->timestamp('approved_at')->nullable();
            $t->boolean('paid')->default(false); $t->softDeletes(); $t->timestamps();
        });
        Schema::create('delivery_distribution_operations', function (Blueprint $t): void {
            $t->id(); $t->foreignId('tenant_id'); $t->foreignId('reception_id'); $t->foreignId('user_id');
            $t->string('operation_key', 100); $t->string('payload_hash', 64); $t->json('result'); $t->timestamp('created_at')->nullable();
            $t->unique(['tenant_id', 'operation_key']);
        });
        Schema::create('service_providers', function (Blueprint $t): void {
            $t->id(); $t->foreignId('tenant_id'); $t->foreignId('user_id')->nullable(); $t->string('name');
            $t->string('cpf')->nullable(); $t->boolean('status')->default(true); $t->softDeletes(); $t->timestamps();
        });
    }

    private function seedData(): void
    {
        $this->tenant = Tenant::query()->create(['name' => 'Coop Norte', 'slug' => 'norte', 'active' => true]);
        $this->admin = User::query()->create(['name' => 'Admin Norte', 'email' => 'admin@norte.test', 'status' => true]);
        $joseUser = User::query()->create(['name' => 'José Pereira', 'email' => 'jose@norte.test', 'status' => true]);

        DB::table('tenant_user')->insert([
            ['tenant_id' => $this->tenant->id, 'user_id' => $this->admin->id, 'is_admin' => true, 'roles' => json_encode(['admin']), 'status' => true, 'tenant_name' => 'Admin Norte'],
            ['tenant_id' => $this->tenant->id, 'user_id' => $joseUser->id, 'is_admin' => false, 'roles' => json_encode(['associado']), 'status' => true, 'tenant_name' => 'José Pereira'],
        ]);

        McpTenantSetting::query()->create([
            'tenant_id' => $this->tenant->id,
            'enabled' => true,
            'allowed_agents' => ['meta_muse', 'gemini', 'chatgpt', 'claude'],
            'allowed_scopes' => array_keys((array) config('mcp.scopes', [])),
            'allow_member_self_connect' => false,
        ]);

        $orgId = DB::table('organizations')->insertGetId(['tenant_id' => $this->tenant->id, 'name' => 'Prefeitura Norte', 'short_name' => 'Prefeitura', 'active' => true]);
        $tableId = DB::table('price_tables')->insertGetId(['tenant_id' => $this->tenant->id, 'name' => 'Tabela PNAE', 'active' => true, 'is_default' => true]);
        $this->crecheId = DB::table('customers')->insertGetId([
            'tenant_id' => $this->tenant->id, 'organization_id' => $orgId, 'price_table_id' => $tableId,
            'name' => 'Creche Municipal Mundo Feliz', 'trade_name' => 'Creche Mundo Feliz', 'status' => true,
        ]);
        $this->escolaId = DB::table('customers')->insertGetId([
            'tenant_id' => $this->tenant->id, 'organization_id' => $orgId, 'price_table_id' => $tableId,
            'name' => 'Escola Estadual Carlos da Mota', 'trade_name' => 'Escola Estadual Carlos da Mota', 'status' => true,
        ]);
        $this->joseId = DB::table('associates')->insertGetId([
            'tenant_id' => $this->tenant->id, 'user_id' => $joseUser->id,
            'nickname' => 'José', 'cpf_cnpj' => '333.333.333-33', 'registration_number' => 'J-01',
        ]);
        $this->bananaId = DB::table('products')->insertGetId(['tenant_id' => $this->tenant->id, 'name' => 'Banana Prata', 'unit' => 'kg', 'sale_price' => 6, 'status' => true]);
        DB::table('price_table_items')->insert([
            ['tenant_id' => $this->tenant->id, 'price_table_id' => $tableId, 'product_id' => $this->bananaId, 'sale_price' => 6, 'active' => true],
        ]);

        $this->project1Id = DB::table('sales_projects')->insertGetId([
            'tenant_id' => $this->tenant->id, 'customer_id' => $this->crecheId, 'price_table_id' => $tableId,
            'title' => 'PNAE 2026', 'type' => 'pnae', 'status' => 'active', 'reference_year' => 2026,
        ]);
        $this->project2Id = DB::table('sales_projects')->insertGetId([
            'tenant_id' => $this->tenant->id, 'customer_id' => $this->crecheId, 'price_table_id' => $tableId,
            'title' => 'PAA 2026', 'type' => 'paa', 'status' => 'active', 'reference_year' => 2026,
        ]);
        DB::table('sales_project_customers')->insert([
            ['sales_project_id' => $this->project1Id, 'customer_id' => $this->crecheId],
            ['sales_project_id' => $this->project1Id, 'customer_id' => $this->escolaId],
            ['sales_project_id' => $this->project2Id, 'customer_id' => $this->crecheId],
        ]);
        DB::table('project_associate_product_limits')->insert([
            ['tenant_id' => $this->tenant->id, 'sales_project_id' => $this->project1Id, 'associate_id' => $this->joseId, 'product_id' => $this->bananaId, 'max_quantity' => 500, 'reference_unit_price' => 6, 'status' => 'active'],
            ['tenant_id' => $this->tenant->id, 'sales_project_id' => $this->project2Id, 'associate_id' => $this->joseId, 'product_id' => $this->bananaId, 'max_quantity' => 500, 'reference_unit_price' => 6, 'status' => 'active'],
        ]);

        $client = McpClient::query()->create([
            'client_id' => 'mcp_daily_group', 'name' => 'Meta Muse Test', 'agent_key' => 'meta_muse',
            'redirect_uris' => ['https://muse.meta.ai/cb'], 'is_dynamic' => true, 'is_active' => true,
        ]);
        $scopes = array_keys((array) config('mcp.scopes', []));
        $grant = McpGrant::query()->create([
            'tenant_id' => $this->tenant->id, 'user_id' => $this->admin->id,
            'mcp_client_id' => $client->id, 'agent_key' => 'meta_muse',
            'scopes' => $scopes, 'token_family' => (string) Str::uuid(),
        ]);
        $this->token = 'mcpa_'.bin2hex(random_bytes(32));
        McpToken::query()->create([
            'mcp_grant_id' => $grant->id, 'tenant_id' => $this->tenant->id, 'user_id' => $this->admin->id,
            'token_type' => 'access', 'token_hash' => hash('sha256', $this->token),
            'scopes' => $scopes, 'expires_at' => now()->addHour(),
        ]);
    }
}
