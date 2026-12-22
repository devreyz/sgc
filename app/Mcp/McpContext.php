<?php

namespace App\Mcp;

use App\Models\Associate;
use App\Models\McpClient;
use App\Models\McpGrant;
use App\Models\ServiceProvider;
use App\Models\Tenant;
use App\Models\TenantUser;
use App\Models\User;

final readonly class McpContext
{
    /**
     * @param  list<string>  $scopes
     * @param  list<string>  $roles
     */
    public function __construct(
        public User $user,
        public Tenant $tenant,
        public ?TenantUser $membership,
        public McpGrant $grant,
        public McpClient $client,
        public array $scopes,
        public bool $canWrite,
        public array $roles,
        public string $memberDisplayName,
        public ?Associate $associate,
        public ?ServiceProvider $provider,
        public string $today,
    ) {}

    public function hasScope(string $scope): bool
    {
        return in_array($scope, $this->scopes, true);
    }

    public function isAdmin(): bool
    {
        return $this->user->isSuperAdmin()
            || ($this->membership?->is_admin ?? false)
            || in_array('admin', $this->roles, true);
    }

    public function hasRole(string|array $roles): bool
    {
        if ($this->isAdmin()) {
            return true;
        }

        return ! empty(array_intersect((array) $roles, $this->roles));
    }

    public function agentLabel(): string
    {
        return (string) config("mcp.agents.{$this->client->agent_key}.label", $this->client->name);
    }
}
