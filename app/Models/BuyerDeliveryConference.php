<?php

namespace App\Models;

use App\Traits\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class BuyerDeliveryConference extends Model
{
    use BelongsToTenant;

    public const KIND_DELIVERY_REPORT = 'delivery_report';
    public const KIND_CONFERENCE_REQUEST = 'conference_request';
    public const KIND_CORRECTION_REQUEST = 'correction_request';

    public const STATUS_PENDING = 'pending';
    public const STATUS_IN_REVIEW = 'in_review';
    public const STATUS_RESOLVED = 'resolved';
    public const STATUS_REJECTED = 'rejected';

    protected $fillable = [
        'tenant_id',
        'organization_id',
        'sales_project_id',
        'customer_id',
        'customer_billing_receipt_id',
        'unit_authorization_id',
        'kind',
        'status',
        'delivery_date',
        'submitted_by_user_id',
        'submitted_by_name',
        'items',
        'notes',
        'reviewed_by',
        'reviewed_at',
        'review_notes',
    ];

    protected function casts(): array
    {
        return [
            'delivery_date' => 'date',
            'items' => 'array',
            'reviewed_at' => 'datetime',
        ];
    }

    public function kindLabel(): string
    {
        return match ($this->kind) {
            self::KIND_CONFERENCE_REQUEST => 'Solicitação de conferência',
            self::KIND_CORRECTION_REQUEST => 'Solicitação de correção',
            default => 'Registro do que foi entregue',
        };
    }

    public function statusLabel(): string
    {
        return match ($this->status) {
            self::STATUS_IN_REVIEW => 'Em conferência',
            self::STATUS_RESOLVED => 'Resolvido',
            self::STATUS_REJECTED => 'Recusado',
            default => 'Aguardando análise',
        };
    }

    public function statusTone(): string
    {
        return match ($this->status) {
            self::STATUS_RESOLVED => 'success',
            self::STATUS_REJECTED => 'danger',
            self::STATUS_IN_REVIEW => 'info',
            default => 'warning',
        };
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

    public function receipt(): BelongsTo
    {
        return $this->belongsTo(CustomerBillingReceipt::class, 'customer_billing_receipt_id');
    }

    public function unitAuthorization(): BelongsTo
    {
        return $this->belongsTo(BuyerUnitAuthorization::class, 'unit_authorization_id');
    }

    public function submittedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'submitted_by_user_id');
    }

    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }
}
