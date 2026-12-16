<?php

namespace App\Http\Controllers;

use App\Models\GlobalProduct;
use App\Models\Tenant;
use App\Services\Accounting\ProductFiscalGuide;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class ProductFiscalController extends Controller
{
    public function index(Request $request, Tenant $tenant, int $entry)
    {
        abort_unless($request->user()->hasRole('super_admin'), 403);
        $product = GlobalProduct::findOrFail($entry);
        $rules = DB::table('global_product_classifications')->where('global_product_id', $entry)
            ->orderByDesc('valid_from')->orderByDesc('id')->get();

        return view('product-prices.fiscal', compact('tenant', 'product', 'rules'));
    }

    public function store(Request $request, Tenant $tenant, int $entry)
    {
        abort_unless($request->user()->hasRole('super_admin'), 403);
        $rtc = $request->input('scheme') === 'IBS_CBS';
        $data = $request->validate([
            'scheme' => 'required|in:NCM,CEST,IBS_CBS',
            'code' => 'required|string|digits:'.match ($request->input('scheme')) {
                'CEST' => 7, 'IBS_CBS' => 6, default => 8,
            },
            'valid_from' => 'required|date_format:Y-m-d',
            'valid_until' => 'nullable|date_format:Y-m-d|after_or_equal:valid_from',
            'source_reference' => 'required|string|max:255',
            'confirmed' => 'accepted',
        ] + ($rtc ? ProductFiscalGuide::CONTEXT + [
            'ibs_cbs_cst' => 'required|string|digits:3',
            'reference_ncm' => 'required|string|digits:8',
        ] : []));
        unset($data['confirmed']);
        if ($rtc && ! str_starts_with($data['code'], $data['ibs_cbs_cst'])) {
            throw ValidationException::withMessages(['code' => 'O início do cClassTrib deve corresponder ao CST IBS/CBS.']);
        }

        DB::transaction(function () use ($entry, $data, $rtc, $request) {
            GlobalProduct::where('active', true)->lockForUpdate()->findOrFail($entry);
            $existing = DB::table('global_product_classifications')->where('global_product_id', $entry)
                ->where('scheme', $data['scheme'])->where('status', 'verified')
                ->where('valid_from', '<=', $data['valid_until'] ?? '9999-12-31')
                ->where(fn ($q) => $q->whereNull('valid_until')->orWhere('valid_until', '>=', $data['valid_from']));
            if ($rtc) {
                foreach (array_keys(ProductFiscalGuide::CONTEXT) as $field) {
                    $existing->where($field, $data[$field]);
                }
            }
            if ($existing->exists()) {
                throw ValidationException::withMessages(['valid_from' => 'Já há uma referência nesse período e contexto. Confira a vigência.']);
            }
            DB::table('global_product_classifications')->insert($data + [
                'global_product_id' => $entry, 'status' => 'verified',
                'verified_by' => $request->user()->id, 'verified_at' => now(),
                'created_at' => now(), 'updated_at' => now(),
            ]);
        });

        return back()->with('status', 'Referência fiscal registrada.');
    }

    public function close(Request $request, Tenant $tenant, int $entry, int $rule)
    {
        abort_unless($request->user()->hasRole('super_admin'), 403);
        $data = $request->validate(['end' => 'required|date_format:Y-m-d']);
        DB::transaction(function () use ($entry, $rule, $data, $request) {
            $product = GlobalProduct::lockForUpdate()->findOrFail($entry);
            $query = DB::table('global_product_classifications')->where('global_product_id', $entry)
                ->where('status', 'verified')->whereIn('scheme', ['NCM', 'CEST', 'IBS_CBS'])->where('id', $rule);
            $row = $query->firstOrFail();
            if ($row->valid_until && $data['end'] >= $row->valid_until) {
                throw ValidationException::withMessages(['end' => 'Informe uma data anterior ao término atual.']);
            }
            $query->update(($data['end'] < $row->valid_from ? ['status' => 'withdrawn'] : ['valid_until' => $data['end']])
                + ['updated_at' => now()]);
            activity()->performedOn($product)->causedBy($request->user())
                ->withProperties(['classification' => $rule, 'end' => $data['end'], 'previous_end' => $row->valid_until])
                ->log('Referência fiscal encerrada');
        });

        return back()->with('status', 'Vigência atualizada.');
    }
}
