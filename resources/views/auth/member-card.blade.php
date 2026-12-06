@extends('layouts.security-public', ['redirectAuthenticatedUsers' => false])
@php($redirectAuthenticatedUsers = false)

@section('title', 'Carteira de associado')
@section('brand-description', 'Identidade associativa')

@push('head')
    <link rel="stylesheet" href="{{ asset('css/campodot.css') }}?v=3">
@endpush

@section('heading')
    @if($validCard)
        <div class="cd-page-heading">
            <span class="cd-heading-symbol" aria-hidden="true"><i class="ph-duotone ph-identification-card"></i></span>
            <div class="min-w-0">
                <h1>Entrar com carteirinha</h1>
                <p>{{ $organizationName }}</p>
            </div>
        </div>
    @elseif($identifier)
        <x-campo-verification :valid="false" title="Carteirinha não validada" message="Consulte a organização emissora." />
    @else
        <div class="cd-page-heading">
            <span class="cd-heading-symbol" aria-hidden="true"><i class="ph-duotone ph-identification-card"></i></span>
            <div class="min-w-0">
                <h1>Entrar com carteirinha</h1>
                <p>Portal do associado</p>
            </div>
        </div>
    @endif
@endsection

@section('content')
    <div class="cd-page grid min-w-0 gap-3">
        @if($validCard && $pendingMonthly !== null)
            <div class="cd-monthly" role="status">
                <span class="cd-monthly-icon" aria-hidden="true"><i class="ph-duotone ph-calendar-check"></i></span>
                <div class="min-w-0">
                    <span>Mensalidades</span>
                    <strong>{{ $pendingMonthly }} {{ (int) $pendingMonthly === 1 ? 'pendente' : 'pendentes' }}</strong>
                </div>
            </div>
        @endif

        @if($errors->any())
            <div class="cd-notice cd-notice--error" role="alert">
                <i class="ph ph-warning-circle" aria-hidden="true"></i>
                <span>Não foi possível acessar. Confira a carteirinha e tente mais tarde.</span>
            </div>
        @endif

        @if(!$identifier || ($validCard && $optical))
            @include('auth.campodot-scanner')
            @push('scripts')
                <script src="{{ asset('js/campodot-core.js') }}?v=2" defer></script>
                <script src="{{ asset('js/campodot-scanner.js') }}?v=2" defer></script>
            @endpush
        @elseif($validCard && config('campodot.legacy_login', false))
            {{-- Compatibility only for cards already issued with eight numeric digits. --}}
            <section class="cd-legacy grid gap-3" aria-labelledby="cdLegacyTitle">
                <div>
                    <h2 id="cdLegacyTitle">Carteirinha anterior</h2>
                    <p>Digite os oito números impressos na carteirinha.</p>
                </div>
                <form method="post" action="{{ route('member-card.login') }}" class="grid gap-3">
                    @csrf
                    <input type="hidden" name="identifier" value="{{ $identifier }}">
                    <label class="cd-field-label" for="legacyCode">Código de acesso</label>
                    <input id="legacyCode" class="cd-legacy-code" name="code" type="password" inputmode="numeric" pattern="[0-9]{8}" maxlength="8" required autocomplete="off">
                    <button class="cd-primary" type="submit">Entrar no portal <i class="ph ph-arrow-right" aria-hidden="true"></i></button>
                </form>
                <p>Solicite uma nova via para acessar pela câmera.</p>
            </section>
        @elseif($validCard)
            <div class="cd-notice" role="status">
                <i class="ph ph-identification-card" aria-hidden="true"></i>
                <span>Esta carteirinha é válida, mas ainda não possui o marcador de acesso. Solicite uma nova via à organização ou utilize outra forma de autenticação.</span>
            </div>
        @endif

        <div class="cd-security-note">
            <i class="ph ph-shield-check" aria-hidden="true"></i>
            <p>Acesso exclusivo de consulta. Em caso de perda ou compartilhamento da carteirinha, solicite a revogação à organização.</p>
        </div>

        <nav class="cd-page-nav" aria-label="Outras formas de acesso">
            @if($identifier)
                <a class="cd-nav-link" href="{{ route('member-card.access', ['identifier' => $identifier]) }}">
                    <i class="ph ph-arrow-left" aria-hidden="true"></i><span>Voltar aos detalhes</span>
                </a>
            @else
                <a class="cd-nav-link" href="{{ route('login') }}">
                    <i class="ph ph-arrow-left" aria-hidden="true"></i><span>Voltar ao login</span>
                </a>
            @endif
            @if($identifier)
                <a class="cd-nav-link cd-nav-link--other" href="{{ route('login') }}">
                    <span>Outras formas de acesso</span><i class="ph ph-arrow-up-right" aria-hidden="true"></i>
                </a>
            @endif
        </nav>
    </div>
@endsection
