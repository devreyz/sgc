@extends('layouts.campo')

@section('title', 'Início')

@php
    $currentTenant = $currentTenant ?? null;
    $displayName = $currentTenant
        ? ($user->getTenantName($currentTenant->id) ?: $user->name)
        : $user->name;
    $firstName = \Illuminate\Support\Str::of($displayName ?: 'Membro')->trim()->before(' ');
    $hasSuperAdmin = $user->isSuperAdmin();
    $isSystemContext = $hasSuperAdmin && ! $currentTenant;
    $portalIcons = [
        'shield' => 'ph-shield-check', 'crown' => 'ph-crown-simple', 'currency' => 'ph-wallet',
        'briefcase' => 'ph-briefcase', 'calculator' => 'ph-calculator', 'folder-open' => 'ph-folder-open',
        'file-text' => 'ph-file-text', 'users' => 'ph-users-three', 'package' => 'ph-package',
        'eye' => 'ph-eye', 'monitor' => 'ph-monitor', 'building' => 'ph-buildings',
    ];
    $portals = collect($roles ?? []);
    if ($hasSuperAdmin) {
        $portals->push(['name' => 'Super Admin', 'description' => 'Organizações e gestão global do SGC', 'icon' => 'crown', 'url' => url('super-admin')]);
    }
    $portals = $portals->unique('url')->values();
    $tenantSlug = $currentTenant?->slug;
    $unread = (int) ($unreadNotifications ?? 0);
    $latest = collect($recentNotifications ?? []);
    $tenantSettings = data_get($currentTenant, 'settings', []);
    if (is_string($tenantSettings)) {
        $tenantSettings = json_decode($tenantSettings, true) ?: [];
    }

    $tenantValue = static function (array $paths) use ($currentTenant, $tenantSettings) {
        foreach ($paths as $path) {
            $value = data_get($currentTenant, $path);
            $value ??= data_get($tenantSettings, $path);

            if (filled($value)) {
                return is_string($value) ? trim($value) : $value;
            }
        }

        return null;
    };

    $normalizeWebUrl = static function (?string $value): ?string {
        if (blank($value)) return null;

        $value = trim($value);
        return \Illuminate\Support\Str::startsWith($value, ['http://', 'https://'])
            ? $value
            : 'https://' . ltrim($value, '/');
    };

    $resolveNamedRoute = static function (array $names, array $parameters = []): ?string {
        foreach ($names as $name) {
            if (! \Illuminate\Support\Facades\Route::has($name)) continue;

            try {
                return route($name, $parameters);
            } catch (\Throwable) {
                continue;
            }
        }

        return null;
    };

    $tenantDescription = $tenantValue([
        'description',
        'about',
        'hub.description',
        'institutional.description',
    ]);

    $tenantDocument = $tenantValue(['cnpj', 'document', 'tax_id']);
    $tenantCity = $tenantValue(['city', 'address.city', 'contact.city']);
    $tenantState = $tenantValue(['state', 'address.state', 'contact.state']);
    $tenantLocation = collect([$tenantCity, $tenantState])->filter()->implode(' · ');
    $tenantEmail = $tenantValue(['contact_email', 'email', 'contact.email']);
    $tenantPhone = $tenantValue(['phone', 'telephone', 'contact.phone']);
    $tenantWhatsapp = $tenantValue(['whatsapp', 'contact.whatsapp']);
    $tenantWebsite = $normalizeWebUrl($tenantValue(['website', 'site', 'social.website']));

    $phoneDigits = preg_replace('/\D+/', '', (string) $tenantPhone);
    $whatsappDigits = preg_replace('/\D+/', '', (string) $tenantWhatsapp);
    if ($whatsappDigits && ! str_starts_with($whatsappDigits, '55')) {
        $whatsappDigits = '55' . $whatsappDigits;
    }

    $tenantPhoneUrl = $phoneDigits ? 'tel:+' . $phoneDigits : null;
    $tenantWhatsappUrl = $whatsappDigits ? 'https://wa.me/' . $whatsappDigits : null;
    $tenantEmailUrl = $tenantEmail ? 'mailto:' . $tenantEmail : null;

    $socialCandidates = [
        ['Instagram', 'ph-instagram-logo', $tenantValue(['instagram', 'social.instagram', 'socials.instagram']), 'https://instagram.com/'],
        ['Facebook', 'ph-facebook-logo', $tenantValue(['facebook', 'social.facebook', 'socials.facebook']), 'https://facebook.com/'],
        ['YouTube', 'ph-youtube-logo', $tenantValue(['youtube', 'social.youtube', 'socials.youtube']), 'https://youtube.com/'],
        ['LinkedIn', 'ph-linkedin-logo', $tenantValue(['linkedin', 'social.linkedin', 'socials.linkedin']), 'https://linkedin.com/'],
    ];

    $tenantSocials = collect($socialCandidates)
        ->map(static function (array $social): ?array {
            [$label, $icon, $value, $baseUrl] = $social;
            if (blank($value)) return null;

            $value = trim((string) $value);
            $url = \Illuminate\Support\Str::startsWith($value, ['http://', 'https://'])
                ? $value
                : $baseUrl . ltrim($value, '@/');

            return compact('label', 'icon', 'url');
        })
        ->filter()
        ->values();

    $tenantRouteParameters = $tenantSlug ? ['tenant' => $tenantSlug] : [];
    $minutesUrl = $resolveNamedRoute([
        'minutes.index',
        'secretary.minutes.index',
        'secretariat.minutes.index',
        'documents.minutes.index',
        'atas.index',
    ], $tenantRouteParameters);
    $documentsUrl = $resolveNamedRoute([
        'documents.index',
        'secretary.documents.index',
        'secretariat.documents.index',
        'tenant.documents.index',
    ], $tenantRouteParameters);
    $eventsUrl = $resolveNamedRoute([
        'events.index',
        'calendar.index',
        'tenant.events.index',
    ], $tenantRouteParameters);

    $normalizeResourceUrl = static function ($value): ?string {
        if (blank($value)) return null;

        $value = trim((string) $value);
        if (
            \Illuminate\Support\Str::startsWith(
                $value,
                ['http://', 'https://', 'mailto:', 'tel:']
            )
        ) {
            return $value;
        }

        return \Illuminate\Support\Str::startsWith($value, '/')
            ? url($value)
            : url('/' . ltrim($value, '/'));
    };

    $minutesUrl ??= $normalizeResourceUrl(
        $tenantValue(['hub.links.minutes', 'links.minutes', 'links.atas'])
    );
    $documentsUrl ??= $normalizeResourceUrl(
        $tenantValue(['hub.links.documents', 'links.documents'])
    );
    $eventsUrl ??= $normalizeResourceUrl(
        $tenantValue(['hub.links.events', 'links.events', 'links.calendar'])
    );
    $notificationsUrl = $tenantSlug
        ? $resolveNamedRoute(['notifications.index'], $tenantRouteParameters)
        : null;
    $securityUrl = $resolveNamedRoute(['security.index']);
    $profileUrl = $tenantSlug ? url('/' . $tenantSlug . '/profile') : null;
    $walletUrl = $tenantSlug ? url('/' . $tenantSlug . '/wallet') : null;

    $quickLinks = $portals->pluck('shortcut')->filter();
    $hubResources = $quickLinks->concat([
        ['label' => 'Atas e reuniões', 'description' => 'Decisões e registros oficiais', 'icon' => 'ph-notebook', 'tone' => 'violet', 'url' => $minutesUrl],
        ['label' => 'Documentos', 'description' => 'Arquivos da organização', 'icon' => 'ph-folder-open', 'tone' => 'blue', 'url' => $documentsUrl],
        ['label' => 'Agenda e eventos', 'description' => 'Compromissos e atividades', 'icon' => 'ph-calendar-dots', 'tone' => 'amber', 'url' => $eventsUrl],
        ['label' => 'Notificações', 'description' => 'Avisos e atualizações', 'icon' => 'ph-bell-ringing', 'tone' => 'sky', 'url' => $notificationsUrl],
        ['label' => 'Meu perfil', 'description' => 'Dados pessoais e acesso', 'icon' => 'ph-user-circle', 'tone' => 'green', 'url' => $profileUrl],
        ['label' => 'Segurança', 'description' => 'Passkeys e conta Google', 'icon' => 'ph-key', 'tone' => 'slate', 'url' => $securityUrl],
        ['label' => 'Minha carteira', 'description' => 'Carteirinha e extrato', 'icon' => 'ph-wallet', 'tone' => 'amber', 'url' => $walletUrl],
    ])->filter(fn (array $resource) => filled($resource['url']))->unique('url')->values();

    $configuredNews = data_get($tenantSettings, 'hub.news')
        ?? data_get($tenantSettings, 'hub_news')
        ?? data_get($tenantSettings, 'news')
        ?? [];

    if (is_string($configuredNews)) {
        $configuredNews = json_decode($configuredNews, true) ?: [];
    }

    $hubNews = collect(is_iterable($configuredNews) ? $configuredNews : [])
        ->map(static function ($item): ?array {
            $item = is_object($item) ? (array) $item : $item;
            if (! is_array($item) || blank($item['title'] ?? null)) return null;

            return [
                'title' => $item['title'],
                'description' => $item['description'] ?? $item['body'] ?? '',
                'url' => $item['url'] ?? null,
            ];
        })
        ->filter()
        ->values();

@endphp

@section('page-title', 'Início')
@section('user-role', 'Minha conta')

@section('content')
<style>
:is(html, body):has(.campo-home) { min-width: 0; }
.campo-home {
    --home-card: var(--ui-color-surface, #fffefb);
    --home-soft: var(--ui-color-surface-soft, #f1f2ec);
    --home-line: var(--ui-color-border, #dce2d8);
    --home-ink: var(--ui-color-text, #1d2922);
    --home-muted: var(--ui-color-text-secondary, #617166);
    --home-rail: var(--sgc-rail, #173c2e);
    --home-rail-text: var(--sgc-rail-text, #eff5ed);
    --home-rail-muted: var(--sgc-rail-muted, #b8cdbf);
    --home-accent: var(--sgc-accent, #d9f172);
    display: grid;
    grid-column: 1 / -1;
    gap: clamp(.8rem, 2vw, 1.25rem);
    width: min(100%, 1230px);
    margin-inline: auto;
    min-width: 0;
    color: var(--home-ink);
}
.campo-home :is(h1,h2,p,dl,dd) { margin: 0; }
.campo-home [hidden] { display: none !important; }
.campo-home :is(a,button,input,summary):focus-visible { outline: 2px solid var(--ui-color-focus, #386a8b); outline-offset: 3px; }
.campo-home a { text-decoration: none; }
.campo-home [id^="hub-screen-"] { scroll-margin-top: 5.5rem; }
.home-overview, .home-workspace, .home-side { display: grid; align-items: start; gap: clamp(.8rem, 2vw, 1.25rem); min-width: 0; }
.home-hero {
    display: grid;
    gap: .85rem;
    align-content: center;
    min-width: 0;
    min-height: 12rem;
    padding: clamp(1rem, 3vw, 1.65rem);
    border-radius: 16px;
    background: var(--home-rail);
    color: var(--home-rail-text);
}
.home-context { display: flex; justify-content: space-between; align-items: center; gap: .5rem 1rem; flex-wrap: wrap; }
.home-context > span { display: inline-flex; align-items: center; gap: .4rem; color: var(--home-rail-muted); font-size: .82rem; font-weight: 650; overflow-wrap: anywhere; }
.home-context > span i { flex: none; color: var(--home-accent); font-size: 1.12rem; }
.home-switch { color: var(--home-rail-text); font-size: .77rem; padding-block: .3rem; }
.home-switch:hover { text-decoration: underline; }
.home-greeting { display: grid; gap: .2rem; }
.home-greeting h1 { color: var(--home-rail-text); font-size: clamp(1.6rem, 5.1vw, 2.55rem); font-weight: 790; line-height: 1.08; overflow-wrap: anywhere; }
.home-greeting time { color: var(--home-rail-muted); font-size: .82rem; }
.home-continue {
    width: fit-content;
    max-width: 100%;
    display: inline-flex;
    gap: .55rem;
    align-items: center;
    min-height: 2.65rem;
    padding: .42rem .68rem;
    border-radius: 9px;
    background: var(--home-accent);
    color: var(--sgc-on-accent, #213320);
    font-size: .81rem;
    font-weight: 760;
}
.home-continue:hover { filter: brightness(1.05); }
.home-continue span { overflow-wrap: anywhere; }
.home-continue i { flex: none; }
.home-card {
    min-width: 0;
    border: 1px solid var(--home-line);
    border-radius: 14px;
    padding: clamp(.75rem, 2vw, 1.05rem);
    background: var(--home-card);
}
.home-heading { display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: .5rem; margin-bottom: .65rem; }
.home-heading h2 { font-size: 1rem; line-height: 1.25; font-weight: 780; }
.home-heading p, .home-muted { font-size: .8rem; line-height: 1.45; color: var(--home-muted); }
.home-heading p { margin-top: .2rem; }
.home-icon {
    flex: 0 0 auto;
    display: grid;
    place-items: center;
    height: 2.3rem;
    width: 2.3rem;
    border-radius: 9px;
    background: var(--ui-color-success-soft, #e7f0e7);
    color: var(--ui-color-success-strong, #177c43);
    font-size: 1.2rem;
}
.home-icon--neutral { background: var(--home-soft); color: var(--home-muted); }
.home-notifications { align-self: stretch; }
.home-notifications .home-heading { margin-bottom: .5rem; }
.home-heading-title { display: flex; gap: .5rem; align-items: center; }
.home-number { display: inline-flex; min-width: 1.55rem; min-height: 1.45rem; padding-inline: .38rem; align-items: center; justify-content: center; border-radius: 999px; background: var(--home-soft); font-size: .72rem; color: var(--home-muted); font-weight: 750; }
.home-text-link { color: var(--ui-color-success-strong, #177c43); font-size: .8rem; font-weight: 750; }
.home-text-link:hover { text-decoration: underline; }
.home-list { padding: 0; margin: 0; list-style: none; }
.home-list li + li { border-top: 1px solid var(--home-line); }
.home-notification-row { display: grid; grid-template-columns: minmax(0,1fr) auto; align-items: baseline; gap: .5rem; padding: .5rem .35rem; color: var(--home-ink); border-radius: 7px; }
.home-notification-row:hover { background: var(--home-soft); }
.home-notification-row strong { font-size: .82rem; overflow-wrap: anywhere; }
.home-notification-row time { font-size: .73rem; color: var(--home-muted); }
.home-search {
    display: flex;
    align-items: center;
    gap: .42rem;
    min-width: 0;
    max-width: 100%;
    padding-inline: .58rem;
    border: 1px solid var(--home-line);
    border-radius: 9px;
    background: var(--home-soft);
    color: var(--home-muted);
}
.home-search input { width: 10rem; max-width: 100%; min-width: 0; min-height: 2.45rem; padding: .25rem 0; border: 0; background: transparent; color: var(--home-ink); font: inherit; font-size: .85rem; }
.home-search input::placeholder { color: var(--home-muted); }
.home-portals { display: grid; grid-template-columns: repeat(auto-fit,minmax(min(100%, 14rem),1fr)); gap: .52rem; }
.home-portal {
    display: flex;
    min-width: 0;
    align-items: center;
    gap: .55rem;
    min-height: 4.4rem;
    padding: .62rem;
    border: 1px solid var(--home-line);
    border-radius: 10px;
    background: var(--home-card);
    color: var(--home-ink);
}
.home-portal:hover, .home-resource:hover { background: var(--home-soft); }
.home-portal-copy, .home-row-copy { display: grid; gap: .14rem; min-width: 0; flex: 1 1 auto; overflow-wrap: anywhere; }
.home-portal-copy strong, .home-row-copy strong { font-size: .84rem; font-weight: 750; line-height: 1.18; }
.home-portal-copy small, .home-row-copy small { color: var(--home-muted); font-size: .75rem; line-height: 1.3; }
.home-portal-arrow { color: var(--home-muted); flex: none; }
.home-resource { display: flex; gap: .5rem; min-width: 0; min-height: 2.7rem; align-items: center; padding: .3rem .35rem; border-radius: 8px; color: var(--home-ink); overflow-wrap: anywhere; font-size: .84rem; }
.home-resource > i { color: var(--home-muted); }
.home-resource > strong { flex: 1; min-width: 0; }
.home-news-row { padding-block: .55rem; display: grid; min-width: 0; gap: .2rem; overflow-wrap: anywhere; }
.home-news-row p { white-space: pre-line; }
.home-news-row a { width: fit-content; }
.home-contact summary { display: flex; justify-content: space-between; gap: .5rem; align-items: center; min-height: 2rem; cursor: pointer; font-weight: 760; list-style: none; }
.home-contact summary::-webkit-details-marker { display: none; }
.home-contact[open] summary > i { transform: rotate(180deg); }
.home-contact[open] summary { margin-bottom: .45rem; }
.home-contact-meta { display: grid; gap: .2rem; overflow-wrap: anywhere; }
.home-mobile-nav { display: none; }
@media (min-width: 800px) {
    .home-overview:has(.home-notifications), .home-workspace { grid-template-columns: minmax(0,1.75fr) minmax(0,1fr); }
}
@media (max-width: 767px) {
    .campo-home { padding-bottom: calc(4rem + env(safe-area-inset-bottom, 0px)); }
    .home-mobile-nav {
        position: fixed;
        inset: auto 0 0;
        z-index: 40;
        display: grid;
        grid-auto-flow: column;
        grid-auto-columns: minmax(0,1fr);
        gap: .12rem;
        padding: .32rem max(.35rem, env(safe-area-inset-right, 0px)) calc(.32rem + env(safe-area-inset-bottom, 0px)) max(.35rem, env(safe-area-inset-left, 0px));
        background: var(--home-rail);
        border-top: 1px solid var(--sgc-rail-divider, #dce2d8);
    }
    .home-mobile-nav a { display: grid; justify-items: center; align-content: center; gap: .18rem; min-height: 2.8rem; border-radius: 8px; color: var(--home-rail-text); font-size: .67rem; font-weight: 690; text-align: center; }
    .home-mobile-nav a i { font-size: 1.15rem; }
    .home-mobile-nav a[aria-current="location"] { color: var(--home-accent); background: var(--sgc-rail-hover, #214d3a); }
}
</style>

<section class="ui-page ui-scope campo-home" data-home-root data-history-key="sgc.home.portal.{{ $user->getKey() }}.{{ $currentTenant?->id ?? 'global' }}">
    <div class="home-overview">
        <header class="home-hero">
            <div class="home-context">
                <span><i class="ph ph-buildings" aria-hidden="true"></i>{{ $currentTenant?->name ?? ($isSystemContext ? 'Administração do SGC' : 'Minha conta') }}</span>
                @if($currentTenant || $isSystemContext)
                    <a class="home-switch" href="{{ route('tenant.select') }}">{{ $currentTenant ? 'Trocar organização' : 'Ver organizações' }} <i class="ph ph-caret-right" aria-hidden="true"></i></a>
                @endif
            </div>
            <div class="home-greeting">
                <h1>Olá, {{ $firstName }}</h1>
                @php
                    $today = now('America/Sao_Paulo')->locale('pt_BR');
                @endphp
                <time datetime="{{ $today->toDateString() }}">{{ mb_convert_case($today->translatedFormat('l'), MB_CASE_TITLE, 'UTF-8') }}, {{ $today->translatedFormat('d \d\e F') }}</time>
            </div>
            @if($firstPortal = $portals->first())
                <a class="home-continue" href="{{ $firstPortal['url'] }}" data-home-continue>
                    <i class="ph ph-arrow-up-right" aria-hidden="true"></i><span>Abrir {{ $firstPortal['name'] }}</span>
                </a>
            @endif
        </header>
        @if($notificationsUrl)
            <section class="home-card home-notifications" id="hub-screen-news" aria-labelledby="home-notifications-title">
                <header class="home-heading">
                    <div class="home-heading-title">
                        <span class="home-icon"><i class="ph-duotone ph-bell" aria-hidden="true"></i></span>
                        <div>
                            <h2 id="home-notifications-title">Notificações</h2>
                            @if($unread > 0)<p>{{ $unread }} {{ $unread === 1 ? 'não lida' : 'não lidas' }}</p>@endif
                        </div>
                    </div>
                    <a class="home-text-link" href="{{ $notificationsUrl }}">Ver caixa de entrada <i class="ph ph-arrow-right" aria-hidden="true"></i></a>
                </header>
                @if($latest->isNotEmpty())
                    <ul class="home-list">
                        @foreach($latest as $notification)
                            <li>
                                <a class="home-notification-row" href="{{ route('notifications.open', ['tenant' => $tenantSlug, 'notification' => $notification->id]) }}">
                                    <strong>{{ data_get($notification->data, 'title') ?: 'Notificação' }}</strong>
                                    @if($notification->created_at)
                                        <time datetime="{{ $notification->created_at->toIso8601String() }}">{{ $notification->created_at->timezone('America/Sao_Paulo')->format('d/m') }}</time>
                                    @endif
                                </a>
                            </li>
                        @endforeach
                    </ul>
                @else
                    <p class="home-muted">Você está em dia com os avisos desta organização.</p>
                @endif
            </section>
        @endif
    </div>

    <div class="home-workspace">
        <section class="home-card" id="hub-screen-portals" aria-labelledby="home-portals-title">
            <header class="home-heading">
                <div class="home-heading-title">
                    <h2 id="home-portals-title">Portais</h2>
                    @if($portals->isNotEmpty())<span class="home-number" data-home-count aria-live="polite">{{ $portals->count() }}</span>@endif
                </div>
                @if($portals->count() > 3)
                    <label class="home-search"><i class="ph ph-magnifying-glass" aria-hidden="true"></i><input type="search" placeholder="Buscar portal" aria-label="Buscar portal" data-home-search></label>
                @endif
            </header>
            @if($portals->isNotEmpty())
                <nav class="home-portals" aria-label="Portais disponíveis">
                    @foreach($portals as $portal)
                        <a class="home-portal" href="{{ $portal['url'] }}" data-home-portal data-name="{{ $portal['name'] }}">
                            <span class="home-icon"><i class="ph-duotone {{ $portalIcons[$portal['icon']] ?? 'ph-squares-four' }}" aria-hidden="true"></i></span>
                            <span class="home-portal-copy"><strong>{{ $portal['name'] }}</strong><small>{{ $portal['description'] }}</small></span>
                            <i class="ph ph-arrow-up-right home-portal-arrow" aria-hidden="true"></i>
                        </a>
                    @endforeach
                </nav>
                <p class="home-muted" data-home-empty hidden role="status">Nenhum portal encontrado.</p>
            @else
                <p class="home-muted">{{ $error ?? 'Nenhum portal disponível para sua conta nesta organização.' }}</p>
            @endif
        </section>

        <div class="home-side">
            @if($hubResources->isNotEmpty())
                <section class="home-card" id="hub-screen-resources" aria-labelledby="home-resources-title">
                    <header class="home-heading"><h2 id="home-resources-title">Atalhos e conta</h2></header>
                    <nav aria-label="Atalhos e conta">
                        @foreach($hubResources as $resource)
                            <a class="home-resource" href="{{ $resource['url'] }}"><i class="ph {{ $resource['icon'] }}" aria-hidden="true"></i><strong>{{ $resource['label'] }}</strong><i class="ph ph-caret-right" aria-hidden="true"></i></a>
                        @endforeach
                    </nav>
                </section>
            @endif
            @if($hubNews->isNotEmpty())
                <section class="home-card" id="{{ $notificationsUrl ? 'hub-news' : 'hub-screen-news' }}" aria-labelledby="home-news-title">
                    <header class="home-heading"><h2 id="home-news-title">Mural da organização</h2></header>
                    <ul class="home-list">
                        @foreach($hubNews as $news)
                            <li class="home-news-row">
                                <strong>{{ $news['title'] }}</strong>
                                @if(filled($news['description']))<p class="home-muted">{{ $news['description'] }}</p>@endif
                                @if($newsUrl = $normalizeResourceUrl($news['url'] ?? null))<a class="home-text-link" href="{{ $newsUrl }}">Abrir aviso <i class="ph ph-arrow-right" aria-hidden="true"></i></a>@endif
                            </li>
                        @endforeach
                    </ul>
                </section>
            @endif
            @if($currentTenant)
                <details class="home-card home-contact" id="hub-screen-contact">
                    <summary>Dados e contato <i class="ph ph-caret-down" aria-hidden="true"></i></summary>
                    <div class="home-contact-meta">
                        @if($tenantDocument)<p class="home-muted">CNPJ {{ $tenantDocument }}</p>@endif
                        @if($tenantLocation)<p class="home-muted">{{ $tenantLocation }}</p>@endif
                        @if($tenantDescription)<p class="home-muted">{{ $tenantDescription }}</p>@endif
                    </div>
                    <nav aria-label="Canais oficiais">
                        @foreach([
                            ['WhatsApp', 'ph-whatsapp-logo', $tenantWhatsappUrl],
                            ['Telefone', 'ph-phone', $tenantPhoneUrl],
                            ['E-mail', 'ph-envelope', $tenantEmailUrl],
                            ['Site da organização', 'ph-globe', $tenantWebsite],
                        ] as [$label, $icon, $contactUrl])
                            @if($contactUrl)<a class="home-resource" href="{{ $contactUrl }}"><i class="ph {{ $icon }}" aria-hidden="true"></i>{{ $label }}</a>@endif
                        @endforeach
                        @foreach($tenantSocials as $social)
                            <a class="home-resource" href="{{ $social['url'] }}"><i class="ph {{ $social['icon'] }}" aria-hidden="true"></i>{{ $social['label'] }}</a>
                        @endforeach
                    </nav>
                    @if(!$tenantDocument && !$tenantLocation && !$tenantDescription && !$tenantWhatsappUrl && !$tenantPhoneUrl && !$tenantEmailUrl && !$tenantWebsite && $tenantSocials->isEmpty())
                        <p class="home-muted">A organização ainda não informou canais de contato.</p>
                    @endif
                </details>
            @endif
        </div>
    </div>

    @if($currentTenant)
        <nav class="home-mobile-nav" aria-label="Navegação da home" data-home-navigation>
            <a href="#hub-screen-portals"><i class="ph ph-squares-four" aria-hidden="true"></i>Portais</a>
            @if($notificationsUrl || $hubNews->isNotEmpty())<a href="#hub-screen-news"><i class="ph ph-bell" aria-hidden="true"></i>Avisos</a>@endif
            @if($hubResources->isNotEmpty())<a href="#hub-screen-resources"><i class="ph ph-link-simple" aria-hidden="true"></i>Atalhos</a>@endif
            <a href="#hub-screen-contact"><i class="ph ph-address-book" aria-hidden="true"></i>Contato</a>
        </nav>
    @endif
</section>
@endsection

@push('scripts')
<script>
(() => {
    const home = document.querySelector('[data-home-root]');
    if (!home) return;

    const portals = [...home.querySelectorAll('[data-home-portal]')];
    const resume = home.querySelector('[data-home-continue]');
    const historyKey = home.dataset.historyKey;
    const rememberPortal = (portal) => {
        try { localStorage.setItem(historyKey, portal.getAttribute('href')); } catch {}
    };
    const updateResume = () => {
        try {
            const recentUrl = localStorage.getItem(historyKey);
            const recent = portals.find(portal => portal.getAttribute('href') === recentUrl);
            if (recent && resume) {
                resume.href = recent.href;
                resume.querySelector('span').textContent = 'Retomar ' + recent.dataset.name;
            }
        } catch {}
    };
    updateResume();
    window.addEventListener('pageshow', updateResume);
    portals.forEach(portal => portal.addEventListener('click', () => rememberPortal(portal)));
    resume?.addEventListener('click', () => {
        const portal = portals.find(item => item.href === resume.href);
        if (portal) rememberPortal(portal);
    });

    const normalize = value => value.normalize('NFD').replace(/[\u0300-\u036f]/g, '').toLocaleLowerCase('pt-BR');
    const search = home.querySelector('[data-home-search]');
    if (search) {
        const count = home.querySelector('[data-home-count]');
        const empty = home.querySelector('[data-home-empty]');
        search.addEventListener('input', () => {
            const query = normalize(search.value.trim());
            let matches = 0;
            portals.forEach(portal => {
                portal.hidden = !normalize(portal.textContent).includes(query);
                if (!portal.hidden) matches++;
            });
            count.textContent = String(matches);
            empty.hidden = matches !== 0;
        });
    }

    const navigation = home.querySelector('[data-home-navigation]');
    const activateAnchor = () => {
        const hash = window.location.hash || '#hub-screen-portals';
        navigation?.querySelectorAll('a').forEach(link => {
            if (link.hash === hash) link.setAttribute('aria-current', 'location');
            else link.removeAttribute('aria-current');
        });
        if (hash === '#hub-screen-contact') {
            const contact = home.querySelector('#hub-screen-contact');
            if (contact) contact.open = true;
        }
    };
    window.addEventListener('hashchange', activateAnchor);
    activateAnchor();
})();
</script>
@endpush
