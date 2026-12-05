<!doctype html>
<html lang="pt-BR">
<head>
<meta charset="utf-8">
<title>Carteira de associado</title>
<style>
@page { size:A4; margin:12mm; }

* { box-sizing:border-box; }

body {
    margin:0;
    font:8pt DejaVu Sans, sans-serif;
    color:#20372b;
    background:#fff;
}

h1 {
    font-size:13pt;
    margin:0 0 2mm;
    color:#173b2e;
}

.hint {
    margin:0 0 7mm;
    color:#647468;
}

.face {
    display:inline-block;
    vertical-align:top;
    width:85.6mm;
    margin-right:0;
}

.face:last-child { margin:0; }

.face:last-child .card {
    border-left:0;
    border-top-left-radius:0;
    border-bottom-left-radius:0;
}

.face:first-of-type .card {
    border-top-right-radius:0;
    border-bottom-right-radius:0;
}

.card.cut {
    border-top-style:dashed;
    border-bottom-style:dashed;
}

.front.cut { border-left-style:dashed; }
.back.cut { border-right-style:dashed; }

.caption {
    font-weight:bold;
    margin-bottom:2mm;
    color:#1e3b2f;
}

.card {
    position:relative;
    width:85.6mm;
    height:53.98mm;
    overflow:hidden;
    border:.25mm solid {{ $palette['primary'] }};
    border-radius:3mm;
    background:#fffdf8;
}

.front .card,
.back .card {
    border-radius:0;
}

.fold {
    position:absolute;
    top:0;
    bottom:0;
    left:0;
    border-left:.3mm dotted #76907a;
}

.light-circle {
    position:absolute;
    border-radius:50%;
    border:.35mm solid rgba(50,95,74,.12);
}

.ring-1 { width:26mm; height:26mm; right:-8mm; top:-8mm; }
.ring-2 { width:38mm; height:38mm; right:-17mm; top:2mm; }
.ring-3 { width:28mm; height:28mm; left:-11mm; bottom:-10mm; }
.ring-4 { width:42mm; height:42mm; left:-18mm; bottom:-18mm; }

.top {
    position:relative;
    height:12.5mm;
    padding:2.2mm 3mm 2mm;
    background:{{ $palette['primary'] }};
    color:{{ $palette['onPrimary'] }};
    overflow:hidden;
}

.top .ring-top-a,
.top .ring-top-b {
    position:absolute;
    border-radius:50%;
    border:.35mm solid rgba(255,255,255,.14);
}

.top .ring-top-a {
    width:30mm;
    height:30mm;
    right:-10mm;
    top:-12mm;
}

.top .ring-top-b {
    width:42mm;
    height:42mm;
    right:-15mm;
    top:-16mm;
}

.logo {
    float:left;
    width:8mm;
    height:8mm;
    margin-right:2mm;
    background:#fff;
    border-radius:1.2mm;
    padding:.4mm;
    object-fit:contain;
}

.label {
    font-size:5.4pt;
    text-transform:uppercase;
    letter-spacing:.45pt;
    color:#667a6a;
}

.top .label {
    color:rgba(255,255,255,.85);
}

.issuer {
    font-size:8pt;
    line-height:1.15;
    font-weight:bold;
    max-height:8.5mm;
    overflow:hidden;
    position:relative;
    z-index:2;
}

.main-front {
    position:relative;
    margin:2.8mm 3mm 0;
    height:26.5mm;
}

.photo {
    position:absolute;
    left:0;
    top:0;
    width:18mm;
    height:24mm;
    background:#edf4e6;
    border:.25mm solid #cddbc7;
    border-radius:1.5mm;
    overflow:hidden;
    text-align:center;
    line-height:24mm;
    font-weight:bold;
    color:#446452;
}

.photo img {
    display:block;
    width:18mm;
    height:24mm;
    object-fit:cover;
}

.front-aside {
    margin-left:20.5mm;
    height:24mm;
    position:relative;
}

.member-badge {
    display:inline-block;
    padding:.7mm 2mm;
    border-radius:3mm;
    background:#eef4dc;
    color:#375844;
    font-size:5.8pt;
    font-weight:bold;
    margin-bottom:1.1mm;
}

.member-name {
    display:block;
    font-size:10pt;
    line-height:1.12;
    font-weight:bold;
    color:#17392d;
    max-height:10.5mm;
    overflow:hidden;
    margin:0 0 1.2mm;
}

.member-address {
    font-size:6pt;
    line-height:1.2;
    color:#55685a;
    max-height:8.8mm;
    overflow:hidden;
    margin-bottom:1.5mm;
}

.sign-box {
    position:absolute;
    left:0;
    right:0;
    bottom:0;
    border:.23mm solid #d5e0d0;
    background:#fff;
    border-radius:1.6mm;
    padding:1.1mm 1.6mm;
    min-height:7mm;
}

.sign-box .label {
    display:block;
    margin-bottom:.4mm;
}

.sign-line {
    height:4mm;
    border-bottom:.25mm solid #6b816f;
}

.details {
    margin:1.7mm 3mm 0;
    border-top:.2mm solid #dbe4d7;
    padding-top:1.5mm;
    font-size:0;
}

.detail {
    display:inline-block;
    vertical-align:top;
    width:24.2%;
    margin-right:1%;
    background:#f8fbf5;
    border:.2mm solid #dce6d8;
    border-radius:1.6mm;
    padding:1.1mm 1.3mm;
    font-size:6.1pt;
    min-height:9.2mm;
}

.detail:last-child { margin-right:0; }

.detail strong {
    display:block;
    margin-top:.5mm;
    font-size:6.6pt;
    line-height:1.15;
    color:#1e3b2f;
}

.back .top {
    height:10mm;
    padding-top:2.3mm;
}

.back-title {
    font-size:8.3pt;
    font-weight:bold;
    color:#fff;
    position:relative;
    z-index:2;
}

.back-subtitle {
    font-size:5.7pt;
    color:rgba(255,255,255,.82);
    margin-top:.4mm;
    position:relative;
    z-index:2;
}

.back-body {
    position:relative;
    margin:2.5mm 3mm 0;
    height:36.8mm;
}

.back-left {
    width:50mm;
}

.info-card {
    border:.22mm solid #dbe4d7;
    background:#fbfdf9;
    border-radius:1.8mm;
    padding:1.4mm 1.8mm;
    margin-bottom:1.6mm;
}

.field {
    margin-bottom:1.1mm;
}

.field:last-child {
    margin-bottom:0;
}

.field strong {
    display:block;
    font-size:7pt;
    line-height:1.2;
    color:#18392d;
    overflow-wrap:break-word;
}

.code {
    font-size:10pt !important;
    letter-spacing:1pt;
}

.identifier {
    font:4.4pt DejaVu Sans Mono, monospace;
    color:#4d6253;
    overflow-wrap:anywhere;
}

.mini-grid {
    font-size:0;
}

.mini-col {
    display:inline-block;
    vertical-align:top;
    width:48.7%;
    margin-right:2.6%;
}

.mini-col:last-child { margin-right:0; }

.qr-box {
    position:absolute;
    right:0;
    top:0;
    width:27mm;
    text-align:center;
    border:.22mm solid #dbe4d7;
    background:#fff;
    border-radius:2mm;
    padding:1.6mm 1.1mm 1.2mm;
}

.qr-box img {
    display:block;
    width:23mm;
    height:23mm;
    margin:0 auto 1mm;
    background:#fff;
    padding:.3mm;
}

.qr-box strong {
    display:block;
    font-size:6.1pt;
    color:#18392d;
    margin-bottom:.4mm;
}

.qr-box small {
    display:block;
    font-size:5.1pt;
    line-height:1.2;
    color:#5f7263;
}

.back-footer {
    position:absolute;
    left:3mm;
    right:3mm;
    bottom:1.8mm;
    height:9.4mm;
}

.sign-president {
    position:absolute;
    left:0;
    width:39mm;
    bottom:0;
    text-align:center;
    font-size:5.4pt;
    color:#375043;
}

.sign-president .line {
    display:block;
    height:4mm;
    border-bottom:.25mm solid #6f8472;
    margin-bottom:.6mm;
}

.finger {
    position:absolute;
    right:0;
    bottom:0;
    width:17.5mm;
    height:12mm;
    border:.3mm solid #aab9a8;
    border-radius:4mm 4mm 2mm 2mm;
    text-align:center;
    background:#fcfdfa;
}

.finger span {
    position:absolute;
    bottom:.7mm;
    left:0;
    right:0;
    font-size:4.9pt;
    color:#607264;
}

.booklet {
    margin-top:12mm;
    page-break-inside:avoid;
}

.strip {
    width:85.6mm;
    padding:3.2mm 4mm;
    border:.25mm solid #89a08a;
    border-radius:2.4mm;
    background:#fffdf8;
    position:relative;
    overflow:hidden;
}

.strip .light-circle {
    border-color:rgba(56,96,74,.10);
}

.strip h2 {
    font-size:9pt;
    margin:0 0 1mm;
    color:#173b2e;
}

.strip p {
    margin:0 0 2mm;
    font-size:6.5pt;
    color:#5c6d5f;
}

.strip table {
    width:100%;
    border-collapse:collapse;
    table-layout:fixed;
}

.strip td {
    width:50%;
    padding:1.3mm 0;
    white-space:nowrap;
    font-size:7pt;
    color:#1f392e;
}

.line {
    display:inline-block;
    width:24mm;
    height:3mm;
    vertical-align:bottom;
    border-bottom:.2mm solid #8fa18f;
}

.strip .note {
    border-top:.2mm solid #dce6d8;
    padding-top:1.5mm;
    margin:2mm 0 0;
}
</style>
</head>
<body>
@php
    $monthlyDates = $monthlyDates ?? collect();
    $bookletYear = $bookletYear ?? (int) now('America/Sao_Paulo')->year;
    $document = \App\Support\DocumentMask::forCardOwner($associate->cpf_cnpj);
    $city = trim(($associate->city ?? '').($associate->state ? '/'.$associate->state : ''));
    $memberAddress = trim(implode(', ', array_filter([
        $associate->address,
        $associate->district,
        $city,
        $associate->zip_code
    ])));

    $organizationAddress = trim(implode(', ', array_filter([
        trim(implode(' ', array_filter([$tenant->address, $tenant->address_number]))),
        $tenant->neighborhood,
        trim(($tenant->city ?? '').($tenant->state ? '/'.$tenant->state : '')),
        $tenant->zip_code,
    ])));

    $documentLabel = strlen(preg_replace('/\D/', '', $document)) === 14 ? 'CNPJ' : 'CPF';
@endphp

<h1>Carteira de associado</h1>
<p class="hint">Dobre na linha central. Cada lado mede 85,60 × 53,98 mm · imprima em tamanho real (100%).</p>

<div class="face">
    <div class="caption">Frente</div>
    <div @class(['card', 'front', 'cut' => $cutMarks])>
        <span class="light-circle ring-1"></span>
        <span class="light-circle ring-2"></span>
        <span class="light-circle ring-3"></span>

        <div class="top">
            <span class="ring-top-a"></span>
            <span class="ring-top-b"></span>

            @if($logo)
                <img class="logo" src="{{ $logo }}" alt="">
            @endif

            <div class="label">Carteira de membro</div>
            <div class="issuer" @if(mb_strlen($tenant->name) > 54) style="font-size:6.5pt" @endif>
                {{ $tenant->name }}
            </div>
        </div>

        <div class="main-front">
            <div class="photo">
                @if($photo)
                    <img src="{{ $photo }}" alt="">
                @else
                    {{ mb_strtoupper(mb_substr($name, 0, 2)) }}
                @endif
            </div>

            <div class="front-aside">
                <span class="member-badge">Membro associado</span>
                <strong class="member-name" @if(mb_strlen($name) > 42) style="font-size:8.2pt" @endif>
                    {{ $name }}
                </strong>

                <div class="member-address">
                    <span class="label">Endereço</span><br>
                    {{ $memberAddress ?: 'Não informado' }}
                </div>

                <div class="sign-box">
                    <span class="label">Assinatura do membro</span>
                    <div class="sign-line"></div>
                </div>
            </div>
        </div>

        <div class="details">
            <div class="detail">
                <span class="label">Matrícula</span>
                <strong>{{ $number }}</strong>
            </div>
            <div class="detail">
                <span class="label">Admissão</span>
                <strong>{{ $admission ?: '—' }}</strong>
            </div>
            <div class="detail">
                <span class="label">Nascimento</span>
                <strong>{{ $birthDate ?? $associate->birth_date?->format('d/m/Y') ?? '—' }}</strong>
            </div>
            <div class="detail">
                <span class="label">{{ $documentLabel }}</span>
                <strong>{{ $document ?: '—' }}</strong>
            </div>
        </div>
    </div>
</div><div class="face">
    <div class="caption">Verso</div>
    <div @class(['card', 'back', 'cut' => $cutMarks])>
        <span class="light-circle ring-1"></span>
        <span class="light-circle ring-4"></span>

        <div class="top">
            <span class="ring-top-a"></span>
            <span class="ring-top-b"></span>

            <div class="back-title">Portal do membro</div>
            <div class="back-subtitle">Acesso, validação e dados institucionais</div>
        </div>

        <div class="back-body">
            <div class="back-left">
                @if($accessCode || $accessIdentifier)
                    <div class="info-card">
                        @if($accessCode)
                            <div class="field">
                                <span class="label">Código de acesso</span>
                                <strong class="code">{{ $accessCode }}</strong>
                            </div>
                        @endif

                        @if($accessIdentifier)
                            <div class="field">
                                <span class="label">Entrada manual · identificador</span>
                                <strong class="identifier">{{ $accessIdentifier }}</strong>
                            </div>
                        @endif
                    </div>
                @endif

                <div class="info-card">
                    <div class="mini-grid">
                        <div class="mini-col">
                            <div class="field">
                                <span class="label">Fundação</span>
                                <strong>{{ $tenant->foundation_date ? $tenant->foundation_date->format('d/m/Y') : 'Não informado' }}</strong>
                            </div>
                        </div>
                        <div class="mini-col">
                            <div class="field">
                                <span class="label">CNPJ</span>
                                <strong>{{ $tenant->cnpj ?: 'Não informado' }}</strong>
                            </div>
                        </div>
                    </div>

                    <div class="field">
                        <span class="label">Sede · endereço</span>
                        <strong>{{ $organizationAddress ?: 'Não informado' }}</strong>
                    </div>
                </div>
            </div>

            <div class="qr-box">
                <img src="{{ $qr }}" alt="">
                <strong>Acesso do membro</strong>
                <small>
                    @if($accessCode)
                        Acesse o portal e informe o código.
                    @else
                        Utilize este QR para validação.
                    @endif
                </small>
            </div>
        </div>

        <div class="back-footer">
            <div class="sign-president">
                <span class="line"></span>
                Assinatura da presidência
                @if($tenant->legal_representative_name && str_contains(mb_strtolower((string) $tenant->legal_representative_role), 'presid'))
                    · {{ $tenant->legal_representative_name }}
                @endif
            </div>

            <div class="finger">
                <span>Digital · polegar</span>
            </div>
        </div>

        <span class="fold"></span>
    </div>
</div>

@if($monthlyDates->isNotEmpty())
<section class="booklet">
    <div class="caption">Encarte anual para recortar e grampear à carteirinha</div>
    <div class="strip">
        <span class="light-circle ring-1"></span>
        <span class="light-circle ring-3"></span>

        <h2>Mensalidades · {{ $bookletYear }}</h2>
        <p>{{ $name }} · Matrícula {{ $number }}</p>

        <table>
            @foreach($monthlyDates->chunk(2) as $row)
                <tr>
                    @foreach($row as $due)
                        <td>{{ $due->format('m/y') }} <span class="line"></span></td>
                    @endforeach
                </tr>
            @endforeach
        </table>

        <p class="note">Rubrica manual após confirmar pagamento. Consulte o portal para o estado atualizado.</p>
    </div>
</section>
@endif
</body>
</html>