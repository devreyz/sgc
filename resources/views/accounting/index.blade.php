@extends('layouts.campo')

@section('title', 'Portal Contábil')
@section('page-title', 'Portal Contábil')
@section('page-subtitle', $tenant->name)
@section('user-role', 'Contabilidade')

@php
    $bentoNavigation = \App\Support\PortalNavigation::make('accounting', 'queue', $tenant->slug);
    $canManageAccountingAccess = auth()->user() && app(\App\Services\Accounting\AccountingAccessService::class)->canManage(auth()->user(), (int) $tenant->id);
@endphp

@push('styles')
    @vite('resources/css/accounting-portal.css')
@endpush

@section('content')
<main
    class="cx-page acc-shell accounting-dashboard"
    data-accounting-page="queue"
    data-queue-url="{{ route('accounting.data.queue', ['tenant' => $tenant->slug]) }}"
    data-processes-url="{{ route('accounting.processes.index', ['tenant' => $tenant->slug]) }}"
>
    <x-campo.hero
        :eyebrow="'Contabilidade · '.$tenant->name"
        eyebrow-icon="calculator"
        title="Central contábil"
        subtitle="Emita faturamentos, envie a relação de entregas e notas fiscais para conferência da compradora e acompanhe recebimentos."
    >
        <x-slot:actions>
            <a class="cx-hero-pill" href="{{ route('accounting.processes.index', ['tenant' => $tenant->slug]) }}">
                <i class="ph-duotone ph-receipt" aria-hidden="true"></i>
                <span>Faturamentos</span>
            </a>
            <a class="cx-hero-pill" href="{{ route('accounting.reports.analytical-deliveries', ['tenant' => $tenant->slug]) }}">
                <i class="ph-duotone ph-chart-bar" aria-hidden="true"></i>
                <span>Relatórios</span>
            </a>
            @can('create', \App\Models\CustomerBillingReceipt::class)
                <a class="cx-hero-pill cx-hero-pill--accent" href="{{ route('accounting.billings.create', ['tenant' => $tenant->slug]) }}">
                    <i class="ph ph-plus" aria-hidden="true"></i>
                    <span>Novo faturamento</span>
                </a>
            @endcan
        </x-slot:actions>
    </x-campo.hero>

    <div class="cx-workspace acc-dashboard-grid">
        <div class="cx-workspace-main acc-dashboard-main">
            <x-campo.card
                title="Visão contábil"
                subtitle="Valores e andamento dos faturamentos da organização."
                icon="wallet"
                tone="emerald"
                flush
            >
                <x-slot:actions>
                    <a class="cx-btn cx-btn--sm" href="{{ route('accounting.processes.index', ['tenant' => $tenant->slug]) }}">
                        Ver todos
                    </a>
                </x-slot:actions>

                <div class="accounting-overview" data-queue-summary aria-live="polite">
                    <article class="accounting-primary">
                        <div>
                            <div class="accounting-primary-label">
                                <i class="ph-duotone ph-clock-countdown" aria-hidden="true"></i>
                                Carregando saldo
                            </div>
                            <div class="accounting-primary-value">...</div>
                            <div class="accounting-primary-helper">
                                Consultando os faturamentos em andamento.
                            </div>
                        </div>
                    </article>

                    <div class="accounting-secondary">
                        <div class="accounting-kpis">
                            <article class="accounting-kpi">
                                <div class="accounting-kpi-head">
                                    <span class="accounting-kpi-icon" aria-hidden="true">
                                        <i class="ph-duotone ph-receipt"></i>
                                    </span>
                                    <span class="accounting-kpi-label">Processos</span>
                                </div>
                                <strong>...</strong>
                            </article>

                            <article class="accounting-kpi workflow">
                                <div class="accounting-kpi-head">
                                    <span class="accounting-kpi-icon" aria-hidden="true">
                                        <i class="ph-duotone ph-check-circle"></i>
                                    </span>
                                    <span class="accounting-kpi-label">Fluxo</span>
                                </div>
                                <strong>...</strong>
                            </article>
                        </div>
                    </div>
                </div>
            </x-campo.card>

            <x-campo.card
                title="Ações que exigem atenção"
                subtitle="Pendências organizadas pela próxima ação necessária."
                icon="warning-circle"
                tone="warning"
                flush
            >
                <x-slot:actions>
                    <span class="section-count" data-queue-total>
                        <i class="ph-duotone ph-folder" aria-hidden="true"></i>
                        ...
                    </span>
                    <a class="cx-btn cx-btn--sm" href="{{ route('accounting.processes.index', ['tenant' => $tenant->slug]) }}">
                        Todos
                    </a>
                </x-slot:actions>

                <div class="queue-wrap">
                    <div class="acc-quick-chips" aria-label="Atalhos por pendência">
                        <a class="acc-chip" href="{{ route('accounting.processes.index', ['tenant' => $tenant->slug, 'pending' => 'review_draft']) }}">
                            <i class="ph ph-pencil-simple-line" aria-hidden="true"></i>
                            Completar rascunhos
                        </a>
                        <a class="acc-chip" href="{{ route('accounting.processes.index', ['tenant' => $tenant->slug, 'pending' => 'review_closed']) }}">
                            <i class="ph ph-paper-plane-tilt" aria-hidden="true"></i>
                            Enviar p/ conferência
                        </a>
                        <a class="acc-chip" href="{{ route('accounting.processes.index', ['tenant' => $tenant->slug, 'pending' => 'track_balance']) }}">
                            <i class="ph ph-wallet" aria-hidden="true"></i>
                            Confirmar recebimento
                        </a>
                        <a class="acc-chip" href="{{ route('accounting.processes.index', ['tenant' => $tenant->slug, 'pending' => 'review_inconsistency']) }}">
                            <i class="ph ph-warning-circle" aria-hidden="true"></i>
                            Corrigir integridade
                        </a>
                    </div>
                    <x-quick-filter target="quick-queue" label="Filtrar pendências por assunto" />
                    <div class="queue-table">
                        <div class="queue-table-head" aria-hidden="true">
                            <span>Pendência</span>
                            <span>Situação</span>
                            <span>Processos</span>
                            <span></span>
                        </div>

                        <div class="acc-queue" id="quick-queue" data-queue-list aria-live="polite"></div>
                    </div>
                </div>
            </x-campo.card>
        </div>

        <aside class="cx-workspace-side acc-dashboard-side">
            <x-campo.card title="Ferramentas e configurações" subtitle="Acesso rápido aos recursos contábeis." icon="squares-four" tone="emerald">
                <div class="cx-tiles">
                    <x-campo.tile
                        highlight
                        title="Folhas fiscais"
                        subtitle="Resumo completo para emissão externa"
                        icon="file-text"
                        :href="route('accounting.fiscal.index', ['tenant' => $tenant->slug])"
                    />
                    <x-campo.tile
                        title="Comprovantes de produtores"
                        subtitle="Localizar origem por código ou QR"
                        icon="qr-code"
                        tone="info"
                        :href="route('accounting.source-receipts.index', ['tenant' => $tenant->slug])"
                    />
                    <x-campo.tile
                        title="Documentos PAA / PNAE"
                        subtitle="Importar CPR e NF-e e montar dossiês"
                        icon="files"
                        tone="success"
                        :href="route('accounting.program-documents.index', ['tenant' => $tenant->slug])"
                    />
                    <x-campo.tile
                        title="Verificar documento"
                        subtitle="Validar autenticidade de documento emitido"
                        icon="seal-check"
                        tone="emerald"
                        :href="route('accounting.documents.verify', ['tenant' => $tenant->slug])"
                    />
                    @can('view_accounting_fiscal_settings')
                        <x-campo.tile
                            title="Configuração fiscal"
                            subtitle="Regras padrão de emissão externa"
                            icon="gear-six"
                            tone="neutral"
                            :href="route('accounting.fiscal.settings', ['tenant' => $tenant->slug])"
                        />
                    @endcan
                    @if($canManageAccountingAccess)
                        <x-campo.tile
                            title="Acessos contábeis"
                            subtitle="Gerenciar equipe e escopos liberados"
                            icon="shield-check"
                            tone="warning"
                            :href="route('accounting.access.index', ['tenant' => $tenant->slug])"
                        />
                    @endif
                </div>

                @if($canManageAccountingAccess)
                    <details class="sgc-accordion">
                        <summary>
                            <span class="sgc-accordion-label">
                                <i class="ph-duotone ph-info" aria-hidden="true"></i>
                                Como ativar todos os recursos
                            </span>
                            <i class="ph ph-caret-down sgc-accordion-caret" aria-hidden="true"></i>
                        </summary>
                        <div class="sgc-accordion-body">
                            <ol class="grid gap-2 pl-5 text-sm" style="margin:0;color:var(--ui-color-text-secondary);line-height:1.5;">
                                <li><strong>Permissões e escopos:</strong> atribua a função <em>Contabilidade</em> ao usuário e libere projetos ou faturamentos em <em>Acessos contábeis</em>.</li>
                                <li><strong>Folha fiscal padrão:</strong> em <em>Configuração fiscal</em>, defina o tipo de documento (NF-e/NFS-e/Outro) e a origem do valor.</li>
                                <li><strong>PAA / PNAE e conferência CPR:</strong> relatórios PDF e importação de XML NF-e já funcionam; para extrair PDFs CPR automaticamente, configure <code>DOCUMENT_PDFTOTEXT</code> no servidor.</li>
                            </ol>
                        </div>
                    </details>
                @endif
            </x-campo.card>
        </aside>
    </div>
</main>
@endsection

@push('scripts')
    @vite('resources/js/accounting-portal.js')
@endpush
