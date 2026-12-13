<?php

namespace App\Services;

use App\Enums\BillingStatus;
use App\Enums\DeliveryStatus;
use App\Models\Associate;
use App\Models\ProductionDelivery;
use App\Models\SalesProject;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class ProjectDistributionPriceCorrection
{
    private function divergences(SalesProject $project): Builder
    {
        $date = today()->toDateString();

        return ProductionDelivery::query()
            ->where('production_deliveries.tenant_id', $project->tenant_id)
            ->where('production_deliveries.sales_project_id', $project->id)
            ->where('production_deliveries.status', DeliveryStatus::APPROVED->value)
            ->whereNotNull('production_deliveries.parent_delivery_id')
            ->join('customers as destination', 'destination.id', '=', 'production_deliveries.customer_id')
            ->whereColumn('destination.tenant_id', 'production_deliveries.tenant_id')
            ->whereNull('destination.deleted_at')
            ->join('price_tables as tariff', 'tariff.id', '=', 'destination.price_table_id')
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
        $reserved = app(CustomerBillingSelectionService::class)->lockedDistributionMap((int) $project->tenant_id);
        $rows = $rows->map(function (ProductionDelivery $delivery) use ($reserved): array {
            $blocked = match (true) {
                $delivery->paid || $delivery->paid_date || $delivery->project_payment_id => 'Pagamento vinculado',
                $delivery->billing_status !== BillingStatus::UNBILLED || $delivery->distribution_billing_id
                    || $delivery->billing_receipt_id || isset($reserved[$delivery->id]) => 'Faturamento vinculado',
                (bool) $delivery->associate_receipt_id => 'Comprovante do associado vinculado',
                default => null,
            };
            $price = (string) $delivery->current_price;

            return [
                'delivery' => $delivery,
                'blocked' => $blocked,
                'before' => $delivery->exactGrossValue(),
                'after' => bcmul($delivery->quantity, $price, 8),
            ];
        });
        $eligible = $rows->whereNull('blocked');

        return [
            'rows' => $rows,
            'eligible' => $eligible,
            'before' => $this->sum($eligible, 'before'),
            'after' => $this->sum($eligible, 'after'),
            'fingerprint' => hash('sha256', json_encode($rows->map(fn (array $row) => [
                $row['delivery']->id, $row['delivery']->customer_id, $row['delivery']->associate_id,
                $row['delivery']->quantity, $row['delivery']->unit_price, $row['delivery']->current_price, $row['blocked'],
            ])->all(), JSON_THROW_ON_ERROR)),
        ];
    }

    private function sum(Collection $rows, string $field): string
    {
        return $rows->reduce(fn (string $total, array $row) => bcadd($total, $row[$field], 8), '0');
    }

    public function correct(SalesProject $project, string $selection, string $fingerprint): int
    {
        abort_unless((int) session('tenant_id') === (int) $project->tenant_id
            && auth()->user()?->can('update', $project), 403);

        return DB::transaction(function () use ($project, $selection, $fingerprint): int {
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
            }

            return $report['eligible']->count();
        }, 5);
    }
}
