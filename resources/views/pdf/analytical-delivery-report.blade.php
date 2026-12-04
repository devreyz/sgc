@extends('pdf.partials.header')
@section('extra-styles')
    @php
        $suppress_internal_footer = true;
        $theme = ($system_pdf_template ?? null)
            ? \App\Models\DocumentTemplate::getThemeColors($system_pdf_template->color_theme ?? 'org', $tenant->primary_color, $tenant->accent_color)
            : ['primary' => '#244c35'];
        $reportColor = preg_match('/^#[a-f0-9]{6}$/i', $theme['primary']) ? $theme['primary'] : '#244c35';
        $reportSize = 9 * (($table_scale ?? 100) / 100);
    @endphp
    .info-box.analytics-context { border-left-color: {{ $reportColor }} !important; padding: 6px 8px; margin-bottom: 10px; }
    .section-title.analytics-heading { border-left-color: {{ $reportColor }} !important; page-break-after: avoid; }
    table.analytics-table { table-layout: auto; margin: 8px 0; }
    table.analytics-table.analytics-detail { overflow-wrap: break-word; }
    table.analytics-table thead { display: table-header-group; }
    table.data-table.analytics-table thead th,
    table.data-table.analytics-table tbody td { font-size: {{ $reportSize }}px !important; padding: 4px 5px !important; }
    table.data-table.analytics-table thead th.analytics-group {
        font-size: {{ $reportSize + 2 }}px !important;
        border-top: 2px solid {{ $reportColor }} !important;
    }
    table.data-table.analytics-table tbody tr.analytics-section-start td { border-top: 1.5px solid #9ba8a0 !important; }
    table.data-table.analytics-table tbody td.analytics-continuation,
    .analytics-organization { color: #526159 !important; }
    .analytics-organization { display: block; font-size: {{ max(7, $reportSize - 1) }}px; }
    table.data-table.analytics-table tbody tr.analytics-subtotal td { font-weight: bold; background: #f3f5f4 !important; }
    table.analytics-table .analytics-number { text-align: right; }
@endsection

@section('content')
@php
    $reportClass = \App\Services\Accounting\AnalyticalDeliveryReport::class;
    $labels = $reportClass::COLUMNS;
    $selectedColumns = array_values(array_intersect($report_columns ?? $visible_columns ?? array_keys($labels), array_keys($labels)));
    $byCustomer = $report['row_label'] === 'product';
    $showOrganization = in_array('organization', $selectedColumns, true);
    $detailColumns = ['product'];
    if (in_array('dates', $selectedColumns, true)) {
        $detailColumns[] = 'dates';
    }
    $detailColumns[] = 'customer';
    if ($byCustomer) {
        $detailColumns[] = 'associate';
    }
    $detailColumns = [...$detailColumns, ...array_diff($selectedColumns, ['organization', 'dates'])];
    $detailLabels = [
        'product' => 'Produto', 'customer' => $showOrganization ? 'Cliente / Organização' : 'Cliente',
        'associate' => 'Produtor', 'dates' => 'Datas', 'quantity' => 'Qtd.',
        'unit_price' => 'Vlr. unit.', 'gross' => 'Vlr. bruto', 'fees' => 'Taxas', 'net' => 'Vlr. líquido',
        'projects' => 'Projetos', 'count' => 'Nº dist.',
    ];
    $columnWeights = ['product' => 27, 'customer' => 32, 'associate' => 23, 'dates' => 19, 'projects' => 22, 'count' => 8];
    $totalWeight = array_sum(array_map(fn ($column) => $columnWeights[$column] ?? 13, $detailColumns));
    $totalColumns = array_intersect($selectedColumns, $reportClass::TOTAL_COLUMNS);
    $moneyColumns = ['unit_price', 'gross', 'fees', 'net'];
    $numericColumns = [...$moneyColumns, 'quantity', 'count'];
    $show = fn (string $section): bool => !isset($visible_sections) || in_array($section, $visible_sections, true);
    $decimalLabel = fn (string $value, int $scale): string => \App\Support\Decimal::format(
        \App\Support\Decimal::of($value), $scale, \Brick\Math\RoundingMode::HalfUp,
    );
    $quantityLabel = function (string $value, string $unit) use ($decimalLabel): string {
        $decimals = str_ends_with($value, '0') ? 3 : 4;

        return $decimalLabel($value, $decimals).' '.$unit;
    };
    $moneyLabel = fn (string $value, int $decimals = 2): string => 'R$ '.$decimalLabel($value, $decimals);
    $totalLabel = fn (array $totals, string $column): string => match ($column) {
        'quantity' => collect($totals['quantity'])->map(fn ($unit) => $quantityLabel($unit['value'], $unit['unit']))->implode(' + '),
        'count' => number_format($totals['count'], 0, ',', '.'),
        'gross', 'fees', 'net' => $moneyLabel($totals[$column]),
        default => '',
    };
    $rowValue = fn (array $row, string $column): string => match ($column) {
        'quantity' => $quantityLabel($row['quantity'], $row['unit']),
        'count' => number_format($row['count'], 0, ',', '.'),
        'gross', 'fees', 'net' => $moneyLabel($row[$column]),
        'unit_price' => $row['unit_price'] === null ? 'Variável' : $moneyLabel($row['unit_price'], str_ends_with($row['unit_price'], '00') ? 2 : 4),
        'projects' => implode(' · ', $row['projects']),
        'dates' => $reportClass::dateLabel($row['date_from'])
            .($row['date_from'] === $row['date_to'] ? '' : ' a '.$reportClass::dateLabel($row['date_to'])),
    };
    $columnClass = fn (string $column): string => in_array($column, $numericColumns, true) ? 'analytics-number' : '';
@endphp

@if ($show('context'))
    <div class="info-box analytics-context">
        <table>
            @foreach ($report['context'] as $label => $value)
                <tr><td class="label">{{ $label }}</td><td>{{ $value }}</td></tr>
            @endforeach
        </table>
    </div>
@endif

@if ($show('detail'))
    @foreach ($report['groups'] as $group)
        <table class="data-table analytics-table analytics-detail">
            <thead>
                <tr><th class="analytics-group" colspan="{{ count($detailColumns) }}">
                    {{ $group['name'] }}
                </th></tr>
                <tr>
                    @foreach ($detailColumns as $column)
                        <th class="{{ $columnClass($column) }}" style="width: {{ round(100 * ($columnWeights[$column] ?? 13) / $totalWeight, 2) }}%">{{ $detailLabels[$column] }}</th>
                    @endforeach
                </tr>
            </thead>
            <tbody>
                @foreach ($group['sections'] as $section)
                    @foreach ($section['rows'] as $row)
                        @php($firstInSection = $loop->first)
                        <tr class="{{ $firstInSection ? 'analytics-section-start' : '' }}">
                            @foreach ($detailColumns as $column)
                                @if ($column === 'product')
                                    <td class="{{ !$byCustomer && !$firstInSection ? 'analytics-continuation' : '' }}">
                                        @if ($byCustomer || $firstInSection)
                                            <strong>{{ $row['product'] }}</strong>
                                        @else
                                            {{ $row['product'] }}
                                        @endif
                                    </td>
                                @elseif ($column === 'customer')
                                    <td>
                                        {{ $row['customer'] }}
                                        @if ($showOrganization && filled($row['organization']) && $row['organization'] !== $row['customer'])
                                            <span class="analytics-organization">{{ $row['organization'] }}</span>
                                        @endif
                                    </td>
                                @elseif ($column === 'associate')
                                    <td>{{ $row['associate'] }}</td>
                                @else
                                    <td class="{{ $columnClass($column) }}">{{ $rowValue($row, $column) }}</td>
                                @endif
                            @endforeach
                        </tr>
                    @endforeach
                    @if ($totalColumns && $section['rows']->count() > 1 && $group['sections']->count() > 1)
                        <tr class="analytics-subtotal">
                            <td>Subtotal · {{ $section['name'] }}</td>
                            @foreach (array_slice($detailColumns, 1) as $column)
                                <td class="{{ $columnClass($column) }}">{{ $totalLabel($section['totals'], $column) }}</td>
                            @endforeach
                        </tr>
                    @endif
                @endforeach
                @if (count($totalColumns))
                    <tr class="analytics-subtotal">
                        <td>Total · {{ $group['name'] }}</td>
                        @foreach (array_slice($detailColumns, 1) as $column)
                            <td class="{{ $columnClass($column) }}">{{ $totalLabel($group['totals'], $column) }}</td>
                        @endforeach
                    </tr>
                @endif
            </tbody>
        </table>
    @endforeach
@endif

@if (count($totalColumns) && ($show('products') || $show('totals')))
    @if ($show('products'))
        <h2 class="section-title analytics-heading">Totais por produto</h2>
    @endif
    <table class="data-table analytics-table">
        <thead>
            <tr>
                <th>{{ $show('products') ? 'Produto' : 'Resumo' }}</th>
                @foreach ($totalColumns as $column)
                    <th class="{{ $columnClass($column) }}">{{ $labels[$column] }}</th>
                @endforeach
            </tr>
        </thead>
        <tbody>
            @if ($show('products'))
                @foreach ($report['products'] as $product)
                    <tr>
                        <td>{{ $product['name'] }}</td>
                        @foreach ($totalColumns as $column)
                            <td class="{{ $columnClass($column) }}">{{ $totalLabel($product['totals'], $column) }}</td>
                        @endforeach
                    </tr>
                @endforeach
            @endif
            @if ($show('totals'))
                <tr class="analytics-subtotal">
                    <td>Total geral</td>
                    @foreach ($totalColumns as $column)
                        <td class="{{ $columnClass($column) }}">{{ $totalLabel($report['totals'], $column) }}</td>
                    @endforeach
                </tr>
            @endif
        </tbody>
    </table>
    @if ($show('totals'))
        @php($residues = collect($report['totals']['precision'] ?? [])->filter(fn ($value, $column) => in_array($column, $totalColumns, true) && $value['difference'] !== '0.00'))
        @if ($residues->isNotEmpty())
            <p>Diferença entre o total geral e a soma das linhas detalhadas arredondadas:
                {{ $residues->map(fn ($value, $column) => $labels[$column].' '.$moneyLabel($value['difference']))->implode(' · ') }}.
            </p>
        @endif
    @endif
@endif
@endsection
