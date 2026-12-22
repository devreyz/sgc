@extends('layouts.security-public', ['redirectAuthenticatedUsers' => false, 'campoAuthFlow' => 'mcp-oauth'])
@section('title', 'Autorização MCP inválida')
@section('brand-description', 'Integração MCP · OAuth 2.1')
@section('heading')
    <h1>Não foi possível autorizar</h1>
    <p>Verifique o aplicativo de IA que iniciou esta conexão.</p>
@endsection
@section('content')
    <p class="campo-auth-notice is-error" role="alert">{{ $message }}</p>
    <div class="campo-auth-actions">
        <a href="{{ route('home') }}">Voltar ao Sinorb</a>
    </div>
@endsection
