@extends('layouts.security-public', ['redirectAuthenticatedUsers' => false])

@section('title', 'Carteirinha não validada')
@section('brand-description', 'Consulta de carteirinha')

@section('heading')
    <h1>Carteirinha não validada</h1>
    <p>{{ $message }}</p>
@endsection

@section('content')
    <p style="margin:0;color:var(--ui-color-text-secondary)">Em caso de dúvida, fale com a organização que emitiu a carteirinha.</p>
@endsection
