@extends('layouts.campo')

@section('title', 'Serviços')
@section('page-title', 'Ordens de serviço')
@section('user-role', ($operator ?? false) ? 'Operação de serviços' : 'Prestador')

@php
    $routeTenant = request()->route('tenant');
    $tenantSlug = is_object($routeTenant) ? ($routeTenant->slug ?? null) : $routeTenant;

    $bentoNavigation = \App\Support\PortalNavigation::make('provider', 'orders', $tenantSlug);
    $isOperator = (bool) ($operator ?? false);

    // Preserva os estados reais do backend; este mapeamento é somente visual.
    $orderStatusMeta = static function ($status): array {
        $value = is_object($status) ? ($status->value ?? (string) $status) : (string) ($status ?? '');
        $normalized = \Illuminate\Support\Str::of($value)->lower()->replace([' ', '-'], '_')->value();

        return match ($normalized) {
            'draft' => ['label' => 'Rascunho', 'class' => 'is-draft'],
            'pending', 'waiting', 'awaiting' => ['label' => 'Pendente', 'class' => 'is-pending'],
            'scheduled', 'agendada', 'agendado' => ['label' => 'Agendada', 'class' => 'is-scheduled'],
            'in_progress', 'processing', 'started', 'em_andamento' => ['label' => 'Em execução', 'class' => 'is-progress'],
            'submitted', 'awaiting_review', 'under_review', 'em_conferencia' => ['label' => 'Em conferência', 'class' => 'is-review'],
            'completed', 'done', 'finished', 'executed', 'concluida', 'concluido' => ['label' => 'Concluída', 'class' => 'is-completed'],
            'approved', 'validated', 'aprovada', 'aprovado' => ['label' => 'Aprovada', 'class' => 'is-approved'],
            'rejected', 'correction_requested', 'correcao_solicitada' => ['label' => 'Correção solicitada', 'class' => 'is-rejected'],
            'cancelled', 'canceled', 'cancelada', 'cancelado' => ['label' => 'Cancelada', 'class' => 'is-cancelled'],
            default => [
                'label' => $value !== '' ? \Illuminate\Support\Str::headline($value) : 'Sem situação',
                'class' => 'is-neutral',
            ],
        };
    };

    $ordersTotal = method_exists($orders, 'total') ? $orders->total() : $orders->count();
    $ordersOnPage = $orders->count();
    $currentPage = method_exists($orders, 'currentPage') ? $orders->currentPage() : 1;
    $lastPage = method_exists($orders, 'lastPage') ? $orders->lastPage() : 1;
    $pageFrom = method_exists($orders, 'firstItem') ? ($orders->firstItem() ?? 0) : ($ordersOnPage ? 1 : 0);
    $pageTo = method_exists($orders, 'lastItem') ? ($orders->lastItem() ?? 0) : $ordersOnPage;

    // Filtro local intencional: não altera o escopo do tenant nem a consulta paginada.
    $pageStatusOptions = [];
    foreach ($orders as $order) {
        $state = $orderStatusMeta($order->operational_status);
        $key = $state['class'];
        if (!isset($pageStatusOptions[$key])) {
            $pageStatusOptions[$key] = ['label' => $state['label'], 'count' => 0];
        }
        $pageStatusOptions[$key]['count']++;
    }
@endphp

@section('content')

<main class="orders-page" id="orders-page">
    <svg aria-hidden="true" width="0" height="0" xmlns="http://www.w3.org/2000/svg" style="position:absolute;overflow:hidden;pointer-events:none">
        <symbol id="ow-plus" viewBox="0 0 24 24"><path d="M12 5v14M5 12h14" fill="none" stroke="currentColor" stroke-linecap="round" stroke-width="2"/></symbol>
        <symbol id="ow-search" viewBox="0 0 24 24"><circle cx="10.6" cy="10.6" r="6.6" fill="none" stroke="currentColor" stroke-width="1.8"/><path d="m15.7 15.7 4.5 4.5" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round"/></symbol>
        <symbol id="ow-x" viewBox="0 0 24 24"><path d="M6 6l12 12M18 6 6 18" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round"/></symbol>
        <symbol id="ow-chevron" viewBox="0 0 24 24"><path d="m6 9 6 6 6-6" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"/></symbol>
        <symbol id="ow-arrow" viewBox="0 0 24 24"><path d="M5 12h14m-6-6 6 6-6 6" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"/></symbol>
        <symbol id="ow-list" viewBox="0 0 24 24"><path d="M8 6h12M8 12h12M8 18h12M4 6h.01M4 12h.01M4 18h.01" fill="none" stroke="currentColor" stroke-width="2.1" stroke-linecap="round"/></symbol>
        <symbol id="ow-user" viewBox="0 0 24 24"><circle cx="12" cy="8" r="3.5" fill="none" stroke="currentColor" stroke-width="1.8"/><path d="M5 20a7 7 0 0 1 14 0" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round"/></symbol>
    </svg>

    <header class="ow-header">
        <div class="ow-heading">
            <span class="ow-eyebrow">{{ $isOperator ? 'Operação de serviços' : 'Área do prestador' }}</span>
            <h1 class="ow-title">Ordens de serviço</h1>
            <p class="ow-subtitle">Acompanhe beneficiários, agendamentos e execução.</p>
        </div>
        <a class="ow-new" href="{{ route('provider.orders.create', $tenantSlug) }}" aria-label="Criar nova ordem">
            <span class="ow-new-symbol"><svg class="ow-icon" aria-hidden="true"><use href="#ow-plus"/></svg></span>
            <span class="ow-new-text">Nova ordem</span>
        </a>
    </header>

    @if($orders->isNotEmpty())
        <div class="ow-toolbar" role="search" aria-label="Filtros das ordens nesta página">
            <div class="ow-search-row">
                <label class="ow-sr-only" for="ow-search-field">Buscar beneficiário, serviço ou número da ordem</label>
                <div class="ow-search">
                    <svg class="ow-icon" aria-hidden="true"><use href="#ow-search"/></svg>
                    <input id="ow-search-field" type="search" placeholder="Pessoa, serviço ou número da OS" autocomplete="off" spellcheck="false">
                    <button type="button" id="ow-search-clear" class="ow-search-clear" aria-label="Limpar busca" title="Limpar busca" hidden>
                        <svg class="ow-icon ow-icon-sm" aria-hidden="true"><use href="#ow-x"/></svg>
                    </button>
                </div>
                <button class="ow-clear" id="ow-clear-filters" type="button" hidden>
                    <svg class="ow-icon ow-icon-sm" aria-hidden="true"><use href="#ow-x"/></svg>
                    <span>Limpar</span>
                </button>
            </div>
            <div class="ow-status-filter">
                <div class="ow-filter-header">
                    <strong id="ow-status-label">Filtrar por situação</strong>
                    <span class="ow-filter-context">Nesta página</span>
                </div>
                <div class="ow-state-scroller" role="group" aria-labelledby="ow-status-label">
                    <button type="button" class="ow-state-chip" id="ow-today" aria-pressed="false">Hoje</button>
                    <button class="ow-state-chip is-all is-active" type="button" data-ow-status-choice="" aria-pressed="true">
                        Todas <small>{{ $ordersOnPage }}</small>
                    </button>
                    @foreach($pageStatusOptions as $stateKey => $stateOption)
                        <button class="ow-state-chip {{ $stateKey }}" type="button" data-ow-status-choice="{{ $stateKey }}" aria-pressed="false">
                            {{ $stateOption['label'] }} <small>{{ $stateOption['count'] }}</small>
                        </button>
                    @endforeach
                </div>
            </div>
        </div>
        <p class="ow-feedback" id="ow-filter-feedback" hidden>
            <span id="ow-result" role="status" aria-live="polite"></span>
            <span class="ow-feedback-context">• Apenas nesta página</span>
        </p>
    @endif

    <section class="ow-history" aria-labelledby="ow-history-title" data-order-list="provider" data-compact-query="(max-width: 1140px)">
        <header class="ow-history-head">
            <div class="ow-history-title">
                <span class="ow-history-mark" aria-hidden="true"><svg class="ow-icon ow-icon-lg"><use href="#ow-list"/></svg></span>
                <div>
                    <h2 id="ow-history-title">Histórico de ordens</h2>
                    <p>{{ $ordersTotal === 1 ? '1 ordem registrada' : number_format($ordersTotal, 0, ',', '.') . ' ordens registradas' }}</p>
                </div>
            </div>
            @if($ordersTotal > 0)
                @if($orders->isNotEmpty()) @include('services._order-view-switch') @endif
                <span class="ow-range"><strong>{{ $pageFrom }}–{{ $pageTo }}</strong> de {{ number_format($ordersTotal, 0, ',', '.') }}</span>
            @endif
        </header>

        @if($orders->isEmpty())
            <div class="ow-empty">
                <div class="ow-empty-body">
                    <span class="ow-empty-icon" aria-hidden="true"><svg class="ow-icon ow-icon-lg"><use href="#ow-list"/></svg></span>
                    <strong>Nenhuma ordem registrada</strong>
                    <p>As ordens criadas aparecerão aqui para acompanhamento.</p>
                    <a href="{{ route('provider.orders.create', $tenantSlug) }}" class="ow-new" aria-label="Criar nova ordem"><span class="ow-new-symbol"><svg class="ow-icon" aria-hidden="true"><use href="#ow-plus"/></svg></span><span class="ow-new-text">Nova ordem</span></a>
                </div>
            </div>
        @else
            <div class="ow-table-scroll" id="ow-table-wrap" tabindex="0" role="region" aria-label="Tabela de ordens com rolagem horizontal">
                <table class="ow-table" aria-label="Ordens de serviço por beneficiário">
                    <thead><tr>
                        <th scope="col">Beneficiário</th>
                        <th scope="col">Serviço</th>
                        <th scope="col">Prestador</th>
                        <th scope="col">Agendamento</th>
                        <th scope="col">Situação</th>
                        <th scope="col">Ações</th>
                    </tr></thead>
                    <tbody>
                        @foreach($orders as $order)
                            @php
                                $state = $orderStatusMeta($order->operational_status);
                                $providerName = $order->provider_snapshot['name'] ?? $order->serviceProvider?->name ?? 'Não informado';
                                $beneficiaryName = $order->beneficiary_snapshot['name'] ?? 'Não informado';
                                $serviceName = $order->service?->name ?? 'Serviço não informado';
                                $initial = mb_strtoupper(mb_substr(trim((string) $beneficiaryName), 0, 1));
                                $searchText = implode(' ', [$beneficiaryName, $order->number, $serviceName, $providerName, $state['label'], $order->location ?? '']);
                            @endphp
                            <tr class="ow-row {{ $state['class'] }}" data-ow-item data-ow-day="{{ $order->scheduled_at?->format('Y-m-d') }}" data-ow-status="{{ $state['class'] }}" data-ow-search="{{ $searchText }}">
                                <th scope="row">
                                    <div class="ow-person">
                                        <span class="ow-avatar" aria-hidden="true">{{ $initial ?: '?' }}</span>
                                        <span class="ow-person-text">
                                            <strong class="ow-person-name">{{ $beneficiaryName }}</strong>
                                            <span class="ow-order-no">{{ str_starts_with((string) $order->number, 'OS') ? $order->number : 'OS ' . $order->number }}</span>
                                        </span>
                                    </div>
                                </th>
                                <td><span class="ow-service">{{ $serviceName }}</span></td>
                                <td><span class="ow-provider">{{ $providerName }}</span></td>
                                <td>
                                    @if($order->scheduled_at)
                                        <span class="ow-datetime"><strong>{{ $order->scheduled_at->format('d/m/Y') }}</strong><small>{{ $order->scheduled_at->format('H:i') }}</small></span>
                                    @else
                                        <span class="ow-not-scheduled">Não agendada</span>
                                    @endif
                                </td>
                                <td><span class="ow-status {{ $state['class'] }}">{{ $state['label'] }}</span></td>
                                <td><a class="ow-open" href="{{ route('provider.orders.show', [$tenantSlug, $order]) }}" aria-label="Abrir ordem {{ $order->number }} de {{ $beneficiaryName }}" title="Abrir ordem"><svg class="ow-icon" aria-hidden="true"><use href="#ow-arrow"/></svg></a></td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>

            <div class="ow-cards" id="ow-cards-wrap">
                @foreach($orders as $order)
                    @php
                        $state = $orderStatusMeta($order->operational_status);
                        $providerName = $order->provider_snapshot['name'] ?? $order->serviceProvider?->name ?? 'Não informado';
                        $beneficiaryName = $order->beneficiary_snapshot['name'] ?? 'Não informado';
                        $serviceName = $order->service?->name ?? 'Serviço não informado';
                        $initial = mb_strtoupper(mb_substr(trim((string) $beneficiaryName), 0, 1));
                        $searchText = implode(' ', [$beneficiaryName, $order->number, $serviceName, $providerName, $state['label'], $order->location ?? '']);
                    @endphp
                    <a class="ow-card {{ $state['class'] }}" data-ow-item data-ow-day="{{ $order->scheduled_at?->format('Y-m-d') }}" data-ow-status="{{ $state['class'] }}" data-ow-search="{{ $searchText }}" href="{{ route('provider.orders.show', [$tenantSlug, $order]) }}" aria-label="Abrir ordem {{ $order->number }} de {{ $beneficiaryName }}">
                        <div class="ow-card-top">
                            <span class="ow-order-no">{{ str_starts_with((string) $order->number, 'OS') ? $order->number : 'OS ' . $order->number }}</span>
                            <span class="ow-status {{ $state['class'] }}">{{ $state['label'] }}</span>
                        </div>
                        <div class="ow-card-person">
                            <span class="ow-avatar" aria-hidden="true">{{ $initial ?: '?' }}</span>
                            <span class="ow-person-text"><span class="ow-card-label">Beneficiário</span><strong class="ow-person-name">{{ $beneficiaryName }}</strong></span>
                            <svg class="ow-icon ow-card-arrow" aria-hidden="true"><use href="#ow-arrow"/></svg>
                        </div>
                        <div class="ow-card-service"><span class="ow-card-label">Serviço</span><strong>{{ $serviceName }}</strong></div>
                        <div class="ow-card-details">
                            <span class="ow-card-detail"><span class="ow-card-label">Prestador</span><strong>{{ $providerName }}</strong></span>
                            <span class="ow-card-detail"><span class="ow-card-label">Agendamento</span><strong>{{ $order->scheduled_at?->format('d/m/Y · H:i') ?? 'Não agendada' }}</strong></span>
                        </div>
                    </a>
                @endforeach
            </div>

            <div class="ow-empty" id="ow-filter-empty" hidden>
                <div class="ow-empty-body">
                    <span class="ow-empty-icon" aria-hidden="true"><svg class="ow-icon ow-icon-lg"><use href="#ow-search"/></svg></span>
                    <strong>Nenhuma ordem encontrada nesta página</strong>
                    <p>Tente outro beneficiário ou situação, ou navegue pelas páginas do histórico.</p>
                    <button class="ow-clear" type="button" data-ow-reset>Limpar filtros</button>
                </div>
            </div>
        @endif

        @if(method_exists($orders, 'hasPages') && $orders->hasPages())
            <nav class="ow-pagination" aria-label="Paginação do histórico de ordens">
                @if($orders->onFirstPage())
                    <span class="ow-page-link" aria-disabled="true">
                        <svg class="ow-icon ow-arrow-previous" aria-hidden="true"><use href="#ow-arrow"/></svg>
                        Anterior
                    </span>
                @else
                    <a class="ow-page-link" href="{{ $orders->previousPageUrl() }}" rel="prev">
                        <svg class="ow-icon ow-arrow-previous" aria-hidden="true"><use href="#ow-arrow"/></svg>
                        Anterior
                    </a>
                @endif

                <span class="ow-page-current" aria-current="page">Página <strong>{{ $currentPage }}</strong> de {{ $lastPage }}</span>

                @if($orders->hasMorePages())
                    <a class="ow-page-link is-next" href="{{ $orders->nextPageUrl() }}" rel="next">
                        Próxima
                        <svg class="ow-icon" aria-hidden="true"><use href="#ow-arrow"/></svg>
                    </a>
                @else
                    <span class="ow-page-link is-next" aria-disabled="true">
                        Próxima
                        <svg class="ow-icon" aria-hidden="true"><use href="#ow-arrow"/></svg>
                    </span>
                @endif
            </nav>
        @endif
    </section>
</main>

@if($orders->isNotEmpty())
<script>
(() => {
    const page = document.getElementById('orders-page');
    if (!page) return;

    const search = page.querySelector('#ow-search-field');
    const clear = page.querySelector('#ow-clear-filters');
    const searchClear = page.querySelector('#ow-search-clear');
    const feedback = page.querySelector('#ow-filter-feedback');
    const empty = page.querySelector('#ow-filter-empty');
    const result = page.querySelector('#ow-result');
    const tableWrap = page.querySelector('#ow-table-wrap');
    const cardsWrap = page.querySelector('#ow-cards-wrap');
    const statusButtons = Array.from(page.querySelectorAll('[data-ow-status-choice]'));
    const rows = Array.from(page.querySelectorAll('.ow-table tbody [data-ow-item]'));
    const items = Array.from(page.querySelectorAll('[data-ow-item]'));
    let selectedStatus = '';
    const todayButton = page.querySelector('#ow-today');
    const today = "{{ today('America/Sao_Paulo')->toDateString() }}";
    let todayOnly = false;

    const normalize = value => String(value ?? '')
        .normalize('NFD')
        .replace(/[\u0300-\u036f]/g, '')
        .toLocaleLowerCase('pt-BR')
        .trim();

    function applyFilters() {
        const query = normalize(search.value);
        let matches = 0;

        items.forEach(item => {
            const text = normalize(item.dataset.owSearch);
            const matchText = query.split(/\s+/).every(word => text.includes(word));
            const matchDay = !todayOnly || item.dataset.owDay === today;
            const matchStatus = !selectedStatus || item.dataset.owStatus === selectedStatus;
            item.hidden = !(matchText && matchStatus && matchDay);
        });
        rows.forEach(row => { if (!row.hidden) matches += 1; });
        statusButtons.forEach(button => {
            const active = button.dataset.owStatusChoice === selectedStatus;
            button.setAttribute('aria-pressed', String(active));
            button.classList.toggle('is-active', active);
        });

        todayButton.setAttribute('aria-pressed', String(todayOnly));
        todayButton.classList.toggle('is-active',todayOnly);
        const hasFilters = Boolean(query || selectedStatus || todayOnly);
        clear.hidden = !hasFilters;
        searchClear.hidden = !search.value;
        feedback.hidden = !hasFilters;
        const noResults = hasFilters && matches === 0;
        empty.hidden = !noResults;
        tableWrap.hidden = noResults;
        cardsWrap.hidden = noResults;
        result.textContent = hasFilters
            ? `${matches} ${matches === 1 ? 'ordem encontrada' : 'ordens encontradas'}`
            : '';
    }

    todayButton.addEventListener('click', () => { todayOnly = !todayOnly; applyFilters(); });
    function resetFilters() {
        todayOnly = false;
        search.value = '';
        selectedStatus = '';
        applyFilters();
        search.focus();
    }

    search.addEventListener('input', applyFilters);
    search.addEventListener('keydown', event => {
        if (event.key === 'Escape' && search.value) {
            search.value = '';
            applyFilters();
        }
    });
    statusButtons.forEach(button => {
        button.addEventListener('click', () => {
            selectedStatus = button.dataset.owStatusChoice ?? '';
            applyFilters();
        });
    });
    searchClear.addEventListener('click', () => {
        search.value = '';
        applyFilters();
        search.focus();
    });
    clear.addEventListener('click', resetFilters);
    page.querySelector('[data-ow-reset]')?.addEventListener('click', resetFilters);
    applyFilters();
})();
</script>
@endif
@endsection
