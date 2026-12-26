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
<main class="acc-shell">
    <nav class="acc-subtabs" aria-label="Seções de relatórios contábeis">
        <a class="acc-subtab is-active" href="{{ route('accounting.reports.analytical-deliveries', $tenant->slug) }}" aria-current="page">
            <i class="ph ph-chart-bar" aria-hidden="true"></i>
            Relatório analítico
        </a>
        <a class="acc-subtab" href="{{ route('accounting.program-documents.index', $tenant->slug) }}">
            <i class="ph ph-files" aria-hidden="true"></i>
            Documentos PAA / PNAE
        </a>
    </nav>

    <header class="acc-topbar">
        <div class="acc-heading">
            <p class="acc-eyebrow">Relatórios contábeis</p>
            <h1>Relatório Analítico de Entregas</h1>
            <p>Monte o relatório consolidado por período, projeto, destinatário e colunas personalizadas para visualização em PDF.</p>
        </div>
        <div class="acc-back-links">
            <a class="acc-button" href="{{ route('accounting.program-documents.index', $tenant->slug) }}">
                <i class="ph ph-files" aria-hidden="true"></i> Documentos PAA e PNAE
            </a>
            <a class="acc-button" href="{{ route('accounting.processes.index', ['tenant' => $tenant->slug]) }}">
                <i class="ph ph-arrow-left" aria-hidden="true"></i> Voltar aos faturamentos
            </a>
        </div>
    </header>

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
        <section class="acc-panel">
            <div class="acc-panel-body">
                <p class="acc-muted">Nenhum projeto de venda está disponível para seu acesso.</p>
            </div>
        </section>
    @else
        <form action="{{ route('accounting.reports.analytical-deliveries.export', ['tenant' => $tenant->slug, 'preview' => 1]) }}"
            method="POST" data-sgc-pdf-form="Relatório Analítico de Entregas" class="acc-shell">
            @csrf
            <section class="acc-panel" aria-labelledby="report-scope">
                <header class="acc-panel-head">
                    <div>
                        <h2 id="report-scope">Período e projetos</h2>
                        <p>Defina o intervalo de datas e selecione os projetos de venda que entrarão no relatório.</p>
                    </div>
                </header>
                <div class="acc-panel-body grid gap-4">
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
                        <legend class="acc-help">Projetos de venda</legend>
                        <div class="acc-checkbox-grid">
                            @foreach ($projects as $project)
                                <label class="acc-checkbox-tile">
                                    <input type="checkbox" name="project_ids[]" value="{{ $project->id }}"
                                        @checked(in_array((string) $project->id, $selectedProjects, true) || (!old('grouping') && $projects->count() === 1))>
                                    <span class="break-words">{{ $project->title }}</span>
                                </label>
                            @endforeach
                        </div>
                    </fieldset>
                </div>
            </section>

            <section class="acc-panel" aria-labelledby="report-grouping">
                <header class="acc-panel-head">
                    <div>
                        <h2 id="report-grouping">Agrupamento e filtros</h2>
                        <p>Organize a hierarquia do relatório e filtre por {{ mb_strtolower($tenant->associateTerm()) }} ou destinatário.</p>
                    </div>
                </header>
                <div class="acc-panel-body">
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
                                                <option value="{{ $kind }}:{{ $id }}" @selected(old('recipient') === $kind.':'.$id)>{{ $name }}</option>
                                            @endforeach
                                        </optgroup>
                                    @endif
                                @endforeach
                            </select>
                        </label>
                    </div>
                </div>
            </section>

            <fieldset class="acc-panel min-w-0 border-0 p-0">
                <header class="acc-panel-head">
                    <div>
                        <h2>Campos do PDF</h2>
                        <p>Escolha as colunas exibidas na pré-visualização e no documento exportado.</p>
                    </div>
                </header>
                <div class="acc-panel-body">
                    <div class="acc-checkbox-grid acc-checkbox-grid--3">
                        @foreach ($columns as $key => $label)
                            <label class="acc-checkbox-tile">
                                <input type="checkbox" name="columns[]" value="{{ $key }}" @checked(in_array($key, $selectedColumns, true))>
                                <span>{{ $label }}</span>
                            </label>
                        @endforeach
                    </div>
                </div>
            </fieldset>

            <div class="acc-form-actions-end">
                <p data-sgc-pdf-error class="acc-help" role="alert"></p>
                <button type="submit" class="acc-button acc-button-primary">
                    <i class="ph ph-file-pdf" aria-hidden="true"></i> Visualizar PDF
                </button>
            </div>
        </form>
    @endif
</main>
@endsection
