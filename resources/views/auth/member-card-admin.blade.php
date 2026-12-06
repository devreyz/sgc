@extends('layouts.campo')
@section('title', 'Carteirinha do sócio')
@section('page-title', 'Carteirinha do sócio')
@push('styles')
<style>
    .card-admin .card-fields { display:grid; gap:.8rem; }
    .card-admin label { display:grid; gap:.25rem; min-width:0; font-size:.875rem; }
    .card-admin label :is(input,select) { width:100%; }
    .card-admin summary { cursor:pointer; font-weight:700; }
    .card-admin .ui-section__body h2 { font-size: 1rem; font-weight: 750; }
    .card-admin .card-photo { width:138px; max-width:100%; aspect-ratio:3/4; border-radius:12px; object-fit:cover; background:var(--ui-color-surface-soft); }
    .card-admin .card-photo-frame { display:grid; place-items:center; }
    @media(min-width:620px){ .card-admin .card-fields { grid-template-columns:repeat(2,minmax(0,1fr)); } }
</style>
@endpush

@section('content')
@php
    $tenant = request()->route('tenant');
    $params = ['tenant' => $tenant->slug, 'associate' => $associate->id];
    $tab = request('tab');
    $tab = in_array($tab, ['edit', 'versions', 'security'], true) ? $tab : 'card';
    $year = now('America/Sao_Paulo')->year;
    $tabs = ['card' => ['Carteira', 'identification-card'], 'edit' => ['Editar', 'pencil-simple'], 'versions' => ['Versões', 'stack'], 'security' => ['Acesso', 'shield-check']];
@endphp
<div class="col-span-full"><div class="ui-page card-admin mx-auto grid w-full max-w-6xl gap-4">
    <x-member-card.header :title="$associate->display_name" :subtitle="'Matrícula '.\App\Services\MemberCardPdf::membershipNumber($associate)">
        <a class="inline-flex min-h-10 items-center gap-2 rounded-xl border border-[var(--sgc-rail-divider)] px-3 text-sm font-semibold text-[var(--sgc-rail-text)] hover:bg-white/10" href="{{ route('member-card.index', $tenant->slug) }}">
            <i class="ph ph-arrow-left" aria-hidden="true"></i> Lista de sócios
        </a>
    </x-member-card.header>

    <nav class="ui-tabs-wrap" aria-label="Carteirinha do sócio">
        <div class="ui-tabs">
            @foreach($tabs as $key => [$label, $icon])
                <a class="ui-tab" @if($key === $tab) aria-current="page" @endif
                    href="{{ route('member-card.admin', $key === 'card' ? $params : [...$params, 'tab' => $key]) }}"><i class="ph ph-{{ $icon }}" aria-hidden="true"></i> {{ $label }}</a>
            @endforeach
        </div>
    </nav>
    @if(session('status'))<p class="ui-section ui-section__body" role="status">{{ session('status') }}</p>@endif
    @if($errors->any())<div class="ui-section ui-section__body" role="alert">@foreach($errors->all() as $error)<p>{{ $error }}</p>@endforeach</div>@endif

    @if($tab === 'card')
        <section class="ui-section ui-section__body grid gap-3">
            <div class="flex items-center gap-2"><span class="ui-icon-box" data-tone="success"><i class="ph-duotone ph-identification-card" aria-hidden="true"></i></span><h2 class="m-0 font-bold">Carteira atual</h2></div>
            @if($activeCredential)
                <p>Ativa desde {{ $activeCredential->created_at->timezone('America/Sao_Paulo')->format('d/m/Y \à\s H:i') }}</p>
                @if($activePdfAvailable)
                    <div class="flex flex-wrap items-center gap-2">
                        <a class="ui-btn ui-btn--primary" data-sgc-pdf target="_blank" rel="noopener" href="{{ route('member-card.issued.pdf', [...$params, 'credential' => $activeCredential->id]) }}"><i class="ph ph-file-pdf" aria-hidden="true"></i> Abrir ou imprimir</a>
                    </div>
                @else
                    <p>PDF indisponível para esta emissão antiga.</p>
                @endif
            @else
                <p>{{ $credentials->total() ? 'Nenhuma carteira ativa.' : 'Nenhuma carteira emitida para este associado.' }}</p>
            @endif
            @unless($activePdfAvailable)
            <details>
                <summary>{{ $activeCredential ? 'Emitir outra carteira' : 'Emitir carteira' }}</summary>
                <form method="post" action="{{ route('member-card.issue', $params) }}" class="mt-3 grid gap-3">
                    @csrf
                    @if($activeCredential)
                        <input type="hidden" name="replace_credential_id" value="{{ $activeCredential->id }}">
                        <p>A carteira antiga continua válida. A nova terá um código próprio.</p>
                    @endif
                    <label>Ano do encarte incluído <input class="ui-input" type="number" name="year" min="2000" max="2099" value="{{ old('year', $year) }}"></label>
                    <div><button class="ui-btn ui-btn--primary">Confirmar emissão</button></div>
                </form>
            </details>
            @endunless
        </section>
        <section class="ui-section ui-section__body">
            @include('member-card._booklet-form', ['bookletUrl' => route('member-card.booklet', $params)])
        </section>
    @elseif($tab === 'edit')
        <section class="ui-section ui-section__body grid gap-3">
            <div class="mb-1 flex flex-wrap items-center justify-between gap-3">
                <h2>Dados impressos</h2>
                <a class="ui-btn ui-btn--soft" data-sgc-pdf target="_blank" rel="noopener" href="{{ route('member-card.preview', $params) }}"><i class="ph ph-eye" aria-hidden="true"></i> Abrir prévia</a>
            </div>
            <p>As alterações entram na próxima impressão. As versões anteriores ficam no histórico.</p>
            <form method="post" action="{{ route('member-card.update', $params) }}" class="grid gap-3">
                @csrf @method('PATCH')
                <div class="card-fields">
                    <label>Matrícula<input class="ui-input" name="member_code" maxlength="50" value="{{ old('member_code', $associate->member_code) }}" placeholder="{{ \App\Services\MemberCardPdf::membershipNumber($associate) }}"></label>
                    <label>Admissão<input class="ui-input" type="date" name="admission_date" value="{{ old('admission_date', $associate->admission_date?->format('Y-m-d')) }}"></label>
                    <label>Nascimento<input class="ui-input" type="date" name="birth_date" value="{{ old('birth_date', $associate->birth_date?->format('Y-m-d')) }}"></label>
                    <label>Endereço<input class="ui-input" name="address" maxlength="255" value="{{ old('address', $associate->address) }}"></label>
                    <label>Bairro ou comunidade<input class="ui-input" name="district" maxlength="255" value="{{ old('district', $associate->district) }}"></label>
                    <label>Município<input class="ui-input" name="city" maxlength="255" value="{{ old('city', $associate->city) }}"></label>
                    <label>UF<input class="ui-input" name="state" maxlength="2" value="{{ old('state', $associate->state) }}"></label>
                    <label>CEP<input class="ui-input" name="zip_code" inputmode="numeric" maxlength="9" value="{{ old('zip_code', $associate->zip_code) }}"></label>
                </div>
                <div><button class="ui-btn ui-btn--primary">Salvar dados</button></div>
            </form>
        </section>
        <section class="ui-section ui-section__body grid gap-3">
            <h2>Fotografia 3 × 4</h2>
            <form method="post" enctype="multipart/form-data" action="{{ route('member-card.photo', $params) }}" data-member-photo class="card-fields">
                @csrf
                <div class="card-photo-frame">
                    @if($photo)<img class="card-photo" data-photo-current src="{{ $photo }}" alt="Foto atual do sócio">@endif
                    <canvas class="card-photo" width="600" height="800" data-photo-canvas @if($photo) hidden @endif></canvas>
                </div>
                <div class="grid gap-3">
                    <label>Escolher foto<input class="ui-input" type="file" accept="image/jpeg,image/png" data-photo-source></label>
                    <label>Zoom<input type="range" min="1" max="3" step=".01" value="1" data-photo-zoom></label>
                    <label>Posição horizontal<input type="range" min="0" max="1" step=".01" value=".5" data-photo-x></label>
                    <label>Posição vertical<input type="range" min="0" max="1" step=".01" value=".5" data-photo-y></label>
                    <div><button type="submit" data-photo-save disabled class="ui-btn ui-btn--soft">Salvar fotografia</button></div>
                    <p data-photo-status role="status"></p>
                </div>
            </form>
        </section>
    @elseif($tab === 'versions')
        <section class="ui-section ui-section__body grid gap-3">
            <h2>Carteiras emitidas</h2>
            @forelse($credentials as $credential)
                <div class="flex flex-wrap items-center justify-between gap-3 border-b pb-3" style="border-color:var(--ui-color-border)">
                    <div>
                        <span class="ui-badge ui-badge--dot" data-tone="{{ $credential->revoked_at ? 'danger' : 'success' }}">{{ $credential->revoked_at ? 'Revogada' : 'Ativa' }}</span>
                        <p>{{ $credential->created_at->timezone('America/Sao_Paulo')->format('d/m/Y · H:i') }}</p>
                    </div>
                    @if(in_array($credential->id, $availablePdfs, true))
                        <a class="ui-btn ui-btn--soft" data-sgc-pdf target="_blank" rel="noopener" href="{{ route('member-card.issued.pdf', [...$params, 'credential' => $credential->id]) }}">
                            <i class="ph ph-file-pdf" aria-hidden="true"></i> {{ $credential->revoked_at ? 'Ver PDF revogado' : 'Abrir ou imprimir' }}
                        </a>
                    @else
                        <p>PDF indisponível</p>
                    @endif
                </div>
            @empty
                <p>Nenhuma carteira emitida para este associado.</p>
            @endforelse
            {{ $credentials->links() }}
        </section>
    @else
        <section class="ui-section ui-section__body grid gap-3">
            <h2>Credenciais e sessões</h2>
            @forelse($credentials as $credential)
                <details class="border-b pb-3" style="border-color:var(--ui-color-border)">
                    <summary>{{ $credential->created_at->timezone('America/Sao_Paulo')->format('d/m/Y · H:i') }} · {{ $credential->revoked_at ? 'Revogada' : 'Ativa' }}</summary>
                    @unless($credential->revoked_at)
                        <form method="post" action="{{ route('member-card.revoke', $params) }}" class="my-3">
                            @csrf
                            <input type="hidden" name="credential_id" value="{{ $credential->id }}">
                            <button class="ui-btn ui-btn--danger">Revogar carteira e sessões</button>
                        </form>
                    @endunless
                    @foreach($credential->sessions as $session)
                        <div class="flex flex-wrap items-center gap-2">
                            <p>Sessão de {{ $session->created_at->timezone('America/Sao_Paulo')->format('d/m/Y H:i') }} · {{ $session->revoked_at || $session->expires_at->isPast() ? 'Encerrada' : 'Ativa' }}</p>
                            @if(!$credential->revoked_at && !$session->revoked_at && $session->expires_at->isFuture())
                                <form method="post" action="{{ route('member-card.revoke', $params) }}">
                                    @csrf
                                    <input type="hidden" name="credential_id" value="{{ $credential->id }}">
                                    <input type="hidden" name="session_id" value="{{ $session->id }}">
                                    <button class="ui-btn ui-btn--soft">Encerrar sessão</button>
                                </form>
                            @endif
                        </div>
                    @endforeach
                </details>
            @empty
                <p>Nenhuma credencial emitida.</p>
            @endforelse
            {{ $credentials->links() }}
        </section>
        <section class="ui-section ui-section__body">
            <h2>Eventos de segurança</h2>
            @forelse($events as $event)
                <p>{{ $event->created_at->timezone('America/Sao_Paulo')->format('d/m/Y H:i') }} · {{ $event->event_type }} · {{ $event->result }}</p>
            @empty
                <p>Nenhum evento registrado.</p>
            @endforelse
        </section>
    @endif
</div></div>
@endsection

@push('scripts')
<script src="{{ asset('assets/member-card-photo.js') }}" defer></script>
@endpush
