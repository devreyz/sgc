@extends('layouts.security-public', ['redirectAuthenticatedUsers' => false])

@section('title', 'Carteirinha válida')
@section('brand-description', 'Consulta de carteirinha')

@section('heading')
    <h1>Carteirinha válida</h1>
    <p>{{ $tenant->name }}</p>
@endsection

@section('content')
    <dl style="display:grid;gap:.7rem;margin:0">
        <div style="padding:.75rem;border-radius:.65rem;background:var(--ui-color-surface-soft)">
            <dt style="font-size:.82rem;color:var(--ui-color-text-secondary)">Nome na carteirinha</dt>
            <dd style="margin:0;font-weight:700">{{ $memberDisplayName }}</dd>
        </div>
        <div style="padding:.75rem;border-radius:.65rem;background:var(--ui-color-surface-soft)">
            <dt style="font-size:.82rem;color:var(--ui-color-text-secondary)">Matrícula</dt>
            <dd style="margin:0;font-weight:700">{{ $memberCode }}</dd>
        </div>
    </dl>
    <p style="margin:.9rem 0 0;color:var(--ui-color-text-secondary)">Carteirinha de uso pessoal e intransferível.</p>
@endsection
