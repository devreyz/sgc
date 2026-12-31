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
<main class="buyer-page">
    <header class="bp-hero">
        <div class="bp-hero-row">
            <div>
                <span class="bp-eyebrow"><i class="ph-fill ph-folder-open" aria-hidden="true"></i> {{ $organization->short_name ?: $organization->name }}</span>
                <h1>Projetos liberados</h1>
                <p>Consulte pedidos, relatórios, faturamentos e solicite entregas para suas unidades.</p>
            </div>
            <div class="bp-hero-actions">
                <a class="bp-btn bp-btn--ghost-hero" href="{{ route('buyer.billings.index', ['tenant' => $tenantSlug]) }}">
                    <i class="ph ph-receipt" aria-hidden="true"></i> Faturamentos
                </a>
            </div>
        </div>
        <div class="bp-hero-kpis">
            <div class="bp-hero-kpi"><span>Projetos ativos</span><strong>{{ $projects->total() }}</strong></div>
            <div class="bp-hero-kpi"><span>Nesta página</span><strong>{{ $projects->count() }}</strong></div>
            <div class="bp-hero-kpi"><span>Pedidos listados</span><strong>{{ $projects->getCollection()->sum('buyer_requests_count') }}</strong></div>
        </div>
    </header>

    <section class="bp-panel">
        <form method="get" class="bp-filter-bar">
            <label class="bp-field bp-field--grow">
                <span>Buscar projeto</span>
                <input class="bp-input" type="search" name="q" value="{{ $search ?? '' }}" placeholder="Título ou código do projeto...">
            </label>
            <button class="bp-btn bp-btn--primary" type="submit"><i class="ph ph-magnifying-glass" aria-hidden="true"></i> Buscar</button>
            @if(filled($search ?? null))
                <a class="bp-btn" href="{{ route('buyer.projects', ['tenant' => $tenantSlug]) }}">Limpar</a>
            @endif
        </form>

        <div class="bp-grid-cards">
            @forelse($projects as $project)
                <a class="bp-item bp-item--card" href="{{ route('buyer.projects.show', ['tenant' => $tenantSlug, 'project' => $project]) }}">
                    <div style="display:flex;justify-content:space-between;gap:.6rem;align-items:flex-start">
                        <div class="min-w-0">
                            <strong>{{ $project->title }}</strong>
                            <small>{{ $project->code ?: 'Projeto ativo' }}</small>
                        </div>
                        <span class="bp-badge is-success">Ativo</span>
                    </div>
                    <div class="bp-item-foot">
                        <span><i class="ph ph-calendar" aria-hidden="true"></i> {{ $project->start_date?->format('d/m/Y') ?: '—' }} – {{ $project->end_date?->format('d/m/Y') ?: '—' }}</span>
                        <span><i class="ph ph-clipboard-text" aria-hidden="true"></i> {{ $project->buyer_requests_count }} pedido(s)</span>
                    </div>
                </a>
            @empty
                <div class="bp-empty">
                    <i class="ph-duotone ph-folder-dashed" aria-hidden="true"></i>
                    <strong>Nenhum projeto encontrado</strong>
                    <span>@if(filled($search ?? null)) Tente limpar a busca para ver todos os projetos liberados. @else Nenhum projeto ativo foi liberado para esta organização. @endif</span>
                </div>
            @endforelse
        </div>
        {{ $projects->links('vendor.pagination.bento') }}
    </section>
</main>
@endsection
