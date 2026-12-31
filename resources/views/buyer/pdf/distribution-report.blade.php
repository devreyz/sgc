@php
    $modeLabels = [
        'complete' => 'Relatório Completo de Distribuições',
        'by_product' => 'Relatório Consolidado por Produto',
        'by_unit' => 'Relatório Consolidado por Unidade',
        'deliveries' => 'Relação Cronológica de Entregas',
    ];
    $docTitle = $modeLabels[$mode] ?? $modeLabels['complete'];
    $money = fn ($v) => 'R$ '.number_format((float) $v, 2, ',', '.');
    $qtyFmt = fn ($v) => number_format((float) $v, 3, ',', '.');
    $showProducts = in_array($mode, ['complete', 'by_product'], true);
    $showUnits = in_array($mode, ['complete', 'by_unit'], true);
    $showMatrix = in_array($mode, ['complete'], true);
    $showDeliveries = in_array($mode, ['complete', 'deliveries'], true);
@endphp
<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="utf-8">
    <title>{{ $docTitle }} — {{ $project->title }}</title>
    <style>
        body {
            font-family: DejaVu Sans, sans-serif;
            font-size: 9.5px;
            color: #1d2922;
            margin: 0;
            padding: 0;
            line-height: 1.38;
        }
        .rep-header {
            border-bottom: 2px solid #173c2e;
            padding-bottom: 8px;
            margin-bottom: 12px;
        }
        .rep-eyebrow {
            font-size: 7.5px;
            font-weight: 700;
            text-transform: uppercase;
            letter-spacing: 0.08em;
            color: #207346;
            margin-bottom: 2px;
        }
        .rep-title {
            font-size: 15px;
            font-weight: 800;
            color: #173c2e;
            margin: 0 0 3px;
        }
        .rep-meta {
            font-size: 8.5px;
            color: #4f5f55;
            margin: 0;
        }
        .rep-kpis {
            width: 100%;
            border-collapse: separate;
            border-spacing: 6px 0;
            margin: 0 -6px 12px;
        }
        .rep-kpi {
            width: 25%;
            border: 1px solid #d5e0d8;
            border-left: 3px solid #173c2e;
            background: #f5f8f5;
            border-radius: 5px;
            padding: 7px 9px;
            vertical-align: top;
        }
        .rep-kpi-label {
            font-size: 7px;
            font-weight: 700;
            text-transform: uppercase;
            letter-spacing: 0.05em;
            color: #55665c;
            display: block;
            margin-bottom: 2px;
        }
        .rep-kpi-val {
            font-size: 12px;
            font-weight: 800;
            color: #13251d;
            display: block;
        }
        .rep-section {
            margin-bottom: 14px;
            page-break-inside: auto;
        }
        .rep-section-title {
            font-size: 10px;
            font-weight: 800;
            color: #173c2e;
            border-left: 3px solid #207346;
            padding: 3px 0 3px 7px;
            margin: 0 0 6px;
            background: #eef4ef;
            page-break-after: avoid;
        }
        table.rep-table {
            width: 100%;
            border-collapse: collapse;
            font-size: 8.2px;
        }
        table.rep-table thead th {
            background: #173c2e;
            color: #f6fbf7;
            font-weight: 700;
            text-align: left;
            padding: 5px 6px;
            border: 1px solid #173c2e;
            font-size: 7.4px;
            text-transform: uppercase;
            letter-spacing: 0.03em;
        }
        table.rep-table tbody td {
            padding: 4.5px 6px;
            border: 1px solid #d9e0d7;
            vertical-align: top;
        }
        table.rep-table tbody tr:nth-child(even) td {
            background: #f8faf8;
        }
        table.rep-table tfoot th,
        table.rep-table tfoot td {
            background: #e7f0e7;
            color: #13251d;
            font-weight: 800;
            padding: 5px 6px;
            border: 1px solid #c3d2c6;
        }
        .num {
            text-align: right;
            white-space: nowrap;
        }
        .muted {
            color: #5c6c62;
            font-size: 7.6px;
        }
        .rep-empty {
            border: 1px dashed #bbc9bd;
            padding: 12px;
            text-align: center;
            color: #5c6c62;
            font-size: 8.5px;
        }
        .rep-share-bar {
            height: 5px;
            background: #e3ebe4;
            border-radius: 3px;
            margin-top: 2px;
            overflow: hidden;
        }
        .rep-share-fill {
            height: 5px;
            background: #207346;
        }
        .rep-sign-grid {
            width: 100%;
            border-collapse: collapse;
            margin-top: 24px;
            page-break-inside: avoid;
        }
        .rep-sign-grid td {
            width: 50%;
            text-align: center;
            padding: 0 18px;
            vertical-align: bottom;
        }
        .rep-sign-line {
            border-top: 1px solid #4f5f55;
            padding-top: 4px;
            font-size: 8px;
            color: #36453c;
        }
    </style>
</head>
<body>
    <div class="rep-header">
        <div class="rep-eyebrow">Portal da Organização Compradora · {{ $tenant->name ?? '' }}</div>
        <h1 class="rep-title">{{ $docTitle }}</h1>
        <p class="rep-meta">
            <strong>Organização compradora:</strong> {{ $organization->name }}
            &nbsp;·&nbsp;
            <strong>Projeto:</strong> {{ $project->title }}
            &nbsp;·&nbsp;
            <strong>Período:</strong> {{ $periodLabel }}@if($periodIsAuto) (automático das entregas)@endif
            @if($selectedCustomerName)
                &nbsp;·&nbsp;
                <strong>Unidade:</strong> {{ $selectedCustomerName }}
            @endif
        </p>
    </div>

    <table class="rep-kpis">
        <tr>
            <td class="rep-kpi">
                <span class="rep-kpi-label">Valor total distribuído</span>
                <span class="rep-kpi-val">{{ $money($total) }}</span>
            </td>
            <td class="rep-kpi">
                <span class="rep-kpi-label">Qtd. distribuída</span>
                <span class="rep-kpi-val">{{ $qtyFmt($totalDistributed) }}</span>
            </td>
            <td class="rep-kpi">
                <span class="rep-kpi-label">Produtos / Unidades</span>
                <span class="rep-kpi-val">{{ $byProduct->count() }} prod. · {{ $byCustomer->count() }} unid.</span>
            </td>
            <td class="rep-kpi">
                <span class="rep-kpi-label">Entregas / Saldo</span>
                <span class="rep-kpi-val">{{ $deliveries->count() }} ent. · {{ $qtyFmt($totalPending) }}</span>
            </td>
        </tr>
    </table>

    @if($showProducts)
        <div class="rep-section">
            <h2 class="rep-section-title">1. Resumo consolidado por produto</h2>
            @if($byProduct->isNotEmpty())
                <table class="rep-table">
                    <thead>
                        <tr>
                            <th>Produto</th>
                            <th>Unid.</th>
                            <th class="num">Solicitado</th>
                            <th class="num">Distribuído</th>
                            <th class="num">Participação</th>
                            <th class="num">Valor total</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach($byProduct as $p)
                            @php $pct = $total > 0 ? round(($p['total_value'] / $total) * 100, 1) : 0; @endphp
                            <tr>
                                <td><strong>{{ $p['name'] }}</strong></td>
                                <td>{{ $p['unit'] }}</td>
                                <td class="num">{{ $qtyFmt($p['requested']) }}</td>
                                <td class="num">{{ $qtyFmt($p['distributed']) }}</td>
                                <td class="num" style="width:90px">
                                    {{ number_format($pct, 1, ',', '.') }}%
                                    <div class="rep-share-bar"><div class="rep-share-fill" style="width: {{ min(100, max(2, $pct)) }}%"></div></div>
                                </td>
                                <td class="num"><strong>{{ $money($p['total_value']) }}</strong></td>
                            </tr>
                        @endforeach
                    </tbody>
                    <tfoot>
                        <tr>
                            <th colspan="2">Total geral</th>
                            <th class="num">{{ $qtyFmt($totalRequested) }}</th>
                            <th class="num">{{ $qtyFmt($totalDistributed) }}</th>
                            <th class="num">100,0%</th>
                            <th class="num">{{ $money($total) }}</th>
                        </tr>
                    </tfoot>
                </table>
            @else
                <div class="rep-empty">Nenhuma entrega consolidada para os filtros informados.</div>
            @endif
        </div>
    @endif

    @if($showUnits)
        <div class="rep-section">
            <h2 class="rep-section-title">{{ $showProducts ? '2.' : '1.' }} Resumo consolidado por unidade recebedora</h2>
            @if($byCustomer->isNotEmpty())
                <table class="rep-table">
                    <thead>
                        <tr>
                            <th>Unidade recebedora</th>
                            <th class="num">Qtd. distribuída</th>
                            <th class="num">Participação</th>
                            <th class="num">Valor total</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach($byCustomer as $c)
                            @php $pct = $total > 0 ? round(($c['total_value'] / $total) * 100, 1) : 0; @endphp
                            <tr>
                                <td><strong>{{ $c['name'] }}</strong></td>
                                <td class="num">{{ $qtyFmt($c['distributed']) }}</td>
                                <td class="num">{{ number_format($pct, 1, ',', '.') }}%</td>
                                <td class="num"><strong>{{ $money($c['total_value']) }}</strong></td>
                            </tr>
                        @endforeach
                    </tbody>
                    <tfoot>
                        <tr>
                            <th>Total geral</th>
                            <th class="num">{{ $qtyFmt($totalDistributed) }}</th>
                            <th class="num">100,0%</th>
                            <th class="num">{{ $money($total) }}</th>
                        </tr>
                    </tfoot>
                </table>
            @else
                <div class="rep-empty">Nenhuma unidade com entregas no período selecionado.</div>
            @endif
        </div>
    @endif

    @if($showMatrix)
        <div class="rep-section">
            <h2 class="rep-section-title">3. Detalhamento por unidade × produto</h2>
            @if($rows->isNotEmpty())
                <table class="rep-table">
                    <thead>
                        <tr>
                            <th>Unidade</th>
                            <th>Produto</th>
                            <th class="num">Solicitado</th>
                            <th class="num">Distribuído</th>
                            <th class="num">Saldo</th>
                            <th class="num">Unitário</th>
                            <th class="num">Total</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach($rows as $row)
                            <tr>
                                <td>{{ $row['customer']?->report_name ?? $row['customer']?->name }}</td>
                                <td>{{ $row['product']?->name }} <span class="muted">({{ $row['product']?->unit ?: 'un' }})</span></td>
                                <td class="num">{{ $qtyFmt($row['requested_quantity']) }}</td>
                                <td class="num"><strong>{{ $qtyFmt($row['distributed_quantity']) }}</strong></td>
                                <td class="num">{{ $qtyFmt($row['pending_quantity']) }}</td>
                                <td class="num">{{ $money($row['unit_price']) }}</td>
                                <td class="num"><strong>{{ $money($row['total_value']) }}</strong></td>
                            </tr>
                        @endforeach
                    </tbody>
                    <tfoot>
                        <tr>
                            <th colspan="6" class="num">Total geral</th>
                            <th class="num">{{ $money($total) }}</th>
                        </tr>
                    </tfoot>
                </table>
            @else
                <div class="rep-empty">Nenhum registro detalhado encontrado.</div>
            @endif
        </div>
    @endif

    @if($showDeliveries)
        <div class="rep-section">
            <h2 class="rep-section-title">{{ $mode === 'deliveries' ? '1.' : '4.' }} Relação cronológica de entregas individuais ({{ $deliveries->count() }})</h2>
            @if($deliveries->isNotEmpty())
                <table class="rep-table">
                    <thead>
                        <tr>
                            <th>Data</th>
                            <th>Unidade</th>
                            <th>Produto</th>
                            <th>Produtor / Fornecedor</th>
                            <th class="num">Qtd.</th>
                            <th class="num">Unitário</th>
                            <th class="num">Total</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach($deliveries as $delivery)
                            @php
                                $dVal = (float) $delivery->quantity * (float) $delivery->unit_price;
                                $producerName = $delivery->associate?->user?->name ?: ($delivery->associate?->nickname ?: '—');
                            @endphp
                            <tr>
                                <td style="white-space:nowrap">{{ $delivery->delivery_date?->format('d/m/Y') ?: '—' }}</td>
                                <td>{{ $delivery->customer?->trade_name ?: ($delivery->customer?->name ?: '—') }}</td>
                                <td>{{ $delivery->product?->name ?: '—' }}</td>
                                <td>{{ $producerName }}</td>
                                <td class="num">{{ $qtyFmt($delivery->quantity) }} {{ $delivery->product?->unit ?: '' }}</td>
                                <td class="num">{{ $money($delivery->unit_price) }}</td>
                                <td class="num"><strong>{{ $money($dVal) }}</strong></td>
                            </tr>
                        @endforeach
                    </tbody>
                    <tfoot>
                        <tr>
                            <th colspan="6" class="num">Total das entregas ({{ $deliveries->count() }})</th>
                            <th class="num">{{ $money($deliveries->sum(fn ($d) => (float) $d->quantity * (float) $d->unit_price)) }}</th>
                        </tr>
                    </tfoot>
                </table>
            @else
                <div class="rep-empty">Nenhuma entrega individual aprovada encontrada no período.</div>
            @endif
        </div>
    @endif

    <table class="rep-sign-grid">
        <tr>
            <td>
                <div class="rep-sign-line">
                    <strong>{{ $organization->name }}</strong><br>
                    Organização compradora
                </div>
            </td>
            <td>
                <div class="rep-sign-line">
                    <strong>{{ $tenant->name ?? 'Organização fornecedora' }}</strong><br>
                    Fornecedora / Gestão
                </div>
            </td>
        </tr>
    </table>
</body>
</html>
