@php
    $verificationIdentity = isset($receipt) && $receipt instanceof \Illuminate\Database\Eloquent\Model && $receipt->exists
        ? app(\App\Services\FinancialDocumentIdentityService::class)->ensure($receipt, auth()->user())
        : null;
    $verificationReference = $verificationIdentity?->reference_code ?? (($is_system_pdf_sample ?? false) ? 'EXEMPLO' : null);
    $verificationQr = null;
    if (($show_verification_qr ?? true) && $verificationReference) {
        $verificationQr = $verificationIdentity
            ? app(\App\Services\FinancialDocumentIdentityService::class)->qrDataUri($verificationIdentity, 150)
            : 'data:image/svg+xml;base64,'.base64_encode((string) (new \SimpleSoftwareIO\QrCode\Generator())->format('svg')->size(150)->generate('Amostra sem valor documental'));
    }
@endphp

@if($verificationReference)
    <table
        style="
            width:100%;
            margin-top:8px;
            border:1px solid #d1d5db;
            border-collapse:collapse;
            background:#f9fafb
        "
    >
        <tr>
            @if($verificationQr)
            <td
                style="
                    width:72px;
                    padding:5px;
                    vertical-align:middle
                "
            >
                <img
                    src="{{ $verificationQr }}"
                    alt="QR Code para validação do documento"
                    style="
                        display:block;
                        width:62px;
                        height:62px
                    "
                >
            </td>
            @endif

            <td
                style="
                    padding:6px;
                    vertical-align:middle;
                    font-family:'DejaVu Sans',Arial,sans-serif;
                    color:#374151
                "
            >
                <strong
                    style="
                        display:block;
                        font-size:8.5pt;
                        color:#166534
                    "
                >
                    Verificar autenticidade
                </strong>

                @if($verificationQr)
                <span
                    style="
                        display:block;
                        margin-top:2px;
                        font-size:7pt;
                        line-height:1.35
                    "
                >
                    Escaneie o QR Code para consultar a situação atual deste documento.
                </span>
                @endif

                <span
                    style="
                        display:block;
                        margin-top:3px;
                        font-size:7pt;
                        color:#6b7280
                    "
                >
                    Código de validação:
                    <strong
                        style="
                            color:#374151;
                            letter-spacing:.04em
                        "
                    >
                        {{ $verificationReference }}
                    </strong>
                    
                </span>
            </td>
        </tr>
    </table>
@endif
