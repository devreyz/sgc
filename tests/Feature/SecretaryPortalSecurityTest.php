<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class SecretaryPortalSecurityTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        foreach (['generated_document_revisions', 'generated_documents', 'documents', 'pdf_layout_templates', 'document_templates', 'model_has_permissions', 'role_has_permissions', 'model_has_roles', 'permissions', 'roles', 'tenant_user', 'tenants', 'users'] as $table) {
            Schema::dropIfExists($table);
        }

        Schema::create('users', function (Blueprint $table): void {
            $table->id();
            $table->string('name')->nullable();
            $table->string('email')->nullable();
            $table->boolean('status')->default(true);
            $table->rememberToken();
            $table->timestamps();
            $table->softDeletes();
        });
        Schema::create('tenants', function (Blueprint $table): void {
            $table->id();
            $table->string('name');
            $table->string('slug')->unique();
            $table->json('document_settings')->nullable();
            $table->boolean('active')->default(true);
            $table->timestamps();
            $table->softDeletes();
        });
        Schema::create('tenant_user', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('tenant_id');
            $table->unsignedBigInteger('user_id');
            $table->boolean('status')->default(true);
            $table->boolean('is_admin')->default(false);
            $table->json('roles')->nullable();
            $table->string('tenant_name')->nullable();
            $table->string('tenant_password')->nullable();
            $table->timestamps();
        });
        Schema::create('roles', function (Blueprint $table): void {
            $table->id();
            $table->string('name');
            $table->string('guard_name');
            $table->timestamps();
        });
        Schema::create('model_has_roles', function (Blueprint $table): void {
            $table->unsignedBigInteger('role_id');
            $table->string('model_type');
            $table->unsignedBigInteger('model_id');
        });
        Schema::create('permissions', function (Blueprint $table): void {
            $table->id(); $table->string('name'); $table->string('guard_name'); $table->timestamps();
        });
        Schema::create('role_has_permissions', function (Blueprint $table): void {
            $table->unsignedBigInteger('permission_id'); $table->unsignedBigInteger('role_id');
        });
        Schema::create('model_has_permissions', function (Blueprint $table): void {
            $table->unsignedBigInteger('permission_id'); $table->unsignedBigInteger('model_id'); $table->string('model_type');
        });
        Schema::create('document_templates', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('tenant_id');
            $table->string('name');
            $table->string('type')->default('other');
            $table->string('template_category')->default('custom');
            $table->string('system_template_key')->nullable();
            $table->string('project_type')->nullable();
            $table->text('description')->nullable();
            $table->longText('content')->nullable();
            $table->json('visible_sections')->nullable();
            $table->json('visible_columns')->nullable();
            $table->string('paper_size')->default('a4');
            $table->string('paper_orientation')->default('portrait');
            $table->unsignedInteger('table_scale')->default(100);
            $table->string('color_theme')->nullable();
            $table->boolean('consent_enabled')->default(false);
            $table->string('consent_position')->nullable();
            $table->text('consent_content_before')->nullable();
            $table->text('consent_content')->nullable();
            $table->boolean('show_recipient_signature')->default(true);
            $table->boolean('show_representative_signature')->default(true);
            $table->boolean('show_verification_qr')->default(true);
            $table->boolean('show_issued_date')->default(true);
            $table->boolean('show_generation_timestamp')->default(true);
            $table->json('receipt_dates')->nullable();
            $table->unsignedBigInteger('header_layout_id')->nullable();
            $table->unsignedBigInteger('footer_layout_id')->nullable();
            $table->unsignedBigInteger('cover_layout_id')->nullable();
            $table->unsignedBigInteger('back_cover_layout_id')->nullable();
            $table->unsignedBigInteger('created_by')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->softDeletes();
        });
        Schema::create('pdf_layout_templates', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('tenant_id');
            $table->string('name');
            $table->string('layout_type');
            $table->longText('content')->nullable();
            $table->unsignedInteger('estimated_height_mm')->default(22);
            $table->boolean('is_default')->default(false);
            $table->boolean('is_active')->default(true);
            $table->unsignedBigInteger('created_by')->nullable();
            $table->timestamps();
            $table->softDeletes();
        });
        Schema::create('generated_documents', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('tenant_id');
            $table->unsignedBigInteger('template_id');
            $table->string('documentable_type')->nullable();
            $table->string('title');
            $table->longText('content')->nullable();
            $table->string('status')->default('draft');
            $table->json('variables_used')->nullable();
            $table->json('document_settings')->nullable();
            $table->unsignedBigInteger('generated_by')->nullable();
            $table->unsignedBigInteger('last_edited_by')->nullable();
            $table->timestamp('signed_at')->nullable();
            $table->timestamps();
            $table->softDeletes();
        });
        (require database_path('migrations/2024_01_01_000023_create_documents_table.php'))->up();
        Schema::table('documents', fn (Blueprint $table) => $table->unsignedBigInteger('tenant_id'));
        \Spatie\Permission\Models\Role::findOrCreate('secretario', 'web');
        (require database_path('migrations/2026_11_22_090000_add_institutional_documents_to_secretary.php'))->up();

        DB::table('users')->insert(['id' => 1, 'name' => 'Conta', 'email' => 'admin@example.test', 'status' => true, 'created_at' => now(), 'updated_at' => now()]);
        DB::table('tenants')->insert([
            ['id' => 1, 'name' => 'Tenant A', 'slug' => 'tenant-a', 'active' => true, 'created_at' => now(), 'updated_at' => now()],
            ['id' => 2, 'name' => 'Tenant B', 'slug' => 'tenant-b', 'active' => true, 'created_at' => now(), 'updated_at' => now()],
        ]);
        DB::table('tenant_user')->insert(['tenant_id' => 1, 'user_id' => 1, 'status' => true, 'is_admin' => true, 'roles' => json_encode(['secretario']), 'tenant_name' => 'Secretária A', 'created_at' => now(), 'updated_at' => now()]);
        \Spatie\Permission\Models\Role::findOrCreate('admin', 'web');
        DB::table('document_templates')->insert([
            ['id' => 10, 'tenant_id' => 1, 'name' => 'Ata Tenant A', 'type' => 'minutes', 'template_category' => 'custom', 'content' => '', 'is_active' => true, 'created_at' => now(), 'updated_at' => now()],
            ['id' => 20, 'tenant_id' => 2, 'name' => 'Ata Privada Tenant B', 'type' => 'minutes', 'template_category' => 'custom', 'content' => '', 'is_active' => true, 'created_at' => now(), 'updated_at' => now()],
        ]);
        DB::table('generated_documents')->insert([
            ['tenant_id' => 1, 'template_id' => 10, 'title' => 'Reunião A', 'created_at' => now(), 'updated_at' => now()],
            ['tenant_id' => 2, 'template_id' => 20, 'title' => 'Reunião Privada B', 'created_at' => now(), 'updated_at' => now()],
        ]);
    }

    public function test_system_pdf_configuration_has_its_own_catalog_and_preview(): void
    {
        $this->actingAs(User::query()->findOrFail(1))->withSession(['tenant_id' => 1]);
        $payload = [
            'name' => 'Recibo específico', 'paper_size' => 'a4', 'paper_orientation' => 'portrait',
            'is_active' => true, 'visible_sections' => ['items', 'invalid'], 'visible_columns' => ['description'],
            'table_scale' => 90, 'consent_enabled' => false, 'consent_position' => 'after',
            'show_recipient_signature' => true, 'show_representative_signature' => false, 'color_theme' => 'org',
        ];
        $base = '/tenant-a/secretary/system-pdfs';
        $key = '/financial_receipt';
        $this->get($base)->assertOk()->assertSee('Comprovantes e recibos')->assertDontSee('Ata Tenant A');
        $this->get($base.$key.'/edit')->assertOk()->assertSee('Abrir amostra em PDF')->assertSee('id="system-pdf-form"', false);
        $this->postJson($base.$key.'/preview', $payload)->assertOk()->assertHeader('Content-Type', 'application/pdf');
        foreach (['deliveries_associate', 'deliveries_product'] as $report) {
            $this->postJson($base.'/'.$report.'/preview', array_replace($payload, [
                'visible_sections' => ['filters', 'summary_cards', 'deliveries', 'totals'],
                'visible_columns' => \App\Models\DocumentTemplate::getSystemTemplateDefinitions()[$report]['default_columns'],
            ]))->assertOk()->assertHeader('Content-Type', 'application/pdf');
        }
        $header = $this->postJson('/tenant-a/secretary/layouts', [
            'name' => 'Cabeçalho de teste', 'layout_type' => 'header', 'content' => '<p>{{cooperativa.nome}}</p>',
            'estimated_height_mm' => 18, 'is_active' => true,
        ])->assertCreated()->json('id');
        foreach ([
            'project_associate_receipt', 'associate_portal_receipt', 'customer_billing_receipt', 'customer_organization_receipt',
            'associate_receipt_payments', 'service_payment_receipt', 'pdv_receipt',
        ] as $receipt) {
            $definition = \App\Models\DocumentTemplate::getSystemTemplateDefinitions()[$receipt];
            $response = $this->postJson($base.'/'.$receipt.'/preview', array_replace($payload, [
                'visible_sections' => array_keys($definition['sections']),
                'visible_columns' => array_keys($definition['columns'] ?? []),
                'header_layout_id' => $receipt === 'pdv_receipt' ? null : $header, 'consent_enabled' => true,
                'receipt_dates' => ['transaction_mode' => 'custom', 'transaction_date' => '2026-11-21', 'issued_date' => '2026-11-22'],
                'consent_content' => '<p>Declaração de exemplo.</p>',
            ]))->assertOk()->assertHeader('Content-Type', 'application/pdf');
            $this->assertStringStartsWith('%PDF-', $response->getContent());
        }
        $this->assertDatabaseMissing('document_templates', ['name' => $payload['name']]);
        $payload['show_verification_qr'] = false;
        $payload['show_issued_date'] = false;
        $payload['show_generation_timestamp'] = false;
        $payload['receipt_dates'] = ['transaction_mode' => 'blank', 'issued_date' => '2026-11-22'];
        $this->postJson($base.$key, $payload)->assertCreated();
        $template = \App\Models\DocumentTemplate::query()->where('name', $payload['name'])->firstOrFail();
        $this->assertSame(['items'], $template->visible_sections);
        $configuration = app(\App\Services\SystemPdfConfigurationResolver::class)->resolve('pdf.financial-receipt', 1);
        $this->assertFalse($configuration['show_verification_qr']);
        $this->assertFalse($configuration['show_issued_date']);
        $this->assertFalse($configuration['show_generation_timestamp']);
        $this->assertSame($payload['receipt_dates'], $configuration['receipt_dates']);
        $this->get('/tenant-a/secretary/templates/'.$template->id.'/edit')->assertOk()->assertSee('id="system-pdf-form"', false);
        $this->getJson('/tenant-a/secretary/data?kind=templates')->assertOk()->assertJsonMissing(['name' => $payload['name']]);
        $this->postJson($base.$key, $payload)->assertConflict();
    }

    public function test_document_library_pins_published_versions_and_isolates_activations(): void
    {
        Schema::create('sales_projects', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('tenant_id');
            $table->string('title');
            $table->string('type');
            $table->softDeletes();
        });
        DB::table('sales_projects')->insert([
            ['id' => 1, 'tenant_id' => 1, 'title' => 'Projeto A', 'type' => 'PAA'],
            ['id' => 2, 'tenant_id' => 2, 'title' => 'Projeto B', 'type' => 'PAA'],
            ['id' => 3, 'tenant_id' => 1, 'title' => 'Projeto PNAE', 'type' => 'pnae'],
        ]);
        (require database_path('migrations/2024_01_01_000026_create_activity_log_table.php'))->up();
        (require database_path('migrations/2026_02_18_000002_add_tenant_id_to_activity_log.php'))->up();
        (require database_path('migrations/2026_12_03_080000_create_document_preset_library.php'))->up();
        $v1 = \App\Models\DocumentPreset::create([
            'code' => 'paa', 'version' => 1, 'name' => 'Pré-transmissão global', 'category' => 'PAA',
            'type_key' => 'paa_pre_transmission', 'configuration' => ['paper_orientation' => 'landscape'],
        ]);
        $v1->forceFill(['published_at' => now()])->save();
        $v2 = $v1->replicate(['published_at']);
        $v2->fill(['version' => 2, 'configuration' => ['paper_orientation' => 'portrait']])->save();

        $this->actingAs(User::findOrFail(1))->withSession(['tenant_id' => 1]);
        $this->get('/tenant-a/secretary/library')->assertOk()->assertSee('Pré-transmissão global');
        $this->post('/tenant-a/secretary/library/'.$v2->id)->assertNotFound();
        $this->post('/tenant-a/secretary/library/'.$v1->id, ['project_id' => 2])->assertNotFound();
        $this->postJson('/tenant-a/secretary/library/'.$v1->id, ['project_id' => 3])->assertUnprocessable();
        $this->post('/tenant-a/secretary/library/'.$v1->id, ['project_id' => 1])->assertRedirect();
        $this->get('/tenant-a/secretary/library/'.$v1->id.'/preview')->assertOk()->assertHeader('Content-Type', 'application/pdf');

        $resolver = app(\App\Services\SystemPdfConfigurationResolver::class);
        $this->assertNull($resolver->templateForKey('paa_pre_transmission', 1));
        $this->assertNull($resolver->templateForKey('paa_pre_transmission', 2, context: ['sales_project_id' => 1]));
        $this->assertSame('landscape', $resolver->templateForKey('paa_pre_transmission', 1, context: ['sales_project_id' => 1])->paper_orientation);
        $activation = DB::table('document_preset_activations')->where('tenant_id', 1)->value('id');
        $this->delete('/tenant-a/secretary/library/activations/'.$activation)->assertRedirect();
        $this->assertNull($resolver->templateForKey('paa_pre_transmission', 1, context: ['sales_project_id' => 1]));

        $this->expectException(\Illuminate\Validation\ValidationException::class);
        $v1->update(['configuration' => ['paper_orientation' => 'portrait']]);
    }

    public function test_secretary_data_never_returns_another_tenant_documents(): void
    {
        $user = User::query()->findOrFail(1);

        $this->actingAs($user)
            ->withSession(['tenant_id' => 1])
            ->getJson('/tenant-a/secretary/data')
            ->assertOk()
            ->assertJsonPath('summary.documents', 1)
            ->assertJsonFragment(['title' => 'Reunião A'])
            ->assertJsonMissing(['title' => 'Reunião Privada B'])
            ->assertJsonMissing(['name' => 'Ata Privada Tenant B']);
    }

    public function test_secretary_cannot_change_tenant_in_url(): void
    {
        $user = User::query()->findOrFail(1);

        $this->actingAs($user)
            ->withSession(['tenant_id' => 1])
            ->getJson('/tenant-b/secretary/data')
            ->assertForbidden();
    }

    public function test_tenant_member_without_secretary_role_cannot_open_archive(): void
    {
        $user = User::query()->findOrFail(1);
        DB::table('tenant_user')->where('tenant_id', 1)->where('user_id', 1)->update(['roles' => json_encode([]), 'is_admin' => false]);

        $this->actingAs($user)->withSession(['tenant_id' => 1])
            ->getJson('/tenant-a/secretary')
            ->assertForbidden();
    }

    public function test_secretary_cannot_edit_template_from_another_tenant(): void
    {
        $user = User::query()->findOrFail(1);

        $this->actingAs($user)
            ->withSession(['tenant_id' => 1])
            ->get('/tenant-a/secretary/templates/20/edit')
            ->assertNotFound();
    }

    public function test_custom_template_content_is_sanitized_on_the_server(): void
    {
        $user = User::query()->findOrFail(1);

        $response = $this->actingAs($user)
            ->withSession(['tenant_id' => 1])
            ->postJson('/tenant-a/secretary/templates', [
                'name' => 'Ata segura',
                'description' => 'Modelo de reunião',
                'type' => 'minutes',
                'content' => '<h2 onclick="alert(1)">Reunião</h2><script>alert(2)</script><a href="javascript:alert(3)">Abrir</a>',
                'paper_size' => 'a4',
                'paper_orientation' => 'portrait',
                'header_layout_id' => null,
                'footer_layout_id' => null,
                'is_active' => true,
            ]);

        $response->assertCreated();
        $content = (string) DB::table('document_templates')->where('name', 'Ata segura')->value('content');
        $this->assertStringContainsString('Reunião', $content);
        $this->assertStringNotContainsString('onclick', $content);
        $this->assertStringNotContainsString('<script', $content);
        $this->assertStringNotContainsString('javascript:', $content);
    }

    public function test_signed_document_cannot_be_changed_or_deleted(): void
    {
        $user = User::query()->findOrFail(1);
        $documentId = DB::table('generated_documents')->where('tenant_id', 1)->value('id');
        DB::table('generated_documents')->where('id', $documentId)->update(['signed_at' => now(), 'status' => 'signed']);

        $payload = [
            'title' => 'Alterado', 'content' => '<p>Alterado</p>', 'template_id' => 10,
            'paper_size' => 'a4', 'paper_orientation' => 'portrait',
            'header_layout_id' => null, 'footer_layout_id' => null,
        ];

        $this->actingAs($user)->withSession(['tenant_id' => 1])
            ->putJson("/tenant-a/secretary/documents/{$documentId}", $payload)
            ->assertStatus(409);
        $this->actingAs($user)->withSession(['tenant_id' => 1])
            ->deleteJson("/tenant-a/secretary/documents/{$documentId}")
            ->assertStatus(409);
    }

    public function test_layout_is_created_inside_current_tenant_and_sanitized(): void
    {
        $user = User::query()->findOrFail(1);

        $response = $this->actingAs($user)->withSession(['tenant_id' => 1])
            ->postJson('/tenant-a/secretary/layouts', [
                'name' => 'Cabeçalho da ata', 'layout_type' => 'header',
                'content' => '<div onmouseover="alert(1)">{{cooperativa.nome}}<script>alert(2)</script></div>',
                'estimated_height_mm' => 24, 'is_active' => true,
            ]);

        $response->assertCreated();
        $layout = DB::table('pdf_layout_templates')->where('name', 'Cabeçalho da ata')->first();
        $this->assertSame(1, (int) $layout->tenant_id);
        $this->assertStringNotContainsString('onmouseover', $layout->content);
        $this->assertStringNotContainsString('<script', $layout->content);
        $this->getJson('/tenant-a/secretary/layouts/'.$layout->id.'/fragment')->assertOk()
            ->assertJsonPath('html', '<div>{{cooperativa.nome}}</div>');
    }

    public function test_tenant_admin_without_secretary_role_has_access_but_inactive_membership_does_not(): void
    {
        DB::table('tenant_user')->where('tenant_id', 1)->update(['roles' => json_encode([])]);
        $this->actingAs(User::findOrFail(1))->getJson('/tenant-a/secretary/data')->assertOk();
        DB::table('tenant_user')->where('tenant_id', 1)->update(['status' => false]);
        $this->getJson('/tenant-a/secretary/data')->assertForbidden();
    }

    public function test_secretary_without_an_issue_grant_cannot_issue(): void
    {
        DB::table('tenant_user')->where('tenant_id', 1)->update(['is_admin' => false]);
        \Spatie\Permission\Models\Role::findByName('secretario', 'web')->revokePermissionTo('issue_secretary_documents');
        $this->actingAs(User::findOrFail(1))->getJson('/tenant-a/secretary/data')->assertOk();
        $this->postJson('/tenant-a/secretary/documents/1/issue', ['revision' => 1])->assertForbidden();
    }

    public function test_lume_opens_in_the_selected_organization_and_rejects_a_different_one(): void
    {
        foreach (['service_providers', 'associates'] as $table) {
            if (! Schema::hasTable($table)) {
                Schema::create($table, function (Blueprint $table): void {
                    $table->id();
                    $table->unsignedBigInteger('tenant_id');
                    $table->unsignedBigInteger('user_id');
                    $table->boolean('status');
                    $table->softDeletes();
                });
            }
        }
        $editor = $this->actingAs(User::findOrFail(1))->withSession(['tenant_id' => 1])
            ->get('/tenant-a/secretary/documents/create')->assertOk();
        preg_match('/id="dotPanel"[^>]*data-context="([^"]+)"/', $editor->getContent(), $matches);
        $context = json_decode(html_entity_decode($matches[1]), true, flags: JSON_THROW_ON_ERROR);
        self::assertSame('/tenant-a/dot', $context['endpoint']);
        $turn = ['mode' => 'open', 'scope' => $context['scope'], 'page' => $context['page']];
        $this->withCredentials()->withCookie(config('session.cookie'), session()->getId());
        $this->postJson($context['endpoint'], $turn)->assertOk()->assertJsonStructure(['message', 'examples']);
        $this->postJson('/tenant-b/dot', $turn)->assertForbidden();

        $this->withServerVariables(['SCRIPT_NAME' => '/sgc/index.php', 'SCRIPT_FILENAME' => '/var/www/sgc/index.php'])
            ->get('/sgc/tenant-a/secretary/documents/create')->assertOk()
            ->assertSee(json_encode('/sgc/tenant-a/dot'));
    }

    public function test_letter_can_be_previewed_without_creating_a_record_and_draft_can_be_deleted(): void
    {
        $this->actingAs(User::findOrFail(1))->withSession(['tenant_id' => 1]);
        $root = '/tenant-a/secretary/documents';
        $editor = $this->get($root.'/create')->assertOk()->assertSee('data-inline-letter="subject"', false)->assertSee('Fonte do documento')
            ->assertSee('data-placeholder="Escreva o corpo do ofício…"', false)->assertSee('aria-controls="se-tools-paragraph"', false)
            ->assertDontSee('id="se-edit-body"', false)->assertSee('id="se-highlight-color"', false)
            ->assertSee('<dialog id="se-letter-data"', false)->assertSee('<dialog id="se-settings"', false)
            ->assertSee('<h1 class="app-header__title">Secretaria</h1>', false)
            ->assertSee('id="dotVoice"', false)
            ->assertSee('class="se-head" role="toolbar"', false);
        self::assertSame(1, substr_count($editor->getContent(), '<header class="app-header">'));
        self::assertSame(1, substr_count($editor->getContent(), 'id="dotVoice"'));
        self::assertSame(1, substr_count($editor->getContent(), '<dialog id="dotPanel"'));
        $before = DB::table('generated_documents')->count();
        $this->get('/tenant-a/secretary/models/correspondence/preview')->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $payload = $this->letterPayload();
        $payload['layout']['font'] = 'mono';
        $this->postJson($root.'/letter-preview', $payload)->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $this->assertSame($before, DB::table('generated_documents')->count());
        $draft = $this->postJson($root, $payload)->assertCreated()->json('id');
        $this->get($root.'/'.$draft.'/edit')->assertOk()->assertSee('Excluir rascunho');
        $this->deleteJson($root.'/'.$draft)->assertOk();
        $this->assertSoftDeleted('generated_documents', ['id' => $draft]);
    }

    public function test_organization_types_have_independent_numbering_and_preview_does_not_reserve_it(): void
    {
        Storage::fake('local');
        $this->actingAs(User::findOrFail(1))->withSession(['tenant_id' => 1]);
        $root = '/tenant-a/secretary/documents';
        $minutes = array_replace($this->letterPayload(), [
            'type' => 'minutes', 'title' => 'Ata de teste', 'requested_sequence' => 12,
            'content' => '<p>Reunião de {{organization.name}}. Número {{document.number}}.</p>',
            'letter' => ['date' => '2026-11-22'],
        ]);
        $this->get($root.'/create?base=assembly')->assertOk()
            ->assertSee('Ata de assembleia')->assertSee('se-requested-sequence')
            ->assertSee('id="se-page-status"', false)
            ->assertSee('id="letter-layout-header_style"', false);
        $this->postJson($root.'/letter-preview?number_only=1', $minutes)->assertOk()->assertJsonPath('number', '012/2026')->assertJsonPath('next', 1);
        $first = $this->postJson($root, $minutes)->assertCreated()->json('id');
        $second = $this->postJson($root, $minutes)->assertCreated()->json('id');
        $this->postJson($root.'/letter-preview?number_only=1', $minutes)->assertJsonPath('next', 1);
        $this->postJson($root.'/'.$first.'/issue', ['revision' => 1])->assertOk()->assertJsonPath('number', '012/2026');
        $this->postJson($root.'/'.$second.'/issue', ['revision' => 1])->assertUnprocessable()->assertJsonValidationErrors('requested_sequence');
        $this->putJson($root.'/'.$second, array_replace($minutes, ['requested_sequence' => null, 'revision' => 1]))
            ->assertOk()->assertJsonPath('revision', 2);
        $this->postJson($root.'/'.$second.'/issue', ['revision' => 2])->assertOk()->assertJsonPath('number', '013/2026');
        $letter = $this->postJson($root, $this->letterPayload())->assertCreated()->json('id');
        $this->postJson($root.'/'.$letter.'/issue', ['revision' => 1])->assertOk()->assertJsonPath('number', '001/2026/SEC');
        $this->get($root.'/'.$first.'/preview')->assertOk()->assertHeader('Content-Type', 'application/pdf');
    }

    public function test_snippets_are_available_only_to_their_organization(): void
    {
        $this->actingAs(User::findOrFail(1))->withSession(['tenant_id' => 1]);
        $prefix = '/tenant-a/secretary';
        $this->postJson($prefix.'/snippets', ['name' => 'Fecho da coordenação', 'text' => 'Texto da organização A'])->assertCreated();
        $this->get($prefix.'/documents/create')->assertOk()->assertSee('Texto da organização A');
        DB::table('tenant_user')->insert(['tenant_id' => 2, 'user_id' => 1, 'status' => true, 'is_admin' => true]);
        $this->get('/tenant-b/secretary/documents/create')->assertOk()->assertDontSee('Texto da organização A');
    }

    public function test_official_letter_draft_autosave_issue_cancel_duplicate_and_history(): void
    {
        Storage::fake('local');
        $this->actingAs(User::findOrFail(1))->withSession(['tenant_id' => 1]);
        $root = '/tenant-a/secretary';
        $draft = $this->postJson($root.'/documents', $this->letterPayload())->assertCreated()->assertJsonPath('revision', 1)->json('id');
        $url = $root.'/documents/'.$draft;
        $this->get($url.'/edit')->assertOk()->assertSee('Dados do ofício')
            ->assertSee('id="se-paper-header"', false)->assertSee('id="se-paper-footer"', false);
        $this->putJson($url, array_replace($this->letterPayload(), [
            'revision' => 1, 'autosave' => true, 'content' => '<p>Solicitação atualizada para {{recipient.institution}}</p><div style="page-break-after:always"><br></div><p>Página seguinte</p>',
        ]))->assertOk()->assertJsonPath('revision', 2);
        $this->putJson($url, $this->letterPayload() + ['revision' => 1])->assertConflict();
        $this->postJson($url.'/issue', ['revision' => 1])->assertConflict();
        $preview = $this->get($url.'/preview')->assertOk()->assertHeader('Content-Type', 'application/pdf')->getContent();
        $this->assertStringStartsWith('%PDF-', $preview);
        preg_match_all('/\/Type\s*\/Page\b/', $preview, $pages);
        $this->assertGreaterThanOrEqual(2, count($pages[0]));

        $this->postJson($url.'/issue', ['revision' => 2])->assertOk()->assertJsonPath('number', '001/2026/SEC');
        $this->postJson($url.'/issue', ['revision' => 2])->assertOk()->assertJsonPath('number', '001/2026/SEC');
        $archived = $this->get($url.'/preview?download=1')->assertOk()->streamedContent();
        $this->assertStringStartsWith('%PDF-', $archived);
        $this->assertSame('CODEVASF', \App\Models\GeneratedDocument::findOrFail($draft)->variables_used['recipient.institution']);
        $this->putJson($url, $this->letterPayload() + ['revision' => 3])->assertConflict();
        $this->postJson($url.'/cancel', ['reason' => ''])->assertUnprocessable();
        $this->deleteJson($url)->assertConflict();
        $this->postJson($url.'/cancel', ['reason' => 'Substituído por novo ofício.', 'confirmation' => '002/2026/SEC'])
            ->assertUnprocessable()->assertJsonValidationErrors('confirmation');
        $this->postJson($url.'/cancel', ['reason' => 'Substituído por novo ofício.', 'confirmation' => '001/2026/SEC'])->assertOk();
        $this->assertSame($archived, $this->get($url.'/preview')->assertOk()->streamedContent());
        $this->get($url.'/revisions/1')->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $this->get($root.'/documents/create?from_document='.$draft)->assertOk()->assertSee('CODEVASF')->assertDontSee('001/2026/SEC');
        $this->getJson($root.'/data?kind=documents&status=cancelled&search=CODEVASF')->assertOk()->assertJsonPath('documents.data.0.number', '001/2026/SEC');
        $this->assertDatabaseHas('generated_document_revisions', ['generated_document_id' => $draft, 'event' => 'cancelled', 'revision' => 4]);

        $next = $this->postJson($root.'/documents', $this->letterPayload())->assertCreated()->json('id');
        $this->postJson($root.'/documents/'.$next.'/issue', ['revision' => 1])->assertOk()->assertJsonPath('number', '002/2026/SEC');
    }

    public function test_private_images_and_markdown_are_scoped_and_sanitized(): void
    {
        Storage::fake('local');
        $this->actingAs(User::findOrFail(1))->withSession(['tenant_id' => 1]);
        $root = '/tenant-a/secretary';
        $image = $this->postJson($root.'/images', ['image' => UploadedFile::fake()->image('campo.png', 20, 20)])->assertCreated()->json('url');
        $this->get($image)->assertOk()->assertHeader('Content-Type', function_exists('imagewebp') ? 'image/webp' : 'image/png');
        $this->postJson($root.'/images', ['image' => UploadedFile::fake()->image('campo-copia.png', 20, 20)])
            ->assertCreated()->assertJsonPath('url', $image);
        $this->get(str_replace('/tenant-a/', '/tenant-b/', $image))->assertForbidden();
        DB::table('tenant_user')->insert(['tenant_id' => 2, 'user_id' => 1, 'status' => true, 'is_admin' => true]);
        $this->get(str_replace('/tenant-a/', '/tenant-b/', $image))->assertNotFound();
        $this->getJson($root.'/images')->assertJsonFragment(['url' => $image]);
        $draft = $this->postJson($root.'/documents', array_replace($this->letterPayload(), [
            'content' => '<figure><img src="'.$image.'" onerror="alert(1)" alt="Máquina"><figcaption>Máquina</figcaption></figure>'
                .'<img src="https://example.test/tracker.png"><script>danger</script><table><tr><td>Medição</td></tr></table>',
        ]))->assertCreated()->json('id');
        $content = \App\Models\GeneratedDocument::findOrFail($draft)->content;
        $this->assertStringContainsString($image, $content);
        $this->assertStringContainsString('<table>', $content);
        $this->assertStringNotContainsString('tracker.png', $content);
        $this->assertStringNotContainsString('onerror', $content);
        $this->get($root.'/documents/'.$draft.'/preview')->assertOk();
        $this->deleteJson($image)->assertConflict();
        $this->putJson($root.'/documents/'.$draft, array_replace($this->letterPayload(), [
            'content' => '<p>Sem imagem.</p>', 'revision' => 1,
        ]))->assertOk();
        $this->deleteJson($image)->assertConflict();
        $unused = $this->postJson($root.'/images', ['image' => UploadedFile::fake()->image('rascunho.png', 30, 20)])
            ->assertCreated()->json('url');
        $this->getJson($root.'/images?search=rascunho')->assertOk()->assertJsonCount(1, 'images.data');
        $this->deleteJson($unused)->assertOk();
        $this->get($unused)->assertNotFound();
        config(['secretary.image_quota_bytes' => 1]);
        $this->postJson($root.'/images', ['image' => UploadedFile::fake()->image('quota.png', 50, 50)])->assertUnprocessable();
        $markdown = $this->postJson($root.'/markdown', ['markdown' => '**Assunto** <script>perigo</script>'])->assertOk()->json('html');
        $this->assertStringContainsString('<strong>Assunto</strong>', $markdown);
        $this->assertStringNotContainsString('<script>', $markdown);
    }

    public function test_layout_preview_uses_unsaved_columns_and_variables(): void
    {
        $this->actingAs(User::findOrFail(1))->withSession(['tenant_id' => 1]);
        $root = '/tenant-a/secretary/layouts';
        $this->get($root.'/create')->assertOk()->assertSee('se-insert-columns')->assertSee('se-variables-search');
        $this->postJson($root.'/preview', [
            'name' => 'Cabeçalho de amostra', 'layout_type' => 'header',
            'content' => '<table class="se-layout-columns"><tr><td>{{cooperativa.nome}}</td><td>{{document.number}}</td></tr></table>',
            'estimated_height_mm' => 32, 'is_active' => true,
        ])->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $this->assertDatabaseMissing('pdf_layout_templates', ['name' => 'Cabeçalho de amostra']);
    }

    public function test_report_import_requires_delivery_permission_and_uses_the_selected_tenant(): void
    {
        $this->actingAs(User::findOrFail(1))->withSession(['tenant_id' => 1]);
        $root = '/tenant-a/secretary/report-table';
        $this->getJson($root)->assertForbidden();
        DB::table('tenant_user')->where('tenant_id', 1)->where('user_id', 1)
            ->update(['roles' => json_encode(['secretario', 'registrador_entregas'])]);
        Schema::create('sales_projects', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('tenant_id');
            $table->string('title');
            $table->softDeletes();
        });
        DB::table('sales_projects')->insert([
            ['id' => 10, 'tenant_id' => 1, 'title' => 'Projeto local'],
            ['id' => 20, 'tenant_id' => 2, 'title' => 'Projeto de outra organização'],
        ]);
        $this->getJson($root)->assertOk()->assertJsonCount(1)->assertJsonPath('0.id', 10);
        $filters = ['type' => 'customer', 'date_from' => '2026-11-01', 'date_to' => '2026-11-28'];
        $this->postJson($root, $filters + ['project' => 20])->assertNotFound();
        $this->mock(\App\Services\DeliveryReportService::class, fn ($service) => $service->shouldReceive('build')
            ->once()->andReturn(['groups' => collect([['deliveries' => collect([[
                'date' => '25/11/2026', 'customer' => 'Escola local', 'product' => 'Banana',
                'distributed_quantity' => 40, 'unit' => 'kg', 'gross' => 200,
            ]])]])]));
        $this->postJson($root, $filters + ['project' => 10])->assertOk()
            ->assertJsonPath('headings.1', 'Cliente')->assertJsonPath('rows.0.1', 'Escola local')
            ->assertJsonPath('rows.0.4', 'R$ 200,00');
    }

    public function test_default_template_and_pdf_storage_failure_can_be_retried(): void
    {
        $disk = Storage::fake('local');
        $this->actingAs(User::findOrFail(1))->withSession(['tenant_id' => 1]);
        $root = '/tenant-a/secretary';
        $template = [
            'name' => 'Correspondência da Diretoria', 'description' => 'Modelo padrão', 'type' => 'official_letter',
            'content' => '<p>Modelo da Diretoria</p>', 'paper_size' => 'a4', 'paper_orientation' => 'portrait',
            'is_active' => true, 'layout' => array_replace(\App\Services\OfficialLetterService::LAYOUT, ['default' => true, 'department' => 'Diretoria']),
        ];
        $created = $this->postJson($root.'/templates', $template)->assertCreated()->json('id');
        $this->get($root.'/documents/create')->assertOk()->assertSee('Modelo da Diretoria');
        $this->get($root.'/templates/'.$created.'/preview')->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $draft = $this->postJson($root.'/documents', $this->letterPayload() + ['template_id' => $created])->assertCreated()->json('id');
        $url = $root.'/documents/'.$draft.'/issue';

        $failingDisk = \Mockery::mock(\Illuminate\Filesystem\FilesystemAdapter::class);
        $failingDisk->shouldReceive('put')->once()->andReturn(false);
        $failingDisk->shouldReceive('delete')->once()->andReturn(true);
        app('filesystem')->set('local', $failingDisk);
        $this->postJson($url, ['revision' => 1])->assertStatus(507);
        $this->assertDatabaseHas('generated_documents', ['id' => $draft, 'status' => 'draft', 'institutional_sequence' => null]);
        $this->assertDatabaseMissing('generated_document_revisions', ['generated_document_id' => $draft, 'event' => 'issued']);

        app('filesystem')->set('local', $disk);
        $this->postJson($url, ['revision' => 1])->assertOk()->assertJsonPath('number', '001/2026/SEC');
        $preview = $root.'/documents/'.$draft.'/preview';
        $original = $this->get($preview)->assertOk()->streamedContent();
        $this->putJson($root.'/templates/'.$created, array_replace($template, ['content' => '<p>Novo modelo</p>']))->assertOk();
        $this->assertSame($original, $this->get($preview)->assertOk()->streamedContent());
    }

    private function letterPayload(): array
    {
        return [
            'title' => 'Manutenção de equipamentos', 'content' => '<p>Solicitamos a manutenção dos equipamentos.</p>',
            'paper_size' => 'a4', 'paper_orientation' => 'portrait',
            'letter' => ['institution' => 'CODEVASF', 'subject' => 'Manutenção', 'city' => 'Miravânia',
                'date' => '2026-11-22', 'salutation' => 'Prezados Senhores,', 'closing' => 'Atenciosamente,',
                'signatory' => 'Ana de Souza', 'signatory_position' => 'Presidente'],
            'layout' => array_replace(\App\Services\OfficialLetterService::LAYOUT, [
                'sector' => 'SEC', 'header_name' => 'Associação de Teste', 'footer' => 'Secretaria institucional',
            ]),
        ];
    }
}
