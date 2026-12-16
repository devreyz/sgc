<?php

namespace App\Http\Controllers;

use App\Models\PriceTable;
use App\Models\Product;
use App\Models\Tenant;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

class PriceResearchController extends Controller
{
    public function index(Tenant $tenant)
    {
        Gate::authorize('viewAny', PriceTable::class);
        $studies = DB::table('price_researches')->where('tenant_id', $tenant->id)->latest('id')->paginate(25);

        return view('product-prices.studies', compact('tenant', 'studies'));
    }

    public function store(Request $request, Tenant $tenant)
    {
        Gate::authorize('create', PriceTable::class);
        $data = $request->validate(['name' => 'required|string|max:255']);
        $id = DB::table('price_researches')->insertGetId($data + [
            'tenant_id' => $tenant->id, 'created_by' => $request->user()->id,
            'created_at' => now(), 'updated_at' => now(),
        ]);

        return redirect()->route('price-studies.show', [$tenant, $id]);
    }

    public function show(Request $request, Tenant $tenant, int $study)
    {
        Gate::authorize('viewAny', PriceTable::class);
        $research = $this->find($tenant, $study);
        $quotes = DB::table('price_research_quotes')->where('price_research_id', $study)
            ->orderBy('product_id')->orderBy('quoted_on')->get()->groupBy('product_id');
        $products = Product::where('tenant_id', $tenant->id)->where('status', true)
            ->when($request->filled('q'), fn ($query) => $query->where('name', 'like', '%'.$request->string('q')->limit(100).'%'))
            ->orderBy('name')->limit(40)->get(['id', 'name', 'unit']);
        $statistics = $quotes->map(function ($group) {
            $prices = $group->pluck('price')->map(fn ($price) => (string) $price)
                ->sort(fn ($left, $right) => bccomp($left, $right, 4))->values();
            $count = $prices->count();
            $sum = $prices->reduce(fn ($total, $price) => bcadd($total, $price, 8), '0');
            $middle = intdiv($count, 2);
            $median = $count % 2 ? $prices[$middle] : bcdiv(bcadd($prices[$middle - 1], $prices[$middle], 8), '2', 8);

            return ['minimum' => $prices->first(), 'maximum' => $prices->last(), 'mean' => bcdiv($sum, (string) $count, 8), 'median' => $median];
        });

        $quotedProducts = Product::where('tenant_id', $tenant->id)->with('globalProduct')->whereIn('id', $quotes->keys())->get()->keyBy('id');
        return view('product-prices.study', compact('tenant', 'research', 'quotes', 'products', 'statistics', 'quotedProducts'));
    }

    public function quote(Request $request, Tenant $tenant, int $study)
    {
        Gate::authorize('create', PriceTable::class);
        $data = $request->validate([
            'product_id' => 'required|integer', 'source' => 'required|string|max:160', 'quoted_on' => 'required|date_format:Y-m-d',
            'price' => ['required', 'regex:/\A\d{1,6}(?:[.,]\d{1,4})?\z/'],
        ]);
        DB::transaction(function () use ($data, $tenant, $study) {
            abort_if($this->find($tenant, $study, true)->approved_at !== null, 409);
            $product = Product::where('tenant_id', $tenant->id)->where('status', true)->findOrFail($data['product_id']);
            $previous = DB::table('price_research_quotes')->where('price_research_id', $study)->where('product_id', $product->id)->first();
            if ($previous && $previous->unit !== $product->unit) {
                throw ValidationException::withMessages(['product_id' => 'A unidade do produto mudou após a primeira cotação.']);
            }
            DB::table('price_research_quotes')->upsert([[
                'price_research_id' => $study, 'product_id' => $product->id,
                'product_name' => $previous->product_name ?? $product->name, 'unit' => $product->unit,
                'source' => $data['source'], 'quoted_on' => $data['quoted_on'],
                'price' => str_replace(',', '.', $data['price']), 'updated_at' => now(), 'created_at' => now(),
            ]], ['price_research_id', 'product_id', 'source', 'quoted_on'], ['price', 'updated_at']);
        });

        return back()->with('status', 'Cotação registrada.');
    }

    public function approve(Request $request, Tenant $tenant, int $study)
    {
        Gate::authorize('create', PriceTable::class);
        $data = $request->validate([
            'methodology' => 'required|string|max:3000', 'adopted' => 'required|array|min:1',
            'adopted.*' => ['required', 'regex:/\A\d{1,6}(?:[.,]\d{1,4})?\z/'],
        ]);
        DB::transaction(function () use ($request, $tenant, $study, $data) {
            $research = $this->find($tenant, $study, true);
            if ($research->price_table_id) {
                return PriceTable::where('tenant_id', $tenant->id)->findOrFail($research->price_table_id);
            }
            $products = DB::table('price_research_quotes')->where('price_research_id', $study)
                ->get(['product_id', 'unit'])->keyBy('product_id');
            if (array_diff_key($data['adopted'], $products->all()) || array_diff_key($products->all(), $data['adopted'])) {
                throw ValidationException::withMessages(['adopted' => 'Informe um preço adotado para cada produto pesquisado.']);
            }
            $current = Product::where('tenant_id', $tenant->id)->whereIn('id', $products->keys())->lockForUpdate()->get()->keyBy('id');
            foreach ($products as $id => $quote) {
                if ($current->get($id)?->unit !== $quote->unit) {
                    throw ValidationException::withMessages(['adopted' => 'Há produto indisponível ou com unidade alterada desde a cotação.']);
                }
            }
            $copy = PriceTable::create([
                'tenant_id' => $tenant->id, 'name' => $research->name, 'active' => false, 'created_by' => $request->user()->id,
            ]);
            foreach ($data['adopted'] as $id => $price) {
                $copy->items()->create(['product_id' => $id, 'sale_price' => str_replace(',', '.', $price)]);
            }
            DB::table('price_researches')->where('id', $study)->update([
                'price_table_id' => $copy->id, 'methodology' => $data['methodology'],
                'approved_prices' => json_encode(array_map(fn ($price) => str_replace(',', '.', $price), $data['adopted']), JSON_THROW_ON_ERROR),
                'approved_by' => $request->user()->id, 'approved_at' => now(), 'updated_at' => now(),
            ]);

            return $copy;
        });

        return redirect()->route('price-studies.show', [$tenant, $study])->with('status', 'Pesquisa aprovada e tabela criada.');
    }

    private function find(Tenant $tenant, int $study, bool $lock = false): object
    {
        $query = DB::table('price_researches')->where('tenant_id', $tenant->id)->where('id', $study);
        abort_unless($record = ($lock ? $query->lockForUpdate() : $query)->first(), 404);

        return $record;
    }

    public function export(Tenant $tenant, int $study, string $format = 'csv')
    {
        Gate::authorize('viewAny', PriceTable::class);
        $research = $this->find($tenant, $study);
        $approved = json_decode($research->approved_prices ?? '{}', true);
        $quotes = DB::table('price_research_quotes')->where('price_research_id', $study)->orderBy('product_name')->orderBy('quoted_on')->get();
        if ($format === 'pdf') {
            return \Barryvdh\DomPDF\Facade\Pdf::loadView('product-prices.study-pdf', compact('tenant', 'research', 'quotes', 'approved'))
                ->download('cotacoes-'.$study.'.pdf');
        }
        if ($format === 'xlsx') {
            $rows = $quotes->map(fn ($quote) => [
                $quote->product_name, $quote->unit, $quote->source, $quote->quoted_on,
                (string) $quote->price, isset($approved[$quote->product_id]) ? (string) $approved[$quote->product_id] : null,
            ])->all();
            $export = new class($research, $rows) extends \PhpOffice\PhpSpreadsheet\Cell\DefaultValueBinder implements \Maatwebsite\Excel\Concerns\FromArray, \Maatwebsite\Excel\Concerns\WithCustomValueBinder, \Maatwebsite\Excel\Concerns\WithColumnWidths, \Maatwebsite\Excel\Concerns\WithColumnFormatting {
                public function __construct(private object $research, private array $rows) {}
                public function array(): array
                {
                    return [[$this->research->name], ['Metodologia e justificativa', $this->research->methodology], ['Aprovação', $this->research->approved_at], ['Produto', 'Unidade', 'Fonte', 'Data', 'Preço cotado (R$)', 'Preço adotado (R$)'], ...$this->rows];
                }
                public function columnWidths(): array { return ['A' => 38, 'B' => 30, 'C' => 32, 'D' => 18, 'E' => 22, 'F' => 22]; }
                public function columnFormats(): array { return ['E' => '#,##0.00##', 'F' => '#,##0.00##']; }
                public function bindValue(\PhpOffice\PhpSpreadsheet\Cell\Cell $cell, mixed $value): bool
                {
                    if (is_string($value)) {
                        $numeric = $cell->getRow() > 4 && in_array($cell->getColumn(), ['E', 'F'], true) && is_numeric($value);
                        $cell->setValueExplicit($value, $numeric ? \PhpOffice\PhpSpreadsheet\Cell\DataType::TYPE_NUMERIC : \PhpOffice\PhpSpreadsheet\Cell\DataType::TYPE_STRING);
                        return true;
                    }
                    return parent::bindValue($cell, $value);
                }
            };
            return \Maatwebsite\Excel\Facades\Excel::download($export, 'cotacoes-'.$study.'.xlsx');
        }
        abort_unless($format === 'csv', 404);
        $rows = $quotes->map(fn ($quote) => [
            $research->name, $quote->product_name, $quote->unit, $quote->source, $quote->quoted_on,
            str_replace('.', ',', (string) $quote->price), str_replace('.', ',', (string) ($approved[$quote->product_id] ?? '')),
            $research->methodology, $research->approved_at,
        ])->all();
        return \App\Support\PriceCsv::download('cotacoes-'.$study, [['Pesquisa', 'Produto', 'Unidade', 'Fonte', 'Data', 'Preço cotado (R$)', 'Preço adotado (R$)', 'Metodologia e justificativa', 'Aprovação'], ...$rows]);
    }
}
