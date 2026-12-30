@php
    $total = (float) ($documentView['total'] ?? 0);
    $paid = (float) ($documentView['paid'] ?? 0);
    $balance = (float) ($documentView['balance'] ?? 0);
    $pct = $total > 0 ? min(100, max(0, (int) round(($paid / $total) * 100))) : ($balance <= 0 ? 100 : 0);

    $tone = (string) ($documentView['tone'] ?? 'neutral');
    $toneColors = match ($tone) {
        'success' => ['bg' => '#E8F3EC', 'fg' => '#14532D', 'border' => '#B8D8C3'],
        'warning' => ['bg' => '#FDF4E3', 'fg' => '#92400E', 'border' => '#EBD09B'],
        'danger' => ['bg' => '#FDECEC', 'fg' => '#991B1B', 'border' => '#F0BEBE'],
        'info' => ['bg' => '#EAF2FE', 'fg' => '#1E40AF', 'border' => '#BDD4FA'],
        default => ['bg' => '#F1F4F2', 'fg' => '#3B4B43', 'border' => '#D4DDD8'],
    };

    $tenantName = trim((string) ($tenant?->name ?: 'Sinorb'));
    $legalName = trim((string) ($tenant?->legal_name ?? ''));
    $showLegalName = $legalName !== ''
        && ! \Illuminate\Support\Str::contains(mb_strtolower($legalName), mb_strtolower($tenantName));

    $tenantInitials = collect(preg_split('/\s+/u', $tenantName) ?: [])
        ->filter()
        ->take(2)
        ->map(fn ($part) => \Illuminate\Support\Str::upper(\Illuminate\Support\Str::substr($part, 0, 1)))
        ->implode('') ?: 'SN';

    $cityState = trim(implode(' - ', array_filter([$tenant?->city, $tenant?->state])));
    $metaLine1 = array_filter([
        $tenant?->cnpj ? 'CNPJ '.$tenant->cnpj : null,
        $cityState !== '' ? $cityState : null,
        $tenant?->phone ?: $tenant?->mobile,
    ]);
    $addressLine = trim(implode(', ', array_filter([$tenant?->address, $tenant?->address_number])));
    $metaLine2 = array_filter([
        $addressLine !== '' ? $addressLine : null,
        $tenant?->neighborhood ?: null,
        $tenant?->email ?: null,
    ]);

    $payments = collect($documentView['payments'] ?? []);
    $checks = collect($documentView['checks'] ?? []);
    $pendingCheck = $documentView['pending_check'] ?? null;

    $isCurrent = (bool) ($documentView['is_current'] ?? true);
    $isEquivalent = (bool) ($documentView['is_equivalent_to_current'] ?? false);
    $isObsolete = ! $isCurrent && ! $isEquivalent;
    $generatedAt = $generatedAt ?? now('America/Sao_Paulo');
    $methodLabels = $methodLabels ?? [];

    $resolveMethod = static function ($payment) use ($methodLabels): string {
        $event = $payment->paymentEvent ?? null;
        $raw = $payment->payment_method ?? $event?->payment_method ?? null;
        if ($raw instanceof \BackedEnum) {
            if (method_exists($raw, 'getLabel')) {
                return (string) $raw->getLabel();
            }
            $raw = $raw->value;
        }
        $key = strtolower(trim((string) $raw));
        if ($key === '') {
            return 'Pagamento';
        }

        return $methodLabels[$key] ?? ucfirst(str_replace('_', ' ', $key));
    };

    $checkStatusMeta = static function (?string $status): array {
        return match ($status) {
            'delivered' => ['label' => 'Entregue', 'bg' => '#E8F3EC', 'fg' => '#14532D', 'border' => '#B8D8C3'],
            'cancelled' => ['label' => 'Cancelado', 'bg' => '#FDECEC', 'fg' => '#991B1B', 'border' => '#F0BEBE'],
            default => ['label' => 'Emitido (aguardando entrega)', 'bg' => '#FDF4E3', 'fg' => '#92400E', 'border' => '#EBD09B'],
        };
    };

    $issuedAt = $documentView['issued_at'] ?? null;
    $issuedLabel = $issuedAt instanceof \Carbon\CarbonInterface
        ? $issuedAt->format('d/m/Y H:i')
        : ($issuedAt ? \Carbon\Carbon::parse($issuedAt)->format('d/m/Y H:i') : '—');
@endphp
<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="utf-8">
    <title>Comprovante {{ $documentView['reference'] }}</title>
    <style>
        @page {
            margin: 12mm 13mm 15mm 13mm;
        }
        * {
            box-sizing: border-box;
        }
        body {
            margin: 0;
            padding: 0;
            font-family: DejaVu Sans, sans-serif;
            font-size: 8.6px;
            line-height: 1.38;
            color: #18221D;
            background: #FFFFFF;
        }
        table {
            border-collapse: collapse;
        }
        .sheet {
            width: 100%;
        }

        /* Cabeçalho sóbrio */
        .doc-header {
            width: 100%;
            padding-bottom: 8px;
            margin-bottom: 10px;
            border-bottom: 1.5px solid #173C2E;
        }
        .doc-header td {
            vertical-align: middle;
        }
        .logo-frame {
            width: 38px;
            height: 38px;
            border: 1px solid #D4DDD8;
            border-radius: 4px;
            background: #FFFFFF;
            text-align: center;
            vertical-align: middle;
            padding: 2px;
        }
        .logo-frame img {
            max-width: 32px;
            max-height: 32px;
            display: block;
            margin: 0 auto;
        }
        .logo-monogram {
            width: 38px;
            height: 38px;
            border-radius: 4px;
            background: #173C2E;
            color: #FFFFFF;
            font-size: 13px;
            font-weight: bold;
            text-align: center;
            vertical-align: middle;
            letter-spacing: 0.4px;
        }
        .org-name {
            font-size: 11.5px;
            font-weight: bold;
            color: #173C2E;
            margin: 0 0 1px 0;
            line-height: 1.2;
        }
        .org-sub {
            font-size: 7.1px;
            color: #5A6760;
            line-height: 1.35;
        }
        .doc-label {
            font-size: 6.5px;
            font-weight: bold;
            letter-spacing: 0.75px;
            text-transform: uppercase;
            color: #5A6760;
            margin-bottom: 1px;
        }
        .doc-number {
            font-size: 15px;
            font-weight: bold;
            color: #18221D;
            line-height: 1.15;
            margin: 0;
        }
        .doc-issued {
            font-size: 7.1px;
            color: #5A6760;
            margin-top: 1px;
            margin-bottom: 3px;
        }
        .status-pill {
            display: inline-block;
            padding: 2px 7px;
            border-radius: 3px;
            font-size: 6.9px;
            font-weight: bold;
            letter-spacing: 0.1px;
        }

        /* Aviso apenas para versões realmente obsoletas */
        .notice-danger {
            width: 100%;
            padding: 6px 9px;
            margin-bottom: 10px;
            font-size: 7.6px;
            line-height: 1.35;
            background: #FDECEC;
            border: 1px solid #F0BEBE;
            border-left: 3px solid #991B1B;
            color: #7F1D1D;
        }

        /* Identificação compacta (sem repetir cabeçalho) */
        .meta-grid {
            width: 100%;
            border: 1px solid #D4DDD8;
            margin-bottom: 10px;
            page-break-inside: avoid;
        }
        .meta-grid td {
            width: 50%;
            padding: 5px 8px;
            border-bottom: 1px solid #E5EAE7;
            border-right: 1px solid #E5EAE7;
            vertical-align: top;
            background: #FFFFFF;
        }
        .meta-grid td.last-col {
            border-right: none;
        }
        .meta-grid tr.last-row td {
            border-bottom: none;
        }
        .meta-label {
            font-size: 6.3px;
            font-weight: bold;
            text-transform: uppercase;
            letter-spacing: 0.45px;
            color: #5A6760;
            margin-bottom: 1px;
        }
        .meta-val {
            font-size: 8.5px;
            font-weight: bold;
            color: #18221D;
        }

        /* Resumo financeiro compacto */
        .summary-table {
            width: 100%;
            border: 1px solid #D4DDD8;
            margin-bottom: 10px;
            page-break-inside: avoid;
        }
        .summary-table th {
            width: 33.33%;
            background: #F7F9F8;
            color: #5A6760;
            font-size: 6.4px;
            font-weight: bold;
            text-transform: uppercase;
            letter-spacing: 0.5px;
            text-align: left;
            padding: 4.5px 10px;
            border-bottom: 1px solid #D4DDD8;
            border-right: 1px solid #E5EAE7;
        }
        .summary-table th.last,
        .summary-table td.last {
            border-right: none;
        }
        .summary-table td {
            width: 33.33%;
            padding: 7px 10px;
            border-right: 1px solid #E5EAE7;
            vertical-align: baseline;
            background: #FFFFFF;
        }
        .kpi-value {
            font-size: 13px;
            font-weight: bold;
            color: #18221D;
            line-height: 1.15;
        }
        .kpi-inline-note {
            font-size: 6.9px;
            font-weight: normal;
            color: #5A6760;
            margin-left: 4px;
            white-space: nowrap;
        }

        /* Seções editoriais compactas */
        .section {
            margin-bottom: 10px;
            page-break-inside: avoid;
        }
        .section-title {
            font-size: 7px;
            font-weight: bold;
            color: #173C2E;
            text-transform: uppercase;
            letter-spacing: 0.65px;
            padding-bottom: 3px;
            margin: 0 0 5px 0;
            border-bottom: 1px solid #D4DDD8;
        }

        /* Tabelas de cheques e liquidações */
        .data-table {
            width: 100%;
            border: 1px solid #D4DDD8;
        }
        .data-table thead th {
            background: #F4F6F5;
            color: #3B4B43;
            font-size: 6.6px;
            font-weight: bold;
            text-transform: uppercase;
            letter-spacing: 0.4px;
            padding: 5px 7px;
            text-align: left;
            border-bottom: 1px solid #D4DDD8;
        }
        .data-table tbody td {
            padding: 5px 7px;
            font-size: 7.9px;
            color: #18221D;
            border-bottom: 1px solid #E5EAE7;
            vertical-align: top;
        }
        .data-table tbody tr.alt td {
            background: #FAFBFA;
        }
        .data-table tbody tr.last td {
            border-bottom: none;
        }
        .data-table .num {
            text-align: right;
            font-weight: bold;
            white-space: nowrap;
        }
        .pill-sm {
            display: inline-block;
            padding: 1.5px 5px;
            border-radius: 3px;
            font-size: 6.5px;
            font-weight: bold;
        }
        .empty-line {
            padding: 5px 0;
            font-size: 7.9px;
            color: #5A6760;
        }
        .pending-check-note {
            width: 100%;
            background: #FDF8EE;
            border: 1px solid #EBD09B;
            border-left: 3px solid #92400E;
            padding: 5px 8px;
            margin-bottom: 6px;
            font-size: 7.5px;
            color: #6B3A0B;
            line-height: 1.35;
        }

        /* Faixa compacta de verificação digital */
        .auth-strip {
            width: 100%;
            background: #F8FAF9;
            border: 1px solid #D4DDD8;
            margin-top: 10px;
            page-break-inside: avoid;
        }
        .auth-strip td {
            padding: 7px 9px;
            vertical-align: middle;
        }
        .qr-frame {
            width: 68px;
            height: 68px;
            background: #FFFFFF;
            border: 1px solid #D4DDD8;
            padding: 2px;
            text-align: center;
        }
        .qr-frame img {
            width: 62px;
            height: 62px;
            display: block;
            margin: 0 auto;
        }
        .auth-title {
            font-size: 8px;
            font-weight: bold;
            color: #173C2E;
            margin-bottom: 2px;
        }
        .auth-url {
            font-family: DejaVu Sans Mono, monospace;
            font-size: 6.6px;
            color: #2B4238;
            word-break: break-all;
            margin-bottom: 2px;
        }
        .auth-meta {
            font-size: 6.8px;
            color: #5A6760;
        }

        /* Rodapé fixo */
        .footer {
            position: fixed;
            bottom: -9mm;
            left: 0;
            right: 0;
            border-top: 1px solid #E5EAE7;
            padding-top: 3px;
            font-size: 6.7px;
            color: #6B7771;
        }
        .footer table {
            width: 100%;
        }
        .footer td.right {
            text-align: right;
        }
    </style>
</head>
<body>
    <div class="footer">
        <table>
            <tr>
                <td>
                    <strong>{{ $tenantName }}</strong>@if($tenant?->cnpj) · CNPJ {{ $tenant->cnpj }}@endif
                </td>
                <td class="right">
                    Ref.: {{ $documentView['reference'] }} · {{ $generatedAt->format('d/m/Y H:i') }}
                </td>
            </tr>
        </table>
    </div>

    <div class="sheet">
        {{-- CABEÇALHO SÓBRIO --}}
        <table class="doc-header">
            <tr>
                <td style="width: 46px; padding-right: 9px;">
                    @if(!empty($logoDataUri))
                        <table style="width: 38px; height: 38px;">
                            <tr>
                                <td class="logo-frame">
                                    <img src="{{ $logoDataUri }}" alt="{{ $tenantName }}">
                                </td>
                            </tr>
                        </table>
                    @else
                        <table style="width: 38px; height: 38px;">
                            <tr>
                                <td class="logo-monogram">{{ $tenantInitials }}</td>
                            </tr>
                        </table>
                    @endif
                </td>
                <td style="padding-right: 12px;">
                    <div class="org-name">{{ $tenantName }}</div>
                    @if($showLegalName || !empty($metaLine1) || !empty($metaLine2))
                        <div class="org-sub">
                            @if($showLegalName)
                                {{ $legalName }}<br>
                            @endif
                            @if(!empty($metaLine1))
                                {{ implode(' · ', $metaLine1) }}
                            @endif
                            @if(!empty($metaLine1) && !empty($metaLine2))<br>@endif
                            @if(!empty($metaLine2))
                                {{ implode(' · ', $metaLine2) }}
                            @endif
                        </div>
                    @endif
                </td>
                <td style="width: 175px; text-align: right;">
                    <div class="doc-label">Comprovante financeiro</div>
                    <div class="doc-number">{{ $documentView['number'] ?: '—' }}</div>
                    <div class="doc-issued">Emissão: {{ $issuedLabel }}</div>
                    <span
                        class="status-pill"
                        style="background: {{ $toneColors['bg'] }}; color: {{ $toneColors['fg'] }}; border: 1px solid {{ $toneColors['border'] }};"
                    >
                        {{ $documentView['human_status'] }}
                    </span>
                </td>
            </tr>
        </table>

        {{-- AVISO APENAS SE VERSÃO REALMENTE SUBSTITUÍDA --}}
        @if($isObsolete)
            <div class="notice-danger">
                <strong>Versão substituída (rev. {{ $documentView['revision'] }}).</strong>
                Esta cópia não representa o documento vigente. {{ $documentView['invalidation_reason'] }}
            </div>
        @endif

        {{-- IDENTIFICAÇÃO COMPACTA --}}
        <table class="meta-grid">
            <tr>
                <td>
                    <div class="meta-label">Favorecido / Parte</div>
                    <div class="meta-val">{{ $documentView['party'] ?: '—' }}</div>
                </td>
                <td class="last-col">
                    <div class="meta-label">Tipo de documento</div>
                    <div class="meta-val">{{ $documentView['kind'] ?: '—' }}</div>
                </td>
            </tr>
            <tr class="last-row">
                <td>
                    <div class="meta-label">Origem / Projeto</div>
                    <div class="meta-val">{{ $documentView['project'] ?: '—' }}</div>
                </td>
                <td class="last-col">
                    <div class="meta-label">Código de referência</div>
                    <div class="meta-val">{{ $documentView['reference'] }}</div>
                </td>
            </tr>
        </table>

        {{-- RESUMO FINANCEIRO COMPACTO --}}
        <table class="summary-table">
            <thead>
                <tr>
                    <th>Valor total</th>
                    <th>Valor liquidado</th>
                    <th class="last">{{ $balance > 0 ? 'Saldo em aberto' : 'Saldo quitado' }}</th>
                </tr>
            </thead>
            <tbody>
                <tr>
                    <td>
                        <span class="kpi-value">R$ {{ number_format($total, 2, ',', '.') }}</span>
                    </td>
                    <td>
                        <span class="kpi-value" style="color: #14532D;">R$ {{ number_format($paid, 2, ',', '.') }}</span>
                        <span class="kpi-inline-note">{{ $pct }}% liquidado</span>
                    </td>
                    <td class="last">
                        <span class="kpi-value" style="color: {{ $balance > 0 ? '#9A3412' : '#14532D' }};">R$ {{ number_format($balance, 2, ',', '.') }}</span>
                    </td>
                </tr>
            </tbody>
        </table>

        {{-- CHEQUES VINCULADOS (CONDICIONAL) --}}
        @if($checks->isNotEmpty() || $pendingCheck)
            <div class="section">
                <div class="section-title">Cheques vinculados</div>

                @if($pendingCheck)
                    <div class="pending-check-note">
                        <strong>Cheque pendente de entrega:</strong>
                        Nº {{ $pendingCheck->check_number }}@if($pendingCheck->bank_name) · Banco {{ $pendingCheck->bank_name }}@endif
                        · Valor: R$ {{ number_format((float) $pendingCheck->amount, 2, ',', '.') }}@if($pendingCheck->expected_delivery_date) · Previsão: {{ \Carbon\Carbon::parse($pendingCheck->expected_delivery_date)->format('d/m/Y') }}@endif
                    </div>
                @endif

                @if($checks->isNotEmpty())
                    <table class="data-table">
                        <thead>
                            <tr>
                                <th style="width: 17%;">Nº Cheque</th>
                                <th style="width: 26%;">Banco / Conta</th>
                                <th style="width: 25%;">Situação</th>
                                <th style="width: 15%;">Data</th>
                                <th style="width: 17%; text-align: right;">Valor</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach($checks as $idx => $check)
                                @php
                                    $cMeta = $checkStatusMeta($check->status ?? null);
                                    $cDate = $check->delivered_at ?? $check->issued_at ?? $check->issue_date ?? null;
                                    $cDateLabel = $cDate ? \Carbon\Carbon::parse($cDate)->format('d/m/Y') : '—';
                                @endphp
                                <tr class="{{ $idx % 2 === 1 ? 'alt' : '' }} {{ $loop->last ? 'last' : '' }}">
                                    <td><strong>{{ $check->check_number ?: '—' }}</strong></td>
                                    <td>
                                        {{ $check->bank_name ?: '—' }}@if(!empty($check->account_reference))<span style="color: #5A6760;"> · {{ $check->account_reference }}</span>@endif
                                    </td>
                                    <td>
                                        <span class="pill-sm" style="background: {{ $cMeta['bg'] }}; color: {{ $cMeta['fg'] }}; border: 1px solid {{ $cMeta['border'] }};">
                                            {{ $cMeta['label'] }}
                                        </span>
                                    </td>
                                    <td>{{ $cDateLabel }}</td>
                                    <td class="num">R$ {{ number_format((float) $check->amount, 2, ',', '.') }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                @endif
            </div>
        @endif

        {{-- LIQUIDAÇÕES --}}
        <div class="section">
            <div class="section-title">Liquidações</div>

            @if($payments->isNotEmpty())
                <table class="data-table">
                    <thead>
                        <tr>
                            <th style="width: 14%;">Data</th>
                            <th style="width: 22%;">Forma</th>
                            <th style="width: 46%;">Documento / Observação</th>
                            <th style="width: 18%; text-align: right;">Valor</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach($payments as $idx => $payment)
                            @php
                                $event = $payment->paymentEvent ?? null;
                                $pDate = $payment->payment_date ?? $event?->payment_date ?? null;
                                $pDateLabel = $pDate ? \Carbon\Carbon::parse($pDate)->format('d/m/Y') : '—';
                                $pDoc = trim((string) ($payment->document_number ?? ''));
                                $pNotes = trim((string) ($payment->notes ?? $event?->notes ?? ''));
                                $pDetails = array_filter([
                                    $pDoc !== '' ? 'Doc.: '.$pDoc : null,
                                    $pNotes !== '' ? $pNotes : null,
                                ]);
                            @endphp
                            <tr class="{{ $idx % 2 === 1 ? 'alt' : '' }} {{ $loop->last ? 'last' : '' }}">
                                <td>{{ $pDateLabel }}</td>
                                <td><strong>{{ $resolveMethod($payment) }}</strong></td>
                                <td style="color: #415048;">{{ !empty($pDetails) ? implode(' · ', $pDetails) : '—' }}</td>
                                <td class="num" style="color: #14532D;">R$ {{ number_format((float) $payment->amount, 2, ',', '.') }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            @else
                <div class="empty-line">Nenhuma liquidação registrada até o momento.</div>
            @endif
        </div>

        {{-- VERIFICAÇÃO DIGITAL --}}
        <table class="auth-strip">
            <tr>
                <td style="width: 78px; padding-right: 4px;">
                    <div class="qr-frame">
                        <img src="{{ $qrDataUri }}" alt="QR Code de verificação">
                    </div>
                </td>
                <td>
                    <div class="auth-title">Verificação digital de autenticidade</div>
                    <div class="auth-url">{{ $verificationUrl }}</div>
                    <div class="auth-meta">
                        Ref.: <strong>{{ $documentView['reference'] }}</strong>@if($isObsolete) · Rev. {{ $documentView['revision'] }}@endif · Gerado em {{ $generatedAt->format('d/m/Y H:i') }}
                    </div>
                </td>
            </tr>
        </table>
    </div>
</body>
</html>
