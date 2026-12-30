<?php

namespace App\Services;

use App\Models\PriceTable;
use App\Models\Tenant;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class PriceTablePublication
{
    public function publish(PriceTable $draft): PriceTable
    {
        return DB::transaction(function () use ($draft) {
            $tenant = Tenant::query()->lockForUpdate()->findOrFail($draft->tenant_id);
            $table = PriceTable::where('tenant_id', $tenant->id)->lockForUpdate()->findOrFail($draft->id);
            $table->assertEditable();
            if ($table->published_at) {
                throw ValidationException::withMessages(['table' => 'Esta tabela já está publicada.']);
            }
            $items = $table->items()->lockForUpdate()->get();
            $items->load('product');
            $hasActive = \Illuminate\Support\Facades\Schema::hasColumn('price_table_items', 'active');
            $activeItems = $hasActive ? $items->filter(fn ($item) => $item->active !== false) : $items;
            if ($activeItems->isEmpty() || $activeItems->contains(fn ($item) => bccomp((string) $item->sale_price, '0', 4) <= 0 || ! $item->product || (int) $item->product->tenant_id !== (int) $tenant->id || ($item->unit_snapshot !== null && $item->unit_snapshot !== $item->product->unit))) {
                throw ValidationException::withMessages(['table' => 'Inclua ao menos um produto ativo da organização com preço positivo.']);
            }
            foreach ($items as $item) {
                if ($item->unit_snapshot === null) $item->save();
            }
            if (($table->valid_from && $table->valid_until && $table->valid_from->gt($table->valid_until)) || ($table->valid_until && $table->valid_until->lt(today()))) {
                throw ValidationException::withMessages(['table' => 'Vigência inválida ou encerrada.']);
            }
            if ($table->predecessor_id) {
                $old = PriceTable::where('tenant_id', $tenant->id)->lockForUpdate()->findOrFail($table->predecessor_id);
                if (! $old->published_at || $old->superseded_at || ($table->valid_from && $table->valid_from->gt(today()))) {
                    throw ValidationException::withMessages(['table' => 'Revisão concorrente ou futura. Publique na data em que deve entrar em vigor.']);
                }
                if (DB::table('sales_projects')->where('tenant_id', $tenant->id)->where('contract_price_table_id', $old->id)->whereNull('deleted_at')->exists()) {
                    throw ValidationException::withMessages(['table' => 'Esta tabela está fixada em contrato. Duplique-a sem substituir o contrato.']);
                }
                DB::table('customers')->where('tenant_id', $tenant->id)->where('price_table_id', $old->id)->update(['price_table_id' => $table->id]);
                DB::table('sales_projects')->where('tenant_id', $tenant->id)->where('price_table_id', $old->id)->update(['price_table_id' => $table->id]);
                DB::table('tenants')->where('id', $tenant->id)->where('default_price_table_id', $old->id)->update(['default_price_table_id' => $table->id]);
                DB::table('price_tables')->where('id', $old->id)->update(['active' => false, 'is_pdv_default' => false, 'superseded_at' => now(), 'updated_at' => now()]);
                $table->is_pdv_default = $old->is_pdv_default;
            }
            $table->fill(['active' => true, 'published_at' => now()])->save();
            activity('price_tables')->performedOn($table)->withProperties(['tenant_id' => $tenant->id, 'predecessor_id' => $table->predecessor_id])->log('Tabela publicada');
            return $table;
        });
    }

    public function setDefault(PriceTable $table): void
    {
        DB::transaction(function () use ($table) {
            $tenant = Tenant::query()->lockForUpdate()->findOrFail($table->tenant_id);
            $current = PriceTable::where('tenant_id', $tenant->id)->lockForUpdate()->findOrFail($table->id);
            if (! $current->published_at || ! $current->isEffectiveOn(today()->toDateString())) {
                throw ValidationException::withMessages(['table' => 'Publique uma tabela vigente para defini-la como padrão.']);
            }
            $tenant->forceFill(['default_price_table_id' => $current->id])->save();
        });
    }
}
