<!doctype html>
<html lang="pt-BR">
<head><meta charset="utf-8"><title>{{ $document['title'] ?? $record->name }}</title>
<style>
.hdr { display: table; width: 100%; table-layout: fixed; }
.hdr-org, .hdr-right { display: table-cell; }
.hdr-org { width: 48%; }
.hdr-right { text-align: right; }
.doc-title { font-size: 15px; margin: 0; overflow-wrap: break-word; }
.doc-date { margin: 3px 0 0; }
.introduction { margin: 0 0 12px; padding: 7px 9px; white-space: pre-line; word-wrap: break-word; }
table.tbl { width: 100%; table-layout: fixed; border-collapse: collapse; }
.tbl th, .tbl td { padding: 6px; text-align: left; word-wrap: break-word; }
.tbl .r { text-align: right; }
thead { display: table-header-group; } tr { page-break-inside: avoid; }
@include('pdf.partials.theme')
</style>
</head>
<body>
<header class="hdr">
    <div class="hdr-org">
        <div class="org-name">{{ $tenant->legal_name ?: $tenant->name }}</div>
        <div class="org-meta">
            @if($tenant->cnpj) CNPJ: {{ $tenant->cnpj }}<br> @endif
            {{ collect([$tenant->city, $tenant->state])->filter()->implode(' / ') }}
        </div>
    </div>
    <div class="hdr-right">
        <h1 class="doc-title">{{ $document['title'] ?? $record->name }}</h1>
        @if(filled($document['subtitle'] ?? null))<div class="doc-date">{{ $document['subtitle'] }}</div>@endif
        <div class="doc-date">{{ now('America/Sao_Paulo')->format('d/m/Y') }}</div>
    </div>
</header>
@if(filled($document['introduction'] ?? null))
    <p class="strip introduction">{{ $document['introduction'] }}</p>
@endif
<table class="tbl">
    <thead><tr><th style="width:58%">{{ $document['product_label'] ?? 'Produto' }}</th><th style="width:18%">{{ $document['unit_label'] ?? 'Unidade' }}</th><th class="r">{{ $document['price_label'] ?? 'Preço unitário' }}</th></tr></thead>
    <tbody>
        @forelse($rows as [$name, $unit, $price])
            <tr><td>{{ $name }}</td><td>{{ $unit }}</td><td class="r">R$ {{ number_format($price, 4, ',', '.') }}</td></tr>
        @empty
            <tr><td colspan="3">Nenhum produto nesta tabela.</td></tr>
        @endforelse
    </tbody>
</table>
</body>
</html>

