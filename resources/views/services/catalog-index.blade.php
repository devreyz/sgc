@extends('layouts.campo')

@section('title', 'Catálogo')
@section('page-title', 'Catálogo de serviços')
@section('user-role', 'Workspace')

@php
    $routeTenant = request()->route('tenant');

    $tenantSlug = is_object($routeTenant)
        ? ($routeTenant->slug ?? null)
        : $routeTenant;

    $bentoNavigation = \App\Support\PortalNavigation::make(
        'services',
        'catalog',
        $tenantSlug
    );

    $servicesTotal = method_exists($services, 'total')
        ? $services->total()
        : $services->count();

    $servicesOnPage = $services->count();

    $currentPage = method_exists($services, 'currentPage')
        ? $services->currentPage()
        : 1;

    $lastPage = method_exists($services, 'lastPage')
        ? $services->lastPage()
        : 1;

    $versionStatusMeta = static function ($status): array {
        if ($status === null || $status === '') {
            return [
                'label' => 'Sem configuração ativa',
                'class' => 'is-empty',
                'icon' => 'ph-circle-dashed',
            ];
        }

        $value = is_object($status)
            ? (
                method_exists($status, 'getLabel')
                    ? $status->getLabel()
                    : ($status->value ?? (string) $status)
            )
            : (string) $status;

        $normalized = \Illuminate\Support\Str::of(
            is_object($status)
                ? ($status->value ?? $value)
                : $value
        )
            ->lower()
            ->replace([' ', '-'], '_')
            ->value();

        return match ($normalized) {
            'published',
            'active',
            'ativa',
            'ativo',
            'publicada',
            'publicado' => [
                'label' => 'Em uso',
                'class' => 'is-active',
                'icon' => 'ph-check-circle',
            ],

            'draft',
            'rascunho' => [
                'label' => 'Em edição',
                'class' => 'is-draft',
                'icon' => 'ph-note-pencil',
            ],

            'archived',
            'inactive',
            'inativa',
            'inativo',
            'arquivada',
            'arquivado' => [
                'label' => is_string($value) && $value !== ''
                    ? \Illuminate\Support\Str::headline($value)
                    : 'Arquivada',
                'class' => 'is-inactive',
                'icon' => 'ph-archive-box',
            ],

            default => [
                'label' => is_string($value) && $value !== ''
                    ? \Illuminate\Support\Str::headline($value)
                    : 'Configurada',
                'class' => 'is-neutral',
                'icon' => 'ph-circle',
            ],
        };
    };
@endphp

@section('content')
@include('services._campo-style')
<div class="services-campo">




<main class="catalog-workspace">
    <header class="ct-head">
        <div class="ct-head-main">
            <span
                class="ct-head-icon"
                aria-hidden="true"
            >
                <i class="ph-duotone ph-books"></i>
            </span>

            <div class="ct-head-copy">
                <small>Serviços</small>

                <h1>Catálogo de serviços</h1>

                <div class="ct-head-meta">
                    <strong>
                        {{ $servicesTotal }}
                        {{ $servicesTotal === 1
                            ? 'serviço'
                            : 'serviços' }}
                    </strong>

                    @if($lastPage > 1)
                        <span class="ct-dot"></span>

                        <span class="page-meta">
                            Página {{ $currentPage }}
                            de {{ $lastPage }}
                        </span>
                    @endif
                </div>
            </div>
        </div>

        <div class="ct-actions">
            @if(auth()->user()->checkPermissionTo('manage_service_providers'))
                <a class="ct-action" href="{{ route('services.providers.index', $tenantSlug) }}" title="Prestadores e habilitações" aria-label="Prestadores e habilitações">
                    <i class="ph-duotone ph-users-three"></i>
                    <span>Prestadores</span>
                </a>
            @endif
            @if(auth()->user()->checkPermissionTo('simulate_services'))
                <a
                    class="ct-action simulation"
                    href="{{ route(
                        'services.simulations.index',
                        $tenantSlug
                    ) }}"
                    title="Simular serviços"
                    aria-label="Simular serviços"
                >
                    <i class="ph-duotone ph-flask"></i>
                    <span>Simular</span>
                </a>
            @endif

            <a
                class="ct-action create"
                href="{{ route(
                    'services.catalog.create',
                    $tenantSlug
                ) }}"
                title="Novo serviço"
                aria-label="Novo serviço"
            >
                <i class="ph-duotone ph-plus-circle"></i>
                <span>Novo serviço</span>
            </a>
        </div>
    </header>

    <section class="ct-list">
        <header class="ct-list-head">
            <div class="ct-list-title">
                <span
                    class="ct-list-title-icon"
                    aria-hidden="true"
                >
                    <i class="ph-duotone ph-list-dashes"></i>
                </span>

                <span class="ct-list-title-copy">
                    <strong>Serviços configurados</strong>

                    <span>
                        Definições disponíveis para novas ordens e execuções.
                    </span>
                </span>
            </div>

            @if($servicesTotal > 0)
                <span class="ct-page-info">
                    {{ $servicesOnPage }}
                    nesta página
                </span>
            @endif
        </header>

        @if($services->isEmpty())
            <div class="ct-empty">
                <div class="ct-empty-inner">
                    <span
                        class="ct-empty-icon"
                        aria-hidden="true"
                    >
                        <i class="ph-duotone ph-books"></i>
                    </span>

                    <strong>Nenhum serviço cadastrado</strong>

                    <p>
                        Crie o primeiro serviço para começar a configurar
                        versões, campos e regras de execução.
                    </p>

                    <a
                        class="ct-empty-action"
                        href="{{ route(
                            'services.catalog.create',
                            $tenantSlug
                        ) }}"
                    >
                        <i class="ph-duotone ph-plus-circle"></i>
                        Novo serviço
                    </a>
                </div>
            </div>
        @else
            <div class="ct-table-wrap">
                <table
                    class="ct-table"
                    aria-label="Catálogo de serviços"
                >
                    <thead>
                        <tr>
                            <th>Serviço</th>
                            <th>Código</th>
                            <th>Configuração</th>
                            <th>Situação</th>
                            <th aria-label="Ação"></th>
                        </tr>
                    </thead>

                    <tbody>
                        @foreach($services as $service)
                            @php
                                $currentVersion =
                                    $service->currentVersion;

                                $draftVersion =
                                    $service->versions->first();

                                $targetVersion =
                                    $currentVersion
                                    ?? $draftVersion;

                                $status = $versionStatusMeta(
                                    $currentVersion?->status ?? ($service->versions->contains('status', 'retired') ? 'retired' : null)
                                );

                                $versionLabel =
                                    $currentVersion?->version
                                    ?? $draftVersion?->version;

                                $versionsCount =
                                    $service->versions->count();
                            @endphp

                            <tr>
                                <td>
                                    <div class="ct-service">
                                        <span
                                            class="ct-service-icon"
                                            aria-hidden="true"
                                        >
                                            <i class="ph-duotone ph-wrench"></i>
                                        </span>

                                        <span class="ct-service-copy">
                                            <strong
                                                title="{{ $service->name }}"
                                            >
                                                {{ $service->name }}
                                            </strong>

                                            <small>
                                                {{
                                                    $service->versions->contains('status', 'draft') ? 'Edição pendente' : 'Configuração salva'
                                                }}
                                            </small>
                                        </span>
                                    </div>
                                </td>

                                <td>
                                    <span class="ct-code">
                                        {{ $service->code }}
                                    </span>
                                </td>

                                <td>
                                    @if($versionLabel !== null)
                                        <span class="ct-version">
                                            <i class="ph-duotone ph-git-branch"></i>
                                            {{ $service->versions->contains('status', 'draft') ? 'Edição pendente' : 'Atual' }}
                                        </span>
                                    @else
                                        <span class="ct-version empty">
                                            <i class="ph-duotone ph-minus"></i>
                                            Pendente
                                        </span>
                                    @endif
                                </td>

                                <td>
                                    <span
                                        class="
                                            ct-status
                                            {{ $status['class'] }}
                                        "
                                    >
                                        <i
                                            class="
                                                ph-duotone
                                                {{ $status['icon'] }}
                                            "
                                            aria-hidden="true"
                                        ></i>

                                        {{ $status['label'] }}
                                    </span>
                                </td>

                                <td class="ct-open-cell">
                                    @include('services._catalog-remove')
                                    @include('services._catalog-edit-action')
                                    @if($targetVersion)
                                        <a
                                            class="
                                                ct-open
                                                {{
                                                    $currentVersion
                                                        ? ''
                                                        : 'draft'
                                                }}
                                            "
                                            href="{{ route(
                                                'services.catalog.show',
                                                [
                                                    $tenantSlug,
                                                    $targetVersion,
                                                ]
                                            ) }}"
                                        >
                                            {{
                                                $currentVersion
                                                    ? 'Configurar'
                                                    : ($targetVersion->status === 'draft' ? 'Ver configuração' : 'Ver histórico')
                                            }}

                                            <i class="ph-duotone ph-arrow-right"></i>
                                        </a>
                                    @endif
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>

            <div class="ct-mobile">
                @foreach($services as $service)
                    @php
                        $currentVersion =
                            $service->currentVersion;

                        $draftVersion =
                            $service->versions->first();

                        $targetVersion =
                            $currentVersion
                            ?? $draftVersion;

                        $status = $versionStatusMeta(
                            $currentVersion?->status ?? ($service->versions->contains('status', 'retired') ? 'retired' : null)
                        );

                        $versionLabel =
                            $currentVersion?->version
                            ?? $draftVersion?->version;

                        $versionsCount =
                            $service->versions->count();
                    @endphp

                    <article class="ct-mobile-item">
                        <div class="ct-mobile-top">
                            <span
                                class="ct-service-icon"
                                aria-hidden="true"
                            >
                                <i class="ph-duotone ph-wrench"></i>
                            </span>

                            <span class="ct-mobile-main">
                                <strong>
                                    {{ $service->name }}
                                </strong>

                                <small>
                                    Código {{ $service->code }}
                                </small>
                            </span>

                            <span
                                class="
                                    ct-status
                                    {{ $status['class'] }}
                                "
                            >
                                <i
                                    class="
                                        ph-duotone
                                        {{ $status['icon'] }}
                                    "
                                ></i>

                                {{ $status['label'] }}
                            </span>
                        </div>

                        <div class="ct-mobile-meta">
                            <span class="ct-mobile-fact">
                                <small>Configuração</small>

                                <strong>
                                    {{
                                        $versionLabel !== null
                                            ? 'Salva'
                                            : 'Pendente'
                                    }}
                                </strong>
                            </span>

                            <span class="ct-mobile-fact">
                                <small>Edição</small>

                                <strong>
                                    {{ $service->versions->contains('status', 'draft') ? 'Pendente' : 'Sem pendências' }}
                                </strong>
                            </span>

                            <span class="ct-mobile-fact">
                                <small>Código</small>

                                <strong>
                                    {{ $service->code }}
                                </strong>
                            </span>
                        </div>

                        @if($targetVersion)
                            <div class="ct-mobile-bottom">
                                @include('services._catalog-remove')
                                    @include('services._catalog-edit-action')
                                <a
                                    class="
                                        ct-open
                                        {{
                                            $currentVersion
                                                ? ''
                                                : 'draft'
                                        }}
                                    "
                                    href="{{ route(
                                        'services.catalog.show',
                                        [
                                            $tenantSlug,
                                            $targetVersion,
                                        ]
                                    ) }}"
                                >
                                    {{
                                        $currentVersion
                                            ? 'Configurar serviço'
                                            : ($targetVersion->status === 'draft' ? 'Ver configuração' : 'Ver histórico')
                                    }}

                                    <i class="ph-duotone ph-arrow-right"></i>
                                </a>
                            </div>
                        @endif
                    </article>
                @endforeach
            </div>

            @if(
                method_exists($services, 'hasPages')
                && $services->hasPages()
            )
                <div class="ct-pagination">
                    {{ $services->links() }}
                </div>
            @endif
        @endif
    </section>
</main>
</div>
@endsection
