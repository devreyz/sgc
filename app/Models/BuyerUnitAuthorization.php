<?php

namespace App\Models;

use App\Traits\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class BuyerUnitAuthorization extends Model
{
    use BelongsToTenant;

    protected $fillable = [
        'tenant_id',
        'organization_id',
        'sales_project_id',
        'customer_id',
        'authorized_name',
        'authorized_email',
        'token',
        'can_record_deliveries',
        'can_request_conference',
        'active',
        'authorized_by',
        'revoked_at',
        'last_used_at',
    ];

    protected function casts(): array
    {
        return [
            'can_record_deliveries' => 'boolean',
            'can_request_conference' => 'boolean',
            'active' => 'boolean',
            'revoked_at' => 'datetime',
            'last_used_at' => 'datetime',
        ];
    }

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }

    public function organization(): BelongsTo
    {
        return $this->belongsTo(Organization::class);
    }

    public function project(): BelongsTo
    {
        return $this->belongsTo(SalesProject::class, 'sales_project_id');
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    public function authorizer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'authorized_by');
    }

    public function conferences(): HasMany
    {
        return $this->hasMany(BuyerDeliveryConference::class, 'unit_authorization_id');
    }
}
