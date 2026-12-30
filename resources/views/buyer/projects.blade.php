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
        </div>
    </header>

    <section class="bp-panel">
        <form method="get" class="flex flex-wrap gap-2 items-end">
            <label class="grid gap-1 text-xs font-bold flex-1 min-w-[200px]" style="color:var(--bp-muted)">Buscar projeto
                <input class="bp-input" type="search" name="q" value="{{ $search ?? '' }}" placeholder="Título ou código do projeto...">
            </label>
            <button class="bp-btn bp-btn--primary" type="submit"><i class="ph ph-magnifying-glass" aria-hidden="true"></i> Buscar</button>
        </form>

        <div class="bp-grid-cards">
            @forelse($projects as $project)
                <a class="bp-item" style="flex-direction:column;align-items:stretch" href="{{ route('buyer.projects.show', ['tenant' => $tenantSlug, 'project' => $project]) }}">
                    <div style="display:flex;justify-content:space-between;gap:.6rem;align-items:flex-start">
                        <div class="min-w-0">
                            <strong>{{ $project->title }}</strong>
                            <small>{{ $project->code ?: 'Projeto ativo' }}</small>
                        </div>
                        <span class="bp-badge is-success">Ativo</span>
                    </div>
                    <div style="display:flex;flex-wrap:wrap;gap:.5rem .9rem;font-size:.78rem;color:var(--bp-muted);padding-top:.45rem;border-top:1px solid var(--bp-line)">
                        <span><i class="ph ph-calendar" aria-hidden="true"></i> {{ $project->start_date?->format('d/m/Y') ?: '—' }} – {{ $project->end_date?->format('d/m/Y') ?: '—' }}</span>
                        <span><i class="ph ph-clipboard-text" aria-hidden="true"></i> {{ $project->buyer_requests_count }} pedido(s)</span>
                    </div>
                </a>
            @empty
                <p style="color:var(--bp-muted);font-size:.88rem">Nenhum projeto ativo liberado para esta organização.</p>
            @endforelse
        </div>
        {{ $projects->links('vendor.pagination.bento') }}
    </section>
</main>
@endsection
