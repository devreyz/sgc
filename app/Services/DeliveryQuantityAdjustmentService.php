<?php

namespace App\Services;

use App\Enums\DeliveryStatus;
use App\Models\ProductionDelivery;
use App\Models\ProductionDeliveryQuantityAdjustment;
use App\Models\User;
use App\Support\Decimal;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class DeliveryQuantityAdjustmentService
{
    public function adjust(
        ProductionDelivery $delivery,
        string|int|float|null $quantity,
        ?string $reason,
        User $actor,
    ): ProductionDeliveryQuantityAdjustment {
        if ($delivery->parent_delivery_id !== null) {
            throw ValidationException::withMessages([
                'delivery' => 'A devolução deve ser registrada na entrega original, não em uma distribuição.',
            ]);
        }

        return DB::transaction(function () use ($delivery, $quantity, $reason, $actor): ProductionDeliveryQuantityAdjustment {
            $locked = ProductionDelivery::query()
                ->where('tenant_id', $delivery->tenant_id)
                ->whereNull('parent_delivery_id')
                ->lockForUpdate()
                ->findOrFail($delivery->id);

            if (! in_array($locked->status, [DeliveryStatus::PENDING, DeliveryStatus::APPROVED], true)) {
                throw ValidationException::withMessages([
                    'delivery' => 'Somente entregas pendentes ou aprovadas podem ser rejeitadas ou devolvidas.',
                ]);
            }

            $distributed = Decimal::sum(ProductionDelivery::query()
                ->where('tenant_id', $locked->tenant_id)
                ->where('parent_delivery_id', $locked->id)
                ->whereNotIn('status', [DeliveryStatus::REJECTED->value, DeliveryStatus::CANCELLED->value])
                ->orderBy('id')
                ->lockForUpdate()
                ->pluck('quantity'));
            $before = Decimal::of($locked->quantity);
            $available = BigDecimal::max(0, $before->minus($distributed));
            try {
                $requested = $quantity === null ? $available : Decimal::of((string) $quantity)->toScale(4);
            } catch (\InvalidArgumentException|\Brick\Math\Exception\RoundingNecessaryException) {
                throw ValidationException::withMessages(['quantity' => 'Informe uma quantidade com até quatro casas decimais.']);
            }

            if (! $requested->isPositive() || $requested->isGreaterThan($available)) {
                throw ValidationException::withMessages([
                    'quantity' => 'A quantidade deve ser maior que zero e não pode ultrapassar o saldo sem distribuição ('.Decimal::format($available, 4, RoundingMode::Unnecessary).').',
                ]);
            }

            $kind = $locked->status === DeliveryStatus::PENDING ? 'rejection' : 'return';
            $after = $before->minus($requested);
            $nextStatus = $after->isZero() ? DeliveryStatus::REJECTED : DeliveryStatus::APPROVED;

            $locked->forceFill([
                'original_quantity' => $locked->original_quantity ?: (string) $before,
                'quantity' => (string) $after,
                'status' => $nextStatus,
                'approved_by' => $nextStatus === DeliveryStatus::APPROVED ? $actor->id : $locked->approved_by,
                'approved_at' => $nextStatus === DeliveryStatus::APPROVED ? ($locked->approved_at ?: now()) : $locked->approved_at,
            ])->save();

            return ProductionDeliveryQuantityAdjustment::query()->create([
                'tenant_id' => $locked->tenant_id,
                'production_delivery_id' => $locked->id,
                'kind' => $kind,
                'quantity' => (string) $requested,
                'quantity_before' => (string) $before,
                'quantity_after' => (string) $after,
                'reason' => trim((string) $reason) ?: ($kind === 'rejection'
                    ? 'Rejeição registrada durante a conferência da entrega.'
                    : 'Devolução registrada após a aprovação da entrega.'),
                'created_by' => $actor->id,
            ]);
        }, 3);
    }
}
