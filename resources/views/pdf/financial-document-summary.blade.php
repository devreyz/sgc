<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="utf-8">
    <title>Comprovante {{ $documentView['reference'] }}</title>
    <style>
        body { font-family: DejaVu Sans, sans-serif; color: #13251d; font-size: 11px; margin: 22px; }
        .head { border-bottom: 2px solid #173d32; padding-bottom: 12px; margin-bottom: 16px; }
        .head table { width: 100%; border-collapse: collapse; }
        .brand { font-size: 16px; font-weight: bold; color: #173d32; }
        .org { font-size: 11px; color: #4f6459; margin-top: 2px; }
        .ref { font-size: 10px; color: #4f6459; text-transform: uppercase; letter-spacing: 0.5px; }
        .number { font-size: 18px; font-weight: bold; color: #13251d; margin-top: 2px; }
        .qr { width: 88px; height: 88px; border: 1px solid #d5e0d8; padding: 4px; }
        .badge { display: inline-block; padding: 4px 10px; border-radius: 4px; font-size: 10px; font-weight: bold; margin-top: 6px; }
        .badge-success { background: #e6f4ee; color: #165b42; }
        .badge-warning { background: #fff7e8; color: #95691e; }
        .badge-danger { background: #fff0ef; color: #b42318; }
        .badge-info { background: #eff4ff; color: #2563eb; }
        .badge-neutral { background: #f0f5f1; color: #4f6459; }
        .summary { width: 100%; border-collapse: collapse; margin: 14px 0; }
        .summary td { width: 33.33%; border: 1px solid #d5e0d8; padding: 10px; background: #f6faf7; }
        .summary small { display: block; color: #4f6459; font-size: 9px; text-transform: uppercase; }
        .summary strong { display: block; font-size: 15px; margin-top: 3px; color: #13251d; }
        .grid { width: 100%; border-collapse: collapse; margin: 12px 0; }
        .grid th, .grid td { border: 1px solid #e1e9e3; padding: 7px 9px; text-align: left; }
        .grid th { background: #eef4f0; color: #173d32; font-size: 9px; text-transform: uppercase; }
        h2 { font-size: 12px; color: #173d32; margin: 16px 0 6px; border-bottom: 1px solid #e1e9e3; padding-bottom: 4px; }
        .foot { margin-top: 24px; padding-top: 8px; border-top: 1px solid #d5e0d8; font-size: 9px; color: #4f6459; }
    </style>
</head>
<body>
    <div class="head">
        <table>
            <tr>
                <td style="vertical-align: top;">
                    <div class="brand">Sinorb · Comprovante financeiro</div>
                    @if($tenant)
                        <div class="org">{{ $tenant->name }}</div>
                    @endif
                    <div class="ref" style="margin-top: 10px;">Código {{ $documentView['reference'] }}</div>
                    <div class="number">{{ $documentView['number'] }}</div>
                    <span class="badge badge-{{ $documentView['tone'] }}">{{ $documentView['human_status'] }}</span>
                </td>
                <td style="width: 104px; text-align: right; vertical-align: top;">
                    <img class="qr" src="{{ $qrDataUri }}" alt="QR Code">
                </td>
            </tr>
        </table>
    </div>

    <table class="summary">
        <tr>
            <td>
                <small>Valor total</small>
                <strong>R$ {{ number_format((float) $documentView['total'], 2, ',', '.') }}</strong>
            </td>
            <td>
                <small>Liquidado</small>
                <strong style="color: #165b42;">R$ {{ number_format((float) $documentView['paid'], 2, ',', '.') }}</strong>
            </td>
            <td>
                <small>Saldo</small>
                <strong style="color: #95691e;">R$ {{ number_format((float) $documentView['balance'], 2, ',', '.') }}</strong>
            </td>
        </tr>
    </table>

    <h2>Dados do documento</h2>
    <table class="grid">
        <tr>
            <th style="width: 28%;">Tipo</th>
            <td>{{ $documentView['kind'] }}</td>
        </tr>
        <tr>
            <th>Parte relacionada</th>
            <td>{{ $documentView['party'] }}</td>
        </tr>
        <tr>
            <th>Origem</th>
            <td>{{ $documentView['project'] ?: '—' }}</td>
        </tr>
        <tr>
            <th>Emissão</th>
            <td>{{ $documentView['issued_at']?->format('d/m/Y H:i') ?? '—' }}</td>
        </tr>
        <tr>
            <th>Revisão</th>
            <td>Versão {{ $documentView['revision'] }}</td>
        </tr>
    </table>

    @if(count($documentView['payments'] ?? []))
        <h2>Histórico de pagamentos</h2>
        <table class="grid">
            <thead>
                <tr>
                    <th>Data</th>
                    <th>Método</th>
                    <th>Documento</th>
                    <th style="text-align: right;">Valor</th>
                </tr>
            </thead>
            <tbody>
                @foreach($documentView['payments'] as $payment)
                    <tr>
                        <td>{{ $payment->payment_date ? \Carbon\Carbon::parse($payment->payment_date)->format('d/m/Y') : '—' }}</td>
                        <td>{{ $payment->payment_method instanceof \BackedEnum ? $payment->payment_method->value : ($payment->payment_method ?: '—') }}</td>
                        <td>{{ $payment->document_number ?: '—' }}</td>
                        <td style="text-align: right;">R$ {{ number_format((float) $payment->amount, 2, ',', '.') }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    @endif

    <div class="foot">
        Autenticação verificável em: {{ $verificationUrl }}<br>
        Emitido pelo Sinorb em {{ now()->format('d/m/Y H:i') }}.
    </div>
</body>
</html>
