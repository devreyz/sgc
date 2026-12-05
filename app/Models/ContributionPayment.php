<?php

namespace App\Models;

use App\Traits\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ContributionPayment extends Model
{
    use BelongsToTenant;
    protected $guarded = ['id'];
    public function receipt(): BelongsTo { return $this->belongsTo(FinancialReceipt::class, 'financial_receipt_id'); }
    public function charge(): BelongsTo { return $this->belongsTo(ContributionCharge::class, 'contribution_charge_id'); }
}
