<?php

namespace App\Models;

use App\Traits\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

class BuyerRequestAllocation extends Model
{
    use BelongsToTenant, SoftDeletes;

    public const ORIGIN_REGISTRAR = 'registrar';
    public const ORIGIN_MEMBER_CLAIM = 'member_claim';

    public const STATUS_PENDING = 'pending';
    public const STATUS_APPROVED = 'approved';
    public const STATUS_REJECTED = 'rejected';
    public const STATUS_DELIVERED = 'delivered';
    public const STATUS_CANCELLED = 'cancelled';

    protected $fillable = [
        'tenant_id',
        'buyer_request_id',
        'buyer_request_item_id',
        'associate_id',
        'user_id',
        'origin',
        'quantity',
        'status',
        'notes',
        'reviewed_by',
        'reviewed_at',
        'production_delivery_id',
    ];

    protected function casts(): array
    {
        return [
            'quantity' => 'decimal:4',
            'reviewed_at' => 'datetime',
        ];
    }

    public function buyerRequest(): BelongsTo
    {
        return $this->belongsTo(BuyerRequest::class);
    }

    public function item(): BelongsTo
    {
        return $this->belongsTo(BuyerRequestItem::class, 'buyer_request_item_id');
    }

    public function associate(): BelongsTo
    {
        return $this->belongsTo(Associate::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }

    public function delivery(): BelongsTo
    {
        return $this->belongsTo(ProductionDelivery::class, 'production_delivery_id');
    }

    public function statusLabel(): string
    {
        return match ($this->status) {
            self::STATUS_APPROVED => 'Aprovada',
            self::STATUS_REJECTED => 'Recusada',
            self::STATUS_DELIVERED => 'Entregue',
            self::STATUS_CANCELLED => 'Cancelada',
            default => 'Aguardando aprovação',
        };
    }

    public function statusTone(): string
    {
        return match ($this->status) {
            self::STATUS_APPROVED => 'emerald',
            self::STATUS_DELIVERED => 'success',
            self::STATUS_REJECTED => 'danger',
            self::STATUS_CANCELLED => 'neutral',
            default => 'warning',
        };
    }
}
