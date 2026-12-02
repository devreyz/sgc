@extends('pdf.partials.header')

@section('extra-styles')
    @php
        $theme = ($system_pdf_template ?? null)
            ? \App\Models\DocumentTemplate::getThemeColors($system_pdf_template->color_theme ?? 'org', $tenant->primary_color, $tenant->accent_color)
            : ['primary' => '#244c35'];
        $reportColor = preg_match('/^#[a-f0-9]{6}$/i', $theme['primary']) ? $theme['primary'] : '#244c35';
        $reportSize = 9 * (($table_scale ?? 100) / 100);
    @endphp
    .info-box.analytics-context { border-left-color: {{ $reportColor }} !important; padding: 6px 8px; margin-bottom: 10px; }
    .section-title.analytics-heading { border-left-color: {{ $reportColor }} !important; page-break-after: avoid; }
    table.analytics-table { table-layout: auto; margin: 8px 0; }
    table.analytics-table thead { display: table-header-group; }
    table.data-table.analytics-table thead th,
    table.data-table.analytics-table tbody td { font-size: {{ $reportSize }}px !important; padding: 4px 5px !important; }
    table.data-table.analytics-table thead th.analytics-group {
        font-size: {{ $reportSize + 2 }}px !important;
        border-top: 2px solid {{ $reportColor }} !important;
    }
    table.data-table.analytics-table tbody tr td.analytics-section { background: #eef2ef !important; font-weight: bold; }
    tr.analytics-section-row { page-break-after: avoid; }
    table.data-table.analytics-table tbody tr.analytics-subtotal td { font-weight: bold; background: #f3f5f4 !important; }
    table.analytics-table .analytics-number { text-align: right; }
    table.analytics-table tbody td.analytics-money { white-space: nowrap; }
@endsection

@section('content')
@php
    $reportClass = \App\Services\Accounting\AnalyticalDeliveryReport::class;
    $labels = $reportClass::COLUMNS;
    $selectedColumns = array_values(array_intersect($report_columns ?? $visible_columns ?? array_keys($labels), array_keys($labels)));
    $detailColumns = $report['row_label'] === 'product'
        ? array_values(array_diff($selectedColumns, ['organization']))
        : $selectedColumns;
    $totalColumns = array_intersect($selectedColumns, $reportClass::TOTAL_COLUMNS);
    $moneyColumns = ['unit_price', 'gross', 'fees', 'net'];
    $numericColumns = [...$moneyColumns, 'quantity', 'count'];
    $show = fn (string $section): bool => !isset($visible_sections) || in_array($section, $visible_sections, true);
    $quantityLabel = function (string $value, string $unit): string {
        $decimals = str_ends_with($value, '0') ? 3 : 4;

        return number_format((float) $value, $decimals, ',', '.').' '.$unit;
    };
    $moneyLabel = fn (string $value, int $decimals = 2): string => 'R$ '.number_format((float) $value, $decimals, ',', '.');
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
        'organization' => $row['organization'] ?? '—',
        'projects' => implode(' · ', $row['projects']),
        'dates' => $reportClass::dateLabel($row['date_from'])
            .($row['date_from'] === $row['date_to'] ? '' : ' a '.$reportClass::dateLabel($row['date_to'])),
    };
    $columnClass = fn (string $column): string => in_array($column, $moneyColumns, true)
        ? 'analytics-number analytics-money'
        : (in_array($column, $numericColumns, true) ? 'analytics-number' : '');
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
        <table class="data-table analytics-table">
            <thead>
                <tr><th class="analytics-group" colspan="{{ count($detailColumns) + 1 }}">
                    {{ $group['name'] }}
                    @if ($group['organization'] && in_array('organization', $selectedColumns, true))
                        · {{ $group['organization'] }}
                    @endif
                </th></tr>
                <tr>
                    <th>{{ $report['row_label'] === 'product' ? 'Produto' : 'Cliente' }}</th>
                    @foreach ($detailColumns as $column)
                        <th class="{{ $columnClass($column) }}">{{ $labels[$column] }}</th>
                    @endforeach
                </tr>
            </thead>
            <tbody>
                @foreach ($group['sections'] as $section)
                    <tr class="analytics-section-row"><td class="analytics-section" colspan="{{ count($detailColumns) + 1 }}">{{ $section['name'] }}</td></tr>
                    @foreach ($section['rows'] as $row)
                        <tr>
                            <td>{{ $row[$report['row_label']] }}</td>
                            @foreach ($detailColumns as $column)
                                <td class="{{ $columnClass($column) }}">{{ $rowValue($row, $column) }}</td>
                            @endforeach
                        </tr>
                    @endforeach
                    @if ($totalColumns && $section['rows']->count() > 1 && $group['sections']->count() > 1)
                        <tr class="analytics-subtotal">
                            <td>Subtotal · {{ $section['name'] }}</td>
                            @foreach ($detailColumns as $column)
                                <td class="{{ $columnClass($column) }}">{{ $totalLabel($section['totals'], $column) }}</td>
                            @endforeach
                        </tr>
                    @endif
                @endforeach
                @if (count($totalColumns))
                    <tr class="analytics-subtotal">
                        <td>Total · {{ $group['name'] }}</td>
                        @foreach ($detailColumns as $column)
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
@endif
@endsection
