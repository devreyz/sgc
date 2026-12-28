<?php

namespace Tests\Feature;

use App\Models\TenantUser;
use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Tests\TestCase;

class HubDeliveryDayTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        foreach ([
            'activity_log',
            'production_deliveries',
            'sales_projects',
            'products',
            'global_products',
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

        Schema::create('users', function (Blueprint $t) {
            $t->id();
            $t->string('name')->nullable();
            $t->string('email')->nullable()->unique();
            $t->string('password')->nullable();
            $t->boolean('status')->default(true);
            $t->string('webauthn_user_handle', 43)->nullable()->unique();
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
            $t->string('tenant_name')->nullable();
            $t->string('tenant_password')->nullable();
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

        Schema::create('associates', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('tenant_id');
            $t->unsignedBigInteger('user_id')->nullable();
            $t->string('nickname')->nullable();
            $t->timestamps();
            $t->softDeletes();
        });

        Schema::create('global_products', function (Blueprint $t) {
            $t->id();
            $t->string('name');
            $t->string('icon_key')->nullable();
            $t->timestamps();
        });

        Schema::create('products', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('tenant_id');
            $t->unsignedBigInteger('global_product_id')->nullable();
            $t->string('name');
            $t->string('unit')->default('kg');
            $t->string('icon_key')->nullable();
            $t->timestamps();
            $t->softDeletes();
        });

        Schema::create('sales_projects', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('tenant_id');
            $t->string('title');
            $t->timestamps();
            $t->softDeletes();
        });

        Schema::create('production_deliveries', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('tenant_id');
            $t->unsignedBigInteger('parent_delivery_id')->nullable();
            $t->unsignedBigInteger('sales_project_id')->nullable();
            $t->unsignedBigInteger('associate_id')->nullable();
            $t->unsignedBigInteger('product_id')->nullable();
            $t->date('delivery_date');
            $t->decimal('quantity', 12, 4)->default(0);
            $t->string('status')->default('approved');
            $t->text('notes')->nullable();
            $t->timestamps();
            $t->softDeletes();
        });
    }

    public function test_accounting_access_view_compiles_without_inline_php_section_bug(): void
    {
        $source = file_get_contents(resource_path('views/accounting/access/index.blade.php'));
        $compiled = Blade::compileString($source);

        $this->assertDoesNotMatchRegularExpression('/<\?php\s*\(/', $compiled);
        $this->assertStringContainsString("startSection('content')", $compiled);
        $this->assertStringContainsString('stopSection()', $compiled);
    }

    public function test_delivery_day_endpoint_respects_tenant_and_role_isolation(): void
    {
        $tenantId = DB::table('tenants')->insertGetId([
            'name' => 'Associação Teste',
            'slug' => 'assoc-teste',
            'active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $memberUser = User::query()->create(['name' => 'Maria Produtora', 'email' => 'maria@example.test', 'password' => bcrypt('secret'), 'status' => true]);
        $otherUser = User::query()->create(['name' => 'João Produtor', 'email' => 'joao@example.test', 'password' => bcrypt('secret'), 'status' => true]);
        $registrar = User::query()->create(['name' => 'Carlos Registrador', 'email' => 'carlos@example.test', 'password' => bcrypt('secret'), 'status' => true]);
        $outsider = User::query()->create(['name' => 'Sem Acesso', 'email' => 'out@example.test', 'password' => bcrypt('secret'), 'status' => true]);

        TenantUser::query()->create(['tenant_id' => $tenantId, 'user_id' => $memberUser->id, 'tenant_name' => 'Maria Produtora', 'roles' => ['associado'], 'status' => true]);
        TenantUser::query()->create(['tenant_id' => $tenantId, 'user_id' => $otherUser->id, 'tenant_name' => 'João Produtor', 'roles' => ['associado'], 'status' => true]);
        TenantUser::query()->create(['tenant_id' => $tenantId, 'user_id' => $registrar->id, 'tenant_name' => 'Carlos Registrador', 'roles' => ['registrador_entregas'], 'status' => true]);
        TenantUser::query()->create(['tenant_id' => $tenantId, 'user_id' => $outsider->id, 'tenant_name' => 'Sem Acesso', 'roles' => ['contador'], 'status' => true]);

        $assoc1 = DB::table('associates')->insertGetId(['tenant_id' => $tenantId, 'user_id' => $memberUser->id, 'nickname' => 'Dona Maria']);
        $assoc2 = DB::table('associates')->insertGetId(['tenant_id' => $tenantId, 'user_id' => $otherUser->id, 'nickname' => 'Seu João']);
        $product = DB::table('products')->insertGetId(['tenant_id' => $tenantId, 'name' => 'Banana Prata', 'unit' => 'kg']);
        $project = DB::table('sales_projects')->insertGetId(['tenant_id' => $tenantId, 'title' => 'PAA 2026']);

        $parent1 = DB::table('production_deliveries')->insertGetId([
            'tenant_id' => $tenantId,
            'sales_project_id' => $project,
            'associate_id' => $assoc1,
            'product_id' => $product,
            'delivery_date' => '2026-12-28',
            'quantity' => 25,
            'status' => 'approved',
            'notes' => 'Caixa selecionada',
        ]);
        // Filha (distribuição) não deve aparecer como entrega duplicada
        DB::table('production_deliveries')->insert([
            'tenant_id' => $tenantId,
            'parent_delivery_id' => $parent1,
            'sales_project_id' => $project,
            'associate_id' => $assoc1,
            'product_id' => $product,
            'delivery_date' => '2026-12-28',
            'quantity' => 25,
            'status' => 'approved',
        ]);
        DB::table('production_deliveries')->insert([
            'tenant_id' => $tenantId,
            'sales_project_id' => $project,
            'associate_id' => $assoc2,
            'product_id' => $product,
            'delivery_date' => '2026-12-28',
            'quantity' => 10,
            'status' => 'pending',
        ]);

        // Associado vê apenas suas entregas
        $this->actingAs($memberUser)
            ->withSession(['tenant_id' => $tenantId])
            ->getJson(route('hub.deliveries.day', ['tenant' => $tenantId, 'date' => '2026-12-28']))
            ->assertOk()
            ->assertJsonPath('total_deliveries', 1)
            ->assertJsonPath('total_quantity', 25)
            ->assertJsonPath('items.0.product', 'Banana Prata')
            ->assertJsonPath('items.0.producer', null)
            ->assertJsonPath('items.0.distributed_quantity', 25);

        // Registrador vê todas as entregas do tenant no dia com nome/apelido do produtor
        $this->actingAs($registrar)
            ->withSession(['tenant_id' => $tenantId])
            ->getJson(route('hub.deliveries.day', ['tenant' => $tenantId, 'date' => '2026-12-28']))
            ->assertOk()
            ->assertJsonPath('total_deliveries', 2)
            ->assertJsonPath('total_quantity', 35)
            ->assertJsonPath('items.0.producer', 'Maria Produtora (Dona Maria)')
            ->assertJsonPath('items.1.producer', 'João Produtor (Seu João)');

        // Usuário sem papel permitido recebe 403
        $this->actingAs($outsider)
            ->withSession(['tenant_id' => $tenantId])
            ->getJson(route('hub.deliveries.day', ['tenant' => $tenantId, 'date' => '2026-12-28']))
            ->assertForbidden();

        // Data inválida recebe 422
        $this->actingAs($registrar)
            ->withSession(['tenant_id' => $tenantId])
            ->getJson(route('hub.deliveries.day', ['tenant' => $tenantId, 'date' => '28-12-2026']))
            ->assertStatus(422);
    }
}
