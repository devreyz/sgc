<?php

namespace App\Http\Controllers\Mcp;

use App\Http\Controllers\Controller;
use App\Mcp\McpServer;
use App\Mcp\OAuth\McpOAuthService;
use App\Mcp\Security\McpContextRunner;
use App\Mcp\Security\McpServerAllowlist;
use Illuminate\Cache\RateLimiter;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use JsonException;
use stdClass;
use Symfony\Component\HttpFoundation\Response;

final class McpServerController extends Controller
{
    public function __invoke(
        Request $request,
        McpOAuthService $oauth,
        McpContextRunner $runner,
        McpServer $server,
        McpServerAllowlist $allowlist,
    ): Response {
        if (! config('mcp.enabled', true)) {
            return $this->status(404);
        }

        if ($blocked = $allowlist->validateInboundRequest($request, checkIp: true, checkOrigin: true)) {
            return response()->json(
                ['error' => $blocked['error'], 'error_description' => $blocked['message']],
                $blocked['status'],
                $this->securityHeaders()
            );
        }

        if ($request->isMethod('OPTIONS')) {
            return response('', 204, $this->corsHeaders($request, $oauth) + [
                'Access-Control-Allow-Methods' => 'POST, DELETE, OPTIONS',
                'Access-Control-Allow-Headers' => 'Authorization, Content-Type, Accept, MCP-Protocol-Version, Mcp-Session-Id',
                'Access-Control-Max-Age' => '600',
            ]);
        }

        $authorization = $request->headers->get('Authorization', '');
        $resourceMeta = $this->origin($request).'/.well-known/oauth-protected-resource';
        if (! preg_match('/^Bearer (mcpa_[a-f0-9]{64})$/D', $authorization, $matches)) {
            return $this->status(401, [
                'WWW-Authenticate' => "Bearer realm=\"SGC\", resource_metadata=\"{$resourceMeta}\"",
            ], $request, $oauth);
        }

        $context = $oauth->authenticateBearer($matches[1]);
        if ($context === null) {
            return $this->status(401, [
                'WWW-Authenticate' => "Bearer realm=\"SGC\", error=\"invalid_token\", resource_metadata=\"{$resourceMeta}\"",
            ], $request, $oauth);
        }

        $limiter = new RateLimiter(Cache::store());
        $rateKey = 'mcp-server:'.$context->grant->id.':'.hash('sha256', (string) $request->ip());
        $limit = max(20, (int) config('mcp.rate_limit_per_minute', 120));
        if ($limiter->tooManyAttempts($rateKey, $limit)) {
            return $this->status(429, [
                'Retry-After' => (string) max(1, $limiter->availableIn($rateKey)),
            ], $request, $oauth);
        }
        $limiter->hit($rateKey, 60);

        if ($request->isMethod('DELETE')) {
            return $this->status(204, [], $request, $oauth);
        }

        if (! $request->isMethod('POST')) {
            return $this->status(405, ['Allow' => 'POST, DELETE, OPTIONS'], $request, $oauth);
        }

        if (! $request->isJson()) {
            return $this->status(415, [], $request, $oauth);
        }

        $versions = (array) config('mcp.protocol_versions', ['2025-11-25']);
        $version = $request->headers->get('MCP-Protocol-Version');
        if ($version !== null && ! in_array($version, $versions, true)) {
            return $this->status(400, [], $request, $oauth);
        }

        $body = $request->getContent();
        $defaultMaxBytes = max(8192, (int) config('mcp.max_body_bytes', 131072));
        $uploadMaxBytes = max($defaultMaxBytes, (int) config('mcp.max_upload_body_bytes', 12 * 1024 * 1024));
        if (strlen($body) > $uploadMaxBytes) {
            return $this->status(413, [], $request, $oauth);
        }

        try {
            $message = json_decode($body, false, 24, JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            return $this->rpc(null, ['error' => ['code' => -32700, 'message' => 'Parse error']], 400, $request, $oauth);
        }

        if (
            ! $message instanceof stdClass
            || ($message->jsonrpc ?? null) !== '2.0'
            || ! is_string($message->method ?? null)
            || $message->method === ''
            || (property_exists($message, 'id') && ! is_int($message->id) && ! is_string($message->id))
            || (property_exists($message, 'params') && ! $message->params instanceof stdClass)
        ) {
            return $this->rpc(null, ['error' => ['code' => -32600, 'message' => 'Invalid request']], 400, $request, $oauth);
        }

        if (strlen($body) > $defaultMaxBytes) {
            $uploadTools = [
                'upload_service_evidence',
                'upload_service_expense_attachment',
                'prepare_service_resource',
                'prepare_service_expense',
            ];
            $toolName = $message->params->name ?? null;
            if ($message->method !== 'tools/call' || ! is_string($toolName) || ! in_array($toolName, $uploadTools, true)) {
                return $this->status(413, [], $request, $oauth);
            }
        }

        if (! property_exists($message, 'id')) {
            return $this->status(202, [], $request, $oauth);
        }

        $response = $runner->run($context, fn () => $server->handle($context, $message));

        return $this->rpc($message->id, $response, 200, $request, $oauth);
    }

    private function origin(Request $request): string
    {
        if ($request->isSecure()) {
            $parts = parse_url((string) config('app.url'));
            if (($parts['scheme'] ?? null) === 'https' && ! empty($parts['host'])) {
                $port = isset($parts['port']) && $parts['port'] !== 443 ? ':'.$parts['port'] : '';

                return 'https://'.$parts['host'].$port;
            }
        }

        return rtrim($request->getSchemeAndHttpHost(), '/');
    }

    private function status(int $status, array $headers = [], ?Request $request = null, ?McpOAuthService $oauth = null): Response
    {
        $cors = ($request && $oauth) ? $this->corsHeaders($request, $oauth) : [];

        return response('', $status, $headers + $cors + $this->securityHeaders());
    }

    private function rpc(
        int|string|null $id,
        array $result,
        int $status,
        Request $request,
        McpOAuthService $oauth,
    ): Response {
        return response()->json(
            ['jsonrpc' => '2.0', 'id' => $id] + $result,
            $status,
            $this->corsHeaders($request, $oauth) + $this->securityHeaders(),
            JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES
        );
    }

    /** @return array<string, string> */
    private function securityHeaders(): array
    {
        return [
            'Cache-Control' => 'no-store, private',
            'Pragma' => 'no-cache',
            'X-Content-Type-Options' => 'nosniff',
            'X-Frame-Options' => 'DENY',
            'Content-Security-Policy' => "default-src 'none'; frame-ancestors 'none'",
            'Referrer-Policy' => 'no-referrer',
        ];
    }

    private function corsHeaders(Request $request, McpOAuthService $oauth): array
    {
        $origin = $request->headers->get('Origin');
        if ($origin === null || $origin === '' || ! $oauth->isAllowedOrigin($origin)) {
            return [];
        }

        return [
            'Access-Control-Allow-Origin' => $origin,
            'Vary' => 'Origin',
        ];
    }
}
