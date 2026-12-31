@extends('layouts.campo')

@section('title', 'Projetos')
@section('page-title', 'Projetos')
@section('user-role', $organization->short_name ?: $organization->name)

@php
    $routeTenant = request()->route('tenant');
    $tenantSlug = is_object($routeTenant) ? $routeTenant->slug : $routeTenant;
    $bentoNavigation = \App\Support\PortalNavigation::make('buyer', 'projects', $tenantSlug);
@endphp

@include('buyer._campo')

@section('content')
<main class="cx-page buyer-page">
    <x-campo.hero
        :eyebrow="$organization->short_name ?: $organization->name"
        eyebrow-icon="folder-open"
        title="Projetos liberados"
        subtitle="Consulte pedidos, relatórios de distribuição, faturamentos e solicite entregas para suas unidades."
    >
        <x-slot:actions>
            <a class="cx-hero-pill" href="{{ route('buyer.billings.index', ['tenant' => $tenantSlug]) }}">
                <i class="ph-duotone ph-receipt" aria-hidden="true"></i>
                <span>Faturamentos</span>
            </a>
            <a class="cx-hero-pill" href="{{ route('buyer.authorizations.index', ['tenant' => $tenantSlug]) }}">
                <i class="ph-duotone ph-seal-check" aria-hidden="true"></i>
                <span>Autorizações</span>
            </a>
        </x-slot:actions>
    </x-campo.hero>

    <x-campo.stat-strip>
        <x-campo.stat label="Projetos ativos" :value="$projects->total()" icon="folder-open" tone="emerald" />
        <x-campo.stat label="Nesta página" :value="$projects->count()" icon="cards" tone="info" />
        <x-campo.stat label="Pedidos listados" :value="$projects->getCollection()->sum('buyer_requests_count')" icon="clipboard-text" tone="success" />
    </x-campo.stat-strip>

    <x-campo.card title="Todos os projetos" subtitle="Selecione um projeto para ver solicitações, entregas e limites." icon="folders" tone="emerald">
        <form method="get" class="cx-filter-bar">
            <label class="cx-field cx-field--grow">
                <span>Buscar projeto</span>
                <input class="cx-input" type="search" name="q" value="{{ $search ?? '' }}" placeholder="Título ou código do projeto...">
            </label>
            <button class="cx-btn cx-btn--primary" type="submit">
                <i class="ph ph-magnifying-glass" aria-hidden="true"></i> Buscar
            </button>
            @if(filled($search ?? null))
                <a class="cx-btn" href="{{ route('buyer.projects', ['tenant' => $tenantSlug]) }}">Limpar</a>
            @endif
        </form>

        <div class="cx-grid-cards">
            @forelse($projects as $project)
                <a class="cx-card-item" href="{{ route('buyer.projects.show', ['tenant' => $tenantSlug, 'project' => $project]) }}">
                    <div class="cx-card-item-head">
                        <div class="min-w-0">
                            <strong>{{ $project->title }}</strong>
                            <small>{{ $project->code ?: 'Projeto ativo' }}</small>
                        </div>
                        <x-campo.pill tone="success" dot>Ativo</x-campo.pill>
                    </div>
                    <div class="cx-card-item-foot">
                        <span><i class="ph ph-calendar" aria-hidden="true"></i> {{ $project->start_date?->format('d/m/Y') ?: '—' }} – {{ $project->end_date?->format('d/m/Y') ?: '—' }}</span>
                        <span><i class="ph ph-clipboard-text" aria-hidden="true"></i> {{ $project->buyer_requests_count }} pedido(s)</span>
                    </div>
                </a>
            @empty
                <x-campo.empty
                    icon="folder-dashed"
                    title="Nenhum projeto encontrado"
                    :text="filled($search ?? null) ? 'Tente limpar a busca para ver todos os projetos liberados.' : 'Nenhum projeto ativo foi liberado para esta organização.'"
                />
            @endforelse
        </div>

        {{ $projects->links('vendor.pagination.bento') }}
    </x-campo.card>
</main>
@endsection
