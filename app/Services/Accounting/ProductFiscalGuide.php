<?php

namespace App\Services\Accounting;

use App\Support\BrazilianProductReference;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

final class ProductFiscalGuide
{
    public const STATES = 'AC,AL,AP,AM,BA,CE,DF,ES,GO,MA,MT,MS,MG,PA,PB,PR,PE,PI,RJ,RN,RS,RO,RR,SC,SP,SE,TO';

    public const CONTEXT = [
        'cfop' => ['required', 'string', 'regex:/^[56][0-9]{3}$/'],
        'crt' => 'required|string|in:1,2,3,4',
        'origin_uf' => 'required|in:'.self::STATES,
        'destination_uf' => 'required|in:'.self::STATES,
    ];

    /** Read-only hints for an external issuer. Never change the billing snapshot. */
    public function lines(int $tenantId, array $lines, string $date, array $context = []): array
    {
        $selectColumns = ['p.id', 'p.sku', 'p.unit', 'p.ncm', 'g.id as catalog_id', 'g.code as catalog_code'];
        $optionalColumns = ['cest', 'cfop', 'gtin', 'fiscal_origin', 'unit_taxable'];
        $hasOptional = [];
        foreach ($optionalColumns as $col) {
            $hasOptional[$col] = Schema::hasColumn('products', $col);
            if ($hasOptional[$col]) {
                $selectColumns[] = "p.{$col}";
            }
        }

        $products = DB::table('products as p')
            ->leftJoin('global_products as g', fn ($join) => $join->on('p.global_product_id', '=', 'g.id')->where('g.active', true))
            ->where('p.tenant_id', $tenantId)->whereNull('p.deleted_at')
            ->whereIn('p.id', collect($lines)->pluck('product.id')->filter())
            ->get($selectColumns)->keyBy('id');
        $references = DB::table('global_product_classifications')
            ->whereIn('global_product_id', $products->pluck('catalog_id')->filter())
            ->where('status', 'verified')->where('valid_from', '<=', $date)
            ->where(fn ($q) => $q->whereNull('valid_until')->orWhere('valid_until', '>=', $date))
            ->get()->groupBy('global_product_id');

        return collect($lines)->map(function ($line) use ($products, $references, $context, $hasOptional) {
            $item = $products->get(data_get($line, 'product.id'));
            $issues = [];
            $unit = data_get($line, 'product.unit');
            if (! $item || ! $unit || $unit !== $item->unit) {
                $issues[] = 'Confira o cadastro local e a unidade do faturamento.';
                $item = null;
            } elseif (! $item->catalog_id) {
                $issues[] = 'Sem vínculo global ativo.';
            }
            $rules = $references->get($item?->catalog_id, collect());
            $codes = [];
            $sources = [];
            foreach (['NCM' => 8, 'CEST' => 7] as $scheme => $length) {
                $set = $rules->where('scheme', $scheme);
                $value = $set->first()?->code;
                if ($set->count() === 1 && ctype_digit((string) $value) && strlen($value) === $length) {
                    $codes[$scheme] = $value;
                    $sources[$scheme] = $set->first()->source_reference;
                } elseif ($set->isNotEmpty()) {
                    $issues[] = "$scheme global inválido ou ambíguo.";
                }
            }
            $candidates = collect([data_get($line, 'product.ncm'), $item?->ncm, $codes['NCM'] ?? null])
                ->filter(fn ($ncm) => filled($ncm))->map(fn ($ncm) => str_replace('.', '', trim($ncm)))->uniqueStrict();
            $ncm = $candidates->count() === 1 && preg_match('/^[0-9]{8}$/D', $candidates->first()) ? $candidates->first() : null;
            if (! $ncm || (! isset($codes['NCM']) && $rules->where('scheme', 'NCM')->isNotEmpty())) {
                $ncm = null;
                $issues[] = 'NCM ausente, inválido ou divergente.';
            } elseif (! isset($codes['NCM'])) {
                $issues[] = 'NCM local ou histórico sem confirmação global vigente.';
            }
            $matches = $rules->where('scheme', 'IBS_CBS')->filter(function ($rule) use ($context, $ncm) {
                if (! $ncm || $rule->reference_ncm !== $ncm) return false;
                foreach (array_keys(self::CONTEXT) as $key) {
                    if (empty($context[$key]) || $rule->$key !== $context[$key]) return false;
                }
                return true;
            });
            $rtc = $matches->count() === 1 && isset($codes['NCM']) ? $matches->first() : null;
            if ($rtc) {
                $sources['IBS_CBS'] = $rtc->source_reference;
            } else {
                $issues[] = 'Confira CST e cClassTrib para esta operação.';
            }
            if (blank($item?->sku) || mb_strlen($item->sku) > 60) $issues[] = 'Confira o código interno do emissor.';

            $gtin = ($item && $hasOptional['gtin']) ? BrazilianProductReference::normalizeGtin($item->gtin ?? null) : null;
            if ($gtin !== null && ! BrazilianProductReference::isValidGtin($gtin)) {
                $issues[] = 'GTIN/EAN local inválido para NF-e (dígito verificador GS1).';
            }
            $uTrib = ($item && $hasOptional['unit_taxable'] && filled($item->unit_taxable ?? null))
                ? trim((string) $item->unit_taxable)
                : $unit;
            if ($uTrib !== null && mb_strlen((string) $uTrib) > 6) {
                $issues[] = 'Unidade tributável (uTrib) excede o limite de 6 caracteres da NF-e.';
            }
            $cfopDefault = ($item && $hasOptional['cfop'] && filled($item->cfop ?? null)) ? (string) $item->cfop : null;
            $origin = ($item && $hasOptional['fiscal_origin'] && $item->fiscal_origin !== null) ? (int) $item->fiscal_origin : null;

            return [
                'cProd' => $item?->sku, 'catalog_code' => $item?->catalog_code,
                'xProd' => data_get($line, 'product.name'), 'uCom' => $unit,
                'uTrib' => $uTrib, 'cEAN' => $gtin ?? 'SEM GTIN',
                'orig' => $origin, 'cfop_default' => $cfopDefault,
                'qCom' => data_get($line, 'quantity'), 'vUnCom' => data_get($line, 'unit_price'),
                'gross' => data_get($line, 'gross'), 'NCM' => $ncm, 'CEST' => $ncm && isset($codes['NCM']) ? ($codes['CEST'] ?? null) : null,
                'CST_IBS_CBS' => $rtc?->ibs_cbs_cst, 'cClassTrib' => $rtc?->code,
                'sources' => $sources, 'review' => $issues,
            ];
        })->values()->all();
    }
}
