@extends('layouts.security-public', ['redirectAuthenticatedUsers' => false])
@section('title', 'Carteira de associado')
@section('brand-description', 'Identidade associativa')
@push('head')
    <link rel="stylesheet" href="{{ asset('css/campodot.css') }}">
@endpush
@section('heading')
    @if($validCard)
        <x-campo-verification :valid="true" title="Carteirinha válida" :message="$organizationName" />
    @elseif($identifier)
        <x-campo-verification :valid="false" title="Carteirinha não validada" message="Consulte a organização emissora." />
    @else
        <h1>Entrar com carteirinha</h1><p>Acesso de consulta do associado.</p>
    @endif
@endsection
@section('content')
    @if($errors->any())<p class="status show error" role="alert">Não foi possível acessar. Confira a carteirinha e tente mais tarde.</p>@endif
    @if($validCard)
        <dl class="campo-verification-details mb-4">
            <div><dt>Nome na carteirinha</dt><dd>{{ $memberDisplayName }}</dd></div>
            <div><dt>Matrícula</dt><dd>{{ $memberCode }}</dd></div>
        </dl>
    @endif
    @if(!$identifier || ($validCard && $optical))
        @include('auth.campodot-scanner')
        @push('scripts')
            <script src="{{ asset('js/campodot-core.js') }}" defer></script>
            <script src="{{ asset('js/campodot-scanner.js') }}" defer></script>
        @endpush
    @elseif($validCard && config('campodot.legacy_login', false))
        {{-- Compatibility only for cards already issued with eight numeric digits. --}}
        <form method="post" action="{{ route('member-card.login') }}" class="grid gap-3">
            @csrf
            <input type="hidden" name="identifier" value="{{ $identifier }}">
            <label>Código da carteirinha anterior<input name="code" type="password" inputmode="numeric" pattern="[0-9]{8}" maxlength="8" required autocomplete="off"></label>
            <button class="btn" type="submit">Entrar no portal</button>
        </form>
        <p class="mt-3 text-sm">Peça uma nova via para acessar pela câmera.</p>
    @elseif($validCard)
        <p class="rounded-xl border p-3 text-sm">Esta carteirinha é válida, mas não contém o novo marcador de acesso. Solicite uma nova via à organização ou entre com autenticação forte.</p>
    @endif
    <p class="mt-4 text-xs leading-relaxed">A carteirinha permite apenas consultas pessoais. Guarde-a com cuidado. Em caso de perda ou compartilhamento, solicite a revogação à organização.</p>
    <div class="mt-4 grid gap-2">
        @if($identifier)<a href="{{ route('member-card.access') }}">Usar outra carteirinha</a>@endif
        <a href="{{ route('login') }}">Entrar com Google, Yahoo ou Passkey</a>
    </div>
@endsection
