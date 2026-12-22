<?php

namespace Tests\Feature;

use App\Enums\CustomerReceiptStatus;
use App\Enums\DeliveryStatus;
use App\Models\McpClient;
use App\Models\McpGrant;
use App\Models\McpOAuthAuthorizationCode;
use App\Models\McpStagedOperation;
use App\Models\McpTenantSetting;
use App\Models\McpToken;
use App\Models\Tenant;
use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

final class McpProductionAndUndoTest extends TestCase
{
    private Tenant $tenant;

    private Tenant $otherTenant;

    private User $admin;

    private string $token;

    private int $projectId;

    private int $associateId;

    private int $bananaId;

    private int $customerId;

    private int $organizationId;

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
        (require database_path('migrations/2026_12_22_000004_create_mcp_ephemeral_links_table.php'))->up();

        $this->seedData();
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function test_undo_delivery_batch_approve_reject_and_distribution_with_guards(): void
    {
        // 1. Prepare and commit a pending delivery batch.
        $stagedDelivery = $this->callTool('prepare_delivery_batch', [
            'expected_tenant_id' => $this->tenant->id,
            'sales_project_id' => $this->projectId,
            'auto_approve' => false,
            'items' => [
                ['member_query' => 'Bia', 'product_query' => 'Banana', 'quantity' => 30, 'delivery_date' => '2026-12-20'],
            ],
        ])->assertJsonPath('result.structuredContent.status', 'staged_for_confirmation')
            ->json('result.structuredContent');

        $deliveryCommit = $this->commit($stagedDelivery, $this->projectId);
        $deliveryId = $deliveryCommit['result']['deliveries'][0]['delivery_id'];
        $deliveryOpId = $deliveryCommit['operation_id'];

        // 2. Approve delivery, then undo approval -> reverts to pending.
        $approveStaged = $this->callTool('prepare_approve_deliveries', [
            'expected_tenant_id' => $this->tenant->id,
            'sales_project_id' => $this->projectId,
            'delivery_ids' => [$deliveryId],
        ])->json('result.structuredContent');
        $approveCommit = $this->commit($approveStaged, $this->projectId);
        $this->assertDatabaseHas('production_deliveries', ['id' => $deliveryId, 'status' => DeliveryStatus::APPROVED->value]);

        $this->undoViaMcp($approveCommit['operation_id'], 'Aprovacao feita por engano', $this->projectId);
        $this->assertDatabaseHas('production_deliveries', ['id' => $deliveryId, 'status' => DeliveryStatus::PENDING->value]);

        // 3. Reject delivery, then undo rejection -> reverts to pending.
        $rejectStaged = $this->callTool('prepare_reject_deliveries', [
            'expected_tenant_id' => $this->tenant->id,
            'sales_project_id' => $this->projectId,
            'delivery_ids' => [$deliveryId],
            'reason' => 'Peso incorreto na pesagem',
        ])->json('result.structuredContent');
        $rejectCommit = $this->commit($rejectStaged, $this->projectId);
        $this->assertDatabaseHas('production_deliveries', ['id' => $deliveryId, 'status' => DeliveryStatus::REJECTED->value]);

        $this->undoViaMcp($rejectCommit['operation_id'], 'Pesagem conferida novamente', $this->projectId);
        $this->assertDatabaseHas('production_deliveries', ['id' => $deliveryId, 'status' => DeliveryStatus::PENDING->value]);

        // 4. Approve again and distribute -> undo delivery creation must now be BLOCKED!
        $approve2 = $this->callTool('prepare_approve_deliveries', [
            'expected_tenant_id' => $this->tenant->id,
            'sales_project_id' => $this->projectId,
            'delivery_ids' => [$deliveryId],
        ])->json('result.structuredContent');
        $this->commit($approve2, $this->projectId);

        $distStaged = $this->callTool('prepare_distribution_batch', [
            'expected_tenant_id' => $this->tenant->id,
            'sales_project_id' => $this->projectId,
            'allocations' => [['delivery_id' => $deliveryId, 'customer_id' => $this->customerId, 'quantity' => 25]],
        ])->json('result.structuredContent');
        $distCommit = $this->commit($distStaged, $this->projectId);
        $distId = $distCommit['result']['created_distribution_ids'][0];

        $this->callTool('prepare_undo_agent_action', [
            'expected_tenant_id' => $this->tenant->id,
            'target_operation_id' => $deliveryOpId,
            'reason' => 'Tentando remover com distribuicao ativa',
        ])->assertJsonPath('result.isError', true);

        // 5. Undo distribution succeeds and frees the parent delivery.
        $this->undoViaMcp($distCommit['operation_id'], 'Distribuicao enviada ao destino errado', $this->projectId);
        $this->assertSoftDeleted('production_deliveries', ['id' => $distId]);

        // 6. Now undoing the original delivery batch succeeds and double-undo is blocked.
        $this->undoViaMcp($deliveryOpId, 'Entrega duplicada removida', $this->projectId);
        $this->assertSoftDeleted('production_deliveries', ['id' => $deliveryId]);

        $this->callTool('prepare_undo_agent_action', [
            'expected_tenant_id' => $this->tenant->id,
            'target_operation_id' => $deliveryOpId,
            'reason' => 'Tentando desfazer duas vezes',
        ])->assertJsonPath('result.isError', true);
    }

    public function test_undo_project_create_update_billing_conference_and_service_order(): void
    {
        // Project create -> undo soft deletes.
        $projCreate = $this->callTool('prepare_sales_project', [
            'expected_tenant_id' => $this->tenant->id,
            'title' => 'Projeto Rascunho Temporario',
            'type' => 'pnae',
            'status' => 'draft',
            'reference_year' => 2027,
        ])->json('result.structuredContent');
        $projCreateCommit = $this->commit($projCreate);
        $newProjectId = $projCreateCommit['result']['sales_project_id'];

        $this->undoViaMcp($projCreateCommit['operation_id'], 'Criado por engano no teste');
        $this->assertSoftDeleted('sales_projects', ['id' => $newProjectId]);

        // Project update -> undo restores previous title and status.
        $projUpdate = $this->callTool('prepare_sales_project', [
            'expected_tenant_id' => $this->tenant->id,
            'sales_project_id' => $this->projectId,
            'title' => 'Titulo Alterado Pelo Agente',
            'total_value' => 99999,
        ])->json('result.structuredContent');
        $projUpdateCommit = $this->commit($projUpdate, $this->projectId);
        $this->assertDatabaseHas('sales_projects', ['id' => $this->projectId, 'title' => 'Titulo Alterado Pelo Agente']);

        $this->undoViaMcp($projUpdateCommit['operation_id'], 'Reverter titulo original', $this->projectId);
        $this->assertDatabaseHas('sales_projects', ['id' => $this->projectId, 'title' => 'PAA Vale 2026']);

        // Conference sheet draft -> undo cancels it.
        $parent = DB::table('production_deliveries')->insertGetId([
            'tenant_id' => $this->tenant->id, 'sales_project_id' => $this->projectId,
            'associate_id' => $this->associateId, 'product_id' => $this->bananaId,
            'delivery_date' => '2026-12-10', 'quantity' => 100, 'unit_price' => 0,
            'status' => 'approved', 'created_at' => now(), 'updated_at' => now(),
        ]);
        $dist = DB::table('production_deliveries')->insertGetId([
            'tenant_id' => $this->tenant->id, 'sales_project_id' => $this->projectId,
            'associate_id' => $this->associateId, 'product_id' => $this->bananaId,
            'customer_id' => $this->customerId, 'parent_delivery_id' => $parent,
            'delivery_date' => '2026-12-10', 'quantity' => 100, 'unit_price' => 5,
            'status' => 'approved', 'billing_status' => 'unbilled', 'created_at' => now(), 'updated_at' => now(),
        ]);

        $confStaged = $this->callTool('prepare_conference_sheet', [
            'expected_tenant_id' => $this->tenant->id,
            'sales_project_id' => $this->projectId,
            'action' => 'create_draft',
            'customer_id' => $this->customerId,
            'period_start' => '2026-12-01',
            'period_end' => '2026-12-31',
        ])->json('result.structuredContent');
        $confCommit = $this->commit($confStaged, $this->projectId);
        $this->undoViaMcp($confCommit['operation_id'], 'Periodo incorreto na conferencia', $this->projectId);
        $this->assertDatabaseHas('delivery_conference_sheets', ['id' => $confCommit['result']['sheet_id'], 'status' => 'cancelled']);

        // Accounting billing draft -> undo discards it and frees distribution.
        $billStaged = $this->callTool('prepare_accounting_billing', [
            'expected_tenant_id' => $this->tenant->id,
            'project_ids' => [$this->projectId],
            'customer_id' => $this->customerId,
            'distribution_ids' => [$dist],
        ])->json('result.structuredContent');
        $billCommit = $this->commit($billStaged, $this->projectId);
        $receiptId = $billCommit['result']['receipt_id'];
        $this->assertDatabaseHas('customer_billing_receipts', ['id' => $receiptId, 'status' => CustomerReceiptStatus::DRAFT->value]);

        $this->undoViaMcp($billCommit['operation_id'], 'Selecionar outro cliente primeiro', $this->projectId);
        $this->assertDatabaseMissing('customer_billing_receipts', ['id' => $receiptId]);

        // Discard billing draft tool works directly as well.
        $billStaged2 = $this->callTool('prepare_accounting_billing', [
            'expected_tenant_id' => $this->tenant->id,
            'project_ids' => [$this->projectId],
            'customer_id' => $this->customerId,
            'distribution_ids' => [$dist],
        ])->json('result.structuredContent');
        $billCommit2 = $this->commit($billStaged2, $this->projectId);
        $discardStaged = $this->callTool('prepare_discard_billing_draft', [
            'expected_tenant_id' => $this->tenant->id,
            'receipt_id' => $billCommit2['result']['receipt_id'],
            'reason' => 'Descarte direto via ferramenta',
        ])->json('result.structuredContent');
        $this->commit($discardStaged, $this->projectId);
        $this->assertDatabaseMissing('customer_billing_receipts', ['id' => $billCommit2['result']['receipt_id']]);

        // Service order create -> undo cancels and soft-deletes.
        $catalog = $this->callTool('list_service_catalog')->json('result.structuredContent');
        $orderStaged = $this->callTool('prepare_service_order', [
            'expected_tenant_id' => $this->tenant->id,
            'action' => 'create',
            'service_version_id' => $catalog['services'][0]['current_version_id'],
            'service_provider_id' => $catalog['providers'][0]['service_provider_id'],
            'member_query' => 'Bia',
            'scheduled_at' => '2026-12-28 08:00:00',
            'location' => 'Sítio Verde',
        ])->json('result.structuredContent');
        $orderCommit = $this->commit($orderStaged);
        $this->undoViaMcp($orderCommit['operation_id'], 'Agendamento duplicado', null);
        $this->assertSoftDeleted('service_orders', ['id' => $orderCommit['result']['service_order_id']]);
    }

    public function test_extended_integrity_checks_and_new_read_tools(): void
    {
        // Duplicate deliveries + quota breach (limit is 50 kg, insert 2 x 40 kg = 80 kg).
        $p1 = DB::table('production_deliveries')->insertGetId([
            'tenant_id' => $this->tenant->id, 'sales_project_id' => $this->projectId,
            'associate_id' => $this->associateId, 'product_id' => $this->bananaId,
            'delivery_date' => '2026-12-10', 'quantity' => 40, 'unit_price' => 0,
            'status' => 'approved', 'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('production_deliveries')->insert([
            'tenant_id' => $this->tenant->id, 'sales_project_id' => $this->projectId,
            'associate_id' => $this->associateId, 'product_id' => $this->bananaId,
            'delivery_date' => '2026-12-10', 'quantity' => 40, 'unit_price' => 0,
            'status' => 'approved', 'created_at' => now(), 'updated_at' => now(),
        ]);
        // Over-distributed parent + zero-priced distribution + billing status mismatch.
        DB::table('production_deliveries')->insert([
            'tenant_id' => $this->tenant->id, 'sales_project_id' => $this->projectId,
            'associate_id' => $this->associateId, 'product_id' => $this->bananaId,
            'customer_id' => $this->customerId, 'parent_delivery_id' => $p1,
            'delivery_date' => '2026-12-10', 'quantity' => 50, 'unit_price' => 0,
            'status' => 'approved', 'billing_status' => 'billed', 'billing_receipt_id' => null,
            'created_at' => now(), 'updated_at' => now(),
        ]);

        $verify = $this->callTool('verify_project_data', ['sales_project_id' => $this->projectId])
            ->assertOk()->json('result.structuredContent');

        $this->assertSame('Exige ação urgente', $verify['situacao_geral']);
        $this->assertArrayNotHasKey('health_status', $verify);
        $this->assertSame(1, $verify['extended_integrity']['counts']['possible_duplicate_groups']);
        $this->assertSame(1, $verify['extended_integrity']['counts']['over_distributed_parents']);
        $this->assertSame(1, $verify['extended_integrity']['counts']['zero_or_invalid_priced_distributions']);
        $this->assertSame(1, $verify['extended_integrity']['counts']['billing_status_mismatches']);
        $this->assertSame(1, $verify['extended_integrity']['counts']['quota_breaches']);
        $this->assertSame('Beatriz Silva', $verify['extended_integrity']['possible_duplicate_deliveries'][0]['membro']);
        $this->assertSame('Bia', $verify['extended_integrity']['possible_duplicate_deliveries'][0]['apelido']);
        $this->assertArrayNotHasKey('associate_id', $verify['extended_integrity']['possible_duplicate_deliveries'][0]);
        $this->assertSame('Beatriz Silva', $verify['extended_integrity']['quota_breaches'][0]['membro']);
        $this->assertArrayNotHasKey('associate_id', $verify['extended_integrity']['quota_breaches'][0]);
        $this->assertStringNotContainsString('associate_id', json_encode($verify));
        $this->assertStringNotContainsString('billed_without_receipt_id', json_encode($verify));

        // verify_project_data also accepts member_query (nickname) without needing associate_id.
        $verifyByNick = $this->callTool('verify_project_data', [
            'sales_project_id' => $this->projectId,
            'member_query' => 'Bia',
        ])->assertOk()->json('result.structuredContent');
        $this->assertSame('Exige ação urgente', $verifyByNick['situacao_geral']);

        $health = $this->callTool('verify_tenant_health')->assertOk()->json('result.structuredContent');
        $this->assertSame('Coop Vale', $health['organization']['name']);
        $this->assertSame(1, $health['active_projects_count']);
        $this->assertSame('Tudo em ordem', $health['situacao_geral']);
        $this->assertArrayNotHasKey('health_status', $health);
        $this->assertArrayHasKey('Em Execução', $health['projetos_por_situacao']);
        $this->assertNotEmpty($health['resumo']);

        $overview = $this->callTool('get_organization_overview')->assertOk()->json('result.structuredContent');
        $this->assertSame(1, $overview['counts']['active_sales_projects']);
        $this->assertArrayHasKey('security', $overview);
        $this->assertArrayNotHasKey('dcr_enabled', $overview['security']);
        $this->assertNotEmpty($overview['resumo']);

        $dists = $this->callTool('list_distributions', ['sales_project_id' => $this->projectId])
            ->assertOk()->json('result.structuredContent');
        $this->assertSame(1, $dists['count']);
        $this->assertEqualsWithDelta(50.0, $dists['totals']['total_weight_kg'], 0.01);
        $this->assertSame('Bia', $dists['distributions'][0]['producer_nickname']);
        $this->assertSame('Aprovada', $dists['distributions'][0]['situacao']);
        $this->assertSame('Faturado', $dists['distributions'][0]['situacao_faturamento']);

        $summary = $this->callTool('get_member_delivery_summary', [
            'sales_project_id' => $this->projectId,
            'member_query' => 'Bia',
        ])->assertOk()->json('result.structuredContent');
        $this->assertEqualsWithDelta(80.0, $summary['totals']['delivered_quantity'], 0.01);
        $this->assertEqualsWithDelta(50.0, $summary['totals']['distributed_quantity'], 0.01);
        $this->assertArrayNotHasKey('associate_id', $summary['member']);
    }

    public function test_authorized_servers_allowlist_and_security_headers(): void
    {
        // Security headers are always present.
        $resp = $this->callTool('get_session_context')->assertOk();
        $this->assertSame('nosniff', $resp->headers->get('X-Content-Type-Options'));
        $this->assertSame('no-referrer', $resp->headers->get('Referrer-Policy'));
        $this->assertStringContainsString('no-store', (string) $resp->headers->get('Cache-Control'));

        // Global allowed client host registers as authorized_server.
        config(['mcp.allowed_client_hosts' => ['agente.minhacoop.com.br', '*.parceiro.coop.br']]);
        $dcr = $this->postJson('/mcp/oauth/register', [
            'client_name' => 'Gateway Corporativo',
            'redirect_uris' => ['https://agente.minhacoop.com.br/oauth/cb'],
        ])->assertCreated()->json();
        $this->assertSame('authorized_server', $dcr['agent_key']);

        // Unauthorized host is blocked.
        $this->postJson('/mcp/oauth/register', [
            'client_name' => 'Invasor',
            'redirect_uris' => ['https://evil.example/cb'],
        ])->assertStatus(400);

        // Tenant-specific allowlisted host only works for that tenant, never for another tenant.
        McpTenantSetting::query()->where('tenant_id', $this->tenant->id)->update([
            'allowed_agents' => ['gemini', 'authorized_server'],
            'allowed_server_hosts' => ['bot.cooperativavale.org.br'],
        ]);
        McpTenantSetting::query()->create([
            'tenant_id' => $this->otherTenant->id,
            'enabled' => true,
            'allowed_agents' => ['authorized_server'],
            'allowed_server_hosts' => [],
            'allowed_scopes' => array_keys((array) config('mcp.scopes', [])),
            'allow_member_self_connect' => false,
        ]);

        $tenantClient = McpClient::query()->create([
            'client_id' => 'mcp_tenant_only_server',
            'name' => 'Bot Vale',
            'agent_key' => 'authorized_server',
            'redirect_uris' => ['https://bot.cooperativavale.org.br/cb'],
            'is_dynamic' => true,
            'is_active' => true,
        ]);
        $policy = app(\App\Mcp\Security\McpAccessPolicy::class);
        $this->assertTrue($policy->isAgentAllowedForTenant(McpTenantSetting::query()->where('tenant_id', $this->tenant->id)->first(), $tenantClient));
        $this->assertFalse($policy->isAgentAllowedForTenant(McpTenantSetting::query()->where('tenant_id', $this->otherTenant->id)->first(), $tenantClient));

        // Server Host allowlist blocks non-matching host.
        config(['mcp.allowed_server_hosts' => ['oficial.sinorb.com.br']]);
        $this->withServerVariables(['HTTP_HOST' => 'falso.outrosite.com'])
            ->postJson('/mcp', ['jsonrpc' => '2.0', 'id' => 1, 'method' => 'ping'], ['Authorization' => 'Bearer '.$this->token])
            ->assertForbidden()
            ->assertJsonPath('error', 'server_host_not_allowed');
        config(['mcp.allowed_server_hosts' => []]);

        // IP allowlist blocks unauthorized IP.
        config(['mcp.allowed_ips' => ['203.0.113.0/24']]);
        $this->postJson('/mcp', ['jsonrpc' => '2.0', 'id' => 1, 'method' => 'ping'], ['Authorization' => 'Bearer '.$this->token])
            ->assertForbidden()
            ->assertJsonPath('error', 'ip_not_allowed');
        config(['mcp.allowed_ips' => []]);

        // Origin allowlist blocks unknown origin.
        $this->postJson('/mcp', ['jsonrpc' => '2.0', 'id' => 1, 'method' => 'ping'], [
            'Authorization' => 'Bearer '.$this->token,
            'Origin' => 'https://site-malicioso.exemplo',
        ])->assertForbidden()->assertJsonPath('error', 'origin_not_allowed');

        // DCR toggle disables dynamic registration cleanly.
        config(['mcp.dcr_enabled' => false]);
        $this->postJson('/mcp/oauth/register', [
            'client_name' => 'Google Gemini',
            'redirect_uris' => ['https://gemini.google.com/oauth/cb'],
        ])->assertForbidden()->assertJsonPath('error', 'registration_disabled');
    }

    public function test_mcp_doctor_and_prune_commands(): void
    {
        $exit = Artisan::call('mcp:doctor', ['--json' => true]);
        $this->assertSame(0, $exit);
        $report = json_decode(Artisan::output(), true, 512, JSON_THROW_ON_ERROR);
        $this->assertTrue($report['ok']);

        // Seed expired pending op, committed op, old auth code, and old revoked token.
        $grantId = McpGrant::query()->value('id');
        McpStagedOperation::query()->create([
            'public_id' => (string) Str::uuid(), 'tenant_id' => $this->tenant->id, 'user_id' => $this->admin->id,
            'mcp_grant_id' => $grantId, 'operation_type' => 'delivery.batch_create',
            'confirmation_digest' => str_repeat('a', 64), 'payload' => [], 'preview' => [],
            'status' => 'pending', 'expires_at' => now()->subHour(),
        ]);
        $committedOp = McpStagedOperation::query()->create([
            'public_id' => (string) Str::uuid(), 'tenant_id' => $this->tenant->id, 'user_id' => $this->admin->id,
            'mcp_grant_id' => $grantId, 'operation_type' => 'delivery.batch_create',
            'confirmation_digest' => str_repeat('b', 64), 'payload' => [], 'preview' => [],
            'status' => 'committed', 'expires_at' => now()->subDays(60), 'committed_at' => now()->subDays(60),
        ]);
        McpOAuthAuthorizationCode::query()->create([
            'code_hash' => hash('sha256', 'old-code'), 'mcp_client_id' => McpClient::query()->value('id'),
            'tenant_id' => $this->tenant->id, 'user_id' => $this->admin->id,
            'redirect_uri' => 'https://gemini.google.com/cb', 'code_challenge' => str_repeat('x', 43),
            'code_challenge_method' => 'S256', 'scopes' => ['mcp:read'], 'expires_at' => now()->subDays(3),
        ]);
        McpToken::query()->create([
            'mcp_grant_id' => $grantId, 'tenant_id' => $this->tenant->id, 'user_id' => $this->admin->id,
            'token_type' => 'access', 'token_hash' => hash('sha256', 'old-token'),
            'scopes' => ['mcp:read'], 'expires_at' => now()->subDays(45),
        ]);

        $pruneExit = Artisan::call('mcp:prune', ['--days' => 30]);
        $this->assertSame(0, $pruneExit);
        $summary = json_decode(Artisan::output(), true, 512, JSON_THROW_ON_ERROR);
        $this->assertSame(1, $summary['marked_pending_expired']);
        $this->assertSame(1, $summary['deleted_auth_codes']);
        $this->assertSame(1, $summary['deleted_tokens']);
        // Committed operations MUST be preserved!
        $this->assertDatabaseHas('mcp_staged_operations', ['id' => $committedOp->id, 'status' => 'committed']);
    }

    private function commit(array $staged, ?int $projectId = null): array
    {
        $args = [
            'operation_id' => $staged['operation_id'],
            'confirmation_digest' => $staged['confirmation_digest'],
            'expected_tenant_id' => $this->tenant->id,
        ];
        if ($projectId !== null) {
            $args['expected_project_id'] = $projectId;
        }
        $resp = $this->callTool('commit_staged_operation', $args);
        $this->assertSame('committed', $resp->json('result.structuredContent.status'), 'Commit failed: '.$resp->getContent());

        return $resp->json('result.structuredContent');
    }

    private function undoViaMcp(string $targetOperationId, string $reason, ?int $projectId = null): array
    {
        $stagedResp = $this->callTool('prepare_undo_agent_action', [
            'expected_tenant_id' => $this->tenant->id,
            'target_operation_id' => $targetOperationId,
            'reason' => $reason,
        ]);
        $this->assertSame('staged_for_confirmation', $stagedResp->json('result.structuredContent.status'), 'Undo stage failed: '.$stagedResp->getContent());

        return $this->commit($stagedResp->json('result.structuredContent'), $projectId);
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
            'allowed_agents' => ['gemini', 'chatgpt', 'meta_muse', 'claude', 'authorized_server'],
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

        DB::table('price_table_items')->insert([
            ['tenant_id' => $this->tenant->id, 'price_table_id' => $tableId, 'product_id' => $this->bananaId, 'sale_price' => 5, 'active' => true],
        ]);
        $this->projectId = DB::table('sales_projects')->insertGetId([
            'tenant_id' => $this->tenant->id, 'customer_id' => $this->customerId, 'price_table_id' => $tableId,
            'title' => 'PAA Vale 2026', 'type' => 'paa', 'status' => 'active', 'reference_year' => 2026, 'total_value' => 50000,
        ]);
        DB::table('sales_project_customers')->insert(['sales_project_id' => $this->projectId, 'customer_id' => $this->customerId]);
        DB::table('project_associate_product_limits')->insert([
            ['tenant_id' => $this->tenant->id, 'sales_project_id' => $this->projectId, 'associate_id' => $this->associateId, 'product_id' => $this->bananaId, 'max_quantity' => 50, 'reference_unit_price' => 5, 'status' => 'active'],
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

        $client = McpClient::query()->create([
            'client_id' => 'mcp_prod_test', 'name' => 'Gemini Test', 'agent_key' => 'gemini',
            'redirect_uris' => ['https://gemini.google.com/cb'], 'is_dynamic' => true, 'is_active' => true,
        ]);
        $grant = McpGrant::query()->create([
            'tenant_id' => $this->tenant->id, 'user_id' => $this->admin->id,
            'mcp_client_id' => $client->id, 'agent_key' => 'gemini',
            'scopes' => array_keys((array) config('mcp.scopes', [])),
            'token_family' => (string) Str::uuid(),
        ]);
        $this->token = 'mcpa_'.bin2hex(random_bytes(32));
        McpToken::query()->create([
            'mcp_grant_id' => $grant->id, 'tenant_id' => $this->tenant->id, 'user_id' => $this->admin->id,
            'token_type' => 'access', 'token_hash' => hash('sha256', $this->token),
            'scopes' => array_keys((array) config('mcp.scopes', [])),
            'expires_at' => now()->addHour(),
        ]);
    }
}
