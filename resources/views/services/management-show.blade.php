@extends('layouts.campo')

@section('title', $order->number)
@section('page-title', 'Dossiê '.$order->number)
@section('user-role', 'Workspace')

@php
    $routeTenant = request()->route('tenant');

    $tenantSlug = is_object($routeTenant)
        ? ($routeTenant->slug ?? null)
        : $routeTenant;

    $bentoNavigation = \App\Support\PortalNavigation::make(
        'services',
        'queue',
        $tenantSlug
    );

    $execution = $order->execution;
    $serviceName =
        $order->service?->name
        ?? 'Serviço';

    $beneficiaryName =
        $order->beneficiary_snapshot['name']
        ?? 'Sem beneficiário';

    $providerName =
        $order->provider_snapshot['name']
        ?? 'Sem prestador';

    $location =
        $order->location
        ?: 'Sem local informado';

    $resolvedStatus =
        $statuses->resolve($order);
    $financialState = $statuses->financialState($order);

    $statusValue = is_object($order->operational_status)
        ? (
            $order->operational_status->value
            ?? (string) $order->operational_status
        )
        : (string) ($order->operational_status ?? '');

    $statusNormalized = \Illuminate\Support\Str::of($statusValue)
        ->lower()
        ->replace([' ', '-'], '_')
        ->value();

    $statusMeta = match ($statusNormalized) {
        'scheduled' => [
            'class' => 'is-scheduled',
            'icon' => 'ph-calendar-check',
        ],

        'in_progress' => [
            'class' => 'is-progress',
            'icon' => 'ph-play-circle',
        ],

        'submitted' => [
            'class' => 'is-review',
            'icon' => 'ph-clipboard-text',
        ],

        'rejected' => [
            'class' => 'is-rejected',
            'icon' => 'ph-warning-circle',
        ],

        'validated' => [
            'class' => 'is-validated',
            'icon' => 'ph-seal-check',
        ],

        default => [
            'class' => 'is-neutral',
            'icon' => 'ph-circle',
        ],
    };

    $obligations = collect(
        $execution?->obligations ?? []
    );

    $evidences = collect(
        $execution?->evidences ?? []
    );

    $hasComposition =
        $execution
        && $execution->compositionLines->isNotEmpty();

    $executionFrozen =
        $execution
        ? ($execution->isFrozen() || $execution->status === 'cancelled')
        : true;

    $normalizeObligationDirection = static function ($direction): string {
        if (is_object($direction)) {
            return (string) (
                $direction->value
                ?? $direction
            );
        }

        return (string) $direction;
    };

    $obligationDirectionMeta = static function ($direction) use (
        $normalizeObligationDirection
    ): array {
        $direction = $normalizeObligationDirection(
            $direction
        );

        return $direction === 'payable'
            ? [
                'label' => 'A pagar ao prestador',
                'short' => 'A pagar',
                'icon' => 'ph-arrow-circle-up-right',
                'class' => 'is-payable',
                'action' => 'pagamento',
                'settled_label' => 'Pago',
                'balance_label' => 'Falta pagar',
                'amount_label' => 'Valor a pagar',
            ]
            : [
                'label' => 'A receber do cliente',
                'short' => 'A receber',
                'icon' => 'ph-arrow-circle-down-left',
                'class' => 'is-receivable',
                'action' => 'recebimento',
                'settled_label' => 'Recebido',
                'balance_label' => 'Falta receber',
                'amount_label' => 'Valor a receber',
            ];
    };

    $payableObligations = $obligations->filter(
        fn ($obligation) =>
            $normalizeObligationDirection(
                $obligation->direction
            ) === 'payable'
    );

    $receivableObligations = $obligations->filter(
        fn ($obligation) =>
            $normalizeObligationDirection(
                $obligation->direction
            ) === 'receivable'
    );

    $payableSummary = [
        'total' => (float) $payableObligations->sum('total_amount'),
        'settled' => (float) $payableObligations->sum('paid_amount'),
        'balance' => (float) $payableObligations->sum('balance'),
    ];

    $receivableSummary = [
        'total' => (float) $receivableObligations->sum('total_amount'),
        'settled' => (float) $receivableObligations->sum('paid_amount'),
        'balance' => (float) $receivableObligations->sum('balance'),
    ];
@endphp

@section('content')
@include('services._financial-status-style')

@once
    <link
        rel="stylesheet"
        href="https://unpkg.com/@phosphor-icons/web@2.1.1/src/fill/style.css"
    >
@endonce


<main class="dossier-page">
    @if($order->operational_status === 'cancelled')
        <section class="ds-annulment" aria-label="Ocorrência de anulação">
            <strong>Ordem anulada</strong>
            @if($order->cancelled_at)<time datetime="{{ $order->cancelled_at->toIso8601String() }}">{{ $order->cancelled_at->format('d/m/Y H:i') }}</time>@endif
            <p>{{ $order->cancellation_reason }}</p>
        </section>
    @endif
    <header class="ds-head">
        <div class="ds-head-top">
            <div class="ds-head-main">
                <span
                    class="ds-head-icon"
                    aria-hidden="true"
                >
                    <i class="ph-duotone ph-briefcase"></i>
                </span>

                <div class="ds-head-copy">
                    <small>
                        {{ str_starts_with((string) $order->number, 'OS') ? $order->number : 'OS ' . $order->number }}
                    </small>

                    <h1>{{ $serviceName }}</h1>

                    <p>
                        Execução, pagamentos e documentos.
                    </p>
                </div>
            </div>

            @if($financialState)
                @include('services._financial-status')
            @else
            <span
                class="
                    ds-status
                    {{ $statusMeta['class'] }}
                "
            >
                <i
                    class="
                        ph-duotone
                        {{ $statusMeta['icon'] }}
                    "
                    aria-hidden="true"
                ></i>

                {{ $resolvedStatus }}
            </span>
            @endif
        </div>

        @if(auth()->user()?->checkPermissionTo('operate_all_service_orders_portal') && in_array($execution?->status, ['draft', 'in_progress', 'rejected'], true))
            <p><a href="{{ route('services.management.execute', [$tenantSlug, $order]) }}" class="btn btn-primary"><i class="ph-duotone ph-pencil-simple-line"></i> Preencher ou concluir esta ordem</a></p>
        @endif

        <div class="ds-doc-actions" style="margin:.6rem 0">
            @if(!$order->isBilled() && auth()->user()->checkPermissionTo('edit_service_order') && $execution)
                <a class="ds-button secondary" href="{{ route('services.management.index', ['tenant' => $tenantSlug, 'q' => $order->number, 'status' => $order->operational_status, 'order_options' => $order->id]) }}">
                    <i class="ph ph-dots-three" aria-hidden="true"></i>
                    {{ match($execution->status) {
                        'cancelled' => 'Reabrir ou excluir ordem',
                        'validated' => 'Corrigir ou excluir ordem',
                        default => 'Opções da ordem',
                    } }}
                </a>
            @endif
            @if($order->isBilled())
                <span class="ds-button secondary">Faturada{{ $order->billed_at ? ' em '.$order->billed_at->format('d/m/Y H:i') : '' }}</span>
            @elseif($execution?->isFrozen() && auth()->user()->checkPermissionTo('manage_service_receivables'))
                <button type="button" class="ds-button primary" data-open-dialog="bill-service-order"><i class="ph ph-check-circle" aria-hidden="true"></i> Faturar OS</button>
                <dialog class="dossier-dialog ds-quick-dialog" id="bill-service-order" aria-labelledby="bill-service-order-title">
                    <header class="ds-dialog-head">
                        <h3 id="bill-service-order-title">Faturar {{ $order->number }}</h3>
                        <button class="ds-dialog-close" type="button" data-close-dialog="bill-service-order" aria-label="Fechar"><i class="ph ph-x" aria-hidden="true"></i></button>
                    </header>
                    <form class="ds-dialog-body ds-dialog-form" method="post" action="{{ route('services.management.bill', [$tenantSlug, $order]) }}">
                        @csrf
                        <input type="hidden" name="lock_version" value="{{ $execution->lock_version }}">
                        <p>Confirme se a execução e os valores estão corretos. O faturamento fecha a ordem para edição e exclusão. Recebimentos e pagamentos continuam disponíveis.</p>
                        <button class="ds-button primary" type="submit">Confirmar faturamento</button>
                    </form>
                </dialog>
            @endif
            @if(\App\Services\Services\ServiceOrderDetails::editable($order) && auth()->user()->checkPermissionTo('edit_service_order'))
                <button type="button" class="ds-button secondary" data-open-dialog="order-details">Editar detalhes</button>
                @if(\App\Services\Services\ServiceOrderDetails::canChangeVersion($order))
                    <a class="ds-button secondary" href="{{ route('services.management.edit', [$tenantSlug, $order]) }}"><i class="ph-duotone ph-sliders-horizontal" aria-hidden="true"></i> Alterar versão</a>
                @endif
            @endif
            @if(auth()->user()->checkPermissionTo('manage_service_expenses'))
                <a class="ds-button" href="{{ route('services.management.expenses', ['tenant' => $tenantSlug, 'order' => $order->id]) }}">Despesas da ordem</a>
            @endif
            <a class="ds-button secondary" href="#order-documents"><i class="ph ph-file-pdf" aria-hidden="true"></i>Documentos</a>
            @if(auth()->user()->checkPermissionTo('manage_service_agreements') && $order->execution?->obligations?->contains(fn ($debt) => $debt->direction === 'receivable' && $debt->balance > 0))
                <a class="ds-button" href="{{ route('services.management.agreements.create', ['tenant' => $tenantSlug, 'origin' => $order->id]) }}"><i class="ph-duotone ph-handshake"></i>Negociar cobrança</a>
            @endif
        </div>

        @include('services._order-review-summary')
        @if($execution?->status === 'submitted' && auth()->user()->checkPermissionTo('edit_service_order'))<a class="ds-button secondary" href="{{ route('services.management.index', [$tenantSlug, 'q' => $order->number]) }}">Corrigir horas e medições na lista</a>@endif
        <div class="ds-facts">
            <div class="ds-fact">
                <span
                    class="ds-fact-icon"
                    aria-hidden="true"
                >
                    <i class="ph-duotone ph-user-circle"></i>
                </span>

                <span class="ds-fact-copy">
                    <small>Beneficiário</small>
                    <strong>{{ $beneficiaryName }}</strong>
                </span>
                @include('services._beneficiary-editor')
            </div>

            <div class="ds-fact">
                <span
                    class="ds-fact-icon"
                    aria-hidden="true"
                >
                    <i class="ph-duotone ph-user-gear"></i>
                </span>

                <span class="ds-fact-copy">
                    <small>Prestador</small>
                    <strong>{{ $providerName }}</strong>
                </span>
            </div>

            <div class="ds-fact">
                <span
                    class="ds-fact-icon"
                    aria-hidden="true"
                >
                    <i class="ph-duotone ph-calendar-check"></i>
                </span>

                <span class="ds-fact-copy">
                    <small>Agendamento</small>

                    <strong>
                        {{
                            $order->scheduled_at
                                ?->format('d/m/Y H:i')
                            ?? 'Sem data'
                        }}
                    </strong>
                </span>
            </div>

            <div class="ds-fact">
                <span
                    class="ds-fact-icon"
                    aria-hidden="true"
                >
                    <i class="ph-duotone ph-map-pin"></i>
                </span>

                <span class="ds-fact-copy">
                    <small>Local</small>
                    <strong>{{ $location }}</strong>
                </span>
            </div>
        </div>
    </header>

    @if($execution?->status === 'submitted')
        <section class="ds-review-actions">
            <p>
                Execução aguardando conferência.
            </p>

            <form
                method="post"
                action="{{ route(
                    'services.management.approve',
                    [
                        $tenantSlug,
                        $order,
                    ]
                ) }}"
            >
                @csrf
                <input type="hidden" name="lock_version" value="{{ $execution->lock_version }}">

                <input
                    type="hidden"
                    name="operation_key"
                    value="{{ \Illuminate\Support\Str::uuid() }}"
                >

                <button
                    class="ds-button primary"
                    type="submit"
                >
                    <i class="ph-duotone ph-check-circle"></i>
                    Aprovar execução
                </button>
            </form>

            <button
                class="ds-button danger"
                type="button"
                data-open-dialog="correction-dialog"
            >
                <i class="ph-duotone ph-warning-circle"></i>
                Solicitar correção
            </button>
        </section>
    @endif

    <section class="ds-section execution">
        <header class="ds-section-head">
            <div class="ds-section-title">
                <span
                    class="ds-section-title-icon"
                    aria-hidden="true"
                >
                    <i class="ph-duotone ph-clipboard-text"></i>
                </span>

                <span class="ds-section-title-copy">
                    <strong>Execução</strong>
                    <span>Dados informados durante o serviço.</span>
                </span>
            </div>

        </header>
        <div class="ds-section-body">
            @if($execution)
                @include('services._execution-review', [
                    'operator' => true,
                    'financialPreview' => $execution->management_preview ?? null,
                    'showFinancialQuantities' => auth()->user()->checkPermissionTo('view_service_financials'),
                ])
            @else
                <div class="ds-empty-inline">Nenhum dado de execução registrado.</div>
            @endif
        </div>
    </section>

    <section class="ds-section finance">
        <header class="ds-section-head">
            <div class="ds-section-title">
                <span
                    class="ds-section-title-icon"
                    aria-hidden="true"
                >
                    <i class="ph-duotone ph-wallet"></i>
                </span>

                <span class="ds-section-title-copy">
                    <strong>Financeiro</strong>
                    <span>Recursos, obrigações e movimentações.</span>
                </span>
            </div>

            <div style="display:flex;gap:.4rem;align-items:center">
                @if($hasComposition)
                    <span class="ds-section-meta">
                        {{ $obligations->count() }}
                        {{ $obligations->count() === 1
                            ? 'obrigação'
                            : 'obrigações' }}
                    </span>
                @endif
            </div>
        </header>

        <div class="ds-section-body">
            @if($execution && auth()->user()->checkPermissionTo('manage_service_resources'))
                @include('services._resource-wizard', ['resourceManagement' => true])
            @elseif($execution && auth()->user()->checkPermissionTo('view_service_financials'))
                @include('services._financial-resource-history')
            @endif
            @if(!$hasComposition)
                @if(auth()->user()->checkPermissionTo('view_service_financials') && isset($execution->management_preview['receivable_total']))
                    <section class="ds-fin-box">
                        <h3 class="ds-fin-box-head">Valores estimados</h3>
                        <div class="ds-dialog-grid">
                            @if(!empty($execution->management_preview['receivable']))
                                <div><small>Cobrança do cliente</small><br>@include('services._order-value', ['valueDirection' => 'receivable'])</div>
                            @endif
                            @if(!empty($execution->management_preview['payable']))
                                <div><small>Valor do prestador</small><br>@include('services._order-value', ['valueDirection' => 'payable'])</div>
                            @endif
                        </div>
                    </section>
                @else
                    <div class="ds-empty-inline">Nenhuma obrigação financeira gerada.</div>
                @endif
            @else
                <div class="ds-fin-overview">
                    @if($payableObligations->isNotEmpty())
                        <section class="ds-fin-overview-item">
                            <div class="ds-fin-overview-title">
                                <i class="ph-duotone ph-arrow-circle-up-right"></i>
                                A pagar ao prestador
                            </div>

                            <div class="ds-fin-overview-values">
                                <span class="ds-fin-overview-value">
                                    <small>Total</small>
                                    <strong>
                                        R$ {{ number_format(
                                            $payableSummary['total'],
                                            2,
                                            ',',
                                            '.'
                                        ) }}
                                    </strong>
                                </span>

                                <span class="ds-fin-overview-value settled">
                                    <small>Pago</small>
                                    <strong>
                                        R$ {{ number_format(
                                            $payableSummary['settled'],
                                            2,
                                            ',',
                                            '.'
                                        ) }}
                                    </strong>
                                </span>

                                <span class="ds-fin-overview-value balance">
                                    <small>Falta pagar</small>
                                    <strong>
                                        R$ {{ number_format(
                                            $payableSummary['balance'],
                                            2,
                                            ',',
                                            '.'
                                        ) }}
                                    </strong>
                                </span>
                            </div>
                        </section>
                    @endif

                    @if($receivableObligations->isNotEmpty())
                        <section class="ds-fin-overview-item receivable">
                            <div class="ds-fin-overview-title">
                                <i class="ph-duotone ph-arrow-circle-down-left"></i>
                                A receber do cliente
                            </div>

                            <div class="ds-fin-overview-values">
                                <span class="ds-fin-overview-value">
                                    <small>Total</small>
                                    <strong>
                                        R$ {{ number_format(
                                            $receivableSummary['total'],
                                            2,
                                            ',',
                                            '.'
                                        ) }}
                                    </strong>
                                </span>

                                <span class="ds-fin-overview-value settled">
                                    <small>Recebido</small>
                                    <strong>
                                        R$ {{ number_format(
                                            $receivableSummary['settled'],
                                            2,
                                            ',',
                                            '.'
                                        ) }}
                                    </strong>
                                </span>

                                <span class="ds-fin-overview-value balance">
                                    <small>Falta receber</small>
                                    <strong>
                                        R$ {{ number_format(
                                            $receivableSummary['balance'],
                                            2,
                                            ',',
                                            '.'
                                        ) }}
                                    </strong>
                                </span>
                            </div>
                        </section>
                    @endif
                </div>

                <div class="ds-obligations">
                    @foreach($obligations as $obligation)
                        @php
                            $direction =
                                $obligationDirectionMeta(
                                    $obligation->direction
                                );

                            $verificationIdentity = app(\App\Services\FinancialDocumentIdentityService::class)
                                ->ensure($obligation, auth()->user());
                        @endphp

                        @if(!$order->isBilled() && $obligation->status !== 'cancelled' && $order->operational_status !== 'cancelled'
                            && auth()->user()->checkPermissionTo($obligation->direction === 'payable' ? 'manage_service_payables' : 'manage_service_receivables'))
                            @include('services._financial-actions')
                        @endif

                        <details
                            class="
                                ds-obligation
                                {{ $direction['class'] }}
                            "
                            @if($obligation->allocations->contains(fn ($item) => in_array((int) $item->service_payment_event_id, [
                                (int) old('account_correction_payment'), (int) session('service_receipt_account_corrected'),
                            ], true))) open @endif
                        >
                            <summary>
                                <span
                                    class="ds-obligation-icon"
                                    aria-hidden="true"
                                >
                                    <i
                                        class="
                                            ph-duotone
                                            {{ $direction['icon'] }}
                                        "
                                    ></i>
                                </span>

                                <span class="ds-obligation-main">
                                    <strong>
                                        {{ $obligation->number }}
                                    </strong>

                                    <small>
                                        {{ $direction['label'] }}
                                    </small>
                                </span>

                                <span class="ds-obligation-values">
                                    <span class="ds-money">
                                        <small>Total</small>

                                        <strong>
                                            R$ {{ number_format(
                                                $obligation->total_amount,
                                                2,
                                                ',',
                                                '.'
                                            ) }}
                                        </strong>
                                    </span>

                                    <span class="ds-money paid">
                                        <small>
                                            {{ $direction['settled_label'] }}
                                        </small>

                                        <strong>
                                            R$ {{ number_format(
                                                $obligation->paid_amount,
                                                2,
                                                ',',
                                                '.'
                                            ) }}
                                        </strong>
                                    </span>

                                    <span class="ds-money balance">
                                        <small>
                                            {{ $direction['balance_label'] }}
                                        </small>

                                        <strong>
                                            R$ {{ number_format(
                                                $obligation->balance,
                                                2,
                                                ',',
                                                '.'
                                            ) }}
                                        </strong>
                                    </span>
                                </span>

                                <span
                                    class="ds-obligation-caret"
                                    aria-hidden="true"
                                >
                                    <i class="ph-duotone ph-caret-down"></i>
                                </span>
                            </summary>

                            <div class="ds-obligation-body">
                                @if($obligation->adjustments->isNotEmpty())
                                    <section class="ds-fin-box">
                                        <h3 class="ds-fin-box-head">Histórico de alterações</h3>
                                        @foreach($obligation->adjustments as $change)
                                            <div class="ds-resource-record">
                                                <div>
                                                    <strong>{{ match (data_get($change->metadata, 'kind')) {
                                                        'provider_rate', 'customer_rate' => 'Alteração de tarifa',
                                                        'resource' => 'Recurso',
                                                        default => $change->type === 'decrease' ? 'Desconto' : 'Acréscimo',
                                                    } }}</strong>
                                                    <p>{{ $change->reason }} · {{ $change->created_at?->format('d/m/Y') }}</p>
                                                </div>
                                                <strong>{{ (float) $change->amount < 0 ? '−' : '+' }} R$ {{ number_format(abs((float) $change->amount), 2, ',', '.') }}</strong>
                                            </div>
                                        @endforeach
                                    </section>
                                @endif
                                @if($verificationIdentity)
                                    <p style="margin:0 0 .65rem">
                                        <a class="ds-button blue" href="{{ route('financial-documents.show', $verificationIdentity->public_id) }}" target="_blank" rel="noopener">
                                            <i class="ph-duotone ph-qr-code"></i>
                                            Abrir comprovante, QR e fluxo seguro
                                        </a>
                                    </p>
                                @endif

                                <div class="ds-fin-actions">
                                    <section class="ds-fin-box {{ $direction['class'] }}">
                                        <div class="ds-fin-box-head">
                                            <span>
                                                <i class="ph-duotone ph-money"></i>

                                                Registrar
                                                {{ $direction['action'] }}
                                            </span>

                                            <span class="ds-fin-box-balance">
                                                {{ $direction['balance_label'] }}:
                                                R$ {{ number_format(
                                                    $obligation->balance,
                                                    2,
                                                    ',',
                                                    '.'
                                                ) }}
                                            </span>
                                        </div>

                                        @if($obligation->balance > 0)
                                            <form
                                                method="post"
                                                action="{{ route(
                                                    'services.management.payments.store',
                                                    [
                                                        $tenantSlug,
                                                        $obligation,
                                                    ]
                                                ) }}"
                                                class="ds-form-grid"
                                            >
                                                @csrf

                                                <input
                                                    type="hidden"
                                                    name="operation_key"
                                                    value="{{ \Illuminate\Support\Str::uuid() }}"
                                                >

                                                <label class="ds-field">
                                                    <span class="ds-label">
                                                        {{ $direction['amount_label'] }}
                                                    </span>

                                                    <input
                                                        class="ds-control"
                                                        type="number"
                                                        name="amount"
                                                        step="0.01"
                                                        max="{{ $obligation->balance }}"
                                                        min="0.01"
                                                        required
                                                        inputmode="decimal"
                                                        placeholder="0,00"
                                                    >
                                                </label>

                                                <label class="ds-field">
                                                    <span class="ds-label">
                                                        Método
                                                    </span>

                                                    <select
                                                        class="ds-control"
                                                        name="payment_method"
                                                    >
                                                        <option value="pix">
                                                            PIX
                                                        </option>

                                                        <option value="dinheiro">
                                                            Dinheiro
                                                        </option>

                                                        <option value="transferencia">
                                                            Transferência
                                                        </option>

                                                        <option value="outro">
                                                            Outro
                                                        </option>
                                                    </select>
                                                </label>

                                                <label class="ds-field">
                                                    <span class="ds-label">
                                                        Conta
                                                    </span>

                                                    <select
                                                        class="ds-control"
                                                        name="bank_account_id"
                                                        required
                                                    >
                                                        <option value="">
                                                            Selecione conta ou caixa
                                                        </option>

                                                        @foreach($accounts as $account)
                                                            <option
                                                                value="{{ $account->id }}"
                                                            >
                                                                {{ $account->name }}
                                                            </option>
                                                        @endforeach
                                                    </select>
                                                </label>

                                                <div class="ds-field full">
                                                    <small>Para cheque, use o fluxo seguro acima: a emissão não liquida; o pagamento ocorre somente na entrega.</small>
                                                </div>

                                                <label class="ds-field">
                                                    <span class="ds-label">
                                                        Data
                                                    </span>

                                                    <input
                                                        class="ds-control"
                                                        type="date"
                                                        name="payment_date"
                                                        value="{{ now()->toDateString() }}"
                                                        required
                                                    >
                                                </label>

                                                <div class="ds-field full">
                                                    <button
                                                        class="ds-form-submit"
                                                        type="submit"
                                                    >
                                                        <i class="ph-duotone ph-check-circle"></i>

                                                        Registrar
                                                        {{ $direction['action'] }}
                                                    </button>
                                                </div>
                                            </form>
                                        @else
                                            <span class="ds-status is-validated">
                                                <i class="ph-duotone ph-check-circle"></i>
                                                Quitada
                                            </span>
                                        @endif
                                    </section>

                                </div>

                                @if($obligation->allocations->isNotEmpty())
                                    <div class="ds-allocations">
                                        <div class="ds-allocations-title">
                                            <i class="ph-duotone ph-clock-counter-clockwise"></i>
                                            Movimentações
                                        </div>

                                        @foreach($obligation->allocations as $allocation)
                                            <article class="ds-allocation">
                                                <span
                                                    class="ds-allocation-icon"
                                                    aria-hidden="true"
                                                >
                                                    <i class="ph-duotone ph-money"></i>
                                                </span>

                                                <span class="ds-allocation-copy">
                                                    <strong>
                                                        R$ {{ number_format(
                                                            $allocation->amount,
                                                            2,
                                                            ',',
                                                            '.'
                                                        ) }}
                                                    </strong>

                                                    <small>
                                                        {{
                                                            $allocation
                                                                ->paymentEvent
                                                                ->payment_date
                                                                ?->format('d/m/Y')
                                                            ?? 'Sem data'
                                                        }}
                                                        · {{ $allocation->paymentEvent?->bankAccount?->name ?? 'Sem conta vinculada' }}
                                                        @if($allocation->paymentEvent?->status === 'reversed') · Estornado @endif
                                                        @if($allocation->paymentEvent?->event_type === 'reversal') · Estorno @endif
                                                        @if(data_get($allocation->paymentEvent?->metadata, 'account_correction_of')) · Conta corrigida @endif
                                                    </small>
                                                </span>

                                                @if($obligation->direction === 'receivable' && $allocation->paymentEvent?->event_type === 'payment'
                                                    && $allocation->paymentEvent?->id && auth()->user()->checkPermissionTo('manage_service_receivables'))
                                                    <a class="ds-button" target="_blank" rel="noopener" data-sgc-pdf href="{{ route('services.management.payments.receipt', [$tenantSlug, $allocation->paymentEvent, 'inline' => 1]) }}">Recibo</a>
                                                @endif
                                                @if(
                                                    $allocation
                                                        ->paymentEvent
                                                        ->event_type
                                                        === 'payment'
                                                    && $allocation
                                                        ->paymentEvent
                                                        ->status
                                                        === 'confirmed'
                                                    && auth()->user()->checkPermissionTo('reverse_service_payment')
                                                )
                                                    <div class="ds-allocation-actions">
                                                        @include('services._correct-receipt-account')
                                                    <details class="ds-reverse">
                                                        <summary>
                                                            <i class="ph-duotone ph-arrow-counter-clockwise"></i>
                                                            Estornar
                                                        </summary>

                                                        <form
                                                            class="ds-reverse-form"
                                                            method="post"
                                                            action="{{ route(
                                                                'services.management.payments.reverse',
                                                                [
                                                                    $tenantSlug,
                                                                    $allocation->paymentEvent,
                                                                ]
                                                            ) }}"
                                                        >
                                                            @csrf

                                                            <input
                                                                type="hidden"
                                                                name="operation_key"
                                                                value="{{ \Illuminate\Support\Str::uuid() }}"
                                                            >

                                                            <input
                                                                class="ds-control"
                                                                name="reason"
                                                                minlength="5"
                                                                required
                                                                placeholder="Motivo do estorno"
                                                            >

                                                            <button
                                                                class="ds-button danger"
                                                                type="submit"
                                                            >
                                                                Confirmar
                                                            </button>
                                                        </form>
                                                    </details>
                                                    </div>
                                                @endif
                                            </article>
                                        @endforeach
                                    </div>
                                @endif
                            </div>
                        </details>
                    @endforeach
                </div>
            @endif
        </div>
    </section>

    <section class="ds-section evidence">
        <header class="ds-section-head">
            <div class="ds-section-title">
                <span
                    class="ds-section-title-icon"
                    aria-hidden="true"
                >
                    <i class="ph-duotone ph-paperclip"></i>
                </span>

                <span class="ds-section-title-copy">
                    <strong>Evidências</strong>
                    <span>Arquivos enviados durante a execução.</span>
                </span>
            </div>

            <span class="ds-section-meta">
                {{ $evidences->count() }}
                {{ $evidences->count() === 1
                    ? 'arquivo'
                    : 'arquivos' }}
            </span>
        </header>

        <div class="ds-section-body">
            @if($evidences->isEmpty())
                <div class="ds-empty-inline">
                    Nenhuma evidência registrada.
                </div>
            @else
                <div class="ds-evidence-grid">
                    @foreach($evidences as $evidence)
                        @php
                            $evidenceMime = (string) (
                                $evidence->document->mime_type
                                ?? ''
                            );

                            $evidenceName = (string) (
                                $evidence->document->name
                                ?? 'Evidência'
                            );

                            $evidenceUrl = route(
                                'services.management.evidences.download',
                                [
                                    $tenantSlug,
                                    $evidence,
                                ]
                            );

                            $evidenceIsImage = str_starts_with(
                                $evidenceMime,
                                'image/'
                            );

                            $evidenceIsPdf =
                                $evidenceMime === 'application/pdf'
                                || str_ends_with(
                                    strtolower($evidenceName),
                                    '.pdf'
                                );

                            $evidenceType =
                                $evidenceIsImage
                                    ? 'image'
                                    : (
                                        $evidenceIsPdf
                                            ? 'pdf'
                                            : 'file'
                                    );

                            $evidenceFieldLabel =
                                $evidence->field_key
                                    ? \Illuminate\Support\Str::headline(
                                        (string) $evidence->field_key
                                    )
                                    : 'Evidência da execução';
                        @endphp

                        <article class="ds-evidence-card">
                            <button
                                class="ds-evidence-preview ds-preview-trigger"
                                type="button"
                                data-preview-url="{{ $evidenceUrl }}"
                                data-preview-type="{{ $evidenceType }}"
                                data-preview-title="{{ $evidenceName }}"
                                aria-label="Visualizar {{ $evidenceName }}"
                            >
                                @if($evidenceIsImage)
                                    <img
                                        src="{{ $evidenceUrl }}"
                                        alt="{{ $evidenceFieldLabel }}"
                                        loading="lazy"
                                    >

                                    <span
                                        class="ds-evidence-preview-overlay"
                                        aria-hidden="true"
                                    >
                                        <i class="ph-duotone ph-arrows-out"></i>
                                        Ampliar
                                    </span>
                                @else
                                    <span class="ds-evidence-file">
                                        <i
                                            class="
                                                ph-duotone
                                                {{
                                                    $evidenceIsPdf
                                                        ? 'ph-file-pdf'
                                                        : 'ph-file'
                                                }}
                                            "
                                        ></i>

                                        <strong>
                                            {{
                                                $evidenceIsPdf
                                                    ? 'Visualizar PDF'
                                                    : 'Visualizar arquivo'
                                            }}
                                        </strong>
                                    </span>
                                @endif
                            </button>

                            <footer class="ds-evidence-card-foot">
                                <span class="ds-evidence-card-copy">
                                    <strong
                                        title="{{ $evidenceName }}"
                                    >
                                        {{ $evidenceName }}
                                    </strong>

                                    <small>
                                        {{ $evidenceFieldLabel }}
                                    </small>
                                </span>

                                <a
                                    class="ds-evidence-download"
                                    href="{{ $evidenceUrl }}"
                                    aria-label="Baixar {{ $evidenceName }}"
                                    title="Baixar"
                                >
                                    <i class="ph-duotone ph-download-simple"></i>
                                </a>
                            </footer>
                        </article>
                    @endforeach
                </div>
            @endif
        </div>
    </section>

    <section class="ds-section documents" id="order-documents">
        <header class="ds-section-head">
            <div class="ds-section-title">
                <span
                    class="ds-section-title-icon"
                    aria-hidden="true"
                >
                    <i class="ph-duotone ph-file-pdf"></i>
                </span>

                <span class="ds-section-title-copy">
                    <strong>Documentos</strong>
                    <span>Ordem de serviço, nota interna e recibos de pagamento.</span>
                </span>
            </div>
        </header>
        <div class="ds-section-body">
            @php
                $receipts = ($execution?->obligations ?? collect())->where('direction', 'receivable')
                    ->flatMap->allocations->pluck('paymentEvent')->filter()
                    ->where('event_type', 'payment')->whereIn('status', ['confirmed', 'reversed'])
                    ->unique('id')->sortByDesc('id');
            @endphp
            <div class="ds-doc-actions">
                @foreach(['association' => 'OS · Via da associação', 'beneficiary' => 'OS · Via do beneficiário'] as $copy => $label)
                    <a class="ds-button {{ $loop->first ? 'primary' : 'secondary' }}" href="{{ route('services.management.orders.documents', [$tenantSlug, $order, 'type' => 'order', 'copy' => $copy]) }}" target="_blank" rel="noopener" data-sgc-pdf>
                        <i class="ph ph-file-pdf" aria-hidden="true"></i>{{ $label }}
                    </a>
                @endforeach
                @if($execution?->isFrozen() && auth()->user()->checkPermissionTo('view_service_financials'))
                    <a class="ds-button secondary" href="{{ route('services.management.orders.documents', [$tenantSlug, $order, 'type' => 'note']) }}" target="_blank" rel="noopener" data-sgc-pdf>
                        <i class="ph ph-file-text" aria-hidden="true"></i>Nota interna de cobrança
                    </a>
                @endif
            </div>
            @if(auth()->user()->checkPermissionTo('manage_service_receivables'))
                <h3 style="margin-top:1rem">Recibos de pagamento</h3>
                <div class="ds-doc-actions">
                    @forelse($receipts as $event)
                        <a class="ds-button secondary" href="{{ route('services.management.payments.receipt', [$tenantSlug, $event, 'inline' => 1]) }}" target="_blank" rel="noopener" data-sgc-pdf>
                            {{ $event->payment_date?->format('d/m/Y') }} · R$ {{ number_format((float) $event->amount, 2, ',', '.') }}{{ $event->status === 'reversed' ? ' · Estornado' : '' }}
                        </a>
                    @empty
                        <p>Os recibos ficam disponíveis após o registro do recebimento.</p>
                    @endforelse
                </div>
            @endif
        </div>
    </section>

    <dialog
        class="ds-file-viewer"
        id="ds-file-viewer"
        aria-label="Visualização da evidência"
    >
        <header class="ds-file-viewer-toolbar">
            <button
                class="ds-file-viewer-back"
                type="button"
                data-file-viewer-close
            >
                <i class="ph-duotone ph-arrow-left"></i>
                Voltar
            </button>

            <strong
                class="ds-file-viewer-title"
                id="ds-file-viewer-title"
            >
                Evidência
            </strong>

            <a
                class="ds-file-viewer-open"
                id="ds-file-viewer-open"
                href="#"
                target="_blank"
                rel="noopener"
            >
                <i class="ph-duotone ph-arrow-square-out"></i>
                Abrir
            </a>
        </header>

        <div class="ds-file-viewer-stage">
            <img
                class="ds-file-viewer-image"
                id="ds-file-viewer-image"
                src=""
                alt="Evidência ampliada"
                hidden
            >

            <iframe
                class="ds-file-viewer-frame"
                id="ds-file-viewer-frame"
                src="about:blank"
                title="Prévia do documento"
                hidden
            ></iframe>

            <div
                class="ds-file-viewer-fallback"
                id="ds-file-viewer-fallback"
                hidden
            >
                <i class="ph-duotone ph-file"></i>

                <strong>
                    Este arquivo não possui prévia incorporada.
                </strong>

                <a
                    class="ds-file-viewer-open"
                    id="ds-file-viewer-fallback-open"
                    href="#"
                    target="_blank"
                    rel="noopener"
                >
                    <i class="ph-duotone ph-arrow-square-out"></i>
                    Abrir arquivo
                </a>
            </div>
        </div>
    </dialog>

</main>

@if($execution?->status === 'submitted')
    <dialog
        class="dossier-dialog"
        id="correction-dialog"
        aria-label="Solicitar correção"
    >
        <div class="ds-dialog-layout">
            <header class="ds-dialog-head">
                <div class="ds-dialog-head-main">
                    <span
                        class="ds-dialog-head-icon"
                        aria-hidden="true"
                        style="
                            background:var(--ds-red-soft);
                            color:var(--ds-red);
                        "
                    >
                        <i class="ph-duotone ph-warning-circle"></i>
                    </span>

                    <span class="ds-dialog-head-copy">
                        <small>Execução</small>
                        <strong>Solicitar correção</strong>
                    </span>
                </div>

                <button
                    class="ds-dialog-close"
                    type="button"
                    data-close-dialog="correction-dialog"
                    aria-label="Fechar"
                >
                    <i class="ph-duotone ph-x"></i>
                </button>
            </header>

            <div class="ds-dialog-body">
                <form
                    id="correction-form"
                    class="ds-dialog-form"
                    method="post"
                    action="{{ route(
                        'services.management.correction',
                        [
                            $tenantSlug,
                            $order,
                        ]
                    ) }}"
                >
                    @csrf

                    <input
                        type="hidden"
                        name="operation_key"
                        value="{{ \Illuminate\Support\Str::uuid() }}"
                    >

                    <label class="ds-field">
                        <span class="ds-label">
                            Motivo
                        </span>

                        <textarea
                            class="ds-control"
                            name="reason"
                            minlength="5"
                            required
                            rows="4"
                            placeholder="Informe o que precisa ser corrigido"
                        ></textarea>
                    </label>
                </form>
            </div>

            <footer class="ds-dialog-foot">
                <button
                    class="ds-button secondary"
                    type="button"
                    data-close-dialog="correction-dialog"
                >
                    Cancelar
                </button>

                <button
                    class="ds-button danger"
                    type="submit"
                    form="correction-form"
                >
                    <i class="ph-duotone ph-paper-plane-tilt"></i>
                    Solicitar correção
                </button>
            </footer>
        </div>
    </dialog>
@endif

@if(\App\Services\Services\ServiceOrderDetails::editable($order) && auth()->user()->checkPermissionTo('edit_service_order'))
<dialog class="dossier-dialog" id="order-details" aria-labelledby="details-title-{{ $order->id }}">
    @include('services._order-details-form', ['detailsClose' => true, 'detailsDossier' => true])
</dialog>
@endif
<script>
document.addEventListener('DOMContentLoaded', () => {
    const money = value => value.toLocaleString('pt-BR', {style:'currency', currency:'BRL'});
    const syncAdjustment = form => {
        const decrease = form.elements.effect.value === 'decrease';
        const label = decrease ? 'Desconto' : 'Acréscimo';
        const amount = Number(form.elements.amount.value);
        const total = Number(form.dataset.total) + (decrease ? -amount : amount);
        const paid = Number(form.dataset.paid);
        const belowPaid = Math.round(total * 100) < Math.round(paid * 100);
        form.closest('dialog').querySelector('[data-adjust-title]').textContent = label;
        form.querySelector('[data-adjust-submit]').textContent = 'Registrar ' + label.toLowerCase();
        form.elements.amount.setCustomValidity(belowPaid ? 'O novo total ficaria abaixo do valor já pago.' : '');
        form.querySelector('[data-adjust-preview]').textContent = belowPaid
            ? 'O novo total ficaria abaixo de ' + money(paid) + ', que já foi pago.'
            : 'Total: ' + money(total) + ' · Saldo: ' + money(Math.max(0, total - paid));
    };
    document.querySelectorAll('[data-obligation-adjustment]').forEach(form => {
        form.elements.amount.addEventListener('input', () => syncAdjustment(form));
        syncAdjustment(form);
    });

    document.querySelectorAll('[data-order-rate-form]').forEach(form => {
        const rateInput = form.querySelector('[data-rate-input]');
        rateInput.addEventListener('input', () => {
            const rate = Number(rateInput.value);
            const newBase = Math.round((Number(form.dataset.quantity) * rate + Number.EPSILON) * 100) / 100;
            const difference = newBase - Number(form.dataset.base);
            form.querySelector('[data-rate-preview]').textContent = rate > 0 ? 'Novo total desta OS: ' + money(Number(form.dataset.total) + difference) + '. Diferença: ' + money(difference) + '. Nenhum pagamento será registrado por esta ação.' : 'Informe a nova tarifa para conferir o total antes de salvar.';
        });
    });
    const pendingSubmissions = new Map();
    document.querySelectorAll('.dossier-page form, .dossier-dialog form').forEach(form => form.addEventListener('submit', event => {
        if (event.defaultPrevented || form.matches('[data-sgc-pdf-form], [target="_blank"]')) return;
        if (form.dataset.submitting) { event.preventDefault(); return; }
        form.dataset.submitting = 'true';
        form.setAttribute('aria-busy', 'true');
        requestAnimationFrame(() => {
            if (event.defaultPrevented) {
                delete form.dataset.submitting;
                form.removeAttribute('aria-busy');
                return;
            }
            const buttons = [...form.elements].filter(button => button.type === 'submit' && !button.disabled);
            pendingSubmissions.set(form, buttons.map(button => [button, button.innerHTML]));
            buttons.forEach(button => {
                button.disabled = true;
                button.textContent = 'Salvando…';
            });
        });
    }));
    window.addEventListener('pageshow', () => {
        for (const [form, buttons] of pendingSubmissions) {
            for (const [button, markup] of buttons) {
                button.innerHTML = markup;
                button.disabled = false;
            }
            delete form.dataset.submitting;
            form.removeAttribute('aria-busy');
        }
        pendingSubmissions.clear();
    });
    const dialogs = [
        ...document.querySelectorAll(
            '.dossier-dialog'
        ),
    ];

    const directClose = dialog => {
        if (!dialog) {
            return;
        }

        if (
            typeof dialog.close === 'function'
            && dialog.open
        ) {
            dialog.close();
        } else {
            dialog.removeAttribute('open');
        }
    };

    const openDialog = dialog => {
        if (!dialog) {
            return;
        }

        if (!dialog.hasAttribute('open')) {
            if (
                typeof dialog.showModal
                === 'function'
            ) {
                dialog.showModal();
            } else {
                dialog.setAttribute('open', '');
            }
        }

        if (
            history.state?.dossierDialog
            !== dialog.id
        ) {
            history.pushState(
                {
                    ...(history.state || {}),
                    dossierDialog: dialog.id,
                },
                '',
                window.location.href
            );
        }
    };

    const requestClose = dialog => {
        if (!dialog) {
            return;
        }

        if (
            history.state?.dossierDialog
            === dialog.id
        ) {
            history.back();
            return;
        }

        directClose(dialog);
    };

    document
        .querySelectorAll(
            '[data-open-dialog]'
        )
        .forEach(button => {
            button.addEventListener(
                'click',
                () => {
                    const dialog = document.getElementById(button.dataset.openDialog);
                    const form = dialog?.querySelector('[data-obligation-adjustment]');
                    if (form && button.dataset.adjustEffect) {
                        form.reset();
                        form.elements.effect.value = button.dataset.adjustEffect;
                        syncAdjustment(form);
                    }
                    openDialog(dialog);
                    form?.elements.amount.focus();
                }
            );
        });

    openDialog(document.querySelector('[data-finance-reopen]'));

    document
        .querySelectorAll(
            '[data-close-dialog]'
        )
        .forEach(button => {
            button.addEventListener(
                'click',
                () => {
                    requestClose(
                        document.getElementById(
                            button.dataset.closeDialog
                        )
                    );
                }
            );
        });

    dialogs.forEach(dialog => {
        dialog.addEventListener(
            'cancel',
            event => {
                event.preventDefault();
                requestClose(dialog);
            }
        );

        dialog.addEventListener(
            'click',
            event => {
                if (event.target === dialog) {
                    requestClose(dialog);
                }
            }
        );
    });

    window.addEventListener(
        'popstate',
        () => {
            dialogs.forEach(dialog => {
                if (
                    dialog.hasAttribute('open')
                    && history.state?.dossierDialog
                        !== dialog.id
                ) {
                    directClose(dialog);
                }
            });
        }
    );


    /* =====================================================
       EVIDÊNCIAS — VISUALIZAÇÃO FULL SCREEN
       ===================================================== */

    const fileViewer =
        document.getElementById(
            'ds-file-viewer'
        );

    const fileViewerTitle =
        document.getElementById(
            'ds-file-viewer-title'
        );

    const fileViewerImage =
        document.getElementById(
            'ds-file-viewer-image'
        );

    const fileViewerFrame =
        document.getElementById(
            'ds-file-viewer-frame'
        );

    const fileViewerFallback =
        document.getElementById(
            'ds-file-viewer-fallback'
        );

    const fileViewerOpen =
        document.getElementById(
            'ds-file-viewer-open'
        );

    const fileViewerFallbackOpen =
        document.getElementById(
            'ds-file-viewer-fallback-open'
        );

    let fileViewerPushedHistory = false;

    const resetFileViewer = () => {
        if (fileViewerImage) {
            fileViewerImage.hidden = true;
            fileViewerImage.src = '';
        }

        if (fileViewerFrame) {
            fileViewerFrame.hidden = true;
            fileViewerFrame.src =
                'about:blank';
        }

        if (fileViewerFallback) {
            fileViewerFallback.hidden =
                true;
        }

        if (fileViewerOpen) {
            fileViewerOpen.href = '#';
        }

        if (fileViewerFallbackOpen) {
            fileViewerFallbackOpen.href =
                '#';
        }
    };

    const openFileViewer = (
        source,
        type = 'file',
        title = 'Evidência'
    ) => {
        if (
            !fileViewer
            || !source
        ) {
            return;
        }

        resetFileViewer();

        if (fileViewerTitle) {
            fileViewerTitle.textContent =
                title || 'Evidência';
        }

        if (fileViewerOpen) {
            fileViewerOpen.href =
                source;
        }

        if (fileViewerFallbackOpen) {
            fileViewerFallbackOpen.href =
                source;
        }

        if (
            type === 'image'
            && fileViewerImage
        ) {
            fileViewerImage.src =
                source;

            fileViewerImage.hidden =
                false;
        } else if (
            type === 'pdf'
            && fileViewerFrame
        ) {
            fileViewerFrame.src =
                source;

            fileViewerFrame.hidden =
                false;
        } else if (
            fileViewerFallback
        ) {
            fileViewerFallback.hidden =
                false;
        }

        if (
            !fileViewer.hasAttribute(
                'open'
            )
        ) {
            if (
                typeof fileViewer.showModal
                === 'function'
            ) {
                fileViewer.showModal();
            } else {
                fileViewer.setAttribute(
                    'open',
                    ''
                );
            }
        }

        if (
            !history.state
                ?.dossierFileViewer
        ) {
            history.pushState(
                {
                    ...(history.state || {}),
                    dossierFileViewer: true,
                },
                '',
                window.location.href
            );

            fileViewerPushedHistory =
                true;
        }
    };

    const closeFileViewerDirect = () => {
        if (!fileViewer) {
            return;
        }

        if (
            typeof fileViewer.close
                === 'function'
            && fileViewer.open
        ) {
            fileViewer.close();
        } else {
            fileViewer.removeAttribute(
                'open'
            );
        }

        resetFileViewer();

        fileViewerPushedHistory =
            false;
    };

    const requestCloseFileViewer = () => {
        if (
            fileViewerPushedHistory
            && history.state
                ?.dossierFileViewer
        ) {
            history.back();
            return;
        }

        closeFileViewerDirect();
    };

    document
        .querySelectorAll(
            '.ds-preview-trigger'
        )
        .forEach(trigger => {
            trigger.addEventListener(
                'click',
                event => {
                    event.preventDefault();

                    openFileViewer(
                        trigger.dataset
                            .previewUrl,
                        trigger.dataset
                            .previewType
                            || 'file',
                        trigger.dataset
                            .previewTitle
                            || 'Evidência'
                    );
                }
            );
        });

    document
        .querySelector(
            '[data-file-viewer-close]'
        )
        ?.addEventListener(
            'click',
            requestCloseFileViewer
        );

    fileViewer?.addEventListener(
        'cancel',
        event => {
            event.preventDefault();
            requestCloseFileViewer();
        }
    );

    window.addEventListener(
        'popstate',
        () => {
            if (
                fileViewer
                    ?.hasAttribute('open')
            ) {
                closeFileViewerDirect();
            }
        }
    );
});
</script>
@endsection
