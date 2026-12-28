<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

class KeyboardSuggestionsSecurityTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        foreach ([
            'activity_log',
            'sales_projects',
            'services',
            'customers',
            'associates',
            'products',
            'model_has_permissions',
            'model_has_roles',
            'role_has_permissions',
            'permissions',
            'roles',
            'tenant_user',
            'tenants',
            'users',
        ] as $table) {
            Schema::dropIfExists($table);
        }

        $this->createSchema();
        $this->seedData();
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    private function createSchema(): void
    {
        Schema::create('users', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('email')->unique();
            $table->string('password');
            $table->rememberToken();
            $table->softDeletes();
            $table->timestamps();
        });

        Schema::create('tenants', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('slug')->unique();
            $table->boolean('status')->default(true);
            $table->softDeletes();
            $table->timestamps();
        });

        Schema::create('tenant_user', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('tenant_id');
            $table->unsignedBigInteger('user_id');
            $table->string('tenant_name')->nullable();
            $table->json('roles')->nullable();
            $table->boolean('status')->default(true);
            $table->timestamps();
        });

        Schema::create('roles', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('guard_name');
            $table->unsignedBigInteger('tenant_id')->nullable();
            $table->timestamps();
        });

        Schema::create('permissions', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('guard_name');
            $table->timestamps();
        });

        Schema::create('model_has_roles', function (Blueprint $table) {
            $table->unsignedBigInteger('role_id');
            $table->string('model_type');
            $table->unsignedBigInteger('model_id');
            $table->unsignedBigInteger('tenant_id')->nullable();
        });

        Schema::create('model_has_permissions', function (Blueprint $table) {
            $table->unsignedBigInteger('permission_id');
            $table->string('model_type');
            $table->unsignedBigInteger('model_id');
            $table->unsignedBigInteger('tenant_id')->nullable();
        });

        Schema::create('role_has_permissions', function (Blueprint $table) {
            $table->unsignedBigInteger('permission_id');
            $table->unsignedBigInteger('role_id');
        });

        Schema::create('products', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('tenant_id');
            $table->string('name');
            $table->string('unit')->nullable();
            $table->boolean('status')->default(true);
            $table->softDeletes();
            $table->timestamps();
        });

        Schema::create('associates', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('tenant_id');
            $table->unsignedBigInteger('user_id');
            $table->string('nickname')->nullable();
            $table->string('cpf_cnpj')->nullable();
            $table->string('phone')->nullable();
            $table->string('pix_key')->nullable();
            $table->string('bank_account')->nullable();
            $table->softDeletes();
            $table->timestamps();
        });

        Schema::create('customers', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('tenant_id');
            $table->string('name');
            $table->string('trade_name')->nullable();
            $table->string('cnpj')->nullable();
            $table->string('email')->nullable();
            $table->string('phone')->nullable();
            $table->string('district')->nullable();
            $table->string('city')->nullable();
            $table->boolean('status')->default(true);
            $table->softDeletes();
            $table->timestamps();
        });

        Schema::create('services', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('tenant_id');
            $table->string('name');
            $table->boolean('status')->default(true);
            $table->softDeletes();
            $table->timestamps();
        });

        Schema::create('sales_projects', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('tenant_id');
            $table->string('title');
            $table->string('code')->nullable();
            $table->string('status')->nullable();
            $table->softDeletes();
            $table->timestamps();
        });
    }

    private function seedData(): void
    {
        DB::table('tenants')->insert([
            ['id' => 1, 'name' => 'Org Alfa', 'slug' => 'org-alfa', 'status' => true],
            ['id' => 2, 'name' => 'Org Beta', 'slug' => 'org-beta', 'status' => true],
        ]);

        DB::table('users')->insert([
            ['id' => 1, 'name' => 'Admin Alfa', 'email' => 'admin@alfa.test', 'password' => bcrypt('secret')],
            ['id' => 2, 'name' => 'Maria da Roça', 'email' => 'maria@alfa.test', 'password' => bcrypt('secret')],
            ['id' => 3, 'name' => 'Membro Simples', 'email' => 'membro@alfa.test', 'password' => bcrypt('secret')],
            ['id' => 4, 'name' => 'Produtor Beta', 'email' => 'beta@beta.test', 'password' => bcrypt('secret')],
        ]);

        DB::table('tenant_user')->insert([
            ['tenant_id' => 1, 'user_id' => 1, 'tenant_name' => 'Admin Alfa', 'roles' => json_encode(['admin']), 'status' => true],
            ['tenant_id' => 1, 'user_id' => 2, 'tenant_name' => 'Maria Produtora', 'roles' => json_encode(['associado']), 'status' => true],
            ['tenant_id' => 1, 'user_id' => 3, 'tenant_name' => 'Membro Simples', 'roles' => json_encode(['associado']), 'status' => true],
            ['tenant_id' => 2, 'user_id' => 4, 'tenant_name' => 'Produtor Beta', 'roles' => json_encode(['admin']), 'status' => true],
        ]);

        DB::table('products')->insert([
            ['tenant_id' => 1, 'name' => 'Banana Prata', 'unit' => 'kg', 'status' => true, 'deleted_at' => null],
            ['tenant_id' => 2, 'name' => 'Banana Terra Beta', 'unit' => 'kg', 'status' => true, 'deleted_at' => null],
            ['tenant_id' => 1, 'name' => 'Banana Inativa', 'unit' => 'kg', 'status' => false, 'deleted_at' => null],
        ]);

        DB::table('associates')->insert([
            [
                'tenant_id' => 1,
                'user_id' => 2,
                'nickname' => 'Dona Maria',
                'cpf_cnpj' => '111.222.333-44',
                'phone' => '38999998888',
                'pix_key' => 'pix-secreto@alfa.test',
                'bank_account' => '998877-6',
                'deleted_at' => null,
            ],
            [
                'tenant_id' => 2,
                'user_id' => 4,
                'nickname' => 'Beta Man',
                'cpf_cnpj' => '555.666.777-88',
                'phone' => '38988887777',
                'pix_key' => 'pix-secreto@beta.test',
                'bank_account' => '112233-4',
                'deleted_at' => null,
            ],
        ]);

        DB::table('customers')->insert([
            [
                'tenant_id' => 1,
                'name' => 'Escola Estadual Central',
                'trade_name' => 'Escola Central',
                'cnpj' => '12.345.678/0001-99',
                'email' => 'escola@alfa.test',
                'phone' => '3832110000',
                'district' => 'Centro',
                'city' => 'Miravânia',
                'status' => true,
                'deleted_at' => null,
            ],
            [
                'tenant_id' => 2,
                'name' => 'Creche Beta',
                'trade_name' => 'Creche Beta',
                'cnpj' => '98.765.432/0001-00',
                'email' => 'creche@beta.test',
                'phone' => '3832119999',
                'district' => 'Norte',
                'city' => 'Januária',
                'status' => true,
                'deleted_at' => null,
            ],
        ]);

        DB::table('services')->insert([
            ['tenant_id' => 1, 'name' => 'Aração com Trator', 'status' => true, 'deleted_at' => null],
            ['tenant_id' => 1, 'name' => 'Serviço Desativado', 'status' => false, 'deleted_at' => null],
            ['tenant_id' => 2, 'name' => 'Serviço Beta', 'status' => true, 'deleted_at' => null],
        ]);

        DB::table('sales_projects')->insert([
            ['tenant_id' => 1, 'title' => 'PAA Miravânia 2026', 'code' => 'PAA-2026-01', 'status' => 'active', 'deleted_at' => null],
            ['tenant_id' => 1, 'title' => 'PNAE Excluído', 'code' => 'PNAE-DEL', 'status' => 'active', 'deleted_at' => now()],
            ['tenant_id' => 2, 'title' => 'PAA Beta Secreto', 'code' => 'BETA-01', 'status' => 'active', 'deleted_at' => null],
        ]);
    }

    public function test_suggestions_are_strictly_scoped_to_active_tenant_and_never_leak_pii(): void
    {
        $admin = User::query()->findOrFail(1);

        $productRes = $this->actingAs($admin)
            ->withSession(['tenant_id' => 1])
            ->getJson('/org-alfa/sgc-keyboard/suggestions?context=product&q=Banana');

        $productRes->assertOk()
            ->assertHeader('Cache-Control', 'max-age=0, no-store, private')
            ->assertJsonCount(1, 'items')
            ->assertJsonPath('items.0.value', 'Banana Prata');

        $assocRes = $this->actingAs($admin)
            ->withSession(['tenant_id' => 1])
            ->getJson('/org-alfa/sgc-keyboard/suggestions?context=associate&q=Maria');

        $assocRes->assertOk()
            ->assertJsonCount(1, 'items')
            ->assertJsonPath('items.0.value', 'Maria Produtora')
            ->assertJsonPath('items.0.meta', 'Dona Maria');

        $body = $assocRes->getContent();
        $this->assertStringNotContainsString('111.222.333-44', $body);
        $this->assertStringNotContainsString('38999998888', $body);
        $this->assertStringNotContainsString('pix-secreto', $body);
        $this->assertStringNotContainsString('998877-6', $body);
        $this->assertStringNotContainsString('Beta Man', $body);

        $serviceRes = $this->actingAs($admin)
            ->withSession(['tenant_id' => 1])
            ->getJson('/org-alfa/sgc-keyboard/suggestions?context=service');

        $serviceRes->assertOk()
            ->assertJsonCount(1, 'items')
            ->assertJsonPath('items.0.value', 'Aração com Trator');
    }

    public function test_non_directory_member_cannot_enumerate_associates_customers_or_addresses(): void
    {
        $member = User::query()->findOrFail(3);

        $this->actingAs($member)
            ->withSession(['tenant_id' => 1])
            ->getJson('/org-alfa/sgc-keyboard/suggestions?context=associate')
            ->assertOk()
            ->assertJsonCount(0, 'items');

        $this->actingAs($member)
            ->withSession(['tenant_id' => 1])
            ->getJson('/org-alfa/sgc-keyboard/suggestions?context=customer')
            ->assertOk()
            ->assertJsonCount(0, 'items');

        $this->actingAs($member)
            ->withSession(['tenant_id' => 1])
            ->getJson('/org-alfa/sgc-keyboard/suggestions?context=address')
            ->assertOk()
            ->assertJsonCount(0, 'items');
    }

    public function test_cross_tenant_member_is_denied_and_kill_switch_returns_404(): void
    {
        $admin = User::query()->findOrFail(1);

        $this->actingAs($admin)
            ->withSession(['tenant_id' => 1])
            ->getJson('/org-beta/sgc-keyboard/suggestions?context=product')
            ->assertForbidden();

        config(['sgc_keyboard.enabled' => false]);

        $this->actingAs($admin)
            ->withSession(['tenant_id' => 1])
            ->getJson('/org-alfa/sgc-keyboard/suggestions?context=product')
            ->assertNotFound();
    }

    public function test_project_context_and_module_ordering_respect_tenant_and_role_isolation(): void
    {
        $admin = User::query()->findOrFail(1);
        $member = User::query()->findOrFail(3);

        $projectRes = $this->actingAs($admin)
            ->withSession(['tenant_id' => 1])
            ->getJson('/org-alfa/sgc-keyboard/suggestions?context=project&q=PAA');

        $projectRes->assertOk()
            ->assertJsonCount(1, 'items')
            ->assertJsonPath('items.0.value', 'PAA Miravânia 2026')
            ->assertJsonPath('items.0.meta', 'PAA-2026-01')
            ->assertJsonPath('items.0.category', 'Projeto');

        $this->assertStringNotContainsString('PAA Beta Secreto', $projectRes->getContent());
        $this->assertStringNotContainsString('PNAE Excluído', $projectRes->getContent());

        // Membro sem papel de diretório não pode enumerar projetos
        $this->actingAs($member)
            ->withSession(['tenant_id' => 1])
            ->getJson('/org-alfa/sgc-keyboard/suggestions?context=project')
            ->assertOk()
            ->assertJsonCount(0, 'items');

        // module=accounting prioriza projetos/clientes
        $accountingGeneral = $this->actingAs($admin)
            ->withSession(['tenant_id' => 1])
            ->getJson('/org-alfa/sgc-keyboard/suggestions?context=general&module=accounting&limit=4');

        $accountingGeneral->assertOk()
            ->assertJsonPath('module', 'accounting')
            ->assertJsonPath('items.0.category', 'Projeto')
            ->assertJsonPath('items.0.value', 'PAA Miravânia 2026');

        // module=services prioriza serviços/associados
        $servicesGeneral = $this->actingAs($admin)
            ->withSession(['tenant_id' => 1])
            ->getJson('/org-alfa/sgc-keyboard/suggestions?context=general&module=services&limit=4');

        $servicesGeneral->assertOk()
            ->assertJsonPath('module', 'services')
            ->assertJsonPath('items.0.category', 'Serviço')
            ->assertJsonPath('items.0.value', 'Aração com Trator');

        // module=general não retorna produtos/associados/clientes em buscas genéricas
        $genericGeneral = $this->actingAs($admin)
            ->withSession(['tenant_id' => 1])
            ->getJson('/org-alfa/sgc-keyboard/suggestions?context=general&module=general&q=a');

        $genericGeneral->assertOk()
            ->assertJsonCount(0, 'items');
    }
}
