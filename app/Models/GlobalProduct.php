<?php

namespace App\Models;

use App\Support\BrazilianProductReference;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class GlobalProduct extends Model
{
    protected $fillable = [
        'name',
        'code',
        'category',
        'family',
        'description',
        'active',
        'icon_key',
        'default_ncm',
        'default_cest',
        'default_cfop',
        'default_fiscal_origin',
        'default_unit',
    ];

    protected function casts(): array
    {
        return [
            'active' => 'boolean',
            'default_fiscal_origin' => 'integer',
        ];
    }

    public function products(): HasMany
    {
        return $this->hasMany(Product::class);
    }

    /**
     * Batch-load active verified NCM/CEST rules from global_product_classifications.
     *
     * @param  iterable<int|string>  $globalProductIds
     * @return array<int, array<string, string>>
     */
    public static function activeVerifiedClassificationsFor(iterable $globalProductIds, ?string $date = null): array
    {
        $ids = collect($globalProductIds)
            ->map(fn ($id) => (int) $id)
            ->filter(fn (int $id) => $id > 0)
            ->unique()
            ->values()
            ->all();

        if ($ids === [] || ! Schema::hasTable('global_product_classifications')) {
            return [];
        }

        $targetDate = $date ?? now()->toDateString();

        $rows = DB::table('global_product_classifications')
            ->whereIn('global_product_id', $ids)
            ->where('status', 'verified')
            ->whereIn('scheme', ['NCM', 'CEST'])
            ->where('valid_from', '<=', $targetDate)
            ->where(fn ($query) => $query->whereNull('valid_until')->orWhere('valid_until', '>=', $targetDate))
            ->get(['global_product_id', 'scheme', 'code']);

        $result = [];
        $expectedLengths = ['NCM' => 8, 'CEST' => 7];

        foreach ($rows->groupBy('global_product_id') as $globalId => $group) {
            $codes = [];
            foreach ($expectedLengths as $scheme => $length) {
                $matches = $group->where('scheme', $scheme);
                $code = $matches->first()?->code;
                if ($matches->count() === 1 && is_string($code) && ctype_digit($code) && strlen($code) === $length) {
                    $codes[$scheme] = $code;
                }
            }
            if ($codes !== []) {
                $result[(int) $globalId] = $codes;
            }
        }

        return $result;
    }

    /**
     * Resolve default fiscal/unit suggestions for this catalog item with precedence:
     * verified global_product_classifications > global_products.default_* > BrazilianProductReference.
     *
     * @param  array<string, string>|null  $preloadedClassifications
     * @return array{ncm: ?string, cest: ?string, cfop: ?string, fiscal_origin: int, unit: ?string, source: ?string, label: ?string}
     */
    public function resolvedFiscalDefaults(?string $date = null, ?array $preloadedClassifications = null): array
    {
        $verified = $preloadedClassifications !== null
            ? $preloadedClassifications
            : (self::activeVerifiedClassificationsFor([$this->id], $date)[(int) $this->id] ?? []);

        $reference = BrazilianProductReference::suggestFiscalByName((string) $this->name);

        $verifiedNcm = $verified['NCM'] ?? null;
        $verifiedCest = $verified['CEST'] ?? null;

        $globalNcm = filled($this->default_ncm ?? null) ? (string) $this->default_ncm : null;
        $globalCest = filled($this->default_cest ?? null) ? (string) $this->default_cest : null;
        $globalCfop = filled($this->default_cfop ?? null) ? (string) $this->default_cfop : null;
        $globalOrigin = $this->default_fiscal_origin !== null ? (int) $this->default_fiscal_origin : null;
        $globalUnit = filled($this->default_unit ?? null) ? (string) $this->default_unit : null;

        $hasGlobalColumn = $globalNcm !== null
            || $globalCest !== null
            || $globalCfop !== null
            || $globalOrigin !== null
            || $globalUnit !== null;

        $source = match (true) {
            $verifiedNcm !== null || $verifiedCest !== null => 'classification',
            $hasGlobalColumn => 'global',
            $reference !== null => 'reference',
            default => null,
        };

        return [
            'ncm' => $verifiedNcm ?? $globalNcm ?? ($reference['ncm'] ?? null),
            'cest' => $verifiedCest ?? $globalCest ?? ($reference['cest'] ?? null),
            'cfop' => $globalCfop ?? ($reference['cfop'] ?? null),
            'fiscal_origin' => $globalOrigin ?? 0,
            'unit' => $globalUnit ?? ($reference['unit'] ?? null),
            'source' => $source,
            'label' => $reference['label'] ?? null,
        ];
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
