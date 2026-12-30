@extends('layouts.campo')

@section('title', 'Início')
@section('page-title', 'Início')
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
    $portalPriority = array_flip([
        'provider', 'member', 'product-prices', 'member-cards',
        'delivery', 'pre-distributions', 'service-management', 'finance',
        'accounting', 'secretary', 'drive', 'administration',
        'cashier', 'buyer', 'delivery-viewer', 'contributions', 'system',
    ]);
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

    $quickLabels = [
        'provider' => ['Prestador', 'ph-briefcase'],
        'member' => ['Membro', 'ph-users-three'],
        'product-prices' => ['Produtos', 'ph-tag'],
        'member-cards' => ['Carteirinhas', 'ph-identification-card'],
        'delivery' => ['Entregas', 'ph-package'],
        'pre-distributions' => ['Pré-dist.', 'ph-clipboard-text'],
        'delivery-viewer' => ['Consultar', 'ph-list-magnifying-glass'],
        'service-management' => ['Serviços', 'ph-wrench'],
        'finance' => ['Financeiro', 'ph-wallet'],
        'contributions' => ['Mensalid.', 'ph-hand-coins'],
        'accounting' => ['Contábil', 'ph-calculator'],
        'secretary' => ['Secretaria', 'ph-file-text'],
        'drive' => ['Drive', 'ph-folder-open'],
        'administration' => ['Admin', 'ph-shield-check'],
        'cashier' => ['PDV', 'ph-cash-register'],
        'buyer' => ['Compras', 'ph-shopping-bag'],
        'system' => ['Super Admin', 'ph-crown-simple'],
    ];

    $bentoNavigation = \App\Support\PortalNavigation::hub($currentTenant, $portals->first(), $portals->get(1), 'home');
    $hasActivePasskey = $hasActivePasskey ?? ($user->exists
        ? $user->passkeys()
            ->whereNull('revoked_at')
            ->where(fn ($query) => $query->whereNull('expires_at')->orWhere('expires_at', '>', now()))
            ->exists()
        : false);

    $navigationUrls = collect($bentoNavigation['items'])->pluck('url');
    $suggestedPortals = $portals->reject(fn (array $portal) => $navigationUrls->contains($portal['url']))->values();
    if ($suggestedPortals->count() < 7 && $portals->count() > $suggestedPortals->count()) {
        $suggestedUrls = $suggestedPortals->pluck('url');
        $extras = $portals->reject(fn (array $portal) => $suggestedUrls->contains($portal['url']));
        $suggestedPortals = $suggestedPortals->concat($extras)->values();
    }

    $quickLinks = $portals->pluck('shortcut')->filter()->reject(fn (array $link) => $navigationUrls->contains($link['url']))->unique('url')->values();
    $hasFinance = $currentTenant?->id && (($showBillingTotals ?? false) || $portals->contains(fn (array $portal) => in_array($portal['key'] ?? '', ['member', 'provider'], true)));
    $deliveryScope = $deliveryScope ?? ['allowed' => ! empty($deliveries), 'personal' => true, 'can_org' => false, 'can_personal' => ! empty($deliveries), 'scope' => 'personal'];
    $agendaScope = $agendaScope ?? ['allowed' => ! empty($agendaMonth) || ! empty($activity), 'organization' => false, 'can_org' => false, 'can_personal' => ! empty($agendaMonth) || ! empty($activity), 'scope' => 'personal'];
    $orgOverview = $orgOverview ?? null;
    $activityTabs = array_filter([
        'deliveries' => ! empty($deliveries) ? 'Entregas' : null,
        'agenda' => (! empty($agendaMonth) || ! empty($activity)) ? 'Agenda' : null,
        'finance' => $hasFinance ? 'Financeiro' : null,
    ]);
    $initialTab = array_key_first($activityTabs);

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
        return \Illuminate\Support\Str::startsWith($value, ['http://', 'https://']) ? $value : 'https://' . ltrim($value, '/');
    };
    $normalizeResourceUrl = static function ($value): ?string {
        if (blank($value)) return null;
        $value = trim((string) $value);
        if (\Illuminate\Support\Str::startsWith($value, ['http://', 'https://', 'mailto:', 'tel:'])) return $value;
        return \Illuminate\Support\Str::startsWith($value, '/') ? url($value) : url('/' . ltrim($value, '/'));
    };
    $resolveNamedRoute = static function (array $names, array $parameters = []): ?string {
        foreach ($names as $name) {
            if (! \Illuminate\Support\Facades\Route::has($name)) continue;
            try { return route($name, $parameters); } catch (\Throwable) { continue; }
        }
        return null;
    };

    $tenantDescription = $tenantValue(['description', 'about', 'hub.description', 'institutional.description']);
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
    if ($whatsappDigits && ! str_starts_with($whatsappDigits, '55')) $whatsappDigits = '55' . $whatsappDigits;
    $tenantPhoneUrl = $phoneDigits ? 'tel:+' . $phoneDigits : null;
    $tenantWhatsappUrl = $whatsappDigits ? 'https://wa.me/' . $whatsappDigits : null;
    $tenantEmailUrl = $tenantEmail ? 'mailto:' . $tenantEmail : null;

    $tenantRouteParameters = $tenantSlug ? ['tenant' => $tenantSlug] : [];
    $minutesUrl = $resolveNamedRoute(['minutes.index', 'secretary.minutes.index', 'secretariat.minutes.index', 'documents.minutes.index', 'atas.index'], $tenantRouteParameters)
        ?? $normalizeResourceUrl($tenantValue(['hub.links.minutes', 'links.minutes', 'links.atas']));
    $documentsUrl = $resolveNamedRoute(['documents.index', 'secretary.documents.index', 'secretariat.documents.index', 'tenant.documents.index'], $tenantRouteParameters)
        ?? $normalizeResourceUrl($tenantValue(['hub.links.documents', 'links.documents']));
    $eventsUrl = $resolveNamedRoute(['events.index', 'calendar.index', 'tenant.events.index'], $tenantRouteParameters)
        ?? $normalizeResourceUrl($tenantValue(['hub.links.events', 'links.events', 'links.calendar']));

    $hubResources = collect([
        ['label' => 'Atas e reuniões', 'icon' => 'ph-notebook', 'url' => $minutesUrl],
        ['label' => 'Documentos', 'icon' => 'ph-folder-open', 'url' => $documentsUrl],
        ['label' => 'Agenda e eventos', 'icon' => 'ph-calendar-dots', 'url' => $eventsUrl],
    ])->filter(fn (array $resource) => filled($resource['url']))
        ->reject(fn (array $resource) => $navigationUrls->contains($resource['url']) || $portals->contains('url', $resource['url']) || $quickLinks->contains('url', $resource['url']))
        ->unique('url')
        ->values();

    $configuredNews = data_get($tenantSettings, 'hub.news') ?? data_get($tenantSettings, 'hub_news') ?? data_get($tenantSettings, 'news') ?? [];
    if (is_string($configuredNews)) $configuredNews = json_decode($configuredNews, true) ?: [];
    $hubNews = collect(is_iterable($configuredNews) ? $configuredNews : [])
        ->map(static function ($item): ?array {
            $item = is_object($item) ? (array) $item : $item;
            if (! is_array($item) || blank($item['title'] ?? null)) return null;
            return [
                'title' => $item['title'],
                'description' => $item['description'] ?? $item['body'] ?? '',
                'url' => $item['url'] ?? null,
            ];
        })->filter()->values();

    $unreadInit = (int) ($unreadNotifications ?? 0);
    $weatherUrl = $currentTenant?->id && \Illuminate\Support\Facades\Route::has('hub.weather')
        ? route('hub.weather', $currentTenant->id)
        : null;
@endphp

@section('content')
<style>
.home-delivery-month-bar{display:grid;grid-template-columns:36px minmax(0,1fr) 36px;align-items:center;gap:.5rem;margin:.25rem 0 .28rem}
.home-delivery-month-meta{display:flex;align-items:center;justify-content:center;flex-wrap:nowrap;gap:.45rem;min-width:0;text-align:center}
.home-delivery-month-meta strong{font-size:.94rem;font-weight:800;color:var(--ui-color-text,#13251d);white-space:nowrap;overflow:hidden;text-overflow:ellipsis}
.home-cal-summary{margin:0 0 .5rem;text-align:center;font-size:.74rem;font-weight:580;color:var(--ui-color-text-secondary,#4f6459);font-variant-numeric:tabular-nums}
.home-scope-bar{display:flex;align-items:center;justify-content:flex-start;gap:.4rem;margin:0 0 .5rem;flex-wrap:wrap}
.home-scope-toggle{display:inline-flex;padding:2px;border-radius:999px;border:1px solid var(--ui-color-border,#d5e0d8);background:var(--ui-color-surface-soft,#f2f6f3);gap:2px}
.home-scope-toggle button{min-height:28px;padding:0 .72rem;border:0;border-radius:999px;background:transparent;color:var(--ui-color-text-secondary,#4f6459);font-size:.72rem;font-weight:720;cursor:pointer;white-space:nowrap;transition:background-color .15s ease,color .15s ease}
.home-scope-toggle button.is-active{background:var(--theme-gradient-brand,var(--ui-color-primary,#173d32));color:var(--theme-on-emerald,#fff)}
.home-org-overview{display:grid;grid-template-columns:repeat(auto-fit,minmax(130px,1fr));gap:.5rem}
.home-org-stat{display:flex;align-items:center;gap:.62rem;padding:.72rem .82rem;border-radius:16px;border:1px solid var(--ui-color-border,#d5e0d8);background:var(--ui-color-surface,#fff);color:var(--ui-color-text,#13251d);text-decoration:none;box-shadow:var(--ui-shadow-xs,0 2px 8px rgb(15 41 31/.04));transition:transform .14s ease,border-color .14s ease}
a.home-org-stat:hover{transform:translateY(-1px);border-color:var(--theme-emerald-border,var(--ui-color-border-strong,#b8cabd))}
.home-org-stat__icon{display:grid;place-items:center;width:36px;height:36px;border-radius:11px;background:var(--theme-emerald-soft,var(--ui-color-primary-soft,#eef4f0));color:var(--theme-emerald-a,var(--ui-color-primary,#173d32));font-size:1.15rem;flex:0 0 auto}
:is(html.dark,[data-theme="dark"]) .home-org-stat__icon{color:var(--theme-accent,#cfe866)}
.home-org-stat__copy{min-width:0;display:grid;line-height:1.15}
.home-org-stat__copy strong{font-size:1.08rem;font-weight:820;font-variant-numeric:tabular-nums}
.home-org-stat__copy small{font-size:.7rem;color:var(--ui-color-text-secondary,#4f6459);overflow:hidden;text-overflow:ellipsis;white-space:nowrap}
@media (max-width: 480px){
    .home-org-overview{grid-template-columns:repeat(2,minmax(0,1fr))}
}
@media (min-width: 768px){
    .home-delivery-month-bar{grid-template-columns:38px minmax(190px,260px) 38px;justify-content:center;gap:.65rem}
}
@media (min-width: 900px){
    .home-org-overview{grid-template-columns:repeat(4,minmax(0,1fr));gap:.75rem}
    .home-org-stat{padding:.9rem 1.05rem}
    .home-org-stat__copy strong{font-size:1.25rem}
}
@media (min-width: 960px){
    .home-cal-grid{grid-template-rows:repeat(6,56px);gap:6px}
    .home-cal-cell{border-radius:12px;font-size:.9rem;gap:4px}
    .home-cal-badge{font-size:.68rem;padding:2px 7px}
}
.home-delivery-today{min-height:24px;padding:0 .52rem;border-radius:999px;border:1px solid var(--theme-emerald-border,var(--ui-color-border,#d5e0d8));background:var(--theme-emerald-soft,var(--ui-color-surface-soft,#eef4f0));color:var(--theme-emerald-a,var(--ui-color-primary,#173d32));font-size:.68rem;font-weight:760;cursor:pointer;line-height:1;flex:0 0 auto}
:is(html.dark,[data-theme="dark"]) .home-delivery-today{color:var(--theme-accent,#cfe866)}
.home-delivery-month-bar > button{display:grid;place-items:center;width:36px;height:36px;padding:0;border:1px solid var(--ui-color-border,#d5e0d8);border-radius:10px;background:var(--ui-color-surface,#fff);color:var(--ui-color-text,#13251d);cursor:pointer;transition:background-color .14s ease,border-color .14s ease}
.home-delivery-month-bar > button:hover:not(:disabled){background:var(--ui-color-surface-soft,#f0f5f1);border-color:var(--ui-color-border-strong,#b8cabd)}
.home-delivery-month-bar > button:disabled{opacity:.42;cursor:default}
.home-delivery-cal-host .home-delivery-month-label{display:none}
.home-delivery-head{display:flex;align-items:center;justify-content:space-between;gap:.5rem;margin-bottom:.25rem;flex-wrap:nowrap}
.home-delivery-head h2{font-size:.96rem;white-space:nowrap;overflow:hidden;text-overflow:ellipsis}
.home-view-toggle{position:relative;display:inline-grid;grid-template-columns:1fr 1fr;padding:3px;border-radius:10px;background:var(--ui-color-surface-soft,#eef4f0);border:1px solid var(--ui-color-border,#d5e0d8);isolation:isolate;flex:0 0 auto}
.home-view-slider{position:absolute;z-index:0;top:3px;bottom:3px;left:3px;width:calc(50% - 3px);border-radius:7px;background:var(--theme-gradient-brand,var(--ui-color-primary,#173d32));box-shadow:var(--ui-shadow-xs,0 2px 6px rgb(0 0 0/.12));transition:transform .24s cubic-bezier(.22,.85,.32,1);pointer-events:none}
.home-view-toggle[data-active-mode="charts"] .home-view-slider{transform:translateX(100%)}
.home-view-toggle button{position:relative;z-index:1;display:inline-flex;align-items:center;justify-content:center;gap:.28rem;min-height:32px;padding:0 .62rem;border:0;border-radius:7px;background:transparent;color:var(--ui-color-text-secondary,#4f6459);font-size:.74rem;font-weight:720;cursor:pointer;white-space:nowrap;transition:color .2s ease}
.home-view-toggle button.is-active{color:var(--theme-on-emerald,#fff)}
.home-charts-toolbar{display:flex;align-items:center;justify-content:space-between;gap:.5rem;flex-wrap:wrap;margin:.25rem 0 .65rem}
.home-chart-type-toggle{display:inline-flex;padding:2px;border-radius:9px;border:1px solid var(--ui-color-border,#d5e0d8);background:var(--ui-color-surface-soft,#f2f6f3);gap:2px}
.home-chart-type-toggle button{display:inline-flex;align-items:center;gap:.26rem;min-height:28px;padding:0 .55rem;border:0;border-radius:7px;background:transparent;color:var(--ui-color-text-secondary,#4f6459);font-size:.72rem;font-weight:720;cursor:pointer}
.home-chart-type-toggle button.is-active{background:var(--ui-color-surface,#fff);color:var(--ui-color-text,#13251d);box-shadow:var(--ui-shadow-xs)}
.home-delivery-cal-host{width:100%;overflow:hidden;touch-action:pan-y}
.home-delivery-month.is-slide-next{animation:homeCalSlideNext .24s cubic-bezier(.22,.8,.32,1)}
.home-delivery-month.is-slide-prev{animation:homeCalSlidePrev .24s cubic-bezier(.22,.8,.32,1)}
.home-delivery-month.is-fade-in{animation:homeCalFadeIn .2s ease-out}
.home-pane-enter{animation:homePaneEnter .22s cubic-bezier(.22,.8,.32,1)}
@keyframes homeCalSlideNext{from{opacity:.2;transform:translateX(26px)}to{opacity:1;transform:translateX(0)}}
@keyframes homeCalSlidePrev{from{opacity:.2;transform:translateX(-26px)}to{opacity:1;transform:translateX(0)}}
@keyframes homeCalFadeIn{from{opacity:.2;transform:scale(.99)}to{opacity:1;transform:scale(1)}}
@keyframes homePaneEnter{from{opacity:0;transform:translateY(6px)}to{opacity:1;transform:translateY(0)}}
.home-cal-weekdays{display:grid;grid-template-columns:repeat(7,minmax(0,1fr));gap:3px;margin:2px 0 4px;text-align:center;font-size:.67rem;font-weight:760;color:var(--ui-color-text-muted,#5a7064);text-transform:uppercase}
.home-cal-grid{display:grid;grid-template-columns:repeat(7,minmax(0,1fr));grid-template-rows:repeat(6,42px);gap:3px}
.home-cal-cell{position:relative;display:flex;flex-direction:column;align-items:center;justify-content:center;gap:2px;border:1px solid var(--ui-color-border,#dce6df);border-radius:10px;background:var(--ui-color-surface,#fff);color:var(--ui-color-text,#13251d);font-size:.82rem;font-weight:650;cursor:pointer;padding:0;transition:transform .14s ease,border-color .14s ease,box-shadow .14s ease}
.home-cal-cell.has-delivery:not(.is-outside):hover{transform:translateY(-1px);box-shadow:0 6px 14px rgb(15 41 31/.1)}
.home-cal-cell.has-delivery:not(.is-outside):active{transform:scale(.95)}
.home-cal-cell.is-outside{opacity:.34;background:var(--ui-color-surface-soft,#f2f6f3)}
.home-cal-cell.is-today{border:2px solid var(--ui-color-primary,#173d32);font-weight:800}
.home-cal-cell.heat-1{background:color-mix(in srgb,var(--ui-color-success,#219653) 18%,var(--ui-color-surface,#fff));border-color:color-mix(in srgb,var(--ui-color-success,#219653) 38%,var(--ui-color-border,#d5e0d8))}
.home-cal-cell.heat-2{background:color-mix(in srgb,var(--theme-emerald-a,#165b42) 30%,var(--ui-color-surface,#fff));border-color:var(--theme-emerald-a,#165b42);color:#0e2f22}
.home-cal-cell.heat-3{background:var(--theme-gradient-brand,linear-gradient(135deg,#173d32,#22b57e));border-color:var(--theme-emerald-b,#0f3f2e);color:var(--theme-on-emerald,#fff)}
:is(html.dark,[data-theme="dark"]) .home-cal-cell.heat-2{color:#eef7f2}
.home-cal-cell[aria-pressed="true"]{outline:2px solid var(--theme-accent,#cfe866);outline-offset:1px;transform:scale(.97)}
.home-cal-badge{font-size:.62rem;font-weight:800;line-height:1;padding:1px 5px;border-radius:999px;background:rgba(255,255,255,.92);color:#173d32}
.home-cal-cell.heat-3 .home-cal-badge{background:var(--theme-accent,#cfe866);color:#173c2e}
.home-cal-legend{display:flex;flex-wrap:wrap;gap:8px;margin-top:8px;font-size:.71rem;color:var(--ui-color-text-muted,#5a7064)}
.home-cal-legend span{display:inline-flex;align-items:center;gap:4px}
.home-cal-legend .swatch{width:10px;height:10px;border-radius:3px;border:1px solid var(--ui-color-border,#d5e0d8);display:inline-block}
.home-cal-legend .swatch.heat-1{background:color-mix(in srgb,var(--ui-color-success,#219653) 22%,transparent)}
.home-cal-legend .swatch.heat-2{background:color-mix(in srgb,var(--theme-emerald-a,#165b42) 45%,transparent)}
.home-cal-legend .swatch.heat-3{background:var(--theme-emerald-a,#165b42)}
.home-period-chips{display:flex;flex-wrap:wrap;gap:5px;margin:0}
.home-period-chips button{min-height:30px;padding:0 10px;border-radius:999px;border:1px solid var(--ui-color-border,#d5e0d8);background:var(--ui-color-surface-soft,#f2f6f3);color:var(--ui-color-text-secondary,#4f6459);font-size:.73rem;font-weight:720;cursor:pointer;transition:background-color .15s ease,color .15s ease,border-color .15s ease}
.home-period-chips button.is-active{background:var(--theme-gradient-brand,var(--ui-color-primary,#173d32));border-color:transparent;color:var(--theme-on-emerald,#fff)}
.home-analytics-kpis{display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:7px;margin-bottom:9px}
.home-analytics-kpi{padding:9px 10px;border-radius:12px;background:var(--ui-color-surface-soft,#f2f6f3);border:1px solid var(--ui-color-border,#d5e0d8)}
.home-analytics-kpi small{display:block;font-size:.71rem;color:var(--ui-color-text-muted,#5a7064)}
.home-analytics-kpi strong{display:block;font-size:1.04rem;font-weight:800;color:var(--ui-color-text,#13251d);font-variant-numeric:tabular-nums}
.home-analytics-skeleton{display:grid;gap:8px}
.home-chart-card{padding:11px 12px;border-radius:14px;border:1px solid var(--ui-color-border,#d5e0d8);background:var(--ui-color-surface,#fff);margin-bottom:9px}
.home-chart-card-head{display:flex;align-items:baseline;justify-content:space-between;gap:.5rem;margin-bottom:6px}
.home-chart-card h3{margin:0 0 6px;font-size:.84rem;font-weight:760;color:var(--ui-color-text,#13251d)}
.home-chart-card-head h3{margin:0}
.home-chart-bars-svg{width:100%;height:158px;display:block}
.home-line-point{cursor:pointer;outline:none}
.home-line-point .home-line-dot{transition:r .15s ease,fill .15s ease}
.home-line-point.is-selected .home-line-dot{r:6.5;fill:var(--theme-accent,#cfe866);stroke:var(--ui-color-primary,#173d32);stroke-width:2.5}
.home-prod-list{display:grid;gap:7px}
.home-prod-row{display:grid;grid-template-columns:minmax(0,1fr) auto;gap:4px 8px;font-size:.8rem}
.home-prod-row strong{overflow:hidden;text-overflow:ellipsis;white-space:nowrap}
.home-prod-track{grid-column:1/-1;height:8px;border-radius:999px;background:var(--ui-color-surface-soft,#edf3ef);overflow:hidden}
.home-prod-track i{display:block;height:100%;border-radius:999px}
.home-status-pills{display:flex;flex-wrap:wrap;gap:6px;margin-top:8px}
.home-status-pill{display:inline-flex;align-items:center;gap:5px;padding:4px 10px;border-radius:999px;font-size:.73rem;font-weight:700;background:var(--ui-color-surface-soft,#f2f6f3)}
.home-status-pill i{width:8px;height:8px;border-radius:50%;display:inline-block}

/* Modal / Sheet de entregas do dia */
.home-day-dialog{position:fixed;inset:0;width:100%;max-width:none;height:100%;max-height:none;margin:0;padding:16px;border:0;background:transparent;overflow:auto}
.home-day-dialog:not([open]){display:none}
.home-day-dialog[open]{display:grid;place-items:center}
.home-day-dialog::backdrop{background:var(--ui-color-backdrop,rgb(14 32 25/.54));backdrop-filter:blur(6px);-webkit-backdrop-filter:blur(6px)}
.home-day-panel{position:relative;display:flex;flex-direction:column;width:min(100%,560px);max-height:min(86dvh,680px);overflow:hidden;border:1px solid var(--ui-color-border);border-radius:24px;background:var(--ui-color-surface);color:var(--ui-color-text);box-shadow:var(--ui-shadow-lg);animation:homeDayModalIn .2s cubic-bezier(.22,.85,.32,1)}
@keyframes homeDayModalIn{from{opacity:0;transform:translateY(14px) scale(.98)}to{opacity:1;transform:translateY(0) scale(1)}}
@keyframes homeDaySheetIn{from{opacity:.5;transform:translateY(42px)}to{opacity:1;transform:translateY(0)}}
.home-day-sheet-handle{display:none;width:42px;height:4.5px;margin:10px auto 2px;border-radius:999px;background:color-mix(in srgb,var(--ui-color-text-muted) 42%,transparent)}
.home-day-head{display:grid;grid-template-columns:auto minmax(0,1fr) auto;align-items:center;gap:.75rem;padding:1rem 1.15rem;border-bottom:1px solid var(--ui-color-border)}
.home-day-head-icon{display:grid;place-items:center;width:42px;height:42px;border-radius:12px;background:var(--theme-emerald-soft,var(--ui-color-primary-soft));color:var(--theme-emerald-a,var(--ui-color-primary));font-size:1.25rem}
:is(html.dark,[data-theme="dark"]) .home-day-head-icon{color:var(--theme-accent,#cfe866)}
.home-day-head h2{margin:0;font-size:1.02rem;font-weight:800;line-height:1.2}
.home-day-head p{margin:.15rem 0 0;font-size:.8rem;color:var(--ui-color-text-secondary)}
.home-day-close{display:grid;place-items:center;width:36px;height:36px;border:1px solid var(--ui-color-border);border-radius:999px;background:var(--ui-color-surface-soft);color:var(--ui-color-text-secondary);cursor:pointer;font-size:1rem}
.home-day-close:hover{border-color:var(--ui-color-primary);color:var(--ui-color-text)}
.home-day-body{flex:1 1 auto;min-height:120px;overflow-y:auto;overscroll-behavior:contain;padding:1rem 1.15rem;display:grid;gap:.75rem;align-content:start}
.campo-modal-body .home-day-body{flex:0 0 auto;min-height:0;overflow:visible;padding:0}
.home-day-kpis{display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:.5rem}
.home-day-kpi{padding:.65rem .75rem;border-radius:12px;border:1px solid var(--ui-color-border);background:var(--ui-color-surface-soft)}
.home-day-kpi span{display:block;font-size:.74rem;color:var(--ui-color-text-secondary)}
.home-day-kpi strong{display:block;margin-top:.1rem;font-size:1.02rem;font-weight:800;font-variant-numeric:tabular-nums}
.home-day-list{display:grid;gap:.6rem}
.home-day-item{display:grid;grid-template-columns:auto minmax(0,1fr) auto;align-items:start;gap:.75rem;padding:.78rem .85rem;border:1px solid var(--ui-color-border);border-radius:14px;background:var(--ui-color-surface)}
.home-day-thumb{display:grid;place-items:center;width:44px;height:44px;border-radius:12px;border:1px solid var(--ui-color-border);background:var(--ui-color-surface-soft);overflow:hidden;padding:3px;color:var(--ui-color-primary);font-size:1.25rem}
.home-day-thumb img{width:100%;height:100%;object-fit:contain;display:block}
.home-day-copy{min-width:0;display:grid;gap:.18rem}
.home-day-copy strong{font-size:.9rem;font-weight:760;color:var(--ui-color-text);overflow-wrap:anywhere}
.home-day-copy span{font-size:.78rem;color:var(--ui-color-text-secondary);line-height:1.35}
.home-day-copy small{font-size:.74rem;color:var(--ui-color-text-muted);line-height:1.35}
.home-day-side{display:grid;justify-items:end;gap:.3rem;text-align:right}
.home-day-qty{font-size:.9rem;font-weight:800;font-variant-numeric:tabular-nums;white-space:nowrap}
.home-day-badge{display:inline-flex;align-items:center;gap:.25rem;padding:.15rem .52rem;border-radius:999px;font-size:.7rem;font-weight:760;background:var(--ui-color-surface-soft);color:var(--ui-color-text-secondary);white-space:nowrap}
.home-day-badge.is-approved{background:var(--ui-color-success-soft);color:var(--ui-color-success-strong,var(--ui-color-success))}
.home-day-badge.is-pending{background:var(--ui-color-warning-soft);color:var(--ui-color-warning-strong,var(--ui-color-warning))}
.home-day-badge.is-rejected,.home-day-badge.is-cancelled{background:var(--ui-color-danger-soft);color:var(--ui-color-danger-strong,var(--ui-color-danger))}
.home-day-item-link{grid-column:2/-1;justify-self:start;display:inline-flex;align-items:center;gap:.3rem;font-size:.78rem;font-weight:700;color:var(--theme-emerald-a,var(--ui-color-primary));text-decoration:none}
:is(html.dark,[data-theme="dark"]) .home-day-item-link{color:var(--theme-accent,#cfe866)}
.home-day-foot{display:flex;flex-wrap:wrap;justify-content:flex-end;gap:.5rem;padding:.85rem 1.15rem;border-top:1px solid var(--ui-color-border);background:var(--ui-color-surface-soft)}
.home-day-btn{display:inline-flex;align-items:center;justify-content:center;gap:.4rem;min-height:42px;padding:.5rem .95rem;border:1px solid var(--ui-color-border-strong,var(--ui-color-border));border-radius:12px;background:var(--ui-color-surface);color:var(--ui-color-text);font-size:.82rem;font-weight:740;text-decoration:none;cursor:pointer}
.home-day-btn.is-primary{border-color:transparent;background:var(--theme-gradient-brand,var(--ui-color-primary));color:var(--theme-on-emerald,#fff);box-shadow:var(--ui-shadow-primary,none)}
.home-day-skeleton{height:64px;border-radius:14px;background:var(--ui-color-surface-soft);animation:homeDayPulse 1.1s ease-in-out infinite alternate}
@keyframes homeDayPulse{to{opacity:.48}}
@media (max-width: 640px){
    .home-day-dialog{padding:0;place-items:end center}
    .home-day-dialog[open]{place-items:end center}
    .home-day-panel{width:100%;max-height:86dvh;border-radius:26px 26px 0 0;border-bottom:0;animation:homeDaySheetIn .24s cubic-bezier(.22,.85,.32,1)}
    .home-day-sheet-handle{display:block}
    .home-day-foot{padding-bottom:max(.95rem,env(safe-area-inset-bottom))}
    .home-day-foot .home-day-btn{flex:1 1 140px}
}
@media (prefers-reduced-motion: reduce){
    .home-view-slider,.home-delivery-month,.home-pane-enter,.home-day-panel,.home-day-skeleton,.home-cal-cell{animation:none !important;transition:none !important}
}
.home-passkey-prompt{display:grid;grid-template-columns:auto minmax(0,1fr);gap:.75rem;align-items:start;padding:.85rem .95rem;border:1px solid color-mix(in srgb,var(--ui-color-primary,#173d32) 22%,var(--ui-color-border,#d5e0d8));border-radius:16px;background:linear-gradient(135deg,color-mix(in srgb,var(--ui-color-primary,#173d32) 6%,var(--ui-color-surface,#fff)),var(--ui-color-surface,#fff));box-shadow:var(--ui-shadow-xs,0 2px 10px rgb(15 41 31/.05))}
.home-passkey-prompt[hidden]{display:none !important}
.home-passkey-icon{display:grid;place-items:center;width:40px;height:40px;border-radius:12px;background:var(--theme-emerald-soft,var(--ui-color-primary-soft));color:var(--theme-emerald-a,var(--ui-color-primary));font-size:1.35rem;flex:0 0 auto}
:is(html.dark,[data-theme="dark"]) .home-passkey-icon{color:var(--theme-accent,#cfe866)}
.home-passkey-copy h3{margin:0;font-size:.92rem;font-weight:800;color:var(--ui-color-text,#13251d)}
.home-passkey-copy p{margin:.15rem 0 0;font-size:.8rem;line-height:1.4;color:var(--ui-color-text-secondary,#4f6459)}
.home-passkey-actions{grid-column:1/-1;display:flex;flex-wrap:wrap;gap:.5rem;margin-top:.1rem}
.home-passkey-actions .home-day-btn{min-height:38px;flex:1 1 130px}
</style>

<section class="ui-page ui-scope campo-home campo-home--dashboard" data-home-root data-history-key="sgc.home.portal.{{ $user->getKey() }}.{{ $currentTenant?->id ?? 'global' }}">
    @if(!empty($activity))
        @include('dot.shortcuts', ['commands' => ['Agenda de hoje' => 'Minhas ordens de hoje', 'Próxima ordem' => 'Próxima ordem']])
    @endif

    {{-- 1. Hero verde com Previsão do Tempo + Central de Acesso Rápido e Notificações --}}
    <section class="home-feature home-feature--hub home-rings" aria-labelledby="home-greeting">
        <div class="home-hero-top">
            <div class="home-welcome">
                <h2 id="home-greeting">Olá, {{ $firstName }}</h2>
                <p class="home-welcome-date">
                    <i class="ph ph-sun-horizon" aria-hidden="true"></i>
                    {{ today($currentTenant?->timezone ?: config('app.timezone'))->locale('pt_BR')->translatedFormat('l, d \\d\\e F') }}
                </p>
                @if($currentTenant)
                    <span class="home-welcome-org">{{ $currentTenant->name }}</span>
                @endif
            </div>

            @if($weatherUrl)
                <button
                    type="button"
                    class="home-weather-chip"
                    data-hub-weather
                    data-weather-url="{{ $weatherUrl }}"
                    aria-haspopup="dialog"
                    aria-controls="home-weather-dialog"
                    aria-label="Ver previsão do tempo"
                >
                    <span class="home-weather-chip__icon" data-weather-icon-wrap aria-hidden="true">
                        <i class="ph-duotone ph-cloud-sun" data-weather-icon></i>
                    </span>
                    <span class="home-weather-chip__copy">
                        <strong data-weather-temp>--°</strong>
                        <small data-weather-summary>Carregando tempo…</small>
                    </span>
                </button>
            @endif
        </div>

        <nav class="home-hero-hubbar" aria-label="Central de acesso e avisos">
            @if($tenantSlug)
                <a class="home-hub-pill" href="{{ route('notifications.index', ['tenant' => $tenantSlug]) }}">
                    <i class="ph-duotone ph-bell-ringing" aria-hidden="true"></i>
                    <span data-home-notice-summary>
                        @if($unreadInit > 0)
                            {{ $unreadInit }} {{ $unreadInit === 1 ? 'aviso' : 'avisos' }}
                        @else
                            Notificações
                        @endif
                    </span>
                </a>
                <a class="home-hub-pill" href="{{ route('wallet.show', ['tenant' => $tenantSlug]) }}">
                    <i class="ph-duotone ph-identification-card" aria-hidden="true"></i>
                    <span>Carteirinha</span>
                </a>
            @endif
            @if($currentTenant || $isSystemContext)
                <a class="home-hub-pill" href="{{ route('tenant.select') }}">
                    <i class="ph ph-arrows-left-right" aria-hidden="true"></i>
                    <span>{{ $currentTenant ? 'Organizações' : 'Ver organizações' }}</span>
                </a>
            @endif
        </nav>
    </section>

    <section
        class="home-passkey-prompt"
        data-home-passkey-prompt
        data-user-id="{{ $user->getKey() }}"
        data-has-account-passkey="{{ $hasActivePasskey ? 'true' : 'false' }}"
        aria-labelledby="home-passkey-prompt-title"
        hidden
    >
        <span class="home-passkey-icon" aria-hidden="true"><i class="ph-duotone ph-fingerprint"></i></span>
        <div class="home-passkey-copy">
            <h3 id="home-passkey-prompt-title">
                {{ $hasActivePasskey ? 'Cadastre este aparelho com passkey' : 'Ative o acesso rápido com passkey' }}
            </h3>
            <p>
                {{ $hasActivePasskey
                    ? 'Adicione uma passkey neste dispositivo para entrar e confirmar sua identidade usando biometria ou PIN.'
                    : 'Entre e confirme sua identidade em segundos usando a biometria ou PIN deste aparelho, sem depender de senha.' }}
            </p>
        </div>
        <div class="home-passkey-actions">
            <a class="home-day-btn is-primary" href="{{ route('security.index', ['setup_passkey' => 1]) }}">
                <i class="ph ph-fingerprint" aria-hidden="true"></i>
                Configurar agora
            </a>
            <button type="button" class="home-day-btn" data-home-passkey-dismiss>Agora não</button>
        </div>
    </section>

    {{-- 2. Acesso rápido — até 2 linhas (7 atalhos mais úteis + botão "Mais" que abre Bottom Sheet agrupado) --}}
    @if($suggestedPortals->isNotEmpty())
        <section class="home-block home-quick" aria-labelledby="home-quick-title" data-home-quick>
            <div class="home-block-head">
                <h2 id="home-quick-title">Acesso rápido</h2>
                <button type="button" class="home-link home-link-btn" data-open-tools-sheet>Ver todas <i class="ph ph-arrow-right" aria-hidden="true"></i></button>
            </div>
            <nav class="home-quickgrid" aria-label="Acessos rápidos" data-home-quickgrid>
                @foreach($suggestedPortals as $portal)
                    @php
                        [$label, $icon] = $quickLabels[$portal['key'] ?? '']
                            ?? [\Illuminate\Support\Str::of($portal['name'])->before(' ')->toString(), $portalIcons[$portal['icon'] ?? ''] ?? 'ph-squares-four'];
                    @endphp
                    <a class="home-quicktile" href="{{ $portal['url'] }}" data-home-quick-portal data-portal-key="{{ $portal['key'] }}" @if($loop->index >= 7) hidden @endif>
                        <span class="home-quicktile__icon"><i class="ph-duotone {{ $icon }}" aria-hidden="true"></i></span>
                        <strong>{{ $label }}</strong>
                    </a>
                @endforeach
                <button type="button" class="home-quicktile is-more" data-open-tools-sheet aria-haspopup="dialog" aria-controls="home-tools-sheet">
                    <span class="home-quicktile__icon"><i class="ph-duotone ph-squares-four" aria-hidden="true"></i></span>
                    <strong>Mais</strong>
                </button>
            </nav>
        </section>
    @endif

    {{-- 2b. Resumo rápido da organização (apenas Admin / Gestão de Serviços) --}}
    @if(! empty($orgOverview))
        <section class="home-org-overview" aria-label="Resumo da organização" data-home-org-overview>
            @foreach($orgOverview as $metric)
                @if(! empty($metric['url']))
                    <a class="home-org-stat" href="{{ $metric['url'] }}">
                        <span class="home-org-stat__icon" aria-hidden="true"><i class="ph-duotone {{ $metric['icon'] }}"></i></span>
                        <span class="home-org-stat__copy">
                            <strong>{{ $metric['value'] }}</strong>
                            <small>{{ $metric['label'] }}</small>
                        </span>
                    </a>
                @else
                    <div class="home-org-stat">
                        <span class="home-org-stat__icon" aria-hidden="true"><i class="ph-duotone {{ $metric['icon'] }}"></i></span>
                        <span class="home-org-stat__copy">
                            <strong>{{ $metric['value'] }}</strong>
                            <small>{{ $metric['label'] }}</small>
                        </span>
                    </div>
                @endif
            @endforeach
        </section>
    @endif

    {{-- 3. Painel operacional promovido (Entregas | Agenda | Financeiro) --}}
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
                <section id="home-panel-deliveries" @if(count($activityTabs) > 1) role="tabpanel" @endif data-hub-delivery-chart="{{ route('hub.deliveries.month', $currentTenant->id) }}" data-delivery-analytics-url="{{ route('hub.deliveries.analytics', $currentTenant->id) }}" data-delivery-day-url="{{ route('hub.deliveries.day', $currentTenant->id) }}" data-active-scope="{{ $deliveryScope['scope'] ?? 'personal' }}" data-current-month="{{ now('America/Sao_Paulo')->format('Y-m') }}" aria-labelledby="home-delivery-title">
                    <header class="home-delivery-head">
                        <h2 id="home-delivery-title" data-delivery-heading>{{ $deliveries['title'] }}</h2>
                        <div class="home-view-toggle" data-active-mode="calendar" role="group" aria-label="Visualização das entregas">
                            <span class="home-view-slider" aria-hidden="true"></span>
                            <button type="button" class="is-active" data-delivery-view="calendar" aria-pressed="true"><i class="ph ph-calendar-blank" aria-hidden="true"></i> Calendário</button>
                            <button type="button" data-delivery-view="charts" aria-pressed="false"><i class="ph ph-chart-line-up" aria-hidden="true"></i> Gráficos</button>
                        </div>
                    </header>

                    @if(! empty($deliveryScope['can_org']) && ! empty($deliveryScope['can_personal']))
                        <div class="home-scope-bar">
                            <div class="home-scope-toggle" role="group" aria-label="Escopo das entregas">
                                <button type="button" @class(['is-active' => ($deliveryScope['scope'] ?? '') === 'org']) data-delivery-scope="org" aria-pressed="{{ ($deliveryScope['scope'] ?? '') === 'org' ? 'true' : 'false' }}">Organização</button>
                                <button type="button" @class(['is-active' => ($deliveryScope['scope'] ?? '') === 'personal']) data-delivery-scope="personal" aria-pressed="{{ ($deliveryScope['scope'] ?? '') === 'personal' ? 'true' : 'false' }}">Minhas</button>
                            </div>
                        </div>
                    @endif

                    <div data-delivery-calendar-pane>
                        <div class="home-delivery-month-bar">
                            <button type="button" data-delivery-back aria-label="Mês anterior" title="Mês anterior"><i class="ph ph-caret-left" aria-hidden="true"></i></button>
                            <div class="home-delivery-month-meta">
                                <strong data-delivery-month-title>{{ $deliveries['label'] }}</strong>
                                <button type="button" class="home-delivery-today" data-delivery-today-jump hidden>Hoje</button>
                            </div>
                            <button type="button" data-delivery-forward aria-label="Próximo mês" title="Próximo mês"><i class="ph ph-caret-right" aria-hidden="true"></i></button>
                        </div>
                        <p class="home-cal-summary" data-delivery-month-summary>{{ $deliveries['total'] }} {{ $deliveries['total'] === 1 ? 'entrega' : 'entregas' }} · {{ $deliveries['active_days'] ?? 0 }} {{ ($deliveries['active_days'] ?? 0) === 1 ? 'dia ativo' : 'dias ativos' }}</p>
                        <div class="home-delivery-cal-host" data-delivery-scroll tabindex="0" role="region" aria-label="Gráfico mensal de entregas">
                            @include('hub.delivery-month', ['month' => $deliveries])
                        </div>
                        <div class="home-cal-legend" aria-hidden="true">
                            <span><i class="swatch heat-0"></i> Sem entregas</span>
                            <span><i class="swatch heat-1"></i> Poucas</span>
                            <span><i class="swatch heat-2"></i> Moderado</span>
                            <span><i class="swatch heat-3"></i> Alto</span>
                        </div>
                        <p class="home-muted home-chart-caption" data-chart-caption aria-live="polite">Toque em um dia com entregas para ver os detalhes ou deslize para trocar de mês.</p>
                    </div>

                    <div class="home-delivery-charts" data-delivery-charts-pane hidden>
                        <div class="home-charts-toolbar">
                            <div class="home-period-chips" role="group" aria-label="Período do gráfico">
                                <button type="button" data-delivery-period="30d" data-analytics-period="30d">30d</button>
                                <button type="button" class="is-active" data-delivery-period="90d" data-analytics-period="90d">90d</button>
                                <button type="button" data-delivery-period="6m" data-analytics-period="6m">6m</button>
                                <button type="button" data-delivery-period="year" data-analytics-period="year">Ano</button>
                                <button type="button" data-delivery-period="all" data-analytics-period="all">Tudo</button>
                            </div>
                            <div class="home-chart-type-toggle" role="group" aria-label="Tipo de gráfico">
                                <button type="button" class="is-active" data-delivery-chart-type="line" data-chart-type="line" aria-pressed="true"><i class="ph ph-chart-line-up" aria-hidden="true"></i> Linha</button>
                                <button type="button" data-delivery-chart-type="bars" data-chart-type="bars" aria-pressed="false"><i class="ph ph-chart-bar" aria-hidden="true"></i> Barras</button>
                            </div>
                        </div>
                        <div class="home-analytics-body" data-delivery-analytics-body aria-live="polite"></div>
                    </div>

                    <p class="home-muted home-delivery-status" data-delivery-status role="status"></p>
                    @unless($navigationUrls->contains($deliveries['url']) || $quickLinks->contains('url', $deliveries['url']))
                        <a class="home-link" href="{{ $deliveries['url'] }}">Ver entregas <i class="ph ph-arrow-right" aria-hidden="true"></i></a>
                    @endunless
                </section>
            @endif
            @if(! empty($agendaMonth))
                <section id="home-panel-agenda" data-hub-agenda-chart data-agenda-month-url="{{ route('hub.agenda', $currentTenant->id) }}" data-agenda-analytics-url="{{ route('hub.agenda.analytics', $currentTenant->id) }}" data-agenda-day-url="{{ route('hub.agenda.day', $currentTenant->id) }}" data-active-scope="{{ $agendaScope['scope'] ?? 'personal' }}" data-current-month="{{ now('America/Sao_Paulo')->format('Y-m') }}" @if(count($activityTabs) > 1) role="tabpanel" @endif aria-labelledby="home-agenda-title" @if($initialTab !== 'agenda') hidden @endif>
                    <header class="home-delivery-head">
                        <h2 id="home-agenda-title" data-agenda-heading>{{ $agendaMonth['title'] }}</h2>
                        <div class="home-view-toggle" data-active-mode="calendar" role="group" aria-label="Visualização da agenda">
                            <span class="home-view-slider" aria-hidden="true"></span>
                            <button type="button" class="is-active" data-agenda-view="calendar" aria-pressed="true"><i class="ph ph-calendar-blank" aria-hidden="true"></i> Calendário</button>
                            <button type="button" data-agenda-view="charts" aria-pressed="false"><i class="ph ph-chart-line-up" aria-hidden="true"></i> Gráficos</button>
                        </div>
                    </header>

                    @if(! empty($agendaScope['can_org']) && ! empty($agendaScope['can_personal']))
                        <div class="home-scope-bar">
                            <div class="home-scope-toggle" role="group" aria-label="Escopo da agenda">
                                <button type="button" @class(['is-active' => ($agendaScope['scope'] ?? '') === 'org']) data-agenda-scope="org" aria-pressed="{{ ($agendaScope['scope'] ?? '') === 'org' ? 'true' : 'false' }}">Prestadores</button>
                                <button type="button" @class(['is-active' => ($agendaScope['scope'] ?? '') === 'personal']) data-agenda-scope="personal" aria-pressed="{{ ($agendaScope['scope'] ?? '') === 'personal' ? 'true' : 'false' }}">Minha agenda</button>
                            </div>
                        </div>
                    @endif

                    <div data-agenda-calendar-pane>
                        <div class="home-delivery-month-bar">
                            <button type="button" data-agenda-back aria-label="Mês anterior" title="Mês anterior"><i class="ph ph-caret-left" aria-hidden="true"></i></button>
                            <div class="home-delivery-month-meta">
                                <strong data-agenda-month-title>{{ $agendaMonth['label'] }}</strong>
                                <button type="button" class="home-delivery-today" data-agenda-today-jump hidden>Hoje</button>
                            </div>
                            <button type="button" data-agenda-forward aria-label="Próximo mês" title="Próximo mês"><i class="ph ph-caret-right" aria-hidden="true"></i></button>
                        </div>
                        @php
                            $agendaSummaryParts = [
                                $agendaMonth['total'].' '.($agendaMonth['total'] === 1 ? 'ordem' : 'ordens'),
                                ($agendaMonth['active_days'] ?? 0).' '.(($agendaMonth['active_days'] ?? 0) === 1 ? 'dia ativo' : 'dias ativos'),
                            ];
                            if (! empty($agendaMonth['organization']) && ($agendaMonth['distinct_providers'] ?? 0) > 0) {
                                $p = (int) $agendaMonth['distinct_providers'];
                                $agendaSummaryParts[] = $p.' '.($p === 1 ? 'prestador' : 'prestadores');
                            }
                        @endphp
                        <p class="home-cal-summary" data-agenda-month-summary>{{ implode(' · ', $agendaSummaryParts) }}</p>
                        <div class="home-delivery-cal-host" data-agenda-scroll tabindex="0" role="region" aria-label="Calendário mensal da agenda">
                            @include('hub.agenda-month', ['month' => $agendaMonth])
                        </div>
                        <div class="home-cal-legend" aria-hidden="true">
                            <span><i class="swatch heat-0"></i> Sem ordens</span>
                            <span><i class="swatch heat-1"></i> Poucas</span>
                            <span><i class="swatch heat-2"></i> Moderado</span>
                            <span><i class="swatch heat-3"></i> Alto</span>
                        </div>
                        <p class="home-muted home-chart-caption" data-agenda-caption aria-live="polite">Toque em um dia com ordens para ver os detalhes ou deslize para trocar de mês.</p>
                    </div>

                    <div class="home-delivery-charts" data-agenda-charts-pane hidden>
                        <div class="home-charts-toolbar">
                            <div class="home-period-chips" role="group" aria-label="Período do gráfico">
                                <button type="button" data-agenda-period="30d">30d</button>
                                <button type="button" class="is-active" data-agenda-period="90d">90d</button>
                                <button type="button" data-agenda-period="6m">6m</button>
                                <button type="button" data-agenda-period="year">Ano</button>
                                <button type="button" data-agenda-period="all">Tudo</button>
                            </div>
                            <div class="home-chart-type-toggle" role="group" aria-label="Tipo de gráfico">
                                <button type="button" class="is-active" data-agenda-chart-type="line" aria-pressed="true"><i class="ph ph-chart-line-up" aria-hidden="true"></i> Linha</button>
                                <button type="button" data-agenda-chart-type="bars" aria-pressed="false"><i class="ph ph-chart-bar" aria-hidden="true"></i> Barras</button>
                            </div>
                        </div>
                        <div class="home-analytics-body" data-agenda-analytics-body aria-live="polite"></div>
                    </div>

                    <p class="home-muted home-delivery-status" data-agenda-status role="status"></p>
                    <a class="home-link" href="{{ $agendaMonth['url'] }}">{{ ! empty($agendaMonth['organization']) ? 'Abrir gestão de serviços' : 'Ver agenda completa' }} <i class="ph ph-arrow-right" aria-hidden="true"></i></a>
                </section>
            @elseif(! empty($activity))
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
    @else
        <section class="home-activity home-activity-empty" aria-label="Ferramentas disponíveis">
            <span class="home-activity-empty__icon" aria-hidden="true"><i class="ph-duotone ph-squares-four"></i></span>
            <div>
                <strong>Acesse seus módulos</strong>
                <p class="home-muted">{{ $error ?? 'Encontre todas as ferramentas e áreas da sua organização em um só lugar.' }}</p>
            </div>
            @if($portals->isNotEmpty())
                <button type="button" class="home-day-btn is-primary" data-open-tools-sheet>
                    <i class="ph ph-squares-four" aria-hidden="true"></i>
                    Abrir ferramentas
                </button>
            @endif
        </section>
    @endif

    {{-- Bottom Sheet Agrupado de Ferramentas --}}
    <x-campo-modal
        id="home-tools-sheet"
        title="Ferramentas"
        :subtitle="$portals->count() . ' ' . ($portals->count() === 1 ? 'acesso disponível' : 'acessos disponíveis')"
        icon="ph-squares-four"
        variant="sheet"
        size="lg"
    >
        <div class="home-sheet-tools" data-home-sheet-tools>
            @if($portals->isNotEmpty())
                <div class="home-searchrow">
                    <div class="home-search">
                        <i class="ph ph-magnifying-glass" aria-hidden="true"></i>
                        <input id="home-tool-search" type="search" placeholder="Buscar ferramenta, módulo ou área..." autocomplete="off" aria-label="Buscar ferramenta" data-home-search data-sgc-suggestions="none">
                        <button class="home-search-clear" type="button" data-home-search-clear hidden title="Limpar busca" aria-label="Limpar busca">
                            <i class="ph ph-x" aria-hidden="true"></i>
                        </button>
                    </div>
                    <nav class="home-areas" aria-label="Filtrar por categoria">
                        <button type="button" class="home-area-chip is-active" data-home-area-filter="all" aria-pressed="true">
                            <i class="ph ph-squares-four" aria-hidden="true"></i>
                            <span>Todos</span>
                            <span class="home-area-chip__count">{{ $portals->count() }}</span>
                        </button>
                        @foreach($portalAreas as $area => $group)
                            @continue(! $portalGroups->has($area))
                            @php $areaIcon = match($area) { 'work' => 'ph-briefcase', 'delivery' => 'ph-package', 'money' => 'ph-wallet', default => 'ph-buildings' }; @endphp
                            <button type="button" class="home-area-chip" data-home-area-filter="{{ $area }}" aria-pressed="false">
                                <i class="ph {{ $areaIcon }}" aria-hidden="true"></i>
                                <span>{{ $group }}</span>
                                <span class="home-area-chip__count">{{ $portalGroups[$area]->count() }}</span>
                            </button>
                        @endforeach
                    </nav>
                </div>
            @endif

            <button type="button" class="home-native-files-card" data-sgc-native-files hidden>
                <span class="home-portal-icon"><i class="ph-duotone ph-folder-open" aria-hidden="true"></i></span>
                <span class="home-portal-copy">
                    <strong>Meus arquivos baixados</strong>
                    <small>Relatórios, comprovantes e PDFs salvos neste aparelho</small>
                </span>
                <i class="ph ph-caret-right home-portal-arrow" aria-hidden="true"></i>
            </button>

            @if($portals->isNotEmpty())
                <div class="home-portal-groups">
                    @foreach($portalAreas as $area => $group)
                        @continue(! $portalGroups->has($area))
                        <section class="home-portal-group" data-home-portal-group data-home-area="{{ $area }}" aria-labelledby="sheet-group-{{ $area }}">
                            <div class="home-group-heading">
                                <h3 id="sheet-group-{{ $area }}">{{ $group }}</h3>
                                <small>{{ $portalGroups[$area]->count() }} {{ $portalGroups[$area]->count() === 1 ? 'acesso' : 'acessos' }}</small>
                            </div>
                            <nav class="home-portals" aria-label="{{ $group }}">
                                @foreach($portalGroups[$area] as $portal)
                                    @php
                                        [$label, $icon] = $portalTiles[$portal['key'] ?? '']
                                            ?? [$portal['name'], $portalIcons[$portal['icon'] ?? ''] ?? 'ph-squares-four'];
                                    @endphp
                                    <a class="home-portal" href="{{ $portal['url'] }}" data-home-portal data-portal-key="{{ $portal['key'] }}" data-portal-area="{{ $area }}" data-search="{{ $group }} {{ $portal['name'] }} {{ $label }} {{ $portal['description'] ?? '' }}">
                                        <span class="home-portal-icon"><i class="ph-duotone {{ $icon }}" aria-hidden="true"></i></span>
                                        <span class="home-portal-copy">
                                            <strong>{{ $label }}</strong>
                                            @if(filled($portal['description'] ?? null))
                                                <small>{{ $portal['description'] }}</small>
                                            @endif
                                        </span>
                                        <i class="ph ph-caret-right home-portal-arrow" aria-hidden="true"></i>
                                    </a>
                                @endforeach
                            </nav>
                        </section>
                    @endforeach
                </div>
                <div class="home-empty" data-home-empty hidden role="status">
                    <i class="ph-duotone ph-magnifying-glass" aria-hidden="true"></i>
                    <strong>Nenhuma ferramenta encontrada.</strong>
                    <span class="home-muted">Tente outro termo ou limpe os filtros.</span>
                    <button type="button" class="home-area-chip" data-home-reset-filters>
                        <i class="ph ph-arrow-counter-clockwise" aria-hidden="true"></i>
                        Limpar filtros
                    </button>
                </div>
            @else
                <p class="home-muted">{{ $error ?? 'Nenhum portal disponível para sua conta nesta organização.' }}</p>
            @endif

            @if($hubResources->isNotEmpty() || $quickLinks->isNotEmpty() || $hubNews->isNotEmpty() || $currentTenant)
                <div class="home-sheet-extras">
                    @if($hubResources->isNotEmpty())
                        <section class="home-side-section" aria-labelledby="sheet-resources-title">
                            <header class="home-block-head"><h2 id="sheet-resources-title">Recursos da organização</h2></header>
                            <nav class="home-resource-list">
                                @foreach($hubResources as $resource)
                                    <a class="home-resource" href="{{ $resource['url'] }}"><i class="ph {{ $resource['icon'] }}" aria-hidden="true"></i><strong>{{ $resource['label'] }}</strong><i class="ph ph-caret-right" aria-hidden="true"></i></a>
                                @endforeach
                            </nav>
                        </section>
                    @endif
                    @if($quickLinks->isNotEmpty())
                        <section class="home-side-section" aria-labelledby="sheet-shortcuts-title">
                            <header class="home-block-head"><h2 id="sheet-shortcuts-title">Outros acessos</h2></header>
                            <nav class="home-extra-shortcuts">
                                @foreach($quickLinks as $link)
                                    <a class="home-extra-shortcut" href="{{ $link['url'] }}"><i class="ph {{ $link['icon'] }}" aria-hidden="true"></i>{{ $link['label'] }}</a>
                                @endforeach
                            </nav>
                        </section>
                    @endif
                    @if($hubNews->isNotEmpty())
                        <section class="home-side-section" aria-labelledby="sheet-news-title">
                            <header class="home-block-head"><h2 id="sheet-news-title">Mural da organização</h2></header>
                            <ul class="home-news-list">
                                @foreach($hubNews as $news)
                                    <li class="home-news-row"><strong>{{ $news['title'] }}</strong>@if(filled($news['description']))<p class="home-muted">{{ $news['description'] }}</p>@endif @if($newsUrl = $normalizeResourceUrl($news['url'] ?? null))<a class="home-link" href="{{ $newsUrl }}">Abrir aviso <i class="ph ph-arrow-right" aria-hidden="true"></i></a>@endif</li>
                                @endforeach
                            </ul>
                        </section>
                    @endif
                    @if($currentTenant && ($tenantDocument || $tenantLocation || $tenantDescription || $tenantWhatsappUrl || $tenantPhoneUrl || $tenantEmailUrl || $tenantWebsite))
                        <section class="home-side-section" aria-labelledby="sheet-contact-title">
                            <header class="home-block-head"><h2 id="sheet-contact-title">Dados e contato</h2></header>
                            <div class="home-contact-copy">
                                @if($tenantDocument)<p class="home-muted">CNPJ {{ $tenantDocument }}</p>@endif
                                @if($tenantLocation)<p class="home-muted">{{ $tenantLocation }}</p>@endif
                                @if($tenantDescription)<p class="home-muted">{{ $tenantDescription }}</p>@endif
                            </div>
                            <nav class="home-extra-shortcuts">
                                @foreach([
                                    ['WhatsApp', 'ph-whatsapp-logo', $tenantWhatsappUrl],
                                    ['Telefone', 'ph-phone', $tenantPhoneUrl],
                                    ['E-mail', 'ph-envelope', $tenantEmailUrl],
                                    ['Site', 'ph-globe', $tenantWebsite],
                                ] as [$label, $icon, $contactUrl])
                                    @if($contactUrl)<a class="home-extra-shortcut" href="{{ $contactUrl }}"><i class="ph {{ $icon }}" aria-hidden="true"></i>{{ $label }}</a>@endif
                                @endforeach
                            </nav>
                        </section>
                    @endif
                </div>
            @endif
        </div>
    </x-campo-modal>

    {{-- Bottom Sheet de entregas do dia --}}
    @if(! empty($deliveries))
        <x-campo-modal
            id="home-delivery-day-dialog"
            title="Entregas do dia"
            subtitle="Carregando..."
            icon="ph-package"
            variant="sheet"
            size="md"
        >
            <div class="home-day-body" data-modal-dynamic-body aria-live="polite"></div>
            <x-slot:footer>
                <a class="home-day-btn is-primary" id="home-day-dialog-link" href="{{ $deliveries['url'] }}">
                    <i class="ph ph-arrow-square-out" aria-hidden="true"></i>
                    Abrir entregas
                </a>
            </x-slot:footer>
        </x-campo-modal>
    @endif

    {{-- Bottom Sheet de ordens / agenda do dia --}}
    @if(! empty($agendaMonth))
        <x-campo-modal
            id="home-agenda-day-dialog"
            title="Agenda do dia"
            subtitle="Carregando..."
            icon="ph-calendar-check"
            variant="sheet"
            size="md"
        >
            <div class="home-day-body" data-modal-dynamic-body aria-live="polite"></div>
            <x-slot:footer>
                <a class="home-day-btn is-primary" id="home-agenda-dialog-link" href="{{ $agendaMonth['url'] }}">
                    <i class="ph ph-arrow-square-out" aria-hidden="true"></i>
                    {{ ! empty($agendaMonth['organization']) ? 'Abrir gestão de serviços' : 'Abrir ordens' }}
                </a>
            </x-slot:footer>
        </x-campo-modal>
    @endif

    {{-- Bottom Sheet de detalhes da previsão do tempo --}}
    @if($weatherUrl)
        <x-campo-modal
            id="home-weather-dialog"
            title="Previsão do tempo"
            subtitle="Carregando local…"
            icon="ph-cloud-sun"
            variant="sheet"
            size="md"
        >
            <div data-weather-dialog-body>
                <p class="home-muted">Consultando previsão…</p>
            </div>
        </x-campo-modal>
    @endif
</section>
@endsection

@push('scripts')
@if(! empty($deliveries) || ! empty($agendaMonth))
<script src="{{ asset('assets/hub-deliveries.js') }}?v=7" defer></script>
@endif
<script>
(() => {
    const home = document.querySelector('[data-home-root]');
    if (!home) return;

    const quickPortals = [...home.querySelectorAll('[data-home-quick-portal]')];
    const quickGrid = home.querySelector('[data-home-quickgrid]');
    const moreTile = quickGrid?.querySelector('.home-quicktile.is-more');
    const historyKey = `${home.dataset.historyKey}.frequent`;
    const readVisits = () => {
        try {
            const visits = JSON.parse(localStorage.getItem(historyKey));
            return visits && typeof visits === 'object' ? visits : {};
        } catch { return {}; }
    };
    const updateSuggestions = () => {
        if (!quickPortals.length || !quickGrid) return;
        const visits = readVisits();
        const count = portal => Number(visits[portal.dataset.portalKey]) || 0;
        const sorted = [...quickPortals].sort((a, b) => count(b) - count(a));
        sorted.forEach((portal, index) => {
            portal.hidden = index >= 7;
            if (moreTile) quickGrid.insertBefore(portal, moreTile);
            else quickGrid.append(portal);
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
    window.addEventListener('pageshow', updateSuggestions);
    updateSuggestions();

    // Bottom sheet agrupado de Ferramentas
    const toolsSheet = document.getElementById('home-tools-sheet');
    const openToolsSheet = (event) => {
        if (!toolsSheet) return;
        event?.preventDefault();
        if (window.SgcOverlayManager?.open) {
            window.SgcOverlayManager.open(toolsSheet);
        } else {
            toolsSheet.hidden = false;
            toolsSheet.classList.add('is-open');
            toolsSheet.setAttribute('aria-hidden', 'false');
        }
    };
    document.querySelectorAll('[data-open-tools-sheet]').forEach(btn => btn.addEventListener('click', openToolsSheet));

    // Busca e filtros dentro do bottom sheet de ferramentas
    const sheetScope = toolsSheet || home;
    const sheetPortals = [...sheetScope.querySelectorAll('[data-home-portal]')];
    const normalize = value => String(value ?? '').normalize('NFD').replace(/[\u0300-\u036f]/g, '').toLocaleLowerCase('pt-BR');
    const search = sheetScope.querySelector('[data-home-search]');
    const clear = sheetScope.querySelector('[data-home-search-clear]');
    const resetFilters = sheetScope.querySelector('[data-home-reset-filters]');
    const areaButtons = [...sheetScope.querySelectorAll('[data-home-area-filter]')];
    const groups = [...sheetScope.querySelectorAll('[data-home-portal-group]')];
    const empty = sheetScope.querySelector('[data-home-empty]');
    let activeArea = 'all';

    const applyFilters = () => {
        const query = normalize((search?.value || '').trim());
        const useArea = query === '' ? activeArea : 'all';
        let matches = 0;

        sheetPortals.forEach(portal => {
            const matchesArea = useArea === 'all' || portal.dataset.portalArea === useArea;
            const matchesSearch = query === '' || normalize(portal.dataset.search).includes(query);
            const visible = matchesArea && matchesSearch;
            portal.hidden = !visible;
            if (visible) matches++;
        });
        groups.forEach(group => {
            group.hidden = !group.querySelector('[data-home-portal]:not([hidden])');
        });
        areaButtons.forEach(button => {
            const isSelected = button.dataset.homeAreaFilter === activeArea;
            button.classList.toggle('is-active', isSelected);
            button.setAttribute('aria-pressed', String(isSelected));
        });
        if (empty) empty.hidden = matches !== 0;
        if (clear) clear.hidden = query === '';
    };
    areaButtons.forEach(button => {
        button.addEventListener('click', () => {
            activeArea = button.dataset.homeAreaFilter || 'all';
            if (search && search.value) search.value = '';
            applyFilters();
        });
    });
    search?.addEventListener('input', applyFilters);
    clear?.addEventListener('click', () => {
        if (!search) return;
        search.value = '';
        applyFilters();
        search.focus();
    });
    resetFilters?.addEventListener('click', () => {
        activeArea = 'all';
        if (search) search.value = '';
        applyFilters();
        search?.focus();
    });

    // Sincroniza contador de notificações na pílula do Hero
    const heroNoticeLabel = home.querySelector('[data-home-notice-summary]');
    const syncHeroNotice = () => {
        if (!heroNoticeLabel) return;
        const badge = document.querySelector('.notification-header-link .notification-count');
        const count = badge && !badge.hidden ? Number(badge.textContent.trim()) || 0 : 0;
        heroNoticeLabel.textContent = count > 0
            ? `${count} ${count === 1 ? 'aviso' : 'avisos'}`
            : 'Avisos em dia';
    };
    const headerBadge = document.querySelector('.notification-header-link .notification-count');
    if (headerBadge && 'MutationObserver' in window) {
        new MutationObserver(syncHeroNotice).observe(headerBadge, { childList: true, attributes: true, characterData: true, subtree: true });
    }
    syncHeroNotice();

    // Widget de Previsão do Tempo (lazy-loaded + modal 5 dias)
    const weatherBtn = home.querySelector('[data-hub-weather]');
    const weatherDialog = document.getElementById('home-weather-dialog');
    let weatherData = null;

    const renderWeatherChip = (data) => {
        if (!weatherBtn) return;
        const tempEl = weatherBtn.querySelector('[data-weather-temp]');
        const sumEl = weatherBtn.querySelector('[data-weather-summary]');
        const iconEl = weatherBtn.querySelector('[data-weather-icon]');
        if (!data?.available || !data.current) {
            if (tempEl) tempEl.textContent = '--°';
            if (sumEl) sumEl.textContent = data?.location || 'Tempo indisponível';
            return;
        }
        if (tempEl) tempEl.textContent = `${data.current.temp}°`;
        if (sumEl) {
            const rain = data.current.rain_prob > 0 ? ` · ${data.current.rain_prob}% chuva` : '';
            sumEl.textContent = `${data.current.condition}${rain}`;
        }
        if (iconEl && data.current.icon) {
            iconEl.className = `ph-duotone ${data.current.icon}`;
        }
    };

    const renderWeatherDialog = (data) => {
        if (!weatherDialog) return;
        const locEl = weatherDialog.querySelector('.campo-modal-subtitle');
        const bodyEl = weatherDialog.querySelector('[data-weather-dialog-body]');
        const iconEl = weatherDialog.querySelector('.campo-modal-icon i');
        const esc = v => String(v ?? '').replace(/[&<>'"]/g, c => ({ '&':'&amp;','<':'&lt;','>':'&gt;',"'":'&#039;','"':'&quot;' }[c]));

        if (!data?.available || !data.current) {
            if (locEl) locEl.textContent = data?.location || 'Local indisponível';
            if (bodyEl) bodyEl.innerHTML = '<p class="home-muted">Não foi possível obter a previsão agora. Tente novamente mais tarde.</p>';
            return;
        }
        if (locEl) locEl.textContent = `${data.location} · Atualizado às ${data.updated_at || '--:--'}`;
        if (iconEl && data.current.icon) iconEl.className = `ph-duotone ${data.current.icon}`;

        const daysHtml = (data.daily || []).map(day => `
            <div class="home-weather-day">
                <i class="ph-duotone ${esc(day.icon)}" aria-hidden="true"></i>
                <div class="home-weather-day__copy">
                    <strong>${esc(day.label)}</strong>
                    <small>${esc(day.short_date)} · ${esc(day.condition)}</small>
                </div>
                <div class="home-weather-day__meta">
                    ${day.rain_prob > 0 ? `<span class="home-weather-rain"><i class="ph ph-drop" aria-hidden="true"></i> ${day.rain_prob}%</span>` : ''}
                    <strong>${day.temp_max}° <span>/ ${day.temp_min}°</span></strong>
                </div>
            </div>`).join('');

        const hourlyHtml = (data.hourly || []).length
            ? `<div class="home-weather-hourly" aria-label="Próximas horas">${data.hourly.map((hour, idx) => `
                <div class="home-weather-hour">
                    <small>${idx === 0 ? 'Agora' : esc(hour.time)}</small>
                    <i class="ph-duotone ${esc(hour.icon)}" aria-hidden="true"></i>
                    <strong>${hour.temp}°</strong>
                    ${hour.rain_prob > 0 ? `<span class="home-weather-hour__rain">${hour.rain_prob}%</span>` : '<span class="home-weather-hour__rain" style="opacity:.35">—</span>'}
                </div>`).join('')}</div>`
            : '';

        const sourceHtml = data.source
            ? `<p class="home-weather-source">Fonte: ${esc(data.source)}</p>`
            : '';

        if (bodyEl) {
            bodyEl.innerHTML = `
                <div class="home-weather-current">
                    <strong class="home-weather-current__temp">${data.current.temp}°C</strong>
                    <span>${esc(data.current.condition)}</span>
                </div>
                <div class="home-weather-metrics">
                    <div><small>Sensação</small><strong>${data.current.feels_like}°</strong></div>
                    <div><small>Umidade</small><strong>${data.current.humidity}%</strong></div>
                    <div><small>Vento</small><strong>${data.current.wind_kmh} km/h</strong></div>
                </div>
                ${hourlyHtml}
                <div class="home-weather-days">${daysHtml}</div>
                ${sourceHtml}`;
        }
    };

    if (weatherBtn) {
        const fetchWeather = async () => {
            try {
                const response = await fetch(weatherBtn.dataset.weatherUrl, {
                    headers: { Accept: 'application/json' },
                    credentials: 'same-origin',
                });
                if (!response.ok) return;
                weatherData = await response.json();
                renderWeatherChip(weatherData);
                if (weatherDialog?.classList.contains('is-open')) renderWeatherDialog(weatherData);
            } catch {
                renderWeatherChip({ available: false });
            }
        };
        if ('requestIdleCallback' in window) window.requestIdleCallback(fetchWeather, { timeout: 1200 });
        else setTimeout(fetchWeather, 150);

        weatherBtn.addEventListener('click', () => {
            if (!weatherDialog) return;
            renderWeatherDialog(weatherData);
            if (window.SgcOverlayManager?.open) {
                window.SgcOverlayManager.open(weatherDialog);
            } else {
                weatherDialog.hidden = false;
                weatherDialog.classList.add('is-open');
                weatherDialog.setAttribute('aria-hidden', 'false');
            }
        });
    }

    // Painel de Atividade (Entregas | Agenda | Financeiro) com auto-revalidação ao alternar abas
    const activity = home.querySelector('[data-home-activity]');
    const tabs = [...(activity?.querySelectorAll('.home-activity-tabs > [role="tab"]') ?? [])];
    const deliveriesPanel = activity?.querySelector('#home-panel-deliveries');
    const agendaPanel = activity?.querySelector('#home-panel-agenda');
    const finance = activity?.querySelector('[data-home-finance-url]');
    const financeStatus = finance?.querySelector('[data-home-finance-status]');
    const financeRetry = finance?.querySelector('[data-home-finance-retry]');
    const agenda = activity?.querySelector('[data-agenda-url]');
    let financeLoading = false;
    let financeLoaded = false;
    let financeFetchedAt = 0;
    let agendaFetchedAt = Date.now();
    const TAB_TTL_MS = 30_000;

    async function fetchChart(url, selector) {
        const response = await fetch(url, { headers: { 'X-Requested-With': 'XMLHttpRequest' } });
        if (!response.ok || response.redirected) throw new Error('Chart unavailable');
        const template = document.createElement('template');
        template.innerHTML = (await response.text()).trim();
        const result = template.content.querySelector(selector);
        if (!result) throw new Error('Unexpected chart response');
        return result;
    }

    async function loadFinance({ silent = false } = {}) {
        if (!finance || financeLoading) return;
        if (financeLoaded && Date.now() - financeFetchedAt < TAB_TTL_MS) return;
        financeLoading = true;
        if (!silent && !financeLoaded) {
            finance.setAttribute('aria-busy', 'true');
            financeStatus.textContent = '';
            financeRetry.hidden = true;
        }
        try {
            const summary = await fetchChart(finance.dataset.homeFinanceUrl, '[data-hub-finances]');
            finance.querySelector('[data-home-finance-content]').replaceChildren(summary);
            alignFinanceSeries(summary);
            financeLoaded = true;
            financeFetchedAt = Date.now();
            financeStatus.textContent = '';
        } catch {
            if (!financeLoaded) {
                financeStatus.textContent = 'Não foi possível carregar os valores.';
                financeRetry.hidden = false;
            }
        } finally {
            financeLoading = false;
            finance.setAttribute('aria-busy', 'false');
        }
    }

    async function refreshAgendaIfStale() {
        if (!agenda || Date.now() - agendaFetchedAt < TAB_TTL_MS) return;
        try {
            const result = await fetchChart(agenda.dataset.agendaUrl, '[data-agenda-result]');
            agenda.querySelector('[data-agenda-content]')?.replaceChildren(result);
            agendaFetchedAt = Date.now();
        } catch {}
    }

    const selectTab = selected => {
        tabs.forEach(tab => {
            const active = tab === selected;
            const panel = document.getElementById(tab.getAttribute('aria-controls'));
            tab.setAttribute('aria-selected', String(active));
            tab.tabIndex = active ? 0 : -1;
            if (!panel) return;
            panel.hidden = !active;
            if (active && deliveriesPanel && panel === deliveriesPanel) {
                window.SgcHubDeliveries?.refreshIfStale?.();
            } else if (active && agendaPanel && panel === agendaPanel) {
                if (agenda) refreshAgendaIfStale();
                else window.SgcHubAgenda?.refreshIfStale?.();
            } else if (active && finance && panel === finance) {
                if (financeLoaded) {
                    alignFinanceSeries(finance);
                    loadFinance({ silent: true });
                } else {
                    loadFinance();
                }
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
    financeRetry?.addEventListener('click', () => loadFinance());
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

    const passkeyPrompt = document.querySelector('[data-home-passkey-prompt]');
    if (passkeyPrompt) {
        const userId = passkeyPrompt.dataset.userId || '';
        const hasAccountPasskey = passkeyPrompt.dataset.hasAccountPasskey === 'true';
        const dismissBtn = passkeyPrompt.querySelector('[data-home-passkey-dismiss]');
        const evaluatePasskeyPrompt = () => {
            const client = window.SgcPasskeyClient;
            if (!client) return;
            passkeyPrompt.hidden = !client.shouldShowHomeSuggestion({ userId, hasAccountPasskey });
        };
        dismissBtn?.addEventListener('click', () => {
            window.SgcPasskeyClient?.snoozeSuggestion?.(userId);
            passkeyPrompt.hidden = true;
        });
        if (window.SgcPasskeyClient) evaluatePasskeyPrompt();
        else window.addEventListener('sgc:passkey-client-ready', evaluatePasskeyPrompt, { once: true });
    }
})();
</script>
@endpush
