@extends('layouts.campo')

@section('title', 'Gestão de serviços')
@section('page-title', 'Gestão de serviços')
@section('user-role', 'Gestão de serviços')

@php
    $tenant = request()->route('tenant');
    $bentoNavigation = \App\Support\PortalNavigation::make('services', 'queue', $tenant->slug);
    $canEdit = auth()->user()->checkPermissionTo('edit_service_order');
    $canExpense = auth()->user()->checkPermissionTo('manage_service_expenses');
    $canOperate = auth()->user()->checkPermissionTo('operate_all_service_orders_portal');
    $canViewFinancials = auth()->user()->checkPermissionTo('view_service_financials');
    $canManageAgreements = auth()->user()->checkPermissionTo('manage_service_agreements');
    $canCreate = auth()->user()->checkPermissionTo('create_service_order');
    $canApprove = auth()->user()->checkPermissionTo('approve_service_execution');
    // As linhas de execução usam este mesmo número de colunas.
    $columnCount = 6 + ($canViewFinancials ? 2 : 0);
    $states = [
        'scheduled' => 'Agendado',
        'in_progress' => 'Em execução',
        'submitted' => 'Em conferência',
        'rejected' => 'Em correção',
        'validated' => 'Validado',
        'cancelled' => 'Cancelado',
    ];
    $hasFilters = request()->anyFilled(['q', 'status', 'from', 'to', 'undated']);
    $hasPeriodFilter = request()->anyFilled(['from', 'to', 'undated']);
    $ordersTotal = $orders->total();
@endphp

@section('content')
{{-- Mantido por compatibilidade com os formulários e linhas expandidas do módulo. --}}
@include('services._management-index-style')
@include('services._financial-status-style')


<div class="sg-orders cm-page">
    <header class="cm-heading">
        <div class="cm-heading-copy">
            <span class="cm-eyebrow">Operação de serviços</span>
            <h1>Ordens de serviço</h1>
            <p>Acompanhe beneficiários, execuções e conferências.</p>
        </div>
        <div class="cm-toolbar-actions" aria-label="Ações de serviços">
            @if($canExpense)
                <a class="cm-btn" href="{{ route('services.management.expenses', $tenant->slug) }}">
                    <i class="ph ph-receipt" aria-hidden="true"></i> Despesas
                </a>
            @endif
            @if($canManageAgreements)
                <a class="cm-btn" href="{{ route('services.management.agreements', $tenant->slug) }}">
                    <i class="ph ph-handshake" aria-hidden="true"></i> Acordos
                </a>
            @endif
            @if($canCreate)
                <a class="cm-btn cm-btn-primary" href="{{ route('services.management.create', $tenant->slug) }}">
                    <i class="ph ph-plus" aria-hidden="true"></i>
                    Lançar serviço
                </a>
            @endif
        </div>
    </header>

    {{-- Mantém os alertas reais (sucesso, erro, validação) do módulo. --}}
    @include('services._workspace-messages')

    @php
        $canManageCatalog = auth()->user()->checkPermissionTo('manage_service_catalog');
        $canManageProviders = auth()->user()->checkPermissionTo('manage_service_providers');
        $canViewReports = auth()->user()->checkPermissionTo('view_service_reports');
    @endphp
    @if($canManageProviders || $canManageCatalog || $canViewReports)
        <details class="sgc-accordion cm-mobile-settings">
            <summary>
                <span class="sgc-accordion-label">
                    <i class="ph-duotone ph-squares-four" aria-hidden="true"></i>
                    Cadastros e ferramentas de serviços
                </span>
                <i class="ph ph-caret-down sgc-accordion-caret" aria-hidden="true"></i>
            </summary>
            <div class="sgc-accordion-body">
                <div class="cm-quick-links-grid">
                    @if($canManageProviders)
                        <a class="cm-btn" href="{{ route('services.providers.index', $tenant->slug) }}">
                            <i class="ph ph-users-three" aria-hidden="true"></i> Prestadores
                        </a>
                    @endif
                    @if($canManageCatalog)
                        <a class="cm-btn" href="{{ route('services.catalog.index', $tenant->slug) }}">
                            <i class="ph ph-wrench" aria-hidden="true"></i> Catálogo
                        </a>
                    @endif
                    @if($canViewReports)
                        <a class="cm-btn" href="{{ route('services.management.reports', $tenant->slug) }}">
                            <i class="ph ph-chart-bar" aria-hidden="true"></i> Prestação de contas
                        </a>
                    @endif
                </div>
            </div>
        </details>
    @endif

    <form class="cm-filters" method="get" action="{{ route('services.management.index', $tenant->slug) }}" role="search" aria-label="Filtrar ordens" data-mobile-filters>
        <div class="cm-filters-bar">
            <label class="cm-field cm-search-field">
                <span class="cm-field-label">Buscar ordem ou pessoa</span>
                <span class="cm-control">
                    <span class="cm-search-icon" aria-hidden="true"><i class="ph-duotone ph-magnifying-glass"></i></span>
                    <input type="search" name="q" value="{{ request('q') }}" placeholder="Beneficiário, serviço, número ou prestador" autocomplete="off" data-mobile-filters-ignore>
                </span>
            </label>
            <button type="button" class="sgc-filter-toggle-btn sgc-filter-toggle-only-mobile cm-filter-toggle" data-mobile-filters-toggle aria-expanded="false">
                <i class="ph ph-sliders-horizontal" aria-hidden="true"></i>
                <span>Filtros</span>
                <span class="sgc-filter-count" data-mobile-filters-count hidden>0</span>
                <i class="ph ph-caret-down" aria-hidden="true"></i>
            </button>
        </div>
        <div class="cm-filters-drawer" data-mobile-filters-body>
            <label class="cm-field cm-status-field">
                <span class="cm-field-label">Situação</span>
                <span class="cm-control">
                    <select name="status">
                        <option value="">Todas as situações</option>
                        @foreach($states as $key => $label)
                            <option value="{{ $key }}" @selected(request('status') === $key)>{{ $label }}</option>
                        @endforeach
                        <option value="awaiting_billing" @selected(request('status') === 'awaiting_billing')>Aguardando faturamento</option>
                        <option value="billed" @selected(request('status') === 'billed')>Faturadas</option>
                    </select>
                    <span class="cm-filter-icon" aria-hidden="true"><i class="ph-duotone ph-caret-down"></i></span>
                </span>
            </label>
            <div class="cm-filter-actions">
                <button class="cm-btn cm-btn-primary" type="submit">Filtrar</button>
                @if($hasFilters)
                    <a class="cm-clear" href="{{ route('services.management.index', $tenant->slug) }}" aria-label="Limpar filtros">Limpar</a>
                @endif
            </div>
            <details class="cm-period" @if($hasPeriodFilter) open @endif>
                <summary>
                    Filtrar por período
                    <i class="ph ph-caret-down" aria-hidden="true"></i>
                    @if($hasPeriodFilter)<span class="cm-period-note">Período aplicado</span>@endif
                </summary>
                <div class="cm-period-fields">
                    <label class="cm-field"><span class="cm-field-label">De</span><input type="date" name="from" value="{{ request('from') }}"></label>
                    <label class="cm-field"><span class="cm-field-label">Até</span><input type="date" name="to" value="{{ request('to') }}"></label>
                </div>
                <label class="cm-undated-check"><input type="checkbox" name="undated" value="1" @checked(request()->boolean('undated'))> Mostrar só ordens sem data</label>
            </details>
        </div>
    </form>

    <div class="cm-results" aria-live="polite">
        <span><strong>{{ number_format($ordersTotal, 0, ',', '.') }}</strong> {{ $ordersTotal === 1 ? 'ordem encontrada' : 'ordens encontradas' }}</span>
        @if($hasFilters)
            <span class="cm-active-filter">Filtros aplicados</span>
        @endif
    </div>

    <section class="cm-list" data-order-list="management" data-compact-query="(max-width: 900px)" aria-labelledby="cm-history-title">
        <header class="cm-list-head">
            <div class="cm-list-head-title">
                <span class="cm-list-mark" aria-hidden="true"><i class="ph-duotone ph-list-checks"></i></span>
                <div><h2 id="cm-history-title">Histórico de ordens</h2><p>Beneficiários e acompanhamento operacional</p></div>
            </div>
            @if($orders->count()) @include('services._order-view-switch') @endif
            <span class="cm-count">{{ $orders->count() }} nesta página</span>
        </header>

        <div class="sg-scroll cm-scroll" tabindex="0" role="region" aria-label="Histórico de ordens de serviço; deslize horizontalmente se necessário">
            <table class="sg-table cm-table" aria-label="Ordens de serviço">
                <thead>
                    <tr>
                        <th scope="col">Beneficiário / OS</th>
                        <th scope="col">Serviço</th>
                        <th scope="col">Prestador</th>
                        <th scope="col">Data / situação</th>
                        <th scope="col">Execução</th>
                        @if($canViewFinancials)
                            <th scope="col" class="cm-number">Cobrança do cliente</th>
                            <th scope="col" class="cm-number">Valor do prestador</th>
                        @endif

                        <th scope="col">Ações</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($orders as $order)
                        @php
                            $beneficiaryName = data_get($order->beneficiary_snapshot, 'name') ?: 'Beneficiário não informado';
                            $providerName = data_get($order->provider_snapshot, 'name') ?: 'Não informado';
                            $serviceName = $order->service?->name ?: 'Serviço não informado';
                            $orderUrl = route('services.management.show', [$tenant->slug, $order]);
                            $canEditOrder = $canEdit && \App\Services\Services\ServiceOrderDetails::editable($order);
                            $canEditExecution = $canEdit && in_array($order->execution?->status, ['draft', 'in_progress', 'submitted', 'rejected'], true);
                            $canValidateOrder = $canApprove && $order->execution?->status === 'submitted';
                            $executionStatus = $order->execution?->status;
                            $canRemoveOrder = $canEdit && !$order->isBilled() && in_array($executionStatus, ['draft', 'in_progress', 'submitted', 'rejected', 'validated', 'cancelled'], true);
                            $financialState = $statuses->financialState($order);
                            $executionDate = $order->execution_date ?? $order->scheduled_at ?? $order->scheduled_date;
                            $displayQuantity = $order->execution?->management_preview['primary_quantity'] ?? $order->execution?->quantity;
                            $initial = \Illuminate\Support\Str::upper(\Illuminate\Support\Str::substr(trim($beneficiaryName), 0, 1));
                        @endphp
                        <tr class="sg-order cm-order">
                            <th scope="row" class="cm-col-person">
                                <div class="cm-person">
                                    <span class="cm-avatar" aria-hidden="true">{{ $initial ?: '?' }}</span>
                                    <div>
                                        @if($order->trashed())<span class="cm-person-name">{{ $beneficiaryName }}</span>
                                        @else<a class="cm-person-name" href="{{ $orderUrl }}">{{ $beneficiaryName }}</a>@endif
                                        <span class="cm-person-ref">{{ $order->number }}</span>
                                    </div>
                                </div>
                            </th>
                            <td class="cm-col-service"><span class="cm-mobile-label">Serviço</span><span class="cm-service">{{ $serviceName }}</span></td>
                            <td class="cm-col-provider"><span class="cm-mobile-label">Prestador</span><span class="cm-provider">{{ $providerName }}</span></td>
                            <td class="cm-col-date">
                                <span class="cm-mobile-label">Data / situação</span>
                                <div class="cm-date-group">
                                    @if($executionDate)
                                        <time class="cm-date" datetime="{{ $executionDate->format('Y-m-d') }}" aria-label="{{ $order->execution_date ? 'Data de execução' : 'Data agendada' }}: {{ $executionDate->format('d/m/Y') }}">{{ $executionDate->format('d/m/Y') }}</time>
                                    @else
                                        <span class="cm-date">Sem data</span>
                                    @endif
                                    @if($financialState)
                                        @include('services._financial-status')
                                    @else
                                        <span class="cm-state" data-state="{{ $order->operational_status }}">{{ $statuses->resolve($order) }}</span>
                                    @endif
                                    @if($order->isBilled())
                                        <span class="cm-state" data-state="validated">Faturada</span>
                                    @elseif($order->operational_status === 'validated')
                                        <span class="cm-micro">Aguardando faturamento</span>
                                    @endif
                                </div>
                            </td>
                            <td class="cm-col-execution">
                                <span class="cm-mobile-label">Execução</span>
                                <div class="cm-execution">
                                    <div class="cm-execution-summary">
                                        @if($displayQuantity !== null)
                                            <strong>{{ \App\Support\PdfQuantityFormatter::format($displayQuantity) }} {{ $order->execution->unit }}</strong>
                                        @endif
                                        @if($order->start_time || $order->end_time)
                                            <small>{{ $order->start_time ? substr($order->start_time, 0, 5) : '-' }} a {{ $order->end_time ? substr($order->end_time, 0, 5) : '-' }}</small>
                                        @endif
                                    </div>
                                    @forelse(collect(data_get($order->execution?->catalog_snapshot, 'fields', []))->filter(fn ($field) => ($field['visible_to_management'] ?? true) && ($field['reportable'] ?? false) && in_array($field['phase'] ?? null, ['start', 'execution', 'finish'], true) && is_scalar(data_get($order->execution?->values, $field['key'])))->take(3) as $field)
                                        <small class="cm-execution-detail">{{ $field['label'] }} · <b>{{ data_get($order->execution->values, $field['key']) }} {{ $field['unit'] ?? '' }}</b></small>
                                    @empty
                                        @if(!$order->start_time && !$order->end_time && $order->execution?->quantity === null)
                                            <small>—</small>
                                        @endif
                                    @endforelse
                                </div>
                            </td>
                            @if($canViewFinancials)
                                <td class="cm-number"><span class="cm-mobile-label">Cobrança do cliente</span>@include('services._order-value', ['valueDirection' => 'receivable'])</td>
                                <td class="cm-number"><span class="cm-mobile-label">Valor do prestador</span>@include('services._order-value', ['valueDirection' => 'payable'])</td>
                            @endif
                            <td class="cm-col-actions">
                                <div class="cm-order-actions" role="group" aria-label="Ações da ordem {{ $order->number }}">
                                    @unless($order->trashed())<a class="cm-icon-action cm-icon-primary" href="{{ $orderUrl }}" aria-label="Abrir ordem" title="Abrir ordem"><i class="ph ph-eye" aria-hidden="true"></i><span aria-hidden="true">Abrir</span></a>@endunless
                                    @if($canEditOrder)
                                        <button class="cm-icon-action" type="button" data-order-dialog="details-{{ $order->id }}" aria-controls="details-{{ $order->id }}" aria-label="Editar detalhes da ordem" title="Editar detalhes"><i class="ph ph-note-pencil" aria-hidden="true"></i><span aria-hidden="true">Editar</span></button>
                                    @endif
                                    @if($canEditExecution)
                                        <button class="cm-icon-action" type="button" data-order-dialog="execution-{{ $order->id }}" aria-controls="execution-{{ $order->id }}" aria-label="Editar execução" title="Editar execução"><i class="ph ph-gauge" aria-hidden="true"></i><span aria-hidden="true">Execução</span></button>
                                    @endif
                                    @if($canValidateOrder)
                                        <button class="cm-icon-action" type="button" data-order-dialog="approve-{{ $order->id }}" aria-controls="approve-{{ $order->id }}" aria-label="Validar execução" title="Validar execução"><i class="ph ph-seal-check" aria-hidden="true"></i><span aria-hidden="true">Validar</span></button>
                                    @endif
                                    @if($accounts->isNotEmpty() && $order->execution?->isFrozen())
                                        @foreach($order->execution->obligations as $obligation)
                                            @continue(!in_array($obligation->status, ['open', 'partially_paid'], true) || !auth()->user()->checkPermissionTo($obligation->direction === 'payable' ? 'manage_service_payables' : 'manage_service_receivables'))
                                            @if($negotiated->contains($obligation->id))
                                                @if($canManageAgreements)
                                                    <a class="cm-icon-action" href="{{ route('services.management.agreements', $tenant->slug) }}" aria-label="Ver parcelas" title="Ver parcelas"><i class="ph ph-handshake" aria-hidden="true"></i><span aria-hidden="true">Parcelas</span></a>
                                                @endif
                                                @continue
                                            @endif
                                            @php
                                                $paymentLabel = $obligation->direction === 'payable' ? 'Pagar prestador' : 'Registrar recebimento';
                                            @endphp
                                            <button class="cm-icon-action" data-money-flow="{{ $obligation->direction === 'payable' ? 'outgoing' : 'incoming' }}" type="button" data-order-dialog="payment-{{ $obligation->id }}" aria-controls="payment-{{ $obligation->id }}" aria-label="{{ $paymentLabel }}" title="{{ $paymentLabel }}"><i class="ph {{ $obligation->direction === 'payable' ? 'ph-wallet' : 'ph-hand-coins' }}" aria-hidden="true"></i><span aria-hidden="true">{{ $obligation->direction === 'payable' ? 'Pagar' : 'Receber' }}</span></button>
                                        @endforeach
                                    @endif
                                    @if($canExpense && !$order->trashed())
                                        <a class="cm-icon-action" href="{{ route('services.management.expenses', ['tenant' => $tenant->slug, 'order' => $order->id]) }}" aria-label="Despesas da ordem" title="Despesas da ordem"><i class="ph ph-receipt" aria-hidden="true"></i><span aria-hidden="true">Despesas</span></a>
                                    @endif
                                    @if($canRemoveOrder)
                                        <button class="cm-icon-action" type="button" data-remove-url="{{ route('services.management.remove', [$tenant->slug, $order]) }}"
                                            data-order="{{ $order->number }}" data-order-id="{{ $order->id }}" data-execution-status="{{ $executionStatus }}"
                                            aria-haspopup="dialog" aria-label="Opções da ordem" title="Opções da ordem"><i class="ph ph-dots-three" aria-hidden="true"></i><span aria-hidden="true">Opções</span></button>
                                    @endif
                                </div>
                            </td>
                        </tr>

                    @empty
                        <tr>
                            <td colspan="{{ $columnCount }}" class="cm-empty">
                                <span class="cm-empty-icon" aria-hidden="true"><i class="ph-duotone ph-clipboard-text"></i></span>
                                <strong>Nenhuma ordem encontrada</strong>
                                <p>{{ $hasFilters ? 'Experimente ajustar ou limpar os filtros.' : 'As ordens registradas aparecerão aqui.' }}</p>
                                @if($hasFilters)
                                    <a class="cm-btn" href="{{ route('services.management.index', $tenant->slug) }}">Limpar filtros</a>
                                @endif
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        <div class="cm-pagination">{{ $orders->links('vendor.pagination.bento') }}</div>
    </section>

    @foreach($orders as $order)
        @include('services._order-action-dialogs')
        @if($canApprove && $order->execution?->status === 'submitted')
            <x-campo-modal
                :id="'approve-' . $order->id"
                title="Validar execução"
                :subtitle="$order->number"
                icon="ph-seal-check"
                variant="sheet"
                size="md"
                class="cm-operation-sheet"
            >
                <form id="approve-form-{{ $order->id }}" class="cm-sheet-form" method="post" action="{{ route('services.management.approve', [$tenant->slug, $order]) }}">
                    @csrf
                    <input type="hidden" name="operation_key" value="{{ \Illuminate\Support\Str::uuid() }}">
                    <input type="hidden" name="lock_version" value="{{ $order->execution->lock_version }}">
                    @include('services._order-review-summary')
                    <p class="cm-sheet-note">A validação conclui a execução e registra os valores a pagar ou receber.</p>
                </form>
                <x-slot:footer>
                    <button class="cm-btn" type="button" data-campo-modal-close>Voltar</button>
                    <button class="cm-btn cm-btn-primary" type="submit" form="approve-form-{{ $order->id }}">Validar execução</button>
                </x-slot:footer>
            </x-campo-modal>
        @endif
    @endforeach

    @if($canEdit)
        <x-campo-modal
            id="sg-remove"
            title="Opções da ordem"
            subtitle="Selecione a ação desejada"
            icon="ph-dots-three-circle"
            variant="sheet"
            size="md"
            class="cm-operation-sheet"
        >
            <form id="sg-remove-form" class="cm-sheet-form" method="post">
                @csrf
                @method('DELETE')
                <p class="cm-sheet-note">Ordem selecionada: <strong data-order-number></strong>. <span data-removal-help></span></p>
                <input type="hidden" name="removal_order" value="{{ old('removal_order') }}">
                @if(old('removal_order') && $errors->any())
                    <ul class="cm-dialog-errors" role="alert">
                        @foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach
                    </ul>
                @endif
                <div class="sg-fields">
                    <label class="cm-field-wide">Ação
                        <select name="action">
                            <option value="cancel" @selected(old('action') === 'cancel')>Anular e manter no histórico</option>
                            @if(auth()->user()->checkPermissionTo('create_service_order'))
                                <option value="cancel_replace" @selected(old('action') === 'cancel_replace')>Anular e abrir rascunho para corrigir</option>
                            @endif
                            <option value="delete" @selected(old('action') === 'delete')>Excluir da lista e guardar registro</option>
                            <option value="reopen" @selected(old('action') === 'reopen')>Reabrir para corrigir com o mesmo número</option>
                            <option value="purge" @selected(old('action') === 'purge')>Excluir definitivamente e liberar número</option>
                        </select>
                    </label>
                    <label class="cm-field-wide">Motivo
                        <textarea name="reason" required minlength="5" maxlength="500" rows="3" placeholder="Descreva o motivo">{{ old('reason') }}</textarea>
                    </label>
                    <label class="cm-field-wide" data-purge-confirmation hidden>Digite o número da ordem para confirmar
                        <input type="text" name="confirmation" maxlength="64" autocomplete="off" value="{{ old('confirmation') }}">
                    </label>
                    <label class="cm-field-wide cm-purge-check" data-purge-notes hidden>
                        <input type="checkbox" name="delete_generated_notes" value="1" @checked(old('delete_generated_notes', true)) disabled>
                        Excluir também as notas e vias da OS em rascunho
                    </label>
                </div>
            </form>
            <x-slot:footer>
                <button class="cm-btn" type="button" data-campo-modal-close>Voltar</button>
                <button class="cm-btn cm-btn-danger" type="submit" form="sg-remove-form">Confirmar</button>
            </x-slot:footer>
        </x-campo-modal>
    @endif
</div>

<script>
(() => {
    const root = document.querySelector('.cm-page');
    if (!root) return;

    const overlays = root.querySelectorAll('.cm-dialog, .cm-operation-sheet');
    const openerMap = new WeakMap();
    const isCampoSheet = el => el?.classList?.contains('campo-overlay');

    function openDialog(el, button) {
        if (!el) return;
        if (button) openerMap.set(el, button);
        if (isCampoSheet(el)) {
            if (window.SgcOverlayManager?.open) {
                window.SgcOverlayManager.open(el);
            } else {
                el.hidden = false;
                el.classList.add('is-open');
                el.setAttribute('aria-hidden', 'false');
            }
            return;
        }
        if (!el.open && typeof el.showModal === 'function') el.showModal();
    }

    function closeDialog(el) {
        if (!el) return;
        if (isCampoSheet(el)) {
            if (window.SgcOverlayManager?.close) {
                window.SgcOverlayManager.close(el);
            } else {
                el.classList.remove('is-open');
                el.setAttribute('aria-hidden', 'true');
                el.hidden = true;
            }
            return;
        }
        if (el.open && typeof el.close === 'function') el.close();
    }

    root.querySelectorAll('[data-order-dialog]').forEach(button => {
        button.setAttribute('aria-haspopup', 'dialog');
        button.removeAttribute('aria-expanded');
        button.addEventListener('click', () => openDialog(document.getElementById(button.dataset.orderDialog), button));
    });

    overlays.forEach(overlay => {
        const form = overlay.querySelector('form');
        if (!form) return;
        form.setAttribute('data-sgc-no-navigation-loading', '');
        const status = document.createElement('span');
        status.className = 'cm-submit-status';
        status.setAttribute('role', 'status');
        overlay.append(status);
        let restoreSubmission;

        const linkedButtons = () => [
            ...form.querySelectorAll('button:not(:disabled)'),
            ...(form.id ? [...overlay.querySelectorAll(`button[form="${form.id}"]:not(:disabled)`)] : []),
            ...overlay.querySelectorAll('[data-campo-modal-close]:not(:disabled)'),
        ].filter((btn, idx, arr) => arr.indexOf(btn) === idx);

        form.addEventListener('submit', event => {
            if (restoreSubmission) {
                event.preventDefault();
                return;
            }
            if (event.defaultPrevented) return;

            const submitter = event.submitter
                || form.querySelector('button[type="submit"]')
                || (form.id ? overlay.querySelector(`button[type="submit"][form="${form.id}"]`) : null);
            const buttons = linkedButtons();
            const originalLabel = submitter?.textContent;
            const intent = document.createElement('input');
            intent.type = 'hidden';
            if (event.submitter?.name) {
                intent.name = event.submitter.name;
                intent.value = event.submitter.value;
                form.append(intent);
            }
            restoreSubmission = () => {
                intent.remove();
                buttons.forEach(button => { button.disabled = false; });
                submitter?.removeAttribute('data-pending');
                if (submitter) submitter.textContent = originalLabel;
                form.removeAttribute('aria-busy');
                overlay.removeAttribute('data-static-backdrop');
                status.textContent = '';
                restoreSubmission = undefined;
            };
            form.setAttribute('aria-busy', 'true');
            overlay.setAttribute('data-static-backdrop', 'true');
            status.textContent = 'Enviando. Aguarde a conclusão da operação.';
            if (submitter) {
                submitter.setAttribute('data-pending', '');
                submitter.textContent = 'Enviando…';
            }
            buttons.forEach(button => { button.disabled = true; });
        });

        window.addEventListener('pageshow', () => restoreSubmission?.());

        if (!isCampoSheet(overlay)) {
            overlay.addEventListener('cancel', event => {
                if (restoreSubmission) event.preventDefault();
            });
            overlay.querySelector('[data-dialog-close]')?.addEventListener('click', () => closeDialog(overlay));
            overlay.addEventListener('click', event => {
                if (restoreSubmission || event.target !== overlay) return;
                const bounds = overlay.getBoundingClientRect();
                if (event.clientX < bounds.left || event.clientX > bounds.right
                    || event.clientY < bounds.top || event.clientY > bounds.bottom) closeDialog(overlay);
            });
            overlay.addEventListener('close', () => openerMap.get(overlay)?.focus({preventScroll: true}));
        }
    });

    const reopenTarget = root.querySelector('[data-reopen]');
    if (reopenTarget) {
        const triggerReopen = () => openDialog(reopenTarget);
        if (document.readyState === 'loading') {
            document.addEventListener('DOMContentLoaded', triggerReopen, { once: true });
        } else {
            triggerReopen();
        }
    }

    const removeOverlay = document.getElementById('sg-remove');
    if (removeOverlay) {
        const form = removeOverlay.querySelector('form');
        const orderInput = form.elements.removal_order;
        const retryOrder = orderInput.value;
        const requestedOrder = new URLSearchParams(window.location.search).get('order_options');
        const confirmation = form.querySelector('[data-purge-confirmation]');
        const notes = form.querySelector('[data-purge-notes]');
        const subtitle = removeOverlay.querySelector('.campo-modal-subtitle');
        const descriptions = {
            reopen: 'A ordem volta para edição com o mesmo número. Revise os valores e finalize novamente depois de corrigir.',
            purge: 'Despesas e arquivos serão desvinculados. Pagamentos avulsos serão estornados no Sinorb e manterão o número no histórico. Sem pagamentos, o número será liberado.',
            cancel: 'A ordem fica na lista de anuladas e mantém seu número.',
            delete: 'A ordem sai da lista principal. O número fica reservado.',
            cancel_replace: 'A ordem original fica anulada e uma nova ordem é criada.',
        };
        function showActionInstructions() {
            const action = form.elements.action.value;
            confirmation.hidden = action !== 'purge';
            form.elements.confirmation.required = action === 'purge';
            form.elements.confirmation.disabled = action !== 'purge';
            notes.hidden = action !== 'purge';
            form.elements.delete_generated_notes.disabled = action !== 'purge';
            form.querySelector('[data-removal-help]').textContent = descriptions[action] || '';
        }
        form.elements.action.addEventListener('change', showActionInstructions);
        root.querySelectorAll('[data-remove-url]').forEach((button) => {
            function showRemoval(restore = false) {
                if (!restore) {
                    form.elements.reason.value = '';
                    form.elements.confirmation.value = '';
                    form.elements.delete_generated_notes.checked = true;
                    form.querySelector('.cm-dialog-errors')?.remove();
                }
                orderInput.value = button.dataset.orderId;
                form.setAttribute('action', button.dataset.removeUrl);
                form.querySelector('[data-order-number]').textContent = button.dataset.order;
                if (subtitle) subtitle.textContent = button.dataset.order;
                const status = button.dataset.executionStatus;
                const allowed = status === 'cancelled' ? ['reopen', 'purge']
                    : status === 'validated' ? ['reopen', 'purge', 'cancel', 'cancel_replace']
                    : status === 'in_progress' ? ['purge', 'delete', 'cancel', 'cancel_replace']
                    : ['cancel', 'purge', 'cancel_replace', ...(['draft', 'submitted'].includes(status) ? ['delete'] : [])];
                for (const option of form.elements.action.options) {
                    option.hidden = option.disabled = !allowed.includes(option.value);
                }
                if (!restore || !allowed.includes(form.elements.action.value)) form.elements.action.value = allowed[0];
                showActionInstructions();
                openDialog(removeOverlay, button);
            }
            button.addEventListener('click', () => showRemoval());
            if (retryOrder === button.dataset.orderId) {
                if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', () => showRemoval(true), { once: true });
                else showRemoval(true);
            } else if (!retryOrder && requestedOrder === button.dataset.orderId) {
                if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', () => showRemoval(), { once: true });
                else showRemoval();
            }
        });
    }
})();
</script>
@endsection
