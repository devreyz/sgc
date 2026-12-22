<?php

namespace App\Http\Controllers\Mcp;

use App\Http\Controllers\Controller;
use App\Mcp\OAuth\McpOAuthService;
use App\Mcp\Security\McpAccessPolicy;
use App\Mcp\Security\McpServerAllowlist;
use App\Models\McpClient;
use Illuminate\Cache\RateLimiter;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use InvalidArgumentException;
use RuntimeException;
use Symfony\Component\HttpFoundation\Response;

final class McpOAuthController extends Controller
{
    public function __construct(
        private readonly McpOAuthService $oauth,
        private readonly McpAccessPolicy $policy,
        private readonly McpServerAllowlist $allowlist,
    ) {}

    public function protectedResourceMetadata(Request $request): JsonResponse
    {
        if (! config('mcp.enabled', true)) {
            abort(404);
        }

        if ($blocked = $this->allowlist->validateInboundRequest($request, checkIp: true, checkOrigin: false)) {
            return $this->jsonResponse(['error' => $blocked['error'], 'error_description' => $blocked['message']], $blocked['status'], $request);
        }

        $origin = $this->issuer($request);

        return $this->jsonResponse([
            'resource' => $origin.'/mcp',
            'authorization_servers' => [$origin],
            'scopes_supported' => array_keys((array) config('mcp.scopes', [])),
            'bearer_methods_supported' => ['header'],
            'resource_name' => (string) config('mcp.server_title', 'SGC'),
        ], 200, $request);
    }

    public function authorizationServerMetadata(Request $request): JsonResponse
    {
        if (! config('mcp.enabled', true)) {
            abort(404);
        }

        if ($blocked = $this->allowlist->validateInboundRequest($request, checkIp: true, checkOrigin: false)) {
            return $this->jsonResponse(['error' => $blocked['error'], 'error_description' => $blocked['message']], $blocked['status'], $request);
        }

        $origin = $this->issuer($request);

        return $this->jsonResponse([
            'issuer' => $origin,
            'authorization_endpoint' => $origin.'/mcp/oauth/authorize',
            'token_endpoint' => $origin.'/mcp/oauth/token',
            'registration_endpoint' => $origin.'/mcp/oauth/register',
            'revocation_endpoint' => $origin.'/mcp/oauth/revoke',
            'response_types_supported' => ['code'],
            'grant_types_supported' => ['authorization_code', 'refresh_token'],
            'code_challenge_methods_supported' => ['S256'],
            'token_endpoint_auth_methods_supported' => ['none', 'client_secret_post', 'client_secret_basic'],
            'scopes_supported' => array_keys((array) config('mcp.scopes', [])),
            'service_documentation' => $origin.'/legal/seguranca.html',
        ], 200, $request);
    }

    public function register(Request $request): Response
    {
        if (! config('mcp.enabled', true)) {
            return $this->jsonResponse(['error' => 'not_found'], 404, $request);
        }

        if ($blocked = $this->allowlist->validateInboundRequest($request, checkIp: true, checkOrigin: true)) {
            return $this->jsonResponse(['error' => $blocked['error'], 'error_description' => $blocked['message']], $blocked['status'], $request);
        }

        if ($limited = $this->rateLimit($request, 'mcp-oauth-register')) {
            return $limited;
        }

        try {
            $payload = $request->json()->all();
            $client = $this->oauth->registerDynamicClient($payload, $request);

            return $this->jsonResponse($client, 201, $request);
        } catch (RuntimeException $exception) {
            if ($exception->getMessage() === 'registration_disabled') {
                return $this->jsonResponse([
                    'error' => 'registration_disabled',
                    'error_description' => 'Registro dinâmico de clientes MCP (DCR) está desativado neste servidor.',
                ], 403, $request);
            }

            return $this->jsonResponse([
                'error' => 'invalid_client_metadata',
                'error_description' => $exception->getMessage(),
            ], 400, $request);
        } catch (InvalidArgumentException $exception) {
            return $this->jsonResponse([
                'error' => 'invalid_redirect_uri',
                'error_description' => $exception->getMessage(),
            ], 400, $request);
        }
    }

    public function authorizeForm(Request $request): Response
    {
        if (! config('mcp.enabled', true)) {
            abort(404);
        }

        if ($blocked = $this->allowlist->validateInboundRequest($request, checkIp: false, checkOrigin: false)) {
            return response()->view('mcp.oauth-error', ['message' => $blocked['message']], $blocked['status']);
        }

        $validated = $this->validateAuthorizeQuery($request);
        if ($validated instanceof Response) {
            return $validated;
        }

        $client = $validated['client'];
        $eligible = $this->policy->eligibleTenantsForUserAndClient($request->user(), $client, $validated['scopes']);
        $scopeCatalog = (array) config('mcp.scopes', []);

        return response()->view('mcp.oauth-authorize', [
            'client' => $client,
            'agentLabel' => (string) config("mcp.agents.{$client->agent_key}.label", $client->name),
            'redirectUri' => $validated['redirect_uri'],
            'codeChallenge' => $validated['code_challenge'],
            'codeChallengeMethod' => $validated['code_challenge_method'],
            'state' => $validated['state'],
            'resource' => $validated['resource'],
            'requestedScopes' => $validated['scopes'],
            'eligible' => $eligible,
            'scopeCatalog' => $scopeCatalog,
        ], 200, [
            'Cache-Control' => 'no-store, private',
            'X-Frame-Options' => 'DENY',
            'Content-Security-Policy' => "frame-ancestors 'none'",
            'Referrer-Policy' => 'no-referrer',
        ]);
    }

    public function approveAuthorization(Request $request): Response
    {
        if (! config('mcp.enabled', true)) {
            abort(404);
        }

        if ($blocked = $this->allowlist->validateInboundRequest($request, checkIp: false, checkOrigin: false)) {
            return response()->view('mcp.oauth-error', ['message' => $blocked['message']], $blocked['status']);
        }

        $validated = $this->validateAuthorizeQuery($request);
        if ($validated instanceof Response) {
            return $validated;
        }

        $redirectUri = $validated['redirect_uri'];
        $state = $validated['state'];

        if ($request->input('decision') !== 'approve') {
            return $this->redirectWithParams($redirectUri, array_filter([
                'error' => 'access_denied',
                'error_description' => 'Autorização recusada pelo usuário.',
                'state' => $state,
            ], fn ($v) => $v !== null && $v !== ''));
        }

        $tenantId = (int) $request->input('tenant_id');
        $eligible = $this->policy->eligibleTenantsForUserAndClient($request->user(), $validated['client'], $validated['scopes']);
        $match = $eligible->first(fn (array $entry) => (int) $entry['tenant']->id === $tenantId);

        if ($match === null) {
            return back()->with('error', 'Esta organização não está autorizada para este agente e usuário.');
        }

        $allowedScopes = $match['authorization']['effective_scopes'];
        $selectedScopes = $request->input('scopes');
        $finalScopes = is_array($selectedScopes) && $selectedScopes !== []
            ? array_values(array_intersect($allowedScopes, array_filter($selectedScopes, 'is_string')))
            : $allowedScopes;

        if ($validated['scopes'] !== []) {
            $narrowed = array_values(array_intersect($finalScopes, $validated['scopes']));
            if ($narrowed !== []) {
                $finalScopes = $narrowed;
            }
        }

        if ($finalScopes === []) {
            return back()->with('error', 'Selecione ao menos um escopo permitido.');
        }

        $code = $this->oauth->issueAuthorizationCode(
            client: $validated['client'],
            tenant: $match['tenant'],
            user: $request->user(),
            redirectUri: $redirectUri,
            codeChallenge: $validated['code_challenge'],
            codeChallengeMethod: $validated['code_challenge_method'],
            scopes: $finalScopes,
            resource: $validated['resource'],
        );

        return $this->redirectWithParams($redirectUri, array_filter([
            'code' => $code,
            'state' => $state,
        ], fn ($v) => $v !== null && $v !== ''));
    }

    public function token(Request $request): Response
    {
        if (! config('mcp.enabled', true)) {
            return $this->jsonResponse(['error' => 'not_found'], 404, $request);
        }

        if ($blocked = $this->allowlist->validateInboundRequest($request, checkIp: true, checkOrigin: true)) {
            return $this->jsonResponse(['error' => $blocked['error'], 'error_description' => $blocked['message']], $blocked['status'], $request);
        }

        if ($limited = $this->rateLimit($request, 'mcp-oauth-token')) {
            return $limited;
        }

        [$clientId, $clientSecret] = $this->extractClientCredentials($request);
        if (! $clientId) {
            return $this->jsonResponse([
                'error' => 'invalid_client',
                'error_description' => 'client_id ausente.',
            ], 401, $request);
        }

        $client = McpClient::query()->where('client_id', $clientId)->where('is_active', true)->first();
        if (! $client) {
            return $this->jsonResponse([
                'error' => 'invalid_client',
                'error_description' => 'Cliente MCP desconhecido ou desativado.',
            ], 401, $request);
        }

        $grantType = (string) $request->input('grant_type', '');

        try {
            $result = match ($grantType) {
                'authorization_code' => $this->oauth->exchangeAuthorizationCode(
                    client: $client,
                    code: (string) $request->input('code', ''),
                    redirectUri: (string) $request->input('redirect_uri', ''),
                    codeVerifier: (string) $request->input('code_verifier', ''),
                    clientSecret: $clientSecret,
                    request: $request,
                ),
                'refresh_token' => $this->oauth->rotateRefreshToken(
                    client: $client,
                    refreshToken: (string) $request->input('refresh_token', ''),
                    clientSecret: $clientSecret,
                    request: $request,
                ),
                default => throw new RuntimeException('unsupported_grant_type'),
            };

            return $this->jsonResponse($result, 200, $request);
        } catch (RuntimeException $exception) {
            $error = $exception->getMessage();
            $status = match ($error) {
                'invalid_client' => 401,
                'access_denied' => 403,
                default => 400,
            };

            return $this->jsonResponse([
                'error' => in_array($error, ['invalid_grant', 'invalid_client', 'unsupported_grant_type', 'access_denied'], true)
                    ? $error
                    : 'invalid_request',
            ], $status, $request);
        }
    }

    public function revoke(Request $request): Response
    {
        if (! config('mcp.enabled', true)) {
            return $this->jsonResponse(['error' => 'not_found'], 404, $request);
        }

        if ($blocked = $this->allowlist->validateInboundRequest($request, checkIp: true, checkOrigin: true)) {
            return $this->jsonResponse(['error' => $blocked['error'], 'error_description' => $blocked['message']], $blocked['status'], $request);
        }

        if ($limited = $this->rateLimit($request, 'mcp-oauth-revoke')) {
            return $limited;
        }

        $token = (string) $request->input('token', '');
        if ($token !== '') {
            $this->oauth->revokeToken($token, $request);
        }

        return $this->jsonResponse(['revoked' => true], 200, $request);
    }

    public function preflight(Request $request): Response
    {
        if ($blocked = $this->allowlist->validateInboundRequest($request, checkIp: true, checkOrigin: true)) {
            return response('', $blocked['status'], ['X-Content-Type-Options' => 'nosniff', 'Referrer-Policy' => 'no-referrer']);
        }

        return response('', 204, $this->corsHeaders($request) + [
            'Access-Control-Allow-Methods' => 'GET, POST, DELETE, OPTIONS',
            'Access-Control-Allow-Headers' => 'Authorization, Content-Type, Accept, MCP-Protocol-Version, Mcp-Session-Id',
            'Access-Control-Max-Age' => '600',
            'X-Content-Type-Options' => 'nosniff',
            'Referrer-Policy' => 'no-referrer',
        ]);
    }

    /**
     * @return array{client: McpClient, redirect_uri: string, code_challenge: string, code_challenge_method: string, state: ?string, resource: ?string, scopes: list<string>}|Response
     */
    private function validateAuthorizeQuery(Request $request): array|Response
    {
        $clientId = (string) $request->input('client_id', '');
        $redirectUri = (string) $request->input('redirect_uri', '');
        $responseType = (string) $request->input('response_type', '');
        $codeChallenge = (string) $request->input('code_challenge', '');
        $codeChallengeMethod = (string) $request->input('code_challenge_method', 'S256');
        $state = $request->filled('state') ? (string) $request->input('state') : null;
        $resource = $request->filled('resource') ? (string) $request->input('resource') : null;

        $client = McpClient::query()->where('client_id', $clientId)->where('is_active', true)->first();
        if (! $client || ! in_array($redirectUri, (array) $client->redirect_uris, true)) {
            return response()->view('mcp.oauth-error', [
                'message' => 'Cliente MCP ou endereço de retorno inválido ou não autorizado.',
            ], 400);
        }

        if ($responseType !== 'code' || $codeChallengeMethod !== 'S256' || strlen($codeChallenge) < 43) {
            return $this->redirectWithParams($redirectUri, array_filter([
                'error' => 'invalid_request',
                'error_description' => 'Use response_type=code e PKCE S256.',
                'state' => $state,
            ], fn ($v) => $v !== null && $v !== ''));
        }

        $knownScopes = array_keys((array) config('mcp.scopes', []));
        $rawScope = trim((string) $request->input('scope', ''));
        $requestedScopes = $rawScope === ''
            ? []
            : array_values(array_intersect($knownScopes, preg_split('/\s+/', $rawScope) ?: []));

        return [
            'client' => $client,
            'redirect_uri' => $redirectUri,
            'code_challenge' => $codeChallenge,
            'code_challenge_method' => $codeChallengeMethod,
            'state' => $state,
            'resource' => $resource,
            'scopes' => $requestedScopes,
        ];
    }

    /** @return array{0: ?string, 1: ?string} */
    private function extractClientCredentials(Request $request): array
    {
        $authorization = $request->headers->get('Authorization', '');
        if (str_starts_with($authorization, 'Basic ')) {
            $decoded = base64_decode(substr($authorization, 6), true);
            if (is_string($decoded) && str_contains($decoded, ':')) {
                [$id, $secret] = explode(':', $decoded, 2);

                return [urldecode($id), urldecode($secret)];
            }
        }

        $id = $request->input('client_id');
        $secret = $request->input('client_secret');

        return [
            is_string($id) && $id !== '' ? $id : null,
            is_string($secret) && $secret !== '' ? $secret : null,
        ];
    }

    private function issuer(Request $request): string
    {
        $appUrl = (string) config('app.url');
        if ($request->isSecure()) {
            $parts = parse_url($appUrl);
            if (($parts['scheme'] ?? null) === 'https' && ! empty($parts['host'])) {
                $port = isset($parts['port']) && $parts['port'] !== 443 ? ':'.$parts['port'] : '';

                return 'https://'.$parts['host'].$port;
            }
        }

        return rtrim($request->getSchemeAndHttpHost(), '/');
    }

    private function rateLimit(Request $request, string $prefix): ?Response
    {
        $limiter = new RateLimiter(Cache::store());
        $key = $prefix.':'.hash('sha256', (string) $request->ip());
        $limit = max(10, (int) config('mcp.oauth_rate_limit_per_minute', 30));

        if ($limiter->tooManyAttempts($key, $limit)) {
            return $this->jsonResponse([
                'error' => 'slow_down',
                'error_description' => 'Muitas tentativas. Aguarde antes de tentar novamente.',
            ], 429, $request, ['Retry-After' => (string) max(1, $limiter->availableIn($key))]);
        }

        $limiter->hit($key, 60);

        return null;
    }

    private function redirectWithParams(string $uri, array $params): Response
    {
        $separator = str_contains($uri, '?') ? '&' : '?';

        return redirect()->away($uri.$separator.http_build_query($params));
    }

    private function jsonResponse(array $data, int $status, Request $request, array $headers = []): JsonResponse
    {
        return response()->json(
            $data,
            $status,
            $headers + $this->corsHeaders($request) + [
                'Cache-Control' => 'no-store, private',
                'Pragma' => 'no-cache',
                'X-Content-Type-Options' => 'nosniff',
                'Referrer-Policy' => 'no-referrer',
            ],
            JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE
        );
    }

    private function corsHeaders(Request $request): array
    {
        $origin = $request->headers->get('Origin');
        if ($origin === null || $origin === '' || ! $this->oauth->isAllowedOrigin($origin)) {
            return [];
        }

        return [
            'Access-Control-Allow-Origin' => $origin,
            'Vary' => 'Origin',
        ];
    }
}
