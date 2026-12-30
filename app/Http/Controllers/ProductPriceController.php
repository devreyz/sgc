<?php

namespace App\Http\Controllers;

use App\Enums\ProductType;
use App\Models\GlobalProduct;
use App\Models\PriceTable;
use App\Models\Product;
use App\Models\Tenant;
use App\Support\BrazilianProductReference;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\Rule;
use Maatwebsite\Excel\Concerns\FromArray;
use Maatwebsite\Excel\Concerns\WithColumnFormatting;
use Maatwebsite\Excel\Concerns\WithColumnWidths;
use Maatwebsite\Excel\Concerns\WithCustomValueBinder;
use Maatwebsite\Excel\Concerns\WithStrictNullComparison;
use Maatwebsite\Excel\Facades\Excel;
use PhpOffice\PhpSpreadsheet\Cell\Cell;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Cell\DefaultValueBinder;

class ProductPriceController extends Controller
{
    public function index(Request $request, Tenant $tenant)
    {
        abort_unless(Gate::allows('viewAny', PriceTable::class) || Gate::allows('viewAny', Product::class), 403);
        $search = trim($request->string('q')->toString());
        $typeFilter = trim($request->string('type')->toString());
        $statusFilter = trim($request->string('status')->toString());
        $fiscalFilter = trim($request->string('fiscal')->toString());
        $regions = BrazilianProductReference::regions();
        $defaultRegion = BrazilianProductReference::regionForState($tenant->state ?? null);
        $region = array_key_exists($request->string('region')->toString(), $regions)
            ? $request->string('region')->toString()
            : $defaultRegion;
        $activeTab = in_array($request->string('tab')->toString(), ['products', 'tables', 'analytics'], true)
            ? $request->string('tab')->toString()
            : (Gate::allows('viewAny', Product::class) ? 'products' : 'tables');

        $products = Gate::allows('viewAny', Product::class)
            ? Product::where('tenant_id', $tenant->id)
                ->with('globalProduct')
                ->when($search !== '', fn ($query) => $query->where(function ($sub) use ($search) {
                    $sub->where('name', 'like', '%'.$search.'%')
                        ->orWhere('sku', 'like', '%'.$search.'%')
                        ->orWhere('ncm', 'like', '%'.$search.'%');
                }))
                ->when($typeFilter !== '', fn ($query) => $query->where('type', $typeFilter))
                ->when($statusFilter === 'active', fn ($query) => $query->where('status', true))
                ->when($statusFilter === 'inactive', fn ($query) => $query->where('status', false))
                ->when($fiscalFilter === 'with_ncm', fn ($query) => $query->whereNotNull('ncm')->where('ncm', '!=', ''))
                ->when($fiscalFilter === 'missing_ncm', fn ($query) => $query->where(fn ($sub) => $sub->whereNull('ncm')->orWhere('ncm', '')))
                ->orderBy('name')
                ->paginate(24, pageName: 'products')
                ->withQueryString()
            : null;

        $hasItemActive = Schema::hasColumn('price_table_items', 'active');
        $tables = Gate::allows('viewAny', PriceTable::class)
            ? PriceTable::where('tenant_id', $tenant->id)
                ->withCount('items')
                ->when($hasItemActive, fn ($q) => $q->withCount(['items as active_items_count' => fn ($sub) => $sub->where('active', true)]))
                ->latest()
                ->paginate(20, pageName: 'tables')
                ->withQueryString()
            : null;

        $allProducts = Gate::allows('viewAny', Product::class)
            ? Product::where('tenant_id', $tenant->id)->get(['id', 'name', 'unit', 'type', 'status', 'ncm', 'global_product_id'])
            : collect();

        $seasonalityRows = $allProducts
            ->where('status', true)
            ->map(function (Product $p) use ($region) {
                $season = BrazilianProductReference::seasonalityForProduct($p->name, $region);

                return $season ? ['product' => $p, 'season' => $season] : null;
            })
            ->filter()
            ->values();

        $stats = [
            'total_products' => $allProducts->count(),
            'active_products' => $allProducts->where('status', true)->count(),
            'with_ncm' => $allProducts->filter(fn ($p) => filled($p->ncm))->count(),
            'ncm_coverage' => $allProducts->count() > 0
                ? round(($allProducts->filter(fn ($p) => filled($p->ncm))->count() / $allProducts->count()) * 100, 1)
                : 0,
            'linked_catalog' => $allProducts->whereNotNull('global_product_id')->count(),
            'tables_count' => $tables?->total() ?? 0,
            'in_season_now' => $seasonalityRows->filter(fn ($r) => $r['season']['current_status'] === 'high')->count(),
            'off_season_now' => $seasonalityRows->filter(fn ($r) => $r['season']['current_status'] === 'low')->count(),
        ];

        $typeBreakdown = collect(ProductType::cases())->map(function (ProductType $type) use ($allProducts) {
            return [
                'key' => $type->value,
                'label' => $type->label(),
                'count' => $allProducts->filter(fn ($p) => ($p->type?->value ?? $p->type) === $type->value)->count(),
            ];
        })->filter(fn ($row) => $row['count'] > 0)->values();

        $activeProductsCount = max(0, (int) ($stats['active_products'] ?? 0));
        $tableComparison = $tables
            ? collect($tables->items())->map(function (PriceTable $t) use ($hasItemActive, $activeProductsCount, $tenant) {
                $totalItems = (int) ($t->items_count ?? 0);
                $activeItems = $hasItemActive ? (int) ($t->active_items_count ?? 0) : $totalItems;
                $inactiveItems = max(0, $totalItems - $activeItems);

                return [
                    'id' => $t->id,
                    'name' => $t->name,
                    'items_count' => $totalItems,
                    'active_items_count' => $activeItems,
                    'inactive_items_count' => $inactiveItems,
                    'coverage_pct' => $activeProductsCount > 0
                        ? round(min(100, ($activeItems / $activeProductsCount) * 100), 1)
                        : 0,
                    'active' => (bool) $t->active,
                    'is_default' => (int) $tenant->default_price_table_id === (int) $t->id,
                ];
            })->values()
            : collect();

        $catalogId = old('price_editor') === 'new-product'
            ? (int) old('global_product_id')
            : $request->integer('catalog_product');
        $selectedProduct = $catalogId ? GlobalProduct::where('active', true)->find($catalogId) : null;

        return view('product-prices.index', compact(
            'tenant',
            'products',
            'tables',
            'search',
            'typeFilter',
            'statusFilter',
            'fiscalFilter',
            'region',
            'regions',
            'activeTab',
            'stats',
            'typeBreakdown',
            'tableComparison',
            'seasonalityRows',
            'selectedProduct'
        ));
    }

    public function searchCatalog(Request $request, Tenant $tenant)
    {
        Gate::authorize('create', Product::class);
        $term = trim($request->validate(['q' => 'required|string|max:255'])['q']);
        $entries = GlobalProduct::where('active', true)->search($term)
            ->orderByRaw('case when name = ? then 0 when name like ? then 1 else 2 end', [$term, $term.'%'])
            ->orderBy('name')->orderBy('id')->limit(10)->get();
        $classifications = GlobalProduct::activeVerifiedClassificationsFor($entries->pluck('id'));

        $items = $entries->map(function (GlobalProduct $entry) use ($classifications) {
            $iconKey = \App\Support\CampoProductIcons::resolve($entry->icon_key);
            $fiscal = $entry->resolvedFiscalDefaults(null, $classifications[$entry->id] ?? []);

            return [
                'id' => $entry->id,
                'name' => $entry->name,
                'code' => $entry->code,
                'category' => $entry->category,
                'icon' => $iconKey,
                'icon_url' => \App\Support\CampoProductIcons::url($entry->icon_key, \App\Support\CampoProductIcons::byName($entry->name)),
                'suggested_ncm' => $fiscal['ncm'],
                'suggested_cest' => $fiscal['cest'],
                'suggested_cfop' => $fiscal['cfop'],
                'suggested_fiscal_origin' => $fiscal['fiscal_origin'],
                'suggested_unit' => $fiscal['unit'],
                'fiscal_source' => $fiscal['source'],
                'fiscal_label' => $fiscal['label'],
            ];
        });

        return response()->json($items)->header('Cache-Control', 'private, no-store');
    }

    public function catalog(Request $request, Tenant $tenant)
    {
        // Older route caches expose only the catalog URL during a deployment.
        if ($request->expectsJson() && $request->has('q')) {
            return $this->searchCatalog($request, $tenant);
        }

        Gate::authorize('viewAny', Product::class);
        $query = trim($request->validate(['q' => 'nullable|string|max:120'])['q'] ?? '');
        $entries = GlobalProduct::where('active', true)->search($query)->orderBy('name')->paginate(25)->withQueryString();
        $catalogClassifications = GlobalProduct::activeVerifiedClassificationsFor($entries->pluck('id'));
        $linkProduct = $request->filled('link_product') ? Product::where('tenant_id', $tenant->id)->findOrFail($request->integer('link_product')) : null;
        if ($linkProduct) Gate::authorize('update', $linkProduct);

        $reviewer = $request->user()->hasRole('super_admin');
        $proposals = DB::table('global_product_requests')
            ->when(! $reviewer, fn ($q) => $q->where('tenant_id', $tenant->id))
            ->orderByRaw("case when status = 'pending' then 0 else 1 end")->latest('id')
            ->paginate(8, pageName: 'requests')->withQueryString()->fragment('requests');

        return view('product-prices.catalog', compact('tenant', 'query', 'entries', 'catalogClassifications', 'linkProduct', 'proposals', 'reviewer'));
    }

    public function requestCatalog(Request $request, Tenant $tenant)
    {
        Gate::authorize('create', Product::class);
        $data = $request->validate(['name' => 'required|string|max:255', 'category' => 'nullable|string|max:255']);
        DB::transaction(function () use ($tenant, $data, $request) {
            Tenant::whereKey($tenant->id)->lockForUpdate()->firstOrFail();
            if (GlobalProduct::where('name', $data['name'])->where('active', true)->exists()
                || DB::table('global_product_requests')->where('tenant_id', $tenant->id)->where('name', $data['name'])->where('status', 'pending')->exists()) {
                throw \Illuminate\Validation\ValidationException::withMessages(['name' => 'Este produto já consta no catálogo ou tem uma solicitação em análise.']);
            }
            DB::table('global_product_requests')->insert($data + [
                'tenant_id' => $tenant->id, 'requested_by' => $request->user()->id,
                'created_at' => now(), 'updated_at' => now(),
            ]);
        });
        if ($request->expectsJson()) {
            return response()->json(['message' => 'Solicitação enviada para análise.'], 201);
        }

        return back()->with('status', 'Solicitação enviada para análise.');
    }

    public function reviewCatalog(Request $request, Tenant $tenant, int $proposal)
    {
        abort_unless($request->user()->hasRole('super_admin'), 403);
        $data = $request->validate([
            'decision' => 'required|in:approved,rejected',
            'reason' => 'required_if:decision,rejected|nullable|string|max:500',
            'icon_key' => ['nullable', Rule::in(array_keys(\App\Support\CampoProductIcons::items()))],
        ]);
        DB::transaction(function () use ($data, $proposal, $request) {
            $row = DB::table('global_product_requests')->where('id', $proposal)->lockForUpdate()->first();
            abort_unless($row, 404);
            abort_unless($row->status === 'pending', 409);
            $product = null;
            if ($data['decision'] === 'approved') {
                $product = GlobalProduct::where('name', $row->name)->lockForUpdate()->first();
                if ($product && ! $product->active) {
                    throw \Illuminate\Validation\ValidationException::withMessages(['name' => 'Já existe um produto inativo com esse nome. Revise o cadastro global.']);
                }
                $product ??= GlobalProduct::create(['name' => $row->name, 'category' => $row->category, 'icon_key' => $data['icon_key'] ?? null]);
            }
            DB::table('global_product_requests')->where('id', $proposal)->update([
                'status' => $data['decision'], 'reason' => $data['reason'] ?? null,
                'global_product_id' => $product?->id, 'reviewed_by' => $request->user()->id, 'updated_at' => now(),
            ]);
        }, 3);
        return back()->with('status', 'Análise registrada. Os produtos locais foram preservados.');
    }

    public function storeCatalog(Request $request, Tenant $tenant)
    {
        abort_unless($request->user()->hasRole('super_admin'), 403);
        foreach (['default_ncm', 'default_cest', 'default_cfop'] as $digitsField) {
            if ($request->filled($digitsField)) {
                $request->merge([$digitsField => preg_replace('/\D+/', '', (string) $request->input($digitsField))]);
            }
        }
        $data = $request->validate([
            'name' => 'required|string|max:255',
            'code' => 'nullable|string|max:255|unique:global_products,code',
            'category' => 'nullable|string|max:255',
            'family' => 'nullable|string|max:255',
            'aliases' => 'nullable|string|max:1000',
            'icon_key' => ['nullable', Rule::in(array_keys(\App\Support\CampoProductIcons::items()))],
            'default_ncm' => ['nullable', 'regex:/^\d{8}$/'],
            'default_cest' => ['nullable', 'regex:/^\d{7}$/'],
            'default_cfop' => ['nullable', 'regex:/^[56]\d{3}$/'],
            'default_fiscal_origin' => ['nullable', 'integer', 'between:0,8'],
            'default_unit' => ['nullable', 'string', 'max:6'],
        ], [
            'default_ncm.regex' => 'O código NCM padrão deve ter exatamente 8 dígitos.',
            'default_cest.regex' => 'O código CEST padrão deve ter exatamente 7 dígitos.',
            'default_cfop.regex' => 'O CFOP padrão deve ter 4 dígitos iniciados por 5 ou 6.',
            'default_unit.max' => 'A unidade padrão deve ter no máximo 6 caracteres (padrão NF-e).',
        ]);
        foreach (['default_ncm', 'default_cest', 'default_cfop', 'default_fiscal_origin', 'default_unit'] as $col) {
            if (array_key_exists($col, $data) && ! Schema::hasColumn('global_products', $col)) {
                unset($data[$col]);
            }
        }
        DB::transaction(function () use ($data) {
            $entry = GlobalProduct::create(collect($data)->except('aliases')->all());
            foreach (collect(explode(',', $data['aliases'] ?? ''))->map(fn ($alias) => trim($alias))->filter()->unique(fn ($alias) => mb_strtolower($alias)) as $alias) {
                DB::table('global_product_aliases')->insert(['global_product_id' => $entry->id, 'name' => mb_substr($alias, 0, 255)]);
            }
        });

        return redirect()->route('product-prices.catalog', $tenant)->with('status', 'Produto global cadastrado.');
    }

    public function updateCatalogDefaults(Request $request, Tenant $tenant, int $entry)
    {
        abort_unless($request->user()->hasRole('super_admin'), 403);
        foreach (['default_ncm', 'default_cest', 'default_cfop'] as $digitsField) {
            if ($request->filled($digitsField)) {
                $request->merge([$digitsField => preg_replace('/\D+/', '', (string) $request->input($digitsField))]);
            }
        }
        $data = $request->validate([
            'default_ncm' => ['nullable', 'regex:/^\d{8}$/'],
            'default_cest' => ['nullable', 'regex:/^\d{7}$/'],
            'default_cfop' => ['nullable', 'regex:/^[56]\d{3}$/'],
            'default_fiscal_origin' => ['nullable', 'integer', 'between:0,8'],
            'default_unit' => ['nullable', 'string', 'max:6'],
        ], [
            'default_ncm.regex' => 'O código NCM padrão deve ter exatamente 8 dígitos.',
            'default_cest.regex' => 'O código CEST padrão deve ter exatamente 7 dígitos.',
            'default_cfop.regex' => 'O CFOP padrão deve ter 4 dígitos iniciados por 5 ou 6.',
            'default_unit.max' => 'A unidade padrão deve ter no máximo 6 caracteres (padrão NF-e).',
        ]);
        foreach (['default_ncm', 'default_cest', 'default_cfop', 'default_fiscal_origin', 'default_unit'] as $col) {
            if (array_key_exists($col, $data) && ! Schema::hasColumn('global_products', $col)) {
                unset($data[$col]);
            }
        }

        GlobalProduct::findOrFail($entry)->update($data);

        return back()->with('status', 'Sugestões fiscais do catálogo atualizadas.');
    }

    public function saveProduct(Request $request, Tenant $tenant, ?int $product = null)
    {
        $record = $product === null ? new Product() : Product::where('tenant_id', $tenant->id)->findOrFail($product);
        Gate::authorize($record->exists ? 'update' : 'create', $record->exists ? $record : Product::class);

        $unitInput = (string) $request->input('unit', '');
        if ($unitInput === '__custom__' && $request->filled('unit_custom')) {
            $request->merge(['unit' => trim((string) $request->input('unit_custom'))]);
        }
        foreach (['ncm', 'cest', 'cfop'] as $digitsField) {
            if ($request->filled($digitsField)) {
                $request->merge([$digitsField => BrazilianProductReference::normalizeDigits((string) $request->input($digitsField))]);
            }
        }
        if ($request->has('gtin')) {
            $request->merge(['gtin' => BrazilianProductReference::normalizeGtin($request->input('gtin'))]);
        }

        $data = $request->validate([
            'name' => 'required|string|max:255',
            'unit' => 'required|string|max:10',
            'type' => ['required', Rule::enum(ProductType::class)],
            'status' => 'required|boolean',
            'sku' => ['nullable', 'string', 'max:60', Rule::unique('products')->where('tenant_id', $tenant->id)->ignore($record->id)],
            'global_product_id' => ['sometimes', 'nullable', 'integer', Rule::exists('global_products', 'id')->where('active', true)],
            'icon_key' => ['sometimes', 'nullable', Rule::in(array_keys(\App\Support\CampoProductIcons::items()))],
            'ncm' => ['nullable', 'regex:/^\d{8}$/'],
            'cest' => ['nullable', 'regex:/^\d{7}$/'],
            'cfop' => ['nullable', 'regex:/^[56]\d{3}$/'],
            'gtin' => ['nullable', 'string', 'max:14', static function (string $attribute, mixed $value, \Closure $fail): void {
                if (! BrazilianProductReference::isValidGtin(is_string($value) ? $value : null)) {
                    $fail('Informe "SEM GTIN" ou um código GTIN/EAN válido (8, 12, 13 ou 14 dígitos com dígito verificador GS1).');
                }
            }],
            'fiscal_origin' => ['nullable', 'integer', 'between:0,8'],
            'unit_taxable' => ['nullable', 'string', 'max:6'],
            'description' => ['nullable', 'string', 'max:1000'],
        ], [
            'sku.max' => 'O código interno (SKU/cProd) deve ter no máximo 60 caracteres (padrão NF-e).',
            'ncm.regex' => 'O código NCM deve ter exatamente 8 dígitos.',
            'cest.regex' => 'O código CEST deve ter exatamente 7 dígitos.',
            'cfop.regex' => 'O CFOP deve ter 4 dígitos iniciados por 5 ou 6.',
            'unit_taxable.max' => 'A unidade tributável (uTrib) deve ter no máximo 6 caracteres (padrão NF-e).',
        ]);

        // Filtra colunas opcionais ausentes em schemas antigos/enxutos
        foreach (['ncm', 'cest', 'cfop', 'gtin', 'fiscal_origin', 'unit_taxable', 'description'] as $col) {
            if (array_key_exists($col, $data) && ! Schema::hasColumn('products', $col)) {
                unset($data[$col]);
            }
        }

        DB::transaction(function () use ($data, $record, $tenant) {
            $record->fill($data)->forceFill(['tenant_id' => $tenant->id])->save();
            if (Schema::hasTable('product_units')) {
                DB::table('product_units')->insertOrIgnore(['code' => $data['unit'], 'label' => $data['unit']]);
            }
        });

        return back()->with('status', 'Produto salvo.');
    }

    public function updateCatalogIcon(Request $request, Tenant $tenant, int $entry)
    {
        abort_unless($request->user()->hasRole('super_admin'), 403);
        $data = $request->validate(['icon_key' => ['present', 'nullable', Rule::in(array_keys(\App\Support\CampoProductIcons::items()))]]);
        GlobalProduct::findOrFail($entry)->update($data);

        return back()->with('status', 'Ícone do catálogo atualizado.');
    }

    public function linkCatalog(Request $request, Tenant $tenant, int $product)
    {
        $record = Product::where('tenant_id', $tenant->id)->findOrFail($product);
        Gate::authorize('update', $record);
        $data = $request->validate(['global_product_id' => ['present', 'nullable', 'integer', Rule::exists('global_products', 'id')->where('active', true)]]);
        $record->update($data);
        return redirect()->route('product-prices.index', $tenant)->with('status', 'Vínculo do catálogo atualizado.');
    }

    public function productDetail(Request $request, Tenant $tenant, int $product)
    {
        $record = Product::where('tenant_id', $tenant->id)->with('globalProduct')->findOrFail($product);
        Gate::authorize('view', $record);
        $prices = \App\Models\PriceTableItem::where('product_id', $record->id)
            ->whereHas('priceTable', fn ($query) => $query->where('tenant_id', $tenant->id))
            ->with('priceTable')->latest()->paginate(20, pageName: 'prices');
        $projects = Gate::allows('viewAny', \App\Models\SalesProject::class)
            ? \App\Models\SalesProject::where('tenant_id', $tenant->id)->whereHas('demands', fn ($query) => $query->where('product_id', $record->id))->orderByDesc('start_date')->paginate(15, pageName: 'projects') : collect();

        $regions = BrazilianProductReference::regions();
        $region = array_key_exists($request->string('region')->toString(), $regions)
            ? $request->string('region')->toString()
            : BrazilianProductReference::regionForState($tenant->state ?? null);
        $seasonality = BrazilianProductReference::seasonalityForProduct($record->name, $region);
        $fiscalSuggestion = BrazilianProductReference::suggestFiscalByName($record->name);
        $globalFiscalDefaults = $record->globalProduct?->resolvedFiscalDefaults();
        $priceComparison = collect($prices->items())->map(fn ($item) => [
            'table' => $item->priceTable?->name ?? 'Tabela',
            'price' => (float) $item->sale_price,
            'active' => (bool) ($item->priceTable?->active),
        ])->values();

        return view('product-prices.product-detail', compact(
            'tenant', 'record', 'prices', 'projects', 'regions', 'region', 'seasonality', 'fiscalSuggestion', 'globalFiscalDefaults', 'priceComparison'
        ));
    }

    public function saveTable(Request $request, Tenant $tenant, ?int $table = null)
    {
        $record = $table === null ? new PriceTable() : $this->table($tenant, $table);
        Gate::authorize($record->exists ? 'update' : 'create', $record->exists ? $record : PriceTable::class);
        $record->assertEditable();
        $data = $request->validate([
            'name' => 'required|string|max:255', 'notes' => 'nullable|string|max:3000',
            'valid_from' => 'sometimes|nullable|date_format:Y-m-d',
            'valid_until' => ['sometimes', 'nullable', 'date_format:Y-m-d', Rule::when($request->filled('valid_from'), 'after_or_equal:valid_from')],
        ]);
        if (! $record->exists) {
            $record->fill(['tenant_id' => $tenant->id, 'active' => false, 'created_by' => $request->user()->id]);
        }
        $record->fill($data);
        if ($record->valid_from && $record->valid_until && $record->valid_until->lt($record->valid_from)) {
            throw \Illuminate\Validation\ValidationException::withMessages(['valid_until' => 'A vigência final deve ser igual ou posterior à inicial.']);
        }
        $record->save();

        return Gate::allows('view', $record)
            ? redirect()->route('product-prices.show', [$tenant, $record])->with('status', 'Tabela salva.')
            : redirect()->route('product-prices.index', $tenant)->with('status', 'Tabela salva.');
    }

    public function show(Tenant $tenant, int $table)
    {
        $record = $this->table($tenant, $table);
        Gate::authorize('view', $record);
        $hasActive = Schema::hasColumn('price_table_items', 'active');
        $items = $record->items()
            ->with(['product' => fn ($query) => $query->withTrashed()->with('globalProduct')])
            ->when($hasActive, fn ($q) => $q->orderByDesc('active'))
            ->orderBy('id')
            ->paginate(40);
        $sourceResearch = DB::table('price_researches')->where('tenant_id', $tenant->id)->where('price_table_id', $record->id)->first(['id', 'name']);
        $options = Gate::allows('update', $record)
            ? Product::where('tenant_id', $tenant->id)->where('status', true)->with('globalProduct')->orderBy('name')->get(['id', 'name', 'unit', 'icon_key', 'global_product_id'])
            : collect();
        $totalItems = $record->items()->count();
        $activeItems = $hasActive ? $record->items()->where('active', true)->count() : $totalItems;
        $tableStats = [
            'total' => $totalItems,
            'active' => $activeItems,
            'inactive' => max(0, $totalItems - $activeItems),
            'is_default' => (int) $tenant->default_price_table_id === (int) $record->id,
            'has_active_toggle' => $hasActive,
        ];

        return view('product-prices.show', compact('tenant', 'record', 'items', 'options', 'sourceResearch', 'tableStats'));
    }

    public function savePrice(Request $request, Tenant $tenant, int $table)
    {
        $record = $this->table($tenant, $table);
        Gate::authorize('update', $record);
        if (is_string($price = $request->input('price'))) {
            $request->merge(['price' => str_replace(',', '.', $price)]);
        }
        $data = $request->validate([
            'product_id' => 'required|integer', 'price' => ['required', 'regex:/^\d{1,6}(?:\.\d{1,4})?$/'],
        ]);
        $hasActive = Schema::hasColumn('price_table_items', 'active');
        $saved = DB::transaction(function () use ($tenant, $table, $data, $hasActive) {
            $locked = PriceTable::where('tenant_id', $tenant->id)->lockForUpdate()->findOrFail($table);
            $locked->assertEditable();
            $product = Product::where('tenant_id', $tenant->id)->findOrFail($data['product_id']);
            $item = $locked->items()->withTrashed()->firstOrNew(['product_id' => $product->id]);
            abort_unless($product->status || ($item->exists && ! $item->trashed()), 422);
            $attrs = ['sale_price' => $data['price'], 'deleted_at' => null];
            if ($hasActive && (! $item->exists || $item->trashed())) {
                $attrs['active'] = true;
            }
            $item->forceFill($attrs)->save();

            return $item;
        });

        if ($request->expectsJson()) {
            return response()->json([
                'ok' => true,
                'sale_price' => number_format((float) $saved->sale_price, 4, ',', ''),
                'message' => 'Preço salvo.',
            ]);
        }

        return back()->with('status', 'Preço salvo.');
    }

    public function togglePriceItem(Request $request, Tenant $tenant, int $table, int $item)
    {
        $record = $this->table($tenant, $table);
        Gate::authorize('update', $record);
        abort_unless(Schema::hasColumn('price_table_items', 'active'), 422, 'Execute a atualização do banco de dados para ativar/desativar itens.');

        $active = DB::transaction(function () use ($tenant, $table, $item): bool {
            $locked = PriceTable::where('tenant_id', $tenant->id)->lockForUpdate()->findOrFail($table);
            $locked->assertEditable();
            $priceItem = $locked->items()->lockForUpdate()->findOrFail($item);
            $priceItem->active = ! (bool) $priceItem->active;
            $priceItem->save();

            return (bool) $priceItem->active;
        });

        $message = $active ? 'Produto ativado na tabela.' : 'Produto desativado na tabela.';
        if ($request->expectsJson()) {
            return response()->json([
                'ok' => true,
                'active' => $active,
                'message' => $message,
            ]);
        }

        return back()->with('status', $message);
    }

    public function removePrice(Tenant $tenant, int $table, int $item)
    {
        $record = $this->table($tenant, $table);
        Gate::authorize('update', $record);
        DB::transaction(function () use ($tenant, $table, $item) {
            $locked = PriceTable::where('tenant_id', $tenant->id)->lockForUpdate()->findOrFail($table);
            $locked->assertEditable();
            $locked->items()->findOrFail($item)->delete();
        });

        return back()->with('status', 'Produto retirado da tabela.');
    }

    public function duplicate(Request $request, Tenant $tenant, int $table)
    {
        $source = $this->table($tenant, $table);
        Gate::authorize('view', $source);
        Gate::authorize('create', PriceTable::class);
        $copy = $source->duplicateForEditing($request->user()->id);

        return redirect()->route('product-prices.show', [$tenant, $copy])->with('status', 'Cópia criada. Você já pode editar os preços.');
    }

    public function revise(Request $request, Tenant $tenant, int $table)
    {
        $record = $this->table($tenant, $table);
        Gate::authorize('update', $record);
        Gate::authorize('create', PriceTable::class);
        $draft = $record->revisionForEditing($request->user()->id);
        return redirect()->route('product-prices.show', [$tenant, $draft])->with('status', 'Revisão criada. A tabela anterior continua vigente até a publicação.');
    }

    public function publish(Tenant $tenant, int $table)
    {
        $record = $this->table($tenant, $table);
        Gate::authorize('update', $record);
        if ($record->predecessor_id) Gate::authorize('update', $this->table($tenant, $record->predecessor_id));
        app(\App\Services\PriceTablePublication::class)->publish($record);
        return back()->with('status', 'Tabela publicada.');
    }

    public function setDefault(Tenant $tenant, int $table)
    {
        $record = $this->table($tenant, $table);
        Gate::authorize('update', $record);
        app(\App\Services\PriceTablePublication::class)->setDefault($record);
        return back()->with('status', 'Tabela padrão comercial definida.');
    }

    public function adjustment(Request $request, Tenant $tenant, int $table)
    {
        $record = $this->table($tenant, $table);
        Gate::authorize('update', $record);
        $record->assertEditable();
        $data = $request->validate(['percentage' => ['required', 'regex:/\A-?\d{1,3}(?:[.,]\d{1,4})?\z/', 'numeric', 'gt:-100', 'max:999'], 'fingerprint' => 'nullable|string|size:64']);
        $percentage = str_replace(',', '.', $data['percentage']);
        $preview = DB::transaction(function () use ($record, $percentage, $data) {
            $locked = PriceTable::where('tenant_id', $record->tenant_id)->lockForUpdate()->findOrFail($record->id);
            $locked->assertEditable();
            $items = $locked->items()->with('product')->orderBy('id')->lockForUpdate()->get();
            $factor = bcadd('1', bcdiv($percentage, '100', 8), 8);
            $rows = $items->map(function ($item) use ($factor) {
                $price = bcadd(bcmul((string) $item->sale_price, $factor, 8), '0.00005', 4);
                if (bccomp($price, '999999.9999', 4) > 0) throw \Illuminate\Validation\ValidationException::withMessages(['percentage' => 'O reajuste excede o limite de preço.']);
                return ['id' => $item->id, 'name' => $item->product?->name, 'before' => (string) $item->sale_price, 'after' => $price];
            });
            $fingerprint = hash('sha256', json_encode([$locked->id, $percentage, $rows->all()], JSON_THROW_ON_ERROR));
            if (! empty($data['fingerprint'])) {
                if (! hash_equals($fingerprint, $data['fingerprint'])) throw \Illuminate\Validation\ValidationException::withMessages(['percentage' => 'A tabela mudou. Gere uma nova prévia.']);
                foreach ($rows as $row) $items->firstWhere('id', $row['id'])->update(['sale_price' => $row['after']]);
                return null;
            }
            return compact('rows', 'fingerprint');
        });
        return $preview === null ? redirect()->route('product-prices.show', [$tenant, $record])->with('status', 'Reajuste aplicado.')
            : view('product-prices.adjustment', compact('tenant', 'record', 'percentage') + $preview);
    }

    public function compare(Request $request, Tenant $tenant, int $table)
    {
        $record = $this->table($tenant, $table);
        Gate::authorize('view', $record);
        $other = $request->filled('other') ? $this->table($tenant, $request->integer('other')) : null;
        $alternatives = PriceTable::where('tenant_id', $tenant->id)->whereKeyNot($record->id)->orderBy('name')->get(['id', 'name']);
        $rows = collect();
        $compareStats = ['higher' => 0, 'lower' => 0, 'equal' => 0, 'only_a' => 0, 'only_b' => 0];
        if ($other) {
            Gate::authorize('view', $other);
            $first = $this->exportItems($record)->keyBy('product_id');
            $second = $this->exportItems($other)->keyBy('product_id');
            $rows = $first->keys()->merge($second->keys())->unique()->map(function ($id) use ($first, $second) {
                $a = $first->get($id);
                $b = $second->get($id);
                $product = ($a ?? $b)->product;
                $compatible = $a && $b && ($a->unit_snapshot ?? $a->product->unit) === ($b->unit_snapshot ?? $b->product->unit);
                $diff = $compatible ? bcsub($b->sale_price, $a->sale_price, 4) : null;
                $pct = ($compatible && (float) $a->sale_price > 0)
                    ? round((((float) $b->sale_price - (float) $a->sale_price) / (float) $a->sale_price) * 100, 1)
                    : null;

                return [
                    'product' => $product,
                    'name' => $product->name,
                    'unit' => ($a ?? $b)->unit_snapshot ?? $product->unit,
                    'a' => $a?->sale_price,
                    'b' => $b?->sale_price,
                    'difference' => $diff,
                    'diff_percent' => $pct,
                ];
            })->sortBy('name')->values();

            $compareStats = [
                'higher' => $rows->filter(fn ($r) => $r['difference'] !== null && (float) $r['difference'] > 0.0001)->count(),
                'lower' => $rows->filter(fn ($r) => $r['difference'] !== null && (float) $r['difference'] < -0.0001)->count(),
                'equal' => $rows->filter(fn ($r) => $r['difference'] !== null && abs((float) $r['difference']) <= 0.0001)->count(),
                'only_a' => $rows->filter(fn ($r) => $r['a'] !== null && $r['b'] === null)->count(),
                'only_b' => $rows->filter(fn ($r) => $r['a'] === null && $r['b'] !== null)->count(),
            ];
        }

        return view('product-prices.compare', compact('tenant', 'record', 'other', 'alternatives', 'rows', 'compareStats'));
    }

    public function importPreview(Request $request, Tenant $tenant, int $table)
    {
        $record = $this->table($tenant, $table);
        Gate::authorize('update', $record);
        $record->assertEditable();
        $request->validate(['file' => 'required|file|max:256']);
        $handle = fopen($request->file('file')->getPathname(), 'r');
        $products = Product::where('tenant_id', $tenant->id)->where('status', true)->get(['id', 'name', 'unit']);
        $normalize = fn ($value) => mb_strtolower(trim((string) $value));
        $index = $products->groupBy(fn ($product) => $normalize($product->name).'|'.$normalize($product->unit));
        $existing = $record->items()->pluck('sale_price', 'product_id');
        $rows = []; $errors = []; $seen = [];
        try {
            $header = fgetcsv($handle, 0, ';', '"', '');
            if (! $header || count($header) !== 3 || $normalize(str_replace("\xEF\xBB\xBF", '', $header[0])) !== 'produto' || $normalize($header[1]) !== 'unidade') {
                throw \Illuminate\Validation\ValidationException::withMessages(['file' => 'Use o CSV exportado pelo Sinorb (Produto;Unidade;Preço unitário).']);
            }
            for ($line = 2; ($row = fgetcsv($handle, 0, ';', '"', '')) !== false; $line++) {
                if ($line > 501) throw \Illuminate\Validation\ValidationException::withMessages(['file' => 'Importe até 500 itens por vez.']);
                if ($row === [null]) continue;
                if (count($row) !== 3 || ! mb_check_encoding(implode('', $row), 'UTF-8')) { $errors[] = "Linha {$line}: formato inválido."; continue; }
                $candidates = $index->get($normalize($row[0]).'|'.$normalize($row[1]), collect());
                $price = str_replace(',', '.', trim($row[2]));
                if ($candidates->count() !== 1 || ! preg_match('/\A\d{1,6}(?:\.\d{1,4})?\z/', $price) || bccomp($price, '0', 4) <= 0) { $errors[] = "Linha {$line}: produto/unidade ausente ou ambíguo, ou preço inválido."; continue; }
                $product = $candidates->first();
                if (isset($seen[$product->id])) { $errors[] = "Linha {$line}: produto duplicado."; continue; }
                $seen[$product->id] = true;
                $rows[] = ['id' => $product->id, 'name' => $product->name, 'unit' => $product->unit, 'before' => $existing->get($product->id), 'after' => $price];
            }
        } finally { fclose($handle); }
        $token = \Illuminate\Support\Str::random(48);
        if ($rows && ! $errors) $request->session()->put('price_import.'.$record->id, ['token' => $token, 'tenant' => $tenant->id, 'rows' => $rows, 'expires' => now()->addMinutes(15)->timestamp]);
        else $request->session()->forget('price_import.'.$record->id);
        return view('product-prices.import', compact('tenant', 'record', 'rows', 'errors', 'token'));
    }

    public function importApply(Request $request, Tenant $tenant, int $table)
    {
        $record = $this->table($tenant, $table);
        Gate::authorize('update', $record);
        $data = $request->validate(['token' => 'required|string|size:48']);
        $key = 'price_import.'.$record->id;
        $preview = $request->session()->get($key);
        abort_unless($preview && (int) $preview['tenant'] === (int) $tenant->id && $preview['expires'] >= now()->timestamp && hash_equals($preview['token'], $data['token']), 422);
        DB::transaction(function () use ($record, $tenant, $preview) {
            $locked = PriceTable::where('tenant_id', $tenant->id)->lockForUpdate()->findOrFail($record->id);
            $locked->assertEditable();
            foreach ($preview['rows'] as $row) {
                $product = Product::where('tenant_id', $tenant->id)->where('status', true)->lockForUpdate()->findOrFail($row['id']);
                $item = $locked->items()->withTrashed()->firstOrNew(['product_id' => $product->id]);
                if ($product->name !== $row['name'] || $product->unit !== $row['unit'] || ($item->trashed() ? null : $item->sale_price) != $row['before']) {
                    throw \Illuminate\Validation\ValidationException::withMessages(['file' => 'A tabela ou o produto mudou. Gere uma nova prévia.']);
                }
                $item->forceFill(['sale_price' => $row['after'], 'deleted_at' => null])->save();
            }
        });
        $request->session()->forget($key);
        return redirect()->route('product-prices.show', [$tenant, $record])->with('status', 'Importação aplicada.');
    }

    public function research(Tenant $tenant, int $table)
    {
        $record = $this->table($tenant, $table);
        Gate::authorize('view', $record);
        $items = $this->exportItems($record);

        return view('product-prices.research', compact('tenant', 'record', 'items'));
    }

    public function downloadResearch(Request $request, Tenant $tenant, int $table)
    {
        $record = $this->table($tenant, $table);
        Gate::authorize('view', $record);
        $items = $this->exportItems($record);
        $prices = $request->input('prices');
        if (is_array($prices)) {
            $request->merge(['prices' => array_map(fn ($price) => is_string($price) ? str_replace(',', '.', $price) : $price, $prices)]);
        }
        $document = $request->validate([
            'title' => 'required|string|max:255', 'subtitle' => 'nullable|string|max:180',
            'introduction' => 'nullable|string|max:1500',
            'product_label' => 'required|string|max:45', 'unit_label' => 'required|string|max:45',
            'price_label' => 'required|string|max:45',
            'prices' => 'sometimes|array|max:'.$items->count(),
            'prices.*' => ['required', 'regex:/\A\d{1,6}(?:\.\d{1,4})?\z/'],
        ], ['prices.*.regex' => 'Use preços entre 0 e 999999,9999, com até quatro casas decimais.']);
        $overrides = $document['prices'] ?? [];
        abort_if(array_diff_key($overrides, $items->keyBy('id')->all()), 422);

        return $this->downloadPdf($tenant, $record, $this->exportRows($items, $overrides), $document);
    }

    private function exportItems(PriceTable $record, bool $onlyActive = true): \Illuminate\Support\Collection
    {
        return $record->items()
            ->when($onlyActive && Schema::hasColumn('price_table_items', 'active'), fn ($q) => $q->where('active', true))
            ->with(['product' => fn ($query) => $query->withTrashed()->with('globalProduct')])
            ->get()
            ->filter(fn ($item) => $item->product !== null)
            ->sortBy(fn ($item) => $item->product->name);
    }

    private function exportRows(\Illuminate\Support\Collection $items, array $overrides = []): array
    {
        return $items->map(fn ($item) => [
            $item->product->name, $item->product->unit, (float) ($overrides[$item->id] ?? $item->sale_price),
        ])->values()->all();
    }

    private function downloadPdf(Tenant $tenant, PriceTable $record, array $rows, array $document = [])
    {
        return Pdf::loadView('product-prices.pdf', compact('tenant', 'record', 'rows', 'document'))
            ->download('pesquisa-de-precos-'.$record->id.'.pdf');
    }

    public function export(Tenant $tenant, int $table, string $format)
    {
        $record = $this->table($tenant, $table);
        Gate::authorize('view', $record);
        $rows = $this->exportRows($this->exportItems($record));
        $filename = 'pesquisa-de-precos-'.$record->id;

        if ($format === 'csv') {
            $rows = $this->exportItems($record)->map(fn ($item) => [$item->product->name, $item->product->unit, str_replace('.', ',', (string) $item->sale_price)])->all();
            return \App\Support\PriceCsv::download($filename, [['Produto', 'Unidade', 'Preço unitário (R$)'], ...$rows]);
        }

        if ($format === 'pdf') {
            return $this->downloadPdf($tenant, $record, $rows);
        }

        $export = new class($tenant->name, $record->name, $rows) extends DefaultValueBinder implements FromArray, WithColumnFormatting, WithColumnWidths, WithCustomValueBinder, WithStrictNullComparison {
            public function __construct(private string $organization, private string $title, private array $rows) {}

            public function array(): array
            {
                return [[$this->organization], [$this->title], ['Produto', 'Unidade', 'Preço unitário (R$)'], ...$this->rows];
            }

            public function columnWidths(): array
            {
                return ['A' => 45, 'B' => 15, 'C' => 23];
            }

            public function columnFormats(): array
            {
                return ['C' => '#,##0.00##'];
            }

            public function bindValue(Cell $cell, mixed $value): bool
            {
                if (is_string($value)) {
                    $cell->setValueExplicit($value, DataType::TYPE_STRING);

                    return true;
                }

                return parent::bindValue($cell, $value);
            }
        };

        return response(Excel::raw($export, \Maatwebsite\Excel\Excel::XLSX), 200, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'Content-Disposition' => 'attachment; filename="'.$filename.'.xlsx"',
        ]);
    }

    private function table(Tenant $tenant, int $table): PriceTable
    {
        return PriceTable::where('tenant_id', $tenant->id)->findOrFail($table);
    }
}

