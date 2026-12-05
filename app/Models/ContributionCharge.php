<?php

namespace App\Models;

use App\Enums\FinancialReceiptStatus;
use App\Services\Services\ServiceMoney;
use App\Traits\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ContributionCharge extends Model
{
    use BelongsToTenant;
    protected $guarded = ['id'];
    protected function casts(): array { return ['due_on' => 'immutable_date', 'amount_cents' => 'integer', 'waived_at' => 'datetime']; }
    public function enrollment(): BelongsTo { return $this->belongsTo(ContributionEnrollment::class, 'contribution_enrollment_id'); }
    public function payments(): HasMany { return $this->hasMany(ContributionPayment::class); }

    public function paidCents(): int
    {
        $this->loadMissing('payments.receipt');
        return $this->payments->sum(fn ($payment) => $payment->receipt?->status === FinancialReceiptStatus::ISSUED
            ? ServiceMoney::cents($payment->receipt->total_amount) : 0);
    }

    public function balanceCents(): int { return $this->waived_at ? 0 : max(0, $this->amount_cents - $this->paidCents()); }

    public function getStatusLabelAttribute(): string
    {
        if ($this->waived_at) return 'Dispensada';
        if ($this->balanceCents() === 0) return 'Paga';
        if ($this->paidCents() > 0) return 'Parcialmente paga';
        return $this->due_on->lt(today('America/Sao_Paulo')) ? 'Em atraso' : 'Em aberto';
    }
}
