<!doctype html>
<html lang="pt-BR">
<head><meta charset="utf-8"><title>{{ $research->name }}</title>
<style>
@include('pdf.partials.theme')
table.tbl { width: 100%; border-collapse: collapse; table-layout: fixed; }
.tbl th, .tbl td { padding: 5px; text-align: left; word-wrap: break-word; }
.tbl .r { text-align: right; }
thead { display: table-header-group; } tr { page-break-inside: avoid; }
.methodology { white-space: pre-line; word-wrap: break-word; }
</style></head>
<body>
<header class="hdr">
    <div class="org-name">{{ $tenant->legal_name ?: $tenant->name }}</div>
    <h1>{{ $research->name }}</h1>
    <p>{{ $research->approved_at ? 'Aprovada em '.\Illuminate\Support\Carbon::parse($research->approved_at)->format('d/m/Y') : 'Pesquisa em andamento' }}</p>
</header>
@if($research->methodology)<p class="methodology">{{ $research->methodology }}</p>@endif
<table class="tbl">
    <thead><tr><th style="width:26%">Produto</th><th style="width:8%">Unidade</th><th style="width:24%">Fonte</th><th>Data</th><th class="r">Cotado (R$)</th><th class="r">Adotado (R$)</th></tr></thead>
    <tbody>
    @forelse($quotes as $quote)
        <tr><td>{{ $quote->product_name }}</td><td>{{ $quote->unit }}</td><td>{{ $quote->source }}</td><td>{{ \Illuminate\Support\Carbon::parse($quote->quoted_on)->format('d/m/Y') }}</td><td class="r">{{ number_format($quote->price, 4, ',', '.') }}</td><td class="r">{{ isset($approved[$quote->product_id]) ? number_format($approved[$quote->product_id], 4, ',', '.') : '—' }}</td></tr>
    @empty<tr><td colspan="6">Nenhuma cotação registrada.</td></tr>@endforelse
    </tbody>
</table>
</body></html>
