@extends('layouts.campo')

@section('title', 'Comprovantes de Produtores')
@section('page-title', 'Comprovantes de Produtores')
@section('page-subtitle', $tenant->name)
@section('user-role', 'Contabilidade')

@php
    $bentoNavigation = \App\Support\PortalNavigation::make('accounting', 'source-receipts', $tenant->slug);
@endphp

@push('styles')
    @vite('resources/css/accounting-portal.css')
@endpush

@section('content')
<main
    class="cx-page acc-shell"
    data-accounting-page="source-receipts"
    data-source-receipts-url="{{ route('accounting.data.source-receipts', ['tenant' => $tenant->slug]) }}"
>
    <x-campo.hero
        eyebrow="Origem do faturamento"
        eyebrow-icon="qr-code"
        title="Localizar comprovantes e entregas"
        subtitle="Pesquise pelo número, produtor ou projeto, ou leia o QR Code. A leitura mostra as distribuições; o total do comprovante nunca substitui o cálculo do faturamento."
    >
        <x-slot:actions>
            <a class="cx-hero-pill" href="{{ route('accounting.documents.verify', ['tenant' => $tenant->slug]) }}">
                <i class="ph-duotone ph-seal-check" aria-hidden="true"></i>
                <span>Verificar documento</span>
            </a>
            <a class="cx-hero-pill" href="{{ route('accounting.processes.index', ['tenant' => $tenant->slug]) }}">
                <i class="ph-duotone ph-arrows-left-right" aria-hidden="true"></i>
                <span>Processos</span>
            </a>
        </x-slot:actions>
    </x-campo.hero>

    <section class="acc-panel" data-mobile-filters>
        <header class="acc-panel-head acc-panel-head-row">
            <div>
                <h2>Comprovantes e entregas</h2>
                <p>Busque rapidamente pelo código ou use a câmera para ler o QR Code.</p>
            </div>
            <button type="button" class="sgc-filter-toggle-btn sgc-filter-toggle-only-mobile" data-mobile-filters-toggle aria-expanded="false">
                <i class="ph ph-sliders-horizontal" aria-hidden="true"></i>
                <span>Filtros</span>
                <span class="sgc-filter-count" data-mobile-filters-count hidden>0</span>
                <i class="ph ph-caret-down" aria-hidden="true"></i>
            </button>
        </header>
        <form class="acc-filters acc-receipt-filters" data-source-receipt-filters>
            <label class="acc-field acc-field-search">
                <span>Número, produtor, projeto ou conteúdo do QR Code</span>
                <input class="acc-input" type="search" name="search" maxlength="180" autocomplete="off" placeholder="Ex.: 0008/2026-PAA, CP-… ou link lido" data-mobile-filters-ignore>
            </label>
            <div class="acc-filters-drawer" data-mobile-filters-body>
                <label class="acc-field">
                    <span>Projeto</span>
                    <select class="acc-select" name="project"><option value="">Todos os projetos</option></select>
                </label>
                <label class="acc-field">
                    <span>Situação</span>
                    <select class="acc-select" name="status">
                        <option value="">Todas</option>
                        <option value="draft">Rascunho</option>
                        <option value="pending_payment">Aguardando pagamento</option>
                        <option value="partially_paid">Pago parcialmente</option>
                        <option value="paid">Pago</option>
                        <option value="obsolete">Obsoleto</option>
                        <option value="cancelled">Cancelado</option>
                    </select>
                </label>
            </div>
            <div class="acc-filter-actions">
                <button class="acc-button acc-button-primary" type="submit"><i class="ph ph-magnifying-glass" aria-hidden="true"></i> Buscar</button>
                <button class="acc-button" type="button" data-open-scanner><i class="ph ph-qr-code" aria-hidden="true"></i> Ler QR</button>
            </div>
        </form>
        <div class="acc-receipt-results" data-source-receipt-results aria-live="polite"></div>
        <footer class="acc-pagination" data-source-receipt-pagination></footer>
    </section>

    <dialog class="acc-dialog" data-qr-dialog>
        <div class="acc-dialog-head"><div><strong>Ler QR Code</strong><span>Aponte a câmera para o código do comprovante.</span></div><button class="acc-button" type="button" data-close-scanner aria-label="Fechar"><i class="ph ph-x" aria-hidden="true"></i></button></div>
        <video class="acc-scanner-video" data-scanner-video playsinline muted></video>
        <div class="acc-error" data-scanner-error hidden></div>
        <label class="acc-field"><span>Ou cole o código/link</span><input class="acc-input" data-scanner-manual maxlength="180"></label>
        <button class="acc-button acc-button-primary" type="button" data-use-manual>Localizar comprovante</button>
    </dialog>

    <dialog class="acc-dialog acc-dialog-wide" data-receipt-dialog>
        <div class="acc-dialog-head"><div><strong data-receipt-title>Comprovante</strong><span>Distribuições e processos relacionados</span></div><button class="acc-button" type="button" data-close-receipt aria-label="Fechar"><i class="ph ph-x" aria-hidden="true"></i></button></div>
        <div data-receipt-detail></div>
    </dialog>
</main>
@endsection

@push('scripts')
    @vite('resources/js/accounting-portal.js')
@endpush
