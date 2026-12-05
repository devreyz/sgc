@extends('layouts.security-public', ['redirectAuthenticatedUsers' => false])
@section('title', 'Carteirinha e acesso')
@section('heading')
    <h1 class="text-xl font-bold">Carteirinha de {{ $associate->display_name }}</h1>
@endsection
@section('content')
@php
    $params = ['tenant' => request()->route('tenant')->slug, 'associate' => $associate->id];
@endphp
<div class="grid gap-5">
    @if(session('status'))<p role="status" class="text-sm">{{ session('status') }}</p>@endif
    @error('replace_credential_id')<p role="alert" class="text-sm">{{ $message }}</p>@enderror
    @error('year')<p role="alert" class="text-sm">{{ $message }}</p>@enderror

    <section class="grid gap-3" aria-labelledby="issued-cards">
        <h2 id="issued-cards" class="font-bold">Carteiras emitidas</h2>
        @forelse($credentials as $credential)
            <div class="grid gap-2 border-t pt-3" style="border-color:var(--security-border)">
                <div class="flex flex-wrap items-center justify-between gap-2">
                    <p class="text-sm"><strong>{{ $credential->revoked_at ? 'Revogada' : 'Ativa' }}</strong> · {{ $credential->created_at->format('d/m/Y H:i') }}</p>
                    @if(in_array($credential->id, $availablePdfs, true))
                        <a class="{{ $credential->revoked_at ? 'btn secondary' : 'btn' }}" data-sgc-pdf data-sgc-pdf-browser target="_blank" rel="noopener"
                            href="{{ route('member-card.issued.pdf', [...$params, 'credential' => $credential->id]) }}">
                            {{ $credential->revoked_at ? 'Ver PDF revogado' : 'Abrir ou imprimir' }}
                        </a>
                    @else
                        <span class="text-sm" style="color:var(--security-text-muted)">PDF indisponível</span>
                    @endif
                </div>
                @if(!$credential->revoked_at || $credential->sessions->isNotEmpty())
                    <details>
                        <summary class="text-sm">Gerenciar acesso</summary>
                        @unless($credential->revoked_at)
                            <form method="post" action="{{ route('member-card.revoke', $params) }}" class="mt-2">
                                @csrf
                                <input type="hidden" name="credential_id" value="{{ $credential->id }}">
                                <button class="btn secondary">Revogar credencial e sessões</button>
                            </form>
                        @endunless
                        @foreach($credential->sessions as $session)
                            <div class="flex flex-wrap items-center justify-between gap-2 text-sm">
                                <span>Sessão de {{ $session->created_at->format('d/m/Y H:i') }} · {{ $session->revoked_at || $session->expires_at->isPast() ? 'Encerrada' : 'Ativa' }}</span>
                                @if(!$credential->revoked_at && !$session->revoked_at && $session->expires_at->isFuture())
                                    <form method="post" action="{{ route('member-card.revoke', $params) }}">@csrf<input type="hidden" name="credential_id" value="{{ $credential->id }}"><input type="hidden" name="session_id" value="{{ $session->id }}"><button class="underline">Encerrar sessão</button></form>
                                @endif
                            </div>
                        @endforeach
                    </details>
                @endif
            </div>
        @empty
            <p class="text-sm">Nenhuma carteira emitida para este associado.</p>
        @endforelse
        {{ $credentials->links() }}
    </section>

    <details class="rounded-xl border p-3" style="border-color:var(--security-border)">
        <summary class="font-bold">{{ $activeCredential ? 'Emitir segunda via' : 'Emitir carteira' }}</summary>
        <form method="post" action="{{ route('member-card.issue', $params) }}" class="mt-3 grid gap-3">
            @csrf
            @if($activeCredential)
                <input type="hidden" name="replace_credential_id" value="{{ $activeCredential->id }}">
                <p class="text-sm">Ao confirmar, a carteira ativa e as sessões abertas com ela serão revogadas.</p>
            @endif
            <label class="text-sm">Ano do encarte de mensalidades <input type="number" name="year" min="2000" max="2099" value="{{ now('America/Sao_Paulo')->year }}" class="ml-2 w-28 rounded-lg border p-2"></label>
            <button class="btn">{{ $activeCredential ? 'Confirmar segunda via' : 'Confirmar emissão' }}</button>
        </form>
    </details>

    <form method="post" enctype="multipart/form-data" action="{{ route('member-card.photo', $params) }}" data-member-photo class="grid gap-3">
        @csrf
        <h2 class="font-bold">Fotografia 3 × 4</h2>
        <label>Escolha a foto<input type="file" accept="image/jpeg,image/png" data-photo-source></label>
        <canvas width="600" height="800" data-photo-canvas style="width:180px;max-width:100%;aspect-ratio:3/4;background:#eef1e8"></canvas>
        <label>Zoom<input type="range" min="1" max="3" step="0.01" value="1" data-photo-zoom></label>
        <label>Posição horizontal<input type="range" min="0" max="1" step="0.01" value="0.5" data-photo-x></label>
        <label>Posição vertical<input type="range" min="0" max="1" step="0.01" value="0.5" data-photo-y></label>
        <button type="submit" data-photo-save disabled class="rounded-lg border border-green-900/20 p-3">Salvar enquadramento</button>
        <p data-photo-status role="status"></p>
        @error('photo')<p role="alert">{{ $message }}</p>@enderror
    </form>
    <h2 class="font-bold">Eventos de segurança</h2>
    @foreach($events as $event)<p class="text-sm">{{ $event->created_at->format('d/m/Y H:i') }} · {{ $event->event_type }} · {{ $event->result }}</p>@endforeach
</div>
<script src="{{ asset('assets/member-card-photo.js') }}" defer></script>
@endsection
