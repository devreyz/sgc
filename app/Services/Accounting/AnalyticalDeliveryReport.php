<?php

namespace App\Services\Accounting;

use App\Enums\DeliveryStatus;
use App\Models\ProductionDelivery;
use App\Support\FinancialAmount;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\JoinClause;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;

final class AnalyticalDeliveryReport
{
    public const KEY = 'analytical_delivery_report';

    public const VIEW = 'pdf.analytical-delivery-report';

    public const COLUMNS = [
        'organization' => 'Organização compradora',
        'projects' => 'Projetos de venda',
        'dates' => 'Primeira e última distribuição',
        'count' => 'Nº de distribuições',
        'quantity' => 'Quantidade distribuída',
        'unit_price' => 'Preço unitário',
        'gross' => 'Valor bruto',
        'fees' => 'Taxas registradas',
        'net' => 'Valor líquido',
    ];

    public const TOTAL_COLUMNS = ['quantity', 'count', 'gross', 'fees', 'net'];

    private const MAX_LINES = 2000;

    public function options(int $tenantId, array $projectIds): array
    {
        $query = $this->distributions($tenantId, $projectIds);

        return [
            'associates' => (clone $query)->distinct()->get(['associate.id', 'membership.tenant_name as name'])
                ->mapWithKeys(fn ($row) => [$row->id => trim((string) $row->name) ?: 'Membro #'.$row->id])
                ->sort(SORT_NATURAL | SORT_FLAG_CASE),
            'customers' => (clone $query)->distinct()->get(['customer.id', 'customer.name', 'customer.trade_name'])
                ->mapWithKeys(fn ($row) => [$row->id => trim((string) $row->trade_name) ?: $row->name])
                ->sort(SORT_NATURAL | SORT_FLAG_CASE),
            'organizations' => $query->whereNotNull('organization.id')->distinct()
                ->get(['organization.id', 'organization.name', 'organization.short_name'])
                ->mapWithKeys(fn ($row) => [$row->id => trim((string) $row->short_name) ?: $row->name])
                ->sort(SORT_NATURAL | SORT_FLAG_CASE),
        ];
    }

    public function build(int $tenantId, Collection $projects, array $filters): array
    {
        $lines = [];
        $query = $this->distributions($tenantId, $projects->pluck('id')->all())
            ->whereBetween('distribution.delivery_date', [$filters['date_from'], $filters['date_to']])
            ->when($filters['associate_id'] ?? null, fn ($query, $id) => $query->where('distribution.associate_id', $id))
            ->when($filters['customer_id'] ?? null, fn ($query, $id) => $query->where('distribution.customer_id', $id))
            ->when($filters['organization_id'] ?? null, fn ($query, $id) => $query->where('organization.id', $id))
            ->select([
                'distribution.associate_id', 'distribution.customer_id', 'distribution.product_id',
                'distribution.sales_project_id', 'distribution.delivery_date', 'distribution.quantity',
                'distribution.unit_price', 'distribution.admin_fee_amount', 'distribution.net_value',
                'membership.tenant_name as member_name', 'customer.name as customer_name', 'customer.trade_name',
                'product.name as product_name', 'product.unit', 'organization.name as organization_name',
                'organization.short_name as organization_short_name',
            ]);
        $projectNames = $projects->pluck('title', 'id');

        foreach ($query->cursor() as $distribution) {
            $key = implode(':', [$distribution->associate_id, $distribution->customer_id, $distribution->product_id]);
            $date = $distribution->delivery_date->toDateString();
            if (! isset($lines[$key])) {
                if (count($lines) >= self::MAX_LINES) {
                    throw ValidationException::withMessages([
                        'report' => 'O relatório excede 2.000 linhas consolidadas. Reduza o período ou filtre por projeto, produtor ou destino.',
                    ]);
                }

                $lines[$key] = [
                    'associate_id' => (int) $distribution->associate_id,
                    'associate' => trim((string) $distribution->member_name) ?: 'Membro #'.$distribution->associate_id,
                    'customer_id' => (int) $distribution->customer_id,
                    'customer' => trim((string) $distribution->trade_name) ?: $distribution->customer_name,
                    'organization' => trim((string) $distribution->organization_short_name) ?: $distribution->organization_name,
                    'product_id' => (int) $distribution->product_id,
                    'product' => $distribution->product_name,
                    'unit' => trim((string) $distribution->unit) ?: 'un',
                    'quantity' => '0', 'gross' => '0', 'fees' => '0', 'net' => '0', 'count' => 0,
                    'projects' => [], 'date_from' => $date, 'date_to' => $date,
                    'unit_price' => $distribution->unit_price,
                ];
            }

            $line = &$lines[$key];
            $gross = bcmul($distribution->quantity, $distribution->unit_price, 8);
            $fees = $distribution->admin_fee_amount ?? '0';
            $line['quantity'] = bcadd($line['quantity'], $distribution->quantity, 4);
            $line['gross'] = bcadd($line['gross'], $gross, 8);
            $line['fees'] = bcadd($line['fees'], $fees, 4);
            $line['net'] = bcadd($line['net'], $distribution->net_value ?? bcsub($gross, $fees, 8), 8);
            $line['count']++;
            $line['projects'][$distribution->sales_project_id] = $projectNames[$distribution->sales_project_id];
            $line['date_from'] = min($line['date_from'], $date);
            $line['date_to'] = max($line['date_to'], $date);
            if ($line['unit_price'] !== $distribution->unit_price) {
                $line['unit_price'] = null;
            }
            unset($line);
        }

        if ($lines === []) {
            throw ValidationException::withMessages(['report' => 'Nenhuma distribuição aprovada corresponde aos filtros selecionados.']);
        }

        $rows = collect($lines)->map(function (array $line): array {
            foreach (['gross', 'fees', 'net'] as $column) {
                $line[$column] = FinancialAmount::cents($line[$column]);
            }
            natcasesort($line['projects']);

            return $line;
        });
        $context = [
            'Período das distribuições' => self::dateLabel($filters['date_from']).' a '.self::dateLabel($filters['date_to']),
            'Projetos selecionados' => $projects->pluck('title')->implode(' · '),
        ];
        foreach (['associate_id' => ['Produtor', 'associate'], 'customer_id' => ['Cliente', 'customer'], 'organization_id' => ['Organização compradora', 'organization']] as $filter => [$label, $field]) {
            if (! empty($filters[$filter])) {
                $context[$label] = $rows->first()[$field];
            }
        }

        return self::presentation($rows, $filters['grouping']) + ['context' => $context];
    }

    public static function presentation(Collection $rows, string $grouping): array
    {
        $group = $grouping === 'customer' ? 'customer' : 'associate';
        $section = $grouping === 'customer' ? 'associate' : 'product';
        $rowLabel = $grouping === 'customer' ? 'product' : 'customer';

        return [
            'groups' => self::namedGroups($rows, $group)->map(fn (Collection $items) => [
                'name' => $items->first()[$group],
                'organization' => $group === 'customer' ? $items->first()['organization'] : null,
                'sections' => self::namedGroups($items, $section)->map(fn (Collection $sectionRows) => [
                    'name' => $sectionRows->first()[$section],
                    'rows' => $sectionRows->sortBy($rowLabel, SORT_NATURAL | SORT_FLAG_CASE)->values(),
                    'totals' => self::totals($sectionRows),
                ]),
                'totals' => self::totals($items),
            ]),
            'products' => self::namedGroups($rows, 'product')->map(fn (Collection $items) => [
                'name' => $items->first()['product'],
                'totals' => self::totals($items),
            ]),
            'totals' => self::totals($rows),
            'row_label' => $rowLabel,
        ];
    }

    public static function dateLabel(string $date): string
    {
        return substr($date, 8, 2).'/'.substr($date, 5, 2).'/'.substr($date, 0, 4);
    }

    private static function namedGroups(Collection $rows, string $field): Collection
    {
        return $rows->groupBy($field.'_id')
            ->sortBy(fn (Collection $group) => $group->first()[$field], SORT_NATURAL | SORT_FLAG_CASE)
            ->values();
    }

    private static function totals(Collection $rows): array
    {
        $totals = ['quantity' => [], 'count' => 0, 'gross' => '0.00', 'fees' => '0.00', 'net' => '0.00'];
        foreach ($rows as $row) {
            $unit = mb_strtolower($row['unit']);
            $totals['quantity'][$unit] ??= ['unit' => $row['unit'], 'value' => '0'];
            $totals['quantity'][$unit]['value'] = bcadd($totals['quantity'][$unit]['value'], $row['quantity'], 4);
            $totals['count'] += $row['count'];
            foreach (['gross', 'fees', 'net'] as $column) {
                $totals[$column] = bcadd($totals[$column], $row[$column], 2);
            }
        }
        ksort($totals['quantity']);

        return $totals;
    }

    private function distributions(int $tenantId, array $projectIds): Builder
    {
        // Same-tenant historical labels remain available even if those dimension records were archived.
        return ProductionDelivery::withoutGlobalScopes()->from('production_deliveries as distribution')
            ->join('production_deliveries as reception', fn (JoinClause $join) => $join
                ->on('reception.id', '=', 'distribution.parent_delivery_id')
                ->on('reception.tenant_id', '=', 'distribution.tenant_id')
                ->on('reception.sales_project_id', '=', 'distribution.sales_project_id')
                ->on('reception.associate_id', '=', 'distribution.associate_id')
                ->on('reception.product_id', '=', 'distribution.product_id')
                ->whereNull('reception.parent_delivery_id')->whereNull('reception.deleted_at')
                ->where('reception.status', DeliveryStatus::APPROVED->value))
            ->join('sales_projects as project', fn (JoinClause $join) => $join
                ->on('project.id', '=', 'distribution.sales_project_id')
                ->on('project.tenant_id', '=', 'distribution.tenant_id')->whereNull('project.deleted_at'))
            ->join('associates as associate', fn (JoinClause $join) => $join
                ->on('associate.id', '=', 'distribution.associate_id')->on('associate.tenant_id', '=', 'distribution.tenant_id'))
            ->join('products as product', fn (JoinClause $join) => $join
                ->on('product.id', '=', 'distribution.product_id')->on('product.tenant_id', '=', 'distribution.tenant_id'))
            ->join('customers as customer', fn (JoinClause $join) => $join
                ->on('customer.id', '=', 'distribution.customer_id')->on('customer.tenant_id', '=', 'distribution.tenant_id'))
            ->leftJoin('organizations as organization', fn (JoinClause $join) => $join
                ->on('organization.id', '=', 'customer.organization_id')->on('organization.tenant_id', '=', 'distribution.tenant_id'))
            ->leftJoin('tenant_user as membership', fn (JoinClause $join) => $join
                ->on('membership.user_id', '=', 'associate.user_id')->on('membership.tenant_id', '=', 'distribution.tenant_id'))
            ->where('distribution.tenant_id', $tenantId)
            ->whereIntegerInRaw('distribution.sales_project_id', $projectIds)
            ->whereNull('distribution.deleted_at')
            ->where('distribution.status', DeliveryStatus::APPROVED->value)
            ->where('distribution.quantity', '>', 0);
    }
}
