<!doctype html>
<html lang="pt-BR">
<head>
    <meta charset="utf-8">
    <title>Carteirinha de associado</title>
    <style>
        @page { margin: 11mm; }
        body { margin: 0; color: #20372b; font: 10pt DejaVu Sans, sans-serif; }
        h1 { margin: 0 0 2mm; font-size: 16pt; }
        p { margin: 0 0 7mm; color: #4b5e51; }
        .sheet { position: relative; height: 61mm; }
        .face { position: absolute; top: 0; width: 85.6mm; }
        .front-face { left: 0; }
        .back-face { left: 93.6mm; }
        .caption { margin-bottom: 2mm; font-size: 8pt; font-weight: bold; color: #42574a; }
        .card { position: relative; width: 85.6mm; height: 53.98mm; background: {{ $palette['primary'] }}; color: {{ $palette['onPrimary'] }}; border-radius: 4.6mm; overflow: hidden; }
        .cut-marks { position: absolute; top: 0; left: 0; width: 85.16mm; height: 53.54mm; border: .22mm dashed #788778; }
        .card-header { position: absolute; top: 3.1mm; left: 3.6mm; right: 3.6mm; }
        .header-logo { position: absolute; top: 0; left: 0; max-width: 7.5mm; max-height: 7.5mm; background: #fff; padding: .45mm; border-radius: 1.4mm; }
        .with-logo { padding-left: 10mm; }
        .eyebrow { margin-bottom: .6mm; font-size: 5.8pt; font-weight: bold; letter-spacing: .55pt; }
        .issuer { font-size: 8.4pt; line-height: 1.13; overflow-wrap: break-word; }
        .member { position: absolute; top: 14mm; left: 3.6mm; right: 3.6mm; }
        .photo { position: absolute; top: 0; left: 0; width: 12mm; height: 16mm; text-align: center; background: {{ $palette['accent'] }}; color: {{ $palette['onAccent'] }}; line-height: 16mm; font-size: 11pt; font-weight: bold; border-radius: 1.5mm; overflow: hidden; }
        .photo img { vertical-align: middle; max-width: 12mm; max-height: 16mm; }
        .name { margin-left: 17mm; padding-top: 1mm; line-height: 1.15; overflow-wrap: break-word; }
        .name strong { font-size: 10pt; }
        .data-panel { position: absolute; left: 3.6mm; right: 3.6mm; padding: 1.2mm 2.4mm; background: #f7f8f0; color: #20372b; border-radius: 2.6mm; }
        .front .data-panel { top: 32mm; bottom: 4mm; }
        .data-panel table { width: 100%; table-layout: fixed; border-collapse: collapse; }
        .data-panel td { width: 50%; padding: .7mm 1mm .65mm 0; vertical-align: top; line-height: 1.07; overflow-wrap: break-word; }
        .label { display: block; margin-bottom: .38mm; font-size: 5.9pt; color: #4b5e51; }
        .value { display: block; font-size: 7.1pt; }
        .accent-line { position: absolute; left: 4mm; bottom: 1.65mm; width: 10mm; height: .8mm; border-radius: .4mm; background: {{ $palette['accent'] }}; }
        .back .data-panel { top: 13mm; bottom: 4mm; }
        .registration { position: absolute; top: 2.25mm; left: 2.8mm; width: 43mm; }
        .registration div { padding: 0 0 1.55mm; }
        .verify { position: absolute; top: 1.6mm; right: 2mm; width: 27mm; text-align: center; }
        .verify img { display: block; width: 27mm; height: 27mm; background: #fff; }
        .verify span { display: block; margin-top: 1mm; font-size: 5.9pt; line-height: 1.12; }
        .access-code { font-size: 10pt; letter-spacing: 1pt; }
        .access-identifier { font-size: 4.7pt; line-height: 1.25; word-wrap: break-word; }
    </style>
</head>
<body>
    @php
        $document = \App\Support\DocumentMask::forCardOwner($associate->cpf_cnpj);
        $documentLabel = strlen(preg_replace('/\D/', '', $document)) === 14 ? 'CNPJ' : 'CPF';
        $city = $associate->city ? $associate->city.($associate->state ? '/'.$associate->state : '') : null;
    @endphp
    <h1>Carteirinha de associado</h1>
    <p>Imprima em A4 a 100% ou em tamanho real. Cada face mede 85,60 × 53,98 mm.</p>
    <div class="sheet">
        <div class="face front-face">
            <div class="caption">Frente</div>
            <div class="card front">
                <div class="card-header">
                    @if($logo)<img class="header-logo" src="{{ $logo }}" alt="">@endif
                    <div @class(['with-logo' => $logo])>
                        <div class="eyebrow">CARTEIRA DE IDENTIFICAÇÃO</div>
                        <strong class="issuer" @if(mb_strlen($tenant->name) > 56) style="font-size: 6.8pt" @endif>{{ $tenant->name }}</strong>
                    </div>
                </div>
                <div class="member">
                    <span class="photo">
                        @if($photo)<img src="{{ $photo }}" alt="">
                        @else{{ mb_strtoupper(mb_substr($name, 0, 2)) }}@endif
                    </span>
                    <div class="name">
                        <div class="eyebrow">NOME DO MEMBRO</div>
                        <strong @if(mb_strlen($name) > 55) style="font-size: 8pt" @endif>{{ $name }}</strong>
                    </div>
                </div>
                <div class="data-panel">
                    <table>
                        <tr>
                            <td><span class="label">Matrícula</span><strong class="value">{{ $number }}</strong></td>
                            <td>@if($document)<span class="label">{{ $documentLabel }}</span><strong class="value">{{ $document }}</strong>@endif</td>
                        </tr>
                        <tr>
                            <td>@if($admission)<span class="label">Admissão</span><strong class="value">{{ $admission }}</strong>@endif</td>
                            <td>@if($associate->rg)<span class="label">RG</span><strong class="value">{{ $associate->rg }}</strong>@endif</td>
                        </tr>
                    </table>
                </div>
                <div class="accent-line"></div>
                @if($cutMarks)<div class="cut-marks"></div>@endif
            </div>
        </div>
        <div class="face back-face">
            <div class="caption">Verso</div>
            <div class="card back">
                <div class="card-header">
                    <div class="eyebrow">CARTEIRA DE IDENTIFICAÇÃO</div>
                    <strong class="issuer">Cadastro e validação</strong>
                </div>
                <div class="data-panel">
                    <div class="registration">
                        @if($accessCode ?? null)
                            <div><span class="label">Código de acesso ao portal</span><strong class="access-code">{{ $accessCode }}</strong></div>
                            <div><span class="label">Identificador para entrada manual</span><span class="access-identifier">{{ substr($accessIdentifier, 0, 32) }}<br>{{ substr($accessIdentifier, 32) }}</span></div>
                        @endif
                        @if($city)<div><span class="label">Município</span><strong class="value">{{ $city }}</strong></div>@endif
                        @if($associate->district)<div><span class="label">Comunidade</span><strong class="value">{{ $associate->district }}</strong></div>@endif
                        @unless($accessCode ?? null)
                            @if($associate->dap_caf)<div><span class="label">CAF / DAP</span><strong class="value">{{ $associate->dap_caf }}</strong></div>@endif
                            @if($tenant->cnpj)<div><span class="label">CNPJ da organização</span><strong class="value">{{ $tenant->cnpj }}</strong></div>@endif
                        @endunless
                    </div>
                    <div class="verify">
                        <img src="{{ $qr }}" alt="QR Code para validar a carteirinha">
                        <span>{{ ($accessCode ?? null) ? 'Escaneie para acessar o portal' : 'Escaneie para validar' }}<br>Uso pessoal e intransferível</span>
                    </div>
                </div>
                <div class="accent-line"></div>
                @if($cutMarks)<div class="cut-marks"></div>@endif
            </div>
        </div>
    </div>
</body>
</html>
