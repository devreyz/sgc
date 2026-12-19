<?php

namespace Tests\Feature;

use App\Actions\Passkeys\GenerateSecureRegistrationOptions;
use App\Contracts\GoogleIdTokenVerifier;
use App\Exceptions\AccountProofRequiredException;
use App\Exceptions\GoogleTokenVerificationException;
use App\Exceptions\PasskeyChallengeException;
use App\Http\Requests\SecurePasskeyVerificationRequest;
use App\Models\Associate;
use App\Models\Passkey;
use App\Models\TenantCloudStorageConnection;
use App\Models\TenantUser;
use App\Models\User;
use App\Services\AccessInvitationService;
use App\Services\EmailSwapService;
use App\Services\GoogleAccountService;
use App\Services\GoogleDriveClientFactory;
use App\ValueObjects\GoogleIdentity;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Laravel\Passkeys\Actions\GenerateVerificationOptions;
use Laravel\Passkeys\Support\WebAuthn;
use Laravel\Socialite\Facades\Socialite;
use Laravel\Socialite\Two\User as SocialiteUser;
use ParagonIE\ConstantTime\Base64UrlSafe;
use Spatie\Permission\Models\Role;
use Tests\TestCase;
use Webauthn\AuthenticatorSelectionCriteria;
use Webauthn\PublicKeyCredentialRequestOptions;

class AccessInvitationSecurityTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        foreach (['tenant_cloud_storage_connections', 'security_events', 'access_invitations', 'oauth_accounts', 'passkeys', 'activity_log', 'model_has_roles', 'model_has_permissions', 'role_has_permissions', 'permissions', 'roles', 'associates', 'tenant_user', 'tenants', 'users'] as $table) {
            Schema::dropIfExists($table);
        }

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
            $t->string('tenant_name')->nullable();
            $t->string('tenant_password')->nullable();
            $t->timestamp('deactivated_at')->nullable();
            $t->unsignedBigInteger('deactivated_by')->nullable();
            $t->text('notes')->nullable();
            $t->json('email_history')->nullable();
            $t->timestamps();
        });
        Schema::create('associates', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('tenant_id');
            $t->unsignedBigInteger('user_id')->nullable();
            $t->string('nickname')->nullable();
            $t->string('cpf_cnpj')->nullable();
            $t->string('member_code', 50)->nullable()->unique();
            $t->string('registration_number')->nullable();
            $t->date('admission_date')->nullable();
            $t->string('city')->default('Cidade');
            $t->string('state', 2)->default('SP');
            $t->timestamps();
            $t->softDeletes();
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
        Schema::create('role_has_permissions', function (Blueprint $t) {
            $t->unsignedBigInteger('permission_id');
            $t->unsignedBigInteger('role_id');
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
        Schema::create('passkeys', function (Blueprint $t) {
            $t->string('id')->primary();
            $t->unsignedBigInteger('user_id');
            $t->string('name')->nullable();
            $t->string('credential_id')->unique();
            $t->text('credential');
            $t->text('public_key')->nullable();
            $t->unsignedBigInteger('sign_count')->default(0);
            $t->json('transports')->nullable();
            $t->string('aaguid')->nullable();
            $t->boolean('backup_eligible')->default(false);
            $t->boolean('backup_state')->default(false);
            $t->boolean('user_verified')->default(false);
            $t->string('rp_id');
            $t->timestamp('last_used_at')->nullable();
            $t->timestamp('expires_at')->nullable();
            $t->string('created_ip_hash')->nullable();
            $t->timestamp('revoked_at')->nullable();
            $t->unsignedBigInteger('revoked_by_user_id')->nullable();
            $t->string('revocation_reason')->nullable();
            $t->timestamps();
        });
        Schema::create('oauth_accounts', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('user_id');
            $t->string('provider');
            $t->string('provider_subject');
            $t->string('provider_email')->nullable();
            $t->boolean('provider_email_verified')->default(false);
            $t->timestamp('linked_at');
            $t->timestamp('last_used_at')->nullable();
            $t->timestamps();
            $t->unique(['provider', 'provider_subject']);
            $t->unique(['user_id', 'provider']);
        });
        Schema::create('access_invitations', function (Blueprint $t) {
            $t->string('id')->primary();
            $t->unsignedBigInteger('tenant_id');
            $t->unsignedBigInteger('associate_id')->nullable();
            $t->unsignedBigInteger('tenant_user_id')->nullable();
            $t->unsignedBigInteger('issued_by_user_id');
            $t->string('token_hash')->unique();
            $t->string('code_hash');
            $t->string('status')->default('pending');
            $t->timestamp('expires_at');
            $t->timestamp('claimed_at')->nullable();
            $t->string('claimed_session_hash')->nullable();
            $t->timestamp('enrollment_expires_at')->nullable();
            $t->timestamp('consumed_at')->nullable();
            $t->timestamp('revoked_at')->nullable();
            $t->unsignedTinyInteger('failed_attempts')->default(0);
            $t->timestamp('last_attempt_at')->nullable();
            $t->json('metadata')->nullable();
            $t->timestamps();
        });
        Schema::create('security_events', function (Blueprint $t) {
            $t->string('id')->primary();
            $t->string('event_type');
            $t->unsignedBigInteger('tenant_id')->nullable();
            $t->unsignedBigInteger('actor_user_id')->nullable();
            $t->unsignedBigInteger('target_user_id')->nullable();
            $t->unsignedBigInteger('associate_id')->nullable();
            $t->string('invitation_id')->nullable();
            $t->string('result');
            $t->string('ip_hash')->nullable();
            $t->string('user_agent')->nullable();
            $t->string('correlation_id');
            $t->json('context')->nullable();
            $t->timestamp('created_at');
        });
        Schema::create('activity_log', function (Blueprint $t) {
            $t->id();
            $t->string('log_name')->nullable();
            $t->text('description');
            $t->string('subject_type')->nullable();
            $t->unsignedBigInteger('subject_id')->nullable();
            $t->string('causer_type')->nullable();
            $t->unsignedBigInteger('causer_id')->nullable();
            $t->string('event')->nullable();
            $t->text('properties')->nullable();
            $t->uuid('batch_uuid')->nullable();
            $t->unsignedBigInteger('tenant_id')->nullable();
            $t->timestamps();
        });
        Schema::create('tenant_cloud_storage_connections', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('tenant_id')->unique();
            $t->string('provider')->default('google_drive');
            $t->text('oauth_client_id')->nullable();
            $t->text('oauth_client_secret')->nullable();
            $t->text('refresh_token')->nullable();
            $t->text('granted_scopes')->nullable();
            $t->string('root_folder_id')->nullable();
            $t->string('status')->default('active');
            $t->unsignedBigInteger('connected_by_user_id')->nullable();
            $t->timestamp('connected_at')->nullable();
            $t->timestamp('last_sync_at')->nullable();
            $t->text('last_error')->nullable();
            $t->timestamps();
        });
    }

    public function test_yahoo_redirect_uses_socialite_and_requests_openid_scopes(): void
    {
        $this->configureYahoo();
        $response = $this->get(route('auth.yahoo.redirect'))->assertRedirect();
        $location = parse_url($response->headers->get('Location'));
        $this->assertSame('api.login.yahoo.com', $location['host']);
        parse_str($location['query'], $parameters);

        $this->assertSame('openid email profile', $parameters['scope']);
        $this->assertSame(route('auth.yahoo.callback'), $parameters['redirect_uri']);
        $response->assertSessionHas('state', $parameters['state']);

        Socialite::fake('yahoo');
        $this->get(route('auth.yahoo.redirect'))->assertRedirect('https://socialite.fake/yahoo/authorize');
    }

    public function test_yahoo_denies_an_unknown_email_without_provisioning_a_user_or_account(): void
    {
        $this->configureYahoo();
        Socialite::fake('yahoo', $this->yahooUser('new-yahoo-subject', 'nova@yahoo.com'));

        $this->get(route('auth.yahoo.callback'))->assertRedirect(route('login'))->assertSessionHas('error');
        $this->assertGuest();
        $this->assertDatabaseCount('users', 0);
        $this->assertDatabaseCount('oauth_accounts', 0);
    }

    public function test_yahoo_links_a_verified_email_to_an_authorized_existing_user(): void
    {
        $this->configureYahoo();
        $userId = DB::table('users')->insertGetId(['name' => 'Nome local', 'email' => 'existente@yahoo.com.br']);
        $tenantId = DB::table('tenants')->insertGetId(['name' => 'Associação', 'slug' => 'associacao', 'active' => true]);
        DB::table('tenant_user')->insert(['user_id' => $userId, 'tenant_id' => $tenantId, 'status' => true]);
        Socialite::fake('yahoo', $this->yahooUser('existing-yahoo-subject', 'EXISTENTE@yahoo.com.br'));

        $this->get(route('auth.yahoo.callback'))->assertRedirect(route('tenant.select'));
        $this->assertAuthenticatedAs(User::findOrFail($userId));
        $this->assertDatabaseCount('users', 1);
        $this->assertDatabaseHas('oauth_accounts', [
            'user_id' => $userId, 'provider' => 'yahoo', 'provider_email_verified' => true,
        ]);
    }

    public function test_yahoo_rejects_unverified_or_unauthorized_email_matches(): void
    {
        $this->configureYahoo();
        DB::table('users')->insert(['name' => 'Conta existente', 'email' => 'existente@yahoo.com']);
        Socialite::fake('yahoo', $this->yahooUser('unauthorized-subject', 'existente@yahoo.com'));
        $this->get(route('auth.yahoo.callback'))->assertRedirect(route('login'))->assertSessionHas('error');

        Socialite::fake('yahoo', $this->yahooUser('unverified-subject', 'outra@yahoo.com', false));
        $this->get(route('auth.yahoo.callback'))->assertRedirect(route('login'))->assertSessionHas('error');
        $this->assertGuest();
        $this->assertDatabaseCount('oauth_accounts', 0);
        $this->assertDatabaseCount('users', 1);
    }

    public function test_yahoo_checks_organization_access_even_when_the_identity_is_already_linked(): void
    {
        $this->configureYahoo();
        $userId = DB::table('users')->insertGetId(['name' => 'Pessoa vinculada', 'email' => 'vinculada@yahoo.com']);
        DB::table('oauth_accounts')->insert([
            'user_id' => $userId, 'provider' => 'yahoo', 'provider_subject' => 'linked-yahoo-subject', 'linked_at' => now(),
        ]);
        Socialite::fake('yahoo', $this->yahooUser('linked-yahoo-subject', 'vinculada@yahoo.com'));
        $callback = route('auth.yahoo.callback');

        $this->get($callback)->assertRedirect(route('login'))->assertSessionHas('error');
        $tenantId = DB::table('tenants')->insertGetId(['name' => 'Associação', 'slug' => 'associacao', 'active' => true]);
        DB::table('tenant_user')->insert(['user_id' => $userId, 'tenant_id' => $tenantId, 'status' => false]);
        $this->get($callback)->assertRedirect(route('login'))->assertSessionHas('error');
        $this->assertGuest();
        $this->assertDatabaseHas('oauth_accounts', ['provider_subject' => 'linked-yahoo-subject', 'last_used_at' => null]);

        DB::table('tenant_user')->where('user_id', $userId)->update(['status' => true]);
        $this->get($callback)->assertRedirect(route('tenant.select'));
        $this->assertAuthenticatedAs(User::findOrFail($userId));
    }

    public function test_yahoo_allows_a_pre_authorized_global_admin_without_organization_membership(): void
    {
        $this->configureYahoo();
        $userId = DB::table('users')->insertGetId(['name' => 'Admin', 'email' => 'admin@yahoo.com']);
        $user = User::findOrFail($userId);
        $user->assignRole(Role::findOrCreate('super_admin', 'web'));
        Socialite::fake('yahoo', $this->yahooUser('admin-yahoo-subject', 'admin@yahoo.com'));

        $this->get(route('auth.yahoo.callback'))->assertRedirect(route('home'));
        $this->assertAuthenticatedAs($user);
        $this->assertDatabaseCount('users', 1);
        $this->assertDatabaseHas('oauth_accounts', ['user_id' => $userId, 'provider_subject' => 'admin-yahoo-subject']);
    }

    public function test_yahoo_callback_handles_cancellation_and_provider_failure(): void
    {
        $this->configureYahoo();
        $this->get(route('auth.yahoo.callback', ['error' => 'access_denied']))
            ->assertRedirect(route('login'))->assertSessionHas('error', 'Você cancelou a entrada com Yahoo.');

        Socialite::fake('yahoo', fn () => throw new \RuntimeException('Provider unavailable'));
        $this->get(route('auth.yahoo.callback'))->assertRedirect(route('login'))
            ->assertSessionHas('error', 'Não foi possível concluir a autenticação com Yahoo. Tente novamente.');
        $this->assertGuest();
        $this->assertDatabaseCount('oauth_accounts', 0);
    }

    public function test_yahoo_rejects_a_callback_without_session_state(): void
    {
        $this->configureYahoo();

        $this->get(route('auth.yahoo.callback', ['code' => 'unused-code', 'state' => 'unexpected-state']))
            ->assertRedirect(route('login'))->assertSessionHas('error');
        $this->assertGuest();
        $this->assertDatabaseCount('oauth_accounts', 0);
    }

    public function test_yahoo_can_be_linked_from_security_with_a_different_verified_email(): void
    {
        $this->configureYahoo();
        [$user] = $this->fixture();
        $originalEmail = $user->email;
        Socialite::fake('yahoo', $this->yahooUser('linked-from-security', 'different@yahoo.com'));

        $this->actingAs($user)->post(route('security.yahoo.link'))
            ->assertRedirect(route('security.index'))->assertSessionHas('error');
        $user->forceFill(['last_authenticated_at' => now()])->saveQuietly();

        $this->post(route('security.yahoo.link'))->assertRedirect('https://socialite.fake/yahoo/authorize');
        $this->get(route('auth.yahoo.callback'))->assertRedirect(route('security.index'))
            ->assertSessionHas('success')->assertSessionMissing('yahoo_link_user');
        $this->assertAuthenticatedAs($user);
        $this->assertSame($originalEmail, $user->fresh()->email);
        $this->assertDatabaseHas('oauth_accounts', [
            'user_id' => $user->id, 'provider' => 'yahoo', 'provider_subject' => 'linked-from-security',
            'provider_email' => 'different@yahoo.com', 'provider_email_verified' => true,
        ]);
        $this->get(route('security.index'))->assertOk()->assertSee('different@yahoo.com')->assertDontSee('Vincular Yahoo');
    }

    public function test_yahoo_link_preserves_an_identity_already_linked_to_another_user(): void
    {
        $this->configureYahoo();
        [$user] = $this->fixture();
        $user->forceFill(['last_authenticated_at' => now()])->saveQuietly();
        $owner = DB::table('users')->insertGetId(['name' => 'Outra pessoa', 'email' => 'owner@example.test']);
        DB::table('oauth_accounts')->insert([
            'user_id' => $owner, 'provider' => 'yahoo', 'provider_subject' => 'existing-yahoo-identity', 'linked_at' => now(),
        ]);
        Socialite::fake('yahoo', $this->yahooUser('existing-yahoo-identity', 'owner@yahoo.com'));

        $this->actingAs($user)->post(route('security.yahoo.link'))->assertRedirect('https://socialite.fake/yahoo/authorize');
        $this->get(route('auth.yahoo.callback'))->assertRedirect(route('security.index'))->assertSessionHas('error');
        $this->assertAuthenticatedAs($user);
        $this->assertDatabaseCount('oauth_accounts', 1);
        $this->assertDatabaseHas('oauth_accounts', ['user_id' => $owner, 'provider_subject' => 'existing-yahoo-identity']);
    }

    private function configureYahoo(): void
    {
        config(['services.yahoo' => [
            'client_id' => 'test-client', 'client_secret' => 'test-secret', 'redirect' => '/auth/yahoo/callback',
        ]]);
    }

    private function yahooUser(string $subject, string $email, bool $verified = true): SocialiteUser
    {
        return (new SocialiteUser)->setRaw(['email_verified' => $verified])
            ->map(['id' => $subject, 'email' => $email, 'name' => 'Pessoa Yahoo']);
    }

    public function test_invitation_secrets_are_independent_hashed_and_revealed_once(): void
    {
        [$admin, $tenantId, $associate] = $this->fixture();
        $result = app(AccessInvitationService::class)->issue($admin, $associate, $tenantId, 36);
        $invitation = $result['invitation']->fresh();
        $token = basename(parse_url($result['link'], PHP_URL_PATH));

        $this->assertNotSame($result['code'], $token);
        $this->assertMatchesRegularExpression('/^\d{6}$/', $result['code']);
        $this->assertNotSame($result['code'], $invitation->code_hash);
        $this->assertNotSame($token, $invitation->token_hash);
        $this->assertSame(hash('sha256', $token), $invitation->token_hash);
        $this->assertTrue(Hash::driver('argon2id')->check(
            $result['code'].config('security.invitation_code_pepper'),
            $invitation->code_hash
        ));
        $this->assertCount(2, array_values(array_filter(explode('/', (string) parse_url($result['link'], PHP_URL_PATH)))));
        $this->assertDatabaseMissing('security_events', ['context' => $result['code']]);
        $serializedEvents = DB::table('security_events')->pluck('context')->implode('|');
        $this->assertStringNotContainsString($result['code'], $serializedEvents);
        $this->assertStringNotContainsString($token, $serializedEvents);
    }

    public function test_scanner_get_does_not_claim_and_token_disappears_from_redirect(): void
    {
        [$admin, $tenantId, $associate] = $this->fixture();
        $result = app(AccessInvitationService::class)->issue($admin, $associate, $tenantId);
        $token = basename(parse_url($result['link'], PHP_URL_PATH));

        $response = $this->get('/acesso/'.$token);
        $response->assertStatus(303)->assertRedirect(route('access.invitation.verify'));
        $this->assertStringNotContainsString($token, (string) $response->headers->get('Location'));
        $this->assertSame('pending', $result['invitation']->fresh()->status);

        $page = $this->get(route('access.invitation.verify'));
        $page->assertOk()->assertDontSee($associate->nickname)->assertDontSee('Tenant A');
        $this->assertStringContainsString('no-store', (string) $page->headers->get('Cache-Control'));
        $this->assertSame('no-referrer', $page->headers->get('Referrer-Policy'));
    }

    public function test_fifth_invalid_code_locks_invitation(): void
    {
        [$admin, $tenantId, $associate] = $this->fixture();
        $result = app(AccessInvitationService::class)->issue($admin, $associate, $tenantId);
        $token = basename(parse_url($result['link'], PHP_URL_PATH));
        $this->get('/acesso/'.$token);
        $wrongCode = $result['code'] === '000000' ? '000001' : '000000';

        for ($attempt = 1; $attempt <= 5; $attempt++) {
            $this->postJson(route('access.invitation.code'), ['code' => $wrongCode])
                ->assertStatus(422)
                ->assertJson(['message' => 'Nao foi possivel validar este acesso.']);
        }

        $invitation = $result['invitation']->fresh();
        $this->assertSame(5, $invitation->failed_attempts);
        $this->assertSame('locked', $invitation->status);
    }

    public function test_correct_code_creates_temporary_grant_without_consuming_invitation(): void
    {
        [$admin, $tenantId, $associate] = $this->fixture();
        $result = app(AccessInvitationService::class)->issue($admin, $associate, $tenantId);
        $token = basename(parse_url($result['link'], PHP_URL_PATH));
        $this->get('/acesso/'.$token);

        $this->postJson(route('access.invitation.code'), ['code' => $result['code']])
            ->assertOk()
            ->assertJson(['redirect' => route('access.invitation.passkey')]);
        $invitation = $result['invitation']->fresh();
        $this->assertSame('pending', $invitation->status);
        $this->assertNotNull($invitation->claimed_at);
        $this->assertNull($invitation->consumed_at);
        $this->assertGuest();
        $this->get('/tenant/select')->assertRedirect('/login');

        $this->postJson(route('access.invitation.code'), ['code' => $result['code']])->assertStatus(422);
    }

    public function test_invitation_can_request_code_again_when_passkey_was_not_created(): void
    {
        [$admin, $tenantId, $associate] = $this->fixture();
        $result = app(AccessInvitationService::class)->issue($admin, $associate, $tenantId);
        $token = basename(parse_url($result['link'], PHP_URL_PATH));

        $this->get('/acesso/'.$token);
        $this->postJson(route('access.invitation.code'), ['code' => $result['code']])->assertOk();
        $service = app(AccessInvitationService::class);
        $this->assertTrue($service->invitationForGrant(request())->isClaimed());

        // Simula fechar a pagina antes da cerimonia e abrir o link novamente.
        $this->get('/acesso/'.$token)
            ->assertStatus(303)
            ->assertRedirect(route('access.invitation.verify'));
        try {
            $service->invitationForGrant(request());
            $this->fail('Reabrir o link deve invalidar a autorizacao temporaria anterior.');
        } catch (\RuntimeException) {
            $this->assertTrue(true);
        }
        $this->get(route('access.invitation.verify'))->assertOk();
        $this->postJson(route('access.invitation.code'), ['code' => $result['code']])->assertOk();

        $this->assertSame('pending', $result['invitation']->fresh()->status);
        $this->assertNull($result['invitation']->fresh()->consumed_at);
    }

    public function test_legacy_claimed_invitation_returns_to_code_step_when_link_is_reopened(): void
    {
        [$admin, $tenantId, $associate] = $this->fixture();
        $result = app(AccessInvitationService::class)->issue($admin, $associate, $tenantId);
        $token = basename(parse_url($result['link'], PHP_URL_PATH));
        $result['invitation']->forceFill([
            'status' => 'claimed',
            'claimed_at' => now(),
            'claimed_session_hash' => hash('sha256', 'old-session'),
            'enrollment_expires_at' => now()->addMinutes(5),
        ])->save();

        $this->get('/acesso/'.$token)
            ->assertStatus(303)
            ->assertRedirect(route('access.invitation.verify'));

        $invitation = $result['invitation']->fresh();
        $this->assertSame('pending', $invitation->status);
        $this->assertNull($invitation->claimed_session_hash);
    }

    public function test_consumed_invitation_never_opens_code_page_again(): void
    {
        [$admin, $tenantId, $associate] = $this->fixture();
        $result = app(AccessInvitationService::class)->issue($admin, $associate, $tenantId);
        $token = basename(parse_url($result['link'], PHP_URL_PATH));
        $result['invitation']->forceFill(['status' => 'consumed', 'consumed_at' => now()])->save();

        $this->get('/acesso/'.$token)
            ->assertStatus(303)
            ->assertRedirect(route('login'));
        $this->get(route('access.invitation.verify'))
            ->assertStatus(303)
            ->assertRedirect(route('login'));
    }

    public function test_authenticated_user_is_redirected_away_from_intermediate_auth_pages(): void
    {
        [$user, $tenantId, $associate] = $this->fixture();
        $result = app(AccessInvitationService::class)->issue($user, $associate, $tenantId);
        $token = basename(parse_url($result['link'], PHP_URL_PATH));

        $this->actingAs($user)->get('/login')->assertRedirect();
        $this->actingAs($user)->get('/acesso/'.$token)->assertStatus(303);
        $this->actingAs($user)->getJson(route('auth.state'))
            ->assertOk()
            ->assertJson(['authenticated' => true]);
    }

    public function test_admin_cannot_open_associate_from_another_tenant(): void
    {
        [$admin] = $this->fixture();
        $tenantB = DB::table('tenants')->insertGetId(['name' => 'Tenant B', 'slug' => 'tenant-b', 'active' => true, 'created_at' => now(), 'updated_at' => now()]);
        $associateB = DB::table('associates')->insertGetId(['tenant_id' => $tenantB, 'nickname' => 'Outro membro', 'created_at' => now(), 'updated_at' => now()]);

        $response = $this->actingAs($admin)
            ->get(route('security.associates.access.index', ['tenant' => 'tenant-b', 'associate' => $associateB]));
        $this->assertContains($response->status(), [403, 404]);
    }

    public function test_member_services_page_requires_the_members_own_active_organization(): void
    {
        [$user, $tenantId, $associate] = $this->fixture();
        DB::table('tenant_user')->where('tenant_id', $tenantId)->where('user_id', $user->id)
            ->update(['is_admin' => false, 'roles' => json_encode(['associado'])]);
        Schema::create('service_orders', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('tenant_id');
            $table->unsignedBigInteger('associate_id');
            $table->date('execution_date')->nullable();
            $table->date('scheduled_date')->nullable();
            $table->timestamp('scheduled_at')->nullable();
            $table->softDeletes();
        });
        Schema::create('service_order_payments', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('tenant_id');
            $table->unsignedBigInteger('service_order_id');
            $table->string('type');
            $table->string('status');
            $table->decimal('amount', 14, 2);
        });

        $url = route('associate.services', ['tenant' => 'tenant-a']);
        $this->actingAs($user)->get($url)->assertForbidden();
        DB::table('associates')->where('id', $associate->id)->update(['user_id' => $user->id]);
        $this->get($url)->assertOk()->assertHeader('Cache-Control', 'no-store, private')
            ->assertSee('Serviços recebidos')->assertSee('Você ainda não tem serviços registrados');
        $this->get(route('associate.services', ['tenant' => 'slug-inexistente']))->assertForbidden();

        DB::table('tenant_user')->where('tenant_id', $tenantId)->where('user_id', $user->id)->update(['status' => false]);
        $this->get($url)->assertForbidden();
    }

    public function test_wallet_renders_member_card_on_the_server_and_validates_only_active_memberships(): void
    {
        [$user, $tenantId, $associate] = $this->fixture();
        Schema::table('associates', function (Blueprint $table): void {
            $table->string('validation_token', 100)->nullable()->unique();
        });
        $tenant = ['tenant' => 'tenant-a'];
        $this->actingAs($user)->get(route('wallet.show', $tenant))->assertOk()
            ->assertSee('Nenhuma carteirinha vinculada a esta conta nesta organização.');

        DB::table('associates')->where('id', $associate->id)->update(['user_id' => $user->id, 'cpf_cnpj' => '52998224725']);
        $this->get(route('wallet.show', $tenant))->assertOk()->assertSee('529.982.247-25')->assertHeader('Cache-Control', 'no-store, private')
            ->assertSee('Prévia da carteirinha')->assertSee('data-sgc-pdf-browser', false)
            ->assertSee(\App\Support\CampoDot::image(\App\Support\CampoDot::DISPLAY_CODE), false)
            ->assertDontSee(route('wallet.credential.pdf', $tenant))
            ->assertDontSee('Resumo financeiro')->assertDontSee('Transações recentes');
        $response = $this->get(route('wallet.print-card', $tenant))->assertOk()
            ->assertHeader('Content-Type', 'application/pdf')
            ->assertHeader('Content-Disposition', 'inline; filename="carteirinha-sgc.pdf"')
            ->assertHeader('Cache-Control', 'no-store, private');
        $this->assertStringStartsWith('%PDF-', $response->getContent());

        $token = $associate->fresh()->validation_token;
        $this->assertSame(64, strlen($token));
        $this->get(route('wallet.print-card', $tenant + ['cut_marks' => 0, 'download' => 1]))
            ->assertOk()->assertHeader('Content-Disposition', 'attachment; filename="carteirinha-sgc.pdf"');
        $this->assertSame($token, $associate->fresh()->validation_token);
        $validation = route('member-card.validate', ['token' => $token]);
        $this->withSession(['tenant_id' => 999])->get($validation)->assertOk()
            ->assertSee('Carteirinha válida')->assertSee('Admin L.')->assertDontSee('Admin Local')->assertDontSee('529.982.247-25');

        DB::table('tenant_user')->where('tenant_id', $tenantId)->where('user_id', $user->id)->update(['status' => false]);
        $this->get($validation)->assertNotFound()->assertSee('Carteirinha não validada');
        $this->get(route('wallet.print-card', $tenant))->assertForbidden();
    }

    public function test_account_security_and_profile_render_with_the_shared_campo_theme(): void
    {
        [$user] = $this->fixture();

        $this->actingAs($user)->get(route('security.index'))->assertOk()
            ->assertSee('Segurança e acesso')->assertSee('sgc-campo-theme')->assertSee('noindex,nofollow,noarchive');
        $this->get(route('profile.show', ['tenant' => 'tenant-a']))->assertOk()
            ->assertSee('Meu perfil')->assertSee('sgc-campo-theme');
    }

    public function test_admin_can_manage_access_for_member_without_associate(): void
    {
        [$admin, $tenantId] = $this->fixture();
        $member = User::query()->create([
            'name' => 'Global Member',
            'email' => 'member@example.test',
            'password' => bcrypt('secret'),
            'status' => true,
        ]);
        $membership = TenantUser::query()->create([
            'tenant_id' => $tenantId,
            'user_id' => $member->id,
            'is_admin' => false,
            'roles' => ['associado'],
            'status' => true,
            'tenant_name' => 'Membro Local',
        ]);

        $this->actingAs($admin)
            ->get(route('security.members.access.index', [
                'tenant' => 'tenant-a',
                'membership' => $membership->id,
            ]))
            ->assertOk()
            ->assertSee('Membro Local')
            ->assertDontSee('Global Member');

        $this->actingAs($admin)
            ->postJson(route('security.members.access.store', [
                'tenant' => 'tenant-a',
                'membership' => $membership->id,
            ]), ['expires_in_hours' => 24])
            ->assertCreated()
            ->assertJsonStructure(['id', 'link', 'code', 'expires_at']);

        $this->assertDatabaseHas('access_invitations', [
            'tenant_id' => $tenantId,
            'tenant_user_id' => $membership->id,
            'associate_id' => null,
            'status' => 'pending',
        ]);
    }

    public function test_admin_cannot_manage_member_from_another_tenant(): void
    {
        [$admin] = $this->fixture();
        $otherUser = User::query()->create([
            'name' => 'Other User',
            'email' => 'other@example.test',
            'password' => bcrypt('secret'),
            'status' => true,
        ]);
        $tenantB = DB::table('tenants')->insertGetId([
            'name' => 'Tenant B', 'slug' => 'tenant-b', 'active' => true,
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $membership = TenantUser::query()->create([
            'tenant_id' => $tenantB,
            'user_id' => $otherUser->id,
            'status' => true,
            'tenant_name' => 'Outro Membro',
        ]);

        $response = $this->actingAs($admin)
            ->get(route('security.members.access.index', [
                'tenant' => 'tenant-b',
                'membership' => $membership->id,
            ]));

        $this->assertContains($response->status(), [403, 404]);
    }

    public function test_passkey_management_requires_recent_authentication(): void
    {
        [$member] = $this->fixture();

        $this->actingAs($member)
            ->get(route('security.passkeys.options'))
            ->assertRedirect(route('security.index'));
    }

    public function test_recent_google_member_can_request_own_passkey_registration(): void
    {
        config()->set('passkeys.relying_party_id', 'localhost');
        config()->set('passkeys.allowed_origins', ['http://localhost']);
        [, $tenantId] = $this->fixture();
        $member = User::query()->create([
            'name' => 'Google Account',
            'email' => 'google-member@example.test',
            'password' => null,
            'status' => true,
            'last_authenticated_at' => now(),
        ]);
        TenantUser::query()->create([
            'tenant_id' => $tenantId,
            'user_id' => $member->id,
            'is_admin' => false,
            'roles' => [],
            'status' => true,
            'tenant_name' => 'Membro Google',
        ]);
        DB::table('oauth_accounts')->insert([
            'user_id' => $member->id,
            'provider' => 'google',
            'provider_subject' => 'google-member-subject',
            'provider_email' => 'google-member@example.test',
            'provider_email_verified' => true,
            'linked_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->actingAs($member)
            ->getJson(route('security.passkeys.options'))
            ->assertOk()
            ->assertJsonStructure(['options']);
    }

    public function test_registration_options_require_resident_key_and_user_verification(): void
    {
        [$admin] = $this->fixture();
        $options = app(GenerateSecureRegistrationOptions::class)($admin);

        $this->assertSame(32, strlen($options->challenge));
        $this->assertSame(
            AuthenticatorSelectionCriteria::RESIDENT_KEY_REQUIREMENT_REQUIRED,
            $options->authenticatorSelection?->residentKey
        );
        $this->assertSame(
            AuthenticatorSelectionCriteria::USER_VERIFICATION_REQUIREMENT_REQUIRED,
            $options->authenticatorSelection?->userVerification
        );
        $this->assertSame('none', $options->attestation);
    }

    public function test_authentication_options_are_userless_and_challenge_is_single_use(): void
    {
        $options = app(GenerateVerificationOptions::class)();
        $this->assertSame([], $options->allowCredentials);
        $this->assertSame(32, strlen($options->challenge));

        $this->withSession(['sgc.passkeys.authentication' => [
            'purpose' => 'authentication',
            'options' => WebAuthn::toJson($options),
            'expires_at' => now()->addMinute()->timestamp,
        ]]);
        $request = SecurePasskeyVerificationRequest::create('/auth/passkey/verify', 'POST');
        $request->setLaravelSession(app('session.store'));
        $this->assertInstanceOf(PublicKeyCredentialRequestOptions::class, $request->verificationOptions());

        try {
            $request->verificationOptions();
            $this->fail('The authentication challenge must be consumed only once.');
        } catch (PasskeyChallengeException $exception) {
            $this->assertSame('missing_or_replayed_challenge', $exception->reason);
        }
    }

    public function test_expired_or_revoked_invitation_token_never_returns_to_pending(): void
    {
        [$admin, $tenantId, $associate] = $this->fixture();
        $service = app(AccessInvitationService::class);
        $issued = $service->issue($admin, $associate, $tenantId);
        $expired = $issued['invitation'];
        $token = rawurldecode((string) str($issued['link'])->afterLast('/'));
        $expired->forceFill(['expires_at' => now()->subMinute()])->save();

        $this->assertNull($service->findPendingByToken($token));
        $this->assertSame('expired', $expired->fresh()->status);

        $revoked = $service->issue($admin, $associate, $tenantId)['invitation'];
        $previous = [$revoked->token_hash, $revoked->code_hash];
        $service->revoke($revoked, $admin, Request::create('/security', 'DELETE'));

        $this->assertSame('revoked', $revoked->fresh()->status);
        $this->assertNotSame($previous[0], $revoked->fresh()->token_hash);
        $this->assertNotSame($previous[1], $revoked->fresh()->code_hash);
    }

    public function test_admin_revokes_all_active_links_for_one_member_only(): void
    {
        [$admin, $tenantId, $associate] = $this->fixture();
        $other = Associate::query()->forceCreate(['tenant_id' => $tenantId, 'nickname' => 'Outro membro']);
        $service = app(AccessInvitationService::class);
        $invite = $service->issue($admin, $associate, $tenantId)['invitation'];
        $untouched = $service->issue($admin, $other, $tenantId)['invitation'];
        $parameters = ['tenant' => 'tenant-a', 'associate' => $associate->id];
        $this->actingAs($admin)->withSession(['tenant_id' => $tenantId])->get(route('security.associates.access.index', $parameters))
            ->assertOk()->assertSee('Revogar todos os ativos');
        $this->delete(route('security.associates.access.revoke-all', $parameters))->assertRedirect();
        $this->assertSame('revoked', $invite->fresh()->status);
        $this->assertNotSame($invite->token_hash, $invite->fresh()->token_hash);
        $this->assertSame('pending', $untouched->fresh()->status);
        $this->get(route('security.associates.access.index', $parameters + ['filter' => 'active']))
            ->assertOk()->assertSee('Nenhum convite neste filtro');
    }

    public function test_user_handle_is_random_stable_and_not_based_on_sequential_id(): void
    {
        $user = User::query()->create(['name' => null, 'email' => null, 'password' => null, 'status' => true]);
        $handle = $user->webauthn_user_handle;

        $this->assertSame(32, strlen(Base64UrlSafe::decodeNoPadding($handle)));
        $this->assertNotSame((string) $user->id, $handle);
        $this->assertSame($handle, $user->fresh()->webauthn_user_handle);
    }

    public function test_non_canonical_legacy_user_handle_is_repaired_without_changing_its_bytes(): void
    {
        $legacyHandle = str_repeat('A', 42).'B';
        $expectedBytes = base64_decode($legacyHandle.'=', true);
        $user = User::query()->create([
            'name' => null,
            'email' => null,
            'password' => null,
            'status' => true,
            'webauthn_user_handle' => $legacyHandle,
        ]);

        $this->assertSame($expectedBytes, $user->getPasskeyUserHandle());
        $this->assertSame(
            Base64UrlSafe::encodeUnpadded($expectedBytes),
            $user->fresh()->webauthn_user_handle
        );
    }

    public function test_invalid_user_handle_with_existing_passkey_is_never_rotated_silently(): void
    {
        $user = User::query()->create([
            'name' => null,
            'email' => null,
            'password' => null,
            'status' => true,
            'webauthn_user_handle' => str_repeat('%', 43),
        ]);
        DB::table('passkeys')->insert([
            'id' => '01KPASSKEYINVALIDHANDLE00001',
            'user_id' => $user->id,
            'name' => 'Chave existente',
            'credential_id' => 'credential-existing',
            'credential' => '{}',
            'sign_count' => 0,
            'rp_id' => 'localhost',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        try {
            $user->getPasskeyUserHandle();
            $this->fail('An invalid handle with credentials must require administrative recovery.');
        } catch (\RuntimeException) {
            $this->assertSame(str_repeat('%', 43), $user->fresh()->webauthn_user_handle);
        }
    }

    public function test_expired_passkey_is_not_available_for_authentication(): void
    {
        [$user] = $this->fixture();
        DB::table('passkeys')->insert([
            'id' => '01KPASSKEYEXPIRED0000000001',
            'user_id' => $user->id,
            'name' => 'Chave expirada',
            'credential_id' => 'credential-expired',
            'credential' => '{}',
            'sign_count' => 0,
            'rp_id' => 'localhost',
            'expires_at' => now()->subSecond(),
            'created_at' => now()->subYear(),
            'updated_at' => now(),
        ]);

        $this->assertFalse(Passkey::query()
            ->where('credential_id', 'credential-expired')
            ->exists());
        $this->assertTrue(Passkey::withoutGlobalScope('usable')
            ->where('credential_id', 'credential-expired')
            ->exists());
    }

    public function test_passkey_name_is_limited_to_three_words_in_backend(): void
    {
        config()->set('passkeys.relying_party_id', 'localhost');
        config()->set('passkeys.allowed_origins', ['http://localhost']);
        [$user] = $this->fixture();
        $user->forceFill(['last_authenticated_at' => now()])->saveQuietly();

        $this->actingAs($user)
            ->postJson(route('security.passkeys.store'), [
                'name' => 'uma chave com quatro palavras',
                'credential' => [],
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('name');
    }

    public function test_google_login_links_a_pre_authorized_active_member_by_verified_email(): void
    {
        [$user] = $this->fixture();

        [$resolved, $account] = app(GoogleAccountService::class)->resolve(
            'login', 'authorized-google-subject', mb_strtolower($user->email), null, null
        );

        $this->assertSame($user->id, $resolved->id);
        $this->assertSame('authorized-google-subject', $account->provider_subject);
        $this->assertDatabaseCount('oauth_accounts', 1);
        $this->assertNotNull($resolved->fresh()->email_verified_at);
    }

    public function test_google_login_links_a_global_super_admin_without_tenant_membership(): void
    {
        $role = Role::firstOrCreate([
            'name' => 'super_admin',
            'guard_name' => 'web',
        ]);
        $user = User::query()->create([
            'name' => 'Super Admin',
            'email' => 'seeded-super-admin@example.test',
            'password' => bcrypt('unused-secret'),
            'status' => true,
        ]);
        $user->assignRole($role);

        [$resolved, $account] = app(GoogleAccountService::class)->resolve(
            'login', 'seeded-super-admin-subject', $user->email, null, null
        );

        $this->assertSame($user->id, $resolved->id);
        $this->assertSame('seeded-super-admin-subject', $account->provider_subject);
        $this->assertNotNull($resolved->fresh()->email_verified_at);
    }

    public function test_google_login_requires_explicit_linking_for_a_non_authoritative_email_provider(): void
    {
        [$user] = $this->fixture();

        $this->expectException(AccountProofRequiredException::class);

        app(GoogleAccountService::class)->resolve(
            'login',
            'external-email-google-subject',
            mb_strtolower($user->email),
            null,
            null,
            false,
        );
    }

    public function test_google_login_does_not_link_an_unrelated_email_collision(): void
    {
        [$user] = $this->fixture();
        $unrelated = User::query()->create([
            'name' => 'Unrelated',
            'email' => 'unrelated@example.test',
            'password' => bcrypt('unused-secret'),
            'status' => true,
        ]);

        $this->expectException(AccountProofRequiredException::class);

        app(GoogleAccountService::class)->resolve(
            'login', 'unrelated-google-subject', mb_strtolower($unrelated->email), null, null
        );
    }

    public function test_google_login_does_not_link_a_member_with_only_inactive_memberships(): void
    {
        [$user, $tenantId] = $this->fixture();
        TenantUser::query()
            ->where('tenant_id', $tenantId)
            ->where('user_id', $user->id)
            ->update(['status' => false]);

        $this->expectException(AccountProofRequiredException::class);

        app(GoogleAccountService::class)->resolve(
            'login', 'inactive-membership-subject', mb_strtolower($user->email), null, null
        );
    }

    public function test_membership_keeps_a_soft_deleted_account_visible_for_restoration(): void
    {
        [$user, $tenantId] = $this->fixture();
        User::withoutEvents(fn () => $user->delete());

        $membership = TenantUser::query()
            ->where('tenant_id', $tenantId)
            ->where('user_id', $user->id)
            ->with('user')
            ->firstOrFail();

        $this->assertNotNull($membership->user);
        $this->assertTrue($membership->user->trashed());
        $this->assertTrue(TenantUser::query()
            ->whereKey($membership->id)
            ->whereHas('user')
            ->exists());
    }

    public function test_linking_google_requires_recent_authentication_and_preserves_user(): void
    {
        [$user] = $this->fixture();
        $service = app(GoogleAccountService::class);

        $this->expectException(\RuntimeException::class);
        $service->resolve('link', 'google-subject', $user->email, $user, $user->id);
    }

    public function test_recent_user_can_link_google_by_subject(): void
    {
        [$user] = $this->fixture();
        $user->forceFill(['last_authenticated_at' => now()])->saveQuietly();

        [$resolved, $account] = app(GoogleAccountService::class)->resolve(
            'link', 'google-subject', $user->email, $user, $user->id
        );

        $this->assertSame($user->id, $resolved->id);
        $this->assertSame('google-subject', $account->provider_subject);
        $this->assertDatabaseCount('users', 1);
    }

    public function test_email_swap_never_reactivates_a_disabled_global_account(): void
    {
        [$actor, $tenantId] = $this->fixture();
        $membership = TenantUser::query()->where('tenant_id', $tenantId)->where('user_id', $actor->id)->firstOrFail();
        User::withoutEvents(fn () => User::query()->create([
            'name' => 'Disabled',
            'email' => 'disabled@example.test',
            'status' => false,
            'password' => bcrypt('unused-secret'),
        ]));

        $this->actingAs($actor)->withSession(['tenant_id' => $tenantId]);
        $result = app(EmailSwapService::class)->swap($membership, 'disabled@example.test', $actor->id);

        $this->assertFalse($result['success']);
        $this->assertSame($actor->id, $membership->fresh()->user_id);
        $this->assertFalse(User::query()->where('email', 'disabled@example.test')->firstOrFail()->status);
    }

    public function test_email_swap_to_new_account_allows_google_login_and_preserves_local_identity(): void
    {
        [$actor, $tenantId] = $this->fixture();
        $membership = TenantUser::query()->where('tenant_id', $tenantId)->where('user_id', $actor->id)->firstOrFail();

        $this->actingAs($actor)->withSession(['tenant_id' => $tenantId]);
        $result = app(EmailSwapService::class)->swap($membership, 'new-owner@example.test', $actor->id);

        $this->assertTrue($result['success']);
        $this->assertFalse($result['requires_access_setup']);
        $this->assertSame('Admin Local', $membership->fresh()->tenant_name);
        $this->assertSame('new-owner@example.test', $membership->fresh()->user->email);
        $this->assertDatabaseCount('oauth_accounts', 0);

        [$resolved] = app(GoogleAccountService::class)->resolve(
            'login', 'new-owner-google-subject', 'new-owner@example.test', null, null
        );
        $this->assertSame($membership->fresh()->user_id, $resolved->id);
    }

    public function test_tenant_drive_refresh_token_is_encrypted_and_hidden(): void
    {
        [$user, $tenantId] = $this->fixture();
        $connection = new TenantCloudStorageConnection;
        $connection->forceFill([
            'tenant_id' => $tenantId,
            'oauth_client_id' => 'tenant-a.apps.googleusercontent.com',
            'oauth_client_secret' => 'tenant-a-client-secret',
            'refresh_token' => 'sensitive-refresh-token',
            'granted_scopes' => ['https://www.googleapis.com/auth/drive.file'],
            'status' => 'active',
            'connected_by_user_id' => $user->id,
            'connected_at' => now(),
        ])->save();

        $raw = DB::table('tenant_cloud_storage_connections')->where('tenant_id', $tenantId)->first();

        $this->assertNotSame('sensitive-refresh-token', $raw->refresh_token);
        $this->assertNotSame('tenant-a.apps.googleusercontent.com', $raw->oauth_client_id);
        $this->assertNotSame('tenant-a-client-secret', $raw->oauth_client_secret);
        $this->assertSame('sensitive-refresh-token', $connection->fresh()->refresh_token);
        $this->assertArrayNotHasKey('refresh_token', $connection->fresh()->toArray());
        $this->assertArrayNotHasKey('oauth_client_id', $connection->fresh()->toArray());
        $this->assertArrayNotHasKey('oauth_client_secret', $connection->fresh()->toArray());
        $this->assertStringNotContainsString('drive.file', (string) $raw->granted_scopes);
    }

    public function test_google_drive_oauth_clients_are_resolved_per_tenant(): void
    {
        [, $tenantId] = $this->fixture();
        $otherTenantId = DB::table('tenants')->insertGetId([
            'name' => 'Tenant B',
            'slug' => 'tenant-b',
            'active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $first = new TenantCloudStorageConnection;
        $first->forceFill([
            'tenant_id' => $tenantId,
            'oauth_client_id' => 'first.apps.googleusercontent.com',
            'oauth_client_secret' => 'first-client-secret',
            'status' => 'configured',
        ])->save();

        $second = new TenantCloudStorageConnection;
        $second->forceFill([
            'tenant_id' => $otherTenantId,
            'oauth_client_id' => 'second.apps.googleusercontent.com',
            'oauth_client_secret' => 'second-client-secret',
            'status' => 'configured',
        ])->save();

        $factory = app(GoogleDriveClientFactory::class);
        $firstClient = $factory->baseClient($first->fresh());
        $secondClient = $factory->baseClient($second->fresh());

        $this->assertSame('first.apps.googleusercontent.com', $firstClient->getClientId());
        $this->assertSame('first-client-secret', $firstClient->getClientSecret());
        $this->assertSame('second.apps.googleusercontent.com', $secondClient->getClientId());
        $this->assertSame('second-client-secret', $secondClient->getClientSecret());
        $this->assertNotSame($firstClient->getClientId(), $secondClient->getClientId());
    }

    public function test_google_drive_connect_without_tenant_credentials_redirects_instead_of_failing(): void
    {
        [$user, $tenantId] = $this->fixture();
        $user->forceFill(['last_authenticated_at' => now()])->saveQuietly();

        $this->actingAs($user)
            ->withSession(['tenant_id' => $tenantId, 'tenant_slug' => 'tenant-a'])
            ->get('/tenant-a/settings/google-drive/connect')
            ->assertRedirect(route('filament.admin.pages.organization-settings-page', [
                'tab' => 'organization-settings-google-drive-tab',
            ]));

        $this->assertDatabaseMissing('tenant_cloud_storage_connections', [
            'tenant_id' => $tenantId,
        ]);
    }

    public function test_google_drive_connect_cannot_use_another_tenant_configuration(): void
    {
        [$user, $tenantId] = $this->fixture();
        $user->forceFill(['last_authenticated_at' => now()])->saveQuietly();
        $otherTenantId = DB::table('tenants')->insertGetId([
            'name' => 'Tenant B',
            'slug' => 'tenant-b',
            'active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $connection = new TenantCloudStorageConnection;
        $connection->forceFill([
            'tenant_id' => $otherTenantId,
            'oauth_client_id' => 'other.apps.googleusercontent.com',
            'oauth_client_secret' => 'other-client-secret',
            'status' => 'configured',
        ])->save();

        $this->actingAs($user)
            ->withSession(['tenant_id' => $tenantId, 'tenant_slug' => 'tenant-a'])
            ->get('/tenant-a/settings/google-drive/connect')
            ->assertRedirect(route('filament.admin.pages.organization-settings-page', [
                'tab' => 'organization-settings-google-drive-tab',
            ]));
    }

    public function test_profile_cannot_change_password(): void
    {
        [$user] = $this->fixture();
        $originalPassword = $user->password;

        $this->actingAs($user)
            ->withSession(['tenant_id' => 1, 'tenant_slug' => 'tenant-a'])
            ->post('/tenant-a/profile', [
                'name' => 'Nome atualizado',
                'current_password' => 'secret',
                'password' => 'Changed-password-123',
                'password_confirmation' => 'Changed-password-123',
            ])
            ->assertRedirect();

        $this->assertSame($originalPassword, $user->fresh()->password);
    }

    public function test_native_google_challenge_is_single_session_bound_and_not_cached(): void
    {
        $response = $this->getJson(route('auth.google.native.challenge'))
            ->assertOk()
            ->assertHeader('Cache-Control', 'no-store, private');

        $nonce = $response->json('nonce');
        $this->assertIsString($nonce);
        $this->assertSame(43, strlen($nonce));
        $response->assertSessionHas('google_native_nonce', $nonce);
        $response->assertSessionHas('google_native_nonce_expires_at');
    }

    public function test_native_google_login_requires_an_id_token(): void
    {
        $this->getJson(route('auth.google.native.challenge'))->assertOk();

        $this->postJson(route('auth.google.native'), [])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('id_token');

        $this->assertGuest();
        $this->assertDatabaseHas('security_events', [
            'event_type' => 'google_native_login_failed',
            'result' => 'denied',
        ]);
    }

    public function test_forced_passkey_attempts_are_rate_limited_and_audited(): void
    {
        config()->set('security.rates.webauthn_per_minute', 1);
        config()->set('passkeys.relying_party_id', 'localhost');
        config()->set('passkeys.allowed_origins', ['http://localhost']);

        $headers = ['X-SGC-Platform' => 'android'];

        $this->withHeaders($headers)
            ->postJson(route('auth.passkey.verify'), [])
            ->assertUnprocessable();

        $this->withHeaders($headers)
            ->postJson(route('auth.passkey.verify'), [])
            ->assertTooManyRequests();

        $events = DB::table('security_events')
            ->where('event_type', 'passkey_login_failed')
            ->pluck('context')
            ->map(fn (string $context): array => json_decode($context, true, flags: JSON_THROW_ON_ERROR));

        $this->assertTrue($events->contains(
            fn (array $context): bool => ($context['reason'] ?? null) === 'rate_limited'
                && ($context['platform'] ?? null) === 'android'
        ));
    }

    public function test_native_google_login_rejects_an_invalid_token_without_calling_google_api(): void
    {
        $this->getJson(route('auth.google.native.challenge'))->assertOk();
        $this->app->instance(GoogleIdTokenVerifier::class, new class implements GoogleIdTokenVerifier
        {
            public function verify(string $idToken, string $expectedNonce): GoogleIdentity
            {
                throw new GoogleTokenVerificationException('invalid_token');
            }
        });

        $this->postJson(route('auth.google.native'), ['id_token' => 'invalid.jwt.value'])
            ->assertUnprocessable()
            ->assertJson([
                'message' => 'Nao foi possivel validar esta conta Google.',
                'code' => 'invalid_token',
            ]);

        $this->assertGuest();
        $this->assertDatabaseHas('security_events', [
            'event_type' => 'google_native_login_failed',
            'result' => 'denied',
        ]);
    }

    public function test_native_google_login_authenticates_a_linked_active_user_and_returns_tenant_redirect(): void
    {
        [$user] = $this->fixture();
        DB::table('oauth_accounts')->insert([
            'user_id' => $user->id,
            'provider' => 'google',
            'provider_subject' => 'native-google-subject',
            'provider_email' => $user->email,
            'provider_email_verified' => true,
            'linked_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $challenge = $this->getJson(route('auth.google.native.challenge'))->assertOk();
        $fake = new class($user->email) implements GoogleIdTokenVerifier
        {
            public ?string $receivedNonce = null;

            public function __construct(private readonly string $email) {}

            public function verify(string $idToken, string $expectedNonce): GoogleIdentity
            {
                $this->receivedNonce = $expectedNonce;

                return new GoogleIdentity('native-google-subject', $this->email);
            }
        };
        $this->app->instance(GoogleIdTokenVerifier::class, $fake);

        $this->postJson(route('auth.google.native'), ['id_token' => 'signed.jwt.value'])
            ->assertOk()
            ->assertJson([
                'authenticated' => true,
                'redirect' => route('tenant.select'),
            ])
            ->assertSessionMissing('google_native_nonce')
            ->assertSessionMissing('google_native_nonce_expires_at');

        $this->assertAuthenticatedAs($user);
        $this->assertSame($challenge->json('nonce'), $fake->receivedNonce);
        $this->assertNotNull($user->fresh()->last_authenticated_at);
        $this->assertDatabaseHas('security_events', [
            'event_type' => 'google_native_login',
            'target_user_id' => $user->id,
            'result' => 'success',
        ]);
    }

    public function test_native_google_confirmation_requires_the_google_account_bound_to_the_session(): void
    {
        [$user, $tenantId] = $this->fixture();
        $user->forceFill(['google_id' => 'native-linked-subject'])->saveQuietly();
        $this->be($user)->withSession(['identity.return' => '/protected', 'tenant_id' => $tenantId]);
        $verifier = $this->mock(GoogleIdTokenVerifier::class);
        $challengeUrl = route('identity.google.native.challenge');
        $verifyUrl = route('identity.google.native.verify');
        $challenge = $this->getJson($challengeUrl)->assertOk();
        $verifier->shouldReceive('verify')->once()->with('another-token', $challenge->json('nonce'))
            ->andReturn(new GoogleIdentity('different-subject', $user->email));
        $this->postJson($verifyUrl, ['id_token' => 'another-token'])->assertForbidden()
            ->assertSessionMissing('identity.confirmation');

        $challenge = $this->getJson($challengeUrl)->assertOk();
        $verifier->shouldReceive('verify')->once()->with('linked-token', $challenge->json('nonce'))
            ->andReturn(new GoogleIdentity('native-linked-subject', $user->email));
        $this->postJson($verifyUrl, ['id_token' => 'linked-token'])->assertOk()
            ->assertJsonPath('redirect', '/protected')->assertSessionHas('identity.confirmation.user', $user->id)
            ->assertSessionHas('tenant_id', $tenantId)->assertSessionMissing('google_native_context');
        $this->assertAuthenticatedAs($user);
        $this->postJson($verifyUrl, ['id_token' => 'linked-token'])->assertUnprocessable();
    }

    public function test_native_google_login_rejects_an_inactive_user(): void
    {
        [$user] = $this->fixture();
        $user->forceFill(['status' => false])->saveQuietly();

        $this->getJson(route('auth.google.native.challenge'))->assertOk();
        $this->app->instance(GoogleIdTokenVerifier::class, new class($user->email) implements GoogleIdTokenVerifier
        {
            public function __construct(private readonly string $email) {}

            public function verify(string $idToken, string $expectedNonce): GoogleIdentity
            {
                return new GoogleIdentity('inactive-native-subject', $this->email);
            }
        });

        $this->postJson(route('auth.google.native'), ['id_token' => 'signed.jwt.value'])
            ->assertForbidden();
        $this->assertGuest();
    }

    public function test_lume_microphone_policy_distinguishes_the_hub_from_public_home(): void
    {
        $this->withoutVite();
        $this->get('/')->assertOk()
            ->assertHeader('Permissions-Policy', 'camera=(), geolocation=(), microphone=(), payment=(), usb=()');
        [$user] = $this->fixture();
        DB::table('tenant_user')->where('user_id', $user->id)->delete();
        $this->actingAs($user)->get('/')->assertOk()
            ->assertSee('id="dotPanel"', false)
            ->assertHeader('Permissions-Policy', 'camera=(), geolocation=(), microphone=(self), payment=(), usb=()');
    }

    public function test_hub_delivery_month_renders_every_day_and_respects_the_current_scope(): void
    {
        [$user, $tenantId, $associate] = $this->fixture();
        Schema::create('production_deliveries', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('tenant_id');
            $table->unsignedBigInteger('associate_id');
            $table->unsignedBigInteger('parent_delivery_id')->nullable();
            $table->date('delivery_date');
            $table->softDeletes();
        });
        DB::table('associates')->where('id', $associate->id)->update(['user_id' => $user->id]);
        $other = DB::table('associates')->insertGetId(['tenant_id' => $tenantId, 'nickname' => 'Outro membro']);
        $delivery = ['tenant_id' => $tenantId, 'associate_id' => $associate->id, 'delivery_date' => '2024-02-29'];
        DB::table('production_deliveries')->insert($delivery);
        DB::table('production_deliveries')->insert(array_replace($delivery, ['delivery_date' => '2024-03-01']));
        DB::table('production_deliveries')->insert(array_replace($delivery, ['associate_id' => $other]));
        DB::table('production_deliveries')->insert(array_replace($delivery, ['tenant_id' => $tenantId + 1]));
        DB::table('production_deliveries')->insert($delivery + ['parent_delivery_id' => 1]);
        DB::table('production_deliveries')->insert($delivery + ['deleted_at' => now()]);

        $url = route('hub.deliveries.month', ['tenant' => $tenantId, 'month' => '2024-02']);
        $this->actingAs($user)->withSession(['tenant_id' => $tenantId])->get($url)->assertForbidden();
        DB::table('tenant_user')->where('user_id', $user->id)->update(['roles' => json_encode(['associado'])]);

        $response = $this->get($url)->assertOk()->assertHeader('Cache-Control', 'no-store, private')
            ->assertSee('Fevereiro de 2024')->assertSee('1 entrega')
            ->assertSee('data-previous="2024-01"', false)->assertSee('data-next="2024-03"', false)
            ->assertSee('datetime="2024-02-29"', false)->assertDontSee('datetime="2024-03-01"', false);
        $this->assertSame(29, substr_count($response->getContent(), 'data-delivery-count='));
        $this->assertSame(28, substr_count($response->getContent(), 'data-delivery-count="0"'));
        $this->getJson(route('hub.deliveries.month', ['tenant' => $tenantId, 'month' => '2024-13']))->assertUnprocessable();

        DB::table('tenant_user')->where('user_id', $user->id)->update(['roles' => json_encode(['registrador_entregas'])]);
        $this->get($url)->assertOk()->assertSee('2 entregas');
        $this->get(route('hub.deliveries.month', ['tenant' => $tenantId, 'month' => '2024-03']))
            ->assertOk()->assertSee('Março de 2024')->assertSee('1 entrega');
        $this->get(route('hub.deliveries.month', ['tenant' => $tenantId, 'month' => '2024-01']))
            ->assertOk()->assertSee('Janeiro de 2024')->assertSee('0 entregas');
        $this->withSession(['tenant_id' => $tenantId + 1])->get($url)->assertForbidden();
    }

    public function test_hub_finances_shows_only_the_current_providers_settled_values_and_balance(): void
    {
        [$user, $tenantId] = $this->fixture();
        Schema::create('service_providers', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('tenant_id');
            $table->unsignedBigInteger('user_id');
            $table->boolean('status');
            $table->softDeletes();
        });
        Schema::create('service_obligations', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('tenant_id');
            $table->unsignedBigInteger('service_provider_id');
            $table->string('direction');
            $table->string('status');
            $table->decimal('principal_amount');
            $table->decimal('adjustment_amount')->default(0);
        });
        Schema::create('service_payment_events', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('tenant_id');
            $table->string('status');
            $table->date('payment_date');
        });
        Schema::create('service_payment_allocations', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('tenant_id');
            $table->unsignedBigInteger('service_payment_event_id');
            $table->unsignedBigInteger('service_obligation_id');
            $table->decimal('amount');
        });
        $provider = DB::table('service_providers')->insertGetId(['tenant_id' => $tenantId, 'user_id' => $user->id, 'status' => true]);
        $obligation = ['tenant_id' => $tenantId, 'service_provider_id' => $provider, 'direction' => 'payable', 'status' => 'partial', 'principal_amount' => 120];
        $id = DB::table('service_obligations')->insertGetId($obligation);
        DB::table('service_obligations')->insert(array_replace($obligation, ['tenant_id' => $tenantId + 1, 'principal_amount' => 999]));
        DB::table('service_obligations')->insert(array_replace($obligation, ['service_provider_id' => $provider + 1, 'principal_amount' => 999]));
        $event = DB::table('service_payment_events')->insertGetId(['tenant_id' => $tenantId, 'status' => 'confirmed', 'payment_date' => '2024-02-29']);
        DB::table('service_payment_allocations')->insert(['tenant_id' => $tenantId, 'service_payment_event_id' => $event, 'service_obligation_id' => $id, 'amount' => 40]);

        $url = route('hub.finances', $tenantId);
        $this->actingAs($user)->withSession(['tenant_id' => $tenantId])->get($url)->assertForbidden();
        DB::table('tenant_user')->where('user_id', $user->id)->update(['roles' => json_encode(['service_provider'])]);
        $this->get($url)->assertOk()->assertHeader('Cache-Control', 'no-store, private')
            ->assertSee('Serviços')->assertSee('Recebido')->assertSee('R$ 40,00')
            ->assertSee('A receber')->assertSee('R$ 80,00')->assertDontSee('R$ 999,00');
        $month = $this->get($url.'?month=2024-02')->assertOk()->assertSee('Fevereiro de 2024')
            ->assertSee('29/02/2024 · R$ 40,00')->assertDontSee('R$ 80,00');
        $this->assertSame(29, substr_count($month->getContent(), 'data-chart-bar='));
        $this->withSession(['tenant_id' => $tenantId + 1])->get($url)->assertForbidden();
    }

    public function test_hub_agenda_loads_seven_days_only_for_the_current_providers_valid_orders(): void
    {
        [$user, $tenantId] = $this->fixture();
        Schema::create('service_providers', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('tenant_id');
            $table->unsignedBigInteger('user_id');
            $table->boolean('status');
            $table->softDeletes();
        });
        Schema::create('service_orders', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('tenant_id');
            $table->unsignedBigInteger('service_provider_id');
            $table->unsignedBigInteger('service_version_id')->nullable();
            $table->date('scheduled_date');
            $table->timestamp('scheduled_at')->nullable();
            $table->string('operational_status')->nullable();
            $table->string('status');
            $table->softDeletes();
        });
        $provider = DB::table('service_providers')->insertGetId(['tenant_id' => $tenantId, 'user_id' => $user->id, 'status' => true]);
        $order = ['tenant_id' => $tenantId, 'service_provider_id' => $provider, 'scheduled_date' => '2026-12-07',
            'status' => 'scheduled', 'operational_status' => 'scheduled', 'service_version_id' => 1];
        DB::table('service_orders')->insert([
            $order,
            array_replace($order, ['status' => 'cancelled']),
            array_replace($order, ['operational_status' => 'draft']),
            array_replace($order, ['service_provider_id' => $provider + 1]),
            array_replace($order, ['tenant_id' => $tenantId + 1]),
            array_replace($order, ['scheduled_date' => '2026-12-12']),
        ]);

        $url = route('hub.agenda', $tenantId).'?week=2026-12-03';
        $this->actingAs($user)->withSession(['tenant_id' => $tenantId])->get($url)->assertForbidden();
        DB::table('tenant_user')->where('user_id', $user->id)->update(['roles' => json_encode(['service_provider'])]);
        $response = $this->get($url)->assertOk()->assertHeader('Cache-Control', 'no-store, private')
            ->assertSee('07/12 · 1 ordem agendada')->assertSee('data-chart-period="2026-12-10"', false)->assertDontSee('12/12');
        $response->assertSee('data-period-scroll', false)->assertDontSee('home-activity-track', false);
        $this->assertSame(7, substr_count($response->getContent(), 'data-agenda-day'));
        $this->withSession(['tenant_id' => $tenantId + 1])->get($url)->assertForbidden();
    }

    public function test_hub_finances_billing_totals_require_accounting_access_and_exclude_drafts(): void
    {
        [$user, $tenantId] = $this->fixture();
        Schema::create('customer_billing_receipts', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('tenant_id');
            $table->string('status');
            $table->decimal('total_net', 12, 4);
            $table->decimal('amount_paid');
            $table->softDeletes();
        });
        Schema::create('customer_receipt_payments', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('tenant_id');
            $table->unsignedBigInteger('customer_billing_receipt_id');
            $table->decimal('amount', 12, 2);
            $table->date('payment_date');
        });
        DB::table('customer_billing_receipts')->insert([
            ['tenant_id' => $tenantId, 'status' => 'partially_paid', 'total_net' => 100, 'amount_paid' => 40],
            ['tenant_id' => $tenantId, 'status' => 'paid', 'total_net' => 20, 'amount_paid' => 20],
            ['tenant_id' => $tenantId, 'status' => 'draft', 'total_net' => 999, 'amount_paid' => 0],
            ['tenant_id' => $tenantId + 1, 'status' => 'pending_payment', 'total_net' => 999, 'amount_paid' => 0],
        ]);
        $date = now('America/Sao_Paulo')->startOfMonth()->addDays(10);
        DB::table('customer_receipt_payments')->insert([
            ['tenant_id' => $tenantId, 'customer_billing_receipt_id' => 1, 'amount' => 40, 'payment_date' => $date->toDateString()],
            ['tenant_id' => $tenantId, 'customer_billing_receipt_id' => 3, 'amount' => 999, 'payment_date' => $date->toDateString()],
        ]);
        $url = route('hub.finances', $tenantId);
        $this->actingAs($user)->withSession(['tenant_id' => $tenantId])->get($url)->assertForbidden();
        $permission = \Spatie\Permission\Models\Permission::findOrCreate('view_accounting_processes', 'web');
        Role::findOrCreate('admin', 'web')->givePermissionTo($permission);
        $response = $this->get($url)->assertOk()->assertSee('Faturamentos da organização')->assertDontSee('R$ 999,00')
            ->assertSee('data-finance-month-result', false)->assertSee($date->format('d/m/Y').' · R$ 40,00')
            ->assertSee('aria-controls="home-finance-balances"', false)->assertDontSee('<summary>', false);
        $this->assertSame(2, preg_match_all('/>\s*R\$ 60,00\s*</', $response->getContent()));
    }

    public function test_member_card_without_user_has_isolated_revocable_sessions_and_reissue(): void
    {
        [$admin, $tenantId, $associate] = $this->fixture();
        Schema::table('associates', fn (Blueprint $table) => $table->string('validation_token')->nullable());
        (require database_path('migrations/2026_12_05_000001_create_member_card_credentials.php'))->up();
        $access = app(\App\Services\MemberCardAccess::class);
        [$credential, $code] = $access->issue($associate, $admin->id);
        $this->assertNull($associate->user_id);
        $this->assertMatchesRegularExpression('/^[0-9A-HJKMNP-TV-Z]{4}$/', $code);
        $this->assertTrue(\App\Support\CampoDot::verify($credential->identifier, $code, $credential->code_hash));

        $request = Request::create('/member-access', 'POST');
        $this->assertNull($access->authenticate($request, $credential->identifier, 'invalid'));
        $this->assertNull($access->authenticate($request, $credential->identifier, $code));
        $this->assertNull($access->authenticate($request, $credential->identifier, $code, str_repeat('0', 64)));
        $token = $access->authenticate($request, $credential->identifier, $code, \App\Support\CampoDot::urlHash($credential->identifier));
        $this->assertNotNull($token);
        $request->cookies->set(\App\Services\MemberCardIdentity::COOKIE, $token);
        $identity = app(\App\Services\MemberCardIdentity::class)->resolve($request);
        $this->assertSame($associate->id, $identity->credential->associate_id);
        $this->assertSame('member_read_only', $identity::LEVEL);
        $this->assertEqualsWithDelta(now()->addMonthsNoOverflow(3)->timestamp, $identity->expires_at->timestamp, 5);
        $this->assertFalse($identity instanceof User);
        $this->travelTo($identity->expires_at, function () use ($request) {
            $this->assertNull(app(\App\Services\MemberCardIdentity::class)->resolve($request));
        });
        $pdf = app(\App\Services\MemberCardPdf::class)->render(\App\Models\Tenant::findOrFail($tenantId), $associate, null, true, $credential, $code);
        $this->assertStringStartsWith('%PDF-', $pdf);
        $view = view('wallet.card-pdf', [
            'associate' => $associate, 'tenant' => \App\Models\Tenant::findOrFail($tenantId),
            'name' => 'Associado sem conta', 'number' => '123', 'admission' => null, 'logo' => null,
            'photo' => null, 'qr' => '', 'cutMarks' => true, 'accessCode' => $code, 'accessIdentifier' => $credential->identifier,
            'palette' => \App\Support\MemberCardPalette::for(\App\Models\Tenant::findOrFail($tenantId)),
        ])->render();
        $this->assertStringContainsString('width: 18mm; height: 24mm', $view);
        $this->assertStringContainsString('85.6mm', $view);
        $this->assertStringContainsString('Assinatura do membro', $view);
        $this->assertStringContainsString('Assinatura da presidência', $view);
        $this->assertStringContainsString('<div class="finger">', $view);
        $this->assertStringContainsString('width: 171.2mm', $view);
        $this->assertStringContainsString(\App\Support\CampoDot::image($code), $view);
        $this->assertStringNotContainsString('>'.$code.'<', $view);
        $compact = rtrim(strtr(base64_encode(hex2bin($credential->identifier)), '+/', '-_'), '=');
        $this->get(route('member-card.compact', ['compact' => $compact]))
            ->assertRedirect(route('member-card.access', ['identifier' => $credential->identifier]));
        $this->get(route('member-card.compact', ['compact' => $compact, 'scan' => 1]))
            ->assertRedirect(route('member-card.scan', ['identifier' => $credential->identifier, 'start' => 1]));
        $this->assertSame(43, strlen($compact));
        $this->get(route('login'))->assertOk()->assertSee('Entrar com carteirinha');
        config([
            'services.yahoo.client_id' => 'test-client',
            'services.yahoo.client_secret' => 'test-secret',
            'services.yahoo.redirect' => 'http://localhost/auth/yahoo/callback',
            'passkeys.relying_party_id' => 'localhost',
            'passkeys.allowed_origins' => ['http://localhost'],
        ]);
        $scanUrl = route('member-card.scan', ['identifier' => $credential->identifier]);
        $this->getJson(route('auth.passkey.options'))->assertOk()->assertJsonStructure(['options' => ['challenge']])
            ->assertSessionHas('sgc.passkeys.authentication.purpose', 'authentication');
        $this->get(route('member-card.access', ['identifier' => $credential->identifier]))
            ->assertOk()
            ->assertHeader('Referrer-Policy', 'no-referrer')
            ->assertHeader('X-Robots-Tag', 'noindex, nofollow, noarchive')
            ->assertHeader('Permissions-Policy', 'publickey-credentials-get=(self), publickey-credentials-create=(self), camera=(), microphone=(), geolocation=()')
            ->assertSee('Passkey')
            ->assertSee(json_encode(route('auth.passkey.options')), false)
            ->assertDontSee('id="theme-toggle"', false)
            ->assertSee('Continuar com Google')
            ->assertSee('Entrar com Yahoo')
            ->assertSee($scanUrl)
            ->assertDontSee('id="cdScanner"', false)
            ->assertDontSee('000.000.000-00');
        $this->get($scanUrl)
            ->assertOk()
            ->assertHeader('Permissions-Policy', 'publickey-credentials-get=(self), publickey-credentials-create=(self), camera=(self), microphone=(), geolocation=()')
            ->assertSee('data-mode="optical"', false)
            ->assertSee('Frente da carteirinha')
            ->assertSee('data-qr-decoder=', false)
            ->assertSee('campo-auth-flow--scanner', false)
            ->assertSee(\App\Support\CampoDot::urlHash($credential->identifier));
        $this->get(route('member-card.access'))->assertOk()
            ->assertSee('data-mode="qr"', false)->assertSee('QR do verso');
        $public = $this->get(route('member-card.validate', ['token' => $associate->fresh()->validation_token]))->assertOk();
        $public->assertDontSee($credential->identifier);
        $admin->forceFill(['last_authenticated_at' => now()])->saveQuietly();
        $this->actingAs($admin)->get(route('member-card.access', ['identifier' => $credential->identifier]))
            ->assertOk()->assertSee(json_encode(route('security.reauth.passkey.options')), false);
        $this->getJson(route('security.reauth.passkey.options'))->assertOk()->assertJsonStructure(['options' => ['challenge']])
            ->assertSessionHas('sgc.passkeys.authentication.purpose', 'reauthentication')
            ->assertSessionHas('sgc.passkeys.authentication.user_id', $admin->id);
        $this->actingAs($admin)->get(route('member-card.admin', ['tenant' => 'tenant-a', 'associate' => $associate->id]))
            ->assertHeader('Permissions-Policy', 'publickey-credentials-get=(self), publickey-credentials-create=(self), camera=(), microphone=(self), geolocation=()')
            ->assertOk()->assertSee('Editar')->assertSee('Abrir ou imprimir');
        $credential->update(['code_hash' => \App\Support\CampoDot::hash($credential->identifier, $code)]);
        $this->assertFalse($access->hasPdf($credential));
        $this->assertStringStartsWith('%PDF-', $access->issuePdf($credential->tenant, $associate, $admin->id, replaceId: $credential->id));
        $second = \App\Models\MemberCardCredential::query()->latest('id')->firstOrFail();
        $newCode = \App\Support\CampoDot::reprintCode($second->identifier);
        $this->assertTrue(\App\Support\CampoDot::verify($second->identifier, $newCode, $second->code_hash));
        $this->assertNotSame($credential->identifier, $second->identifier);
        $this->assertNull($credential->fresh()->revoked_at);
        $this->assertNull($identity->fresh()->revoked_at);
        $this->assertNotNull(app(\App\Services\MemberCardIdentity::class)->resolve($request));
        $this->assertNotNull($access->authenticate(Request::create('/member-access', 'POST', [], [], [], ['REMOTE_ADDR' => '10.0.0.2']), $credential->identifier, $code, \App\Support\CampoDot::urlHash($credential->identifier)));
        $access->revoke($credential);
        $this->assertNotNull($identity->fresh()->revoked_at);
        $this->assertNull($second->fresh()->revoked_at);
        $this->assertNull(app(\App\Services\MemberCardIdentity::class)->resolve($request));
        $this->assertNull($access->authenticate(Request::create('/member-access', 'POST', [], [], [], ['REMOTE_ADDR' => '10.0.0.2']), $credential->identifier, $code, \App\Support\CampoDot::urlHash($credential->identifier)));
        $this->assertStringNotContainsString(json_encode($code), DB::table('security_events')->get()->toJson());
    }

    public function test_security_event_retention_keeps_the_three_month_boundary(): void
    {
        $this->travelTo(\Illuminate\Support\Carbon::parse('2026-12-06 12:00:00'));
        $cutoff = now()->subMonthsNoOverflow(3);

        $makeEvent = fn ($createdAt) => \App\Models\SecurityEvent::create([
            'event_type' => 'member_card.session_revoked',
            'result' => 'success',
            'correlation_id' => (string) Str::uuid(),
            'created_at' => $createdAt,
        ]);
        $old = $makeEvent($cutoff->copy()->subSecond());
        $boundary = $makeEvent($cutoff);
        $recent = $makeEvent(now());

        $this->artisan('model:prune', ['--model' => [\App\Models\SecurityEvent::class]])->assertSuccessful();
        $this->assertNull($old->fresh());
        $this->assertNotNull($boundary->fresh());
        $this->assertNotNull($recent->fresh());
    }

    public function test_member_card_reprint_keeps_the_credential_until_manual_revocation(): void
    {
        [$admin, $tenantId, $associate] = $this->fixture();
        Schema::table('associates', fn (Blueprint $table) => $table->string('validation_token')->nullable());
        (require database_path('migrations/2026_12_05_000001_create_member_card_credentials.php'))->up();
        $storage = Storage::fake('local');
        $params = ['tenant' => 'tenant-a', 'associate' => $associate->id];
        $index = route('member-card.admin', $params);
        $issue = route('member-card.issue', $params);
        $contributionIssue = route('contributions.card.issue', ['tenant' => 'tenant-a']);

        $this->post($issue)->assertRedirect(route('login'));
        $this->assertFalse($admin->recentlyAuthenticated());
        $this->actingAs($admin);
        $directory = route('member-card.index', ['tenant' => 'tenant-a']);
        $this->get($directory.'?q=Protegida&status=pending')->assertOk()->assertSee('Pessoa Protegida')->assertSee($index);
        $this->get($index)->assertOk()->assertSee('Nenhuma carteira emitida');
        $this->get($index.'?tab=edit')->assertOk()->assertSee('Fotografia');
        $notificationsUrl = route('notifications.unread-count', ['tenant' => 'tenant-a']);
        $this->from($notificationsUrl)->patch(route('member-card.update', $params), ['member_code' => 'SGC-452', 'admission_date' => '2024-03-12'])
            ->assertRedirect($index.'?tab=edit')->assertSessionHasNoErrors();
        $this->from($notificationsUrl)->patch(route('member-card.update', $params), ['state' => 'Minas Gerais'])
            ->assertRedirect($index.'?tab=edit')->assertSessionHasErrors('state');
        $this->assertSame('SGC-452', $associate->fresh()->member_code);
        $this->get(route('member-card.preview', $params))->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $this->assertNull($associate->fresh()->validation_token);
        $this->get(route('contributions.card.booklet', ['tenant' => 'tenant-a', 'associate' => $associate->id, 'year' => 2027, 'all_months' => 1]))
            ->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $this->assertDatabaseCount('member_card_credentials', 0);
        $this->post(route('member-card.photo', $params), [
            'photo' => UploadedFile::fake()->image('foto.jpg', 600, 800),
        ])->assertRedirect($index.'?tab=edit')->assertSessionHasNoErrors();
        $storage->assertExists($associate->fresh()->card_photo_path);
        $this->from($notificationsUrl)->post(route('member-card.photo', $params))
            ->assertRedirect($index.'?tab=edit')->assertSessionHasErrors('photo');
        $this->post($issue, ['year' => 2026])->assertRedirect($index);
        $first = \App\Models\MemberCardCredential::query()->sole();
        $pdfUrl = route('member-card.issued.pdf', [...$params, 'credential' => $first->id]);
        $pdf = $this->get($pdfUrl)->assertOk()->assertHeader('Content-Type', 'application/pdf')->getContent();
        $this->assertStringStartsWith('%PDF-', $pdf);
        $files = $storage->allFiles('member-cards');
        $this->assertSame([], $files);

        $this->get($index)->assertOk()->assertSee('Abrir ou imprimir')->assertSee($pdfUrl);
        $reuse = $this->post($contributionIssue, [
            'associate' => $associate->id, 'year' => 2027,
        ])->assertOk()->getContent();
        $this->assertStringStartsWith('%PDF-', $reuse);
        $this->assertNull($first->fresh()->revoked_at);
        $this->assertDatabaseCount('member_card_credentials', 1);
        $this->postJson(route('member-card.revoke', $params), ['credential_id' => $first->id])->assertStatus(423);

        $otherId = DB::table('associates')->insertGetId([
            'tenant_id' => $tenantId, 'nickname' => 'Outro associado',
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $this->get(route('member-card.issued.pdf', ['tenant' => 'tenant-a', 'associate' => $otherId, 'credential' => $first->id]))
            ->assertNotFound();

        $this->post($issue, ['replace_credential_id' => $first->id])->assertRedirect($index);
        $this->assertDatabaseCount('member_card_credentials', 1);
        $this->assertNull($first->fresh()->revoked_at);
        $this->get($pdfUrl)->assertOk();
        $admin->forceFill(['last_authenticated_at' => now()])->saveQuietly();
        $this->post(route('member-card.revoke', $params), ['credential_id' => $first->id])->assertRedirect();
        $this->assertNotNull($first->fresh()->revoked_at);
        $this->post($issue)->assertRedirect($index);
        $this->assertDatabaseCount('member_card_credentials', 2);
        $this->postJson($issue, ['replace_credential_id' => $first->id])->assertUnprocessable()
            ->assertJsonValidationErrors('replace_credential_id');
        $this->assertDatabaseCount('member_card_credentials', 2);
        $this->get($pdfUrl)->assertNotFound();
        $this->get($index.'?tab=versions')->assertOk()->assertSee('Revogada');
        $this->assertSame([], $storage->allFiles('member-cards'));
        $this->get($directory.'?q=SGC-452&status=active')->assertOk()->assertSee('Pessoa Protegida')->assertSee('Carteira ativa');

        $memberId = DB::table('users')->insertGetId(['name' => 'Membro', 'status' => true]);
        DB::table('tenant_user')->insert(['tenant_id' => $tenantId, 'user_id' => $memberId, 'status' => true]);
        $this->be(User::findOrFail($memberId));
        $this->get($directory)->assertForbidden();
        $this->get($index)->assertForbidden();
        $this->get($pdfUrl)->assertForbidden();
        $this->post($issue)->assertForbidden();
        $this->post($contributionIssue, ['associate' => $associate->id])->assertForbidden();
        $this->assertDatabaseCount('member_card_credentials', 2);

        $associate->forceFill(['user_id' => $memberId])->saveQuietly();
        $ownCard = route('wallet.credential.pdf', ['tenant' => 'tenant-a']);
        $this->get($ownCard)->assertRedirect(route('identity.confirm'));
        $now = now()->timestamp;
        $this->withSession(['identity.confirmation' => ['user' => $memberId, 'at' => $now, 'activity' => $now]])
            ->get($ownCard)->assertOk()->assertHeader('Content-Type', 'application/pdf');
    }

    public function test_member_card_distributed_failures_block_the_credential(): void
    {
        [$admin, , $associate] = $this->fixture();
        Schema::table('associates', fn (Blueprint $table) => $table->string('validation_token')->nullable());
        (require database_path('migrations/2026_12_05_000001_create_member_card_credentials.php'))->up();
        $access = app(\App\Services\MemberCardAccess::class);
        [$credential, $code] = $access->issue($associate, $admin->id);
        $this->assertNotSame(\App\Support\CampoDot::DISPLAY_CODE, $code);
        $originalHash = $credential->code_hash;
        $credential->update(['code_hash' => \App\Support\CampoDot::hash($credential->identifier, \App\Support\CampoDot::DISPLAY_CODE)]);
        $this->assertNull($access->authenticate(Request::create('/'), $credential->identifier, \App\Support\CampoDot::DISPLAY_CODE, \App\Support\CampoDot::urlHash($credential->identifier)));
        $credential->update(['code_hash' => $originalHash]);
        $incorrectCode = $code === '0001' ? '0002' : '0001';
        for ($attempt = 1; $attempt <= 5; $attempt++) {
            $request = Request::create('/member-access', 'POST', [], [], [], ['REMOTE_ADDR' => '10.1.0.'.$attempt]);
            $this->assertNull($access->authenticate($request, $credential->identifier, $incorrectCode, \App\Support\CampoDot::urlHash($credential->identifier)));
        }
        $this->assertTrue($credential->fresh()->blocked_until->isFuture());
        $request = Request::create('/member-access', 'POST', [], [], [], ['REMOTE_ADDR' => '10.1.0.50']);
        $this->assertNull($access->authenticate($request, $credential->identifier, $code, \App\Support\CampoDot::urlHash($credential->identifier)));
    }

    public function test_card_login_drops_linked_admin_web_access_and_scopes_the_digital_card(): void
    {
        [$admin, $tenantId, $associate] = $this->fixture();
        Schema::table('associates', fn (Blueprint $table) => $table->string('validation_token')->nullable());
        (require database_path('migrations/2026_12_05_000001_create_member_card_credentials.php'))->up();
        (require database_path('migrations/2026_08_01_000001_create_financial_receipts_table.php'))->up();
        (require database_path('migrations/2026_12_05_000002_create_associative_contributions.php'))->up();
        DB::table('contribution_settings')->insert(['tenant_id' => $tenantId, 'enabled' => true]);
        Schema::create('sales_projects', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('tenant_id');
            $table->string('status');
            $table->boolean('restrict_participants')->default(false);
            $table->softDeletes();
        });
        Schema::create('project_associates', function (Blueprint $table): void {
            $table->unsignedBigInteger('tenant_id');
            $table->unsignedBigInteger('sales_project_id');
            $table->unsignedBigInteger('associate_id');
            $table->string('status');
        });
        Schema::create('production_deliveries', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('tenant_id');
            $table->unsignedBigInteger('sales_project_id');
            $table->unsignedBigInteger('associate_id');
            $table->unsignedBigInteger('parent_delivery_id')->nullable();
            $table->string('status');
            $table->softDeletes();
        });
        $projectId = DB::table('sales_projects')->insertGetId(['tenant_id' => $tenantId, 'status' => 'active']);
        $associate->forceFill(['user_id' => $admin->id])->saveQuietly();
        $dashboard = route('associate.dashboard', ['tenant' => 'tenant-a']);
        $memberRole = Role::findOrCreate('associado');
        $admin->assignRole($memberRole);
        $this->actingAs($admin)->withSession(['identity.confirmation' => [
            'user' => $admin->id, 'at' => now()->timestamp, 'activity' => now()->timestamp,
        ]])->get($dashboard)->assertOk()
            ->assertSee('data-push-permission-entry="true"', false);
        $admin->removeRole($memberRole);
        [$credential, $code] = app(\App\Services\MemberCardAccess::class)->issue($associate, $admin->id);
        $this->actingAs($admin)->post(route('member-card.login'), ['identifier' => $credential->identifier, 'code' => $code, 'url_hash' => \App\Support\CampoDot::urlHash($credential->identifier)])
            ->assertRedirect($dashboard)->assertCookie(\App\Services\MemberCardIdentity::COOKIE);
        $this->assertGuest('web');
        $this->get(route('member-card.admin', ['tenant' => 'tenant-a', 'associate' => $associate->id]))->assertRedirect(route('login'));
        $token = app(\App\Services\MemberCardAccess::class)->authenticate(Request::create('/'), $credential->identifier, $code, \App\Support\CampoDot::urlHash($credential->identifier));
        $cardPage = $this->withCookie(\App\Services\MemberCardIdentity::COOKIE, $token)
            ->get($dashboard.'?associate=999&tenant=999')
            ->assertOk()->assertSee('Portal do associado')->assertSee('Acessar sistema completo')
            ->assertDontSee('id="pushPermissionDialog"', false)
            ->assertSee('<h3>'.e($associate->display_name).'</h3>', false)
            ->assertSee('Acesso por carteirinha')->assertSee('<p>Tenant A</p>', false)
            ->assertSee('action="'.route('member-card.logout').'"', false)
            ->assertSee(route('contributions.member', ['tenant' => 'tenant-a']))
            ->assertSee(route('associate.services', ['tenant' => 'tenant-a']))
            ->assertDontSee(route('associate.projects', ['tenant' => 'tenant-a']))
            ->assertDontSee(route('associate.ledger', ['tenant' => 'tenant-a']))
            ->assertDontSee('data-member-summary="receivable"', false)
            ->assertDontSee($admin->email)->assertDontSee('Membro não identificado');
        preg_match('/id="dotPanel"[^>]*data-context="([^"]+)"/', $cardPage->getContent(), $matches);
        $lume = json_decode(html_entity_decode($matches[1]), true, flags: JSON_THROW_ON_ERROR);
        self::assertSame('/tenant-a/associate/dot', $lume['endpoint']);
        $this->withCredentials()->withCookie(config('session.cookie'), session()->getId())
            ->postJson($lume['endpoint'], ['mode' => 'open', 'scope' => $lume['scope']])
            ->assertOk()->assertJsonStructure(['message', 'examples']);
        $this->get(route('associate.data.dashboard', ['tenant' => 'tenant-a']), ['Accept' => 'application/json'])
            ->assertOk()->assertJsonPath('projects', [])->assertJsonPath('summary.active_projects', 0);
        $this->get(route('associate.ledger', ['tenant' => 'tenant-a']))
            ->assertOk()->assertSee('Nenhuma movimentação registrada')->assertDontSee('A receber');

        DB::table('project_associates')->insert([
            'tenant_id' => $tenantId, 'sales_project_id' => $projectId, 'associate_id' => $associate->id, 'status' => 'active',
        ]);
        $this->get($dashboard)->assertOk()->assertSee(route('associate.projects', ['tenant' => 'tenant-a']))
            ->assertSee(route('associate.deliveries', ['tenant' => 'tenant-a']))
            ->assertDontSee('data-member-summary="receivable"', false);

        $delivery = ['tenant_id' => $tenantId, 'sales_project_id' => $projectId, 'associate_id' => $associate->id, 'status' => 'approved'];
        $parentId = DB::table('production_deliveries')->insertGetId($delivery);
        DB::table('production_deliveries')->insert($delivery + ['parent_delivery_id' => $parentId]);
        $this->get($dashboard)->assertOk()->assertSee('data-member-summary="receivable"', false)
            ->assertSee(route('associate.ledger', ['tenant' => 'tenant-a']));

        $this->get(route('associate.dashboard', ['tenant' => 'tenant-b']))->assertForbidden();
        $this->get(route('wallet.credential.pdf', ['tenant' => 'tenant-a']))->assertRedirect(route('login'));
        $this->get(route('login'))->assertRedirect($dashboard);
        $this->get(route('member-card.access'))->assertRedirect($dashboard);
        $this->withCredentials()->getJson(route('auth.state'))->assertOk()->assertJsonPath('redirect', $dashboard);
        Schema::create('notifications', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->string('type');
            $table->morphs('notifiable');
            $table->text('data');
            $table->timestamp('read_at')->nullable();
            $table->timestamps();
        });
        foreach (['associado' => 'Aviso do associado', 'admin' => 'Aviso administrativo'] as $role => $title) {
            $admin->notify(new \App\Notifications\TenantEventNotification([
                'tenant_id' => $tenantId, 'recipient_role' => $role, 'title' => $title,
            ]));
        }
        $this->getJson(route('notifications.unread-count', ['tenant' => 'tenant-a']))
            ->assertOk()->assertJsonPath('count', 1);
        $this->get(route('notifications.index', ['tenant' => 'tenant-a']))
            ->assertOk()->assertSee('Aviso do associado')->assertDontSee('Aviso administrativo');
        $this->get(route('member-card.confirm-own'))->assertRedirect(route('login', ['account' => 1]))
            ->assertSessionHas('identity.card_target.user', $admin->id);
        $this->get(route('member-card.portal'))->assertRedirect($dashboard);
        $this->post(route('member-card.logout'))->assertStatus(303)->assertRedirect(route('login'))
            ->assertCookieExpired(\App\Services\MemberCardIdentity::COOKIE);
        $this->postJson(route('member-card.logout'))->assertOk()->assertJsonPath('redirect', '/login')
            ->assertCookieExpired(\App\Services\MemberCardIdentity::COOKIE);
        $this->assertNull(app(\App\Services\MemberCardIdentity::class)->resolveToken($token));
        $this->post(route('member-card.logout'))->assertStatus(303)->assertRedirect(route('login'))
            ->assertCookieExpired(\App\Services\MemberCardIdentity::COOKIE);
        $this->get(route('login'))->assertOk()->assertSee('Entrar no Sinorb');
        $this->get(route('member-card.portal', ['section' => 'card']))->assertRedirect(route('member-card.access'));
    }

    public function test_operational_limits_allow_authenticated_work_and_isolate_routes_and_tenants(): void
    {
        [$admin] = $this->fixture();
        Route::get('/test-operations/{tenant}/pdf', fn () => response()->noContent())
            ->middleware('throttle.operations:2,1')->name('test.operations.pdf');
        Route::get('/test-operations/{tenant}/report', fn () => response()->noContent())
            ->middleware('throttle.operations:2,1')->name('test.operations.report');

        $pdfUrl = '/test-operations/tenant-a/pdf';
        $this->get($pdfUrl)->assertNoContent()->assertHeader('X-RateLimit-Limit', '2');
        $this->get($pdfUrl)->assertNoContent();
        $this->get($pdfUrl)->assertTooManyRequests();

        $this->actingAs($admin);
        for ($attempt = 0; $attempt < 90; $attempt++) {
            $this->get($pdfUrl)->assertNoContent()->assertHeader('X-RateLimit-Limit', '90');
        }
        $this->get($pdfUrl)->assertTooManyRequests();
        $this->get('/test-operations/tenant-a/report')->assertNoContent();
        $this->get('/test-operations/tenant-b/pdf')->assertNoContent();
    }

    public function test_admin_confirmation_in_a_regular_browser_is_bound_to_the_session_and_locks_without_signing_out(): void
    {
        [$admin] = $this->fixture();
        Route::middleware('web')->get('/test-admin-entry', fn () => response()->noContent());
        $this->be($admin)->withHeader('User-Agent', 'Mozilla/5.0');
        $this->get('/test-admin-entry?section=reports')->assertRedirect(route('identity.confirm'))
            ->assertSessionHas('identity.return', '/test-admin-entry?section=reports');
        $this->get(route('identity.confirm'))->assertOk()->assertSee('Confirme sua identidade')->assertSee('Sair da conta');
        $this->getJson(route('identity.status'))->assertOk()->assertJsonPath('confirmation_required', true);
        $this->get(route('offline'))->assertOk()->assertSee('Voltar ao Sinorb')
            ->assertSessionHas('identity.return', '/test-admin-entry?section=reports');
        $this->getJson(route('session.csrf-token'))->assertOk()->assertJsonStructure(['csrf_token']);
        $this->assertAuthenticatedAs($admin);

        $now = now()->timestamp;
        $this->withSession(['identity.confirmation' => ['user' => $admin->id + 1, 'at' => $now, 'activity' => $now]])
            ->get('/test-admin-entry')->assertRedirect(route('identity.confirm'));
        $this->withSession(['identity.confirmation' => ['user' => $admin->id, 'at' => $now, 'activity' => $now]])
            ->get('/test-admin-entry')->assertNoContent();
        $this->getJson(route('identity.status'))->assertOk()->assertJsonPath('confirmation_required', false);
        $this->postJson(route('identity.lock'))->assertOk()->assertJson(['confirmation_required' => true]);
        $this->getJson('/test-admin-entry')->assertStatus(423)->assertHeader('X-SGC-Identity-Required', 'app');
        $this->assertAuthenticatedAs($admin);

        $this->withSession(['identity.confirmation' => ['user' => $admin->id, 'at' => $now - 901, 'activity' => $now - 901]])
            ->get('/test-admin-entry')->assertRedirect(route('identity.confirm'));
        $this->withSession(['identity.confirmation' => ['user' => $admin->id, 'at' => $now - 43201, 'activity' => $now]])
            ->get('/test-admin-entry')->assertRedirect(route('identity.confirm'));
    }

    public function test_identity_activity_renews_only_a_still_valid_confirmation(): void
    {
        [$admin] = $this->fixture();
        $now = now()->timestamp;
        $this->be($admin)->withSession(['identity.confirmation' => [
            'user' => $admin->id, 'at' => $now - 1200, 'activity' => $now - 840,
        ]])->getJson(route('identity.status', ['activity' => 1]))
            ->assertOk()->assertJsonPath('confirmation_required', false)
            ->assertSessionHas('identity.confirmation.activity', $now);

        $this->withSession(['identity.confirmation' => [
            'user' => $admin->id, 'at' => $now - 1200, 'activity' => $now - 901,
        ]])->getJson(route('identity.status', ['activity' => 1]))
            ->assertOk()->assertJsonPath('confirmation_required', true)
            ->assertSessionHas('identity.confirmation.activity', $now - 901);
    }

    private function fixture(): array
    {
        $userId = DB::table('users')->insertGetId([
            'name' => 'Global Admin', 'email' => 'admin@example.test', 'password' => bcrypt('secret'), 'status' => true,
            'webauthn_user_handle' => Base64UrlSafe::encodeUnpadded(random_bytes(32)), 'created_at' => now(), 'updated_at' => now(),
        ]);
        $tenantId = DB::table('tenants')->insertGetId(['name' => 'Tenant A', 'slug' => 'tenant-a', 'active' => true, 'created_at' => now(), 'updated_at' => now()]);
        DB::table('tenant_user')->insert(['tenant_id' => $tenantId, 'user_id' => $userId, 'is_admin' => true, 'roles' => json_encode(['admin']), 'status' => true, 'tenant_name' => 'Admin Local', 'created_at' => now(), 'updated_at' => now()]);
        $associateId = DB::table('associates')->insertGetId(['tenant_id' => $tenantId, 'nickname' => 'Pessoa Protegida', 'cpf_cnpj' => '00000000000', 'created_at' => now(), 'updated_at' => now()]);

        return [User::query()->findOrFail($userId), $tenantId, Associate::withoutGlobalScopes()->findOrFail($associateId)];
    }
}
