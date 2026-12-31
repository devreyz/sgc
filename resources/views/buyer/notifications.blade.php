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
<main class="cx-page buyer-page">
    @if(session('success'))
        <div class="cx-alert cx-tone-success" role="status"><i class="ph-duotone ph-check-circle" aria-hidden="true"></i> {{ session('success') }}</div>
    @endif

    <x-campo.hero
        eyebrow="Central de avisos"
        eyebrow-icon="bell-ringing"
        title="Notificações"
        subtitle="Acompanhe faturamentos enviados, confirmações de pagamento, conferências e atualizações da organização."
    >
        @if($unreadCount > 0)
            <x-slot:actions>
                <form method="post" action="{{ route('buyer.notifications.read-all', ['tenant' => $tenantSlug]) }}">
                    @csrf
                    <button type="submit" class="cx-hero-pill cx-hero-pill--accent">
                        <i class="ph ph-checks" aria-hidden="true"></i>
                        <span>Marcar todas como lidas</span>
                    </button>
                </form>
            </x-slot:actions>
        @endif
    </x-campo.hero>

    <x-campo.stat-strip>
        <x-campo.stat label="Não lidas" :value="$unreadCount" icon="bell-ringing" :tone="$unreadCount > 0 ? 'warning' : 'success'" />
        <x-campo.stat label="Total registradas" :value="$notifications->total()" icon="bell" tone="info" />
    </x-campo.stat-strip>

    <x-campo.card title="Histórico de notificações" icon="tray" tone="emerald">
        <div class="cx-list">
            @forelse($notifications as $notification)
                <x-campo.row
                    icon="bell"
                    :tone="!$notification->read_at ? 'warning' : 'neutral'"
                    :unread="!$notification->read_at"
                    :title="data_get($notification->data, 'title', 'Atualização')"
                    :meta="trim(data_get($notification->data, 'body', '').' · '.$notification->created_at?->format('d/m/Y H:i'), ' ·')"
                >
                    @if(!$notification->read_at)
                        <x-campo.pill tone="warning" dot>Nova</x-campo.pill>
                    @endif
                    @if(data_get($notification->data, 'url'))
                        <a class="cx-btn cx-btn--sm" href="{{ data_get($notification->data, 'url') }}">Abrir</a>
                    @endif
                    @if(!$notification->read_at)
                        <form method="post" action="{{ route('buyer.notifications.read', ['tenant' => $tenantSlug, 'id' => $notification->id]) }}">
                            @csrf
                            <button type="submit" class="cx-btn cx-btn--primary cx-btn--sm">Ler</button>
                        </form>
                    @endif
                </x-campo.row>
            @empty
                <x-campo.empty icon="bell" title="Nenhuma notificação registrada" text="Quando houver novos faturamentos ou atualizações, você será avisado aqui." />
            @endforelse
        </div>
        {{ $notifications->links('vendor.pagination.bento') }}
    </x-campo.card>
</main>
@endsection
