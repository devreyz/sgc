@extends('layouts.campo')

@section('title', 'Minha carteirinha')
@section('page-title', 'Minha carteirinha')
@section('user-role', 'Associado')

@section('content')
<div class="ca-page" data-wallet-page>
    <header class="ca-hero">
        <div class="ca-hero-main">
            <span class="ca-hero-icon" aria-hidden="true">
                <i class="ph-duotone ph-identification-card"></i>
            </span>
            <div class="ca-hero-copy">
                <span class="ca-hero-eyebrow">Identificação</span>
                <h1>Minha carteirinha</h1>
                <p>{{ $tenant->name }}</p>
            </div>
        </div>
        <div class="ca-hero-actions">
            @if($associate)
                <span class="ca-hero-pill is-ok">
                    <i class="ph-fill ph-seal-check" aria-hidden="true"></i>
                    {{ ($hasAccessCredential ?? false) ? 'Código Dot ativo' : 'Emitido ao imprimir' }}
                </span>
            @endif
            <a class="ca-hero-btn" href="{{ route('profile.show', ['tenant' => $tenant->slug]) }}">
                <i class="ph ph-user-circle" aria-hidden="true"></i>
                Meu perfil
            </a>
        </div>
    </header>

    @if($associate)
        @php
            $params = ['tenant' => $tenant->slug];
            $palette = $palette ?? \App\Support\MemberCardPalette::for($tenant);
            $photo = app(\App\Services\MemberCardPdf::class)->photo($associate, $user);
            if (! $photo && $user->avatar) {
                $photo = \Illuminate\Support\Str::startsWith($user->avatar, ['http://', 'https://']) ? $user->avatar : Storage::url($user->avatar);
            }
            $logo = $logo ?? null;
            $document = \App\Support\DocumentMask::forCardOwner($associate->cpf_cnpj);
            $documentLabel = strlen(preg_replace('/\D/', '', $document)) === 14 ? 'CNPJ' : 'CPF';
            $admissionFormatted = $membershipCard['member_since'] ? \Illuminate\Support\Carbon::parse($membershipCard['member_since'])->format('d/m/Y') : null;
            $birthFormatted = $associate->birth_date?->format('d/m/Y');
            $foundationFormatted = $tenant->foundation_date?->format('d/m/Y');
            $fieldItems = array_filter([
                ['label' => 'Matrícula', 'value' => $membershipCard['member_number'], 'icon' => 'ph-hash'],
                ['label' => $documentLabel, 'value' => $document, 'icon' => 'ph-identification-badge'],
                ['label' => 'Admissão', 'value' => $admissionFormatted, 'icon' => 'ph-calendar-check'],
                ['label' => 'Nascimento', 'value' => $birthFormatted, 'icon' => 'ph-cake'],
                ['label' => 'RG', 'value' => $associate->rg, 'icon' => 'ph-cardholder'],
                ['label' => 'Município', 'value' => implode(' / ', array_filter([$associate->city, $associate->state])), 'icon' => 'ph-map-pin'],
                ['label' => 'CAF / DAP', 'value' => $associate->dap_caf, 'icon' => 'ph-plant'],
                ['label' => 'Propriedade', 'value' => $associate->property_name, 'icon' => 'ph-barn'],
            ], fn (array $item) => filled($item['value']));
        @endphp

        <div class="ca-wallet-grid">
            <section class="ca-card" aria-labelledby="member-card-preview">
                <header class="ca-card-head">
                    <div class="ca-card-heading">
                        <span class="ca-card-icon" data-tone="success" aria-hidden="true">
                            <i class="ph-duotone ph-identification-card"></i>
                        </span>
                        <div>
                            <h2 id="member-card-preview">Prévia da carteirinha</h2>
                            <p>Proporção real 85,6 × 54 mm (frente e verso)</p>
                        </div>
                    </div>
                    <div class="ca-id-tabs" role="tablist" aria-label="Face da carteirinha">
                        <button type="button" class="is-active" role="tab" aria-selected="true" data-card-face="front">Frente</button>
                        <button type="button" role="tab" aria-selected="false" data-card-face="back">Verso</button>
                    </div>
                </header>

                <div class="ca-wallet-stage">
                    {{-- FRENTE (fiel a wallet/card-pdf.blade.php) --}}
                    <article
                        class="ca-id-face ca-id-front"
                        data-card-panel="front"
                        style="--card-primary: {{ $palette['primary'] }}; --card-on-primary: {{ $palette['onPrimary'] }}; --card-accent: {{ $palette['accent'] }};"
                    >
                        <div class="ca-id-face-head">
                            @if($logo)
                                <span class="ca-id-face-logo"><img src="{{ $logo }}" alt=""></span>
                            @endif
                            <span class="ca-id-face-org">{{ $tenant->name }}</span>
                        </div>

                        <div class="ca-id-face-content">
                            <div class="ca-id-face-photo">
                                @if($photo)
                                    <img src="{{ $photo }}" alt="Foto de {{ $memberDisplayName }}">
                                @else
                                    <span class="ca-id-face-initials">{{ mb_strtoupper(mb_substr($memberDisplayName, 0, 2)) }}</span>
                                @endif
                            </div>

                            <div class="ca-id-face-info">
                                <span class="ca-id-face-lbl">Nome do membro</span>
                                <strong class="ca-id-face-name">{{ $memberDisplayName }}</strong>

                                <div class="ca-id-face-meta">
                                    <div class="ca-id-face-field is-full">
                                        <span class="ca-id-face-lbl">{{ $documentLabel }}</span>
                                        <span class="ca-id-face-val">{{ $document ?: '—' }}</span>
                                    </div>
                                    <div class="ca-id-face-field">
                                        <span class="ca-id-face-lbl">Nascimento</span>
                                        <span class="ca-id-face-val">{{ $birthFormatted ?: '-' }}</span>
                                    </div>
                                    <div class="ca-id-face-field">
                                        <span class="ca-id-face-lbl">Admissão</span>
                                        <span class="ca-id-face-val">{{ $admissionFormatted ?: '-' }}</span>
                                    </div>
                                </div>
                            </div>

                            <span class="ca-id-face-dot" aria-label="Área do código óptico CampoDot">
                                <img src="{{ \App\Support\CampoDot::image(\App\Support\CampoDot::DISPLAY_CODE) }}" alt="">
                            </span>
                        </div>

                        <div class="ca-id-face-sign">
                            <span class="ca-id-face-sign-line"></span>
                            <span>Assinatura do membro</span>
                        </div>
                    </article>

                    {{-- VERSO (fiel a wallet/card-pdf.blade.php) --}}
                    <article
                        class="ca-id-face ca-id-back"
                        data-card-panel="back"
                        hidden
                        style="--card-primary: {{ $palette['primary'] }}; --card-on-primary: {{ $palette['onPrimary'] }}; --card-accent: {{ $palette['accent'] }};"
                    >
                        <div class="ca-id-face-head is-compact">
                            <div class="ca-id-back-number">
                                <span>Matrícula</span>
                                <strong>{{ $membershipCard['member_number'] }}</strong>
                            </div>
                        </div>

                        <div class="ca-id-back-grid">
                            <div class="ca-id-back-left">
                                @if($logo)
                                    <img class="ca-id-back-watermark" src="{{ $logo }}" alt="" aria-hidden="true">
                                @endif
                                <div class="ca-id-face-field">
                                    <span class="ca-id-face-lbl">Endereço da sede</span>
                                    <span class="ca-id-face-val is-small">{{ ($organizationAddress ?? '') ?: 'Não informado' }}</span>
                                </div>
                                <div class="ca-id-back-pair">
                                    <div class="ca-id-face-field">
                                        <span class="ca-id-face-lbl">Fundação</span>
                                        <span class="ca-id-face-val is-small">{{ $foundationFormatted ?: '—' }}</span>
                                    </div>
                                    <div class="ca-id-face-field">
                                        <span class="ca-id-face-lbl">CNPJ</span>
                                        <span class="ca-id-face-val is-small">{{ $tenant->cnpj ?: '—' }}</span>
                                    </div>
                                </div>
                                <div class="ca-id-face-field is-bordered">
                                    <span class="ca-id-face-lbl">Endereço do associado</span>
                                    <span class="ca-id-face-val is-small">{{ ($memberAddress ?? '') ?: 'Não informado' }}</span>
                                </div>
                                <div class="ca-id-face-sign is-presidency">
                                    <span class="ca-id-face-sign-line"></span>
                                    <span>Assinatura da presidência @if(!empty($presidentName))· {{ $presidentName }}@endif</span>
                                </div>
                            </div>

                            <div class="ca-id-back-right">
                                <span class="ca-id-back-qr">
                                    @if(!empty($previewQr))
                                        <img src="{{ $previewQr }}" alt="QR Code de validação">
                                    @else
                                        <i class="ph-duotone ph-qr-code" aria-hidden="true"></i>
                                    @endif
                                </span>
                                <span class="ca-id-back-finger" aria-label="Área de impressão digital">
                                    <i class="ph-duotone ph-fingerprint" aria-hidden="true"></i>
                                </span>
                            </div>
                        </div>
                    </article>

                    <p class="ca-id-preview-note">
                        <i class="ph ph-shield-check" aria-hidden="true"></i>
                        Na tela exibimos um marcador ilustrativo. O código CampoDot real de acesso sai no PDF impresso abaixo.
                    </p>
                </div>

                <footer class="ca-card-foot">
                    <a class="ca-btn" data-sgc-pdf data-sgc-pdf-browser target="_blank" rel="noopener" href="{{ route('wallet.print-card', $params) }}">
                        <i class="ph ph-printer" aria-hidden="true"></i>
                        Imprimir carteirinha (com código Dot)
                    </a>
                    <a class="ca-btn ca-btn--secondary" data-sgc-pdf data-sgc-pdf-browser target="_blank" rel="noopener" href="{{ route('wallet.print-card', $params + ['cut_marks' => 0]) }}">
                        <i class="ph ph-file-pdf" aria-hidden="true"></i>
                        Sem marcas de recorte
                    </a>
                </footer>
            </section>

            <section class="ca-card" aria-labelledby="member-card-details">
                <header class="ca-card-head">
                    <div class="ca-card-heading">
                        <span class="ca-card-icon" data-tone="info" aria-hidden="true">
                            <i class="ph-duotone ph-user-circle"></i>
                        </span>
                        <div>
                            <h2 id="member-card-details">Dados de identificação</h2>
                            <p>Informações exibidas na sua via digital</p>
                        </div>
                    </div>
                </header>

                <div class="ca-card-body">
                    <div class="ca-wallet-fields">
                        @foreach($fieldItems as $item)
                            <article class="ca-detail">
                                <span class="ca-detail-icon" aria-hidden="true">
                                    <i class="ph-duotone {{ $item['icon'] }}"></i>
                                </span>
                                <div class="ca-detail-copy">
                                    <span>{{ $item['label'] }}</span>
                                    <strong>{{ $item['value'] }}</strong>
                                </div>
                            </article>
                        @endforeach
                    </div>

                    <div class="ca-note" style="margin-top: .85rem;">
                        <i class="ph ph-lock-key" aria-hidden="true"></i>
                        <span>Ao imprimir, sua carteirinha inclui o código óptico CampoDot pessoal para acesso. Guarde a via impressa em segurança.</span>
                    </div>
                </div>
            </section>
        </div>
    @else
        <section class="ca-card">
            <div class="ca-card-body">
                <div class="ca-empty">
                    <span class="ca-empty-icon" aria-hidden="true">
                        <i class="ph-duotone ph-identification-card"></i>
                    </span>
                    <strong>Carteirinha indisponível</strong>
                    <p>Nenhuma carteirinha vinculada a esta conta nesta organização.</p>
                </div>
            </div>
        </section>
    @endif
</div>
@endsection

@push('scripts')
<script>
(() => {
    const buttons = [...document.querySelectorAll('[data-card-face]')];
    const panels = [...document.querySelectorAll('[data-card-panel]')];
    if (!buttons.length || !panels.length) return;
    buttons.forEach(btn => {
        btn.addEventListener('click', () => {
            const target = btn.dataset.cardFace;
            buttons.forEach(b => {
                const active = b === btn;
                b.classList.toggle('is-active', active);
                b.setAttribute('aria-selected', String(active));
            });
            panels.forEach(p => {
                p.hidden = p.dataset.cardPanel !== target;
            });
        });
    });
})();
</script>
@endpush
