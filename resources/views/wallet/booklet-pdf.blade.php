<!doctype html>
<html lang="pt-BR">
<head>
<meta charset="utf-8">
<title>Encarte de mensalidades</title>
<style>
    @page { size: A4; margin: 12mm; }
    body { font: 2.7mm/3.6mm 'DejaVu Sans', sans-serif; color: #20372b; }
    h1 { margin: 0; font-size: 4.4mm; }
    .caption { margin: 0 0 1.5mm; font-size: 2.7mm; font-weight: bold; }
    @include('wallet._booklet-style')
</style>
</head>
<body>
    <h1>Encarte de mensalidades</h1>
    <p>{{ $tenant->name }} · Imprima em tamanho real (100%).</p>
    @include('wallet._booklet')
</body>
</html>
