<?php

namespace App\Services;

use App\Enums\BillingStatus;
use App\Enums\DeliveryStatus;
use App\Models\Associate;
use App\Models\AssociateReceipt;
use App\Models\ProductionDelivery;
use App\Models\SalesProject;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;

class ProjectDistributionPriceCorrection
{
    private function divergences(SalesProject $project): Builder
    {
        $date = today()->toDateString();
        $context = app(PricingService::class)->contextTable((int) $project->tenant_id, null, $project);
        $fixed = $project->contract_price_table_id ?: $project->price_table_id;

        return ProductionDelivery::query()
            ->where('production_deliveries.tenant_id', $project->tenant_id)
            ->where('production_deliveries.sales_project_id', $project->id)
            ->where('production_deliveries.status', DeliveryStatus::APPROVED->value)
            ->whereNotNull('production_deliveries.parent_delivery_id')
            ->join('customers as destination', 'destination.id', '=', 'production_deliveries.customer_id')
            ->whereColumn('destination.tenant_id', 'production_deliveries.tenant_id')
            ->whereNull('destination.deleted_at')
            ->join('price_tables as tariff', function ($join) use ($fixed, $context) {
                if ($fixed) $join->where('tariff.id', '=', $fixed);
                else $join->on('tariff.id', '=', DB::raw('COALESCE(destination.price_table_id, '.(int) ($context[0] ?? 0).')'));
            })
            ->whereColumn('tariff.tenant_id', 'production_deliveries.tenant_id')
            ->whereNull('tariff.deleted_at')
            ->where('tariff.active', true)
            ->where(fn ($query) => $query->whereNull('tariff.valid_from')->orWhere('tariff.valid_from', '<=', $date))
            ->where(fn ($query) => $query->whereNull('tariff.valid_until')->orWhere('tariff.valid_until', '>=', $date))
            ->where(fn ($query) => $query->whereNull('production_deliveries.price_table_id')
                ->orWhereColumn('production_deliveries.price_table_id', 'tariff.id'))
            ->join('price_table_items as rate', function ($join): void {
                $join->on('rate.price_table_id', '=', 'tariff.id')
                    ->on('rate.product_id', '=', 'production_deliveries.product_id');
            })
            ->whereNull('rate.deleted_at')
            ->join('products', 'products.id', '=', 'production_deliveries.product_id')
            ->whereColumn('products.tenant_id', 'production_deliveries.tenant_id')
            ->whereNull('products.deleted_at')
            ->where(fn ($query) => $query->whereNull('rate.unit_snapshot')->orWhereColumn('rate.unit_snapshot', 'products.unit'))
            ->where('rate.sale_price', '>', 0)
            ->whereColumn('production_deliveries.unit_price', '<>', 'rate.sale_price');
    }

    public function hasDivergences(SalesProject $project): bool
    {
        return $this->divergences($project)->exists();
    }

    public function options(SalesProject $project): array
    {
        return $this->divergences($project)
            ->distinct()->orderBy('tariff.name')->orderBy('products.name')
            ->get(['tariff.id as table_id', 'tariff.name as table_name', 'products.id as product_key', 'products.name as product_name'])
            ->mapWithKeys(fn ($row) => [
                $row->table_id.':'.$row->product_key => $row->product_name.' · '.$row->table_name.' (#'.$row->table_id.')',
            ])->all();
    }

    public function report(SalesProject $project, string $selection, bool $lock = false): array
    {
        abort_unless(preg_match('/^[1-9][0-9]*:[1-9][0-9]*$/D', $selection), 422);
        [$tableId, $productId] = explode(':', $selection);
        $query = $this->divergences($project)
            ->where('tariff.id', (int) $tableId)
            ->where('products.id', (int) $productId)
            ->orderBy('production_deliveries.id');
        if ($lock) {
            $query->lockForUpdate();
        }

        $rows = $query->get([
            'production_deliveries.*', 'tariff.id as current_table_id',
            'rate.sale_price as current_price', 'destination.name as destination_name',
        ]);
        $selectionService = $lock ? new CustomerBillingSelectionService : app(CustomerBillingSelectionService::class);
        $reserved = $selectionService->lockedDistributionMap((int) $project->tenant_id);
        $receiptIds = $rows->pluck('associate_receipt_id')->filter()->unique();
        $receipts = collect();
        if ($receiptIds->isNotEmpty()) {
            $receiptQuery = AssociateReceipt::query()->where('tenant_id', $project->tenant_id)
                ->where('sales_project_id', $project->id)->whereKey($receiptIds->all())->orderBy('id');
            $receipts = ($lock ? $receiptQuery->lockForUpdate() : $receiptQuery)->get()->keyBy('id');
        }
        $receiptsWithChecks = collect();
        if ($receipts->isNotEmpty() && Schema::hasTable('financial_check_instruments')) {
            $receiptsWithChecks = DB::table('financial_document_identities as identity')
                ->join('financial_check_instruments as cheque', 'cheque.financial_document_identity_id', '=', 'identity.id')
                ->where('identity.tenant_id', $project->tenant_id)
                ->whereColumn('cheque.tenant_id', 'identity.tenant_id')
                ->where('identity.documentable_type', (new AssociateReceipt)->getMorphClass())
                ->whereIn('identity.documentable_id', $receipts->keys())
                ->where('cheque.status', 'issued')
                ->pluck('identity.documentable_id');
        }
        $receiptCanChange = $receipts->map(fn (AssociateReceipt $receipt): bool => $receipt->canBeOperationallyUpdated()
            && ! $receiptsWithChecks->contains($receipt->id)
            && ! ProductionDelivery::query()->where('tenant_id', $project->tenant_id)
                ->where('associate_receipt_id', $receipt->id)
                ->where(fn ($query) => $query->where('billing_status', '<>', BillingStatus::UNBILLED->value)
                    ->orWhereNotNull('billing_receipt_id')
                    ->orWhereIntegerInRaw('id', array_keys($reserved)))
                ->exists());
        $rows = $rows->map(function (ProductionDelivery $delivery) use ($reserved, $receipts, $receiptCanChange): array {
            $receipt = $receipts->get($delivery->associate_receipt_id);
            $blocked = match (true) {
                $delivery->paid || $delivery->paid_date || $delivery->project_payment_id => 'Pagamento vinculado',
                $delivery->billing_status !== BillingStatus::UNBILLED || $delivery->distribution_billing_id
                    || $delivery->billing_receipt_id || isset($reserved[$delivery->id]) => 'Faturamento vinculado',
                $delivery->associate_receipt_id !== null => 'Comprovante vinculado: exige retificação separada',
                default => null,
            };
            $price = (string) $delivery->current_price;

            return [
                'delivery' => $delivery,
                'blocked' => $blocked,
                'receipt' => $receipt,
                'before' => $delivery->exactGrossValue(),
                'after' => bcmul($delivery->quantity, $price, 8),
            ];
        });
        $eligible = $rows->whereNull('blocked');

        return [
            'rows' => $rows,
            'eligible' => $eligible,
            'receipts' => $eligible->pluck('receipt')->filter()->unique('id')->values(),
            'before' => $this->sum($eligible, 'before'),
            'after' => $this->sum($eligible, 'after'),
            'fingerprint' => hash('sha256', json_encode($rows->map(fn (array $row) => [
                $row['delivery']->id, $row['delivery']->customer_id, $row['delivery']->associate_id,
                $row['delivery']->quantity, $row['delivery']->unit_price, $row['delivery']->current_price,
                $row['delivery']->associate_receipt_id, $row['blocked'],
            ])->all(), JSON_THROW_ON_ERROR)),
        ];
    }

    private function sum(Collection $rows, string $field): string
    {
        return $rows->reduce(fn (string $total, array $row) => bcadd($total, $row[$field], 8), '0');
    }

    public function correct(SalesProject $project, string $selection, string $fingerprint, string $reason): int
    {
        abort_unless((int) session('tenant_id') === (int) $project->tenant_id
            && auth()->user()?->can('update', $project) && auth()->user()?->can('update_production::delivery'), 403);
        $reason = trim($reason);
        if (mb_strlen($reason) < 10 || mb_strlen($reason) > 1000) throw ValidationException::withMessages(['reason' => 'Informe o motivo da correção (10 a 1000 caracteres).']);

        return DB::transaction(function () use ($project, $selection, $fingerprint, $reason): int {
            $project = SalesProject::query()->where('tenant_id', $project->tenant_id)
                ->lockForUpdate()->findOrFail($project->id);
            $report = $this->report($project, $selection, lock: true);
            if (! $project->status?->allowsFinancial() || $report['eligible']->isEmpty()
                || ! hash_equals($report['fingerprint'], $fingerprint)) {
                throw ValidationException::withMessages([
                    'selection' => 'Os dados mudaram ou a correção não está disponível. Selecione novamente o produto e confira o relatório.',
                ]);
            }

            $ordered = $report['eligible']->sortBy(fn (array $row) => bccomp($row['after'], $row['before'], 8));
            foreach ($ordered as $row) {
                $delivery = $row['delivery'];
                $before = (string) $delivery->unit_price;
                if ($delivery->associate_id && bccomp($row['after'], $row['before'], 8) > 0) {
                    $associate = Associate::query()->where('tenant_id', $project->tenant_id)
                        ->findOrFail($delivery->associate_id);
                    app(AssociateProjectLimitService::class)->validateDistribution(
                        $project, $associate, (float) $row['after'], $delivery->id,
                    );
                }

                $delivery->update([
                    'unit_price' => (string) $delivery->current_price,
                    'price_table_id' => (int) $delivery->current_table_id,
                    'price_source' => 'price_table',
                ]);
                activity('price_tables')->performedOn($delivery)->withProperties([
                    'tenant_id' => $project->tenant_id, 'reason' => $reason, 'old_price' => $before,
                    'new_price' => (string) $delivery->unit_price, 'price_table_id' => $delivery->price_table_id, 'actor_id' => auth()->id(),
                ])->log('Correção de preço de distribuição');
            }

            foreach ($report['receipts'] as $receipt) {
                $receipt->markObsolete(
                    'O preço de uma distribuição deste comprovante foi corrigido. Regenere a via antes de imprimir.',
                    auth()->id(),
                );
            }

            return $report['eligible']->count();
        }, 5);
    }
}
