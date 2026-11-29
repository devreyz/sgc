<?php

namespace App\Http\Controllers\Mcp;

use App\Mcp\SandboxServer;
use Illuminate\Cache\RateLimiter;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use JsonException;
use stdClass;
use Symfony\Component\HttpFoundation\Response;

final class SandboxController
{
    private const MAX_BODY_BYTES = 8192;

    public function __invoke(Request $request, SandboxServer $server): Response
    {
        if (($status = $this->accessStatus($request)) !== null) {
            return $this->status($status);
        }
        $origin = $request->headers->get('Origin');
        if ($origin !== null && $origin !== $this->configuredOrigin($request)) {
            return $this->status(403);
        }

        $limiter = new RateLimiter(Cache::store('file'));
        $key = 'mcp-sandbox:'.hash('sha256', (string) $request->ip());
        if ($limiter->tooManyAttempts($key, 60)) {
            return $this->status(429, ['Retry-After' => (string) max(1, $limiter->availableIn($key))]);
        }
        $limiter->hit($key, 60);

        $authorization = $request->headers->get('Authorization', '');
        if (! preg_match('/^Bearer ([a-fA-F0-9]{64})$/iD', $authorization, $matches)
            || ! hash_equals($this->tokenHash(), hash('sha256', $matches[1]))) {
            return $this->status(401, ['WWW-Authenticate' => 'Bearer realm="SGC MCP Sandbox"']);
        }
        if (! $request->isMethod('POST')) {
            return $this->status(405, ['Allow' => 'POST']);
        }
        if (! $request->isJson()) {
            return $this->status(415);
        }
        if (! $request->accepts('application/json')) {
            return $this->status(406);
        }
        $version = $request->headers->get('MCP-Protocol-Version');
        if ($version !== null && ! in_array($version, SandboxServer::PROTOCOL_VERSIONS, true)) {
            return $this->status(400);
        }
        $body = $request->getContent();
        if (strlen($body) > self::MAX_BODY_BYTES) {
            return $this->status(413);
        }

        try {
            $message = json_decode($body, false, 16, JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            return $this->rpc(null, ['error' => ['code' => -32700, 'message' => 'Parse error']], 400);
        }
        if (! $message instanceof stdClass || ($message->jsonrpc ?? null) !== '2.0'
            || ! is_string($message->method ?? null) || $message->method === ''
            || (property_exists($message, 'id') && ! is_int($message->id) && ! is_string($message->id))
            || (property_exists($message, 'params') && ! $message->params instanceof stdClass)) {
            return $this->rpc(null, ['error' => ['code' => -32600, 'message' => 'Invalid request']], 400);
        }
        if (! property_exists($message, 'id')) {
            return $this->status(202);
        }
        if ($message->method === 'initialize' && ! is_string($message->params->protocolVersion ?? null)) {
            return $this->rpc($message->id, ['error' => ['code' => -32602, 'message' => 'Invalid protocol version']]);
        }

        return $this->rpc($message->id, $server->handle($message));
    }

    public function panel(Request $request): Response
    {
        if (($status = $this->accessStatus($request)) !== null) {
            return $this->status($status);
        }
        $nonce = bin2hex(random_bytes(16));

        return response()->view('mcp.sandbox', ['nonce' => $nonce], 200, [
            'Cache-Control' => 'no-store, private',
            'Referrer-Policy' => 'no-referrer',
            'X-Robots-Tag' => 'noindex, nofollow',
            'Content-Security-Policy' => "default-src 'none'; script-src 'nonce-{$nonce}'; style-src 'self'; connect-src 'self'; frame-ancestors 'none'; base-uri 'none'; form-action 'none'",
        ]);
    }

    private function accessStatus(Request $request): ?int
    {
        if (config('mcp-sandbox.enabled') !== true || ! preg_match('/^[a-f0-9]{64}$/D', $this->tokenHash())) {
            return 404;
        }

        $configuredOrigin = $this->configuredOrigin($request);
        return $configuredOrigin !== null && hash_equals($configuredOrigin, $request->getSchemeAndHttpHost()) ? null : 403;
    }

    private function configuredOrigin(Request $request): ?string
    {
        if ($request->isSecure()) {
            $appUrl = parse_url((string) config('app.url'));

            return ($appUrl['scheme'] ?? null) === 'https' && ! empty($appUrl['host'])
                ? 'https://'.$appUrl['host'].(isset($appUrl['port']) && $appUrl['port'] !== 443 ? ':'.$appUrl['port'] : '')
                : null;
        }

        return app()->environment(['local', 'testing'])
            && in_array($request->getHost(), ['localhost', '127.0.0.1'], true)
            && in_array($request->server('REMOTE_ADDR'), ['127.0.0.1', '::1'], true)
            ? $request->getSchemeAndHttpHost()
            : null;
    }

    private function tokenHash(): string
    {
        return (string) config('mcp-sandbox.token_sha256');
    }

    private function status(int $status, array $headers = []): Response
    {
        return response('', $status, $headers + ['Cache-Control' => 'no-store, private']);
    }

    private function rpc(int|string|null $id, array $result, int $status = 200): Response
    {
        return response()->json(['jsonrpc' => '2.0', 'id' => $id] + $result, $status, [
            'Cache-Control' => 'no-store, private',
        ], JSON_UNESCAPED_UNICODE);
    }
}
