@extends('layouts.security-public')
@php($redirectAuthenticatedUsers = false)
@section('title', 'Carteirinha e acesso')
@section('content')
@php($params = ['tenant' => request()->route('tenant')->slug, 'associate' => $associate->id])
<main class="mx-auto grid w-full max-w-2xl gap-5 rounded-2xl bg-white p-5 text-green-950">
    <h1 class="text-xl font-bold">Carteirinha de {{ $associate->display_name }}</h1>
    <p class="text-sm">A emissão baixa um PDF com a credencial. Uma nova via revoga o acesso e as sessões anteriores. O marcador CampoDot fica na frente da carteirinha, e o QR Code fica no verso.</p>
    <form method="post" data-sgc-pdf-form="Carteirinha do membro" data-sgc-pdf-browser target="_blank" action="{{ route('member-card.issue', [...$params, 'preview' => 1]) }}" class="grid gap-3">@csrf
        <label class="text-sm">Ano do encarte de mensalidades <input type="number" name="year" min="2000" max="2099" value="{{ now('America/Sao_Paulo')->year }}" class="ml-2 w-28 rounded-lg border border-green-900/20 p-2"></label>
        <button class="rounded-xl bg-[#173c2e] p-3 text-white">Emitir carteirinha ou segunda via</button>
    </form>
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
    @foreach($credentials as $credential)
        <section class="grid gap-2 border-t border-green-900/20 pt-3">
            <h2 class="font-bold">Emitida em {{ $credential->created_at->format('d/m/Y H:i') }} · {{ $credential->revoked_at ? 'Revogada' : 'Ativa' }}</h2>
            @unless($credential->revoked_at)
                <form method="post" action="{{ route('member-card.revoke', $params) }}">@csrf<input type="hidden" name="credential_id" value="{{ $credential->id }}"><button class="rounded-lg border border-red-800 p-2 text-red-800">Revogar credencial e sessões</button></form>
            @endunless
            @foreach($credential->sessions as $session)
                <div class="flex flex-wrap items-center justify-between gap-2 text-sm"><span>Sessão de {{ $session->created_at->format('d/m/Y H:i') }} · {{ $session->revoked_at || $session->expires_at->isPast() ? 'Encerrada' : 'Ativa' }}</span>
                    @if(!$session->revoked_at && $session->expires_at->isFuture())<form method="post" action="{{ route('member-card.revoke', $params) }}">@csrf<input type="hidden" name="credential_id" value="{{ $credential->id }}"><input type="hidden" name="session_id" value="{{ $session->id }}"><button class="underline">Encerrar sessão</button></form>@endif
                </div>
            @endforeach
        </section>
    @endforeach
    <h2 class="font-bold">Eventos de segurança</h2>
    @foreach($events as $event)<p class="text-sm">{{ $event->created_at->format('d/m/Y H:i') }} · {{ $event->event_type }} · {{ $event->result }}</p>@endforeach
</main>
<script src="{{ asset('assets/member-card-photo.js') }}" defer></script>
@endsection
