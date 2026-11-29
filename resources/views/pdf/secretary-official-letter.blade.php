<!doctype html>
<html lang="pt-BR">
<head>
    <meta charset="utf-8">
    <title>{{ $document->title }}</title>
    <style>
        @page {
            margin: {{ $layout['top'] + ($layout['repeat_header'] ? $headerHeight : 0) }}mm {{ $layout['right'] }}mm {{ $layout['bottom'] + (($contacts || $layout['footer'] || $partials['footer']) ? $footerHeight : 0) }}mm {{ $layout['left'] }}mm;
        }
        body {
            font: {{ $layout['font_size'] }}pt/{{ $layout['line_height'] }} "{{ $fontFamily }}";
            color: #151515;
        }
        p { margin: 0 0 {{ $layout['spacing'] }}pt; }
        .institution { text-align: {{ $layout['header_alignment'] }}; margin-bottom: {{ $layout['header_spacing'] }}mm; font-size: 10pt; line-height: 1.25; page-break-inside: avoid; }
        .institution.repeat { position: fixed; top: -{{ $headerHeight }}mm; left: 0; right: 0; }
        .institution.border { border-bottom: 1px solid #737a75; padding-bottom: 2mm; }
        .letterhead { display: inline-table; width: auto; }
        .letterhead td { padding: 0; vertical-align: middle; text-align: left; }
        .letterhead .brand-name { font-size: 11pt; line-height: 1.2; }
        .institution img { max-width: {{ $layout['logo_width'] }}mm; max-height: 17mm; }
        .letterhead img { margin-right: 4mm; }
        .letterhead small { display: block; font-size: 8.5pt; color: #526057; margin-top: 1mm; }
        .letter-number { margin-bottom: 4mm; letter-spacing: .2pt; }
        .document-title { text-align: center; font-size: 14pt; margin: 4mm 0 7mm; }
        .document-title small { display: block; font-size: 10pt; margin-bottom: 2mm; }
        .body h2 { font-size: 12pt; margin: 4mm 0 2mm; page-break-after: avoid; }
        .date { text-align: right; margin-top: 4mm; }
        .recipient { margin: 5mm 0; white-space: pre-line; }
        .subject { margin-bottom: 5mm; }
        .salutation, .closing, .body > p { text-indent: {{ $layout['indent'] }}mm; }
        .body { text-align: {{ $layout['body_alignment'] }}; overflow-wrap: break-word; }
        .body table { width: 100%; border-collapse: collapse; margin: 2mm 0; }
        .body td, .body th { border: 1px solid #737a75; padding: 1.5mm; text-indent: 0; }
        .body img { max-width: 100%; max-height: 190mm; }
        .body figure { margin: 2mm 0; page-break-inside: avoid; }
        figcaption { font-size: 9pt; }
        blockquote { border-left: 1px solid #737a75; margin-left: 5mm; padding-left: 3mm; }
        .signature { margin-top: 14mm; text-align: center; page-break-inside: avoid; }
        .signature strong { display: inline-block; min-width: 52mm; padding-top: 2mm; border-top: 1px solid #737a75; }
        .institution-footer { position: fixed; bottom: -{{ $footerHeight + 3 }}mm; height: {{ $footerHeight }}mm; left: 0; right: 0; text-align: center; font-size: 8pt; }
        .institution-footer p { margin: 0 0 2mm; }
    </style>
</head>
<body>
    <div @class(['institution', 'repeat' => $layout['repeat_header'], 'border' => $layout['separator']])>
        @if ($partials['header'])
            {!! $partials['header'] !!}
        @else
            <table class="letterhead"><tr>
                @if ($logo)<td><img src="{{ $logo }}" alt=""></td>@endif
                <td>
                    <strong class="brand-name">{{ $name }}{{ $layout['acronym'] && !\Illuminate\Support\Str::contains($name, $layout['acronym'], ignoreCase: true) ? ' · '.$layout['acronym'] : '' }}</strong>
                    @if ($layout['department'])<br>{{ $layout['department'] }}@endif
                    @if ($branding['registration'])<small>{{ $branding['registration'] }}</small>@endif
                </td>
            </tr></table>
        @endif
    </div>
    @if ($contacts || $layout['footer'] || $partials['footer'])
        <div class="institution-footer">
            @if ($partials['footer']){!! $partials['footer'] !!}@endif
            @if ($layout['footer'])<p>{{ $layout['footer'] }}</p>@endif
            @if ($contacts)<p>{{ implode(' · ', $contacts) }}</p>@endif
        </div>
    @endif
    @if ($isLetter)
        <p class="letter-number"><strong>OFÍCIO Nº {{ $number }}</strong></p>
    @else
        <h1 class="document-title"><small>{{ $typeLabel }} nº {{ $number }}</small>{{ $document->title }}</h1>
    @endif
    @if (!empty($letter['city']) || $date)
        <p class="date">{{ implode(', ', array_filter([$letter['city'] ?? '', $date])) }}{{ $date ? '.' : '' }}</p>
    @endif
    @if ($isLetter)
    <div class="recipient">
        @foreach (['recipient', 'recipient_position', 'institution', 'recipient_address'] as $field)
            @if (!empty($letter[$field]))<p>{{ $letter[$field] }}</p>@endif
        @endforeach
    </div>
    @if (!empty($letter['subject']))<p class="subject"><strong>Assunto: {{ $letter['subject'] }}</strong></p>@endif
    @if (!empty($letter['salutation']))<p class="salutation">{{ $letter['salutation'] }}</p>@endif
    @endif
    <main class="body">{!! $content !!}</main>
    @if ($isLetter && !empty($letter['closing']))<p class="closing">{{ $letter['closing'] }}</p>@endif
    @if (!empty($letter['signatory']))<div class="signature"><strong>{{ $letter['signatory'] }}</strong><br>{{ $letter['signatory_position'] ?? '' }}</div>@endif
</body>
</html>
