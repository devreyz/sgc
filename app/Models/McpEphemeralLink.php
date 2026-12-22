<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class McpEphemeralLink extends Model
{
    protected $fillable = [
        'public_id',
        'token_hash',
        'tenant_id',
        'user_id',
        'mcp_grant_id',
        'kind',
        'purpose',
        'title',
        'filename',
        'mime_type',
        'storage_path',
        'size_bytes',
        'sha256',
        'metadata',
        'max_uses',
        'uses_count',
        'expires_at',
        'revoked_at',
        'last_used_at',
    ];

    protected function casts(): array
    {
        return [
            'metadata' => 'array',
            'max_uses' => 'integer',
            'uses_count' => 'integer',
            'size_bytes' => 'integer',
            'expires_at' => 'datetime',
            'revoked_at' => 'datetime',
            'last_used_at' => 'datetime',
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

    public function grant(): BelongsTo
    {
        return $this->belongsTo(McpGrant::class, 'mcp_grant_id');
    }

    public function isExpired(): bool
    {
        return $this->expires_at === null || $this->expires_at->isPast();
    }

    public function isRevoked(): bool
    {
        return $this->revoked_at !== null;
    }

    public function isExhausted(): bool
    {
        return $this->uses_count >= $this->max_uses;
    }

    public function isUsable(): bool
    {
        return ! $this->isExpired() && ! $this->isRevoked() && ! $this->isExhausted();
    }
}
