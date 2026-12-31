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
                <p>Acompanhe faturamentos enviados, confirmações de pagamento, conferências e atualizações da organização.</p>
            </div>
            @if($unreadCount > 0)
                <form method="post" action="{{ route('buyer.notifications.read-all', ['tenant' => $tenantSlug]) }}">
                    @csrf
                    <button type="submit" class="bp-btn bp-btn--accent"><i class="ph ph-checks" aria-hidden="true"></i> Marcar todas como lidas</button>
                </form>
            @endif
        </div>
        <div class="bp-hero-kpis">
            <div class="bp-hero-kpi"><span>Não lidas</span><strong>{{ $unreadCount }}</strong></div>
            <div class="bp-hero-kpi"><span>Total registradas</span><strong>{{ $notifications->total() }}</strong></div>
        </div>
    </header>

    <section class="bp-panel">
        @forelse($notifications as $notification)
            <div class="bp-item {{ !$notification->read_at ? 'bp-unread-item' : '' }}">
                <div class="min-w-0 flex-1">
                    <strong>{{ data_get($notification->data, 'title', 'Atualização') }}</strong>
                    <small>{{ data_get($notification->data, 'body', '') }}</small>
                    <small style="opacity:.78">{{ $notification->created_at?->format('d/m/Y H:i') }}</small>
                </div>
                <div style="display:flex;gap:.4rem;align-items:center;flex-wrap:wrap">
                    @if(!$notification->read_at)<span class="bp-badge is-warning">Nova</span>@endif
                    @if(data_get($notification->data, 'url'))
                        <a class="bp-btn bp-btn--sm" href="{{ data_get($notification->data, 'url') }}">Abrir</a>
                    @endif
                    @if(!$notification->read_at)
                        <form method="post" action="{{ route('buyer.notifications.read', ['tenant' => $tenantSlug, 'id' => $notification->id]) }}">
                            @csrf
                            <button type="submit" class="bp-btn bp-btn--primary bp-btn--sm">Ler</button>
                        </form>
                    @endif
                </div>
            </div>
        @empty
            <div class="bp-empty">
                <i class="ph-duotone ph-bell" aria-hidden="true"></i>
                <strong>Nenhuma notificação registrada</strong>
                <span>Quando houver novos faturamentos ou atualizações, você será avisado aqui.</span>
            </div>
        @endforelse
        {{ $notifications->links('vendor.pagination.bento') }}
    </section>
</main>
@endsection
