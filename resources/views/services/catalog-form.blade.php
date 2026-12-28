@extends('layouts.campo')

@section('title', 'Novo serviço')
@section('page-title', 'Configurar serviço')
@section('user-role', 'Gestão de serviços')

@php
    $routeTenant = request()->route('tenant');

    $tenantSlug = is_object($routeTenant)
        ? ($routeTenant->slug ?? null)
        : $routeTenant;

    $bentoNavigation = \App\Support\PortalNavigation::make(
        'services',
        'catalog',
        $tenantSlug
    );
@endphp

@section('content')
@include('services._campo-style')
<div class="services-campo">




<form
    id="service-wizard"
    class="service-builder"
    method="post"
    action="{{ route(
        'services.catalog.store',
        $tenantSlug
    ) }}"
>
    @csrf

    <header class="sb-head">
        <div class="sb-head-main">
            <span
                class="sb-head-icon"
                aria-hidden="true"
            >
                <i class="ph-duotone ph-wrench"></i>
            </span>

            <div class="sb-head-copy">
                <small>Catálogo</small>

                <h1>Novo serviço</h1>

                <p>
                    Defina o serviço, regras de execução e valores.
                </p>
            </div>
        </div>

        <span class="sb-head-step">
            <i class="ph-duotone ph-list-numbers"></i>
            Etapa
            <strong id="current-step-number">1</strong>
            de 5
        </span>
    </header>

    <nav
        class="sb-stepper"
        aria-label="Etapas da configuração"
    >
        @foreach([
            [
                'title' => 'Serviço',
                'subtitle' => 'Identificação',
                'icon' => 'ph-wrench',
            ],
            [
                'title' => 'Dados',
                'subtitle' => 'Execução',
                'icon' => 'ph-list-checks',
            ],
            [
                'title' => 'Cobrança',
                'subtitle' => 'Cliente',
                'icon' => 'ph-arrow-circle-down-left',
            ],
            [
                'title' => 'Prestador',
                'subtitle' => 'Remuneração',
                'icon' => 'ph-arrow-circle-up-right',
            ],
            [
                'title' => 'Finalizar',
                'subtitle' => 'Revisão',
                'icon' => 'ph-check-circle',
            ],
        ] as $index => $step)
            <button
                class="
                    sb-step
                    {{ $index === 0 ? 'active' : '' }}
                "
                type="button"
                data-go-step="{{ $index }}"
                aria-label="Ir para etapa {{ $index + 1 }}: {{ $step['title'] }}"
            >
                <span class="sb-step-index">
                    <span class="sb-step-number">
                        {{ $index + 1 }}
                    </span>

                    <strong>{{ $step['title'] }}</strong>
                </span>

                <small>{{ $step['subtitle'] }}</small>
            </button>
        @endforeach
    </nav>

    {{-- ======================================================
         ETAPA 1
         ====================================================== --}}

    <section
        class="sb-panel identification"
        data-step="0"
    >
        <header class="sb-panel-head">
            <span
                class="sb-panel-icon"
                aria-hidden="true"
            >
                <i class="ph-duotone ph-wrench"></i>
            </span>

            <div class="sb-panel-title">
                <h2>Identifique o serviço</h2>
                <p>
                    Escolha um modelo inicial e informe os dados básicos.
                </p>
            </div>
        </header>

        <div class="sb-panel-body">
            <div class="sb-fields">
                <label class="sb-field">
                    <span class="sb-label">
                        <i class="ph-duotone ph-text-t"></i>
                        Nome do serviço
                    </span>

                    <input
                        class="sb-control"
                        name="name"
                        value="{{ old('name') }}"
                        required
                        maxlength="191"
                        placeholder="Ex.: Transporte de paciente"
                    >
                </label>

                <label class="sb-field">
                    <span class="sb-label">
                        <i class="ph-duotone ph-hash"></i>
                        Código interno
                        <span class="sb-note">opcional</span>
                    </span>

                    <input
                        class="sb-control"
                        name="code"
                        value="{{ old('code') }}"
                        maxlength="191"
                        placeholder="Ex.: TRANSP-01"
                    >
                </label>

                <label class="sb-field">
                    <span class="sb-label">
                        <i class="ph-duotone ph-layout"></i>
                        Modelo inicial
                    </span>

                    <select
                        class="sb-control"
                        id="preset"
                        name="preset"
                        required
                    >
                        @foreach($presets as $key => $preset)
                            <option
                                value="{{ $key }}"
                                data-preset='@json($preset)'
                                @selected(old('preset') === $key)
                            >
                                {{ $preset['label'] }}
                            </option>
                        @endforeach
                    </select>
                </label>

                <label class="sb-field">
                    <span class="sb-label">
                        <i class="ph-duotone ph-ruler"></i>
                        Unidade principal
                    </span>

                    <input
                        class="sb-control"
                        id="unit"
                        name="unit"
                        value="{{ old('unit') }}"
                        required
                        maxlength="30"
                        placeholder="hora, km, dia, unidade"
                    >
                </label>

                <label class="sb-field full">
                    <span class="sb-label">
                        <i class="ph-duotone ph-note"></i>
                        Descrição
                        <span class="sb-note">opcional</span>
                    </span>

                    <textarea
                        class="sb-control"
                        name="description"
                        placeholder="Descrição curta do serviço"
                    >{{ old('description') }}</textarea>
                </label>
            </div>

            <div class="sb-preset-box">
                <strong>Modelo selecionado</strong>

                <p id="preset-description">
                    Carregando descrição…
                </p>
            </div>
        </div>

        <footer class="sb-panel-actions">
            <span></span>

            <div class="sb-actions-right">
                <button
                    class="sb-action primary"
                    type="button"
                    data-next
                >
                    Continuar
                    <i class="ph-duotone ph-arrow-right"></i>
                </button>
            </div>
        </footer>
    </section>

    {{-- ======================================================
         ETAPA 2
         ====================================================== --}}

    <section
        class="sb-panel data"
        data-step="1"
        hidden
    >
        <header class="sb-panel-head">
            <span
                class="sb-panel-icon"
                aria-hidden="true"
            >
                <i class="ph-duotone ph-list-checks"></i>
            </span>

            <div class="sb-panel-title">
                <h2>Dados da execução</h2>
                <p>
                    Confira os campos sugeridos pelo modelo escolhido.
                </p>
            </div>
        </header>

        <div class="sb-panel-body">
            <div
                id="field-preview"
                class="sb-field-preview"
            ></div>

            <div class="sb-fields">
                <label class="sb-field">
                    <span class="sb-label">
                        <i class="ph-duotone ph-check-square"></i>
                        Conferência
                    </span>

                    <select
                        class="sb-control"
                        name="review_mode"
                    >
                        <option value="manual">
                            Gestor confere antes de aprovar
                        </option>

                        <option value="automatic">
                            Aprovar automaticamente após a conclusão
                        </option>
                    </select>
                </label>
            </div>

            <div class="sb-toggle-row">
                <div class="sb-toggle-copy">
                    <strong>Prestador pode criar a própria ordem</strong>

                    <small>
                        Disponível apenas para prestadores habilitados no serviço.
                    </small>
                </div>

                <label class="sb-switch">
                    <input
                        type="checkbox"
                        name="allow_provider_create_order"
                        value="1"
                        @checked(old('allow_provider_create_order'))
                    >

                    <span class="sb-switch-track"></span>
                </label>
            </div>

            <div class="sb-toggle-row">
                <div class="sb-toggle-copy">
                    <strong>Somente membros</strong>

                    <small>
                        Exige um membro vinculado ao criar a ordem.
                    </small>
                </div>

                <label class="sb-switch">
                    <input
                        type="checkbox"
                        name="members_only"
                        value="1"
                        @checked(old('members_only'))
                    >

                    <span class="sb-switch-track"></span>
                </label>
            </div>

            <div class="sb-finance-hint">
                <i class="ph-duotone ph-info"></i>

                <span>
                    Os campos documentam a execução. O vínculo detalhado
                    com cálculos pode ser ajustado depois no rascunho.
                </span>
            </div>
        </div>

        <footer class="sb-panel-actions">
            <button
                class="sb-action secondary"
                type="button"
                data-previous
            >
                <i class="ph-duotone ph-arrow-left"></i>
                <span>Voltar</span>
            </button>

            <div class="sb-actions-right">
                <button
                    class="sb-action primary"
                    type="button"
                    data-next
                >
                    Continuar
                    <i class="ph-duotone ph-arrow-right"></i>
                </button>
            </div>
        </footer>
    </section>

    {{-- ======================================================
         ETAPA 3
         ====================================================== --}}

    <section
        class="sb-panel receivable"
        data-step="2"
        hidden
    >
        <header class="sb-panel-head">
            <span
                class="sb-panel-icon"
                aria-hidden="true"
            >
                <i class="ph-duotone ph-arrow-circle-down-left"></i>
            </span>

            <div class="sb-panel-title">
                <h2>Cobrança do cliente</h2>
                <p>
                    Defina se este serviço gera valor a receber.
                </p>
            </div>
        </header>

        <div class="sb-panel-body">
            <div class="sb-toggle-row">
                <div class="sb-toggle-copy">
                    <strong>Gerar valor a receber</strong>

                    <small>
                        Cria a obrigação financeira do cliente para a organização.
                    </small>
                </div>

                <label class="sb-switch">
                    <input
                        type="hidden"
                        name="receivable_enabled"
                        value="0"
                    >

                    <input
                        id="receivable-enabled"
                        type="checkbox"
                        name="receivable_enabled"
                        value="1"
                        checked
                    >

                    <span class="sb-switch-track"></span>
                </label>
            </div>

            <div
                class="sb-finance-fields"
                id="receivable-fields"
            >
                <div class="sb-fields">
                    <label class="sb-field">
                        <span class="sb-label">
                            <i class="ph-duotone ph-function"></i>
                            Como calcular
                        </span>

                        <select
                            class="sb-control"
                            id="customer-method"
                            name="customer_pricing_method"
                        >
                            @foreach(
                                \App\Support\ServiceConfigurationLabels::pricingMethods()
                                as $key => $label
                            )
                                <option value="{{ $key }}">
                                    {{ $label }}
                                </option>
                            @endforeach
                        </select>
                    </label>

                    <label class="sb-field">
                        <span class="sb-label">
                            <i class="ph-duotone ph-currency-circle-dollar"></i>
                            Valor fixo, tarifa ou base
                        </span>

                        <input
                            class="sb-control"
                            type="number"
                            step="0.0001"
                            min="0"
                            name="customer_rate"
                            value="{{ old('customer_rate') }}"
                            inputmode="decimal"
                            placeholder="0,00"
                        >
                    </label>

                    <label class="sb-field">
                        <span class="sb-label">
                            <i class="ph-duotone ph-percent"></i>
                            Percentual
                        </span>

                        <input
                            class="sb-control"
                            type="number"
                            step="0.0001"
                            min="0"
                            max="100"
                            name="customer_percentage"
                            value="{{ old('customer_percentage') }}"
                            inputmode="decimal"
                            placeholder="0"
                        >

                        <small class="sb-help">
                            Use apenas quando a fórmula escolhida trabalhar com percentual.
                        </small>
                    </label>
                </div>
            </div>

            <div class="sb-finance-hint">
                <i class="ph-duotone ph-info"></i>

                <span>
                    A cobrança do cliente é independente da remuneração do prestador.
                </span>
            </div>
        </div>

        <footer class="sb-panel-actions">
            <button
                class="sb-action secondary"
                type="button"
                data-previous
            >
                <i class="ph-duotone ph-arrow-left"></i>
                <span>Voltar</span>
            </button>

            <div class="sb-actions-right">
                <button
                    class="sb-action primary"
                    type="button"
                    data-next
                >
                    Continuar
                    <i class="ph-duotone ph-arrow-right"></i>
                </button>
            </div>
        </footer>
    </section>

    {{-- ======================================================
         ETAPA 4
         ====================================================== --}}

    <section
        class="sb-panel provider"
        data-step="3"
        hidden
    >
        <header class="sb-panel-head">
            <span
                class="sb-panel-icon"
                aria-hidden="true"
            >
                <i class="ph-duotone ph-arrow-circle-up-right"></i>
            </span>

            <div class="sb-panel-title">
                <h2>Remuneração do prestador</h2>
                <p>
                    Defina se o serviço gera valor a pagar.
                </p>
            </div>
        </header>

        <div class="sb-panel-body">
            <div class="sb-toggle-row">
                <div class="sb-toggle-copy">
                    <strong>Gerar valor a pagar ao prestador</strong>

                    <small>
                        Cria a obrigação financeira do prestador.
                    </small>
                </div>

                <label class="sb-switch">
                    <input
                        type="hidden"
                        name="payable_enabled"
                        value="0"
                    >

                    <input
                        id="payable-enabled"
                        type="checkbox"
                        name="payable_enabled"
                        value="1"
                    >

                    <span class="sb-switch-track"></span>
                </label>
            </div>

            <div
                class="sb-finance-fields"
                id="provider-fields"
            >
                <div class="sb-fields">
                    <label class="sb-field">
                        <span class="sb-label">
                            <i class="ph-duotone ph-function"></i>
                            Como calcular
                        </span>

                        <select
                            class="sb-control"
                            id="provider-method"
                            name="provider_pricing_method"
                        >
                            <option value="">
                                Não remunerar pelo sistema
                            </option>

                            @foreach(
                                \App\Support\ServiceConfigurationLabels::pricingMethods(true)
                                as $key => $label
                            )
                                <option value="{{ $key }}">
                                    {{ $label }}
                                </option>
                            @endforeach
                        </select>
                    </label>

                    <label class="sb-field">
                        <span class="sb-label">
                            <i class="ph-duotone ph-currency-circle-dollar"></i>
                            Valor fixo ou tarifa
                        </span>

                        <input
                            class="sb-control"
                            type="number"
                            step="0.0001"
                            min="0"
                            name="default_provider_rate"
                            value="{{ old('default_provider_rate') }}"
                            inputmode="decimal"
                            placeholder="0,00"
                        >
                    </label>

                    <label class="sb-field">
                        <span class="sb-label">
                            <i class="ph-duotone ph-percent"></i>
                            Percentual da cobrança
                        </span>

                        <input
                            class="sb-control"
                            type="number"
                            step="0.0001"
                            min="0"
                            max="100"
                            name="provider_percentage"
                            value="{{ old('provider_percentage') }}"
                            inputmode="decimal"
                            placeholder="0"
                        >
                    </label>
                </div>
            </div>

            <div class="sb-finance-hint">
                <i class="ph-duotone ph-info"></i>

                <span>
                    A fórmula e a fonte de quantidade podem ser refinadas
                    depois que os campos do serviço já existirem.
                </span>
            </div>
        </div>

        <footer class="sb-panel-actions">
            <button
                class="sb-action secondary"
                type="button"
                data-previous
            >
                <i class="ph-duotone ph-arrow-left"></i>
                <span>Voltar</span>
            </button>

            <div class="sb-actions-right">
                <button
                    class="sb-action primary"
                    type="button"
                    data-next
                >
                    Continuar
                    <i class="ph-duotone ph-arrow-right"></i>
                </button>
            </div>
        </footer>
    </section>

    {{-- ======================================================
         ETAPA 5
         ====================================================== --}}

    <section
        class="sb-panel review"
        data-step="4"
        hidden
    >
        <header class="sb-panel-head">
            <span
                class="sb-panel-icon"
                aria-hidden="true"
            >
                <i class="ph-duotone ph-check-circle"></i>
            </span>

            <div class="sb-panel-title">
                <h2>Revisar e salvar</h2>
                <p>
                    Confira o essencial antes de criar o serviço.
                </p>
            </div>
        </header>

        <div class="sb-panel-body">
            <div class="sb-review">
                <div class="sb-review-grid">
                    <div class="sb-review-item">
                        <small>Serviço</small>
                        <strong id="review-name">—</strong>
                    </div>

                    <div class="sb-review-item">
                        <small>Modelo</small>
                        <strong id="review-preset">—</strong>
                    </div>

                    <div class="sb-review-item">
                        <small>Unidade principal</small>
                        <strong id="review-unit">—</strong>
                    </div>

                    <div class="sb-review-item">
                        <small>Conferência</small>
                        <strong id="review-mode">—</strong>
                    </div>

                    <div class="sb-review-item">
                        <small>Cobrança</small>
                        <strong id="review-receivable">—</strong>
                    </div>

                    <div class="sb-review-item">
                        <small>Prestador</small>
                        <strong id="review-payable">—</strong>
                    </div>
                </div>

                <section
                    class="sb-simulation"
                    aria-labelledby="simulation-title"
                >
                    <header class="sb-simulation-head">
                        <div class="sb-simulation-title">
                            <span
                                class="sb-simulation-icon"
                                aria-hidden="true"
                            >
                                <i class="ph-duotone ph-calculator"></i>
                            </span>

                            <span class="sb-simulation-title-copy">
                                <strong id="simulation-title">
                                    Exemplo de valores
                                </strong>

                                <small>
                                    Confira se o fluxo financeiro ficou como esperado.
                                </small>
                            </span>
                        </div>

                        <div class="sb-simulation-quantity">
                            <label for="simulation-quantity">
                                Exemplo
                            </label>

                            <input
                                id="simulation-quantity"
                                type="number"
                                min="0"
                                step="0.01"
                                value="10"
                                inputmode="decimal"
                                aria-label="Quantidade usada no exemplo"
                            >

                            <span
                                class="sb-simulation-unit"
                                id="simulation-unit"
                            >
                                unidades
                            </span>
                        </div>
                    </header>

                    <div class="sb-simulation-flow">
                        <div class="sb-simulation-node customer">
                            <small>Cliente</small>

                            <strong id="simulation-customer-value">
                                R$ 0,00
                            </strong>

                            <span id="simulation-customer-method">
                                Sem cobrança
                            </span>
                        </div>

                        <span
                            class="sb-simulation-arrow"
                            aria-hidden="true"
                        >
                            <i class="ph-duotone ph-arrow-right"></i>
                        </span>

                        <div class="sb-simulation-node organization">
                            <small>Organização</small>

                            <strong id="simulation-organization-value">
                                R$ 0,00
                            </strong>

                            <span>
                                Resultado do exemplo
                            </span>
                        </div>

                        <span
                            class="sb-simulation-arrow"
                            aria-hidden="true"
                        >
                            <i class="ph-duotone ph-arrow-right"></i>
                        </span>

                        <div class="sb-simulation-node provider">
                            <small>Prestador</small>

                            <strong id="simulation-provider-value">
                                R$ 0,00
                            </strong>

                            <span id="simulation-provider-method">
                                Sem remuneração
                            </span>
                        </div>
                    </div>

                    <div class="sb-simulation-result">
                        <span class="sb-simulation-result-copy">
                            <strong>
                                Saldo do exemplo para a organização
                            </strong>

                            <small id="simulation-description">
                                Ajuste a quantidade para conferir outro cenário.
                            </small>
                        </span>

                        <strong
                            class="sb-simulation-net"
                            id="simulation-net"
                        >
                            R$ 0,00
                        </strong>
                    </div>

                    <div
                        class="sb-simulation-warning"
                        id="simulation-warning"
                    >
                        <i class="ph-duotone ph-info"></i>

                        <span id="simulation-warning-text">
                            Esta fórmula depende de configuração detalhada
                            no rascunho e não pode ser simulada com precisão aqui.
                        </span>
                    </div>
                </section>

                <div class="sb-publish">
                    <div class="sb-publish-copy">
                        <strong>Publicar imediatamente</strong>

                        <small>
                            Se desativado, o serviço será salvo como rascunho
                            para revisão antes da publicação.
                        </small>
                    </div>

                    <label class="sb-switch">
                        <input
                            id="publish"
                            type="checkbox"
                            name="publish"
                            value="1"
                            @checked(old('publish'))
                        >

                        <span class="sb-switch-track"></span>
                    </label>
                </div>

                <div class="sb-finance-hint">
                    <i class="ph-duotone ph-lightbulb"></i>

                    <span>
                        Para serviços novos, salvar como rascunho facilita
                        testar campos e cálculos antes de disponibilizá-los.
                    </span>
                </div>
            </div>
        </div>

        <footer class="sb-panel-actions">
            <button
                class="sb-action secondary"
                type="button"
                data-previous
            >
                <i class="ph-duotone ph-arrow-left"></i>
                <span>Voltar</span>
            </button>

            <div class="sb-actions-right">
                <button
                    class="sb-action primary final"
                    type="submit"
                    id="submit-wizard"
                >
                    <i class="ph-duotone ph-check-circle"></i>
                    Salvar serviço
                </button>
            </div>
        </footer>
    </section>
</form>

<script>
document.addEventListener('DOMContentLoaded', () => {
    const form =
        document.getElementById(
            'service-wizard'
        );

    if (!form) {
        return;
    }

    const panels = [
        ...form.querySelectorAll(
            '[data-step]'
        ),
    ];

    const stepButtons = [
        ...form.querySelectorAll(
            '[data-go-step]'
        ),
    ];

    const stepper =
        form.querySelector(
            '.sb-stepper'
        );

    const nextButtons = [
        ...form.querySelectorAll(
            '[data-next]'
        ),
    ];

    const previousButtons = [
        ...form.querySelectorAll(
            '[data-previous]'
        ),
    ];

    const currentStepNumber =
        document.getElementById(
            'current-step-number'
        );

    const preset =
        document.getElementById(
            'preset'
        );

    const unit =
        document.getElementById(
            'unit'
        );

    const presetDescription =
        document.getElementById(
            'preset-description'
        );

    const fieldPreview =
        document.getElementById(
            'field-preview'
        );

    const receivableEnabled =
        document.getElementById(
            'receivable-enabled'
        );

    const payableEnabled =
        document.getElementById(
            'payable-enabled'
        );

    const receivableFields =
        document.getElementById(
            'receivable-fields'
        );

    const providerFields =
        document.getElementById(
            'provider-fields'
        );

    const customerMethod =
        document.getElementById(
            'customer-method'
        );

    const providerMethod =
        document.getElementById(
            'provider-method'
        );

    const customerRate =
        form.querySelector(
            '[name="customer_rate"]'
        );

    const customerPercentage =
        form.querySelector(
            '[name="customer_percentage"]'
        );

    const providerRate =
        form.querySelector(
            '[name="default_provider_rate"]'
        );

    const providerPercentage =
        form.querySelector(
            '[name="provider_percentage"]'
        );

    const simulationQuantity =
        document.getElementById(
            'simulation-quantity'
        );

    const simulationUnit =
        document.getElementById(
            'simulation-unit'
        );

    const simulationCustomerValue =
        document.getElementById(
            'simulation-customer-value'
        );

    const simulationCustomerMethod =
        document.getElementById(
            'simulation-customer-method'
        );

    const simulationProviderValue =
        document.getElementById(
            'simulation-provider-value'
        );

    const simulationProviderMethod =
        document.getElementById(
            'simulation-provider-method'
        );

    const simulationOrganizationValue =
        document.getElementById(
            'simulation-organization-value'
        );

    const simulationNet =
        document.getElementById(
            'simulation-net'
        );

    const simulationDescription =
        document.getElementById(
            'simulation-description'
        );

    const simulationWarning =
        document.getElementById(
            'simulation-warning'
        );

    const simulationWarningText =
        document.getElementById(
            'simulation-warning-text'
        );

    let currentStep = 0;
    let highestStep = 0;

    const phaseLabels = {
        order: 'Ao criar a ordem',
        start: 'Ao iniciar',
        execution: 'Durante a execução',
        finish: 'Ao concluir',
        review: 'Na conferência',
    };

    const selectedText = select => {
        if (!select) {
            return '';
        }

        return select
            .selectedOptions?.[0]
            ?.textContent
            ?.trim()
            || '';
    };

    const numberValue = input => {
        const parsed =
            Number.parseFloat(
                input?.value
                || '0'
            );

        return Number.isFinite(parsed)
            ? parsed
            : 0;
    };

    const currency = value =>
        new Intl.NumberFormat(
            'pt-BR',
            {
                style: 'currency',
                currency: 'BRL',
            }
        ).format(
            Number.isFinite(value)
                ? value
                : 0
        );

    const normalizedMethod = select => {
        const option =
            select?.selectedOptions?.[0];

        return [
            select?.value || '',
            option?.textContent || '',
        ]
            .join(' ')
            .toLocaleLowerCase('pt-BR')
            .normalize('NFD')
            .replace(
                /[\u0300-\u036f]/g,
                ''
            );
    };

    const pricingKind = select => {
        const method =
            normalizedMethod(select);

        if (
            !method.trim()
            || method.includes(
                'nao remunerar'
            )
        ) {
            return 'none';
        }

        if (
            method.includes('percent')
            || method.includes('porcent')
        ) {
            return 'percentage';
        }

        if (
            method.includes('unidade')
            || method.includes('unit')
            || method.includes('quantidade')
            || method.includes('quantity')
            || method.includes('hora')
            || method.includes('km')
            || method.includes('quilometr')
            || method.includes('distancia')
            || method.includes('dia')
        ) {
            return 'per_unit';
        }

        if (
            method.includes('fix')
            || method.includes('valor')
        ) {
            return 'fixed';
        }

        return 'unknown';
    };

    const calculateCustomerExample = quantity => {
        if (!receivableEnabled?.checked) {
            return {
                value: 0,
                known: true,
                description:
                    'Sem cobrança',
            };
        }

        const kind =
            pricingKind(customerMethod);

        const rate =
            numberValue(customerRate);

        const percentage =
            numberValue(
                customerPercentage
            );

        if (kind === 'fixed') {
            return {
                value: rate,
                known: true,
                description:
                    selectedText(
                        customerMethod
                    ) || 'Valor fixo',
            };
        }

        if (kind === 'per_unit') {
            return {
                value:
                    rate * quantity,
                known: true,
                description:
                    selectedText(
                        customerMethod
                    ) || 'Por unidade',
            };
        }

        if (kind === 'percentage') {
            return {
                value:
                    rate
                    * percentage
                    / 100,
                known: true,
                description:
                    `${percentage || 0}% sobre base de ${currency(rate)}`,
            };
        }

        return {
            value: 0,
            known: false,
            description:
                selectedText(
                    customerMethod
                ) || 'Fórmula configurada',
        };
    };

    const calculateProviderExample = (
        quantity,
        customerValue
    ) => {
        if (!payableEnabled?.checked) {
            return {
                value: 0,
                known: true,
                description:
                    'Sem remuneração',
            };
        }

        const kind =
            pricingKind(providerMethod);

        const rate =
            numberValue(providerRate);

        const percentage =
            numberValue(
                providerPercentage
            );

        if (kind === 'none') {
            return {
                value: 0,
                known: true,
                description:
                    'Sem remuneração',
            };
        }

        if (kind === 'fixed') {
            return {
                value: rate,
                known: true,
                description:
                    selectedText(
                        providerMethod
                    ) || 'Valor fixo',
            };
        }

        if (kind === 'per_unit') {
            return {
                value:
                    rate * quantity,
                known: true,
                description:
                    selectedText(
                        providerMethod
                    ) || 'Por unidade',
            };
        }

        if (kind === 'percentage') {
            return {
                value:
                    customerValue
                    * percentage
                    / 100,
                known: true,
                description:
                    `${percentage || 0}% da cobrança`,
            };
        }

        return {
            value: 0,
            known: false,
            description:
                selectedText(
                    providerMethod
                ) || 'Fórmula configurada',
        };
    };

    const updateSimulation = () => {
        if (!simulationQuantity) {
            return;
        }

        const quantity =
            Math.max(
                0,
                numberValue(
                    simulationQuantity
                )
            );

        const customer =
            calculateCustomerExample(
                quantity
            );

        const provider =
            calculateProviderExample(
                quantity,
                customer.value
            );

        const organization =
            customer.value
            - provider.value;

        if (simulationUnit) {
            simulationUnit.textContent =
                unit?.value?.trim()
                || 'unidades';
        }

        if (simulationCustomerValue) {
            simulationCustomerValue.textContent =
                customer.known
                    ? currency(
                        customer.value
                    )
                    : '—';
        }

        if (simulationCustomerMethod) {
            simulationCustomerMethod.textContent =
                customer.description;
        }

        if (simulationProviderValue) {
            simulationProviderValue.textContent =
                provider.known
                    ? currency(
                        provider.value
                    )
                    : '—';
        }

        if (simulationProviderMethod) {
            simulationProviderMethod.textContent =
                provider.description;
        }

        const fullyKnown =
            customer.known
            && provider.known;

        if (simulationOrganizationValue) {
            simulationOrganizationValue.textContent =
                fullyKnown
                    ? currency(
                        organization
                    )
                    : '—';
        }

        if (simulationNet) {
            simulationNet.textContent =
                fullyKnown
                    ? currency(
                        organization
                    )
                    : '—';

            simulationNet.classList.toggle(
                'negative',
                fullyKnown
                && organization < 0
            );
        }

        if (simulationDescription) {
            simulationDescription.textContent =
                fullyKnown
                    ? `Exemplo com ${quantity || 0} ${unit?.value?.trim() || 'unidades'}.`
                    : 'Parte do cálculo depende da configuração detalhada do serviço.';
        }

        const hasUnknown =
            !customer.known
            || !provider.known;

        if (simulationWarning) {
            simulationWarning.classList.toggle(
                'show',
                hasUnknown
            );
        }

        if (
            simulationWarningText
            && hasUnknown
        ) {
            simulationWarningText.textContent =
                'Uma das fórmulas depende de configuração detalhada no rascunho. O exemplo mostra apenas o que pode ser calculado com segurança nesta etapa.';
        }
    };

    const setFinanceState = (
        enabledInput,
        container
    ) => {
        if (
            !enabledInput
            || !container
        ) {
            return;
        }

        const enabled =
            enabledInput.checked;

        container.classList.toggle(
            'disabled',
            !enabled
        );

        container
            .querySelectorAll(
                'input,select,textarea'
            )
            .forEach(field => {
                field.disabled =
                    !enabled;
            });
    };

    const updateFinanceStates = () => {
        setFinanceState(
            receivableEnabled,
            receivableFields
        );

        setFinanceState(
            payableEnabled,
            providerFields
        );
    };

    const renderFieldPreview = fields => {
        if (!fieldPreview) {
            return;
        }

        if (
            !Array.isArray(fields)
            || fields.length === 0
        ) {
            fieldPreview.innerHTML = `
                <div class="sb-preview-empty">
                    Este modelo não adiciona campos iniciais.
                </div>
            `;

            return;
        }

        fieldPreview.innerHTML =
            fields.map(field => {
                const label =
                    field.label
                    || 'Campo';

                const requirement =
                    field.required
                        ? 'Obrigatório'
                        : 'Opcional';

                const phase =
                    phaseLabels[field.phase]
                    || field.phase
                    || 'Execução';

                return `
                    <div class="sb-preview-item">
                        <span
                            class="sb-preview-icon"
                            aria-hidden="true"
                        >
                            <i class="ph-duotone ph-textbox"></i>
                        </span>

                        <span class="sb-preview-copy">
                            <strong>${label}</strong>
                            <small>${requirement}</small>
                        </span>

                        <span class="sb-preview-phase">
                            ${phase}
                        </span>
                    </div>
                `;
            }).join('');
    };

    const applyPreset = (
        overwrite = true
    ) => {
        if (!preset) {
            return;
        }

        let data = {};

        try {
            data = JSON.parse(
                preset
                    .options[
                        preset.selectedIndex
                    ]
                    ?.dataset
                    ?.preset
                || '{}'
            );
        } catch {
            data = {};
        }

        if (presetDescription) {
            presetDescription.textContent =
                data.description
                || 'Modelo sem descrição adicional.';
        }

        if (
            unit
            && (
                overwrite
                || !unit.value
            )
        ) {
            unit.value =
                data.unit
                || 'unidade';
        }

        if (receivableEnabled) {
            receivableEnabled.checked =
                Boolean(
                    data.receivable_enabled
                );
        }

        if (payableEnabled) {
            payableEnabled.checked =
                Boolean(
                    data.payable_enabled
                );
        }

        if (
            customerMethod
            && data.customer_pricing_method
        ) {
            customerMethod.value =
                data.customer_pricing_method;
        }

        if (providerMethod) {
            providerMethod.value =
                data.provider_pricing_method
                || '';
        }

        renderFieldPreview(
            data.fields
            || []
        );

        updateFinanceStates();
        updateReview();
    };

    const currentPanelIsValid = () => {
        const panel =
            panels[currentStep];

        if (!panel) {
            return true;
        }

        const invalid =
            panel.querySelector(
                ':invalid'
            );

        if (!invalid) {
            return true;
        }

        invalid.reportValidity();
        invalid.focus({
            preventScroll: true,
        });

        invalid.scrollIntoView({
            behavior: 'smooth',
            block: 'center',
        });

        return false;
    };

    const updateStepper = () => {
        stepButtons.forEach(
            (
                button,
                index
            ) => {
                button.classList.toggle(
                    'active',
                    index === currentStep
                );

                button.classList.toggle(
                    'done',
                    index < currentStep
                );

                button.disabled =
                    index > highestStep;
            }
        );

        const activeStep =
            stepButtons[currentStep];

        if (
            stepper
            && activeStep
            && stepper.scrollWidth
                > stepper.clientWidth
        ) {
            const stepRect =
                activeStep
                    .getBoundingClientRect();

            const stepperRect =
                stepper
                    .getBoundingClientRect();

            const outsideView =
                stepRect.left
                    < stepperRect.left
                || stepRect.right
                    > stepperRect.right;

            if (outsideView) {
                const currentLeft =
                    stepper.scrollLeft;

                const relativeCenter =
                    (
                        stepRect.left
                        - stepperRect.left
                    )
                    + currentLeft
                    + (
                        stepRect.width / 2
                    );

                const targetLeft =
                    Math.max(
                        0,
                        relativeCenter
                        - (
                            stepper.clientWidth
                            / 2
                        )
                    );

                stepper.scrollTo({
                    left: targetLeft,
                    behavior: 'smooth',
                });
            }
        }
    };

    const showStep = (
        index,
        {
            validate = false,
        } = {}
    ) => {
        const nextIndex =
            Math.max(
                0,
                Math.min(
                    index,
                    panels.length - 1
                )
            );

        if (
            validate
            && nextIndex > currentStep
            && !currentPanelIsValid()
        ) {
            return;
        }

        currentStep =
            nextIndex;

        highestStep =
            Math.max(
                highestStep,
                currentStep
            );

        panels.forEach(
            (
                panel,
                panelIndex
            ) => {
                panel.hidden =
                    panelIndex !== currentStep;
            }
        );

        updateStepper();
        updateReview();

        window.requestAnimationFrame(
            () => {
                form.scrollIntoView({
                    behavior: 'smooth',
                    block: 'start',
                });
            }
        );
    };

    const updateReview = () => {
        const nameInput =
            form.querySelector(
                '[name="name"]'
            );

        const reviewMode =
            form.querySelector(
                '[name="review_mode"]'
            );

        const setText = (
            id,
            value
        ) => {
            const element =
                document.getElementById(
                    id
                );

            if (element) {
                element.textContent =
                    value || '—';
            }
        };

        setText(
            'review-name',
            nameInput?.value?.trim()
                || '—'
        );

        setText(
            'review-preset',
            selectedText(preset)
                || '—'
        );

        setText(
            'review-unit',
            unit?.value?.trim()
                || '—'
        );

        setText(
            'review-mode',
            selectedText(reviewMode)
                || '—'
        );

        setText(
            'review-receivable',
            receivableEnabled?.checked
                ? selectedText(
                    customerMethod
                ) || 'Ativada'
                : 'Não gerar'
        );

        setText(
            'review-payable',
            payableEnabled?.checked
                ? selectedText(
                    providerMethod
                ) || 'Ativada'
                : 'Não gerar'
        );

        updateSimulation();
    };

    nextButtons.forEach(
        button => {
            button.addEventListener(
                'click',
                () => {
                    if (
                        !currentPanelIsValid()
                    ) {
                        return;
                    }

                    showStep(
                        currentStep + 1
                    );
                }
            );
        }
    );

    previousButtons.forEach(
        button => {
            button.addEventListener(
                'click',
                () => {
                    showStep(
                        currentStep - 1
                    );
                }
            );
        }
    );

    stepButtons.forEach(
        (
            button,
            index
        ) => {
            button.addEventListener(
                'click',
                () => {
                    if (
                        index > highestStep
                    ) {
                        return;
                    }

                    showStep(index);
                }
            );
        }
    );

    preset?.addEventListener(
        'change',
        () => {
            applyPreset(true);
        }
    );

    simulationQuantity
        ?.addEventListener(
            'input',
            updateSimulation
        );

    receivableEnabled
        ?.addEventListener(
            'change',
            () => {
                updateFinanceStates();
                updateReview();
            }
        );

    payableEnabled
        ?.addEventListener(
            'change',
            () => {
                updateFinanceStates();
                updateReview();
            }
        );

    form
        .querySelectorAll(
            'input,select,textarea'
        )
        .forEach(field => {
            field.addEventListener(
                'input',
                updateReview
            );

            field.addEventListener(
                'change',
                updateReview
            );
        });

    form.addEventListener(
        'submit',
        event => {
            if (!form.checkValidity()) {
                event.preventDefault();

                const invalid =
                    form.querySelector(
                        ':invalid'
                    );

                const invalidPanel =
                    invalid?.closest(
                        '[data-step]'
                    );

                if (invalidPanel) {
                    const index =
                        panels.indexOf(
                            invalidPanel
                        );

                    highestStep =
                        Math.max(
                            highestStep,
                            index
                        );

                    showStep(index);

                    window
                        .requestAnimationFrame(
                            () => {
                                invalid.reportValidity();
                            }
                        );
                }
            }
        }
    );

    applyPreset(
        !unit?.value
    );

    updateFinanceStates();
    updateReview();
    showStep(0);
});
</script>
</div>
@endsection