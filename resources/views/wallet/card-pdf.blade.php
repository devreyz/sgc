<!doctype html>
<html lang="pt-BR">
<head>
<meta charset="utf-8">
<title>Carteira de associado</title>
<style>
@page { size: A4; margin: 12mm; }
* { box-sizing: border-box; }
body { margin: 0; font-family: DejaVu Sans, sans-serif; font-size: 2.7mm; line-height: 3.6mm; color: #20372b; }
h1 { margin: 0 0 1.5mm; font-size: 4.4mm; line-height: 5.2mm; }
.hint { margin: 0 0 5mm; font-size: 2.6mm; color: #596a5b; }
.sheet { width: 171.2mm; border-collapse: separate; border-spacing: 0; table-layout: fixed; }
.sheet td { width: 85.6mm; padding: 0; vertical-align: top; }
.caption { margin: 0 0 1.5mm; font-size: 2.7mm; line-height: 3.5mm; font-weight: bold; }
/* Content box + two 0.25 mm borders = exactly 85.60 x 53.98 mm. */
.card { position: relative; box-sizing: content-box; width: 85.1mm; height: 53.48mm; padding: 0; border: .25mm solid {{ $palette['primary'] }}; overflow: hidden; background: #fffefa; page-break-inside: avoid; }
.front { border-right-style: dotted; }
.back { border-left-style: dotted; }
.cut { border-top-style: dashed; border-bottom-style: dashed; }
.front.cut { border-left-style: dashed; }
.back.cut { border-right-style: dashed; }
/* All positions and typography use physical units. No auto-growing card sections. */
.ring { position: absolute; border: .24mm solid #dce6db; border-radius: 50%; }
.watermark { position: absolute; overflow: hidden; }
.watermark .ring { border-color: #e1eadd; border-width: .18mm; }
/* The watermark boxes end before the optical marker and the QR column. */
.front-watermark { left: 35mm; top: 38mm; width: 19mm; height: 15.48mm; }
.front-watermark .ring-a { left: 2mm; top: 2mm; width: 27mm; height: 27mm; }
.front-watermark .ring-b { left: 6mm; top: 6mm; width: 19mm; height: 19mm; }
.back-watermark { left: 3mm; top: 23mm; width: 50mm; height: 30.48mm; }
.back-watermark .ring-a { left: 15mm; top: 4mm; width: 43mm; height: 43mm; }
.back-watermark .ring-b { left: 20.5mm; top: 9.5mm; width: 32mm; height: 32mm; }
.back-watermark .ring-c { left: 26mm; top: 15mm; width: 21mm; height: 21mm; }
.back-logo { position: absolute; left: 28mm; top: 27mm; width: 25mm; height: 18mm; overflow: hidden; }
.back-logo img { display: block; max-width: 25mm; max-height: 18mm; margin: 0 auto; opacity: .08; }
.header { position: absolute; top: 0; left: 0; width: 85.1mm; height: 12mm; overflow: hidden; background: {{ $palette['primary'] }}; color: {{ $palette['onPrimary'] }}; }
.header .ring { border-color: {{ $palette['accent'] }}; opacity: .23; }
.header .ring-a { width: 31mm; height: 31mm; right: -9mm; top: -19mm; }
.header .ring-b { width: 43mm; height: 43mm; right: -15mm; top: -25mm; }
.logo { position: absolute; left: 3mm; top: 2mm; width: 8mm; height: 8mm; background: #fff; border-radius: 1mm; text-align: center; overflow: hidden; }
.logo img { width: 8mm; height: 8mm; object-fit: contain; display: block; }
.issuer-block { position: absolute; top: 1.4mm; left: 3mm; right: 3mm; height: 9.2mm; }
.issuer-block.with-logo { left: 13mm; }
.header-label { font-size: 1.85mm; line-height: 2.4mm; text-transform: uppercase; letter-spacing: .12mm; }
.issuer { font-size: 2.85mm; line-height: 3.2mm; font-weight: bold; overflow-wrap: break-word; }
.label { display: block; font-size: 1.8mm; line-height: 2.2mm; text-transform: uppercase; letter-spacing: .08mm; color: #526958; font-weight: normal; }
.value { display: block; font-size: 2.45mm; line-height: 2.9mm; font-weight: bold; overflow-wrap: break-word; }
.photo { position: absolute; left: 3mm; top: 14.5mm; width: 18mm; height: 24mm; overflow: hidden; border-radius: 1.2mm; background: #e9eee5; color: #315844; text-align: center; }
.photo img { position: absolute; display: block; width: 18mm; height: 24mm; object-fit: cover; }
.initials { font-size: 5mm; font-weight: bold; line-height: 24mm; }
.member { position: absolute; left: 24mm; top: 14.5mm; width: 58mm; height: 10mm; overflow: hidden; }
.member-name { display: block; font-size: 3.4mm; line-height: 3.5mm; font-weight: bold; overflow-wrap: break-word; }
.address-value { display: block; font-size: 2.15mm; line-height: 2.2mm; overflow-wrap: break-word; }
.member-signature { position: absolute; left: 3mm; top: 43mm; width: 50mm; height: 8mm; text-align: center; }
.member-signature .sign-line { height: 4mm; border-bottom: .2mm solid #587461; }
.sign-caption { font-size: 1.85mm; line-height: 2.3mm; color: #526958; text-align: center; }
.personal-data { position: absolute; left: 24mm; top: 26mm; width: 29mm; height: 15mm; }
.personal-field { position: absolute; height: 5.6mm; }
.personal-field .value { font-size: 2.25mm; line-height: 2.7mm; }
.document { left: 0; top: 0; width: 29mm; }
.birth { left: 0; top: 7.5mm; width: 14mm; }
.admission { left: 15mm; top: 7.5mm; width: 14mm; }
.birth .value, .admission .value { font-size: 2.05mm; white-space: nowrap; }
.campo-dot { position: absolute; left: 55.6mm; top: 23.9mm; width: 28mm; height: 28mm; display: block; }
/* Reverse: a single institutional section, a reserved QR column, and signature area. */
.back .header { height: 7mm; }
.back-heading { position: absolute; top: .45mm; left: 3mm; width: 49mm; height: 6.1mm; overflow: hidden; }
.back-heading-label { display: block; font-size: 1.55mm; line-height: 1.65mm; }
.back-heading-number { display: block; font-size: 3.4mm; line-height: 3.6mm; font-weight: bold; white-space: nowrap; }
.back-heading.compact .back-heading-number { font-size: 2.65mm; }
.back-heading.long .back-heading-number { font-size: 1.9mm; }
.organization-address { position: absolute; left: 3mm; top: 9mm; width: 49.1mm; height: 9.2mm; }
.organization-address .address-value { font-size: 2.2mm; line-height: 2.25mm; }
.foundation { position: absolute; left: 3mm; top: 19mm; width: 17mm; height: 6mm; }
.organization-document { position: absolute; left: 21mm; top: 19mm; width: 31.1mm; height: 6mm; }
.organization-document .value { font-size: 2.4mm; }
.access { position: absolute; left: 3mm; top: 26.5mm; width: 49.1mm; height: 12.5mm; border-top: .2mm solid #d7e0d5; padding-top: 1.2mm; overflow: hidden; }
.access.legacy { height: 18mm; }
.access-code { font-size: 3.6mm; line-height: 4.2mm; letter-spacing: .35mm; font-weight: bold; color: {{ $palette['primary'] }}; }
.identifier-label { margin-top: 1mm; }
.identifier { display: block; font-family: DejaVu Sans Mono, monospace; font-size: 1.65mm; line-height: 1.9mm; overflow-wrap: break-word; word-wrap: break-word; }
.qr { position: absolute; left: 55.1mm; top: 4mm; width: 27mm; height: 27mm; text-align: center; background: #fffefa; }
.qr img { display: block; width: 27mm; height: 27mm; margin: 0; background: #fff; }
.qr-placeholder { border: .25mm dashed #8da593; }
.president-signature { position: absolute; left: 3mm; top: 45.5mm; width: 49.1mm; height: 6.5mm; }
.president-signature .sign-line { height: 3mm; border-bottom: .2mm solid #587461; }
.president-signature .sign-caption { font-size: 1.7mm; line-height: 1.9mm; }
.finger { position: absolute; left: 55.1mm; top: 32mm; width: 27mm; height: 20mm; border: .2mm solid #9fb09d; border-radius: 2.6mm; background: #fffefa; text-align: center; }
.finger span { position: absolute; bottom: .5mm; left: 0; right: 0; font-size: 1.7mm; line-height: 2mm; color: #526958; }
@include('wallet._booklet-style')
.access .address-value { font-size:1.9mm; line-height:2.1mm; }
</style>
</head>
<body>
@php
    $monthlyDates = $monthlyDates ?? collect();
    $preview = $preview ?? false;
    $optical = !empty($accessCode) && \App\Support\CampoDot::valid($accessCode);
    $legacy = !empty($accessCode) && !$optical;
    $markerImage = $legacy ? null : \App\Support\CampoDot::image($optical ? $accessCode : \App\Support\CampoDot::DISPLAY_CODE);
    $document = \App\Support\DocumentMask::forCardOwner($associate->cpf_cnpj);
    $documentLabel = strlen(preg_replace('/\D/', '', (string) $document)) === 14 ? 'CNPJ' : 'CPF';
    $city = trim(($associate->city ?? '').($associate->state ? '/'.$associate->state : ''));
    $memberAddress = trim(implode(', ', array_filter([$associate->address, $associate->district, $city, $associate->zip_code])));
    $organizationAddress = trim(implode(', ', array_filter([
        trim(implode(' ', array_filter([$tenant->address, $tenant->address_number]))),
        $tenant->neighborhood, trim(($tenant->city ?? '').($tenant->state ? '/'.$tenant->state : '')), $tenant->zip_code,
    ])));
    $presidentName = $tenant->legal_representative_name && str_contains(mb_strtolower((string) $tenant->legal_representative_role), 'presid') ? $tenant->legal_representative_name : null;
    // Explicit cover geometry for embedded images, including PDF engines without object-fit.
    $photoStyle = 'left:0mm;top:0mm;';
    if (!empty($photo) && is_string($photo) && preg_match('~^data:image/[^;,]+;base64,(.+)$~s', $photo, $matches)) {
        $imageBytes = base64_decode($matches[1], true);
        $imageSize = $imageBytes !== false ? @getimagesizefromstring($imageBytes) : false;
        if ($imageSize && $imageSize[0] > 0 && $imageSize[1] > 0) {
            $scale = max(18 / $imageSize[0], 24 / $imageSize[1]);
            $width = $imageSize[0] * $scale;
            $height = $imageSize[1] * $scale;
            $photoStyle = sprintf('width:%.4Fmm;height:%.4Fmm;left:%.4Fmm;top:%.4Fmm;', $width, $height, (18 - $width) / 2, (24 - $height) / 2);
        }
    }
    $issuerSize = mb_strlen($tenant->name) > 90 ? '2.15mm' : (mb_strlen($tenant->name) > 54 ? '2.45mm' : '2.85mm');
    $memberSize = mb_strlen($name) > 85 ? '2.15mm' : (mb_strlen($name) > 64 ? '2.5mm' : (mb_strlen($name) > 42 ? '2.9mm' : '3.4mm'));

    $organizationAddressSize = mb_strlen($organizationAddress) > 100 ? '1.85mm' : '2.2mm';
@endphp
<h1>Carteira de associado</h1>
<p class="hint">{{ $preview ? 'Prévia de edição · sem credencial de acesso' : 'Dobre na linha central. Cada face mede 85,60 × 53,98 mm. Imprima em tamanho real (100%).' }}</p>
@if(! $optical && ! $legacy && ! $preview)
    <p class="hint">Via de identificação. O QR Code confirma a autenticidade da carteirinha.</p>
@endif
<table class="sheet"><tr>
<td><div class="caption">Frente</div><div @class(['card', 'front', 'cut' => $cutMarks ?? false])>
    <div class="watermark front-watermark" aria-hidden="true"><span class="ring ring-a"></span><span class="ring ring-b"></span></div>
    @if($markerImage)<img class="campo-dot" src="{{ $markerImage }}" alt="">@endif
    <div class="header">
        <span class="ring ring-a"></span><span class="ring ring-b"></span>
        @if(!empty($logo))<div class="logo"><img src="{{ $logo }}" alt=""></div>@endif
        <div @class(['issuer-block', 'with-logo' => !empty($logo)])>
            <div class="issuer" style="font-size:{{ $issuerSize }};{{ mb_strlen($tenant->name)>90 ? 'line-height:2.35mm;' : '' }}">{{ $tenant->name }}</div>
        </div>
    </div>
    <div class="photo">
        @if(!empty($photo))<img src="{{ $photo }}" style="{{ $photoStyle }}" alt="">@else<span class="initials">{{ mb_strtoupper(mb_substr($name, 0, 2)) }}</span>@endif
    </div>
    <div class="member"><span class="label">Nome do membro</span><strong class="member-name" style="font-size:{{ $memberSize }};{{ mb_strlen($name)>64 ? 'line-height:2.65mm;' : 'line-height:3.1mm;' }}">{{ $name }}</strong></div>
    <div class="personal-data">
        <div class="personal-field document"><span class="label">{{ $documentLabel }}</span><strong class="value">{{ $document ?: '—' }}</strong></div>
        <div class="personal-field birth"><span class="label">Nascimento</span><strong class="value">{{ $birthDate ?? $associate->birth_date?->format('d/m/Y') ?? '-' }}</strong></div>
        <div class="personal-field admission"><span class="label">Admissão</span><strong class="value">{{ ($admission ?? null) ?: '-' }}</strong></div>
    </div>
    <div class="member-signature"><div class="sign-line"></div><div class="sign-caption">Assinatura do membro</div></div>
</div></td>
<td><div class="caption">Verso</div><div @class(['card', 'back', 'cut' => $cutMarks ?? false])>
    <div class="watermark back-watermark" aria-hidden="true"><span class="ring ring-a"></span><span class="ring ring-b"></span><span class="ring ring-c"></span></div>
    @if(!empty($logo))<div class="back-logo" aria-hidden="true"><img src="{{ $logo }}" alt=""></div>@endif
    <div class="header"><span class="ring ring-a"></span><span class="ring ring-b"></span><div @class(['back-heading', 'compact' => mb_strlen((string) $number) > 18, 'long' => mb_strlen((string) $number) > 30])><span class="back-heading-label">Matrícula</span><strong class="back-heading-number">{{ $number }}</strong></div></div>
    <div class="organization-address"><span class="label">Endereço da sede</span><span class="address-value" style="font-size:{{ $organizationAddressSize }}">{{ $organizationAddress ?: 'Não informado' }}</span></div>
    <div class="foundation"><span class="label">Fundação</span><strong class="value">{{ $tenant->foundation_date?->format('d/m/Y') ?? '—' }}</strong></div>
    <div class="organization-document"><span class="label">CNPJ</span><strong class="value">{{ $tenant->cnpj ?: '—' }}</strong></div>
    <div @class(['access', 'legacy' => $legacy])>
        @if($legacy)
            <span class="label">Código de acesso</span><div class="access-code">{{ $accessCode }}</div>
            @if(!empty($accessIdentifier))
                <span class="label identifier-label">Identificador para entrada manual</span>
                <span class="identifier">@foreach(mb_str_split((string) $accessIdentifier, 42) as $part){{ $part }}@if(!$loop->last)<br>@endif @endforeach</span>
            @endif
        @else
            <span class="label">Endereço do associado</span><span class="address-value" style="font-size:{{ mb_strlen($memberAddress)>105 ? '1.7mm' : '1.9mm' }}">{{ $memberAddress ?: 'Não informado' }}</span>
        @endif
    </div>
    @if(!empty($qr))
        <div class="qr"><img src="{{ $qr }}" alt="QR Code"></div>
    @elseif($preview)
        <div class="qr qr-placeholder" aria-label="Espaço reservado para o QR Code"></div>
    @endif
    <div class="president-signature">
        <div class="sign-line"></div>
        <div class="sign-caption">
            Assinatura da presidência
            @if($presidentName)<br>{{ $presidentName }}@endif
        </div>
    </div>
    <div class="finger"><span>Digital · polegar</span></div>
</div></td>
</tr></table>
@if($monthlyDates->isNotEmpty())
    @foreach($monthlyDates->groupBy(fn ($due) => $due->format('Y')) as $year => $yearDates)
        @include('wallet._booklet')
    @endforeach
@endif
</body>
</html>
