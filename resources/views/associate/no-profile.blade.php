@extends('layouts.campo')

@section('title', 'Vincular perfil de associado')
@section('page-title', 'Portal do associado')
@section('user-role', 'Associado')

@include('associate._campo')

@section('content')
<main class="member-page member-page--narrow ui-page">
    @include('associate._heading', ['headingTitle' => 'Vincule seu perfil de associado', 'headingIcon' => 'ph-user-circle-minus', 'headingDescription' => 'O cadastro precisa estar ligado à sua conta nesta organização.'])
    <section class="member-panel">
        <span class="member-chip pending"><i class="ph ph-clock" aria-hidden="true"></i> Aguardando vínculo</span>
        <p>Peça a um administrador da organização para vincular sua conta ao cadastro de associado. Depois, acesse o portal novamente.</p>
        <div class="member-actions">
            <a class="member-button" href="{{ route('home') }}"><i class="ph ph-house" aria-hidden="true"></i> Voltar ao início</a>
            @if($user->hasAnyRole(['super_admin', 'admin', 'financeiro']))
                <a class="member-button member-button--quiet" href="{{ url('/admin') }}">Painel administrativo</a>
            @endif
        </div>
    </section>
</main>
@endsection
