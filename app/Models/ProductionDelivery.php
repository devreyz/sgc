<?php

namespace App\Models;

use App\Enums\BillingStatus;
use App\Enums\DeliveryStatus;
use App\Enums\ReceiptStatus;
use App\Services\AssociateProjectLimitService;
use App\Services\ProjectFinancialCalculator;
use App\Services\TenantResolver;
use App\Support\Decimal;
use App\Traits\BelongsToTenant;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Validation\ValidationException;
use Illuminate\Support\Facades\Schema;
use Spatie\Activitylog\LogOptions;
use Spatie\Activitylog\Traits\LogsActivity;

class ProductionDelivery extends Model
{
    use BelongsToTenant, HasFactory, LogsActivity, SoftDeletes;

    protected $fillable = [
        'parent_delivery_id',
        'sales_project_id',
        'project_demand_id',
        'buyer_request_id',
        'associate_id',
        'customer_id',
        'product_id',
        'delivery_date',
        'quantity',
        'original_quantity',
        'unit_price',
        'cost_price_used',
        'admin_fee_percentage',
        'from_stock',
        'admin_fee_amount',
        'net_value',
        'status',
        'quality_grade',
        'quality_notes',
        'received_by',
        'approved_by',
        'approved_at',
        'notes',
        'paid',
        'paid_date',
        'project_payment_id',
        'stock_movement_id',
        'billing_status',
        'distribution_billing_id',
        'associate_receipt_id',
        'billing_receipt_id',
        'price_table_id',
        'price_source',
    ];

    protected function casts(): array
    {
        return [
            'status' => DeliveryStatus::class,
            'delivery_date' => 'date',
            'quantity' => 'decimal:4',
            'original_quantity' => 'decimal:4',
            'unit_price' => 'decimal:4',
            'cost_price_used' => 'decimal:4',
            'admin_fee_percentage' => 'decimal:2',
            'admin_fee_amount' => 'decimal:4',
            'net_value' => 'decimal:4',
            'from_stock' => 'boolean',
            'approved_at' => 'datetime',
            'paid' => 'boolean',
            'paid_date' => 'date',
            'billing_status' => BillingStatus::class,
            'associate_receipt_id' => 'integer',
            'billing_receipt_id' => 'integer',
            'price_table_id' => 'integer',
        ];
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->logOnly(['sales_project_id', 'parent_delivery_id', 'product_id', 'customer_id', 'quantity', 'unit_price', 'status', 'admin_fee_amount', 'net_value'])
            ->logOnlyDirty()
            ->dontSubmitEmptyLogs();
    }

    /**
     * Get the parent (reception) delivery this distribution was created from.
     */
    public function parentDelivery(): BelongsTo
    {
        return $this->belongsTo(ProductionDelivery::class, 'parent_delivery_id');
    }

    public function buyerRequest(): BelongsTo
    {
        return $this->belongsTo(BuyerRequest::class, 'buyer_request_id');
    }

    /**
     * Get the child distributions created from this reception delivery.
     */
    public function distributions(): HasMany
    {
        return $this->hasMany(ProductionDelivery::class, 'parent_delivery_id');
    }

    public function consumptionProfile(): \Illuminate\Database\Eloquent\Relations\HasOne
    {
        return $this->hasOne(DistributionConsumptionProfile::class, 'distribution_id');
    }

    public function quantityAdjustments(): HasMany
    {
        return $this->hasMany(ProductionDeliveryQuantityAdjustment::class, 'production_delivery_id');
    }

    /**
     * Get the billing batch this distribution belongs to.
     */
    public function distributionBilling(): BelongsTo
    {
        return $this->belongsTo(DistributionBilling::class, 'distribution_billing_id');
    }

    /** Comprovante (AssociateReceipt) que cobre esta distribuição. */
    public function associateReceipt(): BelongsTo
    {
        return $this->belongsTo(AssociateReceipt::class, 'associate_receipt_id');
    }

    public function billingReceipt(): BelongsTo
    {
        return $this->belongsTo(CustomerBillingReceipt::class, 'billing_receipt_id');
    }

    public function deliveryConferenceSheets(): BelongsToMany
    {
        return $this->belongsToMany(
            DeliveryConferenceSheet::class,
            'delivery_conference_sheet_items',
            'distribution_id',
            'delivery_conference_sheet_id'
        )->withTimestamps();
    }

    /**
     * Whether this is a reception record (no parent, no customer).
     */
    public function isReception(): bool
    {
        return is_null($this->parent_delivery_id) && is_null($this->customer_id);
    }

    /**
     * Whether this is a distribution record (has parent).
     */
    public function isDistribution(): bool
    {
        return ! is_null($this->parent_delivery_id);
    }

    /**
     * Total quantity already distributed to customers from this reception.
     */
    public function getDistributedQuantityAttribute(): float
    {
        if ($this->isDistribution()) {
            return 0;
        }

        return (float) $this->distributions()->whereNotIn('status', ['rejected', 'cancelled'])->sum('quantity');
    }

    /**
     * Quantity still available for distribution.
     */
    public function getRemainingQuantityAttribute(): float
    {
        return max(0, (float) $this->quantity - $this->distributed_quantity);
    }

    /**
     * Get the sales project.
     */
    public function salesProject(): BelongsTo
    {
        return $this->belongsTo(SalesProject::class);
    }

    /**
     * Get the customer this delivery is destined to.
     */
    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    /**
     * Get the project demand.
     */
    public function projectDemand(): BelongsTo
    {
        return $this->belongsTo(ProjectDemand::class);
    }

    /**
     * Get the associate who made the delivery.
     */
    public function associate(): BelongsTo
    {
        return $this->belongsTo(Associate::class);
    }

    /**
     * Get the product delivered.
     */
    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    /**
     * Get the user who received this delivery.
     */
    public function receiver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'received_by');
    }

    /**
     * Get the user who approved this delivery.
     */
    public function approver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by');
    }

    /**
     * Get the payment for this delivery.
     */
    public function projectPayment(): BelongsTo
    {
        return $this->belongsTo(ProjectPayment::class, 'project_payment_id');
    }

    public function priceTable(): BelongsTo
    {
        return $this->belongsTo(PriceTable::class, 'price_table_id');
    }

    /**
     * Get expenses linked to this delivery (via expenseable polymorphic).
     */
    public function expenses(): MorphMany
    {
        return $this->morphMany(Expense::class, 'expenseable');
    }

    /**
     * Get the ledger entries for this delivery.
     */
    public function ledgerEntries(): MorphMany
    {
        return $this->morphMany(AssociateLedger::class, 'reference');
    }

    /**
     * Boot the model.
     */
    protected static function boot()
    {
        parent::boot();

        // Demand defines product/quantity goals. Prices belong to distributions.
        static::creating(function ($delivery) {
            if (! $delivery->sales_project_id) {
                throw ValidationException::withMessages([
                    'sales_project_id' => 'Toda entrega ou distribuição deve pertencer a um projeto de venda.',
                ]);
            }

            $projectBelongsToTenant = SalesProject::query()
                ->whereKey($delivery->sales_project_id)
                ->where('tenant_id', $delivery->tenant_id)
                ->exists();

            if (! $projectBelongsToTenant) {
                throw ValidationException::withMessages([
                    'sales_project_id' => 'O projeto informado não pertence à organização atual.',
                ]);
            }

            if ($delivery->parent_delivery_id) {
                $parent = self::query()
                    ->with('projectDemand:id,customer_id')
                    ->whereKey($delivery->parent_delivery_id)
                    ->where('tenant_id', $delivery->tenant_id)
                    ->where('sales_project_id', $delivery->sales_project_id)
                    ->whereNull('parent_delivery_id')
                    ->first();

                if (! $parent) {
                    throw ValidationException::withMessages([
                        'parent_delivery_id' => 'A distribuição não corresponde à entrega e ao projeto informados.',
                    ]);
                }

                $demandCustomerId = $parent->projectDemand?->customer_id;
                if ($demandCustomerId && (int) $delivery->customer_id !== (int) $demandCustomerId) {
                    throw ValidationException::withMessages([
                        'customer_id' => 'Esta demanda e especifica para outro cliente do projeto.',
                    ]);
                }
            }

            if ($delivery->project_demand_id) {
                $demand = $delivery->projectDemand;
                if ($demand) {
                    $delivery->product_id = $demand->product_id;
                }
            }
        });

        static::updating(function (ProductionDelivery $delivery): void {
            app(\App\Services\Planning\DistributionPlanningContext::class)->preserveOriginalContext($delivery);
        });

        // Calculate admin fee, cost price and net value before saving (BCMath)
        // Registros de recepção (sem cliente, sem parent) não calculam financeiro —
        // o cálculo ocorre nas distribuições filhas.
        static::saving(function ($delivery) {
            // The tenant trait fills this during `creating`, but Eloquent fires
            // `saving` first. Resolve it here before any tenant-scoped lookup.
            if (! $delivery->getAttribute('tenant_id')) {
                $tenantId = app(TenantResolver::class)->resolve();
                if (! $tenantId) {
                    throw ValidationException::withMessages([
                        'tenant_id' => 'Selecione uma organizacao antes de registrar a entrega.',
                    ]);
                }

                $delivery->setAttribute('tenant_id', $tenantId);
            }

            // Pula cálculo financeiro em registros de recepção pura
            if (is_null($delivery->customer_id) && is_null($delivery->parent_delivery_id)) {
                $requiresLimitValidation = ! $delivery->exists
                    || $delivery->isDirty(['sales_project_id', 'associate_id', 'product_id', 'quantity', 'status']);
                if ($requiresLimitValidation && ! in_array($delivery->status instanceof DeliveryStatus ? $delivery->status->value : $delivery->status, [
                    DeliveryStatus::CANCELLED->value,
                    DeliveryStatus::REJECTED->value,
                ], true)) {
                    $project = SalesProject::query()
                        ->where('tenant_id', $delivery->tenant_id)
                        ->findOrFail($delivery->sales_project_id);
                    $associate = Associate::query()
                        ->where('tenant_id', $delivery->tenant_id)
                        ->findOrFail($delivery->associate_id);

                    app(AssociateProjectLimitService::class)->assertContext($project, $associate);
                    app(AssociateProjectLimitService::class)->validateDelivery(
                        $project,
                        $associate,
                        (int) $delivery->product_id,
                        (float) $delivery->quantity,
                        $delivery->exists ? (int) $delivery->id : null,
                    );
                }

                $delivery->unit_price = 0;
                $delivery->cost_price_used = null;
                $delivery->admin_fee_amount = 0;
                $delivery->net_value = 0;
                $delivery->price_table_id = null;
                $delivery->price_source = null;

                return;
            }

            $requiresFinancialRecalculation = ! $delivery->exists
                || $delivery->isDirty(['quantity', 'unit_price', 'sales_project_id'])
                || $delivery->admin_fee_amount === null
                || $delivery->net_value === null;

            if ($requiresFinancialRecalculation && $delivery->unit_price && $delivery->quantity) {
                $qty = (string) $delivery->quantity;
                $price = (string) $delivery->unit_price;
                $grossValue = bcmul($qty, $price, 8);
                $project = SalesProject::query()
                    ->where('tenant_id', $delivery->tenant_id)
                    ->findOrFail($delivery->sales_project_id);
                $financial = app(ProjectFinancialCalculator::class)
                    ->calculate($project, $grossValue);
                $adminFeePercentage = (string) $financial['admin_fee_percentage_eff'];
                $delivery->admin_fee_percentage = $adminFeePercentage;
                $delivery->admin_fee_amount = $financial['total_fee'];
                $delivery->net_value = $financial['net'];

                // Calcula e persiste o cost_price_used (valor de repasse por unidade)
                if (! $delivery->cost_price_used || $delivery->isDirty(['quantity', 'unit_price', 'sales_project_id'])) {
                    $delivery->cost_price_used = bccomp($qty, '0', 8) > 0
                        ? bcdiv((string) $financial['net'], $qty, 8)
                        : $price;
                }
            }
        });

        static::deleting(function (ProductionDelivery $delivery): void {
            if ($delivery->parent_delivery_id !== null) {
                $reservedByAssociateReceipt = ! is_null($delivery->associate_receipt_id);
                if (! $reservedByAssociateReceipt && Schema::hasTable('associate_receipts')) {
                    $reservedByAssociateReceipt = AssociateReceipt::withoutGlobalScopes()
                        ->where('tenant_id', $delivery->tenant_id)
                        ->where('status', '!=', ReceiptStatus::CANCELLED->value)
                        ->where(function ($query) use ($delivery): void {
                            $query->whereJsonContains('delivery_ids', (int) $delivery->id)
                                ->orWhereJsonContains('delivery_ids', (string) $delivery->id);
                        })
                        ->exists();
                }
                if ($reservedByAssociateReceipt) {
                    throw ValidationException::withMessages([
                        'delivery' => 'Esta distribuição pertence a um comprovante do membro. Remova-a pelo fluxo de distribuições para recalcular e preservar o documento corretamente.',
                    ]);
                }

                $reservedByReceipt = ! is_null($delivery->billing_receipt_id);
                if (! $reservedByReceipt && Schema::hasTable('customer_billing_receipts')) {
                    $reservedByReceipt = CustomerBillingReceipt::withoutGlobalScopes()
                        ->where('tenant_id', $delivery->tenant_id)
                        ->where(function ($query) use ($delivery): void {
                            $query->whereJsonContains('delivery_ids', (int) $delivery->id)
                                ->orWhereJsonContains('delivery_ids', (string) $delivery->id);
                        })
                        ->exists();
                }
                if ($reservedByReceipt) {
                    throw ValidationException::withMessages([
                        'delivery' => 'Esta distribuição não pode ser excluída porque está reservada ou vinculada a um faturamento de cliente.',
                    ]);
                }

                return;
            }

            $hasActiveDistributions = ProductionDelivery::withoutGlobalScopes()
                ->where('tenant_id', $delivery->tenant_id)
                ->where('parent_delivery_id', $delivery->id)
                ->whereNull('deleted_at')
                ->exists();
            if ($hasActiveDistributions) {
                throw ValidationException::withMessages([
                    'delivery' => 'Esta entrega não pode ser excluída porque possui distribuições. Remova ou corrija os vínculos financeiros antes de excluir a entrega-pai.',
                ]);
            }
        });
    }

    /**
     * Calculate the gross value.
     */
    public function getGrossValueAttribute(): float
    {
        return $this->quantity * $this->unit_price;
    }

    public function exactGrossValue(): string
    {
        return (string) Decimal::of($this->quantity)->multipliedBy(Decimal::of($this->unit_price));
    }

    /**
     * Check if delivery is pending.
     */
    public function isPending(): bool
    {
        return $this->status === DeliveryStatus::PENDING;
    }

    /**
     * Check if delivery is approved.
     */
    public function isApproved(): bool
    {
        return $this->status === DeliveryStatus::APPROVED;
    }

    /**
     * Check if delivery is paid.
     */
    public function isPaid(): bool
    {
        return $this->paid === true;
    }

    /**
     * Check if can be paid.
     */
    public function canBePaid(): bool
    {
        return $this->isApproved() && ! $this->isPaid();
    }

    /**
     * Scope to get pending deliveries
     */
    public function scopePending($query)
    {
        return $query->where('status', DeliveryStatus::PENDING);
    }

    /**
     * Scope to get approved deliveries
     */
    public function scopeApproved($query)
    {
        return $query->where('status', DeliveryStatus::APPROVED);
    }

    /**
     * Scope to filter by associate
     */
    public function scopeForAssociate($query, int $associateId)
    {
        return $query->where('associate_id', $associateId);
    }

    /**
     * Scope to filter by date range
     */
    public function scopeDateRange($query, $startDate, $endDate)
    {
        return $query->whereBetween('delivery_date', [$startDate, $endDate]);
    }
}
