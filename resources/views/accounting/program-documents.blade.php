@extends('layouts.campo')

@section('title', 'Documentos PAA e PNAE')
@section('page-title', 'Documentos PAA e PNAE')

@php
    $bentoNavigation = \App\Support\PortalNavigation::make('accounting', 'processes', $tenant->slug);
    $panel = 'rounded-xl border border-[var(--color-border)] bg-[var(--color-surface)] p-4';
    $control = 'min-w-0 w-full rounded-lg border border-[var(--color-border)] bg-[var(--color-surface)] px-3 py-2 text-sm';
@endphp

@section('content')
<main class="col-span-full mx-auto grid w-full max-w-5xl gap-4 pb-5">
    <a class="w-fit text-sm underline" href="{{ route('accounting.reports.analytical-deliveries', $tenant->slug) }}">Voltar ao relatório analítico</a>
    @if($errors->any())<p role="alert" class="{{ $panel }}">{{ $errors->first() }}</p>@endif
    @if($projects->isEmpty())
        <p class="{{ $panel }}">Nenhum projeto PAA ou PNAE disponível para seu acesso.</p>
    @else
        <form class="{{ $panel }} grid gap-4" action="{{ route('accounting.program-documents.generate', $tenant->slug) }}" method="POST" enctype="multipart/form-data">
            @csrf
            <div>
                <h2 class="font-semibold">Projeto e período</h2>
                <p class="text-sm text-[var(--color-text-secondary)]">Os relatórios usam os valores brutos das distribuições aprovadas.</p>
            </div>
            <div class="grid gap-3 sm:grid-cols-3">
                <label class="grid gap-1 text-sm">Projeto
                    <select class="{{ $control }}" name="project_id" required>
                        @foreach($projects as $project)<option value="{{ $project->id }}" @selected((string) old('project_id', $selectedProject ?? '') === (string) $project->id)>{{ $project->title }} · {{ strtoupper($project->type) }}</option>@endforeach
                    </select>
                </label>
                <label class="grid gap-1 text-sm">De <input class="{{ $control }}" type="date" name="date_from" value="{{ old('date_from', now()->startOfMonth()->toDateString()) }}" required></label>
                <label class="grid gap-1 text-sm">Até <input class="{{ $control }}" type="date" name="date_to" value="{{ old('date_to', today()->toDateString()) }}" required></label>
            </div>
            <div class="flex flex-wrap gap-3">
                <button type="submit" class="campo-button campo-button--accent">Pré-visualizar PDF</button>
                @if($canManage)<button type="submit" name="issue" value="1" class="campo-button">Arquivar PDF</button>@endif
            </div>
            @if($canManage)
                <details class="border-t border-[var(--color-border)] pt-3">
                    <summary class="cursor-pointer font-semibold">Importar relatório CPR</summary>
                    @if($canImport)
                        <div class="mt-3 grid gap-3 sm:grid-cols-2">
                            <label class="grid gap-1 text-sm">Número da CPR do projeto
                                <input class="{{ $control }}" name="expected_cpr" value="{{ old('expected_cpr') }}" maxlength="32" placeholder="UF/0000/00/0000">
                            </label>
                            <label class="grid gap-1 text-sm">PDF original
                                <input class="{{ $control }}" type="file" name="file" accept="application/pdf,.pdf">
                            </label>
                        </div>
                        <button class="campo-button mt-3" type="submit" formaction="{{ route('accounting.program-documents.import', $tenant->slug) }}">Importar e conferir</button>
                    @else
                        <p class="mt-2 text-sm">A extração do PDF CPR está indisponível neste servidor.</p>
                    @endif
                </details>
                <details class="border-t border-[var(--color-border)] pt-3">
                    <summary class="cursor-pointer font-semibold">Importar NF-e</summary>
                    <label class="mt-3 grid gap-1 text-sm">XML com protocolo
                        <input class="{{ $control }}" type="file" name="xml" accept="application/xml,text/xml,.xml">
                    </label>
                    <button class="campo-button mt-3" type="submit" formaction="{{ route('accounting.program-documents.invoice', $tenant->slug) }}">Importar e conferir</button>
                </details>
            @endif
        </form>
    @endif

    <section class="{{ $panel }} grid gap-3" aria-labelledby="archived-documents">
        <h2 class="font-semibold" id="archived-documents">Documentos arquivados</h2>
        <form class="grid gap-3" method="POST" action="{{ route('accounting.program-documents.dossier', $tenant->slug) }}">
            @csrf
            @forelse($documents as $document)
            <div class="flex flex-wrap items-center justify-between gap-2 border-t border-[var(--color-border)] pt-3">
                <label class="flex items-center gap-2">
                    @if($document['status'] !== 'cancelled')<input type="checkbox" name="documents[]" value="{{ $document['id'] }}">@endif
                    {{ $document['title'] }}
                </label>
                @if($document['status'] !== 'issued')
                    <a class="text-sm underline" href="{{ route('accounting.program-documents.review', [$tenant->slug, $document['id']]) }}">{{ match ($document['status']) { 'approved' => 'Conferência aprovada', 'cancelled' => 'Conferência cancelada', default => 'Revisar conferência' } }}</a>
                @else
                    <a class="text-sm underline" data-sgc-pdf href="{{ route('accounting.program-documents.file', [$tenant->slug, $document['id']]) }}">Abrir PDF</a>
                @endif
            </div>
            @empty
                <p class="text-sm text-[var(--color-text-secondary)]">Nenhum documento arquivado.</p>
            @endforelse
            @if($documents->getCollection()->contains(fn ($document) => $document['status'] !== 'cancelled'))
                <button class="campo-button w-fit" type="submit">Baixar dossiê dos selecionados</button>
            @endif
        </form>
        {{ $documents->links() }}
    </section>
</main>
@endsection
