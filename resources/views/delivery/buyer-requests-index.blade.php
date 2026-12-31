@extends('layouts.campo')

@section('title', 'Solicitações de compras')
@section('page-title', 'Solicitações')
@section('user-role', 'Entregas')

@php
    $bentoNavigation = \App\Support\PortalNavigation::make('delivery', 'requests', $tenant->slug);
    $statusFilters = [
        'all' => 'Todas',
        'pending' => 'Aguardando triagem',
        'forwarded' => 'Encaminhadas',
        'in_progress' => 'Em atendimento',
        'completed' => 'Concluídas',
        'cancelled' => 'Canceladas',
    ];
@endphp

@section('content')
<main class="cx-page">
    <x-campo.hero
        :back-url="route('delivery.dashboard', ['tenant' => $tenant->slug])"
        back-label="Painel de entregas"
        title="Solicitações de compras"
        subtitle="Receba, triagem e encaminhe os pedidos das organizações compradoras para os registradores de entregas."
    >
        <x-slot:actions>
            <a href="{{ route('delivery.buyer-limit-requests.index', ['tenant' => $tenant->slug]) }}" class="cx-btn cx-btn--ghost">
                <i class="ph ph-shield-check" aria-hidden="true"></i>
                <span>Limites e conferências @if($pendingLimitsCount > 0)({{ $pendingLimitsCount }})@endif</span>
            </a>
        </x-slot:actions>
    </x-campo.hero>

    <x-campo.stat-strip>
        <x-campo.stat label="Aguardando triagem" :value="$stats['pending']" icon="clock-countdown" tone="warning" :href="route('delivery.buyer-requests.index', ['tenant' => $tenant->slug, 'workflow' => 'pending'])" />
        <x-campo.stat label="Encaminhadas" :value="$stats['forwarded']" icon="paper-plane-tilt" tone="info" :href="route('delivery.buyer-requests.index', ['tenant' => $tenant->slug, 'workflow' => 'forwarded'])" />
        <x-campo.stat label="Em atendimento" :value="$stats['in_progress']" icon="truck" tone="emerald" :href="route('delivery.buyer-requests.index', ['tenant' => $tenant->slug, 'workflow' => 'in_progress'])" />
        <x-campo.stat label="Concluídas" :value="$stats['completed']" icon="check-circle" tone="success" :href="route('delivery.buyer-requests.index', ['tenant' => $tenant->slug, 'workflow' => 'completed'])" />
    </x-campo.stat-strip>

    <x-campo.card title="Filtros" subtitle="Refine por etapa, projeto ou organização compradora." icon="funnel" tone="neutral">
        <form method="get" action="{{ route('delivery.buyer-requests.index', ['tenant' => $tenant->slug]) }}" class="cx-grid-3" style="align-items:end">
            <label class="cx-field">
                <span>Buscar</span>
                <input class="cx-input" type="search" name="q" value="{{ $search }}" placeholder="Nº, organização, projeto...">
            </label>
            <label class="cx-field">
                <span>Etapa</span>
                <select class="cx-select" name="workflow">
                    @foreach($statusFilters as $key => $label)
                        <option value="{{ $key }}" @selected(($workflowFilter ?: 'all') === $key)>{{ $label }}</option>
                    @endforeach
                </select>
            </label>
            <label class="cx-field">
                <span>Projeto</span>
                <select class="cx-select" name="project_id">
                    <option value="">Todos os projetos</option>
                    @foreach($projects as $proj)
                        <option value="{{ $proj->id }}" @selected($projectFilter === (int) $proj->id)>{{ $proj->title }}</option>
                    @endforeach
                </select>
            </label>
            <label class="cx-field">
                <span>Organização compradora</span>
                <select class="cx-select" name="organization_id">
                    <option value="">Todas as organizações</option>
                    @foreach($organizations as $org)
                        <option value="{{ $org->id }}" @selected($organizationFilter === (int) $org->id)>{{ $org->short_name ?: $org->name }}</option>
                    @endforeach
                </select>
            </label>
            <div style="display:flex;gap:.5rem;flex-wrap:wrap;grid-column:span 2;justify-content:flex-end">
                <a class="cx-btn" href="{{ route('delivery.buyer-requests.index', ['tenant' => $tenant->slug]) }}">Limpar</a>
                <button type="submit" class="cx-btn cx-btn--primary">
                    <i class="ph ph-magnifying-glass" aria-hidden="true"></i>
                    <span>Aplicar filtros</span>
                </button>
            </div>
        </form>
    </x-campo.card>

    <x-campo.card :title="'Pedidos recebidos ('.$requests->total().')'" subtitle="Clique em Abrir e encaminhar para direcionar ao registrador de entregas." icon="clipboard-text" tone="emerald">
        @if($requests->isEmpty())
            <x-campo.empty icon="clipboard-text" title="Nenhuma solicitação encontrada" text="Ajuste os filtros ou aguarde o envio de novos pedidos pelo portal da organização compradora." />
        @else
            <div style="display:grid;gap:.75rem">
                @foreach($requests as $req)
                    @php
                        $summary = $req->getAttribute('fulfillment_summary') ?? [];
                        $pct = (int) ($summary['progress_percent'] ?? 0);
                        $itemCount = $req->items->count();
                        $isGrouped = !$req->customer_id && $req->items->pluck('customer_id')->filter()->isEmpty();
                    @endphp
                    <article style="display:grid;gap:.75rem;padding:1rem;border:1px solid var(--cx-border);border-radius:16px;background:var(--cx-surface)">
                        <div style="display:flex;flex-wrap:wrap;justify-content:space-between;align-items:flex-start;gap:.6rem">
                            <div style="min-width:0;flex:1">
                                <div style="display:flex;flex-wrap:wrap;align-items:center;gap:.45rem;margin-bottom:.2rem">
                                    <strong style="font-size:1rem;color:var(--cx-text)">Solicitação #{{ $req->id }}</strong>
                                    <x-campo.pill :tone="$req->workflowTone()" dot>{{ $req->workflowLabel() }}</x-campo.pill>
                                    <x-campo.pill :tone="$req->statusTone()">{{ $req->statusLabel() }}</x-campo.pill>
                                    @if($isGrouped)
                                        <x-campo.pill tone="neutral">Agrupado</x-campo.pill>
                                    @endif
                                </div>
                                <div style="font-size:.86rem;color:var(--cx-text-soft);display:flex;flex-wrap:wrap;gap:.35rem .8rem">
                                    <span><i class="ph ph-buildings" aria-hidden="true"></i> {{ $req->organization?->short_name ?: $req->organization?->name }}</span>
                                    <span><i class="ph ph-folder-open" aria-hidden="true"></i> {{ $req->salesProject?->title }}</span>
                                    <span><i class="ph ph-calendar-blank" aria-hidden="true"></i> {{ $req->created_at?->format('d/m/Y H:i') }}</span>
                                    <span><i class="ph ph-package" aria-hidden="true"></i> {{ $itemCount }} item(ns)</span>
                                    @if($hasWorkflowColumn && $req->assignee)
                                        <span><i class="ph ph-user-check" aria-hidden="true"></i> {{ $req->assignee->name }}</span>
                                    @endif
                                </div>
                            </div>
                            <a href="{{ route('delivery.buyer-requests.show', ['tenant' => $tenant->slug, 'buyerRequest' => $req->id]) }}" class="cx-btn cx-btn--primary cx-btn--sm">
                                <i class="ph ph-paper-plane-tilt" aria-hidden="true"></i>
                                <span>Abrir e encaminhar</span>
                            </a>
                        </div>

                        <div style="display:grid;gap:.35rem">
                            <div style="display:flex;justify-content:space-between;font-size:.78rem;color:var(--cx-text-soft)">
                                <span>Solic.: <strong>{{ number_format((float) ($summary['requested'] ?? 0), 3, ',', '.') }}</strong> · Dist.: <strong>{{ number_format((float) ($summary['distributed'] ?? 0), 3, ',', '.') }}</strong> · Pend.: <strong>{{ number_format((float) ($summary['pending'] ?? 0), 3, ',', '.') }}</strong></span>
                                <strong>{{ $pct }}% atendido</strong>
                            </div>
                            <div style="height:7px;border-radius:999px;background:var(--cx-surface-soft);overflow:hidden">
                                <span style="display:block;height:100%;width:{{ $pct }}%;background:var(--ui-color-primary,#173d32);border-radius:999px"></span>
                            </div>
                        </div>
                    </article>
                @endforeach
            </div>

            @if($requests->hasPages())
                <div style="margin-top:1rem">{{ $requests->links('vendor.pagination.bento') }}</div>
            @endif
        @endif
    </x-campo.card>
</main>
@endsection
