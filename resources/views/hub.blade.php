@extends('layouts.campo')

@section('title', 'Início')
@section('notification-permission-entry', 'true')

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
        'briefcase' => 'ph-briefcase', 'calculator' => 'ph-calculator', 'folder-open' => 'ph-folder-open', 'tag' => 'ph-tag',
        'file-text' => 'ph-file-text', 'users' => 'ph-users-three', 'package' => 'ph-package',
        'eye' => 'ph-eye', 'monitor' => 'ph-monitor', 'building' => 'ph-buildings', 'identification-card' => 'ph-identification-card',
    ];
    $portals = collect($roles ?? []);
    if ($hasSuperAdmin) {
        $portals->push(['key' => 'system', 'name' => 'Super Admin', 'description' => 'Organizações e gestão global do Sinorb', 'icon' => 'crown', 'url' => url('super-admin')]);
    }
    $portals = $portals->unique('url')->values();
    $tenantSlug = $currentTenant?->slug;
    $portalPriority = array_flip(['provider', 'member', 'member-cards', 'delivery', 'pre-distributions', 'delivery-viewer', 'buyer', 'cashier', 'service-management', 'finance', 'contributions', 'accounting', 'secretary', 'drive', 'administration', 'system']);
    $portals = $portals->sortBy(fn (array $portal) => $portalPriority[$portal['key'] ?? ''] ?? PHP_INT_MAX)->values();
    $portalGroups = $portals->groupBy(fn (array $portal) => match ($portal['key'] ?? '') {
        'provider', 'member', 'member-cards', 'service-management' => 'work',
        'delivery', 'pre-distributions', 'delivery-viewer', 'buyer' => 'delivery',
        'finance', 'contributions', 'accounting', 'cashier' => 'money',
        default => 'organization',
    });
    $portalAreas = [
        'work' => 'Serviços e membros',
        'delivery' => 'Entregas e compras',
        'money' => 'Financeiro e vendas',
        'organization' => 'Organização',
    ];
    $portalTiles = [
        'provider' => ['Sou prestador', 'ph-briefcase'],
        'service-management' => ['Gestão de serviços', 'ph-wrench'],
        'delivery' => ['Registrar entregas', 'ph-package'],
        'pre-distributions' => ['Pré-distribuições', 'ph-clipboard-text'],
        'delivery-viewer' => ['Consultar entregas', 'ph-list-magnifying-glass'],
        'buyer' => ['Compras', 'ph-shopping-bag'],
        'cashier' => ['PDV', 'ph-cash-register'],
        'finance' => ['Financeiro', 'ph-wallet'],
    ];
    $bentoNavigation = \App\Support\PortalNavigation::hub($currentTenant, $portals->first(), $portals->get(1));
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
    $navigationUrls = collect($bentoNavigation['items'])->pluck('url');
    $suggestedPortals = $portals->reject(fn (array $portal) => $navigationUrls->contains($portal['url']))->values();
    $quickLinks = $portals->pluck('shortcut')->filter()->reject(fn (array $link) => $navigationUrls->contains($link['url']))->unique('url')->values();
    $hasFinance = $currentTenant?->id && (($showBillingTotals ?? false) || $portals->contains(fn (array $portal) => in_array($portal['key'] ?? '', ['member', 'provider'], true)));
    $activityTabs = array_filter(['deliveries' => ! empty($deliveries) ? 'Entregas' : null, 'agenda' => ! empty($activity) ? 'Agenda' : null, 'finance' => $hasFinance ? 'Financeiro' : null]);
    $initialTab = array_key_first($activityTabs);
    $hubResources = collect([
        ['label' => 'Atas e reuniões', 'description' => 'Decisões e registros oficiais', 'icon' => 'ph-notebook', 'tone' => 'violet', 'url' => $minutesUrl],
        ['label' => 'Documentos', 'description' => 'Arquivos da organização', 'icon' => 'ph-folder-open', 'tone' => 'blue', 'url' => $documentsUrl],
        ['label' => 'Agenda e eventos', 'description' => 'Compromissos e atividades', 'icon' => 'ph-calendar-dots', 'tone' => 'amber', 'url' => $eventsUrl],
    ])->filter(fn (array $resource) => filled($resource['url']))->reject(fn (array $resource) => $navigationUrls->contains($resource['url']) || $portals->contains('url', $resource['url']) || $quickLinks->contains('url', $resource['url']))->unique('url')->values();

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

@section('content')
<style>
/* Sinorb Campo + Esmeralda — Hub. A navegação global continua sendo definida pelo PortalNavigation. */
.campo-home {
    --home-bg: var(--ui-color-canvas, #f4f6f1);
    --home-surface: var(--ui-color-surface, #fffefb);
    --home-soft: var(--ui-color-surface-soft, #f0f3ec);
    --home-border: var(--ui-color-border, #d9e2da);
    --home-text: var(--ui-color-text, #14261e);
    --home-muted: var(--ui-color-text-secondary, #53685e);
    --home-rail: var(--sgc-rail, #173c2e);
    --home-emerald-a: var(--campo-emerald-a, #165b42);
    --home-emerald-b: var(--campo-emerald-b, #0f3f2e);
    --home-emerald-soft: var(--campo-emerald-soft, #e7f3ec);
    --home-emerald-border: var(--campo-emerald-border, #bdd7c8);
    --home-emerald-ring: var(--campo-emerald-ring, rgb(22 121 86 / .22));
    --home-rail-ink: var(--sgc-rail-text, #f3f7f2);
    --home-accent: var(--sgc-accent, #cfe866);
    --home-on-accent: var(--sgc-on-accent, #173c2e);
    display: grid;
    width: min(100%, 1340px);
    min-width: 0;
    grid-column: 1 / -1;
    gap: clamp(.95rem, 2vw, 1.4rem);
    margin: 0 auto;
    color: var(--home-text);
}
.campo-home *, .campo-home *::before, .campo-home *::after { box-sizing: border-box; }
.campo-home [hidden] { display: none !important; }
.campo-home :is(h1,h2,h3,p,ul,li) { margin: 0; }
.campo-home :is(a,button,input) { font-family: inherit; }
.campo-home a { text-decoration: none; }
.campo-home :is(a,button,input):focus-visible { outline: 2px solid var(--ui-color-focus, #53795a); outline-offset: 3px; }
.campo-home button { cursor: pointer; }
.home-muted { color: var(--home-muted); font-size: .84rem; line-height: 1.45; }
.home-feature { display: grid; min-width: 0; padding: clamp(.95rem,2.5vw,1.5rem); border-radius: 18px; background: var(--home-rail); color: var(--home-rail-ink); --home-ring-ink: var(--home-accent); --home-ring-size: 6.75rem; }
.home-feature h2 { color: var(--home-rail-ink); font-size: clamp(1.3rem,3vw,1.85rem); line-height: 1.15; letter-spacing: -.03em; font-weight: 820; overflow-wrap: anywhere; }
.home-feature { grid-template-columns: minmax(0,1fr) auto; align-items: center; gap: .65rem; }
.home-switch-org { display: inline-flex; align-items: center; gap: .4rem; min-height: 44px; padding: .45rem .65rem; border: 1px solid #ffffff45; border-radius: 10px; color: var(--home-rail-ink); font-size: .76rem; font-weight: 740; }
.home-switch-org:hover { background: #ffffff1a; }
.home-rings { position: relative; isolation: isolate; }
.home-rings::before { position: absolute; z-index: -1; inset: 0; border-radius: inherit; pointer-events: none; content: ""; background: radial-gradient(circle at 98% 145%, transparent calc(var(--home-ring-size, 3rem) - 1px), var(--home-ring-ink, var(--ui-color-success-strong)) var(--home-ring-size, 3rem), transparent calc(var(--home-ring-size, 3rem) + 1px), transparent calc(var(--home-ring-size, 3rem) * 1.375 - 1px), var(--home-ring-ink, var(--ui-color-success-strong)) calc(var(--home-ring-size, 3rem) * 1.375), transparent calc(var(--home-ring-size, 3rem) * 1.375 + 1px), transparent calc(var(--home-ring-size, 3rem) * 1.77 - 1px), var(--home-ring-ink, var(--ui-color-success-strong)) calc(var(--home-ring-size, 3rem) * 1.77), transparent calc(var(--home-ring-size, 3rem) * 1.77 + 1px)); opacity: .16; }
/* Títulos de seção simples, sem múltiplas molduras */
.home-block { display: grid; min-width: 0; gap: .7rem; }
.home-block-head { display: flex; align-items: baseline; justify-content: space-between; gap: .5rem; }
.home-block-head h2 { color: var(--home-text); font-size: clamp(1rem, 2vw, 1.18rem); font-weight: 820; letter-spacing: -.025em; }
.home-block-head p { margin-top: .15rem; color: var(--home-muted); font-size: .77rem; }
.home-block-head .home-link { white-space: nowrap; }
.home-link { display: inline-flex; gap: .25rem; align-items: center; color: var(--ui-color-primary-strong, var(--home-rail)); font-weight: 760; font-size: .79rem; }
.home-link:hover { text-decoration: underline; }
/* Acesso rápido: trilho horizontal ao estilo app; cor concentrada nos ícones. */
.home-quickrail { display: grid; grid-auto-flow: column; grid-auto-columns: minmax(104px, 1fr); gap: .55rem; min-width: 0; overflow-x: auto; scroll-snap-type: x proximity; scrollbar-width: none; overscroll-behavior-inline: contain; padding: 1px 1px 5px; }
.home-quickrail::-webkit-scrollbar { display: none; }
.home-quickitem { display: grid; min-width: 0; min-height: 111px; grid-template-rows: 42px auto; gap: .65rem; align-content: center; justify-items: center; padding: .85rem .5rem .75rem; border: 1px solid var(--home-border); border-radius: 14px; background: var(--home-surface); color: var(--home-text); text-align: center; scroll-snap-align: start; transition: background-color .15s, transform .15s, border-color .15s; }
.home-quickitem:hover { background: var(--home-soft); border-color: color-mix(in srgb,var(--home-rail) 24%,var(--home-border)); transform: translateY(-2px); }
.home-quickicon { display: grid; width: 42px; height: 42px; place-items: center; border-radius: 12px; background: color-mix(in srgb, var(--home-rail) 8%, var(--home-surface)); color: var(--ui-color-primary-strong, var(--home-rail)); font-size: 1.42rem; }
.home-quickitem strong { display: block; max-width: 100%; color: var(--home-text); font-size: .78rem; font-weight: 780; line-height: 1.25; text-wrap: balance; overflow-wrap: anywhere; }
.home-rail-hint { display: none; align-items: center; gap: .35rem; color: var(--home-muted); font-size: .73rem; }
/* Área principal à esquerda, contexto à direita no desktop */
.home-workspace { display: grid; min-width: 0; grid-template-columns: minmax(0, 1.66fr) minmax(288px, .78fr); gap: clamp(1rem, 3vw, 2rem); align-items: start; }
.home-workspace.has-activity { grid-template-areas: 'directory activity' 'directory resources'; grid-template-rows: auto 1fr; }
.has-activity > .home-directory { grid-area: directory; }
.has-activity > .home-side { grid-area: resources; }
.home-activity-stack { grid-area: activity; display: grid; min-width: 0; gap: .85rem; }
.home-activity-tabs { display: flex; flex-wrap: wrap; gap: .35rem; padding: .25rem; border-radius: 11px; background: var(--home-soft); }
.home-activity-tabs button { flex: 1 1 auto; min-height: 42px; padding: .35rem .55rem; border: 1px solid transparent; border-radius: 8px; background: transparent; color: var(--home-text); font-size: .8rem; font-weight: 740; }
.home-activity-tabs button[aria-selected="true"] { background: var(--home-accent); color: var(--home-on-accent); }
.home-activity-tabs button[aria-selected="false"]:hover { border-color: var(--home-border); }
.home-finance-groups { display: grid; gap: .7rem; }
.home-finance-group h4 { font-size: .9rem; margin-top: .65rem; }
.home-finance-group dl { display: grid; gap: .35rem; margin: .45rem 0 0; }
.home-finance-group dl > div { display: flex; flex-wrap: wrap; align-items: baseline; justify-content: space-between; gap: .25rem .7rem; padding: .55rem .65rem; border-radius: 8px; background: var(--home-soft); font-size: .83rem; }
.home-finance-group dl > .home-finance-highlight { background: var(--ui-color-success-soft, var(--home-soft)); }
.home-finance-group dd { margin: 0; font-weight: 800; font-variant-numeric: tabular-nums; }
.home-finance-history, .home-finance-series { display: grid; gap: .55rem; min-width: 0; }
.home-finance-history > header { min-height: 44px; }
.home-finance-series-head { display: flex; justify-content: space-between; align-items: center; gap: .35rem; min-height: 2.35rem; font-size: .84rem; }
.home-finance-series-head > strong { white-space: nowrap; font-variant-numeric: tabular-nums; }
.campo-home .home-finance-filter { width: auto; max-width: 62%; min-width: 0; min-height: 2.35rem; padding: .25rem 1.7rem .25rem .5rem; font-size: .74rem; }
.home-period-scroll { display: grid; grid-auto-flow: column; overflow-x: auto; overflow-y: hidden; overscroll-behavior-x: contain; padding: .35rem .2rem; list-style: none; scrollbar-color: var(--home-muted) var(--home-soft); }
.home-finance-days { grid-auto-columns: 4.55rem; gap: .2rem; scrollbar-gutter: stable; }
.home-finance-days li { font-size: .72rem; font-variant-numeric: tabular-nums; }
.home-finance-day-value { white-space: nowrap; font-size: .68rem; }
.home-finance-days .is-reversal .home-activity-track > span { background: var(--ui-color-danger-strong); }
[data-home-finance-status]:empty, [data-agenda-status]:empty { display: none; }
[data-home-finance-retry] { border: 0; padding: .5rem 0; background: transparent; }
.home-directory { min-width: 0; }
.home-dir-top { display: grid; gap: .72rem; }
.home-dir-title { display: flex; align-items: baseline; justify-content: space-between; gap: .45rem; }
.home-dir-title h2 { font-size: clamp(1.1rem, 2vw, 1.3rem); font-weight: 850; letter-spacing: -.025em; }
.home-count { color: var(--home-muted); font-size: .78rem; font-weight: 650; white-space: nowrap; }
.home-searchrow { display: grid; gap: .5rem; }
.campo-home .home-search { position: relative; display: flex; min-width: 0; height: 46px; align-items: center; border: 1px solid var(--home-border); border-radius: 12px; background: var(--home-surface); color: var(--home-muted); transition: border-color .16s, box-shadow .16s; }
.campo-home .home-search:focus-within { border-color: color-mix(in srgb, var(--home-rail) 42%, var(--home-border)); box-shadow: 0 0 0 3px color-mix(in srgb, var(--home-accent) 23%, transparent); }
.home-search > i { flex: 0 0 auto; margin-left: .82rem; font-size: 1.06rem; }
.campo-home .home-search input, .campo-home .home-search input:focus { display: block; flex: 1 1 0; min-width: 0; width: 100%; height: 100%; min-height: 0; margin: 0; padding: .4rem .35rem .4rem .65rem; border: 0 !important; border-radius: 0 !important; outline: 0 !important; box-shadow: none !important; background: transparent !important; color: var(--home-text); font: inherit; font-size: .88rem; }
.campo-home .home-search input::placeholder { color: var(--home-muted); opacity: .92; }
.home-search-clear { display: grid; flex: 0 0 36px; width: 36px; height: 36px; place-items: center; margin-right: 4px; padding: 0; border: 0; border-radius: 9px; background: transparent; color: var(--home-muted); }
.home-search-clear:hover { background: var(--home-soft); }
.home-areas { display: flex; gap: .3rem; min-width: 0; padding: 2px 0 5px; overflow-x: auto; scrollbar-width: none; scroll-snap-type: x proximity; }
.home-areas::-webkit-scrollbar { display: none; }
.home-area-link { display: inline-flex; flex: none; min-height: 35px; gap: .35rem; align-items: center; padding: .42rem .62rem; border: 1px solid var(--home-border); border-radius: 999px; background: var(--home-surface); color: var(--home-muted); font-size: .76rem; font-weight: 750; white-space: nowrap; scroll-snap-align: start; }
.home-area-link:hover, .home-area-link:focus-visible { background: var(--home-soft); color: var(--home-text); }
.home-area-link i { color: var(--ui-color-primary-strong, var(--home-rail)); }
.home-portal-groups { display: grid; gap: 1.1rem; min-width: 0; margin-top: .85rem; }
.home-portal-group { min-width: 0; scroll-margin-top: calc(var(--app-header-rendered-height, 76px) + 1rem); }
.home-portal-group + .home-portal-group { padding-top: 1rem; border-top: 1px solid var(--home-border); }
.home-group-heading { display: flex; justify-content: space-between; align-items: baseline; gap: .5rem; margin-bottom: .68rem; }
.home-group-heading h3 { color: var(--home-text); font-size: .91rem; font-weight: 830; }
.home-group-heading small { color: var(--home-muted); font-size: .72rem; }
.home-portals { display: grid; grid-template-columns: repeat(4,minmax(0,1fr)); gap: .46rem; }
.home-portal { display: flex; flex-direction: column; min-width: 0; align-items: center; justify-content: center; gap: .42rem; min-height: 112px; padding: .8rem .45rem; border: 1px solid var(--home-border); border-radius: 12px; background: var(--home-surface); color: var(--home-text); text-align: center; transition: background-color .16s, border-color .16s, transform .16s; }
.home-portal:hover { border-color: color-mix(in srgb, var(--home-rail) 26%,var(--home-border)); background: var(--home-soft); transform: translateY(-1px); }
.home-portal-icon { display: grid; flex: 0 0 auto; width: 39px; height: 39px; place-items: center; border-radius: 12px; background: color-mix(in srgb,var(--home-rail) 7%,var(--home-surface)); color: var(--ui-color-primary-strong,var(--home-rail)); font-size: 1.36rem; line-height: 1; }
.home-portal-copy { display: block; min-width: 0; max-width: 100%; }
.home-portal-copy strong { display: block; color: var(--home-text); font-size: .76rem; font-weight: 760; line-height: 1.24; text-wrap: balance; overflow-wrap: anywhere; }
.home-portal-copy small { display: block; margin-top: .2rem; color: var(--home-muted); font-size: .68rem; line-height: 1.25; text-wrap: balance; overflow-wrap: anywhere; }
.home-empty { display: grid; justify-items: center; gap: .5rem; padding: 2rem 1rem; text-align: center; color: var(--home-muted); }
.home-empty i { font-size: 1.6rem; }
/* Área contextual: divisórias, não cartões dentro de cartões. */
.home-side { display: grid; align-content: start; min-width: 0; gap: 1.25rem; }
.home-side-section { min-width: 0; padding-top: 1rem; border-top: 1px solid var(--home-border); }
.home-side-section:first-child { padding-top: 0; border-top: 0; }
.home-side .home-block-head { margin-bottom: .55rem; }
.home-news-list, .home-resource-list { list-style: none; padding: 0; }
.home-news-list li + li { border-top: 1px solid var(--home-border); }
.home-news-row { display: grid; gap: .2rem; padding: .65rem 0; }
.home-news-row strong { font-size: .82rem; }
.home-news-row p { white-space: pre-line; }
.home-activity { min-width: 0; padding: .9rem; border: 1px solid var(--home-border); border-radius: 12px; background: var(--home-surface); --home-ring-size: 5.85rem; }
.home-activity-total { color: var(--home-muted); font-size: .8rem; }
.home-activity-total strong { color: var(--home-text); font-size: 1.5rem; line-height: 1; margin-inline-end: .2rem; }
.home-agenda-days { grid-auto-columns: 5rem; gap: .5rem; margin: .55rem 0 .25rem; }
.home-agenda-day { display: grid; justify-items: center; align-content: center; gap: .1rem; width: 100%; aspect-ratio: 1;
    padding: .3rem; border: 1px solid var(--home-border); border-radius: 9px; background: var(--home-surface); color: var(--home-text); }
.home-agenda-day time { font-size: 1rem; font-weight: 800; font-variant-numeric: tabular-nums; }
.home-agenda-weekday, .home-agenda-count { font-size: .68rem; color: var(--home-muted); }
.home-agenda-weekday { text-transform: capitalize; }
.home-agenda-count.has-orders { color: var(--ui-color-success-strong); font-weight: 800; }
.home-agenda-day.is-today { background: var(--home-accent); color: var(--home-on-accent); border-color: var(--home-accent); }
.home-agenda-day.is-today :is(.home-agenda-weekday, .home-agenda-count) { color: inherit; }
[data-chart-loading] .home-agenda-count { color: transparent; border-radius: 4px; background: var(--home-border); }
.home-activity-count { font-size: .75rem; color: var(--home-text); }
.home-activity-track { display: flex; align-items: end; width: min(100%, 1.5rem); background: var(--home-soft); border-radius: 5px; overflow: hidden; }
.home-activity-track > span { width: 100%; height: var(--bar-level, 0%); background: var(--ui-color-success-strong); border-radius: 5px 5px 0 0; }
.home-delivery-controls { display: flex; gap: .25rem; }
.home-delivery-controls button { display: grid; place-items: center; width: 44px; height: 44px; padding: 0; border: 1px solid var(--home-border); border-radius: 9px; background: var(--home-surface); color: var(--home-text); }
.home-delivery-controls button:hover { background: var(--home-soft); }
.home-delivery-controls button:disabled { opacity: .5; cursor: default; }
.home-delivery-scroll { display: flex; align-items: flex-start; gap: .85rem; overflow-x: auto; overflow-anchor: none; overscroll-behavior-x: contain; margin: .45rem 0 .65rem; padding-bottom: .35rem; scrollbar-color: var(--home-muted) var(--home-soft); }
.home-delivery-scroll:focus-visible { outline: 2px solid var(--ui-color-focus, #53795a); outline-offset: 2px; border-radius: 5px; }
.home-delivery-month { flex: none; padding-right: .7rem; border-right: 1px solid var(--home-border); }
.home-delivery-month:last-child { padding-right: 0; border-right: 0; }
.home-delivery-month-label { display: flex; align-items: baseline; gap: .5rem; position: sticky; left: 0; z-index: 1; width: fit-content; padding: .15rem .4rem .25rem 0; background: var(--home-surface); color: var(--home-text); font-size: .81rem; white-space: nowrap; }
.home-delivery-month-label span { color: var(--home-muted); font-size: .73rem; }
.home-delivery-days { display: grid; grid-auto-flow: column; grid-auto-columns: 2.3rem; gap: .15rem; margin: 0; padding: 0; list-style: none; }
.home-delivery-days li { display: grid; grid-template-rows: 1.1rem 4.6rem 1.25rem; justify-items: center; gap: .2rem; color: var(--home-muted); font-size: .72rem; font-variant-numeric: tabular-nums; }
.home-delivery-days time { line-height: 1.25rem; }
.home-delivery-today time { min-width: 1.25rem; border-radius: 50%; text-align: center; background: var(--home-accent); color: var(--home-on-accent); font-weight: 800; }
.home-delivery-status:empty { display: none; }
.home-chart-bar { display: grid; grid-template-rows: 1.15rem 6rem 1.25rem; gap: .2rem; justify-items: center; width: 100%; padding: 0; border: 0; border-radius: 7px; background: transparent; color: inherit; font: inherit; }
.home-delivery-days .home-chart-bar { grid-template-rows: 1.1rem 4.6rem 1.25rem; }
.home-chart-bar time { padding-inline: .14rem; }
:is(.home-agenda-day, .home-chart-bar):hover { box-shadow: inset 0 0 0 1px var(--home-muted); }
:is(.home-agenda-day, .home-chart-bar)[aria-pressed="true"] { box-shadow: inset 0 0 0 2px var(--ui-color-focus, #53795a); }
.campo-home :is(.home-agenda-day, .home-chart-bar, .home-period-scroll):focus-visible { outline: 2px solid var(--ui-color-focus, #53795a); outline-offset: -2px; }
.home-chart-caption { min-height: 1.35rem; margin: 0; }
.home-placeholder-text { width: 3.1rem; height: .65rem; align-self: center; border-radius: .25rem; background: var(--home-border); }
.home-finance-series-head .home-placeholder-text { width: 6rem; }
[data-finance-placeholder] .home-activity-track > span,
[data-chart-loading] .home-activity-track > span {
    height: max(38%, var(--bar-level, 0%)); background: var(--home-border);
}
[data-chart-loading] :is(.home-finance-day-value, .home-activity-count) { visibility: hidden; }
[data-finance-placeholder] .home-finance-days { scrollbar-color: transparent transparent; pointer-events: none; }
@media (max-width:767px) {
    .nav-tabs[data-portal-nav="hub"] .nav-tab { min-width: 0; flex: 1 1 0; padding-inline: 2px; }
}
.home-news-row .home-link { width: fit-content; }
.home-resource-list { display: grid; grid-template-columns: 1fr; }
.home-resource { display: grid; grid-template-columns: 24px minmax(0,1fr) 16px; gap: .55rem; min-width: 0; align-items: center; min-height: 47px; padding: .53rem .25rem; border-bottom: 1px solid var(--home-border); color: var(--home-text); font-size: .83rem; }
.home-resource:hover { background: var(--home-soft); }
.home-resource > i:first-child { color: var(--ui-color-primary-strong,var(--home-rail)); font-size: 1.16rem; }
.home-resource > i:last-child { color: var(--home-muted); font-size: .85rem; }
.home-resource strong { min-width: 0; font-weight: 680; overflow-wrap: anywhere; }
.home-extra-shortcuts { display: flex; flex-wrap: wrap; gap: .38rem; }
.home-extra-shortcut { display: inline-flex; gap: .3rem; align-items: center; min-height: 38px; max-width: 100%; padding: .42rem .55rem; border: 1px solid var(--home-border); border-radius: 9px; background: var(--home-surface); color: var(--home-text); font-size: .77rem; font-weight: 710; overflow-wrap: anywhere; }
.home-extra-shortcut:hover { background: var(--home-soft); }
.home-extra-shortcut i { font-size: 1rem; color: var(--ui-color-primary-strong,var(--home-rail)); }
.home-disclosure-toggle { display: grid; grid-template-columns: auto 1fr auto; gap: .6rem; align-items: center; width: 100%; min-height: 46px;
    padding: .55rem .7rem; border: 1px solid var(--home-border); border-radius: 9px; background: var(--home-surface); color: var(--home-text); text-align: start; font-size: .86rem; font-weight: 760; }
.home-disclosure-toggle:hover, .home-disclosure-toggle[aria-expanded="true"] { background: var(--home-soft); }
.home-disclosure-toggle i { color: var(--ui-color-success-strong); font-size: 1rem; }
.home-disclosure-toggle[aria-expanded="true"] i:last-child { transform: rotate(180deg); }
.home-disclosure-content { padding: .55rem .2rem .15rem; }
.home-contact-copy { display: grid; gap: .35rem; padding: .25rem 0 .65rem; }
@media(min-width:1024px) and (max-width:1199px) {
    .home-workspace { grid-template-columns: minmax(0,1.3fr) minmax(240px,.72fr); gap: 1.2rem; }
    .home-portals { grid-template-columns:repeat(3,minmax(0,1fr)); }
}
@media(max-width:900px) {
    .home-workspace { grid-template-columns:minmax(0,1fr); }
    .home-workspace.has-activity { grid-template-areas: 'activity' 'directory' 'resources'; grid-template-rows: auto; }
    .home-side { grid-template-columns: repeat(2,minmax(0,1fr)); gap: 1.25rem; }
    .home-side-section { padding-top: 1rem; border-top: 1px solid var(--home-border); }
    .home-portals { grid-template-columns:repeat(4,minmax(0,1fr)); }
}
@media(max-width:620px) {
    .campo-home { gap: 1.1rem; }
    .home-feature { gap: .65rem; border-radius: 14px; --home-ring-size: 5.6rem; }
    .home-quickrail { grid-auto-columns: minmax(108px, 33%); margin-right: calc(-1 * max(0px, env(safe-area-inset-right))); }
    .home-rail-hint { display:flex; }
    .home-portals { grid-template-columns:repeat(3,minmax(0,1fr)); gap: .42rem; }
    .home-portal { min-height: 100px; padding: .65rem .28rem; }
    .home-portal-copy small { display: none; }
    .home-side { grid-template-columns: minmax(0,1fr); gap: 1.15rem; }
    .home-dir-top { gap: .6rem; }
}
@media(max-width:360px) {
    .home-portals { grid-template-columns:repeat(2,minmax(0,1fr)); }
    .home-quickrail { grid-auto-columns: minmax(104px, 44%); }
}
@media (prefers-reduced-motion:reduce) {
    .campo-home *, .campo-home *::before, .campo-home *::after { transition-duration: .01ms !important; scroll-behavior: auto !important; }
}
.campo-home .home-feature {
    position: relative;
    overflow: hidden;
    border-radius: 24px;
    gap: 1.15rem;
    padding: clamp(1.2rem, 3vw, 2.1rem);
    background: linear-gradient(135deg, #165b42 0%, #0f3f2e 100%);
    color: #f3f7f2;
    box-shadow: 0 18px 42px rgb(15 63 46 / .2);
    --home-ring-ink: #cfe866;
    --home-ring-size: 7.5rem;
}
.home-feature.home-rings::before { content: ""; opacity: .12; }
.home-welcome p {
    display: inline-flex;
    gap: .4rem;
    align-items: center;
    margin-bottom: .55rem;
    padding: .26rem .68rem;
    border: 1px solid rgb(255 255 255 / .14);
    border-radius: 999px;
    background: rgb(255 255 255 / .1);
    color: #e6f2e8;
    font-weight: 640;
    font-size: .76rem;
}
.home-welcome p::first-letter { text-transform: uppercase; }
.home-welcome i { font-size: 1rem; color: #cfe866; }
.home-welcome-org {
    margin-top: .28rem;
    color: rgb(235 245 237 / .78);
    font-size: .84rem;
    font-weight: 560;
}
.home-feature .home-switch-org {
    border-radius: 14px;
    border: 1px solid rgb(255 255 255 / .22);
    background: rgb(6 36 31 / .38);
    backdrop-filter: blur(8px);
    -webkit-backdrop-filter: blur(8px);
    padding: .55rem .9rem;
    justify-content: center;
    transition: background-color .16s ease, border-color .16s ease, transform .16s ease;
}
.home-feature .home-switch-org:hover {
    background: rgb(6 36 31 / .62);
    border-color: rgb(255 255 255 / .36);
    transform: translateY(-1px);
}
.campo-home .home-lume-bar { grid-column: 1/-1; display: flex; align-items: center; gap: 8px; flex-wrap: wrap; }
.home-lume-bar :is(button,a) {
    display: inline-flex;
    gap: 7px;
    align-items: center;
    justify-content: center;
    border-radius: 999px;
    padding: .62rem 1rem;
    min-height: 42px;
    font-weight: 720;
    font-size: .82rem;
    border: 1px solid rgb(255 255 255 / .22);
    color: #ffffff;
    background: rgb(6 36 31 / .42);
    backdrop-filter: blur(8px);
    -webkit-backdrop-filter: blur(8px);
    transition: background-color .16s ease, transform .16s ease;
}
.home-lume-bar :is(button,a):hover { transform: translateY(-1px); }
.home-lume-bar button { background: #cfe866; color: #173c2e; border: none; }
.home-lume-bar i { font-size: 1.12rem; }
.campo-home .home-activity {
    border-radius: 20px;
    box-shadow: 0 10px 28px rgb(15 41 31 / .055);
}
.campo-home .home-activity-tabs {
    padding: .3rem;
    border-radius: 14px;
    border: 1px solid var(--home-border);
}
.campo-home .home-activity-tabs button {
    border-radius: 10px;
    transition: background-color .16s ease, color .16s ease;
}
.campo-home .home-activity-tabs button[aria-selected="true"] {
    background: linear-gradient(135deg, #165b42 0%, #0f3f2e 100%);
    color: #ffffff;
    box-shadow: 0 4px 12px rgb(15 63 46 / .18);
}
html[data-theme="dark"] .campo-home .home-activity-tabs button[aria-selected="true"] {
    background: #cfe866;
    color: #173c2e;
    box-shadow: none;
}
.campo-home .home-search {
    border-radius: 14px;
    box-shadow: 0 2px 8px rgb(15 41 31 / .035);
}
.campo-home .home-search:focus-within {
    border-color: var(--home-emerald-a);
    box-shadow: 0 0 0 3px var(--home-emerald-ring);
}
.campo-home .home-area-link {
    border-radius: 999px;
    padding: .42rem .78rem;
    transition: background-color .16s ease, border-color .16s ease;
}
.campo-home .home-area-link:hover { border-color: var(--home-emerald-border); }
.campo-home .home-quickitem {
    border-radius: 18px;
    align-items: center;
    gap: .5rem;
    box-shadow: 0 2px 10px rgb(15 41 31 / .04);
}
.campo-home .home-quickitem:hover {
    border-color: var(--home-emerald-border);
    box-shadow: 0 12px 26px rgb(15 41 31 / .085);
}
.campo-home .home-quickicon,
.campo-home .home-portal-icon {
    border-radius: 13px;
    background: var(--home-emerald-soft);
    color: var(--ui-color-focus, #157347);
}
html[data-theme="dark"] .campo-home :is(.home-quickicon, .home-portal-icon) {
    background: #1d302a;
    color: #cfe866;
}
.campo-home .home-portal {
    border-radius: 18px;
    position: relative;
    box-shadow: 0 2px 8px rgb(15 41 31 / .035);
    transition: background-color .18s ease, border-color .18s ease, box-shadow .18s ease, transform .18s ease;
}
.campo-home .home-portal:hover {
    border-color: var(--home-emerald-border);
    background: var(--home-surface);
    box-shadow: 0 12px 26px rgb(15 41 31 / .085);
    transform: translateY(-2px);
}
.campo-home .home-disclosure-toggle {
    border-radius: 14px;
    box-shadow: 0 2px 8px rgb(15 41 31 / .035);
}
.campo-home :is(a,button,input):focus-visible {
    outline: none;
    box-shadow: 0 0 0 3px var(--home-emerald-ring);
}
@media(min-width:700px){
    .campo-home .home-portal { flex-direction: row; justify-content: flex-start; text-align: left; min-height: 84px; padding: 1rem; gap: .85rem; }
    .campo-home .home-portal-icon { flex: none; }
    .campo-home .home-portal-copy small { display: block; color: var(--home-muted); font-size: .77rem; line-height: 1.4; margin-top: 4px; }
    .campo-home [data-home-portal-group] nav { grid-template-columns: repeat(auto-fit, minmax(min(100%, 230px), 1fr)); }
}
@media(max-width:480px){
    .home-feature .home-switch-org { max-width: 118px; font-size: .72rem; line-height: 1.25; }
    .home-lume-bar :is(button,a) { font-size: .74rem; padding-inline: .72rem; flex: auto; }
    .home-welcome p { font-size: .71rem; }
}
</style>

<section class="ui-page ui-scope campo-home" data-home-root data-history-key="sgc.home.portal.{{ $user->getKey() }}.{{ $currentTenant?->id ?? 'global' }}">
    @if(!empty($activity))
        @include('dot.shortcuts', ['commands' => ['Agenda de hoje' => 'Minhas ordens de hoje', 'Próxima ordem' => 'Próxima ordem']])
    @endif
    <section class="home-feature home-rings" aria-labelledby="home-greeting">
        <div class="home-welcome">
            <p><i class="ph ph-sun-horizon" aria-hidden="true"></i> {{ today($currentTenant?->timezone ?: config('app.timezone'))->locale('pt_BR')->translatedFormat('l, d \\d\\e F') }}</p>
            <h2 id="home-greeting">Olá, {{ $firstName }}</h2>
            @if($currentTenant)
                <div class="home-welcome-org">{{ $currentTenant->name }}</div>
            @endif
        </div>
        @if($currentTenant || $isSystemContext)
            <a class="home-switch-org" href="{{ route('tenant.select') }}"><i class="ph ph-arrows-left-right" aria-hidden="true"></i>{{ $currentTenant ? 'Trocar organização' : 'Ver organizações' }}</a>
        @endif
        @if($currentTenant)
            <div class="home-lume-bar dot-shortcuts" hidden>
                <button type="button" data-dot-start="Ajuda"><i class="ph ph-waveform"></i> Pergunte ao Lume</button>
                <a href="#home-tools"><i class="ph ph-squares-four"></i> Ferramentas</a>
            </div>
        @endif
    </section>

    @if($suggestedPortals->isNotEmpty())
        <section class="home-block home-quick" aria-labelledby="home-quick-title" data-home-quick>
            <div class="home-block-head">
                <h2 id="home-quick-title">Acesso rápido</h2>
                <a class="home-link" href="#home-tools">Ver todas <i class="ph ph-arrow-right" aria-hidden="true"></i></a>
            </div>
            <nav class="home-quickrail" aria-label="Acessos rápidos">
                @foreach($suggestedPortals as $portal)
                    @php
                        [$label, $icon] = $portalTiles[$portal['key'] ?? '']
                            ?? [$portal['name'], $portalIcons[$portal['icon'] ?? ''] ?? 'ph-squares-four'];
                    @endphp
                    <a @class(['home-quickitem', 'home-rings' => $loop->first]) href="{{ $portal['url'] }}" data-home-quick-portal data-portal-key="{{ $portal['key'] }}" @if($loop->index >= 6) hidden @endif>
                        <span class="home-quickicon"><i class="ph-duotone {{ $icon }}" aria-hidden="true"></i></span>
                        <strong>{{ $label }}</strong>
                    </a>
                @endforeach
            </nav>
            @if($suggestedPortals->count() > 3)<span class="home-rail-hint"><i class="ph ph-hand-swipe-left" aria-hidden="true"></i> Deslize para explorar mais</span>@endif
        </section>
    @endif

    <div @class(["home-workspace", "has-activity" => ! empty($activityTabs)])>
        @if($activityTabs)
        <div class="home-activity-stack home-activity home-rings" data-home-activity>
            @if(count($activityTabs) > 1)
                <div class="home-activity-tabs" role="tablist" aria-label="Atividade">
                    @foreach($activityTabs as $key => $label)
                        <button type="button" role="tab" id="home-tab-{{ $key }}" aria-controls="home-panel-{{ $key }}"
                            aria-selected="{{ $key === $initialTab ? 'true' : 'false' }}" tabindex="{{ $key === $initialTab ? 0 : -1 }}">{{ $label }}</button>
                    @endforeach
                </div>
            @endif
        @if(! empty($deliveries))
            <section id="home-panel-deliveries" @if(count($activityTabs) > 1) role="tabpanel" @endif data-hub-delivery-chart="{{ route('hub.deliveries.month', $currentTenant->id) }}" aria-labelledby="home-delivery-title">
                <header class="home-block-head">
                    <h2 id="home-delivery-title">{{ $deliveries['title'] }}</h2>
                    <div class="home-delivery-controls">
                        <button type="button" data-delivery-back aria-label="Mês anterior" title="Mês anterior"><i class="ph ph-caret-left" aria-hidden="true"></i></button>
                        <button type="button" data-delivery-forward aria-label="Próximo mês" title="Próximo mês"><i class="ph ph-caret-right" aria-hidden="true"></i></button>
                    </div>
                </header>
                <div class="home-delivery-scroll" data-delivery-scroll tabindex="0" role="region" aria-label="Gráfico mensal de entregas">
                    @include('hub.delivery-month', ['month' => $deliveries])
                </div>
                <p class="home-muted home-chart-caption" data-chart-caption aria-live="polite"></p>
                <p class="home-muted home-delivery-status" data-delivery-status role="status"></p>
                @unless($navigationUrls->contains($deliveries['url']) || $quickLinks->contains('url', $deliveries['url']))
                    <a class="home-link" href="{{ $deliveries['url'] }}">Ver entregas <i class="ph ph-arrow-right" aria-hidden="true"></i></a>
                @endunless
            </section>
        @endif
        @if(! empty($activity))
            <section id="home-panel-agenda" data-agenda-url="{{ route('hub.agenda', $currentTenant->id) }}" @if(count($activityTabs) > 1) role="tabpanel" @endif aria-labelledby="home-activity-title" @if($initialTab !== 'agenda') hidden @endif>
                <div data-agenda-content>@include('hub.agenda')</div>
                <p class="home-muted" data-agenda-status role="status"></p>
            </section>
        @endif
            @if($hasFinance)
                <section id="home-panel-finance" @if(count($activityTabs) > 1) role="tabpanel" aria-labelledby="home-tab-finance" @else aria-label="Financeiro" @endif @if($initialTab !== 'finance') hidden @endif
                    data-home-finance-url="{{ route('hub.finances', $currentTenant->id) }}">
                    <div data-home-finance-content>@include('hub.finance-placeholder')</div>
                    <p class="home-muted" data-home-finance-status role="status"></p>
                    <button class="home-link" type="button" data-home-finance-retry hidden>Tentar novamente</button>
                </section>
            @endif
        </div>
        @endif
        <section class="home-directory" id="home-tools" aria-labelledby="home-tools-title">
            <div class="home-dir-top">
                <div class="home-dir-title">
                    <h2 id="home-tools-title">Ferramentas</h2>
                    <span class="home-count" data-home-results-label>{{ $portals->count() }} acessos</span>
                </div>
                @if($portals->isNotEmpty())
                    <div class="home-searchrow">
                        <div class="home-search">
                            <i class="ph ph-magnifying-glass" aria-hidden="true"></i>
                            <input id="home-tool-search" type="search" placeholder="Buscar serviços, entregas, financeiro..." autocomplete="off" aria-label="Buscar ferramenta" data-home-search>
                            <button class="home-search-clear" type="button" data-home-search-clear hidden title="Limpar busca" aria-label="Limpar busca"><i class="ph ph-x" aria-hidden="true"></i></button>
                        </div>
                        <nav class="home-areas" aria-label="Categorias de ferramentas">
                            @foreach($portalAreas as $area => $group)
                                @continue(! $portalGroups->has($area))
                                @php $areaIcon = match($area) { 'work' => 'ph-briefcase', 'delivery' => 'ph-package', 'money' => 'ph-wallet', default => 'ph-buildings' }; @endphp
                                <a class="home-area-link" href="#home-area-{{ $area }}"><i class="ph {{ $areaIcon }}" aria-hidden="true"></i>{{ $group }}</a>
                            @endforeach
                        </nav>
                    </div>
                @endif
            </div>
            @if($portals->isNotEmpty())
                <div class="home-portal-groups">
                    @foreach($portalAreas as $area => $group)
                        @continue(! $portalGroups->has($area))
                        <section class="home-portal-group" data-home-portal-group data-home-area="{{ $area }}" id="home-area-{{ $area }}" aria-labelledby="home-group-{{ $area }}">
                            <div class="home-group-heading"><h3 id="home-group-{{ $area }}">{{ $group }}</h3><small>{{ $portalGroups[$area]->count() }} {{ $portalGroups[$area]->count() === 1 ? 'acesso' : 'acessos' }}</small></div>
                            <nav class="home-portals" aria-label="{{ $group }}">
                                @foreach($portalGroups[$area] as $portal)
                                    @php
                                        [$label, $icon] = $portalTiles[$portal['key'] ?? '']
                                            ?? [$portal['name'], $portalIcons[$portal['icon'] ?? ''] ?? 'ph-squares-four'];
                                    @endphp
                                    <a class="home-portal" href="{{ $portal['url'] }}" data-home-portal data-portal-key="{{ $portal['key'] }}" data-search="{{ $group }} {{ $portal['name'] }} {{ $label }} {{ $portal['description'] ?? '' }}">
                                        <span class="home-portal-icon"><i class="ph-duotone {{ $icon }}" aria-hidden="true"></i></span>
                                        <span class="home-portal-copy"><strong>{{ $label }}</strong><small>{{ $portal['description'] ?? '' }}</small></span>
                                    </a>
                                @endforeach
                            </nav>
                        </section>
                    @endforeach
                </div>
                <div class="home-empty" data-home-empty hidden role="status"><i class="ph-duotone ph-magnifying-glass" aria-hidden="true"></i><strong>Nenhuma ferramenta encontrada.</strong><span class="home-muted">Tente outro termo ou limpe a busca.</span></div>
            @else
                <p class="home-muted" style="margin-top:1rem">{{ $error ?? 'Nenhum portal disponível para sua conta nesta organização.' }}</p>
            @endif
        </section>

        <aside class="home-side" aria-label="Recursos da organização" id="home-more">
            @if($hubResources->isNotEmpty())
                <section class="home-side-section" id="hub-screen-resources" aria-labelledby="home-resources-title">
                    <header class="home-block-head"><h2 id="home-resources-title">Recursos da organização</h2></header>
                    <nav class="home-resource-list" aria-label="Recursos da organização">
                        @foreach($hubResources as $resource)
                            <a class="home-resource" href="{{ $resource['url'] }}"><i class="ph {{ $resource['icon'] }}" aria-hidden="true"></i><strong>{{ $resource['label'] }}</strong><i class="ph ph-caret-right" aria-hidden="true"></i></a>
                        @endforeach
                    </nav>
                </section>
            @endif
            @if($quickLinks->isNotEmpty())
                <section class="home-side-section" aria-labelledby="home-shortcuts-title">
                    <header class="home-block-head"><h2 id="home-shortcuts-title">Outros acessos</h2></header>
                    <nav class="home-extra-shortcuts" aria-label="Outros acessos rápidos">
                        @foreach($quickLinks as $link)
                            <a class="home-extra-shortcut" href="{{ $link['url'] }}"><i class="ph {{ $link['icon'] }}" aria-hidden="true"></i>{{ $link['label'] }}</a>
                        @endforeach
                    </nav>
                </section>
            @endif
            @if($hubNews->isNotEmpty())
                <section class="home-side-section" id="hub-news" aria-labelledby="home-news-title">
                    <header class="home-block-head"><h2 id="home-news-title">Mural da organização</h2></header>
                    <ul class="home-news-list">
                        @foreach($hubNews as $news)
                            <li class="home-news-row"><strong>{{ $news['title'] }}</strong>@if(filled($news['description']))<p class="home-muted">{{ $news['description'] }}</p>@endif @if($newsUrl = $normalizeResourceUrl($news['url'] ?? null))<a class="home-link" href="{{ $newsUrl }}">Abrir aviso <i class="ph ph-arrow-right" aria-hidden="true"></i></a>@endif</li>
                        @endforeach
                    </ul>
                </section>
            @endif
            @if($currentTenant)
                <x-hub-disclosure class="home-side-section" id="hub-screen-contact" panel="home-contact-content" label="Dados e contato" icon="ph-address-book">
                    <div class="home-contact-copy">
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
                            @if($contactUrl)<a class="home-resource" href="{{ $contactUrl }}"><i class="ph {{ $icon }}" aria-hidden="true"></i><strong>{{ $label }}</strong><i class="ph ph-caret-right" aria-hidden="true"></i></a>@endif
                        @endforeach
                        @foreach($tenantSocials as $social)
                            <a class="home-resource" href="{{ $social['url'] }}"><i class="ph {{ $social['icon'] }}" aria-hidden="true"></i><strong>{{ $social['label'] }}</strong><i class="ph ph-caret-right" aria-hidden="true"></i></a>
                        @endforeach
                    </nav>
                    @if(!$tenantDocument && !$tenantLocation && !$tenantDescription && !$tenantWhatsappUrl && !$tenantPhoneUrl && !$tenantEmailUrl && !$tenantWebsite && $tenantSocials->isEmpty())
                        <p class="home-muted">A organização ainda não informou canais de contato.</p>
                    @endif
                </x-hub-disclosure>
            @endif
        </aside>
    </div>
</section>
@endsection

@push('scripts')
@if(! empty($deliveries))
<script src="{{ asset('assets/hub-deliveries.js') }}?v=3" defer></script>
@endif
<script>
(() => {
    const home = document.querySelector('[data-home-root]');
    if (!home) return;

    const portals = [...home.querySelectorAll('[data-home-portal]')];
    const quickPortals = [...home.querySelectorAll('[data-home-quick-portal]')];
    const historyKey = `${home.dataset.historyKey}.frequent`;
    const readVisits = () => {
        try {
            const visits = JSON.parse(localStorage.getItem(historyKey));
            return visits && typeof visits === 'object' ? visits : {};
        } catch { return {}; }
    };
    const updateSuggestions = () => {
        if (!quickPortals.length) return;
        const visits = readVisits();
        const count = portal => Number(visits[portal.dataset.portalKey]) || 0;
        const sorted = [...quickPortals].sort((a, b) => count(b) - count(a));
        const rail = quickPortals[0].parentElement;
        sorted.forEach((portal, index) => {
            portal.hidden = index >= 6;
            portal.classList.toggle('home-rings', index === 0);
            rail.append(portal);
        });
    };
    const recordVisit = event => {
        if (event.defaultPrevented || (event.type === 'auxclick' && event.button !== 1)) return;
        const link = event.target.closest('[data-portal-key]');
        if (!link) return;
        const visits = readVisits();
        const key = link.dataset.portalKey;
        try {
            localStorage.setItem(historyKey, JSON.stringify({...visits, [key]: (Number(visits[key]) || 0) + 1}));
        } catch {}
    };
    home.addEventListener('click', recordVisit);
    home.addEventListener('auxclick', recordVisit);
    home.addEventListener('click', event => {
        const toggle = event.target.closest('[data-home-disclosure]');
        if (toggle) {
            const expanded = toggle.getAttribute('aria-expanded') !== 'true';
            toggle.setAttribute('aria-expanded', String(expanded));
            document.getElementById(toggle.getAttribute('aria-controls')).hidden = !expanded;
            return;
        }
        const bar = event.target.closest('[data-chart-bar]');
        if (!bar || bar.closest('[aria-busy="true"]')) return;
        const chart = bar.closest('[data-chart-series], [data-hub-delivery-chart]');
        chart.querySelector('[data-chart-bar][aria-pressed="true"]')?.setAttribute('aria-pressed', 'false');
        bar.setAttribute('aria-pressed', 'true');
        chart.querySelector('[data-chart-caption]').textContent = bar.dataset.chartBar;
    });
    window.addEventListener('pageshow', updateSuggestions);
    updateSuggestions();

    const activity = home.querySelector('[data-home-activity]');
    const tabs = [...(activity?.querySelectorAll('[role="tab"]') ?? [])];
    const finance = activity?.querySelector('[data-home-finance-url]');
    const financeStatus = finance?.querySelector('[data-home-finance-status]');
    const financeRetry = finance?.querySelector('[data-home-finance-retry]');
    const agenda = activity?.querySelector('[data-agenda-url]');
    let financeLoading = false;
    let financeLoaded = false;

    async function fetchChart(url, selector) {
        const response = await fetch(url, { headers: { 'X-Requested-With': 'XMLHttpRequest' } });
        if (!response.ok || response.redirected) throw new Error('Chart unavailable');
        const template = document.createElement('template');
        template.innerHTML = (await response.text()).trim();
        const result = template.content.querySelector(selector);
        if (!result) throw new Error('Unexpected chart response');
        return result;
    }

    async function loadFinance() {
        if (!finance || financeLoading || financeLoaded) return;
        financeLoading = true;
        finance.setAttribute('aria-busy', 'true');
        financeStatus.textContent = '';
        financeRetry.hidden = true;
        try {
            const summary = await fetchChart(finance.dataset.homeFinanceUrl, '[data-hub-finances]');
            finance.querySelector('[data-home-finance-content]').replaceChildren(summary);
            alignFinanceSeries(summary);
            financeLoaded = true;
            financeStatus.textContent = '';
        } catch {
            financeStatus.textContent = 'Não foi possível carregar os valores.';
            financeRetry.hidden = false;
        } finally {
            financeLoading = false;
            finance.setAttribute('aria-busy', 'false');
        }
    }

    const selectTab = selected => {
        tabs.forEach(tab => {
            const active = tab === selected;
            const panel = document.getElementById(tab.getAttribute('aria-controls'));
            tab.setAttribute('aria-selected', String(active));
            tab.tabIndex = active ? 0 : -1;
            panel.hidden = !active;
            if (active && finance && panel === finance) {
                if (financeLoaded) alignFinanceSeries(finance);
                else loadFinance();
            }
        });
    };
    tabs.forEach((tab, index) => {
        tab.addEventListener('click', () => selectTab(tab));
        tab.addEventListener('keydown', event => {
            const target = { ArrowLeft: (index + tabs.length - 1) % tabs.length, ArrowRight: (index + 1) % tabs.length,
                Home: 0, End: tabs.length - 1 }[event.key];
            if (target === undefined) return;
            event.preventDefault();
            tabs[target].focus();
            selectTab(tabs[target]);
        });
    });
    financeRetry?.addEventListener('click', loadFinance);
    if (finance && !finance.hidden) loadFinance();

    const selectFinanceSeries = (root, value) => {
        const series = [...root.querySelectorAll('[data-finance-series]')];
        if (!series.some(item => item.dataset.financeSeries === value)) return;
        series.forEach(item => { item.hidden = item.dataset.financeSeries !== value; });
    };
    function alignFinanceSeries(root) {
        const plot = root.querySelector('[data-finance-series]:not([hidden]) .home-finance-days');
        const movement = plot?.querySelector('[data-finance-movement]');
        if (!movement || !plot.clientWidth || plot.dataset.positioned) return;
        const offset = movement.getBoundingClientRect().left - plot.getBoundingClientRect().left;
        plot.scrollLeft += Math.max(0, offset - plot.clientWidth / 4);
        plot.dataset.positioned = 'true';
    }
    finance?.addEventListener('change', event => {
        if (!event.target.matches('[data-finance-select]')) return;
        const root = event.target.closest('[data-finance-month-result]');
        selectFinanceSeries(root, event.target.value);
        alignFinanceSeries(root);
        root.querySelector('[data-finance-series]:not([hidden]) select')?.focus({ preventScroll: true });
    });

    function bindPeriod(panel, { endpoint, content, status, param, resultSelector }) {
        const visibleStrip = '[data-period-scroll]:not([hidden] *)';
        const atEdge = (strip, direction) => direction < 0 ? strip.scrollLeft < 2
            : strip.scrollWidth - strip.clientWidth - strip.scrollLeft < 2;
        let lastWheel = -Infinity;
        let touchStart;

        async function loadPeriod(button, strip = null) {
            if (!button?.dataset.chartPeriod) return;
            const chart = panel.querySelector(content);
            if (chart.getAttribute('aria-busy') === 'true') return;
            chart.setAttribute('aria-busy', 'true');
            const placeholderDelay = window.setTimeout(() => chart.setAttribute('data-chart-loading', ''), 160);
            status.textContent = '';
            try {
                const url = new URL(endpoint, window.location.href);
                url.searchParams.set(param, button.dataset.chartPeriod);
                const result = await fetchChart(url, resultSelector);
                const selection = chart.querySelector('[data-finance-series]:not([hidden])')?.dataset.financeSeries;
                if (selection) selectFinanceSeries(result, selection);
                const active = document.activeElement;
                chart.replaceChildren(result);
                if (strip) {
                    const newStrip = result.querySelector(visibleStrip);
                    if (newStrip) {
                        newStrip.scrollLeft = button.dataset.periodDirection === '-1' ? newStrip.scrollWidth : 0;
                        newStrip.dataset.positioned = 'true';
                        if (strip.contains(active)) newStrip.focus({ preventScroll: true });
                    }
                } else if (param === 'month') alignFinanceSeries(result);
                if (active === button) {
                    const controls = [...result.querySelectorAll('[data-chart-period]:not(:disabled)')];
                    (controls.find(control => control.getAttribute('aria-label') === button.getAttribute('aria-label')) ?? controls[0])?.focus({ preventScroll: true });
                }
            } catch {
                status.textContent = 'Não foi possível carregar o período. Tente novamente.';
            } finally {
                window.clearTimeout(placeholderDelay);
                chart.removeAttribute('data-chart-loading');
                chart.removeAttribute('aria-busy');
            }
        }

        const stepAtEdge = (strip, direction) => {
            if (!strip || !atEdge(strip, direction)) return false;
            const button = panel.querySelector(`[data-period-direction="${direction}"]:not(:disabled)`);
            if (!button) return false;
            loadPeriod(button, strip);
            return true;
        };
        panel.addEventListener('click', event => loadPeriod(event.target.closest('[data-chart-period]')));
        panel.addEventListener('wheel', event => {
            const strip = event.target.closest(visibleStrip);
            const delta = event.shiftKey ? event.deltaX || event.deltaY : event.deltaX;
            if (!strip || !delta || (!event.shiftKey && Math.abs(delta) <= Math.abs(event.deltaY))) return;
            if (event.timeStamp - lastWheel > 180 && stepAtEdge(strip, Math.sign(delta))) event.preventDefault();
            lastWheel = event.timeStamp;
        }, { passive: false });
        panel.addEventListener('touchstart', event => {
            const strip = event.target.closest(visibleStrip);
            const touch = event.touches[0];
            touchStart = strip && event.touches.length === 1 && { strip, x: touch.clientX, y: touch.clientY,
                left: atEdge(strip, -1), right: atEdge(strip, 1) };
        }, { passive: true });
        panel.addEventListener('touchend', event => {
            const start = touchStart;
            touchStart = null;
            if (!start) return;
            const touch = event.changedTouches[0];
            const delta = start.x - touch.clientX;
            if (Math.abs(delta) > Math.max(40, Math.abs(start.y - touch.clientY)) && (delta < 0 ? start.left : start.right)) {
                stepAtEdge(start.strip, Math.sign(delta));
            }
        }, { passive: true });
        panel.addEventListener('touchcancel', () => { touchStart = null; }, { passive: true });
        panel.addEventListener('keydown', event => {
            const strip = event.target.closest(visibleStrip);
            const direction = { ArrowLeft: -1, ArrowRight: 1 }[event.key];
            if (direction && stepAtEdge(strip, direction)) event.preventDefault();
        });
    }

    if (agenda) bindPeriod(agenda, { endpoint: agenda.dataset.agendaUrl, content: '[data-agenda-content]',
        status: agenda.querySelector('[data-agenda-status]'), param: 'week', resultSelector: '[data-agenda-result]' });
    if (finance) bindPeriod(finance, { endpoint: finance.dataset.homeFinanceUrl, content: '[data-finance-history]',
        status: financeStatus, param: 'month', resultSelector: '[data-finance-month-result]' });

    const normalize = value => String(value ?? '').normalize('NFD').replace(/[\u0300-\u036f]/g, '').toLocaleLowerCase('pt-BR');
    const search = home.querySelector('[data-home-search]');
    const clear = home.querySelector('[data-home-search-clear]');
    const resultsLabel = home.querySelector('[data-home-results-label]');
    const quick = home.querySelector('[data-home-quick]');
    const areas = home.querySelector('.home-areas');
    if (search) {
        const groups = [...home.querySelectorAll('[data-home-portal-group]')];
        const empty = home.querySelector('[data-home-empty]');
        const runSearch = () => {
            const query = normalize(search.value.trim());
            let matches = 0;
            portals.forEach(portal => {
                const found = normalize(portal.dataset.search).includes(query);
                portal.hidden = !found;
                if (found) matches++;
            });
            groups.forEach(group => { group.hidden = !group.querySelector('[data-home-portal]:not([hidden])'); });
            if (empty) empty.hidden = matches !== 0;
            if (clear) clear.hidden = query === '';
            if (quick) quick.hidden = query !== '';
            if (areas) areas.hidden = query !== '';
            if (resultsLabel) resultsLabel.textContent = query ? `${matches} ${matches === 1 ? 'resultado' : 'resultados'}` : `${portals.length} acessos`;
        };
        search.addEventListener('input', runSearch);
        clear?.addEventListener('click', () => { search.value = ''; runSearch(); search.focus(); });
        document.addEventListener('keydown', event => {
            if ((event.ctrlKey || event.metaKey) && event.key.toLowerCase() === 'k') {
                event.preventDefault();
                document.getElementById('home-tools')?.scrollIntoView({behavior:'smooth',block:'start'});
                search.focus({preventScroll:true});
            }
            if (event.key === 'Escape' && document.activeElement === search && search.value) {
                search.value = ''; runSearch();
            }
        });
    }
})();
</script>
@endpush
