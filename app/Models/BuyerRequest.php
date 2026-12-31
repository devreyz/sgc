<?php

namespace App\Models;

use App\Traits\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Spatie\Activitylog\LogOptions;
use Spatie\Activitylog\Traits\LogsActivity;

class BuyerRequest extends Model
{
    use BelongsToTenant, LogsActivity, SoftDeletes;

    public const STATUS_OPEN = 'open';
    public const STATUS_PARTIALLY_FULFILLED = 'partially_fulfilled';
    public const STATUS_FULFILLED = 'fulfilled';
    public const STATUS_EXCEEDED = 'exceeded';
    public const STATUS_CANCELLED = 'cancelled';

    public const WORKFLOW_PENDING = 'pending';
    public const WORKFLOW_FORWARDED = 'forwarded';
    public const WORKFLOW_IN_PROGRESS = 'in_progress';
    public const WORKFLOW_COMPLETED = 'completed';
    public const WORKFLOW_CANCELLED = 'cancelled';

    protected $fillable = [
        'tenant_id',
        'sales_project_id',
        'organization_id',
        'customer_id',
        'created_by',
        'status',
        'workflow_status',
        'open_for_members',
        'opened_for_members_at',
        'assigned_to',
        'forwarded_by',
        'forwarded_at',
        'handled_notes',
        'cancelled_by',
        'cancelled_at',
        'cancellation_reason',
        'enforce_request_limits',
        'reference_date',
        'notes',
        'submitted_at',
    ];

    protected function casts(): array
    {
        return [
            'enforce_request_limits' => 'boolean',
            'open_for_members' => 'boolean',
            'opened_for_members_at' => 'datetime',
            'reference_date' => 'date',
            'submitted_at' => 'datetime',
            'forwarded_at' => 'datetime',
            'cancelled_at' => 'datetime',
        ];
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->logOnly(['sales_project_id', 'organization_id', 'customer_id', 'status', 'workflow_status', 'assigned_to', 'notes', 'handled_notes'])
            ->logOnlyDirty()
            ->dontSubmitEmptyLogs();
    }

    public function salesProject(): BelongsTo
    {
        return $this->belongsTo(SalesProject::class);
    }

    public function organization(): BelongsTo
    {
        return $this->belongsTo(Organization::class);
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function assignee(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assigned_to');
    }

    public function forwarder(): BelongsTo
    {
        return $this->belongsTo(User::class, 'forwarded_by');
    }

    public function items(): HasMany
    {
        return $this->hasMany(BuyerRequestItem::class);
    }

    public function allocations(): HasMany
    {
        return $this->hasMany(BuyerRequestAllocation::class);
    }

    public function cancelledBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'cancelled_by');
    }

    public function statusLabel(): string
    {
        return match ($this->status) {
            self::STATUS_PARTIALLY_FULFILLED => 'Parcialmente atendida',
            self::STATUS_FULFILLED => 'Atendida',
            self::STATUS_EXCEEDED => 'Excedida',
            self::STATUS_CANCELLED => 'Cancelada',
            default => 'Aberta',
        };
    }

    public function statusTone(): string
    {
        return match ($this->status) {
            self::STATUS_FULFILLED => 'success',
            self::STATUS_PARTIALLY_FULFILLED => 'warning',
            self::STATUS_EXCEEDED => 'danger',
            self::STATUS_CANCELLED => 'neutral',
            default => 'info',
        };
    }

    public function workflowLabel(): string
    {
        return match ($this->workflow_status ?: self::WORKFLOW_PENDING) {
            self::WORKFLOW_FORWARDED => 'Encaminhada ao registrador',
            self::WORKFLOW_IN_PROGRESS => 'Em atendimento',
            self::WORKFLOW_COMPLETED => 'Concluída',
            self::WORKFLOW_CANCELLED => 'Cancelada',
            default => 'Aguardando triagem',
        };
    }

    public function workflowTone(): string
    {
        return match ($this->workflow_status ?: self::WORKFLOW_PENDING) {
            self::WORKFLOW_FORWARDED => 'info',
            self::WORKFLOW_IN_PROGRESS => 'emerald',
            self::WORKFLOW_COMPLETED => 'success',
            self::WORKFLOW_CANCELLED => 'neutral',
            default => 'warning',
        };
    }
}
