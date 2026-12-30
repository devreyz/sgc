@php
    $total = (float) ($documentView['total'] ?? 0);
    $paid = (float) ($documentView['paid'] ?? 0);
    $balance = (float) ($documentView['balance'] ?? 0);
    $pct = $total > 0 ? min(100, max(0, (int) round(($paid / $total) * 100))) : ($balance <= 0 ? 100 : 0);

    $tone = (string) ($documentView['tone'] ?? 'neutral');
    $toneColors = match ($tone) {
        'success' => ['bg' => '#E5F4EC', 'fg' => '#125438', 'border' => '#B6DFC8', 'dot' => '#16A34A'],
        'warning' => ['bg' => '#FEF5E4', 'fg' => '#92400E', 'border' => '#F5D69B', 'dot' => '#D97706'],
        'danger' => ['bg' => '#FDECEC', 'fg' => '#991B1B', 'border' => '#F5C2C2', 'dot' => '#DC2626'],
        'info' => ['bg' => '#EAF2FE', 'fg' => '#1E40AF', 'border' => '#BDD4FA', 'dot' => '#2563EB'],
        default => ['bg' => '#EEF2F0', 'fg' => '#3D5248', 'border' => '#CFDAD3', 'dot' => '#5A7166'],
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
            'delivered' => ['label' => 'Entregue', 'bg' => '#E5F4EC', 'fg' => '#125438', 'border' => '#B6DFC8'],
            'cancelled' => ['label' => 'Cancelado', 'bg' => '#FDECEC', 'fg' => '#991B1B', 'border' => '#F5C2C2'],
            default => ['label' => 'Emitido (aguardando entrega)', 'bg' => '#FEF5E4', 'fg' => '#92400E', 'border' => '#F5D69B'],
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
            font-size: 9.5px;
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

        /* Hero / Cabeçalho Institucional */
        .hero-wrap {
            width: 100%;
            border-radius: 8px;
            overflow: hidden;
            margin-bottom: 12px;
        }
        .hero-accent {
            height: 4px;
            background: #C6F075;
            width: 100%;
        }
        .hero {
            width: 100%;
            background: #123D2B;
            color: #F4F9F5;
            padding: 16px 18px;
        }
        .hero td {
            vertical-align: middle;
        }
        .logo-box {
            width: 50px;
            height: 50px;
            background: #FFFFFF;
            border-radius: 8px;
            text-align: center;
            vertical-align: middle;
            padding: 4px;
        }
        .logo-box img {
            max-width: 42px;
            max-height: 42px;
            display: block;
            margin: 0 auto;
        }
        .logo-initials {
            font-size: 16px;
            font-weight: bold;
            color: #123D2B;
            letter-spacing: 0.5px;
            line-height: 42px;
        }
        .org-name {
            font-size: 12.5px;
            font-weight: bold;
            color: #FFFFFF;
            margin: 0 0 2px 0;
        }
        .org-sub {
            font-size: 7.8px;
            color: #C8DDD0;
            line-height: 1.38;
        }
        .doc-tag {
            display: inline-block;
            background: rgba(198, 240, 117, 0.18);
            color: #C6F075;
            border: 1px solid rgba(198, 240, 117, 0.42);
            border-radius: 3px;
            padding: 2px 7px;
            font-size: 7px;
            font-weight: bold;
            letter-spacing: 0.9px;
            text-transform: uppercase;
            margin-bottom: 4px;
        }
        .doc-number {
            font-size: 17px;
            font-weight: bold;
            color: #FFFFFF;
            line-height: 1.15;
            margin: 0;
        }
        .doc-ref {
            font-size: 8px;
            color: #BFD7C8;
            margin-top: 2px;
            letter-spacing: 0.35px;
        }

        /* Avisos de versão */
        .notice-bar {
            width: 100%;
            border-radius: 6px;
            padding: 8px 11px;
            margin-bottom: 11px;
            font-size: 8.2px;
            line-height: 1.4;
        }
        .notice-danger {
            background: #FDECEC;
            border: 1px solid #F3BDBD;
            border-left: 3.5px solid #B91C1C;
            color: #7F1D1D;
        }
        .notice-info {
            background: #EBF5EE;
            border: 1px solid #BDDCC8;
            border-left: 3.5px solid #166534;
            color: #144328;
        }

        /* Faixa de Status */
        .status-strip {
            width: 100%;
            margin-bottom: 10px;
        }
        .status-pill {
            display: inline-block;
            padding: 4px 10px;
            border-radius: 4px;
            font-size: 8.3px;
            font-weight: bold;
            letter-spacing: 0.15px;
        }
        .status-kind {
            font-size: 8.8px;
            color: #466053;
            font-weight: bold;
        }

        /* KPI Strip */
        .kpis {
            width: 100%;
            border-collapse: separate;
            border-spacing: 8px 0;
            margin: 0 -8px 9px -8px;
        }
        .kpi-card {
            width: 33.33%;
            background: #F8FBF9;
            border: 1px solid #D6E3DA;
            border-top: 3px solid #123D2B;
            border-radius: 5px;
            padding: 9px 11px;
            vertical-align: top;
        }
        .kpi-card.paid {
            border-top-color: #15803D;
            background: #F4FAF6;
        }
        .kpi-card.balance-open {
            border-top-color: #B45309;
            background: #FFFBF2;
        }
        .kpi-card.balance-zero {
            border-top-color: #15803D;
            background: #F4FAF6;
        }
        .kpi-label {
            font-size: 7.4px;
            font-weight: bold;
            color: #556E61;
            text-transform: uppercase;
            letter-spacing: 0.55px;
            margin-bottom: 3px;
        }
        .kpi-value {
            font-size: 14px;
            font-weight: bold;
            color: #10241A;
            line-height: 1.2;
        }
        .kpi-sub {
            font-size: 7px;
            color: #6B8276;
            margin-top: 2px;
        }

        /* Barra de Progresso de Liquidação */
        .progress-wrap {
            width: 100%;
            margin-bottom: 13px;
            background: #F4F7F5;
            border: 1px solid #DDE7E0;
            border-radius: 5px;
            padding: 7px 10px;
        }
        .progress-label {
            font-size: 7.5px;
            color: #466053;
            font-weight: bold;
        }
        .progress-track {
            width: 100%;
            height: 6px;
            background: #DCE6E0;
            border-radius: 3px;
            margin-top: 4px;
            overflow: hidden;
        }
        .progress-fill {
            height: 6px;
            background: #1B7A4A;
            border-radius: 3px;
        }

        /* Seções */
        .section {
            margin-bottom: 13px;
            page-break-inside: avoid;
        }
        .section-title {
            width: 100%;
            margin-bottom: 6px;
            padding-bottom: 3px;
            border-bottom: 1.5px solid #123D2B;
        }
        .section-title span {
            font-size: 9px;
            font-weight: bold;
            color: #123D2B;
            text-transform: uppercase;
            letter-spacing: 0.7px;
        }
        .section-title small {
            font-size: 7.5px;
            color: #5E7569;
            font-weight: normal;
        }

        /* Grid de Metadados */
        .meta-card {
            width: 100%;
            border: 1px solid #D6E3DA;
            border-radius: 5px;
            overflow: hidden;
        }
        .meta-card td {
            width: 50%;
            padding: 7px 10px;
            border-bottom: 1px solid #E5EEE8;
            border-right: 1px solid #E5EEE8;
            vertical-align: top;
            background: #FFFFFF;
        }
        .meta-card td.last-col {
            border-right: none;
        }
        .meta-card tr.last-row td {
            border-bottom: none;
        }
        .meta-label {
            font-size: 7px;
            font-weight: bold;
            text-transform: uppercase;
            letter-spacing: 0.45px;
            color: #62796D;
            margin-bottom: 2px;
        }
        .meta-val {
            font-size: 9.2px;
            font-weight: bold;
            color: #13281E;
        }

        /* Tabelas de Cheques e Pagamentos */
        .data-table {
            width: 100%;
            border: 1px solid #D6E3DA;
            border-radius: 5px;
        }
        .data-table thead th {
            background: #ECF3EE;
            color: #123D2B;
            font-size: 7.3px;
            font-weight: bold;
            text-transform: uppercase;
            letter-spacing: 0.45px;
            padding: 6px 8px;
            text-align: left;
            border-bottom: 1px solid #CBDAD0;
        }
        .data-table tbody td {
            padding: 6.5px 8px;
            font-size: 8.5px;
            color: #1B3026;
            border-bottom: 1px solid #E6EFE9;
            vertical-align: top;
        }
        .data-table tbody tr.alt td {
            background: #F8FBF9;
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
            font-size: 7.2px;
            font-weight: bold;
        }
        .empty-box {
            width: 100%;
            border: 1px dashed #C7D7CD;
            background: #F8FBF9;
            border-radius: 5px;
            padding: 10px 12px;
            color: #546B60;
            font-size: 8.3px;
            text-align: center;
        }

        /* Cheque pendente */
        .pending-check-box {
            width: 100%;
            background: #FFF9EC;
            border: 1px solid #F2D294;
            border-left: 3.5px solid #B45309;
            border-radius: 5px;
            padding: 8px 11px;
            margin-bottom: 8px;
            font-size: 8.3px;
            color: #6B3E07;
        }
        .pending-check-box strong {
            color: #4A2903;
        }

        /* Bloco QR / Autenticidade */
        .auth-card {
            width: 100%;
            background: #F4F8F5;
            border: 1px solid #CBDAD0;
            border-radius: 7px;
            padding: 11px 13px;
            margin-top: 10px;
            page-break-inside: avoid;
        }
        .auth-card td {
            vertical-align: middle;
        }
        .qr-frame {
            width: 96px;
            height: 96px;
            background: #FFFFFF;
            border: 1px solid #C8D9CE;
            border-radius: 6px;
            padding: 5px;
            text-align: center;
        }
        .qr-frame img {
            width: 84px;
            height: 84px;
            display: block;
            margin: 0 auto;
        }
        .auth-title {
            font-size: 9.5px;
            font-weight: bold;
            color: #123D2B;
            margin-bottom: 3px;
        }
        .auth-desc {
            font-size: 7.9px;
            color: #455D51;
            line-height: 1.42;
            margin-bottom: 5px;
        }
        .auth-url {
            font-family: DejaVu Sans Mono, monospace;
            font-size: 7px;
            color: #1E4433;
            background: #FFFFFF;
            border: 1px solid #D4E2D9;
            border-radius: 3px;
            padding: 4px 6px;
            word-break: break-all;
            margin-bottom: 4px;
        }
        .auth-meta {
            font-size: 7.2px;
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
            font-size: 7px;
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
                    · Documento gerado eletronicamente pelo Sinorb
                </td>
                <td class="right">
                    Ref.: {{ $documentView['reference'] }} · {{ $generatedAt->format('d/m/Y H:i') }}
                </td>
            </tr>
        </table>
    </div>

    <div class="sheet">
        {{-- CABEÇALHO ESMERALDA SINORB CAMPO --}}
        <div class="hero-wrap">
            <div class="hero-accent"></div>
            <table class="hero">
                <tr>
                    <td style="width: 60px; padding-right: 12px;">
                        <table style="width: 50px; height: 50px;">
                            <tr>
                                <td class="logo-box">
                                    @if(!empty($logoDataUri))
                                        <img src="{{ $logoDataUri }}" alt="{{ $tenantName }}">
                                    @else
                                        <span class="logo-initials">{{ $tenantInitials }}</span>
                                    @endif
                                </td>
                            </tr>
                        </table>
                    </td>
                    <td style="padding-right: 12px;">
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
                    <td style="width: 175px; text-align: right; vertical-align: middle;">
                        <div class="doc-tag">Comprovante financeiro</div>
                        <div class="doc-number">{{ $documentView['number'] }}</div>
                        <div class="doc-ref">Cód. {{ $documentView['reference'] }}</div>
                        <div class="doc-ref">Emissão: {{ $issuedLabel }}</div>
                    </td>
                </tr>
            </table>
        </div>

        {{-- AVISOS DE VERSÃO (SE APLICÁVEL) --}}
        @if(!$isCurrent && $isEquivalent)
            <div class="notice-bar notice-info">
                <strong>Via histórica equivalente à versão vigente.</strong>
                Este documento corresponde à revisão {{ $documentView['revision'] }}, com conteúdo material idêntico à revisão vigente.
                A consulta de autenticidade permanece ativa pelo QR Code abaixo.
            </div>
        @elseif(!$isCurrent)
            <div class="notice-bar notice-danger">
                <strong>Atenção — versão substituída.</strong>
                Esta cópia pertence à revisão {{ $documentView['revision'] }} e não representa o documento vigente.
                {{ $documentView['invalidation_reason'] }}
            </div>
        @endif

        {{-- STATUS E TIPO --}}
        <table class="status-strip">
            <tr>
                <td style="vertical-align: middle;">
                    <span class="status-kind">{{ $documentView['kind'] }}</span>
                    <span style="color: #93A69B;"> · </span>
                    <span style="font-size: 8px; color: #5C7267;">Revisão {{ $documentView['revision'] }}</span>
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

        {{-- CARDS KPI --}}
        <table class="kpis">
            <tr>
                <td class="kpi-card">
                    <div class="kpi-label">Valor total</div>
                    <div class="kpi-value">R$ {{ number_format($total, 2, ',', '.') }}</div>
                    <div class="kpi-sub">Montante do documento</div>
                </td>
                <td class="kpi-card paid">
                    <div class="kpi-label">Valor liquidado</div>
                    <div class="kpi-value" style="color: #146338;">R$ {{ number_format($paid, 2, ',', '.') }}</div>
                    <div class="kpi-sub">{{ $pct }}% do total quitado</div>
                </td>
                <td class="kpi-card {{ $balance > 0 ? 'balance-open' : 'balance-zero' }}">
                    <div class="kpi-label">{{ $balance > 0 ? 'Saldo em aberto' : 'Saldo quitado' }}</div>
                    <div class="kpi-value" style="color: {{ $balance > 0 ? '#9A4408' : '#146338' }};">R$ {{ number_format($balance, 2, ',', '.') }}</div>
                    <div class="kpi-sub">{{ $balance > 0 ? 'Pendente de liquidação' : 'Nenhuma pendência financeira' }}</div>
                </td>
            </tr>
        </table>

        {{-- BARRA DE LIQUIDAÇÃO --}}
        <div class="progress-wrap">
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

        {{-- DADOS DO DOCUMENTO --}}
        <div class="section">
            <table class="section-title">
                <tr>
                    <td><span>Dados do documento</span></td>
                    <td style="text-align: right;"><small>Identificação e origem</small></td>
                </tr>
            </table>
            <table class="meta-card">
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
                <table class="section-title">
                    <tr>
                        <td><span>Cheques vinculados</span></td>
                        <td style="text-align: right;"><small>{{ $checks->count() }} {{ $checks->count() === 1 ? 'registro' : 'registros' }}</small></td>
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
                                            <div style="font-size: 7.4px; color: #5C7267;">{{ $check->account_reference }}</div>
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
            <table class="section-title">
                <tr>
                    <td><span>Histórico de liquidações</span></td>
                    <td style="text-align: right;"><small>{{ $payments->count() }} {{ $payments->count() === 1 ? 'pagamento' : 'pagamentos' }}</small></td>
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
                <td style="width: 108px; padding-right: 12px;">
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
                        · Revisão <strong>{{ $documentView['revision'] }}</strong>
                        · Emitido em <strong>{{ $generatedAt->format('d/m/Y \à\s H:i') }}</strong>
                    </div>
                </td>
            </tr>
        </table>
    </div>
</body>
</html>
