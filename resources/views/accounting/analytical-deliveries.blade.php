@extends('layouts.campo')

@section('title', 'Relatório Analítico de Entregas')
@section('page-title', 'Relatório Analítico de Entregas')
@section('page-subtitle', $tenant->name)
@section('user-role', 'Contabilidade')

@php
    $bentoNavigation = \App\Support\PortalNavigation::make('accounting', 'processes', $tenant->slug);
    $oldValue = fn (string $key, string $default = ''): string => is_scalar(old($key)) ? (string) old($key) : $default;
    $selectedProjects = array_map('strval', array_filter((array) old('project_ids', []), 'is_scalar'));
    $selectedColumns = (array) old('columns', old('grouping') ? [] : $defaultColumns);
    $control = 'min-w-0 w-full rounded-lg border border-[var(--color-border)] bg-[var(--color-surface)] px-3 py-2 text-sm';
    $panel = 'rounded-xl border border-[var(--color-border)] bg-[var(--color-surface)] p-4';
@endphp

@section('content')
<div class="col-span-full mx-auto grid w-full max-w-5xl gap-4 pb-5">
    <a class="w-fit text-sm font-semibold underline" href="{{ route('accounting.program-documents.index', $tenant->slug) }}">Documentos PAA e PNAE</a>
    <a class="w-fit text-sm font-semibold text-[var(--color-text-secondary)] underline" href="{{ route('accounting.processes.index', ['tenant' => $tenant->slug]) }}">
        Voltar aos faturamentos
    </a>

    @if ($errors->any())
        <div class="rounded-lg border border-red-200 px-4 py-3 text-sm" role="alert">
            <ul class="list-disc space-y-1 pl-4">
                @foreach ($errors->all() as $error)
                    <li>{{ $error }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    @if ($projects->isEmpty())
        <p class="{{ $panel }}">Nenhum projeto de venda está disponível para seu acesso.</p>
    @else
        <form action="{{ route('accounting.reports.analytical-deliveries.export', ['tenant' => $tenant->slug, 'preview' => 1]) }}"
            method="POST" data-sgc-pdf-form="Relatório Analítico de Entregas" class="grid gap-4" style="accent-color:var(--color-primary)">
            @csrf
            <section class="{{ $panel }} grid gap-4" aria-labelledby="report-scope">
                <h2 id="report-scope" class="text-base font-semibold">Período e projetos</h2>
                <div class="grid grid-cols-1 gap-3 sm:grid-cols-2">
                    <x-quick-period start="[name=date_from]" end="[name=date_to]" />
                    <label class="grid min-w-0 gap-1 text-sm font-medium">
                        Data inicial
                        <input class="{{ $control }}" type="date" name="date_from" required value="{{ $oldValue('date_from', $today->copy()->startOfYear()->toDateString()) }}">
                    </label>
                    <label class="grid min-w-0 gap-1 text-sm font-medium">
                        Data final
                        <input class="{{ $control }}" type="date" name="date_to" required value="{{ $oldValue('date_to', $today->toDateString()) }}">
                    </label>
                </div>
                <fieldset class="min-w-0">
                    <legend class="mb-2 text-sm font-medium">Projetos de venda</legend>
                    <div class="grid max-h-72 gap-1 overflow-y-auto rounded-lg border border-[var(--color-border)] p-2 sm:grid-cols-2">
                        @foreach ($projects as $project)
                            <label class="flex min-w-0 cursor-pointer items-start gap-2 rounded-md px-2 py-2 text-sm">
                                <input class="mt-0.5" type="checkbox" name="project_ids[]" value="{{ $project->id }}"
                                    @checked(in_array((string) $project->id, $selectedProjects, true) || (!old('grouping') && $projects->count() === 1))>
                                <span class="break-words">{{ $project->title }}</span>
                            </label>
                        @endforeach
                    </div>
                </fieldset>
            </section>

            <section class="{{ $panel }} grid gap-4" aria-labelledby="report-grouping">
                <h2 id="report-grouping" class="text-base font-semibold">Agrupamento e filtros</h2>
                <div class="grid grid-cols-1 gap-3 sm:grid-cols-3">
                    <label class="grid min-w-0 gap-1 text-sm font-medium">
                        Agrupar por
                        <select class="{{ $control }}" name="grouping">
                            <option value="customer" @selected(old('grouping', 'customer') === 'customer')>Cliente → produtor → produto</option>
                            <option value="associate" @selected(old('grouping') === 'associate')>Produtor → produto → cliente</option>
                        </select>
                    </label>
                    <label class="grid min-w-0 gap-1 text-sm font-medium">
                        {{ $tenant->associateTerm() }}
                        <select class="{{ $control }}" data-campo-search="Buscar associado" name="associate_id">
                            <option value="">Todos</option>
                            @foreach ($options['associates'] as $id => $name)
                                <option value="{{ $id }}" @selected($oldValue('associate_id') === (string) $id)>{{ $name }}</option>
                            @endforeach
                        </select>
                    </label>
                    <label class="grid min-w-0 gap-1 text-sm font-medium">
                        Destino
                        <select class="{{ $control }}" data-campo-search="Buscar destinatário" name="recipient">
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
            </section>

            <fieldset class="{{ $panel }} min-w-0">
                <legend class="px-2 text-base font-semibold">Campos do PDF</legend>
                <div class="grid gap-2 sm:grid-cols-2 lg:grid-cols-3">
                    @foreach ($columns as $key => $label)
                        <label class="flex items-start gap-2 text-sm">
                            <input class="mt-0.5" type="checkbox" name="columns[]" value="{{ $key }}" @checked(in_array($key, $selectedColumns, true))>
                            {{ $label }}
                        </label>
                    @endforeach
                </div>
            </fieldset>

            <div class="flex flex-col items-end gap-2">
                <p data-sgc-pdf-error class="text-sm" role="alert"></p>
                <button type="submit" class="w-full max-w-xs rounded-lg px-5 py-2.5 text-sm font-semibold text-white" style="background:var(--color-primary-deep)">
                    Visualizar PDF
                </button>
            </div>
        </form>
    @endif
</div>
@endsection
