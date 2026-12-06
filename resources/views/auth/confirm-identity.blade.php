@extends('layouts.security-public', ['redirectAuthenticatedUsers' => false])
@section('title', 'Confirmar identidade')
@section('heading')
    <h1>Confirme sua identidade</h1>
    <p>Seu acesso continua nesta sessão.</p>
@endsection
@section('content')
    <div class="grid gap-3">
        @if(session('error'))<p role="alert">{{ session('error') }}</p>@endif
        @if($hasPasskey)
            <button type="button" class="btn" id="identity-passkey" data-options="{{ route('security.reauth.passkey.options') }}" data-submit="{{ route('security.reauth.passkey.store') }}">Confirmar com passkey</button>
        @endif
        @if($hasGoogle)<a class="btn secondary" id="identity-google" href="{{ route('auth.google', ['intent' => 'reauth']) }}" data-options="{{ route('identity.google.native.challenge') }}" data-submit="{{ route('identity.google.native.verify') }}">Confirmar com Google</a>@endif
        @if($hasYahoo)<a class="btn secondary" href="{{ route('identity.yahoo') }}">Confirmar com Yahoo</a>@endif
        @if(!$hasPasskey && !$hasGoogle && !$hasYahoo)<p>Esta conta não tem um método de confirmação vinculado.</p>@endif
        <p role="status" id="identity-status" hidden></p>
        <form method="post" action="{{ route('logout') }}">@csrf<button type="submit" class="btn secondary">Sair</button></form>
    </div>
@endsection
@push('scripts')
    @if($hasPasskey || $hasGoogle)<script src="{{ asset('assets/identity-passkey.js') }}?v=2" defer></script>@endif
@endpush
