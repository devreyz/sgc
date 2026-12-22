<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class McpTenantSetting extends Model
{
    protected $fillable = [
        'tenant_id',
        'enabled',
        'allowed_agents',
        'allowed_server_hosts',
        'allowed_origins',
        'allowed_scopes',
        'allow_member_self_connect',
        'allowed_roles',
        'require_batch_preview',
        'updated_by',
    ];

    protected function casts(): array
    {
        return [
            'enabled' => 'boolean',
            'allowed_agents' => 'array',
            'allowed_server_hosts' => 'array',
            'allowed_origins' => 'array',
            'allowed_scopes' => 'array',
            'allow_member_self_connect' => 'boolean',
            'allowed_roles' => 'array',
            'require_batch_preview' => 'boolean',
        ];
    }

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }

    public function updatedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_by');
    }
}
