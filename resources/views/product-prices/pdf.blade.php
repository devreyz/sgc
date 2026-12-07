<!doctype html>
<html lang="pt-BR"><head><meta charset="utf-8"><title>{{ $record->name }}</title><style>
body{font:12px DejaVu Sans,sans-serif;color:#17392c;margin:28px}h1{font-size:22px;margin:0 0 8px}
table{width:100%;border-collapse:collapse;table-layout:fixed}th{text-align:left;background:#edf4ee}td,th{padding:8px;border-bottom:1px solid #d1ded2;overflow-wrap:break-word}tr{page-break-inside:avoid}.amount{text-align:right}
</style></head><body>
<p>{{ $tenant->name }} · {{ now('America/Sao_Paulo')->format('d/m/Y') }}</p>
<h1>{{ $record->name }}</h1>
<table><thead><tr><th style="width:60%">Produto</th><th>Unidade</th><th class="amount">Preço unitário</th></tr></thead>
<tbody>
@foreach($rows as [$name, $unit, $price])
<tr><td>{{ $name }}</td><td>{{ $unit }}</td><td class="amount">R$ {{ number_format($price, 4, ',', '.') }}</td></tr>
@endforeach
</tbody></table>
</body></html>

