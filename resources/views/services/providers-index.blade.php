@extends('layouts.campo')

@section('title', 'Prestadores de serviços')
@section('page-title', 'Prestadores de serviços')
@section('user-role', 'Gestão de serviços')

@php
    $routeTenant = request()->route('tenant');

    $tenantSlug = is_object($routeTenant)
        ? ($routeTenant->slug ?? null)
        : $routeTenant;

    $bentoNavigation = \App\Support\PortalNavigation::make(
        'services',
        'providers',
        $tenantSlug
    );

    $providersOnPage = method_exists($providers, 'count')
        ? $providers->count()
        : count($providers);

    $currentPage = method_exists($providers, 'currentPage')
        ? $providers->currentPage()
        : 1;

    $lastPage = method_exists($providers, 'lastPage')
        ? $providers->lastPage()
        : 1;

    $hasActiveFilters =
        filled($search)
        || filled($status);
@endphp

@section('content')
@include('services._campo-style')
<div class="services-campo">




<main class="providers-workspace">
    @if(session('success'))
        <div class="pv-alert">
            <i class="ph-duotone ph-check-circle"></i>
            <span>{{ session('success') }}</span>
        </div>
    @endif

    <header class="pv-head">
        <div class="pv-head-main">
            <span
                class="pv-head-icon"
                aria-hidden="true"
            >
                <i class="ph-duotone ph-users-three"></i>
            </span>

            <div class="pv-head-copy">
                <small>Gestão de serviços</small>

                <h1>Prestadores</h1>

                <div class="pv-head-meta">
                    <span>
                        <i class="ph-duotone ph-user-list"></i>

                        <strong>
                            {{ $summary['total'] }}
                        </strong>

                        cadastrados
                    </span>

                    <span class="pv-dot"></span>

                    <span>
                        <i class="ph-duotone ph-check-circle"></i>

                        <strong>
                            {{ $summary['active'] }}
                        </strong>

                        ativos
                    </span>

                    @if(($summary['without_services'] ?? 0) > 0)
                        <span class="pv-dot"></span>

                        <span>
                            <i class="ph-duotone ph-warning-circle"></i>

                            <strong>
                                {{ $summary['without_services'] }}
                            </strong>

                            sem serviço habilitado
                        </span>
                    @endif
                </div>
            </div>
        </div>

        <a
            class="pv-action primary"
            href="{{ route(
                'services.providers.create',
                $tenantSlug
            ) }}"
        >
            <i class="ph-duotone ph-user-plus"></i>
            <span>Novo prestador</span>
        </a>
    </header>

    <section
        class="pv-summary"
        aria-label="Resumo dos prestadores"
    >
        <div class="pv-summary-item">
            <span
                class="pv-summary-icon"
                aria-hidden="true"
            >
                <i class="ph-duotone ph-users"></i>
            </span>

            <span class="pv-summary-copy">
                <small>Cadastrados</small>
                <strong>{{ $summary['total'] }}</strong>
            </span>
        </div>

        <div class="pv-summary-item active">
            <span
                class="pv-summary-icon"
                aria-hidden="true"
            >
                <i class="ph-duotone ph-check-circle"></i>
            </span>

            <span class="pv-summary-copy">
                <small>Ativos</small>
                <strong>{{ $summary['active'] }}</strong>
            </span>
        </div>

        <div class="pv-summary-item warning">
            <span
                class="pv-summary-icon"
                aria-hidden="true"
            >
                <i class="ph-duotone ph-warning-circle"></i>
            </span>

            <span class="pv-summary-copy">
                <small>Sem serviço habilitado</small>
                <strong>{{ $summary['without_services'] }}</strong>
            </span>
        </div>
    </section>

    <section class="pv-list-panel">
        <header class="pv-list-head">
            <div class="pv-list-title">
                <span
                    class="pv-list-title-icon"
                    aria-hidden="true"
                >
                    <i class="ph-duotone ph-user-list"></i>
                </span>

                <span class="pv-list-title-copy">
                    <strong>Prestadores cadastrados</strong>

                    <span>
                        Pessoas habilitadas para executar serviços.
                    </span>
                </span>
            </div>

            <span class="pv-page-count">
                {{ $providersOnPage }}
                nesta página

                @if($lastPage > 1)
                    · página {{ $currentPage }}
                    de {{ $lastPage }}
                @endif
            </span>
        </header>

        <form
            class="pv-filters"
            method="get"
        >
            <div class="pv-control-wrap pv-search-slot">
                <i
                    class="ph-duotone ph-magnifying-glass pv-control-icon"
                    aria-hidden="true"
                ></i>

                <input
                    class="pv-control"
                    type="search"
                    name="search"
                    value="{{ $search }}"
                    placeholder="Buscar por nome, CPF, telefone ou e-mail"
                    aria-label="Buscar prestador"
                >
            </div>

            <div class="pv-control-wrap">
                <i
                    class="ph-duotone ph-funnel pv-control-icon"
                    aria-hidden="true"
                ></i>

                <select
                    class="pv-control"
                    name="status"
                    aria-label="Filtrar por status"
                >
                    <option value="">
                        Todos os status
                    </option>

                    <option
                        value="active"
                        @selected($status === 'active')
                    >
                        Ativos
                    </option>

                    <option
                        value="inactive"
                        @selected($status === 'inactive')
                    >
                        Inativos
                    </option>
                </select>
            </div>

            <button
                class="pv-action blue"
                type="submit"
            >
                <i class="ph-duotone ph-magnifying-glass"></i>
                <span>Filtrar</span>
            </button>

            @if($hasActiveFilters)
                <div class="pv-clear-slot">
                    <a
                        class="pv-action clear"
                        href="{{ request()->url() }}"
                    >
                        <i class="ph-duotone ph-x-circle"></i>
                        <span>Limpar</span>
                    </a>
                </div>
            @endif
        </form>

        <div class="pv-desktop-list">
            @if($providersOnPage === 0)
                <div class="pv-empty">
                    <div class="pv-empty-content">
                        <span class="pv-empty-icon">
                            <i class="ph-duotone ph-users-three"></i>
                        </span>

                        <h2>Nenhum prestador encontrado</h2>

                        <p>
                            Ajuste os filtros ou crie um novo cadastro
                            para começar a atribuir ordens de serviço.
                        </p>
                    </div>
                </div>
            @else
                <div class="pv-table-wrap">
                    <table
                        class="pv-table"
                        aria-label="Prestadores de serviços"
                    >
                        <thead>
                            <tr>
                                <th>Prestador</th>
                                <th>Tipo / contato</th>
                                <th>Situação</th>
                                <th>Serviços habilitados</th>
                                <th></th>
                            </tr>
                        </thead>

                        <tbody>
                            @foreach($providers as $provider)
                                @php
                                    $services =
                                        $provider
                                            ->allServices
                                            ->values();

                                    $visibleServices =
                                        $services->take(3);

                                    $remainingServices =
                                        max(
                                            0,
                                            $services->count() - 3
                                        );

                                    $initial =
                                        \Illuminate\Support\Str::upper(
                                            \Illuminate\Support\Str::substr(
                                                trim($provider->name),
                                                0,
                                                1
                                            )
                                        );

                                    $contact =
                                        $provider->phone
                                        ?: (
                                            $provider->email
                                            ?: 'Sem contato informado'
                                        );
                                @endphp

                                <tr>
                                    <td>
                                        <div class="pv-provider">
                                            <span
                                                class="pv-avatar"
                                                aria-hidden="true"
                                            >
                                                {{ $initial ?: '?' }}
                                            </span>

                                            <span class="pv-provider-copy">
                                                <strong>
                                                    {{ $provider->name }}
                                                </strong>

                                                <small>
                                                    {{ $provider->getTypeLabel() }}
                                                </small>
                                            </span>
                                        </div>
                                    </td>

                                    <td>
                                        <div class="pv-provider-copy">
                                            <strong>
                                                {{ $provider->getTypeLabel() }}
                                            </strong>

                                            <small>
                                                {{ $contact }}
                                            </small>
                                        </div>
                                    </td>

                                    <td>
                                        <span
                                            class="
                                                pv-status
                                                {{
                                                    $provider->status
                                                        ? 'on'
                                                        : ''
                                                }}
                                            "
                                        >
                                            <i
                                                class="
                                                    ph-duotone
                                                    {{
                                                        $provider->status
                                                            ? 'ph-check-circle'
                                                            : 'ph-pause-circle'
                                                    }}
                                                "
                                            ></i>

                                            {{
                                                $provider->status
                                                    ? 'Ativo'
                                                    : 'Inativo'
                                            }}
                                        </span>
                                    </td>

                                    <td>
                                        <div class="pv-services">
                                            @forelse(
                                                $visibleServices
                                                as $service
                                            )
                                                <span class="pv-service">
                                                    {{ $service->name }}
                                                </span>
                                            @empty
                                                <span class="pv-service warning">
                                                    Nenhum serviço habilitado
                                                </span>
                                            @endforelse

                                            @if($remainingServices > 0)
                                                <span class="pv-service more">
                                                    +{{ $remainingServices }}
                                                </span>
                                            @endif
                                        </div>
                                    </td>

                                    <td>
                                        <a
                                            class="pv-action icon-only"
                                            href="{{ route(
                                                'services.providers.edit',
                                                [
                                                    $tenantSlug,
                                                    $provider,
                                                ]
                                            ) }}"
                                            title="Cadastro e serviços"
                                            aria-label="Configurar {{ $provider->name }}"
                                        >
                                            <i class="ph-duotone ph-sliders-horizontal"></i>
                                        </a>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </div>

        <div class="pv-mobile-list">
            @forelse($providers as $provider)
                @php
                    $services =
                        $provider
                            ->allServices
                            ->values();

                    $visibleServices =
                        $services->take(2);

                    $remainingServices =
                        max(
                            0,
                            $services->count() - 2
                        );

                    $initial =
                        \Illuminate\Support\Str::upper(
                            \Illuminate\Support\Str::substr(
                                trim($provider->name),
                                0,
                                1
                            )
                        );

                    $contact =
                        $provider->phone
                        ?: (
                            $provider->email
                            ?: 'Sem contato informado'
                        );
                @endphp

                <article class="pv-mobile-provider">
                    <div class="pv-mobile-top">
                        <div class="pv-mobile-main">
                            <span
                                class="pv-avatar"
                                aria-hidden="true"
                            >
                                {{ $initial ?: '?' }}
                            </span>

                            <span class="pv-provider-copy">
                                <strong>
                                    {{ $provider->name }}
                                </strong>

                                <small>
                                    {{ $provider->getTypeLabel() }}
                                </small>
                            </span>
                        </div>

                        <span
                            class="
                                pv-status
                                {{
                                    $provider->status
                                        ? 'on'
                                        : ''
                                }}
                            "
                        >
                            <i
                                class="
                                    ph-duotone
                                    {{
                                        $provider->status
                                            ? 'ph-check-circle'
                                            : 'ph-pause-circle'
                                    }}
                                "
                            ></i>

                            {{
                                $provider->status
                                    ? 'Ativo'
                                    : 'Inativo'
                            }}
                        </span>
                    </div>

                    <div class="pv-mobile-facts">
                        <div class="pv-mobile-fact">
                            <small>Contato</small>

                            <strong>
                                {{ $contact }}
                            </strong>
                        </div>

                        <div class="pv-mobile-fact">
                            <small>Serviços</small>

                            <strong>
                                {{ $services->count() }}
                                habilitado(s)
                            </strong>
                        </div>
                    </div>

                    <div class="pv-services">
                        @forelse(
                            $visibleServices
                            as $service
                        )
                            <span class="pv-service">
                                {{ $service->name }}
                            </span>
                        @empty
                            <span class="pv-service warning">
                                Nenhum serviço habilitado
                            </span>
                        @endforelse

                        @if($remainingServices > 0)
                            <span class="pv-service more">
                                +{{ $remainingServices }}
                            </span>
                        @endif
                    </div>

                    <div class="pv-mobile-actions">
                        <a
                            class="pv-action"
                            href="{{ route(
                                'services.providers.edit',
                                [
                                    $tenantSlug,
                                    $provider,
                                ]
                            ) }}"
                        >
                            <i class="ph-duotone ph-sliders-horizontal"></i>
                            <span>Cadastro e serviços</span>
                        </a>
                    </div>
                </article>
            @empty
                <div class="pv-empty">
                    <div class="pv-empty-content">
                        <span class="pv-empty-icon">
                            <i class="ph-duotone ph-users-three"></i>
                        </span>

                        <h2>Nenhum prestador encontrado</h2>

                        <p>
                            Ajuste os filtros ou crie um novo cadastro
                            para começar a atribuir ordens de serviço.
                        </p>
                    </div>
                </div>
            @endforelse
        </div>

        @if(
            method_exists($providers, 'hasPages')
            && $providers->hasPages()
        )
            <div class="pv-pagination">
                {{ $providers->links() }}
            </div>
        @endif
    </section>
</main>
</div>
@endsection
