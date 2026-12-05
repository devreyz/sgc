@extends('layouts.campo')
@section('title', 'Minha carteirinha')
@section('page-title', 'Minha carteirinha')
@include('associate._campo')
@section('content')
<div class="member-page member-page--narrow">
    @include('associate._heading', ['headingTitle' => 'Minha carteirinha', 'headingIcon' => 'ph-identification-card'])
    <div class="member-panel">
        @if($available)
            <a class="member-button" data-sgc-pdf target="_blank" rel="noopener" href="{{ route('wallet.credential.pdf', ['tenant' => $tenant->slug]) }}">Abrir ou imprimir minha carteirinha</a>
        @else
            <p>Nenhuma carteira ativa com PDF disponível. Solicite a emissão à sua organização.</p>
        @endif
    </div>
</div>
@endsection
