<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class GlobalProduct extends Model
{
    protected $fillable = ['name', 'code', 'category', 'family', 'description', 'active', 'icon_key'];

    public function products(): HasMany
    {
        return $this->hasMany(Product::class);
    }

    public function scopeSearch(Builder $query, string $term): Builder
    {
        return $query->where(function (Builder $query) use ($term) {
            $pattern = '%'.$term.'%';
            $query->where('name', 'like', $pattern)->orWhere('code', 'like', $pattern)
                ->orWhereExists(function ($aliases) use ($pattern) {
                    $aliases->selectRaw('1')->from('global_product_aliases')
                        ->whereColumn('global_product_aliases.global_product_id', 'global_products.id')
                        ->where('global_product_aliases.name', 'like', $pattern);
                });
        });
    }
}
