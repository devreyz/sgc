@extends('layouts.campo')

@section('title', 'Ordem #' . $order->number)
@section('page-title', 'Ordem #' . $order->number)
@section('page-subtitle', 'Acompanhe execução, valores, pagamentos e movimentações desta ordem.')
@section('user-role', 'Prestador de Serviço')

@php
    $routeTenant = request()->route('tenant');

    $tenantSlug = $currentTenant?->slug
        ?? (
            is_object($routeTenant)
                ? ($routeTenant->slug ?? null)
                : $routeTenant
        );

    $bentoNavigation = \App\Support\PortalNavigation::make(
        'provider',
        'orders',
        $tenantSlug
    );

    $orderStatusValue = is_object($order->status ?? null)
        ? ($order->status->value ?? null)
        : ($order->status ?? null);

    $orderStatusLabel = is_object($order->status ?? null)
        && method_exists($order->status, 'getLabel')
            ? $order->status->getLabel()
            : \Illuminate\Support\Str::headline(
                (string) ($orderStatusValue ?: 'registrada')
            );

    $orderStatusMeta = match ($orderStatusValue) {
        'scheduled' => [
            'class' => 'is-scheduled',
            'icon' => 'ph-calendar-check',
        ],
        'in_progress' => [
            'class' => 'is-progress',
            'icon' => 'ph-play-circle',
        ],
        'awaiting_payment' => [
            'class' => 'is-waiting',
            'icon' => 'ph-clock-countdown',
        ],
        'completed' => [
            'class' => 'is-completed',
            'icon' => 'ph-check-circle',
        ],
        'paid' => [
            'class' => 'is-paid',
            'icon' => 'ph-seal-check',
        ],
        'cancelled' => [
            'class' => 'is-cancelled',
            'icon' => 'ph-x-circle',
        ],
        'billed' => [
            'class' => 'is-billed',
            'icon' => 'ph-receipt',
        ],
        default => [
            'class' => 'is-neutral',
            'icon' => 'ph-circle',
        ],
    };

    $providerRateForUnit = $providerService
        ? match ($order->unit) {
            'hora' => $providerService->provider_hourly_rate,
            'diaria', 'dia' => $providerService->provider_daily_rate,
            default => $providerService->provider_unit_rate,
        }
        : 0;

    $clientName = '-';
    $clientType = 'Avulso';

    if ($order->associate_id) {
        $clientName =
            optional(optional($order->associate)->user)->name
            ?? optional($order->associate)->name
            ?? '-';

        $clientType = 'Associado';
    } else {
        if (
            preg_match(
                '/\[PESSOA AVULSA\]\nNome:\s*(.+)/m',
                $order->notes ?? '',
                $matches
            )
        ) {
            $clientName = trim($matches[1]);
        }
    }

    $hasExecutedValues =
        (bool) $order->actual_quantity
        && (float) $order->final_price > 0;

    $paymentsCount =
        $order->payments?->count() ?? 0;

    $formatMoney = static fn ($value): string =>
        'R$ ' . number_format(
            (float) ($value ?? 0),
            2,
            ',',
            '.'
        );

    $formatQty = static fn ($value, int $decimals = 1): string =>
        number_format(
            (float) ($value ?? 0),
            $decimals,
            ',',
            '.'
        );
@endphp

@section('content')
<link
    rel="stylesheet"
    href="https://cdn.jsdelivr.net/npm/@phosphor-icons/web@2.1.2/src/regular/style.css"
>
<link
    rel="stylesheet"
    href="https://cdn.jsdelivr.net/npm/@phosphor-icons/web@2.1.2/src/fill/style.css"
>


<main class="service-order">
    {{-- =========================================================
         CABEÇALHO
         ========================================================= --}}
    <header
        class="
            so-header
            status-{{ $orderStatusValue }}
        "
    >
        <div class="so-header-main">
            <a
                class="so-back"
                href="{{ route(
                    'provider.orders',
                    ['tenant' => $tenantSlug]
                ) }}"
                aria-label="Voltar às ordens"
                title="Voltar às ordens"
            >
                <i class="ph ph-arrow-left"></i>
            </a>

            <span
                class="so-header-icon"
                aria-hidden="true"
            >
                <i class="ph-fill ph-clipboard-text"></i>
            </span>

            <div class="so-header-copy">
                <h1>
                    Ordem #{{ $order->number }}
                </h1>

                <p>
                    Criada em
                    {{ $order->created_at->format('d/m/Y H:i') }}
                    ·
                    {{ optional($order->service)->name
                        ?? 'Serviço não informado' }}
                </p>
            </div>
        </div>

        <div class="so-header-side">
            <span
                class="
                    so-status
                    {{ $orderStatusMeta['class'] }}
                "
            >
                <i
                    class="
                        ph-fill
                        {{ $orderStatusMeta['icon'] }}
                    "
                ></i>

                {{ $orderStatusLabel }}
            </span>
        </div>
    </header>

    {{-- =========================================================
         FEEDBACK
         ========================================================= --}}
    @if(
        session('success')
        && session('success') !== $orderStatusLabel
    )
        <div class="so-alert success">
            <span
                class="so-alert-icon"
                aria-hidden="true"
            >
                <i class="ph-fill ph-check-circle"></i>
            </span>

            <div class="so-alert-copy">
                {{ session('success') }}
            </div>
        </div>
    @endif

    @if(session('error'))
        <div class="so-alert danger">
            <span
                class="so-alert-icon"
                aria-hidden="true"
            >
                <i class="ph-fill ph-warning-circle"></i>
            </span>

            <div class="so-alert-copy">
                {{ session('error') }}
            </div>
        </div>
    @endif

    @if($errors->any())
        <div class="so-alert danger">
            <span
                class="so-alert-icon"
                aria-hidden="true"
            >
                <i class="ph-fill ph-warning-circle"></i>
            </span>

            <div class="so-alert-copy">
                <strong>
                    Verifique os dados informados:
                </strong>

                @foreach($errors->all() as $error)
                    <div>
                        {{ $error }}
                    </div>
                @endforeach
            </div>
        </div>
    @endif

    {{-- =========================================================
         DETALHES + VALORES
         ========================================================= --}}
    <div class="so-main-grid">
        <section class="so-panel">
            <header
                class="so-panel-head"
                style="
                    --panel-tone:var(--so-blue);
                    --panel-soft:var(--so-blue-soft);
                "
            >
                <div class="so-panel-title">
                    <span
                        class="so-panel-icon"
                        aria-hidden="true"
                    >
                        <i class="ph-fill ph-list-checks"></i>
                    </span>

                    <div class="so-panel-copy">
                        <h2>Dados da ordem</h2>
                        <p>
                            Serviço, cliente, local e execução.
                        </p>
                    </div>
                </div>
            </header>

            <table
                class="info-table"
                aria-label="Dados da ordem de serviço"
            >
                <tbody>
                    <tr>
                        <th>Serviço</th>
                        <td>
                            {{ optional($order->service)->name
                                ?? 'N/A' }}
                        </td>
                    </tr>

                    <tr>
                        <th>Unidade</th>
                        <td>
                            {{ $order->unit }}
                        </td>
                    </tr>

                    <tr>
                        <th>Data agendada</th>
                        <td>
                            {{ $order->scheduled_date
                                ?->format('d/m/Y')
                                ?? '-' }}
                        </td>
                    </tr>

                    <tr>
                        <th>Local</th>
                        <td>
                            {{ $order->location ?? '-' }}
                        </td>
                    </tr>

                    <tr>
                        <th>Cliente</th>
                        <td>
                            <span class="info-inline">
                                <span>
                                    {{ $clientName }}
                                </span>

                                <span
                                    class="
                                        mini-badge
                                        {{ $order->associate_id
                                            ? 'associate'
                                            : '' }}
                                    "
                                >
                                    {{ $clientType }}
                                </span>
                            </span>
                        </td>
                    </tr>

                    @if($order->asset)
                        <tr>
                            <th>Equipamento</th>
                            <td>
                                {{ $order->asset->name }}
                            </td>
                        </tr>
                    @endif

                    @if($order->execution_date)
                        <tr>
                            <th>Data da execução</th>
                            <td>
                                {{ $order->execution_date
                                    ->format('d/m/Y') }}
                            </td>
                        </tr>
                    @endif

                    @if($order->actual_quantity)
                        <tr>
                            <th>Quantidade executada</th>
                            <td>
                                {{ $formatQty(
                                    $order->actual_quantity
                                ) }}
                                {{ $order->unit }}
                            </td>
                        </tr>
                    @endif
                </tbody>
            </table>
        </section>

        <section class="so-panel">
            <header
                class="so-panel-head"
                style="
                    --panel-tone:var(--so-green);
                    --panel-soft:var(--so-green-soft);
                "
            >
                <div class="so-panel-title">
                    <span
                        class="so-panel-icon"
                        aria-hidden="true"
                    >
                        <i class="ph-fill ph-calculator"></i>
                    </span>

                    <div class="so-panel-copy">
                        <h2>Valores</h2>
                        <p>
                            Cobrança do cliente e repasse do prestador.
                        </p>
                    </div>
                </div>
            </header>

            <table
                class="money-table"
                aria-label="Valores da ordem de serviço"
            >
                <tbody>
                    @if($hasExecutedValues)
                        <tr>
                            <th>
                                Cliente paga

                                <span class="money-note">
                                    {{ $formatQty(
                                        $order->actual_quantity
                                    ) }}
                                    {{ $order->unit }}
                                    ×
                                    {{ $formatMoney(
                                        $order->unit_price
                                    ) }}
                                </span>
                            </th>

                            <td>
                                <span class="money-value client">
                                    {{ $formatMoney(
                                        $order->final_price
                                    ) }}
                                </span>

                                <span
                                    class="
                                        payment-state
                                        {{ $order->associate_payment_status?->value === 'paid'
                                            ? 'paid'
                                            : '' }}
                                    "
                                >
                                    <i
                                        class="
                                            ph-fill
                                            {{ $order->associate_payment_status?->value === 'paid'
                                                ? 'ph-check-circle'
                                                : 'ph-clock' }}
                                        "
                                    ></i>

                                    {{ $order->associate_payment_status?->value === 'paid'
                                        ? 'Pago'
                                        : 'Pendente' }}
                                </span>
                            </td>
                        </tr>

                        <tr>
                            <th>
                                Você recebe

                                <span class="money-note">
                                    {{ $formatQty(
                                        $order->actual_quantity
                                    ) }}
                                    {{ $order->unit }}
                                    ×
                                    {{ $formatMoney(
                                        $providerRateForUnit
                                    ) }}
                                </span>
                            </th>

                            <td>
                                <span class="money-value provider">
                                    {{ $formatMoney(
                                        $order->provider_payment
                                    ) }}
                                </span>

                                <span
                                    class="
                                        payment-state
                                        {{ $order->provider_payment_status?->value === 'paid'
                                            ? 'paid'
                                            : '' }}
                                    "
                                >
                                    <i
                                        class="
                                            ph-fill
                                            {{ $order->provider_payment_status?->value === 'paid'
                                                ? 'ph-check-circle'
                                                : 'ph-clock' }}
                                        "
                                    ></i>

                                    {{ $order->provider_payment_status?->value === 'paid'
                                        ? 'Pago'
                                        : 'Aguardando' }}
                                </span>
                            </td>
                        </tr>

                        @if($order->cooperative_profit > 0)
                            <tr>
                                <th>
                                    Cooperativa
                                </th>

                                <td>
                                    <span class="money-value coop">
                                        {{ $formatMoney(
                                            $order->cooperative_profit
                                        ) }}
                                    </span>
                                </td>
                            </tr>
                        @endif
                    @else
                        <tr>
                            <th>
                                Preço unitário do cliente
                            </th>

                            <td>
                                <span class="money-value client">
                                    {{ $formatMoney(
                                        $order->unit_price ?? 0
                                    ) }}
                                    /{{ $order->unit }}
                                </span>
                            </td>
                        </tr>

                        @if($providerService)
                            <tr>
                                <th>
                                    Sua taxa
                                </th>

                                <td>
                                    <span class="money-value provider">
                                        {{ $formatMoney(
                                            $providerRateForUnit
                                        ) }}
                                        /{{ $order->unit }}
                                    </span>
                                </td>
                            </tr>
                        @endif

                        <tr>
                            <th>
                                Situação
                            </th>

                            <td>
                                <span class="money-note">
                                    Os valores finais serão calculados
                                    quando o serviço for concluído.
                                </span>
                            </td>
                        </tr>
                    @endif
                </tbody>
            </table>
        </section>
    </div>

    {{-- =========================================================
         EXECUÇÃO / OBSERVAÇÕES
         ========================================================= --}}
    @if($order->work_description)
        <section class="so-panel">
            <header
                class="so-panel-head"
                style="
                    --panel-tone:var(--so-cyan);
                    --panel-soft:var(--so-cyan-soft);
                "
            >
                <div class="so-panel-title">
                    <span
                        class="so-panel-icon"
                        aria-hidden="true"
                    >
                        <i class="ph-fill ph-file-text"></i>
                    </span>

                    <div class="so-panel-copy">
                        <h2>Descrição da execução</h2>
                        <p>
                            Registro informado na conclusão do serviço.
                        </p>
                    </div>
                </div>
            </header>

            <div class="text-section">
                {{ $order->work_description }}

                @if($order->receipt_path)
                    <div class="attachment-row">
                        <i class="ph-fill ph-paperclip"></i>

                        <span class="attachment-name">
                            {{ basename(
                                $order->receipt_path
                            ) }}
                        </span>

                        <a
                            class="so-btn"
                            href="{{ Storage::url(
                                $order->receipt_path
                            ) }}"
                            target="_blank"
                            rel="noopener"
                        >
                            <i class="ph ph-eye"></i>
                            Ver comprovante
                        </a>
                    </div>
                @endif
            </div>
        </section>
    @endif

    @if(
        $order->notes
        && !str_contains(
            $order->notes,
            '[PESSOA AVULSA]'
        )
    )
        <section class="so-panel">
            <header
                class="so-panel-head"
                style="
                    --panel-tone:var(--so-violet);
                    --panel-soft:var(--so-violet-soft);
                "
            >
                <div class="so-panel-title">
                    <span
                        class="so-panel-icon"
                        aria-hidden="true"
                    >
                        <i class="ph-fill ph-note"></i>
                    </span>

                    <div class="so-panel-copy">
                        <h2>Observações</h2>
                    </div>
                </div>
            </header>

            <div class="text-section">
                {{ $order->notes }}
            </div>
        </section>
    @endif

    {{-- =========================================================
         PAGAMENTOS
         ========================================================= --}}
    @if($paymentsCount > 0)
        <section class="so-panel">
            <header
                class="so-panel-head"
                style="
                    --panel-tone:var(--so-green);
                    --panel-soft:var(--so-green-soft);
                "
            >
                <div class="so-panel-title">
                    <span
                        class="so-panel-icon"
                        aria-hidden="true"
                    >
                        <i class="ph-fill ph-receipt"></i>
                    </span>

                    <div class="so-panel-copy">
                        <h2>Pagamentos registrados</h2>
                        <p>
                            Histórico financeiro vinculado à ordem.
                        </p>
                    </div>
                </div>

                <span class="mini-badge">
                    {{ $paymentsCount }}
                    {{ $paymentsCount === 1
                        ? 'registro'
                        : 'registros' }}
                </span>
            </header>

            <div class="payments-wrap">
                <table
                    class="payments-table"
                    aria-label="Pagamentos registrados"
                >
                    <thead>
                        <tr>
                            <th>Data</th>
                            <th>Tipo</th>
                            <th>Valor</th>
                            <th>Método</th>
                            <th>Comprovante</th>
                        </tr>
                    </thead>

                    <tbody>
                        @foreach($order->payments as $payment)
                            <tr>
                                <td data-label="Data">
                                    {{ $payment->payment_date
                                        ?->format('d/m/Y')
                                        ?? '-' }}
                                </td>

                                <td data-label="Tipo">
                                    @if($payment->type === 'client')
                                        <span
                                            class="
                                                payment-type
                                                client
                                            "
                                        >
                                            Recebido do cliente
                                        </span>
                                    @else
                                        <span
                                            class="
                                                payment-type
                                                provider
                                            "
                                        >
                                            Pago ao prestador
                                        </span>
                                    @endif
                                </td>

                                <td data-label="Valor">
                                    <span class="payment-amount">
                                        {{ $formatMoney(
                                            $payment->amount
                                        ) }}
                                    </span>
                                </td>

                                <td data-label="Método">
                                    {{ $payment->payment_method
                                        ?->getLabel()
                                        ?? '-' }}
                                </td>

                                <td data-label="Comprovante">
                                    @if($payment->receipt_path)
                                        <a
                                            class="table-link"
                                            href="{{ Storage::url(
                                                $payment->receipt_path
                                            ) }}"
                                            target="_blank"
                                            rel="noopener"
                                        >
                                            <i class="ph ph-eye"></i>
                                            Ver
                                        </a>
                                    @else
                                        —
                                    @endif
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </section>
    @endif

    {{-- =========================================================
         INICIAR EXECUÇÃO
         ========================================================= --}}
    @if($orderStatusValue === 'scheduled')
        <section class="so-panel">
            <form
                method="POST"
                action="{{ route(
                    'provider.orders.start',
                    [
                        'tenant' => $tenantSlug,
                        'order' => $order->id,
                    ]
                ) }}"
            >
                @csrf

                <div class="flow-action">
                    <div class="flow-copy">
                        <strong>
                            Serviço agendado
                        </strong>

                        <span>
                            Inicie a execução somente quando
                            o trabalho realmente começar.
                        </span>
                    </div>

                    <button
                        type="submit"
                        class="so-btn primary"
                    >
                        <i class="ph-fill ph-play"></i>
                        Iniciar execução
                    </button>
                </div>
            </form>
        </section>
    @endif

    {{-- =========================================================
         CONCLUSÃO DA EXECUÇÃO
         ========================================================= --}}
    @if($orderStatusValue === 'in_progress')
        <section
            class="so-panel"
            id="complete"
        >
            <header
                class="so-panel-head"
                style="
                    --panel-tone:var(--so-green);
                    --panel-soft:var(--so-green-soft);
                "
            >
                <div class="so-panel-title">
                    <span
                        class="so-panel-icon"
                        aria-hidden="true"
                    >
                        <i class="ph-fill ph-check-circle"></i>
                    </span>

                    <div class="so-panel-copy">
                        <h2>Finalizar execução</h2>

                        <p>
                            Registre o realizado e os ajustes financeiros.
                        </p>
                    </div>
                </div>
            </header>

            <div class="complete-body">
                <div class="complete-guide">
                    <i class="ph-fill ph-info"></i>

                    <div>
                        <strong>Informe a quantidade trabalhada.</strong>
                        O sistema calcula os valores automaticamente
                        usando as tabelas de preço.

                        @if($providerService)
                            <div style="margin-top:.2rem">
                                Cliente:
                                <strong>
                                    {{ $formatMoney(
                                        $order->unit_price ?? 0
                                    ) }}
                                    /{{ $order->unit }}
                                </strong>

                                ·

                                Prestador:
                                <strong>
                                    {{ $formatMoney(
                                        $providerRateForUnit
                                    ) }}
                                    /{{ $order->unit }}
                                </strong>
                            </div>
                        @endif
                    </div>
                </div>

                <form
                    method="POST"
                    action="{{ route(
                        'provider.orders.complete',
                        [
                            'tenant' => $tenantSlug,
                            'order' => $order->id,
                        ]
                    ) }}"
                    enctype="multipart/form-data"
                >
                    @csrf

                    <div class="form-table">
                        <div class="form-field">
                            <label
                                class="form-label"
                                for="execution_date"
                            >
                                Data de execução *
                            </label>

                            <input
                                class="form-input"
                                id="execution_date"
                                type="date"
                                name="execution_date"
                                required
                                value="{{ old(
                                    'execution_date',
                                    date('Y-m-d')
                                ) }}"
                            >
                        </div>

                        <div class="form-field">
                            <label
                                class="form-label"
                                for="actual_quantity"
                            >
                                Quantidade trabalhada
                                ({{ $order->unit }}) *
                            </label>

                            <input
                                class="form-input"
                                id="actual_quantity"
                                type="number"
                                name="actual_quantity"
                                required
                                step="0.1"
                                min="0"
                                value="{{ old(
                                    'actual_quantity',
                                    $order->quantity
                                ) }}"
                                placeholder="Ex: 8"
                            >

                            <div
                                class="calc-preview"
                                id="calc-preview"
                            ></div>
                        </div>

                        @if($order->asset)
                            <div class="form-field">
                                <label
                                    class="form-label"
                                    for="horimeter_start"
                                >
                                    Horímetro inicial
                                </label>

                                <input
                                    class="form-input"
                                    id="horimeter_start"
                                    type="number"
                                    name="horimeter_start"
                                    step="0.1"
                                    value="{{ old(
                                        'horimeter_start'
                                    ) }}"
                                >
                            </div>

                            <div class="form-field">
                                <label
                                    class="form-label"
                                    for="horimeter_end"
                                >
                                    Horímetro final
                                </label>

                                <input
                                    class="form-input"
                                    id="horimeter_end"
                                    type="number"
                                    name="horimeter_end"
                                    step="0.1"
                                    value="{{ old(
                                        'horimeter_end'
                                    ) }}"
                                >
                            </div>

                            <div class="form-field">
                                <label
                                    class="form-label"
                                    for="fuel_used"
                                >
                                    Combustível (L)
                                </label>

                                <input
                                    class="form-input"
                                    id="fuel_used"
                                    type="number"
                                    name="fuel_used"
                                    step="0.1"
                                    value="{{ old(
                                        'fuel_used'
                                    ) }}"
                                >
                            </div>
                        @endif

                        <div class="form-field full">
                            <label
                                class="form-label"
                                for="work_description"
                            >
                                Descrição do trabalho *
                            </label>

                            <textarea
                                class="form-textarea"
                                id="work_description"
                                name="work_description"
                                required
                                rows="3"
                                placeholder="Descreva o serviço realizado..."
                            >{{ old('work_description') }}</textarea>
                        </div>
                    </div>

                    {{-- =========================================
                         DESPESAS, TAXAS E DESCONTOS
                         ========================================= --}}
                    <div class="additions-section">
                        <div class="additions-head">
                            <div class="additions-title">
                                <i class="ph-fill ph-list-plus"></i>
                                Despesas, taxas e descontos
                            </div>

                            <button
                                type="button"
                                id="btn-add-addition"
                                class="so-btn"
                            >
                                <i class="ph ph-plus"></i>
                                Adicionar
                            </button>
                        </div>

                        <p class="additions-help">
                            <strong>Despesa</strong> registra um custo
                            e não altera o valor do cliente.
                            <strong>Taxa</strong> soma ao valor.
                            <strong>Desconto</strong> reduz o valor.
                        </p>

                        <div
                            class="
                                additions-table-head
                                is-empty
                            "
                            id="additions-table-head"
                            aria-hidden="true"
                        >
                            <span>Tipo</span>
                            <span>Descrição</span>
                            <span>Valor</span>
                            <span>Plano de contas</span>
                            <span></span>
                        </div>

                        <div id="additions-container"></div>

                        <div
                            class="additions-summary"
                            id="additions-summary"
                        >
                            <div class="additions-summary-row">
                                <div
                                    class="
                                        addition-summary-item
                                        fee
                                    "
                                >
                                    <span>Taxas</span>

                                    <strong id="summary-fees">
                                        R$ 0,00
                                    </strong>
                                </div>

                                <div
                                    class="
                                        addition-summary-item
                                        discount
                                    "
                                >
                                    <span>Descontos</span>

                                    <strong id="summary-discounts">
                                        R$ 0,00
                                    </strong>
                                </div>

                                <div
                                    class="addition-summary-item"
                                >
                                    <span>Valor ajustado</span>

                                    <strong id="summary-adjusted">
                                        —
                                    </strong>
                                </div>
                            </div>
                        </div>
                    </div>

                    <template id="addition-template">
                        <div class="addition-item">
                            <div>
                                <label class="form-label">
                                    Tipo *
                                </label>

                                <select
                                    name="additions[__IDX__][type]"
                                    class="
                                        form-select
                                        addition-type
                                    "
                                    required
                                >
                                    <option value="">
                                        Selecione
                                    </option>

                                    <option value="expense">
                                        Despesa
                                    </option>

                                    <option value="fee">
                                        Taxa
                                    </option>

                                    <option value="discount">
                                        Desconto
                                    </option>
                                </select>
                            </div>

                            <div>
                                <label class="form-label">
                                    Descrição *
                                </label>

                                <input
                                    type="text"
                                    name="additions[__IDX__][description]"
                                    class="form-input"
                                    required
                                    placeholder="Ex: Taxa de deslocamento"
                                >
                            </div>

                            <div>
                                <label class="form-label">
                                    Valor (R$) *
                                </label>

                                <input
                                    type="number"
                                    name="additions[__IDX__][amount]"
                                    class="
                                        form-input
                                        addition-amount
                                    "
                                    required
                                    step="0.01"
                                    min="0.01"
                                    placeholder="0,00"
                                >
                            </div>

                            <div>
                                <label class="form-label">
                                    Plano de contas
                                </label>

                                <select
                                    name="additions[__IDX__][chart_account_id]"
                                    class="form-select"
                                >
                                    <option value="">
                                        Nenhum
                                    </option>

                                    @foreach(
                                        $chartAccounts ?? []
                                        as $id => $name
                                    )
                                        <option value="{{ $id }}">
                                            {{ $name }}
                                        </option>
                                    @endforeach
                                </select>
                            </div>

                            <div class="addition-remove-wrap">
                                <button
                                    type="button"
                                    class="
                                        so-icon-btn
                                        btn-remove-addition
                                    "
                                    title="Remover"
                                    aria-label="Remover item"
                                >
                                    <i class="ph ph-trash"></i>
                                </button>
                            </div>
                        </div>
                    </template>

                    <div class="complete-actions">
                        <a
                            class="so-btn"
                            href="{{ route(
                                'provider.orders',
                                ['tenant' => $tenantSlug]
                            ) }}"
                        >
                            Cancelar
                        </a>

                        <button
                            type="submit"
                            class="so-btn primary"
                        >
                            <i class="ph-fill ph-check-circle"></i>
                            Finalizar execução
                        </button>
                    </div>
                </form>
            </div>
        </section>
    @endif

    {{-- =========================================================
         PAGAMENTO DO CLIENTE / ESTADO FINAL
         ========================================================= --}}
    @if(
        $orderStatusValue === 'awaiting_payment'
        && $order->client_remaining > 0
    )
        <div class="so-alert warning">
            <span
                class="so-alert-icon"
                aria-hidden="true"
            >
                <i class="ph-fill ph-clock-countdown"></i>
            </span>

            <div class="so-alert-copy">
                <strong>
                    Serviço concluído.
                </strong>

                Registre o pagamento do cliente quando receber.

                Restante:
                <strong>
                    {{ $formatMoney(
                        $order->client_remaining
                    ) }}
                </strong>
            </div>

            <div class="so-alert-action">
                <a
                    class="so-btn warning"
                    href="{{ route(
                        'provider.orders.register-payment',
                        [
                            'tenant' => $tenantSlug,
                            'order' => $order->id,
                        ]
                    ) }}"
                >
                    <i class="ph-fill ph-currency-circle-dollar"></i>
                    Registrar pagamento
                </a>
            </div>
        </div>
    @endif

    @if(
        $orderStatusValue === 'awaiting_payment'
        && $order->client_remaining <= 0
    )
        <div class="so-alert success">
            <span
                class="so-alert-icon"
                aria-hidden="true"
            >
                <i class="ph-fill ph-check-circle"></i>
            </span>

            <div class="so-alert-copy">
                <strong>
                    Cliente pagou totalmente.
                </strong>

                A ordem aguarda o faturamento administrativo.
            </div>
        </div>
    @endif

    @if(
        $orderStatusValue === 'paid'
        || $orderStatusValue === 'completed'
    )
        <div class="so-alert success">
            <span
                class="so-alert-icon"
                aria-hidden="true"
            >
                <i class="ph-fill ph-seal-check"></i>
            </span>

            <div class="so-alert-copy">
                <strong>
                    Ordem totalmente paga.
                </strong>
            </div>
        </div>
    @endif
</main>

<script>
(() => {
    const clientRate =
        Number(@json((float) ($order->unit_price ?? 0)));

    const providerRate =
        Number(@json((float) ($providerRateForUnit ?? 0)));

    const quantityInput =
        document.getElementById('actual_quantity');

    const calcPreview =
        document.getElementById('calc-preview');

    const additionsContainer =
        document.getElementById('additions-container');

    const additionsSummary =
        document.getElementById('additions-summary');

    const additionsHead =
        document.getElementById('additions-table-head');

    const money = value =>
        Number(value || 0).toLocaleString(
            'pt-BR',
            {
                style: 'currency',
                currency: 'BRL',
            }
        );

    function updateExecutionPreview() {
        if (!quantityInput || !calcPreview) {
            return;
        }

        const quantity =
            Math.max(
                0,
                Number(quantityInput.value || 0)
            );

        const clientTotal =
            quantity * clientRate;

        const providerTotal =
            quantity * providerRate;

        calcPreview.innerHTML = `
            <span class="calc-chip client">
                <i class="ph-fill ph-user"></i>
                Cliente: ${money(clientTotal)}
            </span>

            <span class="calc-chip provider">
                <i class="ph-fill ph-wallet"></i>
                Você recebe: ${money(providerTotal)}
            </span>
        `;

        updateAdditionsSummary();
    }

    quantityInput?.addEventListener(
        'input',
        updateExecutionPreview
    );

    if (window.location.hash === '#complete') {
        document
            .getElementById('complete')
            ?.scrollIntoView({
                behavior: 'smooth',
                block: 'start',
            });
    }

    let additionIdx = 0;

    document
        .getElementById('btn-add-addition')
        ?.addEventListener(
            'click',
            () => {
                const template =
                    document.getElementById(
                        'addition-template'
                    );

                if (!template || !additionsContainer) {
                    return;
                }

                const clone =
                    template.content.cloneNode(true);

                const item =
                    clone.querySelector('.addition-item');

                if (!item) {
                    return;
                }

                item.innerHTML =
                    item.innerHTML.replace(
                        /__IDX__/g,
                        String(additionIdx)
                    );

                additionsContainer.appendChild(item);

                additionIdx += 1;

                bindAdditionEvents();
                updateAdditionsSummary();

                item
                    .querySelector('.addition-type')
                    ?.focus();
            }
        );

    function bindAdditionEvents() {
        document
            .querySelectorAll(
                '.btn-remove-addition'
            )
            .forEach(button => {
                button.onclick = function () {
                    this
                        .closest('.addition-item')
                        ?.remove();

                    updateAdditionsSummary();
                };
            });

        document
            .querySelectorAll(
                '.addition-type, .addition-amount'
            )
            .forEach(element => {
                element.onchange =
                    updateAdditionsSummary;

                element.oninput =
                    updateAdditionsSummary;
            });
    }

    function updateAdditionsSummary() {
        const items =
            document.querySelectorAll(
                '.addition-item'
            );

        if (additionsHead) {
            additionsHead.classList.toggle(
                'is-empty',
                items.length === 0
            );
        }

        if (!items.length) {
            if (additionsSummary) {
                additionsSummary.style.display =
                    'none';
            }

            return;
        }

        if (additionsSummary) {
            additionsSummary.style.display =
                'block';
        }

        let fees = 0;
        let discounts = 0;

        items.forEach(item => {
            const type =
                item.querySelector(
                    '.addition-type'
                )?.value;

            const amount =
                Math.max(
                    0,
                    Number(
                        item.querySelector(
                            '.addition-amount'
                        )?.value
                        || 0
                    )
                );

            if (type === 'fee') {
                fees += amount;
            }

            if (type === 'discount') {
                discounts += amount;
            }
        });

        const quantity =
            Math.max(
                0,
                Number(
                    quantityInput?.value
                    || 0
                )
            );

        const baseClient =
            quantity * clientRate;

        const adjusted =
            Math.max(
                0,
                baseClient
                + fees
                - discounts
            );

        const feesElement =
            document.getElementById(
                'summary-fees'
            );

        const discountsElement =
            document.getElementById(
                'summary-discounts'
            );

        const adjustedElement =
            document.getElementById(
                'summary-adjusted'
            );

        if (feesElement) {
            feesElement.textContent =
                money(fees);
        }

        if (discountsElement) {
            discountsElement.textContent =
                money(discounts);
        }

        if (adjustedElement) {
            adjustedElement.textContent =
                money(adjusted);
        }
    }

    updateExecutionPreview();
    bindAdditionEvents();
    updateAdditionsSummary();
})();
</script>
@endsection