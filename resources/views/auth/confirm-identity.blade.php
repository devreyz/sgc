@extends('layouts.security-public', ['redirectAuthenticatedUsers' => false, 'campoAuthFlow' => 'identity'])
@section('title', 'Confirmar identidade')
@section('brand-description', 'Segurança da conta')
@section('heading')
    <span class="identity-eyebrow">
        <span class="identity-eyebrow-dot" aria-hidden="true"></span>
        Verificação de segurança
    </span>
    <h1>Confirme sua identidade</h1>
    <p>Confirme com um método já vinculado à sua conta para continuar de onde parou.</p>
@endsection
@section('content')
    <div class="identity-ambient" aria-hidden="true">
        <span class="identity-ambient-glow identity-ambient-glow--one"></span>
        <span class="identity-ambient-glow identity-ambient-glow--two"></span>
        <span class="identity-ambient-ring identity-ambient-ring--one"></span>
        <span class="identity-ambient-ring identity-ambient-ring--two"></span>
    </div>
    @if(session('error'))
        <p class="campo-auth-notice is-error identity-server-error" role="alert">
            <span class="identity-notice-icon" aria-hidden="true">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="9"/><path d="M12 8v4m0 4h.01"/></svg>
            </span>
            <span>{{ session('error') }}</span>
        </p>
    @endif
    <div class="campo-auth-options" role="group" aria-label="Métodos de confirmação" data-user-id="{{ $userId }}">
        <button
            type="button"
            class="campo-auth-option"
            id="identity-device-lock"
            data-challenge="{{ route('identity.device-lock.challenge') }}"
            data-verify="{{ route('identity.device-lock.verify') }}"
            data-has-server-key="{{ ($hasDeviceLock ?? false) ? 'true' : 'false' }}"
            data-auto-start="{{ session('error') ? 'false' : 'true' }}"
            hidden
        >
            <span class="campo-auth-option-icon" aria-hidden="true">
                <svg class="identity-option-glyph" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><rect x="4" y="11" width="16" height="10" rx="2"/><path d="M8 11V7a4 4 0 0 1 8 0v4"/><circle cx="12" cy="16" r="1.2"/></svg>
                <span class="identity-option-spinner"></span>
            </span>
            <span><strong>Desbloquear com biometria ou PIN</strong><small>Digital, rosto ou senha da tela deste aparelho</small></span>
        </button>
        @if($hasPasskey)
            <button
                type="button"
                class="campo-auth-option is-primary"
                id="identity-passkey"
                data-options="{{ route('security.reauth.passkey.options') }}"
                data-submit="{{ route('security.reauth.passkey.store') }}"
                data-auto-start="{{ session('error') ? 'false' : 'true' }}"
            >
                <span class="campo-auth-option-icon" aria-hidden="true">
                    <svg class="identity-option-glyph" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M12 11a2 2 0 0 0-2 2v2m4-2v3M7 13a5 5 0 0 1 10 0v3M5 16v-3a7 7 0 0 1 14 0v3M9 19c.5 1.5 1.5 2.5 3 3m5-4c-.3 1.5-1 2.7-2 3.7M4 9a9 9 0 0 1 16 0M7 20l-1-2"/></svg>
                    <span class="identity-option-spinner"></span>
                </span>
                <span><strong>Confirmar com passkey</strong><small>Biometria ou PIN do dispositivo</small></span>
            </button>
        @endif
        @if($hasGoogle)
            <a class="campo-auth-option {{ !$hasPasskey ? 'is-primary' : '' }}" id="identity-google" href="{{ route('auth.google', ['intent' => 'reauth']) }}" data-options="{{ route('identity.google.native.challenge') }}" data-submit="{{ route('identity.google.native.verify') }}">
                <span class="campo-auth-option-icon" aria-hidden="true">
                    <span class="identity-option-glyph">@include('auth._provider-icon', ['provider' => 'google'])</span>
                    <span class="identity-option-spinner"></span>
                </span>
                <span><strong>Confirmar com Google</strong><small>Usar conta Google vinculada</small></span>
            </a>
        @endif
        @if($hasYahoo)
            <a class="campo-auth-option {{ !$hasPasskey && !$hasGoogle ? 'is-primary' : '' }}" href="{{ route('identity.yahoo') }}">
                <span class="campo-auth-option-icon" aria-hidden="true">
                    <span class="identity-option-glyph">@include('auth._provider-icon', ['provider' => 'yahoo'])</span>
                </span>
                <span><strong>Confirmar com Yahoo</strong><small>Usar conta Yahoo vinculada</small></span>
            </a>
        @endif
        @if(!$hasPasskey && !$hasGoogle && !$hasYahoo && !($hasDeviceLock ?? false))
            <p class="campo-auth-notice">Esta conta não tem um método de confirmação vinculado.</p>
        @endif
    </div>
    @if(!$hasPasskey && ($hasGoogle || $hasYahoo))
        <p class="campo-auth-notice is-info" data-no-passkey-hint role="status">
            Você ainda não tem uma passkey cadastrada. Confirme com outro método acima e depois ative o acesso rápido por biometria em Segurança e acesso.
        </p>
    @endif
    <p class="campo-auth-notice identity-status" role="status" aria-live="polite" id="identity-status" hidden>
        <span class="identity-status-dot" aria-hidden="true"></span>
        <span id="identity-status-text"></span>
    </p>
    @if($hasPasskey || ($hasDeviceLock ?? false))
        <dialog id="identity-passkey-progress" class="identity-passkey-progress" data-state="preparing" aria-labelledby="identity-progress-title"
            aria-describedby="identity-progress-message">
            <div class="identity-progress-content">
                <div class="identity-progress-emblem" aria-hidden="true">
                    <svg class="identity-progress-ring" viewBox="0 0 96 96" fill="none">
                        <circle class="identity-progress-ring-track" cx="48" cy="48" r="44" stroke-width="3.5"/>
                        <circle class="identity-progress-ring-arc" cx="48" cy="48" r="44" stroke-width="3.5" stroke-linecap="round"/>
                    </svg>
                    <span class="identity-progress-mark">
                        @include('components.campo-mark')
                    </span>
                    <svg class="identity-progress-check" viewBox="0 0 32 32" fill="none">
                        <path d="M8.5 16.5l5 5 10-11" stroke="currentColor" stroke-width="3.2" stroke-linecap="round" stroke-linejoin="round"/>
                    </svg>
                </div>
                <h2 id="identity-progress-title">Confirmando com passkey</h2>
                <p id="identity-progress-message" role="status" aria-live="polite">Preparando a confirmação no seu dispositivo…</p>
                <div class="identity-progress-steps" aria-hidden="true">
                    <span class="identity-progress-step is-active" data-identity-step="1"></span>
                    <span class="identity-progress-step" data-identity-step="2"></span>
                    <span class="identity-progress-step" data-identity-step="3"></span>
                </div>
                <div class="identity-progress-track" aria-hidden="true">
                    <span class="identity-progress-fill"></span>
                </div>
                <form method="dialog">
                    <button type="submit">Cancelar e voltar</button>
                </form>
            </div>
        </dialog>
    @endif
    <form class="campo-auth-actions" method="post" action="{{ route('logout') }}">
        @csrf
        <button type="submit">Sair da conta</button>
    </form>
@endsection
@push('head')
    <link rel="stylesheet" href="{{ asset('assets/identity-passkey-progress.css') }}?v=4">
@endpush
@push('scripts')
    @if($hasPasskey || $hasGoogle || ($hasDeviceLock ?? false))<script src="{{ asset('assets/identity-passkey.js') }}?v=7" defer></script>@endif
@endpush
