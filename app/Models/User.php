<?php

namespace App\Models;

use Filament\Models\Contracts\FilamentUser;
use Filament\Panel;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasManyThrough;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Str;
use Laravel\Passkeys\Contracts\PasskeyUser;
use Laravel\Passkeys\PasskeyAuthenticatable;
use ParagonIE\ConstantTime\Base64UrlSafe;
use Spatie\Activitylog\LogOptions;
use Spatie\Activitylog\Traits\LogsActivity;
use Spatie\Permission\Traits\HasRoles;

class User extends Authenticatable implements FilamentUser, PasskeyUser
{
    use HasFactory, LogsActivity, Notifiable, PasskeyAuthenticatable, SoftDeletes;
    use HasRoles {
        checkPermissionTo as protected checkGlobalPermissionTo;
    }

    /** @var array<int, array<int, string>> */
    protected array $tenantPermissionNames = [];

    /**
     * The attributes that are mass assignable.
     */
    protected $fillable = [
        'name',
        'email',
        'password',
        'status',
        'google_id',
        'avatar',
        'webauthn_user_handle',
        'last_authenticated_at',
    ];

    /**
     * The attributes that should be hidden for serialization.
     */
    protected $hidden = [
        'password',
        'remember_token',
        'google_id',
        'email_verified_at',
        'deleted_at',
    ];

    public function hasLocallyStoredAvatar(): bool
    {
        $avatar = trim((string) $this->avatar);

        return $avatar !== '' && ! Str::startsWith($avatar, ['http://', 'https://']);
    }

    /**
     * PROTEÇÃO DE INTEGRIDADE: Bloqueia deleção de usuários.
     * Usuários NUNCA podem ser apagados (nem soft delete em contexto normal).
     * SoftDelete é mantido apenas para cenários extremos de suporte técnico pelo SuperAdmin.
     */
    protected static function booted(): void
    {
        static::deleting(function (User $user) {
            // Permite soft delete APENAS se chamado explicitamente por super_admin
            // Em todos os outros contextos, bloqueia
            if (!$user->isForceDeleting() && auth()->check() && auth()->user()->isSuperAdmin()) {
                // Super admin pode fazer soft delete para suporte
                return true;
            }

            // Se é force delete, sempre bloqueia
            if ($user->isForceDeleting()) {
                throw new \RuntimeException(
                    'Usuários não podem ser permanentemente excluídos. Use desativação (status = false).'
                );
            }

            // Para todos os outros, bloqueia
            if (!auth()->check() || !auth()->user()->isSuperAdmin()) {
                throw new \RuntimeException(
                    'Usuários não podem ser excluídos. Use desativação do vínculo na organização.'
                );
            }
        });

        static::creating(function (User $user): void {
            if (! $user->webauthn_user_handle) {
                $user->webauthn_user_handle = Base64UrlSafe::encodeUnpadded(random_bytes(32));
            }
        });
    }

    /**
     * Get the attributes that should be cast.
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'status' => 'boolean',
            'last_authenticated_at' => 'datetime',
        ];
    }

    /**
     * Activity Log configuration
     */
    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->logOnly(['name', 'email', 'status'])
            ->logOnlyDirty()
            ->dontSubmitEmptyLogs();
    }

    /**
     * Injeta tenant_id nos logs de atividade do User.
     * User não tem tenant_id próprio, então usa o da sessão.
     */
    public function tapActivity(\Spatie\Activitylog\Contracts\Activity $activity, string $eventName = ''): void
    {
        $tenantId = session('tenant_id');
        if ($tenantId) {
            $activity->tenant_id = $tenantId;
            $properties = $activity->properties ?? collect();
            $activity->properties = $properties->merge(['tenant_id' => $tenantId]);
        }
    }

    /**
     * Check if user can access Filament panel
     * Priority: super_admin, admin, financeiro can always access
     * Block ONLY if user has exclusively associado or service_provider roles
     */
    public function canAccessPanel(Panel $panel): bool
    {
        if (! $this->status) {
            return false;
        }

        // Super admin, admin, and financeiro always have access
        if ($this->hasRole('super_admin')) {
            return true;
        }

        return $this->hasRoleInTenant(
            ['admin', 'financeiro', 'tesoureiro', 'operador_caixa'],
            session('tenant_id'),
        );
    }

    /**
     * Check if user is super admin
     * This allows Filament Shield to bypass all permission checks
     */
    public function isSuperAdmin(): bool
    {
        return $this->hasRole('super_admin');
    }

    /**
     * Get all tenants this user belongs to.
     */
    public function tenants(): BelongsToMany
    {
        return $this->belongsToMany(Tenant::class, 'tenant_user')
            ->withPivot('is_admin', 'roles', 'tenant_name', 'tenant_password', 'status')
            ->withTimestamps();
    }

    public function oauthAccounts(): HasMany
    {
        return $this->hasMany(OAuthAccount::class);
    }

    public function pushSubscriptions(): HasMany
    {
        return $this->hasMany(PushSubscription::class);
    }

    public function pushDevices(): HasMany
    {
        return $this->hasMany(PushDevice::class);
    }

    public function deviceBiometricKeys(): HasMany
    {
        return $this->hasMany(DeviceBiometricKey::class);
    }

    public function getPasskeyUserHandle(): string
    {
        $encoded = trim((string) $this->webauthn_user_handle);
        $decoded = $this->decodePasskeyUserHandle($encoded);

        if ($decoded === null) {
            $hasExistingPasskeys = $this->exists
                && $this->passkeys()->withoutGlobalScopes()->exists();

            if ($hasExistingPasskeys) {
                throw new \RuntimeException('Invalid WebAuthn user handle for an account with existing credentials.');
            }

            $decoded = random_bytes(32);
        }

        $canonical = Base64UrlSafe::encodeUnpadded($decoded);
        if (! hash_equals($encoded, $canonical)) {
            $this->forceFill(['webauthn_user_handle' => $canonical]);
            if ($this->exists) {
                $this->saveQuietly();
            }
        }

        return $decoded;
    }

    private function decodePasskeyUserHandle(string $encoded): ?string
    {
        if ($encoded === '') {
            return null;
        }

        try {
            $decoded = Base64UrlSafe::decodeNoPadding($encoded);
        } catch (\Throwable) {
            $standard = strtr($encoded, '-_', '+/');
            $standard .= str_repeat('=', (4 - strlen($standard) % 4) % 4);
            $decoded = base64_decode($standard, true);
        }

        return is_string($decoded) && strlen($decoded) === 32 ? $decoded : null;
    }

    public function getPasskeyDisplayName(): string
    {
        $name = trim((string) $this->getRawOriginal('name'));

        return $name !== '' ? $name : 'Conta ZeCoop';
    }

    public function getPasskeyUsername(): string
    {
        $email = trim((string) $this->email);

        return $email !== '' ? $email : 'conta-'.substr((string) $this->webauthn_user_handle, 0, 12);
    }

    public function recentlyAuthenticated(): bool
    {
        return $this->last_authenticated_at?->gt(
            now()->subSeconds((int) config('security.recent_auth_seconds', 600))
        ) ?? false;
    }

    /**
     * Get the user's name for the current tenant context.
     * Falls back to global name if no tenant context or tenant_name not set.
     */
    public function getTenantName(?int $tenantId = null): string
    {
        $tenantId = $tenantId ?? session('tenant_id');

        if (! $tenantId) {
            return $this->getRawOriginal('name') ?? 'Membro nao identificado';
        }

        $pivot = $this->tenants()->where('tenant_id', $tenantId)->first()?->pivot;
        if (! $pivot) {
            return 'Membro nao identificado';
        }

        $tenantName = trim((string) $pivot->tenant_name);

        return $tenantName !== '' ? $tenantName : 'Membro sem nome cadastrado';
    }

    /**
     * Accessor for display_name - returns tenant name in tenant context
     */
    public function getDisplayNameAttribute(): string
    {
        return $this->getTenantName();
    }

    /**
     * Override name accessor to return tenant_name when in tenant context
     * (unless in super-admin panel)
     */
    public function getNameAttribute($value): string
    {
        // Check if we're in super-admin panel - use global name
        if (str_contains(request()->path(), 'super-admin')) {
            return $value;
        }

        // In tenant context, return tenant_name if available
        $tenantId = session('tenant_id');
        if ($tenantId) {
            $pivot = $this->tenants()->where('tenant_id', $tenantId)->first()?->pivot;

            if (! $pivot) {
                return 'Membro nao identificado';
            }

            $tenantName = trim((string) $pivot->tenant_name);

            return $tenantName !== '' ? $tenantName : 'Membro sem nome cadastrado';
        }

        // Fallback to global name
        return $value ?? 'Conta sem nome';
    }

    /**
     * Get tenants where this user is an admin.
     */
    public function adminTenants(): BelongsToMany
    {
        return $this->tenants()->wherePivot('is_admin', true);
    }

    /**
     * Check if user is admin of a specific tenant.
     */
    public function isTenantAdmin(?int $tenantId = null): bool
    {
        $tenantId = $tenantId ?? session('tenant_id');

        if (! $tenantId) {
            return false;
        }

        return $this->tenants()
            ->wherePivot('tenant_id', $tenantId)
            ->wherePivot('is_admin', true)
            ->exists();
    }

    /**
     * Check if user belongs to a specific tenant.
     */
    public function belongsToTenant(?int $tenantId = null): bool
    {
        $tenantId = $tenantId ?? session('tenant_id');

        if (! $tenantId) {
            return false;
        }

        return $this->tenants()
            ->where('tenant_id', $tenantId)
            ->wherePivot('status', true)
            ->exists();
    }

    /**
     * Get current active tenant for this user.
     */
    public function currentTenant(): ?Tenant
    {
        $tenantId = session('tenant_id');

        if (! $tenantId) {
            return null;
        }

        return $this->tenants()->find($tenantId);
    }

    /**
     * Get roles for a specific tenant.
     */
    public function getRolesForTenant(?int $tenantId = null): array
    {
        $tenantId = $tenantId ?? session('tenant_id');

        if (! $tenantId) {
            return [];
        }

        $pivot = $this->tenants()
            ->where('tenant_id', $tenantId)
            ->wherePivot('status', true)
            ->first();

        if (! $pivot) {
            return [];
        }

        $roles = $pivot->pivot->roles ?? null;

        $roles = is_string($roles) ? (json_decode($roles, true) ?? []) : ($roles ?? []);

        if ((bool) $pivot->pivot->is_admin) {
            $roles[] = 'admin';
        }

        return array_values(array_unique(array_filter($roles, 'is_string')));
    }

    /**
     * Resolve permissions through the active tenant membership roles.
     * Global roles are never reused between tenants, except super_admin.
     */
    public function checkPermissionTo($permission, $guardName = null): bool
    {
        if ($this->hasRole('super_admin')) {
            return true;
        }

        $guardName ??= $this->getDefaultGuardName();
        $permissionModel = null;

        if ($permission instanceof \BackedEnum) {
            $permission = $permission->value;
        }

        if ($permission instanceof \Spatie\Permission\Contracts\Permission) {
            $permissionModel = $permission;
        } elseif (is_int($permission)) {
            $permissionModel = Permission::query()->whereKey($permission)->where('guard_name', $guardName)->first();
        } elseif (is_string($permission)) {
            $permissionModel = Permission::query()->where('name', $permission)->where('guard_name', $guardName)->first();
        }

        if (! $permissionModel) {
            return false;
        }

        // Explicit user permissions are global by definition.
        if ($this->permissions()->whereKey($permissionModel->getKey())->exists()) {
            return true;
        }

        $tenantId = (int) session('tenant_id');
        if ($tenantId <= 0) {
            return false;
        }

        if (! array_key_exists($tenantId, $this->tenantPermissionNames)) {
            $roles = $this->getRolesForTenant($tenantId);
            $this->tenantPermissionNames[$tenantId] = $roles === [] ? [] : Role::query()
                ->whereIn('name', $roles)
                ->where('guard_name', $guardName)
                ->with('permissions:id,name,guard_name')
                ->get()
                ->flatMap(fn (Role $role) => $role->permissions->pluck('name'))
                ->unique()
                ->values()
                ->all();
        }

        return in_array($permissionModel->name, $this->tenantPermissionNames[$tenantId], true);
    }

    /**
     * Check if user has a specific role in a specific tenant.
     * Override Spatie's hasRole to use tenant context.
     */
    public function hasRoleInTenant(string|array $roles, ?int $tenantId = null): bool
    {
        // Super admin has all roles globally
        if ($this->hasRole('super_admin')) {
            return true;
        }

        $tenantId = $tenantId ?? session('tenant_id');

        if (! $tenantId) {
            return false;
        }

        $tenantRoles = $this->getRolesForTenant($tenantId);

        if (is_string($roles)) {
            return in_array($roles, $tenantRoles);
        }

        return ! empty(array_intersect($roles, $tenantRoles));
    }

    /**
     * Assign role to user for a specific tenant.
     */
    public function assignRoleToTenant(string|array $roles, ?int $tenantId = null): void
    {
        $tenantId = $tenantId ?? session('tenant_id');

        if (! $tenantId) {
            return;
        }

        $roles = is_string($roles) ? [$roles] : $roles;
        $currentRoles = $this->getRolesForTenant($tenantId);

        $updatedRoles = array_unique(array_merge($currentRoles, $roles));

        $this->tenants()->updateExistingPivot($tenantId, [
            'roles' => json_encode($updatedRoles),
        ]);
    }

    /**
     * Remove role from user for a specific tenant.
     */
    public function removeRoleFromTenant(string|array $roles, ?int $tenantId = null): void
    {
        $tenantId = $tenantId ?? session('tenant_id');

        if (! $tenantId) {
            return;
        }

        $roles = is_string($roles) ? [$roles] : $roles;
        $currentRoles = $this->getRolesForTenant($tenantId);

        $updatedRoles = array_diff($currentRoles, $roles);

        $this->tenants()->updateExistingPivot($tenantId, [
            'roles' => json_encode(array_values($updatedRoles)),
        ]);
    }

    /**
     * Sync roles for user in a specific tenant.
     */
    public function syncRolesForTenant(array $roles, ?int $tenantId = null): void
    {
        $tenantId = $tenantId ?? session('tenant_id');

        if (! $tenantId) {
            return;
        }

        $this->tenants()->updateExistingPivot($tenantId, [
            'roles' => json_encode($roles),
        ]);
    }

    /**
     * Check if user can access any tenant.
     */
    public function hasAnyTenant(): bool
    {
        // Super admin can access any tenant
        if ($this->isSuperAdmin()) {
            return true;
        }

        return $this->tenants()->exists();
    }

    /**
     * Get the associate profile for the user.
     */
    public function associate(): HasOne
    {
        return $this->hasOne(Associate::class);
    }

    /**
     * Get the service provider profile for the user.
     */
    public function serviceProvider(): HasOne
    {
        return $this->hasOne(ServiceProvider::class);
    }

    /**
     * Check if user is an associate
     */
    public function isAssociate(): bool
    {
        return $this->associate !== null;
    }

    /**
     * Check if user is a service provider
     */
    public function isServiceProvider(): bool
    {
        return $this->serviceProvider !== null;
    }

    /**
     * Check if user has both associate and provider profiles
     */
    public function hasSharedWallet(): bool
    {
        return $this->isAssociate() && $this->isServiceProvider();
    }

    /**
     * Get the ledger entries for the user's associate profile.
     */
    public function ledgerEntries(): HasManyThrough
    {
        return $this->hasManyThrough(
            AssociateLedger::class,
            Associate::class,
            'user_id',
            'associate_id'
        );
    }

    /**
     * Get expenses created by this user
     */
    public function createdExpenses(): HasMany
    {
        return $this->hasMany(Expense::class, 'created_by');
    }

    /**
     * Get service orders where this user is the operator
     */
    public function operatedServiceOrders(): HasMany
    {
        return $this->hasMany(ServiceOrder::class, 'operator_id');
    }
}
