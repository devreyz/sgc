@extends('layouts.campo')

@section('title', 'Portal Contábil')
@section('page-title', 'Portal Contábil')
@section('page-subtitle', $tenant->name)
@section('user-role', 'Contabilidade')

@php
    $bentoNavigation = \App\Support\PortalNavigation::make(
        'accounting',
        'queue',
        $tenant->slug
    );
@endphp

@push('styles')
    @vite('resources/css/accounting-portal.css')
@endpush

@section('content')
@once
<link
    rel="stylesheet"
    href="https://unpkg.com/@phosphor-icons/web@2.1.1/src/fill/style.css"
>
@endonce

<main
    class="acc-shell accounting-dashboard"
    data-accounting-page="queue"
    data-queue-url="{{ route('accounting.data.queue', ['tenant' => $tenant->slug]) }}"
    data-processes-url="{{ route('accounting.processes.index', ['tenant' => $tenant->slug]) }}"
>
    <section
        class="dashboard-section"
        aria-labelledby="accounting-overview-title"
    >
        <header class="dashboard-section-head">
            <div class="dashboard-section-title">
                <span
                    class="dashboard-section-icon finance"
                    aria-hidden="true"
                >
                    <i class="ph-fill ph-wallet"></i>
                </span>

                <div class="dashboard-section-copy">
                    <h2 id="accounting-overview-title">
                        Visão contábil
                    </h2>

                    <p>
                        Valores e andamento dos faturamentos da organização.
                    </p>
                </div>
            </div>

            <div class="dashboard-section-actions">
                <a
                    class="dashboard-section-action"
                    href="{{ route('accounting.documents.verify', ['tenant' => $tenant->slug]) }}"
                >
                    <i class="ph-fill ph-qr-code" aria-hidden="true"></i>
                    <span>Verificar documento</span>
                </a>
                <a
                    class="dashboard-section-action"
                    href="{{ route('accounting.processes.index', ['tenant' => $tenant->slug]) }}"
                >
                    <span>Processos</span>
                    <i class="ph-fill ph-arrow-right" aria-hidden="true"></i>
                </a>
            </div>
        </header>

        <div
            class="accounting-overview"
            data-queue-summary
            aria-live="polite"
        >
            <article class="accounting-primary">
                <div>
                    <div class="accounting-primary-label">
                        <i class="ph-fill ph-clock-countdown" aria-hidden="true"></i>
                        Carregando saldo
                    </div>

                    <div class="accounting-primary-value">
                        ...
                    </div>

                    <div class="accounting-primary-helper">
                        Consultando os faturamentos em andamento.
                    </div>
                </div>
            </article>

            <div class="accounting-secondary">
                <div class="accounting-kpis">
                    <article class="accounting-kpi">
                        <div class="accounting-kpi-head">
                            <span
                                class="accounting-kpi-icon"
                                aria-hidden="true"
                            >
                                <i class="ph-fill ph-receipt"></i>
                            </span>

                            <span class="accounting-kpi-label">
                                Processos
                            </span>
                        </div>

                        <strong>...</strong>
                    </article>

                    <article class="accounting-kpi workflow">
                        <div class="accounting-kpi-head">
                            <span
                                class="accounting-kpi-icon"
                                aria-hidden="true"
                            >
                                <i class="ph-fill ph-check-circle"></i>
                            </span>

                            <span class="accounting-kpi-label">
                                Fluxo
                            </span>
                        </div>

                        <strong>...</strong>
                    </article>
                </div>
            </div>
        </div>
    </section>

    <section
        class="dashboard-section"
        aria-labelledby="accounting-queue-title"
    >
        <header class="dashboard-section-head">
            <div class="dashboard-section-title">
                <span
                    class="dashboard-section-icon queue"
                    aria-hidden="true"
                >
                    <i class="ph-fill ph-warning-circle"></i>
                </span>

                <div class="dashboard-section-copy">
                    <h2 id="accounting-queue-title">
                        Ações que exigem atenção
                    </h2>

                    <p>
                        Pendências organizadas pela próxima ação necessária.
                    </p>
                </div>
            </div>

            <div class="dashboard-section-actions">
                <span
                    class="section-count"
                    data-queue-total
                >
                    <i class="ph-fill ph-folder"></i>
                    ...
                </span>

                <a
                    class="dashboard-section-action"
                    href="{{ route('accounting.processes.index', ['tenant' => $tenant->slug]) }}"
                >
                    <span>Todos</span>
                    <i class="ph-fill ph-arrow-right"></i>
                </a>
            </div>
        </header>

        <div class="queue-wrap">
            <x-quick-filter target="quick-queue" label="Filtrar pendências por assunto" />
            <div class="queue-table">
                <div
                    class="queue-table-head"
                    aria-hidden="true"
                >
                    <span>Pendência</span>
                    <span>Situação</span>
                    <span>Processos</span>
                    <span></span>
                </div>

                <div
                    class="acc-queue"
                    id="quick-queue" data-queue-list
                    aria-live="polite"
                ></div>
            </div>
        </div>
    </section>
</main>
@endsection

@push('scripts')
    @vite('resources/js/accounting-portal.js')
@endpush
