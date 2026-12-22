<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class McpOAuthAuthorizationCode extends Model
{
    protected $table = 'mcp_oauth_authorization_codes';

    protected $fillable = [
        'code_hash',
        'mcp_client_id',
        'tenant_id',
        'user_id',
        'redirect_uri',
        'code_challenge',
        'code_challenge_method',
        'scopes',
        'resource',
        'expires_at',
        'consumed_at',
    ];

    protected $hidden = [
        'code_hash',
        'code_challenge',
    ];

    protected function casts(): array
    {
        return [
            'scopes' => 'array',
            'expires_at' => 'datetime',
            'consumed_at' => 'datetime',
        ];
    }

    public function client(): BelongsTo
    {
        return $this->belongsTo(McpClient::class, 'mcp_client_id');
    }

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
