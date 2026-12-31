<?php

namespace App\Models;

use App\Traits\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class BuyerRequestNegotiation extends Model
{
    use BelongsToTenant;

    public const STATUS_PENDING = 'pending';
    public const STATUS_ACCEPTED = 'accepted';
    public const STATUS_REJECTED = 'rejected';
    public const STATUS_CANCELLED = 'cancelled';

    protected $fillable = [
        'tenant_id',
        'buyer_request_item_id',
        'from_associate_id',
        'to_associate_id',
        'proposed_from_quantity',
        'proposed_to_quantity',
        'message',
        'status',
        'responded_at',
    ];

    protected function casts(): array
    {
        return [
            'proposed_from_quantity' => 'decimal:4',
            'proposed_to_quantity' => 'decimal:4',
            'responded_at' => 'datetime',
        ];
    }

    public function item(): BelongsTo
    {
        return $this->belongsTo(BuyerRequestItem::class, 'buyer_request_item_id');
    }

    public function fromAssociate(): BelongsTo
    {
        return $this->belongsTo(Associate::class, 'from_associate_id');
    }

    public function toAssociate(): BelongsTo
    {
        return $this->belongsTo(Associate::class, 'to_associate_id');
    }

    public function statusLabel(): string
    {
        return match ($this->status) {
            self::STATUS_ACCEPTED => 'Aceita',
            self::STATUS_REJECTED => 'Recusada',
            self::STATUS_CANCELLED => 'Cancelada',
            default => 'Pendente',
        };
    }

    public function statusTone(): string
    {
        return match ($this->status) {
            self::STATUS_ACCEPTED => 'success',
            self::STATUS_REJECTED => 'danger',
            self::STATUS_CANCELLED => 'neutral',
            default => 'warning',
        };
    }
}
