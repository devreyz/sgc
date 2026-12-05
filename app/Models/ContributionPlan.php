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
            if (array_diff(array_keys($plan->getDirty()), ['active', 'updated_at'])) {
                throw \Illuminate\Validation\ValidationException::withMessages(['plan' => 'Crie outro plano para alterar valores ou periodicidade.']);
            }
        });
    }
    protected function casts(): array
    {
        return ['amount_cents' => 'integer', 'interval_months' => 'integer', 'installments' => 'integer', 'active' => 'boolean'];
    }
}
