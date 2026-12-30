<?php

namespace Tests\Feature;

use App\Models\DeviceBiometricKey;
use App\Models\User;
use App\Services\IdentityConfirmation;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class DeviceBiometricLockTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        config([
            'database.default' => 'sqlite',
            'database.connections.sqlite.database' => ':memory:',
        ]);
        DB::purge('sqlite');
        DB::reconnect('sqlite');

        Schema::create('users', function (Blueprint $table): void {
            $table->id();
            $table->string('name');
            $table->string('email')->unique();
            $table->string('password')->nullable();
            $table->boolean('status')->default(true);
            $table->timestamp('last_authenticated_at')->nullable();
            $table->rememberToken();
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('security_events', function (Blueprint $table): void {
            $table->string('id')->primary();
            $table->string('event_type')->index();
            $table->unsignedBigInteger('tenant_id')->nullable();
            $table->unsignedBigInteger('actor_user_id')->nullable();
            $table->unsignedBigInteger('target_user_id')->nullable();
            $table->unsignedBigInteger('associate_id')->nullable();
            $table->string('invitation_id')->nullable();
            $table->string('result')->index();
            $table->string('ip_hash')->nullable();
            $table->string('user_agent')->nullable();
            $table->string('correlation_id')->nullable();
            $table->json('context')->nullable();
            $table->timestamp('created_at')->nullable();
        });

        Schema::create('model_has_roles', function (Blueprint $table): void {
            $table->unsignedBigInteger('role_id');
            $table->string('model_type');
            $table->unsignedBigInteger('model_id');
        });
        Schema::create('roles', function (Blueprint $table): void {
            $table->id();
            $table->string('name');
            $table->string('guard_name');
            $table->timestamps();
        });
        Schema::create('tenants', function (Blueprint $table): void {
            $table->id();
            $table->string('name');
            $table->string('slug')->unique();
            $table->boolean('active')->default(true);
            $table->timestamps();
            $table->softDeletes();
        });
        Schema::create('tenant_user', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('tenant_id');
            $table->unsignedBigInteger('user_id');
            $table->boolean('is_admin')->default(false);
            $table->json('roles')->nullable();
            $table->string('tenant_name')->nullable();
            $table->string('tenant_password')->nullable();
            $table->boolean('status')->default(true);
            $table->timestamps();
        });

        $migration = require database_path('migrations/2026_12_30_000001_create_device_biometric_keys_table.php');
        $migration->up();
    }

    private function opensslConfig(): array
    {
        $config = ['private_key_type' => OPENSSL_KEYTYPE_EC, 'curve_name' => 'prime256v1'];
        $cnf = getenv('OPENSSL_CONF') ?: (dirname(PHP_BINARY).'/extras/ssl/openssl.cnf');
        if (is_string($cnf) && is_file($cnf)) {
            $config['config'] = $cnf;
        }

        return $config;
    }

    private function generateEcP256(): array
    {
        $key = openssl_pkey_new($this->opensslConfig());
        $this->assertNotFalse($key, 'OpenSSL must generate EC P-256 keypair');
        $details = openssl_pkey_get_details($key);
        $pem = $details['key'];
        $stripped = preg_replace('/-----BEGIN PUBLIC KEY-----|-----END PUBLIC KEY-----|\s+/', '', $pem);
        $spkiDer = base64_decode($stripped, true);
        $keyId = substr(hash('sha256', $spkiDer), 0, 32);

        return [
            'private_key' => $key,
            'spki_base64' => base64_encode($spkiDer),
            'key_id' => $keyId,
        ];
    }

    private function createUser(string $email = 'user@example.test'): User
    {
        $id = DB::table('users')->insertGetId([
            'name' => 'Usuario Teste',
            'email' => $email,
            'password' => null,
            'status' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return User::query()->findOrFail($id);
    }

    public function test_unconfirmed_user_cannot_register_device_lock_key(): void
    {
        $user = $this->createUser();
        $ec = $this->generateEcP256();

        $this->be($user)
            ->postJson(route('identity.device-lock.register'), [
                'key_id' => $ec['key_id'],
                'public_key_spki' => $ec['spki_base64'],
                'device_name' => 'Samsung S24',
            ])
            ->assertStatus(423);

        $this->assertSame(0, DeviceBiometricKey::query()->count());
    }

    public function test_full_enroll_challenge_sign_verify_flow_and_replay_protection(): void
    {
        $user = $this->createUser();
        $ec = $this->generateEcP256();
        $now = now()->timestamp;

        $this->actingAs($user)
            ->withSession([
                'identity.confirmation' => ['user' => $user->id, 'at' => $now, 'activity' => $now],
            ])
            ->postJson(route('identity.device-lock.register'), [
                'key_id' => $ec['key_id'],
                'public_key_spki' => $ec['spki_base64'],
                'device_name' => 'Pixel 9',
            ])
            ->assertCreated()
            ->assertJson(['enrolled' => true, 'key_id' => $ec['key_id']]);

        // Clear confirmation to simulate returning to locked app
        $this->withSession(['identity.return' => '/painel-teste']);

        $challengeRes = $this->postJson(route('identity.device-lock.challenge'), [
            'key_id' => $ec['key_id'],
        ])
            ->assertOk()
            ->assertHeader('Cache-Control', 'no-store, private')
            ->assertJsonStructure(['key_id', 'challenge', 'payload']);

        $payload = $challengeRes->json('payload');
        openssl_sign($payload, $signatureDer, $ec['private_key'], OPENSSL_ALGO_SHA256);
        $signatureBase64 = base64_encode($signatureDer);

        $this->postJson(route('identity.device-lock.verify'), [
            'key_id' => $ec['key_id'],
            'signature' => $signatureBase64,
        ])
            ->assertOk()
            ->assertJsonPath('redirect', '/painel-teste')
            ->assertJsonStructure(['message', 'csrf_token', 'redirect']);

        $this->assertTrue(IdentityConfirmation::current(request()));
        $this->assertNotNull($user->fresh()->last_authenticated_at);
        $this->assertNotNull(DeviceBiometricKey::query()->first()->last_used_at);

        // Replay of the exact same signature must fail because challenge is single-use
        $this->postJson(route('identity.device-lock.verify'), [
            'key_id' => $ec['key_id'],
            'signature' => $signatureBase64,
        ])->assertStatus(422);
    }

    public function test_invalid_signature_and_non_p256_key_are_rejected(): void
    {
        $user = $this->createUser();
        $now = now()->timestamp;

        // Try RSA key instead of EC P-256
        $rsaConfig = ['private_key_bits' => 1024, 'private_key_type' => OPENSSL_KEYTYPE_RSA];
        $cnf = getenv('OPENSSL_CONF') ?: (dirname(PHP_BINARY).'/extras/ssl/openssl.cnf');
        if (is_string($cnf) && is_file($cnf)) {
            $rsaConfig['config'] = $cnf;
        }
        $rsa = openssl_pkey_new($rsaConfig);
        if ($rsa !== false) {
            $rsaPem = openssl_pkey_get_details($rsa)['key'];
            $rsaSpki = preg_replace('/-----BEGIN PUBLIC KEY-----|-----END PUBLIC KEY-----|\s+/', '', $rsaPem);
            $this->actingAs($user)
                ->withSession(['identity.confirmation' => ['user' => $user->id, 'at' => $now, 'activity' => $now]])
                ->postJson(route('identity.device-lock.register'), [
                    'key_id' => str_repeat('a', 32),
                    'public_key_spki' => $rsaSpki,
                ])
                ->assertStatus(422);
        }

        $ec = $this->generateEcP256();
        $otherEc = $this->generateEcP256();

        $this->actingAs($user)
            ->withSession(['identity.confirmation' => ['user' => $user->id, 'at' => $now, 'activity' => $now]])
            ->postJson(route('identity.device-lock.register'), [
                'key_id' => $ec['key_id'],
                'public_key_spki' => $ec['spki_base64'],
            ])
            ->assertCreated();

        $this->flushSession();
        $this->be($user);

        $challengeRes = $this->postJson(route('identity.device-lock.challenge'), [
            'key_id' => $ec['key_id'],
        ])->assertOk();

        openssl_sign($challengeRes->json('payload'), $badSig, $otherEc['private_key'], OPENSSL_ALGO_SHA256);

        $this->postJson(route('identity.device-lock.verify'), [
            'key_id' => $ec['key_id'],
            'signature' => base64_encode($badSig),
        ])->assertStatus(422);

        $this->assertFalse(IdentityConfirmation::current(request()));
    }

    public function test_cross_user_key_isolation_and_revocation(): void
    {
        $owner = $this->createUser('owner@example.test');
        $other = $this->createUser('other@example.test');
        $ec = $this->generateEcP256();
        $now = now()->timestamp;

        $this->actingAs($owner)
            ->withSession(['identity.confirmation' => ['user' => $owner->id, 'at' => $now, 'activity' => $now]])
            ->postJson(route('identity.device-lock.register'), [
                'key_id' => $ec['key_id'],
                'public_key_spki' => $ec['spki_base64'],
                'device_name' => 'Moto G',
            ])
            ->assertCreated();

        $key = DeviceBiometricKey::query()->firstOrFail();

        // Another user cannot register or challenge the owner's key_id
        $this->actingAs($other)
            ->withSession(['identity.confirmation' => ['user' => $other->id, 'at' => $now, 'activity' => $now]])
            ->postJson(route('identity.device-lock.register'), [
                'key_id' => $ec['key_id'],
                'public_key_spki' => $ec['spki_base64'],
            ])
            ->assertForbidden();

        $this->postJson(route('identity.device-lock.challenge'), [
            'key_id' => $ec['key_id'],
        ])->assertNotFound();

        // Another user cannot revoke owner's key
        $this->deleteJson(route('security.device-locks.destroy', $key))->assertForbidden();

        // Owner revokes key
        $this->actingAs($owner)
            ->deleteJson(route('security.device-locks.destroy', $key))
            ->assertOk()
            ->assertJson(['revoked' => true]);

        $this->assertNotNull($key->fresh()->revoked_at);

        $this->postJson(route('identity.device-lock.challenge'), [
            'key_id' => $ec['key_id'],
        ])->assertNotFound();
    }
}
