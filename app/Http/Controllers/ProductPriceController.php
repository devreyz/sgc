<?php

namespace App\Http\Controllers;

use App\Enums\ProductType;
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
            ? Product::where('tenant_id', $tenant->id)->when($search !== '', fn ($query) => $query->where('name', 'like', '%'.$search.'%'))
                ->orderBy('name')->paginate(30, pageName: 'products')->withQueryString()
            : null;
        $tables = Gate::allows('viewAny', PriceTable::class)
            ? PriceTable::where('tenant_id', $tenant->id)->withCount('items')->latest()->paginate(20, pageName: 'tables')->withQueryString()
            : null;

        return view('product-prices.index', compact('tenant', 'products', 'tables', 'search'));
    }

    public function saveProduct(Request $request, Tenant $tenant, ?int $product = null)
    {
        $record = $product === null ? new Product() : Product::where('tenant_id', $tenant->id)->findOrFail($product);
        Gate::authorize($record->exists ? 'update' : 'create', $record->exists ? $record : Product::class);
        $data = $request->validate([
            'name' => 'required|string|max:255', 'unit' => 'required|string|max:10',
            'type' => ['required', Rule::enum(ProductType::class)], 'status' => 'required|boolean',
            'sku' => ['nullable', 'string', 'max:100', Rule::unique('products')->ignore($record->id)],
        ]);
        $record->fill($data)->forceFill(['tenant_id' => $tenant->id])->save();

        return back()->with('status', 'Produto salvo.');
    }

    public function saveTable(Request $request, Tenant $tenant, ?int $table = null)
    {
        $record = $table === null ? new PriceTable() : $this->table($tenant, $table);
        Gate::authorize($record->exists ? 'update' : 'create', $record->exists ? $record : PriceTable::class);
        $data = $request->validate(['name' => 'required|string|max:255', 'notes' => 'nullable|string|max:3000']);
        if (! $record->exists) {
            $record->fill(['tenant_id' => $tenant->id, 'active' => false, 'created_by' => $request->user()->id]);
        }
        $record->fill($data)->save();

        return Gate::allows('view', $record)
            ? redirect()->route('product-prices.show', [$tenant, $record])->with('status', 'Tabela salva.')
            : redirect()->route('product-prices.index', $tenant)->with('status', 'Tabela salva.');
    }

    public function show(Tenant $tenant, int $table)
    {
        $record = $this->table($tenant, $table);
        Gate::authorize('view', $record);
        $items = $record->items()->with(['product' => fn ($query) => $query->withTrashed()])->orderBy('id')->paginate(40);
        $options = Gate::allows('update', $record)
            ? Product::where('tenant_id', $tenant->id)->where('status', true)->orderBy('name')->get(['id', 'name', 'unit'])
            : collect();

        return view('product-prices.show', compact('tenant', 'record', 'items', 'options'));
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
            PriceTable::where('tenant_id', $tenant->id)->lockForUpdate()->findOrFail($table)
                ->items()->findOrFail($item)->delete();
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

