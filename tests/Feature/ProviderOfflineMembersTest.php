<?php

namespace Tests\Feature;

use App\Http\Controllers\Provider\ServiceProviderPortalController;
use App\Models\Tenant;
use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\URL;
use Tests\TestCase;

class ProviderOfflineMembersTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        foreach ([
            'activity_log',
            'service_executions',
            'service_orders',
            'service_provider_version_rates',
            'service_version_fields',
            'service_versions',
            'service_provider_services',
            'services',
            'service_providers',
            'associates',
            'model_has_roles',
            'model_has_permissions',
            'role_has_permissions',
            'permissions',
            'roles',
            'tenant_user',
            'tenants',
            'users',
        ] as $table) {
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

        Schema::create('tenants', function (Blueprint $t) {
            $t->id();
            $t->string('name');
            $t->string('slug')->unique();
            $t->string('logo')->nullable();
            $t->boolean('status')->default(true);
            $t->timestamps();
            $t->softDeletes();
        });

        Schema::create('users', function (Blueprint $t) {
            $t->id();
            $t->string('name');
            $t->string('email')->unique();
            $t->string('password')->nullable();
            $t->boolean('status')->default(true);
            $t->string('webauthn_user_handle', 43)->nullable()->unique();
            $t->timestamps();
            $t->softDeletes();
        });

        Schema::create('tenant_user', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('tenant_id');
            $t->unsignedBigInteger('user_id');
            $t->string('tenant_name')->nullable();
            $t->boolean('is_active')->default(true);
            $t->timestamps();
        });

        Schema::create('permissions', function (Blueprint $t) {
            $t->id();
            $t->string('name');
            $t->string('guard_name');
            $t->timestamps();
        });

        Schema::create('roles', function (Blueprint $t) {
            $t->id();
            $t->string('name');
            $t->string('guard_name');
            $t->timestamps();
        });

        Schema::create('model_has_permissions', function (Blueprint $t) {
            $t->unsignedBigInteger('permission_id');
            $t->string('model_type');
            $t->unsignedBigInteger('model_id');
        });

        Schema::create('model_has_roles', function (Blueprint $t) {
            $t->unsignedBigInteger('role_id');
            $t->string('model_type');
            $t->unsignedBigInteger('model_id');
        });

        Schema::create('role_has_permissions', function (Blueprint $t) {
            $t->unsignedBigInteger('permission_id');
            $t->unsignedBigInteger('role_id');
        });

        Schema::create('service_providers', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('tenant_id');
            $t->unsignedBigInteger('user_id')->nullable();
            $t->string('name');
            $t->boolean('status')->default(true);
            $t->timestamps();
            $t->softDeletes();
        });

        Schema::create('services', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('tenant_id');
            $t->string('name');
            $t->unsignedBigInteger('current_version_id')->nullable();
            $t->boolean('status')->default(true);
            $t->timestamps();
            $t->softDeletes();
        });

        Schema::create('service_provider_services', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('service_provider_id');
            $t->unsignedBigInteger('service_id');
            $t->decimal('provider_hourly_rate', 14, 2)->nullable();
            $t->decimal('provider_daily_rate', 14, 2)->nullable();
            $t->decimal('provider_unit_rate', 14, 2)->nullable();
            $t->boolean('status')->default(true);
            $t->text('notes')->nullable();
            $t->timestamps();
        });

        Schema::create('service_versions', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('tenant_id');
            $t->unsignedBigInteger('service_id');
            $t->unsignedInteger('version')->default(1);
            $t->string('status')->default('published');
            $t->string('category')->nullable();
            $t->string('unit')->default('hora');
            $t->string('review_mode')->default('automatic');
            $t->boolean('allow_provider_create_order')->default(true);
            $t->boolean('members_only')->default(false);
            $t->string('customer_pricing_method')->default('quantity_x_rate');
            $t->decimal('customer_rate', 14, 4)->nullable();
            $t->decimal('customer_percentage', 8, 4)->nullable();
            $t->boolean('receivable_enabled')->default(true);
            $t->string('provider_pricing_method')->nullable();
            $t->decimal('default_provider_rate', 14, 4)->nullable();
            $t->decimal('provider_percentage', 8, 4)->nullable();
            $t->boolean('payable_enabled')->default(true);
            $t->json('execution_config')->nullable();
            $t->json('financial_config')->nullable();
            $t->json('evidence_config')->nullable();
            $t->json('document_config')->nullable();
            $t->string('snapshot_hash')->nullable();
            $t->timestamps();
        });

        Schema::create('service_version_fields', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('tenant_id');
            $t->unsignedBigInteger('service_version_id');
            $t->string('key');
            $t->string('label');
            $t->string('type');
            $t->string('phase');
            $t->unsignedInteger('sort_order')->default(0);
            $t->boolean('required')->default(false);
            $t->boolean('visible_to_provider')->default(true);
            $t->boolean('editable_by_provider')->default(true);
            $t->boolean('visible_to_management')->default(true);
            $t->timestamps();
        });

        Schema::create('service_provider_version_rates', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('tenant_id');
            $t->unsignedBigInteger('service_version_id');
            $t->unsignedBigInteger('service_provider_id');
            $t->string('calculation_method')->default('quantity_x_rate');
            $t->decimal('rate', 14, 4)->nullable();
            $t->decimal('percentage', 8, 4)->nullable();
            $t->decimal('fixed_amount', 14, 2)->nullable();
            $t->boolean('active')->default(true);
            $t->timestamps();
        });

        Schema::create('service_orders', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('tenant_id');
            $t->string('number');
            $t->unsignedBigInteger('service_id');
            $t->unsignedBigInteger('service_version_id');
            $t->unsignedBigInteger('service_provider_id')->nullable();
            $t->unsignedBigInteger('associate_id')->nullable();
            $t->string('operational_status')->default('scheduled');
            $t->string('status')->default('scheduled');
            $t->date('execution_date')->nullable();
            $t->date('scheduled_date')->nullable();
            $t->dateTime('scheduled_at')->nullable();
            $t->timestamps();
            $t->softDeletes();
        });

        Schema::create('service_executions', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('tenant_id');
            $t->unsignedBigInteger('service_order_id');
            $t->string('status')->default('draft');
            $t->timestamps();
        });

        Schema::create('associates', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('tenant_id');
            $t->unsignedBigInteger('user_id')->nullable();
            $t->string('nickname')->nullable();
            $t->string('cpf_cnpj')->nullable();
            $t->string('rg')->nullable();
            $t->string('dap_caf')->nullable();
            $t->date('dap_caf_expiry')->nullable();
            $t->string('address')->nullable();
            $t->string('phone')->nullable();
            $t->string('whatsapp')->nullable();
            $t->string('bank_name')->nullable();
            $t->string('bank_agency')->nullable();
            $t->string('bank_account')->nullable();
            $t->string('pix_key')->nullable();
            $t->date('birth_date')->nullable();
            $t->timestamps();
            $t->softDeletes();
        });
    }

    public function test_offline_data_returns_active_tenant_members_without_pii_even_when_service_is_not_members_only(): void
    {
        $tenant = Tenant::forceCreate(['id' => 1, 'name' => 'Associação Campo', 'slug' => 'coop', 'status' => true]);
        $otherTenant = Tenant::forceCreate(['id' => 2, 'name' => 'Outra Org', 'slug' => 'other', 'status' => true]);

        $providerUser = User::forceCreate([
            'id' => 10,
            'name' => 'Prestador Teste',
            'email' => 'provider@example.test',
            'status' => true,
        ]);
        $providerId = DB::table('service_providers')->insertGetId([
            'tenant_id' => $tenant->id,
            'user_id' => $providerUser->id,
            'name' => 'Tratorista',
            'status' => true,
        ]);
        $serviceId = DB::table('services')->insertGetId([
            'tenant_id' => $tenant->id,
            'name' => 'Hora Trator',
            'status' => true,
        ]);
        DB::table('service_provider_services')->insert([
            'service_provider_id' => $providerId,
            'service_id' => $serviceId,
            'status' => true,
        ]);
        $versionId = DB::table('service_versions')->insertGetId([
            'tenant_id' => $tenant->id,
            'service_id' => $serviceId,
            'version' => 1,
            'status' => 'published',
            'unit' => 'hora',
            'allow_provider_create_order' => true,
            'members_only' => false,
            'customer_pricing_method' => 'quantity_x_rate',
            'customer_rate' => 150,
            'provider_pricing_method' => 'quantity_x_rate',
            'default_provider_rate' => 50,
        ]);
        DB::table('services')->where('id', $serviceId)->update(['current_version_id' => $versionId]);

        // Active member with nickname + tenant_name + valid WhatsApp + sensitive PII sentinels
        $activeWithNickname = User::forceCreate([
            'id' => 20,
            'name' => 'Global Name Should Not Leak',
            'email' => 'maria.secret@example.test',
            'status' => true,
        ]);
        DB::table('tenant_user')->insert([
            'tenant_id' => $tenant->id,
            'user_id' => $activeWithNickname->id,
            'tenant_name' => 'Maria Silva',
            'is_active' => true,
        ]);
        $mariaId = DB::table('associates')->insertGetId([
            'tenant_id' => $tenant->id,
            'user_id' => $activeWithNickname->id,
            'nickname' => 'Dona Maria',
            'whatsapp' => '(38) 99999-1111',
            'phone' => '3833330001',
            'cpf_cnpj' => '12345678909',
            'rg' => 'MG-99887766',
            'dap_caf' => 'CAF-SECRET-123',
            'address' => 'Fazenda Segredo Km 9',
            'bank_name' => 'Banco Secreto',
            'bank_agency' => '0001-9',
            'bank_account' => '987654-3',
            'pix_key' => 'pix.secret@example.test',
            'birth_date' => '1980-05-12',
        ]);

        // Active member with ONLY phone (no WhatsApp) -> must NOT fall back to phone
        $activePhoneOnly = User::forceCreate([
            'id' => 21,
            'name' => 'Ana Global',
            'email' => 'ana.secret@example.test',
            'status' => true,
        ]);
        DB::table('tenant_user')->insert([
            'tenant_id' => $tenant->id,
            'user_id' => $activePhoneOnly->id,
            'tenant_name' => 'Ana Souza',
            'is_active' => true,
        ]);
        $anaId = DB::table('associates')->insertGetId([
            'tenant_id' => $tenant->id,
            'user_id' => $activePhoneOnly->id,
            'nickname' => null,
            'whatsapp' => null,
            'phone' => '(38) 98888-2222',
            'cpf_cnpj' => '98765432100',
        ]);

        // Active member with empty tenant_name + nickname -> uses nickname cleanly without placeholder
        $activeNicknameOnly = User::forceCreate([
            'id' => 22,
            'name' => 'Global Placeholder',
            'email' => 'ze.secret@example.test',
            'status' => true,
        ]);
        DB::table('tenant_user')->insert([
            'tenant_id' => $tenant->id,
            'user_id' => $activeNicknameOnly->id,
            'tenant_name' => '',
            'is_active' => true,
        ]);
        $zeId = DB::table('associates')->insertGetId([
            'tenant_id' => $tenant->id,
            'user_id' => $activeNicknameOnly->id,
            'nickname' => 'Zé do Vale',
            'whatsapp' => '38999', // too short -> null
        ]);

        // Inactive member (must be excluded)
        $inactiveUser = User::forceCreate([
            'id' => 23,
            'name' => 'Inativo',
            'email' => 'inativo@example.test',
            'status' => false,
        ]);
        DB::table('tenant_user')->insert([
            'tenant_id' => $tenant->id,
            'user_id' => $inactiveUser->id,
            'tenant_name' => 'Membro Inativo',
            'is_active' => false,
        ]);
        DB::table('associates')->insert([
            'tenant_id' => $tenant->id,
            'user_id' => $inactiveUser->id,
            'nickname' => 'Inativo',
            'whatsapp' => '38999993333',
        ]);

        // Member from another tenant (must be excluded)
        $otherUser = User::forceCreate([
            'id' => 24,
            'name' => 'Outro',
            'email' => 'outro@example.test',
            'status' => true,
        ]);
        DB::table('tenant_user')->insert([
            'tenant_id' => $otherTenant->id,
            'user_id' => $otherUser->id,
            'tenant_name' => 'Membro Outra Org',
            'is_active' => true,
        ]);
        DB::table('associates')->insert([
            'tenant_id' => $otherTenant->id,
            'user_id' => $otherUser->id,
            'nickname' => 'Outro Tenant',
            'whatsapp' => '38999994444',
        ]);

        // Simulate authenticated request bound to $providerUser and CSRF token
        $this->actingAs($providerUser);
        $request = Request::create('/coop/provider/offline/data', 'GET');
        $request->setUserResolver(fn () => $providerUser);
        $request->setLaravelSession($this->app['session.store']);
        URL::forceRootUrl('http://localhost');

        $response = app(ServiceProviderPortalController::class)->offlineData($request, $tenant);
        $this->assertSame(200, $response->getStatusCode());

        $raw = (string) $response->getContent();
        $data = $response->getData(true);

        $this->assertSame(2, $data['membersVersion']);
        $this->assertCount(3, $data['members']);

        // Sorted alphabetically with SORT_NATURAL | SORT_FLAG_CASE
        $this->assertSame([
            [
                'id' => $anaId,
                'name' => 'Ana Souza',
                'beneficiary' => 'Ana Souza',
                'whatsapp' => null,
            ],
            [
                'id' => $mariaId,
                'name' => 'Dona Maria · Maria Silva',
                'beneficiary' => 'Maria Silva',
                'whatsapp' => '38999991111',
            ],
            [
                'id' => $zeId,
                'name' => 'Zé do Vale',
                'beneficiary' => 'Zé do Vale',
                'whatsapp' => null,
            ],
        ], $data['members']);

        foreach ($data['members'] as $member) {
            $this->assertSame(['id', 'name', 'beneficiary', 'whatsapp'], array_keys($member));
        }

        // Strict PII boundary assertions: no sensitive keys or sentinel values anywhere in response
        foreach ([
            '"cpf_cnpj"',
            '"rg"',
            '"dap_caf"',
            '"address"',
            '"phone"',
            '"pix_key"',
            '"bank_name"',
            '"bank_agency"',
            '"bank_account"',
            '"birth_date"',
            '12345678909',
            '98765432100',
            'MG-99887766',
            'CAF-SECRET-123',
            'Fazenda Segredo Km 9',
            'Banco Secreto',
            '987654-3',
            'pix.secret@example.test',
            'maria.secret@example.test',
            'ana.secret@example.test',
            '3833330001',
            '38988882222',
            '98888-2222',
            '1980-05-12',
            'Membro Inativo',
            'Membro Outra Org',
            'Membro sem nome cadastrado',
            'Membro nao identificado',
        ] as $forbidden) {
            $this->assertStringNotContainsString($forbidden, $raw);
        }
    }
}
