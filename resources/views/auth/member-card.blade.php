@extends('layouts.security-public', ['redirectAuthenticatedUsers' => false])
@section('title', 'Carteira de associado')
@section('brand-description', 'Identidade associativa')
@push('head')
    <link rel="stylesheet" href="{{ asset('css/campodot.css') }}?v=2">
@endpush
@section('heading')
    @if($validCard)
        <h1>Entrar com carteirinha</h1>
        <p>{{ $organizationName }}</p>
        @if($pendingMonthly !== null)
            <p><strong>{{ $pendingMonthly }}</strong> mensalidades pendentes</p>
        @endif
    @elseif($identifier)
        <x-campo-verification :valid="false" title="Carteirinha não validada" message="Consulte a organização emissora." />
    @else
        <h1>Entrar com carteirinha</h1><p>Acesso de consulta do associado.</p>
    @endif
@endsection
@section('content')
    @if($errors->any())<p class="status show error" role="alert">Não foi possível acessar. Confira a carteirinha e tente mais tarde.</p>@endif
    @if(!$identifier || ($validCard && $optical))
        @include('auth.campodot-scanner')
        @push('scripts')
            <script src="{{ asset('js/campodot-core.js') }}?v=2" defer></script>
            <script src="{{ asset('js/campodot-scanner.js') }}?v=3" defer></script>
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
        @if($identifier)
            <a href="{{ route('member-card.access', ['identifier' => $identifier]) }}">Voltar aos detalhes</a>
        @else
            <a href="{{ route('login') }}">Voltar ao login</a>
        @endif
    </div>
@endsection
