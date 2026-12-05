<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class MemberCardCredential extends Model
{
    protected $guarded = ['id'];
    protected $hidden = ['code_hash'];

    protected function casts(): array
    {
        return ['revoked_at' => 'datetime', 'blocked_until' => 'datetime'];
    }

    public function associate(): BelongsTo { return $this->belongsTo(Associate::class)->withoutGlobalScope('tenant'); }
    public function tenant(): BelongsTo { return $this->belongsTo(Tenant::class); }
    public function sessions(): HasMany { return $this->hasMany(MemberCardSession::class); }
}
