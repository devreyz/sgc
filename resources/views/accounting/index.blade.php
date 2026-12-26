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
                    href="{{ route('accounting.reports.analytical-deliveries', ['tenant' => $tenant->slug]) }}"
                >
                    <i class="ph-fill ph-chart-bar" aria-hidden="true"></i>
                    <span>Relatórios</span>
                </a>
                @can('create', \App\Models\CustomerBillingReceipt::class)
                    <a
                        class="dashboard-section-action is-primary"
                        href="{{ route('accounting.billings.create', ['tenant' => $tenant->slug]) }}"
                    >
                        <i class="ph ph-plus" aria-hidden="true"></i>
                        <span>Novo faturamento</span>
                    </a>
                @else
                    <a
                        class="dashboard-section-action"
                        href="{{ route('accounting.processes.index', ['tenant' => $tenant->slug]) }}"
                    >
                        <span>Faturamentos</span>
                        <i class="ph-fill ph-arrow-right" aria-hidden="true"></i>
                    </a>
                @endcan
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

    @php
        $canManageAccountingAccess = auth()->user() && app(\App\Services\Accounting\AccountingAccessService::class)->canManage(auth()->user(), (int) $tenant->id);
    @endphp
    <section
        class="dashboard-section"
        aria-labelledby="accounting-flows-title"
    >
        <header class="dashboard-section-head">
            <div class="dashboard-section-title">
                <span class="dashboard-section-icon finance" aria-hidden="true">
                    <i class="ph-fill ph-squares-four"></i>
                </span>
                <div class="dashboard-section-copy">
                    <h2 id="accounting-flows-title">Fluxos rápidos da contabilidade</h2>
                    <p>Acesse diretamente faturamentos, relatórios, documentos públicos e conferências.</p>
                </div>
            </div>
        </header>

        <div class="acc-hub-grid">
            @can('create', \App\Models\CustomerBillingReceipt::class)
                <a class="acc-hub-card is-highlight" href="{{ route('accounting.billings.create', ['tenant' => $tenant->slug]) }}">
                    <span class="acc-hub-icon" aria-hidden="true"><i class="ph-fill ph-plus-circle"></i></span>
                    <span class="acc-hub-copy">
                        <strong>Novo faturamento</strong>
                        <small>Montar cobrança com distribuições aprovadas</small>
                    </span>
                    <i class="ph ph-arrow-right acc-hub-arrow" aria-hidden="true"></i>
                </a>
            @endcan

            <a class="acc-hub-card" href="{{ route('accounting.processes.index', ['tenant' => $tenant->slug]) }}">
                <span class="acc-hub-icon" aria-hidden="true"><i class="ph-fill ph-receipt"></i></span>
                <span class="acc-hub-copy">
                    <strong>Faturamentos</strong>
                    <small>Acompanhar cobranças, autorizações e recebimentos</small>
                </span>
                <i class="ph ph-arrow-right acc-hub-arrow" aria-hidden="true"></i>
            </a>

            <a class="acc-hub-card" href="{{ route('accounting.reports.analytical-deliveries', ['tenant' => $tenant->slug]) }}">
                <span class="acc-hub-icon" aria-hidden="true"><i class="ph-fill ph-chart-bar"></i></span>
                <span class="acc-hub-copy">
                    <strong>Relatório analítico</strong>
                    <small>Consolidado de entregas em PDF por projeto e período</small>
                </span>
                <i class="ph ph-arrow-right acc-hub-arrow" aria-hidden="true"></i>
            </a>

            <a class="acc-hub-card" href="{{ route('accounting.program-documents.index', ['tenant' => $tenant->slug]) }}">
                <span class="acc-hub-icon" aria-hidden="true"><i class="ph-fill ph-files"></i></span>
                <span class="acc-hub-copy">
                    <strong>Documentos PAA / PNAE</strong>
                    <small>Importar CPR e NF-e, conferir e montar dossiês</small>
                </span>
                <i class="ph ph-arrow-right acc-hub-arrow" aria-hidden="true"></i>
            </a>

            <a class="acc-hub-card" href="{{ route('accounting.fiscal.index', ['tenant' => $tenant->slug]) }}">
                <span class="acc-hub-icon" aria-hidden="true"><i class="ph-fill ph-file-text"></i></span>
                <span class="acc-hub-copy">
                    <strong>Folhas fiscais</strong>
                    <small>Faturamentos validados prontos para emissão externa</small>
                </span>
                <i class="ph ph-arrow-right acc-hub-arrow" aria-hidden="true"></i>
            </a>

            <a class="acc-hub-card" href="{{ route('accounting.source-receipts.index', ['tenant' => $tenant->slug]) }}">
                <span class="acc-hub-icon" aria-hidden="true"><i class="ph-fill ph-qr-code"></i></span>
                <span class="acc-hub-copy">
                    <strong>Comprovantes e QR</strong>
                    <small>Localizar produtores ou ler QR Code de origem</small>
                </span>
                <i class="ph ph-arrow-right acc-hub-arrow" aria-hidden="true"></i>
            </a>

            <a class="acc-hub-card" href="{{ route('accounting.documents.verify', ['tenant' => $tenant->slug]) }}">
                <span class="acc-hub-icon" aria-hidden="true"><i class="ph-fill ph-seal-check"></i></span>
                <span class="acc-hub-copy">
                    <strong>Verificar documento</strong>
                    <small>Validar autenticidade de documento emitido</small>
                </span>
                <i class="ph ph-arrow-right acc-hub-arrow" aria-hidden="true"></i>
            </a>

            @can('view_accounting_fiscal_settings')
                <a class="acc-hub-card" href="{{ route('accounting.fiscal.settings', ['tenant' => $tenant->slug]) }}">
                    <span class="acc-hub-icon" aria-hidden="true"><i class="ph-fill ph-gear-six"></i></span>
                    <span class="acc-hub-copy">
                        <strong>Configuração fiscal</strong>
                        <small>Regras padrão e dados de emissão externa</small>
                    </span>
                    <i class="ph ph-arrow-right acc-hub-arrow" aria-hidden="true"></i>
                </a>
            @endcan

            @if($canManageAccountingAccess)
                <a class="acc-hub-card" href="{{ route('accounting.access.index', ['tenant' => $tenant->slug]) }}">
                    <span class="acc-hub-icon" aria-hidden="true"><i class="ph-fill ph-shield-check"></i></span>
                    <span class="acc-hub-copy">
                        <strong>Acessos contábeis</strong>
                        <small>Gerenciar equipe e permissões do portal</small>
                    </span>
                    <i class="ph ph-arrow-right acc-hub-arrow" aria-hidden="true"></i>
                </a>
            @endif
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
            <div class="acc-quick-chips" aria-label="Atalhos por pendência">
                <a class="acc-chip" href="{{ route('accounting.processes.index', ['tenant' => $tenant->slug, 'pending' => 'review_draft']) }}">
                    <i class="ph ph-pencil-simple-line" aria-hidden="true"></i>
                    Completar rascunhos
                </a>
                <a class="acc-chip" href="{{ route('accounting.processes.index', ['tenant' => $tenant->slug, 'pending' => 'review_closed']) }}">
                    <i class="ph ph-paper-plane-tilt" aria-hidden="true"></i>
                    Enviar p/ autorização
                </a>
                <a class="acc-chip" href="{{ route('accounting.processes.index', ['tenant' => $tenant->slug, 'pending' => 'track_balance']) }}">
                    <i class="ph ph-wallet" aria-hidden="true"></i>
                    Acompanhar saldo
                </a>
                <a class="acc-chip" href="{{ route('accounting.processes.index', ['tenant' => $tenant->slug, 'pending' => 'review_inconsistency']) }}">
                    <i class="ph ph-warning-circle" aria-hidden="true"></i>
                    Corrigir integridade
                </a>
            </div>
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
