<?php

namespace Tests\Feature;

use App\Models\Passkey;
use App\Models\TenantUser;
use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Tests\TestCase;

class PasskeyManagementTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        foreach (['activity_log', 'security_events', 'oauth_accounts', 'passkeys', 'model_has_roles', 'model_has_permissions', 'role_has_permissions', 'permissions', 'roles', 'tenant_user', 'tenants', 'users'] as $table) {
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
            $t->timestamp('email_verified_at')->nullable();
            $t->string('password')->nullable();
            $t->boolean('status')->default(true);
            $t->string('google_id')->nullable();
            $t->string('avatar')->nullable();
            $t->string('webauthn_user_handle', 43)->nullable()->unique();
            $t->timestamp('last_authenticated_at')->nullable();
            $t->rememberToken();
            $t->timestamps();
            $t->softDeletes();
        });

        Schema::create('tenants', function (Blueprint $t) {
            $t->id();
            $t->string('name');
            $t->string('slug')->unique();
            $t->boolean('active')->default(true);
            $t->string('locale')->nullable();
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

        Schema::create('passkeys', function (Blueprint $t) {
            $t->ulid('id')->primary();
            $t->unsignedBigInteger('user_id');
            $t->string('name')->nullable();
            $t->string('credential_id', 191)->unique();
            $t->longText('credential');
            $t->longText('public_key')->nullable();
            $t->unsignedBigInteger('sign_count')->default(0);
            $t->json('transports')->nullable();
            $t->uuid('aaguid')->nullable();
            $t->boolean('backup_eligible')->default(false);
            $t->boolean('backup_state')->default(false);
            $t->boolean('user_verified')->default(false);
            $t->string('rp_id', 255);
            $t->timestamp('last_used_at')->nullable();
            $t->timestamp('expires_at')->nullable();
            $t->char('created_ip_hash', 64)->nullable();
            $t->timestamp('revoked_at')->nullable();
            $t->unsignedBigInteger('revoked_by_user_id')->nullable();
            $t->string('revocation_reason')->nullable();
            $t->timestamps();
        });

        Schema::create('oauth_accounts', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('user_id');
            $t->string('provider', 32);
            $t->string('provider_subject', 191);
            $t->string('provider_email')->nullable();
            $t->boolean('provider_email_verified')->default(false);
            $t->timestamp('linked_at');
            $t->timestamp('last_used_at')->nullable();
            $t->timestamps();
        });

        Schema::create('security_events', function (Blueprint $t) {
            $t->ulid('id')->primary();
            $t->string('event_type', 100);
            $t->string('severity', 32)->default('info');
            $t->string('outcome', 32)->default('success');
            $t->unsignedBigInteger('tenant_id')->nullable();
            $t->unsignedBigInteger('actor_user_id')->nullable();
            $t->unsignedBigInteger('target_user_id')->nullable();
            $t->char('ip_hash', 64)->nullable();
            $t->char('user_agent_hash', 64)->nullable();
            $t->string('request_id', 100)->nullable();
            $t->json('context')->nullable();
            $t->timestamp('created_at')->nullable();
        });

        config([
            'passkeys.relying_party_id' => 'localhost',
            'passkeys.allowed_origins' => ['http://localhost'],
        ]);
    }

    private function makeUserWithTenant(string $email): array
    {
        $tenantId = DB::table('tenants')->insertGetId([
            'name' => 'Tenant Test',
            'slug' => 'tenant-'.Str::random(6),
            'active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $user = User::query()->create([
            'name' => 'Usuário Teste',
            'email' => $email,
            'password' => bcrypt('secret'),
            'status' => true,
            'last_authenticated_at' => now(),
        ]);

        TenantUser::query()->create([
            'tenant_id' => $tenantId,
            'user_id' => $user->id,
            'is_admin' => false,
            'roles' => ['associado'],
            'status' => true,
        ]);

        return [$user, $tenantId];
    }

    private function makePasskey(User $user, array $overrides = []): Passkey
    {
        $passkey = new Passkey();
        $passkey->forceFill(array_merge([
            'id' => strtolower((string) Str::ulid()),
            'user_id' => $user->id,
            'name' => 'Meu Celular',
            'credential_id' => Str::random(32),
            'credential' => ['id' => Str::random(16), 'aaguid' => '00000000-0000-0000-0000-000000000000'],
            'public_key' => 'fake-key',
            'sign_count' => 0,
            'rp_id' => 'localhost',
            'expires_at' => now()->addYear(),
        ], $overrides));
        $passkey->save();

        return $passkey;
    }

    public function test_user_can_revoke_active_passkey_without_route_binding_failure(): void
    {
        [$user, $tenantId] = $this->makeUserWithTenant('revoke@example.test');
        $pk1 = $this->makePasskey($user, ['name' => 'Celular 1']);
        $this->makePasskey($user, ['name' => 'Celular 2']);

        $this->actingAs($user)
            ->withSession(['tenant_id' => $tenantId])
            ->deleteJson(route('security.passkeys.revoke', ['passkeyId' => $pk1->id]))
            ->assertOk()
            ->assertJsonPath('message', 'Passkey revogada com sucesso.')
            ->assertJsonStructure(['message', 'csrf_token']);

        $fresh = Passkey::withoutGlobalScope('usable')->find($pk1->id);
        $this->assertNotNull($fresh->revoked_at);
        $this->assertDatabaseHas('security_events', [
            'event_type' => 'passkey_revoked',
            'actor_user_id' => $user->id,
            'target_user_id' => $user->id,
        ]);
    }

    public function test_user_can_permanently_delete_active_and_revoked_passkeys(): void
    {
        [$user, $tenantId] = $this->makeUserWithTenant('delete@example.test');
        $active1 = $this->makePasskey($user, ['name' => 'Ativa 1']);
        $revoked = $this->makePasskey($user, ['name' => 'Antiga', 'revoked_at' => now()]);
        $this->makePasskey($user, ['name' => 'Ativa 2']);

        $this->actingAs($user)
            ->withSession(['tenant_id' => $tenantId])
            ->deleteJson(route('security.passkeys.destroy', ['passkeyId' => $active1->id]))
            ->assertOk()
            ->assertJsonPath('message', 'Passkey excluída permanentemente.');

        $this->assertDatabaseMissing('passkeys', ['id' => $active1->id]);

        $this->actingAs($user)
            ->withSession(['tenant_id' => $tenantId])
            ->deleteJson(route('security.passkeys.destroy', ['passkeyId' => $revoked->id]))
            ->assertOk()
            ->assertJsonPath('message', 'Passkey excluída permanentemente.');

        $this->assertDatabaseMissing('passkeys', ['id' => $revoked->id]);
        $this->assertDatabaseHas('security_events', [
            'event_type' => 'passkey_deleted',
            'actor_user_id' => $user->id,
        ]);
    }

    public function test_revoked_passkey_can_be_deleted_even_without_other_methods(): void
    {
        [$user, $tenantId] = $this->makeUserWithTenant('only-revoked@example.test');
        $revoked = $this->makePasskey($user, ['name' => 'Antiga', 'revoked_at' => now()]);

        $this->actingAs($user)
            ->withSession(['tenant_id' => $tenantId])
            ->deleteJson(route('security.passkeys.destroy', ['passkeyId' => $revoked->id]))
            ->assertOk();

        $this->assertDatabaseMissing('passkeys', ['id' => $revoked->id]);
    }

    public function test_cannot_revoke_or_delete_only_active_passkey_without_oauth(): void
    {
        [$user, $tenantId] = $this->makeUserWithTenant('last@example.test');
        $only = $this->makePasskey($user, ['name' => 'Única']);

        $this->actingAs($user)
            ->withSession(['tenant_id' => $tenantId])
            ->deleteJson(route('security.passkeys.revoke', ['passkeyId' => $only->id]))
            ->assertStatus(422);

        $this->actingAs($user)
            ->withSession(['tenant_id' => $tenantId])
            ->deleteJson(route('security.passkeys.destroy', ['passkeyId' => $only->id]))
            ->assertStatus(422);

        $this->assertDatabaseHas('passkeys', ['id' => $only->id, 'revoked_at' => null]);
    }

    public function test_user_cannot_revoke_or_delete_another_users_passkey(): void
    {
        [$owner, $tenantId] = $this->makeUserWithTenant('owner@example.test');
        [$other] = $this->makeUserWithTenant('other@example.test');
        $passkey = $this->makePasskey($owner, ['name' => 'Dono']);

        $this->actingAs($other)
            ->withSession(['tenant_id' => $tenantId])
            ->deleteJson(route('security.passkeys.revoke', ['passkeyId' => $passkey->id]))
            ->assertNotFound()
            ->assertJsonPath('message', 'Passkey não encontrada ou já removida.');

        $this->actingAs($other)
            ->withSession(['tenant_id' => $tenantId])
            ->deleteJson(route('security.passkeys.destroy', ['passkeyId' => $passkey->id]))
            ->assertNotFound()
            ->assertJsonPath('message', 'Passkey não encontrada ou já excluída.');

        $this->assertDatabaseHas('passkeys', ['id' => $passkey->id, 'revoked_at' => null]);
    }
}
