<?php

namespace App\Services;

use App\Models\TenantUser;
use App\Models\Tenant;
use App\Models\User;

class AuthenticationRedirector
{
    public function pathFor(User $user): string
    {
        $mcpAuthorizeTarget = $this->safeMcpAuthorizeTarget();
        if ($mcpAuthorizeTarget !== null) {
            session()->forget(['url.intended', 'mcp.oauth.pending_authorize_url']);

            return $mcpAuthorizeTarget;
        }

        if ($user->isSuperAdmin()) {
            return route('home');
        }

        $tenantId = (int) session('tenant_id');
        if ($tenantId > 0 && TenantUser::query()
            ->where('user_id', $user->id)
            ->where('tenant_id', $tenantId)
            ->where('status', true)
            ->whereHas('tenant', fn ($query) => $query->where('active', true))
            ->exists()) {
            return route('home');
        }

        $this->clearTenantSelection();

        return route('tenant.select');
    }

    public function pathAfterLogin(User $user): string
    {
        IdentityConfirmation::confirm(request(), $user);
        $cardTarget = session()->pull('identity.card_target');
        if (request()->hasCookie(MemberCardIdentity::COOKIE)) {
            app(MemberCardIdentity::class)->resolve(request())?->update(['revoked_at' => now()]);
            \Illuminate\Support\Facades\Cookie::queue(\Illuminate\Support\Facades\Cookie::forget(MemberCardIdentity::COOKIE));
        }
        $mcpAuthorizeTarget = $this->safeMcpAuthorizeTarget();
        $notificationTarget = $this->safeNotificationTarget($user);
        $this->clearTenantSelection();

        if (($cardTarget['user'] ?? null) === $user->id && is_string($cardTarget['tenant'] ?? null)) {
            return route('wallet.show', ['tenant' => $cardTarget['tenant']]);
        }

        if ($mcpAuthorizeTarget !== null) {
            return $mcpAuthorizeTarget;
        }

        if ($notificationTarget !== null) {
            return $notificationTarget;
        }

        if ($user->isSuperAdmin()) {
            return route('home');
        }

        return route('tenant.select');
    }

    public function safeMcpAuthorizeTarget(): ?string
    {
        $candidates = [
            (string) session('url.intended', ''),
            (string) session('mcp.oauth.pending_authorize_url', ''),
        ];

        $requestHost = strtolower((string) request()->getHost());
        $appHost = strtolower((string) parse_url((string) config('app.url'), PHP_URL_HOST));

        foreach ($candidates as $raw) {
            $raw = trim($raw);
            if ($raw === '' || str_contains($raw, '\\')) {
                continue;
            }

            $parts = parse_url($raw);
            if (! is_array($parts)) {
                continue;
            }

            if (isset($parts['user']) || isset($parts['pass'])) {
                continue;
            }

            if (isset($parts['host']) && $parts['host'] !== '') {
                $host = strtolower((string) $parts['host']);
                if ($host !== $requestHost && ($appHost === '' || $host !== $appHost)) {
                    continue;
                }
            }

            if (($parts['path'] ?? null) !== '/mcp/oauth/authorize') {
                continue;
            }

            $query = (string) ($parts['query'] ?? '');
            if ($query === '') {
                continue;
            }

            parse_str($query, $params);
            if (
                ($params['response_type'] ?? null) !== 'code'
                || ! is_string($params['client_id'] ?? null) || trim($params['client_id']) === ''
                || ! is_string($params['redirect_uri'] ?? null) || trim($params['redirect_uri']) === ''
                || ! is_string($params['code_challenge'] ?? null) || trim($params['code_challenge']) === ''
            ) {
                continue;
            }

            return '/mcp/oauth/authorize?'.$query;
        }

        return null;
    }

    private function safeNotificationTarget(User $user): ?string
    {
        $intended = (string) session('url.intended', '');
        $path = parse_url($intended, PHP_URL_PATH);
        if (! is_string($path)
            || preg_match('#^/([^/]+)/notifications/([0-9a-f-]{36})/open$#i', $path, $matches) !== 1) {
            return null;
        }

        $tenant = Tenant::query()->where('slug', $matches[1])->where('active', true)->first();
        if (! $tenant || (! $user->isSuperAdmin() && ! TenantUser::query()
            ->where('user_id', $user->id)
            ->where('tenant_id', $tenant->id)
            ->where('status', true)
            ->exists())) {
            return null;
        }

        return $path;
    }

    public function clearTenantSelection(): void
    {
        session()->forget(['tenant_id', 'tenant_slug', 'url.intended', 'mcp.oauth.pending_authorize_url']);
    }
}
