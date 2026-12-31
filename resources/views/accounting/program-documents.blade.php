@extends('layouts.campo')

@section('title', 'Documentos PAA e PNAE')
@section('page-title', 'Documentos PAA e PNAE')
@section('page-subtitle', $tenant->name)
@section('user-role', 'Contabilidade')

@php
    $bentoNavigation = \App\Support\PortalNavigation::make('accounting', 'program-documents', $tenant->slug);
@endphp

@push('styles')
    @vite('resources/css/accounting-portal.css')
@endpush

@section('content')
<main class="acc-shell">
    <nav class="acc-subtabs" aria-label="Seções de relatórios contábeis">
        <a class="acc-subtab" href="{{ route('accounting.reports.analytical-deliveries', $tenant->slug) }}">
            <i class="ph ph-chart-bar" aria-hidden="true"></i>
            Relatório analítico
        </a>
        <a class="acc-subtab is-active" href="{{ route('accounting.program-documents.index', $tenant->slug) }}" aria-current="page">
            <i class="ph ph-files" aria-hidden="true"></i>
            Documentos PAA / PNAE
        </a>
    </nav>

    <header class="acc-topbar">
        <div class="acc-heading">
            <p class="acc-eyebrow">Programas públicos</p>
            <h1>Documentos PAA e PNAE</h1>
            <p>Gere relatórios a partir das distribuições aprovadas, importe documentos externos e organize dossiês de conferência.</p>
        </div>
        <div class="acc-inline-actions">
            <a class="acc-button" href="{{ route('accounting.reports.analytical-deliveries', $tenant->slug) }}">
                <i class="ph ph-chart-bar" aria-hidden="true"></i> Relatório analítico
            </a>
        </div>
    </header>

    @if($errors->any())
        <div class="acc-error" role="alert">{{ $errors->first() }}</div>
    @endif

    <div class="acc-two-col-desktop--aside">
        @if($projects->isEmpty())
            <section class="acc-panel">
                <div class="acc-empty-box">
                    <i class="ph-duotone ph-folder-dashed" aria-hidden="true"></i>
                    <strong>Nenhum projeto PAA ou PNAE disponível</strong>
                    <span>Quando houver projetos públicos liberados para seu acesso, eles aparecerão aqui.</span>
                </div>
            </section>
        @else
            <form class="acc-panel" action="{{ route('accounting.program-documents.generate', $tenant->slug) }}" method="POST" enctype="multipart/form-data">
                @csrf
                <header class="acc-panel-head">
                    <div>
                        <h2>Projeto e período</h2>
                        <p>Os relatórios usam os valores brutos das distribuições aprovadas.</p>
                    </div>
                </header>
                <div class="acc-panel-body grid gap-4">
                    <div class="grid gap-3 sm:grid-cols-3">
                        <label class="acc-field sm:col-span-3">
                            <span>Projeto</span>
                            <select class="acc-select" name="project_id" required>
                                @foreach($projects as $project)<option value="{{ $project->id }}" @selected((string) old('project_id', $selectedProject ?? '') === (string) $project->id)>{{ $project->title }} · {{ strtoupper($project->type) }}</option>@endforeach
                            </select>
                        </label>
                        <label class="acc-field">
                            <span>De</span>
                            <input class="acc-input" type="date" name="date_from" value="{{ old('date_from', now()->startOfMonth()->toDateString()) }}" required>
                        </label>
                        <label class="acc-field">
                            <span>Até</span>
                            <input class="acc-input" type="date" name="date_to" value="{{ old('date_to', today()->toDateString()) }}" required>
                        </label>
                    </div>
                    <div class="acc-inline-actions">
                        <button type="submit" class="acc-button acc-button-primary">
                            <i class="ph ph-file-pdf" aria-hidden="true"></i> Pré-visualizar PDF
                        </button>
                        @if($canManage)
                            <button type="submit" name="issue" value="1" class="acc-button">
                                <i class="ph ph-archive-box" aria-hidden="true"></i> Arquivar PDF
                            </button>
                        @endif
                    </div>
                    @if($canManage)
                        <details class="acc-disclosure">
                            <summary><i class="ph ph-file-arrow-up" aria-hidden="true"></i> Importar relatório CPR</summary>
                            <div class="acc-disclosure-body">
                                @if($canImport)
                                    <div class="grid gap-3 sm:grid-cols-2">
                                        <label class="acc-field">
                                            <span>Número da CPR do projeto</span>
                                            <input class="acc-input" name="expected_cpr" value="{{ old('expected_cpr') }}" maxlength="32" placeholder="UF/0000/00/0000">
                                        </label>
                                        <label class="acc-field">
                                            <span>PDF original</span>
                                            <input class="acc-input" type="file" name="file" accept="application/pdf,.pdf">
                                        </label>
                                    </div>
                                    <div>
                                        <button class="acc-button" type="submit" formaction="{{ route('accounting.program-documents.import', $tenant->slug) }}">Importar e conferir</button>
                                    </div>
                                @else
                                    <p class="acc-help">A extração automática de PDF CPR requer <code>pdftotext</code> configurado via <code>DOCUMENT_PDFTOTEXT</code> no arquivo <code>.env</code> do servidor. A geração de relatórios PAA/PNAE e a importação de XML NF-e já funcionam normalmente.</p>
                                @endif
                            </div>
                        </details>
                        <details class="acc-disclosure">
                            <summary><i class="ph ph-file-code" aria-hidden="true"></i> Importar NF-e</summary>
                            <div class="acc-disclosure-body">
                                <label class="acc-field">
                                    <span>XML com protocolo</span>
                                    <input class="acc-input" type="file" name="xml" accept="application/xml,text/xml,.xml">
                                </label>
                                <div>
                                    <button class="acc-button" type="submit" formaction="{{ route('accounting.program-documents.invoice', $tenant->slug) }}">Importar e conferir</button>
                                </div>
                            </div>
                        </details>
                    @endif
                </div>
            </form>
        @endif

        <section class="acc-panel" aria-labelledby="archived-documents">
            <header class="acc-panel-head">
                <div>
                    <h2 id="archived-documents">Documentos arquivados</h2>
                    <p>Selecione os documentos desejados para montar e baixar o dossiê consolidado.</p>
                </div>
            </header>
            <div class="acc-panel-body grid gap-3">
                <form class="grid gap-3" method="POST" action="{{ route('accounting.program-documents.dossier', $tenant->slug) }}">
                    @csrf
                    @forelse($documents as $document)
                        @php
                            $docBadgeClass = match ($document['status']) {
                                'approved', 'issued' => 'acc-badge-success',
                                'cancelled' => 'acc-badge-danger',
                                default => 'acc-badge-warning',
                            };
                            $docBadgeLabel = match ($document['status']) {
                                'approved' => 'Aprovado',
                                'issued' => 'Emitido',
                                'cancelled' => 'Cancelado',
                                default => 'Em revisão',
                            };
                        @endphp
                        <div class="acc-doc-row">
                            <label>
                                @if($document['status'] !== 'cancelled')<input type="checkbox" name="documents[]" value="{{ $document['id'] }}">@endif
                                <span>{{ $document['title'] }}</span>
                                <span class="acc-badge {{ $docBadgeClass }}">{{ $docBadgeLabel }}</span>
                            </label>
                            @if($document['status'] !== 'issued')
                                <a class="acc-button" href="{{ route('accounting.program-documents.review', [$tenant->slug, $document['id']]) }}">{{ match ($document['status']) { 'approved' => 'Conferência aprovada', 'cancelled' => 'Conferência cancelada', default => 'Revisar conferência' } }}</a>
                            @else
                                <a class="acc-button" data-sgc-pdf href="{{ route('accounting.program-documents.file', [$tenant->slug, $document['id']]) }}">
                                    <i class="ph ph-file-pdf" aria-hidden="true"></i> Abrir PDF
                                </a>
                            @endif
                        </div>
                    @empty
                        <div class="acc-empty-box">
                            <i class="ph-duotone ph-files" aria-hidden="true"></i>
                            <strong>Nenhum documento arquivado</strong>
                            <span>Emita ou importe um documento ao lado para iniciar seu dossiê.</span>
                        </div>
                    @endforelse
                    @if($documents->getCollection()->contains(fn ($document) => $document['status'] !== 'cancelled'))
                        <div>
                            <button class="acc-button acc-button-primary" type="submit">
                                <i class="ph ph-download-simple" aria-hidden="true"></i> Baixar dossiê dos selecionados
                            </button>
                        </div>
                    @endif
                </form>
                {{ $documents->links('vendor.pagination.bento') }}
            </div>
        </section>
    </div>
</main>
@endsection
