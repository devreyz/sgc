@php
    $associateTerm = $tenant?->associateTerm() ?? 'Associado';
    $sections = $visible_sections ?? ['associate_info', 'payments', 'financial'];
    $receiptDates = $receipt_dates ?? [];
    $headings = ['date' => 'Data', 'method' => 'Forma', 'reference' => 'Documento', 'value' => 'Valor'];
    $columns = array_values(array_intersect(array_keys($headings), $visible_columns ?? array_keys($headings)));
    if (($receiptDates['transaction_mode'] ?? '') === 'hidden') {
        $columns = array_values(array_diff($columns, ['date']));
    }
    $money = fn ($value) => 'R$ '.number_format((float) $value, 2, ',', '.');
    $scale = ($table_scale ?? 100) / 100;
@endphp
<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="UTF-8">
    <style>
        body { font-family: DejaVu Sans, sans-serif; color: #1f2937; font-size: 11px; margin: 32px; }
        h1 { font-size: 18px; margin: 0 0 4px; }
        .muted { color: #6b7280; }
        .summary { margin: 18px 0; padding: 12px; border: 1px solid #d1d5db; }
        table { width: 100%; border-collapse: collapse; }
        th, td { border: 1px solid #d1d5db; padding: {{ 7 * $scale }}px; font-size: {{ 11 * $scale }}px; text-align: left; }
        th { background: #f3f4f6; }
        .right { text-align: right; }
        @include('pdf.partials.theme')
    </style>
</head>
<body>
    <h1>Comprovante de pagamentos</h1>
    <div class="muted">{{ $tenant->name }} — Comprovante {{ $receipt->formatted_number }}</div>
    @if($show_issued_date ?? true)
        <div class="muted">Data de emissão: {{ \App\Services\ReceiptDatePresentation::issue($receipt->issued_at ?? today(), $receiptDates) }}</div>
    @endif
    @if(in_array('associate_info', $sections, true) || in_array('financial', $sections, true))
        <div class="summary">
            @if(in_array('associate_info', $sections, true))
                <strong>{{ $associateTerm }}:</strong> {{ $associate->display_name }}<br>
                <strong>Projeto:</strong> {{ $project->title }}<br>
            @endif
            @if(in_array('financial', $sections, true))
                <strong>Total líquido:</strong> {{ $money($receipt->total_net) }}<br>
                <strong>Total pago:</strong> {{ $money($receipt->amount_paid) }}
            @endif
        </div>
    @endif
    @if($columns && in_array('payments', $sections, true))
        <table>
            <thead><tr>@foreach($columns as $column)<th @class(['right' => $column === 'value'])>{{ $headings[$column] }}</th>@endforeach</tr></thead>
            <tbody>
            @forelse($payments as $payment)
                <tr>
                    @foreach($columns as $column)
                        <td @class(['right' => $column === 'value'])>{{ match($column) {
                            'date' => \App\Services\ReceiptDatePresentation::transaction($payment->payment_date, $receiptDates),
                            'method' => $payment->payment_method ?: 'Não informado',
                            'reference' => $payment->document_number ?: '—',
                            'value' => $money($payment->amount),
                        } }}</td>
                    @endforeach
                </tr>
            @empty
                <tr><td colspan="{{ count($columns) }}">Pagamento integral registrado no comprovante.</td></tr>
            @endforelse
            </tbody>
        </table>
    @endif
    @if(in_array('signature', $sections, true))
        <p style="margin-top:36px;text-align:center">________________________________<br>Assinatura</p>
    @endif
</body>
</html>
