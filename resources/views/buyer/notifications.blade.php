@extends('layouts.campo')

@section('title', 'Notificações')
@section('page-title', 'Notificações')
@section('user-role', $organization->short_name ?: $organization->name)

@php
    $routeTenant = request()->route('tenant');
    $tenantSlug = is_object($routeTenant) ? $routeTenant->slug : $routeTenant;
    $bentoNavigation = \App\Support\PortalNavigation::make('buyer', 'notifications', $tenantSlug);
@endphp

@include('buyer._campo')

@section('content')
<main class="buyer-page">
    @if(session('success'))<div class="bp-alert is-success">{{ session('success') }}</div>@endif

    <header class="bp-hero">
        <div class="bp-hero-row">
            <div>
                <span class="bp-eyebrow"><i class="ph-fill ph-bell" aria-hidden="true"></i> Central de avisos</span>
                <h1>Notificações</h1>
                <p>{{ $unreadCount }} não lida(s) nesta organização.</p>
            </div>
            @if($unreadCount > 0)
                <form method="post" action="{{ route('buyer.notifications.read-all', ['tenant' => $tenantSlug]) }}">
                    @csrf
                    <button type="submit" class="bp-btn bp-btn--accent"><i class="ph ph-checks" aria-hidden="true"></i> Marcar todas como lidas</button>
                </form>
            @endif
        </div>
    </header>

    <section class="bp-panel">
        @forelse($notifications as $notification)
            <div class="bp-item" style="{{ !$notification->read_at ? 'border-color:var(--bp-primary);background:var(--bp-card)' : '' }}">
                <div class="min-w-0 flex-1">
                    <strong>{{ data_get($notification->data, 'title', 'Atualização') }}</strong>
                    <small>{{ data_get($notification->data, 'body', '') }}</small>
                    <small style="opacity:.75">{{ $notification->created_at?->format('d/m/Y H:i') }}</small>
                </div>
                <div style="display:flex;gap:.4rem;align-items:center;flex-wrap:wrap">
                    @if(data_get($notification->data, 'url'))
                        <a class="bp-btn" style="min-height:34px;padding:0 10px;font-size:.76rem" href="{{ data_get($notification->data, 'url') }}">Abrir</a>
                    @endif
                    @if(!$notification->read_at)
                        <form method="post" action="{{ route('buyer.notifications.read', ['tenant' => $tenantSlug, 'id' => $notification->id]) }}">
                            @csrf
                            <button type="submit" class="bp-btn bp-btn--primary" style="min-height:34px;padding:0 10px;font-size:.76rem">Ler</button>
                        </form>
                    @endif
                </div>
            </div>
        @empty
            <p style="color:var(--bp-muted);font-size:.88rem">Nenhuma notificação registrada até o momento.</p>
        @endforelse
        {{ $notifications->links('vendor.pagination.bento') }}
    </section>
</main>
@endsection
