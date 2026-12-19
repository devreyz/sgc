<?php

namespace App\Http\Controllers;

use App\Enums\ProductType;
use App\Models\GlobalProduct;
use App\Models\PriceTable;
use App\Models\Product;
use App\Models\Tenant;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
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
        $products = Gate::allows('viewAny', Product::class)
            ? Product::where('tenant_id', $tenant->id)->with('globalProduct')->when($search !== '', fn ($query) => $query->where('name', 'like', '%'.$search.'%'))
                ->orderBy('name')->paginate(30, pageName: 'products')->withQueryString()
            : null;
        $tables = Gate::allows('viewAny', PriceTable::class)
            ? PriceTable::where('tenant_id', $tenant->id)->withCount('items')->latest()->paginate(20, pageName: 'tables')->withQueryString()
            : null;

        $catalogId = old('price_editor') === 'new-product'
            ? (int) old('global_product_id')
            : $request->integer('catalog_product');
        $selectedProduct = $catalogId ? GlobalProduct::where('active', true)->find($catalogId) : null;

        return view('product-prices.index', compact('tenant', 'products', 'tables', 'search', 'selectedProduct'));
    }

    public function searchCatalog(Request $request, Tenant $tenant)
    {
        Gate::authorize('create', Product::class);
        $term = trim($request->validate(['q' => 'required|string|max:255'])['q']);
        $items = GlobalProduct::where('active', true)->search($term)
            ->orderByRaw('case when name = ? then 0 when name like ? then 1 else 2 end', [$term, $term.'%'])
            ->orderBy('name')->orderBy('id')->limit(8)->get()
            ->map(fn ($entry) => [
                'id' => $entry->id, 'name' => $entry->name, 'code' => $entry->code,
                'category' => $entry->category, 'icon' => \App\Support\CampoProductIcons::resolve($entry->icon_key),
            ]);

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
        $linkProduct = $request->filled('link_product') ? Product::where('tenant_id', $tenant->id)->findOrFail($request->integer('link_product')) : null;
        if ($linkProduct) Gate::authorize('update', $linkProduct);

        $reviewer = $request->user()->hasRole('super_admin');
        $proposals = DB::table('global_product_requests')
            ->when(! $reviewer, fn ($q) => $q->where('tenant_id', $tenant->id))
            ->orderByRaw("case when status = 'pending' then 0 else 1 end")->latest('id')
            ->paginate(8, pageName: 'requests')->withQueryString()->fragment('requests');

        return view('product-prices.catalog', compact('tenant', 'query', 'entries', 'linkProduct', 'proposals', 'reviewer'));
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
        $data = $request->validate([
            'name' => 'required|string|max:255', 'code' => 'nullable|string|max:255|unique:global_products,code',
            'category' => 'nullable|string|max:255', 'family' => 'nullable|string|max:255', 'aliases' => 'nullable|string|max:1000',
            'icon_key' => ['nullable', Rule::in(array_keys(\App\Support\CampoProductIcons::items()))],
        ]);
        DB::transaction(function () use ($data) {
            $entry = GlobalProduct::create(collect($data)->except('aliases')->all());
            foreach (collect(explode(',', $data['aliases'] ?? ''))->map(fn ($alias) => trim($alias))->filter()->unique(fn ($alias) => mb_strtolower($alias)) as $alias) {
                DB::table('global_product_aliases')->insert(['global_product_id' => $entry->id, 'name' => mb_substr($alias, 0, 255)]);
            }
        });

        return redirect()->route('product-prices.catalog', $tenant)->with('status', 'Produto global cadastrado.');
    }

    public function saveProduct(Request $request, Tenant $tenant, ?int $product = null)
    {
        $record = $product === null ? new Product() : Product::where('tenant_id', $tenant->id)->findOrFail($product);
        Gate::authorize($record->exists ? 'update' : 'create', $record->exists ? $record : Product::class);
        $data = $request->validate([
            'name' => 'required|string|max:255', 'unit' => 'required|string|max:10',
            'type' => ['required', Rule::enum(ProductType::class)], 'status' => 'required|boolean',
            'sku' => ['nullable', 'string', 'max:100', Rule::unique('products')->ignore($record->id)],
            'global_product_id' => ['sometimes', 'nullable', 'integer', Rule::exists('global_products', 'id')->where('active', true)],
            'icon_key' => ['sometimes', 'nullable', Rule::in(array_keys(\App\Support\CampoProductIcons::items()))],
        ]);
        DB::transaction(function () use ($data, $record, $tenant) {
            $record->fill($data)->forceFill(['tenant_id' => $tenant->id])->save();
            DB::table('product_units')->insertOrIgnore(['code' => $data['unit'], 'label' => $data['unit']]);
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

    public function productDetail(Tenant $tenant, int $product)
    {
        $record = Product::where('tenant_id', $tenant->id)->with('globalProduct')->findOrFail($product);
        Gate::authorize('view', $record);
        $prices = \App\Models\PriceTableItem::where('product_id', $record->id)
            ->whereHas('priceTable', fn ($query) => $query->where('tenant_id', $tenant->id))
            ->with('priceTable')->latest()->paginate(20, pageName: 'prices');
        $projects = Gate::allows('viewAny', \App\Models\SalesProject::class)
            ? \App\Models\SalesProject::where('tenant_id', $tenant->id)->whereHas('demands', fn ($query) => $query->where('product_id', $record->id))->orderByDesc('start_date')->paginate(15, pageName: 'projects') : collect();
        return view('product-prices.product-detail', compact('tenant', 'record', 'prices', 'projects'));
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
        $items = $record->items()->with(['product' => fn ($query) => $query->withTrashed()->with('globalProduct')])->orderBy('id')->paginate(40);
        $sourceResearch = DB::table('price_researches')->where('tenant_id', $tenant->id)->where('price_table_id', $record->id)->first(['id', 'name']);
        $options = Gate::allows('update', $record)
            ? Product::where('tenant_id', $tenant->id)->where('status', true)->orderBy('name')->get(['id', 'name', 'unit'])
            : collect();

        return view('product-prices.show', compact('tenant', 'record', 'items', 'options', 'sourceResearch'));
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
        DB::transaction(function () use ($tenant, $table, $data) {
            $locked = PriceTable::where('tenant_id', $tenant->id)->lockForUpdate()->findOrFail($table);
            $locked->assertEditable();
            $product = Product::where('tenant_id', $tenant->id)->findOrFail($data['product_id']);
            $item = $locked->items()->withTrashed()->firstOrNew(['product_id' => $product->id]);
            abort_unless($product->status || ($item->exists && ! $item->trashed()), 422);
            $item->forceFill(['sale_price' => $data['price'], 'deleted_at' => null])->save();
        });

        return back()->with('status', 'Preço salvo.');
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
        if ($other) {
            Gate::authorize('view', $other);
            $first = $this->exportItems($record)->keyBy('product_id'); $second = $this->exportItems($other)->keyBy('product_id');
            $rows = $first->keys()->merge($second->keys())->unique()->map(function ($id) use ($first, $second) {
                $a = $first->get($id); $b = $second->get($id);
                $compatible = $a && $b && ($a->unit_snapshot ?? $a->product->unit) === ($b->unit_snapshot ?? $b->product->unit);
                return ['name' => ($a ?? $b)->product->name, 'unit' => ($a ?? $b)->unit_snapshot ?? ($a ?? $b)->product->unit,
                    'a' => $a?->sale_price, 'b' => $b?->sale_price, 'difference' => $compatible ? bcsub($b->sale_price, $a->sale_price, 4) : null];
            })->sortBy('name');
        }
        return view('product-prices.compare', compact('tenant', 'record', 'other', 'alternatives', 'rows'));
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

    private function exportItems(PriceTable $record): \Illuminate\Support\Collection
    {
        return $record->items()->with(['product' => fn ($query) => $query->withTrashed()])->get()
            ->filter(fn ($item) => $item->product !== null)->sortBy(fn ($item) => $item->product->name);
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

