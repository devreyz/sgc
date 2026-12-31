@extends('layouts.campo')

@section('title', 'Fila Fiscal')
@section('page-title', 'Folhas fiscais')
@section('page-subtitle', $tenant->name)
@section('user-role', 'Contabilidade')

@php
    $bentoNavigation = \App\Support\PortalNavigation::make('accounting', 'fiscal', $tenant->slug);
@endphp

@push('styles')
    @vite('resources/css/accounting-portal.css')
@endpush

@section('content')
<main class="cx-page acc-shell" data-fiscal-queue data-url="{{ route('accounting.fiscal.data', ['tenant' => $tenant->slug]) }}" data-csrf="{{ csrf_token() }}">
    <x-campo.hero
        eyebrow="Faturamentos validados"
        eyebrow-icon="file-text"
        title="Folhas de faturamento"
        subtitle="Imprima o relatório completo do faturamento que representa as entregas, preços, taxas, descontos e totais usados na emissão externa."
    >
        <x-slot:actions>
            <a class="cx-hero-pill" href="{{ route('accounting.processes.index', ['tenant' => $tenant->slug]) }}">
                <i class="ph-duotone ph-receipt" aria-hidden="true"></i>
                <span>Faturamentos</span>
            </a>
            @can('view_accounting_fiscal_settings')
                <a class="cx-hero-pill cx-hero-pill--accent" href="{{ route('accounting.fiscal.settings', ['tenant' => $tenant->slug]) }}">
                    <i class="ph ph-gear-six" aria-hidden="true"></i>
                    <span>Configuração padrão</span>
                </a>
            @endcan
        </x-slot:actions>
    </x-campo.hero>

    <section class="acc-panel" data-mobile-filters>
        <header class="acc-panel-head acc-panel-head-row">
            <div>
                <h2>Folhas prontas e pendentes</h2>
                <p>Filtre rapidamente por situação ou refine por projeto, organização e período.</p>
            </div>
            <button type="button" class="sgc-filter-toggle-btn sgc-filter-toggle-only-mobile" data-mobile-filters-toggle aria-expanded="false">
                <i class="ph ph-sliders-horizontal" aria-hidden="true"></i>
                <span>Filtros</span>
                <span class="sgc-filter-count" data-mobile-filters-count hidden>0</span>
                <i class="ph ph-caret-down" aria-hidden="true"></i>
            </button>
        </header>

        <div class="acc-quick-chips acc-quick-chips-panel" aria-label="Filtrar por situação fiscal">
            <button type="button" class="acc-chip is-active" data-filter-chip-target="select[name='gate']" data-filter-chip-value="" aria-pressed="true">Todas</button>
            <button type="button" class="acc-chip" data-filter-chip-target="select[name='gate']" data-filter-chip-value="ready" aria-pressed="false">
                <i class="ph ph-check-circle" aria-hidden="true"></i> Prontas para emissão
            </button>
            <button type="button" class="acc-chip" data-filter-chip-target="select[name='gate']" data-filter-chip-value="blocked" aria-pressed="false">
                <i class="ph ph-warning-circle" aria-hidden="true"></i> Bloqueadas
            </button>
        </div>

        <form class="acc-filters" data-fiscal-filters>
            <label class="acc-field acc-field-search">
                <span>Buscar</span>
                <input class="acc-input" name="search" placeholder="Faturamento ou destinatário" data-mobile-filters-ignore>
            </label>
            <div class="acc-filters-drawer" data-mobile-filters-body>
                <label class="acc-field"><span>Projeto</span><select class="acc-select" name="project"><option value="">Todos</option></select></label>
                <label class="acc-field"><span>Organização</span><select class="acc-select" name="organization"><option value="">Todas</option></select></label>
                <label class="acc-field">
                    <span>Documento</span>
                    <select class="acc-select" name="document_type">
                        <option value="">Todos</option>
                        <option value="nfe">NF-e</option>
                        <option value="nfse">NFS-e</option>
                        <option value="other">Outro</option>
                    </select>
                </label>
                <label class="acc-field">
                    <span>Situação</span>
                    <select class="acc-select" name="gate">
                        <option value="">Todas</option>
                        <option value="ready">Prontos</option>
                        <option value="blocked">Bloqueados</option>
                    </select>
                </label>
                <label class="acc-field"><span>De</span><input class="acc-input" type="date" name="from"></label>
                <label class="acc-field"><span>Até</span><input class="acc-input" type="date" name="until"></label>
                <div class="acc-filter-actions">
                    <button class="acc-button" type="button" data-clear>Limpar</button>
                </div>
            </div>
        </form>

        <div class="acc-table-wrap">
            <table class="acc-table">
                <thead>
                    <tr>
                        <th>Faturamento</th>
                        <th>Destinatário</th>
                        <th>Projeto</th>
                        <th>Autorização externa</th>
                        <th>Valor para emissão</th>
                        <th>Situação</th>
                        <th>Ação</th>
                    </tr>
                </thead>
                <tbody data-fiscal-table>
                    <tr><td colspan="7"><div class="acc-empty">Carregando...</div></td></tr>
                </tbody>
            </table>
        </div>
        <div class="acc-mobile-list" data-fiscal-mobile></div>
        <div class="acc-pagination" data-fiscal-pagination></div>
    </section>
</main>
@endsection

@push('scripts')
    @vite('resources/js/accounting-fiscal.js')
@endpush
