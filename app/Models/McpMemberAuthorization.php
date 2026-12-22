<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class McpMemberAuthorization extends Model
{
    protected $fillable = [
        'tenant_id',
        'user_id',
        'enabled',
        'allowed_agents',
        'allowed_scopes',
        'allow_writes',
        'authorized_by',
        'notes',
        'revoked_at',
    ];

    protected function casts(): array
    {
        return [
            'enabled' => 'boolean',
            'allowed_agents' => 'array',
            'allowed_scopes' => 'array',
            'allow_writes' => 'boolean',
            'revoked_at' => 'datetime',
        ];
    }

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function authorizedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'authorized_by');
    }

    public function isActive(): bool
    {
        return $this->enabled && $this->revoked_at === null;
    }
}
