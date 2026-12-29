<?php

namespace App\Models;

use App\Traits\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;
use Spatie\Activitylog\LogOptions;
use Spatie\Activitylog\Traits\LogsActivity;

class PriceTable extends Model
{
    use BelongsToTenant, SoftDeletes, LogsActivity;

    protected $fillable = [
        'tenant_id',
        'name',
        'code',
        'year',
        'valid_from',
        'valid_until',
        'notes',
        'active',
        'is_pdv_default',
        'created_by',
        'predecessor_id',
        'published_at',
        'superseded_at',
    ];

    protected function casts(): array
    {
        return [
            'valid_from'  => 'date',
            'valid_until' => 'date',
            'active'      => 'boolean',
            'is_pdv_default' => 'boolean',
            'year'        => 'integer',
            'published_at' => 'datetime',
            'superseded_at' => 'datetime',
        ];
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->logOnly(['name', 'code', 'year', 'active'])
            ->logOnlyDirty()
            ->dontSubmitEmptyLogs();
    }

    /**
     * Itens (produto × preço) desta tabela.
     */
    public function items(): HasMany
    {
        return $this->hasMany(PriceTableItem::class);
    }

    /**
     * Clientes que usam esta tabela como padrão.
     */
    public function clients(): HasMany
    {
        return $this->hasMany(Customer::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function duplicateForEditing(int $userId): self
    {
        return DB::transaction(function () use ($userId) {
            $source = static::query()->where('tenant_id', $this->tenant_id)->lockForUpdate()->findOrFail($this->id);
            $copy = static::create([
                'tenant_id' => $source->tenant_id,
                'name' => mb_substr($source->name, 0, 247).' — cópia',
                'year' => $source->year,
                'valid_from' => $source->valid_from,
                'valid_until' => $source->valid_until,
                'notes' => $source->notes,
                'active' => false,
                'is_pdv_default' => false,
                'created_by' => $userId,
            ]);

            $source->items()->chunkById(200, function ($items) use ($copy) {
                $copy->items()->createMany($items->map(fn (PriceTableItem $item) => $item->only([
                    'product_id', 'sale_price', 'cost_price', 'notes', 'unit_snapshot',
                ]))->all());
            });

            return $copy;
        });
    }

    public function revisionForEditing(int $userId): self
    {
        if (! $this->published_at || $this->superseded_at) {
            throw ValidationException::withMessages(['table' => 'Selecione uma tabela publicada e não substituída.']);
        }
        return DB::transaction(function () use ($userId) {
            $copy = $this->duplicateForEditing($userId);
            $copy->update(['predecessor_id' => $this->id, 'valid_from' => today(), 'valid_until' => null]);
            return $copy;
        });
    }

    public function isLockedByContract(): bool
    {
        if (! $this->exists || ! Schema::hasTable('sales_projects')) {
            return false;
        }

        return DB::table('sales_projects')
            ->where('tenant_id', $this->tenant_id)
            ->where('contract_price_table_id', $this->id)
            ->whereNull('deleted_at')
            ->exists();
    }

    public function isEditable(): bool
    {
        return ! $this->superseded_at && ! $this->isLockedByContract();
    }

    public function editLockReason(): ?string
    {
        if ($this->superseded_at) {
            return 'Tabela substituída por uma revisão mais recente (somente leitura).';
        }

        if ($this->isLockedByContract()) {
            return 'Tabela fixada em contrato não pode ser alterada diretamente. Duplique-a para criar uma nova tabela.';
        }

        return null;
    }

    public function assertEditable(): void
    {
        if ($reason = $this->editLockReason()) {
            throw ValidationException::withMessages(['table' => $reason]);
        }
    }

    public function assertDeletable(): void
    {
        if ($this->published_at) {
            throw ValidationException::withMessages(['table' => 'Tabela publicada não pode ser excluída.']);
        }
    }

    public function scopeActive($query)
    {
        return $query->where('active', true);
    }

    public function scopeEffectiveOn($query, string $date)
    {
        return $query->active()
            ->where(fn ($query) => $query->whereNull('valid_from')->orWhere('valid_from', '<=', $date))
            ->where(fn ($query) => $query->whereNull('valid_until')->orWhere('valid_until', '>=', $date));
    }

    public function isEffectiveOn(string $date): bool
    {
        return $this->active && (! $this->valid_from || $this->valid_from->toDateString() <= $date)
            && (! $this->valid_until || $this->valid_until->toDateString() >= $date);
    }

    protected static function booted(): void
    {
        static::updating(function (self $table) {
            if (($table->getOriginal('superseded_at') || $table->isLockedByContract())
                && $table->isDirty(['name', 'code', 'year', 'valid_from', 'valid_until', 'predecessor_id', 'published_at', 'active', 'superseded_at'])) {
                throw ValidationException::withMessages(['table' => $table->editLockReason() ?? 'Tabela em modo somente leitura.']);
            }
            if ($table->getOriginal('published_at') && $table->isDirty(['predecessor_id', 'published_at', 'superseded_at'])) {
                throw ValidationException::withMessages(['table' => 'Os dados de publicação da tabela não podem ser alterados diretamente.']);
            }
            if ($table->getOriginal('is_pdv_default') && ! $table->active) {
                throw new \LogicException('Defina outra tabela como padrão do PDV antes de desativar esta.');
            }
        });

        static::deleting(function (self $table) {
            $table->assertDeletable();
            if ($table->is_pdv_default) {
                throw new \LogicException('Defina outra tabela como padrão do PDV antes de excluir esta.');
            }
        });
    }

    /** Define a única tabela padrão do PDV para esta organização. */
    public static function setPdvDefault(int $tenantId, int $priceTableId): void
    {
        DB::transaction(function () use ($tenantId, $priceTableId) {
            Tenant::query()->lockForUpdate()->findOrFail($tenantId);
            $table = static::query()->where('tenant_id', $tenantId)->where('active', true)->lockForUpdate()->findOrFail($priceTableId);
            static::query()->where('tenant_id', $tenantId)->update(['is_pdv_default' => false]);
            $table->update(['is_pdv_default' => true]);
        });
    }

    /**
     * Retorna o preço de venda para um produto nesta tabela, ou null se não cadastrado.
     */
    public function priceFor(int $productId, ?string $date = null): ?string
    {
        $product = Product::where('tenant_id', $this->tenant_id)->find($productId);
        if (! $product) return null;
        $resolved = app(\App\Services\PricingService::class)->resolveTablePrice($product, $this, $date);
        return $resolved['source'] === 'unpriced' ? null : $resolved['sale_price'];
    }
}
