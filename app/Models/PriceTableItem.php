<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;
use Spatie\Activitylog\LogOptions;
use Spatie\Activitylog\Traits\LogsActivity;

class PriceTableItem extends Model
{
    use LogsActivity, SoftDeletes;

    protected static function booted(): void
    {
        $guard = function (self $item) {
            $table = PriceTable::query()->findOrFail($item->price_table_id);
            $table->assertEditable();
            if ($item->exists && $item->isDirty('price_table_id')) {
                PriceTable::query()->findOrFail($item->getOriginal('price_table_id'))->assertEditable();
            }
        };
        static::saving(function (self $item) use ($guard) {
            $guard($item);
            $table = PriceTable::query()->findOrFail($item->price_table_id);
            $product = Product::where('tenant_id', $table->tenant_id)->findOrFail($item->product_id);
            if ($item->unit_snapshot !== null && $item->unit_snapshot !== $product->unit) {
                throw \Illuminate\Validation\ValidationException::withMessages(['product_id' => 'A unidade do produto mudou. Remova o item e cadastre o preço na unidade atual.']);
            }
            $item->unit_snapshot = $product->unit;
        });
        static::deleting($guard);
        static::restoring($guard);
    }

    protected $fillable = [
        'price_table_id',
        'product_id',
        'sale_price',
        'cost_price',
        'active',
        'notes',
        'unit_snapshot',
    ];

    protected function casts(): array
    {
        return [
            'sale_price'  => 'decimal:4',
            'cost_price'  => 'decimal:4',
            'active'      => 'boolean',
        ];
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()->useLogName('price_tables')
            ->logOnly(['price_table_id', 'product_id', 'sale_price', 'cost_price', 'active', 'notes', 'deleted_at'])
            ->logOnlyDirty()->dontSubmitEmptyLogs();
    }

    public function priceTable(): BelongsTo
    {
        return $this->belongsTo(PriceTable::class);
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }
}
