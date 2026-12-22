<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class McpClient extends Model
{
    protected $fillable = [
        'client_id',
        'client_secret_hash',
        'name',
        'agent_key',
        'tenant_id',
        'redirect_uris',
        'is_dynamic',
        'is_active',
        'created_by',
    ];

    protected $hidden = [
        'client_secret_hash',
    ];

    protected function casts(): array
    {
        return [
            'redirect_uris' => 'array',
            'is_dynamic' => 'boolean',
            'is_active' => 'boolean',
        ];
    }

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }

    public function grants(): HasMany
    {
        return $this->hasMany(McpGrant::class);
    }

    public function createdBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
