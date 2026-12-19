<!doctype html>
<html lang="pt-BR">
<head><meta charset="utf-8"><title>{{ $reportTitle ?? 'Relatório de pré-transmissão PAA' }}</title>
    @php
        $ink = preg_match('/^#[a-f0-9]{6}$/iD', $system_pdf_primary_color ?? '') ? $system_pdf_primary_color : '#223b2e';
    @endphp
    <style>
        @include('pdf.partials.theme')
        body { font: 10pt DejaVu Sans, sans-serif; color: {{ $ink }}; }
        h1 { font-size: 17pt; margin: 0 0 .4em; }
        h2 { margin: 1em 0 .4em; font-size: 11pt; page-break-after: avoid; }
        p { margin: .35em 0; }
        table { width: 100%; border-collapse: collapse; font-size: {{ 10 * ($table_scale ?? 100) / 100 }}pt; }
        thead { display: table-header-group; }
        tr { page-break-inside: avoid; }
        td, th { border-bottom: 1px solid #ccd9d0; padding: 5px; text-align: left; }
        th { background: #e8efe9; }
        .number { text-align: right; white-space: nowrap; }
    </style>
</head><body>
@php
    $format = \App\Services\Documents\ProgramDeliveryReport::decimal(...);
    $date = \App\Services\Accounting\AnalyticalDeliveryReport::dateLabel(...);
@endphp
<h1>{{ $reportTitle ?? 'Relatório de pré-transmissão PAA' }}</h1>
<p>Conferência interna · Sinorb</p>
@if($is_system_pdf_sample ?? false)<p><strong>Amostra sem valor documental</strong></p>@endif
<p><strong>{{ $tenant->name }}</strong> · {{ $report['project'] }}</p>
@if($report['contract'])<p>Contrato {{ $report['contract'] }}</p>@endif
<p>{{ $date($report['date_from']) }} a {{ $date($report['date_to']) }}</p>
@foreach($report['members'] as $member)
    <h2>{{ $member['name'] }} · CPF {{ preg_replace('/^(\d{3})(\d{3})(\d{3})(\d{2})$/', '$1.$2.$3-$4', $member['cpf']) }}</h2>
    <table>
        <thead><tr><th>Produto</th><th>Unidade</th><th class="number">Quantidade</th><th class="number">Valor unitário</th><th class="number">Valor bruto</th></tr></thead>
        <tbody>
        @foreach($member['rows'] as $line)
            <tr><td>{{ $line['product'] }}</td><td>{{ $line['unit'] }}</td><td class="number">{{ $format($line['quantity'], 4) }}</td>
                <td class="number">R$ {{ $format($line['price'], 4) }}</td><td class="number">R$ {{ $format($line['gross'], 2) }}</td></tr>
        @endforeach
        <tr><th colspan="4">Total do fornecedor</th><th class="number">R$ {{ $format($member['total'], 2) }}</th></tr>
        </tbody>
    </table>
@endforeach
<p class="number"><strong>Total bruto geral · R$ {{ $format($report['total'], 2) }}</strong></p>
</body></html>
