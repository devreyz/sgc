@extends('layouts.campo')

@section('title', 'Notificações')
@section('page-title', 'Notificações')
@section('user-role', $organization->short_name ?: $organization->name)

@php
    $routeTenant = request()->route('tenant');
    $tenantSlug = is_object($routeTenant) ? $routeTenant->slug : $routeTenant;
    $bentoNavigation = \App\Support\PortalNavigation::make('buyer', 'notifications', $tenantSlug);
    $activeFilter = $filter ?? 'all';
    $counts = $filterCounts ?? ['all' => $notifications->total(), 'unread' => $unreadCount, 'billings' => 0, 'requests' => 0];

    $tabs = [
        ['key' => 'all', 'label' => 'Todas', 'icon' => 'bell', 'count' => $counts['all']],
        ['key' => 'unread', 'label' => 'Não lidas', 'icon' => 'bell-ringing', 'count' => $counts['unread']],
        ['key' => 'billings', 'label' => 'Faturamentos', 'icon' => 'receipt', 'count' => $counts['billings']],
        ['key' => 'requests', 'label' => 'Solicitações', 'icon' => 'clipboard-text', 'count' => $counts['requests']],
    ];

    $grouped = $notifications->getCollection()->groupBy(function ($notification): string {
        $date = $notification->created_at;
        if (! $date) {
            return 'Anteriores';
        }
        if ($date->isToday()) {
            return 'Hoje';
        }
        if ($date->isYesterday()) {
            return 'Ontem';
        }

        return 'Anteriores';
    });

    $metaFor = function ($notification): array {
        $hay = mb_strtolower((string) json_encode($notification->data, JSON_UNESCAPED_UNICODE));
        if (preg_match('/fatur|cobran|nota|billing|autoriz/', $hay)) {
            return ['icon' => 'receipt', 'tone' => 'info', 'label' => 'Faturamento'];
        }
        if (preg_match('/pagament|receb|liquidad/', $hay)) {
            return ['icon' => 'wallet', 'tone' => 'success', 'label' => 'Pagamento'];
        }
        if (preg_match('/pedido|solicita|request|limite|confer/', $hay)) {
            return ['icon' => 'clipboard-text', 'tone' => 'emerald', 'label' => 'Solicitação'];
        }

        return ['icon' => 'bell', 'tone' => 'neutral', 'label' => 'Aviso'];
    };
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
        subtitle="Acompanhe faturamentos enviados, notas fiscais, solicitações, confirmações de pagamento e retornos da organização."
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
        <x-campo.stat label="Não lidas" :value="$counts['unread']" icon="bell-ringing" :tone="$counts['unread'] > 0 ? 'warning' : 'success'" />
        <x-campo.stat label="Faturamentos" :value="$counts['billings']" icon="receipt" tone="info" />
        <x-campo.stat label="Solicitações" :value="$counts['requests']" icon="clipboard-text" tone="emerald" />
        <x-campo.stat label="Total" :value="$counts['all']" icon="bell" tone="neutral" />
    </x-campo.stat-strip>

    <div class="bp-tabs" role="tablist" aria-label="Filtrar notificações">
        @foreach($tabs as $tab)
            <a
                class="bp-tab {{ $activeFilter === $tab['key'] ? 'is-active' : '' }}"
                role="tab"
                aria-selected="{{ $activeFilter === $tab['key'] ? 'true' : 'false' }}"
                href="{{ route('buyer.notifications.index', ['tenant' => $tenantSlug, 'filter' => $tab['key'] === 'all' ? null : $tab['key']]) }}"
            >
                <i class="ph-duotone ph-{{ $tab['icon'] }}" aria-hidden="true"></i>
                <span>{{ $tab['label'] }}</span>
                <span class="bp-tab-count">{{ $tab['count'] }}</span>
            </a>
        @endforeach
    </div>

    <x-campo.card title="Central de avisos" icon="tray" tone="emerald">
        @if($grouped->isNotEmpty())
            <div style="display:grid;gap:1rem">
                @foreach($grouped as $dayLabel => $items)
                    <section style="display:grid;gap:.55rem">
                        <h3 style="font-size:.74rem;font-weight:800;letter-spacing:.06em;text-transform:uppercase;color:var(--cx-muted);padding-inline:.2rem">
                            {{ $dayLabel }} ({{ $items->count() }})
                        </h3>
                        <div class="cx-list">
                            @foreach($items as $notification)
                                @php
                                    $info = $metaFor($notification);
                                    $isUnread = !$notification->read_at;
                                    $relTime = $notification->created_at?->diffForHumans();
                                    $fullTime = $notification->created_at?->format('d/m/Y H:i');
                                    $body = trim((string) data_get($notification->data, 'body', ''));
                                @endphp
                                <article class="cx-row {{ $isUnread ? 'is-unread' : '' }}" style="flex-wrap:wrap;align-items:flex-start">
                                    <span class="cx-row-icon cx-tone-{{ $isUnread ? 'warning' : $info['tone'] }}" aria-hidden="true">
                                        <i class="ph-duotone ph-{{ $info['icon'] }}"></i>
                                    </span>
                                    <div class="cx-row-copy" style="flex:1 1 220px">
                                        <div style="display:flex;flex-wrap:wrap;align-items:center;gap:.35rem">
                                            <strong>{{ data_get($notification->data, 'title', 'Atualização') }}</strong>
                                            @if($isUnread)
                                                <x-campo.pill tone="warning" dot>Nova</x-campo.pill>
                                            @endif
                                            <x-campo.pill :tone="$info['tone']">{{ $info['label'] }}</x-campo.pill>
                                        </div>
                                        @if($body !== '')
                                            <small style="color:var(--cx-text)">{{ $body }}</small>
                                        @endif
                                        <small title="{{ $fullTime }}">{{ $relTime }} · {{ $fullTime }}</small>
                                    </div>
                                    <div class="cx-row-aside" style="flex-wrap:wrap">
                                        @if(data_get($notification->data, 'url'))
                                            <a class="cx-btn cx-btn--sm" href="{{ data_get($notification->data, 'url') }}">
                                                <i class="ph ph-arrow-square-out" aria-hidden="true"></i> Abrir
                                            </a>
                                        @endif
                                        @if($isUnread)
                                            <form method="post" action="{{ route('buyer.notifications.read', ['tenant' => $tenantSlug, 'id' => $notification->id]) }}">
                                                @csrf
                                                <button type="submit" class="cx-btn cx-btn--primary cx-btn--sm">
                                                    <i class="ph ph-check" aria-hidden="true"></i> Marcar lida
                                                </button>
                                            </form>
                                        @endif
                                    </div>
                                </article>
                            @endforeach
                        </div>
                    </section>
                @endforeach
            </div>
        @else
            <x-campo.empty
                icon="bell"
                title="Nenhuma notificação neste filtro"
                text="Quando houver novos faturamentos, notas ou atualizações, você será avisado aqui."
            />
        @endif

        {{ $notifications->links('vendor.pagination.bento') }}
    </x-campo.card>
</main>
@endsection
