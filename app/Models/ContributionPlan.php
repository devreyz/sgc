<?php

namespace App\Models;

use App\Traits\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;

class ContributionPlan extends Model
{
    use BelongsToTenant;
    protected $guarded = ['id'];
    protected static function booted(): void
    {
        static::updating(function (self $plan) {
            if (array_diff(array_keys($plan->getDirty()), ['active', 'updated_at']) && ! $plan->canRevise()) {
                throw \Illuminate\Validation\ValidationException::withMessages(['plan' => 'Crie outro plano para alterar valores ou periodicidade.']);
            }
        });
    }
    public function canRevise(): bool
    {
        return $this->effective_on?->isFuture() && ! ContributionCharge::forTenant($this->tenant_id)
            ->whereHas('enrollment', fn ($q) => $q->where('contribution_plan_id', $this->id))->exists();
    }
    protected function casts(): array
    {
        return ['effective_on' => 'immutable_date', 'amount_cents' => 'integer', 'interval_months' => 'integer', 'installments' => 'integer', 'active' => 'boolean'];
    }
}
