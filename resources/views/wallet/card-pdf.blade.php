<!doctype html>
<html lang="pt-BR"><head><meta charset="utf-8"><title>Carteira de associado</title>
<style>
@page { size:A4; margin:12mm; }
* { box-sizing:border-box; }
body { margin:0; font:8pt DejaVu Sans,sans-serif; color:#20372b; }
h1 { font-size:13pt; margin:0 0 2mm; }
.hint { margin:0 0 7mm; color:#596a5b; }
.face { display:inline-block; vertical-align:top; width:85.6mm; margin-right:6mm; }
.face:last-child { margin:0; }
.caption { font-weight:bold; margin-bottom:2mm; }
.card { position:relative; width:85.6mm; height:53.98mm; overflow:hidden; border:.25mm solid {{ $palette['primary'] }}; border-radius:3mm; background:#fffefa; }
.top { height:12mm; padding:2mm 3mm; background:{{ $palette['primary'] }}; color:{{ $palette['onPrimary'] }}; }
.logo { float:left; width:8mm; height:8mm; margin-right:2mm; background:white; border-radius:1mm; }
.issuer { font-size:8pt; line-height:1.13; font-weight:bold; max-height:8mm; overflow:hidden; }
.label { font-size:5.5pt; text-transform:uppercase; letter-spacing:.35pt; color:#5d705f; }
.top .label { color:{{ $palette['onPrimary'] }}; }
.main { position:relative; margin:2.5mm 3mm 0; height:25mm; }
.photo { position:absolute; width:18mm; height:24mm; background:#e5efd7; border:.25mm solid #c8d8bd; border-radius:1mm; overflow:hidden; text-align:center; line-height:24mm; }
.photo img { display:block; width:18mm; height:24mm; }
.person { margin-left:20.5mm; padding-top:1mm; }
.person strong { display:block; font-size:10pt; line-height:1.15; max-height:13mm; overflow:hidden; margin:1mm 0 2mm; }
.person small { font-size:6.4pt; line-height:1.25; }
.details { margin:0 3mm; border-top:.2mm solid #d5dfd0; padding-top:1.4mm; }
.detail { display:inline-block; vertical-align:top; width:32%; font-size:6.7pt; }
.detail strong { display:block; margin-top:.5mm; }
.back .top { height:8.5mm; font-size:8pt; font-weight:bold; }
.back .body { position:relative; margin:2mm 3mm; height:38mm; }
.copy { width:48mm; }
.field { margin-bottom:2mm; }
.field strong { display:block; font-size:7pt; overflow-wrap:break-word; }
.field .code { font-size:10pt; letter-spacing:1pt; }
.identifier { font:4.3pt DejaVu Sans Mono,monospace; overflow-wrap:anywhere; }
.qr { position:absolute; right:0; top:0; width:26mm; text-align:center; }
.qr img { display:block; width:25mm; height:25mm; background:white; padding:.4mm; }
.qr small { font-size:5.2pt; line-height:1.2; }
.footer { position:absolute; bottom:1.5mm; left:3mm; right:3mm; padding-top:1mm; border-top:.2mm solid #d5dfd0; font-size:5.4pt; }
.marks { position:absolute; top:.5mm; left:.5mm; width:84.1mm; height:52.48mm; border:.2mm dashed #9bac98; border-radius:2.5mm; }
.booklet { margin-top:12mm; page-break-inside:avoid; }
.strip { width:85.6mm; padding:3mm 4mm; border:.25mm solid #819b83; border-radius:2mm; }
.strip h2 { font-size:9pt; margin:0 0 1mm; }
.strip p { margin:0 0 2mm; font-size:6.5pt; color:#566858; }
.strip table { width:100%; border-collapse:collapse; table-layout:fixed; }
.strip td { width:50%; padding:1.3mm 0; white-space:nowrap; font-size:7pt; }
.line { display:inline-block; width:24mm; height:3mm; vertical-align:bottom; border-bottom:.2mm solid #889987; }
.strip .note { border-top:.2mm solid #d5dfd0; padding-top:1.5mm; margin:2mm 0 0; }
</style></head><body>
@php
    $monthlyDates = $monthlyDates ?? collect();
    $bookletYear = $bookletYear ?? (int) now('America/Sao_Paulo')->year;
    $document = \App\Support\DocumentMask::forCardOwner($associate->cpf_cnpj);
    $city = trim(($associate->city ?? '').($associate->state ? '/'.$associate->state : ''));
@endphp
<h1>Carteira de associado</h1>
<p class="hint">Frente e verso: 85,60 × 53,98 mm · imprimir em tamanho real (100%).</p>
<div class="face"><div class="caption">Frente</div><div class="card front">
    <div class="top">@if($logo)<img class="logo" src="{{ $logo }}" alt="">@endif<div class="label">Identificação associativa</div><div class="issuer" @if(mb_strlen($tenant->name)>54) style="font-size:6.5pt" @endif>{{ $tenant->name }}</div></div>
    <div class="main"><div class="photo">@if($photo)<img src="{{ $photo }}" alt="">@else{{ mb_strtoupper(mb_substr($name,0,2)) }}@endif</div>
        <div class="person"><span class="label">Associado(a)</span><strong @if(mb_strlen($name)>42) style="font-size:8pt" @endif>{{ $name }}</strong><small>{{ $associate->district ?: 'Comunidade não informada' }}@if($city) · {{ $city }}@endif</small></div>
    </div>
    <div class="details">
        <div class="detail"><span class="label">Matrícula</span><strong>{{ $number }}</strong></div>
        <div class="detail"><span class="label">Associação</span><strong>{{ $admission ?: '—' }}</strong></div>
        <div class="detail"><span class="label">{{ strlen(preg_replace('/\D/','',$document))===14 ? 'CNPJ' : 'CPF' }}</span><strong>{{ $document ?: '—' }}</strong></div>
    </div>
    @if($cutMarks)<div class="marks"></div>@endif
</div></div><div class="face"><div class="caption">Verso</div><div class="card back">
    <div class="top">{{ $tenant->name }}</div>
    <div class="body"><div class="copy">
        @if($accessCode)
            <div class="field"><span class="label">Código de acesso</span><strong class="code">{{ $accessCode }}</strong></div>
            <div class="field"><span class="label">Entrada manual · identificador</span><span class="identifier">{{ $accessIdentifier }}</span></div>
        @endif
        @if($associate->rg)<div class="field"><span class="label">RG</span><strong>{{ $associate->rg }}</strong></div>@endif
        @if($associate->dap_caf)<div class="field"><span class="label">CAF / DAP</span><strong>{{ $associate->dap_caf }}</strong></div>@endif
        @if($tenant->cnpj)<div class="field"><span class="label">CNPJ da organização</span><strong>{{ $tenant->cnpj }}</strong></div>@endif
    </div><div class="qr"><img src="{{ $qr }}" alt=""><small>{{ $accessCode ? 'Acesse o portal e digite o código' : 'Verifique a emissão' }}</small></div></div>
    <div class="footer">Uso pessoal · em caso de perda, solicite uma segunda via.</div>
    @if($cutMarks)<div class="marks"></div>@endif
</div></div>
@if($monthlyDates->isNotEmpty())
<section class="booklet"><div class="caption">Encarte anual para recortar e grampear à carteirinha</div><div class="strip">
    <h2>Mensalidades · {{ $bookletYear }}</h2><p>{{ $name }} · Matrícula {{ $number }}</p>
    <table>@foreach($monthlyDates->chunk(2) as $row)<tr>@foreach($row as $due)<td>{{ $due->format('m/y') }} <span class="line"></span></td>@endforeach</tr>@endforeach</table>
    <p class="note">Rubrica manual após confirmar pagamento. Consulte o portal para o estado atualizado.</p>
</div></section>
@endif
</body></html>
