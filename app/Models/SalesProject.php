<?php

namespace App\Models;

use App\Enums\DeliveryStatus;

use App\Enums\ProjectStatus;
use App\Services\ProjectReceiptNumberingService;
use App\Traits\BelongsToTenant;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Spatie\Activitylog\LogOptions;
use Spatie\Activitylog\Traits\LogsActivity;

class SalesProject extends Model
{
    public function beneficiaryGroups(): HasMany
    {
        return $this->hasMany(BeneficiaryGroup::class);
    }

    public function planningRuleSets(): HasMany
    {
        return $this->hasMany(PlanningRuleSet::class);
    }

    public function menus(): HasMany
    {
        return $this->hasMany(ProjectMenu::class);
    }

    use BelongsToTenant, HasFactory, LogsActivity, SoftDeletes;

    protected $fillable = [
        'title',
        'code',
        'type',
        'customer_id',
        'price_table_id',
        'contract_price_table_id',
        'start_date',
        'end_date',
        'member_payment_forecast_date',
        'member_payment_forecast_note',
        'reference_year',
        'receipt_numbering_scope',
        'receipt_project_reference',
        'receipt_number_format',
        'total_value',
        'admin_fee_percentage',
        'status',
        'contract_number',
        'process_number',
        'document_path',
        'notes',
        'created_by',
        'delivered_date',
        'payment_received_date',
        'received_amount',
        'admin_fee_collected',
        'associates_paid_amount',
        'payment_bank_account_id',
        'allow_any_product',
        'restrict_participants',
        'max_total_value_per_associate',
        'completion_notes',
        'associate_receipt_columns',
        'associate_receipt_table_scale',
        'associate_receipt_presentation',
        'delivery_report_preferences',
        'completed_at',
    ];

    protected function casts(): array
    {
        return [
            'status' => ProjectStatus::class,
            'start_date' => 'date',
            'end_date' => 'date',
            'member_payment_forecast_date' => 'date',
            'total_value' => 'decimal:2',
            'admin_fee_percentage' => 'decimal:2',
            'delivered_date' => 'date',
            'payment_received_date' => 'date',
            'received_amount' => 'decimal:2',
            'admin_fee_collected' => 'decimal:2',
            'associates_paid_amount' => 'decimal:2',
            'allow_any_product' => 'boolean',
            'restrict_participants' => 'boolean',
            'max_total_value_per_associate' => 'decimal:2',
            'associate_receipt_columns' => 'array',
            'associate_receipt_table_scale' => 'integer',
            'associate_receipt_presentation' => 'array',
            'delivery_report_preferences' => 'array',
            'completed_at' => 'datetime',
        ];
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->logOnly([
                'title',
                'code',
                'type',
                'status',
                'total_value',
                'admin_fee_percentage',
                'member_payment_forecast_date',
                'member_payment_forecast_note',
            ])
            ->logOnlyDirty()
            ->dontSubmitEmptyLogs();
    }

    /**
     * Get the primary customer for this project (backward compatibility).
     */
    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    public function priceTable(): BelongsTo
    {
        return $this->belongsTo(PriceTable::class);
    }

    public function contractPriceTable(): BelongsTo
    {
        return $this->belongsTo(PriceTable::class, 'contract_price_table_id');
    }

    /**
     * Organizations linked to this project (ex: Municipality, CONAB).
     */
    public function organizations(): BelongsToMany
    {
        return $this->belongsToMany(Organization::class, 'sales_project_organizations', 'sales_project_id', 'organization_id')
            ->withPivot('notes', 'enforce_request_limits')
            ->withTimestamps();
    }

    public function setReceiptNumberFormatAttribute(mixed $value): void
    {
        $service = app(ProjectReceiptNumberingService::class);
        $this->attributes['receipt_number_format'] = $service->validatedFormat($value)
            ?? (($this->attributes['receipt_numbering_scope'] ?? null) === ProjectReceiptNumberingService::PROJECT_YEAR
                ? ProjectReceiptNumberingService::DEFAULT_PROJECT_FORMAT
                : ProjectReceiptNumberingService::DEFAULT_TENANT_FORMAT);
    }

    public function setReceiptNumberingScopeAttribute(mixed $value): void
    {
        $this->attributes['receipt_numbering_scope'] = in_array($value, [
            ProjectReceiptNumberingService::TENANT_YEAR,
            ProjectReceiptNumberingService::PROJECT_YEAR,
        ], true) ? $value : ProjectReceiptNumberingService::TENANT_YEAR;
    }

    public function setReceiptProjectReferenceAttribute(mixed $value): void
    {
        $reference = preg_replace('/[^A-Za-z0-9._\-]/', '', trim((string) $value));
        $this->attributes['receipt_project_reference'] = $reference !== ''
            ? mb_substr($reference, 0, 30)
            : null;
    }

    public function driveFolderName(): string
    {
        $identifier = str_pad((string) $this->getKey(), 2, '0', STR_PAD_LEFT);
        $title = trim((string) $this->title);

        return $identifier.' - '.($title !== '' ? $title : 'Projeto');
    }

    public function buyerRequests(): HasMany
    {
        return $this->hasMany(BuyerRequest::class);
    }

    /**
     * Get all additional customers for this project (multi-customer pivot).
     */
    public function customers(): BelongsToMany
    {
        return $this->belongsToMany(
            Customer::class,
            'sales_project_customers',
            'sales_project_id',
            'customer_id'
        )->withPivot('notes')->withTimestamps();
    }

    /**
     * Get all customers (primary + additional) as a merged collection.
     */
    public function getAllCustomersAttribute()
    {
        $list = $this->customers;
        if ($this->customer && ! $list->contains('id', $this->customer_id)) {
            $list = $list->prepend($this->customer);
        }

        return $list;
    }

    /**
     * Get the allowed associates for this project (when restrict_participants = true).
     */
    public function projectAssociates(): HasMany
    {
        return $this->hasMany(ProjectAssociate::class);
    }

    /**
     * Get the associates (via pivot) allowed in this project.
     */
    public function associates(): BelongsToMany
    {
        return $this->belongsToMany(
            Associate::class,
            'project_associates',
            'sales_project_id',
            'associate_id'
        )->wherePivot('status', 'active')
            ->withPivot(['tenant_id', 'status', 'financial_limit', 'notes'])
            ->withTimestamps();
    }

    /**
     * Get the per-associate per-product quantity limits.
     */
    public function associateProductLimits(): HasMany
    {
        return $this->hasMany(ProjectAssociateProductLimit::class);
    }

    /**
     * Get the flexible fees for this project.
     */
    public function fees(): HasMany
    {
        return $this->hasMany(ProjectFee::class);
    }

    /**
     * Taxas de faturamento ao cliente — separadas das taxas do associado (project_fees).
     */
    public function customerFees(): HasMany
    {
        return $this->hasMany(CustomerProjectFee::class);
    }

    /**
     * Check if an associate is allowed to deliver in this project.
     */
    public function isAssociateAllowed(int $associateId): bool
    {
        if (! $this->restrict_participants) {
            return true;
        }

        return $this->projectAssociates()
            ->where('associate_id', $associateId)
            ->where('status', 'active')
            ->exists();
    }

    /** Get the official value consumed by an associate from approved distributions. */
    public function getAssociateTotalValue(int $associateId): float
    {
        return (float) $this->deliveries()
            ->where('associate_id', $associateId)
            ->whereNotNull('parent_delivery_id')
            ->where('status', DeliveryStatus::APPROVED->value)
            ->sum('gross_value');
    }

    /**
     * Get the total quantity already delivered by an associate for a product in this project.
     */
    public function getAssociateProductQuantity(int $associateId, int $productId): float
    {
        return (float) $this->deliveries()
            ->where('associate_id', $associateId)
            ->where('product_id', $productId)
            ->whereNull('parent_delivery_id') // recepções
            ->whereNotIn('status', ['cancelled', 'rejected'])
            ->sum('quantity');
    }

    /**
     * Get the demands (product goals) for this project.
     */
    public function demands(): HasMany
    {
        return $this->hasMany(ProjectDemand::class);
    }

    /**
     * Get the production deliveries for this project.
     */
    public function deliveries(): HasMany
    {
        return $this->hasMany(ProductionDelivery::class);
    }

    public function approvedDistributions(): HasMany
    {
        return $this->deliveries()->whereNotNull('parent_delivery_id')->where('status', DeliveryStatus::APPROVED->value);
    }

    public function deliveryConferenceSheets(): HasMany
    {
        return $this->hasMany(DeliveryConferenceSheet::class);
    }

    /**
     * Get the expenses related to this project.
     */
    public function expenses(): MorphMany
    {
        return $this->morphMany(Expense::class, 'expenseable');
    }

    /**
     * Get the revenues from this project.
     */
    public function revenues(): MorphMany
    {
        return $this->morphMany(Revenue::class, 'revenueable');
    }

    /**
     * Get the documents for this project.
     */
    public function documents(): MorphMany
    {
        return $this->morphMany(Document::class, 'documentable');
    }

    /**
     * Get the user who created this project.
     */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /**
     * Get the bank account for project payments.
     */
    public function paymentBankAccount(): BelongsTo
    {
        return $this->belongsTo(BankAccount::class, 'payment_bank_account_id');
    }

    /**
     * Get the project payments (client and associate payments).
     */
    public function payments(): HasMany
    {
        return $this->hasMany(ProjectPayment::class);
    }

    /**
     * Get only associate payments for this project.
     */
    public function associatePayments(): HasMany
    {
        return $this->hasMany(ProjectPayment::class)->where('type', 'associate_payment');
    }

    /**
     * Get associate receipts for this project.
     */
    public function associateReceipts(): HasMany
    {
        return $this->hasMany(AssociateReceipt::class, 'sales_project_id');
    }

    /**
     * Get customer billing receipts for this project.
     */
    public function customerBillingReceipts(): HasMany
    {
        return $this->hasMany(CustomerBillingReceipt::class, 'sales_project_id');
    }

    /** Cobranças em que este projeto participa, inclusive como projeto secundário. */
    public function mixedCustomerBillingReceipts(): BelongsToMany
    {
        return $this->belongsToMany(
            CustomerBillingReceipt::class,
            'customer_billing_receipt_projects',
            'sales_project_id',
            'customer_billing_receipt_id',
        )->withPivot('tenant_id')->withTimestamps();
    }

    public function fiscalProfiles(): HasMany
    {
        return $this->hasMany(FiscalProfile::class);
    }

    /**
     * Get the cash movements related to this project.
     */
    public function cashMovements(): MorphMany
    {
        return $this->morphMany(CashMovement::class, 'reference');
    }

    /**
     * Calculate the total delivered value.
     * Exclui registros de recepção pura (sem cliente e sem parent) para evitar double-counting.
     */
    public function getTotalDeliveredValueAttribute(): float
    {
        // Sum from distributions only: gross_value = qty × customer sale_price
        return $this->approvedDistributions()->sum('gross_value');
    }

    /**
     * Calculate the total admin fees collected.
     * Exclui registros de recepção pura.
     */
    public function getTotalAdminFeesAttribute(): float
    {
        // Sum from distributions only
        return $this->approvedDistributions()->sum('admin_fee_amount');
    }

    /**
     * Calculate the progress percentage.
     */
    public function getProgressPercentageAttribute(): float
    {
        $totalTarget = $this->getAttribute('project_target_quantity') ?? $this->demands()->sum('target_quantity');
        $totalDelivered = $this->getAttribute('project_distributed_quantity') ?? $this->approvedDistributions()->sum('quantity');

        if ($totalTarget <= 0) {
            return 0;
        }

        return min(100, ($totalDelivered / $totalTarget) * 100);
    }

    /**
     * Check if project is active.
     */
    public function isActive(): bool
    {
        return $this->status === ProjectStatus::ACTIVE;
    }

    /**
     * Calculate the total value to pay associates.
     * Exclui registros de recepção pura.
     */
    public function getTotalAssociatesPaymentAttribute(): float
    {
        // Sum from distributions: net_value on distributions = what associate receives
        return $this->approvedDistributions()->sum('net_value');
    }

    /**
     * Calculate pending associate payments.
     */
    public function getPendingAssociatesPaymentAttribute(): float
    {
        $totalToPay = $this->total_associates_payment;
        $totalPaid = $this->associates_paid_amount ?? 0;

        return max(0, $totalToPay - $totalPaid);
    }

    /**
     * Get available admin fee in cash (not yet transferred).
     */
    public function getAvailableAdminFeeAttribute(): float
    {
        $totalFees = $this->total_admin_fees;
        $collected = $this->admin_fee_collected ?? 0;

        return max(0, $totalFees - $collected);
    }

    /**
     * Check if all deliveries are approved.
     */
    public function allDeliveriesApproved(): bool
    {
        $totalDeliveries = $this->deliveries()->count();
        if ($totalDeliveries === 0) {
            return false;
        }

        $approvedDeliveries = $this->deliveries()->where('status', 'approved')->count();

        return $totalDeliveries === $approvedDeliveries;
    }

    /**
     * Check if can close deliveries (encerrar recebimento de novas entregas).
     */
    public function canCloseDeliveries(): bool
    {
        return $this->status === ProjectStatus::ACTIVE;
    }

    /**
     * Check if can complete project.
     */
    public function canComplete(): bool
    {
        return in_array($this->status, [ProjectStatus::ACTIVE, ProjectStatus::DELIVERIES_CLOSED]);
    }

    /**
     * Check if all deliveries are paid.
     */
    public function allDeliveriesPaid(): bool
    {
        $totalApproved = $this->deliveries()->where('status', 'approved')->count();
        if ($totalApproved === 0) {
            return false;
        }

        $totalPaid = $this->deliveries()->where('paid', true)->count();

        return $totalApproved === $totalPaid;
    }

    /**
     * Scope to get active projects
     */
    public function scopeActive($query)
    {
        return $query->where('status', ProjectStatus::ACTIVE);
    }

    /**
     * Scope to filter by type
     */
    public function scopeOfType($query, string|\BackedEnum $type)
    {
        return $query->where('type', $type instanceof \BackedEnum ? $type->value : $type);
    }

    public function getTypeLabelAttribute(): string
    {
        return SalesProjectType::labelFor($this->type, $this->tenant_id);
    }

    public function getTypeColorAttribute(): string
    {
        return SalesProjectType::colorFor($this->type, $this->tenant_id);
    }

    /**
     * Scope to filter by year
     */
    public function scopeOfYear($query, int $year)
    {
        return $query->where('reference_year', $year);
    }
}
