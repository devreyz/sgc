@extends('layouts.security-public', ['redirectAuthenticatedUsers' => false])

@section('title', 'Carteirinha válida')
@section('brand-description', 'Consulta de carteirinha')

@section('heading')
    <x-campo-verification :valid="true" title="Carteirinha válida" :message="$tenant->name" />
@endsection

@section('content')
    <dl class="campo-verification-details">
        <div>
            <dt>Nome na carteirinha</dt>
            <dd>{{ $memberDisplayName }}</dd>
        </div>
        <div>
            <dt>Matrícula</dt>
            <dd>{{ $memberCode }}</dd>
        </div>
        @if($pendingMonthly !== null)
            <div><dt>Mensalidades pendentes</dt><dd>{{ $pendingMonthly }}</dd></div>
        @endif
    </dl>
    <p style="margin:.9rem 0 0;color:var(--ui-color-text-secondary)">Carteirinha de uso pessoal e intransferível.</p>
@endsection
