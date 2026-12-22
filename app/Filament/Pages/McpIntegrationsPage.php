<?php

namespace App\Filament\Pages;

use App\Mcp\AgentUndoService;
use App\Mcp\OAuth\McpOAuthService;
use App\Mcp\Security\McpAccessPolicy;
use App\Mcp\Security\McpServerAllowlist;
use App\Models\McpClient;
use App\Models\McpGrant;
use App\Models\McpMemberAuthorization;
use App\Models\McpStagedOperation;
use App\Models\McpTenantSetting;
use App\Models\SecurityEvent;
use App\Models\Tenant;
use App\Models\TenantUser;
use App\Services\SecurityAuditService;
use App\Services\TenantResolver;
use BezhanSalleh\FilamentShield\Traits\HasPageShield;
use Filament\Facades\Filament;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;
use Spatie\Permission\Models\Permission;

class McpIntegrationsPage extends Page
{
    use HasPageShield;
    protected static ?string $navigationIcon = 'heroicon-o-cpu-chip';

    protected static string $view = 'filament.pages.mcp-integrations';

    protected static ?string $navigationGroup = 'Sistema';

    protected static ?string $navigationLabel = 'Integrações MCP (IA)';

    protected static ?string $title = 'Integrações MCP — Agentes de IA';

    protected static ?int $navigationSort = 6;

    // Tenant settings form
    public bool $enabled = false;

    public array $allowedAgents = [];

    public array $allowedScopes = [];

    public bool $allowMemberSelfConnect = false;

    public array $allowedRoles = [];

    public bool $requireBatchPreview = true;

    public string $tenantAllowedServerHostsText = '';

    public string $tenantAllowedOriginsText = '';

    public ?int $activeTenantId = null;

    // Member authorization form
    public ?int $selectedUserId = null;

    public array $memberAllowedAgents = [];

    public array $memberAllowedScopes = [];

    public bool $memberAllowWrites = true;

    public string $memberNotes = '';

    // Custom OAuth client form
    public string $customClientName = '';

    public string $customRedirectUri = '';

    public ?string $issuedClientId = null;

    public ?string $issuedClientSecret = null;

    public static function canAccess(array $parameters = []): bool
    {
        $user = Filament::auth()->user();
        if (! $user || ! $user->status) {
            return false;
        }

        if ($user->isSuperAdmin()) {
            return true;
        }

        $tenantId = static::resolveActiveTenantId();
        if ($tenantId <= 0) {
            return false;
        }

        if (! app(McpAccessPolicy::class)->isTenantAdmin($user, $tenantId)) {
            return false;
        }

        if (Schema::hasTable('permissions') && Permission::query()
            ->where('name', static::getPermissionName())
            ->where('guard_name', 'web')
            ->exists()) {
            return $user->checkPermissionTo(static::getPermissionName());
        }

        return true;
    }

    public function mount(): void
    {
        abort_unless(static::canAccess(), 403);
        $resolved = static::resolveActiveTenantId();
        $this->activeTenantId = $resolved > 0 ? $resolved : null;

        if ($this->activeTenantId && (int) session('tenant_id') <= 0) {
            session(['tenant_id' => $this->activeTenantId]);
        }

        if ($this->tablesReady() && $this->activeTenantId) {
            $this->loadSettings();
        }
    }

    public function updatedActiveTenantId(): void
    {
        $this->assertAdmin();
        if (! auth()->user()?->isSuperAdmin() || ! $this->activeTenantId) {
            return;
        }

        $tenant = Tenant::query()->where('active', true)->find($this->activeTenantId);
        if (! $tenant) {
            return;
        }

        session(['tenant_id' => $tenant->id, 'tenant_slug' => $tenant->slug]);
        $this->issuedClientId = null;
        $this->issuedClientSecret = null;

        if ($this->tablesReady()) {
            $this->loadSettings();
        }
    }

    public function loadSettings(): void
    {
        if (! $this->tablesReady()) {
            return;
        }

        $tenantId = $this->tenantId();
        $settings = McpTenantSetting::query()->where('tenant_id', $tenantId)->first();

        if ($settings) {
            $this->enabled = (bool) $settings->enabled;
            $this->allowedAgents = array_values((array) $settings->allowed_agents);
            $this->allowedScopes = array_values((array) $settings->allowed_scopes);
            $this->allowMemberSelfConnect = (bool) $settings->allow_member_self_connect;
            $this->allowedRoles = array_values((array) ($settings->allowed_roles ?? config('mcp.default_allowed_roles', [])));
            $this->requireBatchPreview = (bool) $settings->require_batch_preview;
            $this->tenantAllowedServerHostsText = implode("\n", (array) ($settings->allowed_server_hosts ?? []));
            $this->tenantAllowedOriginsText = implode("\n", (array) ($settings->allowed_origins ?? []));
        } else {
            $this->enabled = false;
            $this->allowedAgents = ['gemini', 'chatgpt', 'meta_muse', 'claude'];
            $this->allowedScopes = array_keys((array) config('mcp.scopes', []));
            $this->allowMemberSelfConnect = false;
            $this->allowedRoles = array_values((array) config('mcp.default_allowed_roles', []));
            $this->requireBatchPreview = true;
            $this->tenantAllowedServerHostsText = '';
            $this->tenantAllowedOriginsText = '';
        }
    }

    public function saveSettings(): void
    {
        $this->assertAdmin();
        $tenantId = $this->tenantId();
        $validAgents = array_keys((array) config('mcp.agents', []));
        $validScopes = array_keys((array) config('mcp.scopes', []));

        $agents = array_values(array_intersect($validAgents, array_filter($this->allowedAgents, 'is_string')));
        $scopes = array_values(array_intersect($validScopes, array_filter($this->allowedScopes, 'is_string')));
        if (! in_array('mcp:read', $scopes, true)) {
            array_unshift($scopes, 'mcp:read');
        }
        $roles = array_values(array_filter($this->allowedRoles, 'is_string'));

        $allowlist = app(McpServerAllowlist::class);
        $extraServerHosts = $this->parseHostPatterns($this->tenantAllowedServerHostsText, $allowlist, 'hosts de servidores autorizados');
        if ($extraServerHosts === null) {
            return;
        }
        $extraOrigins = $this->parseHostPatterns($this->tenantAllowedOriginsText, $allowlist, 'origens autorizadas');
        if ($extraOrigins === null) {
            return;
        }

        McpTenantSetting::query()->updateOrCreate(
            ['tenant_id' => $tenantId],
            [
                'enabled' => $this->enabled,
                'allowed_agents' => $agents,
                'allowed_server_hosts' => $extraServerHosts,
                'allowed_origins' => $extraOrigins,
                'allowed_scopes' => $scopes,
                'allow_member_self_connect' => $this->allowMemberSelfConnect,
                'allowed_roles' => $roles,
                'require_batch_preview' => true,
                'updated_by' => auth()->id(),
            ]
        );

        app(SecurityAuditService::class)->record('mcp_settings_updated', 'success', [
            'tenant_id' => $tenantId,
            'actor_user_id' => auth()->id(),
            'context' => [
                'enabled' => $this->enabled,
                'allowed_agents' => $agents,
                'allowed_server_hosts' => $extraServerHosts,
                'allowed_origins' => $extraOrigins,
                'allowed_scopes' => $scopes,
                'allow_member_self_connect' => $this->allowMemberSelfConnect,
            ],
        ]);

        Notification::make()
            ->title('Configurações MCP salvas')
            ->body('As regras de acesso e os agentes autorizados já estão ativos.')
            ->success()
            ->send();
    }

    public function saveMemberAuthorization(): void
    {
        $this->assertAdmin();
        $tenantId = $this->tenantId();

        if (! $this->selectedUserId) {
            Notification::make()->title('Selecione um membro')->warning()->send();

            return;
        }

        $membership = TenantUser::query()
            ->where('tenant_id', $tenantId)
            ->where('user_id', $this->selectedUserId)
            ->where('status', true)
            ->first();

        if (! $membership) {
            Notification::make()->title('Membro inválido ou inativo nesta organização')->danger()->send();

            return;
        }

        $validAgents = array_keys((array) config('mcp.agents', []));
        $validScopes = array_keys((array) config('mcp.scopes', []));
        $agents = array_values(array_intersect($validAgents, array_filter($this->memberAllowedAgents, 'is_string')));
        $scopes = array_values(array_intersect($validScopes, array_filter($this->memberAllowedScopes, 'is_string')));

        McpMemberAuthorization::query()->updateOrCreate(
            ['tenant_id' => $tenantId, 'user_id' => $this->selectedUserId],
            [
                'enabled' => true,
                'allowed_agents' => $agents !== [] ? $agents : null,
                'allowed_scopes' => $scopes !== [] ? $scopes : null,
                'allow_writes' => $this->memberAllowWrites,
                'authorized_by' => auth()->id(),
                'notes' => trim($this->memberNotes) ?: null,
                'revoked_at' => null,
            ]
        );

        app(SecurityAuditService::class)->record('mcp_member_authorized', 'success', [
            'tenant_id' => $tenantId,
            'actor_user_id' => auth()->id(),
            'target_user_id' => $this->selectedUserId,
            'context' => [
                'allow_writes' => $this->memberAllowWrites,
                'allowed_agents' => $agents,
                'allowed_scopes' => $scopes,
            ],
        ]);

        $this->selectedUserId = null;
        $this->memberAllowedAgents = [];
        $this->memberAllowedScopes = [];
        $this->memberAllowWrites = true;
        $this->memberNotes = '';

        Notification::make()->title('Membro autorizado no MCP')->success()->send();
    }

    public function revokeMemberAuthorization(int $authorizationId): void
    {
        $this->assertAdmin();
        $tenantId = $this->tenantId();
        $auth = McpMemberAuthorization::query()
            ->where('tenant_id', $tenantId)
            ->findOrFail($authorizationId);

        $auth->forceFill([
            'enabled' => false,
            'revoked_at' => now(),
        ])->save();

        // Immediately revoke active grants for this member in this tenant.
        $grants = McpGrant::query()
            ->where('tenant_id', $tenantId)
            ->where('user_id', $auth->user_id)
            ->whereNull('revoked_at')
            ->get();

        $oauth = app(McpOAuthService::class);
        foreach ($grants as $grant) {
            $oauth->revokeGrant($grant, auth()->user(), 'Autorização do membro revogada pelo administrador.');
        }

        app(SecurityAuditService::class)->record('mcp_member_revoked', 'success', [
            'tenant_id' => $tenantId,
            'actor_user_id' => auth()->id(),
            'target_user_id' => $auth->user_id,
        ]);

        Notification::make()->title('Acesso do membro revogado')->success()->send();
    }

    public function createCustomClient(): void
    {
        $this->assertAdmin();
        $tenant = Tenant::query()->findOrFail($this->tenantId());
        $name = trim($this->customClientName);
        $uri = trim($this->customRedirectUri);

        if ($name === '' || $uri === '') {
            Notification::make()->title('Informe o nome e a redirect URI HTTPS')->warning()->send();

            return;
        }

        try {
            $created = app(McpOAuthService::class)->createCustomClient($tenant, auth()->user(), $name, [$uri]);
            $this->issuedClientId = $created['client']->client_id;
            $this->issuedClientSecret = $created['client_secret'];
            $this->customClientName = '';
            $this->customRedirectUri = '';

            Notification::make()
                ->title('Aplicação customizada criada')
                ->body('Copie o client_secret agora: ele não será exibido novamente.')
                ->success()
                ->send();
        } catch (InvalidArgumentException $exception) {
            Notification::make()->title($exception->getMessage())->danger()->send();
        }
    }

    public function toggleCustomClient(int $clientId): void
    {
        $this->assertAdmin();
        $client = McpClient::query()
            ->where('tenant_id', $this->tenantId())
            ->where('agent_key', 'custom')
            ->findOrFail($clientId);

        $client->forceFill(['is_active' => ! $client->is_active])->save();

        Notification::make()
            ->title($client->is_active ? 'Cliente reativado' : 'Cliente desativado')
            ->success()
            ->send();
    }

    public function revokeGrant(int $grantId): void
    {
        $this->assertAdmin();
        $grant = McpGrant::query()
            ->where('tenant_id', $this->tenantId())
            ->findOrFail($grantId);

        app(McpOAuthService::class)->revokeGrant($grant, auth()->user(), 'Revogado pelo administrador da organização.');

        app(SecurityAuditService::class)->record('mcp_grant_revoked', 'success', [
            'tenant_id' => $this->tenantId(),
            'actor_user_id' => auth()->id(),
            'target_user_id' => $grant->user_id,
            'context' => ['grant_id' => $grant->id, 'agent_key' => $grant->agent_key],
        ]);

        Notification::make()->title('Conexão revogada imediatamente')->success()->send();
    }

    public function undoAgentAction(string $operationId): void
    {
        $this->assertAdmin();
        $tenantId = $this->tenantId();

        $op = McpStagedOperation::query()
            ->where('tenant_id', $tenantId)
            ->where('public_id', $operationId)
            ->firstOrFail();

        try {
            $result = app(AgentUndoService::class)->executeUndo(
                $op,
                auth()->user(),
                'Desfeito pelo administrador no painel MCP.',
                isAdmin: true
            );

            Notification::make()
                ->title('Ação desfeita com sucesso')
                ->body($result['summary'])
                ->success()
                ->send();
        } catch (ValidationException $exception) {
            $message = collect($exception->errors())->flatten()->first() ?: $exception->getMessage();
            Notification::make()
                ->title('Não foi possível desfazer')
                ->body($message)
                ->danger()
                ->send();
        }
    }

    protected function getViewData(): array
    {
        $tablesMissing = ! $this->tablesReady();
        $tenantId = $this->activeTenantId ?: static::resolveActiveTenantId();
        $tenant = $tenantId > 0 ? Tenant::query()->find($tenantId) : null;
        $isSuperAdmin = (bool) auth()->user()?->isSuperAdmin();
        $availableTenants = $isSuperAdmin
            ? Tenant::query()->where('active', true)->orderBy('name')->get(['id', 'name', 'slug'])
            : collect();

        if ($tablesMissing || ! $tenant) {
            return [
                'tablesMissing' => $tablesMissing,
                'isSuperAdmin' => $isSuperAdmin,
                'availableTenants' => $availableTenants,
                'tenant' => $tenant,
                'mcpUrl' => url('/mcp'),
                'discoveryUrl' => url('/.well-known/oauth-protected-resource'),
                'agentsCatalog' => (array) config('mcp.agents', []),
                'scopesCatalog' => (array) config('mcp.scopes', []),
                'availableRoles' => (array) config('mcp.default_allowed_roles', []),
                'allowlistSummary' => app(McpServerAllowlist::class)->summary(),
                'recentActions' => collect(),
                'members' => collect(),
                'authorizations' => collect(),
                'customClients' => collect(),
                'activeGrants' => collect(),
                'auditEvents' => collect(),
            ];
        }

        $undoService = app(AgentUndoService::class);

        $recentOps = McpStagedOperation::query()
            ->where('tenant_id', $tenantId)
            ->where('status', 'committed')
            ->where('operation_type', '!=', 'agent_action.undo')
            ->with(['user:id,name', 'grant:id,agent_key', 'salesProject:id,title'])
            ->orderByDesc('committed_at')
            ->orderByDesc('id')
            ->limit(25)
            ->get()
            ->map(fn (McpStagedOperation $op) => [
                'op' => $op,
                'undo' => $undoService->inspectUndoability($op, true),
            ]);

        return [
            'tablesMissing' => false,
            'isSuperAdmin' => $isSuperAdmin,
            'availableTenants' => $availableTenants,
            'tenant' => $tenant,
            'mcpUrl' => url('/mcp'),
            'discoveryUrl' => url('/.well-known/oauth-protected-resource'),
            'agentsCatalog' => (array) config('mcp.agents', []),
            'scopesCatalog' => (array) config('mcp.scopes', []),
            'availableRoles' => (array) config('mcp.default_allowed_roles', []),
            'allowlistSummary' => app(McpServerAllowlist::class)->summary(),
            'recentActions' => $recentOps,
            'members' => TenantUser::query()
                ->where('tenant_id', $tenantId)
                ->where('status', true)
                ->with('user:id,name')
                ->orderBy('tenant_name')
                ->get(),
            'authorizations' => McpMemberAuthorization::query()
                ->where('tenant_id', $tenantId)
                ->with('user:id,name')
                ->orderByDesc('updated_at')
                ->get(),
            'customClients' => McpClient::query()
                ->where('tenant_id', $tenantId)
                ->where('agent_key', 'custom')
                ->orderByDesc('id')
                ->get(),
            'activeGrants' => McpGrant::query()
                ->where('tenant_id', $tenantId)
                ->whereNull('revoked_at')
                ->with(['user:id,name', 'client:id,name,agent_key'])
                ->orderByDesc('last_used_at')
                ->get(),
            'auditEvents' => SecurityEvent::query()
                ->where('tenant_id', $tenantId)
                ->where('event_type', 'like', 'mcp_%')
                ->orderByDesc('created_at')
                ->limit(20)
                ->get(),
        ];
    }

    protected static function resolveActiveTenantId(): int
    {
        $tenantId = (int) session('tenant_id');
        if ($tenantId > 0) {
            return $tenantId;
        }

        $resolved = (int) (app(TenantResolver::class)->resolve() ?? 0);
        if ($resolved > 0) {
            return $resolved;
        }

        if (Filament::auth()->user()?->isSuperAdmin() && Schema::hasTable('tenants')) {
            return (int) (Tenant::query()->where('active', true)->orderBy('id')->value('id') ?? 0);
        }

        return 0;
    }

    private function tablesReady(): bool
    {
        return Schema::hasTable('mcp_tenant_settings')
            && Schema::hasTable('mcp_clients')
            && Schema::hasTable('mcp_member_authorizations')
            && Schema::hasTable('mcp_grants')
            && Schema::hasTable('mcp_staged_operations');
    }

    private function tenantId(): int
    {
        $tenantId = $this->activeTenantId ?: static::resolveActiveTenantId();
        abort_unless($tenantId > 0, 403);

        return $tenantId;
    }

    private function assertAdmin(): void
    {
        abort_unless(static::canAccess(), 403);
    }

    /** @return list<string>|null */
    private function parseHostPatterns(string $rawText, McpServerAllowlist $allowlist, string $label): ?array
    {
        $lines = preg_split('/[\r\n,;]+/', $rawText) ?: [];
        $patterns = [];
        $invalid = [];

        foreach ($lines as $line) {
            $trimmed = trim($line);
            if ($trimmed === '') {
                continue;
            }
            $normalized = $allowlist->normalizeHostPattern($trimmed);
            if ($normalized === null) {
                $invalid[] = $trimmed;
            } else {
                $patterns[] = $normalized;
            }
        }

        if ($invalid !== []) {
            Notification::make()
                ->title("Padrão inválido em {$label}")
                ->body('Revise: '.implode(', ', array_slice($invalid, 0, 5)))
                ->danger()
                ->send();

            return null;
        }

        return array_values(array_unique($patterns));
    }
}
