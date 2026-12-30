@php
    $total = (float) ($documentView['total'] ?? 0);
    $paid = (float) ($documentView['paid'] ?? 0);
    $balance = (float) ($documentView['balance'] ?? 0);
    $pct = $total > 0 ? min(100, max(0, (int) round(($paid / $total) * 100))) : ($balance <= 0 ? 100 : 0);

    $tone = (string) ($documentView['tone'] ?? 'neutral');
    $toneColors = match ($tone) {
        'success' => ['bg' => '#E6F5EC', 'fg' => '#125438', 'border' => '#B3DEC5'],
        'warning' => ['bg' => '#FEF5E3', 'fg' => '#8F4206', 'border' => '#F3D291'],
        'danger' => ['bg' => '#FDECEC', 'fg' => '#991B1B', 'border' => '#F5C2C2'],
        'info' => ['bg' => '#EAF2FE', 'fg' => '#1E40AF', 'border' => '#BDD4FA'],
        default => ['bg' => '#EEF2F0', 'fg' => '#3D5248', 'border' => '#CFDAD3'],
    };

    $tenantName = $tenant?->name ?: 'Sinorb';
    $tenantInitials = collect(preg_split('/\s+/u', trim($tenantName)) ?: [])
        ->filter()
        ->take(2)
        ->map(fn ($part) => \Illuminate\Support\Str::upper(\Illuminate\Support\Str::substr($part, 0, 1)))
        ->implode('') ?: 'SN';

    $locationParts = array_filter([
        trim(implode(', ', array_filter([$tenant?->address, $tenant?->address_number]))),
        $tenant?->neighborhood,
        trim(implode(' - ', array_filter([$tenant?->city, $tenant?->state]))),
    ]);
    $contactParts = array_filter([
        $tenant?->cnpj ? 'CNPJ '.$tenant->cnpj : null,
        $tenant?->phone ?: $tenant?->mobile,
        $tenant?->email,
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
            'delivered' => ['label' => 'Entregue', 'bg' => '#E6F5EC', 'fg' => '#125438', 'border' => '#B3DEC5'],
            'cancelled' => ['label' => 'Cancelado', 'bg' => '#FDECEC', 'fg' => '#991B1B', 'border' => '#F5C2C2'],
            default => ['label' => 'Emitido (aguardando entrega)', 'bg' => '#FEF5E3', 'fg' => '#8F4206', 'border' => '#F3D291'],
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
            margin: 12mm 13mm 17mm 13mm;
        }
        * {
            box-sizing: border-box;
        }
        body {
            margin: 0;
            padding: 0;
            font-family: DejaVu Sans, sans-serif;
            font-size: 9.2px;
            line-height: 1.42;
            color: #162920;
            background: #FFFFFF;
        }
        table {
            border-collapse: collapse;
        }
        .sheet {
            width: 100%;
        }

        /* Barra assinatura institucional (clean editorial, economia de tinta) */
        .top-rule {
            width: 100%;
            margin-bottom: 12px;
        }
        .top-rule td.emerald {
            width: 78%;
            height: 4px;
            background: #123D2B;
        }
        .top-rule td.lime {
            width: 22%;
            height: 4px;
            background: #C6F075;
        }

        /* Cabeçalho Editorial Limpo */
        .doc-header {
            width: 100%;
            padding-bottom: 12px;
            margin-bottom: 13px;
            border-bottom: 1.5px solid #123D2B;
        }
        .doc-header td {
            vertical-align: middle;
        }
        .logo-frame {
            width: 48px;
            height: 48px;
            border: 1px solid #CFDAD3;
            border-radius: 7px;
            background: #FFFFFF;
            text-align: center;
            vertical-align: middle;
            padding: 3px;
        }
        .logo-frame img {
            max-width: 40px;
            max-height: 40px;
            display: block;
            margin: 0 auto;
        }
        .logo-monogram {
            width: 48px;
            height: 48px;
            border-radius: 7px;
            background: #123D2B;
            color: #C6F075;
            font-size: 16px;
            font-weight: bold;
            text-align: center;
            vertical-align: middle;
            letter-spacing: 0.6px;
        }
        .org-name {
            font-size: 13.5px;
            font-weight: bold;
            color: #0F2D20;
            margin: 0 0 2px 0;
            line-height: 1.22;
        }
        .org-sub {
            font-size: 7.7px;
            color: #4D6558;
            line-height: 1.4;
        }
        .doc-eyebrow {
            display: inline-block;
            background: #E8F3EC;
            color: #123D2B;
            border: 1px solid #C2DACB;
            border-radius: 3px;
            padding: 2px 7px;
            font-size: 6.9px;
            font-weight: bold;
            letter-spacing: 0.85px;
            text-transform: uppercase;
            margin-bottom: 4px;
        }
        .doc-number {
            font-size: 18px;
            font-weight: bold;
            color: #0F2D20;
            line-height: 1.12;
            margin: 0;
        }
        .doc-meta-line {
            font-size: 7.8px;
            color: #546C60;
            margin-top: 2px;
        }

        /* Aviso apenas para versões realmente obsoletas */
        .notice-danger {
            width: 100%;
            border-radius: 6px;
            padding: 8px 11px;
            margin-bottom: 12px;
            font-size: 8.1px;
            line-height: 1.4;
            background: #FDECEC;
            border: 1px solid #F3BDBD;
            border-left: 3.5px solid #B91C1C;
            color: #7F1D1D;
        }

        /* Resumo Financeiro Unificado */
        .ledger-box {
            width: 100%;
            border: 1px solid #C6D8CC;
            border-radius: 7px;
            overflow: hidden;
            margin-bottom: 14px;
            page-break-inside: avoid;
        }
        .ledger-box-head {
            width: 100%;
            background: #F3F8F5;
            border-bottom: 1px solid #D5E2DA;
            padding: 7px 12px;
        }
        .ledger-kind {
            font-size: 8.6px;
            font-weight: bold;
            color: #123D2B;
        }
        .status-pill {
            display: inline-block;
            padding: 3px 9px;
            border-radius: 4px;
            font-size: 7.8px;
            font-weight: bold;
            letter-spacing: 0.15px;
        }
        .ledger-kpis {
            width: 100%;
            background: #FFFFFF;
        }
        .ledger-kpis td {
            width: 33.33%;
            padding: 11px 13px;
            border-right: 1px solid #E1EBE4;
            vertical-align: top;
        }
        .ledger-kpis td.last {
            border-right: none;
        }
        .ledger-kpis td.tint-paid {
            background: #F7FBF8;
        }
        .ledger-kpis td.tint-open {
            background: #FFFCF4;
        }
        .kpi-label {
            font-size: 7px;
            font-weight: bold;
            color: #5C7467;
            text-transform: uppercase;
            letter-spacing: 0.55px;
            margin-bottom: 3px;
        }
        .kpi-value {
            font-size: 15px;
            font-weight: bold;
            color: #0F2D20;
            line-height: 1.18;
        }
        .kpi-sub {
            font-size: 7px;
            color: #6B8276;
            margin-top: 2px;
        }
        .ledger-progress {
            width: 100%;
            background: #F7FAF8;
            border-top: 1px solid #E1EBE4;
            padding: 7px 13px;
        }
        .progress-label {
            font-size: 7.3px;
            color: #466053;
            font-weight: bold;
        }
        .progress-track {
            width: 100%;
            height: 5px;
            background: #DBE6DF;
            border-radius: 3px;
            margin-top: 4px;
            overflow: hidden;
        }
        .progress-fill {
            height: 5px;
            border-radius: 3px;
        }

        /* Seções */
        .section {
            margin-bottom: 13px;
            page-break-inside: avoid;
        }
        .section-head {
            width: 100%;
            margin-bottom: 6px;
            padding-bottom: 4px;
            border-bottom: 1px solid #CBDAD0;
        }
        .section-head td {
            vertical-align: middle;
        }
        .section-accent {
            display: inline-block;
            width: 3px;
            height: 10px;
            background: #123D2B;
            vertical-align: middle;
            margin-right: 6px;
            border-radius: 2px;
        }
        .section-head span.title {
            font-size: 8.6px;
            font-weight: bold;
            color: #123D2B;
            text-transform: uppercase;
            letter-spacing: 0.65px;
            vertical-align: middle;
        }
        .section-count {
            display: inline-block;
            padding: 1.5px 6px;
            border-radius: 3px;
            background: #EEF4F0;
            border: 1px solid #D5E2DA;
            color: #466053;
            font-size: 7px;
            font-weight: bold;
        }

        /* Grid de Metadados */
        .meta-grid {
            width: 100%;
            border: 1px solid #D5E2DA;
            border-radius: 6px;
            overflow: hidden;
        }
        .meta-grid td {
            width: 50%;
            padding: 7.5px 11px;
            border-bottom: 1px solid #E6EEE9;
            border-right: 1px solid #E6EEE9;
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
            font-size: 6.8px;
            font-weight: bold;
            text-transform: uppercase;
            letter-spacing: 0.5px;
            color: #637B6E;
            margin-bottom: 2px;
        }
        .meta-val {
            font-size: 9.2px;
            font-weight: bold;
            color: #12281D;
        }

        /* Tabelas de Cheques e Pagamentos */
        .data-table {
            width: 100%;
            border: 1px solid #D5E2DA;
            border-radius: 6px;
            overflow: hidden;
        }
        .data-table thead th {
            background: #EFF5F1;
            color: #123D2B;
            font-size: 7.1px;
            font-weight: bold;
            text-transform: uppercase;
            letter-spacing: 0.5px;
            padding: 6.5px 9px;
            text-align: left;
            border-bottom: 1px solid #C8D9CE;
        }
        .data-table tbody td {
            padding: 7px 9px;
            font-size: 8.4px;
            color: #1A3025;
            border-bottom: 1px solid #E7EFEA;
            vertical-align: top;
        }
        .data-table tbody tr.alt td {
            background: #F9FCFA;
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
            padding: 2px 6px;
            border-radius: 3px;
            font-size: 7px;
            font-weight: bold;
        }
        .empty-box {
            width: 100%;
            border: 1px dashed #C7D7CD;
            background: #F9FCFA;
            border-radius: 6px;
            padding: 10px 12px;
            color: #546B60;
            font-size: 8.1px;
            text-align: center;
        }
        .pending-check-box {
            width: 100%;
            background: #FFF9EC;
            border: 1px solid #F2D294;
            border-left: 3.5px solid #B45309;
            border-radius: 5px;
            padding: 8px 11px;
            margin-bottom: 8px;
            font-size: 8.1px;
            color: #6B3E07;
        }
        .pending-check-box strong {
            color: #4A2903;
        }

        /* Bloco QR / Autenticidade */
        .auth-card {
            width: 100%;
            background: #F5F9F6;
            border: 1px solid #C8D9CE;
            border-radius: 7px;
            padding: 11px 13px;
            margin-top: 10px;
            page-break-inside: avoid;
        }
        .auth-card td {
            vertical-align: middle;
        }
        .qr-frame {
            width: 94px;
            height: 94px;
            background: #FFFFFF;
            border: 1px solid #C8D9CE;
            border-radius: 6px;
            padding: 5px;
            text-align: center;
        }
        .qr-frame img {
            width: 82px;
            height: 82px;
            display: block;
            margin: 0 auto;
        }
        .auth-title {
            font-size: 9.4px;
            font-weight: bold;
            color: #123D2B;
            margin-bottom: 3px;
        }
        .auth-desc {
            font-size: 7.8px;
            color: #455D51;
            line-height: 1.42;
            margin-bottom: 5px;
        }
        .auth-url {
            font-family: DejaVu Sans Mono, monospace;
            font-size: 6.9px;
            color: #1E4433;
            background: #FFFFFF;
            border: 1px solid #D4E2D9;
            border-radius: 3px;
            padding: 4px 6px;
            word-break: break-all;
            margin-bottom: 4px;
        }
        .auth-meta {
            font-size: 7.1px;
            color: #5C7367;
        }

        /* Rodapé fixo */
        .footer {
            position: fixed;
            bottom: -10.5mm;
            left: 0;
            right: 0;
            border-top: 1px solid #D3E0D7;
            padding-top: 4px;
            font-size: 6.9px;
            color: #63786D;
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
                    <strong>{{ $tenantName }}</strong>
                    @if($tenant?->cnpj) · CNPJ {{ $tenant->cnpj }}@endif
                    · Documento emitido eletronicamente pelo Sinorb
                </td>
                <td class="right">
                    Ref.: {{ $documentView['reference'] }} · {{ $generatedAt->format('d/m/Y H:i') }}
                </td>
            </tr>
        </table>
    </div>

    <div class="sheet">
        <table class="top-rule">
            <tr>
                <td class="emerald"></td>
                <td class="lime"></td>
            </tr>
        </table>

        {{-- CABEÇALHO EDITORIAL --}}
        <table class="doc-header">
            <tr>
                <td style="width: 58px; padding-right: 12px;">
                    @if(!empty($logoDataUri))
                        <table style="width: 48px; height: 48px;">
                            <tr>
                                <td class="logo-frame">
                                    <img src="{{ $logoDataUri }}" alt="{{ $tenantName }}">
                                </td>
                            </tr>
                        </table>
                    @else
                        <table style="width: 48px; height: 48px;">
                            <tr>
                                <td class="logo-monogram">{{ $tenantInitials }}</td>
                            </tr>
                        </table>
                    @endif
                </td>
                <td style="padding-right: 14px;">
                    <div class="org-name">{{ $tenantName }}</div>
                    <div class="org-sub">
                        @if($tenant?->legal_name && $tenant->legal_name !== $tenantName)
                            {{ $tenant->legal_name }}<br>
                        @endif
                        @if(!empty($contactParts))
                            {{ implode(' · ', $contactParts) }}<br>
                        @endif
                        @if(!empty($locationParts))
                            {{ implode(' · ', $locationParts) }}
                        @endif
                    </div>
                </td>
                <td style="width: 178px; text-align: right;">
                    <div class="doc-eyebrow">Comprovante financeiro</div>
                    <div class="doc-number">{{ $documentView['number'] }}</div>
                    <div class="doc-meta-line">Cód. {{ $documentView['reference'] }}</div>
                    <div class="doc-meta-line">Emissão: {{ $issuedLabel }}</div>
                </td>
            </tr>
        </table>

        {{-- AVISO APENAS SE VERSÃO REALMENTE SUBSTITUÍDA --}}
        @if($isObsolete)
            <div class="notice-danger">
                <strong>Atenção — versão substituída.</strong>
                Esta cópia pertence à revisão {{ $documentView['revision'] }} e não representa o documento vigente.
                {{ $documentView['invalidation_reason'] }}
            </div>
        @endif

        {{-- RESUMO FINANCEIRO UNIFICADO --}}
        <div class="ledger-box">
            <table class="ledger-box-head">
                <tr>
                    <td style="vertical-align: middle;">
                        <span class="ledger-kind">{{ $documentView['kind'] }}</span>
                    </td>
                    <td style="text-align: right; vertical-align: middle;">
                        <span
                            class="status-pill"
                            style="background: {{ $toneColors['bg'] }}; color: {{ $toneColors['fg'] }}; border: 1px solid {{ $toneColors['border'] }};"
                        >
                            {{ $documentView['human_status'] }}
                        </span>
                    </td>
                </tr>
            </table>
            <table class="ledger-kpis">
                <tr>
                    <td>
                        <div class="kpi-label">Valor total</div>
                        <div class="kpi-value">R$ {{ number_format($total, 2, ',', '.') }}</div>
                        <div class="kpi-sub">Montante do documento</div>
                    </td>
                    <td class="tint-paid">
                        <div class="kpi-label">Valor liquidado</div>
                        <div class="kpi-value" style="color: #146338;">R$ {{ number_format($paid, 2, ',', '.') }}</div>
                        <div class="kpi-sub">{{ $pct }}% do total quitado</div>
                    </td>
                    <td class="last {{ $balance > 0 ? 'tint-open' : 'tint-paid' }}">
                        <div class="kpi-label">{{ $balance > 0 ? 'Saldo em aberto' : 'Saldo quitado' }}</div>
                        <div class="kpi-value" style="color: {{ $balance > 0 ? '#9A4408' : '#146338' }};">R$ {{ number_format($balance, 2, ',', '.') }}</div>
                        <div class="kpi-sub">{{ $balance > 0 ? 'Pendente de liquidação' : 'Nenhuma pendência financeira' }}</div>
                    </td>
                </tr>
            </table>
            <div class="ledger-progress">
                <table style="width: 100%;">
                    <tr>
                        <td class="progress-label">Progresso de liquidação</td>
                        <td class="progress-label" style="text-align: right; color: {{ $pct >= 100 ? '#146338' : '#123D2B' }};">{{ $pct }}% liquidado</td>
                    </tr>
                </table>
                <div class="progress-track">
                    <div class="progress-fill" style="width: {{ $pct }}%; background: {{ $pct >= 100 ? '#15803D' : ($pct > 0 ? '#2E8B57' : '#CBDAD0') }};"></div>
                </div>
            </div>
        </div>

        {{-- DADOS DO DOCUMENTO --}}
        <div class="section">
            <table class="section-head">
                <tr>
                    <td><span class="section-accent"></span><span class="title">Dados do documento</span></td>
                    <td style="text-align: right;"><span style="font-size: 7.2px; color: #5E7569;">Identificação e origem</span></td>
                </tr>
            </table>
            <table class="meta-grid">
                <tr>
                    <td>
                        <div class="meta-label">Parte relacionada</div>
                        <div class="meta-val">{{ $documentView['party'] ?: '—' }}</div>
                    </td>
                    <td class="last-col">
                        <div class="meta-label">Tipo de documento</div>
                        <div class="meta-val">{{ $documentView['kind'] ?: '—' }}</div>
                    </td>
                </tr>
                <tr>
                    <td>
                        <div class="meta-label">Origem / Projeto</div>
                        <div class="meta-val">{{ $documentView['project'] ?: '—' }}</div>
                    </td>
                    <td class="last-col">
                        <div class="meta-label">Data de emissão</div>
                        <div class="meta-val">{{ $issuedLabel }}</div>
                    </td>
                </tr>
                <tr class="last-row">
                    <td>
                        <div class="meta-label">Número do documento</div>
                        <div class="meta-val">{{ $documentView['number'] ?: '—' }}</div>
                    </td>
                    <td class="last-col">
                        <div class="meta-label">Código de referência</div>
                        <div class="meta-val">{{ $documentView['reference'] }}</div>
                    </td>
                </tr>
            </table>
        </div>

        {{-- CHEQUES (CONDICIONAL) --}}
        @if($checks->isNotEmpty() || $pendingCheck)
            <div class="section">
                <table class="section-head">
                    <tr>
                        <td><span class="section-accent"></span><span class="title">Cheques vinculados</span></td>
                        <td style="text-align: right;"><span class="section-count">{{ $checks->count() }} {{ $checks->count() === 1 ? 'registro' : 'registros' }}</span></td>
                    </tr>
                </table>

                @if($pendingCheck)
                    <div class="pending-check-box">
                        <strong>Cheque pendente de entrega:</strong>
                        Nº <strong>{{ $pendingCheck->check_number }}</strong>
                        @if($pendingCheck->bank_name) · Banco {{ $pendingCheck->bank_name }}@endif
                        · Valor: <strong>R$ {{ number_format((float) $pendingCheck->amount, 2, ',', '.') }}</strong>
                        @if($pendingCheck->expected_delivery_date)
                            · Previsão de entrega: {{ \Carbon\Carbon::parse($pendingCheck->expected_delivery_date)->format('d/m/Y') }}
                        @endif
                        <br>A liquidação só é confirmada após o registro de entrega do cheque.
                    </div>
                @endif

                @if($checks->isNotEmpty())
                    <table class="data-table">
                        <thead>
                            <tr>
                                <th style="width: 18%;">Nº Cheque</th>
                                <th style="width: 24%;">Banco / Conta</th>
                                <th style="width: 24%;">Situação</th>
                                <th style="width: 18%;">Data</th>
                                <th style="width: 16%; text-align: right;">Valor</th>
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
                                        {{ $check->bank_name ?: '—' }}
                                        @if(!empty($check->account_reference))
                                            <div style="font-size: 7.2px; color: #5C7267;">{{ $check->account_reference }}</div>
                                        @endif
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

        {{-- HISTÓRICO DE LIQUIDAÇÕES / PAGAMENTOS --}}
        <div class="section">
            <table class="section-head">
                <tr>
                    <td><span class="section-accent"></span><span class="title">Histórico de liquidações</span></td>
                    <td style="text-align: right;"><span class="section-count">{{ $payments->count() }} {{ $payments->count() === 1 ? 'pagamento' : 'pagamentos' }}</span></td>
                </tr>
            </table>

            @if($payments->isNotEmpty())
                <table class="data-table">
                    <thead>
                        <tr>
                            <th style="width: 15%;">Data</th>
                            <th style="width: 24%;">Forma de pagamento</th>
                            <th style="width: 41%;">Documento / Observação</th>
                            <th style="width: 20%; text-align: right;">Valor</th>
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
                                <td style="color: #41584C;">{{ !empty($pDetails) ? implode(' · ', $pDetails) : '—' }}</td>
                                <td class="num" style="color: #146338;">R$ {{ number_format((float) $payment->amount, 2, ',', '.') }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            @else
                <div class="empty-box">
                    Nenhuma liquidação registrada até o momento.
                </div>
            @endif
        </div>

        {{-- AUTENTICIDADE DIGITAL & QR CODE --}}
        <table class="auth-card">
            <tr>
                <td style="width: 106px; padding-right: 12px;">
                    <div class="qr-frame">
                        <img src="{{ $qrDataUri }}" alt="QR Code de verificação">
                    </div>
                </td>
                <td>
                    <div class="auth-title">Verificação digital de autenticidade</div>
                    <div class="auth-desc">
                        Aponte a câmera do celular para o QR Code ao lado ou acesse o endereço abaixo para consultar a situação atualizada e confirmar a autenticidade deste comprovante no Sinorb.
                    </div>
                    <div class="auth-url">{{ $verificationUrl }}</div>
                    <div class="auth-meta">
                        Referência: <strong>{{ $documentView['reference'] }}</strong>
                        @if($isObsolete) · Revisão <strong>{{ $documentView['revision'] }}</strong>@endif
                        · Emitido em <strong>{{ $generatedAt->format('d/m/Y \à\s H:i') }}</strong>
                    </div>
                </td>
            </tr>
        </table>
    </div>
</body>
</html>
