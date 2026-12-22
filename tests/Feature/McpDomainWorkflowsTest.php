<?php

namespace Tests\Feature;

use App\Enums\CustomerReceiptStatus;
use App\Enums\DeliveryStatus;
use App\Models\McpClient;
use App\Models\McpGrant;
use App\Models\McpTenantSetting;
use App\Models\Tenant;
use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

final class McpDomainWorkflowsTest extends TestCase
{
    private Tenant $tenant;

    private Tenant $otherTenant;

    private User $admin;

    private string $token;

    private int $projectId;

    private int $associateId;

    private int $bananaId;

    private int $laranjaId;

    private int $customerId;

    private int $organizationId;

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
            'activity_log', 'accounting_access_scopes',
            'delivery_conference_sheet_items', 'delivery_conference_sheets',
            'customer_billing_receipt_projects', 'customer_billing_receipts',
            'customer_project_fees', 'project_fees',
            'project_associate_product_limits', 'project_associates',
            'project_demands', 'sales_project_customers', 'sales_project_organizations',
            'price_table_items', 'price_tables',
            'production_deliveries', 'associate_receipts', 'global_product_aliases', 'global_products',
            'products', 'associates', 'customers', 'organizations', 'sales_projects',
            'service_executions', 'service_orders', 'service_provider_services',
            'service_provider_version_rates', 'service_version_fields', 'service_versions',
            'service_providers', 'services', 'assets', 'delivery_distribution_operations', 'service_order_sequences',
            'model_has_permissions', 'model_has_roles', 'role_has_permissions',
            'permissions', 'roles', 'tenant_user', 'tenants', 'users',
        ] as $table) {
            Schema::dropIfExists($table);
        }

        $this->createSchema();
        (require database_path('migrations/2026_12_22_000001_create_mcp_server_tables.php'))->up();
        (require database_path('migrations/2026_12_22_000002_enhance_mcp_server_production_features.php'))->up();

        $this->seedData();
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function test_delivery_batch_requires_exact_tenant_and_commits_cleanly_without_replay(): void
    {
        // Wrong tenant id is rejected.
        $this->callTool('prepare_delivery_batch', [
            'expected_tenant_id' => $this->otherTenant->id,
            'sales_project_id' => $this->projectId,
            'items' => [['member_query' => 'Bia', 'product_query' => 'Banana', 'quantity' => 10, 'delivery_date' => '2026-12-20']],
        ])->assertJsonPath('result.isError', true);

        // Prepare batch using nickname ("Bia") and product query.
        $staged = $this->callTool('prepare_delivery_batch', [
            'expected_tenant_id' => $this->tenant->id,
            'sales_project_id' => $this->projectId,
            'auto_approve' => true,
            'items' => [
                ['member_query' => 'Bia', 'product_query' => 'Banana', 'quantity' => 25, 'delivery_date' => '2026-12-20'],
            ],
        ])->assertJsonPath('result.structuredContent.status', 'staged_for_confirmation')
            ->json('result.structuredContent');

        $this->assertSame($this->projectId, $staged['sales_project_id']);
        $this->assertSame('Coop Vale', $staged['organization']['name']);

        // Commit requires exact expected_project_id.
        $this->callTool('commit_staged_operation', [
            'operation_id' => $staged['operation_id'],
            'confirmation_digest' => $staged['confirmation_digest'],
            'expected_tenant_id' => $this->tenant->id,
            'expected_project_id' => 999,
        ])->assertJsonPath('result.isError', true);

        // Commit succeeds and persists delivery.
        $committed = $this->callTool('commit_staged_operation', [
            'operation_id' => $staged['operation_id'],
            'confirmation_digest' => $staged['confirmation_digest'],
            'expected_tenant_id' => $this->tenant->id,
            'expected_project_id' => $this->projectId,
        ])->assertJsonPath('result.structuredContent.status', 'committed')
            ->json('result.structuredContent');

        $this->assertSame(1, $committed['result']['created_count']);
        $deliveryId = $committed['result']['deliveries'][0]['delivery_id'];
        $this->assertDatabaseHas('production_deliveries', [
            'id' => $deliveryId,
            'tenant_id' => $this->tenant->id,
            'sales_project_id' => $this->projectId,
            'status' => DeliveryStatus::APPROVED->value,
        ]);

        // Replay is blocked.
        $this->callTool('commit_staged_operation', [
            'operation_id' => $staged['operation_id'],
            'confirmation_digest' => $staged['confirmation_digest'],
            'expected_tenant_id' => $this->tenant->id,
            'expected_project_id' => $this->projectId,
        ])->assertJsonPath('result.isError', true);

        // Automatic distribution batch via LotPlanner.
        $distStaged = $this->callTool('prepare_distribution_batch', [
            'expected_tenant_id' => $this->tenant->id,
            'sales_project_id' => $this->projectId,
            'product_id' => $this->bananaId,
            'associate_id' => $this->associateId,
            'destinations' => [['customer_id' => $this->customerId, 'quantity' => 20]],
        ])->assertJsonPath('result.structuredContent.status', 'staged_for_confirmation')
            ->json('result.structuredContent');

        $distCommit = $this->callTool('commit_staged_operation', [
            'operation_id' => $distStaged['operation_id'],
            'confirmation_digest' => $distStaged['confirmation_digest'],
            'expected_tenant_id' => $this->tenant->id,
            'expected_project_id' => $this->projectId,
        ]);
        $this->assertSame(
            'committed',
            $distCommit->json('result.structuredContent.status'),
            'Distribution commit failed: '.$distCommit->getContent()
        );
        $distCommit->assertJsonPath('result.structuredContent.result.created_count', 1);
    }

    public function test_quota_check_suggests_product_substitutions(): void
    {
        $result = $this->callTool('check_member_quotas_and_substitutions', [
            'sales_project_id' => $this->projectId,
            'member_query' => 'Bia',
            'product_id' => $this->bananaId,
            'requested_quantity' => 80, // exceeds 50kg quota
        ])->assertOk()->json('result.structuredContent');

        $this->assertTrue($result['product_check']['quota_exceeded']);
        $this->assertNotEmpty($result['substitute_suggestions']);
        $this->assertSame($this->laranjaId, $result['substitute_suggestions'][0]['product_id']);
    }

    public function test_select_distributions_by_target_weight_and_create_billing_draft(): void
    {
        // Seed 3 unbilled distributions: 800kg (oldest), 700kg (mid), 600kg (newest) + 1 already billed.
        $parent = DB::table('production_deliveries')->insertGetId([
            'tenant_id' => $this->tenant->id, 'sales_project_id' => $this->projectId,
            'associate_id' => $this->associateId, 'product_id' => $this->bananaId,
            'delivery_date' => '2026-11-01', 'quantity' => 3000, 'unit_price' => 0,
            'status' => 'approved', 'created_at' => now(), 'updated_at' => now(),
        ]);

        $d1 = DB::table('production_deliveries')->insertGetId([
            'tenant_id' => $this->tenant->id, 'sales_project_id' => $this->projectId,
            'associate_id' => $this->associateId, 'product_id' => $this->bananaId,
            'customer_id' => $this->customerId, 'parent_delivery_id' => $parent,
            'delivery_date' => '2026-11-01', 'quantity' => 800, 'unit_price' => 5,
            'status' => 'approved', 'billing_status' => 'unbilled', 'created_at' => now(), 'updated_at' => now(),
        ]);
        $d2 = DB::table('production_deliveries')->insertGetId([
            'tenant_id' => $this->tenant->id, 'sales_project_id' => $this->projectId,
            'associate_id' => $this->associateId, 'product_id' => $this->bananaId,
            'customer_id' => $this->customerId, 'parent_delivery_id' => $parent,
            'delivery_date' => '2026-11-05', 'quantity' => 700, 'unit_price' => 5,
            'status' => 'approved', 'billing_status' => 'unbilled', 'created_at' => now(), 'updated_at' => now(),
        ]);
        $d3 = DB::table('production_deliveries')->insertGetId([
            'tenant_id' => $this->tenant->id, 'sales_project_id' => $this->projectId,
            'associate_id' => $this->associateId, 'product_id' => $this->bananaId,
            'customer_id' => $this->customerId, 'parent_delivery_id' => $parent,
            'delivery_date' => '2026-11-10', 'quantity' => 600, 'unit_price' => 5,
            'status' => 'approved', 'billing_status' => 'unbilled', 'created_at' => now(), 'updated_at' => now(),
        ]);
        // Already billed — must be excluded!
        DB::table('production_deliveries')->insert([
            'tenant_id' => $this->tenant->id, 'sales_project_id' => $this->projectId,
            'associate_id' => $this->associateId, 'product_id' => $this->bananaId,
            'customer_id' => $this->customerId, 'parent_delivery_id' => $parent,
            'delivery_date' => '2026-10-20', 'quantity' => 1000, 'unit_price' => 5,
            'status' => 'approved', 'billing_status' => 'billed', 'billing_receipt_id' => 999,
            'created_at' => now(), 'updated_at' => now(),
        ]);

        // Select closest to 2 tons (2000 kg), oldest_first => 800 + 700 + 600 = 2100 kg (closer than 1500 kg).
        $selection = $this->callTool('select_distributions_for_billing', [
            'project_ids' => [$this->projectId],
            'customer_id' => $this->customerId,
            'order' => 'oldest_first',
            'target_weight_kg' => 2000,
            'tolerance_mode' => 'closest',
        ])->assertOk()->json('result.structuredContent');

        $this->assertEqualsCanonicalizing([$d1, $d2, $d3], $selection['selected_distribution_ids']);
        $this->assertEqualsWithDelta(2100.0, $selection['achieved_weight_kg'], 0.01);
        $this->assertEqualsWithDelta(2.1, $selection['achieved_weight_tons'], 0.01);

        // Select at_most 2000 kg, newest_first, filtered by member_queries nickname => 600 + 700 = 1300 kg.
        $newest = $this->callTool('select_distributions_for_billing', [
            'project_ids' => [$this->projectId],
            'customer_id' => $this->customerId,
            'member_queries' => ['Bia'],
            'order' => 'newest_first',
            'target_weight_kg' => 2000,
            'tolerance_mode' => 'at_most',
        ])->assertOk()->json('result.structuredContent');

        $this->assertEqualsCanonicalizing([$d3, $d2], $newest['selected_distribution_ids']);
        $this->assertEqualsWithDelta(1300.0, $newest['achieved_weight_kg'], 0.01);
        $this->assertSame('Mais recentes primeiro', $newest['ordem']);
        $this->assertSame('Bia', $newest['distributions'][0]['producer_nickname']);

        // Verify project data shows unbilled items.
        $verify = $this->callTool('verify_project_data', ['sales_project_id' => $this->projectId])
            ->assertOk()->json('result.structuredContent');
        $this->assertSame(3, $verify['operational_summary']['unbilled_distributions_count']);
        $this->assertEqualsWithDelta(2100.0, $verify['operational_summary']['unbilled_weight_kg'], 0.01);

        // Prepare & commit accounting billing draft.
        $billStaged = $this->callTool('prepare_accounting_billing', [
            'expected_tenant_id' => $this->tenant->id,
            'project_ids' => [$this->projectId],
            'customer_id' => $this->customerId,
            'distribution_ids' => [$d1, $d2, $d3],
        ])->assertJsonPath('result.structuredContent.status', 'staged_for_confirmation')
            ->json('result.structuredContent');

        $billCommit = $this->callTool('commit_staged_operation', [
            'operation_id' => $billStaged['operation_id'],
            'confirmation_digest' => $billStaged['confirmation_digest'],
            'expected_tenant_id' => $this->tenant->id,
            'expected_project_id' => $this->projectId,
        ])->assertJsonPath('result.structuredContent.status', 'committed')
            ->json('result.structuredContent');

        $receiptId = $billCommit['result']['receipt_id'];
        $this->assertDatabaseHas('customer_billing_receipts', [
            'id' => $receiptId,
            'tenant_id' => $this->tenant->id,
            'status' => CustomerReceiptStatus::DRAFT->value,
        ]);

        // Review billing integrity.
        $this->callTool('review_accounting_billing', ['receipt_id' => $receiptId])
            ->assertOk()
            ->assertJsonPath('result.structuredContent.billing.receipt_id', $receiptId)
            ->assertJsonPath('result.structuredContent.integrity.critical_count', 0);
    }

    public function test_conference_sheet_and_service_order_workflows(): void
    {
        $parent = DB::table('production_deliveries')->insertGetId([
            'tenant_id' => $this->tenant->id, 'sales_project_id' => $this->projectId,
            'associate_id' => $this->associateId, 'product_id' => $this->bananaId,
            'delivery_date' => '2026-12-10', 'quantity' => 100, 'unit_price' => 0,
            'status' => 'approved', 'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('production_deliveries')->insert([
            'tenant_id' => $this->tenant->id, 'sales_project_id' => $this->projectId,
            'associate_id' => $this->associateId, 'product_id' => $this->bananaId,
            'customer_id' => $this->customerId, 'parent_delivery_id' => $parent,
            'delivery_date' => '2026-12-10', 'quantity' => 100, 'unit_price' => 5,
            'status' => 'approved', 'created_at' => now(), 'updated_at' => now(),
        ]);

        $confStaged = $this->callTool('prepare_conference_sheet', [
            'expected_tenant_id' => $this->tenant->id,
            'sales_project_id' => $this->projectId,
            'action' => 'create_draft',
            'customer_id' => $this->customerId,
            'period_start' => '2026-12-01',
            'period_end' => '2026-12-31',
        ])->assertJsonPath('result.structuredContent.status', 'staged_for_confirmation')
            ->json('result.structuredContent');

        $confCommit = $this->callTool('commit_staged_operation', [
            'operation_id' => $confStaged['operation_id'],
            'confirmation_digest' => $confStaged['confirmation_digest'],
            'expected_tenant_id' => $this->tenant->id,
            'expected_project_id' => $this->projectId,
        ])->assertJsonPath('result.structuredContent.status', 'committed')
            ->json('result.structuredContent');

        $sheetId = $confCommit['result']['sheet_id'];
        $this->assertDatabaseHas('delivery_conference_sheets', ['id' => $sheetId, 'tenant_id' => $this->tenant->id]);

        // List service catalog and create a service order.
        $catalog = $this->callTool('list_service_catalog')->assertOk()->json('result.structuredContent');
        $versionId = $catalog['services'][0]['current_version_id'];
        $providerId = $catalog['providers'][0]['service_provider_id'];

        $orderStaged = $this->callTool('prepare_service_order', [
            'expected_tenant_id' => $this->tenant->id,
            'action' => 'create',
            'service_version_id' => $versionId,
            'service_provider_id' => $providerId,
            'member_query' => 'Bia',
            'scheduled_at' => '2026-12-28 08:00:00',
            'location' => 'Sítio Verde',
        ])->assertJsonPath('result.structuredContent.status', 'staged_for_confirmation')
            ->json('result.structuredContent');

        $orderCommit = $this->callTool('commit_staged_operation', [
            'operation_id' => $orderStaged['operation_id'],
            'confirmation_digest' => $orderStaged['confirmation_digest'],
            'expected_tenant_id' => $this->tenant->id,
        ])->assertJsonPath('result.structuredContent.status', 'committed')
            ->json('result.structuredContent');

        $this->assertDatabaseHas('service_orders', [
            'id' => $orderCommit['result']['service_order_id'],
            'tenant_id' => $this->tenant->id,
        ]);

        // Listing orders must never leak provider CPF.
        $this->callTool('list_service_orders')
            ->assertOk()
            ->assertDontSee('888.888.888-88');
    }

    public function test_prepare_and_commit_sales_project_creation(): void
    {
        $this->callTool('prepare_sales_project', [
            'expected_tenant_id' => $this->otherTenant->id,
            'title' => 'PNAE Teste Indevido',
            'type' => 'pnae',
        ])->assertJsonPath('result.isError', true);

        $staged = $this->callTool('prepare_sales_project', [
            'expected_tenant_id' => $this->tenant->id,
            'title' => 'PNAE Vale 2027',
            'type' => 'pnae',
            'status' => 'draft',
            'reference_year' => 2027,
            'total_value' => 25000,
            'customer_ids' => [$this->customerId],
        ])->assertJsonPath('result.structuredContent.status', 'staged_for_confirmation')
            ->json('result.structuredContent');

        $committed = $this->callTool('commit_staged_operation', [
            'operation_id' => $staged['operation_id'],
            'confirmation_digest' => $staged['confirmation_digest'],
            'expected_tenant_id' => $this->tenant->id,
        ])->assertJsonPath('result.structuredContent.status', 'committed')
            ->json('result.structuredContent');

        $this->assertDatabaseHas('sales_projects', [
            'id' => $committed['result']['sales_project_id'],
            'tenant_id' => $this->tenant->id,
            'title' => 'PNAE Vale 2027',
            'status' => 'draft',
        ]);
    }

    private function callTool(string $name, array $arguments = [])
    {
        return $this->postJson('/mcp', [
            'jsonrpc' => '2.0',
            'id' => 1,
            'method' => 'tools/call',
            'params' => ['name' => $name, 'arguments' => (object) $arguments],
        ], ['Authorization' => 'Bearer '.$this->token]);
    }

    private function createSchema(): void
    {
        Schema::create('users', function (Blueprint $t): void {
            $t->id(); $t->string('name'); $t->string('email')->unique(); $t->string('password')->nullable();
            $t->boolean('status')->default(true); $t->string('webauthn_user_handle')->nullable(); $t->softDeletes(); $t->timestamps();
        });
        Schema::create('tenants', function (Blueprint $t): void {
            $t->id(); $t->string('name'); $t->string('slug')->unique(); $t->string('timezone')->nullable();
            $t->boolean('active')->default(true); $t->softDeletes(); $t->timestamps();
        });
        Schema::create('tenant_user', function (Blueprint $t): void {
            $t->id(); $t->foreignId('tenant_id'); $t->foreignId('user_id'); $t->boolean('is_admin')->default(false);
            $t->json('roles')->nullable(); $t->boolean('status')->default(true); $t->string('tenant_name')->nullable(); $t->string('tenant_password')->nullable(); $t->timestamps();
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
            $t->decimal('cost_price', 12, 4)->nullable(); $t->boolean('status')->default(true); $t->softDeletes(); $t->timestamps();
        });
        Schema::create('sales_projects', function (Blueprint $t): void {
            $t->id(); $t->foreignId('tenant_id'); $t->foreignId('customer_id')->nullable();
            $t->foreignId('price_table_id')->nullable(); $t->foreignId('contract_price_table_id')->nullable();
            $t->string('title'); $t->string('code')->nullable(); $t->string('type')->default('paa');
            $t->string('status')->default('active'); $t->integer('reference_year')->default(2026);
            $t->string('receipt_numbering_scope')->default('tenant_year');
            $t->string('receipt_project_reference')->nullable(); $t->string('receipt_number_format')->nullable();
            $t->date('start_date')->nullable(); $t->date('end_date')->nullable();
            $t->decimal('total_value', 12, 2)->default(10000); $t->decimal('admin_fee_percentage', 5, 2)->default(0);
            $t->boolean('allow_any_product')->default(false); $t->boolean('restrict_participants')->default(false);
            $t->decimal('max_total_value_per_associate', 12, 2)->nullable(); $t->foreignId('created_by')->nullable();
            $t->text('notes')->nullable(); $t->softDeletes(); $t->timestamps();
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
            $t->string('receipt_column_name')->nullable(); $t->string('type')->default('percentage');
            $t->string('nature')->default('discount'); $t->decimal('value', 12, 4)->default(0);
            $t->boolean('active')->default(true); $t->integer('sort_order')->default(0);
            $t->text('notes')->nullable(); $t->foreignId('created_by')->nullable(); $t->softDeletes(); $t->timestamps();
        });
        Schema::create('customer_project_fees', function (Blueprint $t): void {
            $t->id(); $t->foreignId('tenant_id'); $t->foreignId('sales_project_id'); $t->string('name');
            $t->string('receipt_column_name')->nullable(); $t->string('type')->default('percentage');
            $t->string('nature')->default('discount'); $t->decimal('value', 12, 4)->default(0);
            $t->boolean('active')->default(true); $t->integer('sort_order')->default(0);
            $t->text('notes')->nullable(); $t->foreignId('created_by')->nullable(); $t->softDeletes(); $t->timestamps();
        });
        Schema::create('associate_receipts', function (Blueprint $t): void {
            $t->id(); $t->foreignId('tenant_id'); $t->foreignId('sales_project_id'); $t->foreignId('associate_id');
            $t->json('delivery_ids')->nullable(); $t->softDeletes(); $t->timestamps();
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
        Schema::create('customer_billing_receipts', function (Blueprint $t): void {
            $t->id(); $t->foreignId('tenant_id'); $t->foreignId('sales_project_id');
            $t->foreignId('customer_id')->nullable(); $t->foreignId('organization_id')->nullable();
            $t->integer('receipt_year')->nullable(); $t->integer('receipt_number')->nullable(); $t->string('receipt_label')->nullable();
            $t->integer('tenant_receipt_year')->nullable(); $t->integer('tenant_receipt_number')->nullable();
            $t->integer('project_receipt_year')->nullable(); $t->integer('project_receipt_number')->nullable();
            $t->date('issued_at')->nullable(); $t->date('from_date')->nullable(); $t->date('to_date')->nullable();
            $t->text('notes')->nullable(); $t->json('report_annotations')->nullable();
            $t->string('report_annotations_position')->default('after'); $t->json('delivery_ids')->nullable();
            $t->string('status')->default('draft'); $t->decimal('total_gross', 14, 4)->default(0);
            $t->decimal('total_fees', 14, 4)->default(0); $t->decimal('total_net', 14, 4)->default(0);
            $t->json('fee_snapshot')->nullable(); $t->decimal('amount_paid', 14, 2)->default(0);
            $t->string('operation_key')->nullable(); $t->foreignId('created_by')->nullable(); $t->timestamps();
        });
        Schema::create('customer_billing_receipt_projects', function (Blueprint $t): void {
            $t->id(); $t->foreignId('tenant_id'); $t->foreignId('customer_billing_receipt_id'); $t->foreignId('sales_project_id'); $t->timestamps();
        });
        Schema::create('delivery_conference_sheets', function (Blueprint $t): void {
            $t->id(); $t->foreignId('tenant_id'); $t->foreignId('sales_project_id');
            $t->foreignId('customer_id')->nullable(); $t->foreignId('organization_id')->nullable();
            $t->integer('receipt_year')->nullable(); $t->integer('receipt_number')->nullable(); $t->string('number')->nullable();
            $t->date('period_start'); $t->date('period_end'); $t->string('grouping_mode')->default('customer');
            $t->string('status')->default('draft'); $t->integer('snapshot_version')->nullable();
            $t->json('snapshot')->nullable(); $t->string('snapshot_hash', 64)->nullable();
            $t->timestamp('issued_at')->nullable(); $t->foreignId('issued_by')->nullable();
            $t->timestamp('reviewed_at')->nullable(); $t->foreignId('reviewed_by')->nullable(); $t->text('review_note')->nullable();
            $t->timestamp('invalidated_at')->nullable(); $t->text('invalidation_reason')->nullable();
            $t->integer('revision')->default(1); $t->foreignId('supersedes_id')->nullable();
            $t->foreignId('created_by')->nullable(); $t->timestamps();
        });
        Schema::create('delivery_conference_sheet_items', function (Blueprint $t): void {
            $t->id(); $t->foreignId('delivery_conference_sheet_id'); $t->foreignId('distribution_id'); $t->timestamps();
        });
        Schema::create('services', function (Blueprint $t): void {
            $t->id(); $t->foreignId('tenant_id'); $t->string('name'); $t->boolean('status')->default(true);
            $t->foreignId('current_version_id')->nullable(); $t->softDeletes(); $t->timestamps();
        });
        Schema::create('service_versions', function (Blueprint $t): void {
            $t->id(); $t->foreignId('tenant_id'); $t->foreignId('service_id'); $t->integer('version_number')->default(1);
            $t->string('status')->default('published'); $t->string('unit')->default('hora');
            $t->boolean('members_only')->default(false); $t->boolean('receivable_enabled')->default(true);
            $t->boolean('payable_enabled')->default(false); $t->string('customer_pricing_method')->default('quantity_x_rate');
            $t->string('provider_pricing_method')->default('quantity_x_rate');
            $t->decimal('customer_rate', 12, 4)->default(100); $t->decimal('default_provider_rate', 12, 4)->default(0);
            $t->decimal('provider_percentage', 8, 4)->nullable(); $t->string('review_mode')->default('manual');
            $t->json('execution_config')->nullable(); $t->json('financial_config')->nullable(); $t->timestamps();
        });
        Schema::create('service_version_fields', function (Blueprint $t): void {
            $t->id(); $t->foreignId('tenant_id'); $t->foreignId('service_version_id'); $t->string('key');
            $t->string('label'); $t->string('phase')->default('execution'); $t->string('type')->default('number');
            $t->string('unit')->nullable(); $t->boolean('required')->default(false); $t->timestamps();
        });
        Schema::create('service_providers', function (Blueprint $t): void {
            $t->id(); $t->foreignId('tenant_id'); $t->foreignId('user_id')->nullable(); $t->string('name');
            $t->string('cpf')->nullable(); $t->boolean('status')->default(true); $t->softDeletes(); $t->timestamps();
        });
        Schema::create('service_provider_services', function (Blueprint $t): void {
            $t->id(); $t->foreignId('tenant_id'); $t->foreignId('service_provider_id'); $t->foreignId('service_id');
            $t->boolean('status')->default(true); $t->timestamps();
        });
        Schema::create('service_provider_version_rates', function (Blueprint $t): void {
            $t->id(); $t->foreignId('tenant_id'); $t->foreignId('service_version_id'); $t->foreignId('service_provider_id');
            $t->decimal('rate', 12, 4)->nullable(); $t->decimal('fixed_amount', 12, 4)->nullable();
            $t->decimal('percentage', 8, 4)->nullable(); $t->boolean('active')->default(true); $t->timestamps();
        });
        Schema::create('assets', function (Blueprint $t): void {
            $t->id(); $t->foreignId('tenant_id'); $t->string('name'); $t->softDeletes(); $t->timestamps();
        });
        Schema::create('service_orders', function (Blueprint $t): void {
            $t->id(); $t->foreignId('tenant_id'); $t->string('number')->unique();
            $t->foreignId('service_id'); $t->foreignId('service_version_id');
            $t->foreignId('associate_id')->nullable(); $t->foreignId('service_provider_id')->nullable();
            $t->foreignId('asset_id')->nullable(); $t->dateTime('scheduled_at')->nullable();
            $t->date('scheduled_date')->nullable(); $t->date('execution_date')->nullable();
            $t->string('location')->nullable(); $t->string('unit')->nullable();
            $t->json('order_data')->nullable(); $t->json('beneficiary_snapshot')->nullable();
            $t->json('provider_snapshot')->nullable(); $t->string('operational_status')->default('scheduled');
            $t->string('status')->default('scheduled'); $t->decimal('unit_price', 12, 4)->default(0);
            $t->decimal('total_price', 12, 4)->default(0); $t->decimal('final_price', 12, 4)->default(0);
            $t->foreignId('created_by')->nullable(); $t->softDeletes(); $t->timestamps();
        });
        Schema::create('service_order_sequences', function (Blueprint $t): void {
            $t->id(); $t->foreignId('tenant_id'); $t->integer('year'); $t->integer('last_number')->default(0);
            $t->timestamps(); $t->unique(['tenant_id', 'year']);
        });
        Schema::create('service_executions', function (Blueprint $t): void {
            $t->id(); $t->foreignId('tenant_id'); $t->foreignId('service_order_id'); $t->foreignId('service_version_id');
            $t->foreignId('service_provider_id')->nullable(); $t->foreignId('associate_id')->nullable();
            $t->string('unit')->nullable(); $t->string('status')->default('draft');
            $t->json('catalog_snapshot')->nullable(); $t->json('values')->nullable(); $t->json('derived_values')->nullable();
            $t->decimal('quantity', 12, 4)->nullable(); $t->integer('lock_version')->default(1);
            $t->timestamp('started_at')->nullable(); $t->foreignId('started_by')->nullable();
            $t->timestamp('submitted_at')->nullable(); $t->foreignId('submitted_by')->nullable();
            $t->string('start_operation_key')->nullable(); $t->string('submit_operation_key')->nullable(); $t->timestamps();
        });
    }

    private function seedData(): void
    {
        $this->tenant = Tenant::query()->create(['name' => 'Coop Vale', 'slug' => 'vale', 'active' => true]);
        $this->otherTenant = Tenant::query()->create(['name' => 'Outra Coop', 'slug' => 'outra', 'active' => true]);
        $this->admin = User::query()->create(['name' => 'Admin Vale', 'email' => 'admin@vale.test', 'status' => true]);
        $biaUser = User::query()->create(['name' => 'Beatriz Silva', 'email' => 'bia@vale.test', 'status' => true]);

        DB::table('tenant_user')->insert([
            ['tenant_id' => $this->tenant->id, 'user_id' => $this->admin->id, 'is_admin' => true, 'roles' => json_encode(['admin']), 'status' => true, 'tenant_name' => 'Admin Vale'],
            ['tenant_id' => $this->tenant->id, 'user_id' => $biaUser->id, 'is_admin' => false, 'roles' => json_encode(['associado']), 'status' => true, 'tenant_name' => 'Beatriz Silva'],
        ]);

        McpTenantSetting::query()->create([
            'tenant_id' => $this->tenant->id,
            'enabled' => true,
            'allowed_agents' => ['gemini', 'chatgpt', 'meta_muse', 'claude'],
            'allowed_scopes' => array_keys((array) config('mcp.scopes', [])),
            'allow_member_self_connect' => false,
        ]);

        $this->organizationId = DB::table('organizations')->insertGetId(['tenant_id' => $this->tenant->id, 'name' => 'Prefeitura Vale', 'short_name' => 'Prefeitura', 'active' => true]);
        $tableId = DB::table('price_tables')->insertGetId(['tenant_id' => $this->tenant->id, 'name' => 'Tabela PAA', 'active' => true, 'is_default' => true]);
        $this->customerId = DB::table('customers')->insertGetId([
            'tenant_id' => $this->tenant->id, 'organization_id' => $this->organizationId,
            'price_table_id' => $tableId, 'name' => 'Escola Central', 'trade_name' => 'Escola Central', 'status' => true,
        ]);

        $this->associateId = DB::table('associates')->insertGetId([
            'tenant_id' => $this->tenant->id, 'user_id' => $biaUser->id,
            'nickname' => 'Bia', 'cpf_cnpj' => '555.555.555-55', 'registration_number' => 'A-10',
        ]);

        $this->bananaId = DB::table('products')->insertGetId(['tenant_id' => $this->tenant->id, 'name' => 'Banana Prata', 'unit' => 'kg', 'sale_price' => 5, 'status' => true]);
        $this->laranjaId = DB::table('products')->insertGetId(['tenant_id' => $this->tenant->id, 'name' => 'Laranja Pera', 'unit' => 'kg', 'sale_price' => 4, 'status' => true]);

        DB::table('price_table_items')->insert([
            ['tenant_id' => $this->tenant->id, 'price_table_id' => $tableId, 'product_id' => $this->bananaId, 'sale_price' => 5, 'active' => true],
            ['tenant_id' => $this->tenant->id, 'price_table_id' => $tableId, 'product_id' => $this->laranjaId, 'sale_price' => 4, 'active' => true],
        ]);

        $this->projectId = DB::table('sales_projects')->insertGetId([
            'tenant_id' => $this->tenant->id, 'customer_id' => $this->customerId, 'price_table_id' => $tableId,
            'title' => 'PAA Vale 2026', 'type' => 'paa', 'status' => 'active', 'reference_year' => 2026, 'total_value' => 50000,
        ]);
        DB::table('sales_project_customers')->insert(['sales_project_id' => $this->projectId, 'customer_id' => $this->customerId]);

        DB::table('project_demands')->insert([
            ['tenant_id' => $this->tenant->id, 'sales_project_id' => $this->projectId, 'product_id' => $this->bananaId, 'customer_id' => $this->customerId, 'target_quantity' => 5000, 'unit_price' => 5],
            ['tenant_id' => $this->tenant->id, 'sales_project_id' => $this->projectId, 'product_id' => $this->laranjaId, 'customer_id' => $this->customerId, 'target_quantity' => 5000, 'unit_price' => 4],
        ]);

        DB::table('project_associate_product_limits')->insert([
            ['tenant_id' => $this->tenant->id, 'sales_project_id' => $this->projectId, 'associate_id' => $this->associateId, 'product_id' => $this->bananaId, 'max_quantity' => 50, 'reference_unit_price' => 5, 'status' => 'active'],
            ['tenant_id' => $this->tenant->id, 'sales_project_id' => $this->projectId, 'associate_id' => $this->associateId, 'product_id' => $this->laranjaId, 'max_quantity' => 100, 'reference_unit_price' => 4, 'status' => 'active'],
        ]);

        // Service catalog
        $serviceId = DB::table('services')->insertGetId(['tenant_id' => $this->tenant->id, 'name' => 'Aração', 'status' => true]);
        $versionId = DB::table('service_versions')->insertGetId([
            'tenant_id' => $this->tenant->id, 'service_id' => $serviceId, 'version_number' => 1,
            'status' => 'published', 'unit' => 'hora', 'customer_rate' => 120, 'receivable_enabled' => true,
        ]);
        DB::table('services')->where('id', $serviceId)->update(['current_version_id' => $versionId]);
        $providerId = DB::table('service_providers')->insertGetId([
            'tenant_id' => $this->tenant->id, 'name' => 'Tratorista João', 'cpf' => '888.888.888-88', 'status' => true,
        ]);
        DB::table('service_provider_services')->insert([
            'tenant_id' => $this->tenant->id, 'service_provider_id' => $providerId, 'service_id' => $serviceId, 'status' => true,
        ]);

        // Issue Bearer token for admin
        $client = McpClient::query()->create([
            'client_id' => 'mcp_'.bin2hex(random_bytes(8)), 'name' => 'ChatGPT', 'agent_key' => 'chatgpt',
            'redirect_uris' => ['https://chatgpt.com/callback'], 'is_dynamic' => true, 'is_active' => true,
        ]);
        $grant = McpGrant::query()->create([
            'tenant_id' => $this->tenant->id, 'user_id' => $this->admin->id, 'mcp_client_id' => $client->id,
            'agent_key' => 'chatgpt', 'scopes' => array_keys((array) config('mcp.scopes', [])),
            'token_family' => (string) Str::uuid(),
        ]);
        $this->token = 'mcpa_'.bin2hex(random_bytes(32));
        DB::table('mcp_tokens')->insert([
            'mcp_grant_id' => $grant->id, 'tenant_id' => $this->tenant->id, 'user_id' => $this->admin->id,
            'token_type' => 'access', 'token_hash' => hash('sha256', $this->token),
            'scopes' => json_encode(array_keys((array) config('mcp.scopes', []))),
            'expires_at' => now()->addHour(), 'created_at' => now(), 'updated_at' => now(),
        ]);
    }
}
