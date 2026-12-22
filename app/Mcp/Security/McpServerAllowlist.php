<?php

namespace App\Mcp\Security;

use App\Models\McpTenantSetting;
use App\Services\SecurityAuditService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Schema;
use Symfony\Component\HttpFoundation\IpUtils;

final class McpServerAllowlist
{
    public function __construct(private readonly SecurityAuditService $audit) {}

    public function hostMatches(string $host, string $pattern): bool
    {
        $host = strtolower(trim($host));
        $pattern = $this->normalizeHostPattern($pattern);

        if ($host === '' || $pattern === null) {
            return false;
        }

        if (str_starts_with($pattern, '*.')) {
            $suffix = substr($pattern, 2);

            return $host === $suffix || str_ends_with($host, '.'.$suffix);
        }

        return $host === $pattern;
    }

    public function normalizeHostPattern(string $raw): ?string
    {
        $value = strtolower(trim($raw));
        if ($value === '' || $value === '*' || str_contains($value, '..')) {
            return null;
        }

        // If a full URL was pasted, extract only the host.
        if (str_contains($value, '://')) {
            $parsedHost = parse_url($value, PHP_URL_HOST);
            if (! is_string($parsedHost) || $parsedHost === '') {
                return null;
            }
            $value = strtolower(trim($parsedHost));
        }

        // Strip trailing path or port if someone pasted host:port or host/path.
        if (str_contains($value, '/')) {
            $value = strtok($value, '/') ?: '';
        }
        if (substr_count($value, ':') === 1 && ! str_starts_with($value, '[')) {
            $value = explode(':', $value)[0];
        }

        if ($value === '' || $value === '*') {
            return null;
        }

        $isWildcard = str_starts_with($value, '*.');
        $core = $isWildcard ? substr($value, 2) : $value;

        if ($core === '' || str_contains($core, '*')) {
            return null;
        }

        if (filter_var($core, FILTER_VALIDATE_IP)) {
            return $isWildcard ? null : $core;
        }

        if ($core === 'localhost' && ! $isWildcard) {
            return 'localhost';
        }

        if (! preg_match('/^[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?(?:\.[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?)+$/D', $core)) {
            return null;
        }

        return $isWildcard ? '*.'.$core : $core;
    }

    /** @return list<string> */
    public function allowedServerHosts(): array
    {
        return $this->normalizeList((array) config('mcp.allowed_server_hosts', []));
    }

    /** @return list<string> */
    public function allowedClientHosts(): array
    {
        return $this->normalizeList((array) config('mcp.allowed_client_hosts', []));
    }

    /** @return list<string> */
    public function allowedOrigins(): array
    {
        return $this->normalizeList((array) config('mcp.allowed_origins', []));
    }

    /** @return list<string> */
    public function allowedIps(): array
    {
        $ips = [];
        foreach ((array) config('mcp.allowed_ips', []) as $entry) {
            if (is_string($entry) && trim($entry) !== '') {
                $ips[] = trim($entry);
            }
        }

        return array_values(array_unique($ips));
    }

    /** @return list<string> */
    public function tenantAllowedClientHosts(): array
    {
        try {
            if (! Schema::hasTable('mcp_tenant_settings') || ! Schema::hasColumn('mcp_tenant_settings', 'allowed_server_hosts')) {
                return [];
            }

            $all = [];
            McpTenantSetting::query()
                ->where('enabled', true)
                ->whereNotNull('allowed_server_hosts')
                ->pluck('allowed_server_hosts')
                ->each(function ($list) use (&$all): void {
                    foreach ((array) $list as $item) {
                        if (is_string($item)) {
                            $all[] = $item;
                        }
                    }
                });

            return $this->normalizeList($all);
        } catch (\Throwable) {
            return [];
        }
    }

    /** @return list<string> */
    public function tenantAllowedOrigins(): array
    {
        try {
            if (! Schema::hasTable('mcp_tenant_settings') || ! Schema::hasColumn('mcp_tenant_settings', 'allowed_origins')) {
                return [];
            }

            $all = [];
            McpTenantSetting::query()
                ->where('enabled', true)
                ->whereNotNull('allowed_origins')
                ->pluck('allowed_origins')
                ->each(function ($list) use (&$all): void {
                    foreach ((array) $list as $item) {
                        if (is_string($item)) {
                            $all[] = $item;
                        }
                    }
                });

            return $this->normalizeList($all);
        } catch (\Throwable) {
            return [];
        }
    }

    public function matchesGlobalOrTenantClientHost(string $host, ?McpTenantSetting $settings = null): bool
    {
        $patterns = $this->allowedClientHosts();
        if ($settings !== null) {
            $patterns = array_values(array_unique(array_merge(
                $patterns,
                $this->normalizeList((array) ($settings->allowed_server_hosts ?? []))
            )));
        } else {
            $patterns = array_values(array_unique(array_merge(
                $patterns,
                $this->tenantAllowedClientHosts()
            )));
        }

        foreach ($patterns as $pattern) {
            if ($this->hostMatches($host, $pattern)) {
                return true;
            }
        }

        return false;
    }

    public function isAllowedServerHost(Request $request): bool
    {
        $allowed = $this->allowedServerHosts();
        if ($allowed === []) {
            return true;
        }

        $host = strtolower((string) $request->getHost());
        foreach ($allowed as $pattern) {
            if ($this->hostMatches($host, $pattern)) {
                return true;
            }
        }

        return false;
    }

    public function isHttpsSatisfied(Request $request): bool
    {
        if (! config('mcp.require_https', false) || app()->environment(['local', 'testing'])) {
            return true;
        }

        return $request->isSecure();
    }

    public function isAllowedClientIp(Request $request): bool
    {
        $allowed = $this->allowedIps();
        if ($allowed === []) {
            return true;
        }

        $ip = (string) $request->ip();
        if ($ip === '') {
            return false;
        }

        return IpUtils::checkIp($ip, $allowed);
    }

    public function isAllowedOrigin(?string $origin): bool
    {
        if ($origin === null || $origin === '') {
            return true;
        }

        $parts = parse_url($origin);
        $scheme = strtolower((string) ($parts['scheme'] ?? ''));
        $host = strtolower((string) ($parts['host'] ?? ''));
        if ($host === '') {
            return false;
        }

        $isLoopback = app()->environment(['local', 'testing']) && in_array($host, ['localhost', '127.0.0.1'], true);
        if ($scheme === 'http' && ! $isLoopback) {
            return false;
        }
        if ($scheme !== 'https' && ! $isLoopback) {
            return false;
        }

        if ($isLoopback) {
            return true;
        }

        $appHost = strtolower((string) parse_url((string) config('app.url'), PHP_URL_HOST));
        if ($appHost !== '' && $host === $appHost) {
            return true;
        }

        $allPatterns = array_merge(
            $this->allowedServerHosts(),
            $this->allowedOrigins(),
            $this->allowedClientHosts(),
            $this->tenantAllowedOrigins(),
            $this->tenantAllowedClientHosts(),
        );

        foreach ((array) config('mcp.agents', []) as $agentKey => $meta) {
            if ($agentKey === 'custom' || $agentKey === 'authorized_server') {
                continue;
            }
            $allPatterns = array_merge($allPatterns, (array) ($meta['redirect_hosts'] ?? []));
        }

        foreach (array_unique($allPatterns) as $pattern) {
            if ($this->hostMatches($host, (string) $pattern)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Validate inbound MCP/OAuth request against HTTPS, server host, IP allowlist, and Origin allowlist.
     *
     * @return array{status: int, error: string, message: string}|null
     */
    public function validateInboundRequest(Request $request, bool $checkIp = true, bool $checkOrigin = true): ?array
    {
        if (! $this->isHttpsSatisfied($request)) {
            return $this->block($request, 403, 'https_required', 'HTTPS obrigatório para acessar o servidor MCP em produção.');
        }

        if (! $this->isAllowedServerHost($request)) {
            return $this->block($request, 403, 'server_host_not_allowed', 'Este domínio/servidor não está na allowlist autorizada do MCP.');
        }

        if ($checkIp && ! $this->isAllowedClientIp($request)) {
            return $this->block($request, 403, 'ip_not_allowed', 'Endereço de origem não autorizado pela allowlist de IPs do MCP.');
        }

        if ($checkOrigin && ! $this->isAllowedOrigin($request->headers->get('Origin'))) {
            return $this->block($request, 403, 'origin_not_allowed', 'Origem (Origin) não autorizada para acessar o servidor MCP.');
        }

        return null;
    }

    /**
     * @return array<string, mixed>
     */
    public function summary(): array
    {
        $officialHosts = [];
        foreach ((array) config('mcp.agents', []) as $agentKey => $meta) {
            if (in_array($agentKey, ['custom', 'authorized_server'], true)) {
                continue;
            }
            $officialHosts[$agentKey] = [
                'label' => (string) ($meta['label'] ?? $agentKey),
                'hosts' => array_values((array) ($meta['redirect_hosts'] ?? [])),
            ];
        }

        return [
            'require_https' => (bool) config('mcp.require_https', false),
            'dcr_enabled' => (bool) config('mcp.dcr_enabled', true),
            'undo_window_hours' => (int) config('mcp.undo_window_hours', 72),
            'allowed_server_hosts' => $this->allowedServerHosts(),
            'allowed_client_hosts' => $this->allowedClientHosts(),
            'allowed_origins' => $this->allowedOrigins(),
            'allowed_ips_count' => count($this->allowedIps()),
            'official_agents' => $officialHosts,
        ];
    }

    /**
     * @param  list<mixed>  $items
     * @return list<string>
     */
    private function normalizeList(array $items): array
    {
        $normalized = [];
        foreach ($items as $item) {
            if (! is_string($item)) {
                continue;
            }
            $pattern = $this->normalizeHostPattern($item);
            if ($pattern !== null) {
                $normalized[] = $pattern;
            }
        }

        return array_values(array_unique($normalized));
    }

    /** @return array{status: int, error: string, message: string} */
    private function block(Request $request, int $status, string $reason, string $message): array
    {
        $this->audit->record('mcp_request_blocked', 'denied', [
            'context' => [
                'reason' => $reason,
                'host' => (string) $request->getHost(),
                'path' => '/'.ltrim($request->path(), '/'),
            ],
        ], $request);

        return ['status' => $status, 'error' => $reason, 'message' => $message];
    }
}
