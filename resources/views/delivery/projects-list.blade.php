@extends('layouts.campo')

@section('title', 'Projetos')
@section('page-title', 'Projetos')
@section('user-role', 'Registrador')

@php
    $bentoNavigation = \App\Support\PortalNavigation::make(
        'delivery',
        'projects',
        $tenant->slug ?? request()->route('tenant'),
    );

    $currentStatus = request('status');
    $currentSearch = request('search');
    $counts = collect($statusCounts ?? []);
    $totalCount = (int) ($totalProjects ?? $projects->total());
    $activeCount = (int) ($counts->get('active') ?? 0);
    $awaitingCount = (int) ($counts->get('awaiting_delivery') ?? 0);
    $deliveredCount = (int) ($counts->get('delivered') ?? 0);
    $completedCount = (int) ($counts->get('completed') ?? 0);
    $draftCount = (int) ($counts->get('draft') ?? 0);
    $finishedTotal = $deliveredCount + $completedCount;
@endphp

@section('content')
@include('delivery._campo-style')

<main class="sgc-page delivery-campo">
    <x-ui.page-header
        title="Projetos de venda"
        :subtitle="$tenant->name"
        eyebrow="Operação de entregas"
        icon="folder-open"
        tone="primary"
    >
        <x-slot:meta>
            <span><i class="ph ph-buildings" aria-hidden="true"></i> {{ $totalCount }} {{ $totalCount === 1 ? 'projeto no total' : 'projetos no total' }}</span>
            <span><i class="ph ph-lock-simple" aria-hidden="true"></i> Finalizados permanecem somente para consulta</span>
        </x-slot:meta>

        <x-slot:actions>
            @if(! empty($canPreDistribute))
                <x-ui.button
                    :href="route('pre-distributions.index', ['tenant' => $tenant->slug])"
                    icon="clipboard-text"
                >
                    Pré-distribuições
                </x-ui.button>
            @endif

            <x-ui.button
                :href="route('delivery.dashboard', ['tenant' => $tenant->slug])"
                variant="primary"
                icon="house"
            >
                Painel de entregas
            </x-ui.button>
        </x-slot:actions>
    </x-ui.page-header>

    <x-ui.stat-strip>
        <x-ui.stat
            label="Total de projetos"
            :value="number_format($totalCount, 0, ',', '.')"
            icon="folders"
            tone="primary"
        />
        <x-ui.stat
            label="Em execução"
            :value="number_format($activeCount, 0, ',', '.')"
            icon="play-circle"
            tone="success"
        />
        <x-ui.stat
            label="Aguardando entrega"
            :value="number_format($awaitingCount, 0, ',', '.')"
            icon="truck"
            tone="warning"
        />
        <x-ui.stat
            label="Concluídos / Entregues"
            :value="number_format($finishedTotal, 0, ',', '.')"
            icon="check-circle"
            tone="info"
        />
    </x-ui.stat-strip>

    <x-ui.filter-bar
        :action="route('delivery.projects-list', ['tenant' => $tenant->slug])"
        search-name="search"
        :search-value="$currentSearch"
        placeholder="Buscar por nome do projeto, contrato ou cliente..."
        :clear-url="request()->fullUrlWithQuery(['search' => null])"
        aria-label="Buscar e filtrar projetos"
    >
        @if($currentStatus)
            <x-slot:hiddenFields>
                <input type="hidden" name="status" value="{{ $currentStatus }}">
            </x-slot:hiddenFields>
        @endif

        <x-ui.filter-pill
            :href="request()->fullUrlWithQuery(['status' => null, 'page' => null])"
            :active="! $currentStatus"
            icon="squares-four"
            :count="$totalCount"
        >
            Todos
        </x-ui.filter-pill>

        <x-ui.filter-pill
            :href="request()->fullUrlWithQuery(['status' => 'active', 'page' => null])"
            :active="$currentStatus === 'active'"
            icon="play-circle"
            :count="$activeCount"
        >
            Em execução
        </x-ui.filter-pill>

        <x-ui.filter-pill
            :href="request()->fullUrlWithQuery(['status' => 'awaiting_delivery', 'page' => null])"
            :active="$currentStatus === 'awaiting_delivery'"
            icon="truck"
            :count="$awaitingCount"
        >
            Aguardando entrega
        </x-ui.filter-pill>

        <x-ui.filter-pill
            :href="request()->fullUrlWithQuery(['status' => 'delivered', 'page' => null])"
            :active="$currentStatus === 'delivered'"
            icon="package"
            :count="$deliveredCount"
        >
            Entregue
        </x-ui.filter-pill>

        <x-ui.filter-pill
            :href="request()->fullUrlWithQuery(['status' => 'completed', 'page' => null])"
            :active="$currentStatus === 'completed'"
            icon="check-circle"
            :count="$completedCount"
        >
            Concluído
        </x-ui.filter-pill>

        <x-ui.filter-pill
            :href="request()->fullUrlWithQuery(['status' => 'draft', 'page' => null])"
            :active="$currentStatus === 'draft'"
            icon="pencil-simple"
            :count="$draftCount"
        >
            Rascunho
        </x-ui.filter-pill>
    </x-ui.filter-bar>

    @if($projects->isEmpty())
        <x-ui.empty-state
            title="Nenhum projeto encontrado"
            description="Ajuste a busca ou limpe o filtro de situação para visualizar outros projetos da organização."
            icon="folder-simple-dashed"
        >
            @if($currentStatus || $currentSearch)
                <x-slot:action>
                    <x-ui.button
                        :href="route('delivery.projects-list', ['tenant' => $tenant->slug])"
                        variant="secondary"
                        icon="arrow-counter-clockwise"
                    >
                        Limpar filtros
                    </x-ui.button>
                </x-slot:action>
            @endif
        </x-ui.empty-state>
    @else
        <section class="sgc-projects-grid" aria-label="Lista de projetos">
            @foreach($projects as $proj)
                @php
                    $statusValue = $proj->status->value;
                    $statusTone = match ($statusValue) {
                        'active' => 'success',
                        'awaiting_delivery' => 'warning',
                        'delivered', 'completed' => 'info',
                        'cancelled' => 'danger',
                        default => 'neutral',
                    };
                    $statusIcon = match ($statusValue) {
                        'active' => 'play-circle',
                        'awaiting_delivery' => 'truck',
                        'delivered' => 'package',
                        'completed' => 'check-circle',
                        'cancelled' => 'x-circle',
                        default => 'pencil-simple',
                    };
                    $isEditable = in_array($statusValue, ['active', 'draft', 'awaiting_delivery'], true);
                    $approvedDists = (int) ($proj->deliveries_approved_count ?? 0);
                    $netTotal = (float) ($proj->net_total ?? 0);
                    $progressPct = (float) ($proj->progress_percentage ?? 0);
                    $programLabel = filled($proj->type) ? strtoupper((string) $proj->type) : null;
                    $daysToEnd = ($isEditable && $proj->end_date) ? (int) now()->startOfDay()->diffInDays($proj->end_date->copy()->startOfDay(), false) : null;
                    $isDeadlineSoon = $daysToEnd !== null && $daysToEnd >= 0 && $daysToEnd <= 15;
                    $isOverdue = $daysToEnd !== null && $daysToEnd < 0;
                @endphp

                <x-ui.project-card
                    :title="$proj->title"
                    :customer="$proj->customer->name ?? 'Cliente não informado'"
                    :status-label="$proj->status->getLabel()"
                    :status-tone="$statusTone"
                    :status-icon="$statusIcon"
                    :program="$programLabel"
                    :progress="$progressPct > 0 ? $progressPct : null"
                >
                    <x-slot:meta>
                        @if($proj->reference_year)
                            <span><i class="ph ph-calendar-blank" aria-hidden="true"></i> {{ $proj->reference_year }}</span>
                        @endif

                        @if($proj->start_date && $proj->end_date)
                            <span><i class="ph ph-calendar-dots" aria-hidden="true"></i> {{ $proj->start_date->format('d/m/Y') }} – {{ $proj->end_date->format('d/m/Y') }}</span>
                        @elseif($proj->start_date)
                            <span><i class="ph ph-play" aria-hidden="true"></i> Início {{ $proj->start_date->format('d/m/Y') }}</span>
                        @elseif($proj->end_date)
                            <span><i class="ph ph-flag" aria-hidden="true"></i> Até {{ $proj->end_date->format('d/m/Y') }}</span>
                        @endif

                        @if($proj->contract_number)
                            <span><i class="ph ph-file-text" aria-hidden="true"></i> {{ $proj->contract_number }}</span>
                        @endif

                        @if($isOverdue)
                            <x-ui.badge tone="danger" icon="warning-circle">Prazo vencido</x-ui.badge>
                        @elseif($isDeadlineSoon)
                            <x-ui.badge tone="warning" icon="clock-countdown">Vence em {{ $daysToEnd }} {{ $daysToEnd === 1 ? 'dia' : 'dias' }}</x-ui.badge>
                        @endif
                    </x-slot:meta>

                    <x-slot:kpis>
                        <div class="sgc-project-card__kpi">
                            <span>Distribuições</span>
                            <strong>{{ number_format($approvedDists, 0, ',', '.') }}</strong>
                        </div>
                        <div class="sgc-project-card__kpi">
                            <span>Progresso</span>
                            <strong>{{ number_format($progressPct, 1, ',', '.') }}%</strong>
                        </div>
                        <div class="sgc-project-card__kpi">
                            <span>Líquido</span>
                            <strong>R$ {{ number_format($netTotal, 0, ',', '.') }}</strong>
                        </div>
                    </x-slot:kpis>

                    <x-slot:secondaryActions>
                        <x-ui.button
                            :href="route('delivery.projects.deliveries', ['tenant' => $tenant->slug, 'project' => $proj->id])"
                            size="sm"
                            icon="list-checks"
                            title="Ver entregas do projeto"
                        >
                            Entregas
                        </x-ui.button>
                        <x-ui.button
                            :href="route('delivery.projects.producers', ['tenant' => $tenant->slug, 'project' => $proj->id])"
                            size="sm"
                            icon="users-three"
                            title="Ver produtores e gerar comprovantes"
                        >
                            Produtores
                        </x-ui.button>
                        <x-ui.button
                            :href="route('delivery.projects.associates.index', ['tenant' => $tenant->slug, 'project' => $proj->id])"
                            size="sm"
                            icon="sliders-horizontal"
                            title="Participação e limites"
                        >
                            Limites
                        </x-ui.button>
                    </x-slot:secondaryActions>

                    @if($isEditable)
                        <x-slot:primaryAction>
                            <x-ui.button
                                :href="route('delivery.register', ['tenant' => $tenant->slug, 'project' => $proj->id])"
                                variant="primary"
                                size="sm"
                                icon="plus-circle"
                                :block="true"
                                title="Registrar entregas"
                            >
                                Registrar entregas
                            </x-ui.button>
                        </x-slot:primaryAction>
                    @endif
                </x-ui.project-card>
            @endforeach
        </section>

        @if($projects->hasPages())
            <div class="sgc-pagination">
                {{ $projects->appends(request()->query())->links() }}
            </div>
        @endif
    @endif
</main>
@endsection
