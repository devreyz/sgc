@extends('layouts.campo')

@section('title', 'Ferramentas')
@section('page-title', 'Ferramentas')
@section('home-minimal-header', 'true')

@php
    $currentTenant = $currentTenant ?? null;
    $hasSuperAdmin = $user->isSuperAdmin();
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
    $bentoNavigation = \App\Support\PortalNavigation::hub($currentTenant, $portals->first(), $portals->get(1), 'directory');
    $navigationUrls = collect($bentoNavigation['items'])->pluck('url');
    $quickLinks = $portals->pluck('shortcut')->filter()->reject(fn (array $link) => $navigationUrls->contains($link['url']))->unique('url')->values();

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

    $normalizeResourceUrl = static function ($value): ?string {
        if (blank($value)) return null;
        $value = trim((string) $value);
        if (\Illuminate\Support\Str::startsWith($value, ['http://', 'https://', 'mailto:', 'tel:'])) {
            return $value;
        }
        return \Illuminate\Support\Str::startsWith($value, '/')
            ? url($value)
            : url('/' . ltrim($value, '/'));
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
    if ($whatsappDigits && ! str_starts_with($whatsappDigits, '55')) {
        $whatsappDigits = '55' . $whatsappDigits;
    }
    $tenantPhoneUrl = $phoneDigits ? 'tel:+' . $phoneDigits : null;
    $tenantWhatsappUrl = $whatsappDigits ? 'https://wa.me/' . $whatsappDigits : null;
    $tenantEmailUrl = $tenantEmail ? 'mailto:' . $tenantEmail : null;

    $tenantSocials = collect([
        ['Instagram', 'ph-instagram-logo', $tenantValue(['instagram', 'social.instagram', 'socials.instagram']), 'https://instagram.com/'],
        ['Facebook', 'ph-facebook-logo', $tenantValue(['facebook', 'social.facebook', 'socials.facebook']), 'https://facebook.com/'],
        ['YouTube', 'ph-youtube-logo', $tenantValue(['youtube', 'social.youtube', 'socials.youtube']), 'https://youtube.com/'],
        ['LinkedIn', 'ph-linkedin-logo', $tenantValue(['linkedin', 'social.linkedin', 'socials.linkedin']), 'https://linkedin.com/'],
    ])->map(static function (array $social): ?array {
        [$label, $icon, $value, $baseUrl] = $social;
        if (blank($value)) return null;
        $value = trim((string) $value);
        $url = \Illuminate\Support\Str::startsWith($value, ['http://', 'https://'])
            ? $value
            : $baseUrl . ltrim($value, '@/');
        return compact('label', 'icon', 'url');
    })->filter()->values();

    $tenantRouteParameters = $tenantSlug ? ['tenant' => $tenantSlug] : [];
    $minutesUrl = $resolveNamedRoute(['minutes.index', 'secretary.minutes.index', 'secretariat.minutes.index', 'documents.minutes.index', 'atas.index'], $tenantRouteParameters)
        ?? $normalizeResourceUrl($tenantValue(['hub.links.minutes', 'links.minutes', 'links.atas']));
    $documentsUrl = $resolveNamedRoute(['documents.index', 'secretary.documents.index', 'secretariat.documents.index', 'tenant.documents.index'], $tenantRouteParameters)
        ?? $normalizeResourceUrl($tenantValue(['hub.links.documents', 'links.documents']));
    $eventsUrl = $resolveNamedRoute(['events.index', 'calendar.index', 'tenant.events.index'], $tenantRouteParameters)
        ?? $normalizeResourceUrl($tenantValue(['hub.links.events', 'links.events', 'links.calendar']));

    $hubResources = collect([
        ['label' => 'Atas e reuniões', 'description' => 'Decisões e registros oficiais', 'icon' => 'ph-notebook', 'tone' => 'violet', 'url' => $minutesUrl],
        ['label' => 'Documentos', 'description' => 'Arquivos da organização', 'icon' => 'ph-folder-open', 'tone' => 'blue', 'url' => $documentsUrl],
        ['label' => 'Agenda e eventos', 'description' => 'Compromissos e atividades', 'icon' => 'ph-calendar-dots', 'tone' => 'amber', 'url' => $eventsUrl],
    ])->filter(fn (array $resource) => filled($resource['url']))
        ->reject(fn (array $resource) => $navigationUrls->contains($resource['url']) || $portals->contains('url', $resource['url']) || $quickLinks->contains('url', $resource['url']))
        ->unique('url')
        ->values();

    $configuredNews = data_get($tenantSettings, 'hub.news') ?? data_get($tenantSettings, 'hub_news') ?? data_get($tenantSettings, 'news') ?? [];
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
        })->filter()->values();
@endphp

@section('content')
<section class="ui-page ui-scope campo-home" data-home-root data-history-key="sgc.home.portal.{{ $user->getKey() }}.{{ $currentTenant?->id ?? 'global' }}">
    <div class="home-tools-workspace">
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
<script>
(() => {
    const root = document.querySelector('[data-home-root]');
    if (!root) return;

    const portals = [...root.querySelectorAll('[data-home-portal]')];
    const historyKey = `${root.dataset.historyKey}.frequent`;
    const readVisits = () => {
        try {
            const visits = JSON.parse(localStorage.getItem(historyKey));
            return visits && typeof visits === 'object' ? visits : {};
        } catch { return {}; }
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
    root.addEventListener('click', recordVisit);
    root.addEventListener('auxclick', recordVisit);
    root.addEventListener('click', event => {
        const toggle = event.target.closest('[data-home-disclosure]');
        if (!toggle) return;
        const expanded = toggle.getAttribute('aria-expanded') !== 'true';
        toggle.setAttribute('aria-expanded', String(expanded));
        document.getElementById(toggle.getAttribute('aria-controls')).hidden = !expanded;
    });

    const normalize = value => String(value ?? '').normalize('NFD').replace(/[\u0300-\u036f]/g, '').toLocaleLowerCase('pt-BR');
    const search = root.querySelector('[data-home-search]');
    const clear = root.querySelector('[data-home-search-clear]');
    const resetFilters = root.querySelector('[data-home-reset-filters]');
    const resultsLabel = root.querySelector('[data-home-results-label]');
    const areaButtons = [...root.querySelectorAll('[data-home-area-filter]')];
    const groups = [...root.querySelectorAll('[data-home-portal-group]')];
    const empty = root.querySelector('[data-home-empty]');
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
                search.focus({ preventScroll: true });
            }
            if (event.key === 'Escape' && document.activeElement === search && search.value) {
                search.value = '';
                applyFilters();
            }
        });
    }
})();
</script>
@endpush
