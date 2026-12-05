<?php

namespace App\Services\Accounting;

use App\Enums\DeliveryStatus;
use App\Models\ProductionDelivery;
use App\Models\SalesProject;
use App\Services\ProjectFinancialPolicyResolver;
use Illuminate\Support\Facades\DB;
use App\Support\Decimal;
use App\Support\FinancialPrecisionPolicy;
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
        $policies = app(ProjectFinancialPolicyResolver::class);
        $projectPolicies = $projects->filter(fn (SalesProject $project) => (int) $project->tenant_id === $tenantId)
            ->keyBy('id')->map(fn (SalesProject $project) => $policies->resolve($project, $tenantId, 'analytical_delivery'));
        if ($projectPolicies->contains(fn (FinancialPrecisionPolicy $policy) => $policy->usesConab())) {
            return DB::transaction(fn () => $this->buildReport($tenantId, $projectPolicies, $filters));
        }

        return $this->buildReport($tenantId, $projectPolicies, $filters);
    }

    private function buildReport(int $tenantId, Collection $projectPolicies, array $filters): array
    {
        $lines = [];
        $scope = $this->distributions($tenantId, $projectPolicies->keys()->all())
            ->whereBetween('distribution.delivery_date', [$filters['date_from'], $filters['date_to']])
            ->when($filters['associate_id'] ?? null, fn ($query, $id) => $query->where('distribution.associate_id', $id))
            ->when($filters['customer_id'] ?? null, fn ($query, $id) => $query->where('distribution.customer_id', $id))
            ->when($filters['organization_id'] ?? null, fn ($query, $id) => $query->where('organization.id', $id));
        $compatibleProjects = $projectPolicies->filter(fn (FinancialPrecisionPolicy $policy) => $policy->usesConab())->keys()->all();
        $factors = [];
        if ($compatibleProjects !== []) {
            $source = (clone $scope)->whereIntegerInRaw('distribution.sales_project_id', $compatibleProjects)
                ->orderBy('distribution.id')->limit(10001)->get([
                    'distribution.sales_project_id', 'distribution.associate_id', 'distribution.customer_id',
                    'distribution.product_id', 'distribution.quantity', 'distribution.unit_price',
                ]);
            if ($source->count() > 10000) {
                throw ValidationException::withMessages(['report' => 'Reduza o período para até 10.000 distribuições no cálculo CONAB.']);
            }
            foreach ($source as $row) {
                if ($row->unit_price === null || ! Decimal::of($row->unit_price)->isPositive()) {
                    throw ValidationException::withMessages(['report' => 'Há distribuições sem preço válido para o cálculo CONAB.']);
                }
                $key = implode(':', [$row->associate_id, $row->customer_id, $row->product_id]);
                $factors[$row->sales_project_id][$key][] = [$row->quantity, $row->unit_price];
            }
        }
        $query = $scope
            ->groupBy('distribution.associate_id', 'distribution.customer_id', 'distribution.product_id', 'distribution.sales_project_id')
            ->select('distribution.associate_id', 'distribution.customer_id', 'distribution.product_id', 'distribution.sales_project_id')
            ->selectRaw('
                MAX(project.title) as project_title,
                MAX(membership.tenant_name) as member_name,
                MAX(customer.name) as customer_name, MAX(customer.trade_name) as trade_name,
                MAX(product.name) as product_name, MAX(product.unit) as unit,
                MAX(organization.name) as organization_name, MAX(organization.short_name) as organization_short_name,
                MIN(distribution.delivery_date) as date_from, MAX(distribution.delivery_date) as date_to,
                COUNT(*) as distribution_count, SUM(distribution.quantity) as quantity,
                MIN(distribution.unit_price) as unit_price, MAX(distribution.unit_price) as max_price,
                SUM(distribution.quantity * distribution.unit_price) as gross_total,
                SUM(COALESCE(distribution.admin_fee_amount, 0)) as fee_total,
                SUM(COALESCE(distribution.net_value,
                    distribution.quantity * distribution.unit_price - COALESCE(distribution.admin_fee_amount, 0))) as net_total
            ')
            ->withCasts([
                'max_price' => 'decimal:4', 'gross_total' => 'decimal:8', 'fee_total' => 'decimal:4', 'net_total' => 'decimal:8',
            ]);
        $includedProjects = [];

        foreach ($query->cursor() as $distribution) {
            $key = implode(':', [$distribution->associate_id, $distribution->customer_id, $distribution->product_id]);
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
                    'quantity' => '0', 'gross' => '0', 'mathematical_gross' => '0', 'fees' => '0', 'net' => '0', 'count' => 0,
                    'projects' => [], 'date_from' => $distribution->date_from, 'date_to' => $distribution->date_to,
                    'unit_price' => $distribution->unit_price,
                ];
            }

            $line = &$lines[$key];
            $policy = $projectPolicies[$distribution->sales_project_id];
            $usesConab = $policy->usesConab();
            $gross = $usesConab
                ? (string) $policy->gross(Decimal::of($distribution->gross_total), $factors[$distribution->sales_project_id][$key] ?? [])
                : $distribution->gross_total;
            $line['quantity'] = bcadd($line['quantity'], $distribution->quantity, 4);
            $line['mathematical_gross'] = bcadd($line['mathematical_gross'], $distribution->gross_total, 8);
            $line['gross'] = bcadd($line['gross'], $gross, 8);
            $line['fees'] = bcadd($line['fees'], $distribution->fee_total, 4);
            $line['net'] = bcadd($line['net'], $usesConab ? bcsub($gross, $distribution->fee_total, 8) : $distribution->net_total, 8);
            $line['count'] += (int) $distribution->distribution_count;
            $line['projects'][$distribution->sales_project_id] = $distribution->project_title;
            $includedProjects[$distribution->sales_project_id] = $distribution->project_title;
            $line['date_from'] = min($line['date_from'], $distribution->date_from);
            $line['date_to'] = max($line['date_to'], $distribution->date_to);
            if ($line['unit_price'] !== $distribution->unit_price || $distribution->unit_price !== $distribution->max_price) {
                $line['unit_price'] = null;
            }
            unset($line);
        }

        if ($lines === []) {
            throw ValidationException::withMessages(['report' => 'Nenhuma distribuição aprovada corresponde aos filtros selecionados.']);
        }

        $projectPolicies = $projectPolicies->only(array_keys($includedProjects));
        $policy = $projectPolicies->first();
        $rows = collect($lines)->map(function (array $line) use ($policy): array {
            foreach (['gross', 'fees', 'net'] as $column) {
                $line['exact'][$column] = $line[$column];
                $line[$column] = (string) $policy->round(Decimal::of($line[$column]));
            }
            natcasesort($line['projects']);

            return $line;
        });
        natcasesort($includedProjects);
        $context = [
            'Período das distribuições' => self::dateLabel($filters['date_from']).' a '.self::dateLabel($filters['date_to']),
            'Projetos com distribuições' => implode(' · ', $includedProjects),
            'Método de cálculo' => $projectPolicies->pluck('profile')->unique()
                ->map(fn (string $profile) => str_replace('_', ' ', $profile))->implode(' · '),
        ];
        foreach (['associate_id' => ['Produtor', 'associate'], 'customer_id' => ['Cliente', 'customer'], 'organization_id' => ['Organização compradora', 'organization']] as $filter => [$label, $field]) {
            if (! empty($filters[$filter])) {
                $context[$label] = $rows->first()[$field];
            }
        }

        $report = self::presentation($rows, $filters['grouping'], $policy);
        if ($projectPolicies->count() > 1) {
            unset($report['precision_policy']['project_type'], $report['precision_policy']['approval_reference']);
            if ($projectPolicies->pluck('profile')->unique()->count() > 1) {
                unset($report['precision_policy']['profile'], $report['precision_policy']['compatibility_boundary_scale'],
                    $report['precision_policy']['compatibility_formatter']);
            }
        }

        return $report + [
            'context' => $context,
            'project_precision_policies' => $projectPolicies->map(fn (FinancialPrecisionPolicy $projectPolicy) => $projectPolicy->metadata())->all(),
        ];
    }

    public static function presentation(Collection $rows, string $grouping, ?FinancialPrecisionPolicy $policy = null): array
    {
        $policy ??= FinancialPrecisionPolicy::analyticalDelivery();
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
                    'totals' => self::totals($sectionRows, $policy),
                ]),
                'totals' => self::totals($items, $policy),
            ]),
            'products' => self::namedGroups($rows, 'product')->map(fn (Collection $items) => [
                'name' => $items->first()['product'],
                'totals' => self::totals($items, $policy),
            ]),
            'totals' => self::totals($rows, $policy),
            'row_label' => $rowLabel,
            'precision_policy' => $policy->metadata(),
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

    private static function totals(Collection $rows, FinancialPrecisionPolicy $policy): array
    {
        $totals = ['quantity' => [], 'count' => 0];
        foreach ($rows as $row) {
            $unit = mb_strtolower($row['unit']);
            $totals['quantity'][$unit] ??= ['unit' => $row['unit'], 'value' => '0'];
            $totals['quantity'][$unit]['value'] = bcadd($totals['quantity'][$unit]['value'], $row['quantity'], 4);
            $totals['count'] += $row['count'];
        }
        ksort($totals['quantity']);

        foreach (['gross', 'fees', 'net'] as $column) {
            $comparison = $policy->compareAggregation($rows->map(fn (array $row) => $row['exact'][$column] ?? $row[$column]));
            $totals[$column] = $comparison['rounded_total'];
            $totals['precision'][$column] = $comparison;
            if ($column === 'gross') {
                $totals['precision'][$column]['mathematical_gross'] = (string) Decimal::sum(
                    $rows->map(fn (array $row) => $row['mathematical_gross'] ?? $row['exact'][$column] ?? $row[$column]),
                );
            }
        }

        return $totals;
    }

    public function distributions(int $tenantId, array $projectIds): Builder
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
