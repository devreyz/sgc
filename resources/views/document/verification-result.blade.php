@extends('layouts.security-public', ['redirectAuthenticatedUsers' => false])

@section('title', 'Validação de comprovante')
@section('brand-description', 'Validação de comprovante')

@section('heading')
    <x-campo-verification :valid="$status === 'verified'"
        :title="$status === 'verified' ? 'Documento autêntico' : 'Documento não encontrado'"
        :message="$message" />
@endsection

@section('content')
    @if($verification)
        <dl class="campo-verification-details">
            <div><dt>Modelo do documento</dt><dd>{{ $verification->template->name ?? 'Não especificado' }}</dd></div>
            <div><dt>Data de geração</dt><dd>{{ $verification->generated_at?->format('d/m/Y H:i') ?? 'Não informada' }}</dd></div>
            <div><dt>Gerado por</dt><dd>{{ $verification->generator->name ?? 'Sistema' }}</dd></div>
            <div><dt>Verificações</dt><dd>{{ $verification->verification_count }}</dd></div>
            @if($verification->verified_at)
                <div><dt>Última verificação</dt><dd>{{ $verification->verified_at->format('d/m/Y H:i') }}</dd></div>
            @endif
            <div><dt>Código de verificação</dt><dd><code>{{ $verification->hash }}</code></dd></div>
        </dl>
    @endif
@endsection
