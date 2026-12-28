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
                    Sócio ativo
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
            $photo = app(\App\Services\MemberCardPdf::class)->photo($associate, $user);
            if (! $photo && $user->avatar) {
                $photo = \Illuminate\Support\Str::startsWith($user->avatar, ['http://', 'https://']) ? $user->avatar : Storage::url($user->avatar);
            }
            $document = \App\Support\DocumentMask::forCardOwner($associate->cpf_cnpj);
            $documentLabel = strlen(preg_replace('/\D/', '', $document)) === 14 ? 'CNPJ' : 'CPF';
            $fieldItems = array_filter([
                ['label' => 'Matrícula', 'value' => $membershipCard['member_number'], 'icon' => 'ph-hash'],
                ['label' => $documentLabel, 'value' => $document, 'icon' => 'ph-identification-badge'],
                ['label' => 'Admissão', 'value' => $membershipCard['member_since'] ? \Illuminate\Support\Carbon::parse($membershipCard['member_since'])->format('d/m/Y') : null, 'icon' => 'ph-calendar-check'],
                ['label' => 'Nascimento', 'value' => $associate->birth_date?->format('d/m/Y'), 'icon' => 'ph-cake'],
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
                            <p>Cópia digital para identificação do associado</p>
                        </div>
                    </div>
                </header>

                <div class="ca-wallet-stage">
                    <article class="ca-id-card">
                        <div class="ca-id-card-top">
                            <span class="ca-id-card-org">{{ $tenant->name }}</span>
                            <span class="ca-id-card-tag">Sócio</span>
                        </div>

                        <div class="ca-id-card-body">
                            @if($photo)
                                <img src="{{ $photo }}" alt="Foto de {{ $memberDisplayName }}" class="ca-id-photo">
                            @else
                                <span class="ca-id-photo-fallback" aria-hidden="true">
                                    <i class="ph-duotone ph-user"></i>
                                </span>
                            @endif

                            <div class="min-w-0">
                                <span class="ca-id-label">Nome do associado</span>
                                <h3 class="ca-id-name">{{ $memberDisplayName }}</h3>

                                <div class="ca-id-bottom">
                                    <div>
                                        <span class="ca-id-label">Matrícula</span>
                                        <span class="ca-id-number">{{ $membershipCard['member_number'] }}</span>
                                    </div>
                                    <span class="ca-id-dot">
                                        <img src="{{ \App\Support\CampoDot::image(\App\Support\CampoDot::DISPLAY_CODE) }}" alt="">
                                    </span>
                                </div>
                            </div>
                        </div>

                        <div class="ca-id-card-foot">
                            <span>Sinorb · Identificação do associado</span>
                            @if($membershipCard['member_since'])
                                <span>Desde {{ \Illuminate\Support\Carbon::parse($membershipCard['member_since'])->format('m/Y') }}</span>
                            @endif
                        </div>
                    </article>
                </div>

                <footer class="ca-card-foot">
                    <a class="ca-btn" data-sgc-pdf data-sgc-pdf-browser target="_blank" rel="noopener" href="{{ route('wallet.print-card', $params) }}">
                        <i class="ph ph-printer" aria-hidden="true"></i>
                        Abrir PDF para impressão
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
                        <i class="ph ph-info" aria-hidden="true"></i>
                        <span>Esta via serve para identificação. Para entrar pela carteirinha, use a via emitida pela organização.</span>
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
