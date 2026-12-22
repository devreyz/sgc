<?php

namespace App\Mcp\Security;

use App\Models\McpClient;
use App\Models\McpMemberAuthorization;
use App\Models\McpTenantSetting;
use App\Models\Role;
use App\Models\ServiceProvider;
use App\Models\Tenant;
use App\Models\TenantUser;
use App\Models\User;
use Illuminate\Support\Collection;

final class McpAccessPolicy
{
    public function isTenantAdmin(User $user, int $tenantId): bool
    {
        if (! $user->status) {
            return false;
        }

        if ($user->isSuperAdmin()) {
            return true;
        }

        $membership = TenantUser::query()
            ->where('tenant_id', $tenantId)
            ->where('user_id', $user->id)
            ->where('status', true)
            ->first();

        if (! $membership) {
            return false;
        }

        if ($membership->is_admin) {
            return true;
        }

        $roles = array_values(array_unique(array_filter((array) $membership->roles, 'is_string')));

        return in_array('admin', $roles, true);
    }

    public function settingsFor(int $tenantId): ?McpTenantSetting
    {
        return McpTenantSetting::query()->where('tenant_id', $tenantId)->first();
    }

    public function isAgentAllowedForTenant(McpTenantSetting $settings, McpClient $client): bool
    {
        if (! $settings->enabled || ! $client->is_active) {
            return false;
        }

        // Custom clients are strictly bound to the tenant that created them.
        if ($client->agent_key === 'custom') {
            if ((int) $client->tenant_id !== (int) $settings->tenant_id) {
                return false;
            }
        } elseif ($client->tenant_id !== null && (int) $client->tenant_id !== (int) $settings->tenant_id) {
            return false;
        }

        // In local/testing environments, allow local_dev loopback clients when any agent is allowed.
        if ($client->agent_key === 'local_dev') {
            return app()->environment(['local', 'testing']);
        }

        $allowedAgents = array_values(array_filter((array) $settings->allowed_agents, 'is_string'));

        if (! in_array($client->agent_key, $allowedAgents, true)) {
            return false;
        }

        // Prevent Tenant A's custom allowlisted server host from authenticating against Tenant B.
        if ($client->agent_key === 'authorized_server') {
            $allowlist = app(McpServerAllowlist::class);
            $redirectUris = (array) $client->redirect_uris;
            if ($redirectUris === []) {
                return false;
            }
            foreach ($redirectUris as $uri) {
                $host = is_string($uri) ? strtolower((string) parse_url($uri, PHP_URL_HOST)) : '';
                if ($host === '' || ! $allowlist->matchesGlobalOrTenantClientHost($host, $settings)) {
                    return false;
                }
            }
        }

        return true;
    }

    /**
     * Evaluate live authorization for (user, tenant, client) without relying on session state.
     *
     * @param  list<string>|null  $requestedScopes
     * @return array{
     *     settings: McpTenantSetting,
     *     membership: ?TenantUser,
     *     member_auth: ?McpMemberAuthorization,
     *     roles: list<string>,
     *     effective_scopes: list<string>,
     *     can_write: bool
     * }|null
     */
    public function memberAuthorization(
        User $user,
        Tenant $tenant,
        McpClient $client,
        ?array $requestedScopes = null,
    ): ?array {
        if (! config('mcp.enabled', true) || ! $user->status || ! $tenant->active) {
            return null;
        }

        $settings = $this->settingsFor((int) $tenant->id);
        if (! $settings || ! $this->isAgentAllowedForTenant($settings, $client)) {
            return null;
        }

        // Every MCP connection strictly requires an active membership in THAT organization.
        // Global super_admin does NOT bypass per-organization MCP authorization or rules.
        $membership = TenantUser::query()
            ->where('tenant_id', $tenant->id)
            ->where('user_id', $user->id)
            ->where('status', true)
            ->first();

        if (! $membership) {
            return null;
        }

        $roles = $this->rolesForMembership($user, $membership, false);
        $isTenantAdmin = (bool) $membership->is_admin || in_array('admin', $roles, true);

        $memberAuth = McpMemberAuthorization::query()
            ->where('tenant_id', $tenant->id)
            ->where('user_id', $user->id)
            ->first();

        // Explicit revocation always blocks access immediately, even if self-connect is enabled.
        if ($memberAuth && ! $memberAuth->isActive()) {
            return null;
        }

        $authorizedByRecord = $memberAuth !== null && $memberAuth->isActive();
        $authorizedBySelfConnect = $settings->allow_member_self_connect && (
            $isTenantAdmin || $this->hasAnyAllowedRole($roles, (array) ($settings->allowed_roles ?? config('mcp.default_allowed_roles', [])))
        );

        // Tenant admins can always connect their own account once MCP is enabled for the tenant, unless explicitly revoked above.
        if (! $authorizedByRecord && ! $authorizedBySelfConnect && ! $isTenantAdmin) {
            return null;
        }

        if ($authorizedByRecord && is_array($memberAuth->allowed_agents) && $memberAuth->allowed_agents !== []) {
            if ($client->agent_key !== 'local_dev' && ! in_array($client->agent_key, $memberAuth->allowed_agents, true)) {
                return null;
            }
        }

        $tenantScopes = array_values(array_intersect(
            array_keys((array) config('mcp.scopes', [])),
            array_values(array_filter((array) $settings->allowed_scopes, 'is_string'))
        ));

        $roleScopes = $this->deriveScopesForTenant($user, (int) $tenant->id, $roles, $isTenantAdmin);
        $effectiveScopes = array_values(array_intersect($tenantScopes, $roleScopes));

        if ($authorizedByRecord && is_array($memberAuth->allowed_scopes) && $memberAuth->allowed_scopes !== []) {
            $effectiveScopes = array_values(array_intersect($effectiveScopes, $memberAuth->allowed_scopes));
        }

        if ($requestedScopes !== null) {
            $effectiveScopes = array_values(array_intersect($effectiveScopes, $requestedScopes));
        }

        if ($effectiveScopes === []) {
            return null;
        }

        $canWrite = $authorizedByRecord ? (bool) $memberAuth->allow_writes : true;

        return [
            'settings' => $settings,
            'membership' => $membership,
            'member_auth' => $memberAuth,
            'roles' => $roles,
            'effective_scopes' => $effectiveScopes,
            'can_write' => $canWrite,
        ];
    }

    /**
     * Return ONLY organizations where the user has active membership AND that organization
     * explicitly authorizes this user and client/agent under its own rules.
     *
     * @param  list<string>|null  $requestedScopes
     * @return Collection<int, array{tenant: Tenant, authorization: array}>
     */
    public function eligibleTenantsForUserAndClient(User $user, McpClient $client, ?array $requestedScopes = null): Collection
    {
        $scopes = ($requestedScopes !== null && $requestedScopes !== []) ? $requestedScopes : null;

        $tenants = $user->tenants()
            ->where('tenants.active', true)
            ->wherePivot('status', true)
            ->orderBy('name')
            ->get();

        return $tenants
            ->map(function (Tenant $tenant) use ($user, $client, $scopes): ?array {
                $auth = $this->memberAuthorization($user, $tenant, $client, $scopes);
                if ($auth === null) {
                    return null;
                }

                return [
                    'tenant' => $tenant,
                    'authorization' => $auth,
                ];
            })
            ->filter()
            ->values();
    }

    /**
     * @param  list<string>  $roles
     * @return list<string>
     */
    public function deriveScopesForTenant(User $user, int $tenantId, array $roles, bool $isTenantAdmin): array
    {
        $scopes = ['mcp:read'];

        if ($isTenantAdmin) {
            return array_keys((array) config('mcp.scopes', []));
        }

        $permissions = $this->permissionNamesForRoles($user, $roles);
        $hasRole = fn (string|array $target): bool => ! empty(array_intersect((array) $target, $roles));
        $hasPerm = fn (string $perm): bool => in_array($perm, $permissions, true);

        if ($hasRole(['registrador_entregas', 'visualizador_entregas', 'associado'])) {
            $scopes[] = 'mcp:deliveries';
        }

        if ($hasRole('registrador_entregas')) {
            $scopes[] = 'mcp:distributions';
        }

        if (
            $hasPerm('view_any_sales::project')
            || $hasPerm('create_sales::project')
            || $hasPerm('update_sales::project')
        ) {
            $scopes[] = 'mcp:projects';
        }

        if ($hasRole(['registrador_entregas', 'financeiro', 'tesoureiro', 'contador'])) {
            $scopes[] = 'mcp:conferences';
        }

        if ($hasPerm('view_accounting_portal') || $hasPerm('view_accounting_processes')) {
            $scopes[] = 'mcp:accounting';
        }

        $isProvider = ServiceProvider::withoutGlobalScopes()
            ->where('tenant_id', $tenantId)
            ->where('user_id', $user->id)
            ->where('status', true)
            ->exists();

        if (
            $isProvider
            || $hasPerm('view_service_management')
            || $hasPerm('operate_all_service_orders_portal')
        ) {
            $scopes[] = 'mcp:services';
        }

        return array_values(array_unique($scopes));
    }

    /** @return list<string> */
    private function rolesForMembership(User $user, ?TenantUser $membership, bool $isSuperAdmin): array
    {
        $roles = [];

        if ($isSuperAdmin) {
            $roles[] = 'super_admin';
        }

        if ($membership) {
            $raw = is_array($membership->roles) ? $membership->roles : [];
            foreach ($raw as $role) {
                if (is_string($role) && $role !== '') {
                    $roles[] = $role;
                }
            }
            if ($membership->is_admin) {
                $roles[] = 'admin';
            }
        }

        return array_values(array_unique($roles));
    }

    /**
     * @param  list<string>  $userRoles
     * @param  list<string>  $allowedRoles
     */
    private function hasAnyAllowedRole(array $userRoles, array $allowedRoles): bool
    {
        return ! empty(array_intersect($userRoles, array_filter($allowedRoles, 'is_string')));
    }

    /**
     * @param  list<string>  $roles
     * @return list<string>
     */
    private function permissionNamesForRoles(User $user, array $roles): array
    {
        $names = $user->permissions()->pluck('name')->all();

        if ($roles !== []) {
            $rolePerms = Role::query()
                ->whereIn('name', $roles)
                ->where('guard_name', 'web')
                ->with('permissions:id,name,guard_name')
                ->get()
                ->flatMap(fn (Role $role) => $role->permissions->pluck('name'))
                ->all();

            $names = array_merge($names, $rolePerms);
        }

        return array_values(array_unique($names));
    }
}
