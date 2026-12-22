<?php

namespace Tests\Feature;

use App\Enums\DeliveryStatus;
use App\Mcp\OAuth\McpOAuthService;
use App\Mcp\Security\McpSanitizer;
use App\Models\McpClient;
use App\Models\McpEphemeralLink;
use App\Models\McpGrant;
use App\Models\McpTenantSetting;
use App\Models\McpToken;
use App\Models\ServiceOrder;
use App\Models\Tenant;
use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

final class McpReportsServicesAndSecurityTest extends TestCase
{
    private Tenant $tenant;

    private User $admin;

    private User $providerUser;

    private User $associateUser;

    private McpGrant $adminGrant;

    private McpGrant $providerGrant;

    private McpGrant $associateGrant;

    private string $adminToken;

    private string $providerToken;

    private string $associateToken;

    private int $projectId;

    private int $manoelId;

    private int $biaId;

    private int $productId;

    private int $customerId;

    private int $serviceId;

    private int $versionId;

    private int $providerId;

    private int $otherProviderId;

    private int $assetId;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('local');

        config([
            'mcp.enabled' => true,
            'mcp.require_https' => false,
            'mcp.dcr_enabled' => true,
            'mcp.allowed_server_hosts' => [],
            'mcp.allowed_client_hosts' => [],
            'mcp.allowed_origins' => [],
            'mcp.allowed_ips' => [],
            'mcp.ephemeral_download_max_uses' => 2,
            'mcp.max_pending_staged_per_grant' => 5,
            'mcp.write_rate_limit_per_minute' => 60,
            'app.url' => 'https://sgc.example',
            'security.audit_pepper' => 'test-pepper',
        ]);

        foreach ([
            'mcp_ephemeral_links', 'mcp_staged_operations', 'mcp_tokens', 'mcp_grants',
            'mcp_oauth_authorization_codes', 'mcp_member_authorizations',
            'mcp_clients', 'mcp_tenant_settings', 'security_events',
            'activity_log', 'accounting_access_scopes',
            'tenant_cloud_storage_connections', 'cloud_documents', 'documents',
            'service_obligation_adjustments', 'service_payment_allocations', 'service_payment_events',
            'service_payout_request_items', 'service_payout_requests',
            'service_payment_plan_obligations', 'service_payment_plans',
            'service_obligations', 'service_composition_lines',
            'service_execution_evidences', 'service_execution_resources',
            'service_executions', 'service_orders', 'service_order_sequences',
            'service_provider_services', 'service_provider_version_rates',
            'service_version_fields', 'service_versions', 'service_providers', 'services',
            'expenses', 'chart_accounts', 'assets',
            'delivery_conference_sheet_items', 'delivery_conference_sheets',
            'customer_billing_receipt_projects', 'customer_billing_receipts',
            'customer_project_fees', 'project_fees',
            'project_associate_product_limits', 'project_associates',
            'project_demands', 'sales_project_customers', 'sales_project_organizations',
            'price_table_items', 'price_tables',
            'production_deliveries', 'associate_receipts', 'global_product_aliases', 'global_products',
            'products', 'associates', 'customers', 'organizations', 'sales_projects',
            'delivery_distribution_operations', 'tenant_document_settings',
            'document_templates',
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

    public function test_ephemeral_download_link_security_max_uses_and_grant_revocation(): void
    {
        // Create a service order first
        $staged = $this->callTool($this->adminToken, 'prepare_service_order', [
            'expected_tenant_id' => $this->tenant->id,
            'action' => 'create',
            'service_query' => 'Aração',
            'provider_query' => 'João',
            'member_query' => 'Manoel',
            'asset_query' => 'Trator',
            'location' => 'Sítio Boa Vista',
        ])->assertJsonPath('result.structuredContent.status', 'staged_for_confirmation')
            ->json('result.structuredContent');
        $committed = $this->commit($this->adminToken, $staged);
        $orderNumber = $committed['result']['number'];

        // Generate service order PDF via MCP
        $pdfResult = $this->callTool($this->adminToken, 'generate_service_order_pdf', [
            'order_number' => $orderNumber,
            'copy' => 'beneficiary',
        ])->assertOk()->json('result.structuredContent');

        $fileInfo = $pdfResult['arquivo_para_envio'] ?? [];
        $previewUrl = $fileInfo['preview_url'] ?? null;
        $this->assertNotEmpty($previewUrl);
        $this->assertArrayNotHasKey('download_url', $fileInfo);
        $this->assertLessThanOrEqual(30, (int) ($fileInfo['validade_minutos'] ?? 999));
        $this->assertStringContainsString('PROIBIDO', (string) ($fileInfo['politica_privacidade'] ?? ''));
        $this->assertStringContainsString('servidores do agente', (string) ($fileInfo['politica_privacidade'] ?? ''));
        $this->assertNotEmpty($fileInfo['pasta_organizada'] ?? null);

        $previewPath = parse_url($previewUrl, PHP_URL_PATH);
        $previewResp = $this->get($previewPath);
        $previewResp->assertOk();
        $previewResp->assertHeader('X-Frame-Options', 'DENY');
        $previewResp->assertHeader('X-Robots-Tag', 'noindex, nofollow, noarchive');
        $previewResp->assertSee('intent://', false);
        $previewResp->assertSee('package=br.rzin.sgc', false);
        $previewResp->assertSee('não fica salvo nos servidores de agentes de IA', false);

        // Extract inline file URL from preview HTML and fetch inline PDF (use 1 of 2).
        preg_match('/inlineUrl:\s*"([^"]+)"/', str_replace('\\/', '/', $previewResp->getContent()), $inlineMatch);
        $this->assertNotEmpty($inlineMatch[1] ?? null, 'Preview page must expose inlineUrl.');
        $inlineUrl = $inlineMatch[1];

        $dl1 = $this->get($inlineUrl);
        $dl1->assertOk();
        $dl1->assertHeader('Content-Type', 'application/pdf');
        $dl1->assertHeader('X-Frame-Options', 'DENY');
        $dl1->assertHeader('X-Content-Type-Options', 'nosniff');
        $dl1->assertHeader('X-Robots-Tag', 'noindex, nofollow, noarchive');
        $this->assertStringContainsString('inline;', (string) $dl1->headers->get('Content-Disposition'));
        $this->assertNotEmpty($dl1->headers->get('X-SGC-Document-Title'));
        $this->assertNotEmpty($dl1->headers->get('X-SGC-Document-Path'));
        $this->assertStringContainsString('no-store', (string) $dl1->headers->get('Cache-Control'));
        $this->assertStringContainsString("frame-ancestors 'none'", (string) $dl1->headers->get('Content-Security-Policy'));
        $this->assertStringStartsWith('%PDF-', $dl1->getContent());

        // Second download hits max_uses (2).
        $dlPath = parse_url($inlineUrl, PHP_URL_PATH);
        $this->get($dlPath)->assertOk();

        // Third download is blocked (404) and preview page reports expired/unavailable (410).
        $this->get($dlPath)->assertNotFound();
        $this->get($previewPath)->assertStatus(410);

        // Initialize instructions must explicitly forbid saving personal data/PDFs on agent servers.
        $init = $this->postJson('/mcp', [
            'jsonrpc' => '2.0',
            'id' => 99,
            'method' => 'initialize',
            'params' => ['protocolVersion' => '2025-03-26', 'capabilities' => [], 'clientInfo' => ['name' => 'Test', 'version' => '1.0']],
        ], $this->bearer($this->adminToken))->assertOk()->json('result.instructions');
        $this->assertStringContainsString('REGRA ABSOLUTA DE NÃO-ARMAZENAMENTO', (string) $init);
        $this->assertStringContainsString('preview_url', (string) $init);

        // Generate a second PDF link and revoke the grant -> preview & file must be invalidated immediately.
        $pdfResult2 = $this->callTool($this->adminToken, 'generate_service_order_pdf', [
            'order_number' => $orderNumber,
        ])->json('result.structuredContent');
        $previewPath2 = parse_url($pdfResult2['arquivo_para_envio']['preview_url'], PHP_URL_PATH);
        $previewResp2 = $this->get($previewPath2)->assertOk();
        preg_match('/downloadUrl:\s*"([^"]+)"/', str_replace('\\/', '/', $previewResp2->getContent()), $dlMatch2);
        $this->assertNotEmpty($dlMatch2[1] ?? null);

        app(McpOAuthService::class)->revokeGrant($this->adminGrant, $this->admin, 'Teste de revogação');
        $this->get($previewPath2)->assertStatus(410);
        $this->get($dlMatch2[1])->assertNotFound();
    }

    public function test_non_operator_cannot_generate_delivery_or_service_financial_reports(): void
    {
        $toolsList = $this->postJson('/mcp', [
            'jsonrpc' => '2.0',
            'id' => 1,
            'method' => 'tools/list',
        ], $this->bearer($this->associateToken))->assertOk()->json('result.tools');

        $names = array_column($toolsList, 'name');
        $this->assertContains('list_available_reports', $names);
        $this->assertNotContains('generate_delivery_report', $names);
        $this->assertNotContains('generate_service_report_pdf', $names);

        $this->callTool($this->associateToken, 'generate_service_report_pdf', [
            'date_from' => '2026-12-01',
            'date_to' => '2026-12-31',
        ])->assertJsonPath('result.isError', true);
    }

    public function test_full_service_workflow_with_horimeter_photo_upload_link_oil_discount_expense_and_isolation(): void
    {
        $pngBytes = $this->tinyPngBytes();
        $pngBase64 = base64_encode($pngBytes);

        // 1. Create order for Manoel using natural names (no manual IDs required!)
        $orderStaged = $this->callTool($this->adminToken, 'prepare_service_order', [
            'expected_tenant_id' => $this->tenant->id,
            'action' => 'create',
            'service_query' => 'Aração',
            'provider_query' => 'João',
            'member_query' => 'Manoel',
            'asset_query' => 'Trator',
        ])->assertJsonPath('result.structuredContent.status', 'staged_for_confirmation')
            ->json('result.structuredContent');
        $orderCommit = $this->commit($this->adminToken, $orderStaged);
        $orderId = $orderCommit['result']['service_order_id'];
        $orderNumber = $orderCommit['result']['number'];

        // 2. Inspect details -> must report pending required horimeter photo and hide member IDs / CPF.
        $details = $this->callTool($this->adminToken, 'get_service_order_details', [
            'order_number' => $orderNumber,
        ])->assertOk()->json('result.structuredContent');

        $this->assertNotEmpty($details['pendencias_obrigatorias']);
        $encodedDetails = json_encode($details, JSON_UNESCAPED_UNICODE);
        $this->assertStringNotContainsString('associate_id', $encodedDetails);
        $this->assertStringNotContainsString('777.777.777-77', $encodedDetails);

        // 3. Reject malicious SVG disguised as PNG upload.
        $svgBase64 = base64_encode('<svg xmlns="http://www.w3.org/2000/svg"><script>alert(1)</script></svg>');
        $this->callTool($this->adminToken, 'upload_service_evidence', [
            'expected_tenant_id' => $this->tenant->id,
            'order_number' => $orderNumber,
            'field_key' => 'horimeter_photo',
            'file_base64' => $svgBase64,
            'filename' => 'horimetro.png',
        ])->assertJsonPath('result.isError', true);

        // 4. Upload real PNG horimeter photo via base64.
        $this->callTool($this->adminToken, 'upload_service_evidence', [
            'expected_tenant_id' => $this->tenant->id,
            'order_number' => $orderNumber,
            'field_key' => 'horimeter_photo',
            'file_base64' => $pngBase64,
            'filename' => 'horimetro-inicial.png',
        ])->assertOk()->assertJsonPath('result.structuredContent.situacao', 'Comprovante anexado com sucesso');

        $this->assertDatabaseHas('service_execution_evidences', [
            'tenant_id' => $this->tenant->id,
            'field_key' => 'horimeter_photo',
        ]);

        // 5. Generate single-use ephemeral upload link and upload via HTTP form.
        $linkRes = $this->callTool($this->adminToken, 'create_service_upload_link', [
            'expected_tenant_id' => $this->tenant->id,
            'target_type' => 'evidence',
            'order_number' => $orderNumber,
            'field_key' => 'horimeter_photo',
        ])->assertOk()->json('result.structuredContent');

        $uploadPath = parse_url($linkRes['upload_url'], PHP_URL_PATH);
        $formPage = $this->get($uploadPath);
        $this->assertSame(200, $formPage->getStatusCode(), 'UPLOAD_URL='.json_encode($linkRes).' PATH='.$uploadPath.' BODY='.$formPage->getContent());
        $formPage->assertHeader('X-Frame-Options', 'DENY');
        $this->assertMatchesRegularExpression('/name="confirm_mac" value="([a-f0-9]{64})"/', $formPage->getContent());
        preg_match('/name="confirm_mac" value="([a-f0-9]{64})"/', $formPage->getContent(), $m);

        $tmpFile = UploadedFile::fake()->createWithContent('foto-celular.png', $pngBytes);
        $postRes = $this->post($uploadPath, [
            'confirm_mac' => $m[1],
            'file' => $tmpFile,
        ]);
        $postRes->assertOk();
        $this->assertStringContainsString('Comprovante enviado com sucesso', $postRes->getContent());

        // Reusing the single-use upload link must fail (410).
        $this->get($uploadPath)->assertStatus(410);

        // 6. Real-world scenario: "Manoel forneceu 500 reais de óleo" + invoice photo in base64!
        $oilStaged = $this->callTool($this->adminToken, 'prepare_service_resource', [
            'expected_tenant_id' => $this->tenant->id,
            'member_query' => 'Manoel',
            'provided_by' => 'customer',
            'effect' => 'deduct_from_receivable',
            'description' => 'Óleo diesel fornecido pelo cliente',
            'amount' => 500.00,
            'proof_base64' => $pngBase64,
            'proof_filename' => 'nota-oleo.png',
        ])->assertJsonPath('result.structuredContent.status', 'staged_for_confirmation')
            ->json('result.structuredContent');

        // Staged proof must exist on disk (not embedded as base64 in payload).
        $stagedRecord = DB::table('mcp_staged_operations')->where('public_id', $oilStaged['operation_id'])->first();
        $stagedPayload = json_decode((string) $stagedRecord->payload, true);
        $this->assertArrayHasKey('staged_proof', $stagedPayload);
        $this->assertStringNotContainsString($pngBase64, (string) $stagedRecord->payload);
        Storage::disk('local')->assertExists($stagedPayload['staged_proof']['staged_path']);

        $oilCommit = $this->commit($this->adminToken, $oilStaged);
        $this->assertSame('Sim', $oilCommit['result']['comprovante_anexado']);
        $this->assertDatabaseHas('service_execution_resources', [
            'tenant_id' => $this->tenant->id,
            'description' => 'Óleo diesel fornecido pelo cliente',
            'provided_by' => 'customer',
            'effect' => 'deduct_from_receivable',
            'amount' => 500.00,
        ]);
        // Temp staged file MUST be deleted after commit.
        Storage::disk('local')->assertMissing($stagedPayload['staged_proof']['staged_path']);

        // 7. Create a service expense with a PDF invoice, unlink/link it, and verify PDF attachment.
        $pdfBytes = "%PDF-1.4\n1 0 obj<<>>endobj\ntrailer<<>>\n%%EOF\n";
        $expStaged = $this->callTool($this->adminToken, 'prepare_service_expense', [
            'expected_tenant_id' => $this->tenant->id,
            'description' => 'Filtro de óleo do trator',
            'amount' => 180.00,
            'order_number' => $orderNumber,
            'proof_base64' => base64_encode($pdfBytes),
            'proof_filename' => 'nota-filtro.pdf',
        ])->json('result.structuredContent');
        $expCommit = $this->commit($this->adminToken, $expStaged);
        $expenseId = $expCommit['result']['service_expense_id'];
        $this->assertSame('Sim', $expCommit['result']['comprovante_anexado']);

        // Unlink and re-link via prepare_service_expense_action
        $unlinkStaged = $this->callTool($this->adminToken, 'prepare_service_expense_action', [
            'expected_tenant_id' => $this->tenant->id,
            'action' => 'unlink',
            'service_expense_id' => $expenseId,
        ])->json('result.structuredContent');
        $this->commit($this->adminToken, $unlinkStaged);
        $this->assertDatabaseHas('expenses', ['id' => $expenseId, 'expenseable_id' => null]);

        $linkStaged = $this->callTool($this->adminToken, 'prepare_service_expense_action', [
            'expected_tenant_id' => $this->tenant->id,
            'action' => 'link',
            'service_expense_id' => $expenseId,
            'order_number' => $orderNumber,
        ])->json('result.structuredContent');
        $this->commit($this->adminToken, $linkStaged);
        $this->assertDatabaseHas('expenses', ['id' => $expenseId, 'expenseable_id' => $orderId]);

        // 8. Provider isolation: provider CANNOT apply receivable discount or access another provider's order.
        $this->callTool($this->providerToken, 'prepare_service_resource', [
            'expected_tenant_id' => $this->tenant->id,
            'order_number' => $orderNumber,
            'provided_by' => 'customer',
            'effect' => 'deduct_from_receivable',
            'description' => 'Tentativa indevida',
            'amount' => 100,
        ])->assertJsonPath('result.isError', true);

        $otherOrderId = DB::table('service_orders')->insertGetId([
            'tenant_id' => $this->tenant->id,
            'number' => 'OS-2026-9999',
            'service_id' => $this->serviceId,
            'service_version_id' => $this->versionId,
            'service_provider_id' => $this->otherProviderId,
            'operational_status' => 'scheduled',
            'status' => 'scheduled',
        ]);
        DB::table('service_executions')->insert([
            'tenant_id' => $this->tenant->id,
            'service_order_id' => $otherOrderId,
            'service_version_id' => $this->versionId,
            'service_provider_id' => $this->otherProviderId,
            'status' => 'draft',
            'catalog_snapshot' => json_encode(['fields' => [['key' => 'horimeter_photo', 'label' => 'Foto horímetro', 'type' => 'image', 'phase' => 'execution']]]),
        ]);

        $this->callTool($this->providerToken, 'upload_service_evidence', [
            'expected_tenant_id' => $this->tenant->id,
            'service_order_id' => $otherOrderId,
            'field_key' => 'horimeter_photo',
            'file_base64' => $pngBase64,
        ])->assertJsonPath('result.isError', true);
    }

    public function test_facilitated_distribution_balances_and_priority_allocation(): void
    {
        $dBia = DB::table('production_deliveries')->insertGetId([
            'tenant_id' => $this->tenant->id,
            'sales_project_id' => $this->projectId,
            'associate_id' => $this->biaId,
            'product_id' => $this->productId,
            'delivery_date' => '2026-12-10',
            'quantity' => 40,
            'unit_price' => 5,
            'status' => DeliveryStatus::APPROVED->value,
        ]);
        $dManoel = DB::table('production_deliveries')->insertGetId([
            'tenant_id' => $this->tenant->id,
            'sales_project_id' => $this->projectId,
            'associate_id' => $this->manoelId,
            'product_id' => $this->productId,
            'delivery_date' => '2026-12-15',
            'quantity' => 50,
            'unit_price' => 5,
            'status' => DeliveryStatus::PENDING->value,
        ]);

        $balancesResp = $this->callTool($this->adminToken, 'list_available_delivery_balances', [
            'sales_project_id' => $this->projectId,
            'include_pending' => true,
        ])->assertOk();
        $balances = $balancesResp->json('result.structuredContent');
        $this->assertNotNull($balances, $balancesResp->getContent());

        $encoded = json_encode($balances, JSON_UNESCAPED_UNICODE);
        $this->assertStringNotContainsString('associate_id', $encoded);
        $this->assertSame(90, (int) $balances['saldos_por_produto'][0]['saldo_total']);

        // Prioritize Manoel (even though Bia's delivery is older) and use auto_approve alias.
        $staged = $this->callTool($this->adminToken, 'prepare_distribution_batch', [
            'expected_tenant_id' => $this->tenant->id,
            'sales_project_id' => $this->projectId,
            'product_query' => 'Banana',
            'member_priority_queries' => ['Manoel'],
            'auto_approve' => true,
            'destinations' => [
                ['customer_query' => 'Escola Central', 'quantity' => 50],
            ],
        ])->assertJsonPath('result.structuredContent.status', 'staged_for_confirmation')
            ->json('result.structuredContent');

        $this->assertSame($dManoel, $staged['preview']['lines'][0]['delivery_id']);
        $this->assertStringContainsString('Manoel', $staged['preview']['lines'][0]['producer']);

        $this->commit($this->adminToken, $staged, $this->projectId);
        $this->assertDatabaseHas('production_deliveries', [
            'parent_delivery_id' => $dManoel,
            'quantity' => 50,
        ]);
        $this->assertDatabaseHas('production_deliveries', [
            'id' => $dBia,
            'status' => DeliveryStatus::APPROVED->value,
        ]);
    }

    public function test_security_hardening_body_limit_staged_cap_sanitizer_doctor_and_prune(): void
    {
        // 1. Body > 128 KB for non-upload tool must return 413.
        $huge = str_repeat('a', 140000);
        $this->postJson('/mcp', [
            'jsonrpc' => '2.0',
            'id' => 1,
            'method' => 'tools/call',
            'params' => ['name' => 'list_sales_projects', 'arguments' => ['search' => $huge]],
        ], $this->bearer($this->adminToken))->assertStatus(413);

        // 2. McpSanitizer strips binary/internal keys and preserves ephemeral MCP URLs with long digit runs.
        $urlWithDigits = 'https://sgc.example/mcp/preview/mcpf_0123456789012345abcdefabcdefabcdefabcdefabcdefabcdefabcdefabcd';
        $clean = McpSanitizer::sanitize([
            'ok' => true,
            'preview_url' => $urlWithDigits,
            'observacao' => 'Doc 12345678901',
            'file_base64' => 'secret',
            'proof_base64' => 'secret',
            'staged_path' => 'mcp-staged-uploads/1/abc.png',
            'associate_id' => 42,
            'member_id' => 42,
        ]);
        $this->assertSame([
            'ok' => true,
            'preview_url' => $urlWithDigits,
            'observacao' => 'Doc [DADO PROTEGIDO]',
        ], $clean);

        // 3. max_pending_staged_per_grant cap (configured to 5 in setUp).
        for ($i = 1; $i <= 5; $i++) {
            $this->callTool($this->adminToken, 'prepare_service_order', [
                'expected_tenant_id' => $this->tenant->id,
                'action' => 'create',
                'service_query' => 'Aração',
                'provider_query' => 'João',
                'member_query' => 'Manoel',
            ])->assertJsonPath('result.structuredContent.status', 'staged_for_confirmation');
        }
        $this->callTool($this->adminToken, 'prepare_service_order', [
            'expected_tenant_id' => $this->tenant->id,
            'action' => 'create',
            'service_query' => 'Aração',
            'provider_query' => 'João',
            'member_query' => 'Manoel',
        ])->assertJsonPath('result.isError', true);

        // 4. mcp:doctor reports ok with 8 tables.
        $exit = Artisan::call('mcp:doctor', ['--json' => true]);
        $this->assertSame(0, $exit);
        $report = json_decode(Artisan::output(), true, 512, JSON_THROW_ON_ERROR);
        $this->assertTrue($report['ok']);
        $this->assertArrayHasKey('active_ephemeral_links', $report['stats']);

        // 5. mcp:prune cleans expired ephemeral links and artifact files.
        Storage::disk('local')->put('mcp-artifacts/1/old.pdf', '%PDF-old');
        McpEphemeralLink::query()->create([
            'public_id' => (string) Str::uuid(),
            'token_hash' => hash('sha256', 'expired-token'),
            'tenant_id' => $this->tenant->id,
            'user_id' => $this->admin->id,
            'mcp_grant_id' => $this->adminGrant->id,
            'kind' => 'download',
            'purpose' => 'report.test',
            'title' => 'Old',
            'filename' => 'old.pdf',
            'mime_type' => 'application/pdf',
            'storage_path' => 'mcp-artifacts/1/old.pdf',
            'size_bytes' => 8,
            'max_uses' => 1,
            'uses_count' => 0,
            'expires_at' => now()->subDays(40),
        ]);

        Artisan::call('mcp:prune', ['--days' => 30]);
        $prune = json_decode(Artisan::output(), true, 512, JSON_THROW_ON_ERROR);
        $this->assertSame(1, $prune['deleted_ephemeral_links']);
        $this->assertSame(1, $prune['deleted_ephemeral_files']);
        Storage::disk('local')->assertMissing('mcp-artifacts/1/old.pdf');

        // 5b. mcp:prune --ephemeral-only deletes files of just-expired links immediately (< 1 hour old).
        Storage::disk('local')->put('mcp-artifacts/1/just-expired.pdf', '%PDF-exp');
        McpEphemeralLink::query()->create([
            'public_id' => (string) Str::uuid(),
            'token_hash' => hash('sha256', 'just-expired-token'),
            'tenant_id' => $this->tenant->id,
            'user_id' => $this->admin->id,
            'mcp_grant_id' => $this->adminGrant->id,
            'kind' => 'download',
            'purpose' => 'report.test',
            'title' => 'JustExpired',
            'filename' => 'just-expired.pdf',
            'mime_type' => 'application/pdf',
            'storage_path' => 'mcp-artifacts/1/just-expired.pdf',
            'size_bytes' => 8,
            'max_uses' => 2,
            'uses_count' => 0,
            'expires_at' => now()->subMinute(),
        ]);

        Artisan::call('mcp:prune', ['--ephemeral-only' => true]);
        $pruneEphemeral = json_decode(Artisan::output(), true, 512, JSON_THROW_ON_ERROR);
        $this->assertGreaterThanOrEqual(1, $pruneEphemeral['deleted_ephemeral_files']);
        Storage::disk('local')->assertMissing('mcp-artifacts/1/just-expired.pdf');

        // 6. Write rate limit returns a friendly error when exceeded.
        config(['mcp.write_rate_limit_per_minute' => 5]);
        $last = null;
        for ($i = 1; $i <= 6; $i++) {
            $last = $this->callTool($this->adminToken, 'prepare_service_order', [
                'expected_tenant_id' => $this->tenant->id,
                'action' => 'create',
                'service_query' => 'Aração',
                'provider_query' => 'João',
                'member_query' => 'Manoel',
            ]);
        }
        $last->assertJsonPath('result.isError', true);
        $this->assertStringContainsString('Muitas alterações', (string) $last->json('result.content.0.text'));
    }

    public function test_delivery_report_pdf_and_service_obligation_adjustment(): void
    {
        // Seed an approved delivery so the operational report has rows.
        DB::table('production_deliveries')->insert([
            'tenant_id' => $this->tenant->id,
            'sales_project_id' => $this->projectId,
            'associate_id' => $this->manoelId,
            'product_id' => $this->productId,
            'delivery_date' => '2026-12-12',
            'quantity' => 30,
            'unit_price' => 5,
            'status' => DeliveryStatus::APPROVED->value,
        ]);

        $reportRes = $this->callTool($this->adminToken, 'generate_delivery_report', [
            'sales_project_id' => $this->projectId,
            'type' => 'associate',
            'member_queries' => ['Manoel'],
        ])->assertOk()->json('result.structuredContent');

        $previewUrl = $reportRes['arquivo_para_envio']['preview_url'] ?? null;
        $this->assertNotEmpty($previewUrl);
        $this->assertArrayNotHasKey('download_url', $reportRes['arquivo_para_envio'] ?? []);
        $previewResp = $this->get(parse_url($previewUrl, PHP_URL_PATH))->assertOk();
        preg_match('/inlineUrl:\s*"([^"]+)"/', str_replace('\\/', '/', $previewResp->getContent()), $inlineMatch);
        $inlineUrl = $inlineMatch[1] ?? '';
        $this->assertNotEmpty($inlineUrl);
        $pdfResp = $this->get($inlineUrl);
        $this->assertSame(200, $pdfResp->getStatusCode(), 'PREVIEW_URL='.$previewUrl.' INLINE_URL='.$inlineUrl.' BODY='.$pdfResp->getContent());
        $this->assertStringStartsWith('%PDF-', $pdfResp->getContent());

        // Seed a validated service order with an active receivable obligation and apply a discount.
        $orderId = DB::table('service_orders')->insertGetId([
            'tenant_id' => $this->tenant->id,
            'number' => 'OS-2026-0888',
            'service_id' => $this->serviceId,
            'service_version_id' => $this->versionId,
            'associate_id' => $this->manoelId,
            'service_provider_id' => $this->providerId,
            'operational_status' => 'validated',
            'status' => 'completed',
        ]);
        $executionId = DB::table('service_executions')->insertGetId([
            'tenant_id' => $this->tenant->id,
            'service_order_id' => $orderId,
            'service_version_id' => $this->versionId,
            'service_provider_id' => $this->providerId,
            'associate_id' => $this->manoelId,
            'status' => 'validated',
            'validated_at' => now(),
            'catalog_snapshot' => json_encode(['fields' => []]),
        ]);
        $obligationId = DB::table('service_obligations')->insertGetId([
            'tenant_id' => $this->tenant->id,
            'service_execution_id' => $executionId,
            'associate_id' => $this->manoelId,
            'direction' => 'receivable',
            'principal_amount' => 1000,
            'adjustment_amount' => 0,
            'status' => 'open',
        ]);

        $adjStaged = $this->callTool($this->adminToken, 'prepare_service_adjustment', [
            'expected_tenant_id' => $this->tenant->id,
            'order_number' => 'OS-2026-0888',
            'obligation_kind' => 'receivable',
            'type' => 'decrease',
            'amount' => 250.00,
            'reason' => 'Desconto referente a óleo fornecido pelo cliente',
        ])->assertJsonPath('result.structuredContent.status', 'staged_for_confirmation')
            ->json('result.structuredContent');

        $adjCommit = $this->commit($this->adminToken, $adjStaged);
        $this->assertSame(750.0, (float) $adjCommit['result']['novo_total']);
        $this->assertDatabaseHas('service_obligations', [
            'id' => $obligationId,
            'adjustment_amount' => -250.00,
        ]);
    }

    private function tinyPngBytes(): string
    {
        return (string) base64_decode(
            'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg==',
            true
        );
    }

    private function bearer(string $token): array
    {
        return ['Authorization' => "Bearer {$token}"];
    }

    private function callTool(string $token, string $name, array $arguments)
    {
        return $this->postJson('/mcp', [
            'jsonrpc' => '2.0',
            'id' => 1,
            'method' => 'tools/call',
            'params' => ['name' => $name, 'arguments' => $arguments],
        ], $this->bearer($token));
    }

    private function commit(string $token, array $staged, ?int $projectId = null): array
    {
        $args = [
            'expected_tenant_id' => $this->tenant->id,
            'operation_id' => $staged['operation_id'],
            'confirmation_digest' => $staged['confirmation_digest'],
        ];
        if ($projectId !== null) {
            $args['expected_project_id'] = $projectId;
        }

        $res = $this->callTool($token, 'commit_staged_operation', $args);
        $this->assertSame('committed', $res->json('result.structuredContent.status'), $res->getContent());

        return $res->json('result.structuredContent');
    }

    private function createSchema(): void
    {
        Schema::create('tenants', function (Blueprint $t): void {
            $t->id(); $t->string('name'); $t->string('slug')->unique(); $t->boolean('active')->default(true);
            $t->string('timezone')->nullable(); $t->string('associate_term')->nullable(); $t->softDeletes(); $t->timestamps();
        });
        Schema::create('users', function (Blueprint $t): void {
            $t->id(); $t->string('name'); $t->string('email')->unique(); $t->string('password')->nullable();
            $t->boolean('status')->default(true); $t->string('webauthn_user_handle')->nullable();
            $t->rememberToken(); $t->softDeletes(); $t->timestamps();
        });
        Schema::create('tenant_user', function (Blueprint $t): void {
            $t->id(); $t->foreignId('tenant_id'); $t->foreignId('user_id'); $t->boolean('is_admin')->default(false);
            $t->json('roles')->nullable(); $t->boolean('status')->default(true); $t->string('tenant_name')->nullable();
            $t->string('tenant_password')->nullable(); $t->timestamps();
        });
        Schema::create('roles', function (Blueprint $t): void {
            $t->id(); $t->string('name'); $t->string('guard_name')->default('web'); $t->timestamps();
        });
        Schema::create('permissions', function (Blueprint $t): void {
            $t->id(); $t->string('name'); $t->string('guard_name')->default('web'); $t->timestamps();
        });
        Schema::create('model_has_roles', function (Blueprint $t): void {
            $t->foreignId('role_id'); $t->string('model_type'); $t->unsignedBigInteger('model_id');
            $t->primary(['role_id', 'model_id', 'model_type']);
        });
        Schema::create('model_has_permissions', function (Blueprint $t): void {
            $t->foreignId('permission_id'); $t->string('model_type'); $t->unsignedBigInteger('model_id');
            $t->primary(['permission_id', 'model_id', 'model_type']);
        });
        Schema::create('role_has_permissions', function (Blueprint $t): void {
            $t->foreignId('permission_id'); $t->foreignId('role_id'); $t->primary(['permission_id', 'role_id']);
        });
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
        Schema::create('tenant_cloud_storage_connections', function (Blueprint $t): void {
            $t->id(); $t->foreignId('tenant_id'); $t->string('provider'); $t->string('status'); $t->timestamps();
        });
        Schema::create('tenant_document_settings', function (Blueprint $t): void {
            $t->id(); $t->foreignId('tenant_id'); $t->json('settings')->nullable(); $t->timestamps();
        });
        Schema::create('document_templates', function (Blueprint $t): void {
            $t->id(); $t->foreignId('tenant_id')->nullable(); $t->string('name')->nullable(); $t->string('type')->nullable();
            $t->string('system_view')->nullable(); $t->boolean('is_default')->default(false); $t->boolean('is_active')->default(true);
            $t->json('visible_sections')->nullable(); $t->json('visible_columns')->nullable(); $t->json('report_contents')->nullable();
            $t->text('header_html')->nullable(); $t->text('footer_html')->nullable(); $t->text('body_html')->nullable();
            $t->text('styles')->nullable(); $t->timestamps();
        });
        Schema::create('documents', function (Blueprint $t): void {
            $t->id(); $t->foreignId('tenant_id'); $t->string('name'); $t->string('original_name')->nullable();
            $t->string('path'); $t->string('disk')->default('local'); $t->string('mime_type')->nullable();
            $t->unsignedBigInteger('size')->default(0); $t->string('extension')->nullable();
            $t->string('category')->nullable(); $t->nullableMorphs('documentable');
            $t->date('document_date')->nullable(); $t->foreignId('uploaded_by')->nullable();
            $t->text('notes')->nullable(); $t->softDeletes(); $t->timestamps();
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
        Schema::create('customers', function (Blueprint $t): void {
            $t->id(); $t->foreignId('tenant_id'); $t->foreignId('organization_id')->nullable();
            $t->foreignId('price_table_id')->nullable(); $t->string('name'); $t->string('trade_name')->nullable();
            $t->boolean('status')->default(true); $t->softDeletes(); $t->timestamps();
        });
        Schema::create('associates', function (Blueprint $t): void {
            $t->id(); $t->foreignId('tenant_id'); $t->foreignId('user_id')->nullable();
            $t->string('nickname')->nullable(); $t->string('cpf_cnpj')->nullable();
            $t->string('registration_number')->nullable(); $t->string('member_code')->nullable();
            $t->string('status')->default('active'); $t->softDeletes(); $t->timestamps();
        });
        Schema::create('global_products', function (Blueprint $t): void {
            $t->id(); $t->string('name'); $t->boolean('active')->default(true); $t->timestamps();
        });
        Schema::create('global_product_aliases', function (Blueprint $t): void {
            $t->id(); $t->foreignId('global_product_id'); $t->string('name'); $t->timestamps();
        });
        Schema::create('products', function (Blueprint $t): void {
            $t->id(); $t->foreignId('tenant_id'); $t->foreignId('global_product_id')->nullable();
            $t->string('name'); $t->string('unit')->default('kg'); $t->decimal('sale_price', 12, 4)->default(5);
            $t->boolean('status')->default(true); $t->softDeletes(); $t->timestamps();
        });
        Schema::create('price_table_items', function (Blueprint $t): void {
            $t->id(); $t->foreignId('tenant_id'); $t->foreignId('price_table_id'); $t->foreignId('product_id');
            $t->decimal('sale_price', 12, 4); $t->decimal('cost_price', 12, 4)->nullable();
            $t->string('unit_snapshot')->nullable(); $t->boolean('active')->default(true); $t->softDeletes(); $t->timestamps();
        });
        Schema::create('sales_projects', function (Blueprint $t): void {
            $t->id(); $t->foreignId('tenant_id'); $t->foreignId('customer_id')->nullable();
            $t->foreignId('price_table_id')->nullable(); $t->string('title'); $t->string('type')->default('paa');
            $t->string('status')->default('active'); $t->integer('reference_year')->default(2026);
            $t->decimal('total_value', 12, 2)->default(50000); $t->decimal('admin_fee_percentage', 5, 2)->default(0);
            $t->boolean('allow_any_product')->default(false); $t->boolean('restrict_participants')->default(false);
            $t->softDeletes(); $t->timestamps();
        });
        Schema::create('sales_project_customers', function (Blueprint $t): void {
            $t->id(); $t->foreignId('sales_project_id'); $t->foreignId('customer_id'); $t->text('notes')->nullable(); $t->timestamps();
        });
        Schema::create('sales_project_organizations', function (Blueprint $t): void {
            $t->id(); $t->foreignId('sales_project_id'); $t->foreignId('organization_id');
            $t->boolean('enforce_request_limits')->default(false); $t->text('notes')->nullable(); $t->timestamps();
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
        Schema::create('project_demands', function (Blueprint $t): void {
            $t->id(); $t->foreignId('tenant_id'); $t->foreignId('sales_project_id'); $t->foreignId('product_id');
            $t->decimal('target_quantity', 12, 3)->default(0); $t->decimal('delivered_quantity', 12, 3)->default(0);
            $t->decimal('unit_price', 12, 2)->default(5); $t->softDeletes(); $t->timestamps();
        });
        Schema::create('production_deliveries', function (Blueprint $t): void {
            $t->id(); $t->foreignId('tenant_id'); $t->foreignId('sales_project_id'); $t->foreignId('project_demand_id')->nullable();
            $t->foreignId('associate_id'); $t->foreignId('product_id'); $t->foreignId('customer_id')->nullable();
            $t->foreignId('parent_delivery_id')->nullable(); $t->foreignId('billing_receipt_id')->nullable();
            $t->date('delivery_date'); $t->decimal('quantity', 12, 4); $t->decimal('unit_price', 12, 4)->default(0);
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
            $t->decimal('customer_rate', 12, 4)->default(150); $t->decimal('default_provider_rate', 12, 4)->default(0);
            $t->decimal('provider_percentage', 8, 4)->nullable(); $t->string('review_mode')->default('manual');
            $t->json('execution_config')->nullable(); $t->json('financial_config')->nullable(); $t->timestamps();
        });
        Schema::create('service_version_fields', function (Blueprint $t): void {
            $t->id(); $t->foreignId('tenant_id'); $t->foreignId('service_version_id'); $t->string('key');
            $t->string('label'); $t->string('phase')->default('execution'); $t->string('type')->default('text');
            $t->string('unit')->nullable(); $t->json('options')->nullable(); $t->boolean('required')->default(false);
            $t->boolean('include_in_documents')->default(true); $t->timestamps();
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
            $t->id(); $t->foreignId('tenant_id'); $t->string('name'); $t->string('identifier')->nullable();
            $t->string('brand')->nullable(); $t->string('model')->nullable(); $t->softDeletes(); $t->timestamps();
        });
        Schema::create('service_orders', function (Blueprint $t): void {
            $t->id(); $t->foreignId('tenant_id'); $t->string('number')->unique();
            $t->foreignId('service_id'); $t->foreignId('service_version_id');
            $t->foreignId('associate_id')->nullable(); $t->foreignId('service_provider_id')->nullable();
            $t->foreignId('asset_id')->nullable(); $t->dateTime('scheduled_at')->nullable();
            $t->date('scheduled_date')->nullable(); $t->date('execution_date')->nullable();
            $t->time('start_time')->nullable(); $t->time('end_time')->nullable();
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
            $t->timestamp('validated_at')->nullable(); $t->foreignId('validated_by')->nullable();
            $t->string('start_operation_key')->nullable(); $t->string('submit_operation_key')->nullable(); $t->timestamps();
        });
        Schema::create('service_execution_evidences', function (Blueprint $t): void {
            $t->id(); $t->foreignId('tenant_id'); $t->foreignId('service_execution_id');
            $t->foreignId('document_id'); $t->string('field_key'); $t->string('evidence_type')->nullable();
            $t->string('phase')->nullable(); $t->string('sha256', 64)->nullable();
            $t->json('metadata')->nullable(); $t->foreignId('uploaded_by')->nullable(); $t->timestamps();
        });
        Schema::create('service_execution_resources', function (Blueprint $t): void {
            $t->id(); $t->foreignId('tenant_id'); $t->foreignId('service_execution_id');
            $t->string('resource_key')->nullable(); $t->string('description'); $t->string('provided_by');
            $t->string('effect'); $t->decimal('quantity', 12, 4)->nullable(); $t->string('unit')->nullable();
            $t->decimal('unit_price', 12, 4)->nullable(); $t->decimal('amount', 12, 2)->default(0);
            $t->foreignId('product_id')->nullable(); $t->foreignId('expense_id')->nullable();
            $t->string('operation_key')->nullable(); $t->json('metadata')->nullable();
            $t->foreignId('created_by')->nullable(); $t->timestamps();
        });
        Schema::create('service_composition_lines', function (Blueprint $t): void {
            $t->id(); $t->foreignId('tenant_id'); $t->foreignId('service_execution_id');
            $t->string('direction'); $t->string('line_type')->nullable(); $t->string('description')->nullable();
            $t->decimal('quantity', 12, 4)->nullable(); $t->string('unit')->nullable();
            $t->decimal('unit_price', 12, 4)->nullable(); $t->decimal('amount', 12, 2)->default(0);
            $t->json('rule_snapshot')->nullable(); $t->timestamps();
        });
        Schema::create('service_obligations', function (Blueprint $t): void {
            $t->id(); $t->foreignId('tenant_id'); $t->foreignId('service_execution_id');
            $t->foreignId('associate_id')->nullable(); $t->foreignId('service_provider_id')->nullable();
            $t->string('direction'); $t->decimal('principal_amount', 12, 2)->default(0);
            $t->decimal('adjustment_amount', 12, 2)->default(0); $t->string('status')->default('open'); $t->timestamps();
        });
        Schema::create('service_obligation_adjustments', function (Blueprint $t): void {
            $t->id(); $t->foreignId('tenant_id'); $t->foreignId('service_obligation_id');
            $t->string('operation_key')->nullable(); $t->string('type'); $t->decimal('amount', 12, 2);
            $t->text('reason'); $t->json('metadata')->nullable(); $t->foreignId('created_by')->nullable(); $t->timestamps();
        });
        Schema::create('service_payment_plans', function (Blueprint $t): void {
            $t->id(); $t->foreignId('tenant_id'); $t->string('status')->default('active'); $t->timestamps();
        });
        Schema::create('service_payment_plan_obligations', function (Blueprint $t): void {
            $t->id(); $t->foreignId('service_payment_plan_id'); $t->foreignId('service_obligation_id'); $t->timestamps();
        });
        Schema::create('service_payout_requests', function (Blueprint $t): void {
            $t->id(); $t->foreignId('tenant_id'); $t->string('status')->default('pending'); $t->timestamps();
        });
        Schema::create('service_payout_request_items', function (Blueprint $t): void {
            $t->id(); $t->foreignId('service_payout_request_id'); $t->foreignId('service_obligation_id'); $t->timestamps();
        });
        Schema::create('service_payment_events', function (Blueprint $t): void {
            $t->id(); $t->foreignId('tenant_id'); $t->string('status')->default('confirmed'); $t->timestamps();
        });
        Schema::create('service_payment_allocations', function (Blueprint $t): void {
            $t->id(); $t->foreignId('tenant_id'); $t->foreignId('service_obligation_id');
            $t->foreignId('service_payment_event_id'); $t->decimal('amount', 12, 2)->default(0); $t->timestamps();
        });
        Schema::create('expenses', function (Blueprint $t): void {
            $t->id(); $t->foreignId('tenant_id'); $t->string('description'); $t->string('document_number')->nullable();
            $t->decimal('amount', 12, 2); $t->decimal('discount', 12, 2)->default(0);
            $t->decimal('interest', 12, 2)->default(0); $t->decimal('fine', 12, 2)->default(0);
            $t->decimal('paid_amount', 12, 2)->default(0); $t->date('date'); $t->date('due_date')->nullable();
            $t->foreignId('chart_account_id')->nullable(); $t->foreignId('supplier_id')->nullable();
            $t->foreignId('service_provider_id')->nullable(); $t->nullableMorphs('expenseable');
            $t->string('origin_module')->nullable(); $t->string('status')->default('pending');
            $t->text('notes')->nullable(); $t->foreignId('created_by')->nullable();
            $t->softDeletes(); $t->timestamps();
        });
    }

    private function seedData(): void
    {
        $this->tenant = Tenant::query()->create(['name' => 'Coop Serra Verde', 'slug' => 'serra-verde', 'active' => true]);
        $this->admin = User::query()->create(['name' => 'Admin Serra', 'email' => 'admin@serra.test', 'status' => true]);
        $this->providerUser = User::query()->create(['name' => 'João Trator', 'email' => 'joao@serra.test', 'status' => true]);
        $this->associateUser = User::query()->create(['name' => 'Maria Silva', 'email' => 'maria@serra.test', 'status' => true]);
        $manoelUser = User::query()->create(['name' => 'Manoel Ferreira', 'email' => 'manoel@serra.test', 'status' => true]);
        $biaUser = User::query()->create(['name' => 'Beatriz Souza', 'email' => 'bia@serra.test', 'status' => true]);

        DB::table('tenant_user')->insert([
            ['tenant_id' => $this->tenant->id, 'user_id' => $this->admin->id, 'is_admin' => true, 'roles' => json_encode(['admin']), 'status' => true, 'tenant_name' => 'Admin Serra'],
            ['tenant_id' => $this->tenant->id, 'user_id' => $this->providerUser->id, 'is_admin' => false, 'roles' => json_encode(['prestador_servico']), 'status' => true, 'tenant_name' => 'João Trator'],
            ['tenant_id' => $this->tenant->id, 'user_id' => $this->associateUser->id, 'is_admin' => false, 'roles' => json_encode(['associado']), 'status' => true, 'tenant_name' => 'Maria Silva'],
            ['tenant_id' => $this->tenant->id, 'user_id' => $manoelUser->id, 'is_admin' => false, 'roles' => json_encode(['associado']), 'status' => true, 'tenant_name' => 'Manoel Ferreira'],
            ['tenant_id' => $this->tenant->id, 'user_id' => $biaUser->id, 'is_admin' => false, 'roles' => json_encode(['associado']), 'status' => true, 'tenant_name' => 'Beatriz Souza'],
        ]);

        foreach (['manage_service_receivables', 'manage_service_payables', 'manage_service_expenses', 'manage_service_resources', 'view_service_reports', 'view_service_management'] as $perm) {
            Permission::findOrCreate($perm, 'web');
        }

        McpTenantSetting::query()->create([
            'tenant_id' => $this->tenant->id,
            'enabled' => true,
            'allowed_agents' => ['gemini', 'chatgpt', 'meta_muse', 'claude'],
            'allowed_scopes' => array_keys((array) config('mcp.scopes', [])),
            'allowed_roles' => ['admin', 'registrador_entregas', 'prestador_servico', 'associado'],
            'allow_member_self_connect' => false,
        ]);

        $orgId = DB::table('organizations')->insertGetId(['tenant_id' => $this->tenant->id, 'name' => 'Prefeitura Serra', 'short_name' => 'Prefeitura', 'active' => true]);
        $tableId = DB::table('price_tables')->insertGetId(['tenant_id' => $this->tenant->id, 'name' => 'Tabela PAA', 'active' => true, 'is_default' => true]);
        $this->customerId = DB::table('customers')->insertGetId([
            'tenant_id' => $this->tenant->id, 'organization_id' => $orgId, 'price_table_id' => $tableId,
            'name' => 'Escola Central', 'trade_name' => 'Escola Central', 'status' => true,
        ]);
        $this->manoelId = DB::table('associates')->insertGetId([
            'tenant_id' => $this->tenant->id, 'user_id' => $manoelUser->id,
            'nickname' => 'Manoel', 'cpf_cnpj' => '777.777.777-77', 'registration_number' => 'M-01',
        ]);
        $this->biaId = DB::table('associates')->insertGetId([
            'tenant_id' => $this->tenant->id, 'user_id' => $biaUser->id,
            'nickname' => 'Bia', 'cpf_cnpj' => '666.666.666-66', 'registration_number' => 'M-02',
        ]);
        $this->productId = DB::table('products')->insertGetId(['tenant_id' => $this->tenant->id, 'name' => 'Banana Prata', 'unit' => 'kg', 'sale_price' => 5, 'status' => true]);
        DB::table('price_table_items')->insert([
            ['tenant_id' => $this->tenant->id, 'price_table_id' => $tableId, 'product_id' => $this->productId, 'sale_price' => 5, 'active' => true],
        ]);
        $this->projectId = DB::table('sales_projects')->insertGetId([
            'tenant_id' => $this->tenant->id, 'customer_id' => $this->customerId, 'price_table_id' => $tableId,
            'title' => 'PAA Serra 2026', 'type' => 'paa', 'status' => 'active', 'reference_year' => 2026,
        ]);
        DB::table('sales_project_customers')->insert(['sales_project_id' => $this->projectId, 'customer_id' => $this->customerId]);
        DB::table('project_associate_product_limits')->insert([
            ['tenant_id' => $this->tenant->id, 'sales_project_id' => $this->projectId, 'associate_id' => $this->manoelId, 'product_id' => $this->productId, 'max_quantity' => 100, 'reference_unit_price' => 5, 'status' => 'active'],
            ['tenant_id' => $this->tenant->id, 'sales_project_id' => $this->projectId, 'associate_id' => $this->biaId, 'product_id' => $this->productId, 'max_quantity' => 100, 'reference_unit_price' => 5, 'status' => 'active'],
        ]);

        $this->serviceId = DB::table('services')->insertGetId(['tenant_id' => $this->tenant->id, 'name' => 'Aração', 'status' => true]);
        $this->versionId = DB::table('service_versions')->insertGetId([
            'tenant_id' => $this->tenant->id, 'service_id' => $this->serviceId, 'version_number' => 1,
            'status' => 'published', 'unit' => 'hora', 'customer_rate' => 150, 'receivable_enabled' => true,
        ]);
        DB::table('services')->where('id', $this->serviceId)->update(['current_version_id' => $this->versionId]);
        DB::table('service_version_fields')->insert([
            ['tenant_id' => $this->tenant->id, 'service_version_id' => $this->versionId, 'key' => 'horimeter_photo', 'label' => 'Foto do horímetro', 'phase' => 'execution', 'type' => 'image', 'required' => true],
        ]);
        $this->providerId = DB::table('service_providers')->insertGetId([
            'tenant_id' => $this->tenant->id, 'user_id' => $this->providerUser->id, 'name' => 'João Trator', 'cpf' => '111.111.111-11', 'status' => true,
        ]);
        $this->otherProviderId = DB::table('service_providers')->insertGetId([
            'tenant_id' => $this->tenant->id, 'name' => 'Pedro Trator', 'cpf' => '222.222.222-22', 'status' => true,
        ]);
        DB::table('service_provider_services')->insert([
            ['tenant_id' => $this->tenant->id, 'service_provider_id' => $this->providerId, 'service_id' => $this->serviceId, 'status' => true],
            ['tenant_id' => $this->tenant->id, 'service_provider_id' => $this->otherProviderId, 'service_id' => $this->serviceId, 'status' => true],
        ]);
        $this->assetId = DB::table('assets')->insertGetId([
            'tenant_id' => $this->tenant->id, 'name' => 'Trator MF 275', 'identifier' => 'TR-01',
        ]);

        $client = McpClient::query()->create([
            'client_id' => 'mcp_reports_test', 'name' => 'Meta Muse Test', 'agent_key' => 'meta_muse',
            'redirect_uris' => ['https://muse.meta.ai/cb'], 'is_dynamic' => true, 'is_active' => true,
        ]);

        $scopes = array_keys((array) config('mcp.scopes', []));
        DB::table('mcp_member_authorizations')->insert([
            [
                'tenant_id' => $this->tenant->id,
                'user_id' => $this->providerUser->id,
                'enabled' => true,
                'allowed_agents' => json_encode(['meta_muse']),
                'allowed_scopes' => json_encode(['mcp:read', 'mcp:services']),
                'allow_writes' => true,
                'authorized_by' => $this->admin->id,
                'created_at' => now(),
                'updated_at' => now(),
            ],
            [
                'tenant_id' => $this->tenant->id,
                'user_id' => $this->associateUser->id,
                'enabled' => true,
                'allowed_agents' => json_encode(['meta_muse']),
                'allowed_scopes' => json_encode(['mcp:read', 'mcp:deliveries', 'mcp:services']),
                'allow_writes' => false,
                'authorized_by' => $this->admin->id,
                'created_at' => now(),
                'updated_at' => now(),
            ],
        ]);
        [$this->adminGrant, $this->adminToken] = $this->issueToken($client, $this->admin, $scopes);
        [$this->providerGrant, $this->providerToken] = $this->issueToken($client, $this->providerUser, ['mcp:read', 'mcp:services']);
        [$this->associateGrant, $this->associateToken] = $this->issueToken($client, $this->associateUser, ['mcp:read', 'mcp:deliveries', 'mcp:services']);
    }

    /** @return array{0: McpGrant, 1: string} */
    private function issueToken(McpClient $client, User $user, array $scopes): array
    {
        $grant = McpGrant::query()->create([
            'tenant_id' => $this->tenant->id,
            'user_id' => $user->id,
            'mcp_client_id' => $client->id,
            'agent_key' => $client->agent_key,
            'scopes' => $scopes,
            'token_family' => (string) Str::uuid(),
        ]);
        $plain = 'mcpa_'.bin2hex(random_bytes(32));
        McpToken::query()->create([
            'mcp_grant_id' => $grant->id,
            'tenant_id' => $this->tenant->id,
            'user_id' => $user->id,
            'token_type' => 'access',
            'token_hash' => hash('sha256', $plain),
            'scopes' => $scopes,
            'expires_at' => now()->addHour(),
        ]);

        return [$grant, $plain];
    }
}
