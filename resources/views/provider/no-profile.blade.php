@extends('layouts.campo')

@section('title', 'Perfil Não Encontrado')
@section('page-title', 'Portal do Prestador')
@section('user-role', 'Prestador de Serviço')

@section('content')
<div class="bento-grid provider-portal">
    <div class="bento-card col-span-full">
        <div class="text-center p-12">
            <div class="text-5xl mb-4">⚠️</div>
            <h2 class="text-2xl font-semibold mb-4 text-ui-text">
                Perfil de Prestador Não Encontrado
            </h2>
            <p class="text-ui-muted mb-8">
                Seu usuário tem a função de <strong>Prestador de Serviço</strong>, 
                mas não possui um cadastro de prestador vinculado.
            </p>
            <p class="text-ui-muted mb-8">
                Entre em contato com o administrador do sistema para criar seu perfil de prestador.
            </p>
            
            @if(Auth::user()->hasAnyRole(['super_admin', 'admin', 'financeiro']))
            <div class="mt-8">
                <a href="/admin" class="btn btn-primary">
                    Ir para o Painel Administrativo
                </a>
            </div>
            @endif
        </div>
    </div>
</div>
@endsection
