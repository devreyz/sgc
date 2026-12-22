<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class McpStagedOperation extends Model
{
    protected $fillable = [
        'public_id',
        'tenant_id',
        'user_id',
        'mcp_grant_id',
        'sales_project_id',
        'operation_type',
        'confirmation_digest',
        'payload',
        'preview',
        'status',
        'undo_status',
        'result',
        'expires_at',
        'committed_at',
        'undone_at',
        'undone_by',
        'undo_reason',
        'undo_result',
        'reverses_operation_id',
    ];

    protected function casts(): array
    {
        return [
            'payload' => 'array',
            'preview' => 'array',
            'result' => 'array',
            'undo_result' => 'array',
            'expires_at' => 'datetime',
            'committed_at' => 'datetime',
            'undone_at' => 'datetime',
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

    public function salesProject(): BelongsTo
    {
        return $this->belongsTo(SalesProject::class);
    }

    public function undoneBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'undone_by');
    }

    public function isUndone(): bool
    {
        return $this->undo_status === 'undone';
    }

    public function isExpired(): bool
    {
        return $this->expires_at === null || $this->expires_at->isPast();
    }
}
