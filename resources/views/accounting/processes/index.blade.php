@extends('layouts.campo')

@section('title', 'Faturamentos')
@section('page-title', 'Faturamentos')
@section('page-subtitle', $tenant->name)
@section('user-role', 'Contabilidade')

@php
    $bentoNavigation = \App\Support\PortalNavigation::make('accounting', 'processes', $tenant->slug);
@endphp

@push('styles')
    @vite('resources/css/accounting-portal.css')
@endpush

@section('content')
@once
<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/@phosphor-icons/web@2.1.2/src/regular/style.css">
<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/@phosphor-icons/web@2.1.2/src/fill/style.css">
@endonce

<main
    class="acc-shell accounting-processes"
    data-accounting-page="processes"
    data-processes-data-url="{{ route('accounting.data.processes', ['tenant' => $tenant->slug]) }}"
>
    <header class="acc-topbar">
        <div class="acc-heading">
            <span class="acc-heading-icon" aria-hidden="true">
                <i class="ph-fill ph-receipt"></i>
            </span>

            <div class="acc-heading-copy">
                <p class="acc-eyebrow">
                    <i class="ph-fill ph-calculator"></i>
                    Contabilidade
                </p>

                <h1>Faturamentos</h1>

                <div class="acc-heading-description">
                    <span>
                        <i class="ph ph-buildings"></i>
                        {{ $tenant->name }}
                    </span>

                    <span class="acc-head-long">
                        <i class="ph ph-arrows-left-right"></i>
                        Distribuições, cobrança e recebimento
                    </span>
                </div>
            </div>
        </div>

        <div class="acc-inline-actions">
            <a class="acc-button" href="{{ route('accounting.reports.analytical-deliveries', ['tenant' => $tenant->slug]) }}">
                <i class="ph ph-chart-bar" aria-hidden="true"></i>
                Relatório analítico
            </a>
            <a class="acc-button" href="{{ route('accounting.program-documents.index', ['tenant' => $tenant->slug]) }}">
                <i class="ph ph-files" aria-hidden="true"></i>
                PAA / PNAE
            </a>

            @can('create', \App\Models\CustomerBillingReceipt::class)
                <a
                    class="acc-button acc-button-primary"
                    href="{{ route('accounting.billings.create', ['tenant' => $tenant->slug]) }}"
                >
                    <i class="ph ph-plus" aria-hidden="true"></i>
                    Novo faturamento
                </a>
            @endcan
        </div>
    </header>

    <section class="acc-panel" data-mobile-filters>
        <header class="process-section-head">
            <div class="process-section-title">
                <span class="process-section-icon" aria-hidden="true">
                    <i class="ph-fill ph-file-text"></i>
                </span>

                <div class="process-section-copy">
                    <h2>Processos de faturamento</h2>
                    <p>Localize cobranças e acompanhe a etapa financeira de cada processo.</p>
                </div>
            </div>

            <div class="process-section-actions">
                <button
                    type="button"
                    class="process-section-count sgc-filter-toggle-btn acc-filter-toggle"
                    data-mobile-filters-toggle
                    aria-expanded="false"
                >
                    <i class="ph ph-sliders-horizontal" aria-hidden="true"></i>
                    <span>Filtros</span>
                    <span class="sgc-filter-count" data-mobile-filters-count hidden>0</span>
                    <i class="ph ph-caret-down" aria-hidden="true"></i>
                </button>
            </div>
        </header>

        <form class="acc-filters" data-process-filters>
            <label class="acc-field acc-field-search">
                <span>
                    <i class="ph ph-magnifying-glass" aria-hidden="true"></i>
                    Buscar
                </span>

                <input
                    class="acc-input"
                    type="search"
                    name="search"
                    maxlength="100"
                    autocomplete="off"
                    placeholder="Número, projeto ou destinatário"
                    data-mobile-filters-ignore
                >
            </label>

            <div class="acc-filters-drawer" data-mobile-filters-body>
                <x-quick-period start="[name=from]" end="[name=until]" />

            <label class="acc-field">
                <span>
                    <i class="ph ph-folder-open" aria-hidden="true"></i>
                    Projeto
                </span>

                <select class="acc-select" name="project">
                    <option value="">Todos os projetos</option>
                </select>
            </label>

            <label class="acc-field">
                <span>
                    <i class="ph ph-wallet" aria-hidden="true"></i>
                    Situação financeira
                </span>

                <select class="acc-select" name="financial_status">
                    <option value="">Todas</option>
                    <option value="draft">Rascunho</option>
                    <option value="pending_payment">Aguardando recebimento</option>
                    <option value="partially_paid">Parcialmente recebido</option>
                    <option value="paid">Recebido</option>
                </select>
            </label>

            <label class="acc-field">
                <span>
                    <i class="ph ph-warning-circle" aria-hidden="true"></i>
                    Pendência
                </span>

                <select class="acc-select" name="pending">
                    <option value="">Todas</option>
                    <option value="review_inconsistency">Corrigir erro de integridade</option>
                    <option value="review_draft">Completar rascunho</option>
                    <option value="review_closed">Enviar para autorização</option>
                    <option value="track_balance">Acompanhar saldo</option>
                </select>
            </label>

            <div class="acc-filter-actions">
                <button
                    class="acc-button acc-button-primary"
                    type="submit"
                >
                    <i class="ph ph-magnifying-glass" aria-hidden="true"></i>
                    Filtrar
                </button>

                <button
                    class="acc-button acc-icon-button"
                    type="button"
                    data-clear-filters
                    aria-label="Limpar filtros"
                    title="Limpar filtros"
                >
                    <i class="ph ph-arrow-counter-clockwise" aria-hidden="true"></i>
                </button>
            </div>

            <details class="acc-advanced">
                <summary>
                    <i class="ph ph-sliders-horizontal" aria-hidden="true"></i>
                    Mais filtros
                    <i
                        class="ph ph-caret-down acc-advanced-caret"
                        aria-hidden="true"
                    ></i>
                </summary>

                <div class="acc-advanced-grid">
                    <label class="acc-field">
                        <span>
                            <i class="ph ph-buildings" aria-hidden="true"></i>
                            Organização compradora
                        </span>

                        <select class="acc-select" name="organization">
                            <option value="">Todas as organizações</option>
                        </select>
                    </label>

                    <label class="acc-field">
                        <span>
                            <i class="ph ph-user-square" aria-hidden="true"></i>
                            Cliente
                        </span>

                        <select class="acc-select" name="customer">
                            <option value="">Todos os clientes</option>
                        </select>
                    </label>

                    <label class="acc-field">
                        <span>
                            <i class="ph ph-calendar-blank" aria-hidden="true"></i>
                            Emissão a partir de
                        </span>

                        <input
                            class="acc-input"
                            type="date"
                            name="from"
                        >
                    </label>

                    <label class="acc-field">
                        <span>
                            <i class="ph ph-calendar-check" aria-hidden="true"></i>
                            Emissão até
                        </span>

                        <input
                            class="acc-input"
                            type="date"
                            name="until"
                        >
                    </label>

                    <label class="acc-field">
                        <span>
                            <i class="ph ph-seal-check" aria-hidden="true"></i>
                            Autorização
                        </span>

                        <select class="acc-select" name="authorization_status">
                            <option value="">Todas</option>
                            <option value="legacy_unsubmitted">Processo anterior ao workflow</option>
                            <option value="sent">Aguardando organização</option>
                            <option value="authorized">Autorizada</option>
                            <option value="correction_requested">Correção solicitada</option>
                            <option value="invalidated">Invalidada</option>
                        </select>
                    </label>

                    <label class="acc-field">
                        <span>
                            <i class="ph ph-file-search" aria-hidden="true"></i>
                            Fiscal
                        </span>

                        <select class="acc-select" name="fiscal_status">
                            <option value="">Todos</option>
                            <option value="not_started">Não iniciado</option>
                        </select>
                    </label>
                </div>
            </details>
            </div>
        </form>

        <div class="acc-table-wrap">
            <table class="acc-table">
                <thead>
                    <tr>
                        <th>Processo</th>
                        <th>Projeto</th>
                        <th>Destinatário</th>
                        <th>Etapa e próxima ação</th>
                        <th>Valor</th>
                        <th>Conferência</th>
                    </tr>
                </thead>

                <tbody data-process-table></tbody>
            </table>
        </div>

        <div
            class="acc-mobile-list"
            data-process-mobile
        ></div>

        <footer
            class="acc-pagination"
            data-process-pagination
        ></footer>
    </section>
</main>
@endsection

@push('scripts')
    @vite('resources/js/accounting-portal.js')
@endpush
