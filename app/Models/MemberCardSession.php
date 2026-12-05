<?php

namespace App\Models;

use Illuminate\Auth\Authenticatable;
use Illuminate\Contracts\Auth\Authenticatable as AuthenticatableContract;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class MemberCardSession extends Model implements AuthenticatableContract
{
    use Authenticatable;

    protected $guarded = ['id'];
    protected $hidden = ['token_hash'];
    public const LEVEL = 'member_read_only';

    protected function casts(): array
    {
        return ['expires_at' => 'datetime', 'revoked_at' => 'datetime'];
    }

    public function credential(): BelongsTo { return $this->belongsTo(MemberCardCredential::class, 'member_card_credential_id'); }
}
