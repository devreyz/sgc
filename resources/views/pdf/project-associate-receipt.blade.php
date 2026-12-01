@php
    /**
     * Comprovante de Entrega do Associado
     *
     * Variáveis esperadas:
     *   $receipt         - AssociateReceipt|null
     *   $tenant          - Tenant
     *   $project         - SalesProject
     *   $associate       - Associate (com associate->user)
     *   $summary         - array: gross_value, admin_fee, net_value, deliveries_count, total_quantity
     *   $productsSummary - array of arrays: product_name, unit, quantity, gross, admin_fee, net
     */
    $logoPath = null;
    $hasLogo = false;
    if ($tenant && !empty($tenant->logo)) {
        $raw = trim($tenant->logo);
        // Se já for uma URL absoluta, use como está
        if (preg_match('/^https?:\/\//i', $raw) || str_starts_with($raw, '//')) {
            $logoPath = $raw;
            $hasLogo = true;
        } else {
            // Prioriza arquivo em public/storage
            $candidate = public_path('storage/' . $raw);
            if (file_exists($candidate)) {
                $logoPath = $candidate;
                $hasLogo = true;
            } else {
                // tenta caminho relativo em public
                $candidate2 = public_path($raw);
                if (file_exists($candidate2)) {
                    $logoPath = $candidate2;
                    $hasLogo = true;
                } else {
                    // fallback para URL pública (asset) — pode ser usado pelo gerador de PDF
                    $logoPath = asset('storage/' . ltrim($raw, '/'));
                    $hasLogo = true;
                }
            }
        }
    }

    $receiptLabel = isset($receipt) ? $receipt->formatted_number : '—';
    $presentation = \App\Services\AssociateReceiptPresentation::settings($project ?? null);
    $receiptDates = \App\Services\AssociateReceiptPresentation::dateSettings($receipt_dates ?? [], $presentation);
    $issuedAt = \App\Services\ReceiptDatePresentation::issue($receipt->issued_at ?? today(), $receiptDates);

    $primaryColor = '#333';
    $lineColor    = '#c0c8d4';
    $textColor    = '#333';

    $isSecondCopy = $isSecondCopy ?? false;
    $copyLabels = $copyLabels ?? [$isSecondCopy ? '2ª VIA' : null];
    $isStandalone = empty($project);

    $hasContract = !$isStandalone && !empty($project->contract_number);
    $hasProcess  = !$isStandalone && !empty($project->process_number);
    $associateTerm = $tenant?->associateTerm() ?? 'Associado';
    $pdfSections = \App\Services\AssociateReceiptPresentation::tableSections(
        $visible_sections ?? ['associate_info', 'project_info', 'deliveries', 'financial', 'signature'],
        'deliveries',
        $presentation['table_mode'],
    );
    $showSection = fn (string $section): bool => in_array($section, $pdfSections, true);
@endphp
<!DOCTYPE html>
<html lang="pt-BR">
<head>
<meta charset="UTF-8">
<style>
@page { size: {{ $system_pdf_paper ?? 'a4' }} {{ $system_pdf_orientation ?? 'portrait' }}; margin: 0; }
* { margin: 0; padding: 0; box-sizing: border-box; }
body {
    font-family: 'DejaVu Sans', Arial, sans-serif;
    font-size: 11px;
    color: #1e3a5f;
    background: #fff;
    padding: 11mm 14mm 10mm 14mm;
}
.hdr { display: table; width: 100%; padding-bottom: 6px; border-bottom: 2px solid {{ $primaryColor }}; margin-bottom: 9px; }
.hdr-logo { display: table-cell; width: 56px; padding-top: 2px; vertical-align: top; }
.hdr-logo img { width: 52px; height: 52px; object-fit: contain; border: 0; outline: none; }
.hdr-org  { display: table-cell; vertical-align: top; padding-left: 9px; }
.hdr-org .org-name { font-size: 11px; width: 90%; font-weight: bold; color: {{ $textColor }}; text-transform: uppercase; line-height: 1.3; }
.hdr-org .org-meta { font-size: 9px; color: #444; margin-top: 2px; line-height: 1.4; }
.hdr-right { display: table-cell; text-align: right; vertical-align: start; white-space: nowrap; }
.hdr-right .doc-type { font-size: 9px; font-weight: bold; color: {{ $textColor }}; text-transform: uppercase; letter-spacing: 0.5px; display: block; margin-bottom: 4px; }
.hdr-right .doc-num  { font-size: 15px; font-weight: bold; color: {{ $textColor }}; display: block; }
.hdr-right .doc-date { font-size: 9.5px; color: #505050; display: block; margin-top: 2px; }
.hdr-right .doc-cheque-label { font-size: 9px; color: #505050; display: block; margin-top: 6px; }
.hdr-right .doc-cheque-box { display: inline-block; width: 100px; height: 28px; border: 1px solid #000; margin-top: 6px; text-align: center; font-weight: bold; line-height: 28px; color: #000; }
.assoc-row { display: table; width: 100%; margin-bottom: 14px; border-bottom: 1px solid {{ $lineColor }}; padding-bottom: 10px; }
.assoc-col  { display: table-cell; vertical-align: top; padding-right: 20px; }
.assoc-col-last { display: table-cell; vertical-align: top; }
.field-label { font-size: 8.5px; color: #6e6e6e; text-transform: uppercase; letter-spacing: 0.3px; display: block; margin-bottom: 2px; }
.field-value { font-size: 12px; font-weight: bold; color: #333; }
.proj-strip { background: #f4f6f8; border-left: 3px solid {{ $primaryColor }}; padding: 6px 9px; margin-bottom: 8px; display: table; width: 100%; }
.proj-cell { display: table-cell; vertical-align: top; padding-right: 20px; }
.proj-cell-last { display: table-cell; vertical-align: top; }
.proj-label { font-size: 8.5px; color: #5e5e5e; display: block; }
.proj-value { font-size: 10.5px; font-weight: bold; color: #333; }
.decl { margin-bottom: 14px; padding: 10px 14px; border: 1px solid {{ $lineColor }}; background: #fafbfc; }
.decl p { font-size: 11px; line-height: 1.7; color: #333; text-align: justify; }
.decl strong { color: {{ $textColor }}; }
.sec-label { font-size: 9.5px; font-weight: bold; color: {{ $textColor }}; text-transform: uppercase; letter-spacing: 0.3px; border-left: 3px solid {{ $primaryColor }}; padding-left: 6px; margin: 8px 0 5px; }
/* ─── Tabela de entregas (estilo limpo) ─── */
table.tbl { width: 100%; border-collapse: collapse; margin-bottom: 8px; font-size: 8.5pt; }
table.tbl thead tr { background: #f7f7f7; }
table.tbl thead th { border: 1px solid #d1d5db; padding: 4px 6px; text-align: left; vertical-align: middle; font-size: 8pt; font-weight: 700; color: #374151; }
table.tbl thead th.r { text-align: right; }
table.tbl tbody td { border: 1px solid #e5e7eb; padding: 3px 5px; vertical-align: middle; }
table.tbl tbody td.r { text-align: right; }
table.tbl tfoot td { padding: 5px 6px; vertical-align: middle; font-weight: 700; background: #fff; border-top: 2px solid #6b7280; font-size: 8.5pt; }
table.tbl tfoot td.r { text-align: right; }
table.tbl .fee-col { width: 1%; white-space: nowrap; }
table.tbl .money-col { width: 1%; white-space: nowrap; }
.receipt-data-table .group-cell { color: #374151; }
.receipt-data-table .group-continuation-context { color: #8e95a1; font-size: 6.5pt; line-height: 1.15; }
.receipt-data-table .group-continuation-label { color: #8e95a1; font-size: 6pt; font-style: italic; font-weight: normal; }
.receipt-data-table tr.group-first .group-cell { border-bottom-color: transparent; }
.receipt-data-table tr.group-middle .group-cell { border-top-color: transparent; border-bottom-color: transparent; }
.receipt-data-table tr.group-last .group-cell,
.receipt-data-table tr.group-total .group-cell { border-top-color: transparent; }
.receipt-data-table tr.group-single .group-cell { border-top-color: #e5e7eb; border-bottom-color: #e5e7eb; }
/* ─── Resumo financeiro ─── */
.fin-summary { display: table; width: 100%; margin-bottom: 8px; border: 1px solid #d1d5db; border-radius: 3px; background: #fff; font-size: 8.5pt; page-break-inside: avoid; }
.fin-left  { display: table-cell; vertical-align: top; width: 35%; padding: 6px 8px; border-right: 1px solid #e2e8f0; }
.fin-right { display: table-cell; vertical-align: top; width: 65%; padding: 6px 9px; }
.fin-label { font-size: 7.5pt; color: #636a78; text-transform: uppercase; letter-spacing: 0.03em; display: block; margin-bottom: 3px; }
.fin-cheque-box { border: 1px solid #9ca3af; background: #fff; border-radius: 2px; padding: 4px 8px; font-size: 9pt; font-weight: 700; min-height: 22px; }
.fin-cheque-empty { border-bottom: 1px solid #374151; height: 20px; width: 100%; }
.fin-row { display: table; width: 100%; padding: 2px 0; }
.fin-row-label { display: table-cell; color: #4b5563; font-size: 8pt; padding: 1px 0; }
.fin-row-val   { display: table-cell; text-align: right; white-space: nowrap; font-size: 8.5pt; padding: 1px 0; }
.fin-total { background: #fff; font-weight: 700; }
.c-danger { color: #dc2626; }
.c-success { color: #059669; }
.sig-area { margin-top: 30px; display: table; width: 55%; page-break-inside: avoid; }
.sig-block { display: table-cell; text-align: center; }
.sig-line { border-top: 1px solid #333; padding-top: 6px; margin-top: 40px; font-size: 11px; font-weight: bold; }
.sig-role { font-size: 9px; color: #505050; margin-top: 3px; }
.sig-doc  { font-size: 9px; color: #333; margin-top: 1px; }
.ftr { margin-top: 10px; border-top: 1px solid {{ $lineColor }}; padding-top: 4px; text-align: center; font-size: 8px; color: #6e6e6e; }
@include('pdf.partials.theme')
</style>
</head>
<body>
@foreach($copyLabels as $copyIndex => $copyLabel)
<div class="receipt-copy">

{{-- ═══ CABEÇALHO ═══ --}}
<div class="hdr" style="table-layout:fixed;">
        @unless($suppress_internal_header ?? false)
        <div style="display:table-cell;width:63%;vertical-align:top;text-align:left;">
            <div style="position:relative;@if(filled($pdf_brand_logo_html ?? null) || $hasLogo) padding-left:58px;min-height:50px; @endif">
    <div class="hdr-logo" style="position:absolute;display:block;left:0;top:0;width:48px;padding:0;">
        @if(filled($pdf_brand_logo_html ?? null)){!! $pdf_brand_logo_html !!}@elseif($hasLogo)<img src="{{ $logoPath }}" alt="Logo">@endif
    </div>
    <div class="hdr-org" style="display:block;text-align:left;padding-left:0;word-wrap:break-word;">
        <div class="org-name">{{ $tenant->name ?? '' }}</div>
        <div class="org-meta">
            @if($tenant?->cnpj)
                CNPJ: {{ $tenant->cnpj }}<br>
            @endif
            @if($tenant?->city)
                {{ $tenant->city }}
                @if($tenant?->state)
                    / {{ $tenant->state }}
                @endif
            @endif
        </div>
    </div>
            </div>
        </div>
        @endunless
    <div class="hdr-right" style="white-space:normal;padding-left:14px;">
        <span class="doc-type">Comprovante de Entrega{{ $copyLabel ? ' — '.$copyLabel : '' }}</span>
        <span class="doc-num">{{ ($is_preview ?? false) ? 'PRÉVIA • SEM VALIDADE' : 'Nº '.$receiptLabel }}</span>
        @if(($show_issued_date ?? true) && !$presentation['hide_issued_date'])
            <div style="margin-top:3px;font-size:8pt;color:#4b5563;">Data de emissão: {{ $issuedAt }}</div>
        @endif
    
        @if($showSection('financial'))
        <div style="text-align:right; margin-top:6px;">
            <div style="font-size:9px; color:#5e5e5e; text-transform:uppercase; letter-spacing:0.04em;">Valor Líquido</div>
            <div style="color:#1a5c3a; font-size:14px; font-weight:700; margin-top:4px;">R$ {{ number_format($summary['net_value'], 2, ',', '.') }}</div>
        </div>
        @endif
        
    </div>
</div>


{{-- ═══ PROJETO / PERÍODO ═══ --}}
@if($showSection('associate_info') || $showSection('project_info'))
<div class="proj-strip">
    @if($isStandalone)
        @if($showSection('associate_info'))
        <div class="proj-cell" style="width:50%;">
            <span class="proj-label">Nome</span>
            <span class="proj-value">{{ $associate->display_name ?? $associateTerm.' nao identificado' }}</span>
        </div>
        @endif
        
        @if(isset($receipt) && $receipt->from_date)
        <div class="proj-cell" style="width:25%;">
            <span class="proj-label">Período De</span>
            <span class="proj-value">{{ $receipt->from_date->format('d/m/Y') }}</span>
        </div>
        @endif
        @if(isset($receipt) && $receipt->to_date)
        <div class="proj-cell-last" style="width:25%;">
            <span class="proj-label">Até</span>
            <span class="proj-value">{{ $receipt->to_date->format('d/m/Y') }}</span>
        </div>
        @endif
    @else
    @if($showSection('associate_info'))
    <div class="proj-cell" style="width:50%;">
            <span class="proj-label">Nome</span>
            <span class="proj-value">{{ $associate->display_name ?? $associateTerm.' nao identificado' }}</span>
        </div>
    @endif
        @if($showSection('project_info'))
        <div class="proj-cell" style="width: 50%;">
            <span class="proj-label">Referente</span>
            <span class="proj-value">{{ $project->title }}</span>
        </div>
        @endif
        
       
        
    @endif
</div>
@endif


@php
    // Colunas opcionais — padrão: unit_price + gross (admin_fee e net ficam no resumo abaixo)
    $reportAnnotationService = app(\App\Services\ReceiptReportAnnotationService::class);
    $reportAnnotations = isset($receipt) ? $reportAnnotationService->notes($receipt) : [];
    $reportAnnotationPosition = $receipt->report_annotations_position ?? 'after';
    $vcols         = $visible_columns ?? ['delivery_date', 'unit_price', 'gross'];
    $showDeliveryDate = in_array('delivery_date', $vcols, true) && ($receiptDates['transaction_mode'] ?? '') !== 'hidden';
    $displayProducts = $showDeliveryDate
        ? ($productsByDate ?? $productsSummary ?? [])
        : ($productsSummary ?? []);
    $showUnitPrice = in_array('unit_price', $vcols);
    $showGross     = in_array('gross',      $vcols);
    $showAdminFee  = in_array('admin_fee',  $vcols);
    $showNet       = in_array('net',        $vcols);
    $selectedFeeColumns = collect($feeColumns ?? [])
        ->filter(fn ($fee) => in_array($fee['key'], $vcols, true))
        ->values();
    $tableScale = in_array((int) ($table_scale ?? 100), [70, 80, 90, 100], true)
        ? (int) ($table_scale ?? 100)
        : 100;
    $tableScaleRatio = $tableScale / 100;
    $summaryCustomerIds = collect($summary['customer_ids'] ?? [])->map(fn ($id) => (int) $id)->unique()->values();
    $hideCustomerColumn = isset($project)
        && (int) ($project->customer_id ?? 0) > 0
        && $summaryCustomerIds->count() === 1
        && (int) $summaryCustomerIds->first() === (int) $project->customer_id;
    $leadingColumnCount = 2 + ($showDeliveryDate ? 1 : 0) + ($hideCustomerColumn ? 0 : 1);
@endphp
<style>
    table.receipt-data-table { font-size: {{ 8.5 * $tableScaleRatio }}pt !important; }
    table.receipt-data-table thead th { font-size: {{ 8 * $tableScaleRatio }}pt !important; padding: {{ 4 * $tableScaleRatio }}px {{ 6 * $tableScaleRatio }}px !important; }
    table.receipt-data-table tbody td,
    table.receipt-data-table tfoot td { padding: {{ 4 * $tableScaleRatio }}px {{ 6 * $tableScaleRatio }}px !important; }
    table.receipt-data-table .fee-col { width: 1% !important; white-space: nowrap !important; }
    table.receipt-data-table .money-col { width: 1% !important; white-space: nowrap !important; }
    table.receipt-data-table thead { display: table-header-group; }
    table.receipt-data-table tfoot { display: table-row-group; }
    table.receipt-data-table,
    table.receipt-data-table tbody { page-break-inside: auto; break-inside: auto; }
    table.receipt-data-table tr { page-break-inside: avoid; break-inside: avoid; }
    table.receipt-data-table tr.group-first .group-cell { border-bottom-color: transparent !important; }
    table.receipt-data-table tr.group-middle .group-cell { border-top-color: transparent !important; border-bottom-color: transparent !important; }
    table.receipt-data-table tr.group-last .group-cell,
    table.receipt-data-table tr.group-total .group-cell { border-top-color: transparent !important; }
    .product-totals-block { page-break-inside: avoid; }
</style>
@if($showSection('signature'))
@include('pdf.partials.receipt-consent', [
    'consentKind' => \App\Services\ReceiptConsentRenderer::ASSOCIATE,
    'consentPosition' => 'before',
    'consentFinancial' => [
        'gross' => $summary['gross_value'] ?? 0,
        'fees' => $summary['admin_fee'] ?? 0,
        'net' => $summary['net_value'] ?? 0,
        'items_count' => $summary['deliveries_count'] ?? null,
    ],
])
@endif
{{-- ═══ ENTREGAS POR CLIENTE ═══ --}}

@if($showSection('deliveries'))
@if($showSection('product_totals') && !empty($productTotals))
<div class="sec-label">Entregas detalhadas</div>
@endif
@if($reportAnnotationPosition === 'before')
@include('pdf.partials.receipt-report-annotations')
@endif
<table class="tbl receipt-data-table" data-receipt-table="detailed">
    @include('pdf.partials.associate-receipt-table-head')
    <tbody>
    @foreach($displayProducts as $ps)
        @php
            $distributionRows = collect($ps['distributions'] ?? [])->values();
            $rowCount = $distributionRows->count();
            $groupDate = \App\Services\ReceiptDatePresentation::transaction($ps['delivery_date'] ?? null, $receiptDates);
        @endphp
        @foreach($distributionRows as $distributionIndex => $dist)
        @php
            $isFirstGroupRow = $distributionIndex === 0;
            $isLastGroupRow = $distributionIndex === $rowCount - 1;
            $groupPosition = $rowCount === 1
                ? 'single'
                : ($isFirstGroupRow
                    ? 'first'
                    : ($isLastGroupRow ? 'last' : 'middle'));
        @endphp
        <tr class="group-{{ $groupPosition }}">
            <td class="group-cell">
                @if($isFirstGroupRow)
                    <strong>{{ $ps['product_name'] }}</strong><sup>{{ $reportAnnotationService->markers($reportAnnotations, (int) ($ps['product_id'] ?? 0), (array) ($dist['distribution_ids'] ?? [])) }}</sup>
                @else
                    <span class="group-continuation-context">{{ $ps['product_name'] }}</span>
                    <span class="group-continuation-label"></span>
                    @if($hideCustomerColumn)<sup>{{ $reportAnnotationService->markers($reportAnnotations, 0, (array) ($dist['distribution_ids'] ?? [])) }}</sup>@endif
                @endif
            </td>
            @if($showDeliveryDate)
            <td class="group-cell" style="white-space:nowrap;">
                @if($isFirstGroupRow)
                    {{ $groupDate }}
                @else
                    <span class="group-continuation-context">{{ $groupDate }}</span>
                    <span class="group-continuation-label"></span>
                @endif
            </td>
            @endif
            @unless($hideCustomerColumn)<td>{{ $dist['customer_name'] }}@unless($isFirstGroupRow)<sup>{{ $reportAnnotationService->markers($reportAnnotations, 0, (array) ($dist['distribution_ids'] ?? [])) }}</sup>@endunless</td>@endunless
            <td class="r">{{ number_format($dist['quantity'], 3, ',', '.') }}&nbsp;{{ $ps['unit'] }}</td>
            @if($showUnitPrice)<td class="r money-col">R$&nbsp;{{ number_format($dist['unit_price'] ?? 0, 2, ',', '.') }}</td>@endif
            @if($showGross)<td class="r money-col">R$&nbsp;{{ number_format($dist['gross'], 2, ',', '.') }}</td>@endif
            @if($showAdminFee)<td class="r fee-col c-danger">-&nbsp;R$&nbsp;{{ number_format($dist['admin_fee'], 2, ',', '.') }}</td>@endif
            @foreach($selectedFeeColumns as $fee)
                <td class="r fee-col {{ $fee['nature'] === 'accrual' ? 'c-success' : 'c-danger' }}">
                    {{ $fee['nature'] === 'accrual' ? '+' : '-' }}&nbsp;R$&nbsp;{{ number_format($dist['fee_values'][$fee['key']] ?? 0, 2, ',', '.') }}
                </td>
            @endforeach
            @if($showNet)<td class="r c-success" style="font-weight:600">R$&nbsp;{{ number_format($dist['net'], 2, ',', '.') }}</td>@endif
        </tr>
        @endforeach
        @if($rowCount > 1)
        <tr class="group-total group-last">
            <td class="group-cell">
                @if($hideCustomerColumn)<span style="font-size:8pt;color:#4b5563;font-style:italic;">↳ Total ({{ $rowCount }} dist.)</span>@else&nbsp;@endif
            </td>
            @if($showDeliveryDate)<td class="group-cell">&nbsp;</td>@endif
            @unless($hideCustomerColumn)
                <td style="font-size:8pt;color:#4b5563;padding:3px 6px;font-style:italic;border-top:1px dashed #9ca3af;">↳ Total ({{ $rowCount }} dist.)</td>
            @endunless
            <td class="r" style="font-weight:700;font-size:8.5pt;padding:3px 6px;border-top:1px dashed #9ca3af;">{{ number_format($ps['total_quantity'], 3, ',', '.') }}&nbsp;{{ $ps['unit'] }}</td>
            @if($showUnitPrice)<td class="money-col" style="border-top:1px dashed #9ca3af;padding:3px 6px;"></td>@endif
            @if($showGross)<td class="r money-col" style="font-weight:700;padding:3px 6px;border-top:1px dashed #9ca3af;">R$&nbsp;{{ number_format($ps['total_gross'], 2, ',', '.') }}</td>@endif
            @if($showAdminFee)<td class="r fee-col c-danger" style="font-weight:700;padding:3px 6px;border-top:1px dashed #9ca3af;">-&nbsp;R$&nbsp;{{ number_format($ps['total_admin_fee'], 2, ',', '.') }}</td>@endif
            @foreach($selectedFeeColumns as $fee)
                <td class="r fee-col {{ $fee['nature'] === 'accrual' ? 'c-success' : 'c-danger' }}" style="font-weight:700;padding:3px 6px;border-top:1px dashed #9ca3af;">
                    {{ $fee['nature'] === 'accrual' ? '+' : '-' }}&nbsp;R$&nbsp;{{ number_format($ps['fee_totals'][$fee['key']] ?? 0, 2, ',', '.') }}
                </td>
            @endforeach
            @if($showNet)<td class="r c-success" style="font-weight:700;padding:3px 6px;border-top:1px dashed #9ca3af;">R$&nbsp;{{ number_format($ps['total_net'], 2, ',', '.') }}</td>@endif
        </tr>
        @endif
    @endforeach
    </tbody>
    <tfoot>
        <tr>
            <td colspan="{{ $leadingColumnCount }}"><strong>TOTAL GERAL</strong></td>
            @if($showUnitPrice)<td class="r money-col"></td>@endif
            @if($showGross)<td class="r money-col">R$&nbsp;{{ number_format($summary['gross_value'], 2, ',', '.') }}</td>@endif
            @if($showAdminFee)<td class="r fee-col c-danger">-&nbsp;R$&nbsp;{{ number_format($summary['admin_fee'], 2, ',', '.') }}</td>@endif
            @foreach($selectedFeeColumns as $fee)
                <td class="r fee-col {{ $fee['nature'] === 'accrual' ? 'c-success' : 'c-danger' }}">
                    {{ $fee['nature'] === 'accrual' ? '+' : '-' }}&nbsp;R$&nbsp;{{ number_format($summary['fee_totals'][$fee['key']] ?? 0, 2, ',', '.') }}
                </td>
            @endforeach
            @if($showNet)<td class="r">R$&nbsp;{{ number_format($summary['net_value'], 2, ',', '.') }}</td>@endif
        </tr>
    </tfoot>
</table>
@if($reportAnnotationPosition !== 'before')
@include('pdf.partials.receipt-report-annotations')
@endif
@endif

{{-- ═══ TOTAIS GERAIS POR PRODUTO ═══ --}}
@if($showSection('product_totals') && !empty($productTotals))
<div class="product-totals-block">
    <div class="sec-label">Totais gerais por produto no período</div>
    <table class="tbl receipt-data-table" data-receipt-table="grouped">
        <thead>
            <tr>
                <th>Produto</th>
                <th class="r">Quantidade total</th>
                <th class="r">Valor bruto</th>
                <th class="r">Ajustes</th>
                <th class="r">Valor líquido</th>
            </tr>
        </thead>
        <tbody>
            @foreach($productTotals as $productTotal)
            @php $productAdjustment = (float) ($productTotal['total_net'] ?? 0) - (float) ($productTotal['total_gross'] ?? 0); @endphp
            <tr>
                <td>{{ $productTotal['product_name'] }}</td>
                <td class="r">{{ number_format((float) $productTotal['total_quantity'], 3, ',', '.') }}&nbsp;{{ $productTotal['unit'] }}</td>
                <td class="r">R$&nbsp;{{ number_format((float) $productTotal['total_gross'], 2, ',', '.') }}</td>
                <td class="r {{ $productAdjustment >= 0 ? 'c-success' : 'c-danger' }}">
                    {{ $productAdjustment > 0 ? '+' : ($productAdjustment < 0 ? '-' : '') }}&nbsp;R$&nbsp;{{ number_format(abs($productAdjustment), 2, ',', '.') }}
                </td>
                <td class="r"><strong>R$&nbsp;{{ number_format((float) $productTotal['total_net'], 2, ',', '.') }}</strong></td>
            </tr>
            @endforeach
        </tbody>
    </table>
</div>
@endif

{{-- ═══ RESUMO FINANCEIRO + CHEQUE ═══ --}}
@if($showSection('financial'))
@php
    $__cheque_val  = $receipt?->cheque_number ?? $receipt?->check_number ?? null;
    $__feeBreakdown = $feeBreakdown ?? null;

    // Agrupa: descontos e acréscimos a partir do breakdown (se disponível)
    $__discounts = [];
    $__accruals  = [];
    if (! empty($__feeBreakdown['fees'])) {
        foreach ($__feeBreakdown['fees'] as $__f) {
            if (($__f['nature'] ?? 'discount') === 'accrual') {
                $__accruals[] = $__f;
            } else {
                $__discounts[] = $__f;
            }
        }
    }
    $__hasFeeDetail = ! empty($__feeBreakdown['has_detail']) && (! empty($__discounts) || ! empty($__accruals));
@endphp
<div class="fin-summary">
    <div class="fin-left">
        <span class="fin-label">Nº do Cheque / Documento</span>
        @if($__cheque_val)
            <div class="fin-cheque-box">{{ $__cheque_val }}</div>
        @else
            <div class="fin-cheque-empty"></div>
            <span style="font-size:7pt;color:#8e95a1;margin-top:3px;display:block;">Preencher se aplicável</span>
        @endif
    </div>
    <div class="fin-right">
        <div class="fin-row">
            <span class="fin-row-label">Valor Bruto Total</span>
            <span class="fin-row-val">R$&nbsp;{{ number_format($summary['gross_value'], 2, ',', '.') }}</span>
        </div>

        @if($__hasFeeDetail)
            {{-- Descontos detalhados --}}
            @if(! empty($__discounts))
                <div class="fin-row" style="margin-top:2px">
                    <span class="fin-row-label" style="font-size:7.5pt;color:#636a78;font-style:italic">Descontos</span>
                    <span class="fin-row-val" style="font-size:7.5pt;color:#636a78"></span>
                </div>
                @foreach($__discounts as $__fd)
                    <div class="fin-row" style="padding-left:8px">
                        <span class="fin-row-label">{{ $__fd['name'] }}@if($__fd['label']) ({{ $__fd['label'] }})@endif</span>
                        <span class="fin-row-val c-danger">-&nbsp;R$&nbsp;{{ number_format($__fd['amount'], 2, ',', '.') }}</span>
                    </div>
                @endforeach
            @endif
            {{-- Acréscimos detalhados --}}
            @if(! empty($__accruals))
                <div class="fin-row" style="margin-top:2px">
                    <span class="fin-row-label" style="font-size:7.5pt;color:#636a78;font-style:italic">Acréscimos</span>
                    <span class="fin-row-val" style="font-size:7.5pt;color:#636a78"></span>
                </div>
                @foreach($__accruals as $__fa)
                    <div class="fin-row" style="padding-left:8px">
                        <span class="fin-row-label">{{ $__fa['name'] }}@if($__fa['label']) ({{ $__fa['label'] }})@endif</span>
                        <span class="fin-row-val c-success">+&nbsp;R$&nbsp;{{ number_format($__fa['amount'], 2, ',', '.') }}</span>
                    </div>
                @endforeach
            @endif
        @else
            {{-- Fallback: exibe somente o total das taxas --}}
            @if($summary['admin_fee'] > 0)
                <div class="fin-row">
                    <span class="fin-row-label">
                        @if(! $isStandalone && isset($project))
                            Taxa Adm. ({{ number_format($project->admin_fee_percentage ?? 0, 1) }}%)
                        @else
                            Taxas
                        @endif
                    </span>
                    <span class="fin-row-val c-danger">-&nbsp;R$&nbsp;{{ number_format($summary['admin_fee'], 2, ',', '.') }}</span>
                </div>
            @endif
        @endif

        <div class="fin-row fin-total" style="margin-top:3px;border-top:1px solid #d1d5db;padding-top:3px">
            <span class="fin-row-label" style="font-weight:700">Valor Líquido a Receber</span>
            <span class="fin-row-val c-success" style="font-size:9.5pt;font-weight:700">R$&nbsp;{{ number_format($summary['net_value'], 2, ',', '.') }}</span>
        </div>
    </div>
</div>
@endif

@if(!empty($hasRoundingDivergence))
<!-- <p style="text-align: right; font-size: 8px; color: #999; margin: 4px 0 0 0; font-style: italic;">
    * A soma visual dos itens pode divergir do total devido a arredondamentos de exibição. Os valores totais são calculados com precisão interna.
</p> -->
@endif

@if($showSection('signature'))
@include('pdf.partials.receipt-consent', [
    'consentKind' => \App\Services\ReceiptConsentRenderer::ASSOCIATE,
    'consentPosition' => 'after',
    'consentFinancial' => [
        'gross' => $summary['gross_value'] ?? 0,
        'fees' => $summary['admin_fee'] ?? 0,
        'net' => $summary['net_value'] ?? 0,
        'items_count' => $summary['deliveries_count'] ?? null,
    ],
])
@endif

{{-- ═══ SEGUNDA VIA ═══ --}}
@include('pdf.partials.financial-document-qr', ['show_verification_qr' => ($show_verification_qr ?? true) && !$presentation['hide_verification_qr']])

{{-- ═══ SEGUNDA VIA ═══ --}}
    @if($copyLabel && str_starts_with($copyLabel, '2ª VIA'))
        <div style="position: fixed; top: 50%; left: 0; width: 100%; text-align: center; transform: translateY(-50%) rotate(-35deg); color: rgba(180,0,0,0.12); font-size: 72px; font-weight: bold; letter-spacing: 6px; font-family: 'DejaVu Sans', Arial, sans-serif; pointer-events: none; z-index: 100;">
            2ª VIA
        </div>
    @endif

{{-- ═══ RODAPÉ ═══ --}}
@unless($suppress_internal_footer ?? false)
<div class="ftr">
    {{ $tenant->name ?? '' }}
    @if($copyLabel)
        &nbsp;&nbsp;|&nbsp;&nbsp; <strong>{{ $copyLabel }}</strong>
    @endif
</div>
@endunless

</div>
@if(!$loop->last)
    <div style="page-break-after: always;"></div>
@endif
@endforeach

</body>
</html>
