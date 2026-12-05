<?php

namespace App\Models;

use App\Enums\CustomerReceiptStatus;
use App\Services\ProjectReceiptNumberingService;
use App\Support\FinancialAmount;
use App\Traits\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Database\Eloquent\Relations\MorphOne;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Schema;

class CustomerBillingReceipt extends Model
{
    use BelongsToTenant;

    protected $fillable = [
        'tenant_id',
        'sales_project_id',
        'customer_id',
        'organization_id',
        'receipt_year',
        'receipt_number',
        'receipt_label',
        'tenant_receipt_year',
        'tenant_receipt_number',
        'project_receipt_year',
        'project_receipt_number',
        'issued_at',
        'from_date',
        'to_date',
        'notes',
        'report_annotations',
        'report_annotations_position',
        'delivery_ids',
        // Status do comprovante no fluxo financeiro
        'status',
        // Snapshot financeiro congelado
        'total_gross',
        'total_fees',
        'total_net',
        'fee_snapshot',
        // Dados do recebimento efetivo
        'paid_at',
        'paid_by',
        'payment_method',
        'bank_account_id',
        'document_number',
        'payment_notes',
        'amount_paid',
        'created_by',
        'operation_key',
    ];

    protected function casts(): array
    {
        return [
            'issued_at' => 'date',
            'from_date' => 'date',
            'to_date' => 'date',
            'receipt_year' => 'integer',
            'receipt_number' => 'integer',
            'tenant_receipt_year' => 'integer',
            'tenant_receipt_number' => 'integer',
            'project_receipt_year' => 'integer',
            'project_receipt_number' => 'integer',
            'delivery_ids' => 'array',
            'report_annotations' => 'array',
            'status' => CustomerReceiptStatus::class,
            'total_gross' => 'decimal:4',
            'total_fees' => 'decimal:4',
            'total_net' => 'decimal:4',
            'fee_snapshot' => 'array',
            'paid_at' => 'datetime',
            'amount_paid' => 'decimal:2',
        ];
    }

    // ── Relacionamentos ──────────────────────────────────────────────────────

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }

    public function project(): BelongsTo
    {
        return $this->belongsTo(SalesProject::class, 'sales_project_id');
    }

    public function projects(): BelongsToMany
    {
        return $this->belongsToMany(
            SalesProject::class,
            'customer_billing_receipt_projects',
            'customer_billing_receipt_id',
            'sales_project_id',
        )->withPivot('tenant_id')->withTimestamps();
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    public function organization(): BelongsTo
    {
        return $this->belongsTo(Organization::class);
    }

    public function paidByUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'paid_by');
    }

    public function createdByUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function bankAccount(): BelongsTo
    {
        return $this->belongsTo(BankAccount::class);
    }

    /**
     * Distribuições vinculadas a este comprovante (via billing_receipt_id).
     */
    public function billingDistributions(): HasMany
    {
        return $this->hasMany(ProductionDelivery::class, 'billing_receipt_id');
    }

    /**
     * Pagamentos parciais / histórico de recebimentos.
     */
    public function payments(): HasMany
    {
        return $this->hasMany(CustomerReceiptPayment::class, 'customer_billing_receipt_id')
            ->orderBy('payment_date');
    }

    public function documents(): MorphMany
    {
        return $this->morphMany(Document::class, 'documentable');
    }

    public function verificationIdentity(): MorphOne
    {
        $relation = $this->morphOne(FinancialDocumentIdentity::class, 'documentable');

        return Schema::hasColumn('financial_document_identities', 'revision')
            ? $relation->whereNull('invalidated_at')->latestOfMany('revision')
            : $relation;
    }

    public function authorizationRounds(): HasMany
    {
        return $this->hasMany(BillingAuthorization::class, 'customer_billing_receipt_id')
            ->orderByDesc('sequence');
    }

    public function currentAuthorization(): HasMany
    {
        return $this->hasMany(BillingAuthorization::class, 'customer_billing_receipt_id')
            ->where('active_marker', true)
            ->orderByDesc('sequence');
    }

    public function latestAuthorizationRound(): HasOne
    {
        return $this->hasOne(BillingAuthorization::class, 'customer_billing_receipt_id')->ofMany('sequence', 'max');
    }

    public function activeAuthorization(): HasOne
    {
        return $this->hasOne(BillingAuthorization::class, 'customer_billing_receipt_id')
            ->where('active_marker', true)->ofMany('sequence', 'max');
    }

    /**
     * Valor ainda não recebido (total_net - amount_paid).
     */
    public function getRemainingAmountAttribute(): float
    {
        return (float) $this->remainingAmountDecimal();
    }

    public function remainingAmountDecimal(): string
    {
        return FinancialAmount::remaining($this->total_net, $this->amount_paid);
    }

    /** @return list<int> */
    public function projectIds(): array
    {
        $ids = collect();

        if (Schema::hasTable('customer_billing_receipt_projects')) {
            $ids = $this->relationLoaded('projects')
                ? $this->projects->pluck('id')
                : $this->projects()->pluck('sales_projects.id');
        }

        if ($this->sales_project_id) {
            $ids->prepend((int) $this->sales_project_id);
        }

        return $ids->map(fn ($id): int => (int) $id)->filter()->unique()->values()->all();
    }

    /** @return Collection<int, SalesProject> */
    public function includedProjects(): Collection
    {
        return SalesProject::withoutGlobalScopes()
            ->where('tenant_id', $this->tenant_id)
            ->whereIn('id', $this->projectIds())
            ->orderBy('start_date')
            ->orderBy('id')
            ->get();
    }

    public function getProjectSummaryAttribute(): string
    {
        $projects = $this->includedProjects();

        return $projects->count() <= 1
            ? (string) ($projects->first()?->title ?? '— Avulso —')
            : $projects->first()->title.' + '.($projects->count() - 1).' projeto(s)';
    }

    // ── Helpers ──────────────────────────────────────────────────────────────

    /**
     * Gera o próximo número sequencial de comprovante para um tenant/ano.
     */
    public static function nextNumber(int $tenantId, int $year, SalesProject|int|null $project = null): int
    {
        if (is_int($project)) {
            $project = SalesProject::query()
                ->where('tenant_id', $tenantId)
                ->find($project);
        }

        return app(ProjectReceiptNumberingService::class)
            ->nextNumber(static::class, $tenantId, $year, $project);
    }

    /** @return array{receipt_year: int, receipt_number: int, receipt_label: string} */
    public static function numberingFor(SalesProject $project, mixed $issuedAt = null): array
    {
        return app(ProjectReceiptNumberingService::class)
            ->numberingFor(static::class, $project, 'COM-', $issuedAt);
    }

    /**
     * Número formatado: ex. "COM-0042/2026"
     */
    public function getFormattedNumberAttribute(): string
    {
        $project = $this->project;
        if ($project && $this->project_receipt_number && $this->tenant_receipt_number) {
            if (app(ProjectReceiptNumberingService::class)->usesProjectSequence($project)) {
                return app(ProjectReceiptNumberingService::class)->format(
                    $project,
                    (int) $this->project_receipt_number,
                    (int) $this->project_receipt_year,
                    'COM-',
                );
            }

            return app(ProjectReceiptNumberingService::class)->format(
                $project,
                (int) $this->tenant_receipt_number,
                (int) $this->tenant_receipt_year,
                'COM-',
            );
        }

        return filled($this->receipt_label)
            ? (string) $this->receipt_label
            : 'COM-'.str_pad($this->receipt_number, 4, '0', STR_PAD_LEFT).'/'.$this->receipt_year;
    }

    public function getTenantFormattedNumberAttribute(): string
    {
        return app(ProjectReceiptNumberingService::class)->formatTenant(
            (int) ($this->tenant_receipt_number ?: $this->receipt_number),
            (int) ($this->tenant_receipt_year ?: $this->receipt_year),
            'COM-',
        );
    }

    public function getProjectFormattedNumberAttribute(): string
    {
        if (! $this->project) {
            return (string) $this->receipt_label;
        }

        return app(ProjectReceiptNumberingService::class)->format(
            $this->project,
            (int) ($this->project_receipt_number ?: $this->receipt_number),
            (int) ($this->project_receipt_year ?: $this->receipt_year),
            'COM-',
        );
    }

    /**
     * Nome do destinatário (cliente ou organização).
     */
    public function getRecipientNameAttribute(): string
    {
        if ($this->organization_id && $this->organization) {
            return $this->organization->name;
        }
        if ($this->customer_id && $this->customer) {
            return $this->customer->name ?? '—';
        }

        return '—';
    }

    /**
     * Se o comprovante pode ser editado.
     */
    public function isEditable(): bool
    {
        return $this->status === null || $this->status->isEditable();
    }

    /**
     * Se o comprovante está congelado (emitido ou pago).
     */
    public function isLocked(): bool
    {
        return $this->status?->isLocked() ?? false;
    }

    /**
     * Linhas financeiras congeladas na emissao. Documentos e exportacoes nao
     * devem recalcular valores a partir das distribuicoes depois deste ponto.
     *
     * @return list<array<string, mixed>>
     */
    public function documentLines(): array
    {
        $lines = data_get($this->fee_snapshot, 'document_lines', []);

        return is_array($lines) ? array_values($lines) : [];
    }
}
