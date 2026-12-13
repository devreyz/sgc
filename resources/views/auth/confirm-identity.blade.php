@extends('layouts.security-public', ['redirectAuthenticatedUsers' => false, 'campoAuthFlow' => 'identity'])
@section('title', 'Confirmar identidade')
@section('brand-description', 'Segurança da conta')
@section('heading')
    <h1>Confirme sua identidade</h1>
    <p>Confirme com um método já vinculado à sua conta para continuar de onde parou.</p>
@endsection
@section('content')
    @if(session('error'))
        <p class="campo-auth-notice is-error" role="alert">{{ session('error') }}</p>
    @endif
    <div class="campo-auth-options" role="group" aria-label="Métodos de confirmação">
        @if($hasPasskey)
            <button type="button" class="campo-auth-option is-primary" id="identity-passkey" data-options="{{ route('security.reauth.passkey.options') }}" data-submit="{{ route('security.reauth.passkey.store') }}">
                <span class="campo-auth-option-icon" aria-hidden="true">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7"><circle cx="8" cy="10" r="4"/><path d="m11 13 8 8 2-2-2-2 2-2-2-2-2 2-4-4"/></svg>
                </span>
                <span><strong>Confirmar com passkey</strong><small>Biometria ou PIN do dispositivo</small></span>
            </button>
        @endif
        @if($hasGoogle)
            <a class="campo-auth-option" id="identity-google" href="{{ route('auth.google', ['intent' => 'reauth']) }}" data-options="{{ route('identity.google.native.challenge') }}" data-submit="{{ route('identity.google.native.verify') }}">
                <span class="campo-auth-option-icon" aria-hidden="true">@include('auth._provider-icon', ['provider' => 'google'])</span>
                <span><strong>Confirmar com Google</strong></span>
            </a>
        @endif
        @if($hasYahoo)
            <a class="campo-auth-option" href="{{ route('identity.yahoo') }}">
                <span class="campo-auth-option-icon" aria-hidden="true">@include('auth._provider-icon', ['provider' => 'yahoo'])</span>
                <span><strong>Confirmar com Yahoo</strong></span>
            </a>
        @endif
        @if(!$hasPasskey && !$hasGoogle && !$hasYahoo)
            <p class="campo-auth-notice">Esta conta não tem um método de confirmação vinculado.</p>
        @endif
    </div>
    <p class="campo-auth-notice" role="status" id="identity-status" hidden></p>
    @if($hasPasskey)
        <dialog id="identity-passkey-progress" class="identity-passkey-progress" aria-labelledby="identity-progress-title"
            aria-describedby="identity-progress-message">
            <div class="identity-progress-content">
                <div class="identity-progress-emblem" aria-hidden="true">
                    @include('components.campo-mark')
                </div>
                <h2 id="identity-progress-title">Confirmando com passkey</h2>
                <p id="identity-progress-message" role="status">Preparando a confirmação no seu dispositivo…</p>
                <div class="identity-progress-track" aria-hidden="true"></div>
                <form method="dialog">
                    <button type="submit">Voltar à tela de confirmação</button>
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
    @if($hasPasskey)<link rel="stylesheet" href="{{ asset('assets/identity-passkey-progress.css') }}">@endif
@endpush
@push('scripts')
    @if($hasPasskey || $hasGoogle)<script src="{{ asset('assets/identity-passkey.js') }}?v=3" defer></script>@endif
@endpush
