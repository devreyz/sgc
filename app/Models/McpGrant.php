<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class McpGrant extends Model
{
    protected $fillable = [
        'tenant_id',
        'user_id',
        'mcp_client_id',
        'agent_key',
        'scopes',
        'token_family',
        'last_used_at',
        'revoked_at',
        'revoked_by',
        'revocation_reason',
    ];

    protected function casts(): array
    {
        return [
            'scopes' => 'array',
            'last_used_at' => 'datetime',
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

    public function client(): BelongsTo
    {
        return $this->belongsTo(McpClient::class, 'mcp_client_id');
    }

    public function revokedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'revoked_by');
    }

    public function tokens(): HasMany
    {
        return $this->hasMany(McpToken::class);
    }

    public function stagedOperations(): HasMany
    {
        return $this->hasMany(McpStagedOperation::class);
    }

    public function isRevoked(): bool
    {
        return $this->revoked_at !== null;
    }
}
