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
            <p role="status" id="identity-status" hidden></p>
        @endif
        @if($hasGoogle)<a class="btn secondary" href="{{ route('auth.google', ['intent' => 'reauth']) }}">Confirmar com Google</a>@endif
        @if($hasYahoo)<a class="btn secondary" href="{{ route('identity.yahoo') }}">Confirmar com Yahoo</a>@endif
        @if(!$hasPasskey && !$hasGoogle && !$hasYahoo)<p>Esta conta não tem um método de confirmação vinculado.</p>@endif
        <form method="post" action="{{ route('logout') }}">@csrf<button type="submit" class="btn secondary">Sair</button></form>
    </div>
@endsection
@push('scripts')
    @if($hasPasskey)<script src="{{ asset('assets/identity-passkey.js') }}" defer></script>@endif
@endpush
