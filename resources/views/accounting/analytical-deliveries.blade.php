@extends('layouts.campo')

@section('title', 'Relatório Analítico de Entregas')
@section('page-title', 'Relatório Analítico de Entregas')
@section('page-subtitle', $tenant->name)
@section('user-role', 'Contabilidade')

@php
    $bentoNavigation = \App\Support\PortalNavigation::make('accounting', 'reports', $tenant->slug);
    $oldValue = fn (string $key, string $default = ''): string => is_scalar(old($key)) ? (string) old($key) : $default;
    $selectedProjects = array_map('strval', array_filter((array) old('project_ids', []), 'is_scalar'));
    $selectedColumns = (array) old('columns', old('grouping') ? [] : $defaultColumns);
@endphp

@push('styles')
    @vite('resources/css/accounting-portal.css')
@endpush

@section('content')
<main class="cx-page acc-shell">
    <nav class="acc-subtabs" aria-label="Seções de relatórios contábeis">
        <a class="acc-subtab is-active" href="{{ route('accounting.reports.analytical-deliveries', $tenant->slug) }}" aria-current="page">
            <i class="ph-duotone ph-chart-bar" aria-hidden="true"></i>
            Relatório analítico
        </a>
        <a class="acc-subtab" href="{{ route('accounting.program-documents.index', $tenant->slug) }}">
            <i class="ph-duotone ph-files" aria-hidden="true"></i>
            Documentos PAA / PNAE
        </a>
    </nav>

    <x-campo.hero
        eyebrow="Relatórios contábeis"
        eyebrow-icon="chart-bar"
        title="Relatório Analítico de Entregas"
        subtitle="Monte o relatório consolidado por período, projeto, destinatário e colunas personalizadas para visualização em PDF."
    >
        <x-slot:actions>
            <a class="cx-hero-pill" href="{{ route('accounting.program-documents.index', $tenant->slug) }}">
                <i class="ph-duotone ph-files" aria-hidden="true"></i>
                <span>Documentos PAA / PNAE</span>
            </a>
            <a class="cx-hero-pill" href="{{ route('accounting.processes.index', $tenant->slug) }}">
                <i class="ph-duotone ph-receipt" aria-hidden="true"></i>
                <span>Faturamentos</span>
            </a>
        </x-slot:actions>
    </x-campo.hero>

    @if ($errors->any())
        <div class="acc-error" role="alert">
            <div>
                <strong>Confira os filtros informados:</strong>
                <ul>
                    @foreach ($errors->all() as $error)
                        <li>{{ $error }}</li>
                    @endforeach
                </ul>
            </div>
        </div>
    @endif

    @if ($projects->isEmpty())
        <x-campo.empty
            icon="folder-open"
            title="Nenhum projeto de venda disponível"
            description="Quando houver projetos vinculados ao seu acesso contábil, eles aparecerão aqui para emissão do relatório."
        />
    @else
        <form
            action="{{ route('accounting.reports.analytical-deliveries.export', ['tenant' => $tenant->slug, 'preview' => 1]) }}"
            method="POST"
            data-sgc-pdf-form="Relatório Analítico de Entregas"
            data-acc-analytical-form
            class="cx-workspace"
        >
            @csrf

            <div class="cx-workspace-main">
                <x-campo.card
                    title="Período e projetos"
                    subtitle="Defina o intervalo de datas e selecione os projetos de venda que entrarão no relatório."
                    icon="calendar-blank"
                    tone="emerald"
                >
                    <x-slot:actions>
                        <div class="acc-quick-link-row">
                            <button type="button" class="cx-btn cx-btn--sm" data-acc-check-all="projects">Marcar todos</button>
                            <button type="button" class="cx-btn cx-btn--sm" data-acc-clear-all="projects">Limpar</button>
                        </div>
                    </x-slot:actions>

                    <div class="grid gap-4">
                        <div class="grid grid-cols-1 gap-3 sm:grid-cols-2">
                            <x-quick-period start="[name=date_from]" end="[name=date_to]" />
                            <label class="acc-field">
                                <span>Data inicial</span>
                                <input class="acc-input" type="date" name="date_from" required value="{{ $oldValue('date_from', $today->copy()->startOfYear()->toDateString()) }}">
                            </label>
                            <label class="acc-field">
                                <span>Data final</span>
                                <input class="acc-input" type="date" name="date_to" required value="{{ $oldValue('date_to', $today->toDateString()) }}">
                            </label>
                        </div>

                        <fieldset class="min-w-0 grid gap-2 border-0 p-0">
                            <legend class="acc-help" id="report-scope">Projetos de venda</legend>
                            <div class="acc-checkbox-grid" data-acc-project-group>
                                @foreach ($projects as $project)
                                    <label class="acc-checkbox-tile">
                                        <input
                                            type="checkbox"
                                            name="project_ids[]"
                                            value="{{ $project->id }}"
                                            @checked(in_array((string) $project->id, $selectedProjects, true) || (!old('grouping') && $projects->count() === 1))
                                        >
                                        <span class="break-words">{{ $project->title }}</span>
                                    </label>
                                @endforeach
                            </div>
                        </fieldset>
                    </div>
                </x-campo.card>

                <x-campo.card
                    title="Agrupamento e filtros"
                    :subtitle="'Organize a hierarquia do relatório e filtre por '.mb_strtolower($tenant->associateTerm()).' ou destinatário.'"
                    icon="funnel"
                    tone="info"
                >
                    <div class="grid grid-cols-1 gap-3 sm:grid-cols-3">
                        <label class="acc-field">
                            <span>Agrupar por</span>
                            <select class="acc-select" name="grouping">
                                <option value="customer" @selected(old('grouping', 'customer') === 'customer')>Cliente → produtor → produto</option>
                                <option value="associate" @selected(old('grouping') === 'associate')>Produtor → produto → cliente</option>
                            </select>
                        </label>
                        <label class="acc-field">
                            <span>{{ $tenant->associateTerm() }}</span>
                            <select class="acc-select" data-campo-search="Buscar associado" name="associate_id">
                                <option value="">Todos</option>
                                @foreach ($options['associates'] as $id => $name)
                                    <option value="{{ $id }}" @selected($oldValue('associate_id') === (string) $id)>{{ $name }}</option>
                                @endforeach
                            </select>
                        </label>
                        <label class="acc-field">
                            <span>Destino</span>
                            <select class="acc-select" data-campo-search="Buscar destinatário" name="recipient">
                                <option value="">Todos</option>
                                @foreach (['organizations' => ['Organizações compradoras', 'organization'], 'customers' => ['Clientes', 'customer']] as $key => [$label, $kind])
                                    @if ($options[$key]->isNotEmpty())
                                        <optgroup label="{{ $label }}">
                                            @foreach ($options[$key] as $id => $name)
                                                <option value="{{ $kind }}:{{ $id }}" @selected($oldValue('recipient') === $kind.':'.$id)>{{ $name }}</option>
                                            @endforeach
                                        </optgroup>
                                    @endif
                                @endforeach
                            </select>
                        </label>
                    </div>
                </x-campo.card>
            </div>

            <aside class="cx-workspace-side cx-sticky">
                <x-campo.card
                    title="Campos do PDF"
                    subtitle="Escolha as colunas exibidas na pré-visualização e no documento exportado."
                    icon="file-pdf"
                    tone="emerald"
                >
                    <x-slot:actions>
                        <div class="acc-quick-link-row">
                            <button type="button" class="cx-btn cx-btn--sm" data-acc-cols-preset="default">Padrão</button>
                            <button type="button" class="cx-btn cx-btn--sm" data-acc-cols-preset="all">Todos</button>
                        </div>
                    </x-slot:actions>

                    <div class="flex flex-wrap gap-2" data-acc-col-group>
                        @foreach ($columns as $key => $label)
                            <label class="acc-chip-check">
                                <input
                                    type="checkbox"
                                    name="columns[]"
                                    value="{{ $key }}"
                                    data-default-col="{{ in_array($key, $defaultColumns, true) ? '1' : '0' }}"
                                    @checked(in_array($key, $selectedColumns, true))
                                >
                                <span>{{ $label }}</span>
                            </label>
                        @endforeach
                    </div>

                    <div class="acc-report-sticky-summary">
                        <div class="acc-report-summary-row">
                            <span>Projetos selecionados</span>
                            <strong data-acc-summary-projects>0</strong>
                        </div>
                        <div class="acc-report-summary-row">
                            <span>Colunas no PDF</span>
                            <strong data-acc-summary-cols>0</strong>
                        </div>
                        <div class="acc-report-summary-row">
                            <span>Agrupamento</span>
                            <strong data-acc-summary-grouping>Cliente</strong>
                        </div>
                    </div>

                    <p data-sgc-pdf-error class="acc-help" role="alert"></p>

                    <button type="submit" class="cx-btn cx-btn--primary cx-btn--block">
                        <i class="ph-duotone ph-file-pdf" aria-hidden="true"></i>
                        <span>Visualizar PDF</span>
                    </button>
                </x-campo.card>
            </aside>
        </form>
    @endif
</main>
@endsection

@push('scripts')
<script>
(() => {
    const form = document.querySelector('[data-acc-analytical-form]');
    if (!form) return;
    const projectBoxes = () => Array.from(form.querySelectorAll('input[name="project_ids[]"]'));
    const colBoxes = () => Array.from(form.querySelectorAll('input[name="columns[]"]'));
    const grouping = form.querySelector('select[name="grouping"]');
    const sumProjects = form.querySelector('[data-acc-summary-projects]');
    const sumCols = form.querySelector('[data-acc-summary-cols]');
    const sumGroup = form.querySelector('[data-acc-summary-grouping]');

    const updateSummary = () => {
        if (sumProjects) sumProjects.textContent = String(projectBoxes().filter(b => b.checked).length);
        if (sumCols) sumCols.textContent = String(colBoxes().filter(b => b.checked).length);
        if (sumGroup && grouping) sumGroup.textContent = grouping.value === 'associate' ? 'Produtor' : 'Cliente';
    };

    form.querySelector('[data-acc-check-all="projects"]')?.addEventListener('click', () => {
        projectBoxes().forEach(b => { b.checked = true; });
        updateSummary();
    });
    form.querySelector('[data-acc-clear-all="projects"]')?.addEventListener('click', () => {
        projectBoxes().forEach(b => { b.checked = false; });
        updateSummary();
    });
    form.querySelector('[data-acc-cols-preset="default"]')?.addEventListener('click', () => {
        colBoxes().forEach(b => { b.checked = b.dataset.defaultCol === '1'; });
        updateSummary();
    });
    form.querySelector('[data-acc-cols-preset="all"]')?.addEventListener('click', () => {
        colBoxes().forEach(b => { b.checked = true; });
        updateSummary();
    });
    form.addEventListener('change', updateSummary);
    updateSummary();
})();
</script>
@endpush
