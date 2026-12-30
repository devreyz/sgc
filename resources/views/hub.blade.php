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
    $hasActivePasskey = $user->passkeys()
        ->whereNull('revoked_at')
        ->where(fn ($query) => $query->whereNull('expires_at')->orWhere('expires_at', '>', now()))
        ->exists();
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
.home-delivery-head{flex-wrap:wrap;gap:.65rem}
.home-delivery-actions{display:flex;align-items:center;gap:.45rem;flex-wrap:wrap}
.home-view-toggle{position:relative;display:inline-grid;grid-template-columns:1fr 1fr;padding:3px;border-radius:11px;background:var(--ui-color-surface-soft,#eef4f0);border:1px solid var(--ui-color-border,#d5e0d8);isolation:isolate}
.home-view-slider{position:absolute;z-index:0;top:3px;bottom:3px;left:3px;width:calc(50% - 3px);border-radius:8px;background:var(--theme-gradient-brand,var(--ui-color-primary,#173d32));box-shadow:var(--ui-shadow-xs,0 2px 6px rgb(0 0 0/.12));transition:transform .26s cubic-bezier(.22,.85,.32,1);pointer-events:none}
.home-view-toggle[data-active-mode="charts"] .home-view-slider{transform:translateX(100%)}
.home-view-toggle button{position:relative;z-index:1;display:inline-flex;align-items:center;justify-content:center;gap:.35rem;min-height:34px;padding:0 .75rem;border:0;border-radius:8px;background:transparent;color:var(--ui-color-text-secondary,#4f6459);font-size:.78rem;font-weight:700;cursor:pointer;white-space:nowrap;transition:color .2s ease}
.home-view-toggle button.is-active{color:var(--theme-on-emerald,#fff)}
.home-delivery-controls{display:inline-flex;align-items:center;gap:.35rem}
.home-delivery-today{min-height:32px;padding:0 .65rem;border-radius:9px;border:1px solid var(--theme-emerald-border,var(--ui-color-border,#d5e0d8));background:var(--theme-emerald-soft,var(--ui-color-surface-soft,#eef4f0));color:var(--theme-emerald-a,var(--ui-color-primary,#173d32));font-size:.74rem;font-weight:750;cursor:pointer;transition:background-color .15s ease,transform .15s ease}
.home-delivery-today:hover{transform:translateY(-1px)}
:is(html.dark,[data-theme="dark"]) .home-delivery-today{color:var(--theme-accent,#cfe866)}
.home-delivery-cal-host{width:100%;overflow:hidden;touch-action:pan-y}
.home-delivery-month.is-slide-next{animation:homeCalSlideNext .26s cubic-bezier(.22,.8,.32,1)}
.home-delivery-month.is-slide-prev{animation:homeCalSlidePrev .26s cubic-bezier(.22,.8,.32,1)}
.home-delivery-month.is-fade-in{animation:homeCalFadeIn .22s ease-out}
.home-pane-enter{animation:homePaneEnter .24s cubic-bezier(.22,.8,.32,1)}
@keyframes homeCalSlideNext{from{opacity:.2;transform:translateX(26px)}to{opacity:1;transform:translateX(0)}}
@keyframes homeCalSlidePrev{from{opacity:.2;transform:translateX(-26px)}to{opacity:1;transform:translateX(0)}}
@keyframes homeCalFadeIn{from{opacity:.15;transform:scale(.985)}to{opacity:1;transform:scale(1)}}
@keyframes homePaneEnter{from{opacity:0;transform:translateY(8px)}to{opacity:1;transform:translateY(0)}}
.home-cal-weekdays{display:grid;grid-template-columns:repeat(7,minmax(0,1fr));gap:4px;margin:8px 0 4px;text-align:center;font-size:.72rem;font-weight:700;color:var(--ui-color-text-muted,#5a7064);text-transform:uppercase}
.home-cal-grid{display:grid;grid-template-columns:repeat(7,minmax(0,1fr));grid-template-rows:repeat(6,44px);gap:4px}
.home-cal-cell{position:relative;display:flex;flex-direction:column;align-items:center;justify-content:center;gap:2px;border:1px solid var(--ui-color-border,#dce6df);border-radius:10px;background:var(--ui-color-surface,#fff);color:var(--ui-color-text,#13251d);font-size:.82rem;font-weight:650;cursor:pointer;padding:0;transition:transform .14s ease,border-color .14s ease,box-shadow .14s ease}
.home-cal-cell.has-delivery:not(.is-outside):hover{transform:translateY(-1px);box-shadow:0 6px 14px rgb(15 41 31/.1)}
.home-cal-cell.has-delivery:not(.is-outside):active{transform:scale(.95)}
.home-cal-cell.is-outside{opacity:.36;background:var(--ui-color-surface-soft,#f2f6f3)}
.home-cal-cell.is-today{border:2px solid var(--ui-color-primary,#173d32);font-weight:800}
.home-cal-cell.heat-1{background:color-mix(in srgb,var(--ui-color-success,#219653) 18%,var(--ui-color-surface,#fff));border-color:color-mix(in srgb,var(--ui-color-success,#219653) 38%,var(--ui-color-border,#d5e0d8))}
.home-cal-cell.heat-2{background:color-mix(in srgb,var(--theme-emerald-a,#165b42) 30%,var(--ui-color-surface,#fff));border-color:var(--theme-emerald-a,#165b42);color:#0e2f22}
.home-cal-cell.heat-3{background:var(--theme-gradient-brand,linear-gradient(135deg,#173d32,#22b57e));border-color:var(--theme-emerald-b,#0f3f2e);color:var(--theme-on-emerald,#fff)}
:is(html.dark,[data-theme="dark"]) .home-cal-cell.heat-2{color:#eef7f2}
.home-cal-cell[aria-pressed="true"]{outline:2px solid var(--theme-accent,#cfe866);outline-offset:1px;transform:scale(.97)}
.home-cal-badge{font-size:.66rem;font-weight:800;line-height:1;padding:1px 5px;border-radius:999px;background:rgba(255,255,255,.9);color:#173d32}
.home-cal-cell.heat-3 .home-cal-badge{background:var(--theme-accent,#cfe866);color:#173c2e}
.home-cal-legend{display:flex;flex-wrap:wrap;gap:10px;margin-top:10px;font-size:.74rem;color:var(--ui-color-text-muted,#5a7064)}
.home-cal-legend span{display:inline-flex;align-items:center;gap:4px}
.home-cal-legend .swatch{width:11px;height:11px;border-radius:3px;border:1px solid var(--ui-color-border,#d5e0d8);display:inline-block}
.home-cal-legend .swatch.heat-1{background:color-mix(in srgb,var(--ui-color-success,#219653) 22%,transparent)}
.home-cal-legend .swatch.heat-2{background:color-mix(in srgb,var(--theme-emerald-a,#165b42) 45%,transparent)}
.home-cal-legend .swatch.heat-3{background:var(--theme-emerald-a,#165b42)}
.home-period-chips{display:flex;flex-wrap:wrap;gap:6px;margin:6px 0 12px}
.home-period-chips button{min-height:32px;padding:0 12px;border-radius:999px;border:1px solid var(--ui-color-border,#d5e0d8);background:var(--ui-color-surface-soft,#f2f6f3);color:var(--ui-color-text-secondary,#4f6459);font-size:.76rem;font-weight:700;cursor:pointer;transition:background-color .15s ease,color .15s ease,border-color .15s ease}
.home-period-chips button.is-active{background:var(--theme-gradient-brand,var(--ui-color-primary,#173d32));border-color:transparent;color:var(--theme-on-emerald,#fff)}
.home-analytics-kpis{display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:8px;margin-bottom:12px}
.home-analytics-kpi{padding:10px;border-radius:12px;background:var(--ui-color-surface-soft,#f2f6f3);border:1px solid var(--ui-color-border,#d5e0d8)}
.home-analytics-kpi small{display:block;font-size:.72rem;color:var(--ui-color-text-muted,#5a7064)}
.home-analytics-kpi strong{display:block;font-size:1.05rem;font-weight:800;color:var(--ui-color-text,#13251d);font-variant-numeric:tabular-nums}
.home-chart-card{padding:12px;border-radius:12px;border:1px solid var(--ui-color-border,#d5e0d8);background:var(--ui-color-surface,#fff);margin-bottom:10px}
.home-chart-card h3{margin:0 0 8px;font-size:.86rem;font-weight:750;color:var(--ui-color-text,#13251d)}
.home-chart-bars-svg{width:100%;height:150px;display:block}
.home-prod-list{display:grid;gap:7px}
.home-prod-row{display:grid;grid-template-columns:minmax(0,1fr) auto;gap:4px 8px;font-size:.8rem}
.home-prod-row strong{overflow:hidden;text-overflow:ellipsis;white-space:nowrap}
.home-prod-track{grid-column:1/-1;height:8px;border-radius:999px;background:var(--ui-color-surface-soft,#edf3ef);overflow:hidden}
.home-prod-track i{display:block;height:100%;border-radius:999px}
.home-status-pills{display:flex;flex-wrap:wrap;gap:6px;margin-top:6px}
.home-status-pill{display:inline-flex;align-items:center;gap:5px;padding:4px 10px;border-radius:999px;font-size:.74rem;font-weight:700;background:var(--ui-color-surface-soft,#f2f6f3)}
.home-status-pill i{width:8px;height:8px;border-radius:50%;display:inline-block}

/* Modal / Sheet de entregas do dia */
.home-day-dialog{position:fixed;inset:0;width:100%;max-width:none;height:100%;max-height:none;margin:0;padding:16px;border:0;background:transparent;overflow:auto}
.home-day-dialog:not([open]){display:none}
.home-day-dialog[open]{display:grid;place-items:center}
.home-day-dialog::backdrop{background:var(--ui-color-backdrop,rgb(14 32 25/.54));backdrop-filter:blur(6px);-webkit-backdrop-filter:blur(6px)}
.home-day-panel{position:relative;display:flex;flex-direction:column;width:min(100%,560px);max-height:min(86dvh,680px);overflow:hidden;border:1px solid var(--ui-color-border);border-radius:22px;background:var(--ui-color-surface);color:var(--ui-color-text);box-shadow:var(--ui-shadow-lg);animation:homeDayModalIn .2s cubic-bezier(.22,.85,.32,1)}
.home-day-panel::before{content:"";position:absolute;inset:0 0 auto;height:3px;background:var(--theme-gradient-accent-bar,var(--ui-color-primary))}
@keyframes homeDayModalIn{from{opacity:0;transform:translateY(14px) scale(.98)}to{opacity:1;transform:translateY(0) scale(1)}}
@keyframes homeDaySheetIn{from{opacity:.5;transform:translateY(42px)}to{opacity:1;transform:translateY(0)}}
.home-day-sheet-handle{display:none;width:40px;height:4px;margin:8px auto 0;border-radius:999px;background:color-mix(in srgb,var(--ui-color-text-muted) 45%,transparent)}
.home-day-head{display:grid;grid-template-columns:auto minmax(0,1fr) auto;align-items:center;gap:.75rem;padding:1rem 1.15rem;border-bottom:1px solid var(--ui-color-border)}
.home-day-head-icon{display:grid;place-items:center;width:42px;height:42px;border-radius:12px;background:var(--theme-emerald-soft,var(--ui-color-primary-soft));color:var(--theme-emerald-a,var(--ui-color-primary));font-size:1.25rem}
:is(html.dark,[data-theme="dark"]) .home-day-head-icon{color:var(--theme-accent,#cfe866)}
.home-day-head h2{margin:0;font-size:1.02rem;font-weight:800;line-height:1.2}
.home-day-head p{margin:.15rem 0 0;font-size:.8rem;color:var(--ui-color-text-secondary)}
.home-day-close{display:grid;place-items:center;width:36px;height:36px;border:1px solid var(--ui-color-border);border-radius:999px;background:var(--ui-color-surface-soft);color:var(--ui-color-text-secondary);cursor:pointer;font-size:1rem}
.home-day-close:hover{border-color:var(--ui-color-primary);color:var(--ui-color-text)}
.home-day-body{flex:1 1 auto;min-height:120px;overflow-y:auto;overscroll-behavior:contain;padding:1rem 1.15rem;display:grid;gap:.75rem;align-content:start}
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
    .home-day-panel{width:100%;max-height:86dvh;border-radius:22px 22px 0 0;border-bottom:0;animation:homeDaySheetIn .24s cubic-bezier(.22,.85,.32,1)}
    .home-day-sheet-handle{display:block}
    .home-day-foot{padding-bottom:max(.95rem,env(safe-area-inset-bottom))}
    .home-day-foot .home-day-btn{flex:1 1 140px}
}
@media (prefers-reduced-motion: reduce){
    .home-view-slider,.home-delivery-month,.home-pane-enter,.home-day-panel,.home-day-skeleton,.home-cal-cell{animation:none !important;transition:none !important}
}
.home-passkey-prompt{display:grid;grid-template-columns:auto minmax(0,1fr);gap:.85rem;align-items:start;margin-bottom:1rem;padding:1rem 1.05rem;border:1px solid color-mix(in srgb,var(--ui-color-primary,#173d32) 22%,var(--ui-color-border,#d5e0d8));border-radius:18px;background:linear-gradient(135deg,color-mix(in srgb,var(--ui-color-primary,#173d32) 6%,var(--ui-color-surface,#fff)),var(--ui-color-surface,#fff));box-shadow:var(--ui-shadow-sm,0 4px 16px rgb(15 41 31/.06))}
.home-passkey-prompt[hidden]{display:none !important}
.home-passkey-icon{display:grid;place-items:center;width:44px;height:44px;border-radius:14px;background:var(--theme-emerald-soft,var(--ui-color-primary-soft));color:var(--theme-emerald-a,var(--ui-color-primary));font-size:1.45rem;flex:0 0 auto}
:is(html.dark,[data-theme="dark"]) .home-passkey-icon{color:var(--theme-accent,#cfe866)}
.home-passkey-copy h3{margin:0;font-size:.96rem;font-weight:800;color:var(--ui-color-text,#13251d)}
.home-passkey-copy p{margin:.2rem 0 0;font-size:.82rem;line-height:1.42;color:var(--ui-color-text-secondary,#4f6459)}
.home-passkey-actions{grid-column:1/-1;display:flex;flex-wrap:wrap;gap:.55rem;margin-top:.1rem}
.home-passkey-actions .home-day-btn{min-height:40px;flex:1 1 140px}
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
            <a class="home-switch-org" href="{{ route('tenant.select') }}">
                <i class="ph ph-arrows-left-right" aria-hidden="true"></i>
                {{ $currentTenant ? 'Trocar organização' : 'Ver organizações' }}
            </a>
        @endif
        @if($currentTenant)
            <div class="home-lume-bar dot-shortcuts" hidden>
                <button type="button" data-dot-start="Ajuda"><i class="ph ph-waveform" aria-hidden="true"></i> Pergunte ao Lume</button>
                <a href="#home-tools"><i class="ph ph-squares-four" aria-hidden="true"></i> Ferramentas</a>
            </div>
        @endif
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
            @if($suggestedPortals->count() > 3)
                <span class="home-rail-hint"><i class="ph ph-hand-swipe-left" aria-hidden="true"></i> Deslize para ver mais</span>
            @endif
        </section>
    @endif

    <div @class(['home-workspace', 'has-activity' => ! empty($activityTabs)])>
        <section class="home-directory" id="home-tools" aria-labelledby="home-tools-title">
            <div class="home-dir-top">
                <div class="home-dir-title">
                    <h2 id="home-tools-title">Ferramentas</h2>
                    <span class="home-count" data-home-results-label>{{ $portals->count() }} {{ $portals->count() === 1 ? 'acesso' : 'acessos' }}</span>
                </div>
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
            </div>

            @if($portals->isNotEmpty())
                <div class="home-portal-groups">
                    @foreach($portalAreas as $area => $group)
                        @continue(! $portalGroups->has($area))
                        <section class="home-portal-group" data-home-portal-group data-home-area="{{ $area }}" id="home-area-{{ $area }}" aria-labelledby="home-group-{{ $area }}">
                            <div class="home-group-heading">
                                <h3 id="home-group-{{ $area }}">{{ $group }}</h3>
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
                <p class="home-muted" style="margin-top:1rem">{{ $error ?? 'Nenhum portal disponível para sua conta nesta organização.' }}</p>
            @endif
        </section>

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
                    <section id="home-panel-deliveries" @if(count($activityTabs) > 1) role="tabpanel" @endif data-hub-delivery-chart="{{ route('hub.deliveries.month', $currentTenant->id) }}" data-delivery-analytics-url="{{ route('hub.deliveries.analytics', $currentTenant->id) }}" data-delivery-day-url="{{ route('hub.deliveries.day', $currentTenant->id) }}" data-current-month="{{ now('America/Sao_Paulo')->format('Y-m') }}" aria-labelledby="home-delivery-title">
                        <header class="home-block-head home-delivery-head">
                            <h2 id="home-delivery-title">{{ $deliveries['title'] }}</h2>
                            <div class="home-delivery-actions">
                                <div class="home-view-toggle" data-active-mode="calendar" role="tablist" aria-label="Visualização das entregas">
                                    <span class="home-view-slider" aria-hidden="true"></span>
                                    <button type="button" class="is-active" data-delivery-view="calendar" role="tab" aria-selected="true"><i class="ph ph-calendar-blank" aria-hidden="true"></i> Calendário</button>
                                    <button type="button" data-delivery-view="charts" role="tab" aria-selected="false"><i class="ph ph-chart-bar" aria-hidden="true"></i> Gráficos</button>
                                </div>
                                <div class="home-delivery-controls" data-delivery-month-nav>
                                    <button type="button" class="home-delivery-today" data-delivery-today-jump hidden>Hoje</button>
                                    <button type="button" data-delivery-back aria-label="Mês anterior" title="Mês anterior"><i class="ph ph-caret-left" aria-hidden="true"></i></button>
                                    <button type="button" data-delivery-forward aria-label="Próximo mês" title="Próximo mês"><i class="ph ph-caret-right" aria-hidden="true"></i></button>
                                </div>
                            </div>
                        </header>
                        <div data-delivery-calendar-pane>
                            <div class="home-delivery-cal-host" data-delivery-scroll tabindex="0" role="region" aria-label="Gráfico mensal de entregas">
                                @include('hub.delivery-month', ['month' => $deliveries])
                            </div>
                            <div class="home-cal-legend" aria-hidden="true">
                                <span><i class="swatch heat-0"></i> Sem entregas</span>
                                <span><i class="swatch heat-1"></i> Poucas</span>
                                <span><i class="swatch heat-2"></i> Moderado</span>
                                <span><i class="swatch heat-3"></i> Alto</span>
                            </div>
                            <p class="home-muted home-chart-caption" data-chart-caption aria-live="polite">Toque em um dia com entregas para ver os detalhes.</p>
                        </div>
                        <div class="home-delivery-charts" data-delivery-charts-pane hidden>
                            <div class="home-period-chips" role="group" aria-label="Período do gráfico">
                                <button type="button" data-analytics-period="30d">30 dias</button>
                                <button type="button" class="is-active" data-analytics-period="90d">90 dias</button>
                                <button type="button" data-analytics-period="6m">6 meses</button>
                                <button type="button" data-analytics-period="year">Este ano</button>
                                <button type="button" data-analytics-period="all">Tudo</button>
                            </div>
                            <div class="home-analytics-body" data-delivery-analytics-body aria-live="polite"></div>
                        </div>
                        <p class="home-muted home-delivery-status" data-delivery-status role="status"></p>
                        @unless($navigationUrls->contains($deliveries['url']) || $quickLinks->contains('url', $deliveries['url']))
                            <a class="home-link" href="{{ $deliveries['url'] }}">Ver entregas <i class="ph ph-arrow-right" aria-hidden="true"></i></a>
                        @endunless
                        <dialog class="home-day-dialog" id="home-delivery-day-dialog" aria-labelledby="home-day-dialog-title">
                            <div class="home-day-panel">
                                <span class="home-day-sheet-handle" aria-hidden="true"></span>
                                <header class="home-day-head">
                                    <span class="home-day-head-icon" aria-hidden="true"><i class="ph-duotone ph-package"></i></span>
                                    <div>
                                        <h2 id="home-day-dialog-title">Entregas do dia</h2>
                                        <p id="home-day-dialog-subtitle">Carregando...</p>
                                    </div>
                                    <button type="button" class="home-day-close" data-back-close aria-label="Fechar">
                                        <i class="ph ph-x" aria-hidden="true"></i>
                                    </button>
                                </header>
                                <div class="home-day-body" id="home-day-dialog-body" aria-live="polite"></div>
                                <footer class="home-day-foot">
                                    <button type="button" class="home-day-btn" data-back-close>Fechar</button>
                                    <a class="home-day-btn is-primary" id="home-day-dialog-link" href="{{ $deliveries['url'] }}">
                                        <i class="ph ph-arrow-square-out" aria-hidden="true"></i>
                                        Abrir entregas
                                    </a>
                                </footer>
                            </div>
                        </dialog>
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
<script src="{{ asset('assets/hub-deliveries.js') }}?v=5" defer></script>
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
    const resetFilters = home.querySelector('[data-home-reset-filters]');
    const resultsLabel = home.querySelector('[data-home-results-label]');
    const quick = home.querySelector('[data-home-quick]');
    const areaButtons = [...home.querySelectorAll('[data-home-area-filter]')];
    const groups = [...home.querySelectorAll('[data-home-portal-group]')];
    const empty = home.querySelector('[data-home-empty]');
    let activeArea = 'all';

    const applyFilters = () => {
        const query = normalize((search?.value || '').trim());
        const useArea = query === '' ? activeArea : 'all';
        let matches = 0;

        portals.forEach(portal => {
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
        if (quick) quick.hidden = query !== '';
        if (resultsLabel) {
            if (query) {
                resultsLabel.textContent = `${matches} ${matches === 1 ? 'resultado' : 'resultados'}`;
            } else if (activeArea !== 'all') {
                resultsLabel.textContent = `${matches} ${matches === 1 ? 'acesso' : 'acessos'}`;
            } else {
                resultsLabel.textContent = `${portals.length} ${portals.length === 1 ? 'acesso' : 'acessos'}`;
            }
        }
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
        if (search) {
            search.value = '';
            applyFilters();
            search.focus();
        }
    });
    resetFilters?.addEventListener('click', () => {
        activeArea = 'all';
        if (search) search.value = '';
        applyFilters();
        search?.focus();
    });

    if (search || areaButtons.length) {
        document.addEventListener('keydown', event => {
            if ((event.ctrlKey || event.metaKey) && event.key.toLowerCase() === 'k' && search) {
                event.preventDefault();
                document.getElementById('home-tools')?.scrollIntoView({ behavior: 'smooth', block: 'start' });
                search.focus({ preventScroll: true });
            }
            if (event.key === 'Escape' && document.activeElement === search && search.value) {
                search.value = '';
                applyFilters();
            }
        });
    }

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
