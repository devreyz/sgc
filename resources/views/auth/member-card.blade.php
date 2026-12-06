@extends('layouts.security-public', ['redirectAuthenticatedUsers' => false, 'campoAuthFlow' => 'scanner'])
@section('title', 'Carteira de associado')
@section('brand-description', 'Identidade associativa')
@push('head')
    <link rel="stylesheet" href="{{ asset('css/campodot.css') }}?v=2">
@endpush
@section('heading')
    @if($validCard)
        <h1>Entrar com carteirinha</h1>
        <p class="campo-auth-org">{{ $organizationName }}</p>
        @if($pendingMonthly !== null)
            <p><strong>{{ $pendingMonthly }}</strong> {{ $pendingMonthly === 1 ? 'mensalidade pendente' : 'mensalidades pendentes' }}</p>
        @endif
    @elseif($identifier)
        <x-campo-verification :valid="false" title="Carteirinha não validada" message="Consulte a organização emissora." />
    @else
        <h1>Entrar com carteirinha</h1>
        <p>Use sua carteirinha para consultar o portal do associado.</p>
    @endif
    @if(!$identifier || ($validCard && $optical))
        <ol class="campo-auth-steps" aria-label="Etapas da leitura">
            <li @if(!$identifier) aria-current="step" @endif><span>1</span> QR do verso</li>
            <li @if($identifier) aria-current="step" @endif><span>2</span> Frente do cartão</li>
        </ol>
    @endif
@endsection
@section('content')
    @error('access')
        <p class="campo-auth-notice is-error" role="alert">{{ $message }}</p>
    @enderror
    @if(!$identifier || ($validCard && $optical))
        @include('auth.campodot-scanner')
        @push('scripts')
            <script src="{{ asset('js/campodot-core.js') }}?v=2" defer></script>
            <script src="{{ asset('js/campodot-scanner.js') }}?v=3" defer></script>
        @endpush
    @elseif($validCard && config('campodot.legacy_login', false))
        {{-- Compatibility only for cards already issued with eight numeric digits. --}}
        <form method="post" action="{{ route('member-card.login') }}" class="campo-auth-options">
            @csrf
            <input type="hidden" name="identifier" value="{{ $identifier }}">
            <label>Código da carteirinha anterior<input name="code" type="password" inputmode="numeric" pattern="[0-9]{8}" maxlength="8" required autocomplete="off"></label>
            <button class="campo-button campo-button--accent" type="submit">Entrar no portal</button>
        </form>
        <p class="mt-3 text-sm">Peça uma nova via para acessar pela câmera.</p>
    @elseif($validCard)
        <p class="campo-auth-notice">Para acessar pela câmera, solicite à organização uma via com o marcador de acesso. Você também pode usar sua conta no SGC.</p>
    @else
        <a class="campo-button campo-button--accent" href="{{ route('member-card.access') }}">Ler outra carteirinha</a>
    @endif
    <nav class="campo-auth-actions" aria-label="Opções de acesso">
        @if($validCard)
            <a href="{{ route('member-card.access', ['identifier' => $identifier]) }}">Voltar aos detalhes</a>
        @endif
        <a href="{{ route('login') }}">Voltar ao login</a>
    </nav>
@endsection
