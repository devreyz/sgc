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
        .card { position: relative; width: 85.6mm; height: 53.98mm; background: #f4f5ed; border-radius: 4mm; overflow: hidden; }
        .cut-marks { position: absolute; top: 0; left: 0; width: 85.16mm; height: 53.54mm; border: .22mm dashed #66796d; }
        .card-header { position: relative; height: 9.8mm; padding: 2mm 3mm; background: {{ $palette['primary'] }}; color: {{ $palette['onPrimary'] }}; border-bottom: 1.2mm solid {{ $palette['accent'] }}; }
        .header-logo { position: absolute; top: 2mm; left: 3mm; max-width: 9mm; max-height: 9mm; background: #fff; padding: .35mm; }
        .with-logo { padding-left: 11mm; }
        .card-title { margin-bottom: .7mm; font-size: 6pt; font-weight: bold; letter-spacing: .55pt; }
        .issuer { font-size: 8pt; line-height: 1.15; overflow-wrap: break-word; }
        .card-body { position: absolute; top: 18mm; left: 3mm; right: 3mm; }
        .member-data { position: absolute; top: 0; left: 19mm; width: 60mm; }
        .photo { display: block; width: 16mm; height: 20mm; text-align: center; background: #e0e9d9; color: #233d31; line-height: 20mm; font-size: 12pt; border-radius: 3mm; overflow: hidden; }
        .photo img { vertical-align: middle; max-width: 16mm; max-height: 20mm; }
        .label { display: block; font-size: 6pt; color: #4b5e51; }
        .name { margin: .4mm 0 1.6mm; line-height: 1.15; overflow-wrap: break-word; }
        .field { padding-top: 1.2mm; font-size: 7.5pt; overflow-wrap: break-word; }
        .card-footer { position: absolute; bottom: 0; left: 0; right: 0; padding: 1.25mm 3mm; font-size: 6.5pt; background: {{ $palette['accent'] }}; color: {{ $palette['onAccent'] }}; }
        .back .card-header { height: 4.8mm; font-size: 8pt; font-weight: bold; letter-spacing: .4pt; }
        .back .card-body { top: 13mm; }
        .verification-data { width: 46mm; }
        .verification-qr { position: absolute; top: 0; right: 0; width: 30mm; height: 30mm; background: #fff; }
    </style>
</head>
<body>
    <h1>Carteirinha de associado</h1>
    <p>Imprima em A4 a 100% ou em tamanho real. Cada face mede 85,60 × 53,98 mm.</p>
    <div class="sheet">
            <div class="face front-face">
                <div class="caption">Frente</div>
                <div class="card">
                    <div class="card-header">
                        @if($logo)<img class="header-logo" src="{{ $logo }}" alt="">@endif
                        <div @class(['with-logo' => $logo])>
                            <div class="card-title">CARTEIRA DE IDENTIFICAÇÃO</div>
                            <div class="issuer" style="font-size: {{ mb_strlen($tenant->name) > 56 ? '6.5' : '8' }}pt">{{ $tenant->name }}</div>
                        </div>
                    </div>
                    <div class="card-body">
                        <span class="photo">
                            @if($photo)<img src="{{ $photo }}" alt="">
                            @else{{ mb_strtoupper(mb_substr($name, 0, 2)) }}@endif
                        </span>
                        <div class="member-data">
                                <span class="label">Associado</span>
                                <div class="name" style="font-size: {{ mb_strlen($name) > 70 ? '7.5' : '10' }}pt"><strong>{{ $name }}</strong></div>
                                <div class="field"><strong>Matrícula</strong> {{ $number }}</div>
                                @if($admission)<div class="field"><strong>Admissão</strong> {{ $admission }}</div>@endif
                        </div>
                    </div>
                    <div class="card-footer"><strong>SGC</strong> &nbsp; · &nbsp; Uso pessoal e intransferível</div>
                    @if($cutMarks)<div class="cut-marks"></div>@endif
                </div>
            </div>
            <div class="face back-face">
                <div class="caption">Verso</div>
                <div class="card back">
                    <div class="card-header">VERIFICAÇÃO DA CARTEIRINHA</div>
                    <div class="card-body">
                        <div class="verification-data">
                                @if($associate->cpf_cnpj)<div class="field"><strong>CPF/CNPJ</strong><br>{{ \App\Support\DocumentMask::forCardOwner($associate->cpf_cnpj) }}</div>@endif
                                @if($associate->rg)<div class="field"><strong>RG</strong> {{ $associate->rg }}</div>@endif
                                @if($associate->city)<div class="field"><strong>Município</strong><br>{{ $associate->city }}{{ $associate->state ? '/'.$associate->state : '' }}</div>@endif
                                @if($tenant->cnpj)<div class="field"><strong>CNPJ da organização</strong><br>{{ $tenant->cnpj }}</div>@endif
                        </div>
                        <img class="verification-qr" src="{{ $qr }}" alt="QR Code para validar a carteirinha">
                    </div>
                    <div class="card-footer"><strong>SGC</strong> &nbsp; · &nbsp; Escaneie o QR Code para validar.</div>
                    @if($cutMarks)<div class="cut-marks"></div>@endif
                </div>
            </div>
    </div>
</body>
</html>
