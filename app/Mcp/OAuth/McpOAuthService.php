<?php

namespace App\Mcp\OAuth;

use App\Mcp\McpContext;
use App\Mcp\Security\McpAccessPolicy;
use App\Mcp\Security\McpServerAllowlist;
use App\Models\Associate;
use App\Models\McpClient;
use App\Models\McpEphemeralLink;
use App\Models\McpGrant;
use App\Models\McpOAuthAuthorizationCode;
use App\Models\McpToken;
use App\Models\ServiceProvider;
use App\Models\Tenant;
use App\Models\User;
use App\Services\SecurityAuditService;
use App\Services\TenantIdentityService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use InvalidArgumentException;
use RuntimeException;

final class McpOAuthService
{
    public function __construct(
        private readonly McpAccessPolicy $policy,
        private readonly SecurityAuditService $audit,
        private readonly McpServerAllowlist $allowlist,
    ) {}

    /**
     * Resolve which official AI agent owns all provided redirect URIs.
     *
     * @param  list<string>  $redirectUris
     */
    public function resolveAgentKeyFromRedirectUris(array $redirectUris): ?string
    {
        if ($redirectUris === [] || count($redirectUris) > 10) {
            return null;
        }

        $resolved = null;
        foreach ($redirectUris as $uri) {
            if (! is_string($uri) || strlen($uri) > 512) {
                return null;
            }
            $agentKey = $this->agentKeyForUri($uri);
            if ($agentKey === null) {
                return null;
            }
            if ($resolved === null) {
                $resolved = $agentKey;
            } elseif ($resolved !== $agentKey) {
                return null;
            }
        }

        return $resolved;
    }

    public function agentKeyForUri(string $uri): ?string
    {
        if (str_contains($uri, '#') || ! filter_var($uri, FILTER_VALIDATE_URL)) {
            return null;
        }

        $parts = parse_url($uri);
        $scheme = strtolower((string) ($parts['scheme'] ?? ''));
        $host = strtolower((string) ($parts['host'] ?? ''));

        if ($host === '' || isset($parts['user']) || isset($parts['pass'])) {
            return null;
        }

        if ($scheme === 'http') {
            if (app()->environment(['local', 'testing']) && in_array($host, ['localhost', '127.0.0.1'], true)) {
                return 'local_dev';
            }

            return null;
        }

        if ($scheme !== 'https') {
            return null;
        }

        foreach ((array) config('mcp.agents', []) as $agentKey => $meta) {
            if ($agentKey === 'custom' || $agentKey === 'authorized_server') {
                continue;
            }
            foreach ((array) ($meta['redirect_hosts'] ?? []) as $pattern) {
                if ($this->hostMatches($host, (string) $pattern)) {
                    return (string) $agentKey;
                }
            }
        }

        if ($this->allowlist->matchesGlobalOrTenantClientHost($host)) {
            return 'authorized_server';
        }

        return null;
    }

    public function isAllowedOrigin(?string $origin): bool
    {
        return $this->allowlist->isAllowedOrigin($origin);
    }

    /**
     * Dynamic Client Registration (RFC 7591) restricted to allowlisted AI agent redirect URIs.
     *
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed>
     */
    public function registerDynamicClient(array $payload, ?Request $request = null): array
    {
        if (! config('mcp.dcr_enabled', true)) {
            $this->audit->record('mcp_dcr_rejected', 'denied', [
                'context' => ['reason' => 'registration_disabled'],
            ], $request);
            throw new RuntimeException('registration_disabled');
        }

        $redirectUris = $payload['redirect_uris'] ?? null;
        if (! is_array($redirectUris) || ! array_is_list($redirectUris) || $redirectUris === []) {
            throw new InvalidArgumentException('Informe ao menos uma redirect_uri válida.');
        }

        $agentKey = $this->resolveAgentKeyFromRedirectUris($redirectUris);
        if ($agentKey === null) {
            $this->audit->record('mcp_dcr_rejected', 'denied', [
                'context' => ['reason' => 'redirect_uri_not_allowlisted'],
            ], $request);
            throw new InvalidArgumentException('A redirect_uri informada não pertence a um agente de IA autorizado.');
        }

        $rawName = trim((string) ($payload['client_name'] ?? ''));
        $defaultLabel = (string) config("mcp.agents.{$agentKey}.label", 'Agente MCP');
        $name = Str::limit($rawName !== '' ? $rawName : $defaultLabel, 120, '');

        $clientId = 'mcp_'.bin2hex(random_bytes(16));
        $client = McpClient::query()->create([
            'client_id' => $clientId,
            'client_secret_hash' => null,
            'name' => $name,
            'agent_key' => $agentKey,
            'tenant_id' => null,
            'redirect_uris' => array_values($redirectUris),
            'is_dynamic' => true,
            'is_active' => true,
        ]);

        $this->audit->record('mcp_dcr_registered', 'success', [
            'context' => ['agent_key' => $agentKey, 'client_name' => $client->name],
        ], $request);

        return [
            'client_id' => $client->client_id,
            'client_name' => $client->name,
            'redirect_uris' => $client->redirect_uris,
            'grant_types' => ['authorization_code', 'refresh_token'],
            'response_types' => ['code'],
            'token_endpoint_auth_method' => 'none',
            'client_id_issued_at' => $client->created_at?->timestamp ?? time(),
            'agent_key' => $agentKey,
        ];
    }

    /**
     * Create a tenant-bound custom OAuth client (admin only).
     *
     * @param  list<string>  $redirectUris
     * @return array{client: McpClient, client_secret: string}
     */
    public function createCustomClient(Tenant $tenant, User $actor, string $name, array $redirectUris): array
    {
        if ($redirectUris === []) {
            throw new InvalidArgumentException('Informe ao menos uma redirect_uri.');
        }
        foreach ($redirectUris as $uri) {
            if (! is_string($uri) || str_contains($uri, '#') || ! filter_var($uri, FILTER_VALIDATE_URL)) {
                throw new InvalidArgumentException('Redirect URI inválida.');
            }
            $parts = parse_url($uri);
            $scheme = strtolower((string) ($parts['scheme'] ?? ''));
            $host = strtolower((string) ($parts['host'] ?? ''));
            $isLoopback = app()->environment(['local', 'testing']) && in_array($host, ['localhost', '127.0.0.1'], true);
            if ($scheme !== 'https' && ! ($scheme === 'http' && $isLoopback)) {
                throw new InvalidArgumentException('A redirect URI deve usar HTTPS.');
            }
        }

        $plainSecret = 'mcps_'.bin2hex(random_bytes(24));
        $client = McpClient::query()->create([
            'client_id' => 'mcp_'.bin2hex(random_bytes(16)),
            'client_secret_hash' => hash('sha256', $plainSecret),
            'name' => Str::limit(trim($name), 120, ''),
            'agent_key' => 'custom',
            'tenant_id' => $tenant->id,
            'redirect_uris' => array_values($redirectUris),
            'is_dynamic' => false,
            'is_active' => true,
            'created_by' => $actor->id,
        ]);

        $this->audit->record('mcp_custom_client_created', 'success', [
            'tenant_id' => $tenant->id,
            'actor_user_id' => $actor->id,
            'context' => ['client_name' => $client->name, 'agent_key' => 'custom'],
        ]);

        return ['client' => $client, 'client_secret' => $plainSecret];
    }

    /**
     * @param  list<string>  $scopes
     */
    public function issueAuthorizationCode(
        McpClient $client,
        Tenant $tenant,
        User $user,
        string $redirectUri,
        string $codeChallenge,
        string $codeChallengeMethod,
        array $scopes,
        ?string $resource = null,
    ): string {
        if ($codeChallengeMethod !== 'S256' || strlen($codeChallenge) < 43 || strlen($codeChallenge) > 128) {
            throw new InvalidArgumentException('PKCE S256 inválido.');
        }

        $plainCode = bin2hex(random_bytes(32));
        $ttl = max(30, min(300, (int) config('mcp.auth_code_ttl_seconds', 120)));

        McpOAuthAuthorizationCode::query()->create([
            'code_hash' => hash('sha256', $plainCode),
            'mcp_client_id' => $client->id,
            'tenant_id' => $tenant->id,
            'user_id' => $user->id,
            'redirect_uri' => $redirectUri,
            'code_challenge' => $codeChallenge,
            'code_challenge_method' => 'S256',
            'scopes' => array_values(array_unique($scopes)),
            'resource' => $resource,
            'expires_at' => now()->addSeconds($ttl),
        ]);

        $this->audit->record('mcp_oauth_code_issued', 'success', [
            'tenant_id' => $tenant->id,
            'actor_user_id' => $user->id,
            'context' => ['agent_key' => $client->agent_key, 'scopes' => array_values(array_unique($scopes))],
        ]);

        return $plainCode;
    }

    /**
     * @return array<string, mixed>
     */
    public function exchangeAuthorizationCode(
        McpClient $client,
        string $code,
        string $redirectUri,
        string $codeVerifier,
        ?string $clientSecret = null,
        ?Request $request = null,
    ): array {
        $this->assertClientSecret($client, $clientSecret);

        $codeHash = hash('sha256', $code);

        return DB::transaction(function () use ($client, $codeHash, $redirectUri, $codeVerifier, $request): array {
            $record = McpOAuthAuthorizationCode::query()
                ->where('code_hash', $codeHash)
                ->where('mcp_client_id', $client->id)
                ->lockForUpdate()
                ->first();

            if (! $record || $record->consumed_at !== null || $record->expires_at->isPast()) {
                throw new RuntimeException('invalid_grant');
            }

            if (! hash_equals($record->redirect_uri, $redirectUri)) {
                throw new RuntimeException('invalid_grant');
            }

            if (! preg_match('/^[A-Za-z0-9\-._~]{43,128}$/D', $codeVerifier)) {
                throw new RuntimeException('invalid_grant');
            }

            $expectedChallenge = $this->base64UrlEncode(hash('sha256', $codeVerifier, true));
            if (! hash_equals($record->code_challenge, $expectedChallenge)) {
                throw new RuntimeException('invalid_grant');
            }

            $updated = McpOAuthAuthorizationCode::query()
                ->whereKey($record->id)
                ->whereNull('consumed_at')
                ->update(['consumed_at' => now()]);

            if ($updated !== 1) {
                throw new RuntimeException('invalid_grant');
            }

            $user = User::query()->find($record->user_id);
            $tenant = Tenant::query()->find($record->tenant_id);
            if (! $user || ! $tenant) {
                throw new RuntimeException('access_denied');
            }

            $auth = $this->policy->memberAuthorization($user, $tenant, $client, (array) $record->scopes);
            if ($auth === null) {
                throw new RuntimeException('access_denied');
            }

            $grant = McpGrant::query()->create([
                'tenant_id' => $tenant->id,
                'user_id' => $user->id,
                'mcp_client_id' => $client->id,
                'agent_key' => $client->agent_key,
                'scopes' => $auth['effective_scopes'],
                'token_family' => (string) Str::uuid(),
                'last_used_at' => now(),
            ]);

            $pair = $this->issueTokenPair($grant, $auth['effective_scopes']);

            $this->audit->record('mcp_oauth_token_issued', 'success', [
                'tenant_id' => $tenant->id,
                'actor_user_id' => $user->id,
                'context' => [
                    'agent_key' => $client->agent_key,
                    'grant_id' => $grant->id,
                    'scopes' => $auth['effective_scopes'],
                ],
            ], $request);

            return $pair + [
                'tenant_id' => $tenant->id,
                'tenant_name' => $tenant->name,
            ];
        });
    }

    /**
     * @return array<string, mixed>
     */
    public function rotateRefreshToken(
        McpClient $client,
        string $refreshToken,
        ?string $clientSecret = null,
        ?Request $request = null,
    ): array {
        $this->assertClientSecret($client, $clientSecret);

        $hash = hash('sha256', $refreshToken);

        $reusedGrant = null;

        $result = DB::transaction(function () use ($client, $hash, &$reusedGrant): ?array {
            $token = McpToken::query()
                ->with('grant')
                ->where('token_hash', $hash)
                ->where('token_type', 'refresh')
                ->lockForUpdate()
                ->first();

            if (! $token || ! $token->grant || (int) $token->grant->mcp_client_id !== (int) $client->id) {
                throw new RuntimeException('invalid_grant');
            }

            $grant = $token->grant;

            // Reuse detection: capture grant and return null so transaction commits cleanly,
            // then revoke the entire family outside this block without rolling back.
            if ($token->rotated_at !== null || $token->revoked_at !== null || $grant->isRevoked()) {
                $reusedGrant = $grant;

                return null;
            }

            if ($token->expires_at->isPast()) {
                throw new RuntimeException('invalid_grant');
            }

            $user = User::query()->find($grant->user_id);
            $tenant = Tenant::query()->find($grant->tenant_id);
            if (! $user || ! $tenant) {
                $this->revokeGrant($grant, null, 'Usuário ou organização indisponível.');

                return ['error' => 'invalid_grant'];
            }

            $auth = $this->policy->memberAuthorization($user, $tenant, $client, (array) $token->scopes);
            if ($auth === null) {
                $this->revokeGrant($grant, null, 'Autorização revogada.');

                return ['error' => 'invalid_grant'];
            }

            $token->forceFill(['rotated_at' => now(), 'last_used_at' => now()])->save();
            $grant->forceFill(['scopes' => $auth['effective_scopes'], 'last_used_at' => now()])->save();

            return $this->issueTokenPair($grant, $auth['effective_scopes']);
        });

        if ($reusedGrant !== null) {
            $this->revokeGrant($reusedGrant, null, 'Reuso de refresh token detectado.');
            $this->audit->record('mcp_token_reuse_detected', 'denied', [
                'tenant_id' => $reusedGrant->tenant_id,
                'actor_user_id' => $reusedGrant->user_id,
                'context' => ['grant_id' => $reusedGrant->id, 'agent_key' => $reusedGrant->agent_key],
            ], $request);

            throw new RuntimeException('invalid_grant');
        }

        if ($result === null || isset($result['error'])) {
            throw new RuntimeException('invalid_grant');
        }

        return $result;
    }

    public function authenticateBearer(string $plainToken): ?McpContext
    {
        if (! config('mcp.enabled', true) || ! preg_match('/^mcpa_[a-f0-9]{64}$/D', $plainToken)) {
            return null;
        }

        $token = McpToken::query()
            ->with(['grant.client', 'tenant', 'user'])
            ->where('token_hash', hash('sha256', $plainToken))
            ->where('token_type', 'access')
            ->first();

        if (! $token || ! $token->isUsable()) {
            return null;
        }

        $grant = $token->grant;
        $client = $grant?->client;
        $tenant = $token->tenant;
        $user = $token->user;

        if (! $grant || $grant->isRevoked() || ! $client || ! $tenant || ! $user) {
            return null;
        }

        // Re-check live authorization on every request.
        $auth = $this->policy->memberAuthorization($user, $tenant, $client, (array) $token->scopes);
        if ($auth === null) {
            return null;
        }

        if ($token->last_used_at === null || $token->last_used_at->lt(now()->subSeconds(60))) {
            $token->forceFill(['last_used_at' => now()])->saveQuietly();
            $grant->forceFill(['last_used_at' => now()])->saveQuietly();
        }

        $associate = Associate::withoutGlobalScopes()
            ->where('tenant_id', $tenant->id)
            ->where('user_id', $user->id)
            ->first();

        $provider = ServiceProvider::withoutGlobalScopes()
            ->where('tenant_id', $tenant->id)
            ->where('user_id', $user->id)
            ->where('status', true)
            ->first();

        $displayName = app(TenantIdentityService::class)->displayName((int) $tenant->id, (int) $user->id);
        if ($displayName === 'Membro nao identificado' || $displayName === 'Membro sem nome cadastrado') {
            $displayName = $associate?->nickname ?: ($user->getRawOriginal('name') ?: 'Membro');
        }

        return new McpContext(
            user: $user,
            tenant: $tenant,
            membership: $auth['membership'],
            grant: $grant,
            client: $client,
            scopes: $auth['effective_scopes'],
            canWrite: $auth['can_write'],
            roles: $auth['roles'],
            memberDisplayName: $displayName,
            associate: $associate,
            provider: $provider,
            today: today($tenant->timezone ?: config('app.timezone'))->toDateString(),
        );
    }

    public function revokeToken(string $plainToken, ?Request $request = null): bool
    {
        $token = McpToken::query()
            ->with('grant')
            ->where('token_hash', hash('sha256', $plainToken))
            ->first();

        if (! $token) {
            return false;
        }

        if ($token->grant) {
            $this->revokeGrant($token->grant, $token->user, 'Revogado via endpoint OAuth.');
        } else {
            $token->forceFill(['revoked_at' => now()])->save();
        }

        $this->audit->record('mcp_oauth_token_revoked', 'success', [
            'tenant_id' => $token->tenant_id,
            'actor_user_id' => $token->user_id,
            'context' => ['grant_id' => $token->mcp_grant_id],
        ], $request);

        return true;
    }

    public function revokeGrant(McpGrant $grant, ?User $actor, string $reason): void
    {
        if (! $grant->isRevoked()) {
            $grant->forceFill([
                'revoked_at' => now(),
                'revoked_by' => $actor?->id,
                'revocation_reason' => Str::limit($reason, 255, ''),
            ])->save();
        }

        McpToken::query()
            ->where('mcp_grant_id', $grant->id)
            ->whereNull('revoked_at')
            ->update(['revoked_at' => now()]);

        if (\Illuminate\Support\Facades\Schema::hasTable('mcp_ephemeral_links')) {
            McpEphemeralLink::query()
                ->where('mcp_grant_id', $grant->id)
                ->whereNull('revoked_at')
                ->update(['revoked_at' => now()]);
        }
    }

    /**
     * @param  list<string>  $scopes
     * @return array{access_token: string, token_type: string, expires_in: int, refresh_token: string, scope: string}
     */
    private function issueTokenPair(McpGrant $grant, array $scopes): array
    {
        $accessTtl = max(300, (int) config('mcp.access_token_ttl_seconds', 3600));
        $refreshDays = max(1, (int) config('mcp.refresh_token_ttl_days', 30));
        $plainAccess = 'mcpa_'.bin2hex(random_bytes(32));
        $plainRefresh = 'mcpr_'.bin2hex(random_bytes(32));

        McpToken::query()->create([
            'mcp_grant_id' => $grant->id,
            'tenant_id' => $grant->tenant_id,
            'user_id' => $grant->user_id,
            'token_type' => 'access',
            'token_hash' => hash('sha256', $plainAccess),
            'scopes' => $scopes,
            'expires_at' => now()->addSeconds($accessTtl),
        ]);

        McpToken::query()->create([
            'mcp_grant_id' => $grant->id,
            'tenant_id' => $grant->tenant_id,
            'user_id' => $grant->user_id,
            'token_type' => 'refresh',
            'token_hash' => hash('sha256', $plainRefresh),
            'scopes' => $scopes,
            'expires_at' => now()->addDays($refreshDays),
        ]);

        return [
            'access_token' => $plainAccess,
            'token_type' => 'Bearer',
            'expires_in' => $accessTtl,
            'refresh_token' => $plainRefresh,
            'scope' => implode(' ', $scopes),
        ];
    }

    private function assertClientSecret(McpClient $client, ?string $clientSecret): void
    {
        if (! $client->is_active) {
            throw new RuntimeException('invalid_client');
        }

        if ($client->client_secret_hash !== null) {
            if (! is_string($clientSecret) || $clientSecret === ''
                || ! hash_equals($client->client_secret_hash, hash('sha256', $clientSecret))) {
                throw new RuntimeException('invalid_client');
            }
        }
    }

    private function hostMatches(string $host, string $pattern): bool
    {
        $pattern = strtolower(trim($pattern));
        if ($pattern === '') {
            return false;
        }

        if (str_starts_with($pattern, '*.')) {
            $suffix = substr($pattern, 2);

            return $host === $suffix || str_ends_with($host, '.'.$suffix);
        }

        return $host === $pattern;
    }

    private function base64UrlEncode(string $binary): string
    {
        return rtrim(strtr(base64_encode($binary), '+/', '-_'), '=');
    }
}
