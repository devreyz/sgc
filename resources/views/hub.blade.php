@extends('layouts.campo')

@section('title', 'Início')
@section('page-title', 'Início')
@section('home-minimal-header', 'true')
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
    $portalPriority = array_flip([
        'provider', 'member', 'product-prices', 'member-cards',
        'delivery', 'pre-distributions', 'service-management', 'finance',
        'accounting', 'secretary', 'drive', 'administration',
        'cashier', 'buyer', 'delivery-viewer', 'contributions', 'system',
    ]);
    $portals = $portals->sortBy(fn (array $portal) => $portalPriority[$portal['key'] ?? ''] ?? PHP_INT_MAX)->values();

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
    if ($suggestedPortals->count() < 4 && $portals->count() > $suggestedPortals->count()) {
        $suggestedUrls = $suggestedPortals->pluck('url');
        $extras = $portals->reject(fn (array $portal) => $suggestedUrls->contains($portal['url']));
        $suggestedPortals = $suggestedPortals->concat($extras)->values();
    }

    $quickLinks = $portals->pluck('shortcut')->filter()->reject(fn (array $link) => $navigationUrls->contains($link['url']))->unique('url')->values();
    $hasFinance = $currentTenant?->id && (($showBillingTotals ?? false) || $portals->contains(fn (array $portal) => in_array($portal['key'] ?? '', ['member', 'provider'], true)));
    $activityTabs = array_filter([
        'deliveries' => ! empty($deliveries) ? 'Entregas' : null,
        'agenda' => ! empty($activity) ? 'Agenda' : null,
        'finance' => $hasFinance ? 'Financeiro' : null,
    ]);
    $initialTab = array_key_first($activityTabs);
    $toolsUrl = \Illuminate\Support\Facades\Route::has('hub.tools') ? route('hub.tools') : route('home');
@endphp

@section('content')
<style>
.home-delivery-head{flex-wrap:wrap;gap:.5rem;margin-bottom:.35rem}
.home-delivery-head h2{font-size:.96rem}
.home-delivery-actions{display:flex;align-items:center;gap:.4rem;flex-wrap:wrap}
.home-view-toggle{position:relative;display:inline-grid;grid-template-columns:1fr 1fr;padding:3px;border-radius:10px;background:var(--ui-color-surface-soft,#eef4f0);border:1px solid var(--ui-color-border,#d5e0d8);isolation:isolate}
.home-view-slider{position:absolute;z-index:0;top:3px;bottom:3px;left:3px;width:calc(50% - 3px);border-radius:7px;background:var(--theme-gradient-brand,var(--ui-color-primary,#173d32));box-shadow:var(--ui-shadow-xs,0 2px 6px rgb(0 0 0/.12));transition:transform .26s cubic-bezier(.22,.85,.32,1);pointer-events:none}
.home-view-toggle[data-active-mode="charts"] .home-view-slider{transform:translateX(100%)}
.home-view-toggle button{position:relative;z-index:1;display:inline-flex;align-items:center;justify-content:center;gap:.3rem;min-height:32px;padding:0 .65rem;border:0;border-radius:7px;background:transparent;color:var(--ui-color-text-secondary,#4f6459);font-size:.75rem;font-weight:700;cursor:pointer;white-space:nowrap;transition:color .2s ease}
.home-view-toggle button.is-active{color:var(--theme-on-emerald,#fff)}
.home-delivery-controls{display:inline-flex;align-items:center;gap:.3rem}
.home-delivery-controls button{width:34px;height:34px;border-radius:9px}
.home-delivery-today{width:auto !important;min-height:32px;padding:0 .6rem;border-radius:9px;border:1px solid var(--theme-emerald-border,var(--ui-color-border,#d5e0d8));background:var(--theme-emerald-soft,var(--ui-color-surface-soft,#eef4f0));color:var(--theme-emerald-a,var(--ui-color-primary,#173d32));font-size:.72rem;font-weight:750;cursor:pointer;transition:background-color .15s ease,transform .15s ease}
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
.home-cal-weekdays{display:grid;grid-template-columns:repeat(7,minmax(0,1fr));gap:3px;margin:4px 0 3px;text-align:center;font-size:.68rem;font-weight:700;color:var(--ui-color-text-muted,#5a7064);text-transform:uppercase}
.home-cal-grid{display:grid;grid-template-columns:repeat(7,minmax(0,1fr));grid-template-rows:repeat(6,40px);gap:3px}
.home-cal-cell{position:relative;display:flex;flex-direction:column;align-items:center;justify-content:center;gap:2px;border:1px solid var(--ui-color-border,#dce6df);border-radius:10px;background:var(--ui-color-surface,#fff);color:var(--ui-color-text,#13251d);font-size:.8rem;font-weight:650;cursor:pointer;padding:0;transition:transform .14s ease,border-color .14s ease,box-shadow .14s ease}
.home-cal-cell.has-delivery:not(.is-outside):hover{transform:translateY(-1px);box-shadow:0 6px 14px rgb(15 41 31/.1)}
.home-cal-cell.has-delivery:not(.is-outside):active{transform:scale(.95)}
.home-cal-cell.is-outside{opacity:.36;background:var(--ui-color-surface-soft,#f2f6f3)}
.home-cal-cell.is-today{border:2px solid var(--ui-color-primary,#173d32);font-weight:800}
.home-cal-cell.heat-1{background:color-mix(in srgb,var(--ui-color-success,#219653) 18%,var(--ui-color-surface,#fff));border-color:color-mix(in srgb,var(--ui-color-success,#219653) 38%,var(--ui-color-border,#d5e0d8))}
.home-cal-cell.heat-2{background:color-mix(in srgb,var(--theme-emerald-a,#165b42) 30%,var(--ui-color-surface,#fff));border-color:var(--theme-emerald-a,#165b42);color:#0e2f22}
.home-cal-cell.heat-3{background:var(--theme-gradient-brand,linear-gradient(135deg,#173d32,#22b57e));border-color:var(--theme-emerald-b,#0f3f2e);color:var(--theme-on-emerald,#fff)}
:is(html.dark,[data-theme="dark"]) .home-cal-cell.heat-2{color:#eef7f2}
.home-cal-cell[aria-pressed="true"]{outline:2px solid var(--theme-accent,#cfe866);outline-offset:1px;transform:scale(.97)}
.home-cal-badge{font-size:.64rem;font-weight:800;line-height:1;padding:1px 4px;border-radius:999px;background:rgba(255,255,255,.9);color:#173d32}
.home-cal-cell.heat-3 .home-cal-badge{background:var(--theme-accent,#cfe866);color:#173c2e}
.home-cal-legend{display:flex;flex-wrap:wrap;gap:8px;margin-top:8px;font-size:.72rem;color:var(--ui-color-text-muted,#5a7064)}
.home-cal-legend span{display:inline-flex;align-items:center;gap:4px}
.home-cal-legend .swatch{width:10px;height:10px;border-radius:3px;border:1px solid var(--ui-color-border,#d5e0d8);display:inline-block}
.home-cal-legend .swatch.heat-1{background:color-mix(in srgb,var(--ui-color-success,#219653) 22%,transparent)}
.home-cal-legend .swatch.heat-2{background:color-mix(in srgb,var(--theme-emerald-a,#165b42) 45%,transparent)}
.home-cal-legend .swatch.heat-3{background:var(--theme-emerald-a,#165b42)}
.home-period-chips{display:flex;flex-wrap:wrap;gap:6px;margin:6px 0 10px}
.home-period-chips button{min-height:32px;padding:0 12px;border-radius:999px;border:1px solid var(--ui-color-border,#d5e0d8);background:var(--ui-color-surface-soft,#f2f6f3);color:var(--ui-color-text-secondary,#4f6459);font-size:.76rem;font-weight:700;cursor:pointer;transition:background-color .15s ease,color .15s ease,border-color .15s ease}
.home-period-chips button.is-active{background:var(--theme-gradient-brand,var(--ui-color-primary,#173d32));border-color:transparent;color:var(--theme-on-emerald,#fff)}
.home-analytics-kpis{display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:8px;margin-bottom:10px}
.home-analytics-kpi{padding:9px;border-radius:12px;background:var(--ui-color-surface-soft,#f2f6f3);border:1px solid var(--ui-color-border,#d5e0d8)}
.home-analytics-kpi small{display:block;font-size:.72rem;color:var(--ui-color-text-muted,#5a7064)}
.home-analytics-kpi strong{display:block;font-size:1.02rem;font-weight:800;color:var(--ui-color-text,#13251d);font-variant-numeric:tabular-nums}
.home-chart-card{padding:11px;border-radius:12px;border:1px solid var(--ui-color-border,#d5e0d8);background:var(--ui-color-surface,#fff);margin-bottom:10px}
.home-chart-card h3{margin:0 0 8px;font-size:.84rem;font-weight:750;color:var(--ui-color-text,#13251d)}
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

    {{-- 1. Hero verde compacto --}}
    <section class="home-feature home-feature--compact home-rings" aria-labelledby="home-greeting">
        <div class="home-welcome">
            <h2 id="home-greeting">Olá, {{ $firstName }}</h2>
            <p class="home-welcome-date">
                <i class="ph ph-sun-horizon" aria-hidden="true"></i>
                {{ today($currentTenant?->timezone ?: config('app.timezone'))->locale('pt_BR')->translatedFormat('l, d \\d\\e F') }}
            </p>
        </div>
        @if($currentTenant)
            <div class="home-lume-bar dot-shortcuts" hidden>
                <button type="button" class="home-lume-cta" data-dot-start="Ajuda">
                    <i class="ph ph-waveform" aria-hidden="true"></i>
                    <span>Pergunte ao Lume</span>
                </button>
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

    {{-- 2. Acesso rápido — grade fixa com 4 atalhos --}}
    @if($suggestedPortals->isNotEmpty())
        <section class="home-block home-quick" aria-labelledby="home-quick-title" data-home-quick>
            <div class="home-block-head">
                <h2 id="home-quick-title">Acesso rápido</h2>
                <a class="home-link" href="{{ $toolsUrl }}">Ver todas <i class="ph ph-arrow-right" aria-hidden="true"></i></a>
            </div>
            <nav class="home-quickgrid" aria-label="Acessos rápidos">
                @foreach($suggestedPortals as $portal)
                    @php
                        [$label, $icon] = $quickLabels[$portal['key'] ?? '']
                            ?? [\Illuminate\Support\Str::of($portal['name'])->before(' ')->toString(), $portalIcons[$portal['icon'] ?? ''] ?? 'ph-squares-four'];
                    @endphp
                    <a class="home-quicktile" href="{{ $portal['url'] }}" data-home-quick-portal data-portal-key="{{ $portal['key'] }}" @if($loop->index >= 4) hidden @endif>
                        <span class="home-quicktile__icon"><i class="ph-duotone {{ $icon }}" aria-hidden="true"></i></span>
                        <strong>{{ $label }}</strong>
                    </a>
                @endforeach
            </nav>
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
    @else
        <section class="home-activity home-activity-empty" aria-label="Ferramentas disponíveis">
            <span class="home-activity-empty__icon" aria-hidden="true"><i class="ph-duotone ph-squares-four"></i></span>
            <div>
                <strong>Acesse seus módulos</strong>
                <p class="home-muted">{{ $error ?? 'Encontre todas as ferramentas e áreas da sua organização em um só lugar.' }}</p>
            </div>
            @if($portals->isNotEmpty())
                <a class="home-day-btn is-primary" href="{{ $toolsUrl }}">
                    <i class="ph ph-squares-four" aria-hidden="true"></i>
                    Abrir ferramentas
                </a>
            @endif
        </section>
    @endif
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
        const grid = quickPortals[0].parentElement;
        sorted.forEach((portal, index) => {
            portal.hidden = index >= 4;
            grid.append(portal);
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
